<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Assessment\DeadlineExtensionService;
use App\Services\Audit\AuditWriter;
use App\Services\IdentityAccess\ScopeResolver;
use App\Services\Notification\AutoReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('kpi:auth-key', function () {
    $path = base_path('.env');
    if (! is_file($path)) {
        $this->error('Salin .env.example menjadi .env terlebih dahulu.');

        return 1;
    }
    $env = file_get_contents($path);
    if (preg_match('/^BETTER_AUTH_SECRET=.{32,}$/m', $env)) {
        $this->info('Better Auth secret sudah tersedia.');

        return 0;
    }
    $line = 'BETTER_AUTH_SECRET='.bin2hex(random_bytes(32));
    $env = preg_match('/^BETTER_AUTH_SECRET=/m', $env) ? preg_replace('/^BETTER_AUTH_SECRET=.*$/m', $line, $env) : rtrim($env)."\n".$line."\n";
    file_put_contents($path, $env);
    $this->info('Better Auth secret disimpan pada .env.');
});

/** One /health call to the Better Auth service: [status (0 = unreachable), milliseconds, body or error]. */
$authHealth = function (int $timeout): array {
    $started = microtime(true);
    try {
        $r = Http::withHeaders(['X-Kpi-Internal' => config('better_auth.internal_key')])->connectTimeout(5)->timeout($timeout)
            ->get(rtrim(config('better_auth.url'), '/').'/health');

        return [$r->status(), (int) ((microtime(true) - $started) * 1000), $r->json() ?? mb_substr($r->body(), 0, 200)];
    } catch (Throwable $e) {
        return [0, (int) ((microtime(true) - $started) * 1000), $e->getMessage()];
    }
};

Artisan::command('kpi:auth-check', function () use ($authHealth) {
    $this->line('URL layanan masuk : '.config('better_auth.url'));
    $this->line('APP_URL (origin)  : '.config('better_auth.origin'));
    $this->line('Cookie sesi       : '.config('better_auth.cookie'));
    if (! config('better_auth.secret_ready')) {
        $this->error('BETTER_AUTH_SECRET kosong atau kurang dari 32 karakter.');

        return 1;
    }
    [$status, $ms, $body] = $authHealth(30);
    $this->line("Respons /health   : {$status} dalam {$ms} ms");
    $hint = match (true) {
        $status === 200 && ($body['ready'] ?? false) => null,
        $status === 0 => 'Layanan tidak terjangkau. Pastikan Node.js App berjalan dan BETTER_AUTH_INTERNAL_URL benar.',
        $status === 404 => 'Kunci internal ditolak: BETTER_AUTH_SECRET di .env Laravel berbeda dengan Node.js App, atau config masih tersimpan dari secret lama (jalankan php artisan config:clear lalu config:cache).',
        $status === 503 => 'Layanan hidup tetapi tidak bisa membaca database. Periksa DB_* pada Environment Variables Node.js App.',
        default => 'Jawaban tidak terduga, kemungkinan dicegat firewall/WAF hosting: '.json_encode($body),
    };
    if ($hint) {
        $this->error($hint);

        return 1;
    }
    if ($ms > 5000) {
        $this->warn('Layanan baru bangun (cold start). Penjadwal kpi:auth-ping menjaganya tetap aktif.');
    }
    $this->info('Layanan masuk siap.');

    return 0;
})->purpose('Memeriksa koneksi Laravel ke layanan masuk (Better Auth): alamat, kunci internal, database, dan waktu respons.');

Artisan::command('kpi:auth-ping', function () use ($authHealth) {
    [$status, $ms, $body] = $authHealth(25);
    if ($status !== 200) {
        Log::warning('Layanan masuk tidak sehat.', ['status' => $status, 'ms' => $ms, 'body' => $body]);
    }

    return $status === 200 ? 0 : 1;
})->purpose('Membangunkan layanan masuk agar tidak tertidur (dijalankan scheduler), mencatat log bila tidak sehat.');

// Passenger stops an idle Node.js app; the first sign-in afterwards would wait for it to boot.
Schedule::command('kpi:auth-ping')->cron('*/4 * * * *')->withoutOverlapping(5);

Artisan::command('kpi:create-admin {--name=} {--email=}', function () {
    if (DB::table('scope_assignments')->where('role_key', 'admin')->whereNull('revoked_at')->exists()) {
        $this->error('Admin sudah tersedia. Tambah akun lain melalui menu Akun Pengguna milik Admin.');

        return 1;
    }
    $name = $this->option('name') ?: $this->ask('Nama Admin');
    $email = $this->option('email') ?: $this->ask('Email login');
    $password = $this->secret('Kata sandi (minimal 12 karakter, huruf dan angka)');
    $confirmation = $this->secret('Ulangi kata sandi');
    $validator = Validator::make(compact('name', 'email', 'password') + ['password_confirmation' => $confirmation], [
        'name' => ['required', 'string', 'max:160'], 'email' => ['required', 'email', 'max:190', 'unique:users,email', 'unique:users,login_nip'],
        'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()],
    ]);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }
    $user = DB::transaction(function () use ($name, $email, $password) {
        $user = User::create(compact('name', 'email', 'password') + ['role_key' => 'admin']);
        DB::table('user_roles')->insert(['user_id' => $user->id, 'role_key' => 'admin']);
        DB::table('scope_assignments')->insert(['user_id' => $user->id, 'role_key' => 'admin', 'assigned_by' => $user->id, 'assigned_at' => now()->format('Y-m-d H:i:s.u')]);
        $ctx = app(ScopeResolver::class)->resolve($user->fresh());
        app(AuditWriter::class)->record($ctx, 'user', $user->id, 'bootstrap.admin', null, ['id' => $user->id, 'email' => $email]);

        return $user;
    });
    $this->info('Admin dibuat: '.$user->email.'. Buat akun Super HC dan kepala melalui menu Akun Pengguna.');

    return 0;
})->purpose('Membuat akun Admin pertama secara interaktif, tanpa password default.');

Artisan::command('kpi:auto-reminders {--dry-run : Tampilkan rencana tanpa mencatat atau mengirim} {--at= : Waktu WIB simulasi "Y-m-d H:i", hanya dengan --dry-run}',
    function (AutoReminderService $auto) {
        $at = $this->option('at');
        if ($at !== null && ! $this->option('dry-run')) {
            $this->error('--at hanya boleh dipakai bersama --dry-run.');

            return 1;
        }
        $now = $at === null ? CarbonImmutable::now()
            : rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d H:i', $at, AutoReminderService::ZONE), null, false);
        if (! $now || ($at !== null && $now->format('Y-m-d H:i') !== $at)) {
            $this->error('Format --at harus "Y-m-d H:i" (WIB).');

            return 1;
        }
        if ($this->option('dry-run')) {
            $sent = $auto->sentToday($now);
            $rows = array_map(fn ($p) => [$p['cycle']->assessment_month->format('Y-m'), $p['role'], 'H-'.$p['offset'],
                $p['recipient']['name'], $p['recipient']['email'], $p['key'], in_array($p['key'], $sent, true) ? 'sudah' : 'belum'], $auto->plan($now));
            $this->table(['Periode', 'Role', 'Jadwal', 'Nama', 'Email', 'Delivery key', 'Tercatat hari ini'], $rows);
            $this->info(count($rows).' pengingat jatuh tempo pada '.$now->setTimezone(AutoReminderService::ZONE)->format('Y-m-d H:i').' WIB.');

            return 0;
        }
        $result = $auto->run($now);
        $this->info("Pengingat otomatis: {$result['planned']} jatuh tempo, {$result['queued']} diantrekan, {$result['skipped']} sudah tercatat.");

        return 0;
    })->purpose('Mengirim email pengingat KPI otomatis sesuai jadwal H- Admin (dijalankan scheduler tiap menit).');

Schedule::command('kpi:auto-reminders')->everyMinute()->withoutOverlapping(30);

Artisan::command('kpi:deadline-notices', function (DeadlineExtensionService $extensions) {
    $sent = $extensions->notifyOverdue();
    $this->info("Email tenggat lewat: {$sent} terkirim.");
})->purpose('Mengirim email satu kali per area saat tenggat KU/KD lewat dan masih ada penilaian belum selesai.');

Schedule::command('kpi:deadline-notices')->everyFifteenMinutes()->withoutOverlapping(30);

Artisan::command('kpi:demo-seed {--force : Lewati konfirmasi} {--current : Isi penilaian demo periode berjalan (November 2026) yang sudah dibuka}', function () {
    if ($this->option('current')) {
        try {
            $statuses = app(App\Services\Demo\DemoSeeder::class)->current(fn (string $line) => $this->line($line));
        } catch (App\Exceptions\BusinessRule $e) {
            $this->error($e->getMessage());

            return 1;
        }
        $this->info('Penilaian demo periode berjalan: '.collect($statuses)->map(fn ($n, $s) => "{$s} {$n}")->implode(', ').'. Sisanya belum diisi.');
        $cycle = DB::table('assessment_cycles')->where('assessment_month', App\Services\Demo\DemoSeeder::CURRENT.'-01')->value('id');
        $requests = DB::table('deadline_extensions')->where('cycle_id', $cycle)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $this->info('Perpanjangan periode berjalan: '.($requests->isEmpty() ? 'tidak ada' : $requests->map(fn ($n, $s) => ['approved' => 'disetujui', 'pending' => 'menunggu keputusan'][$s] ?? $s)->map(fn ($label, $s) => "{$requests[$s]} {$label}")->implode(', ')).'.');

        return 0;
    }
    $this->warn('Data demo tahun 2026: 4 divisi, 15 unit, 122 staf beserta kepala, pola KPI dan penilaian Januari – Oktober (ditutup),');
    $this->warn('pola KPI November (periode berjalan) dan periode Desember yang dibuka. Email akun demo memakai domain .test dan email pengingat mati.');
    $this->line('Hapus kapan saja dengan: php artisan kpi:demo-clear');
    if (! $this->option('force') && ! $this->confirm('Cadangan database sudah dibuat dan data demo boleh ditambahkan?')) {
        return 1;
    }
    $password = $this->secret('Kata sandi untuk semua akun demo (minimal 12 karakter, huruf dan angka)');
    $confirmation = $this->secret('Ulangi kata sandi');
    $validator = Validator::make(['password' => $password, 'password_confirmation' => $confirmation], ['password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()]]);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }
    try {
        $result = app(App\Services\Demo\DemoSeeder::class)->run($password, fn (string $line) => $this->line($line));
    } catch (App\Exceptions\BusinessRule $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info("Selesai dalam {$result['seconds']} detik: {$result['divisions']} divisi, {$result['units']} unit, {$result['staff']} staf aktif, {$result['assessments']} penilaian.");
    $this->line('Akun demo (login NIP AB269xx, kata sandi yang Anda masukkan) terlihat di menu Akun Pengguna Admin.');

    return 0;
})->purpose('Mengisi data demo setahun (divisi, unit, staf, pola KPI, penilaian) untuk demo dan uji performa.');

Artisan::command('kpi:demo-clear {--force : Lewati konfirmasi}', function () {
    $count = DB::table('demo_records')->count();
    if (! $count) {
        $this->info('Tidak ada data demo.');

        return 0;
    }
    if (! $this->option('force') && ! $this->confirm('Hapus seluruh data demo (akun, divisi, unit, staf, periode demo, pola dan penilaiannya)? Data asli tidak disentuh.')) {
        return 1;
    }
    try {
        $deleted = app(App\Services\Demo\DemoCleaner::class)->run();
    } catch (App\Exceptions\BusinessRule $e) {
        $this->error($e->getMessage());

        return 1;
    }
    foreach ($deleted as $table => $rows) {
        $this->line(str_pad($table, 32).$rows);
    }
    $this->info('Data demo dihapus.');

    return 0;
})->purpose('Menghapus seluruh data demo yang dibuat kpi:demo-seed.');

Artisan::command('kpi:import-hc-2026 {--dry-run : Jalankan seluruh impor lalu batalkan (tidak ada yang tersimpan)} {--kadiv-name=Bu Deni} {--kadiv-nip=} {--kadiv-email=deni.maisyaf@awalbros.com} {--kanit-name=Bu Deni} {--kanit-nip=} {--kanit-email=hrd.btc@awalbros.com}', function () {
    $dry = (bool) $this->option('dry-run');
    $heads = [];
    foreach (['kadiv' => 'Kepala Divisi Human Capital', 'kanit' => 'Kepala Unit SDM'] as $key => $label) {
        $heads[$key] = [
            'name' => $this->option("{$key}-name") ?: ($dry ? $label : $this->ask("Nama {$label}")),
            'nip' => $this->option("{$key}-nip") ?: ($dry ? 'UJI-'.strtoupper($key) : $this->ask("NIP login {$label}")),
            'email' => $this->option("{$key}-email"),
        ];
    }
    $this->warn('Uji coba KPI HC 2026: Divisi Human Capital, Unit SDM, Ravina Tandon (Pelayanan HC) dan Annisa Afritika (Pengembangan HC),');
    $this->warn('penilaian Januari – November 2026 (ditutup) dari realisasi xlsx, lalu periode Desember 2026 dibuka dengan kedua pola.');
    DB::beginTransaction();
    try {
        $hc = DB::table('users')->where('role_key', 'super_hc')->where('is_active', true)->orderBy('id')->value('id');
        if (! $hc && $dry) {
            $hc = User::create(['name' => 'Super HC (uji impor)', 'email' => 'uji.impor@hc.test', 'role_key' => 'super_hc', 'is_active' => true, 'password' => bin2hex(random_bytes(16)).'a1'])->id;
            DB::table('user_roles')->insert(['user_id' => $hc, 'role_key' => 'super_hc']);
            DB::table('scope_assignments')->insert(['user_id' => $hc, 'role_key' => 'super_hc', 'assigned_by' => $hc, 'assigned_at' => now()]);
        }
        if (! $hc) {
            throw new App\Exceptions\BusinessRule('NO_SUPER_HC', 'Belum ada Super HC aktif. Buat Admin (kpi:create-admin), lalu akun Super HC lewat menu Akun Pengguna.');
        }
        if ($dry) {
            $password = bin2hex(random_bytes(16)).'a1';
        } else {
            $password = $this->secret('Kata sandi awal kedua akun kepala (minimal 12 karakter, huruf dan angka)');
            $validator = Validator::make(['password' => $password], ['password' => ['required', Password::min(12)->letters()->numbers()]]);
            if ($validator->fails()) {
                throw new App\Exceptions\BusinessRule('PASSWORD', $validator->errors()->first());
            }
        }
        $rows = app(App\Services\Import\Hc2026Import::class)->run((int) $hc, $heads['kadiv'], $heads['kanit'], $password, fn (string $line) => $this->line($line));
        $this->table(['Staf', 'Periode', 'Status', 'Total'], array_map(fn ($r) => [$r->full_name, $r->cycle_id, $r->status, round((float) $r->total_score_raw, 2)], $rows));
        if ($dry) {
            DB::rollBack();
            $this->info('Dry run selesai: semua langkah berhasil dan seluruh perubahan dibatalkan.');
        } else {
            DB::commit();
            $this->info('Impor selesai.');
        }
    } catch (Throwable $e) {
        DB::rollBack();
        $this->error($e->getMessage());

        return 1;
    }

    return 0;
})->purpose('Uji coba: impor KPI HC 2026 (xlsx) sebagai riwayat penilaian Januari – November dan periode Desember.');

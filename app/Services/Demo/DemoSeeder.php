<?php

namespace App\Services\Demo;

use App\Exceptions\BusinessRule;
use App\Models\AssessmentCycle;
use App\Models\User;
use App\Services\Admin\AccountService;
use App\Services\Assessment\AssessmentService;
use App\Services\Assessment\DeadlineExtensionService;
use App\Services\Assessment\DeadlinePolicy;
use App\Services\IdentityAccess\AccessContext;
use App\Services\IdentityAccess\ScopeResolver;
use App\Services\KpiMaster\IntegratedKpiWorkspace;
use App\Services\KpiMaster\KpiMasterService;
use App\Services\Organization\OrganizationService;
use App\Services\Organization\PlacementService;
use App\Support\Positions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for presentations and performance checks: a hospital with 4 divisions, 15 units, ~130 staff and their
 * heads, monthly KPI patterns and the calendar year 2026: January – October closed with assessments, November (the
 * running period) prepared, December created and opened. Reports count calendar years, so the whole of 2026 shows.
 *
 * Everything goes through the application's own services with the clock set to the moment of each step, so the data
 * obeys the same rules, snapshots, history and audit as real use. Every created row is listed in `demo_records`;
 * DemoCleaner removes exactly those rows. Demo accounts use the reserved ".test" domain and have email reminders off,
 * and mail is not sent while seeding.
 */
class DemoSeeder
{
    public const FIRST_MONTH = '2026-01';

    public const LAST_CLOSED = '2026-10';

    public const CURRENT = '2026-11';

    /** Next period: created and opened by the demo when it does not exist yet (owned by the demo, removed on clear). */
    public const NEXT = '2026-12';

    private const DOMAIN = 'rsabbotania.test';

    /** Division => [head, [unit => [kind, head, staff count]]] */
    private const STRUCTURE = [
        'Pelayanan Medis' => ['dr. Hendra Wijaya, Sp.PD', [
            'Instalasi Gawat Darurat' => ['medis', 'dr. Rina Kartika', 10],
            'Poliklinik Rawat Jalan' => ['medis', 'dr. Yoga Pratama', 9],
            'Kamar Operasi' => ['medis', 'Ns. Bambang Sutrisno, S.Kep', 8],
        ]],
        'Keperawatan' => ['Ns. Sri Mulyani, M.Kep', [
            'Rawat Inap Mawar' => ['perawat', 'Ns. Dewi Anggraeni, S.Kep', 11],
            'Rawat Inap Melati' => ['perawat', 'Ns. Agus Salim, S.Kep', 10],
            'Intensive Care Unit' => ['perawat', 'Ns. Fitri Handayani, S.Kep', 9],
            'Perinatologi' => ['perawat', 'Ns. Lestari Wulandari, S.Kep', 7],
        ]],
        'Penunjang Klinis' => ['apt. Teguh Santoso, M.Farm', [
            'Instalasi Farmasi' => ['farmasi', 'apt. Maya Sari, S.Farm', 9],
            'Laboratorium Klinik' => ['penunjang', 'Hadi Purnomo, A.Md.AK', 8],
            'Radiologi Diagnostik' => ['penunjang', 'Wahyu Hidayat, A.Md.Rad', 7],
            'Instalasi Gizi' => ['gizi', 'Nur Aisyah, S.Gz', 6],
        ]],
        'Umum & Keuangan' => ['Indra Gunawan, S.E., M.M.', [
            'Keuangan & Akuntansi' => ['admin', 'Linda Permatasari, S.Ak', 8],
            'Rekam Medis' => ['admin', 'Eko Prasetyo, A.Md.RMIK', 8],
            'SDM & Diklat' => ['admin', 'Yuni Astuti, S.Psi', 6],
            'Sistem Informasi RS' => ['admin', 'Rizal Fauzi, S.Kom', 6],
        ]],
    ];

    /** KPI library per unit kind: [name, pillar, unit, direction, target, weight, formula, variables]. */
    private const KPIS = [
        'perawat' => [
            ['Kepatuhan identifikasi pasien sebelum tindakan', 'Patient Safety', '%', 'higher', 100, 25, 'A / B * 100', ['Tindakan dengan identifikasi benar', 'Total tindakan diobservasi']],
            ['Kelengkapan dokumentasi asuhan keperawatan', 'Technical Care', '%', 'higher', 95, 25, 'A / B * 100', ['Dokumen asuhan lengkap', 'Total dokumen asuhan']],
            ['Kepatuhan kebersihan tangan (5 momen)', 'Patient Safety', '%', 'higher', 90, 20, 'A / B * 100', ['Momen kebersihan tangan dilakukan', 'Total momen diobservasi']],
            ['Waktu tanggap bel pasien', 'Interpersonal Care', 'menit', 'lower', 5, 15, 'A / B', ['Total menit tanggap', 'Jumlah panggilan pasien']],
            ['Kehadiran tepat waktu', 'Efficient', '%', 'higher', 98, 15, 'A / B * 100', ['Hari hadir tepat waktu', 'Total hari kerja']],
        ],
        'medis' => [
            ['Waktu tanggap pelayanan pasien', 'Access', 'menit', 'lower', 5, 25, 'A / B', ['Total menit tanggap', 'Jumlah pasien dilayani']],
            ['Kepatuhan clinical pathway', 'Technical Care', '%', 'higher', 90, 25, 'A / B * 100', ['Kasus sesuai clinical pathway', 'Total kasus clinical pathway']],
            ['Kelengkapan rekam medis 1x24 jam', 'Coordination and Continuity', '%', 'higher', 100, 20, 'A / B * 100', ['Rekam medis lengkap', 'Total rekam medis']],
            ['Kepuasan pasien', 'Interpersonal Care', '%', 'higher', 85, 15, 'A / B * 100', ['Responden puas', 'Total responden']],
            ['Kehadiran tepat waktu', 'Efficient', '%', 'higher', 98, 15, 'A / B * 100', ['Hari hadir tepat waktu', 'Total hari kerja']],
        ],
        'farmasi' => [
            ['Waktu tunggu obat jadi', 'Access', 'menit', 'lower', 30, 30, 'A / B', ['Total menit tunggu', 'Jumlah resep obat jadi']],
            ['Ketepatan penyerahan obat (tanpa kesalahan)', 'Patient Safety', '%', 'higher', 100, 30, 'A / B * 100', ['Resep diserahkan tanpa kesalahan', 'Total resep']],
            ['Kesesuaian resep dengan formularium', 'Efficient', '%', 'higher', 90, 20, 'A / B * 100', ['Resep sesuai formularium', 'Total resep ditelaah']],
            ['Pelaksanaan konseling obat pasien pulang', 'Interpersonal Care', '%', 'higher', 80, 20, 'A / B * 100', ['Pasien pulang dikonseling', 'Total pasien pulang dengan obat']],
        ],
        'penunjang' => [
            ['Waktu tunggu hasil pemeriksaan', 'Access', 'menit', 'lower', 60, 30, 'A / B', ['Total menit tunggu hasil', 'Jumlah pemeriksaan']],
            ['Ketepatan hasil (tanpa pengulangan)', 'Technical Care', '%', 'higher', 98, 30, 'A / B * 100', ['Pemeriksaan tanpa pengulangan', 'Total pemeriksaan']],
            ['Kepatuhan pemakaian APD', 'Patient Safety', '%', 'higher', 100, 20, 'A / B * 100', ['Observasi patuh APD', 'Total observasi']],
            ['Kehadiran tepat waktu', 'Efficient', '%', 'higher', 98, 20, 'A / B * 100', ['Hari hadir tepat waktu', 'Total hari kerja']],
        ],
        'gizi' => [
            ['Ketepatan waktu distribusi makanan', 'Access', '%', 'higher', 95, 30, 'A / B * 100', ['Distribusi tepat waktu', 'Total distribusi']],
            ['Kesesuaian diet dengan instruksi dokter', 'Technical Care', '%', 'higher', 100, 30, 'A / B * 100', ['Diet sesuai instruksi', 'Total diet disajikan']],
            ['Sisa makanan pasien di bawah 20%', 'Efficient', '%', 'higher', 80, 20, 'A / B * 100', ['Porsi dengan sisa < 20%', 'Total porsi diobservasi']],
            ['Kehadiran tepat waktu', 'Efficient', '%', 'higher', 98, 20, 'A / B * 100', ['Hari hadir tepat waktu', 'Total hari kerja']],
        ],
        'admin' => [
            ['Penyelesaian pekerjaan sesuai tenggat', 'Efficient', '%', 'higher', 95, 30, 'A / B * 100', ['Pekerjaan selesai tepat waktu', 'Total pekerjaan']],
            ['Akurasi data dan dokumen', 'Technical Care', '%', 'higher', 98, 30, 'A / B * 100', ['Dokumen tanpa koreksi', 'Total dokumen diperiksa']],
            ['Waktu respons permintaan layanan', 'Access', 'jam', 'lower', 8, 20, 'A / B', ['Total jam respons', 'Jumlah permintaan']],
            ['Kehadiran tepat waktu', 'Efficient', '%', 'higher', 98, 20, 'A / B * 100', ['Hari hadir tepat waktu', 'Total hari kerja']],
        ],
        'kepala' => [
            ['Penilaian staf tepat waktu', 'Coordination and Continuity', '%', 'higher', 100, 25, 'A / B * 100', ['Staf dinilai sebelum batas', 'Total staf unit']],
            ['Pencapaian indikator mutu unit', 'Technical Care', '%', 'higher', 90, 30, 'A / B * 100', ['Indikator mutu tercapai', 'Total indikator mutu unit']],
            ['Pelaksanaan supervisi dan briefing', 'Coordination and Continuity', 'kegiatan', 'higher', 8, 25, 'A', ['Supervisi dan briefing terlaksana']],
            ['Penyelesaian keluhan pasien/pelanggan', 'Interpersonal Care', '%', 'higher', 95, 20, 'A / B * 100', ['Keluhan selesai', 'Total keluhan']],
        ],
    ];

    private const FIRST = ['Adi', 'Agus', 'Ahmad', 'Aldi', 'Andi', 'Anisa', 'Arif', 'Ayu', 'Bagas', 'Bayu', 'Budi', 'Citra', 'Dani', 'Dedi', 'Desi', 'Dian', 'Dimas', 'Dina', 'Eka', 'Endah', 'Erna', 'Fajar', 'Fani', 'Farah', 'Fikri', 'Galih', 'Gita', 'Hana', 'Hendra', 'Ika', 'Indah', 'Intan', 'Irfan', 'Joko', 'Kartika', 'Lina', 'Lukman', 'Mega', 'Nadia', 'Nanda', 'Nia', 'Novi', 'Okta', 'Putri', 'Raka', 'Rani', 'Reza', 'Rika', 'Rina', 'Rudi', 'Sari', 'Siska', 'Sinta', 'Taufik', 'Tika', 'Tri', 'Vina', 'Wati', 'Wulan', 'Yanti', 'Yogi', 'Yuda', 'Zahra'];

    private const LAST = ['Saputra', 'Lestari', 'Pratama', 'Wijaya', 'Hidayat', 'Kurniawan', 'Permata', 'Santoso', 'Rahmawati', 'Nugroho', 'Setiawan', 'Purnamasari', 'Siregar', 'Harahap', 'Nasution', 'Simanjuntak', 'Putri', 'Ramadhan', 'Susanti', 'Firmansyah', 'Maharani', 'Utami', 'Gunawan', 'Halim', 'Kusuma', 'Anggraini', 'Fitriani', 'Wahyudi', 'Hakim', 'Syahputra'];

    private const POSITIVE = [
        'Disiplin dan konsisten menjalankan prosedur.', 'Komunikasi dengan pasien dan keluarga sangat baik.', 'Proaktif membantu rekan kerja saat beban tinggi.',
        'Dokumentasi rapi dan lengkap.', 'Cepat beradaptasi dengan sistem baru.', 'Inisiatif tinggi dalam perbaikan layanan.',
    ];

    private const NEGATIVE = [
        'Perlu meningkatkan ketepatan waktu pelaporan.', 'Perlu lebih teliti dalam dokumentasi.', 'Tingkatkan kepatuhan kebersihan tangan.',
        'Perlu memperbaiki manajemen waktu saat sif padat.', 'Ikuti pelatihan penyegaran prosedur unit.',
    ];

    /** @var callable(string): void */
    private $out;

    private AccessContext $hc;

    private string $password;

    /** @var array<string, array{id: int, kind: string, division: int, head: int}> unit name => data */
    private array $units = [];

    /** @var array<int, array{user: int, division: int, units: list<int>}> division id => data */
    private array $divisions = [];

    /** @var array<int, array{id: int, unit: int, ability: float}> employee id => data */
    private array $staff = [];

    private int $seq = 0;

    public function run(string $password, callable $out): array
    {
        $this->out = $out;
        $this->password = $password;
        if (DB::table('demo_records')->exists()) {
            throw new BusinessRule('DEMO_EXISTS', 'Data demo sudah ada. Jalankan php artisan kpi:demo-clear terlebih dahulu.');
        }
        $months = $this->months();
        $closed = array_filter($months, fn ($m) => $m <= self::LAST_CLOSED);
        if (AssessmentCycle::whereIn('assessment_month', array_map(fn ($m) => $m.'-01', $closed))->exists()) {
            throw new BusinessRule('DEMO_PERIODS_TAKEN', 'Sudah ada periode asli antara '.self::FIRST_MONTH.' dan '.self::LAST_CLOSED.'. Data demo tidak dibuat agar tidak bercampur.');
        }
        mt_srand(20261202);
        config(['mail.default' => 'array']);
        $started = microtime(true);
        try {
            $this->at('2025-12-20 09:00');
            $this->organization();
            foreach ($months as $month) {
                $this->patterns($month);
                if ($month <= self::LAST_CLOSED) {
                    $this->assess($month);
                    $this->lifecycle($month);
                }
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }

        return [
            'divisions' => count($this->divisions), 'units' => count($this->units), 'staff' => count($this->staff),
            'assessments' => DB::table('assessments')->whereIn('cycle_id', $this->demoCycles())->count(),
            'seconds' => round(microtime(true) - $started),
        ];
    }

    /**
     * Work in progress for the running period (CURRENT, once opened by Super HC): demo staff only, at the real time.
     * About 3 in 4 sheets are submitted; Kepala Divisi approve part of them and return a few; the rest waits, so the
     * approval queue, returned sheets and "belum diisi" can be shown live. Real staff are never touched.
     */
    public function current(callable $out): array
    {
        $cycle = AssessmentCycle::where('assessment_month', self::CURRENT.'-01')->first();
        if (! $cycle || $cycle->status !== 'open') {
            throw new BusinessRule('DEMO_CURRENT_CLOSED', 'Periode '.self::CURRENT.' belum dibuka. Buka periode di KPI & Periode, lalu jalankan perintah ini lagi.');
        }
        if (! DB::table('demo_records')->where('table_name', 'employees')->exists()) {
            throw new BusinessRule('DEMO_MISSING', 'Data demo belum ada. Jalankan php artisan kpi:demo-seed terlebih dahulu.');
        }
        $units = DB::table('demo_records')->where('table_name', 'units')->pluck('record_key')->map(fn ($id) => (int) $id);
        $divisions = DB::table('demo_records')->where('table_name', 'divisions')->pluck('record_key')->map(fn ($id) => (int) $id);
        $assessed = DB::table('assessments')->where('cycle_id', $cycle->id)->whereIn('employee_id', DB::table('demo_records')->where('table_name', 'employees')->pluck('record_key'))->exists();
        $extended = DB::table('deadline_extensions')->where('cycle_id', $cycle->id)->where(fn ($q) => $q->whereIn('unit_id', $units)->orWhereIn('division_id', $divisions))->exists();
        if ($assessed && $extended) {
            throw new BusinessRule('DEMO_CURRENT_DONE', 'Penilaian dan perpanjangan demo periode ini sudah ada.');
        }
        $this->out = $out;
        mt_srand(20261203);
        config(['mail.default' => 'array']);
        if ($assessed) {
            // Assessments were filled by an earlier run: only the extension phase is added.
            $this->currentExtensions($cycle, $units, $divisions);

            return $this->currentStatuses($cycle);
        }
        $index = (int) CarbonImmutable::parse(self::FIRST_MONTH.'-01')->diffInMonths(CarbonImmutable::parse(self::CURRENT.'-01'));
        $ability = fn (int $id) => (float) (DB::table('assessments')->where('employee_id', $id)->where('status', 'final')->avg('total_score_raw') ?? 82);
        foreach ($units as $unit) {
            $head = DB::table('scope_assignments')->where('unit_id', $unit)->where('role_key', 'kepala_unit')->whereNull('revoked_at')->value('user_id');
            if (! $head) {
                continue;
            }
            $ku = $this->context((int) $head);
            foreach ($this->members($ku, self::CURRENT) as $member) {
                if (mt_rand(1, 100) <= 75) {
                    $this->submit($ku, $cycle->id, 'employee_id', (int) $member->id, $ability((int) $member->id), $index);
                }
            }
        }
        foreach ($divisions as $division) {
            $head = DB::table('scope_assignments')->where('division_id', $division)->where('role_key', 'kepala_divisi')->whereNull('revoked_at')->value('user_id');
            if (! $head) {
                continue;
            }
            $kd = $this->context((int) $head);
            foreach (DB::table('assessments')->where('cycle_id', $cycle->id)->where('division_id', $division)->where('status', 'submitted')->get() as $a) {
                $roll = mt_rand(1, 100);
                if ($roll <= 10) {
                    $this->review($kd, $a, 'return');
                } elseif ($roll <= 50) {
                    $this->review($kd, $a, 'approve');
                }
            }
            foreach ($this->members($kd, self::CURRENT, true) as $member) {
                if (mt_rand(1, 100) <= 30) {
                    $this->submit($kd, $cycle->id, 'subject_user_id', (int) $member->id, 85, $index);
                }
            }
        }
        $this->currentExtensions($cycle, $units, $divisions);

        return $this->currentStatuses($cycle);
    }

    private function currentStatuses(AssessmentCycle $cycle): array
    {
        $demo = DB::table('demo_records')->where('table_name', 'employees')->pluck('record_key');

        return DB::table('assessments')->where('cycle_id', $cycle->id)->whereIn('employee_id', $demo)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->all();
    }

    /**
     * The running period in its extension phase: the demo units with the most unfinished sheets ask Super HC for more
     * time into the next month (two approved, one still waiting), and one Kepala Divisi asks for a later approval date.
     */
    private function currentExtensions(AssessmentCycle $cycle, $units, $divisions): void
    {
        $hc = DB::table('demo_records as r')->join('users as u', 'u.id', '=', DB::raw('CAST(r.record_key AS UNSIGNED)'))
            ->where('r.table_name', 'users')->where('u.role_key', 'super_hc')->value('u.id');
        if (! $hc) {
            return;
        }
        $hc = $this->context((int) $hc);
        $policy = app(DeadlinePolicy::class);
        $later = fn ($deadline, int $days) => CarbonImmutable::instance($deadline)->setTimezone('Asia/Jakarta')->addDays($days)->setTime(17, 0)->format('Y-m-d\TH:i');
        $busy = DB::table('units as u')->whereIn('u.id', $units)
            ->selectRaw('u.id, (SELECT COUNT(*) FROM assessments a WHERE a.cycle_id = ? AND a.unit_id = u.id AND a.status = ?) as done', [$cycle->id, 'final'])
            ->orderBy('done')->limit(3)->pluck('id');
        foreach ($busy as $i => $unit) {
            $head = DB::table('scope_assignments')->where('unit_id', $unit)->where('role_key', 'kepala_unit')->whereNull('revoked_at')->value('user_id');
            if (! $head) {
                continue;
            }
            $policy->forget();
            $date = $later($policy->submission($cycle, (int) $unit), 7);
            try {
                $row = DB::transaction(fn () => app(DeadlineExtensionService::class)->request($this->context((int) $head), $cycle->id, $date,
                    'Sebagian staf baru kembali dari cuti dan data capaian bulan ini belum lengkap dari instalasi terkait.'));
                if ($i < 2) {
                    DB::transaction(fn () => app(DeadlineExtensionService::class)->approve($hc, $row['id'], $date, $later(CarbonImmutable::createFromFormat('Y-m-d\TH:i', $date, 'Asia/Jakarta'), 3), 'Disetujui, mohon diselesaikan tepat waktu.'));
                }
            } catch (BusinessRule $e) {
                ($this->out)("    perpanjangan unit {$unit} dilewati: {$e->getMessage()}");
            }
        }
        $division = $divisions->first();
        $head = $division ? DB::table('scope_assignments')->where('division_id', $division)->where('role_key', 'kepala_divisi')->whereNull('revoked_at')->value('user_id') : null;
        if ($head) {
            $policy->forget();
            try {
                DB::transaction(fn () => app(DeadlineExtensionService::class)->request($this->context((int) $head), $cycle->id, $later($policy->approval($cycle, (int) $division), 5),
                    'Masih banyak pengajuan staf yang perlu ditinjau ulang bersama Kepala Unit/Ruang sebelum disetujui.'));
            } catch (BusinessRule $e) {
                ($this->out)("    perpanjangan divisi dilewati: {$e->getMessage()}");
            }
        }
    }

    /** @return list<string> Y-m from FIRST_MONTH to NEXT */
    private function months(): array
    {
        $months = [];
        for ($m = CarbonImmutable::parse(self::FIRST_MONTH.'-01'); $m->format('Y-m') <= self::NEXT; $m = $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }

        return $months;
    }

    private function at(string $wib): void
    {
        $time = Carbon::parse($wib, 'Asia/Jakarta')->utc();
        Carbon::setTestNow($time);
        CarbonImmutable::setTestNow($time);
        app(DeadlinePolicy::class)->forget();
    }

    private function remember(string $table, int|string $key): void
    {
        DB::table('demo_records')->insertOrIgnore(['table_name' => $table, 'record_key' => (string) $key, 'created_at' => now()]);
    }

    private function context(int $userId): AccessContext
    {
        return app(ScopeResolver::class)->resolve(User::findOrFail($userId));
    }

    /* ----- Accounts, divisions, units, staff ------------------------------------------------------------- */

    private function organization(): void
    {
        ($this->out)('Membuat akun, divisi, unit dan staf…');
        $hc = $this->account('Ratna Wulandari, S.Psi', 'super_hc', 'AB26900');
        $this->hc = $this->context($hc);
        $pelaksana = (int) DB::table('positions')->where('code', array_key_last(Positions::FIXED))->value('id');
        $ketua = (int) DB::table('positions')->where('code', array_key_first(Positions::FIXED))->value('id');
        $nip = 2019010001;
        $login = 901;
        $names = $this->names(200);
        foreach (self::STRUCTURE as $division => [$divisionHead, $units]) {
            $kd = $this->account($divisionHead, 'kepala_divisi', 'AB26'.$login++);
            $divisionId = DB::transaction(fn () => app(OrganizationService::class)->save($this->hc, 'divisions', null, ['name' => $division, 'head_user_id' => $kd, 'is_active' => true]))['id'];
            $this->remember('divisions', $divisionId);
            $this->divisions[$divisionId] = ['user' => $kd, 'division' => $divisionId, 'units' => []];
            foreach ($units as $unit => [$kind, $unitHead, $count]) {
                $ku = $this->account($unitHead, 'kepala_unit', 'AB26'.$login++);
                $unitId = DB::transaction(fn () => app(OrganizationService::class)->save($this->hc, 'units', null, ['name' => $unit, 'division_id' => $divisionId, 'head_user_id' => $ku, 'is_active' => true]))['id'];
                $this->remember('units', $unitId);
                $this->units[$unit] = ['id' => $unitId, 'kind' => $kind, 'division' => $divisionId, 'head' => $ku];
                $this->divisions[$divisionId]['units'][] = $unitId;
                for ($i = 0; $i < $count; $i++) {
                    while (DB::table('employees')->where('nip', (string) $nip)->exists()) {
                        $nip += 7;
                    }
                    // A few staff join during the year (scheduled placement) to show "mulai dinilai sejak".
                    $from = $i === $count - 1 && $count >= 9 ? '2026-0'.mt_rand(3, 7).'-01' : self::FIRST_MONTH.'-01';
                    $name = array_shift($names);
                    $row = DB::transaction(fn () => app(OrganizationService::class)->save($this->hc, 'employees', null, [
                        'nip' => (string) $nip, 'full_name' => $name, 'position_id' => $i === 0 ? $ketua : $pelaksana,
                        'unit_id' => $unitId, 'effective_from' => $from, 'is_active' => true,
                    ]));
                    $this->remember('employees', $row['id']);
                    $this->staff[$row['id']] = ['id' => $row['id'], 'unit' => $unitId, 'ability' => $this->ability()];
                    $nip += mt_rand(3, 41);
                }
            }
        }
        // Two transfers during the year (Mutasi), scheduled now like HC would do.
        $ids = array_keys($this->staff);
        foreach ([[$ids[12], 'Rawat Inap Melati', '2026-05-01'], [$ids[40], 'Intensive Care Unit', '2026-08-01']] as [$employee, $unit, $from]) {
            $placement = DB::table('employee_placements')->where('employee_id', $employee)->value('id');
            DB::transaction(fn () => app(PlacementService::class)->place($this->hc, $employee, [
                'unit_id' => $this->units[$unit]['id'], 'effective_from' => $from, 'expected_placement_id' => $placement, 'reason' => 'Rotasi kebutuhan pelayanan',
            ]));
        }
        ($this->out)('  '.count($this->divisions).' divisi, '.count($this->units).' unit, '.count($this->staff).' staf.');
    }

    private function account(string $name, string $role, string $nip): int
    {
        // Demo login NIPs start at AB26900; skip any number a real account already uses.
        while (DB::table('users')->where('login_nip', $nip)->exists()) {
            $nip = 'AB2'.((int) substr($nip, 3) + 50);
        }
        $plain = preg_replace('/^(dr\.|Ns\.|apt\.)\s*/', '', explode(',', $name)[0]);
        $email = strtolower(preg_replace('/[^a-z]+/i', '.', trim($plain))).'@'.self::DOMAIN;
        if (! isset($this->hc)) {
            $user = User::create(['name' => $name, 'email' => $email, 'login_nip' => $nip, 'role_key' => $role, 'is_active' => true, 'password' => $this->password, 'email_notifications' => false]);
            DB::table('user_roles')->insertOrIgnore(['user_id' => $user->id, 'role_key' => $role]);
            DB::table('scope_assignments')->insert(['user_id' => $user->id, 'role_key' => $role, 'assigned_at' => now(), 'assigned_by' => $user->id]);
            $id = $user->id;
        } else {
            $id = DB::transaction(fn () => app(AccountService::class)->save($this->hc, null, ['name' => $name, 'email' => $email, 'login_nip' => $nip, 'role_key' => $role, 'is_active' => true, 'password' => $this->password]))['id'];
        }
        DB::table('users')->where('id', $id)->update(['email_notifications' => false]);
        $this->remember('users', $id);

        return (int) $id;
    }

    private function names(int $count): array
    {
        $names = [];
        while (count($names) < $count) {
            $names[self::FIRST[array_rand(self::FIRST)].' '.self::LAST[array_rand(self::LAST)]] = true;
        }

        return array_keys($names);
    }

    private function ability(): float
    {
        // Most staff are good, a few excellent; about 1 in 20 needs coaching (category "Kurang" in some months).
        if (mt_rand(1, 100) <= 5) {
            return mt_rand(560, 680) / 10;
        }

        return min(99, max(64, 84 + (mt_rand(-100, 100) + mt_rand(-100, 100)) / 200 * 14));
    }

    /* ----- KPI patterns and periods ---------------------------------------------------------------------- */

    private function patterns(string $month): void
    {
        $start = CarbonImmutable::parse($month.'-01', 'Asia/Jakarta');
        $this->at($start->subDays(3)->format('Y-m-d').' 10:00');
        $ws = app(IntegratedKpiWorkspace::class);
        $doc = $ws->show($this->hc, $month, false);
        $data = $doc['data'];
        $periods = array_map(fn ($p) => array_intersect_key($p, array_flip(['id', 'name', 'status', 'opens', 'submission', 'approval', 'closes', 'categories'])), $data['periods']);
        $next = $start->addMonth();
        $exists = collect($periods)->contains('id', $month);
        if (! $exists) {
            $periods[] = ['id' => $month, 'name' => 'Penilaian '.$start->locale('id')->translatedFormat('F Y'), 'status' => 'planned',
                'opens' => $start->format('Y-m-d\T08:00'), 'submission' => $next->format('Y-m-05\T17:00'), 'approval' => $next->format('Y-m-08\T17:00'),
                'closes' => $next->format('Y-m-10\T17:00'), 'categories' => ['sb' => 90, 'b' => 80, 'c' => 70]];
        }
        $patterns = array_values(array_filter($data['patterns'], fn ($p) => $p['periodId'] === $month));
        $assignments = array_values(array_filter($data['patternAssignments'], fn ($a) => $a['periodId'] === $month));
        $ids = [];
        foreach (self::KPIS as $kind => $items) {
            $id = 'pola-demo-'.$kind.'-'.str_replace('-', '', $month);
            $ids[$kind] = $id;
            $patterns[] = ['id' => $id, 'name' => $this->patternName($kind), 'periodId' => $month, 'items' => array_map(fn ($k, $i) => $this->item($k, $i, $id), $items, array_keys($items))];
            $this->remember('kpi_pattern', $id);
        }
        $units = array_column($this->units, 'kind', 'id');
        $heads = array_flip(array_column($this->units, 'head'));
        foreach ($data['people'] as $person) {
            [$type, $id] = explode('-', $person['id'], 2);
            $kind = match (true) {
                $type === 'staff' && isset($this->staff[(int) $id]) => $units[(int) $person['unitId']] ?? null,
                $type === 'head' && isset($heads[(int) $id]) => 'kepala',
                default => null,
            };
            if ($kind) {
                $assignments[] = ['periodId' => $month, 'personId' => $person['id'], 'patternId' => $ids[$kind]];
            }
        }
        if ($month === self::NEXT && ! $exists) {
            [$copied, $held] = $this->copyRealPatterns($ws, $month, $data['people']);
            $patterns = [...$patterns, ...$copied];
            $assignments = [...$assignments, ...$held];
        }
        $input = ['version' => 2, 'month' => $month, 'periods' => $periods, 'patterns' => $patterns, 'patternAssignments' => $assignments];
        $revision = DB::transaction(fn () => $ws->save($this->hc, $doc['revision'], $input))['revision'];
        $cycle = AssessmentCycle::where('assessment_month', $month.'-01')->first();
        if (! $exists && $cycle) {
            $this->remember('assessment_cycles', $cycle->id);
        }
        $state = 'periode berjalan, status tidak diubah';
        if ($month <= self::LAST_CLOSED || ($month === self::NEXT && ! $exists)) {
            // Open the period: same path as "Buka periode" (readiness check included).
            $this->at($start->format('Y-m-d').' 08:00');
            foreach ($input['periods'] as &$period) {
                if ($period['id'] === $month) {
                    $period['status'] = 'open';
                }
            }
            unset($period);
            try {
                DB::transaction(fn () => app(IntegratedKpiWorkspace::class)->save($this->hc, $revision, $input));
                $state = 'dibuka';
            } catch (BusinessRule $e) {
                if ($month <= self::LAST_CLOSED) {
                    throw $e;
                }
                $state = 'Direncanakan, belum dapat dibuka: '.$e->getMessage();
            }
        }
        ($this->out)("  Periode {$month}: ".count($assignments)." penerima pola ({$state}).");
    }

    /**
     * Patterns of the real (non-demo) people for the demo's next period: a copy of the pattern each one holds in the
     * running period, as "Gunakan KPI dari periode lain" would make. Without it the period could not be opened.
     *
     * @return array{0: list<array>, 1: list<array>} patterns and assignments
     */
    private function copyRealPatterns(IntegratedKpiWorkspace $ws, string $month, array $people): array
    {
        $source = $ws->show($this->hc, self::CURRENT, false)['data'];
        $held = [];
        foreach ($source['patternAssignments'] as $a) {
            if ($a['periodId'] === self::CURRENT) {
                $held[$a['personId']] = $a['patternId'];
            }
        }
        $demo = DB::table('demo_records')->where('table_name', 'kpi_pattern')->pluck('record_key')->flip();
        $originals = collect($source['patterns'])->where('periodId', self::CURRENT)->reject(fn ($p) => isset($demo[$p['id']]))->keyBy('id');
        $patterns = [];
        $assignments = [];
        foreach ($people as $person) {
            $original = $originals[$held[$person['id']] ?? ''] ?? null;
            if (! $original) {
                continue;
            }
            $id = 'pola-demo-copy-'.substr(md5($original['id'].$month), 0, 10);
            if (! isset($patterns[$id])) {
                $patterns[$id] = ['id' => $id, 'name' => $original['name'], 'periodId' => $month,
                    'items' => array_map(fn ($item, $i) => ['id' => 'kpi-'.substr(md5($id.$i), 0, 12)] + $item, $original['items'], array_keys($original['items']))];
                $this->remember('kpi_pattern', $id);
            }
            $assignments[] = ['periodId' => $month, 'personId' => $person['id'], 'patternId' => $id];
        }

        return [array_values($patterns), $assignments];
    }

    private function patternName(string $kind): string
    {
        return ['perawat' => 'Perawat Pelaksana', 'medis' => 'Pelayanan Medis', 'farmasi' => 'Tenaga Kefarmasian', 'penunjang' => 'Penunjang Diagnostik',
            'gizi' => 'Pelayanan Gizi', 'admin' => 'Administrasi & Umum', 'kepala' => 'Kepala Unit/Ruang'][$kind];
    }

    private function item(array $k, int $index, string $pattern): array
    {
        [$name, $pillar, $unit, $direction, $target, $weight, $formula, $labels] = $k;

        return ['id' => 'kpi-'.substr(md5($pattern.$index), 0, 12), 'name' => $name, 'pillar' => $pillar, 'unit' => $unit, 'direction' => $direction, 'target' => $target,
            'weight' => $weight, 'method' => 'formula', 'formula' => $formula,
            'variables' => array_map(fn ($label, $i) => ['key' => chr(65 + $i), 'label' => $label, 'source' => 'manual'], $labels, array_keys($labels)),
            'policy' => ['min' => 10, 'max' => 100, 'rule' => $direction === 'lower' ? 'reverse-positive' : 'target-normalized', 'zeroRule' => 'pending']];
    }

    /* ----- Monthly assessment flow ----------------------------------------------------------------------- */

    private function assess(string $month): void
    {
        $cycle = AssessmentCycle::where('assessment_month', $month.'-01')->firstOrFail();
        $next = CarbonImmutable::parse($month.'-01', 'Asia/Jakarta')->addMonth();
        $index = (int) CarbonImmutable::parse(self::FIRST_MONTH.'-01')->diffInMonths(CarbonImmutable::parse($month.'-01'));
        $late = array_values($this->units)[($index * 5) % count($this->units)];
        // One unit per quarter asks for more time; Super HC approves it.
        $extension = $index % 3 === 1;
        if ($extension) {
            $this->at($next->format('Y-m-05').' 14:00');
            $ku = $this->context($late['head']);
            $row = DB::transaction(fn () => app(DeadlineExtensionService::class)->request($ku, $cycle->id, $next->format('Y-m-07\T17:00'), 'Beberapa staf sedang cuti dan data capaian dari instalasi lain baru lengkap.'));
            $this->at($next->format('Y-m-05').' 16:00');
            DB::transaction(fn () => app(DeadlineExtensionService::class)->approve($this->hc, $row['id'], $next->format('Y-m-07\T17:00'), $next->format('Y-m-09\T17:00'), 'Disetujui satu kali.'));
        }
        // Kepala Unit fill in during the first days of the next month.
        foreach ($this->units as $unit) {
            $day = $extension && $unit === $late ? 7 : mt_rand(1, 4);
            $this->at($next->format('Y-m-').sprintf('%02d', $day).' '.sprintf('%02d', mt_rand(8, 15)).':'.sprintf('%02d', mt_rand(0, 59)));
            $ku = $this->context($unit['head']);
            foreach ($this->members($ku, $month) as $member) {
                if (mt_rand(1, 100) <= 2) {
                    continue; // never filled: "Tidak dinilai" after closing
                }
                $this->submit($ku, $cycle->id, 'employee_id', (int) $member->id, $this->staff[(int) $member->id]['ability'] ?? 80, $index);
            }
        }
        // Kepala Divisi review: most approved (some with corrections), some returned with notes.
        $this->at($next->format('Y-m-06').' 10:00');
        $returned = [];
        foreach ($this->divisions as $division) {
            $kd = $this->context($division['user']);
            foreach (DB::table('assessments')->where('cycle_id', $cycle->id)->where('division_id', $division['division'])->where('status', 'submitted')->where('assessment_kind', 'member')->get() as $a) {
                if ($extension && (int) $a->unit_id === $late['id']) {
                    continue;
                }
                $roll = mt_rand(1, 100);
                if ($roll <= 8) {
                    $returned[] = $this->review($kd, $a, 'return');
                } elseif ($roll <= 96) {
                    $this->review($kd, $a, $roll <= 14 ? 'adjust' : 'approve');
                }
                // the rest stays submitted: finalised automatically when the period closes
            }
        }
        // Returned sheets are corrected by Kepala Unit and approved again.
        $this->at($next->format('Y-m-07').' 09:30');
        foreach (array_filter($returned) as $id) {
            $a = DB::table('assessments')->where('id', $id)->first();
            $ku = $this->context((int) collect($this->units)->firstWhere('id', (int) $a->unit_id)['head']);
            $this->resubmit($ku, $a, $this->staff[(int) $a->employee_id]['ability'] ?? 80, $index);
        }
        $this->at($next->format('Y-m-08').' 11:00');
        foreach ($this->divisions as $division) {
            $kd = $this->context($division['user']);
            foreach (DB::table('assessments')->where('cycle_id', $cycle->id)->where('division_id', $division['division'])->where('status', 'submitted')->where('assessment_kind', 'member')->get() as $a) {
                if (mt_rand(1, 100) <= 85) {
                    $this->review($kd, $a, 'approve');
                }
            }
            // Kepala Divisi also assess their Kepala Unit/Ruang (final at once).
            foreach ($this->members($kd, $month, true) as $head) {
                $this->submit($kd, $cycle->id, 'subject_user_id', (int) $head->id, 80 + ((int) $head->id % 15), $index);
            }
        }
        // Close after the schedule (and any extension) ended.
        $this->at($next->format('Y-m-10').' 18:00');
        DB::transaction(fn () => app(KpiMasterService::class)->close($this->hc, $cycle->id));
        $final = DB::table('assessments')->where('cycle_id', $cycle->id)->where('status', 'final')->count();
        ($this->out)("  Penilaian {$month}: {$final} final".($extension ? ', 1 perpanjangan' : '').', periode ditutup.');
    }

    /** Staff (or Kepala Unit/Ruang) in the head's scope in the month. */
    private function members(AccessContext $ctx, string $month, bool $heads = false)
    {
        return app(\App\Queries\ScopedRecords::class)->members($ctx, $heads, $month.'-01')->get(['e.id']);
    }

    private function submit(AccessContext $ctx, int $cycleId, string $key, int $id, float $ability, int $index): void
    {
        $form = app(AssessmentService::class)->form($ctx, ['cycle_id' => $cycleId, $key => $id]);
        $data = ['cycle_id' => $cycleId, $key => $id, 'scores' => $this->scores($form['template']['items'], $ability, $index)]
            + $this->findings();
        try {
            DB::transaction(fn () => app(AssessmentService::class)->store($ctx, $data));
        } catch (BusinessRule $e) {
            ($this->out)("    lewati {$key} {$id}: {$e->getMessage()}");
        }
    }

    private function review(AccessContext $kd, object $a, string $action): ?int
    {
        $items = DB::table('assessment_items')->where('assessment_id', $a->id)->get();
        $data = ['lock_version' => $a->lock_version];
        if ($action === 'return') {
            $item = $items->random();
            $data['reason'] = 'Mohon lengkapi bukti capaian sebelum disetujui.';
            $data['item_notes'] = [['source_kpi_item_id' => $item->source_kpi_item_id, 'note' => 'Angka capaian belum sesuai rekap unit, mohon cek ulang.']];
        } elseif ($action === 'adjust') {
            $item = $items->random();
            $score = max(10, min(100, round((float) ($item->computed_score ?? $item->score) - mt_rand(3, 8), 2)));
            $data['reviews'] = [['source_kpi_item_id' => $item->source_kpi_item_id, 'score' => $score, 'note' => 'Disesuaikan dengan hasil audit internal.']];
            $action = 'approve';
        }
        try {
            DB::transaction(fn () => app(AssessmentService::class)->change($kd, (int) $a->id, $action, $data));
        } catch (BusinessRule $e) {
            ($this->out)("    lewati review {$a->id}: {$e->getMessage()}");

            return null;
        }

        return $action === 'return' ? (int) $a->id : null;
    }

    private function resubmit(AccessContext $ku, object $a, float $ability, int $index): void
    {
        $items = DB::table('assessment_items')->where('assessment_id', $a->id)->orderBy('sort_order')->get()
            ->map(fn ($i) => ['id' => $i->source_kpi_item_id, 'workspace_definition' => json_decode($i->definition_snapshot, true)])->all();
        $data = ['lock_version' => $a->lock_version, 'scores' => $this->scores($items, $ability + 2, $index)] + $this->findings();
        try {
            DB::transaction(fn () => app(AssessmentService::class)->change($ku, (int) $a->id, 'resubmit', $data));
        } catch (BusinessRule $e) {
            ($this->out)("    lewati perbaikan {$a->id}: {$e->getMessage()}");
        }
    }

    /**
     * Measurement inputs that give a realistic score around the person's ability (slowly improving over the year).
     *
     * @param  list<array>  $items  template items with their workspace definition
     */
    private function scores(array $items, float $ability, int $index): array
    {
        $rows = [];
        foreach ($items as $item) {
            $d = $item['workspace_definition'];
            $wanted = max(40, min(100, $ability + $index * 0.4 + mt_rand(-60, 60) / 10));
            $target = (float) $d['target'];
            $vars = count($d['variables']);
            if ($vars === 1) {
                $inputs = ['variable_A' => max(0, (int) round($wanted * $target / 100))];
            } elseif ($d['direction'] === 'lower') {
                $count = mt_rand(20, 80);
                $inputs = ['variable_A' => round($target * 100 / $wanted * $count, 1), 'variable_B' => $count];
            } else {
                $count = mt_rand(20, 120);
                $inputs = ['variable_A' => min($count, (int) round($wanted * $target / 100 / 100 * $count)), 'variable_B' => $count];
            }
            $rows[] = ['source_kpi_item_id' => $item['id'], 'inputs' => $inputs];
        }

        return $rows;
    }

    private function findings(): array
    {
        return ['positive_finding' => mt_rand(1, 100) <= 70 ? self::POSITIVE[array_rand(self::POSITIVE)] : null,
            'negative_finding' => mt_rand(1, 100) <= 45 ? self::NEGATIVE[array_rand(self::NEGATIVE)] : null];
    }

    /** After a period closes: two staff resign during the year (deactivated, history kept). */
    private function lifecycle(string $month): void
    {
        $resign = ['2026-04' => 70, '2026-09' => 100];
        if (! isset($resign[$month])) {
            return;
        }
        $id = array_keys($this->staff)[$resign[$month]] ?? null;
        if ($id) {
            DB::transaction(fn () => app(OrganizationService::class)->save($this->hc, 'employees', $id, ['is_active' => false]));
            unset($this->staff[$id]);
        }
    }

    private function demoCycles(): array
    {
        return DB::table('demo_records')->where('table_name', 'assessment_cycles')->pluck('record_key')->map(fn ($id) => (int) $id)->all();
    }
}

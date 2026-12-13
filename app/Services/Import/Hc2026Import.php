<?php

namespace App\Services\Import;

use App\Exceptions\BusinessRule;
use App\Models\AssessmentCycle;
use App\Models\User;
use App\Services\Admin\AccountService;
use App\Services\Assessment\AssessmentService;
use App\Services\Assessment\DeadlinePolicy;
use App\Services\IdentityAccess\AccessContext;
use App\Services\IdentityAccess\ScopeResolver;
use App\Services\KpiMaster\IntegratedKpiWorkspace;
use App\Services\KpiMaster\KpiMasterService;
use App\Services\Organization\OrganizationService;
use App\Support\Positions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Uji coba: KPI HC 2026 (file "KPI HC 2026.xlsx") sebagai riwayat penilaian.
 *
 * Divisi Human Capital → Unit SDM → 2 Pelaksana dengan pola berbeda (Pelayanan HC, Pengembangan HC). Januari –
 * November 2026 dibuat sebagai periode yang sudah ditutup: Kepala Unit SDM mengisi input, Kepala Divisi Human Capital
 * menyetujui, Super HC menutup periode, semuanya lewat service aplikasi dengan jam diatur ke waktu kejadiannya. Desember
 * 2026 dibuat dengan kedua pola dan dibuka. xlsx hanya memuat realisasi (output), jadi input riwayat = realisasi / 100.
 * Email tidak dikirim selama impor dan notifikasi email kedua akun kepala dimatikan.
 */
class Hc2026Import
{
    public const DIVISION = 'Human Capital';

    public const UNIT = 'SDM';

    /** Kode seperti template impor staf (DIV-PENUM, UNIT-LAB), bukan kode acak bawaan form. */
    public const DIVISION_CODE = 'DIV-HC';

    public const UNIT_CODE = 'UNIT-SDM';

    public const LAST_CLOSED = '2026-11';

    public const NEXT = '2026-12';

    public const STAFF = [
        ['nip' => 'BN2024081', 'name' => 'Ravina Tandon', 'pattern' => 'pelayanan'],
        ['nip' => 'BN2026033', 'name' => 'Annisa Afritika', 'pattern' => 'pengembangan'],
    ];

    /** Bila tidak ada kasus di bulan itu (B = 0) nilai otomatis 100. */
    private const RATIO = '(B==0)*100 + (B>0)*(A/MAX(B,1)*100)';

    /** Absensi dibalik menjadi tingkat kehadiran (aplikasi menolak realisasi 0 pada KPI "makin rendah makin baik"). */
    private const ATTENDANCE = '100 - A/MAX(B,1)*100';

    /** Turnover 0% tetap bernilai 100 (realisasi menurun harus > 0). */
    private const TURNOVER = 'MAX(A/MAX(B,1)*100, 0.0001)';

    private const COUNT = 'A';

    private const ABSENCE = ['Jumlah absensi karyawan', 'Jumlah hari kerja dikalikan jumlah total karyawan'];

    /** [nama, pilar, satuan, arah, target, bobot, formula, label variabel]. Urutan = urutan kolom realisasi. */
    private const PATTERNS = [
        'pelayanan' => ['Pelayanan HC', [
            ['Pemenuhan SDM', 'Coordination and Continuity', '%', 'higher', 100, 15, self::RATIO, ['Jumlah pemenuhan FPTK', 'Jumlah FPTK']],
            ['Legalitas: ketepatan waktu PKWT karyawan, STR dan SIP', 'Coordination and Continuity', '%', 'higher', 100, 15, self::RATIO,
                ['Karyawan yang menandatangani PKWT tepat waktu', 'Jumlah karyawan yang harus sudah menandatangani kontrak (PKWT)']],
            ['Pelaksanaan MCU', 'Amenities', '%', 'higher', 100, 5, self::RATIO,
                ['Jumlah karyawan terjadwal yang melakukan medical check up', 'Jumlah karyawan yang dijadwalkan medical check up']],
            ['Digitalisasi Personal File', 'Access', '%', 'higher', 100, 5, self::RATIO, ['Jumlah personal file yang telah diunggah di Talenta', 'Jumlah total personal file']],
            ['Turn Over Karyawan', 'Coordination and Continuity', '%', 'lower', 1.5, 5, self::TURNOVER,
                ['Karyawan mengundurkan diri (selain pensiun, meninggal atau berakhirnya kontrak)', 'Jumlah total karyawan']],
            ['Implementasi Budaya Prima (komplain)', 'Interpersonal Care', 'komplain', 'lower', 0, 10, self::COUNT, ['Jumlah complaint dalam 1 bulan']],
            ['Produktivitas Kerja (tingkat kehadiran)', 'Coordination and Continuity', '%', 'higher', 99, 10, self::ATTENDANCE, self::ABSENCE],
            ['Pencapaian Pelatihan', 'Access', '%', 'higher', 100, 10, self::RATIO, ['Jumlah pelatihan yang terlaksana dalam 1 bulan', 'Jumlah pelatihan yang dijadwalkan dalam 1 bulan']],
            ['Dokumen Karyawan (SK, kontrak kerja)', 'Technical Care', '%', 'higher', 100, 10, self::RATIO, ['Surat (SK, kontrak kerja) selesai tepat waktu', 'Total surat (SK, kontrak kerja) yang diproses']],
            ['Absensi & Gaji', 'Technical Care', '%', 'higher', 100, 10, self::RATIO, ['Laporan absensi selesai paling lambat tanggal 22 bulan berjalan', 'Total laporan absensi']],
            ['Keluhan Karyawan', 'Technical Care', '%', 'higher', 100, 5, self::RATIO, ['Keluhan ditanggapi maksimal 2 hari kerja', 'Total keluhan karyawan']],
        ]],
        'pengembangan' => ['Pengembangan HC', [
            ['Pemenuhan Kompetensi', 'Technical Care', '%', 'higher', 90, 10, self::RATIO,
                ['Jumlah yang sudah memenuhi kompetensi sesuai persyaratan sertifikasi', 'Jumlah kompetensi yang harus dipenuhi sesuai persyaratan sertifikasi']],
            ['Pelaksanaan Pelatihan', 'Technical Care', '%', 'higher', 100, 10, self::RATIO, ['Pelatihan terlaksana sesuai program', 'Jadwal pelatihan sesuai program (online maupun offline)']],
            ['Kaizen/Lean', 'Interpersonal Care', 'kali', 'higher', 2, 10, self::COUNT, ['Pelaksanaan Kaizen di RS per bulan']],
            ['Implementasi Budaya Prima (komplain)', 'Interpersonal Care', 'komplain', 'lower', 0, 10, self::COUNT, ['Jumlah komplain yang masuk ke RS']],
            ['Implementasi Budaya Prima (sosialisasi)', 'Interpersonal Care', '%', 'higher', 100, 10, self::RATIO,
                ['Jumlah unit yang melakukan sosialisasi Prima (1 kali/minggu)', 'Jumlah seluruh unit']],
            ['Produktivitas Kerja (tingkat kehadiran)', 'Coordination and Continuity', '%', 'higher', 99, 10, self::ATTENDANCE, self::ABSENCE],
            ['Pencapaian Pelatihan', 'Access', '%', 'higher', 100, 10, self::RATIO, ['Jumlah pelatihan yang terlaksana dalam 1 bulan', 'Jumlah pelatihan yang dijadwalkan dalam 1 bulan']],
            // xlsx: bobot 15% dan total pola 95% (KPI no. 4 tidak ada); dinaikkan ke 20% agar total 100%.
            ['Evaluasi Kinerja', 'Technical Care', '%', 'higher', 100, 20, self::RATIO,
                ['Dokumentasi evaluasi kinerja lengkap dan tepat waktu (paling lambat tanggal 5 bulan berikutnya)', 'Total evaluasi kinerja yang wajib didokumentasikan']],
            ['Dokumen Karyawan (SIP)', 'Technical Care', '%', 'higher', 100, 10, self::RATIO,
                ['Pengurusan SIP selesai kurang dari 2 minggu setelah bergabung', 'Karyawan baru yang wajib mengurus SIP']],
        ]],
    ];

    /**
     * Input riwayat per bulan dari realisasi xlsx (kolom K–U = Januari–November; kolom J judulnya "JAN" ganda dan tidak
     * dipakai). Persentase: [A = realisasi, B = 100]; rasio 0–1 di sheet Pengembangan sudah dikali 100; hitungan: [A].
     */
    private const INPUTS = [
        'pelayanan' => [
            '2026-01' => [[93, 100], [100, 100], [100, 100], [100, 100], [1.5, 100], [0], [0, 100], [100, 100], [90, 100], [100, 100], [90, 100]],
            '2026-02' => [[100, 100], [100, 100], [70, 100], [100, 100], [1.2, 100], [0], [0, 100], [100, 100], [85, 100], [100, 100], [100, 100]],
            '2026-03' => [[100, 100], [100, 100], [54, 100], [100, 100], [1.6, 100], [0], [0, 100], [100, 100], [90, 100], [100, 100], [90, 100]],
            '2026-04' => [[100, 100], [100, 100], [44, 100], [100, 100], [0.6, 100], [0], [0, 100], [100, 100], [80, 100], [100, 100], [100, 100]],
            '2026-05' => [[100, 100], [100, 100], [95, 100], [100, 100], [0.8, 100], [0], [0, 100], [100, 100], [80, 100], [100, 100], [100, 100]],
            '2026-06' => [[92.86, 100], [100, 100], [96, 100], [100, 100], [0.9, 100], [0], [0, 100], [100, 100], [90, 100], [100, 100], [100, 100]],
            '2026-07' => [[100, 100], [100, 100], [0, 100], [100, 100], [1.4, 100], [0], [0, 100], [100, 100], [85, 100], [100, 100], [100, 100]],
            '2026-08' => [[100, 100], [100, 100], [80, 100], [100, 100], [0.9, 100], [0], [0, 100], [100, 100], [90, 100], [100, 100], [100, 100]],
            '2026-09' => [[94.12, 100], [100, 100], [100, 100], [100, 100], [1.1, 100], [0], [0, 100], [100, 100], [80, 100], [100, 100], [100, 100]],
            '2026-10' => [[100, 100], [100, 100], [90, 100], [100, 100], [1, 100], [0], [0, 100], [100, 100], [80, 100], [100, 100], [100, 100]],
            '2026-11' => [[85.37, 100], [100, 100], [100, 100], [100, 100], [0.7, 100], [0], [0, 100], [100, 100], [90, 100], [100, 100], [100, 100]],
        ],
        'pengembangan' => [
            '2026-01' => [[90, 100], [85, 100], [0.02], [0], [100, 100], [0, 100], [100, 100], [70, 100], [100, 100]],
            '2026-02' => [[90, 100], [85, 100], [0.02], [0], [100, 100], [0, 100], [100, 100], [70, 100], [100, 100]],
            '2026-03' => [[90, 100], [85, 100], [0.02], [0], [100, 100], [0, 100], [100, 100], [80, 100], [100, 100]],
            '2026-04' => [[90, 100], [85, 100], [0.02], [0], [100, 100], [0, 100], [100, 100], [90, 100], [100, 100]],
            '2026-05' => [[90, 100], [85, 100], [0.02], [0], [100, 100], [0, 100], [100, 100], [80, 100], [100, 100]],
            '2026-06' => [[90, 100], [85, 100], [0.02], [0], [100, 100], [0, 100], [100, 100], [80, 100], [100, 100]],
            '2026-07' => [[90, 100], [85, 100], [0.02], [0], [100, 100], [0, 100], [100, 100], [90, 100], [100, 100]],
            '2026-08' => [[90, 100], [85, 100], [0.02], [0], [100, 100], [0, 100], [100, 100], [70, 100], [100, 100]],
            '2026-09' => [[90, 100], [85, 100], [0.02], [0], [100, 100], [0, 100], [100, 100], [80, 100], [100, 100]],
            '2026-10' => [[90, 100], [85, 100], [0.02], [0], [100, 100], [0, 100], [100, 100], [70, 100], [100, 100]],
            '2026-11' => [[90, 100], [85, 100], [0.02], [0], [100, 100], [0, 100], [100, 100], [70, 100], [100, 100]],
        ],
    ];

    /** @var callable(string): void */
    private $out;

    private AccessContext $hc;

    private int $kadiv;

    private int $kanit;

    /** @var array<string, int> pattern key => employee id */
    private array $staff = [];

    /**
     * @param  array{name: string, email: string, nip: string}  $kadiv
     * @param  array{name: string, email: string, nip: string}  $kanit
     */
    public function run(int $superHc, array $kadiv, array $kanit, string $password, callable $out): array
    {
        $this->out = $out;
        if (DB::table('divisions')->where('name', self::DIVISION)->exists()) {
            throw new BusinessRule('HC_EXISTS', 'Divisi '.self::DIVISION.' sudah ada. Impor tidak dijalankan dua kali.');
        }
        $months = array_keys(self::INPUTS['pelayanan']);
        if (AssessmentCycle::whereIn('assessment_month', array_map(fn ($m) => $m.'-01', [...$months, self::NEXT]))->exists()) {
            throw new BusinessRule('HC_PERIODS_TAKEN', 'Sudah ada periode antara 2026-01 dan '.self::NEXT.'. Impor butuh periode yang masih kosong.');
        }
        foreach (self::PATTERNS as [$name, $items]) {
            if (array_sum(array_column($items, 5)) != 100) {
                throw new BusinessRule('HC_WEIGHT', "Total bobot pola {$name} harus 100%.");
            }
        }
        config(['mail.default' => 'array']);
        $this->hc = $this->context($superHc);
        try {
            $this->at('2025-12-20 09:00');
            $this->organization($kadiv, $kanit, $password);
            foreach ($months as $month) {
                $this->period($month, true);
                $this->assess($month);
            }
            $this->now();
            $this->period(self::NEXT, false);
        } finally {
            $this->now();
        }

        return DB::table('assessments as a')->join('employees as e', 'e.id', '=', 'a.employee_id')
            ->orderBy('a.cycle_id')->get(['e.full_name', 'a.cycle_id', 'a.status', 'a.total_score_raw'])->all();
    }

    private function at(string $wib): void
    {
        $time = Carbon::parse($wib, 'Asia/Jakarta')->utc();
        Carbon::setTestNow($time);
        CarbonImmutable::setTestNow($time);
        app(DeadlinePolicy::class)->forget();
    }

    private function now(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        app(DeadlinePolicy::class)->forget();
    }

    private function context(int $userId): AccessContext
    {
        return app(ScopeResolver::class)->resolve(User::findOrFail($userId));
    }

    private function organization(array $kadiv, array $kanit, string $password): void
    {
        ($this->out)('Membuat akun kepala, divisi, unit dan staf…');
        $this->kadiv = $this->account($kadiv, 'kepala_divisi', $password);
        $this->kanit = $this->account($kanit, 'kepala_unit', $password);
        $org = app(OrganizationService::class);
        $division = DB::transaction(fn () => $org->save($this->hc, 'divisions', null, ['code' => self::DIVISION_CODE, 'name' => self::DIVISION, 'head_user_id' => $this->kadiv, 'is_active' => true]))['id'];
        $unit = DB::transaction(fn () => $org->save($this->hc, 'units', null, ['code' => self::UNIT_CODE, 'name' => self::UNIT, 'division_id' => $division, 'head_user_id' => $this->kanit, 'is_active' => true]))['id'];
        $pelaksana = (int) DB::table('positions')->where('code', array_key_last(Positions::FIXED))->value('id');
        foreach (self::STAFF as $person) {
            $this->staff[$person['pattern']] = (int) DB::transaction(fn () => $org->save($this->hc, 'employees', null, [
                'nip' => $person['nip'], 'full_name' => $person['name'], 'position_id' => $pelaksana, 'unit_id' => $unit, 'effective_from' => '2026-01-01', 'is_active' => true,
            ]))['id'];
        }
        ($this->out)('  Divisi '.self::DIVISION.', unit '.self::UNIT.', '.count($this->staff).' staf, 2 akun kepala.');
    }

    private function account(array $person, string $role, string $password): int
    {
        $id = DB::transaction(fn () => app(AccountService::class)->save($this->hc, null, [
            'name' => $person['name'], 'email' => $person['email'], 'login_nip' => $person['nip'], 'role_key' => $role, 'is_active' => true, 'password' => $password,
        ]))['id'];
        // Data uji coba di lokal: jangan sampai pengingat terkirim ke email kantor yang asli.
        DB::table('users')->where('id', $id)->update(['email_notifications' => false]);

        return (int) $id;
    }

    /** Creates the period with both patterns and opens it (the same path as "Buka periode" in KPI & Periode). */
    private function period(string $month, bool $history): void
    {
        $start = CarbonImmutable::parse($month.'-01', 'Asia/Jakarta');
        if ($history) {
            // Inside the month itself: saved earlier, KPI & Periode adds an empty planned period for the previous month.
            $this->at($start->format('Y-m-d').' 07:00');
        }
        $ws = app(IntegratedKpiWorkspace::class);
        $doc = $ws->show($this->hc, $month, false);
        $periods = array_map(fn ($p) => array_intersect_key($p, array_flip(['id', 'name', 'status', 'opens', 'submission', 'approval', 'closes', 'categories'])), $doc['data']['periods']);
        $next = $start->addMonth();
        // November ditutup 9 Desember agar seluruh riwayat berada sebelum hari impor.
        $closes = $month === self::LAST_CLOSED ? '09' : '10';
        // KPI & Periode lists the running month on its own (unsaved): replace it instead of adding the month twice.
        $periods = array_values(array_filter($periods, fn ($p) => $p['id'] !== $month));
        $periods[] = ['id' => $month, 'name' => 'Penilaian '.$start->locale('id')->translatedFormat('F Y'), 'status' => 'planned',
            'opens' => $start->format('Y-m-d\T08:00'), 'submission' => $next->format('Y-m-05\T17:00'), 'approval' => $next->format('Y-m-08\T17:00'),
            'closes' => $next->format("Y-m-{$closes}\T17:00"), 'categories' => ['sb' => 90, 'b' => 80, 'c' => 70]];
        $patterns = array_values(array_filter($doc['data']['patterns'], fn ($p) => $p['periodId'] === $month));
        $assignments = array_values(array_filter($doc['data']['patternAssignments'], fn ($a) => $a['periodId'] === $month));
        foreach (self::PATTERNS as $key => [$name, $items]) {
            $id = 'pola-hc-'.$key.'-'.str_replace('-', '', $month);
            $patterns[] = ['id' => $id, 'name' => $name, 'periodId' => $month, 'items' => array_map(fn ($k, $i) => $this->item($k, $i, $id), $items, array_keys($items))];
            $assignments[] = ['periodId' => $month, 'personId' => 'staff-'.$this->staff[$key], 'patternId' => $id];
        }
        $input = ['version' => 2, 'month' => $month, 'periods' => $periods, 'patterns' => $patterns, 'patternAssignments' => $assignments];
        $revision = DB::transaction(fn () => $ws->save($this->hc, $doc['revision'], $input))['revision'];
        if ($history) {
            $this->at($start->format('Y-m-d').' 08:00');
        }
        foreach ($input['periods'] as &$period) {
            if ($period['id'] === $month) {
                $period['status'] = 'open';
            }
        }
        unset($period);
        DB::transaction(fn () => app(IntegratedKpiWorkspace::class)->save($this->hc, $revision, $input));
        ($this->out)("  Periode {$month}: 2 pola diterapkan, dibuka.");
    }

    private function item(array $k, int $index, string $pattern): array
    {
        [$name, $pillar, $unit, $direction, $target, $weight, $formula, $labels] = $k;

        return ['id' => 'kpi-'.substr(md5($pattern.$index), 0, 12), 'name' => $name, 'pillar' => $pillar, 'unit' => $unit, 'direction' => $direction, 'target' => $target,
            'weight' => $weight, 'method' => 'formula', 'formula' => $formula,
            'variables' => array_map(fn ($label, $i) => ['key' => chr(65 + $i), 'label' => $label, 'source' => 'manual'], $labels, array_keys($labels)),
            'policy' => ['min' => 10, 'max' => 100, 'rule' => $direction === 'lower' ? 'reverse-positive' : 'target-normalized', 'zeroRule' => $target == 0 ? 'zero-pass' : 'pending']];
    }

    /** Kepala Unit SDM fills in on the 3rd, Kepala Divisi approves on the 6th, Super HC closes after the schedule. */
    private function assess(string $month): void
    {
        $cycle = AssessmentCycle::where('assessment_month', $month.'-01')->firstOrFail();
        $next = CarbonImmutable::parse($month.'-01', 'Asia/Jakarta')->addMonth();
        $this->at($next->format('Y-m-03').' 10:00');
        $ku = $this->context($this->kanit);
        foreach ($this->staff as $key => $employee) {
            $form = app(AssessmentService::class)->form($ku, ['cycle_id' => $cycle->id, 'employee_id' => $employee]);
            $items = collect($form['template']['items'])->sortBy('sort_order')->values();
            $inputs = self::INPUTS[$key][$month];
            if ($items->count() !== count($inputs)) {
                throw new BusinessRule('HC_ITEMS', "Jumlah KPI pola {$key} {$month} tidak sama dengan data xlsx.");
            }
            $scores = $items->map(fn ($item, $i) => ['source_kpi_item_id' => $item['id'],
                'inputs' => array_combine(array_map(fn ($n) => 'variable_'.chr(65 + $n), array_keys($inputs[$i])), $inputs[$i])])->all();
            DB::transaction(fn () => app(AssessmentService::class)->store($ku, ['cycle_id' => $cycle->id, 'employee_id' => $employee, 'scores' => $scores,
                'positive_finding' => null, 'negative_finding' => null]));
        }
        $this->at($next->format('Y-m-06').' 10:00');
        $kd = $this->context($this->kadiv);
        foreach (DB::table('assessments')->where('cycle_id', $cycle->id)->where('status', 'submitted')->get() as $a) {
            DB::transaction(fn () => app(AssessmentService::class)->change($kd, (int) $a->id, 'approve', ['lock_version' => $a->lock_version]));
        }
        $this->at($next->format('Y-m-'.($month === self::LAST_CLOSED ? '09' : '10')).' 18:00');
        DB::transaction(fn () => app(KpiMasterService::class)->close($this->hc, $cycle->id));
        $totals = DB::table('assessments')->where('cycle_id', $cycle->id)->pluck('total_score_raw')->map(fn ($t) => round((float) $t, 2))->implode(' / ');
        ($this->out)("  Penilaian {$month}: diisi, disetujui, periode ditutup (total {$totals}).");
    }
}

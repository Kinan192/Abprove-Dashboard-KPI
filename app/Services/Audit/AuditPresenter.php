<?php

namespace App\Services\Audit;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Turns the before/after snapshots of an audit event into readable rows for the activity detail dialogs
 * (Riwayat Aktivitas, Log Sistem): Indonesian labels, names instead of IDs, WIB dates, lists instead of JSON,
 * and no technical columns (IDs, generated codes, timestamps of the row itself).
 *
 * @phpstan-type Row array{label: string, before: string|list<string>, after: string|list<string>, changed: bool}
 */
class AuditPresenter
{
    /** Shown in this order; keys not listed here (and not hidden) follow with a readable label. */
    private const LABELS = [
        'name' => 'Nama', 'full_name' => 'Nama staf', 'employee_name_snapshot' => 'Nama yang dinilai', 'nip' => 'NIP', 'nip_snapshot' => 'NIP',
        'login_nip' => 'NIP login', 'email' => 'Email', 'phone' => 'Telepon', 'role_key' => 'Peran', 'head_title' => 'Sebutan kepala',
        'employee_id' => 'Staf', 'subject_user_id' => 'Kepala yang dinilai', 'user_id' => 'Akun', 'head_user_id' => 'Kepala', 'operation' => 'Jenis perubahan',
        'released_user_ids' => 'Kepala yang dilepas', 'current_assignment' => 'Kepala', 'position_id' => 'Jabatan', 'position_name_snapshot' => 'Jabatan',
        'unit_id' => 'Unit/Ruang', 'unit_name_snapshot' => 'Unit/Ruang', 'division_id' => 'Divisi', 'division_name_snapshot' => 'Divisi',
        'effective_from' => 'Mulai dinilai sejak', 'effective_until' => 'Sampai', 'assigned_at' => 'Mulai menjabat', 'revoked_at' => 'Berakhir',
        'assigned_by' => 'Ditetapkan oleh', 'revoked_by' => 'Dilepas oleh', 'periodId' => 'Periode', 'cycle_id' => 'Periode', 'assessment_month' => 'Bulan penilaian',
        'assessment_kind' => 'Jenis penilaian', 'status' => 'Status', 'is_active' => 'Status', 'opens_at' => 'Mulai pengisian', 'submission_due_at' => 'Batas pengajuan Kepala Unit/Ruang',
        'approval_due_at' => 'Batas ACC Kepala Divisi', 'closes_at' => 'Tutup periode', 'categories' => 'Kategori nilai', 'assignments' => 'Penugasan pola KPI',
        'template_name_snapshot' => 'Pola KPI', 'kpi_scope_level' => 'Jenis KPI', 'items' => 'KPI', 'total_score_raw' => 'Nilai akhir',
        'category_label_snapshot' => 'Kategori', 'positive_finding' => 'Temuan positif', 'negative_finding' => 'Perlu ditingkatkan', 'return_reason' => 'Alasan pengembalian',
        'return_notes' => 'Catatan pengembalian', 'scorer_user_id' => 'Penilai', 'reviewer_user_id' => 'Peninjau', 'submitted_at' => 'Diajukan', 'finalized_at' => 'Final',
        'finalized_by' => 'Difinalkan oleh', 'finalized_by_name_snapshot' => 'Difinalkan oleh', 'reason' => 'Alasan', 'note' => 'Catatan',
        'email_notifications' => 'Email pengingat', 'email_verified' => 'Email terverifikasi', 'last_login_at' => 'Terakhir masuk', 'import_size' => 'Jumlah baris impor',
        'batch_size' => 'Jumlah staf dalam mutasi', 'deleted' => 'Dihapus', 'created_by' => 'Dicatat oleh',
    ];

    /** Technical columns: identifiers, generated codes, row timestamps and internal links. */
    private const HIDDEN = [
        'id', 'code', 'created_at', 'updated_at', 'import_id', 'open_employee_id', 'active_user_id', 'active_unit_head_id', 'active_division_head_id',
        'workspace_managed', 'workspace_hash', 'lock_version', 'kpi_scope_id', 'kpi_scope_key', 'kpi_template_id', 'placement_id', 'head_assignment_id',
        'reviewer_assignment_id', 'scorer_unit_assignment_id', 'scorer_division_assignment_id', 'finalized_assignment_id', 'auth_image', 'expected_item_count',
        'template_version_snapshot', 'category_code_snapshot', 'category_lower_snapshot', 'category_upper_snapshot', 'password', 'remember_token', 'history',
        'cycle_id_snapshot', 'sealed_at', 'scope_id', 'version',
        // The reason of the action is shown in the dialog summary already.
        'reason',
    ];

    private const USERS = ['user_id', 'head_user_id', 'assigned_by', 'revoked_by', 'created_by', 'finalized_by', 'reviewer_user_id', 'scorer_user_id', 'subject_user_id'];

    private const TIMES = ['assigned_at', 'revoked_at', 'submitted_at', 'finalized_at', 'last_login_at', 'opens_at', 'submission_due_at', 'approval_due_at', 'closes_at'];

    private const MONTHS = ['effective_from', 'effective_until', 'assessment_month', 'periodId'];

    private const ROLES = ['kepala_unit' => 'Kepala Unit/Ruang', 'kepala_divisi' => 'Kepala Divisi', 'super_hc' => 'Super HC', 'admin' => 'Admin'];

    private const STATUS = ['submitted' => 'Diajukan', 'returned' => 'Dikembalikan', 'final' => 'Final', 'open' => 'Aktif', 'closed' => 'Ditutup', 'planned' => 'Direncanakan', 'draft' => 'Draf'];

    private const OPERATIONS = ['assign' => 'Penetapan awal', 'replace' => 'Ganti kepala', 'move' => 'Pindah area', 'swap' => 'Tukar kepala', 'release' => 'Lepas kepala'];

    /** @var array<string, array<int|string, string>> table => id => name */
    private array $names = [];

    /** @var array<string, string> pattern id => name */
    private ?array $patterns = null;

    /** @return list<array{label: string, before: string|list<string>, after: string|list<string>, changed: bool}> */
    public function rows(?array $before, ?array $after): array
    {
        $before ??= [];
        $after ??= [];
        $this->remember([...$before, ...$after]);
        $order = array_flip(array_keys(self::LABELS));
        $named = fn (string $key) => array_key_exists($key, $before) || array_key_exists($key, $after);
        $keys = array_values(array_filter(array_unique([...array_keys($before), ...array_keys($after)]), fn ($key) => ! in_array($key, self::HIDDEN, true)
            // The staff link adds nothing next to the staff name already shown.
            && ! ($key === 'employee_id' && ($named('full_name') || $named('employee_name_snapshot')))));
        usort($keys, fn ($a, $b) => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX) ?: strcmp($a, $b));
        $rows = [];
        $seen = [];
        foreach ($keys as $key) {
            $label = self::LABELS[$key] ?? ucfirst(str_replace('_', ' ', preg_replace('/_snapshot$/', '', $key)));
            $old = array_key_exists($key, $before) ? $this->value($key, $before[$key]) : '-';
            $new = array_key_exists($key, $after) ? $this->value($key, $after[$key]) : '-';
            // Snapshot and live columns can carry the same thing (e.g. unit_id and unit_name_snapshot): show it once.
            $signature = $label.json_encode([$old, $new]);
            if (isset($seen[$signature]) || ($old === '-' && $new === '-')) {
                continue;
            }
            $seen[$signature] = true;
            $rows[] = ['label' => $label, 'before' => $old, 'after' => $new, 'changed' => $old !== $new];
        }

        return $rows;
    }

    /** @return string|list<string> */
    private function value(string $key, mixed $value): string|array
    {
        if ($value === null || $value === '' || $value === []) {
            return '-';
        }

        return match (true) {
            $key === 'is_active' => $value ? 'Aktif' : 'Nonaktif',
            in_array($key, ['email_notifications', 'email_verified', 'deleted'], true) => $value ? 'Ya' : 'Tidak',
            $key === 'role_key' => self::ROLES[$value] ?? (string) $value,
            $key === 'status' => self::STATUS[$value] ?? (string) $value,
            $key === 'operation' => self::OPERATIONS[$value] ?? (string) $value,
            $key === 'assessment_kind' => $value === 'member' ? 'Penilaian staf' : 'Penilaian Kepala Unit/Ruang',
            $key === 'kpi_scope_level' => $value === 'unit' ? 'KPI Unit' : 'KPI Divisi',
            in_array($key, self::USERS, true) => $this->name('users', $value, 'Akun'),
            $key === 'released_user_ids' => array_map(fn ($id) => $this->name('users', $id, 'Akun'), (array) $value),
            $key === 'unit_id' => $this->name('units', $value, 'Unit'),
            $key === 'division_id' => $this->name('divisions', $value, 'Divisi'),
            $key === 'position_id' => $this->name('positions', $value, 'Jabatan'),
            $key === 'employee_id' => $this->name('employees', $value, 'Staf'),
            $key === 'cycle_id' => $this->cycle($value),
            in_array($key, self::TIMES, true) => $this->time((string) $value),
            in_array($key, self::MONTHS, true) => $this->month((string) $value),
            $key === 'categories' => $this->categories((array) $value),
            $key === 'current_assignment' => $this->assignment((array) $value),
            $key === 'assignments' => $this->assignments((array) $value),
            $key === 'items' => $this->items((array) $value),
            $key === 'total_score_raw' => $this->number($value, 2),
            // Published template names end with their month ("IT · 2026-11"); the period is shown on its own row.
            $key === 'template_name_snapshot' => preg_replace('/ · \d{4}-\d{2}$/', '', (string) $value),
            in_array($key, ['import_size', 'batch_size'], true) => $value.' baris',
            is_bool($value) => $value ? 'Ya' : 'Tidak',
            is_array($value) => $this->plain($value),
            default => (string) $value,
        };
    }

    /** Names of every referenced account, staff member, unit, division and position, one query per table. */
    private function remember(array $data): void
    {
        $ids = ['users' => [], 'employees' => [], 'units' => [], 'divisions' => [], 'positions' => []];
        $walk = function (array $data) use (&$walk, &$ids) {
            foreach ($data as $key => $value) {
                if (is_array($value)) {
                    $walk($value);
                    if ($key === 'released_user_ids') {
                        array_push($ids['users'], ...array_filter($value, 'is_numeric'));
                    }
                    if ($key === 'assignments') {
                        foreach (array_keys($value) as $person) {
                            if (preg_match('/^(staff|head)-(\d+)$/', (string) $person, $m)) {
                                $ids[$m[1] === 'staff' ? 'employees' : 'users'][] = (int) $m[2];
                            }
                        }
                    }

                    continue;
                }
                if (! is_numeric($value)) {
                    continue;
                }
                $table = match (true) {
                    in_array($key, self::USERS, true) => 'users',
                    $key === 'employee_id' => 'employees',
                    $key === 'unit_id' => 'units',
                    $key === 'division_id' => 'divisions',
                    $key === 'position_id' => 'positions',
                    default => null,
                };
                if ($table) {
                    $ids[$table][] = (int) $value;
                }
            }
        };
        $walk($data);
        foreach ($ids as $table => $list) {
            $list = array_values(array_diff(array_unique($list), array_keys($this->names[$table] ?? [])));
            if ($list) {
                $column = $table === 'employees' ? 'full_name' : 'name';
                $this->names[$table] = ($this->names[$table] ?? []) + DB::table($table)->whereIn('id', $list)->pluck($column, 'id')->all();
            }
        }
    }

    private function name(string $table, mixed $id, string $fallback): string
    {
        return $this->names[$table][(int) $id] ?? "{$fallback} (sudah dihapus)";
    }

    private function cycle(mixed $id): string
    {
        $month = DB::table('assessment_cycles')->where('id', $id)->value('assessment_month');

        return $month ? 'Penilaian '.$this->month((string) $month) : 'Periode (sudah dihapus)';
    }

    /** Stored timestamps are UTC (with or without "Z"); shown in WIB. */
    private function time(string $value): string
    {
        try {
            return CarbonImmutable::parse($value, 'UTC')->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y, H.i').' WIB';
        } catch (\Throwable) {
            return $value;
        }
    }

    private function month(string $value): string
    {
        try {
            return CarbonImmutable::parse(strlen($value) === 7 ? $value.'-01' : substr($value, 0, 10))->locale('id')->translatedFormat('F Y');
        } catch (\Throwable) {
            return $value;
        }
    }

    private function number(mixed $value, int $decimals): string
    {
        return is_numeric($value) ? rtrim(rtrim(number_format((float) $value, $decimals, ',', '.'), '0'), ',') : (string) $value;
    }

    /** @return list<string> e.g. "Kurang: 0 – 70", "Sangat Baik: 90 ke atas" */
    private function categories(array $rows): array
    {
        return array_map(fn ($c) => ($c['label'] ?? $c['code'] ?? '-').': '.$this->number($c['lower_bound'] ?? 0, 2)
            .(($c['upper_bound'] ?? null) === null ? ' ke atas' : ' – '.$this->number($c['upper_bound'], 2)), array_values($rows));
    }

    private function assignment(array $row): string
    {
        $who = isset($row['user_id']) ? $this->name('users', $row['user_id'], 'Akun') : '-';

        return isset($row['assigned_at']) ? "{$who} (sejak {$this->time((string) $row['assigned_at'])})" : $who;
    }

    /** @return list<string> "Nama → Pola", grouped by pattern so 15 people read as a few lines */
    private function assignments(array $map): array
    {
        $byPattern = [];
        foreach ($map as $person => $patternId) {
            [$kind, $id] = array_pad(explode('-', (string) $person, 2), 2, '');
            $name = $kind === 'staff' ? $this->name('employees', $id, 'Staf') : $this->name('users', $id, 'Kepala').' (Kepala Unit/Ruang)';
            $byPattern[$this->pattern((string) $patternId)][] = $name;
        }
        $lines = [];
        foreach ($byPattern as $pattern => $people) {
            sort($people, SORT_NATURAL | SORT_FLAG_CASE);
            $lines[] = "{$pattern} (".count($people).' orang): '.implode(', ', $people);
        }

        return $lines;
    }

    /** @return list<string> KPI of a pattern ("Nama · bobot 40%") or of an assessment ("Nama · skor 95") */
    private function items(array $items): array
    {
        return array_map(function ($item) {
            if (! is_array($item)) {
                return (string) $item;
            }
            $name = $item['name'] ?? $item['kpi_name_snapshot'] ?? 'KPI';
            if (array_key_exists('kpi_name_snapshot', $item)) {
                $score = $item['reviewed_score'] ?? $item['computed_score'] ?? $item['score'] ?? null;

                return $name.($score === null ? '' : ' · skor '.$this->number($score, 2));
            }

            return $name.(isset($item['weight']) ? ' · bobot '.$this->number($item['weight'], 4).'%' : '');
        }, array_values($items));
    }

    private function pattern(string $id): string
    {
        if ($this->patterns === null) {
            $data = json_decode((string) DB::table('kpi_workspace_documents')->value('data'), true) ?: [];
            $this->patterns = array_column($data['patterns'] ?? [], 'name', 'id');
        }

        return $this->patterns[$id] ?? 'Pola yang sudah dihapus';
    }

    /** Any other structured value as "kunci: nilai" lines instead of JSON. */
    private function plain(array $value): array
    {
        $lines = [];
        foreach ($value as $key => $item) {
            $text = is_array($item) ? implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : '…', $item)) : (is_bool($item) ? ($item ? 'Ya' : 'Tidak') : (string) $item);
            $lines[] = is_int($key) ? $text : ucfirst(str_replace('_', ' ', (string) $key)).': '.$text;
        }

        return $lines;
    }
}

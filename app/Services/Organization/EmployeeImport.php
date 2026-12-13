<?php

namespace App\Services\Organization;

use App\Exceptions\BusinessRule;
use App\Services\IdentityAccess\AccessContext;
use App\Support\Positions;
use App\Support\TabularUpload;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mass creation of staff (employees without login accounts) from a CSV/XLSX sheet. Positions and units are
 * referenced by their unique codes. The XLSX template also carries the master sheets Jabatan, Divisi and Unit:
 * rows whose code does not exist yet are created first (positions, then divisions, then units, each new area with
 * its head account), so a new unit or position can be added in the same file as its staff. Existing masters are
 * never modified by an import.
 * Every row is checked again under row locks at commit; one invalid row rejects the whole file and existing
 * staff, placements, masters and history are never modified.
 */
class EmployeeImport
{
    /** Template header of the staff sheet (first sheet / CSV), in order. Matched case-insensitively. */
    public const COLUMNS = ['nip', 'nama_lengkap', 'kode_jabatan', 'kode_unit', 'bulan_efektif'];

    /** Optional master sheets of the XLSX template: resource => sheet name and header (column => field). */
    public const MASTERS = [
        'positions' => ['sheet' => 'Jabatan', 'columns' => ['kode_jabatan' => 'code', 'nama_jabatan' => 'name']],
        'divisions' => ['sheet' => 'Divisi', 'columns' => ['kode_divisi' => 'code', 'nama_divisi' => 'name', 'akun_kepala' => 'head']],
        'units' => ['sheet' => 'Unit', 'columns' => ['kode_unit' => 'code', 'nama_unit' => 'name', 'kode_divisi' => 'division_code', 'akun_kepala' => 'head']],
    ];

    public const MAX_ROWS = PlacementService::MAX_BATCH;

    public const MAX_MASTER_ROWS = 500;

    private const FIELDS = ['nip' => 'nip', 'nama_lengkap' => 'full_name', 'kode_jabatan' => 'position_code', 'kode_unit' => 'unit_code', 'bulan_efektif' => 'effective_month'];

    private const LABELS = ['divisions' => 'divisi', 'units' => 'unit', 'positions' => 'jabatan'];

    /** Account role that heads a new area. */
    private const HEAD_ROLES = ['divisions' => 'kepala_divisi', 'units' => 'kepala_unit'];

    public function __construct(
        private OrganizationService $organization,
        private OrganizationRules $rules,
        private TabularUpload $reader,
    ) {}

    /**
     * Uploaded file as staff rows keyed by the template fields (each with its 1-based source line) and the master
     * rows of the XLSX sheets Divisi/Unit/Jabatan.
     *
     * @return array{rows: list<array>, masters: array<string, list<array>>}
     */
    public function read(UploadedFile $file): array
    {
        $xlsx = strtolower($file->getClientOriginalExtension()) === 'xlsx';
        ['header' => $header, 'rows' => $rows] = $this->reader->rows($file, self::MAX_ROWS, $xlsx);
        $header = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $header);
        $missing = array_diff(self::COLUMNS, $header);
        $unknown = array_diff($header, self::COLUMNS);
        if ($missing || $unknown || count($header) !== count(array_unique($header))) {
            throw new BusinessRule('IMPORT_HEADERS', 'Kolom sheet Staf harus tepat: '.implode(', ', self::COLUMNS).'. Gunakan template.', 422);
        }
        $items = [];
        foreach ($rows as $line => $cells) {
            $row = ['line' => (int) $line];
            foreach ($header as $i => $column) {
                $row[self::FIELDS[$column]] = trim((string) ($cells[$i] ?? ''));
            }
            $items[] = $row;
        }
        $masters = $xlsx ? $this->masters($this->reader->workbook($file)) : array_fill_keys(array_keys(self::MASTERS), []);
        if (! $items && ! array_filter($masters)) {
            throw new BusinessRule('IMPORT_EMPTY', 'Isi minimal 1 baris staf, atau baris baru pada sheet Divisi, Unit atau Jabatan.', 422);
        }

        return ['rows' => $items, 'masters' => $masters];
    }

    /** Per-row result with resolved references and every blocker, without writing anything. */
    public function preview(array $rows, array $masters = []): array
    {
        ['rows' => $checked, 'masters' => $masters] = $this->check($rows, $masters, false);
        $blocked = count(array_filter($checked, fn ($r) => $r['errors']));
        $masterBlocked = collect($masters)->flatten(1)->filter(fn ($r) => $r['errors'])->count();
        $new = collect($masters)->map(fn ($list) => collect($list)->where('status', 'new')->count())->all();

        return [
            'columns' => self::COLUMNS,
            'rows' => $checked,
            'masters' => $masters,
            'min_effective_month' => substr($this->rules->earliestPlacementMonth(), 0, 7),
            'summary' => ['total' => count($checked), 'ready' => count($checked) - $blocked, 'blocked' => $blocked,
                'master_blocked' => $masterBlocked, 'new' => $new],
            'valid' => ! $blocked && ! $masterBlocked && ($checked || array_sum($new) > 0),
        ];
    }

    /**
     * Creates the new masters, then every staff row as active staff with its first placement, in one transaction
     * (the caller's MutationRunner).
     */
    public function import(AccessContext $ctx, array $data): array
    {
        abort_unless($ctx->role === 'super_hc', 403);
        ['rows' => $checked, 'masters' => $masters] = $this->check($data['rows'] ?? [], $data['masters'] ?? [], true);
        $failed = collect($checked)->filter(fn ($r) => $r['errors'])->mapWithKeys(fn ($r) => [
            'rows.'.$r['line'] => array_map(fn ($m) => "Baris {$r['line']}: {$m}", $r['errors']),
        ]);
        foreach ($masters as $resource => $list) {
            $sheet = self::MASTERS[$resource]['sheet'];
            foreach ($list as $r) {
                if ($r['errors']) {
                    $failed["masters.$resource.{$r['line']}"] = array_map(fn ($m) => "Sheet {$sheet} baris {$r['line']}: {$m}", $r['errors']);
                }
            }
        }
        if ($failed->isNotEmpty()) {
            throw ValidationException::withMessages($failed->all());
        }
        $batch = ['import_id' => $data['request_id'], 'import_size' => count($checked)];
        $ids = ['divisions' => [], 'units' => [], 'positions' => []];
        // Positions, then divisions, then units: a new unit may belong to a new division of the same file.
        foreach (['positions', 'divisions', 'units'] as $resource) {
            foreach ($masters[$resource] as $r) {
                $key = mb_strtolower($r['code']);
                if ($r['status'] !== 'new') {
                    $ids[$resource][$key] = $r['id'];

                    continue;
                }
                $values = ['code' => $r['code'], 'name' => $r['name'], 'is_active' => true];
                if (isset(self::HEAD_ROLES[$resource])) {
                    $values['head_user_id'] = $r['head_user_id'];
                }
                if ($resource === 'units') {
                    $values['division_id'] = $r['division_id'] ?? $ids['divisions'][mb_strtolower($r['division_code'])];
                }
                $sheet = self::MASTERS[$resource]['sheet'];
                try {
                    $ids[$resource][$key] = $this->organization->save($ctx, $resource, null, $values, $batch)['id'];
                } catch (BusinessRule $e) {
                    throw new BusinessRule($e->errorCode, "Sheet {$sheet} baris {$r['line']} ({$r['code']}): {$e->getMessage()} Tidak ada data yang diimpor.", $e->httpStatus);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(["masters.$resource.{$r['line']}" => ["Sheet {$sheet} baris {$r['line']}: ".implode(' ', Arr::flatten($e->errors())).' Tidak ada data yang diimpor.']]);
                }
            }
        }
        $created = [];
        foreach ($checked as $row) {
            $values = [
                'nip' => $row['nip'], 'full_name' => $row['full_name'], 'is_active' => true, 'effective_from' => $row['effective_month'].'-01',
                'position_id' => $row['position_id'] ?? $ids['positions'][mb_strtolower($row['position_code'])],
                'unit_id' => $row['unit_id'] ?? $ids['units'][mb_strtolower($row['unit_code'])],
            ];
            try {
                $employee = $this->organization->save($ctx, 'employees', null, $values, $batch);
            } catch (BusinessRule $e) {
                throw new BusinessRule($e->errorCode, "Baris {$row['line']} ({$row['nip']}): {$e->getMessage()} Tidak ada staf yang diimpor.", $e->httpStatus);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(['rows.'.$row['line'] => ["Baris {$row['line']}: ".implode(' ', Arr::flatten($e->errors())).' Tidak ada staf yang diimpor.']]);
            }
            $created[] = ['id' => $employee['id'], 'line' => $row['line'], 'nip' => $employee['nip'], 'full_name' => $employee['full_name']];
        }

        return ['imported' => count($created), 'import_id' => $data['request_id'], 'employees' => $created,
            'created' => collect($masters)->map(fn ($list) => collect($list)->where('status', 'new')->count())->all()];
    }

    /**
     * Rows of the master sheets. A sheet is read when its header has the template columns (other columns are
     * ignored); a sheet without them, e.g. a reference list of an older template, is skipped.
     */
    private function masters(array $workbook): array
    {
        $out = array_fill_keys(array_keys(self::MASTERS), []);
        foreach (self::MASTERS as $resource => ['sheet' => $name, 'columns' => $columns]) {
            $sheet = collect($workbook)->first(fn ($s) => mb_strtolower(trim($s['name'])) === mb_strtolower($name) && $s['rows'] !== null);
            if (! $sheet) {
                continue;
            }
            $header = null;
            foreach ($sheet['rows'] as $line => $cells) {
                if ($header === null) {
                    $header = collect($cells)->map(fn ($c) => mb_strtolower(trim($c['value'])))->flip()->all();
                    if (array_diff(array_keys($columns), array_keys($header))) {
                        continue 2;
                    }

                    continue;
                }
                $row = ['line' => (int) $line];
                foreach ($columns as $column => $field) {
                    $cell = $cells[$header[$column]] ?? null;
                    if ($cell && in_array($cell['kind'], ['formula', 'error'], true)) {
                        throw new BusinessRule('IMPORT_FORMULA', "Sheet {$name} baris {$line}: gunakan teks, bukan formula Excel.", 422);
                    }
                    $row[$field] = trim((string) ($cell['value'] ?? ''));
                }
                if (implode('', Arr::except($row, 'line')) === '') {
                    continue;
                }
                if (count($out[$resource]) >= self::MAX_MASTER_ROWS) {
                    throw new BusinessRule('IMPORT_ROWS', 'Maksimal '.self::MAX_MASTER_ROWS." baris pada sheet {$name}.", 422);
                }
                $out[$resource][] = $row;
            }
        }

        return $out;
    }

    /**
     * A reference cell of the XLSX template: its drop-downs offer "KODE · Nama" (and "email · Nama" for head
     * accounts) so the user sees what a code stands for; only the part before " · " is the code.
     */
    private static function code(mixed $value): string
    {
        return trim(explode(' · ', trim((string) $value), 2)[0]);
    }

    /**
     * Normalizes and validates staff and master rows. With $lock the referenced masters, colliding NIPs and
     * accounts are read with FOR UPDATE so a concurrent import or edit cannot slip between the check and the insert.
     */
    private function check(array $rows, array $masters, bool $lock): array
    {
        $masters = $this->checkMasters($masters, $lock);
        $fresh = collect($masters)->map(fn ($list) => collect($list)->where('status', 'new')->keyBy(fn ($r) => mb_strtolower($r['code'])));
        $rows = collect($rows)->map(fn ($r) => [
            'line' => (int) $r['line'],
            'nip' => trim((string) ($r['nip'] ?? '')), 'full_name' => preg_replace('/\s+/u', ' ', trim((string) ($r['full_name'] ?? ''))),
            'position_code' => self::code($r['position_code'] ?? ''), 'unit_code' => self::code($r['unit_code'] ?? ''),
            'effective_month' => trim((string) ($r['effective_month'] ?? '')),
        ])->sortBy('line')->values();
        $key = fn (string $value) => mb_strtolower($value);
        $nips = $rows->pluck('nip')->filter()->unique()->values();
        $positions = DB::table('positions')->whereIn('code', $rows->pluck('position_code')->filter()->unique()->values())
            ->when($lock, fn ($q) => $q->lockForUpdate())->get(['id', 'code', 'name', 'is_active'])->keyBy(fn ($p) => $key($p->code));
        $units = DB::table('units as u')->join('divisions as d', 'd.id', '=', 'u.division_id')->whereIn('u.code', $rows->pluck('unit_code')->filter()->unique()->values())
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get(['u.id', 'u.code', 'u.name', 'u.is_active', 'u.division_id', 'd.name as division_name', 'd.is_active as division_active'])->keyBy(fn ($u) => $key($u->code));
        $employees = DB::table('employees')->whereIn('nip', $nips)->when($lock, fn ($q) => $q->lockForUpdate())->get(['nip', 'full_name'])->keyBy(fn ($e) => $key($e->nip));
        $accounts = DB::table('users')->whereIn('login_nip', $nips)->when($lock, fn ($q) => $q->lockForUpdate())->get(['login_nip', 'name'])->keyBy(fn ($u) => $key($u->login_nip));
        $closed = DB::table('assessment_cycles')->where('status', 'closed')->pluck('assessment_month')->map(fn ($m) => substr($m, 0, 7))->flip();
        $earliest = substr($this->rules->earliestPlacementMonth(), 0, 7);
        // Empty month: the oldest period still in progress, as the staff form (a month is assessed after it ends).
        $default = $earliest;
        $lines = $rows->filter(fn ($r) => $r['nip'] !== '')->groupBy(fn ($r) => $key($r['nip']))->map(fn ($group) => $group->pluck('line')->all());

        $checked = $rows->map(function ($r) use ($key, $positions, $units, $employees, $accounts, $closed, $earliest, $default, $lines, $fresh) {
            $errors = [];
            $nip = $r['nip'];
            if ($nip === '') {
                $errors[] = 'NIP wajib diisi.';
            } elseif (mb_strlen($nip) > 64 || ! preg_match('/^[^\s\p{C}]+$/u', $nip)) {
                $errors[] = 'NIP maksimal 64 karakter tanpa spasi.';
            } elseif (preg_match('/^\d+(?:[.,]\d+)?E\+?\d+$/i', $nip)) {
                $errors[] = 'NIP terbaca sebagai angka Excel. Format kolom NIP sebagai Teks lalu isi ulang.';
            } else {
                $others = array_values(array_diff($lines[$key($nip)], [$r['line']]));
                if ($others) {
                    $errors[] = 'NIP ganda dengan baris '.implode(', ', $others).'.';
                }
                if ($existing = $employees[$key($nip)] ?? null) {
                    $errors[] = "NIP sudah terdaftar atas {$existing->full_name}. Data staf lama tidak diubah.";
                }
                if ($account = $accounts[$key($nip)] ?? null) {
                    $errors[] = "NIP dipakai akun login {$account->name}. Impor hanya untuk staf tanpa akun.";
                }
            }
            if ($r['full_name'] === '') {
                $errors[] = 'Nama lengkap wajib diisi.';
            } elseif (mb_strlen($r['full_name']) > 160) {
                $errors[] = 'Nama lengkap maksimal 160 karakter.';
            }
            $position = $r['position_code'] === '' ? null : ($positions[$key($r['position_code'])] ?? null);
            $newPosition = $r['position_code'] === '' ? null : ($fresh['positions'][$key($r['position_code'])] ?? null);
            if ($r['position_code'] === '') {
                $errors[] = 'Kode jabatan wajib diisi.';
            } elseif ($newPosition) {
                if ($newPosition['errors']) {
                    $errors[] = "Jabatan baru {$r['position_code']} bermasalah di sheet Jabatan.";
                }
            } elseif (! $position) {
                $errors[] = "Kode jabatan {$r['position_code']} tidak ditemukan di aplikasi maupun sheet Jabatan.";
            } elseif (! $position->is_active) {
                $errors[] = "Jabatan {$position->name} tidak aktif.";
            }
            $unit = $r['unit_code'] === '' ? null : ($units[$key($r['unit_code'])] ?? null);
            $newUnit = $r['unit_code'] === '' ? null : ($fresh['units'][$key($r['unit_code'])] ?? null);
            if ($r['unit_code'] === '') {
                $errors[] = 'Kode unit wajib diisi.';
            } elseif ($newUnit) {
                if ($newUnit['errors']) {
                    $errors[] = "Unit baru {$r['unit_code']} bermasalah di sheet Unit.";
                }
            } elseif (! $unit) {
                $errors[] = "Kode unit {$r['unit_code']} tidak ditemukan di aplikasi maupun sheet Unit.";
            } elseif (! $unit->is_active || ! $unit->division_active) {
                $errors[] = "Unit {$unit->name} atau divisinya tidak aktif.";
            }
            $month = $r['effective_month'] === '' ? $default : $this->month($r['effective_month']);
            if ($month === null) {
                $errors[] = 'Bulan efektif harus TTTT-BB.';
            } elseif ($month < $earliest) {
                $errors[] = 'Bulan efektif paling awal '.$this->label($earliest).'.';
            } elseif (isset($closed[$month])) {
                $errors[] = 'Periode '.$this->label($month).' sudah ditutup.';
            }

            return array_merge($r, [
                'effective_month' => $month ?? $r['effective_month'],
                'position_id' => $position?->id, 'position_name' => $position?->name ?? $newPosition['name'] ?? null,
                'unit_id' => $unit?->id, 'unit_name' => $unit?->name ?? $newUnit['name'] ?? null,
                'division_name' => $unit?->division_name ?? $newUnit['division_name'] ?? null,
                'new_position' => (bool) $newPosition, 'new_unit' => (bool) $newUnit,
                'errors' => $errors,
            ]);
        })->all();

        return ['rows' => $checked, 'masters' => $masters];
    }

    /**
     * Master rows with status `existing` (code already in the application; never modified, differences are
     * reported as notes) or `new` (created on import), and their errors.
     */
    private function checkMasters(array $masters, bool $lock): array
    {
        $key = fn (string $value) => mb_strtolower($value);
        $out = [];
        $usedHeads = [];
        // Divisions before units: a new unit may belong to a new division of the same file.
        foreach (['positions', 'divisions', 'units'] as $resource) {
            $label = self::LABELS[$resource];
            $rows = collect($masters[$resource] ?? [])->map(fn ($r) => [
                'line' => (int) $r['line'],
                'code' => trim((string) ($r['code'] ?? '')),
                'name' => preg_replace('/\s+/u', ' ', trim((string) ($r['name'] ?? ''))),
            ] + ($resource === 'units' ? ['division_code' => self::code($r['division_code'] ?? '')] : [])
              + (isset(self::HEAD_ROLES[$resource]) ? ['head' => self::code($r['head'] ?? '')] : []))->sortBy('line')->values();
            $existing = $this->existing($resource, $rows->pluck('code')->filter()->unique()->values(), $lock);
            $lines = $rows->filter(fn ($r) => $r['code'] !== '')->groupBy(fn ($r) => $key($r['code']))->map(fn ($g) => $g->pluck('line')->all());
            $divisions = $resource === 'units' ? $this->existing('divisions', $rows->pluck('division_code')->filter()->unique()->values(), $lock) : collect();
            $newDivisions = $resource === 'units' ? collect($out['divisions'])->where('status', 'new')->keyBy(fn ($r) => $key($r['code'])) : collect();
            $heads = isset(self::HEAD_ROLES[$resource]) ? $this->heads($rows->pluck('head')->filter()->unique()->values(), $lock) : collect();
            $out[$resource] = $rows->map(function ($r) use ($resource, $label, $key, $existing, $lines, $divisions, $newDivisions, $heads, &$usedHeads) {
                $errors = [];
                $notes = [];
                $found = $r['code'] === '' ? null : ($existing[$key($r['code'])] ?? null);
                if ($r['code'] === '') {
                    $errors[] = "Kode {$label} wajib diisi.";
                } elseif (! preg_match('/^[A-Za-z0-9._-]{1,32}$/', $r['code'])) {
                    $errors[] = 'Kode maksimal 32 karakter: huruf, angka, titik, garis bawah atau tanda hubung, tanpa spasi.';
                } elseif (count($lines[$key($r['code'])]) > 1) {
                    $errors[] = 'Kode ganda dengan baris '.implode(', ', array_diff($lines[$key($r['code'])], [$r['line']])).'.';
                }
                if ($found) {
                    if ($r['name'] !== '' && $key($r['name']) !== $key($found->name)) {
                        $notes[] = "Nama di aplikasi: {$found->name}. Data aplikasi tidak diubah.";
                    }
                    if (! $found->is_active) {
                        $notes[] = 'Nonaktif di aplikasi.';
                    }

                    return $r + ['status' => 'existing', 'id' => $found->id, 'name' => $found->name, 'division_name' => $found->division_name ?? null,
                        'errors' => $errors, 'notes' => $notes];
                }
                if ($resource === 'positions') {
                    $errors[] = 'Jabatan tetap: gunakan kode '.implode(' atau ', array_keys(Positions::FIXED)).'. Jabatan baru tidak dapat dibuat.';
                } elseif ($r['name'] === '') {
                    $errors[] = "Nama {$label} wajib diisi.";
                } elseif (mb_strlen($r['name']) > 190) {
                    $errors[] = 'Nama maksimal 190 karakter.';
                }
                $divisionId = null;
                $divisionName = null;
                if ($resource === 'units') {
                    $division = $r['division_code'] === '' ? null : ($divisions[$key($r['division_code'])] ?? null);
                    $newDivision = $r['division_code'] === '' ? null : ($newDivisions[$key($r['division_code'])] ?? null);
                    if ($r['division_code'] === '') {
                        $errors[] = 'Kode divisi wajib diisi untuk unit baru.';
                    } elseif ($newDivision) {
                        $divisionName = $newDivision['name'];
                        if ($newDivision['errors']) {
                            $errors[] = "Divisi baru {$r['division_code']} bermasalah di sheet Divisi.";
                        }
                    } elseif (! $division) {
                        $errors[] = "Kode divisi {$r['division_code']} tidak ditemukan di aplikasi maupun sheet Divisi.";
                    } elseif (! $division->is_active) {
                        $errors[] = "Divisi {$division->name} tidak aktif.";
                    } else {
                        $divisionId = $division->id;
                        $divisionName = $division->name;
                    }
                }

                $head = null;
                if (isset(self::HEAD_ROLES[$resource])) {
                    $head = $r['head'] === '' ? null : ($heads[$key($r['head'])] ?? null);
                    if ($r['head'] === '') {
                        $errors[] = "Akun kepala wajib diisi untuk {$label} baru (NIP login atau email akun).";
                    } elseif (! $head) {
                        $errors[] = "Akun kepala {$r['head']} tidak ditemukan.";
                    } elseif (! $head->is_active || $head->role_key !== self::HEAD_ROLES[$resource]) {
                        $errors[] = "Akun {$head->name} harus aktif dengan role ".($resource === 'units' ? 'Kepala Unit/Ruang' : 'Kepala Divisi').'.';
                    } elseif ($head->assigned) {
                        $errors[] = "Akun {$head->name} sudah menjadi kepala area lain.";
                    } elseif (isset($usedHeads[$head->id])) {
                        $errors[] = "Akun {$head->name} sudah dipakai sebagai kepala di baris lain.";
                    } else {
                        $usedHeads[$head->id] = true;
                    }
                }

                return $r + ['status' => 'new', 'id' => null, 'division_id' => $divisionId, 'division_name' => $divisionName,
                    'head_user_id' => $head?->id, 'head_name' => $head?->name, 'errors' => $errors, 'notes' => $notes];
            })->all();
        }

        return $out;
    }

    /**
     * Accounts named as heads, keyed by lowercase login NIP and email, with whether they already head an area.
     */
    private function heads(Collection $logins, bool $lock): Collection
    {
        if ($logins->isEmpty()) {
            return collect();
        }
        $lower = $logins->map(fn ($v) => mb_strtolower($v))->all();
        $users = DB::table('users as u')->where(fn ($q) => $q->whereIn(DB::raw('LOWER(u.login_nip)'), $lower)->orWhereIn(DB::raw('LOWER(u.email)'), $lower))
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->selectRaw('u.id, u.name, u.login_nip, u.email, u.role_key, u.is_active, EXISTS(SELECT 1 FROM scope_assignments s WHERE s.user_id = u.id AND s.revoked_at IS NULL) as assigned')
            ->get();

        return $users->flatMap(fn ($u) => array_filter([mb_strtolower((string) $u->login_nip) => $u, mb_strtolower((string) $u->email) => $u], fn ($k) => $k !== '', ARRAY_FILTER_USE_KEY));
    }

    /** Masters of a resource by code (keyed lowercase), units with their division name. */
    private function existing(string $resource, Collection $codes, bool $lock): Collection
    {
        if ($codes->isEmpty()) {
            return collect();
        }
        $q = $resource === 'units'
            ? DB::table('units as u')->join('divisions as d', 'd.id', '=', 'u.division_id')->whereIn('u.code', $codes)
                ->select('u.id', 'u.code', 'u.name', 'u.is_active', 'd.name as division_name')
            : DB::table($resource)->whereIn('code', $codes)->select('id', 'code', 'name', 'is_active');

        return $q->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy(fn ($r) => mb_strtolower($r->code));
    }

    /** "YYYY-MM", or a first-of-month date as typed or stored by spreadsheets; anything else is rejected. */
    private function month(string $value): ?string
    {
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/D', $value, $m)) {
            return "{$m[1]}-{$m[2]}";
        }
        $date = TabularUpload::date($value);

        return $date !== null && str_ends_with($date, '-01') && $date >= '2000-01-01' && $date <= '2099-12-01' ? substr($date, 0, 7) : null;
    }

    private function label(string $month): string
    {
        return CarbonImmutable::parse($month.'-01')->locale('id')->translatedFormat('F Y');
    }
}

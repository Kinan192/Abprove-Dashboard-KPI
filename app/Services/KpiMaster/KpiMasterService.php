<?php

namespace App\Services\KpiMaster;

use App\Exceptions\BusinessRule;
use App\Models\AssessmentCycle;
use App\Models\KpiTemplate;
use App\Queries\ScopedRecords;
use App\Services\Assessment\AssessmentService;
use App\Services\Assessment\DeadlinePolicy;
use App\Services\Audit\AuditWriter;
use App\Services\IdentityAccess\AccessContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Period save and close for the KPI & Periode workspace (IntegratedKpiWorkspace) and the period close endpoint. */
class KpiMasterService
{
    public function __construct(private AuditWriter $audit, private ScopedRecords $records) {}

    private function readyForCycle(AccessContext $ctx, string $month): void
    {
        if (AssessmentCycle::where('assessment_month', $month)->where('workspace_managed', true)->exists()) {
            $published = DB::table('kpi_workspace_publications as p')->join('kpi_templates as t', 't.id', '=', 'p.template_id')
                ->where('p.assessment_month', $month)->get(['p.person_key', 't.scope_level', 't.scope_key'])->keyBy('person_key');
            $staff = $this->records->members($ctx, false, $month)->pluck('e.id');
            $missing = $staff->reject(fn ($id) => isset($published['staff-'.$id]))->count();
            if ($staff->isEmpty() || $missing) {
                throw new BusinessRule('SETUP_INCOMPLETE', $staff->isEmpty() ? 'Belum ada staf aktif pada bulan ini.' : "{$missing} dari {$staff->count()} staf belum memiliki pola KPI dengan total bobot 100%. Terapkan pola sebelum membuka periode.", 422);
            }
            $units = $published->where('scope_level', 'unit')->pluck('scope_key')->map(fn ($id) => (int) $id)->unique();
            $divisions = $published->where('scope_level', 'division')->pluck('scope_key')->merge(DB::table('units')->whereIn('id', $units)->pluck('division_id'))->map(fn ($id) => (int) $id)->unique();
            $heads = DB::table('scope_assignments as s')->join('users as u', 'u.id', '=', 's.user_id')->whereNull('s.revoked_at')->where('u.is_active', true)->whereColumn('u.role_key', 's.role_key')
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('s.role_key', 'kepala_unit')->whereIn('s.unit_id', $units))->orWhere(fn ($q) => $q->where('s.role_key', 'kepala_divisi')->whereIn('s.division_id', $divisions)))
                ->get(['s.role_key', 's.unit_id', 's.division_id']);
            $areas = DB::table('units')->whereIn('id', $units->diff($heads->where('role_key', 'kepala_unit')->pluck('unit_id')->map(fn ($id) => (int) $id)))->pluck('name')
                ->merge(DB::table('divisions')->whereIn('id', $divisions->diff($heads->where('role_key', 'kepala_divisi')->pluck('division_id')->map(fn ($id) => (int) $id)))->pluck('name'));
            if ($areas->isNotEmpty()) {
                throw new BusinessRule('SETUP_INCOMPLETE', 'Lengkapi Kepala Unit/Ruang atau Kepala Divisi aktif untuk: '.$areas->take(10)->implode(', ').'.', 422);
            }

            return;
        }
        $units = DB::table('units')->where('is_active', true)->orderBy('id')->lockForUpdate()->get();
        $divisions = DB::table('divisions')->where('is_active', true)->orderBy('id')->lockForUpdate()->get();
        if ($units->isEmpty() || $divisions->isEmpty()) {
            throw new BusinessRule('SETUP_INCOMPLETE', 'Lengkapi divisi dan unit sebelum membuka periode.', 422);
        }
        foreach (['unit' => $units, 'division' => $divisions] as $level => $areas) {
            foreach ($areas as $area) {
                $head = DB::table('scope_assignments as s')->join('users as u', 'u.id', '=', 's.user_id')->where($level === 'unit' ? 's.unit_id' : 's.division_id', $area->id)->whereNull('s.revoked_at')->where('s.role_key', $level === 'unit' ? 'kepala_unit' : 'kepala_divisi')->where('u.is_active', true)->whereColumn('u.role_key', 's.role_key')->exists();
                $count = KpiTemplate::where('scope_level', $level)->where('scope_key', $area->id)->whereNull('workspace_hash')->whereNotNull('sealed_at')->where('effective_from', '<=', $month)->where(fn ($q) => $q->whereNull('effective_until')->orWhere('effective_until', '>=', $month))->count();
                if (! $head || $count !== 1) {
                    throw new BusinessRule('SETUP_INCOMPLETE', 'Lengkapi kepala aktif dan KPI untuk '.$area->name, 422);
                }
            }
        }
    }

    public function cycle(AccessContext $ctx, ?int $id, array $data): array
    {
        Validator::make($data, ['assessment_month' => [Rule::unique('assessment_cycles')->ignore($id)]])->validate();
        $cycle = $id ? AssessmentCycle::whereKey($id)->lockForUpdate()->firstOrFail() : new AssessmentCycle;
        if ($id && DB::table('assessments')->where('cycle_id', $id)->exists()) {
            throw new BusinessRule('CYCLE_IN_USE', 'Jadwal dan kategori periode yang sudah digunakan tidak dapat diubah. Penutupan tersedia terpisah.');
        }
        if ($id && $cycle->status === 'closed') {
            throw new BusinessRule('CYCLE_CLOSED', 'Periode ditutup tidak dibuka ulang.');
        }
        if ($data['status'] === 'open') {
            $this->readyForCycle($ctx, $data['assessment_month']);
        }
        $categories = collect($data['categories'])->sort(fn ($a, $b) => bccomp((string) $a['lower_bound'], (string) $b['lower_bound'], 6))->values();
        $expected = '0';
        foreach ($categories as $i => $c) {
            if ($expected === null || bccomp((string) $c['lower_bound'], $expected, 6) !== 0) {
                throw new BusinessRule('INVALID_CATEGORIES', 'Kategori harus berurutan tanpa celah atau tumpang tindih, mulai dari 0.', 422);
            }
            if ($c['upper_bound'] !== null && bccomp((string) $c['upper_bound'], (string) $c['lower_bound'], 6) <= 0) {
                throw new BusinessRule('INVALID_CATEGORIES', 'Batas atas harus lebih besar dari batas bawah.', 422);
            }
            $expected = $c['upper_bound'] === null ? null : (string) $c['upper_bound'];
        }
        if ($expected !== null) {
            throw new BusinessRule('INVALID_CATEGORIES', 'Kategori terakhir harus mempunyai upper_bound null agar nilai 100 tercakup.', 422);
        }
        $before = $id ? $cycle->toArray() : null;
        $values = Arr::only($data, ['assessment_month', 'opens_at', 'submission_due_at', 'approval_due_at', 'closes_at', 'status']);
        foreach (['opens_at', 'submission_due_at', 'approval_due_at', 'closes_at'] as $field) {
            $values[$field] = CarbonImmutable::parse($values[$field])->utc();
        }
        $cycle->fill($values);
        if (! $id) {
            $cycle->created_by = $ctx->userId;
        }
        $cycle->save();
        DB::table('cycle_categories')->where('cycle_id', $cycle->id)->delete();
        foreach ($categories as $i => $c) {
            DB::table('cycle_categories')->insert($c + ['cycle_id' => $cycle->id, 'sort_order' => $i + 1]);
        }
        $result = $this->cycleDetail($cycle->id);
        $this->audit->record($ctx, 'assessment_cycle', $cycle->id, 'cycle.saved', $before, $result);

        return $result;
    }

    /**
     * Closes a period. Not allowed while an approved deadline extension still runs. Submissions waiting for the
     * division head are finalised automatically; returned and never-filled assessments stay unfinished and read
     * as "Tidak dinilai" (excluded from averages). Pending extension requests expire.
     */
    public function close(AccessContext $ctx, int $id): array
    {
        $cycle = AssessmentCycle::whereKey($id)->lockForUpdate()->firstOrFail();
        if ($cycle->status === 'closed') {
            throw new BusinessRule('CYCLE_CLOSED', 'Periode sudah ditutup.', 422);
        }
        $running = app(DeadlinePolicy::class)->lastExtension($id);
        if ($running && $running->isFuture()) {
            throw new BusinessRule('EXTENSION_RUNNING', 'Masih ada perpanjangan tenggat yang berjalan sampai '.$running->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y H.i').' WIB.', 422);
        }
        $before = $cycle->toArray();
        $finalized = app(AssessmentService::class)->autoFinalize($ctx, $id);
        $expired = DB::table('deadline_extensions')->where('cycle_id', $id)->where('status', 'pending')->update([
            'status' => 'expired', 'decided_by' => $ctx->userId, 'decided_at' => now(), 'decision_note' => 'Periode ditutup sebelum diputuskan.',
            'decider_name_snapshot' => DB::table('users')->where('id', $ctx->userId)->value('name'),
        ]);
        $cycle->status = 'closed';
        $cycle->save();
        $result = $this->cycleDetail($id) + ['auto_finalized' => $finalized, 'expired_requests' => $expired];
        $this->audit->record($ctx, 'assessment_cycle', $id, 'cycle.closed', $before, $result);

        return $result;
    }

    public function cycleDetail(int $id): array
    {
        $data = AssessmentCycle::findOrFail($id)->toArray();
        $data['categories'] = DB::table('cycle_categories')->where('cycle_id', $id)->orderBy('sort_order')->get()->toArray();

        return $data;
    }
}

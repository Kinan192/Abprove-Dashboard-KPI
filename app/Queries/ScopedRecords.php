<?php

namespace App\Queries;

use App\Models\Assessment;
use App\Services\IdentityAccess\AccessContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ScopedRecords
{
    public function assessments(AccessContext $ctx)
    {
        $q = Assessment::query();
        if ($ctx->role === 'kepala_unit') {
            return $q->where('assessment_kind', 'member')->where('unit_id', $ctx->unitId);
        }
        if ($ctx->role === 'kepala_divisi') {
            return $q->where('division_id', $ctx->divisionId);
        }

        return $q;
    }

    public function members(AccessContext $ctx, bool $heads = false, ?string $month = null)
    {
        $month ??= now('Asia/Jakarta')->startOfMonth()->format('Y-m-d');
        if ($heads) {
            $end = CarbonImmutable::parse($month, 'Asia/Jakarta')->addMonth()->utc()->format('Y-m-d H:i:s.u');
            $q = DB::table('users as e')->join('scope_assignments as h', 'h.user_id', '=', 'e.id')
                ->join('units as u', 'u.id', '=', 'h.unit_id')->join('divisions as d', 'd.id', '=', 'u.division_id')
                ->where('h.role_key', 'kepala_unit')->where('h.assigned_at', '<', $end)
                ->where(fn ($q) => $q->whereNull('h.revoked_at')->orWhere('h.revoked_at', '>=', $end))
                ->where('e.is_active', true)->where('u.is_active', true)->where('d.is_active', true)
                ->selectRaw("e.id,e.name as full_name,e.login_nip as nip,NULL as position_id,NULL as placement_id,h.id as head_assignment_id,u.id as unit_id,d.id as division_id,u.name as unit_name,d.name as division_name,'Kepala Unit/Ruang' as position_name");
            if ($ctx->role === 'kepala_unit') {
                $q->whereRaw('1=0');
            }
        } else {
            $q = DB::table('employees as e')->join('employee_placements as p', 'p.employee_id', '=', 'e.id')
                ->join('units as u', 'u.id', '=', 'p.unit_id')->join('divisions as d', 'd.id', '=', 'p.division_id')
                ->join('positions as j', 'j.id', '=', 'e.position_id')->where('p.effective_from', '<=', $month)
                ->where(fn ($q) => $q->whereNull('p.effective_until')->orWhere('p.effective_until', '>=', $month))
                ->where('e.is_active', true)->where('u.is_active', true)->where('d.is_active', true)->where('j.is_active', true)
                ->selectRaw('e.id,e.full_name,e.nip,e.position_id,p.id as placement_id,NULL as head_assignment_id,u.id as unit_id,d.id as division_id,u.name as unit_name,d.name as division_name,j.name as position_name');
        }
        if ($ctx->role === 'kepala_unit') {
            $q->where('u.id', $ctx->unitId);
        }
        if ($ctx->role === 'kepala_divisi') {
            $q->where('d.id', $ctx->divisionId);
        }

        return $q;
    }

    /**
     * Subjects to assess in a month: members(), where a Kepala Unit/Ruang of a workspace-managed month counts only
     * with a KPI pattern published for them. A head without a pattern cannot be scored, so it is neither
     * "Belum diisi" work nor "Tidak dinilai" once the period closes. Staff are unaffected: opening a period
     * already requires every staff member to have a complete pattern.
     */
    public function subjects(AccessContext $ctx, bool $heads = false, ?string $month = null)
    {
        $month = substr($month ?? now('Asia/Jakarta')->startOfMonth()->format('Y-m-d'), 0, 10);
        $q = $this->members($ctx, $heads, $month);
        if ($heads && DB::table('assessment_cycles')->where('assessment_month', $month)->value('workspace_managed')) {
            $q->whereExists(fn ($p) => $p->selectRaw('1')->from('kpi_workspace_publications as wp')
                ->where('wp.assessment_month', $month)->whereNotNull('wp.template_id')
                ->whereRaw("wp.person_key = CONCAT('head-', e.id)"));
        }

        return $q;
    }

    public function units(AccessContext $ctx)
    {
        return DB::table('units')->when($ctx->role === 'kepala_unit', fn ($q) => $q->where('id', $ctx->unitId))
            ->when($ctx->role === 'kepala_divisi', fn ($q) => $q->where('division_id', $ctx->divisionId));
    }

    public function kpiUnits(AccessContext $ctx)
    {
        return DB::table('units')->when($ctx->role !== 'super_hc', fn ($q) => $q->where('division_id', $ctx->divisionId));
    }
}

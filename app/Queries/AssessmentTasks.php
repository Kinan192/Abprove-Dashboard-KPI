<?php

namespace App\Queries;

use App\Services\IdentityAccess\AccessContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Notifications and navigation counts of one cycle, computed in SQL. Every row has a category:
 *  - action   : needs this account's decision or attention now (returned sheet for the unit head, submission
 *               waiting for the division head, extension request for Super HC, extension decision or granted
 *               extension for the unit/division head, Final assessment whose scores the division head corrected
 *               for the unit head). Shown one by one and counted on the bell.
 *  - reminder : this account's own scoring not started yet. Shown as one line per group, one bell count per group.
 *  - monitor  : Super HC overview of the organisation's progress. Shown as group totals, never on the bell.
 */
class AssessmentTasks
{
    public const FILTERS = ['all', 'unread', 'action', 'reminder', 'monitor'];

    public function __construct(private ScopedRecords $records) {}

    /** The cycle row the task queries work on (id and month); null when it does not exist. */
    public function cycle(int $id): ?object
    {
        return DB::table('assessment_cycles')->select('id', 'assessment_month')->where('id', $id)->first();
    }

    /** Page of notifications, newest first within action, reminder, monitor; read flags hydrated only for the page. */
    public function page(AccessContext $ctx, object $cycle, int $perPage, int $page = 1, string $filter = 'all'): LengthAwarePaginator
    {
        $q = $this->ordered($ctx, $cycle);
        if ($filter === 'unread') {
            $q->whereNotIn('notification_key', $this->readKeys($ctx, $cycle));
        } elseif ($filter !== 'all') {
            $q->where('category', $filter);
        }
        $paginator = $q->paginate($perPage, ['*'], 'page', $page);
        $paginator->setCollection($this->present($ctx, $cycle, $paginator->getCollection()));

        return $paginator;
    }

    /**
     * Bell and popup: the newest action items, totals per category/status/kind (with unread counts) and the bell
     * count (unread action items plus one per reminder group with something unread).
     */
    public function summary(AccessContext $ctx, object $cycle, int $limit): array
    {
        $groups = DB::query()->fromSub($this->query($ctx, $cycle), 't')
            ->leftJoinSub($this->readKeys($ctx, $cycle), 'r', 'r.notification_key', '=', 't.notification_key')
            ->selectRaw('t.category, t.status, t.kind, COUNT(*) as total, SUM(r.notification_key IS NULL) as unread')
            ->groupBy('t.category', 't.status', 't.kind')->get()
            ->map(fn ($g) => ['category' => $g->category, 'status' => $g->status, 'kind' => $g->kind, 'total' => (int) $g->total, 'unread' => (int) $g->unread]);
        $action = $groups->where('category', 'action');
        $items = $action->sum('total') ? $this->ordered($ctx, $cycle)->where('category', 'action')->limit($limit)->get() : collect();

        return [
            'items' => $this->present($ctx, $cycle, $items)->all(),
            'groups' => $groups->values()->all(),
            'total' => $groups->sum('total'),
            'important' => $action->sum('total'),
            'unread' => $action->sum('unread') + $groups->where('category', 'reminder')->where('unread', '>', 0)->count(),
        ];
    }

    /** @return list<string> */
    public function keys(AccessContext $ctx, object $cycle, ?string $category = null): array
    {
        return DB::query()->fromSub($this->query($ctx, $cycle), 't')->when($category, fn ($q) => $q->where('category', $category))
            ->pluck('notification_key')->all();
    }

    /** @param list<string> $keys */
    public function contains(AccessContext $ctx, object $cycle, array $keys): bool
    {
        return DB::query()->fromSub($this->query($ctx, $cycle), 't')->whereIn('notification_key', $keys)->count() === count($keys);
    }

    /** Navigation badges: KU nilai/pengajuan, KD persetujuan, Super HC rekap and pending extension requests. */
    public function navCounts(AccessContext $ctx, object $cycle): array
    {
        $statuses = $this->records->assessments($ctx)->toBase()->where('cycle_id', $cycle->id)
            ->when($ctx->role === 'kepala_divisi', fn ($q) => $q->where('assessment_kind', 'member'))
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return match ($ctx->role) {
            'kepala_unit' => [
                'nilai' => $this->notStarted($ctx, $cycle, false)->count() + (int) ($statuses['returned'] ?? 0),
                'pengajuan' => (int) ($statuses['returned'] ?? 0),
            ],
            'kepala_divisi' => ['persetujuan' => (int) ($statuses['submitted'] ?? 0)],
            default => ['rekap' => (int) ($statuses['final'] ?? 0),
                'perpanjangan' => DB::table('deadline_extensions')->where('cycle_id', $cycle->id)->where('status', 'pending')->count()],
        };
    }

    /** Action first, then reminders, then monitoring; newest first, rows without a time last. */
    private function ordered(AccessContext $ctx, object $cycle): Builder
    {
        return DB::query()->fromSub($this->query($ctx, $cycle), 't')->orderBy('priority')
            ->orderByRaw('at IS NULL')->orderByDesc('at')->orderBy('name')->orderBy('notification_key');
    }

    /** Union of assessments, scoring not started (NOT EXISTS) and deadline extensions of the cycle. */
    private function query(AccessContext $ctx, object $cycle): Builder
    {
        $hc = $ctx->role === 'super_hc';
        $statuses = match ($ctx->role) {
            'kepala_unit' => ['returned'],
            'kepala_divisi' => ['submitted'],
            default => ['submitted', 'returned'],
        };
        [$category, $priority] = $hc ? ['monitor', 2] : ['action', 0];
        $query = $this->records->assessments($ctx)->toBase()->where('cycle_id', $cycle->id)->whereIn('status', $statuses)
            ->when($ctx->role === 'kepala_divisi', fn ($q) => $q->where('assessment_kind', 'member'))
            ->selectRaw("CONCAT('assessment:', id, ':', lock_version, ':', status) as notification_key, id as assessment_id,
                CONCAT(IF(assessment_kind = 'member', 'EMP-', 'HEAD-'), IF(assessment_kind = 'member', employee_id, subject_user_id)) as person_id,
                employee_name_snapshot as name, status, assessment_kind as kind, $priority as priority, '$category' as category,
                COALESCE(updated_at, submitted_at) as at, unit_name_snapshot as detail, NULL as due");
        $kinds = match ($ctx->role) {
            'kepala_unit' => [false],
            'kepala_divisi' => [true],
            default => [false, true],
        };
        [$category, $priority] = $hc ? ['monitor', 2] : ['reminder', 1];
        foreach ($kinds as $head) {
            $prefix = $head ? 'head' : 'member';
            $query->unionAll($this->notStarted($ctx, $cycle, $head)->select(
                DB::raw("CONCAT('$prefix:', e.id, ':', ".(int) $cycle->id.", ':not_started') as notification_key"),
                DB::raw('NULL as assessment_id'),
                DB::raw("CONCAT('".($head ? 'HEAD-' : 'EMP-')."', e.id) as person_id"),
                DB::raw(($head ? 'e.name' : 'e.full_name').' as name'),
                DB::raw("'not_started' as status"),
                DB::raw("'".($head ? 'unit_head' : 'member')."' as kind"),
                DB::raw("$priority as priority"),
                DB::raw("'$category' as category"),
                DB::raw('NULL as at'),
                DB::raw('u.name as detail'),
                DB::raw('NULL as due'),
            ));
        }

        if ($ctx->role === 'kepala_unit') {
            $query->unionAll($this->corrected($ctx, $cycle));
        }

        return $query->unionAll($this->extensions($ctx, $cycle));
    }

    /**
     * Unit head: staff assessments that became Final with at least one score corrected by the division head
     * (on approval or kept until the period closed), so the unit head learns the proposal was changed.
     */
    private function corrected(AccessContext $ctx, object $cycle): Builder
    {
        return $this->records->assessments($ctx)->toBase()->where('cycle_id', $cycle->id)->where('status', 'final')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('assessment_items as ri')
                ->whereColumn('ri.assessment_id', 'assessments.id')->whereNotNull('ri.reviewed_score'))
            ->selectRaw("CONCAT('corrected:', id, ':', lock_version) as notification_key, id as assessment_id,
                CONCAT('EMP-', employee_id) as person_id, employee_name_snapshot as name, 'corrected' as status,
                assessment_kind as kind, 0 as priority, 'action' as category, finalized_at as at,
                unit_name_snapshot as detail, NULL as due");
    }

    /**
     * Super HC: requests waiting for a decision. Unit/division head: decisions on their own requests and
     * extensions granted to their area (or the whole organisation).
     */
    private function extensions(AccessContext $ctx, object $cycle): Builder
    {
        // deadline_extensions text columns use another collation than the domain tables (MySQL refuses to UNION
        // them), so the status is selected as a literal and names come from users/units/divisions.
        $status = "CASE x.status WHEN 'pending' THEN 'pending' WHEN 'approved' THEN 'approved' ELSE 'rejected' END";
        $q = DB::table('deadline_extensions as x')->leftJoin('units as xu', 'xu.id', '=', 'x.unit_id')
            ->leftJoin('divisions as xd', 'xd.id', '=', 'x.division_id')->leftJoin('users as xr', 'xr.id', '=', 'x.requested_by')
            ->leftJoin('users as xh', 'xh.id', '=', 'x.decided_by')->where('x.cycle_id', $cycle->id)
            ->selectRaw("CONCAT('extension:', x.id, ':', $status) as notification_key, NULL as assessment_id, NULL as person_id,
                COALESCE(xr.name, xh.name, 'Super HC') as name, $status as status, 'extension' as kind, 0 as priority,
                'action' as category, COALESCE(x.decided_at, x.created_at) as at, COALESCE(xu.name, xd.name, 'Seluruh organisasi') as detail,
                x.due_at as due");
        if ($ctx->role === 'super_hc') {
            return $q->where('x.status', 'pending');
        }
        $area = fn ($q) => $ctx->role === 'kepala_unit'
            ? $q->where('x.role_key', 'kepala_unit')->where('x.unit_id', $ctx->unitId)
            : $q->where('x.role_key', 'kepala_divisi')->where('x.division_id', $ctx->divisionId);

        return $q->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('x.requested_by', $ctx->userId)->whereIn('x.status', ['approved', 'rejected']))
            ->orWhere(fn ($q) => $q->whereNull('x.requested_by')->where('x.status', 'approved')
                ->where(fn ($q) => $q->where($area)->orWhere('x.role_key', 'all'))));
    }

    private function notStarted(AccessContext $ctx, object $cycle, bool $head): Builder
    {
        $month = substr((string) $cycle->assessment_month, 0, 10);

        return $this->records->subjects($ctx, $head, $month)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('assessments as a')
            ->whereColumn($head ? 'a.subject_user_id' : 'a.employee_id', 'e.id')->where('a.cycle_id', $cycle->id));
    }

    private function readKeys(AccessContext $ctx, object $cycle): Builder
    {
        return DB::table('notification_reads')->select('notification_key')->where('user_id', $ctx->userId)->where('cycle_id', $cycle->id);
    }

    private function present(AccessContext $ctx, object $cycle, Collection $rows): Collection
    {
        $read = $rows->isEmpty() ? collect() : $this->readKeys($ctx, $cycle)->whereIn('notification_key', $rows->pluck('notification_key'))->pluck('notification_key')->flip();
        $utc = fn ($value) => $value === null ? null : CarbonImmutable::parse($value, 'UTC')->format('Y-m-d\TH:i:s\Z');

        return $rows->map(fn ($row) => ['key' => $row->notification_key, 'assessment_id' => $row->assessment_id === null ? null : (int) $row->assessment_id,
            'person_id' => $row->person_id, 'name' => $row->name, 'status' => $row->status, 'kind' => $row->kind, 'category' => $row->category,
            'at' => $utc($row->at), 'detail' => $row->detail, 'due' => $utc($row->due), 'read' => $read->has($row->notification_key)])->values();
    }
}

<?php

namespace App\Services\Assessment;

use App\Exceptions\BusinessRule;
use App\Queries\ScopedRecords;
use App\Services\IdentityAccess\AccessContext;
use Illuminate\Support\Facades\DB;

/**
 * Unsent scoring work saved automatically per scorer (table assessment_drafts), so moving to another person keeps
 * what was typed. A draft is the author's own working copy: it is not an assessment, carries no status and never
 * reaches history, audit or reports. The payload is kept as typed (raw field text); the real validation happens
 * when the sheet is sent or the decision made.
 *
 * Payload, keyed by source KPI item id:
 *  - score  : {items: {id: {score, inputs: {variable_x: text}}}, positive, negative}
 *  - review : {items: {id: {score, note, flag}}, reason, mode, scope}
 */
class AssessmentDrafts
{
    private const PERSON = ['member' => 'EMP-', 'unit_head' => 'HEAD-'];

    public function __construct(private ScopedRecords $records) {}

    /** The author's drafts in open periods, as the client's person ids and period keys. */
    public function forUser(AccessContext $ctx): array
    {
        if (! in_array($ctx->role, ['kepala_unit', 'kepala_divisi'], true)) {
            return [];
        }

        return DB::table('assessment_drafts as d')->join('assessment_cycles as c', 'c.id', '=', 'd.cycle_id')
            ->where('d.user_id', $ctx->userId)->where('c.status', 'open')
            ->orderBy('d.id')->get(['d.draft_kind', 'd.subject_kind', 'd.subject_id', 'd.payload', 'd.updated_at', 'c.assessment_month'])
            ->map(fn ($d) => ['kind' => $d->draft_kind, 'person' => self::PERSON[$d->subject_kind].$d->subject_id,
                'cycle' => substr($d->assessment_month, 0, 7), 'payload' => json_decode($d->payload, true), 'updatedAt' => $d->updated_at])
            ->all();
    }

    /**
     * Saves the draft of one person-period after checking the person is the author's to score (score) or a staff
     * submission waiting for the author's decision (review).
     */
    public function save(AccessContext $ctx, array $d): void
    {
        [$cycle, $subjectKind] = $this->authorize($ctx, $d);
        $payload = ['items' => $this->items($d['payload']['items'] ?? [], $d['kind'])];
        // A cleared text field arrives as null (empty strings are converted) and must stay cleared.
        foreach (['positive', 'negative', 'reason', 'mode', 'scope'] as $key) {
            if (array_key_exists($key, $d['payload'])) {
                $payload[$key] = $d['payload'][$key] ?? '';
            }
        }
        DB::table('assessment_drafts')->upsert([[
            'user_id' => $ctx->userId, 'cycle_id' => $cycle->id, 'draft_kind' => $d['kind'], 'subject_kind' => $subjectKind,
            'subject_id' => $d['subject_id'], 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'updated_at' => now(),
        ]], ['user_id', 'cycle_id', 'draft_kind', 'subject_kind', 'subject_id'], ['payload', 'updated_at']);
    }

    /** Removes the author's own draft ("Buang draft"); a missing draft is not an error. */
    public function remove(AccessContext $ctx, array $d): void
    {
        DB::table('assessment_drafts')->where('user_id', $ctx->userId)->where('cycle_id', $d['cycle_id'])
            ->where('draft_kind', $d['kind'])->where('subject_kind', $this->subjectKind($ctx, $d['kind']))
            ->where('subject_id', $d['subject_id'])->delete();
    }

    /**
     * Drops every scorer's drafts of a person-period once the work they held is done: the sheet was sent (score)
     * or the submission was decided, corrected, withdrawn or replaced (review). Runs inside that mutation.
     */
    public static function discard(int $cycleId, string $subjectKind, int $subjectId, array $kinds): void
    {
        DB::table('assessment_drafts')->where('cycle_id', $cycleId)->where('subject_kind', $subjectKind)
            ->where('subject_id', $subjectId)->whereIn('draft_kind', $kinds)->delete();
    }

    private function authorize(AccessContext $ctx, array $d): array
    {
        $subjectKind = $this->subjectKind($ctx, $d['kind']);
        $cycle = DB::table('assessment_cycles')->where('id', $d['cycle_id'])->first(['id', 'assessment_month', 'status']);
        abort_unless($cycle, 404);
        if ($cycle->status !== 'open') {
            throw new BusinessRule('CYCLE_NOT_WRITABLE', 'Periode belum dibuka atau sudah ditutup.');
        }
        if ($d['kind'] === 'review') {
            $visible = $this->records->assessments($ctx)->where('cycle_id', $cycle->id)->where('assessment_kind', 'member')
                ->where('employee_id', $d['subject_id'])->where('status', 'submitted')->exists();
            abort_unless($visible, 404);
        } else {
            $heads = $subjectKind === 'unit_head';
            abort_if($heads && (int) $d['subject_id'] === $ctx->userId, 403, 'Tidak dapat menilai diri sendiri.');
            abort_unless($this->records->members($ctx, $heads, $cycle->assessment_month)->where('e.id', $d['subject_id'])->exists(), 404);
            // Only a sheet that can still be sent: none yet, or returned for revision. A save arriving after the
            // sheet was sent must not bring the draft back.
            $status = DB::table('assessments')->where('cycle_id', $cycle->id)->where($heads ? 'subject_user_id' : 'employee_id', $d['subject_id'])->value('status');
            if ($status !== null && $status !== 'returned') {
                throw new BusinessRule('DRAFT_CLOSED', 'Penilaian sudah dikirim; draft tidak lagi disimpan.');
            }
        }

        return [$cycle, $subjectKind];
    }

    /** Unit heads score staff; division heads score unit heads and review staff submissions. */
    private function subjectKind(AccessContext $ctx, string $kind): string
    {
        abort_unless(in_array($ctx->role, ['kepala_unit', 'kepala_divisi'], true), 403);
        abort_if($kind === 'review' && $ctx->role !== 'kepala_divisi', 403);

        return $kind === 'score' && $ctx->role === 'kepala_divisi' ? 'unit_head' : 'member';
    }

    /** Item rows keyed by numeric KPI id, holding only the fields of the draft kind. */
    private function items(array $items, string $kind): array
    {
        $fields = $kind === 'review' ? ['score', 'note', 'flag'] : ['score', 'inputs'];
        $out = [];
        foreach ($items as $id => $row) {
            if (ctype_digit((string) $id) && is_array($row)) {
                $out[(string) $id] = array_intersect_key($row, array_flip($fields));
            }
        }

        return $out;
    }
}

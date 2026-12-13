<?php

namespace App\Services\Notification;

use App\Mail\KpiNoticeMail;
use App\Services\Assessment\DeadlinePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails the unit head about the same staff events the bell shows them as action items: a division head
 * returned an assessment, or an assessment became Final with scores the division head corrected (on approval
 * or at period close). Events are collected after the transaction commits and sent once the response has gone
 * out, one email per unit head and event type, so a bulk approval or a period close sends one summary email
 * per unit instead of one per staff member. Recipients follow the area (every active head of the unit), like
 * the bell; accounts with email notifications off receive nothing.
 */
class AssessmentNotices
{
    private const ZONE = 'Asia/Jakarta';

    /** @var array<string, array<int, string|null>> event type => assessment id => actor name */
    private array $pending = [];

    private bool $scheduled = false;

    public function __construct(private DeadlinePolicy $deadlines) {}

    public function returned(int $assessmentId, ?string $by): void
    {
        $this->queue('returned', $assessmentId, $by);
    }

    /** Called for every finalized staff assessment; only those with a division head corrected score are mailed. */
    public function finalized(int $assessmentId, ?string $by): void
    {
        $this->queue('corrected', $assessmentId, $by);
    }

    /** Sends the collected emails now (normally run when the app terminates, after the response). */
    public function flush(): void
    {
        [$pending, $this->pending, $this->scheduled] = [$this->pending, [], false];
        $this->deadlines->forget();
        foreach ($pending as $type => $ids) {
            try {
                $type === 'returned' ? $this->mailReturned($ids) : $this->mailCorrected($ids);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function queue(string $type, int $id, ?string $by): void
    {
        // A rolled-back or retried transaction drops its callbacks, so only committed changes are mailed.
        DB::afterCommit(function () use ($type, $id, $by) {
            $this->pending[$type][$id] = $by;
            if (! $this->scheduled) {
                $this->scheduled = true;
                app()->terminating(fn () => $this->flush());
            }
        });
    }

    /** @param  array<int, string|null>  $ids */
    private function mailReturned(array $ids): void
    {
        $rows = $this->assessments(array_keys($ids))->where('status', 'returned');
        foreach ($rows->groupBy('unit_id') as $unitId => $group) {
            $cycle = DB::table('assessment_cycles')->where('id', $group->first()->cycle_id)->first();
            $items = $this->items($group->pluck('id')->all());
            $staff = $group->map(fn ($a) => [
                'name' => $a->employee_name_snapshot, 'position' => $a->position_name_snapshot, 'reason' => $a->return_reason,
                'notes' => collect(json_decode((string) $a->return_notes, true) ?: [])
                    ->mapWithKeys(fn ($note, $kpi) => [($items[$a->id][(int) $kpi]->kpi_name_snapshot ?? 'KPI') => $note])->all(),
            ])->values()->all();
            $by = $this->actor($ids, $group);
            $count = count($staff);
            $subject = ($count === 1 ? 'Penilaian '.$staff[0]['name'].' dikembalikan' : $count.' penilaian staf dikembalikan').' · '.$this->month($cycle);
            $this->send((int) $unitId, $subject, 'emails.assessment-returned', [
                'period' => $this->month($cycle), 'area' => $group->first()->unit_name_snapshot, 'by' => $by, 'staff' => $staff,
                // Same window the resubmission is checked against.
                'dueLabel' => $this->label($this->deadlines->forAction($cycle, 'kepala_unit', (int) $group->first()->division_id, (int) $unitId, 'resubmit')),
                'actionUrl' => $this->scoreUrl($cycle, $count === 1 ? $group->first() : null),
            ]);
        }
    }

    /** @param  array<int, string|null>  $ids */
    private function mailCorrected(array $ids): void
    {
        $rows = $this->assessments(array_keys($ids))->where('status', 'final')->where('assessment_kind', 'member');
        $items = $this->items($rows->pluck('id')->all());
        $rows = $rows->filter(fn ($a) => collect($items[$a->id] ?? [])->contains(fn ($item) => $item->reviewed_score !== null));
        foreach ($rows->groupBy('unit_id') as $unitId => $group) {
            $cycle = DB::table('assessment_cycles')->where('id', $group->first()->cycle_id)->first();
            $notes = $this->reviewNotes($group->pluck('id')->all());
            $auto = $group->contains(fn ($a) => $a->finalized_assignment_id === null);
            $staff = $group->map(function ($a) use ($items, $notes) {
                $proposal = '0';
                $changes = [];
                foreach ($items[$a->id] as $item) {
                    $proposed = (string) ($item->computed_score ?? $item->score);
                    $proposal = bcadd($proposal, bcdiv(bcmul($proposed, (string) $item->weight_percent_snapshot, 10), '100', 10), 6);
                    if ($item->reviewed_score !== null) {
                        $changes[] = ['name' => $item->kpi_name_snapshot, 'from' => $this->number($proposed), 'to' => $this->number((string) $item->reviewed_score),
                            'note' => $notes[$a->id][(int) $item->source_kpi_item_id] ?? null];
                    }
                }

                return [
                    'name' => $a->employee_name_snapshot, 'position' => $a->position_name_snapshot, 'proposal' => $this->number($proposal),
                    'final' => $this->number((string) $a->total_score_raw), 'category' => $a->category_label_snapshot, 'changes' => $changes,
                    'auto' => $a->finalized_assignment_id === null,
                ];
            })->values()->all();
            $count = count($staff);
            $subject = ($count === 1 ? 'Nilai '.$staff[0]['name'].' dikoreksi Kepala Divisi' : 'Nilai '.$count.' staf dikoreksi Kepala Divisi').' · '.$this->month($cycle);
            $this->send((int) $unitId, $subject, 'emails.assessment-corrected', [
                'period' => $this->month($cycle), 'area' => $group->first()->unit_name_snapshot, 'by' => $this->actor($ids, $group, true),
                'auto' => $auto, 'staff' => $staff, 'actionUrl' => $this->scoreUrl($cycle, $count === 1 ? $group->first() : null),
            ]);
        }
    }

    private function assessments(array $ids): Collection
    {
        return DB::table('assessments')->whereIn('id', $ids)->where('assessment_kind', 'member')
            ->orderBy('unit_id')->orderBy('employee_name_snapshot')->orderBy('id')->get();
    }

    /** @return array<int, array<int, object>> assessment id => source KPI item id => item */
    private function items(array $ids): array
    {
        $items = [];
        foreach (DB::table('assessment_items')->whereIn('assessment_id', $ids)->orderBy('sort_order')
            ->select('assessment_id', 'source_kpi_item_id', 'kpi_name_snapshot', 'weight_percent_snapshot', 'score', 'computed_score', 'reviewed_score')->get() as $item) {
            $items[$item->assessment_id][(int) $item->source_kpi_item_id] = $item;
        }

        return $items;
    }

    /**
     * Latest division head note per KPI from the review of the current submission (corrections saved before
     * approval and the approval itself); notes from before the last (re)submission no longer apply.
     *
     * @return array<int, array<int, string>>
     */
    private function reviewNotes(array $ids): array
    {
        $notes = [];
        foreach (DB::table('assessment_events')->whereIn('assessment_id', $ids)
            ->whereIn('action', ['submitted', 'resubmitted', 'adjusted', 'approved'])->orderBy('id')->get(['assessment_id', 'action', 'details']) as $event) {
            if (in_array($event->action, ['submitted', 'resubmitted'], true)) {
                $notes[$event->assessment_id] = [];

                continue;
            }
            foreach (json_decode((string) $event->details, true)['items'] ?? [] as $row) {
                if (! empty($row['note'])) {
                    $notes[$event->assessment_id][(int) $row['id']] = $row['note'];
                }
            }
        }

        return $notes;
    }

    /** Division head named in the email: who acted, else (period close) the routed reviewer. */
    private function actor(array $ids, Collection $group, bool $final = false): string
    {
        $a = $group->first();
        $name = $ids[$a->id] ?? null;
        if ($final && $a->finalized_assignment_id === null) {
            $name = DB::table('users')->where('id', $a->reviewer_user_id)->value('name');
        }

        return $name ?: 'Kepala Divisi';
    }

    private function send(int $unitId, string $subject, string $view, array $data): void
    {
        $heads = DB::table('scope_assignments as s')->join('users as u', 'u.id', '=', 's.user_id')
            ->where('s.role_key', 'kepala_unit')->where('s.unit_id', $unitId)->whereNull('s.revoked_at')
            ->where('u.is_active', true)->where('u.email_notifications', true)->whereNotNull('u.email')
            ->select('u.id', 'u.name', 'u.email')->distinct()->get();
        foreach ($heads as $head) {
            try {
                Mail::to($head->email, $head->name)->send(new KpiNoticeMail($subject, $view, $data + [
                    'subject' => $subject, 'recipientName' => $head->name, 'profileUrl' => url('/unit/profile'),
                ]));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function scoreUrl(object $cycle, ?object $assessment): string
    {
        $query = ['cycle' => substr((string) $cycle->assessment_month, 0, 7)] + ($assessment ? ['person' => 'EMP-'.$assessment->employee_id] : []);

        return url('/unit/score?'.http_build_query($query));
    }

    /** Score as the app shows it: up to two decimals, Indonesian decimal comma. */
    private function number(string $value): string
    {
        $text = number_format((float) $value, 2, ',', '.');

        return str_contains($text, ',') ? rtrim(rtrim($text, '0'), ',') : $text;
    }

    private function month(object $cycle): string
    {
        return CarbonImmutable::parse($cycle->assessment_month)->locale('id')->translatedFormat('F Y');
    }

    private function label(CarbonImmutable $date): string
    {
        return $date->setTimezone(self::ZONE)->locale('id')->translatedFormat('l, d F Y · H.i').' WIB';
    }
}

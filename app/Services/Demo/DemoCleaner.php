<?php

namespace App\Services\Demo;

use App\Exceptions\BusinessRule;
use App\Support\KpiWorkspaceDocument;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Removes the demo data of DemoSeeder: exactly the accounts, divisions, units, staff, periods and KPI patterns
 * listed in `demo_records`, plus everything that hangs off them (placements, assessments with their items and
 * history, extensions, published templates, audit entries of the demo accounts, sessions). Real rows are never
 * selected by name; a reference from a real row to a demo account is handed over to a real Super HC instead.
 *
 * The final/append-only delete triggers allow these deletes only while this connection has @kpi_demo_purge = 1.
 */
class DemoCleaner
{
    /** @return array<string, int> deleted rows per table */
    public function run(): array
    {
        $ids = fn (string $table) => DB::table('demo_records')->where('table_name', $table)->pluck('record_key');
        $users = $ids('users')->map(fn ($id) => (int) $id);
        $employees = $ids('employees')->map(fn ($id) => (int) $id);
        $units = $ids('units')->map(fn ($id) => (int) $id);
        $divisions = $ids('divisions')->map(fn ($id) => (int) $id);
        $cycles = $ids('assessment_cycles')->map(fn ($id) => (int) $id);
        $patterns = $ids('kpi_pattern')->flip();
        if ($users->isEmpty() && $employees->isEmpty() && $cycles->isEmpty()) {
            DB::table('demo_records')->delete();

            return [];
        }
        // A demo period (e.g. December opened by the demo) may already hold real work: never delete it silently.
        $real = DB::table('assessments')->whereIn('cycle_id', $cycles)
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereNotNull('employee_id')->whereNotIn('employee_id', $employees))
                ->orWhere(fn ($q) => $q->whereNotNull('subject_user_id')->whereNotIn('subject_user_id', $users)))->count();
        if ($real) {
            throw new BusinessRule('DEMO_PERIOD_IN_USE', "Periode demo sudah berisi {$real} penilaian staf/kepala asli. Data demo tidak dihapus agar penilaian itu tidak hilang; hubungi pengembang.", 409);
        }
        $fallback = DB::table('users')->where('role_key', 'super_hc')->where('is_active', true)->whereNotIn('id', $users)->orderBy('id')->value('id')
            ?? DB::table('users')->whereNotIn('id', $users)->orderBy('id')->value('id');
        $months = DB::table('assessment_cycles')->whereIn('id', $cycles)->pluck('assessment_month')->map(fn ($m) => substr($m, 0, 7));
        $people = $employees->map(fn ($id) => "staff-{$id}")->merge($users->map(fn ($id) => "head-{$id}"))->flip();
        $deleted = [];
        $delete = function (string $table, \Closure $where) use (&$deleted) {
            $count = $where(DB::table($table))->delete();
            if ($count) {
                $deleted[$table] = ($deleted[$table] ?? 0) + $count;
            }
        };

        DB::transaction(function () use ($users, $employees, $units, $divisions, $cycles, $patterns, $fallback, $months, $people, $delete) {
            DB::statement('SET @kpi_demo_purge = 1');
            try {
                $assessments = DB::table('assessments')->where(fn ($q) => $q->whereIn('employee_id', $employees)->orWhereIn('subject_user_id', $users)
                    ->orWhereIn('cycle_id', $cycles)->orWhereIn('unit_id', $units)->orWhereIn('division_id', $divisions))->pluck('id');
                foreach ($assessments->chunk(1000) as $chunk) {
                    $delete('assessment_events', fn ($q) => $q->whereIn('assessment_id', $chunk));
                    $delete('assessment_items', fn ($q) => $q->whereIn('assessment_id', $chunk));
                    $delete('assessments', fn ($q) => $q->whereIn('id', $chunk));
                }
                $delete('assessment_events', fn ($q) => $q->where(fn ($q) => $q->whereIn('cycle_id', $cycles)->orWhereIn('unit_id', $units)->orWhereIn('division_id', $divisions)->orWhereIn('actor_user_id', $users)));
                $delete('assessment_drafts', fn ($q) => $q->where(fn ($q) => $q->whereIn('cycle_id', $cycles)->orWhereIn('user_id', $users)));
                $delete('deadline_notices', fn ($q) => $q->whereIn('cycle_id', $cycles));
                $delete('deadline_extensions', fn ($q) => $q->where(fn ($q) => $q->whereIn('cycle_id', $cycles)->orWhereIn('unit_id', $units)->orWhereIn('division_id', $divisions)->orWhereIn('requested_by', $users)));
                $delete('notification_reads', fn ($q) => $q->where(fn ($q) => $q->whereIn('cycle_id', $cycles)->orWhereIn('user_id', $users)));
                $delete('reminder_emails', fn ($q) => $q->where(fn ($q) => $q->whereIn('cycle_id', $cycles)->orWhereIn('recipient_user_id', $users)));

                $scopes = DB::table('kpi_scopes')->where(fn ($q) => $q->whereIn('unit_id', $units)->orWhereIn('division_id', $divisions))->pluck('id');
                // Templates of demo areas, and the published (workspace) templates of demo months, real units included
                // (e.g. the copied patterns of a demo-opened December).
                $templates = DB::table('kpi_templates')->where(fn ($q) => $q->whereIn('scope_id', $scopes)
                    ->orWhere(fn ($q) => $q->whereNotNull('workspace_hash')->whereIn('effective_from', $months->map(fn ($m) => $m.'-01'))))->pluck('id');
                $delete('kpi_workspace_publications', fn ($q) => $q->where(fn ($q) => $q->whereIn('template_id', $templates)->orWhereIn('person_key', $people->keys())
                    ->orWhereIn('assessment_month', $months->map(fn ($m) => $m.'-01'))));
                foreach ($templates->chunk(1000) as $chunk) {
                    $delete('kpi_items', fn ($q) => $q->whereIn('template_id', $chunk));
                    $delete('kpi_templates', fn ($q) => $q->whereIn('id', $chunk));
                }
                $delete('kpi_scopes', fn ($q) => $q->whereIn('id', $scopes));

                $delete('employee_placements', fn ($q) => $q->whereIn('employee_id', $employees));
                $delete('employees', fn ($q) => $q->whereIn('id', $employees));
                $delete('scope_assignments', fn ($q) => $q->where(fn ($q) => $q->whereIn('user_id', $users)->orWhereIn('unit_id', $units)->orWhereIn('division_id', $divisions)));
                $delete('units', fn ($q) => $q->whereIn('id', $units));
                $delete('divisions', fn ($q) => $q->whereIn('id', $divisions));
                $delete('cycle_categories', fn ($q) => $q->whereIn('cycle_id', $cycles));
                $delete('assessment_cycles', fn ($q) => $q->whereIn('id', $cycles));

                $delete('audit_events', fn ($q) => $q->whereIn('actor_user_id', $users));
                $this->document($patterns, $months, $people, (int) $fallback);
                // Sealed templates cannot change their author: one a demo account published elsewhere goes when unused.
                $leftover = DB::table('kpi_templates')->whereIn('created_by', $users)->pluck('id');
                if ($leftover->isNotEmpty()) {
                    if (DB::table('assessments')->whereIn('kpi_template_id', $leftover)->exists() || DB::table('kpi_workspace_publications')->whereIn('template_id', $leftover)->exists()) {
                        throw new BusinessRule('DEMO_TEMPLATE_IN_USE', 'Template KPI buatan akun demo masih dipakai data asli. Data demo tidak dihapus; hubungi pengembang.', 409);
                    }
                    $delete('kpi_items', fn ($q) => $q->whereIn('template_id', $leftover));
                    $delete('kpi_templates', fn ($q) => $q->whereIn('id', $leftover));
                }
                // Real rows that point at a demo account (e.g. last editor) are handed to a real Super HC.
                foreach ([['kpi_workspace_documents', 'updated_by'], ['assessment_cycles', 'created_by'], ['kpi_scopes', 'created_by'],
                    ['employee_placements', 'created_by'], ['scope_assignments', 'assigned_by'], ['scope_assignments', 'revoked_by'], ['reminder_settings', 'updated_by'],
                    ['deadline_extensions', 'decided_by'], ['reminder_emails', 'sent_by']] as [$table, $column]) {
                    DB::table($table)->whereIn($column, $users)->update([$column => $fallback]);
                }
                foreach (['operation_requests' => 'actor_user_id', 'login_events' => 'user_id', 'password_reset_tokens' => 'user_id', 'auth_sessions' => 'userId',
                    'auth_accounts' => 'userId', 'user_roles' => 'user_id'] as $table => $column) {
                    $delete($table, fn ($q) => $q->whereIn($column, $users));
                }
                $delete('users', fn ($q) => $q->whereIn('id', $users));
                DB::table('demo_records')->delete();
            } finally {
                DB::statement('SET @kpi_demo_purge = NULL');
            }
        });

        return $deleted;
    }

    /** Drops demo periods, demo patterns and every assignment of a demo person from the KPI workspace document. */
    private function document(Collection $patterns, Collection $months, Collection $people, int $fallback): void
    {
        $documents = app(KpiWorkspaceDocument::class);
        $doc = $documents->load(true);
        $data = $doc['data'];
        $demoMonth = $months->flip();
        $data['periods'] = array_values(array_filter($data['periods'] ?? [], fn ($p) => ! isset($demoMonth[$p['id'] ?? ''])));
        $data['patterns'] = array_values(array_filter($data['patterns'] ?? [], fn ($p) => ! isset($patterns[$p['id'] ?? '']) && ! isset($demoMonth[$p['periodId'] ?? ''])));
        $data['patternAssignments'] = array_values(array_filter($data['patternAssignments'] ?? [], fn ($a) => ! isset($people[$a['personId'] ?? '']) && ! isset($demoMonth[$a['periodId'] ?? ''])
            && ! isset($patterns[$a['patternId'] ?? ''])));
        $documents->write($doc['id'], $doc['revision'] + 1, $data, $fallback);
    }
}

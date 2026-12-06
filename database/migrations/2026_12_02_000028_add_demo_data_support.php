<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Demo data (php artisan kpi:demo-seed / kpi:demo-clear).
 *  - demo_records: every row the demo seeder creates, so the clear command removes exactly those rows.
 *  - The append-only/final delete triggers stay in force, except on the one connection of kpi:demo-clear, which
 *    sets the session variable @kpi_demo_purge = 1 for its own deletes and resets it afterwards. Updates of final
 *    rows and of history stay blocked for everyone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_records', function (Blueprint $table) {
            $table->id();
            $table->string('table_name', 64);
            $table->string('record_key', 100);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->unique(['table_name', 'record_key']);
        });
        $this->triggers(true);
    }

    public function down(): void
    {
        $this->triggers(false);
        Schema::dropIfExists('demo_records');
    }

    private function triggers(bool $bypass): void
    {
        $skip = $bypass ? "IF @kpi_demo_purge = 1 THEN LEAVE trg; END IF;\n " : '';
        $definitions = [
            'protect_assessment_event_delete' => ['assessment_events', "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='HISTORY_APPEND_ONLY';"],
            'protect_assessment_item_delete' => ['assessment_items', "IF (SELECT status FROM assessments WHERE id=OLD.assessment_id)='final' THEN\n  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='FINAL_IMMUTABLE';\n END IF;"],
            'protect_assessment_delete' => ['assessments', "IF OLD.status='final' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='FINAL_IMMUTABLE'; END IF;"],
            'protect_audit_delete' => ['audit_events', "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='AUDIT_APPEND_ONLY';"],
        ];
        foreach ($definitions as $name => [$table, $body]) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
            DB::unprepared("CREATE TRIGGER {$name} BEFORE DELETE ON {$table} FOR EACH ROW\ntrg: BEGIN\n {$skip}{$body}\nEND");
        }
    }
};

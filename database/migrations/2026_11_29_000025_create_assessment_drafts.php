<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Unsent scoring work of one scorer, saved automatically so switching to another person keeps it:
 *  - draft_kind 'score'  : scores, measurements and findings of a sheet not yet sent (unit head for staff,
 *                          division head for unit heads)
 *  - draft_kind 'review' : division head scores (Nilai KD), per-KPI notes and the general note on a staff
 *                          submission not yet decided
 * Private to the author (user_id), never part of the assessment, its history or reports. Removed when the sheet is
 * sent or the submission decided; drafts of closed periods are no longer served.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('cycle_id')->constrained('assessment_cycles')->cascadeOnDelete();
            $table->string('draft_kind', 8);
            $table->string('subject_kind', 16)->comment('member: employees.id, unit_head: users.id');
            $table->unsignedBigInteger('subject_id');
            $table->json('payload');
            $table->dateTime('updated_at', 6)->useCurrent()->useCurrentOnUpdate();
            $table->unique(['user_id', 'cycle_id', 'draft_kind', 'subject_kind', 'subject_id'], 'uq_assessment_draft');
            $table->index(['cycle_id', 'subject_kind', 'subject_id'], 'idx_assessment_draft_subject');
        });
        DB::statement("ALTER TABLE assessment_drafts ADD CONSTRAINT chk_assessment_draft_kind CHECK (draft_kind IN ('score','review') AND subject_kind IN ('member','unit_head'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_drafts');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic reminders are not sent on the weekdays Admin skips (0 = Sunday … 6 = Saturday; Sunday by default).
 * A reminder that falls on such a day is sent on the previous allowed day instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reminder_settings', function (Blueprint $table) {
            $table->json('skip_weekdays')->nullable()->after('targets');
        });
        DB::table('reminder_settings')->update(['skip_weekdays' => json_encode([0])]);
    }

    public function down(): void
    {
        Schema::table('reminder_settings', function (Blueprint $table) {
            $table->dropColumn('skip_weekdays');
        });
    }
};

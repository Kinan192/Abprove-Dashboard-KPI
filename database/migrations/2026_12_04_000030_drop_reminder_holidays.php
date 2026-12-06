<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The holiday list of automatic reminders was removed (only skipped weekdays remain): drop it where it was created. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('reminder_settings', 'holidays')) {
            Schema::table('reminder_settings', function (Blueprint $table) {
                $table->dropColumn('holidays');
            });
        }
    }

    public function down(): void {}
};

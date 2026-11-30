<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('battery_complaints', function (Blueprint $table) {
            $table->date('case_date')->nullable()->after('case_number');
            $table->timestamp('case_reminder_sent_at')->nullable()->after('case_date');
            $table->string('case_reminder_channel', 50)->nullable()->after('case_reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('battery_complaints', function (Blueprint $table) {
            $table->dropColumn(['case_date', 'case_reminder_sent_at', 'case_reminder_channel']);
        });
    }
};

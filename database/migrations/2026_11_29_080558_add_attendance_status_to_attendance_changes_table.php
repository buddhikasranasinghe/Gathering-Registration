<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_changes', function (Blueprint $table): void {
            $table->string('participant_status_from', 20)->nullable()->after('participant_from');
            $table->string('participant_status_to', 20)->nullable()->after('participant_to');
            $table->string('relation_status_from', 20)->nullable()->after('relation_from');
            $table->string('relation_status_to', 20)->nullable()->after('relation_to');
        });

        DB::table('attendance_changes')->update([
            'participant_status_from' => DB::raw("CASE WHEN participant_from THEN 'attending' ELSE 'not_attending' END"),
            'participant_status_to' => DB::raw("CASE WHEN participant_to THEN 'attending' ELSE 'not_attending' END"),
            'relation_status_from' => DB::raw("CASE WHEN relation_from IS NULL THEN NULL WHEN relation_from THEN 'attending' ELSE 'not_attending' END"),
            'relation_status_to' => DB::raw("CASE WHEN relation_to IS NULL THEN NULL WHEN relation_to THEN 'attending' ELSE 'not_attending' END"),
        ]);
    }

    public function down(): void
    {
        Schema::table('attendance_changes', function (Blueprint $table): void {
            $table->dropColumn([
                'participant_status_from',
                'participant_status_to',
                'relation_status_from',
                'relation_status_to',
            ]);
        });
    }
};

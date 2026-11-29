<?php

declare(strict_types=1);

use App\Participation\Entities\AttendanceStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table): void {
            $table->string('attendance_status', 20)
                ->default(AttendanceStatus::Attending->value)
                ->after('attending');
        });

        DB::table('participants')->update([
            'attendance_status' => DB::raw("CASE WHEN attending THEN 'attending' ELSE 'not_attending' END"),
        ]);
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table): void {
            $table->dropColumn('attendance_status');
        });
    }
};

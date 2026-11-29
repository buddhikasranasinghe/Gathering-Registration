<?php

declare(strict_types=1);

use App\Identity\Entities\UserRole;
use App\Participation\Entities\FundTransferDirection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fund_transfers', function (Blueprint $table): void {
            $table->foreignId('activity_id')->nullable()->after('batch_id')->constrained()->nullOnDelete();
            $table->string('direction')->nullable()->after('activity_id');
            $table->index(['activity_id', 'status']);
            $table->index(['direction', 'status']);
        });

        $mainTreasurerIds = DB::table('users')
            ->where('role', UserRole::MainTreasurer->value)
            ->pluck('id');

        DB::table('fund_transfers')
            ->whereIn('to_user_id', $mainTreasurerIds)
            ->update(['direction' => FundTransferDirection::BatchToMain->value]);

        DB::table('fund_transfers')
            ->whereNull('direction')
            ->update(['direction' => FundTransferDirection::BatchToOrganiser->value]);

        Schema::table('fund_transfers', function (Blueprint $table): void {
            $table->string('direction')
                ->default(FundTransferDirection::BatchToMain->value)
                ->change();
            $table->foreignId('batch_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('fund_transfers', function (Blueprint $table): void {
            $table->dropIndex(['activity_id', 'status']);
            $table->dropIndex(['direction', 'status']);
            $table->dropForeign(['activity_id']);
            $table->dropColumn(['activity_id', 'direction']);
            $table->foreignId('batch_id')->nullable(false)->change();
        });
    }
};

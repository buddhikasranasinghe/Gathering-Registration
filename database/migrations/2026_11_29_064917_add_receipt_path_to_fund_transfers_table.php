<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fund_transfers', function (Blueprint $table): void {
            $table->string('receipt_path')->nullable()->after('reference');
        });
    }

    public function down(): void
    {
        Schema::table('fund_transfers', function (Blueprint $table): void {
            $table->dropColumn('receipt_path');
        });
    }
};

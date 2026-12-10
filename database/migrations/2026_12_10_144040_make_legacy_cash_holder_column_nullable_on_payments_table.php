<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Older environments carry a legacy cash_holder column on payments that the
 * application no longer writes. It was NOT NULL, which blocked recording new
 * payments, so relax it while keeping the existing values.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'cash_holder')) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->string('cash_holder')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('payments', 'cash_holder')) {
            return;
        }

        DB::table('payments')->whereNull('cash_holder')->update(['cash_holder' => 'batch']);

        Schema::table('payments', function (Blueprint $table) {
            $table->string('cash_holder')->nullable(false)->change();
        });
    }
};

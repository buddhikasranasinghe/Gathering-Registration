<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('allocation_types', function (Blueprint $table) {
            $table->dropColumn(['total_quantity', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('allocation_types', function (Blueprint $table) {
            $table->unsignedInteger('total_quantity')->default(0)->after('per_attendee_quantity');
            $table->unsignedInteger('sort_order')->default(0)->after('is_active');
        });
    }
};

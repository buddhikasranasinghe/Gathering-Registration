<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allocation_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issued_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('allocation_type_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('issued_by_name')->nullable();
            $table->timestamps();

            $table->unique(['issued_ticket_id', 'allocation_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('allocation_issues');
    }
};

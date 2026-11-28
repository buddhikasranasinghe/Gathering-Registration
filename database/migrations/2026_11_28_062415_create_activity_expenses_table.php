<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('kind');
            $table->timestamp('paid_at');
            $table->string('method');
            $table->string('reference')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recorded_by_name')->nullable();
            $table->timestamps();

            $table->index(['activity_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_expenses');
    }
};

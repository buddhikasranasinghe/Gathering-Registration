<?php

declare(strict_types=1);

use App\Participation\Entities\FundTransferMethod;
use App\Participation\Entities\FundTransferStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fund_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('to_user_id')->constrained('users')->restrictOnDelete();
            $table->string('from_user_name');
            $table->string('to_user_name');
            $table->decimal('amount', 12, 2);
            $table->string('method')->default(FundTransferMethod::Cash->value);
            $table->string('reference')->nullable();
            $table->text('note')->nullable();
            $table->date('handed_over_at');
            $table->string('status')->default(FundTransferStatus::Pending->value);
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['batch_id', 'status']);
            $table->index(['to_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fund_transfers');
    }
};

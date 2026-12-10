<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->boolean('campus_member')->nullable()->after('relation');
            $table->timestamp('attended_at')->nullable()->after('campus_member');
            $table->foreignId('attended_marked_by')
                ->nullable()
                ->after('attended_at')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attended_marked_by');
            $table->dropColumn(['campus_member', 'attended_at']);
        });
    }
};

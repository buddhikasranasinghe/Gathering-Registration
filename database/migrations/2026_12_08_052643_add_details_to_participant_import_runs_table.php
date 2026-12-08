<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participant_import_runs', function (Blueprint $table): void {
            $table->json('added_rows')->nullable()->after('skipped_rows');
            $table->json('updated_rows')->nullable()->after('added_rows');
        });
    }

    public function down(): void
    {
        Schema::table('participant_import_runs', function (Blueprint $table): void {
            $table->dropColumn(['added_rows', 'updated_rows']);
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('nickname')->nullable()->after('name');
        });

        $driver = DB::getDriverName();
        $trim = $driver === 'sqlite' ? 'TRIM' : 'BTRIM';

        DB::statement(<<<SQL
            UPDATE users
            SET nickname = (
                SELECT participants.call_name
                FROM participants
                WHERE participants.email = users.email
                  AND participants.call_name IS NOT NULL
                  AND {$trim}(participants.call_name) <> ''
                LIMIT 1
            )
            WHERE (users.nickname IS NULL OR {$trim}(users.nickname) = '')
              AND EXISTS (
                SELECT 1
                FROM participants
                WHERE participants.email = users.email
                  AND participants.call_name IS NOT NULL
                  AND {$trim}(participants.call_name) <> ''
              )
        SQL);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('nickname');
        });
    }
};

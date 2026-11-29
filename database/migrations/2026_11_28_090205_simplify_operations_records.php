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
        $driver = DB::getDriverName();

        if (Schema::hasColumn('vendors', 'email')) {
            Schema::table('vendors', function (Blueprint $table): void {
                $table->dropColumn('email');
            });
        }

        if (Schema::hasColumn('activity_expenses', 'reference')) {
            Schema::table('activity_expenses', function (Blueprint $table): void {
                $table->dropColumn('reference');
            });
        }

        if (Schema::hasColumn('activity_documents', 'type')) {
            if (! Schema::hasIndex('activity_documents', ['activity_id'])) {
                Schema::table('activity_documents', function (Blueprint $table): void {
                    $table->index('activity_id');
                });
            }

            Schema::table('activity_documents', function (Blueprint $table): void {
                if (Schema::hasIndex('activity_documents', ['activity_id', 'type'])) {
                    $table->dropIndex(['activity_id', 'type']);
                }

                $table->dropColumn('type');
            });
        } elseif (! Schema::hasIndex('activity_documents', ['activity_id'])) {
            Schema::table('activity_documents', function (Blueprint $table): void {
                $table->index('activity_id');
            });
        }

        Schema::table('activities', function (Blueprint $table) use ($driver): void {
            $column = $table->date('scheduled_at')->nullable();

            if ($driver === 'pgsql') {
                $column->using('scheduled_at::date');
            }

            $column->change();
        });
    }

    /**
     * Restores the column structure only. Values from the dropped vendor email,
     * payment reference, and document type columns cannot be recovered.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();

        Schema::table('activities', function (Blueprint $table) use ($driver) {
            $column = $table->timestamp('scheduled_at')->nullable();

            if ($driver === 'pgsql') {
                $column->using('scheduled_at::timestamp');
            }

            $column->change();
        });

        Schema::table('activity_documents', function (Blueprint $table) {
            $table->dropIndex(['activity_id']);
            $table->string('type')->nullable();
            $table->index(['activity_id', 'type']);
        });

        Schema::table('activity_expenses', function (Blueprint $table) {
            $table->string('reference')->nullable();
        });

        Schema::table('vendors', function (Blueprint $table) {
            $table->string('email')->nullable();
        });
    }
};

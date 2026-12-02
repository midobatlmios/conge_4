<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.11: clock-ins and their corrections belong to a company
 * (all of today's to company #1). The schedule is already per company, in
 * its settings (8.8). The (user_id, date) unique index stays: a user belongs
 * to one company.
 */
return new class extends Migration
{
    private const TABLES = ['attendance_records', 'attendance_corrections'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            // Nullable first, filled with company #1, then required.
            Schema::table($name, function (Blueprint $table) {
                // The foreign key also indexes the column.
                $table->foreignId('company_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            });
            DB::table($name)->update(['company_id' => 1]);
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('company_id')->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
        }
    }
};

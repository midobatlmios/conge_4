<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.6: departments and sites belong to a company (all of
 * today's to company #1). Their names are unique within a company only:
 * two companies may both have a "Comptabilité".
 */
return new class extends Migration
{
    private const TABLES = ['departments', 'sites'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            // Nullable first, filled with company #1, then required.
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('company_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            });
            DB::table($name)->update(['company_id' => 1]);
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('company_id')->nullable(false)->change();
                $table->dropUnique(['name']);
                $table->unique(['company_id', 'name']);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropUnique(['company_id', 'name']);
                $table->unique('name');
                $table->dropConstrainedForeignId('company_id');
            });
        }
    }
};

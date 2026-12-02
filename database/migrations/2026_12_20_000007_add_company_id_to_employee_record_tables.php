<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.12: the employee record (personal data, contracts, career
 * changes, documents) belongs to a company (all of today's to company #1).
 * The CIN and the matricule become unique within a company only: the same
 * person may work for two companies, and two companies may both use "M001".
 * Encrypted fields are not touched.
 */
return new class extends Migration
{
    private const TABLES = ['employee_profiles', 'employment_contracts', 'career_changes', 'employee_documents'];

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

        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->dropUnique(['cin_hash']);
            $table->unique(['company_id', 'cin_hash']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['matricule']);
            $table->unique(['company_id', 'matricule']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'matricule']);
            $table->unique('matricule');
        });
        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'cin_hash']);
            $table->unique('cin_hash');
        });
        foreach (array_reverse(self::TABLES) as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
        }
    }
};

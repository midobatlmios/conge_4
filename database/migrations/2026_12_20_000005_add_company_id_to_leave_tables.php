<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.10: leave requests, their history, their documents and
 * approval delegations belong to a company (all of today's to company #1).
 * The history has no foreign key to its request (it outlives a deletion), so
 * it carries its own company_id.
 */
return new class extends Migration
{
    private const TABLES = ['demandes', 'demande_events', 'demande_documents', 'approval_delegations'];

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

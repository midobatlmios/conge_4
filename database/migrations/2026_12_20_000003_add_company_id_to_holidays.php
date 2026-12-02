<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.7: each company has its own public holidays (all of
 * today's are company #1's). A new company starts with the national ones
 * (Holiday::seedNational).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Nullable first, filled with company #1, then required.
        Schema::table('holidays', function (Blueprint $table) {
            // The foreign key also indexes the column.
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });
        DB::table('holidays')->update(['company_id' => 1]);
        Schema::table('holidays', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('holidays', fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
    }
};

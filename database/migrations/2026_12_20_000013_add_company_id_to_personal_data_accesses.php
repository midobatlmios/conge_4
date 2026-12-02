<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.18: the personal data access log belongs to a company (all
 * of today's entries to company #1). Retention and exports already go through
 * company-filtered models; each company's CNDP details live in its settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Nullable first, filled with company #1, then required.
        Schema::table('personal_data_accesses', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });
        DB::table('personal_data_accesses')->update(['company_id' => 1]);
        Schema::table('personal_data_accesses', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('personal_data_accesses', fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
    }
};

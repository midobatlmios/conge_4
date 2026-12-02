<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.15: each company keeps its own payroll rates (CNSS, AMO,
 * IR brackets…), copied from config/payroll.php when it is created and then
 * edited by its Admin. Company #1 gets today's rates, so its payslips do not
 * change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->json('payroll_settings')->nullable()->after('leave_settings');
        });

        DB::table('companies')->whereNull('payroll_settings')->update(['payroll_settings' => json_encode(config('payroll'))]);
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('payroll_settings'));
    }
};

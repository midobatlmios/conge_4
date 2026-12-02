<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.33: the platform's invoices to its companies (simulated
 * billing, no payment gateway), made by `invoices:generate`. Amounts in
 * whole dirhams. Numbers run across the platform, per year (FA-2027-00001):
 * the platform is the one issuer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number')->unique();
            // month | year | adjustment (employees added during a paid year).
            $table->string('kind', 20);
            // The yearly invoice an adjustment completes.
            $table->foreignId('parent_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedInteger('employees');
            $table->unsignedInteger('unit_price');
            $table->unsignedTinyInteger('months');
            $table->unsignedInteger('amount');
            // The company's name when invoiced: a later rename leaves it as issued.
            $table->string('company_name');
            // Its legal details then (raison sociale, address, ICE…), for the PDF (8.34).
            $table->json('customer')->nullable();
            $table->date('issued_on');
            $table->date('due_on');
            $table->timestamps();

            // Each period is invoiced once, however often the command runs.
            $table->unique(['company_id', 'kind', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};

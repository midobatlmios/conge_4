<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The yearly return of salaries (état 9421, roadmap 7.4): only what the
 * payslips do not know. The figures always come from the locked payslips.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            // Codes from the tax office's own lists (Simpl-IR, annexe 2).
            $table->string('commune_code', 20)->nullable();
            $table->string('business_tax_id', 20)->nullable();
            $table->json('rate_codes')->nullable();
            $table->string('payment_method', 5)->default('SIR');
            // The monthly IR payments, by month: {"01": {"paid_on", "reference", "receipt"}}.
            $table->json('payments')->nullable();
            $table->date('filed_on')->nullable();
            $table->string('filed_reference', 60)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_returns');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Benefits (roadmap 7.8): the company's retirement (CIMR) and health
 * insurance (mutuelle) plans with their rates, and who belongs to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('benefit_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('name', 80);
            $table->string('contract_number', 60)->nullable();
            // What the shares apply to; they are percentages, or DH a month when the base is 'forfait'.
            $table->string('base', 20);
            $table->decimal('employee_share', 10, 3);
            $table->decimal('employer_share', 10, 3);
            // The employee's share lowers the taxable income (CGI art. 59-II and IV).
            $table->boolean('deductible')->default(true);
            $table->date('ended_on')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('benefit_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('benefit_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('member_number')->nullable(); // encrypted
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('benefit_memberships');
        Schema::dropIfExists('benefit_plans');
    }
};

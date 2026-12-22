<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expense reports (roadmap 7.3): the company's categories with an optional
 * ceiling, an employee's report approved by the manager then HR, and its
 * expenses, each with a receipt. An approved report is paid back on a payslip.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            // The most paid back per expense; empty = no ceiling.
            $table->decimal('ceiling', 10, 2)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('expense_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            // draft, submitted (manager), manager_approved (HR), approved or refused.
            $table->string('status', 20)->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('manager_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('manager_decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('refusal_reason', 500)->nullable();
            // Paid back on this payslip, or (rarely) outside payroll on a date.
            $table->foreignId('payslip_id')->nullable()->constrained()->nullOnDelete();
            $table->date('paid_outside_on')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('expense_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_category_id')->nullable()->constrained()->nullOnDelete();
            // Name and ceiling as they were: changing the category later changes nothing here.
            $table->string('category', 100);
            $table->decimal('ceiling', 10, 2)->nullable();
            $table->date('spent_on');
            $table->string('description', 200)->nullable();
            $table->decimal('amount', 10, 2);
            $table->decimal('approved_amount', 10, 2);
            $table->string('receipt_path');
            $table->string('receipt_name');
            $table->string('mime_type', 100);
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_items');
        Schema::dropIfExists('expense_reports');
        Schema::dropIfExists('expense_categories');
    }
};

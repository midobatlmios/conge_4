<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Arrival and departure checklists (roadmap 7.1a). Each company keeps a
 * template of tasks per kind; starting a checklist for an employee copies the
 * template into tasks with a due date (N days from the hire date or the last
 * day), so editing the template later never changes a checklist under way.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checklist_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('title', 150);
            // rh, manager, employee or person (owner_user_id: the IT person…).
            $table->string('owner', 10);
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Days from the reference date (hire date or last day); negative = before.
            $table->smallInteger('due_days')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'kind']);
        });

        Schema::create('checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            // Hire date (arrival) or last day (departure) the due dates count from.
            $table->date('reference_date');
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'kind']);
        });

        Schema::create('checklist_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('checklist_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('owner', 10);
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on');
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['checklist_id', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checklist_tasks');
        Schema::dropIfExists('checklists');
        Schema::dropIfExists('checklist_template_items');
    }
};

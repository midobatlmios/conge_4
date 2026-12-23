<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Equipment (roadmap 7.6): the company's items, and each handover to an
 * employee with one line per item until it is returned. A checklist task can
 * now be tied to the equipment: it cannot be ticked while something is out.
 */
return new class extends Migration
{
    /** The default departure task (ChecklistKind::defaults()) companies already have. */
    private const TASK = 'Récupérer le badge, les clés et le matériel';

    public function up(): void
    {
        Schema::create('equipment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('name', 150);
            // Serial number, registration plate, badge number…
            $table->string('reference', 100)->nullable();
            $table->date('purchased_on')->nullable();
            $table->decimal('value', 10, 2)->nullable();
            $table->string('notes', 500)->nullable();
            $table->date('retired_on')->nullable();
            $table->string('retired_reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'kind', 'reference']);
        });

        Schema::create('equipment_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('handed_on');
            $table->foreignId('handed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('equipment_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('equipment_handover_id')->constrained()->cascadeOnDelete();
            $table->foreignId('equipment_item_id')->constrained()->cascadeOnDelete();
            $table->string('condition_out', 10);
            $table->date('returned_on')->nullable();
            $table->string('condition_in', 10)->nullable();
            $table->string('return_notes', 500)->nullable();
            $table->foreignId('returned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['equipment_item_id', 'returned_on']);
        });

        foreach (['checklist_template_items', 'checklist_tasks'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('tied_to', 20)->nullable()->after('owner_user_id'));
            DB::table($name)->where('title', self::TASK)->update(['tied_to' => 'equipment']);
        }
    }

    public function down(): void
    {
        foreach (['checklist_template_items', 'checklist_tasks'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('tied_to'));
        }
        Schema::dropIfExists('equipment_assignments');
        Schema::dropIfExists('equipment_handovers');
        Schema::dropIfExists('equipment_items');
    }
};

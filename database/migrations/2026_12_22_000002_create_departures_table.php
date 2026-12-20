<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Departures (roadmap 7.1b): reason, notice, last day and the final
 * settlement (solde de tout compte). The settlement's lines hold salary
 * figures: encrypted, like the contract's salary. Once locked it no longer
 * changes and the receipt can be printed (7.1c).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 20);
            $table->date('notified_on');
            $table->unsignedSmallInteger('notice_days')->default(0);
            // false: the employer waived the notice, which is then paid.
            $table->boolean('notice_worked')->default(true);
            $table->date('last_day');
            $table->text('settlement')->nullable();
            $table->timestamp('settlement_locked_at')->nullable();
            $table->foreignId('settlement_locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'last_day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('departures');
    }
};

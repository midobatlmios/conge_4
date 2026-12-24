<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The history of Excel imports (T10): who imported which file and what became
 * of its rows. Counts only; the rejected rows are a file, deleted after a while.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_import_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('file_name', 200);
            // SHA-256 of the file: tells when the same one is sent again.
            $table->char('file_hash', 64);
            // read = created + updated + unchanged + rejected.
            $table->unsignedInteger('read_count');
            $table->unsignedInteger('created_count');
            $table->unsignedInteger('updated_count');
            $table->unsignedInteger('unchanged_count');
            $table->unsignedInteger('rejected_count');
            $table->string('rejects_path')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'file_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_import_runs');
    }
};

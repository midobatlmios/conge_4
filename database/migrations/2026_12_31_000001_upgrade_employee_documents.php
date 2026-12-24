<?php

use App\Enums\DocumentCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The employee document folder (T5): the document's own date, tags, a text to
 * search, and the files a newer version replaced. Existing documents are
 * version 1, without a date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_documents', function (Blueprint $table) {
            // Signed or issued on, not the day it was added.
            $table->date('document_date')->nullable();
            $table->json('tags')->nullable();
            // Title, type, tags and file name, lower case without accents (EmployeeDocument::searchable()).
            $table->text('search')->nullable();
            // Of the current file; the ones before are in employee_document_versions.
            $table->unsignedSmallInteger('version')->default(1);
            $table->timestamp('file_added_at')->nullable();
        });

        Schema::create('employee_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('added_at')->nullable();
            $table->date('document_date')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type', 100);
            $table->unsignedInteger('size'); // bytes
            // created_at: replaced on.
            $table->timestamps();
            $table->unique(['employee_document_id', 'version']);
        });

        DB::table('employee_documents')->select(['id', 'category', 'title', 'original_name', 'created_at'])->chunkById(500, function ($documents) {
            foreach ($documents as $document) {
                $type = DocumentCategory::tryFrom($document->category)?->label();
                DB::table('employee_documents')->where('id', $document->id)->update([
                    'search' => Str::lower(Str::ascii(implode(' ', array_filter([$document->title, $type, $document->original_name])))),
                    'file_added_at' => $document->created_at,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_document_versions');
        Schema::table('employee_documents', fn (Blueprint $table) => $table->dropColumn(['document_date', 'tags', 'search', 'version', 'file_added_at']));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Multi-company, step 1: the companies using the platform. Company #1 is the
 * one the app served until now, named after its settings row, and that row is
 * linked to it. Nothing else changes yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            // The subdomain (atlas.example.ma): a DNS label, so 63 characters at most.
            $table->string('slug', 63)->unique();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        $settings = DB::table('company_settings')->orderBy('id')->first();
        $name = $settings?->name ?: config('app.name');

        DB::table('companies')->insert([
            'id' => 1,
            'name' => $name,
            'slug' => Str::limit(Str::slug($name), 63, '') ?: 'entreprise',
            'status' => 'active',
            'created_at' => $settings->created_at ?? now(),
            'updated_at' => now(),
        ]);

        // Nullable first, filled with company #1, then required.
        Schema::table('company_settings', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });
        DB::table('company_settings')->update(['company_id' => 1]);
        Schema::table('company_settings', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable(false)->change();
            $table->unique('company_id');
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropUnique(['company_id']);
            $table->dropConstrainedForeignId('company_id');
        });
        Schema::dropIfExists('companies');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Connected programs (T7): a company's keys to the read-only API, and how much
 * each one is used, by day and kind of data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // The connected program, what it is for, and who runs it (null: the company itself).
            $table->string('name', 100);
            $table->string('purpose', 200);
            $table->string('provider', 150)->nullable();
            // App\Enums\ApiPermission values.
            $table->json('permissions');
            // The key is rhk_{prefix}_{secret}: found by its prefix, checked by the SHA-256 of its secret.
            $table->string('prefix', 20)->unique();
            $table->char('secret_hash', 64);
            // The last day it works.
            $table->date('expires_on');
            // The CNDP's authorisation for this connection, when it needs its own.
            $table->date('cndp_authorised_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('api_key_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_key_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            // The first word of the address after /v1: employees, leaves…
            $table->string('resource', 30);
            $table->unsignedInteger('calls')->default(0);
            // Among them, those answered with an error.
            $table->unsignedInteger('failed')->default(0);
            // The day's first successful reading is in the access log.
            $table->boolean('logged')->default(false);
            $table->unique(['api_key_id', 'day', 'resource']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_key_usages');
        Schema::dropIfExists('api_keys');
    }
};

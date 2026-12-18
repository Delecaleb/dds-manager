<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Front Desk Agent API: keys for the phone agent and a log of every call it makes.
 * Deliberately separate from the Developer API tables so neither can change the other.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_api_keys', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // The one location the agent serves (office, or office + clinic). No foreign key,
            // like every other office_id in this schema.
            $table->unsignedBigInteger('office_id');
            $table->unsignedBigInteger('clinic_num')->nullable();
            // Only a SHA-256 of the key is stored; the key is shown once, when it is issued.
            $table->char('token_hash', 64)->unique();
            $table->string('token_hint', 16);
            $table->json('abilities');
            // Null = any address. Otherwise only these IPs may use the key.
            $table->json('allowed_ips')->nullable();
            $table->unsignedSmallInteger('rate_limit_per_minute');
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['office_id', 'clinic_num']);
        });

        Schema::create('agent_api_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_api_key_id')->constrained('agent_api_keys')->cascadeOnDelete();
            // The Twilio call this request belongs to, so one phone call can be traced end to end.
            $table->string('call_sid', 64)->nullable();
            $table->string('method', 10);
            // Path only. Bodies hold names and birth dates and are never logged.
            $table->string('path');
            $table->unsignedSmallInteger('status');
            $table->unsignedInteger('rows')->nullable();
            // verify outcome: matched / none / multiple, so abuse (guessing) is visible.
            $table->string('outcome', 32)->nullable();
            $table->string('ip', 45)->nullable();
            $table->unsignedInteger('duration_ms');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['agent_api_key_id', 'created_at']);
            $table->index('call_sid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_api_logs');
        Schema::dropIfExists('agent_api_keys');
    }
};

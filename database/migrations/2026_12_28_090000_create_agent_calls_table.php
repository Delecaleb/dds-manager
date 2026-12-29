<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per phone call the Front Desk agent handled, sent by the voice agent when the call
 * ends. Feeds the AI Front Desk Calls and Analytics pages. Holds patient information
 * (caller number, name, transcript), so it is only read through the Front Desk module.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_calls', function (Blueprint $table) {
            $table->id();
            // The location the call belongs to, taken from the agent key, never from the request.
            $table->unsignedBigInteger('office_id');
            $table->unsignedBigInteger('clinic_num')->nullable();
            $table->unsignedBigInteger('agent_api_key_id')->nullable();
            // Twilio CallSid. Unique per location so a retried end-of-call send is an update.
            $table->string('call_sid', 64);
            $table->string('direction', 10)->default('inbound');
            $table->string('caller_phone', 30)->nullable();
            // Only set when the caller was verified against OpenDental during the call.
            $table->string('patient_name')->nullable();
            $table->date('patient_dob')->nullable();
            // null = not known. true/false once the agent has established it.
            $table->boolean('is_new_patient')->nullable();
            // Keys of FrontDeskTaxonomy::OUTCOMES / INTENTS / FAILURE_REASONS.
            $table->string('outcome', 40);
            $table->string('intent', 40)->nullable();
            $table->string('failure_reason', 40)->nullable();
            $table->text('summary')->nullable();
            $table->json('transcript')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedSmallInteger('tasks_count')->default(0);
            $table->timestamp('triaged_at')->nullable();
            $table->dateTime('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['office_id', 'call_sid']);
            $table->index(['office_id', 'clinic_num', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_calls');
    }
};

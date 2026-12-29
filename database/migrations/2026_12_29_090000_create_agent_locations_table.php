<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per location the phone agent answers for. The dialed phone number decides
        // which location a call belongs to; the Twilio auth token is stored encrypted.
        Schema::create('agent_locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('office_id');
            $table->unsignedBigInteger('clinic_num')->nullable();
            $table->string('clinic_name', 120);
            $table->string('agent_name', 30)->default('Sophie');
            $table->string('phone_number', 20)->unique();
            $table->string('twilio_account_sid', 40);
            $table->text('twilio_auth_token');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['office_id', 'clinic_num']);
        });

        // A key with no location is a platform key: the voice agent holds one, and the dialed
        // number picks the location per call. Keys bound to a location keep working as before.
        Schema::table('agent_api_keys', function (Blueprint $table) {
            $table->unsignedBigInteger('office_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_locations');
    }
};

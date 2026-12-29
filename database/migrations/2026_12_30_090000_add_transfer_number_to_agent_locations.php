<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where a caller is sent when they ask for a person. Per location, E.164.
        Schema::table('agent_locations', function (Blueprint $table) {
            $table->string('transfer_number', 20)->nullable()->after('phone_number');
        });
    }

    public function down(): void
    {
        Schema::table('agent_locations', function (Blueprint $table) {
            $table->dropColumn('transfer_number');
        });
    }
};

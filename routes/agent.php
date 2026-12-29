<?php

use App\Http\Controllers\Api\Agent\LocationController;
use App\Http\Controllers\Api\Agent\RecordCallController;
use App\Http\Controllers\Api\Agent\UpcomingAppointmentsController;
use App\Http\Controllers\Api\Agent\VerifyCallerController;
use App\Models\AgentApiKey;
use Illuminate\Support\Facades\Route;

/*
| FRONT DESK AGENT API, served under /api/agent/v1 (see bootstrap/app.php).
| Used only by the phone agent. Completely separate from the Developer API in routes/api.php:
| its own keys, abilities, limits, logs and response shapes. Each route authenticates once
| (`agent.key:<permission>`), then applies the key's rate limit.
*/
Route::name('agent.v1.')->group(function () {
    Route::middleware(['agent.key:'.AgentApiKey::ABILITY_VERIFY, 'throttle:agent-api'])->group(function () {
        Route::post('patients/verify', VerifyCallerController::class)->name('patients.verify');
    });

    Route::middleware(['agent.key:'.AgentApiKey::ABILITY_APPOINTMENTS, 'throttle:agent-api'])->group(function () {
        Route::post('appointments/upcoming', UpcomingAppointmentsController::class)->name('appointments.upcoming');
    });

    Route::middleware(['agent.key:'.AgentApiKey::ABILITY_LOCATIONS, 'throttle:agent-api'])->group(function () {
        Route::post('locations/resolve', [LocationController::class, 'resolve'])->name('locations.resolve');
    });

    Route::middleware(['agent.key:'.AgentApiKey::ABILITY_TWILIO, 'throttle:agent-api'])->group(function () {
        Route::post('locations/twilio-credentials', [LocationController::class, 'twilioCredentials'])->name('locations.twilio');
    });

    Route::middleware(['agent.key:'.AgentApiKey::ABILITY_CALLS, 'throttle:agent-api'])->group(function () {
        Route::post('calls', RecordCallController::class)->name('calls.record');
    });
});

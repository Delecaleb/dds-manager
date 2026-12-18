<?php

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
});

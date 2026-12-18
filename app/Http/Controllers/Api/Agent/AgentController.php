<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateAgentKey;
use App\Models\AgentApiKey;
use Illuminate\Http\Request;

/** Shared by Front Desk Agent API controllers: the calling key and the location it serves. */
abstract class AgentController extends Controller
{
    protected function agentKey(Request $request): AgentApiKey
    {
        return $request->attributes->get(AuthenticateAgentKey::ATTRIBUTE);
    }

    protected function recordRows(Request $request, int $rows): void
    {
        $request->attributes->set(AuthenticateAgentKey::ROWS_ATTRIBUTE, $rows);
    }

    protected function recordOutcome(Request $request, string $outcome): void
    {
        $request->attributes->set(AuthenticateAgentKey::OUTCOME_ATTRIBUTE, $outcome);
    }
}

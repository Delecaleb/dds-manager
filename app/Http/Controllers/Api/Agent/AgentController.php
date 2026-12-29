<?php

namespace App\Http\Controllers\Api\Agent;

use App\Domain\AgentApi\AgentLocationContext;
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

    /** The location this request is for (see AgentLocationContext); refuses the request if unknown. */
    protected function location(Request $request): AgentLocationContext
    {
        return AgentLocationContext::resolve($this->agentKey($request), $request);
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

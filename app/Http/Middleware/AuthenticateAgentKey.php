<?php

namespace App\Http\Middleware;

use App\Models\AgentApiKey;
use App\Models\AgentApiLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Front Desk Agent API authentication: a Bearer key that is active, used from an allowed
 * address, and holding the route's ability. Every request made with a valid key is logged
 * after the response (path, status, outcome, call SID — never bodies), because this API
 * confirms patient identity and each read has to be traceable to a phone call.
 */
class AuthenticateAgentKey
{
    public const ATTRIBUTE = 'agent_key';

    /** Set by controllers: how many records the response carried. */
    public const ROWS_ATTRIBUTE = 'agent_rows';

    /** Set by controllers: a short outcome label, e.g. matched / none / multiple. */
    public const OUTCOME_ATTRIBUTE = 'agent_outcome';

    public const CALL_SID_HEADER = 'X-Call-Sid';

    private const STARTED_ATTRIBUTE = 'agent_started_at';

    private const LAST_USED_RESOLUTION_SECONDS = 60;

    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $request->attributes->set(self::STARTED_ATTRIBUTE, microtime(true));

        $key = AgentApiKey::findActive((string) $request->bearerToken());

        if ($key === null) {
            return response()->json(['message' => 'Missing, invalid, expired or revoked agent key.'], 401);
        }

        $request->attributes->set(self::ATTRIBUTE, $key);

        if (! $key->allowsIp($request->ip())) {
            return response()->json(['message' => 'This agent key may not be used from this address.'], 403);
        }

        foreach ($abilities as $ability) {
            if (! $key->allows($ability)) {
                return response()->json(['message' => "This agent key does not have the {$ability} permission."], 403);
            }
        }

        if ($key->last_used_at === null || $key->last_used_at->diffInSeconds(now()) >= self::LAST_USED_RESOLUTION_SECONDS) {
            $key->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->saveQuietly();
        }

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $key = $request->attributes->get(self::ATTRIBUTE);

        if (! $key instanceof AgentApiKey) {
            return;
        }

        $started = (float) $request->attributes->get(self::STARTED_ATTRIBUTE, microtime(true));

        try {
            AgentApiLog::create([
                'agent_api_key_id' => $key->id,
                'call_sid' => mb_substr((string) $request->header(self::CALL_SID_HEADER), 0, 64) ?: null,
                'method' => $request->method(),
                'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 255),
                'status' => $response->getStatusCode(),
                'rows' => $request->attributes->get(self::ROWS_ATTRIBUTE),
                'outcome' => $request->attributes->get(self::OUTCOME_ATTRIBUTE),
                'ip' => $request->ip(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);
        } catch (Throwable $e) {
            // The response is already sent; a failed log line must not surface as an error.
            report($e);
        }
    }
}

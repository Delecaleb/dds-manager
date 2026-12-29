<?php

namespace App\Domain\FrontDesk;

use App\Domain\Support\ClinicRegistry;
use App\Models\AgentCall;
use Illuminate\Http\Request;

/**
 * Picks the AI Front Desk data source for a request: the live one once the voice agent has
 * reported a call, the empty one before that. There is no sample or demo data, so every
 * figure on these pages is a real, reported call or an honest empty state. When the source
 * changes, it changes here and nowhere else.
 */
final class FrontDeskSourceResolver
{
    public function __construct(private readonly ClinicRegistry $clinics) {}

    public function forRequest(Request $request): FrontDeskSource
    {
        return AgentCall::query()->exists()
            ? new LiveFrontDeskSource($this->clinics)
            : new EmptyFrontDeskSource($this->clinics);
    }
}

<?php

namespace App\Http\Controllers;

use App\Domain\FrontDesk\FrontDeskFilter;
use App\Domain\FrontDesk\FrontDeskSource;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Growth Engine — AI Front Desk, organization level: every office together. These pages are
 * never narrowed to a location; a single office is viewed on its own pages
 * (FrontDeskOfficeController).
 */
class FrontDeskController extends Controller
{
    public function __construct(private readonly FrontDeskSource $source) {}

    public function index(Request $request): View
    {
        $filter = FrontDeskFilter::fromRequest($request);

        return view('marketing.front-desk.overview', [
            'filter' => $filter,
            'analytics' => $this->source->analytics($filter),
            'offices' => $this->source->offices($filter),
        ]);
    }

    public function analytics(Request $request): View
    {
        $filter = FrontDeskFilter::fromRequest($request);

        return view('marketing.front-desk.analytics', [
            'filter' => $filter,
            'analytics' => $this->source->analytics($filter),
        ]);
    }

    public function offices(Request $request): View
    {
        $filter = FrontDeskFilter::fromRequest($request);

        return view('marketing.front-desk.offices', [
            'offices' => $this->source->offices($filter),
        ]);
    }
}

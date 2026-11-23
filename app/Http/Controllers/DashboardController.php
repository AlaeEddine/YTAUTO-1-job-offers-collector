<?php

namespace App\Http\Controllers;

use App\Models\JobOffer;
use App\Models\Source;
use App\Models\CrawlRun;

class DashboardController extends Controller
{
    public function index()
    {
        return view('dashboard', [
            'activeSources' => Source::where('is_active', true)->count(),
            'totalSources' => Source::count(),
            'totalOffers' => JobOffer::count(),
            'activeOffers' => JobOffer::where('is_active', true)->count(),
            'validatedOffers' => JobOffer::where('moderation_status', JobOffer::MODERATION_VALIDATED)->count(),
            'pendingOffers' => JobOffer::where('moderation_status', JobOffer::MODERATION_PENDING)->count(),
            'lastRun' => CrawlRun::latest('started_at')->first(),
            'recentOffers' => JobOffer::latest('collected_at')->take(5)->get(),
            'recentRuns' => CrawlRun::with('source')->latest('started_at')->take(5)->get(),
        ]);
    }
}

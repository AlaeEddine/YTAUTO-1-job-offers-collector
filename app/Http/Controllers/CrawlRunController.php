<?php

namespace App\Http\Controllers;

use App\Models\CrawlRun;
use App\Models\Source;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Historique des exécutions de collecte et détail de chaque exécution.
 */
class CrawlRunController extends Controller
{
    public function index(Request $request): View
    {
        $query = CrawlRun::query()->with('source');

        if (in_array($request->query('status'), ['running', 'success', 'partial', 'failed'], true)) {
            $query->where('status', $request->query('status'));
        }
        if ($sourceId = $request->query('source_id')) {
            $query->where('source_id', (int) $sourceId);
        }

        return view('runs.index', [
            'runs' => $query->latest('started_at')->paginate(25)->withQueryString(),
            'sources' => Source::orderBy('name')->get(),
        ]);
    }

    public function show(CrawlRun $run): View
    {
        return view('runs.show', [
            'run' => $run->load('source'),
            'crawlErrors' => $run->errors()->latest('id')->limit(200)->get(),
        ]);
    }
}

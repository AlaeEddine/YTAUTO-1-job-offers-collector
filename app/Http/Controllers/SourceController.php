<?php

namespace App\Http\Controllers;

use App\Http\Requests\SourceRequest;
use App\Models\Source;
use App\Support\BackgroundCommand;
use Illuminate\Http\RedirectResponse;

/**
 * CRUD des sources à crawler : ajout, modification, activation/désactivation,
 * suppression et collecte immédiate d'une source précise.
 */
class SourceController extends Controller
{
    public function index()
    {
        return view('sources.index', [
            'sources' => Source::withCount('jobOffers')->orderBy('name')->paginate(25),
        ]);
    }

    public function create()
    {
        return view('sources.form', [
            'source' => new Source([
                'site_type' => 'job_board',
                'frequency_minutes' => 1440,
                'delay_seconds' => 2,
                'max_pages_per_run' => 5,
                'is_active' => true,
                'selectors' => null,
                'pagination' => ['method' => 'none'],
            ]),
        ]);
    }

    public function store(SourceRequest $request)
    {
        $source = Source::create($this->payload($request));
        $source->save();

        return redirect()->route('sources.index')
            ->with('success', sprintf('Source « %s » créée.', $source->name));
    }

    public function edit(Source $source)
    {
        return view('sources.form', ['source' => $source]);
    }

    public function update(SourceRequest $request, Source $source)
    {
        $source->fill($this->payload($request))->save();

        return redirect()->route('sources.index')
            ->with('success', sprintf('Source « %s » mise à jour.', $source->name));
    }

    public function destroy(Source $source)
    {
        $name = $source->name;
        $source->delete();

        return redirect()->route('sources.index')
            ->with('success', sprintf('Source « %s » supprimée (offres et historique associés également supprimés).', $name));
    }

    /** Active ou désactive une source. */
    public function toggle(Source $source): RedirectResponse
    {
        $source->is_active = ! $source->is_active;
        $source->save();

        $label = $source->is_active ? 'activée' : 'désactivée';

        return redirect()->route('sources.index')
            ->with('success', sprintf('Source « %s » %s.', $source->name, $label));
    }

    /** Lance la collecte de cette seule source, en arrière-plan. */
    public function run(Source $source): RedirectResponse
    {
        BackgroundCommand::artisan(['crawler:run', '--source='.$source->id]);

        // Laisse le temps à la ligne d'historique d'être créée.
        usleep(400000);

        return redirect()->route('runs.index')
            ->with('success', sprintf('Collecte de « %s » lancée en arrière-plan.', $source->name));
    }

    /**
     * Construit les attributs enregistrables à partir du formulaire validé.
     *
     * @return array<string, mixed>
     */
    private function payload(SourceRequest $request): array
    {
        $data = $request->validated();

        return [
            'name' => $data['name'],
            'start_url' => $data['start_url'],
            'site_type' => $data['site_type'],
            'selectors' => $request->selectorsConfig(),
            'pagination' => $request->paginationConfig(),
            'frequency_minutes' => (int) $data['frequency_minutes'],
            'delay_seconds' => max(1, (int) $data['delay_seconds']),
            'max_pages_per_run' => max(1, (int) $data['max_pages_per_run']),
            'is_active' => $request->boolean('is_active'),
            'notes' => $data['notes'] ?? null,
        ];
    }
}

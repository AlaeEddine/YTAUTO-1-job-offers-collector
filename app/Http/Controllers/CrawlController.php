<?php

namespace App\Http\Controllers;

use App\Models\Source;
use App\Support\BackgroundCommand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Déclenchement de la collecte depuis l'interface : bouton « Lancer le crawler ».
 * L'exécution part en arrière-plan ; l'historique se met à jour au fil de l'eau.
 */
class CrawlController extends Controller
{
    public function start(Request $request): RedirectResponse
    {
        $request->validate(['source_id' => ['nullable', 'integer', 'exists:sources,id']]);

        $arguments = ['--all'];
        $label = 'Toutes les sources actives';

        if ($sourceId = $request->input('source_id')) {
            $source = Source::findOrFail((int) $sourceId);
            $arguments = ['--source='.$source->id];
            $label = sprintf('Source « %s »', $source->name);
        }

        BackgroundCommand::artisan(['crawler:run', ...$arguments]);

        // Laisse le temps à la première ligne d'historique d'être créée.
        usleep(400000);

        return redirect()->route('runs.index')
            ->with('success', sprintf('Collecte lancée en arrière-plan — %s.', $label));
    }
}

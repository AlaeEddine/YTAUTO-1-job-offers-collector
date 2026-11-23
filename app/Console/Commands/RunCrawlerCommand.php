<?php

namespace App\Console\Commands;

use App\Models\CrawlRun;
use App\Models\Source;
use App\Services\CrawlerRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Commande de collecte : parcourt les sources actives enregistrées en base
 * (jamais une liste codée en dur) et déclenche le crawler pour chacune.
 */
class RunCrawlerCommand extends Command
{
    protected $signature = 'crawler:run
        {--source=* : Identifiant(s) de source(s) à collecter}
        {--all : Collecter toutes les sources actives}
        {--due : Collecter uniquement les sources actives dont la fréquence est échue}';

    protected $description = 'Exécute la collecte des offres sur les sources actives (crawler Playwright)';

    public function handle(CrawlerRunner $runner): int
    {
        $sourceIds = $this->option('source');
        $all = (bool) $this->option('all');
        $due = (bool) $this->option('due');

        if ($sourceIds === [] && ! $all && ! $due) {
            $this->error('Précisez au moins une option : --source=ID, --all ou --due.');

            return self::INVALID;
        }

        $query = Source::query();

        if ($sourceIds !== []) {
            $query->whereIn('id', array_map('intval', $sourceIds));
        } elseif ($all) {
            $query->where('is_active', true);
        } else {
            $query->where('is_active', true);
        }

        $sources = $query->orderBy('id')->get();

        if ($due) {
            // Fréquence échue uniquement : jamais exécutée ou dernière collecte dépassée.
            $sources = $sources->filter(fn (Source $source) => $source->isDue())->values();
        }

        if ($sources->isEmpty()) {
            $this->info('Aucune source à collecter (aucune source correspondante ou toutes récemment exécutées).');

            return self::SUCCESS;
        }

        $trigger = $due && ! $all && $sourceIds === [] ? 'scheduled' : 'manual';
        $batchId = (string) Str::uuid();

        $this->info(sprintf('Collecte de %d source(s) — lot %s', $sources->count(), $batchId));

        $rows = [];
        $hasFailures = false;

        foreach ($sources as $source) {
            $this->line(sprintf('→ [%s] %s', $source->id, $source->name));

            $run = $runner->runSource($source, $trigger, $batchId);
            $run->refresh();
            $hasFailures = $hasFailures || $run->status === CrawlRun::STATUS_FAILED;

            $rows[] = [
                $run->id,
                $source->name,
                $run->status,
                $run->pages_crawled,
                $run->offers_found,
                $run->offers_added,
                $run->offers_updated,
                $run->offers_duplicates + $run->offers_skipped_validated,
                $run->errors_count,
            ];
        }

        $this->newLine();
        $this->table(
            ['Run', 'Source', 'Statut', 'Pages', 'Trouvées', 'Ajoutées', 'MàJ', 'Ignorées', 'Erreurs'],
            $rows
        );

        // Un cron doit pouvoir détecter une collecte ratée : renvoyer
        // SUCCESS même quand toutes les sources ont échoué rendait la
        // supervision aveugle.
        return $hasFailures ? self::FAILURE : self::SUCCESS;
    }
}

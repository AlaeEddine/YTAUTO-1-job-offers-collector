<?php

namespace App\Services;

use App\Models\CrawlError;
use App\Models\CrawlRun;
use App\Models\Source;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Orchestre l'exécution du crawler Node/Playwright pour une source :
 * écrit la configuration (lue en base), lance le processus Node,
 * récupère le résultat JSON, importe les offres et clôture l'exécution.
 */
class CrawlerRunner
{
    /** Nombre maximal d'erreurs conservées dans la table crawl_errors par exécution. */
    public const MAX_STORED_ERRORS = 100;

    public function __construct(private OfferImporter $importer) {}

    /**
     * Exécute la collecte pour une source et renvoie l'historique de l'exécution.
     */
    public function runSource(Source $source, string $triggerType = 'manual', ?string $batchId = null): CrawlRun
    {
        $run = CrawlRun::create([
            'batch_id' => $batchId,
            'source_id' => $source->id,
            'trigger_type' => $triggerType,
            'status' => CrawlRun::STATUS_RUNNING,
            'started_at' => now(),
        ]);

        $configFile = null;
        $outputFile = null;

        try {
            $workdir = storage_path('app/crawler');
            File::ensureDirectoryExists($workdir);
            $configFile = $workdir.'/run-'.$run->id.'-config.json';
            $outputFile = $workdir.'/run-'.$run->id.'-result.json';
            File::put($configFile, json_encode($this->buildConfig($source), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            if (File::exists($outputFile)) {
                File::delete($outputFile);
            }

            $nodeBinary = config('crawler.node_binary', env('CRAWLER_NODE_BINARY', 'node'));
            $script = base_path('crawler/index.js');

            $process = new Process(
                [$nodeBinary, $script, '--config', $configFile, '--out', $outputFile],
                base_path(),
                null,
                null,
                null
            );
            $process->setTimeout(null);
            $process->start();
            $process->wait();
            $stderr = $process->getErrorOutput();

            $payload = File::exists($outputFile) ? json_decode((string) File::get($outputFile), true) : null;

            if (! is_array($payload)) {
                $message = 'Le crawler n\'a produit aucun résultat exploitable.';
                $tail = trim($stderr) !== '' ? mb_substr(trim($stderr), 0, 400) : '';
                $this->recordError($run, $source, 'error', $message.' '.($tail !== '' ? 'Détail : '.$tail : ''), ['exit_code' => $process->getExitCode()]);
                $run->status = CrawlRun::STATUS_FAILED;
                $run->message = $message;

                return $this->finish($run, $source);
            }

            $rawOffers = is_array($payload['offers'] ?? null) ? $payload['offers'] : [];
            $run->offers_found = count($rawOffers);
            $run->pages_crawled = (int) ($payload['pagesCrawled'] ?? 0);

            // Enregistrement des erreurs rencontrées par le crawler.
            $crawlerErrors = is_array($payload['errors'] ?? null) ? $payload['errors'] : [];
            foreach (array_slice($crawlerErrors, 0, self::MAX_STORED_ERRORS) as $error) {
                $this->recordError(
                    $run,
                    $source,
                    ($error['level'] ?? 'warning') === 'error' ? 'error' : 'warning',
                    (string) ($error['message'] ?? 'Erreur inconnue du crawler'),
                    is_array($error['context'] ?? null) ? $error['context'] : null
                );
            }

            // Import des offres dans la base (dédoublonnage inclus).
            $this->importer->import($source, $run, $rawOffers);

            $run->status = match ($payload['status'] ?? CrawlRun::STATUS_SUCCESS) {
                CrawlRun::STATUS_FAILED => CrawlRun::STATUS_FAILED,
                default => ($run->errors_count > 0 || count($crawlerErrors) > 0) ? CrawlRun::STATUS_PARTIAL : CrawlRun::STATUS_SUCCESS,
            };
            $run->message = mb_substr((string) ($payload['message'] ?? ''), 0, 500) ?: null;

            return $this->finish($run, $source);
        } catch (Throwable $e) {
            $this->recordError($run, $source, 'error', 'Échec de la collecte : '.$e->getMessage());
            $run->status = CrawlRun::STATUS_FAILED;
            $run->message = mb_substr($e->getMessage(), 0, 500);

            return $this->finish($run, $source);
        } finally {
            foreach ([$configFile, $outputFile] as $file) {
                if ($file !== null && File::exists($file)) {
                    File::delete($file);
                }
            }
        }
    }

    /**
     * Construit la configuration JSON passée au crawler Node.
     * Toute la logique d'extraction vient de la base, rien n'est codé en dur.
     *
     * @return array<string, mixed>
     */
    private function buildConfig(Source $source): array
    {
        return [
            'sourceId' => $source->id,
            'name' => $source->name,
            'startUrl' => $source->start_url,
            'selectors' => $source->selectors ?? [],
            'pagination' => $source->pagination ?? ['method' => 'none'],
            // Limites d'accès : délai entre requêtes et plafond de pages par exécution.
            'delayMs' => max(500, (int) $source->delay_seconds * 1000),
            'maxPages' => max(1, (int) $source->max_pages_per_run),
            'timeoutMs' => 90000,
        ];
    }

    /**
     * Clôture une exécution : compteurs, horodatages, mise à jour de la source.
     */
    private function finish(CrawlRun $run, Source $source): CrawlRun
    {
        $run->finished_at = now();
        $run->save();

        // Un échec ne doit pas faire croire à --due que la source vient
        // d'être collectée : elle doit être retentée au prochain passage.
        // Un run « partial » a bien ramené des offres et compte comme
        // collecté.
        if ($run->status !== CrawlRun::STATUS_FAILED) {
            $source->last_run_at = now();
            $source->save();
        }

        return $run;
    }

    /**
     * Enregistre une erreur liée à l'exécution (crawler ou import).
     *
     * @param  array<string, mixed>|null  $context
     */
    private function recordError(CrawlRun $run, Source $source, string $level, string $message, ?array $context = null): void
    {
        CrawlError::create([
            'crawl_run_id' => $run->id,
            'source_id' => $source->id,
            'level' => $level,
            'message' => mb_substr($message, 0, 1000),
            'context' => $context,
        ]);
        $run->errors_count++;
    }
}

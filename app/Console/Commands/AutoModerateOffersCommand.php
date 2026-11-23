<?php

namespace App\Console\Commands;

use App\Models\JobOffer;
use App\Services\OfferAutoValidator;
use Illuminate\Console\Command;

/**
 * offers:auto-moderate — valide automatiquement les offres complètes.
 *
 * Le pipeline L2/L3/L4 ne consomme que les offres `validated`. Sans cette
 * commande, 300+ annonces valides resteraient bloquées en `pending`.
 * Les offres incomplètes ou illisibles restent en `pending` (revue humaine).
 */
class AutoModerateOffersCommand extends Command
{
    protected $signature = 'offers:auto-moderate
        {--dry-run : Afficher le résultat sans modifier les offres}
        {--limit=1000 : Nombre maximum d\'offres examinées}';

    protected $description = 'Valide automatiquement les offres complètes, lisibles et récentes';

    public function handle(OfferAutoValidator $validator): int
    {
        $query = JobOffer::query()
            ->where('is_active', true)
            ->where('moderation_status', JobOffer::MODERATION_PENDING)
            ->where(function ($q) {
                $q->whereNull('application_deadline')
                    ->orWhereDate('application_deadline', '>=', now()->toDateString());
            })
            ->orderByDesc('id')
            ->limit(max(1, (int) $this->option('limit')));

        $promoted = [];
        $reasons = [];
        $examined = 0;

        foreach ($query->get() as $offer) {
            $examined++;
            $result = $validator->evaluate($offer);

            if (! $result['ok']) {
                $reasons[$result['reason']] = ($reasons[$result['reason']] ?? 0) + 1;

                continue;
            }

            $promoted[] = $offer;

            if (! $this->option('dry-run')) {
                $offer->moderation_status = JobOffer::MODERATION_VALIDATED;
                $offer->save();
            }
        }

        $this->components->twoColumnDetail('Offres examinées', (string) $examined);
        $this->components->twoColumnDetail(
            $this->option('dry-run') ? 'Seraient validées' : 'Validées automatiquement',
            (string) count($promoted)
        );

        foreach ($reasons as $reason => $count) {
            $this->components->twoColumnDetail('  laissées en attente — '.$reason, (string) $count);
        }

        if ($promoted !== []) {
            $this->newLine();
            $this->table(
                ['#', 'Offre', 'Société', 'Ville'],
                array_map(static fn (JobOffer $offer): array => [
                    $offer->id,
                    mb_strimwidth((string) $offer->title, 0, 70, '…'),
                    $offer->company ?: '—',
                    $offer->location ?: '—',
                ], array_slice($promoted, 0, 15))
            );

            if (count($promoted) > 15) {
                $this->line('  … et '.(count($promoted) - 15).' autre(s).');
            }
        }

        $this->components->info(
            $this->option('dry-run')
                ? 'Simulation : aucune offre modifiée.'
                : 'Les offres validées sont désormais visibles dans job_offers_published pour L2.'
        );

        return self::SUCCESS;
    }
}

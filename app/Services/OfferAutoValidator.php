<?php

namespace App\Services;

use App\Models\JobOffer;
use Illuminate\Support\Carbon;

/**
 * Contrôle qualité automatique d'une offre collectée.
 *
 * Objectif : alimenter le pipeline vidéo avec les offres réellement
 * exploitables, sans revue manuelle de 300+ annonces. Seules les offres
 * complètes, lisibles, récentes et non expirées passent en `validated`.
 * Rien n'est inventé ni corrigé : une offre incomplète reste `pending`
 * pour une revue humaine.
 */
class OfferAutoValidator
{
    public const MIN_DESCRIPTION = 200;

    public const MIN_TITLE = 8;

    public const MAX_AGE_DAYS = 60;

    /**
     * @return array{ok: bool, reason: string}
     */
    public function evaluate(JobOffer $offer): array
    {
        $title = trim((string) $offer->title);

        if (mb_strlen($title) < self::MIN_TITLE) {
            return $this->no('titre trop court');
        }

        if (preg_match('/\b(lorem ipsum|test test|xxxx+|offre de test)\b/iu', $title)) {
            return $this->no('titre de test');
        }

        $url = trim((string) $offer->original_url);

        if (! preg_match('~^https?://~i', $url)) {
            return $this->no('lien d\'annonce absent');
        }

        $description = $this->cleanText((string) $offer->description);

        if (mb_strlen($description) < self::MIN_DESCRIPTION) {
            return $this->no('description trop courte');
        }

        $letters = preg_match_all('/\p{L}/u', $description);
        $visible = preg_match_all('/\S/u', $description);

        if ($visible === 0 || ($letters / $visible) < 0.55) {
            return $this->no('description illisible');
        }

        if ($offer->application_deadline !== null
            && Carbon::parse($offer->application_deadline)->lt(Carbon::today())) {
            return $this->no('offre expirée');
        }

        $date = $offer->published_at ?? $offer->collected_at;

        if ($date !== null && Carbon::parse($date)->lt(Carbon::today()->subDays(self::MAX_AGE_DAYS))) {
            return $this->no('annonce trop ancienne');
        }

        return ['ok' => true, 'reason' => 'complète et récente'];
    }

    /** @return array{ok: false, reason: string} */
    private function no(string $reason): array
    {
        return ['ok' => false, 'reason' => $reason];
    }

    private function cleanText(string $text): string
    {
        $text = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}

<?php

namespace App\Services;

/**
 * Analyse un texte de salaire brut provenant du crawling
 * (ex. « 10 000 - 15 000 DH / mois », « entre 8 000 et 12 000 MAD »).
 *
 * Règle absolue : ne JAMAIS inventer. Si aucun montant n'est identifiable,
 * ou si la mention est vague (« à négocier », « compétitif »), tout reste NULL.
 */
class SalaryParser
{
    /**
     * @return array{min: float|null, max: float|null, currency: string|null, periodicity: string|null}
     */
    public function parse(?string $raw): array
    {
        $result = ['min' => null, 'max' => null, 'currency' => null, 'periodicity' => null];

        if ($raw === null) {
            return $result;
        }

        $text = mb_strtolower((string) $raw);
        $text = str_replace(["\u{00A0}", "\u{202F}", '’'], [' ', "'", "'"], $text);
        // Les chiffres arabo-indiens/persans et les séparateurs arabes sont
        // ramenés à leurs équivalents latins. Cela ne change RIEN aux montants
        // déjà écrits en chiffres latins : « 500 000 », « 500,000 » et
        // « 500.000 » gardent exactement la même valeur (cinq cent mille).
        $text = self::normalizeDigits($text);
        // « 14000DH » : sans espace, le lookahead du regex de nombres
        // backtrackait (14000 → 1400) et \b de detectCurrency() échouait
        // entre un chiffre et une lettre (devise perdue). On sépare
        // explicitement chiffre et lettre AVANT toute extraction.
        $text = (string) preg_replace('/(?<=\d)(?=\p{L})/u', ' ', $text);
        $text = (string) preg_replace('/\s+/', ' ', trim($text));

        if ($text === '') {
            return $result;
        }

        $result['currency'] = $this->detectCurrency($text);
        $result['periodicity'] = $this->detectPeriodicity($text);

        $numbers = $this->extractNumbers($text);

        if ($numbers === []) {
            // Aucun montant identifiable : tout reste NULL, aucune invention.
            return $result;
        }

        if (count($numbers) === 1) {
            $value = $numbers[0];
            if ($this->hasMaxOnlyKeyword($text)) {
                $result['max'] = $value;
            } elseif ($this->hasMinOnlyKeyword($text)) {
                $result['min'] = $value;
            } else {
                $result['min'] = $value;
                $result['max'] = $value;
            }

            return $result;
        }

        $min = $numbers[0];
        $max = $numbers[1];
        if ($min > $max) {
            [$min, $max] = [$max, $min];
        }
        $result['min'] = $min;
        $result['max'] = $max;

        return $result;
    }

    /** Chiffres et séparateurs arabes => écriture latine, sans effet sur le FR. */
    private static function normalizeDigits(string $text): string
    {
        return strtr($text, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٬' => ',', '٫' => '.',
        ]);
    }

    /**
     * @return float[]
     */
    private function extractNumbers(string $text): array
    {
        // Un nombre = chiffres + séparateurs de milliers (espace, point, virgule)
        // + éventuelles décimales, suivi facultativement d'un « k » de millier.
        preg_match_all(
            '/(\d+(?:[ .,]\d{3})*(?:[.,]\d{1,2})?)\s*(k)?(?=\s|$|[^\p{L}\p{N}])/u',
            $text,
            $matches,
            PREG_SET_ORDER
        );

        $values = [];
        foreach ($matches as $match) {
            $value = $this->normalizeNumber($match[1]);
            if ($value === null) {
                continue;
            }
            if (! empty($match[2])) {
                $value *= 1000;
            }
            if ($value > 0) {
                $values[] = round($value, 2);
            }
            if (count($values) >= 4) {
                break;
            }
        }

        return $values;
    }

    private function normalizeNumber(string $raw): ?float
    {
        $raw = str_replace(' ', '', $raw);
        if ($raw === '' || ! preg_match('/^\d+(?:[.,]\d+)?$/', $raw)) {
            return null;
        }

        $parts = preg_split('/[.,]/', $raw);
        $count = count($parts);

        if ($count === 1) {
            return (float) $raw;
        }

        // « 12.000 » / « 12,000 » / « 1 234 567 » : groupes de milliers.
        $thousandGroups = true;
        for ($i = 1; $i < $count; $i++) {
            if (strlen($parts[$i]) !== 3) {
                $thousandGroups = false;
                break;
            }
        }

        if ($thousandGroups) {
            return (float) implode('', $parts);
        }

        // Deux groupes dont le dernier est court : décimales (« 16,29 », « 12.5 »).
        if ($count === 2 && strlen($parts[1]) <= 2) {
            return (float) $parts[0].'.'.$parts[1];
        }

        // Autres cas ambigus : on conserve les chiffres.
        return (float) implode('', $parts);
    }

    private function detectCurrency(string $text): ?string
    {
        // Lookarounds « lettre seulement » plutôt que \b : \b ne fonctionne
        // pas entre un chiffre et une lettre (ex. « 14000DH »).
        if (preg_match('/(?<!\p{L})(dh|dhs|mad|dirhams?)(?!\p{L})/u', $text)
            || preg_match('/(درهم|دراهم|ديرهم)/u', $text)) {
            return 'MAD';
        }
        if (preg_match('/(€|(?<!\p{L})eur(?!\p{L})|(?<!\p{L})euros?(?!\p{L}))/u', $text)) {
            return 'EUR';
        }
        if (preg_match('/(\$|(?<!\p{L})usd(?!\p{L})|(?<!\p{L})dollars?(?!\p{L}))/u', $text)) {
            return 'USD';
        }
        if (preg_match('/(£|(?<!\p{L})gbp(?!\p{L})|(?<!\p{L})livres?(?!\p{L}))/u', $text)) {
            return 'GBP';
        }

        // Aucune devise identifiable : NULL (jamais inventée).
        return null;
    }

    private function detectPeriodicity(string $text): ?string
    {
        if (preg_match('/\b(mois|mensuel(le)?|mensuellement|\/\s*mois)\b/u', $text)) {
            return 'mensuel';
        }
        if (preg_match('/\b(an(s)?|annuel(le)?|annuellement|\/\s*an)\b/u', $text)) {
            return 'annuel';
        }
        if (preg_match('/\b(semaine|hebdomadaire|\/\s*semaine)\b/u', $text)) {
            return 'hebdomadaire';
        }
        if (preg_match('/(\/\s*h\b|\bpar heure\b|\bhoraire\b|\bde l\'heure\b)/u', $text)) {
            return 'horaire';
        }
        if (preg_match('/\b(jour|journalier|\/\s*jour)\b/u', $text)) {
            return 'journalier';
        }

        return null;
    }

    private function hasMinOnlyKeyword(string $text): bool
    {
        return (bool) preg_match('/(à partir de|a partir de|au moins|minimum|min\.|dès)/u', $text);
    }

    private function hasMaxOnlyKeyword(string $text): bool
    {
        return (bool) preg_match('/(jusqu\'à|jusqua|au plus|maximum|max\.|plafond)/u', $text);
    }
}

<?php

namespace App\Services;

use App\Models\CrawlError;
use App\Models\CrawlRun;
use App\Models\JobOffer;
use App\Models\Source;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Importe les offres brutes fournies par le crawler dans la base :
 *  - dédoublonnage prioritaire sur l'URL originale ;
 *  - en complément, sur société + intitulé + localisation (dedup_key) ;
 *  - les offres déjà VALIDÉES ne sont jamais modifiées sans intervention humaine ;
 *  - une information absente reste NULL, aucune valeur n'est inventée.
 */
class OfferImporter
{
    public function __construct(private SalaryParser $salaryParser) {}

    /**
     * @param  array<int, array<string, mixed>>  $rawOffers
     */
    public function import(Source $source, CrawlRun $run, array $rawOffers): void
    {
        // Une erreur en cours de lot ne doit jamais laisser un import
        // partiel : toutes les offres du lot sont créées, ou aucune.
        DB::transaction(function () use ($source, $run, $rawOffers): void {
            foreach ($rawOffers as $index => $raw) {
                $this->importOne($source, $run, $offer = $this->normalize($raw, $source), $index);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $offer
     */
    private function importOne(Source $source, CrawlRun $run, array $offer, int $index): void
    {
        if ($offer['title'] === null) {
            $this->logError($run, $source, 'warning', 'Offre ignorée : intitulé absent.', [
                'index' => $index,
                'url' => $offer['original_url'],
            ]);

            return;
        }

        // 1) Dédoublonnage principal : URL originale.
        $existing = $offer['original_url']
            ? JobOffer::where('original_url', $offer['original_url'])->first()
            : null;

        if ($existing !== null) {
            if ($existing->moderation_status === JobOffer::MODERATION_VALIDATED
                || $existing->manually_edited_at !== null) {
                // Offre validée ou corrigée à la main : le crawler ne la
                // modifie pas, sinon il écraserait une décision humaine.
                $run->offers_skipped_validated++;

                return;
            }

            $this->updateExisting($existing, $offer);
            $run->offers_updated++;

            return;
        }

        // 2) Dédoublonnage complémentaire : société + intitulé + localisation.
        $dedupKey = JobOffer::computeDedupKey(
            $offer['company'],
            $offer['title'],
            $offer['location']
        );

        if ($dedupKey !== null && JobOffer::where('dedup_key', $dedupKey)->exists()) {
            $run->offers_duplicates++;

            return;
        }

        // 3) Nouvelle offre.
        JobOffer::create($offer + [
            'source_id' => $source->id,
            'source_site_name' => $source->name,
            'collected_at' => now(),
            'is_active' => true,
            'moderation_status' => JobOffer::MODERATION_PENDING,
            'dedup_key' => $dedupKey,
        ]);
        $run->offers_added++;
    }

    /**
     * Met à jour une offre existante (non validée) : seules les valeurs
     * fraîchement extraites non nulles remplacent l'existant, jamais l'inverse.
     *
     * @param  array<string, mixed>  $offer
     */
    private function updateExisting(JobOffer $existing, array $offer): void
    {
        $attributes = [
            'title',
            'company',
            'location',
            'contract_type',
            'experience',
            'education_level',
            'skills',
            'description',
            'published_at',
            'application_deadline',
            'salary_min',
            'salary_max',
            'salary_currency',
            'salary_periodicity',
        ];

        $changes = [];
        foreach ($attributes as $attribute) {
            if (array_key_exists($attribute, $offer) && $offer[$attribute] !== null) {
                $changes[$attribute] = $offer[$attribute];
            }
        }
        $existing->fill($changes)->save();
    }

    /**
     * Normalise une offre brute du crawler vers les colonnes de la base.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalize(array $raw, Source $source): array
    {
        $str = function (?string $value, int $limit): ?string {
            $value = trim((string) $value);
            if ($value === '') {
                return null;
            }

            return mb_substr($value, 0, $limit);
        };

        $salary = $this->salaryParser->parse(is_string($raw['salary'] ?? null) ? $raw['salary'] : null);
        $locationRaw = is_string($raw['location'] ?? null) ? $raw['location'] : null;

        // Le collecteur colle parfois « Salaire mensuel : 14 000 DHS » dans la
        // ville. On REMONTE le montant dans les colonnes salaire (champs vides
        // uniquement) : aucune information n'est perdue et `location` reste
        // intacte, donc le dedup par ville ne change pas. La garde sur le
        // mot-clé évite de prendre un numéro de quartier pour un salaire.
        if ($salary['min'] === null && $salary['max'] === null
            && $locationRaw !== null
            && preg_match('/(?:salaire|r[ée]mun[ée]ration|راتب|أجر)/iu', $locationRaw)) {
            $fromLocation = $this->salaryParser->parse($locationRaw);

            if ($fromLocation['min'] !== null || $fromLocation['max'] !== null) {
                $salary = $fromLocation;
            }
        }

        // Compétences : liste ou texte libre.
        $skills = $raw['skills'] ?? null;
        if (is_array($skills)) {
            $skills = implode(', ', array_filter(array_map('trim', $skills)));
        }

        // Description : texte propre, sans scripts ni balises.
        $description = $raw['description'] ?? null;
        if (is_string($description) && $description !== '') {
            $description = trim((string) preg_replace(
                ['@<script[^>]*>.*?</script>@si', '@<style[^>]*>.*?</style>@si', '@\s*\n\s*\n\s*@'],
                ['', '', "\n\n"],
                strip_tags((string) preg_replace('/<br\s*\/?>/i', "\n", $description))
            ));
        }

        return [
            'title' => $str($raw['title'] ?? null, 300),
            'company' => $str($raw['company'] ?? null, 200),
            'location' => $str($locationRaw, 200),
            'contract_type' => $str($raw['contract_type'] ?? null, 60),
            'experience' => $str($raw['experience'] ?? null, 100),
            'education_level' => $str($raw['education_level'] ?? null, 100),
            'skills' => $str($skills, 2000),
            'description' => $description !== '' ? $description : null,
            'published_at' => $this->parseDate($raw['published_at'] ?? null),
            'application_deadline' => $this->parseDate($raw['application_deadline'] ?? null),
            'salary_min' => $salary['min'],
            'salary_max' => $salary['max'],
            'salary_currency' => $salary['currency'],
            'salary_periodicity' => $salary['periodicity'],
            'original_url' => $this->normalizeUrl($raw['url'] ?? null),
        ];
    }

    /**
     * Canonise une URL comme le fait le crawler (new URL(...).toString()
     * après suppression du hash) : schéma et hôte en minuscules, port
     * par défaut retiré, slash final ajouté. Sans cela, la même offre
     * pouvait être stockée deux fois avec « Exemple.MA » et « exemple.ma ».
     */
    private function normalizeUrl(mixed $url): ?string
    {
        $url = trim((string) ($url ?? ''));
        if ($url === '') {
            return null;
        }
        $url = (string) preg_replace('/#.*$/', '', $url);
        if (! preg_match('~^https?://~i', $url)) {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['host'])) {
            // URL invalide pour parse_url : on conserve le comportement
            // historique plutôt que de perdre l'offre.
            return mb_substr($url, 0, 600);
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower((string) $parts['host']);
        $port = isset($parts['port']) ? (int) $parts['port'] : null;

        if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) {
            $port = null;
        }

        $path = (string) ($parts['path'] ?? '');
        if ($path === '') {
            $path = '/';
        }

        $canonical = $scheme.'://'.$host.($port !== null ? ':'.$port : '').$path;

        if (isset($parts['query']) && $parts['query'] !== '') {
            $canonical .= '?'.$parts['query'];
        }

        return mb_substr($canonical, 0, 600);
    }

    /**
     * Analyse une date en français (« 15/10/2026 », « 12 mars 2026 »,
     * « il y a 3 jours », « hier », « aujourd'hui »). NULL si incomprise.
     */
    private function parseDate(mixed $raw): ?string
    {
        $value = trim((string) ($raw ?? ''));
        if ($value === '') {
            return null;
        }

        $value = str_replace(["\u{00A0}", '’'], [' ', "'"], $value);

        // Les dates relatives arabes doivent être traitées AVANT la
        // translittération : iconv(//TRANSLIT//IGNORE) supprime purement et
        // simplement les lettres arabes (يوم, أمس, …). Les chiffres
        // arabo-indiques sont aussi normalisés ici.
        $arabic = mb_strtolower($value);
        $arabic = strtr($arabic, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        if (str_contains($arabic, 'اليوم')) {
            return now()->toDateString();
        }
        if (str_contains($arabic, 'أمس') || str_contains($arabic, 'امس')) {
            return now()->subDay()->toDateString();
        }
        if (preg_match('/(?:منذ|قبل)\s*(\d+)\s*(دقيقة|دقائق|ساعة|ساعات|يوم|أيام|ايام|أسبوع|أسابيع|اسابيع)/u', $arabic, $m)) {
            $count = (int) $m[1];
            // « أيام » et « ايام » sont la même unité que « يوم » : les
            // variantes d'alef doivent être normalisées avant le test,
            // sinon 3 أيام était interprété comme 3 semaines.
            $unit = str_replace(['أ', 'إ', 'آ'], 'ا', $m[2]);

            return match (true) {
                str_contains($unit, 'دقيق') => now()->subMinutes($count)->toDateString(),
                str_contains($unit, 'ساع') => now()->subHours($count)->toDateString(),
                str_contains($unit, 'يوم') || str_contains($unit, 'يام') => now()->subDays($count)->toDateString(),
                default => now()->subWeeks($count)->toDateString(),
            };
        }

        $lower = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_strtolower($value));
        if ($lower === false) {
            $lower = mb_strtolower($value);
        }
        $lower = trim($lower);

        // Dates relatives (FR/EN). « semoin » était une faute de frappe
        // historique : les deux graphies restent acceptées pour ne pas
        // régresser sur les anciennes sources.
        if (preg_match('/\b(aujourd\'hui|today)\b/', $lower)) {
            return now()->toDateString();
        }
        if (preg_match('/\b(hier|yesterday)\b/', $lower)) {
            return now()->subDay()->toDateString();
        }
        if (preg_match('/il y a\s+(\d+)\s+(minute|heur|jour|semaine|semoin)/', $lower, $m)) {
            $count = (int) $m[1];

            return match (true) {
                str_starts_with($m[2], 'minute') => now()->subMinutes($count)->toDateString(),
                str_starts_with($m[2], 'heur') => now()->subHours($count)->toDateString(),
                str_starts_with($m[2], 'jour') => now()->subDays($count)->toDateString(),
                default => now()->subWeeks($count)->toDateString(),
            };
        }

        // Formats numériques classiques.
        $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'd/m/y', 'Y/m/d'];
        foreach ($formats as $format) {
            try {
                $date = Carbon::createFromFormat($format, trim($value));
                if ($date !== false && checkdate((int) $date->format('n'), (int) $date->format('j'), (int) $date->format('Y'))) {
                    return $date->toDateString();
                }
            } catch (\Throwable) {
                // Essai du format suivant.
            }
        }

        // Dates littérales françaises : « 12 mars 2026 », « 3 nov. 2026 ».
        $months = [
            'jan' => 1, 'fev' => 2, 'mar' => 3, 'avr' => 4, 'mai' => 5, 'juin' => 6,
            'juil' => 7, 'aou' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
        ];
        if (preg_match('/(\d{1,2})\s+(?:de\s+)?([a-z]+\.?)(?:\s+(\d{4}))?/', $lower, $m)) {
            $monthWord = substr(preg_replace('/[^a-z]/', '', $m[2]), 0, 4);
            if (isset($months[$monthWord])) {
                $day = (int) $m[1];
                $year = isset($m[3]) ? (int) $m[3] : (int) now()->year;
                if (checkdate($months[$monthWord], $day, $year)) {
                    return sprintf('%04d-%02d-%02d', $year, $months[$monthWord], $day);
                }
            }
        }

        // Date ISO avec heure : « 2026-10-15 10:30:00 ».
        if (preg_match('/(\d{4}-\d{2}-\d{2})[ T]/', $value, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Enregistre une erreur/avertissement lié à une exécution.
     *
     * @param  array<string, mixed>  $context
     */
    private function logError(CrawlRun $run, Source $source, string $level, string $message, array $context = []): void
    {
        CrawlError::create([
            'crawl_run_id' => $run->id,
            'source_id' => $source->id,
            'level' => $level,
            'message' => mb_substr($message, 0, 1000),
            'context' => $context ?: null,
        ]);
        $run->errors_count++;
    }
}

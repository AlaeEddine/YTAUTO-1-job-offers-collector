<?php

namespace Tests\Feature;

use App\Models\CrawlRun;
use App\Models\JobOffer;
use App\Models\Source;
use App\Services\CrawlerRunner;
use App\Services\OfferImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class OfferImportSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        JobOffer::flushEventListeners();

        parent::tearDown();
    }

    private function source(): Source
    {
        return Source::create([
            'name' => 'Source test',
            'start_url' => 'https://example.test',
            'site_type' => 'job_board',
            'selectors' => [],
            'pagination' => ['method' => 'none'],
            'frequency_minutes' => 60,
            'delay_seconds' => 1,
            'max_pages_per_run' => 1,
            'is_active' => true,
        ]);
    }

    private function makeRun(Source $source): CrawlRun
    {
        return CrawlRun::create([
            'source_id' => $source->id,
            'trigger_type' => 'manual',
            'status' => CrawlRun::STATUS_RUNNING,
            'started_at' => now(),
        ]);
    }

    public function test_arabic_relative_dates_are_parsed_before_ascii_transliteration(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-22 12:00:00'));

        $source = $this->source();
        $run = $this->makeRun($source);

        app(OfferImporter::class)->import($source, $run, [
            [
                'title' => 'Médecin',
                'company' => 'CHU',
                'location' => 'Rabat',
                'published_at' => 'منذ 3 أيام',
                'application_deadline' => 'أمس',
            ],
            [
                'title' => 'Infirmier',
                'company' => 'CHU',
                'location' => 'Rabat',
                'published_at' => 'il y a 2 semaines',
            ],
        ]);

        $medecin = JobOffer::where('title', 'Médecin')->firstOrFail();
        $infirmier = JobOffer::where('title', 'Infirmier')->firstOrFail();

        $this->assertSame('2026-11-19', $medecin->published_at->toDateString());
        $this->assertSame('2026-11-21', $medecin->application_deadline->toDateString());
        $this->assertSame('2026-11-08', $infirmier->published_at->toDateString());
    }

    public function test_url_deduplication_matches_crawler_canonicalization(): void
    {
        $source = $this->source();
        $run = $this->makeRun($source);

        app(OfferImporter::class)->import($source, $run, [
            [
                'title' => 'Offre A',
                'company' => 'ACME',
                'location' => 'Rabat',
                'url' => 'https://Exemple.MA:443/offres/123?lang=fr#section',
            ],
            [
                'title' => 'Offre A (copie)',
                'company' => 'ACME',
                'location' => 'Rabat',
                'url' => 'https://exemple.ma/offres/123?lang=fr',
            ],
        ]);

        $this->assertSame(1, JobOffer::count());
        $this->assertSame(
            'https://exemple.ma/offres/123?lang=fr',
            JobOffer::firstOrFail()->original_url
        );
    }

    public function test_crawler_never_overwrites_a_manually_edited_offer(): void
    {
        $source = $this->source();
        $run = $this->makeRun($source);

        $offer = JobOffer::create([
            'source_id' => $source->id,
            'title' => 'Titre corrigé à la main',
            'company' => 'ACME',
            'location' => 'Rabat',
            'original_url' => 'https://example.test/offre/1',
            'manually_edited_at' => now()->subMinute(),
            'salary_min' => 15000,
            'salary_currency' => 'MAD',
        ]);

        app(OfferImporter::class)->import($source, $run, [
            [
                'title' => 'Titre brut du crawler',
                'company' => 'ACME',
                'location' => 'Rabat',
                'url' => 'https://example.test/offre/1',
                'salary_min' => 9999,
                'salary_currency' => 'MAD',
            ],
        ]);

        $offer->refresh();
        $this->assertSame('Titre corrigé à la main', $offer->title);
        $this->assertSame('15000.00', (string) $offer->salary_min);
        // Les compteurs sont consolidés en mémoire puis persistés par
        // CrawlerRunner::finish() ; ici on appelle l'importeur directement.
        $this->assertSame(1, $run->offers_skipped_validated);
        $this->assertSame(0, (int) $run->offers_updated);
    }

    public function test_import_is_atomic_when_an_offer_fails_mid_batch(): void
    {
        $source = $this->source();
        $run = $this->makeRun($source);

        JobOffer::creating(function (JobOffer $offer): void {
            if ($offer->title === 'BOOM') {
                throw new \RuntimeException('Simulation d\'échec en cours de lot.');
            }
        });

        try {
            app(OfferImporter::class)->import($source, $run, [
                ['title' => 'Première offre', 'company' => 'ACME', 'location' => 'Casablanca'],
                ['title' => 'BOOM', 'company' => 'ACME', 'location' => 'Casablanca'],
            ]);
            $this->fail('L\'exception attendue n\'a pas été levée.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulation d\'échec en cours de lot.', $e->getMessage());
        }

        $this->assertSame(0, JobOffer::count(), 'Aucune offre du lot ne doit subsister après un échec partiel.');
    }

    public function test_failed_crawl_does_not_mark_the_source_as_recently_run(): void
    {
        $source = $this->source();
        $source->last_run_at = Carbon::parse('2026-11-01 08:00:00');
        $source->save();

        $run = $this->makeRun($source);
        $run->status = CrawlRun::STATUS_FAILED;

        $method = new \ReflectionMethod(CrawlerRunner::class, 'finish');
        $result = $method->invoke(app(CrawlerRunner::class), $run, $source);

        $this->assertSame(CrawlRun::STATUS_FAILED, $result->status);
        $this->assertSame(
            '2026-11-01 08:00:00',
            $source->fresh()->last_run_at->toDateTimeString(),
            'Une source en échec doit rester « due » pour être retentée.'
        );
    }

    public function test_successful_crawl_still_refreshes_last_run_at(): void
    {
        $source = $this->source();
        $source->last_run_at = Carbon::parse('2026-11-01 08:00:00');
        $source->save();

        $run = $this->makeRun($source);
        $run->status = CrawlRun::STATUS_PARTIAL;

        $method = new \ReflectionMethod(CrawlerRunner::class, 'finish');
        $method->invoke(app(CrawlerRunner::class), $run, $source);

        $this->assertNotSame(
            '2026-11-01 08:00:00',
            $source->fresh()->last_run_at->toDateTimeString()
        );
    }
}

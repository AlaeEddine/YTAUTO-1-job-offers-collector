<?php

namespace Database\Seeders;

use App\Models\Source;
use Illuminate\Database\Seeder;

/**
 * Source locale de démonstration : les pages du dossier demo-site/
 * sont servies sur http://127.0.0.1:8077/ pour tester le crawler
 * (pagination, détail des annonces, doublons) sans toucher à un vrai site.
 */
class DemoSourceSeeder extends Seeder
{
    public function run(): void
    {
        Source::updateOrCreate(
            ['name' => 'Site de démonstration (local)'],
            [
                'start_url' => 'http://127.0.0.1:8077/',
                'site_type' => 'job_board',
                'selectors' => [
                    'list' => [
                        'container' => '.job-item',
                        'fields' => [
                            'title' => ['selector' => 'h2'],
                            'url' => ['selector' => 'h2 a', 'attr' => 'href'],
                            'company' => ['selector' => '.company'],
                            'location' => ['selector' => '.location'],
                        ],
                    ],
                    'detail' => [
                        'fields' => [
                            'salary' => ['selector' => '.salary'],
                            'contract_type' => ['selector' => '.contract'],
                            'experience' => ['selector' => '.experience'],
                            'education_level' => ['selector' => '.education'],
                            'skills' => ['selector' => '.skills li', 'multiple' => true],
                            'description' => ['selector' => '#job-description'],
                            'published_at' => ['selector' => '.publish-date', 'regex' => 'Publi[ée]e? le\s*(.+)'],
                            'application_deadline' => ['selector' => '.deadline', 'regex' => 'avant le\s*(.+)'],
                        ],
                    ],
                ],
                'pagination' => [
                    'method' => 'next_link',
                    'next_selector' => 'a.next-page',
                ],
                'frequency_minutes' => 1440,
                'delay_seconds' => 1,
                'max_pages_per_run' => 5,
                'is_active' => true,
                'notes' => 'Source locale de test : lancez « php artisan crawler:serve-demo » puis « php artisan crawler:run --source=ID ».',
                'last_run_at' => null,
            ]
        );
    }
}

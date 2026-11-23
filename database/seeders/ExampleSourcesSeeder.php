<?php

namespace Database\Seeders;

use App\Models\Source;
use Illuminate\Database\Seeder;

/**
 * Configurations d'exemple pour des sites réels marocains.
 * Elles sont créées DÉSACTIVÉES : les sélecteurs et les URL doivent être
 * vérifiés et ajustés sur le site réel avant toute activation.
 * Elles illustrent la structure attendue, rien d'autre.
 */
class ExampleSourcesSeeder extends Seeder
{
    public function run(): void
    {
        Source::updateOrCreate(
            ['name' => 'Rekrute (exemple à adapter)'],
            [
                'start_url' => 'https://www.rekrute.com/offres.html',
                'site_type' => 'job_board',
                'selectors' => [
                    'list' => [
                        'container' => '.post',
                        'fields' => [
                            'title' => ['selector' => 'h3 a', 'fallback' => ['h2 a']],
                            'url' => ['selector' => 'h3 a', 'attr' => 'href', 'fallback' => ['h2 a']],
                            'company' => ['selector' => '.dll'],
                            'location' => ['selector' => '.dfl'],
                        ],
                    ],
                    'detail' => [
                        'fields' => [
                            'salary' => ['selector' => '.salaire'],
                            'contract_type' => ['selector' => '.type-contrat'],
                            'experience' => ['selector' => '.experience'],
                            'education_level' => ['selector' => '.niveau-etude'],
                            'skills' => ['selector' => '.competences li', 'multiple' => true],
                            'description' => ['selector' => '#content-offer'],
                            'published_at' => ['selector' => '.date-publication'],
                            'application_deadline' => ['selector' => '.date-expiration', 'regex' => 'avant le\s*(.+)'],
                        ],
                    ],
                ],
                'pagination' => [
                    'method' => 'page_url',
                    'page_url_template' => 'https://www.rekrute.com/offres.html?p={page}',
                    'start_page' => 1,
                ],
                'frequency_minutes' => 720,
                'delay_seconds' => 3,
                'max_pages_per_run' => 3,
                'is_active' => false,
                'notes' => 'EXEMPLE : vérifiez l\'URL de départ et les sélecteurs sur le site réel avant activation.',
                'last_run_at' => null,
            ]
        );

        Source::updateOrCreate(
            ['name' => 'Emploi.ma (exemple à adapter)'],
            [
                'start_url' => 'https://www.emploi.ma/recherche-jobs-maroc',
                'site_type' => 'job_board',
                'selectors' => [
                    'list' => [
                        'container' => '.job-post-wrapper',
                        'fields' => [
                            'title' => ['selector' => '.post-title h5 a', 'fallback' => ['h5 a', 'a.job-title']],
                            'url' => ['selector' => '.post-title h5 a', 'attr' => 'href', 'fallback' => ['h5 a']],
                            'company' => ['selector' => '.company-name'],
                            'location' => ['selector' => '.job-function'],
                        ],
                    ],
                    'detail' => [
                        'fields' => [
                            'salary' => ['selector' => '.salary'],
                            'contract_type' => ['selector' => '.contract'],
                            'experience' => ['selector' => '.experience'],
                            'education_level' => ['selector' => '.education'],
                            'skills' => ['selector' => '.tags .tag', 'multiple' => true],
                            'description' => ['selector' => '.job-details-content'],
                            'published_at' => ['selector' => '.publish-date'],
                        ],
                    ],
                ],
                'pagination' => [
                    'method' => 'next_link',
                    'next_selector' => 'a[rel="next"]',
                ],
                'frequency_minutes' => 1440,
                'delay_seconds' => 3,
                'max_pages_per_run' => 4,
                'is_active' => false,
                'notes' => 'EXEMPLE : vérifiez l\'URL de départ et les sélecteurs sur le site réel avant activation.',
                'last_run_at' => null,
            ]
        );
    }
}

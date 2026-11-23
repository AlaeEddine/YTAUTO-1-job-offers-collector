<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Contract exposed to downstream services (Laravel 2 orchestrator).
 *
 * The view is the STABLE, read-only interface: column names and meanings do
 * not change when the collector's own tables evolve. Laravel 2 reads only
 * this view and keeps no knowledge of `job_offers`, `sources`, etc.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The published view is a MySQL reporting contract using CONCAT_WS /
        // CAST(... AS UNSIGNED). SQLite (used by the in-memory test database)
        // cannot compile it, and the tests do not read the view. Skip it
        // there; the MySQL path below is unchanged.
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement(<<<'SQL'
CREATE OR REPLACE VIEW job_offers_published AS
SELECT
    j.id,
    'validated' AS status,
    'job_offer' AS category,
    j.title,
    j.company,
    j.location,
    j.contract_type,
    j.experience,
    j.education_level,
    CASE
        WHEN j.salary_min IS NULL AND j.salary_max IS NULL THEN NULL
        ELSE TRIM(CONCAT_WS(' ',
            CASE
                WHEN j.salary_min IS NOT NULL AND j.salary_max IS NOT NULL AND j.salary_min <> j.salary_max
                    THEN CONCAT(CAST(j.salary_min AS UNSIGNED), ' - ', CAST(j.salary_max AS UNSIGNED))
                WHEN j.salary_min IS NOT NULL
                    THEN CONCAT('à partir de ', CAST(j.salary_min AS UNSIGNED))
                ELSE CONCAT('jusqu''à ', CAST(j.salary_max AS UNSIGNED))
            END,
            j.salary_currency,
            CASE j.salary_periodicity
                WHEN 'mensuel' THEN 'par mois'
                WHEN 'annuel' THEN 'par an'
                ELSE j.salary_periodicity
            END
        ))
    END AS salary,
    j.salary_min,
    j.salary_max,
    j.salary_currency,
    j.salary_periodicity,
    j.skills AS requirements,
    NULL AS benefits,
    j.description,
    j.original_url AS url,
    j.published_at,
    j.application_deadline,
    j.source_site_name AS source,
    j.collected_at,
    j.updated_at
FROM job_offers j
WHERE j.moderation_status = 'validated'
  AND j.is_active = 1
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS job_offers_published');
    }
};

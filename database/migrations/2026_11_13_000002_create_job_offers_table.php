<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_offers', function (Blueprint $table) {
            $table->id();
            // Source d'origine (NULL pour une offre saisie manuellement).
            $table->foreignId('source_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title', 300);

            // Salaire : minimum, maximum, devise et périodicité.
            // Toute information absente reste NULL — jamais de valeur inventée.
            $table->decimal('salary_min', 12, 2)->nullable();
            $table->decimal('salary_max', 12, 2)->nullable();
            $table->string('salary_currency', 10)->nullable();
            $table->string('salary_periodicity', 20)->nullable();

            $table->string('company', 200)->nullable();
            $table->string('location', 200)->nullable();
            $table->string('contract_type', 60)->nullable();
            $table->string('experience', 100)->nullable();
            $table->string('education_level', 100)->nullable();
            $table->text('skills')->nullable();
            $table->longText('description')->nullable();

            $table->date('published_at')->nullable();
            $table->date('application_deadline')->nullable();

            // URL originale de l'annonce et source d'origine (nom du site).
            $table->string('original_url', 600)->nullable();
            $table->string('source_site_name', 200)->nullable();
            // Date de collecte.
            $table->dateTime('collected_at')->nullable();

            $table->boolean('is_active')->default(true);
            // Statut de modération : pending (à traiter), validated, rejected.
            $table->string('moderation_status', 20)->default('pending');

            // Clé de dédoublonnage : société + intitulé + localisation normalisées.
            $table->string('dedup_key', 64)->nullable();

            $table->timestamps();

            // Dédoublonnage principal : URL originale.
            $table->unique('original_url', 'job_offers_original_url_unique');
            $table->index('dedup_key');
            $table->index('moderation_status');
            $table->index('is_active');
            $table->index('published_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_offers');
    }
};

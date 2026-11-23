<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('start_url', 500);
            $table->string('site_type', 50)->default('job_board');
            // Sélecteurs CSS nécessaires à l'extraction (config JSON adaptable par site).
            $table->json('selectors')->nullable();
            // Méthode de pagination et paramètres de navigation (JSON).
            $table->json('pagination')->nullable();
            // Fréquence de collecte automatique, en minutes.
            $table->unsignedInteger('frequency_minutes')->default(1440);
            // Délai d'attente entre deux requêtes (politesse, en secondes).
            $table->unsignedInteger('delay_seconds')->default(2);
            // Nombre maximal de pages de résultats parcourues par exécution.
            $table->unsignedInteger('max_pages_per_run')->default(5);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('is_active');
            $table->index('last_run_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sources');
    }
};

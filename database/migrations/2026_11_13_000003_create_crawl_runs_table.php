<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Historique des exécutions de collecte (une ligne par source exécutée,
        // regroupées par batch_id lorsqu'une exécution globale est lancée).
        Schema::create('crawl_runs', function (Blueprint $table) {
            $table->id();
            $table->string('batch_id', 36)->nullable();
            $table->foreignId('source_id')->constrained()->cascadeOnDelete();
            // Déclencheur : manual (bouton / commande), scheduled (planification).
            $table->string('trigger_type', 20)->default('manual');
            // Statut : running, success, partial, failed.
            $table->string('status', 20)->default('running');
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();

            $table->unsignedInteger('pages_crawled')->default(0);
            $table->unsignedInteger('offers_found')->default(0);
            $table->unsignedInteger('offers_added')->default(0);
            $table->unsignedInteger('offers_updated')->default(0);
            $table->unsignedInteger('offers_duplicates')->default(0);
            $table->unsignedInteger('offers_skipped_validated')->default(0);
            $table->unsignedInteger('errors_count')->default(0);
            $table->string('message', 500)->nullable();

            $table->timestamps();

            $table->index('batch_id');
            $table->index('started_at');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crawl_runs');
    }
};

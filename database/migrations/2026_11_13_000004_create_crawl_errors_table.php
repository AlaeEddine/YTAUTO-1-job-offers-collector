<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Journal des erreurs et avertissements de chaque collecte.
        Schema::create('crawl_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crawl_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->constrained()->cascadeOnDelete();
            // Niveau : warning (collecte partielle) ou error.
            $table->string('level', 10)->default('warning');
            $table->text('message');
            // Contexte : URL, sélecteur fautif, page… (JSON).
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('crawl_run_id');
            $table->index('level');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crawl_errors');
    }
};

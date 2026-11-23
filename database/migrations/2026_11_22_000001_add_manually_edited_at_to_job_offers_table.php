<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marque les offres dont un champ a été corrigé à la main. Le crawler
     * ne doit jamais écraser une correction humaine avec une valeur extraite.
     */
    public function up(): void
    {
        Schema::table('job_offers', function (Blueprint $table): void {
            $table->timestamp('manually_edited_at')->nullable()->after('moderation_status');
        });
    }

    public function down(): void
    {
        Schema::table('job_offers', function (Blueprint $table): void {
            $table->dropColumn('manually_edited_at');
        });
    }
};

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Carbon\Carbon;

/**
 * Source à crawler : définie entièrement en base (le crawler ne connaît
 * aucune liste codée en dur et n'utilise que cette table).
 */
class Source extends Model
{
    protected $fillable = [
        'name',
        'start_url',
        'site_type',
        'selectors',
        'pagination',
        'frequency_minutes',
        'delay_seconds',
        'max_pages_per_run',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'selectors' => 'array',
            'pagination' => 'array',
            'frequency_minutes' => 'integer',
            'delay_seconds' => 'integer',
            'max_pages_per_run' => 'integer',
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public function jobOffers(): HasMany
    {
        return $this->hasMany(JobOffer::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(CrawlRun::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Une source est « due » si sa fréquence de collecte est échue
     * (jamais exécutée, ou dernière collecte plus ancienne que la fréquence).
     */
    public function isDue(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->last_run_at === null) {
            return true;
        }

        return $this->last_run_at->copy()
            ->addMinutes($this->frequency_minutes)
            ->isPast();
    }

    /**
     * Libellé lisible de la fréquence de collecte.
     */
    public function frequencyLabel(): string
    {
        return match ($this->frequency_minutes) {
            60 => 'Toutes les heures',
            360 => 'Toutes les 6 heures',
            720 => 'Toutes les 12 heures',
            1440 => 'Quotidienne',
            10080 => 'Hebdomadaire',
            default => sprintf('Toutes les %d min', $this->frequency_minutes),
        };
    }

    public function offersCount(): int
    {
        return $this->jobOffers()->count();
    }
}

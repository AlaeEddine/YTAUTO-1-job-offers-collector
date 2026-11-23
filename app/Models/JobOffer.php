<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Offre d'emploi collectée ou saisie manuellement.
 * Règle absolue : une information absente reste NULL, aucune valeur inventée.
 */
class JobOffer extends Model
{
    public const MODERATION_PENDING = 'pending';

    public const MODERATION_VALIDATED = 'validated';

    public const MODERATION_REJECTED = 'rejected';

    protected $fillable = [
        'source_id',
        'title',
        'salary_min',
        'salary_max',
        'salary_currency',
        'salary_periodicity',
        'company',
        'location',
        'contract_type',
        'experience',
        'education_level',
        'skills',
        'description',
        'published_at',
        'application_deadline',
        'original_url',
        'source_site_name',
        'collected_at',
        'is_active',
        'moderation_status',
        'dedup_key',
        'manually_edited_at',
    ];

    protected function casts(): array
    {
        return [
            'salary_min' => 'decimal:2',
            'salary_max' => 'decimal:2',
            'published_at' => 'date',
            'application_deadline' => 'date',
            'collected_at' => 'datetime',
            'manually_edited_at' => 'datetime',
            'is_active' => 'boolean',
            'source_id' => 'integer',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('is_active', false);
    }

    public function scopeValidated(Builder $query): Builder
    {
        return $query->where('moderation_status', self::MODERATION_VALIDATED);
    }

    public function scopeRejected(Builder $query): Builder
    {
        return $query->where('moderation_status', self::MODERATION_REJECTED);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('moderation_status', self::MODERATION_PENDING);
    }

    /**
     * Salaire formaté pour l'affichage, NULL si inconnu.
     */
    public function salaryLabel(): ?string
    {
        if ($this->salary_min === null && $this->salary_max === null) {
            return null;
        }

        $format = static fn ($v) => number_format((float) $v, 0, ',', ' ');
        $parts = [];
        if ($this->salary_min !== null && $this->salary_max !== null) {
            $parts[] = $format($this->salary_min).' – '.$format($this->salary_max);
        } else {
            $parts[] = $format($this->salary_min ?? $this->salary_max);
        }
        if ($this->salary_currency) {
            $parts[] = $this->salary_currency;
        }
        if ($this->salary_periodicity) {
            $parts[] = '/ '.$this->salary_periodicity;
        }

        return implode(' ', $parts);
    }

    /**
     * Clé de dédoublonnage : société + intitulé + localisation normalisées.
     */
    public static function computeDedupKey(?string $company, ?string $title, ?string $location): ?string
    {
        // Sans société, le rapprochement serait trop risqué : pas de clé.
        if (empty(trim((string) $company)) || empty(trim((string) $title))) {
            return null;
        }

        $normalized = static function (?string $value): string {
            $value = mb_strtolower(trim((string) $value));
            // Les accents sont retirés, mais les LETTRES NON LATINES sont
            // conservées : iconv('UTF-8','ASCII//TRANSLIT//IGNORE') rendait
            // « مهندس برمجيات » vide sur cette plateforme, donc toutes les
            // offres arabes partageaient la même clé et étaient écrasées
            // comme doublons après la première.
            // Décomposition Unicode : « é » devient « e » + accent, puis
            // l'accent est retiré comme pour l'ancien iconv. Sans cela,
            // « Développeur » et « developpeur » donneraient deux clés.
            if (class_exists(\Normalizer::class)) {
                $decomposed = \Normalizer::normalize($value, \Normalizer::FORM_D);

                if (is_string($decomposed)) {
                    $value = $decomposed;
                }
            }

            $value = (string) preg_replace('/\p{M}/u', '', $value);
            $value = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value);

            return trim($value);
        };

        return hash('sha256', $normalized($company).'|'.$normalized($title).'|'.$normalized($location));
    }

    public function moderationBadge(): array
    {
        return match ($this->moderation_status) {
            self::MODERATION_VALIDATED => ['Validée', 'badge-success'],
            self::MODERATION_REJECTED => ['Rejetée', 'badge-danger'],
            default => ['À traiter', 'badge-secondary'],
        };
    }
}

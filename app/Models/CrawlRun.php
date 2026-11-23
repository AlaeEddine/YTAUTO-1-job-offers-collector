<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Exécution de collecte pour une source : compteurs et statut.
 */
class CrawlRun extends Model
{
    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'batch_id',
        'source_id',
        'trigger_type',
        'status',
        'started_at',
        'finished_at',
        'pages_crawled',
        'offers_found',
        'offers_added',
        'offers_updated',
        'offers_duplicates',
        'offers_skipped_validated',
        'errors_count',
        'message',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'pages_crawled' => 'integer',
            'offers_found' => 'integer',
            'offers_added' => 'integer',
            'offers_updated' => 'integer',
            'offers_duplicates' => 'integer',
            'offers_skipped_validated' => 'integer',
            'errors_count' => 'integer',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function errors(): HasMany
    {
        return $this->hasMany(CrawlError::class);
    }

    public function durationLabel(): string
    {
        if (! $this->finished_at) {
            return '—';
        }
        $seconds = $this->started_at->diffInSeconds($this->finished_at);

        return $seconds < 60
            ? sprintf('%d s', $seconds)
            : sprintf('%d min %02d s', intdiv($seconds, 60), $seconds % 60);
    }

    public function statusBadge(): array
    {
        return match ($this->status) {
            self::STATUS_SUCCESS => ['Succès', 'badge-success'],
            self::STATUS_PARTIAL => ['Partielle', 'badge-warning'],
            self::STATUS_FAILED => ['Échec', 'badge-danger'],
            default => ['En cours…', 'badge-info'],
        };
    }
}

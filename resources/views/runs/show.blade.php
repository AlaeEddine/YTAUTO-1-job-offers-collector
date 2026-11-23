@extends('layouts.app')

@section('title', 'Exécution #'.$run->id)

@section('content')
    <div class="page-head">
        <div>
            <h1>Exécution #{{ $run->id }}</h1>
            <div class="subtitle">
                {{ $run->source?->name ?? 'Source supprimée' }} —
                {{ ['manual' => 'déclenchée manuellement', 'scheduled' => 'collecte planifiée'][$run->trigger_type] ?? $run->trigger_type }} —
                {{ $run->started_at->format('d/m/Y H:i') }} ({{ $run->durationLabel() }})
                @if ($run->batch_id) — lot {{ Str::limit($run->batch_id, 8, '') }} @endif
            </div>
        </div>
        <div class="page-actions">
            <a href="{{ route('runs.index') }}" class="btn btn-secondary">Retour à l'historique</a>
        </div>
    </div>

    <div class="stats">
        <div class="stat">
            <div class="value">{{ $run->pages_crawled }}</div>
            <div class="label">Pages parcourues</div>
        </div>
        <div class="stat">
            <div class="value">{{ $run->offers_found }}</div>
            <div class="label">Offres trouvées</div>
        </div>
        <div class="stat">
            <div class="value">{{ $run->offers_added }}</div>
            <div class="label">Offres ajoutées</div>
        </div>
        <div class="stat">
            <div class="value">{{ $run->offers_updated }}</div>
            <div class="label">Offres mises à jour</div>
        </div>
        <div class="stat accent">
            <div class="value">{{ $run->offers_duplicates + $run->offers_skipped_validated }}</div>
            <div class="label">Offres ignorées (doublons ou validées)</div>
        </div>
        <div class="stat accent">
            <div class="value">{{ $run->errors_count }}</div>
            <div class="label">Erreurs</div>
        </div>
    </div>

    <div class="card">
        <h2>Résultat de la collecte</h2>
        <p>
            @php
    [$label, $class] = $run->statusBadge();
@endphp
            <span class="badge {{ $class }}">{{ $label }}</span>
            @if ($run->message) {{ $run->message }} @endif
        </p>
        @if ($run->status === \App\Models\CrawlRun::STATUS_RUNNING)
            <p class="muted">Collecte en cours… cette page se rafraîchit automatiquement.</p>
            <script>setTimeout(function () { window.location.reload(); }, 5000);</script>
        @endif
        <dl class="detail-grid">
            <dt>Doublons ignorés</dt><dd>{{ $run->offers_duplicates }}</dd>
            <dt>Offres validées non modifiées</dt><dd>{{ $run->offers_skipped_validated }}</dd>
            <dt>Début</dt><dd>{{ $run->started_at->format('d/m/Y H:i:s') }}</dd>
            <dt>Fin</dt><dd>{{ $run->finished_at?->format('d/m/Y H:i:s') ?? '—' }}</dd>
        </dl>
    </div>

    <div class="card">
        <h2>Erreurs et avertissements ({{ $crawlErrors->count() }})</h2>
        @if ($crawlErrors->isEmpty())
            <div class="empty">Aucune erreur rencontrée.</div>
        @else
            <div class="table-wrap">
                <table class="list">
                    <thead>
                        <tr>
                            <th>Niveau</th>
                            <th>Message</th>
                            <th>Contexte</th>
                            <th>Moment</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($crawlErrors as $error)
                            <tr>
                                <td>
                                    @if ($error->level === 'error')
                                        <span class="badge badge-danger">Erreur</span>
                                    @else
                                        <span class="badge badge-warning">Avertissement</span>
                                    @endif
                                </td>
                                <td>{{ $error->message }}</td>
                                <td class="mono">
                                    @if ($error->context)
                                        {{ json_encode($error->context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>{{ $error->created_at?->format('H:i:s') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection

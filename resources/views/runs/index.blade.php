@extends('layouts.app')
@php
    $hasRunning = $runs->contains(fn ($run) => $run->status === \App\Models\CrawlRun::STATUS_RUNNING);
@endphp

@section('title', 'Historique des collectes')

@section('content')
    <div class="page-head">
        <div>
            <h1>Historique des collectes</h1>
            <div class="subtitle">Offres trouvées, ajoutées et ignorées, erreurs rencontrées.</div>
        </div>
        <div class="page-actions">
            <form action="{{ route('crawl.start') }}" method="POST">
                @csrf
                <button type="submit" class="btn">Lancer le crawler (toutes les sources actives)</button>
            </form>
        </div>
    </div>

    <form method="GET" action="{{ route('runs.index') }}" class="card">
        <div class="filters">
            <div class="field">
                <label for="f-status">Statut</label>
                <select id="f-status" name="status">
                    <option value="">Tous</option>
                    @foreach (['running' => 'En cours', 'success' => 'Succès', 'partial' => 'Partielle', 'failed' => 'Échec'] as $status => $label)
                        <option value="{{ $status }}" {{ request()->query('status') === $status ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="f-source">Source</label>
                <select id="f-source" name="source_id">
                    <option value="">Toutes</option>
                    @foreach ($sources as $source)
                        <option value="{{ $source->id }}" {{ (string) request()->query('source_id') === (string) $source->id ? 'selected' : '' }}>{{ $source->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="actions-line">
            <button type="submit" class="btn btn-sm">Filtrer</button>
        </div>
    </form>

    @if ($runs->isEmpty())
        <div class="card">
            <div class="empty">Aucune collecte enregistrée pour l'instant.</div>
        </div>
    @else
        <div class="card">
            <div class="table-wrap">
                <table class="list">
                    <thead>
                        <tr>
                            <th>Exécution</th>
                            <th>Source</th>
                            <th>Déclencheur</th>
                            <th>Statut</th>
                            <th>Pages</th>
                            <th>Trouvées</th>
                            <th>Ajoutées</th>
                            <th>MàJ</th>
                            <th>Ignorées</th>
                            <th>Erreurs</th>
                            <th>Durée</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($runs as $run)
                            <tr>
                                <td>
                                    <a href="{{ route('runs.show', $run) }}">#{{ $run->id }}</a>
                                    <div class="meta-line">{{ $run->started_at->format('d/m/Y H:i') }}</div>
                                </td>
                                <td>{{ $run->source?->name ?? '—' }}</td>
                                <td>{{ ['manual' => 'Manuel', 'scheduled' => 'Planifié'][$run->trigger_type] ?? $run->trigger_type }}</td>
                                <td>
                                    @php
    [$label, $class] = $run->statusBadge();
@endphp
                                    <span class="badge {{ $class }}">{{ $label }}</span>
                                </td>
                                <td>{{ $run->pages_crawled }}</td>
                                <td>{{ $run->offers_found }}</td>
                                <td>{{ $run->offers_added }}</td>
                                <td>{{ $run->offers_updated }}</td>
                                <td>{{ $run->offers_duplicates + $run->offers_skipped_validated }}</td>
                                <td>{{ $run->errors_count }}</td>
                                <td>{{ $run->durationLabel() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{ $runs->links() }}
    @endif
@endsection

@section('scripts')
    @if ($hasRunning)
        {{-- La page se rafraîchit tant qu'une collecte est en cours. --}}
        <script>setTimeout(function () { window.location.reload(); }, 5000);</script>
    @endif
@endsection

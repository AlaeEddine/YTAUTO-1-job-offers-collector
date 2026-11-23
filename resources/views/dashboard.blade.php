@extends('layouts.app')

@section('title', 'Tableau de bord')

@section('content')
    <div class="page-head">
        <div>
            <h1>Tableau de bord</h1>
            <div class="subtitle">Collecte et gestion des offres d'emploi — {{ $totalSources }} source(s) enregistrée(s)</div>
        </div>
        <div class="page-actions">
            <form action="{{ route('crawl.start') }}" method="POST">
                @csrf
                <button type="submit" class="btn">Lancer le crawler</button>
            </form>
            <a href="{{ route('sources.create') }}" class="btn btn-secondary">Nouvelle source</a>
            <a href="{{ route('offers.create') }}" class="btn btn-secondary">Ajouter une offre</a>
        </div>
    </div>

    <div class="stats">
        <div class="stat">
            <div class="value">{{ $activeSources }}</div>
            <div class="label">Sources actives / {{ $totalSources }}</div>
        </div>
        <div class="stat">
            <div class="value">{{ $totalOffers }}</div>
            <div class="label">Offres enregistrées</div>
        </div>
        <div class="stat">
            <div class="value">{{ $activeOffers }}</div>
            <div class="label">Offres actives</div>
        </div>
        <div class="stat">
            <div class="value">{{ $validatedOffers }}</div>
            <div class="label">Offres validées</div>
        </div>
        <div class="stat accent">
            <div class="value">{{ $pendingOffers }}</div>
            <div class="label">Offres à traiter</div>
        </div>
    </div>

    <div class="two-cols">
        <div class="card">
            <h2>Dernières offres collectées</h2>
            @if ($recentOffers->isEmpty())
                <div class="empty">Aucune offre pour l'instant. Lancez le crawler ou ajoutez une offre manuellement.</div>
            @else
                <div class="table-wrap">
                    <table class="list">
                        <thead>
                            <tr>
                                <th>Intitulé</th>
                                <th>Société</th>
                                <th>Lieu</th>
                                <th>Source</th>
                                <th>Statut</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentOffers as $offer)
                                <tr>
                                    <td><a class="offer-title" href="{{ route('offers.show', $offer) }}">{{ Str::limit($offer->title, 60) }}</a></td>
                                    <td>{{ $offer->company ?? '—' }}</td>
                                    <td>{{ $offer->location ?? '—' }}</td>
                                    <td>{{ $offer->source_site_name ?? 'Saisie manuelle' }}</td>
                                    <td>
                                        @php
    [$label, $class] = $offer->moderationBadge();
@endphp
                                        <span class="badge {{ $class }}">{{ $label }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt"><a href="{{ route('offers.index') }}">Voir toutes les offres →</a></p>
            @endif
        </div>

        <div>
            <div class="card">
                <h2>Dernière collecte</h2>
                @if ($lastRun)
                    <p class="meta-line">
                        {{ $lastRun->source?->name ?? 'Source supprimée' }} —
                        {{ $lastRun->started_at->format('d/m/Y H:i') }} ({{ $lastRun->durationLabel() }})
                    </p>
                    <p>
                        @php
    [$label, $class] = $lastRun->statusBadge();
@endphp
                        <span class="badge {{ $class }}">{{ $label }}</span>
                        {{ $lastRun->offers_found }} trouvée(s), {{ $lastRun->offers_added }} ajoutée(s),
                        {{ $lastRun->offers_updated }} mise(s) à jour,
                        {{ $lastRun->offers_duplicates + $lastRun->offers_skipped_validated }} ignorée(s),
                        {{ $lastRun->errors_count }} erreur(s).
                    </p>
                    <p class="mt"><a href="{{ route('runs.show', $lastRun) }}">Détail de l'exécution →</a></p>
                @else
                    <div class="empty">Aucune collecte encore exécutée.</div>
                @endif
            </div>

            <div class="card">
                <h2>Historique récent</h2>
                @if ($recentRuns->isEmpty())
                    <div class="empty">Aucune exécution enregistrée.</div>
                @else
                    <table class="list">
                        <tbody>
                            @foreach ($recentRuns as $run)
                                <tr>
                                    <td>
                                        <a href="{{ route('runs.show', $run) }}">{{ $run->source?->name ?? '—' }}</a>
                                        <div class="meta-line">{{ $run->started_at->format('d/m H:i') }}</div>
                                    </td>
                                    <td class="text-right">
                                        @php
    [$label, $class] = $run->statusBadge();
@endphp
                                        <span class="badge {{ $class }}">{{ $label }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="mt"><a href="{{ route('runs.index') }}">Tout l'historique →</a></p>
                @endif
            </div>
        </div>
    </div>
@endsection

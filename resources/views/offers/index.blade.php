@extends('layouts.app')

@section('title', 'Offres d\'emploi')

@section('content')
    <div class="page-head">
        <div>
            <h1>Offres d'emploi</h1>
            <div class="subtitle">{{ $offers->total() }} offre(s) — recherche, filtres et modération</div>
        </div>
        <div class="page-actions">
            <a href="{{ route('offers.create') }}" class="btn">Ajouter une offre</a>
        </div>
    </div>

    <form method="GET" action="{{ route('offers.index') }}" class="card">
        <h2>Recherche et filtres</h2>
        <div class="filters">
            <div class="field">
                <label for="f-q">Recherche</label>
                <input id="f-q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Intitulé, société, mot-clé…">
            </div>
            <div class="field">
                <label for="f-source">Source</label>
                <select id="f-source" name="source_id">
                    <option value="">Toutes</option>
                    @foreach ($sources as $source)
                        <option value="{{ $source->id }}" {{ (string) ($filters['source_id'] ?? '') === (string) $source->id ? 'selected' : '' }}>{{ $source->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="f-city">Localisation</label>
                <input id="f-city" type="text" name="city" value="{{ $filters['city'] ?? '' }}" placeholder="Casablanca, Rabat…">
            </div>
            <div class="field">
                <label for="f-contract">Contrat</label>
                <select id="f-contract" name="contract">
                    <option value="">Tous</option>
                    @foreach (['CDI', 'CDD', 'Stage', 'Freelance', 'Intérim', 'Temps partiel', 'Apprentissage'] as $contract)
                        <option value="{{ $contract }}" {{ ($filters['contract'] ?? '') === $contract ? 'selected' : '' }}>{{ $contract }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="f-moderation">Modération</label>
                <select id="f-moderation" name="moderation">
                    <option value="">Tous</option>
                    @foreach (['pending' => 'À traiter', 'validated' => 'Validées', 'rejected' => 'Rejetées'] as $status => $label)
                        <option value="{{ $status }}" {{ ($filters['moderation'] ?? '') === $status ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="f-active">Visibilité</label>
                <select id="f-active" name="active">
                    <option value="">Toutes</option>
                    <option value="1" {{ ($filters['active'] ?? '') === '1' ? 'selected' : '' }}>Actives</option>
                    <option value="0" {{ ($filters['active'] ?? '') === '0' ? 'selected' : '' }}>Désactivées</option>
                </select>
            </div>
            <div class="field">
                <label for="f-salary">Salaire min. (MAD ou autre devise)</label>
                <input id="f-salary" type="number" name="salary_min" min="0" value="{{ $filters['salary_min'] ?? '' }}" placeholder="Ex. 8000">
            </div>
            <div class="field">
                <label for="f-sort">Tri</label>
                <select id="f-sort" name="sort">
                    @foreach (['recent' => 'Collecte récente', 'published' => 'Publication récente', 'salary' => 'Salaire décroissant', 'alpha' => 'Ordre alphabétique'] as $sort => $label)
                        <option value="{{ $sort }}" {{ ($filters['sort'] ?? 'recent') === $sort ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="actions-line">
            <button type="submit" class="btn btn-sm">Filtrer</button>
            <a href="{{ route('offers.index') }}" class="btn btn-sm btn-secondary">Réinitialiser</a>
        </div>
    </form>

    @if ($offers->isEmpty())
        <div class="card">
            <div class="empty">Aucune offre ne correspond à ces critères.</div>
        </div>
    @else
        <div class="card">
            <div class="table-wrap">
                <table class="list">
                    <thead>
                        <tr>
                            <th>Intitulé / Société</th>
                            <th>Lieu</th>
                            <th>Contrat</th>
                            <th>Salaire</th>
                            <th>Source</th>
                            <th>Collecte</th>
                            <th>Statut</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($offers as $offer)
                            <tr>
                                <td>
                                    <a class="offer-title" href="{{ route('offers.show', $offer) }}">{{ Str::limit($offer->title, 70) }}</a>
                                    <div class="meta-line">{{ $offer->company ?? 'Société inconnue' }}</div>
                                </td>
                                <td>{{ $offer->location ?? '—' }}</td>
                                <td>{{ $offer->contract_type ?? '—' }}</td>
                                <td>{{ $offer->salaryLabel() ?? 'Non précisé' }}</td>
                                <td>{{ $offer->source_site_name ?? 'Saisie manuelle' }}</td>
                                <td>
                                    {{ $offer->collected_at?->format('d/m/Y') ?? '—' }}
                                    @unless ($offer->is_active)
                                        <span class="badge badge-secondary">désactivée</span>
                                    @endunless
                                </td>
                                <td>
                                    @php
    [$label, $class] = $offer->moderationBadge();
@endphp
                                    <span class="badge {{ $class }}">{{ $label }}</span>
                                </td>
                                <td class="row-actions">
                                    <a href="{{ route('offers.show', $offer) }}" class="btn btn-sm btn-ghost">Voir</a>
                                    <a href="{{ route('offers.edit', $offer) }}" class="btn btn-sm btn-secondary">Modifier</a>
                                    <form action="{{ route('offers.toggle', $offer) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-secondary">{{ $offer->is_active ? 'Désactiver' : 'Activer' }}</button>
                                    </form>
                                    <form action="{{ route('offers.destroy', $offer) }}" method="POST"
                                          data-confirm="Supprimer l'offre « {{ $offer->title }} » ?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger">Supprimer</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{ $offers->links() }}
    @endif
@endsection

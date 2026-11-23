@extends('layouts.app')

@section('title', $offer->title)

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $offer->title }}</h1>
            <div class="subtitle">
                {{ $offer->company ?? 'Société inconnue' }}
                @if ($offer->location) — {{ $offer->location }} @endif
            </div>
        </div>
        <div class="page-actions">
            @if ($offer->original_url)
                <a href="{{ $offer->original_url }}" target="_blank" rel="noopener noreferrer" class="btn">Consulter l'annonce originale</a>
            @endif
            <a href="{{ route('offers.edit', $offer) }}" class="btn btn-secondary">Modifier</a>
        </div>
    </div>

    <div class="two-cols">
        <div>
            <div class="card">
                <h2>Informations du poste</h2>
                <dl class="detail-grid">
                    <dt>Intitulé du poste</dt><dd>{{ $offer->title }}</dd>
                    <dt>Société / employeur</dt><dd>{{ $offer->company ?? 'Non précisé' }}</dd>
                    <dt>Localisation</dt><dd>{{ $offer->location ?? 'Non précisée' }}</dd>
                    <dt>Type de contrat</dt><dd>{{ $offer->contract_type ?? 'Non précisé' }}</dd>
                    <dt>Expérience demandée</dt><dd>{{ $offer->experience ?? 'Non précisée' }}</dd>
                    <dt>Niveau d'études</dt><dd>{{ $offer->education_level ?? 'Non précisé' }}</dd>
                    <dt>Salaire minimum</dt><dd>{{ $offer->salary_min !== null ? number_format((float) $offer->salary_min, 0, ',', ' ') : 'Non précisé' }}</dd>
                    <dt>Salaire maximum</dt><dd>{{ $offer->salary_max !== null ? number_format((float) $offer->salary_max, 0, ',', ' ') : 'Non précisé' }}</dd>
                    <dt>Devise</dt><dd>{{ $offer->salary_currency ?? 'Non précisée' }}</dd>
                    <dt>Périodicité du salaire</dt><dd>{{ $offer->salary_periodicity ?? 'Non précisée' }}</dd>
                    <dt>Date de publication</dt><dd>{{ $offer->published_at?->format('d/m/Y') ?? 'Non précisée' }}</dd>
                    <dt>Date limite de candidature</dt><dd>{{ $offer->application_deadline?->format('d/m/Y') ?? 'Non précisée' }}</dd>
                    <dt>Source d'origine</dt><dd>{{ $offer->source_site_name ?? 'Saisie manuelle' }}</dd>
                    <dt>Date de collecte</dt><dd>{{ $offer->collected_at?->format('d/m/Y H:i') ?? '—' }}</dd>
                    <dt>URL originale</dt>
                    <dd>
                        @if ($offer->original_url)
                            <a href="{{ $offer->original_url }}" target="_blank" rel="noopener noreferrer">{{ Str::limit($offer->original_url, 80) }}</a>
                        @else
                            Non précisée
                        @endif
                    </dd>
                </dl>

                @if ($offer->skills)
                    <hr class="soft">
                    <h2>Compétences</h2>
                    <div class="skills-list">
                        @foreach (array_filter(array_map('trim', explode(',', $offer->skills))) as $skill)
                            <span class="skill-tag">{{ $skill }}</span>
                        @endforeach
                    </div>
                @endif
            </div>

            @if ($offer->description)
                <div class="card">
                    <h2>Description complète</h2>
                    <div class="description-block">{{ $offer->description }}</div>
                </div>
            @endif
        </div>

        <div>
            <div class="card">
                <h2>Statut</h2>
                <p>
                    @php
    [$label, $class] = $offer->moderationBadge();
@endphp
                    <span class="badge {{ $class }}">{{ $label }}</span>
                    @if ($offer->is_active)
                        <span class="badge badge-success">Active</span>
                    @else
                        <span class="badge badge-secondary">Désactivée</span>
                    @endif
                </p>
                <div class="actions-line" style="flex-direction: column; align-items: stretch;">
                    @if ($offer->moderation_status !== \App\Models\JobOffer::MODERATION_VALIDATED)
                        <form action="{{ route('offers.moderate', $offer) }}" method="POST">
                            @csrf
                            <input type="hidden" name="status" value="validated">
                            <button type="submit" class="btn btn-success" style="width:100%;">Marquer comme validée</button>
                        </form>
                    @endif
                    @if ($offer->moderation_status !== \App\Models\JobOffer::MODERATION_REJECTED)
                        <form action="{{ route('offers.moderate', $offer) }}" method="POST">
                            @csrf
                            <input type="hidden" name="status" value="rejected">
                            <button type="submit" class="btn btn-danger" style="width:100%;">Marquer comme rejetée</button>
                        </form>
                    @endif
                    @if ($offer->moderation_status !== \App\Models\JobOffer::MODERATION_PENDING)
                        <form action="{{ route('offers.moderate', $offer) }}" method="POST">
                            @csrf
                            <input type="hidden" name="status" value="pending">
                            <button type="submit" class="btn btn-secondary" style="width:100%;">Remettre à traiter</button>
                        </form>
                    @endif
                    <form action="{{ route('offers.toggle', $offer) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-secondary" style="width:100%;">
                            {{ $offer->is_active ? 'Désactiver l\'offre' : 'Activer l\'offre' }}
                        </button>
                    </form>
                    <form action="{{ route('offers.destroy', $offer) }}" method="POST"
                          data-confirm="Supprimer définitivement cette offre ?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger" style="width:100%;">Supprimer</button>
                    </form>
                </div>
                @if ($offer->moderation_status === \App\Models\JobOffer::MODERATION_VALIDATED)
                    <p class="hint mt muted">Offre validée : le crawler ne la modifiera plus sans intervention humaine.</p>
                @endif
            </div>
        </div>
    </div>
@endsection

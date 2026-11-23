@extends('layouts.app')

@section('title', $offer->exists ? 'Modifier l\'offre' : 'Ajouter une offre')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $offer->exists ? 'Modifier l\'offre' : 'Ajouter une offre manuellement' }}</h1>
            <div class="subtitle">
                {{ $offer->exists
                    ? 'Source : '.$offer->source_site_name.' — collectée le '.($offer->collected_at?->format('d/m/Y H:i') ?? '—')
                    : 'Une information inconnue reste vide : ne rien inventer.' }}
            </div>
        </div>
        <div class="page-actions">
            @if ($offer->exists)
                <a href="{{ route('offers.show', $offer) }}" class="btn btn-secondary">Voir l'offre</a>
            @endif
            <a href="{{ route('offers.index') }}" class="btn btn-secondary">Retour aux offres</a>
        </div>
    </div>

    <form method="POST"
          action="{{ $offer->exists ? route('offers.update', $offer) : route('offers.store') }}">
        @csrf
        @if ($offer->exists)
            @method('PUT')
        @endif

        <div class="card">
            <h2>Poste</h2>
            <div class="form-grid">
                <div class="field full">
                    <label for="title">Intitulé du poste *</label>
                    <input id="title" type="text" name="title" required maxlength="300"
                           value="{{ old('title', $offer->title) }}">
                </div>
                <div class="field">
                    <label for="company">Société / employeur</label>
                    <input id="company" type="text" name="company" maxlength="200"
                           value="{{ old('company', $offer->company) }}">
                </div>
                <div class="field">
                    <label for="location">Localisation / ville</label>
                    <input id="location" type="text" name="location" maxlength="200"
                           value="{{ old('location', $offer->location) }}">
                </div>
                <div class="field">
                    <label for="contract_type">Type de contrat</label>
                    <input id="contract_type" type="text" name="contract_type" maxlength="60" list="contracts"
                           value="{{ old('contract_type', $offer->contract_type) }}" placeholder="CDI, CDD, Stage…">
                    <datalist id="contracts">
                        <option value="CDI"></option><option value="CDD"></option>
                        <option value="Stage"></option><option value="Freelance"></option>
                        <option value="Intérim"></option><option value="Temps partiel"></option>
                    </datalist>
                </div>
                <div class="field">
                    <label for="experience">Expérience demandée</label>
                    <input id="experience" type="text" name="experience" maxlength="100"
                           value="{{ old('experience', $offer->experience) }}" placeholder="3 ans, Débutant accepté…">
                </div>
                <div class="field">
                    <label for="education_level">Niveau d'études</label>
                    <input id="education_level" type="text" name="education_level" maxlength="100"
                           value="{{ old('education_level', $offer->education_level) }}" placeholder="Licence, Bac+5…">
                </div>
                <div class="field">
                    <label for="skills">Compétences</label>
                    <input id="skills" type="text" name="skills" maxlength="2000"
                           value="{{ old('skills', $offer->skills) }}" placeholder="PHP, Laravel, MySQL… (séparées par des virgules)">
                </div>
            </div>
        </div>

        <div class="card">
            <h2>Rémunération</h2>
            <div class="form-grid">
                <div class="field">
                    <label for="salary_min">Salaire minimum</label>
                    <input id="salary_min" type="number" step="0.01" min="0" name="salary_min"
                           value="{{ old('salary_min', $offer->salary_min) }}">
                </div>
                <div class="field">
                    <label for="salary_max">Salaire maximum</label>
                    <input id="salary_max" type="number" step="0.01" min="0" name="salary_max"
                           value="{{ old('salary_max', $offer->salary_max) }}">
                </div>
                <div class="field">
                    <label for="salary_currency">Devise</label>
                    <select id="salary_currency" name="salary_currency">
                        @foreach (['' => 'Non précisée', 'MAD' => 'MAD', 'EUR' => 'EUR', 'USD' => 'USD', 'GBP' => 'GBP'] as $value => $label)
                            <option value="{{ $value }}" {{ old('salary_currency', $offer->salary_currency ?? '') === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="salary_periodicity">Périodicité</label>
                    <select id="salary_periodicity" name="salary_periodicity">
                        @foreach (['' => 'Non précisée', 'mensuel' => 'Mensuel', 'annuel' => 'Annuel', 'hebdomadaire' => 'Hebdomadaire', 'journalier' => 'Journalier', 'horaire' => 'Horaire'] as $value => $label)
                            <option value="{{ $value }}" {{ old('salary_periodicity', $offer->salary_periodicity ?? '') === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="card">
            <h2>Description et dates</h2>
            <div class="form-grid">
                <div class="field full">
                    <label for="description">Description complète</label>
                    <textarea id="description" name="description">{{ old('description', $offer->description) }}</textarea>
                </div>
                <div class="field">
                    <label for="published_at">Date de publication</label>
                    <input id="published_at" type="date" name="published_at"
                           value="{{ old('published_at', $offer->published_at?->format('Y-m-d')) }}">
                </div>
                <div class="field">
                    <label for="application_deadline">Date limite de candidature</label>
                    <input id="application_deadline" type="date" name="application_deadline"
                           value="{{ old('application_deadline', $offer->application_deadline?->format('Y-m-d')) }}">
                </div>
                <div class="field full">
                    <label for="original_url">URL originale de l'offre</label>
                    <input id="original_url" type="url" name="original_url" maxlength="600"
                           value="{{ old('original_url', $offer->original_url) }}"
                           placeholder="https://www.exemple.ma/annonce/123">
                    <div class="hint">Sert au dédoublonnage et au lien « Consulter l'annonce originale ».</div>
                </div>
                <div class="field full checkbox-line">
                    {{-- Une case décochée n'est pas envoyée par le navigateur :
                         le champ caché garantit l'envoi de 0. --}}
                    <input type="hidden" name="is_active" value="0">
                    <input id="is_active" type="checkbox" name="is_active" value="1"
                           {{ old('is_active', $offer->is_active ?? true) ? 'checked' : '' }}>
                    <label for="is_active">Offre active</label>
                </div>
                @if (! $offer->exists && $errors->has('duplicate'))
                    <div class="field full checkbox-line">
                        <input id="force" type="checkbox" name="force" value="1">
                        <label for="force">Forcer l'enregistrement malgré le doublon détecté</label>
                    </div>
                @endif
            </div>
        </div>

        <div class="actions-line">
            <button type="submit" class="btn">{{ $offer->exists ? 'Enregistrer les modifications' : 'Créer l\'offre' }}</button>
            <a href="{{ route('offers.index') }}" class="btn btn-secondary">Annuler</a>
        </div>
    </form>
@endsection

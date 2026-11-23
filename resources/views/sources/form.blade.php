@extends('layouts.app')

@section('title', $source->exists ? 'Modifier une source' : 'Nouvelle source')

@php
    $defaultSelectors = '{
  "list": {
    "container": ".job-item",
    "fields": {
      "title": { "selector": "h2" },
      "url": { "selector": "h2 a", "attr": "href" },
      "company": { "selector": ".company" },
      "location": { "selector": ".location" }
    }
  },
  "detail": {
    "fields": {
      "salary": { "selector": ".salary" },
      "contract_type": { "selector": ".contract" },
      "experience": { "selector": ".experience" },
      "education_level": { "selector": ".education" },
      "skills": { "selector": ".skills li", "multiple": true },
      "description": { "selector": "#job-description" },
      "published_at": { "selector": ".publish-date", "regex": "Publi[ée]e? le\\s*(.+)" },
      "application_deadline": { "selector": ".deadline", "regex": "avant le\\s*(.+)" }
    }
  }
}';
    $pagination = $source->pagination ?? ['method' => 'none'];
    $method = old('pagination_method', $pagination['method'] ?? 'none');
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $source->exists ? 'Modifier la source' : 'Ajouter une source à crawler' }}</h1>
            <div class="subtitle">Toute la logique d'extraction est configurable ici, par site.</div>
        </div>
        <div class="page-actions">
            <a href="{{ route('sources.index') }}" class="btn btn-secondary">Retour aux sources</a>
        </div>
    </div>

    <form method="POST"
          action="{{ $source->exists ? route('sources.update', $source) : route('sources.store') }}">
        @csrf
        @if ($source->exists)
            @method('PUT')
        @endif

        <div class="card">
            <h2>Identification du site</h2>
            <div class="form-grid">
                <div class="field">
                    <label for="name">Nom du site *</label>
                    <input id="name" type="text" name="name" required maxlength="200"
                           value="{{ old('name', $source->name) }}">
                    <div class="hint">Ex. « Rekrute », « Emploi.ma », « Carrière CGI »…</div>
                </div>
                <div class="field">
                    <label for="start_url">URL de départ *</label>
                    <input id="start_url" type="url" name="start_url" required maxlength="500"
                           value="{{ old('start_url', $source->start_url) }}">
                    <div class="hint">Page de liste des résultats de recherche d'offres.</div>
                </div>
                <div class="field">
                    <label for="site_type">Type de site *</label>
                    <select id="site_type" name="site_type">
                        @foreach (['job_board' => 'Site d\'annonces (job board)', 'company' => 'Site d\'entreprise', 'agency' => 'Agence / cabinet de recrutement', 'other' => 'Autre'] as $value => $label)
                            <option value="{{ $value }}" {{ old('site_type', $source->site_type) === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="frequency_minutes">Fréquence de collecte *</label>
                    <select id="frequency_minutes" name="frequency_minutes">
                        @foreach ([60 => 'Toutes les heures', 360 => 'Toutes les 6 heures', 720 => 'Toutes les 12 heures', 1440 => 'Quotidienne', 10080 => 'Hebdomadaire'] as $minutes => $label)
                            <option value="{{ $minutes }}" {{ (int) old('frequency_minutes', $source->frequency_minutes) === $minutes ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="hint">La planification relance chaque source à sa cadence.</div>
                </div>
                <div class="field">
                    <label for="delay_seconds">Délai entre requêtes (s) *</label>
                    <input id="delay_seconds" type="number" name="delay_seconds" required min="1" max="120"
                           value="{{ old('delay_seconds', $source->delay_seconds) }}">
                    <div class="hint">Respect des limites d'accès : pause entre chaque page visitée.</div>
                </div>
                <div class="field">
                    <label for="max_pages_per_run">Pages max. par collecte *</label>
                    <input id="max_pages_per_run" type="number" name="max_pages_per_run" required min="1" max="100"
                           value="{{ old('max_pages_per_run', $source->max_pages_per_run) }}">
                </div>
                <div class="field full checkbox-line">
                    <input id="is_active" type="checkbox" name="is_active" value="1"
                           {{ old('is_active', $source->is_active ?? true) ? 'checked' : '' }}>
                    <label for="is_active">Source active (incluse dans les collectes)</label>
                </div>
                <div class="field full">
                    <label for="notes">Notes</label>
                    <textarea id="notes" name="notes" maxlength="5000">{{ old('notes', $source->notes) }}</textarea>
                </div>
            </div>
        </div>

        <div class="card">
            <h2>Sélecteurs CSS nécessaires à l'extraction</h2>
            <div class="field full">
                <label for="selectors_json">Configuration d'extraction (JSON) *</label>
                <textarea id="selectors_json" class="code" name="selectors_json" spellcheck="false">{{ old('selectors_json', $source->selectors ? json_encode($source->selectors, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $defaultSelectors) }}</textarea>
                <div class="hint">
                    Champs reconnus : title, url, company, location, salary, contract_type, experience,
                    education_level, skills, description, published_at, application_deadline.
                    Chaque champ accepte : selector (obligatoire), attr (text par défaut, html, href…),
                    regex (capture de nettoyage), multiple (liste de valeurs), fallback (sélecteurs de secours).
                </div>
            </div>
            <div class="actions-line">
                <button type="button" class="btn btn-secondary btn-sm" id="btn-template">Charger un modèle</button>
                <span class="muted">list : extraction sur la page de résultats — detail : extraction sur la page de l'annonce.</span>
            </div>
        </div>

        <div class="card">
            <h2>Pagination / méthode de navigation</h2>
            <div class="form-grid">
                <div class="field">
                    <label for="pagination_method">Méthode *</label>
                    <select id="pagination_method" name="pagination_method">
                        @foreach (['none' => 'Aucune (page unique)', 'next_link' => 'Lien « page suivante »', 'page_url' => 'Numéro de page dans l\'URL', 'load_more' => 'Bouton « afficher plus »', 'click_pages' => 'Numéros de page cliquables (Livewire)'] as $value => $label)
                            <option value="{{ $value }}" {{ $method === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field" data-pagination-box="next_link load_more click_pages">
                    <label for="pagination_next_selector">Sélecteur du lien / bouton</label>
                    <input id="pagination_next_selector" type="text" name="pagination_next_selector" maxlength="300"
                           value="{{ old('pagination_next_selector', $pagination['next_selector'] ?? '') }}"
                           placeholder=".pagination a.next">
                </div>
                <div class="field" data-pagination-box="page_url">
                    <label for="pagination_page_url">Modèle d'URL (avec {page})</label>
                    <input id="pagination_page_url" type="text" name="pagination_page_url" maxlength="500"
                           value="{{ old('pagination_page_url', $pagination['page_url_template'] ?? '') }}"
                           placeholder="https://www.exemple.ma/offres?page={page}">
                </div>
                <div class="field" data-pagination-box="page_url">
                    <label for="pagination_start_page">Première page</label>
                    <input id="pagination_start_page" type="number" name="pagination_start_page" min="0" max="1000"
                           value="{{ old('pagination_start_page', $pagination['start_page'] ?? 1) }}">
                </div>
            </div>
            <div class="hint mt">Le nombre de pages parcourues reste plafonné par « Pages max. par collecte ».</div>
        </div>

        <div class="actions-line">
            <button type="submit" class="btn">{{ $source->exists ? 'Enregistrer les modifications' : 'Créer la source' }}</button>
            <a href="{{ route('sources.index') }}" class="btn btn-secondary">Annuler</a>
        </div>
    </form>

    <script>
        (function () {
            var template = {!! $defaultSelectors !!};
            document.getElementById('btn-template').addEventListener('click', function () {
                document.getElementById('selectors_json').value = template;
            });

            var methodSelect = document.getElementById('pagination_method');
            function togglePaginationBoxes() {
                var method = methodSelect.value;
                document.querySelectorAll('[data-pagination-box]').forEach(function (box) {
                    box.style.display = box.getAttribute('data-pagination-box').split(' ').indexOf(method) >= 0 ? '' : 'none';
                });
            }
            methodSelect.addEventListener('change', togglePaginationBoxes);
            togglePaginationBoxes();
        })();
    </script>
@endsection

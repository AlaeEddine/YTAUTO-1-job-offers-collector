@extends('layouts.app')

@section('title', 'Sources à crawler')

@section('content')
    <div class="page-head">
        <div>
            <h1>Sources à crawler</h1>
            <div class="subtitle">Le crawler utilise exclusivement cette liste : aucune source n'est codée en dur.</div>
        </div>
        <div class="page-actions">
            <a href="{{ route('sources.create') }}" class="btn">Ajouter une source</a>
        </div>
    </div>

    @if ($sources->isEmpty())
        <div class="card">
            <div class="empty">
                Aucune source enregistrée. Créez votre première source à crawler
                (site d'annonces, site d'entreprise, agence de recrutement…).
            </div>
        </div>
    @else
        <div class="card">
            <div class="table-wrap">
                <table class="list">
                    <thead>
                        <tr>
                            <th>Site</th>
                            <th>Type</th>
                            <th>Fréquence</th>
                            <th>Statut</th>
                            <th>Dernière collecte</th>
                            <th>Offres</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sources as $source)
                            <tr>
                                <td>
                                    <strong>{{ $source->name }}</strong>
                                    <div class="meta-line ellipsis">{{ $source->start_url }}</div>
                                    @if ($source->isDue())
                                        <span class="badge badge-info">collecte due</span>
                                    @endif
                                </td>
                                <td>
                                    {{ [
                                        'job_board' => 'Site d\'annonces',
                                        'company' => 'Site d\'entreprise',
                                        'agency' => 'Agence / cabinet',
                                        'other' => 'Autre',
                                    ][$source->site_type] ?? $source->site_type }}
                                </td>
                                <td>{{ $source->frequencyLabel() }}</td>
                                <td>
                                    @if ($source->is_active)
                                        <span class="badge badge-success">Active</span>
                                    @else
                                        <span class="badge badge-secondary">Inactive</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $source->last_run_at ? $source->last_run_at->format('d/m/Y H:i') : 'Jamais' }}
                                </td>
                                <td>{{ $source->job_offers_count }}</td>
                                <td class="row-actions">
                                    <form action="{{ route('sources.run', $source) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-ghost" title="Collecter maintenant">Collecter</button>
                                    </form>
                                    <a href="{{ route('sources.edit', $source) }}" class="btn btn-sm btn-secondary">Modifier</a>
                                    <form action="{{ route('sources.toggle', $source) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-secondary">
                                            {{ $source->is_active ? 'Désactiver' : 'Activer' }}
                                        </button>
                                    </form>
                                    <form action="{{ route('sources.destroy', $source) }}" method="POST"
                                          data-confirm="Supprimer la source « {{ $source->name }} » ? Ses offres et son historique de collecte seront également supprimés.">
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

        {{ $sources->links() }}
    @endif
@endsection

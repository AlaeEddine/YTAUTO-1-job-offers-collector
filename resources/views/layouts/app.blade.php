<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Collecteur d\'offres d\'emploi') — {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body data-autorefresh="{{ $autoRefresh ?? false ? 'true' : 'false' }}">
<header class="topbar">
    <div class="container topbar-inner">
        <a href="{{ route('dashboard') }}" class="brand">
            <span class="brand-mark">JO</span>
            <span class="brand-text">Collecteur d'offres d'emploi <small>Maroc</small></span>
        </a>
        <nav class="main-nav">
            <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">Tableau de bord</a>
            <a href="{{ route('offers.index') }}" class="{{ request()->routeIs('offers.*') ? 'active' : '' }}">Offres</a>
            <a href="{{ route('sources.index') }}" class="{{ request()->routeIs('sources.*') ? 'active' : '' }}">Sources</a>
            <a href="{{ route('runs.index') }}" class="{{ request()->routeIs('runs.*', 'crawl.*') ? 'active' : '' }}">Collectes</a>
        </nav>
        <form action="{{ route('offers.index') }}" method="GET" class="topbar-search">
            <input type="search" name="q" value="{{ request()->query('q') }}" placeholder="Rechercher une offre…" aria-label="Rechercher une offre">
        </form>
    </div>
</header>

<main class="container main">
    @if (session('success'))
        <div class="flash flash-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="flash flash-error">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="flash flash-error">
            <strong>Veuillez corriger les points suivants :</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @yield('content')
</main>

<footer class="footer">
    <div class="container">
        Collecteur d'offres d'emploi — Laravel + MySQL + Playwright/Chromium.
        Le crawler ne connaît aucune liste de sites : il n'utilise que les sources enregistrées en base.
    </div>
</footer>

@yield('scripts')
<script src="{{ asset('js/app.js') }}"></script>
</body>
</html>

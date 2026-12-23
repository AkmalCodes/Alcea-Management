{{-- Master layout for every page. Works for the Laravel app and the static demo ($alcea['demo']). --}}
@php
    $page = trim($__env->yieldContent('page'));
    $user = $alcea['demo'] ? null : auth()->user();
    $clientConfig = [
        'demo' => $alcea['demo'],
        'links' => $alcea['links'],
        'user' => $user?->loadMissing('role')->toClient(),
    ];
@endphp
<!doctype html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Alcea') · Alcea Management</title>
    <meta name="description" content="Alcea Management: approval workflows with tasks and due dates, a transaction log, role dashboards, stock, assets and ARIMA demand forecasts for a café.">
    <meta name="theme-color" content="#075c3e">
    {{-- Marks pages that app.js may swap in place (only <main>, page pop-ups and page scripts change). --}}
    <meta name="alcea-layout" content="main">
    {{-- Theme before the first paint, so a dark-mode user never sees a white flash. Saved choice first, then the device setting. --}}
    <script>
        (function () {
            try {
                var theme = localStorage.getItem('alcea-theme');
                if (theme !== 'dark' && theme !== 'light') theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                document.documentElement.setAttribute('data-bs-theme', theme);
            } catch (error) { /* storage blocked: stay light */ }
        })();
    </script>
    @unless ($alcea['demo'])
        <meta name="csrf-token" content="{{ csrf_token() }}">
    @endunless
    <link rel="icon" href="/img/favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Comfortaa:wght@500;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="/css/alcea.css" rel="stylesheet">
</head>
<body data-auth="{{ $user ? 'in' : 'out' }}" data-page="{{ $page }}" @hasSection('requires_auth') data-requires-auth @endif>
    <div class="blur-target">
        @if ($alcea['demo'])
            <div class="demo-banner">
                Live demo: everything you change is saved in this browser only.
                <button type="button" data-demo-reset>Reset demo data</button>
            </div>
        @endif

        <header>
            @include('layouts.header')
        </header>

        <main id="main">
            @yield('content')
        </main>

        <footer>
            @include('layouts.footer')
        </footer>
    </div>

    @include('partials.sheets')
    {{-- Page pop-ups live outside .blur-target, or they would be blurred with the page behind them. Swapped with the page. --}}
    <div id="page-sheets">
        @yield('sheets')
    </div>

    <div id="alcea-toast" class="alcea-toast" role="status" aria-live="polite">
        <svg width="18" height="18" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true" style="color:var(--alcea-green)"><path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.02L7.48 9.42 5.38 7.3a.75.75 0 0 0-1.06 1.06L6.97 11a.75.75 0 0 0 1.08-.02l3.99-4.99a.75.75 0 0 0-.01-1.05z"/></svg>
        <span data-toast-text></span>
    </div>

    <script>window.ALCEA_CONFIG = @json($clientConfig);</script>
    @if ($alcea['demo'])
        <script src="/js/demo-data.js"></script>
    @endif
    <script src="/js/api.js"></script>
    @if ($alcea['demo'])
        <script src="/js/demo-store.js"></script>
        <script src="/js/core/workflow-core.js"></script>
        <script src="/js/demo-workflow.js"></script>
        <script src="/js/demo-admin.js"></script>
    @endif
    <script src="/js/app.js"></script>
    {{-- Page scripts: on an in-place page change app.js loads any it has not loaded yet. --}}
    <div id="page-scripts" hidden>
        @yield('scripts')
    </div>
</body>
</html>

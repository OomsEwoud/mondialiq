<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description"
        content="Follow football competitions, explore AI-powered predictions and compete with friends in private prediction leagues.">
    <meta name="robots" content="index, follow">
    @if (request()->routeIs('home'))
        <link rel="canonical" href="{{ rtrim(config('app.url'), '/') }}/">
    @endif
    <meta property="og:title" content="MondialIQ - Football Predictions and Insights">
    <meta property="og:description"
        content="Follow football competitions, explore AI-powered predictions and compete with friends in private prediction leagues.">
    <meta property="og:image" content="{{ rtrim(config('app.url'), '/') }}/og-image.png">
    <meta property="og:url" content="{{ rtrim(config('app.url'), '/') }}/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="MondialIQ">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="MondialIQ - Football Predictions and Insights">
    <meta name="twitter:description"
        content="Follow football competitions, explore AI-powered predictions and compete with friends in private prediction leagues.">
    <meta name="twitter:image" content="{{ rtrim(config('app.url'), '/') }}/og-image.png">

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon-32x32.png" sizes="32x32" type="image/png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
    <meta name="theme-color" content="#111513">

    @if (config('services.atbound.site') && request()->routeIs('home') && ! request()->getQueryString() && auth()->guest())
        <script src="https://atbound.com/embed/atbound.js?v=e0f5e015" data-site="{{ config('services.atbound.site') }}"
            referrerpolicy="no-referrer" data-require-consent="1" data-atb-banner="1" async></script>
    @endif

    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    <x-inertia::head>
        <title>MondialIQ - Football Predictions and Insights</title>
    </x-inertia::head>
</head>

<body class="font-sans antialiased">
    <x-inertia::app />

</body>

</html>

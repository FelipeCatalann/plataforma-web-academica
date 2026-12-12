<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @php
            $esPortadaPublica = request()->is('/');
            $tituloBase = 'S.A.P.E CSS — Colegio San Sebastián de Melipilla';
            $descripcionBase = 'Sistema de Alerta Pedagógica Escolar del Colegio San Sebastián de Melipilla para el seguimiento del rendimiento académico, alertas tempranas Decreto 67 y acompañamiento docente.';
            $urlCanonico = url()->current();
            $imagenSocial = asset('images/insigniaCSS.png');
        @endphp

        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#4A0E09">
        <meta name="description" inertia="description" content="{{ $descripcionBase }}">
        <meta name="robots" inertia="robots" content="{{ $esPortadaPublica ? 'index, follow' : 'noindex, nofollow' }}">
        <meta property="csp-nonce" nonce="{{ Vite::cspNonce() }}">

        <link rel="canonical" href="{{ $urlCanonico }}">
        <link rel="icon" href="{{ asset('favicon.ico') }}?v=1" sizes="any">
        <link rel="apple-touch-icon" href="{{ $imagenSocial }}">

        @if ($esPortadaPublica)
            <link rel="preload" as="image" href="{{ asset('images/insigniaCSS.webp') }}" type="image/webp">
        @endif

        <meta property="og:type" content="website">
        <meta property="og:locale" content="es_CL">
        <meta property="og:site_name" content="S.A.P.E CSS">
        <meta property="og:title" content="{{ $tituloBase }}">
        <meta property="og:description" content="{{ $descripcionBase }}">
        <meta property="og:url" content="{{ $urlCanonico }}">
        <meta property="og:image" content="{{ $imagenSocial }}">

        <meta name="twitter:card" content="summary">
        <meta name="twitter:title" content="{{ $tituloBase }}">
        <meta name="twitter:description" content="{{ $descripcionBase }}">
        <meta name="twitter:image" content="{{ $imagenSocial }}">

        <title inertia>{{ config('app.name', 'S.A.P.E CSS') }}</title>

        <!-- Scripts -->
        @routes(nonce: Vite::cspNonce())
        @viteReactRefresh
        @vite(['resources/js/app.jsx', "resources/js/Pages/{$page['component']}.jsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>

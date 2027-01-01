<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#176b60">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="{{ app()->getLocale() === 'en' ? 'Beacon' : 'بيكون' }}">
        @php
            $shareTitle = $shareTitle ?? \App\Support\UiTranslations::get('landing.meta_title');
            $shareDescription = $shareDescription ?? \App\Support\UiTranslations::get('landing.share_description');
            $shareImage = url('/images/brand/share-card-v2.jpg');
            $shareUrl = url()->current();
        @endphp
        <meta name="description" content="{{ $shareDescription }}">
        <link rel="canonical" href="{{ $shareUrl }}">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ app()->getLocale() === 'en' ? 'Beacon' : 'بيكون' }}">
        <meta property="og:locale" content="{{ app()->getLocale() === 'en' ? 'en_US' : 'ar_SY' }}">
        <meta property="og:title" content="{{ $shareTitle }}">
        <meta property="og:description" content="{{ $shareDescription }}">
        <meta property="og:url" content="{{ $shareUrl }}">
        <meta property="og:image" content="{{ $shareImage }}">
        <meta property="og:image:secure_url" content="{{ $shareImage }}">
        <meta property="og:image:type" content="image/jpeg">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="{{ $shareTitle }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $shareTitle }}">
        <meta name="twitter:description" content="{{ $shareDescription }}">
        <meta name="twitter:image" content="{{ $shareImage }}">
        <link rel="manifest" href="/manifest.webmanifest?v=3">
        <link rel="icon" href="/favicon.ico?v=3" sizes="any">
        <link rel="icon" href="/favicon.png?v=3" type="image/png" sizes="32x32">
        <link rel="apple-touch-icon" href="/apple-touch-icon-v3.png">
        <script src="/pwa-install-capture.js"></script>
        <title>{{ $shareTitle }}</title>
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>

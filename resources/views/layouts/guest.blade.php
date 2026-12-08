@props([
    'title' => 'Masuk',
])

@php
    $storeSetting = \App\Models\StoreSetting::current();
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0072CE">
    <meta name="description" content="SK4MART - Sistem Kasir dan Inventaris Business Center">

    <title>{{ $title }} - {{ $storeSetting->store_name }}</title>

    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png?v=4">
    <link rel="apple-touch-icon" href="/icons/icon-192.png?v=4">

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="min-h-dvh bg-[#F8FAFC] text-[#0F172A] antialiased">
    <a href="#main-content" class="skip-link">Langsung ke konten utama</a>

    <main id="main-content" tabindex="-1" class="min-h-dvh flex flex-col items-center justify-center px-4 py-8 sm:px-6">
        {{ $slot }}
    </main>
</body>
</html>

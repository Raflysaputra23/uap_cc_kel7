@props([
    'title' => 'Cetak Struk',
    'paperSize' => '58mm',
    'storeSetting' => null,
    'backUrl' => null,
])

@php
    $resolvedSetting = $storeSetting ?? \App\Models\StoreSetting::current();
    $normalizedPaper = $paperSize === '80mm' ? '80mm' : '58mm';
    $pageMargin = $normalizedPaper === '80mm' ? '3mm' : '2mm';
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0072CE">
    <title>{{ $title }} - {{ $resolvedSetting->store_name }}</title>

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css'])
    @endif

    <style>
        @page {
            size: {{ $normalizedPaper }} auto;
            margin: {{ $pageMargin }};
        }
    </style>
</head>
<body class="min-h-dvh bg-[#F8FAFC] text-[#0F172A] antialiased">
    <header class="no-print sticky top-0 z-20 bg-white border-b border-slate-200 px-4 py-3">
        <div class="max-w-2xl mx-auto flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                @if ($backUrl)
                    <a
                        href="{{ $backUrl }}"
                        class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
                    >
                        Kembali ke Transaksi
                    </a>
                @endif

                <span class="inline-flex items-center min-h-9 px-2.5 py-1 rounded-lg border border-blue-200 bg-[#EFF6FF] text-[#005BA6] text-xs font-semibold">
                    Ukuran Kertas: {{ $normalizedPaper }}
                </span>
            </div>

            <button
                type="button"
                onclick="window.print()"
                class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
            >
                Cetak Sekarang
            </button>
        </div>
    </header>

    <main class="receipt-print-canvas px-4 py-6 sm:py-8">
        {{ $slot }}
    </main>
</body>
</html>

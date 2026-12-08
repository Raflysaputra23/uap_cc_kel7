@props([
    'title' => 'Dashboard',
    'focus' => false,
])

@php
    $user = auth()->user();
    $isAdmin = $user?->isAdmin() ?? false;
    $storeSetting = \App\Models\StoreSetting::current();
    $activeShift = $user
        ? \App\Models\CashShift::query()->where('user_id', $user->id)->where('status', 'open')->first()
        : null;

    $allRoutes = \Illuminate\Support\Facades\Route::getRoutes();

    $navGroups = [
        [
            'heading' => 'Operasional',
            'items' => [
                ['label' => 'Dashboard', 'route' => 'dashboard', 'pattern' => 'dashboard*', 'icon' => 'home', 'adminOnly' => false],
                ['label' => 'Kasir (POS)', 'route' => 'pos.index', 'pattern' => 'pos*', 'icon' => 'pos', 'adminOnly' => false],
                ['label' => 'Shift Kasir', 'route' => 'shifts.index', 'pattern' => 'shifts*', 'icon' => 'shift', 'adminOnly' => false],
                ['label' => 'Riwayat Transaksi', 'route' => 'transactions.index', 'pattern' => 'transactions*', 'icon' => 'receipt', 'adminOnly' => false],
            ],
        ],
        [
            'heading' => 'Katalog & Stok',
            'items' => [
                ['label' => 'Daftar Produk', 'route' => 'products.index', 'pattern' => 'products*', 'icon' => 'box', 'adminOnly' => false],
                ['label' => 'Kategori Produk', 'route' => 'categories.index', 'pattern' => 'categories*', 'icon' => 'tag', 'adminOnly' => true],
                ['label' => 'Manajemen Stok', 'route' => 'stock.index', 'pattern' => 'stock*', 'icon' => 'stock', 'adminOnly' => true],
            ],
        ],
        [
            'heading' => 'Laporan & Sistem',
            'items' => [
                ['label' => 'Laporan', 'route' => 'reports.index', 'pattern' => 'reports*', 'icon' => 'chart', 'adminOnly' => true],
                ['label' => 'Pengguna', 'route' => 'users.index', 'pattern' => 'users*', 'icon' => 'users', 'adminOnly' => true],
                ['label' => 'Log Aktivitas', 'route' => 'activity-logs.index', 'pattern' => 'activity-logs*', 'icon' => 'log', 'adminOnly' => true],
                ['label' => 'Pengaturan Toko', 'route' => 'settings.index', 'pattern' => 'settings*', 'icon' => 'settings', 'adminOnly' => true],
            ],
        ],
    ];

    $visibleGroups = collect($navGroups)
        ->map(function (array $group) use ($isAdmin, $allRoutes): array {
            $items = collect($group['items'])
                ->filter(fn (array $item): bool => (! $item['adminOnly'] || $isAdmin) && \Illuminate\Support\Facades\Route::has($item['route']))
                ->map(function (array $item) use ($allRoutes): array {
                    $routeObj = $allRoutes->getByName($item['route']);
                    $controllerAction = $routeObj?->getAction('controller');
                    $viewAction = $routeObj?->defaults['view'] ?? null;
                    $item['isStub'] = ! is_string($controllerAction) || $viewAction === 'placeholders.coming-soon';
                    $item['active'] = request()->routeIs($item['pattern']) || request()->is($item['pattern']);
                    $item['url'] = route($item['route']);

                    return $item;
                })
                ->values()
                ->all();

            $group['items'] = $items;

            return $group;
        })
        ->filter(fn (array $group): bool => count($group['items']) > 0)
        ->values()
        ->all();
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

    <script>
        (function () {
            try {
                if (window.localStorage.getItem('kamart.sidebarCollapsed') === 'true') {
                    document.documentElement.classList.add('sidebar-collapsed');
                }
            } catch (e) {}
        })();
    </script>

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body
    class="min-h-dvh bg-[#F8FAFC] text-[#0F172A] antialiased"
    x-data="kamartShell({ focus: @js((bool) $focus) })"
    @keydown.escape.window="closeMobileMenu(); userMenuOpen = false"
>
    <a href="#main-content" class="skip-link">Langsung ke konten utama</a>

    <div class="min-h-dvh flex">
        @unless ($focus)
        <aside
            aria-label="Navigasi samping desktop"
            class="kamart-sidebar no-print hidden lg:sticky lg:top-0 lg:h-dvh lg:overflow-y-auto lg:flex lg:flex-col lg:shrink-0 bg-white border-r border-slate-200"
        >
            <div class="h-16 px-4 flex items-center justify-between border-b border-slate-200">
                <a href="{{ route('dashboard') }}" class="kamart-sidebar-brand flex items-center min-w-0 rounded-lg focus-visible:outline-2">
                    <span class="kamart-sidebar-expanded">
                        <x-kamart-logo size="sm" :setting="$storeSetting" />
                    </span>
                    <span class="kamart-sidebar-collapsed-only">
                        <x-kamart-logo size="sm" :setting="$storeSetting" :show-wordmark="false" :compact="true" />
                    </span>
                </a>
            </div>

            <nav aria-label="Menu utama" class="flex-1 overflow-y-auto px-3 py-4 space-y-5">
                @foreach ($visibleGroups as $group)
                    <div>
                        <p class="kamart-sidebar-expanded px-3 mb-1.5 text-xs font-semibold uppercase tracking-wider text-slate-600">
                            {{ $group['heading'] }}
                        </p>
                        <ul class="space-y-1">
                            @foreach ($group['items'] as $item)
                                <li>
                                    <a
                                        href="{{ $item['url'] }}"
                                        title="{{ $item['label'] }}"
                                        aria-label="{{ $item['label'] }}"
                                        @if ($item['active']) aria-current="page" @endif
                                        class="kamart-sidebar-link flex items-center gap-3 min-h-11 px-3 py-2 rounded-lg text-sm transition-colors {{ $item['active'] ? 'bg-[#EFF6FF] text-[#005BA6] font-semibold border-l-4 border-[#0072CE]' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 font-medium' }}"
                                    >
                                        @include('layouts.partials.nav-icon', ['icon' => $item['icon']])
                                        <span class="kamart-sidebar-expanded flex-1 truncate">
                                            {{ $item['label'] }}
                                        </span>
                                        @if ($item['isStub'])
                                            <span class="kamart-sidebar-expanded px-1.5 py-0.5 text-[11px] font-medium rounded bg-slate-100 text-slate-700 shrink-0">
                                                Segera
                                            </span>
                                        @endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>

            <div class="p-3 border-t border-slate-200 space-y-2">
                <button
                    type="button"
                    data-pwa-install
                    hidden
                    class="w-full flex items-center justify-center gap-2 min-h-11 px-3 py-2 rounded-lg bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-xs font-semibold transition-colors"
                >
                    <x-lucide-download class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span class="kamart-sidebar-expanded">Install SK4MART</span>
                </button>

                <button
                    type="button"
                    @click="toggleSidebar()"
                    :aria-expanded="(!sidebarCollapsed).toString()"
                    aria-label="Ciutkan atau lebarkan menu samping"
                    class="w-full flex items-center justify-center gap-2 min-h-11 px-3 py-2 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100 text-xs font-semibold transition-colors"
                >
                    <x-lucide-chevron-left
                        class="kamart-sidebar-chevron w-4 h-4 shrink-0"
                        aria-hidden="true"
                    />
                    <span class="kamart-sidebar-expanded">Ciutkan</span>
                </button>
            </div>
        </aside>

        <div
            id="mobile-sidebar"
            x-show="mobileMenuOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-label="Menu navigasi"
            class="fixed inset-0 z-50 flex lg:hidden"
        >
            <div
                class="fixed inset-0 bg-slate-900/50"
                @click="closeMobileMenu()"
                aria-hidden="true"
            ></div>

            <div class="relative z-10 w-80 max-w-[85vw] bg-white h-full flex flex-col border-r border-slate-200 shadow-xl">
                <div class="h-16 px-4 flex items-center justify-between border-b border-slate-200">
                    <a href="{{ route('dashboard') }}" @click="closeMobileMenu()">
                        <x-kamart-logo size="sm" :setting="$storeSetting" />
                    </a>
                    <button
                        type="button"
                        x-ref="mobileCloseButton"
                        @click="closeMobileMenu()"
                        aria-label="Tutup menu navigasi"
                        class="inline-flex items-center justify-center min-w-11 min-h-11 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100"
                    >
                        <x-lucide-x class="w-5 h-5" aria-hidden="true" />
                    </button>
                </div>

                <nav aria-label="Menu utama seluler" class="flex-1 overflow-y-auto px-3 py-4 space-y-5">
                    @foreach ($visibleGroups as $group)
                        <div>
                            <p class="px-3 mb-1.5 text-xs font-semibold uppercase tracking-wider text-slate-600">
                                {{ $group['heading'] }}
                            </p>
                            <ul class="space-y-1">
                                @foreach ($group['items'] as $item)
                                    <li>
                                        <a
                                            href="{{ $item['url'] }}"
                                            @click="closeMobileMenu()"
                                            @if ($item['active']) aria-current="page" @endif
                                            class="flex items-center gap-3 min-h-11 px-3 py-2 rounded-lg text-sm transition-colors {{ $item['active'] ? 'bg-[#EFF6FF] text-[#005BA6] font-semibold border-l-4 border-[#0072CE]' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 font-medium' }}"
                                        >
                                            @include('layouts.partials.nav-icon', ['icon' => $item['icon']])
                                            <span class="flex-1 truncate">{{ $item['label'] }}</span>
                                            @if ($item['isStub'])
                                                <span class="px-1.5 py-0.5 text-[11px] font-medium rounded bg-slate-100 text-slate-700 shrink-0">
                                                    Segera
                                                </span>
                                            @endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </nav>

                <div class="p-4 border-t border-slate-200 space-y-3">
                    <button
                        type="button"
                        data-pwa-install
                        hidden
                        class="w-full flex items-center justify-center gap-2 min-h-11 px-3 py-2 rounded-lg bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-sm font-semibold"
                    >
                        <x-lucide-download class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Install SK4MART</span>
                    </button>

                    @if ($user)
                        <div class="flex items-center justify-between gap-2 text-sm">
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-900 truncate">{{ $user->name }}</p>
                                <p class="text-xs text-slate-600">{{ $isAdmin ? 'Admin' : 'Kasir' }}</p>
                            </div>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button
                                    type="submit"
                                    class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold"
                                >
                                    Keluar
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @endunless

        <div class="flex-1 min-w-0 flex flex-col">
            <header class="no-print sticky top-0 z-30 bg-white border-b border-slate-200">
                <div class="h-16 px-4 sm:px-6 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        @if ($focus)
                            <a
                                href="{{ route('dashboard') }}"
                                @click="exitPosMode()"
                                class="inline-flex items-center gap-2 min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-800 hover:bg-slate-100 text-sm font-medium shrink-0"
                            >
                                <x-lucide-chevron-left class="w-5 h-5 shrink-0" aria-hidden="true" />
                                <span>Keluar POS</span>
                            </a>
                        @else
                        <button
                            type="button"
                            x-ref="mobileOpenButton"
                            @click="openMobileMenu()"
                            aria-controls="mobile-sidebar"
                            :aria-expanded="mobileMenuOpen.toString()"
                            aria-label="Buka menu navigasi"
                            class="lg:hidden inline-flex items-center gap-2 min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-800 hover:bg-slate-100 text-sm font-medium shrink-0"
                        >
                            <x-lucide-menu class="w-5 h-5 shrink-0" aria-hidden="true" />
                            <span>Menu</span>
                        </button>
                        @endif

                        @if ($focus)
                            <h1 class="font-display text-sm sm:text-base font-semibold text-slate-900 truncate">
                                {{ $title }}
                            </h1>
                        @else
                            <span class="font-display text-sm sm:text-base font-semibold text-slate-900 truncate">
                                {{ $title }}
                            </span>
                        @endif
                    </div>

                    <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                        @if (Route::has('shifts.index'))
                            <a
                                href="{{ route('shifts.index') }}"
                                @if ($focus) @click="exitPosMode()" @endif
                                class="hidden sm:inline-flex items-center gap-2 min-h-11 px-3 py-2 rounded-lg border text-xs font-semibold transition-colors {{ $activeShift ? 'bg-[#DCFCE7] border-emerald-300 text-[#166534] hover:bg-emerald-100' : 'bg-[#FEF3C7] border-amber-300 text-[#92400E] hover:bg-amber-100' }}"
                            >
                                <span class="w-2 h-2 rounded-full {{ $activeShift ? 'bg-[#16A34A]' : 'bg-[#D97706]' }}" aria-hidden="true"></span>
                                <span>{{ $activeShift ? 'Shift Aktif' : 'Shift Belum Dibuka' }}</span>
                            </a>
                        @endif

                        <x-printer-status-badge />

                        @if ($focus)
                            <button
                                type="button"
                                x-show="fullscreenSupported"
                                @click="toggleFullscreen()"
                                :aria-pressed="isFullscreen.toString()"
                                :aria-label="isFullscreen ? 'Keluar dari mode layar penuh' : 'Masuk ke mode layar penuh'"
                                :title="isFullscreen ? 'Keluar Layar Penuh' : 'Layar Penuh (tutup bar URL)'"
                                class="inline-flex items-center justify-center gap-2 min-w-11 min-h-11 px-2.5 sm:px-3 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-800 text-xs font-semibold transition-colors shrink-0"
                            >
                                <span x-show="!isFullscreen" class="inline-flex">
                                    <x-lucide-maximize class="w-4 h-4 shrink-0" aria-hidden="true" />
                                </span>
                                <span x-show="isFullscreen" x-cloak class="inline-flex">
                                    <x-lucide-minimize class="w-4 h-4 shrink-0" aria-hidden="true" />
                                </span>
                                <span class="hidden md:inline" x-text="isFullscreen ? 'Keluar Penuh' : 'Layar Penuh'">Layar Penuh</span>
                            </button>
                        @endif

                        <button
                            type="button"
                            data-pwa-install
                            hidden
                            class="hidden sm:inline-flex items-center gap-2 min-h-11 px-3 py-2 rounded-lg bg-[#EFF6FF] border border-blue-200 text-[#005BA6] hover:bg-blue-100 text-xs font-semibold transition-colors"
                        >
                            <x-lucide-download class="w-4 h-4 shrink-0" aria-hidden="true" />
                            <span>Install SK4MART</span>
                        </button>

                        @if ($user)
                            <div class="relative">
                                <button
                                    type="button"
                                    @click="userMenuOpen = !userMenuOpen"
                                    :aria-expanded="userMenuOpen.toString()"
                                    aria-haspopup="true"
                                    class="inline-flex items-center gap-2 min-h-11 px-3 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-left transition-colors"
                                >
                                    <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-[#0072CE] text-white text-xs font-bold shrink-0" aria-hidden="true">
                                        {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                                    </span>
                                    <span class="hidden sm:block min-w-0">
                                        <span class="block text-xs font-semibold text-slate-900 truncate max-w-30">{{ $user->name }}</span>
                                        <span class="block text-[11px] font-medium text-slate-600">{{ $isAdmin ? 'Admin' : 'Kasir' }}</span>
                                    </span>
                                    <x-lucide-chevron-down class="w-4 h-4 text-slate-600 shrink-0" aria-hidden="true" />
                                </button>

                                <div
                                    x-show="userMenuOpen"
                                    x-cloak
                                    @click.outside="userMenuOpen = false"
                                    class="absolute right-0 mt-2 w-56 rounded-xl bg-white border border-slate-200 shadow-lg p-3 z-40"
                                >
                                    <div class="pb-3 border-b border-slate-200">
                                        <p class="text-sm font-semibold text-slate-900 truncate">{{ $user->name }}</p>
                                        <p class="text-xs text-slate-600 truncate">{{ '@' . $user->username }} ({{ $isAdmin ? 'Admin' : 'Kasir' }})</p>
                                    </div>
                                    <form method="POST" action="{{ route('logout') }}" class="mt-2">
                                        @csrf
                                        <button
                                            type="submit"
                                            class="w-full inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg text-sm font-semibold text-[#991B1B] bg-[#FEE2E2] hover:bg-red-200 transition-colors"
                                        >
                                            Keluar
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </header>

            <main id="main-content" tabindex="-1" class="flex-1 w-full mx-auto px-4 sm:px-6 {{ $focus ? 'py-4 lg:px-6' : 'max-w-7xl py-6 lg:px-8' }}">
                @if ($focus)
                    <div
                        x-show="isTouchDevice && isPortrait && !landscapeHintDismissed"
                        x-cloak
                        role="region"
                        aria-label="Saran orientasi layar landscape"
                        class="no-print mb-4 rounded-xl border border-blue-200 bg-[#EFF6FF] px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2.5 text-xs text-[#005BA6]"
                    >
                        <div class="flex items-center gap-2 min-w-0 flex-1">
                            <x-lucide-rotate-cw class="w-4 h-4 shrink-0" aria-hidden="true" />
                            <span x-show="orientationLockSupported">Putar ke mode landscape atau ketuk tombol di samping agar layar kasir lebih lega.</span>
                            <span x-show="!orientationLockSupported" x-cloak>Putar perangkat ke posisi miring (landscape) untuk tampilan kasir 2 kolom yang lebih lega.</span>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <button
                                type="button"
                                x-show="orientationLockSupported"
                                @click="enterPosLandscapeMode()"
                                class="inline-flex items-center justify-center gap-1.5 min-h-11 px-3 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-xs font-semibold transition-colors"
                            >
                                <x-lucide-maximize class="w-4 h-4 shrink-0" aria-hidden="true" />
                                <span>Mode Penuh &amp; Landscape</span>
                            </button>
                            <button
                                type="button"
                                @click="landscapeHintDismissed = true"
                                aria-label="Tutup saran orientasi landscape"
                                class="inline-flex items-center justify-center min-w-11 min-h-11 rounded-lg border border-blue-200 bg-white hover:bg-blue-50 text-[#005BA6]"
                            >
                                <x-lucide-x class="w-4 h-4 shrink-0" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                @endif

                @if (session('status'))
                    <div role="status" class="mb-6 rounded-xl border border-blue-200 bg-[#EFF6FF] px-4 py-3 text-sm font-medium text-[#005BA6]">
                        {{ session('status') }}
                    </div>
                @endif

                @if (session('success'))
                    <div role="status" class="mb-6 rounded-xl border border-emerald-300 bg-[#DCFCE7] px-4 py-3 text-sm font-medium text-[#166534]">
                        {{ session('success') }}
                    </div>
                @endif

                @if (session('error'))
                    <div role="alert" class="mb-6 rounded-xl border border-red-300 bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#991B1B]">
                        {{ session('error') }}
                    </div>
                @endif

                {{ $slot }}
            </main>
        </div>
    </div>
</body>
</html>

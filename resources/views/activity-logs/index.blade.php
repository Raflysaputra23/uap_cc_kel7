@php
    $hasActiveFilter = $filters['user_id'] !== ''
        || $filters['activity'] !== ''
        || $filters['search'] !== ''
        || $filters['start_date'] !== ''
        || $filters['end_date'] !== '';
@endphp

<x-layouts.app title="Log Aktivitas">
    <div class="space-y-6">
        {{-- Bagian header --}}
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Log Aktivitas Pengguna</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Jejak audit tindakan login, transaksi kasir, penyesuaian stok, perubahan pengguna, dan pengaturan toko.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <span class="inline-flex items-center min-h-9 px-3 py-1.5 rounded-lg bg-[#EFF6FF] text-[#005BA6] text-xs font-semibold">
                        Hari Ini: {{ $stats['today'] }}
                    </span>
                    <span class="inline-flex items-center min-h-9 px-3 py-1.5 rounded-lg bg-slate-100 text-slate-800 text-xs font-semibold">
                        Total Log: {{ $stats['total'] }}
                    </span>
                </div>
            </div>
        </section>

        {{-- Bagian filter --}}
        <section aria-label="Filter log aktivitas" class="bg-white border border-slate-200 rounded-2xl p-5">
            <form method="GET" action="{{ route('activity-logs.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="min-w-0 lg:col-span-3">
                    <label for="log-search" class="block text-xs font-semibold text-slate-700 mb-1">Kata Kunci</label>
                    <input
                        id="log-search"
                        type="search"
                        name="search"
                        value="{{ $filters['search'] }}"
                        placeholder="Invoice, keterangan, atau IP..."
                        class="w-full min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900 placeholder:text-slate-500"
                    >
                </div>

                <div class="min-w-0 lg:col-span-3">
                    <label for="log-user" class="block text-xs font-semibold text-slate-700 mb-1">Pengguna</label>
                    <select
                        id="log-user"
                        name="user_id"
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                        <option value="">Semua Pengguna</option>
                        @foreach ($users as $logUser)
                            <option value="{{ $logUser->id }}" @selected($filters['user_id'] === (string) $logUser->id)>
                                {{ $logUser->name }} ({{ $logUser->isAdmin() ? 'Admin' : 'Kasir' }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="min-w-0 lg:col-span-2">
                    <label for="log-activity" class="block text-xs font-semibold text-slate-700 mb-1">Aktivitas</label>
                    <select
                        id="log-activity"
                        name="activity"
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                        <option value="">Semua Jenis</option>
                        @foreach ($activityTypes as $activityType)
                            <option value="{{ $activityType }}" @selected($filters['activity'] === $activityType)>
                                {{ $activityType }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="min-w-0 lg:col-span-2">
                    <label for="log-start-date" class="block text-xs font-semibold text-slate-700 mb-1">Dari Tanggal</label>
                    <input
                        id="log-start-date"
                        type="date"
                        name="start_date"
                        value="{{ $filters['start_date'] }}"
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                </div>

                <div class="min-w-0 lg:col-span-2">
                    <label for="log-end-date" class="block text-xs font-semibold text-slate-700 mb-1">Sampai Tanggal</label>
                    <input
                        id="log-end-date"
                        type="date"
                        name="end_date"
                        value="{{ $filters['end_date'] }}"
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                </div>

                <div class="sm:col-span-2 lg:col-span-12 flex flex-wrap items-center sm:justify-end gap-2 pt-1">
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center min-h-11 px-5 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                    >
                        Terapkan Filter
                    </button>
                    @if ($hasActiveFilter)
                        <a
                            href="{{ route('activity-logs.index') }}"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-sm font-semibold"
                        >
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Daftar log aktivitas --}}
        <section class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
            @if ($logs->isEmpty())
                <div class="p-8 text-center max-w-md mx-auto">
                    <h2 class="text-base font-bold text-slate-900">
                        {{ $hasActiveFilter ? 'Tidak ada catatan aktivitas yang sesuai filter' : 'Belum ada log aktivitas tercatat' }}
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ $hasActiveFilter
                            ? 'Ubah kata kunci, pengguna, jenis aktivitas, atau rentang tanggal pencarian.'
                            : 'Setiap aktivitas pengguna di dalam sistem akan dicatat secara otomatis di halaman ini.' }}
                    </p>
                    @if ($hasActiveFilter)
                        <div class="mt-4">
                            <a
                                href="{{ route('activity-logs.index') }}"
                                class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-sm font-semibold"
                            >
                                Tampilkan Semua Log
                            </a>
                        </div>
                    @endif
                </div>
            @else
                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th class="px-5 py-3.5">Waktu</th>
                                <th class="px-4 py-3.5">Pengguna</th>
                                <th class="px-4 py-3.5">Aktivitas</th>
                                <th class="px-4 py-3.5">Keterangan</th>
                                <th class="px-5 py-3.5">Alamat IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($logs as $log)
                                <tr class="hover:bg-slate-50">
                                    <td class="px-5 py-3.5 whitespace-nowrap text-slate-700">
                                        {{ $log->created_at?->format('d M Y, H:i:s') }}
                                    </td>
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <p class="font-semibold text-slate-900">{{ $log->user?->name ?? 'Pengguna' }}</p>
                                        @if ($log->user)
                                            <p class="text-xs text-slate-600">{{ $log->user->isAdmin() ? 'Admin' : 'Kasir' }}</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md bg-[#EFF6FF] text-[#005BA6] text-xs font-semibold">
                                            {{ $log->activity }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3.5 text-slate-800 wrap-break-word max-w-md">
                                        {{ $log->description }}
                                    </td>
                                    <td class="px-5 py-3.5 whitespace-nowrap text-xs font-medium text-slate-600">
                                        {{ $log->ip_address ?: '-' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="md:hidden divide-y divide-slate-200">
                    @foreach ($logs as $log)
                        <div class="p-4 space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-semibold text-slate-900 truncate">{{ $log->user?->name ?? 'Pengguna' }}</p>
                                    <p class="text-xs text-slate-600">{{ $log->created_at?->format('d M Y, H:i:s') }}</p>
                                </div>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-[#EFF6FF] text-[#005BA6] text-xs font-semibold shrink-0">
                                    {{ $log->activity }}
                                </span>
                            </div>
                            <p class="text-sm text-slate-800 wrap-break-word">{{ $log->description }}</p>
                            @if ($log->ip_address)
                                <p class="text-xs text-slate-600">IP: {{ $log->ip_address }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if ($logs->hasPages())
                    <div class="p-4 border-t border-slate-200">
                        {{ $logs->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
</x-layouts.app>

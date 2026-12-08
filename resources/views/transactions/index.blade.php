@php
    $formatRupiah = static function (float|int|string|null $value): string {
        $amount = (float) ($value ?? 0);
        $decimals = abs($amount - round($amount)) > 0.001 ? 2 : 0;

        return 'Rp '.number_format($amount, $decimals, ',', '.');
    };

    $hasActiveFilter = $filters['search'] !== ''
        || $filters['status'] !== ''
        || $filters['method'] !== ''
        || $filters['user_id'] !== ''
        || $filters['start_date'] !== ''
        || $filters['end_date'] !== '';

    $statusBadge = static function (string $status): array {
        return match ($status) {
            'completed' => ['label' => 'Lunas', 'class' => 'border-emerald-200 bg-[#DCFCE7] text-[#166534]'],
            'pending' => ['label' => 'Pending', 'class' => 'border-amber-300 bg-[#FEF3C7] text-[#92400E]'],
            default => ['label' => 'Dibatalkan', 'class' => 'border-red-300 bg-[#FEE2E2] text-[#991B1B]'],
        };
    };
@endphp

<x-layouts.app title="Riwayat Transaksi">
    <div class="space-y-6">
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Riwayat Transaksi</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ $isAdmin
                            ? 'Pantau seluruh transaksi toko, konfirmasi pembayaran pending, atau batalkan transaksi sesuai otorisasi Admin.'
                            : 'Lihat riwayat transaksi yang Anda catat serta selesaikan atau batalkan pesanan berstatus pending milik Anda.' }}
                    </p>
                </div>
            </div>
        </section>

        {{-- Bagian filter --}}
        <section aria-label="Filter riwayat transaksi" class="bg-white border border-slate-200 rounded-2xl p-5">
            <form method="GET" action="{{ route('transactions.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="min-w-0 lg:col-span-3">
                    <label for="filter-search" class="block text-xs font-semibold text-slate-700 mb-1">No. Invoice</label>
                    <input
                        id="filter-search"
                        type="text"
                        name="search"
                        value="{{ $filters['search'] }}"
                        placeholder="INV-2026..."
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                </div>

                <div class="min-w-0 lg:col-span-2">
                    <label for="filter-status" class="block text-xs font-semibold text-slate-700 mb-1">Status</label>
                    <select
                        id="filter-status"
                        name="status"
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                        <option value="">Semua Status</option>
                        <option value="pending" @selected($filters['status'] === 'pending')>Pending</option>
                        <option value="completed" @selected($filters['status'] === 'completed')>Lunas</option>
                        <option value="cancelled" @selected($filters['status'] === 'cancelled')>Dibatalkan</option>
                    </select>
                </div>

                <div class="min-w-0 lg:col-span-2">
                    <label for="filter-method" class="block text-xs font-semibold text-slate-700 mb-1">Metode</label>
                    <select
                        id="filter-method"
                        name="method"
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                        <option value="">Semua Metode</option>
                        <option value="cash" @selected($filters['method'] === 'cash')>Tunai</option>
                        <option value="qris" @selected($filters['method'] === 'qris')>QRIS</option>
                    </select>
                </div>

                @if ($isAdmin)
                    <div class="min-w-0 lg:col-span-2">
                        <label for="filter-user" class="block text-xs font-semibold text-slate-700 mb-1">Kasir</label>
                        <select
                            id="filter-user"
                            name="user_id"
                            class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                        >
                            <option value="">Semua Kasir</option>
                            @foreach ($cashiers as $cashier)
                                <option value="{{ $cashier->id }}" @selected($filters['user_id'] === (string) $cashier->id)>
                                    {{ $cashier->name }} ({{ $cashier->isAdmin() ? 'Admin' : 'Kasir' }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="min-w-0 {{ $isAdmin ? 'lg:col-span-3' : 'lg:col-span-5' }} grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="min-w-0">
                        <label for="filter-start-date" class="block text-xs font-semibold text-slate-700 mb-1">Dari Tanggal</label>
                        <input
                            id="filter-start-date"
                            type="date"
                            name="start_date"
                            value="{{ $filters['start_date'] }}"
                            class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                        >
                    </div>
                    <div class="min-w-0">
                        <label for="filter-end-date" class="block text-xs font-semibold text-slate-700 mb-1">Sampai Tanggal</label>
                        <input
                            id="filter-end-date"
                            type="date"
                            name="end_date"
                            value="{{ $filters['end_date'] }}"
                            class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                        >
                    </div>
                </div>
                <div class="lg:col-span-12 flex flex-col lg:flex-row lg:items-center gap-2">
                    <div class="flex-1 px-3.5 py-4 gap-3 rounded-xl border border-amber-300 bg-[#FEF3C7] text-[#92400E] text-xs font-semibold">
                        <p>Pending</p>
                        <span class="font-bold text-3xl">{{ $stats['pending'] }}</span>
                    </div>
                    <div class="flex-1 px-3.5 py-4 gap-3 rounded-xl border border-emerald-200 bg-[#DCFCE7] text-[#166534] text-xs font-semibold">
                        <p>Lunas</p>
                        <span class="font-bold text-3xl">{{ $stats['completed'] }}</span>
                    </div>
                    <div class="flex-1 px-3.5 py-4 gap-3 rounded-xl border border-red-300 bg-[#FEE2E2] text-[#991B1B] text-xs font-semibold">
                        <p>Dibatalkan</p>
                        <span class="font-bold text-3xl">{{ $stats['cancelled'] }}</span>
                    </div>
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
                            href="{{ route('transactions.index') }}"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-sm font-semibold"
                        >
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Daftar transaksi --}}
        @if ($sales->isEmpty())
            <section class="bg-white border border-slate-200 rounded-2xl p-8 text-center">
                <h2 class="text-base font-bold text-slate-900">
                    {{ $hasActiveFilter ? 'Tidak ada transaksi yang sesuai filter' : 'Belum ada transaksi tercatat' }}
                </h2>
                <p class="mt-1 text-sm text-slate-600">
                    {{ $hasActiveFilter
                        ? 'Ubah kata kunci, status, atau rentang tanggal pencarian Anda.'
                        : 'Transaksi yang dibuat dari layar POS akan muncul di sini.' }}
                </p>
                <div class="mt-4">
                    @if ($hasActiveFilter)
                        <a
                            href="{{ route('transactions.index') }}"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-sm font-semibold"
                        >
                            Tampilkan Semua Transaksi
                        </a>
                    @else
                        <a
                            href="{{ route('pos.index') }}"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                        >
                            Buat Transaksi di POS
                        </a>
                    @endif
                </div>
            </section>
        @else
            <section class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
                {{-- Tabel desktop --}}
                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                            <tr>
                                <th class="px-5 py-3.5">Invoice</th>
                                <th class="px-5 py-3.5">Waktu</th>
                                <th class="px-5 py-3.5">Kasir</th>
                                <th class="px-5 py-3.5">Metode</th>
                                <th class="px-5 py-3.5 text-right">Total</th>
                                <th class="px-5 py-3.5">Status</th>
                                <th class="px-5 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($sales as $sale)
                                @php
                                    $badge = $statusBadge($sale->status);
                                    $methodLabel = match ($sale->payment?->method) {
                                        'cash' => 'Tunai',
                                        'qris' => 'QRIS',
                                        default => 'Belum dipilih',
                                    };
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="px-5 py-3.5">
                                        <p class="font-bold text-slate-900">{{ $sale->invoice_number }}</p>
                                        <p class="text-xs text-slate-600">{{ $sale->items_count }} jenis barang</p>
                                    </td>
                                    <td class="px-5 py-3.5 text-slate-700">
                                        <p>{{ $sale->transaction_date?->format('d M Y, H:i') }}</p>
                                        @if ($sale->payment?->paid_at)
                                            <p class="text-xs text-slate-600">Lunas: {{ $sale->payment->paid_at->format('d M Y, H:i') }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5 text-slate-800">
                                        {{ $sale->user?->name ?? 'Pengguna' }}
                                    </td>
                                    <td class="px-5 py-3.5 text-slate-800 font-medium">
                                        {{ $methodLabel }}
                                    </td>
                                    <td class="px-5 py-3.5 text-right font-bold text-slate-900">
                                        {{ $formatRupiah($sale->total_amount) }}
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold {{ $badge['class'] }}">
                                            {{ $badge['label'] }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        <a
                                            href="{{ route('transactions.show', $sale) }}"
                                            class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
                                        >
                                            Detail
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Kartu mobile --}}
                <div class="md:hidden divide-y divide-slate-200">
                    @foreach ($sales as $sale)
                        @php
                            $badge = $statusBadge($sale->status);
                            $methodLabel = match ($sale->payment?->method) {
                                'cash' => 'Tunai',
                                'qris' => 'QRIS',
                                default => 'Belum dipilih',
                            };
                        @endphp
                        <div class="p-4 space-y-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-900 truncate">{{ $sale->invoice_number }}</p>
                                    <p class="text-xs text-slate-600">
                                        {{ $sale->transaction_date?->format('d M Y, H:i') }} | {{ $sale->user?->name ?? 'Pengguna' }}
                                    </p>
                                </div>
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold shrink-0 {{ $badge['class'] }}">
                                    {{ $badge['label'] }}
                                </span>
                            </div>

                            <div class="flex items-center justify-between gap-2 text-sm">
                                <span class="text-slate-600">{{ $methodLabel }} ({{ $sale->items_count }} item)</span>
                                <span class="font-bold text-slate-900">{{ $formatRupiah($sale->total_amount) }}</span>
                            </div>

                            <a
                                href="{{ route('transactions.show', $sale) }}"
                                class="w-full inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-sm font-semibold"
                            >
                                Lihat Detail Transaksi
                            </a>
                        </div>
                    @endforeach
                </div>

                @if ($sales->hasPages())
                    <div class="p-4 border-t border-slate-200">
                        {{ $sales->links() }}
                    </div>
                @endif
            </section>
        @endif
    </div>
</x-layouts.app>

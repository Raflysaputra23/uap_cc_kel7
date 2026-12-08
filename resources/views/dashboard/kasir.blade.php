@php
    $formatRupiah = static function (float|int|string|null $value): string {
        $amount = (float) ($value ?? 0);
        $decimals = abs($amount - round($amount)) > 0.001 ? 2 : 0;

        return 'Rp '.number_format($amount, $decimals, ',', '.');
    };

    $statusBadge = static function (string $status): array {
        return match ($status) {
            'completed' => ['label' => 'Lunas', 'class' => 'border-emerald-200 bg-[#DCFCE7] text-[#166534]'],
            'pending' => ['label' => 'Pending', 'class' => 'border-amber-300 bg-[#FEF3C7] text-[#92400E]'],
            default => ['label' => 'Dibatalkan', 'class' => 'border-red-300 bg-[#FEE2E2] text-[#991B1B]'],
        };
    };
@endphp

<x-layouts.app title="Dashboard">
    <div class="space-y-6">
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                        Selamat datang, {{ $user->name }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Anda masuk sebagai <span class="font-semibold text-slate-900">Kasir</span> di {{ $storeSetting->store_name }}.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3 shrink-0">
                    <a
                        href="{{ route('pos.index') }}"
                        class="inline-flex items-center justify-center min-h-11 px-5 py-2.5 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold transition-colors"
                    >
                        Buka Layar POS
                    </a>
                    <a
                        href="{{ route('shifts.index') }}"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-sm font-semibold transition-colors"
                    >
                        {{ $activeShift ? 'Lihat Shift Aktif' : 'Buka Shift Kasir' }}
                    </a>
                </div>
            </div>
        </section>

        <section class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">
            <div class="lg:col-span-5 min-w-0 rounded-2xl border p-5 sm:p-6 flex flex-col justify-between {{ $activeShift ? 'border-emerald-300 bg-[#DCFCE7]' : 'border-amber-300 bg-[#FEF3C7]' }}">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-base font-bold {{ $activeShift ? 'text-[#166534]' : 'text-[#92400E]' }}">
                            {{ $activeShift ? 'Shift Aktif' : 'Shift Belum Dibuka' }}
                        </h2>
                        <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold bg-white/90 {{ $activeShift ? 'border-emerald-300 text-[#166534]' : 'border-amber-300 text-[#92400E]' }}">
                            {{ $activeShift ? "Shift #{$activeShift->id}" : 'Perlu Buka Shift' }}
                        </span>
                    </div>

                    @if ($activeShift)
                        <p class="mt-2 text-sm {{ $activeShift ? 'text-[#166534]' : 'text-[#92400E]' }}">
                            Dibuka sejak {{ $activeShift->opened_at?->format('d M Y, H:i') }} dengan modal awal {{ $formatRupiah($activeShift->opening_cash) }}.
                        </p>
                    @else
                        <p class="mt-2 text-sm text-[#92400E]">
                            Anda belum membuka shift kasir hari ini. Buka shift terlebih dahulu sebelum membuat transaksi di layar POS.
                        </p>
                    @endif
                </div>

                <div class="mt-4 flex flex-wrap gap-2">
                    <a
                        href="{{ route('shifts.index') }}"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-900 text-xs font-semibold"
                    >
                        Kelola Shift Kasir
                    </a>
                </div>
            </div>

            <div class="lg:col-span-7 min-w-0 grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="min-w-0 rounded-2xl border border-blue-200 bg-[#EFF6FF] p-5 flex flex-col justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-[#005BA6]">
                            Penjualan Lunas Saya Hari Ini
                        </p>
                        <p class="mt-2 text-2xl font-bold text-slate-900">
                            {{ $formatRupiah($todaySummary['revenue']) }}
                        </p>
                        <p class="mt-1 text-xs font-medium text-[#005BA6]">
                            {{ $todaySummary['count'] }} transaksi selesai
                        </p>
                    </div>
                    <div class="mt-3 pt-3 border-t border-blue-200 flex items-center justify-between text-xs text-slate-700">
                        <span>Tunai: {{ $formatRupiah($todaySummary['cash_revenue']) }}</span>
                        <span>QRIS: {{ $formatRupiah($todaySummary['qris_revenue']) }}</span>
                    </div>
                </div>

                <a
                    href="{{ route('transactions.index', ['status' => 'pending']) }}"
                    class="min-w-0 rounded-2xl border p-5 flex flex-col justify-between transition-colors {{ $pendingCount > 0 ? 'border-amber-300 bg-[#FEF3C7] hover:bg-amber-100' : 'border-slate-200 bg-white hover:bg-slate-50' }}"
                >
                    <div>
                        <p class="text-xs font-semibold {{ $pendingCount > 0 ? 'text-[#92400E]' : 'text-slate-600' }}">
                            Antrean Pending Saya
                        </p>
                        <p class="mt-2 text-2xl font-bold {{ $pendingCount > 0 ? 'text-[#92400E]' : 'text-slate-900' }}">
                            {{ $pendingCount }} transaksi
                        </p>
                    </div>
                    <p class="mt-3 text-xs font-semibold {{ $pendingCount > 0 ? 'text-[#92400E]' : 'text-[#005BA6]' }}">
                        {{ $pendingCount > 0 ? 'Klik untuk selesaikan atau batalkan' : 'Tidak ada pesanan pending' }}
                    </p>
                </a>
            </div>
        </section>

        {{-- Transaksi terbaru kasir --}}
        <section class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Transaksi Terakhir Saya</h2>
                    <p class="text-xs text-slate-600">Daftar transaksi yang Anda catat di kasir</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <a
                        href="{{ route('products.index') }}"
                        class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-900"
                    >
                        Daftar Produk
                    </a>
                    <a
                        href="{{ route('transactions.index') }}"
                        class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-xs font-semibold"
                    >
                        Semua Transaksi
                    </a>
                </div>
            </div>

            @if ($recentTransactions->isEmpty())
                <div class="p-8 text-center">
                    <p class="text-sm font-semibold text-slate-900">Belum ada transaksi yang Anda catat</p>
                    <p class="mt-1 text-xs text-slate-600">
                        Mulai layani pembeli melalui layar POS setelah membuka shift kasir.
                    </p>
                    <div class="mt-4">
                        <a
                            href="{{ route('pos.index') }}"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                        >
                            Mulai Transaksi di POS
                        </a>
                    </div>
                </div>
            @else
                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th class="px-5 py-3">Invoice</th>
                                <th class="px-4 py-3">Waktu</th>
                                <th class="px-4 py-3">Metode</th>
                                <th class="px-4 py-3 text-right">Total</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($recentTransactions as $sale)
                                @php
                                    $badge = $statusBadge($sale->status);
                                    $methodLabel = match ($sale->payment?->method) {
                                        'cash' => 'Tunai',
                                        'qris' => 'QRIS',
                                        default => 'Belum dipilih',
                                    };
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="px-5 py-3.5 font-bold text-slate-900">{{ $sale->invoice_number }}</td>
                                    <td class="px-4 py-3.5 text-slate-700">{{ $sale->transaction_date?->format('d M Y, H:i') }}</td>
                                    <td class="px-4 py-3.5 text-slate-800">{{ $methodLabel }}</td>
                                    <td class="px-4 py-3.5 text-right font-bold text-slate-900">{{ $formatRupiah($sale->total_amount) }}</td>
                                    <td class="px-4 py-3.5">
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

                <div class="md:hidden divide-y divide-slate-200">
                    @foreach ($recentTransactions as $sale)
                        @php
                            $badge = $statusBadge($sale->status);
                            $methodLabel = match ($sale->payment?->method) {
                                'cash' => 'Tunai',
                                'qris' => 'QRIS',
                                default => 'Belum dipilih',
                            };
                        @endphp
                        <div class="p-4 space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-900 truncate">{{ $sale->invoice_number }}</p>
                                    <p class="text-xs text-slate-600">{{ $sale->transaction_date?->format('d M Y, H:i') }} | {{ $methodLabel }}</p>
                                </div>
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold shrink-0 {{ $badge['class'] }}">
                                    {{ $badge['label'] }}
                                </span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-bold text-slate-900">{{ $formatRupiah($sale->total_amount) }}</span>
                                <a
                                    href="{{ route('transactions.show', $sale) }}"
                                    class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
                                >
                                    Lihat Detail
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-layouts.app>

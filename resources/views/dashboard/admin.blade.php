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

    $trend7HasRevenue = collect($trend7Days)->sum('revenue') > 0;
    $trend30HasRevenue = collect($trend30Days)->sum('revenue') > 0;
@endphp

<x-layouts.app title="Dashboard">
    <div
        class="space-y-6"
        x-data="{
            chartDays: {{ $chartDays }},
            trend7: @js($trend7Days),
            trend30: @js($trend30Days),

            activeSeries() {
                return this.chartDays === 30 ? this.trend30 : this.trend7;
            },

            hasSeriesRevenue() {
                return this.activeSeries().some((item) => Number(item.revenue) > 0);
            },

            setDays(days) {
                this.chartDays = days;
                this.$nextTick(() => this.renderChart());
            },

            renderChart() {
                const canvas = this.$refs.revenueCanvas;
                if (!canvas || typeof window.Chart !== 'function') {
                    return;
                }

                const series = this.activeSeries();
                const labels = series.map((row) => row.label);
                const values = series.map((row) => Number(row.revenue) || 0);

                const existingChart = typeof window.Chart.getChart === 'function' ? window.Chart.getChart(canvas) : null;
                if (existingChart) {
                    existingChart.destroy();
                }

                new window.Chart(canvas.getContext('2d'), {
                    type: this.chartDays === 30 ? 'line' : 'bar',
                    data: {
                        labels,
                        datasets: [{
                            label: 'Omzet Lunas (Rp)',
                            data: values,
                            backgroundColor: this.chartDays === 30 ? 'rgba(0, 114, 206, 0.14)' : '#0072CE',
                            borderColor: '#0072CE',
                            borderWidth: 2,
                            borderRadius: 6,
                            fill: this.chartDays === 30,
                            tension: 0.25,
                            pointRadius: 3,
                            pointBackgroundColor: '#005BA6',
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => {
                                        const val = Number(ctx.parsed.y || 0);
                                        return 'Omzet: Rp ' + val.toLocaleString('id-ID');
                                    },
                                },
                            },
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                ticks: { color: '#475569', maxRotation: 0, autoSkip: true },
                            },
                            y: {
                                beginAtZero: true,
                                grid: { color: '#E2E8F0' },
                                ticks: {
                                    color: '#475569',
                                    callback: (value) => 'Rp ' + Number(value).toLocaleString('id-ID'),
                                },
                            },
                        },
                    },
                });
            },

            init() {
                this.$nextTick(() => this.renderChart());
            }
        }"
    >
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                        Selamat datang, {{ $user->name }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600 max-w-md">
                        Anda masuk sebagai <span class="font-semibold text-slate-900">Admin</span> di {{ $storeSetting->store_name }}. Pantau penjualan lunas, antrean pending, dan kondisi stok toko hari ini.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <a
                        href="{{ route('reports.index') }}"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-xl bg-[#EFF6FF] text-[#005BA6] border border-[#005BA6]/20 hover:bg-blue-100 text-sm font-semibold transition-colors"
                    >
                        Buka Laporan
                    </a>
                </div>
            </div>
        </section>

        <section aria-label="Ringkasan operasional hari ini" class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">
            <div class="lg:col-span-5 min-w-0 rounded-2xl border border-blue-200 bg-[#EFF6FF] p-5 sm:p-6 flex flex-col justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-[#005BA6]">
                        Omzet Lunas Hari Ini
                    </p>
                    <p class="mt-2 text-3xl font-bold tracking-tight text-slate-900">
                        {{ $formatRupiah($todaySummary['revenue']) }}
                    </p>
                    <p class="mt-1 text-sm font-medium text-[#005BA6]">
                        {{ $todaySummary['count'] }} transaksi lunas
                    </p>
                </div>

                <div class="mt-4 pt-3 border-t border-blue-200 grid grid-cols-2 gap-3 text-xs">
                    <div>
                        <p class="text-[#005BA6] font-medium">Tunai Lunas</p>
                        <p class="mt-0.5 text-sm font-bold text-slate-900">{{ $formatRupiah($todaySummary['cash_revenue']) }}</p>
                    </div>
                    <div>
                        <p class="text-[#005BA6] font-medium">QRIS Lunas</p>
                        <p class="mt-0.5 text-sm font-bold text-slate-900">{{ $formatRupiah($todaySummary['qris_revenue']) }}</p>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-7 min-w-0 grid grid-cols-1 sm:grid-cols-3 gap-4">
                <a
                    href="{{ route('transactions.index', ['status' => 'pending']) }}"
                    class="min-w-0 rounded-2xl border p-5 flex flex-col justify-between transition-colors {{ $pendingCount > 0 ? 'border-amber-300 bg-[#FEF3C7] hover:bg-amber-100' : 'border-slate-200 bg-white hover:bg-slate-50' }}"
                >
                    <div>
                        <p class="text-xs font-semibold {{ $pendingCount > 0 ? 'text-[#92400E]' : 'text-slate-600' }}">
                            Antrean Pending
                        </p>
                        <p class="mt-2 text-2xl font-bold {{ $pendingCount > 0 ? 'text-[#92400E]' : 'text-slate-900' }}">
                            {{ $pendingCount }}
                        </p>
                    </div>
                    <p class="mt-3 text-xs font-semibold {{ $pendingCount > 0 ? 'text-[#92400E]' : 'text-[#005BA6]' }}">
                        {{ $pendingCount > 0 ? 'Lihat dan konfirmasi transaksi' : 'Tidak ada antrean pending' }}
                    </p>
                </a>

                <a
                    href="{{ route('products.index') }}"
                    class="min-w-0 rounded-2xl border border-slate-200 bg-white hover:bg-slate-50 p-5 flex flex-col justify-between transition-colors"
                >
                    <div>
                        <p class="text-xs font-semibold text-slate-600">Produk Aktif</p>
                        <p class="mt-2 text-2xl font-bold text-slate-900">
                            {{ $productStats['active_count'] }}
                        </p>
                    </div>
                    <p class="mt-3 text-xs font-semibold text-[#005BA6]">
                        Kelola katalog produk
                    </p>
                </a>

                <a
                    href="{{ route('stock.index') }}"
                    class="min-w-0 rounded-2xl border p-5 flex flex-col justify-between transition-colors {{ $productStats['low_stock_count'] > 0 ? 'border-red-300 bg-[#FEE2E2] hover:bg-red-200/70' : 'border-emerald-200 bg-[#DCFCE7] hover:bg-emerald-100' }}"
                >
                    <div>
                        <p class="text-xs font-semibold {{ $productStats['low_stock_count'] > 0 ? 'text-[#991B1B]' : 'text-[#166534]' }}">
                            Stok Menipis
                        </p>
                        <p class="mt-2 text-2xl font-bold {{ $productStats['low_stock_count'] > 0 ? 'text-[#991B1B]' : 'text-[#166534]' }}">
                            {{ $productStats['low_stock_count'] }}
                        </p>
                    </div>
                    <p class="mt-3 text-xs font-semibold {{ $productStats['low_stock_count'] > 0 ? 'text-[#991B1B]' : 'text-[#166534]' }}">
                        {{ $productStats['out_of_stock_count'] > 0 ? $productStats['out_of_stock_count'].' produk stok habis' : ($productStats['low_stock_count'] > 0 ? 'Perlu restok segera' : 'Seluruh stok aman') }}
                    </p>
                </a>
            </div>
        </section>

        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <div class="lg:col-span-8 min-w-0 bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-slate-200">
                    <div class="min-w-0">
                        <h2 class="text-lg font-bold text-slate-900">
                            Pendapatan Harian Transaksi Lunas (<span x-text="chartDays">{{ $chartDays }}</span> Hari Terakhir)
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-600">
                            Menampilkan total penjualan yang berstatus lunas per tanggal pembayaran.
                        </p>
                    </div>

                    <div class="inline-flex items-center gap-1.5 shrink-0" role="group" aria-label="Pilih rentang grafik pendapatan">
                        <button
                            type="button"
                            @click="setDays(7)"
                            :aria-pressed="(chartDays === 7).toString()"
                            class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border text-xs font-semibold transition-colors"
                            :class="chartDays === 7 ? 'border-[#0072CE] bg-[#0072CE] text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'"
                        >
                            7 Hari
                        </button>
                        <button
                            type="button"
                            @click="setDays(30)"
                            :aria-pressed="(chartDays === 30).toString()"
                            class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border text-xs font-semibold transition-colors"
                            :class="chartDays === 30 ? 'border-[#0072CE] bg-[#0072CE] text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'"
                        >
                            30 Hari
                        </button>
                    </div>
                </div>

                <div class="mt-4">
                    @if (! $trend7HasRevenue && ! $trend30HasRevenue)
                        <div class="mb-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs font-medium text-slate-700">
                            Belum ada transaksi lunas pada 30 hari terakhir. Grafik akan terisi otomatis setelah pembayaran POS dikonfirmasi.
                        </div>
                    @endif
                    <div class="relative h-64 sm:h-72 w-full">
                        <canvas
                            id="admin-revenue-chart"
                            x-ref="revenueCanvas"
                            role="img"
                            aria-label="Grafik tren omzet harian transaksi lunas"
                        ></canvas>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-4 min-w-0 bg-white border border-slate-200 rounded-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Produk Terlaris</h2>
                        <p class="text-xs text-slate-600">30 hari terakhir (transaksi lunas)</p>
                    </div>
                    <a
                        href="{{ route('reports.index') }}"
                        class="inline-flex items-center min-h-11 px-3 rounded-lg text-xs font-semibold text-[#005BA6] hover:bg-[#EFF6FF]"
                    >
                        Detail
                    </a>
                </div>

                @if ($topProducts->isEmpty())
                    <div class="p-6 text-center">
                        <p class="text-sm font-semibold text-slate-900">Belum ada penjualan produk</p>
                        <p class="mt-1 text-xs text-slate-600">
                            Daftar produk terlaris muncul setelah ada transaksi yang dilunasi.
                        </p>
                    </div>
                @else
                    <ul class="divide-y divide-slate-200">
                        @foreach ($topProducts as $idx => $item)
                            <li class="px-5 py-3.5 flex items-center justify-between gap-3">
                                <div class="min-w-0 flex items-center gap-3">
                                    <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-[#EFF6FF] text-[#005BA6] text-xs font-bold shrink-0">
                                        {{ $idx + 1 }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-slate-900 truncate">{{ $item->product_name }}</p>
                                        <p class="text-xs text-slate-600">{{ (int) $item->total_quantity }} {{ $item->unit ?? 'pcs' }} terjual</p>
                                    </div>
                                </div>
                                <span class="text-xs font-bold text-slate-900 shrink-0">
                                    {{ $formatRupiah($item->total_revenue) }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>

        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <div class="lg:col-span-6 min-w-0 bg-white border border-slate-200 rounded-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Peringatan Stok Menipis</h2>
                        <p class="text-xs text-slate-600">Produk aktif dengan stok pada atau di bawah batas minimum</p>
                    </div>
                    <a
                        href="{{ route('stock.index') }}"
                        class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-900 shrink-0"
                    >
                        Kelola Stok
                    </a>
                </div>

                @if ($lowStockProducts->isEmpty())
                    <div class="p-6 text-center">
                        <p class="text-sm font-semibold text-slate-900">Semua stok produk aman</p>
                        <p class="mt-1 text-xs text-slate-600">
                            Belum ada produk aktif yang menyentuh batas stok minimum.
                        </p>
                    </div>
                @else
                    <div class="hidden sm:block overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                                <tr>
                                    <th class="px-5 py-3">Produk</th>
                                    <th class="px-4 py-3">Stok</th>
                                    <th class="px-5 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                @foreach ($lowStockProducts as $product)
                                    <tr>
                                        <td class="px-5 py-3.5">
                                            <p class="font-semibold text-slate-900">{{ $product->name }}</p>
                                            <p class="text-xs text-slate-600">{{ $product->code }} | {{ $product->category?->name ?? 'Tanpa Kategori' }}</p>
                                        </td>
                                        <td class="px-4 py-3.5 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold {{ $product->stock === 0 ? 'border-red-300 bg-[#FEE2E2] text-[#991B1B]' : 'border-amber-300 bg-[#FEF3C7] text-[#92400E]' }}">
                                                {{ $product->stock }} / min {{ $product->min_stock }} {{ $product->unit }}
                                            </span>
                                        </td>
                                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                            <a
                                                href="{{ route('stock.index', ['tab' => 'in', 'product_id' => $product->id]) }}"
                                                class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-xs font-semibold"
                                            >
                                                Tambah Stok
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="sm:hidden divide-y divide-slate-200">
                        @foreach ($lowStockProducts as $product)
                            <div class="p-4 space-y-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="font-semibold text-slate-900 truncate">{{ $product->name }}</p>
                                        <p class="text-xs text-slate-600">{{ $product->code }}</p>
                                    </div>
                                    <span class="inline-flex items-center px-2 py-1 rounded-md border text-xs font-semibold shrink-0 {{ $product->stock === 0 ? 'border-red-300 bg-[#FEE2E2] text-[#991B1B]' : 'border-amber-300 bg-[#FEF3C7] text-[#92400E]' }}">
                                        {{ $product->stock }} {{ $product->unit }}
                                    </span>
                                </div>
                                <a
                                    href="{{ route('stock.index', ['tab' => 'in', 'product_id' => $product->id]) }}"
                                    class="w-full inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-xl bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-xs font-semibold"
                                >
                                    Tambah Stok (Min. {{ $product->min_stock }})
                                </a>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="lg:col-span-6 min-w-0 bg-white border border-slate-200 rounded-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Transaksi Terbaru</h2>
                        <p class="text-xs text-slate-600">6 aktivitas checkout terkini di seluruh kasir</p>
                    </div>
                    <a
                        href="{{ route('transactions.index') }}"
                        class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-900 shrink-0"
                    >
                        Semua Transaksi
                    </a>
                </div>

                @if ($latestTransactions->isEmpty())
                    <div class="p-6 text-center">
                        <p class="text-sm font-semibold text-slate-900">Belum ada transaksi tercatat</p>
                        <p class="mt-1 text-xs text-slate-600">
                            Transaksi baru dari layar POS akan muncul di daftar ini.
                        </p>
                    </div>
                @else
                    <div class="divide-y divide-slate-200">
                        @foreach ($latestTransactions as $sale)
                            @php
                                $badge = $statusBadge($sale->status);
                                $methodLabel = match ($sale->payment?->method) {
                                    'cash' => 'Tunai',
                                    'qris' => 'QRIS',
                                    default => '-',
                                };
                            @endphp
                            <div class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-sm font-bold text-slate-900">{{ $sale->invoice_number }}</p>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md border text-[11px] font-semibold {{ $badge['class'] }}">
                                            {{ $badge['label'] }}
                                        </span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-600">
                                        {{ $sale->user?->name ?? 'Pengguna' }} | {{ $methodLabel }} | {{ $sale->transaction_date?->format('d M Y, H:i') }}
                                    </p>
                                </div>
                                <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0">
                                    <span class="text-sm font-bold text-slate-900">
                                        {{ $formatRupiah($sale->total_amount) }}
                                    </span>
                                    <a
                                        href="{{ route('transactions.show', $sale) }}"
                                        class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-900"
                                    >
                                        Detail
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    </div>
</x-layouts.app>

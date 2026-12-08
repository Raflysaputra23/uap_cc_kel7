@php
    $formatRupiah = static function (float|int|string|null $value): string {
        $amount = (float) ($value ?? 0);
        $decimals = abs($amount - round($amount)) > 0.001 ? 2 : 0;

        return 'Rp '.number_format($amount, $decimals, ',', '.');
    };

    $filters = $report['filters'];
    $stockSummary = $report['stock_summary'];
    $pendingSummary = $report['pending_summary'];
    $cancelledSummary = $report['cancelled_summary'];
    $exportParams = array_filter([
        'period' => $filters['period'],
        'start_date' => $filters['start_date'],
        'end_date' => $filters['end_date'],
        'user_id' => $filters['user_id'],
        'method' => $filters['method'],
    ], fn ($val): bool => $val !== '');

    $hasCustomOrSubFilter = $filters['period'] !== 'month'
        || $filters['user_id'] !== ''
        || $filters['method'] !== '';
@endphp

<x-layouts.app title="Laporan Penjualan dan Persediaan">
    <div
        class="report-print-root space-y-6"
        x-data="{
            period: @js($filters['period']),
            dailySeries: @js($report['daily_revenue']),

            onDateInput() {
                this.period = 'custom';
            },

            renderChart() {
                const canvas = this.$refs.reportChartCanvas;
                if (!canvas || typeof window.Chart !== 'function') {
                    return;
                }

                const existingChart = typeof window.Chart.getChart === 'function' ? window.Chart.getChart(canvas) : null;
                if (existingChart) {
                    existingChart.destroy();
                }

                new window.Chart(canvas.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: this.dailySeries.map((row) => row.label),
                        datasets: [{
                            label: 'Omzet Lunas (Rp)',
                            data: this.dailySeries.map((row) => Number(row.revenue) || 0),
                            backgroundColor: '#0072CE',
                            borderColor: '#005BA6',
                            borderWidth: 1,
                            borderRadius: 6,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => 'Omzet: Rp ' + Number(ctx.parsed.y || 0).toLocaleString('id-ID'),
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
                                    callback: (val) => 'Rp ' + Number(val).toLocaleString('id-ID'),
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
        {{-- Header cetak --}}
        <section class="print-only border-b border-slate-300 pb-4 mb-4">
            <p class="text-xl font-bold text-slate-900">{{ $report['store_setting']->store_name }}</p>
            <p class="text-xs text-slate-700">
                Laporan Penjualan dan Persediaan | {{ $filters['period_label'] }} | Kasir: {{ $filters['cashier_name'] }} | Metode: {{ $filters['method_label'] }}
            </p>
        </section>

        {{-- Header dan tombol ekspor --}}
        <section class="no-print bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                        Laporan Penjualan &amp; Persediaan
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Periode aktif: <span class="font-semibold text-slate-900">{{ $filters['period_label'] }}</span>. Transaksi lunas dikelompokkan berdasarkan waktu pelunasan (payments.paid_at).
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <button
                        type="button"
                        onclick="window.print()"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-sm font-semibold"
                    >
                        Cetak Laporan
                    </button>
                    <a
                        href="{{ route('reports.pdf', $exportParams) }}"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#FEE2E2] border border-red-300 hover:bg-red-200 text-[#991B1B] text-sm font-semibold"
                    >
                        Unduh PDF
                    </a>
                    <a
                        href="{{ route('reports.excel', $exportParams) }}"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#DCFCE7] border border-emerald-300 hover:bg-emerald-200 text-[#166534] text-sm font-semibold"
                    >
                        Unduh Excel
                    </a>
                </div>
            </div>
        </section>

        {{-- Bagian filter --}}
        <section aria-label="Filter laporan" class="no-print bg-white border border-slate-200 rounded-2xl p-5">
            <form method="GET" action="{{ route('reports.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="min-w-0 lg:col-span-2">
                    <label for="report-period" class="block text-xs font-semibold text-slate-700 mb-1">Periode</label>
                    <select
                        id="report-period"
                        name="period"
                        x-model="period"
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                        <option value="today">Hari Ini</option>
                        <option value="week">Minggu Ini</option>
                        <option value="month">Bulan Ini</option>
                        <option value="custom">Rentang Kustom</option>
                    </select>
                </div>

                <div class="min-w-0 lg:col-span-2">
                    <label for="report-start-date" class="block text-xs font-semibold text-slate-700 mb-1">Dari Tanggal</label>
                    <input
                        id="report-start-date"
                        type="date"
                        name="start_date"
                        value="{{ $filters['start_date'] }}"
                        @change="onDateInput()"
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                </div>

                <div class="min-w-0 lg:col-span-2">
                    <label for="report-end-date" class="block text-xs font-semibold text-slate-700 mb-1">Sampai Tanggal</label>
                    <input
                        id="report-end-date"
                        type="date"
                        name="end_date"
                        value="{{ $filters['end_date'] }}"
                        @change="onDateInput()"
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                </div>

                <div class="min-w-0 lg:col-span-3">
                    <label for="report-user" class="block text-xs font-semibold text-slate-700 mb-1">Kasir</label>
                    <select
                        id="report-user"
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

                <div class="min-w-0 lg:col-span-3">
                    <label for="report-method" class="block text-xs font-semibold text-slate-700 mb-1">Metode Pembayaran</label>
                    <select
                        id="report-method"
                        name="method"
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                        <option value="">Semua Metode</option>
                        <option value="cash" @selected($filters['method'] === 'cash')>Tunai</option>
                        <option value="qris" @selected($filters['method'] === 'qris')>QRIS</option>
                    </select>
                </div>

                <div class="sm:col-span-2 lg:col-span-12 flex flex-wrap items-center sm:justify-end gap-2 pt-1">
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center min-h-11 px-5 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                    >
                        Tampilkan Laporan
                    </button>
                    @if ($hasCustomOrSubFilter)
                        <a
                            href="{{ route('reports.index') }}"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-sm font-semibold"
                        >
                            Reset Filter
                        </a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Ringkasan omzet dan laba --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">
            <div class="report-print-card lg:col-span-5 min-w-0 rounded-2xl border border-blue-200 bg-[#EFF6FF] p-5 sm:p-6 flex flex-col justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-[#005BA6]">
                        Total Omzet Lunas
                    </p>
                    <p class="mt-2 text-3xl font-bold tracking-tight text-slate-900">
                        {{ $formatRupiah($report['total_revenue']) }}
                    </p>
                    <p class="mt-1 text-sm font-medium text-[#005BA6]">
                        {{ $report['completed_count'] }} transaksi selesai | Rata-rata {{ $formatRupiah($report['average_transaction']) }}
                    </p>
                </div>
                <div class="mt-4 pt-3 border-t border-blue-200 grid grid-cols-2 gap-3 text-xs">
                    <div>
                        <p class="text-[#005BA6] font-medium">Tunai ({{ $report['cash_count'] }} trx)</p>
                        <p class="mt-0.5 text-sm font-bold text-slate-900">{{ $formatRupiah($report['cash_revenue']) }}</p>
                    </div>
                    <div>
                        <p class="text-[#005BA6] font-medium">QRIS ({{ $report['qris_count'] }} trx)</p>
                        <p class="mt-0.5 text-sm font-bold text-slate-900">{{ $formatRupiah($report['qris_revenue']) }}</p>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-7 min-w-0 grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="report-print-card min-w-0 rounded-2xl border border-emerald-200 bg-[#DCFCE7] p-5 flex flex-col justify-between">
                    <div>
                        <p class="text-xs font-semibold text-[#166534]">Estimasi Laba Kotor</p>
                        <p class="mt-2 text-2xl font-bold text-slate-900">
                            {{ $formatRupiah($report['gross_profit_estimate']) }}
                        </p>
                    </div>
                    <p class="mt-3 text-xs text-[#166534]">
                        Selisih harga jual item terhadap harga beli produk saat ini.
                    </p>
                </div>

                <div class="report-print-card min-w-0 rounded-2xl border border-amber-300 bg-[#FEF3C7] p-5 flex flex-col justify-between">
                    <div>
                        <p class="text-xs font-semibold text-[#92400E]">Transaksi Pending</p>
                        <p class="mt-2 text-2xl font-bold text-[#92400E]">
                            {{ $pendingSummary['count'] }} trx
                        </p>
                        <p class="mt-1 text-sm font-bold text-slate-900">
                            {{ $formatRupiah($pendingSummary['total_amount']) }}
                        </p>
                    </div>
                    <p class="mt-3 text-xs text-[#92400E]">
                        Tidak dihitung dalam omzet bersih.
                    </p>
                </div>

                <div class="report-print-card min-w-0 rounded-2xl border border-red-300 bg-[#FEE2E2] p-5 flex flex-col justify-between">
                    <div>
                        <p class="text-xs font-semibold text-[#991B1B]">Transaksi Dibatalkan</p>
                        <p class="mt-2 text-2xl font-bold text-[#991B1B]">
                            {{ $cancelledSummary['count'] }} trx
                        </p>
                        <p class="mt-1 text-sm font-bold text-slate-900">
                            {{ $formatRupiah($cancelledSummary['total_amount']) }}
                        </p>
                    </div>
                    <p class="mt-3 text-xs text-[#991B1B]">
                        Terpisah dari omzet lunas.
                    </p>
                </div>
            </div>
        </section>

        {{-- Grafik omzet dan ringkasan stok --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <div class="report-print-card lg:col-span-7 min-w-0 bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
                <h2 class="text-base font-bold text-slate-900">
                    Grafik Omzet Lunas per Hari ({{ $filters['period_label'] }})
                </h2>
                <p class="mt-0.5 text-xs text-slate-600">
                    Berdasarkan tanggal pembayaran lunas pada filter yang dipilih.
                </p>
                @if (collect($report['daily_revenue'])->sum('revenue') <= 0)
                    <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs font-medium text-slate-700">
                        Belum ada omzet transaksi lunas pada rentang waktu dan filter ini.
                    </div>
                @endif
                <div class="mt-4 relative h-64 w-full">
                    <canvas
                        id="report-daily-chart"
                        x-ref="reportChartCanvas"
                        role="img"
                        aria-label="Grafik omzet harian laporan"
                    ></canvas>
                </div>
            </div>

            <div class="report-print-card lg:col-span-5 min-w-0 bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 space-y-4">
                <div class="flex items-center justify-between gap-2 border-b border-slate-200 pb-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Ringkasan Persediaan Saat Ini</h2>
                        <p class="text-xs text-slate-600">Kondisi stok produk aktif toko</p>
                    </div>
                    <a
                        href="{{ route('stock.index') }}"
                        class="no-print inline-flex items-center min-h-11 px-3 rounded-lg bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-xs font-semibold"
                    >
                        Kelola Stok
                    </a>
                </div>

                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <dt class="text-xs text-slate-600">Produk Aktif</dt>
                        <dd class="mt-1 text-lg font-bold text-slate-900">{{ $stockSummary['active_count'] }}</dd>
                    </div>
                    <div class="rounded-xl border border-emerald-200 bg-[#DCFCE7] p-3">
                        <dt class="text-xs text-[#166534]">Stok Aman</dt>
                        <dd class="mt-1 text-lg font-bold text-[#166534]">{{ $stockSummary['healthy_stock_count'] }}</dd>
                    </div>
                    <div class="rounded-xl border border-amber-300 bg-[#FEF3C7] p-3">
                        <dt class="text-xs text-[#92400E]">Stok Menipis</dt>
                        <dd class="mt-1 text-lg font-bold text-[#92400E]">{{ $stockSummary['low_stock_count'] }}</dd>
                    </div>
                    <div class="rounded-xl border border-red-300 bg-[#FEE2E2] p-3">
                        <dt class="text-xs text-[#991B1B]">Stok Habis</dt>
                        <dd class="mt-1 text-lg font-bold text-[#991B1B]">{{ $stockSummary['out_of_stock_count'] }}</dd>
                    </div>
                </dl>

                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-1.5 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-600">Valuasi Modal Stok Aktif</span>
                        <span class="font-bold text-slate-900">{{ $formatRupiah($stockSummary['inventory_valuation']) }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-600">Estimasi Nilai Jual Stok Aktif</span>
                        <span class="font-bold text-slate-900">{{ $formatRupiah($stockSummary['retail_valuation']) }}</span>
                    </div>
                </div>
            </div>
        </section>

        {{-- Produk terlaris --}}
        <section id="produk-terlaris" class="report-print-card bg-white border border-slate-200 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Produk Terlaris pada Periode Terpilih</h2>
                    <p class="text-xs text-slate-600">Urutan berdasarkan jumlah unit terjual dari transaksi berstatus lunas</p>
                </div>
                @if ($report['top_products']->total() > 0)
                    <p class="no-print text-xs font-medium text-slate-600">
                        Menampilkan {{ $report['top_products']->firstItem() ?? 0 }}-{{ $report['top_products']->lastItem() ?? 0 }} dari {{ $report['top_products']->total() }} produk
                    </p>
                @endif
            </div>

            @if ($report['top_products']->total() === 0)
                <div class="p-6 text-center">
                    <p class="text-sm font-semibold text-slate-900">Belum ada produk terjual pada filter ini</p>
                    <p class="mt-1 text-xs text-slate-600">Ubah periode, kasir, atau metode pembayaran untuk melihat data produk terjual.</p>
                </div>
            @elseif ($report['top_products']->isEmpty())
                <div class="p-6 text-center">
                    <p class="text-sm font-semibold text-slate-900">Tidak ada data pada halaman ini</p>
                    <p class="mt-1 text-xs text-slate-600">Gunakan navigasi halaman di bawah untuk kembali ke halaman yang tersedia.</p>
                </div>
            @else
                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th class="px-5 py-3">Kode</th>
                                <th class="px-4 py-3">Nama Produk</th>
                                <th class="px-4 py-3 text-right">Qty Terjual</th>
                                <th class="px-4 py-3 text-right">Omzet</th>
                                <th class="px-5 py-3 text-right">Estimasi Laba Kotor</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($report['top_products'] as $row)
                                <tr class="hover:bg-slate-50">
                                    <td class="px-5 py-3 text-xs font-medium text-slate-700">{{ $row['product_code'] }}</td>
                                    <td class="px-4 py-3 font-semibold text-slate-900">{{ $row['product_name'] }}</td>
                                    <td class="px-4 py-3 text-right text-slate-900">{{ $row['total_quantity'] }} {{ $row['unit'] }}</td>
                                    <td class="px-4 py-3 text-right font-bold text-slate-900">{{ $formatRupiah($row['total_revenue']) }}</td>
                                    <td class="px-5 py-3 text-right font-semibold text-[#166534]">{{ $formatRupiah($row['gross_profit_estimate']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="md:hidden divide-y divide-slate-200">
                    @foreach ($report['top_products'] as $row)
                        <div class="p-4 space-y-1.5">
                            <div class="flex items-start justify-between gap-2">
                                <p class="font-semibold text-slate-900">{{ $row['product_name'] }}</p>
                                <span class="text-xs font-bold text-slate-900 shrink-0">{{ $row['total_quantity'] }} {{ $row['unit'] }}</span>
                            </div>
                            <div class="flex items-center justify-between text-xs text-slate-600">
                                <span>Omzet: <strong class="text-slate-900">{{ $formatRupiah($row['total_revenue']) }}</strong></span>
                                <span>Laba: <strong class="text-[#166534]">{{ $formatRupiah($row['gross_profit_estimate']) }}</strong></span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($report['top_products']->hasPages())
                <div class="no-print px-5 py-4 border-t border-slate-200">
                    {{ $report['top_products']->links() }}
                </div>
            @endif
        </section>

        {{-- Produk stok menipis --}}
        @if ($stockSummary['low_stock_items']->isNotEmpty())
            <section class="report-print-card bg-white border border-slate-200 rounded-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200">
                    <h2 class="text-base font-bold text-slate-900">Daftar Produk Stok Menipis &amp; Habis</h2>
                    <p class="text-xs text-slate-600">Produk aktif dengan stok pada atau di bawah stok minimum</p>
                </div>
                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th class="px-5 py-3">Kode</th>
                                <th class="px-4 py-3">Produk</th>
                                <th class="px-4 py-3">Kategori</th>
                                <th class="px-4 py-3 text-right">Stok</th>
                                <th class="px-5 py-3 text-right">Min. Stok</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($stockSummary['low_stock_items'] as $item)
                                <tr>
                                    <td class="px-5 py-3 text-xs text-slate-700">{{ $item->code }}</td>
                                    <td class="px-4 py-3 font-semibold text-slate-900">{{ $item->name }}</td>
                                    <td class="px-4 py-3 text-slate-700">{{ $item->category?->name ?? 'Tanpa Kategori' }}</td>
                                    <td class="px-4 py-3 text-right font-bold {{ $item->stock === 0 ? 'text-[#991B1B]' : 'text-[#92400E]' }}">
                                        {{ $item->stock }} {{ $item->unit }}
                                    </td>
                                    <td class="px-5 py-3 text-right text-slate-700">{{ $item->min_stock }} {{ $item->unit }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="md:hidden divide-y divide-slate-200">
                    @foreach ($stockSummary['low_stock_items'] as $item)
                        <div class="p-4 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-900 truncate">{{ $item->name }}</p>
                                <p class="text-xs text-slate-600">{{ $item->code }} | {{ $item->category?->name ?? 'Tanpa Kategori' }}</p>
                            </div>
                            <span class="text-xs font-bold shrink-0 {{ $item->stock === 0 ? 'text-[#991B1B]' : 'text-[#92400E]' }}">
                                {{ $item->stock }} / min {{ $item->min_stock }} {{ $item->unit }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Daftar transaksi selesai --}}
        <section id="rincian-transaksi" class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Rincian Transaksi Lunas</h2>
                    <p class="text-xs text-slate-600">Diurutkan berdasarkan waktu pelunasan terbaru</p>
                </div>
                @if ($report['transactions']->total() > 0)
                    <p class="no-print text-xs font-medium text-slate-600">
                        Menampilkan {{ $report['transactions']->firstItem() ?? 0 }}-{{ $report['transactions']->lastItem() ?? 0 }} dari {{ $report['transactions']->total() }} transaksi
                    </p>
                @endif
            </div>

            @if ($report['transactions']->total() === 0)
                <div class="p-8 text-center">
                    <p class="text-sm font-semibold text-slate-900">Tidak ada transaksi lunas pada filter ini</p>
                    <p class="mt-1 text-xs text-slate-600">
                        Transaksi berstatus pending atau dibatalkan dirangkum pada kartu ringkasan di atas dan tidak masuk ke daftar omzet lunas.
                    </p>
                </div>
            @elseif ($report['transactions']->isEmpty())
                <div class="p-8 text-center">
                    <p class="text-sm font-semibold text-slate-900">Tidak ada transaksi pada halaman ini</p>
                    <p class="mt-1 text-xs text-slate-600">
                        Gunakan navigasi halaman di bawah untuk kembali ke halaman yang tersedia.
                    </p>
                </div>
            @else
                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th class="px-5 py-3">No. Invoice</th>
                                <th class="px-4 py-3">Waktu Lunas</th>
                                <th class="px-4 py-3">Kasir</th>
                                <th class="px-4 py-3">Metode</th>
                                <th class="px-4 py-3 text-right">Item</th>
                                <th class="px-4 py-3 text-right">Total</th>
                                <th class="no-print px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($report['transactions'] as $sale)
                                @php
                                    $methodLabel = match ($sale->payment?->method) {
                                        'cash' => 'Tunai',
                                        'qris' => 'QRIS',
                                        default => '-',
                                    };
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="px-5 py-3 font-bold text-slate-900">{{ $sale->invoice_number }}</td>
                                    <td class="px-4 py-3 text-slate-700">
                                        <p>{{ $sale->payment?->paid_at?->format('d M Y, H:i') }}</p>
                                        <p class="text-xs text-slate-600">Buat: {{ $sale->transaction_date?->format('d M Y, H:i') }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-slate-800">{{ $sale->user?->name ?? 'Pengguna' }}</td>
                                    <td class="px-4 py-3 text-slate-800">
                                        {{ $methodLabel }}
                                        @if ($sale->payment?->reference_number)
                                            <span class="block text-xs text-slate-600">Ref: {{ $sale->payment->reference_number }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right text-slate-700">{{ $sale->items->sum('quantity') }}</td>
                                    <td class="px-4 py-3 text-right font-bold text-slate-900">{{ $formatRupiah($sale->total_amount) }}</td>
                                    <td class="no-print px-5 py-3 text-right">
                                        <a
                                            href="{{ route('transactions.show', $sale) }}"
                                            class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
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
                    @foreach ($report['transactions'] as $sale)
                        @php
                            $methodLabel = match ($sale->payment?->method) {
                                'cash' => 'Tunai',
                                'qris' => 'QRIS',
                                default => '-',
                            };
                        @endphp
                        <div class="p-4 space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-900 truncate">{{ $sale->invoice_number }}</p>
                                    <p class="text-xs text-slate-600">
                                        Lunas: {{ $sale->payment?->paid_at?->format('d M Y, H:i') }} | {{ $sale->user?->name ?? 'Pengguna' }}
                                    </p>
                                </div>
                                <span class="text-sm font-bold text-slate-900 shrink-0">{{ $formatRupiah($sale->total_amount) }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2 text-xs text-slate-600">
                                <span>{{ $methodLabel }} ({{ $sale->items->sum('quantity') }} item)</span>
                                <a
                                    href="{{ route('transactions.show', $sale) }}"
                                    class="no-print inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-slate-900 font-semibold"
                                >
                                    Detail
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($report['transactions']->hasPages())
                <div class="no-print px-5 py-4 border-t border-slate-200">
                    {{ $report['transactions']->links() }}
                </div>
            @endif
        </section>
    </div>
</x-layouts.app>

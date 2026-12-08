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
    $storeSetting = $report['store_setting'];
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan {{ $storeSetting->store_name }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: #0f172a;
            line-height: 1.45;
            margin: 0;
            padding: 16px;
        }
        .header {
            border-bottom: 2px solid #0072ce;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .header h1 {
            margin: 0 0 4px 0;
            font-size: 17px;
            color: #0f172a;
        }
        .meta {
            font-size: 10px;
            color: #475569;
            margin: 0;
        }
        h2 {
            font-size: 13px;
            margin: 16px 0 6px 0;
            color: #0f172a;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 4px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        th, td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            text-align: left;
            vertical-align: top;
        }
        tr {
            page-break-inside: avoid;
        }
        th {
            background-color: #f1f5f9;
            font-weight: bold;
            font-size: 10px;
            color: #334155;
        }
        .right {
            text-align: right;
        }
        .summary-grid td.label {
            width: 55%;
            background-color: #f8fafc;
        }
        .summary-grid td.val {
            width: 45%;
            text-align: right;
            font-weight: bold;
        }
        .note {
            font-size: 10px;
            color: #475569;
            margin: 4px 0 10px 0;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $storeSetting->store_name }} - Laporan Penjualan dan Persediaan</h1>
        <p class="meta">
            @if ($storeSetting->address)
                {{ $storeSetting->address }} |
            @endif
            Periode: {{ $filters['period_label'] }} |
            Kasir: {{ $filters['cashier_name'] }} |
            Metode: {{ $filters['method_label'] }}
        </p>
        <p class="meta">Dicetak pada: {{ $generatedAt->format('d M Y, H:i:s') }}</p>
    </div>

    <h2>Ringkasan Penjualan Lunas</h2>
    <p class="note">Seluruh metrik penjualan di bawah ini menghitung transaksi berstatus selesai dan lunas berdasarkan waktu pelunasan (payments.paid_at).</p>
    <table class="summary-grid">
        <tr>
            <td class="label">Total Omzet Lunas</td>
            <td class="val">{{ $formatRupiah($report['total_revenue']) }}</td>
        </tr>
        <tr>
            <td class="label">Jumlah Transaksi Lunas</td>
            <td class="val">{{ $report['completed_count'] }} transaksi</td>
        </tr>
        <tr>
            <td class="label">Rata-rata Nilai Transaksi</td>
            <td class="val">{{ $formatRupiah($report['average_transaction']) }}</td>
        </tr>
        <tr>
            <td class="label">Omzet Pembayaran Tunai ({{ $report['cash_count'] }} trx)</td>
            <td class="val">{{ $formatRupiah($report['cash_revenue']) }}</td>
        </tr>
        <tr>
            <td class="label">Omzet Pembayaran QRIS ({{ $report['qris_count'] }} trx)</td>
            <td class="val">{{ $formatRupiah($report['qris_revenue']) }}</td>
        </tr>
        <tr>
            <td class="label">Estimasi Laba Kotor</td>
            <td class="val">{{ $formatRupiah($report['gross_profit_estimate']) }}</td>
        </tr>
        <tr>
            <td class="label">Transaksi Pending (Terpisah dari Omzet)</td>
            <td class="val">{{ $pendingSummary['count'] }} trx ({{ $formatRupiah($pendingSummary['total_amount']) }})</td>
        </tr>
        <tr>
            <td class="label">Transaksi Dibatalkan (Terpisah dari Omzet)</td>
            <td class="val">{{ $cancelledSummary['count'] }} trx ({{ $formatRupiah($cancelledSummary['total_amount']) }})</td>
        </tr>
    </table>

    <h2>Ringkasan Persediaan Saat Ini</h2>
    <table class="summary-grid">
        <tr>
            <td class="label">Produk Aktif</td>
            <td class="val">{{ $stockSummary['active_count'] }} produk</td>
        </tr>
        <tr>
            <td class="label">Stok Aman</td>
            <td class="val">{{ $stockSummary['healthy_stock_count'] }} produk</td>
        </tr>
        <tr>
            <td class="label">Stok Menipis</td>
            <td class="val">{{ $stockSummary['low_stock_count'] }} produk</td>
        </tr>
        <tr>
            <td class="label">Stok Habis</td>
            <td class="val">{{ $stockSummary['out_of_stock_count'] }} produk</td>
        </tr>
        <tr>
            <td class="label">Valuasi Modal Stok Aktif</td>
            <td class="val">{{ $formatRupiah($stockSummary['inventory_valuation']) }}</td>
        </tr>
    </table>

    <h2>Produk Terlaris</h2>
    @if (count($report['top_products']) === 0)
        <p class="note">Tidak ada data produk terjual pada periode yang dipilih.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Produk</th>
                    <th class="right">Qty Terjual</th>
                    <th class="right">Omzet</th>
                    <th class="right">Estimasi Laba</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['top_products'] as $row)
                    <tr>
                        <td>{{ $row['product_code'] }}</td>
                        <td>{{ $row['product_name'] }}</td>
                        <td class="right">{{ $row['total_quantity'] }} {{ $row['unit'] }}</td>
                        <td class="right">{{ $formatRupiah($row['total_revenue']) }}</td>
                        <td class="right">{{ $formatRupiah($row['gross_profit_estimate']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Daftar Transaksi Lunas</h2>
    @if ($report['transactions']->isEmpty())
        <p class="note">Tidak ada transaksi lunas pada periode yang dipilih.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>No. Invoice</th>
                    <th>Waktu Lunas</th>
                    <th>Kasir</th>
                    <th>Metode</th>
                    <th class="right">Item</th>
                    <th class="right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['transactions'] as $sale)
                    <tr>
                        <td>{{ $sale->invoice_number }}</td>
                        <td>{{ $sale->payment?->paid_at?->format('d/m/Y H:i') }}</td>
                        <td>{{ $sale->user?->name ?? 'Pengguna' }}</td>
                        <td>{{ $sale->payment?->method === 'qris' ? 'QRIS' : 'Tunai' }}</td>
                        <td class="right">{{ $sale->items->sum('quantity') }}</td>
                        <td class="right">{{ $formatRupiah($sale->total_amount) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>

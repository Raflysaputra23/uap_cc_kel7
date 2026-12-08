<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use RuntimeException;
use Shuchkin\SimpleXLSXGen;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportExportService
{
    private const BANNER_STYLE = 'bgcolor="#005BA6" color="#FFFFFF" border="thin#00427A" font-size="13" height="30"';

    private const SUBTITLE_STYLE = 'bgcolor="#EFF6FF" color="#1E3A5F" border="thin#BFDBFE" font-size="9" height="20"';

    private const HEADER_STYLE = 'bgcolor="#0072CE" color="#FFFFFF" border="thin#005BA6" font-size="10" height="24"';

    private const SUMMARY_LABEL_STYLE = 'bgcolor="#F1F5F9" color="#334155" border="thin#CBD5E1" height="20"';

    private const DATA_EVEN_STYLE = 'bgcolor="#FFFFFF" color="#0F172A" border="thin#CBD5E1" height="20"';

    private const DATA_ODD_STYLE = 'bgcolor="#F8FAFC" color="#0F172A" border="thin#CBD5E1" height="20"';

    private const HIGHLIGHT_STYLE = 'bgcolor="#EFF6FF" color="#005BA6" border="thin#CBD5E1" height="20"';

    private const TOTAL_STYLE = 'bgcolor="#EFF6FF" color="#0F172A" border="medium#0072CE thin#CBD5E1 medium#0072CE thin#CBD5E1" height="24"';

    private const EMPTY_STATE_STYLE = 'bgcolor="#F8FAFC" color="#64748B" border="thin#CBD5E1" height="24"';

    private const STOCK_HEALTHY_EMPTY_STYLE = 'bgcolor="#ECFDF5" color="#065F46" border="thin#A7F3D0" height="24"';

    private const STOCK_OUT_STYLE = 'bgcolor="#FEE2E2" color="#991B1B" border="thin#CBD5E1" height="20"';

    private const STOCK_LOW_STYLE = 'bgcolor="#FEF3C7" color="#92400E" border="thin#CBD5E1" height="20"';

    private const INT_FORMAT = '#,##0';

    private const RUPIAH_INT_FORMAT = '&quot;Rp &quot;#,##0;-&quot;Rp &quot;#,##0;&quot;Rp &quot;0';

    private const RUPIAH_DEC_FORMAT = '&quot;Rp &quot;#,##0.00;-&quot;Rp &quot;#,##0.00;&quot;Rp &quot;0';

    /**
     * @param  array<string, mixed>
     */
    public function downloadPdf(array $reportData): Response
    {
        $filename = $this->buildFilename($reportData, 'pdf');

        $pdf = Pdf::loadView('reports.pdf', [
            'report' => $reportData,
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait');

        return $pdf->download($filename);
    }

    /**
     * @param  array<string, mixed>  $reportData
     */
    public function downloadExcel(array $reportData): BinaryFileResponse
    {
        $filename = $this->buildFilename($reportData, 'xlsx');

        $storeName = (string) ($reportData['store_setting']->store_name ?? 'SK4MART');
        $storeTitle = mb_strtoupper(trim($storeName) !== '' ? trim($storeName) : 'SK4MART', 'UTF-8');
        $filters = $reportData['filters'];
        $stockSummary = $reportData['stock_summary'];
        $pendingSummary = $reportData['pending_summary'];
        $cancelledSummary = $reportData['cancelled_summary'];

        $filterSubtitle = sprintf(
            'Periode: %s | Kasir: %s | Metode: %s',
            (string) $filters['period_label'],
            (string) $filters['cashier_name'],
            (string) $filters['method_label']
        );

        // Sheet 1: Ringkasan
        $summaryRows = [
            $this->buildMergedRow('LAPORAN PENJUALAN DAN PERSEDIAAN - '.$storeTitle, 2, self::BANNER_STYLE, '<center><middle>', true),
            $this->buildMergedRow($filterSubtitle, 2, self::SUBTITLE_STYLE, '<center><middle>'),
            ['', ''],
            [
                $this->styledTextCell('Informasi Laporan', self::HEADER_STYLE, '<left><middle>', true),
                $this->styledTextCell('Keterangan', self::HEADER_STYLE, '<center><middle>', true),
            ],
            [
                $this->styledTextCell('Toko', self::SUMMARY_LABEL_STYLE, '<left><middle>', true),
                $this->styledTextCell($storeName, self::DATA_EVEN_STYLE),
            ],
            [
                $this->styledTextCell('Periode', self::SUMMARY_LABEL_STYLE, '<left><middle>', true),
                $this->styledTextCell((string) $filters['period_label'], self::DATA_EVEN_STYLE),
            ],
            [
                $this->styledTextCell('Filter Kasir', self::SUMMARY_LABEL_STYLE, '<left><middle>', true),
                $this->styledTextCell((string) $filters['cashier_name'], self::DATA_EVEN_STYLE),
            ],
            [
                $this->styledTextCell('Filter Metode', self::SUMMARY_LABEL_STYLE, '<left><middle>', true),
                $this->styledTextCell((string) $filters['method_label'], self::DATA_EVEN_STYLE),
            ],
            [
                $this->styledTextCell('Dicetak Pada', self::SUMMARY_LABEL_STYLE, '<left><middle>', true),
                $this->styledTextCell(now()->format('d/m/Y H:i:s'), self::DATA_EVEN_STYLE),
            ],
            ['', ''],
            [
                $this->styledTextCell('Metrik Penjualan Lunas (payments.paid_at)', self::HEADER_STYLE, '<left><middle>', true),
                $this->styledTextCell('Nilai', self::HEADER_STYLE, '<center><middle>', true),
            ],
            [
                $this->styledTextCell('Total Omzet Lunas', self::HIGHLIGHT_STYLE, '<left><middle>', true),
                $this->styledCurrencyCell((float) $reportData['total_revenue'], self::HIGHLIGHT_STYLE, true),
            ],
            [
                $this->styledTextCell('Jumlah Transaksi Lunas', self::DATA_ODD_STYLE),
                $this->styledIntCell((int) $reportData['completed_count'], self::DATA_ODD_STYLE, '<right><middle>'),
            ],
            [
                $this->styledTextCell('Rata-rata Nilai Transaksi', self::DATA_EVEN_STYLE),
                $this->styledCurrencyCell((float) $reportData['average_transaction'], self::DATA_EVEN_STYLE),
            ],
            [
                $this->styledTextCell('Omzet Tunai Lunas', self::DATA_ODD_STYLE),
                $this->styledCurrencyCell((float) $reportData['cash_revenue'], self::DATA_ODD_STYLE),
            ],
            [
                $this->styledTextCell('Jumlah Transaksi Tunai', self::DATA_EVEN_STYLE),
                $this->styledIntCell((int) $reportData['cash_count'], self::DATA_EVEN_STYLE, '<right><middle>'),
            ],
            [
                $this->styledTextCell('Omzet QRIS Lunas', self::DATA_ODD_STYLE),
                $this->styledCurrencyCell((float) $reportData['qris_revenue'], self::DATA_ODD_STYLE),
            ],
            [
                $this->styledTextCell('Jumlah Transaksi QRIS', self::DATA_EVEN_STYLE),
                $this->styledIntCell((int) $reportData['qris_count'], self::DATA_EVEN_STYLE, '<right><middle>'),
            ],
            [
                $this->styledTextCell('Estimasi Laba Kotor', self::HIGHLIGHT_STYLE, '<left><middle>', true),
                $this->styledCurrencyCell((float) $reportData['gross_profit_estimate'], self::HIGHLIGHT_STYLE, true),
            ],
            ['', ''],
            [
                $this->styledTextCell('Transaksi Non-Lunas (Terpisah dari Omzet)', self::HEADER_STYLE, '<left><middle>', true),
                $this->styledTextCell('Nilai', self::HEADER_STYLE, '<center><middle>', true),
            ],
            [
                $this->styledTextCell('Transaksi Pending (Jumlah)', self::DATA_EVEN_STYLE),
                $this->styledIntCell((int) $pendingSummary['count'], self::DATA_EVEN_STYLE, '<right><middle>'),
            ],
            [
                $this->styledTextCell('Transaksi Pending (Total Nilai)', self::DATA_ODD_STYLE),
                $this->styledCurrencyCell((float) $pendingSummary['total_amount'], self::DATA_ODD_STYLE),
            ],
            [
                $this->styledTextCell('Transaksi Dibatalkan (Jumlah)', self::DATA_EVEN_STYLE),
                $this->styledIntCell((int) $cancelledSummary['count'], self::DATA_EVEN_STYLE, '<right><middle>'),
            ],
            [
                $this->styledTextCell('Transaksi Dibatalkan (Total Nilai)', self::DATA_ODD_STYLE),
                $this->styledCurrencyCell((float) $cancelledSummary['total_amount'], self::DATA_ODD_STYLE),
            ],
            ['', ''],
            [
                $this->styledTextCell('Ringkasan Persediaan Saat Ini', self::HEADER_STYLE, '<left><middle>', true),
                $this->styledTextCell('Nilai', self::HEADER_STYLE, '<center><middle>', true),
            ],
            [
                $this->styledTextCell('Produk Aktif', self::DATA_EVEN_STYLE),
                $this->styledIntCell((int) $stockSummary['active_count'], self::DATA_EVEN_STYLE, '<right><middle>'),
            ],
            [
                $this->styledTextCell('Produk Stok Aman', self::DATA_ODD_STYLE),
                $this->styledIntCell((int) $stockSummary['healthy_stock_count'], self::DATA_ODD_STYLE, '<right><middle>'),
            ],
            [
                $this->styledTextCell('Produk Stok Menipis', self::DATA_EVEN_STYLE),
                $this->styledIntCell((int) $stockSummary['low_stock_count'], self::DATA_EVEN_STYLE, '<right><middle>'),
            ],
            [
                $this->styledTextCell('Produk Stok Habis', self::DATA_ODD_STYLE),
                $this->styledIntCell((int) $stockSummary['out_of_stock_count'], self::DATA_ODD_STYLE, '<right><middle>'),
            ],
            [
                $this->styledTextCell('Valuasi Stok Modal', self::DATA_EVEN_STYLE),
                $this->styledCurrencyCell((float) $stockSummary['inventory_valuation'], self::DATA_EVEN_STYLE),
            ],
            [
                $this->styledTextCell('Valuasi Stok Harga Jual', self::HIGHLIGHT_STYLE, '<left><middle>', true),
                $this->styledCurrencyCell((float) $stockSummary['retail_valuation'], self::HIGHLIGHT_STYLE, true),
            ],
        ];

        $xlsx = SimpleXLSXGen::fromArray($summaryRows, 'Ringkasan')
            ->setDefaultFont('Calibri')
            ->setDefaultFontSize(10)
            ->setTitle('Laporan Penjualan dan Persediaan '.$storeName)
            ->setSubject('Laporan '.$filters['period_label'])
            ->setAuthor($storeName)
            ->setCompany($storeName)
            ->setLanguage('id-ID')
            ->setColWidth('A', 52)
            ->setColWidth('B', 40)
            ->mergeCells('A1:B1')
            ->mergeCells('A2:B2');

        // Sheet 2: Transaksi Lunas
        $transactionRows = [
            $this->buildMergedRow('DAFTAR TRANSAKSI LUNAS - '.$storeTitle, 9, self::BANNER_STYLE, '<center><middle>', true),
            $this->buildMergedRow($filterSubtitle, 9, self::SUBTITLE_STYLE, '<center><middle>'),
            array_fill(0, 9, ''),
            $this->buildHeaderRow([
                'No.',
                'No. Invoice',
                'Waktu Lunas',
                'Waktu Buat',
                'Kasir',
                'Metode',
                'No. Referensi',
                'Total Item',
                'Total (Rp)',
            ]),
        ];

        $txCount = 0;
        $txTotalItems = 0;
        $txTotalAmount = 0.0;

        foreach ($reportData['transactions'] as $sale) {
            $txCount++;
            $rowStyle = ($txCount % 2 === 1) ? self::DATA_EVEN_STYLE : self::DATA_ODD_STYLE;
            $itemQty = (int) $sale->items->sum('quantity');
            $saleTotal = round((float) $sale->total_amount, 2);
            $txTotalItems += $itemQty;
            $txTotalAmount += $saleTotal;

            $methodLabel = match ($sale->payment?->method) {
                'cash' => 'Tunai',
                'qris' => 'QRIS',
                default => '-',
            };

            $transactionRows[] = [
                $this->styledIntCell($txCount, $rowStyle, '<center><middle>'),
                $this->styledTextCell((string) $sale->invoice_number, $rowStyle),
                $this->styledTextCell($sale->payment?->paid_at?->format('d/m/Y H:i:s') ?? '-', $rowStyle, '<center><middle>'),
                $this->styledTextCell($sale->transaction_date?->format('d/m/Y H:i:s') ?? '-', $rowStyle, '<center><middle>'),
                $this->styledTextCell((string) ($sale->user?->name ?? 'Pengguna'), $rowStyle),
                $this->styledTextCell($methodLabel, $rowStyle, '<center><middle>'),
                $this->styledTextCell((string) ($sale->payment?->reference_number ?? '-'), $rowStyle),
                $this->styledIntCell($itemQty, $rowStyle, '<right><middle>'),
                $this->styledCurrencyCell($saleTotal, $rowStyle),
            ];
        }

        if ($txCount === 0) {
            $transactionRows[] = $this->buildMergedRow(
                'Tidak ada transaksi lunas pada periode ini.',
                9,
                self::EMPTY_STATE_STYLE,
                '<center><middle>',
                false,
                true
            );
        } else {
            $txTotalRow = 5 + $txCount;
            $transactionRows[] = [
                $this->styledTextCell("TOTAL ({$txCount} Transaksi)", self::TOTAL_STYLE, '<right><middle>', true),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledIntCell($txTotalItems, self::TOTAL_STYLE, '<right><middle>', true),
                $this->styledCurrencyCell(round($txTotalAmount, 2), self::TOTAL_STYLE, true),
            ];
        }

        $xlsx->addSheet($transactionRows, 'Transaksi Lunas')
            ->setColWidth('A', 6)
            ->setColWidth('B', 24)
            ->setColWidth('C', 20)
            ->setColWidth('D', 20)
            ->setColWidth('E', 22)
            ->setColWidth('F', 12)
            ->setColWidth('G', 22)
            ->setColWidth('H', 13)
            ->setColWidth('I', 20)
            ->mergeCells('A1:I1')
            ->mergeCells('A2:I2')
            ->freezePanes('A5');

        if ($txCount === 0) {
            $xlsx->mergeCells('A5:I5');
        } else {
            $lastTxDataRow = 4 + $txCount;
            $xlsx->mergeCells("A{$txTotalRow}:G{$txTotalRow}")
                ->autoFilter("A4:I{$lastTxDataRow}");
        }

        // Sheet 3: Produk Terlaris
        $topProductRows = [
            $this->buildMergedRow('PRODUK TERLARIS - '.$storeTitle, 7, self::BANNER_STYLE, '<center><middle>', true),
            $this->buildMergedRow($filterSubtitle, 7, self::SUBTITLE_STYLE, '<center><middle>'),
            array_fill(0, 7, ''),
            $this->buildHeaderRow([
                'No.',
                'Kode',
                'Nama Produk',
                'Satuan',
                'Qty Terjual',
                'Omzet (Rp)',
                'Estimasi Laba Kotor (Rp)',
            ]),
        ];

        $prodCount = 0;
        $prodTotalQty = 0;
        $prodTotalRevenue = 0.0;
        $prodTotalProfit = 0.0;

        foreach ($reportData['top_products'] as $productRow) {
            $prodCount++;
            $rowStyle = ($prodCount % 2 === 1) ? self::DATA_EVEN_STYLE : self::DATA_ODD_STYLE;
            $qty = (int) $productRow['total_quantity'];
            $revenue = (float) $productRow['total_revenue'];
            $profit = (float) $productRow['gross_profit_estimate'];

            $prodTotalQty += $qty;
            $prodTotalRevenue += $revenue;
            $prodTotalProfit += $profit;

            $topProductRows[] = [
                $this->styledIntCell($prodCount, $rowStyle, '<center><middle>'),
                $this->styledTextCell((string) $productRow['product_code'], $rowStyle, '<center><middle>'),
                $this->styledTextCell((string) $productRow['product_name'], $rowStyle),
                $this->styledTextCell((string) $productRow['unit'], $rowStyle, '<center><middle>'),
                $this->styledIntCell($qty, $rowStyle, '<right><middle>'),
                $this->styledCurrencyCell($revenue, $rowStyle),
                $this->styledCurrencyCell($profit, $rowStyle),
            ];
        }

        if ($prodCount === 0) {
            $topProductRows[] = $this->buildMergedRow(
                'Tidak ada data produk terjual pada periode ini.',
                7,
                self::EMPTY_STATE_STYLE,
                '<center><middle>',
                false,
                true
            );
        } else {
            $prodTotalRow = 5 + $prodCount;
            $topProductRows[] = [
                $this->styledTextCell('TOTAL', self::TOTAL_STYLE, '<right><middle>', true),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledIntCell($prodTotalQty, self::TOTAL_STYLE, '<right><middle>', true),
                $this->styledCurrencyCell(round($prodTotalRevenue, 2), self::TOTAL_STYLE, true),
                $this->styledCurrencyCell(round($prodTotalProfit, 2), self::TOTAL_STYLE, true),
            ];
        }

        $xlsx->addSheet($topProductRows, 'Produk Terlaris')
            ->setColWidth('A', 6)
            ->setColWidth('B', 16)
            ->setColWidth('C', 34)
            ->setColWidth('D', 12)
            ->setColWidth('E', 14)
            ->setColWidth('F', 20)
            ->setColWidth('G', 24)
            ->mergeCells('A1:G1')
            ->mergeCells('A2:G2')
            ->freezePanes('A5');

        if ($prodCount === 0) {
            $xlsx->mergeCells('A5:G5');
        } else {
            $lastProdDataRow = 4 + $prodCount;
            $xlsx->mergeCells("A{$prodTotalRow}:D{$prodTotalRow}")
                ->autoFilter("A4:G{$lastProdDataRow}");
        }

        // Sheet 4: Stok Menipis
        $lowStockItems = $stockSummary['low_stock_items'];
        $lowStockSubtitle = sprintf(
            'Per Tanggal: %s | Total Produk Perlu Restok: %d',
            now()->format('d/m/Y H:i:s'),
            count($lowStockItems)
        );

        $lowStockRows = [
            $this->buildMergedRow('DAFTAR PRODUK STOK MENIPIS DAN HABIS - '.$storeTitle, 8, self::BANNER_STYLE, '<center><middle>', true),
            $this->buildMergedRow($lowStockSubtitle, 8, self::SUBTITLE_STYLE, '<center><middle>'),
            array_fill(0, 8, ''),
            $this->buildHeaderRow([
                'No.',
                'Kode',
                'Nama Produk',
                'Kategori',
                'Stok Saat Ini',
                'Stok Minimum',
                'Satuan',
                'Status',
            ]),
        ];

        $lowCount = 0;

        foreach ($lowStockItems as $item) {
            $lowCount++;
            $rowStyle = ($lowCount % 2 === 1) ? self::DATA_EVEN_STYLE : self::DATA_ODD_STYLE;
            $isOutOfStock = (int) $item->stock === 0;
            $statusLabel = $isOutOfStock ? 'Stok Habis' : 'Stok Menipis';
            $statusStyle = $isOutOfStock ? self::STOCK_OUT_STYLE : self::STOCK_LOW_STYLE;

            $lowStockRows[] = [
                $this->styledIntCell($lowCount, $rowStyle, '<center><middle>'),
                $this->styledTextCell((string) $item->code, $rowStyle, '<center><middle>'),
                $this->styledTextCell((string) $item->name, $rowStyle),
                $this->styledTextCell((string) ($item->category?->name ?? 'Tanpa Kategori'), $rowStyle),
                $this->styledIntCell((int) $item->stock, $rowStyle, '<right><middle>'),
                $this->styledIntCell((int) $item->min_stock, $rowStyle, '<right><middle>'),
                $this->styledTextCell((string) $item->unit, $rowStyle, '<center><middle>'),
                $this->styledTextCell($statusLabel, $statusStyle, '<center><middle>', true),
            ];
        }

        if ($lowCount === 0) {
            $lowStockRows[] = $this->buildMergedRow(
                'Semua produk aktif berada pada level stok aman.',
                8,
                self::STOCK_HEALTHY_EMPTY_STYLE,
                '<center><middle>',
                false,
                true
            );
        } else {
            $lowTotalRow = 5 + $lowCount;
            $lowStockRows[] = [
                $this->styledTextCell('Total Produk Perlu Restok', self::TOTAL_STYLE, '<right><middle>', true),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledEmptyFillerCell(self::TOTAL_STYLE),
                $this->styledTextCell("{$lowCount} Produk", self::TOTAL_STYLE, '<center><middle>', true),
            ];
        }

        $xlsx->addSheet($lowStockRows, 'Stok Menipis')
            ->setColWidth('A', 6)
            ->setColWidth('B', 16)
            ->setColWidth('C', 34)
            ->setColWidth('D', 22)
            ->setColWidth('E', 15)
            ->setColWidth('F', 15)
            ->setColWidth('G', 12)
            ->setColWidth('H', 16)
            ->mergeCells('A1:H1')
            ->mergeCells('A2:H2')
            ->freezePanes('A5');

        if ($lowCount === 0) {
            $xlsx->mergeCells('A5:H5');
        } else {
            $lastLowDataRow = 4 + $lowCount;
            $xlsx->mergeCells("A{$lowTotalRow}:G{$lowTotalRow}")
                ->autoFilter("A4:H{$lastLowDataRow}");
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'kamart_rep_');
        if ($tmpPath === false) {
            throw new RuntimeException('Gagal membuat berkas sementara untuk ekspor Excel.');
        }

        if (! $xlsx->saveAs($tmpPath)) {
            @unlink($tmpPath);
            throw new RuntimeException('Gagal menulis berkas laporan Excel (.xlsx).');
        }

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * @param  array<string, mixed>
     */
    private function buildFilename(array $reportData, string $extension): string
    {
        $start = (string) ($reportData['filters']['start_date'] ?? now()->format('Y-m-d'));
        $end = (string) ($reportData['filters']['end_date'] ?? now()->format('Y-m-d'));

        return "laporan-sk4mart-{$start}-sd-{$end}.{$extension}";
    }

    private function safeCellText(string $value): string
    {
        $sanitized = $this->sanitizeCellText($value);
        if ($sanitized === '') {
            return '';
        }

        return SimpleXLSXGen::raw($sanitized);
    }

    private function sanitizeCellText(string $value): string
    {
        // Normalisasi baris baru agar regex tag <raw> tetap cocok di satu baris
        $normalized = preg_replace('/\r\n|\r|\n/', ' ', $value);
        $trimmed = trim($normalized ?? $value);
        if ($trimmed === '') {
            return '';
        }

        if ($trimmed === '-') {
            return '-';
        }

        if (preg_match('/^[=+\-@]/', $trimmed) === 1) {
            return "'".$trimmed;
        }

        return $trimmed;
    }

    private function styledTextCell(
        string $value,
        string $styleAttributes,
        string $alignTags = '<left><middle>',
        bool $bold = false,
        bool $italic = false
    ): string {
        $sanitized = $this->sanitizeCellText($value);
        $openFormat = $alignTags.($bold ? '<b>' : '').($italic ? '<i>' : '');
        $closeFormat = ($italic ? '</i>' : '').($bold ? '</b>' : '');

        if ($sanitized === '') {
            return $openFormat.'<style '.$styleAttributes.'></style>'.$closeFormat;
        }

        $escaped = htmlspecialchars($sanitized, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return $openFormat.'<style '.$styleAttributes.'><raw>'.$escaped.'</raw></style>'.$closeFormat;
    }

    private function styledEmptyFillerCell(string $styleAttributes): string
    {
        return '<style '.$styleAttributes.'></style>';
    }

    /**
     * @return array<int, string>
     */
    private function buildMergedRow(
        string $text,
        int $colCount,
        string $styleAttributes,
        string $alignTags = '<center><middle>',
        bool $bold = false,
        bool $italic = false
    ): array {
        $row = [$this->styledTextCell($text, $styleAttributes, $alignTags, $bold, $italic)];
        for ($i = 1; $i < $colCount; $i++) {
            $row[] = $this->styledEmptyFillerCell($styleAttributes);
        }

        return $row;
    }

    /**
     * @param  array<int, string>  $headers
     * @return array<int, string>
     */
    private function buildHeaderRow(array $headers): array
    {
        return array_map(
            fn (string $header): string => $this->styledTextCell($header, self::HEADER_STYLE, '<center><middle>', true),
            $headers
        );
    }

    private function styledIntCell(
        int $value,
        string $styleAttributes,
        string $alignTags = '<right><middle>',
        bool $bold = false
    ): string {
        $openFormat = $alignTags.($bold ? '<b>' : '');
        $closeFormat = $bold ? '</b>' : '';

        return $openFormat.'<style '.$styleAttributes.' nf="'.self::INT_FORMAT.'">'.$value.'</style>'.$closeFormat;
    }

    private function styledCurrencyCell(
        float $value,
        string $styleAttributes,
        bool $bold = false
    ): string {
        $rounded = round($value, 2);
        if (abs($rounded) < 0.005) {
            $rounded = 0.0;
        }

        $hasDecimals = abs($rounded - round($rounded)) > 0.001;
        $numFmt = $hasDecimals ? self::RUPIAH_DEC_FORMAT : self::RUPIAH_INT_FORMAT;
        $numericValue = number_format($rounded, 2, '.', '');
        $openFormat = '<right><middle>'.($bold ? '<b>' : '');
        $closeFormat = $bold ? '</b>' : '';

        return $openFormat.'<style '.$styleAttributes.' nf="'.$numFmt.'">'.$numericValue.'</style>'.$closeFormat;
    }
}

@php
    $formatRupiah = static function (float|int|string|null $value): string {
        $amount = (float) ($value ?? 0);
        $decimals = abs($amount - round($amount)) > 0.001 ? 2 : 0;

        return 'Rp '.number_format($amount, $decimals, ',', '.');
    };

    $formatSignedRupiah = static function (float|int|string|null $value) use ($formatRupiah): string {
        $amount = (float) ($value ?? 0);

        if ($amount > 0) {
            return '+'.$formatRupiah($amount);
        }

        if ($amount < 0) {
            return '-'.$formatRupiah(abs($amount));
        }

        return 'Rp 0';
    };

    $safeOld = static function (string $key, mixed $default = ''): string {
        $val = old($key, $default);

        return is_scalar($val) ? (string) $val : (string) $default;
    };

    $hasActiveHistoryFilter = $filters['status'] !== '' || $filters['user_id'] !== '';
    $hasActiveTxFilter = ($txFilters['search'] ?? '') !== ''
        || ($txFilters['status'] ?? '') !== ''
        || ($txFilters['method'] ?? '') !== '';
    $pageTitle = $isInspectingSpecificShift && $focusedShift !== null
        ? 'Detail Shift Kasir #'.$focusedShift->id
        : 'Shift Kasir';
    $pendingCount = (int) ($focusedSummary['pending_count'] ?? 0);
    $pendingSales = $focusedSummary['pending_sales'] ?? collect();
    $totalTxCount = (int) ($focusedSummary['total_transactions_count'] ?? 0);
    $completedTxCount = (int) ($focusedSummary['completed_count'] ?? 0);
    $completedTxTotal = (float) ($focusedSummary['completed_total'] ?? 0);
    $cancelledTxCount = (int) ($focusedSummary['cancelled_count'] ?? 0);
    $cancelledTxTotal = (float) ($focusedSummary['cancelled_total'] ?? 0);

    $txStatusBadge = static function (string $status): array {
        return match ($status) {
            'completed' => ['label' => 'Lunas', 'class' => 'border-emerald-200 bg-[#DCFCE7] text-[#166534]'],
            'pending' => ['label' => 'Pending', 'class' => 'border-amber-300 bg-[#FEF3C7] text-[#92400E]'],
            default => ['label' => 'Dibatalkan', 'class' => 'border-red-300 bg-[#FEE2E2] text-[#991B1B]'],
        };
    };

    $isClosedSnapshot = $focusedShift !== null && ! $focusedShift->isOpen() && $focusedShift->expected_cash !== null;
    $displayExpectedCash = $isClosedSnapshot
        ? (float) $focusedShift->expected_cash
        : ($focusedSummary !== null ? (float) $focusedSummary['expected_cash'] : 0.0);
    $postShiftCashRefundDelta = $isClosedSnapshot && $focusedSummary !== null
        ? round((float) $focusedShift->expected_cash - (float) $focusedSummary['expected_cash'], 2)
        : 0.0;
    $expectedCashValue = $focusedSummary !== null ? (float) $focusedSummary['expected_cash'] : 0.0;
@endphp

<x-layouts.app :title="$pageTitle">
    <div
        class="space-y-6"
        x-data="{
            closingCash: @js($safeOld('closing_cash', '')),
            closingNotes: @js($safeOld('notes', '')),
            expectedCash: {{ $expectedCashValue }},
            openSubmitting: false,
            closeSubmitting: false,
            cancelModalSubmitting: false,
            cancelModalOpen: false,
            lastTriggerEl: null,

            parsedClosingCash() {
                if (this.closingCash === '' || this.closingCash === null || this.closingCash === undefined) {
                    return null;
                }
                const parsed = Number(this.closingCash);
                return Number.isFinite(parsed) && parsed >= 0 ? parsed : null;
            },

            cashDifference() {
                const physical = this.parsedClosingCash();
                if (physical === null) {
                    return null;
                }
                return Math.round((physical - this.expectedCash) * 100) / 100;
            },

            formatRupiah(amount) {
                const num = Number(amount) || 0;
                const hasDecimals = Math.abs(num - Math.round(num)) > 0.001;
                return 'Rp ' + num.toLocaleString('id-ID', {
                    minimumFractionDigits: hasDecimals ? 2 : 0,
                    maximumFractionDigits: hasDecimals ? 2 : 0,
                });
            },

            differenceLabel() {
                const diff = this.cashDifference();
                if (diff === null) {
                    return 'Masukkan kas fisik di laci untuk menghitung selisih.';
                }
                if (Math.abs(diff) < 0.005) {
                    return 'Rp 0 (Sesuai)';
                }
                if (diff > 0) {
                    return '+' + this.formatRupiah(diff) + ' (Lebih)';
                }
                return '-' + this.formatRupiah(Math.abs(diff)) + ' (Kurang)';
            },

            differenceTone() {
                const diff = this.cashDifference();
                if (diff === null) {
                    return 'border-slate-200 bg-slate-50 text-slate-700';
                }
                if (Math.abs(diff) < 0.005) {
                    return 'border-emerald-200 bg-[#DCFCE7] text-[#166534]';
                }
                if (diff > 0) {
                    return 'border-blue-200 bg-[#EFF6FF] text-[#005BA6]';
                }
                return 'border-red-300 bg-[#FEE2E2] text-[#991B1B]';
            },

            fillExpectedCash() {
                const rounded = Math.round(this.expectedCash * 100) / 100;
                this.closingCash = Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(2);
            },

            openCancelPendingModal(triggerEl) {
                this.lastTriggerEl = triggerEl || document.activeElement;
                this.cancelModalOpen = true;
                this.$nextTick(() => {
                    if (this.$refs.modalClosingCashInput) {
                        this.$refs.modalClosingCashInput.focus();
                    } else if (this.$refs.modalCancelBtn) {
                        this.$refs.modalCancelBtn.focus();
                    }
                });
            },

            closeCancelPendingModal() {
                const wasOpen = this.cancelModalOpen;
                this.cancelModalOpen = false;
                if (wasOpen && this.lastTriggerEl) {
                    this.$nextTick(() => this.lastTriggerEl.focus());
                }
            }
        }"
        @keydown.escape.window="closeCancelPendingModal()"
    >
        {{-- Header halaman --}}
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="flex flex-col sm:flex-row sm:items-center items-start gap-3">
                    @if ($isInspectingSpecificShift)
                        <a
                            href="{{ route('shifts.index') }}"
                            class="inline-flex items-center justify-center gap-2 min-h-11 px-3 py-2.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-sm font-semibold transition-colors"
                        >
                            <x-lucide-chevron-left class="w-4 h-4 shrink-0 hidden sm:inline-block" />
                            <span class="sm:hidden">Kembali ke Ringkasan Shift</span>
                        </a>
                    @endif
                    <div class="min-w-0">
                        <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                            {{ $isInspectingSpecificShift && $focusedShift ? "Detail Shift Kasir #{$focusedShift->id}" : 'Shift Kasir' }}
                        </h1>
                        <p class="mt-1 text-sm text-slate-600">
                            Kelola pembukaan modal laci kasir, pantau ringkasan tunai dan QRIS, serta pastikan tidak ada transaksi pending sebelum menutup shift.
                        </p>
                    </div>
                </div>

                <div class="shrink-0">
                    @if ($activeShift)
                        <a
                            href="{{ route('pos.index') }}"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold transition-colors"
                        >
                            Buka Layar POS
                        </a>
                    @endif
                </div>
            </div>
        </section>

        {{-- Area utama shift --}}
        @if ($focusedShift !== null && $focusedSummary !== null)
            <section class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
                <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <h2 class="text-lg font-bold text-slate-900">
                                Shift #{{ $focusedShift->id }} ({{ $focusedShift->user?->name ?? 'Kasir' }})
                            </h2>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border text-xs font-semibold {{ $focusedShift->isOpen() ? 'bg-[#DCFCE7] border-emerald-200 text-[#166534]' : 'bg-slate-100 border-slate-300 text-slate-800' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $focusedShift->isOpen() ? 'bg-[#16A34A]' : 'bg-slate-600' }}" aria-hidden="true"></span>
                                {{ $focusedShift->isOpen() ? 'Shift Aktif' : 'Ditutup' }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-slate-600">
                            Dibuka: {{ $focusedShift->opened_at?->format('d M Y, H:i') }}
                            @if ($focusedShift->closed_at)
                                | Ditutup: {{ $focusedShift->closed_at->format('d M Y, H:i') }}
                            @endif
                        </p>
                        @if ($focusedShift->notes)
                            <p class="mt-2 text-xs text-slate-700 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 whitespace-pre-line">
                                {{ $focusedShift->notes }}
                            </p>
                        @endif
                    </div>

                    @if ($focusedShift->isOpen())
                        <div class="shrink-0">
                            <span class="inline-flex items-center gap-2 min-h-11 px-3.5 py-2 rounded-lg border text-xs font-semibold {{ $pendingCount > 0 ? 'bg-[#FEF3C7] border-amber-300 text-[#92400E]' : 'bg-[#DCFCE7] border-emerald-200 text-[#166534]' }}">
                                <span class="w-2 h-2 rounded-full {{ $pendingCount > 0 ? 'bg-[#D97706]' : 'bg-[#16A34A]' }}" aria-hidden="true"></span>
                                <span>{{ $pendingCount > 0 ? "{$pendingCount} Transaksi Pending" : 'Siap Ditutup (0 Pending)' }}</span>
                            </span>
                        </div>
                    @endif
                </div>

                <div class="p-5 sm:p-6 space-y-6">
                    {{-- Ringkasan kas shift --}}
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">
                        <div class="lg:col-span-5 min-w-0 rounded-xl border border-blue-200 bg-[#EFF6FF] p-5 flex flex-col justify-between">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-[#005BA6]">
                                    Kas Seharusnya di Laci
                                </p>
                                <p class="mt-2 text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">
                                    {{ $formatRupiah($displayExpectedCash) }}
                                </p>
                            </div>
                            <div class="mt-3 space-y-1.5">
                                <p class="text-xs text-[#005BA6]">
                                    Dihitung dari Modal Awal ditambah total Penjualan Tunai Lunas (tidak termasuk uang kembalian atau QRIS).
                                </p>
                                @if ($postShiftCashRefundDelta >= 0.01)
                                    <p class="text-xs font-medium text-[#92400E] bg-[#FEF3C7] border border-amber-300 rounded-lg px-2.5 py-1.5">
                                        Terdapat pembatalan transaksi tunai pasca-shift sebesar {{ $formatRupiah($postShiftCashRefundDelta) }}; saldo rekam tutup shift tidak diubah sesuai kebijakan audit.
                                    </p>
                                @endif
                            </div>
                        </div>

                        <div class="lg:col-span-7 min-w-0 grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="min-w-0 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                                <p class="text-xs font-semibold text-slate-600">Modal Awal</p>
                                <p class="mt-1.5 text-lg font-bold text-slate-900">
                                    {{ $formatRupiah($focusedSummary['opening_cash']) }}
                                </p>
                            </div>

                            <div class="min-w-0 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                                <p class="text-xs font-semibold text-slate-600">Penjualan Tunai Lunas</p>
                                <p class="mt-1.5 text-lg font-bold text-slate-900">
                                    {{ $formatRupiah($focusedSummary['cash_sales_total']) }}
                                </p>
                            </div>

                            <div class="min-w-0 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                                <p class="text-xs font-semibold text-slate-600">Penjualan QRIS Lunas</p>
                                <p class="mt-1.5 text-lg font-bold text-slate-900">
                                    {{ $formatRupiah($focusedSummary['qris_sales_total']) }}
                                </p>
                            </div>

                            <div class="min-w-0 rounded-xl border p-4 {{ $pendingCount > 0 ? 'border-amber-300 bg-[#FEF3C7]' : 'border-emerald-200 bg-[#DCFCE7]' }}">
                                <p class="text-xs font-semibold {{ $pendingCount > 0 ? 'text-[#92400E]' : 'text-[#166534]' }}">
                                    Transaksi Pending
                                </p>
                                <p class="mt-1.5 text-lg font-bold {{ $pendingCount > 0 ? 'text-[#92400E]' : 'text-[#166534]' }}">
                                    {{ $pendingCount }} transaksi
                                </p>
                            </div>
                        </div>
                    </div>

                    {{-- Ringkasan jumlah transaksi shift --}}
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="min-w-0 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                            <p class="text-xs font-semibold text-slate-600">Total Transaksi</p>
                            <p class="mt-1.5 text-lg font-bold text-slate-900">
                                {{ $totalTxCount }} transaksi
                            </p>
                            <p class="mt-0.5 text-xs text-slate-600">
                                Total omzet lunas: {{ $formatRupiah($completedTxTotal) }}
                            </p>
                        </div>

                        <div class="min-w-0 rounded-xl border border-emerald-200 bg-[#DCFCE7]/50 p-4">
                            <p class="text-xs font-semibold text-[#166534]">Transaksi Lunas</p>
                            <p class="mt-1.5 text-lg font-bold text-[#166534]">
                                {{ $completedTxCount }} transaksi
                            </p>
                            <p class="mt-0.5 text-xs font-medium text-[#166534]">
                                {{ $formatRupiah($completedTxTotal) }}
                            </p>
                        </div>

                        <div class="min-w-0 rounded-xl border p-4 {{ $cancelledTxCount > 0 ? 'border-red-200 bg-[#FEE2E2]/60' : 'border-slate-200 bg-slate-50/70' }}">
                            <p class="text-xs font-semibold {{ $cancelledTxCount > 0 ? 'text-[#991B1B]' : 'text-slate-600' }}">
                                Transaksi Batal
                            </p>
                            <p class="mt-1.5 text-lg font-bold {{ $cancelledTxCount > 0 ? 'text-[#991B1B]' : 'text-slate-900' }}">
                                {{ $cancelledTxCount }} transaksi
                            </p>
                            <p class="mt-0.5 text-xs {{ $cancelledTxCount > 0 ? 'text-[#991B1B]' : 'text-slate-600' }}">
                                {{ $formatRupiah($cancelledTxTotal) }}
                            </p>
                        </div>
                    </div>

                    @if ($focusedShift->isOpen())
                        {{-- Peringatan dan antrean pending --}}
                        @if ($pendingCount > 0)
                            <div role="region" aria-label="Daftar transaksi pending penghambat tutup shift" class="rounded-xl border border-amber-300 bg-[#FEF3C7] overflow-hidden">
                                <div class="p-4 sm:p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 border-b border-amber-300">
                                    <div class="min-w-0">
                                        <h3 class="text-sm sm:text-base font-bold text-[#92400E]">
                                            Penutupan Shift Ditahan: Masih Ada {{ $pendingCount }} Transaksi Pending
                                        </h3>
                                        <p class="mt-1 text-xs sm:text-sm text-[#92400E]">
                                            Sesuai kebijakan, menutup shift harus wajib bersih, selesaikan atau batalkan seluruh transaksi pending di bawah ini terlebih dahulu, atau gunakan pembatalan massal untuk menutup shift sekarang.
                                        </p>
                                    </div>

                                    <div class="shrink-0">
                                        <button
                                            type="button"
                                            @click="openCancelPendingModal($el)"
                                            class="w-full lg:w-auto inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-lg bg-[#DC2626] hover:bg-[#B91C1C] text-white text-xs sm:text-sm font-semibold transition-colors"
                                        >
                                            Batalkan Semua Transaksi Pending &amp; Tutup Shift
                                        </button>
                                    </div>
                                </div>

                                {{-- Tabel pending desktop --}}
                                <div class="hidden md:block bg-white overflow-x-auto">
                                    <table class="w-full text-left border-collapse">
                                        <thead>
                                            <tr class="border-b border-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                                                <th scope="col" class="px-5 py-3">Nomor Invoice</th>
                                                <th scope="col" class="px-4 py-3">Kasir</th>
                                                <th scope="col" class="px-4 py-3">Waktu Buat</th>
                                                <th scope="col" class="px-4 py-3">Metode</th>
                                                <th scope="col" class="px-5 py-3 text-right">Total Tagihan</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-200 text-sm">
                                            @foreach ($pendingSales as $pendingSale)
                                                <tr>
                                                    <td class="px-5 py-3 font-semibold text-slate-900 whitespace-nowrap">
                                                        {{ $pendingSale->invoice_number }}
                                                    </td>
                                                    <td class="px-4 py-3 text-slate-700">
                                                        {{ $pendingSale->user?->name ?? 'Kasir' }}
                                                    </td>
                                                    <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                                                        {{ $pendingSale->transaction_date?->format('d M Y, H:i') }}
                                                    </td>
                                                    <td class="px-4 py-3 whitespace-nowrap">
                                                        <span class="inline-flex items-center px-2 py-0.5 rounded bg-slate-100 text-slate-800 text-xs font-semibold">
                                                            {{ match ($pendingSale->payment?->method) { 'qris' => 'QRIS', 'cash' => 'Tunai', default => 'Belum dipilih' } }}
                                                        </span>
                                                    </td>
                                                    <td class="px-5 py-3 text-right font-semibold text-slate-900 whitespace-nowrap">
                                                        {{ $formatRupiah($pendingSale->total_amount) }}
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>

                                <div class="md:hidden bg-white divide-y divide-slate-200">
                                    @foreach ($pendingSales as $pendingSale)
                                        <div class="p-4 space-y-1.5">
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <p class="text-sm font-semibold text-slate-900">
                                                    {{ $pendingSale->invoice_number }}
                                                </p>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded bg-slate-100 text-slate-800 text-xs font-semibold">
                                                    {{ match ($pendingSale->payment?->method) { 'qris' => 'QRIS', 'cash' => 'Tunai', default => 'Belum dipilih' } }}
                                                </span>
                                            </div>
                                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                                                <span>{{ $pendingSale->user?->name ?? 'Kasir' }} | {{ $pendingSale->transaction_date?->format('d M Y, H:i') }}</span>
                                                <span class="font-bold text-slate-900">{{ $formatRupiah($pendingSale->total_amount) }}</span>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div class="rounded-xl border border-slate-200 bg-slate-50/50 p-5 sm:p-6">
                            <div class="space-y-4">
                                <div>
                                    <h3 class="text-base font-bold text-slate-900">
                                        Tutup Shift &amp; Rekonsiliasi Kas
                                    </h3>
                                    <p class="mt-1 text-xs sm:text-sm text-slate-600">
                                        Hitung uang tunai fisik di laci kasir lalu masukkan jumlahnya untuk menghitung selisih secara otomatis.
                                    </p>
                                </div>

                                @if ($errors->any())
                                    <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#991B1B]">
                                        {{ $errors->first() }}
                                    </div>
                                @endif

                                <form
                                    method="POST"
                                    action="{{ route('shifts.close', $focusedShift) }}"
                                    class="space-y-4"
                                    @submit="closeSubmitting = true"
                                >
                                    @csrf

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-10 items-start">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                                <label for="closing-cash-input" class="block text-sm font-semibold text-slate-900">
                                                    Kas Fisik di Laci (Rp)
                                                </label>
                                                <button
                                                    type="button"
                                                    @click="fillExpectedCash()"
                                                    class="inline-flex items-center justify-center min-h-6 px-3 py-1.5 rounded-lg bg-[#EFF6FF] hover:bg-blue-100 border border-[#005BA6]/20 text-[#005BA6] text-xs font-semibold transition-colors"
                                                >
                                                    Isi Sesuai Kas Sistem
                                                </button>
                                            </div>
                                            <input
                                                id="closing-cash-input"
                                                name="closing_cash"
                                                type="number"
                                                min="0"
                                                max="9999999999.99"
                                                step="0.01"
                                                required
                                                x-model="closingCash"
                                                placeholder="0"
                                                @if ($errors->has('closing_cash'))
                                                    aria-invalid="true"
                                                    aria-describedby="closing-cash-error"
                                                @endif
                                                class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 bg-white {{ $errors->has('closing_cash') ? 'border-red-600' : 'border-slate-300' }}"
                                            >
                                            @if ($errors->has('closing_cash'))
                                                <p id="closing-cash-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                                    {{ $errors->first('closing_cash') }}
                                                </p>
                                            @endif
                                        </div>

                                        <div
                                            class="min-w-0 rounded-xl border p-4 text-xs transition-colors"
                                            :class="differenceTone()"
                                        >
                                            <p class="font-semibold uppercase tracking-wide">Selisih Kas</p>
                                            <p class="mt-1.5 text-base font-bold" x-text="differenceLabel()"></p>
                                            <p class="mt-1">
                                                Kas sistem: <span class="font-semibold">{{ $formatRupiah($focusedSummary['expected_cash']) }}</span>
                                            </p>
                                        </div>
                                    </div>

                                    <div>
                                        <label for="closing-notes-input" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                            Catatan Penutupan Shift <span class="font-normal text-slate-600">(opsional)</span>
                                        </label>
                                        <textarea
                                            id="closing-notes-input"
                                            name="notes"
                                            rows="2"
                                            maxlength="1000"
                                            x-model="closingNotes"
                                            placeholder="Contoh: Selisih uang kembalian pecahan Rp 5.000 atau serah terima ke shift berikutnya"
                                            @if ($errors->has('notes'))
                                                aria-invalid="true"
                                                aria-describedby="closing-notes-error"
                                            @endif
                                            class="w-full px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('notes') ? 'border-red-600' : 'border-slate-300' }}"
                                        ></textarea>
                                        @if ($errors->has('notes'))
                                            <p id="closing-notes-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                                {{ $errors->first('notes') }}
                                            </p>
                                        @endif
                                    </div>

                                    <div class="flex flex-wrap items-center gap-3 pt-1">
                                        @if ($pendingCount === 0)
                                            <button
                                                type="submit"
                                                :disabled="closeSubmitting"
                                                class="inline-flex items-center justify-center min-h-11 px-5 py-2.5 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] disabled:opacity-60 text-white text-sm font-semibold transition-colors"
                                            >
                                                <span x-text="closeSubmitting ? 'Menutup Shift...' : 'Tutup Shift Sekarang'">Tutup Shift Sekarang</span>
                                            </button>
                                        @else
                                            <button
                                                type="button"
                                                disabled
                                                aria-disabled="true"
                                                class="inline-flex items-center justify-center min-h-11 px-5 py-2.5 rounded-lg bg-slate-200 text-slate-600 text-sm font-semibold"
                                            >
                                                Tutup Shift (Ada Transaksi Pending)
                                            </button>

                                            <button
                                                type="button"
                                                @click="openCancelPendingModal($el)"
                                                class="inline-flex items-center justify-center min-h-11 px-5 py-2.5 rounded-lg bg-[#DC2626] hover:bg-[#B91C1C] text-white text-sm font-semibold transition-colors"
                                            >
                                                Batalkan Semua Transaksi Pending &amp; Tutup Shift
                                            </button>
                                        @endif
                                    </div>
                                </form>
                            </div>
                        </div>
                    @else
                        {{-- Detail rekonsiliasi shift tertutup --}}
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-5 grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-slate-600">Kas Fisik Akhir</p>
                                <p class="mt-1 text-base font-bold text-slate-900">
                                    {{ $formatRupiah($focusedShift->closing_cash) }}
                                </p>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-slate-600">Kas Seharusnya (Rekam Tutup)</p>
                                <p class="mt-1 text-base font-bold text-slate-900">
                                    {{ $formatRupiah($focusedShift->expected_cash) }}
                                </p>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-slate-600">Selisih Kas</p>
                                @php
                                    $closedDiff = (float) ($focusedShift->difference ?? 0);
                                @endphp
                                <p class="mt-1 text-base font-bold {{ abs($closedDiff) < 0.005 ? 'text-[#166534]' : ($closedDiff > 0 ? 'text-[#005BA6]' : 'text-[#991B1B]') }}">
                                    {{ $formatSignedRupiah($closedDiff) }}
                                </p>
                            </div>
                        </div>
                    @endif
                </div>
            </section>
        @else
            {{-- Form buka shift --}}
            <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
                <div class="space-y-4">
                    <span class="inline-flex items-center gap-2 min-h-11 px-3.5 py-2 rounded-lg border text-xs font-semibold {{ $activeShift ? 'bg-[#DCFCE7] border-emerald-300 text-[#166534]' : 'bg-[#FEF3C7] border-amber-300 text-[#92400E]' }}">
                        <span class="w-2 h-2 rounded-full {{ $activeShift ? 'bg-[#16A34A]' : 'bg-[#D97706]' }}" aria-hidden="true"></span>
                        <span>{{ $activeShift ? "Shift Anda Aktif (#{$activeShift->id})" : 'Anda Belum Membuka Shift' }}</span>
                    </span>
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Buka Shift Kasir</h2>
                        <p class="mt-1 text-sm text-slate-600">
                            Anda belum memiliki shift aktif. Catat modal awal uang tunai di laci sebelum mulai melayani transaksi POS.
                        </p>
                    </div>

                    @if ($errors->any())
                        <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#991B1B]">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    <form
                        method="POST"
                        action="{{ route('shifts.open') }}"
                        class="space-y-4"
                        @submit="openSubmitting = true"
                    >
                        @csrf

                        <div>
                            <label for="opening-cash-input" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                Modal Awal Kas (Rp)
                            </label>
                            <input
                                id="opening-cash-input"
                                name="opening_cash"
                                type="number"
                                min="0"
                                max="9999999999.99"
                                step="0.01"
                                required
                                value="{{ $safeOld('opening_cash', '0') }}"
                                placeholder="0"
                                @if ($errors->has('opening_cash'))
                                    aria-invalid="true"
                                    aria-describedby="opening-cash-error"
                                @endif
                                class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 bg-white {{ $errors->has('opening_cash') ? 'border-red-600' : 'border-slate-300' }}"
                            >
                            <p class="mt-1 text-xs text-slate-600">
                                Isi 0 jika laci kasir dimulai tanpa modal awal uang kembalian.
                            </p>
                            @if ($errors->has('opening_cash'))
                                <p id="opening-cash-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                    {{ $errors->first('opening_cash') }}
                                </p>
                            @endif
                        </div>

                        <div>
                            <label for="opening-notes-input" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                Catatan Pembukaan Shift <span class="font-normal text-slate-600">(opsional)</span>
                            </label>
                            <textarea
                                id="opening-notes-input"
                                name="notes"
                                rows="2"
                                maxlength="1000"
                                placeholder="Contoh: Shift pagi atau pecahan kembalian tersedia"
                                @if ($errors->has('notes'))
                                    aria-invalid="true"
                                    aria-describedby="opening-notes-error"
                                @endif
                                class="w-full px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('notes') ? 'border-red-600' : 'border-slate-300' }}"
                            >{{ $safeOld('notes', '') }}</textarea>
                            @if ($errors->has('notes'))
                                <p id="opening-notes-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                    {{ $errors->first('notes') }}
                                </p>
                            @endif
                        </div>

                        <div class="pt-1">
                            <button
                                type="submit"
                                :disabled="openSubmitting"
                                class="inline-flex items-center justify-center min-h-11 px-5 py-2.5 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] disabled:opacity-60 text-white text-sm font-semibold transition-colors"
                            >
                                <span x-text="openSubmitting ? 'Membuka Shift...' : 'Buka Shift Sekarang'">Buka Shift Sekarang</span>
                            </button>
                        </div>
                    </form>
                </div>
            </section>
        @endif

        @if ($isInspectingSpecificShift && $focusedShift !== null && $shiftTransactions !== null)
            {{-- Riwayat transaksi shift --}}
            <section class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
                <div class="p-5 sm:p-6 border-b border-slate-200 flex justify-between items-center flex-wrap gap-4">
                    <div class="min-w-0">
                        <h2 class="text-lg font-bold text-slate-900">
                            Riwayat Transaksi Shift #{{ $focusedShift->id }}
                        </h2>
                        <p class="mt-1 text-xs sm:text-sm text-slate-600">
                            Menampilkan seluruh transaksi yang tercatat pada shift {{ $focusedShift->user?->name ?? 'Kasir' }}.
                        </p>
                    </div>

                    {{-- Filter transaksi shift --}}
                    <form method="GET" action="{{ route('shifts.show', $focusedShift) }}" class="flex flex-wrap items-end gap-2.5 w-full lg:w-auto">
                        <div class="min-w-44 flex-1 sm:flex-none">
                            <label for="filter-shift-tx-search" class="block text-xs font-semibold text-slate-700 mb-1">
                                Cari Invoice
                            </label>
                            <input
                                id="filter-shift-tx-search"
                                name="tx_search"
                                type="text"
                                value="{{ $txFilters['search'] ?? '' }}"
                                placeholder="INV-..."
                                class="w-full min-h-11 px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                            >
                        </div>

                        <div class="min-w-36 flex-1 sm:flex-none">
                            <label for="filter-shift-tx-status" class="block text-xs font-semibold text-slate-700 mb-1">
                                Status
                            </label>
                            <select
                                id="filter-shift-tx-status"
                                name="tx_status"
                                class="w-full min-h-11 px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                            >
                                <option value="">Semua Status</option>
                                <option value="completed" {{ ($txFilters['status'] ?? '') === 'completed' ? 'selected' : '' }}>Lunas</option>
                                <option value="pending" {{ ($txFilters['status'] ?? '') === 'pending' ? 'selected' : '' }}>Pending</option>
                                <option value="cancelled" {{ ($txFilters['status'] ?? '') === 'cancelled' ? 'selected' : '' }}>Dibatalkan</option>
                            </select>
                        </div>

                        <div class="min-w-36 flex-1 sm:flex-none">
                            <label for="filter-shift-tx-method" class="block text-xs font-semibold text-slate-700 mb-1">
                                Metode
                            </label>
                            <select
                                id="filter-shift-tx-method"
                                name="tx_method"
                                class="w-full min-h-11 px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                            >
                                <option value="">Semua Metode</option>
                                <option value="cash" {{ ($txFilters['method'] ?? '') === 'cash' ? 'selected' : '' }}>Tunai</option>
                                <option value="qris" {{ ($txFilters['method'] ?? '') === 'qris' ? 'selected' : '' }}>QRIS</option>
                            </select>
                        </div>

                        <button
                            type="submit"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold transition-colors"
                        >
                            Filter
                        </button>

                        @if ($hasActiveTxFilter)
                            <a
                                href="{{ route('shifts.show', $focusedShift) }}"
                                class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-semibold"
                            >
                                Reset
                            </a>
                        @endif
                    </form>
                </div>

                @if ($shiftTransactions->isEmpty())
                    <div class="p-8 sm:p-10 text-center max-w-md mx-auto">
                        <p class="text-base font-semibold text-slate-900">
                            {{ $hasActiveTxFilter ? 'Tidak ada transaksi shift yang cocok' : 'Belum ada transaksi pada shift ini' }}
                        </p>
                        <p class="mt-1.5 text-sm text-slate-600">
                            {{ $hasActiveTxFilter
                                ? 'Ubah pencarian invoice atau filter status maupun metode pembayaran untuk melihat transaksi lainnya.'
                                : 'Transaksi yang dibuat selama shift kasir ini berjalan akan tampil di daftar ini.' }}
                        </p>
                        @if ($hasActiveTxFilter)
                            <div class="mt-4">
                                <a
                                    href="{{ route('shifts.show', $focusedShift) }}"
                                    class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-sm font-semibold"
                                >
                                    Reset Filter Transaksi
                                </a>
                            </div>
                        @endif
                    </div>
                @else
                    {{-- Tabel desktop transaksi shift --}}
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
                                @foreach ($shiftTransactions as $shiftSale)
                                    @php
                                        $txBadge = $txStatusBadge($shiftSale->status);
                                        $txMethodLabel = match ($shiftSale->payment?->method) {
                                            'cash' => 'Tunai',
                                            'qris' => 'QRIS',
                                            default => 'Belum dipilih',
                                        };
                                    @endphp
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-5 py-3.5">
                                            <p class="font-bold text-slate-900">{{ $shiftSale->invoice_number }}</p>
                                            <p class="text-xs text-slate-600">{{ $shiftSale->items_count }} jenis barang</p>
                                        </td>
                                        <td class="px-5 py-3.5 text-slate-700">
                                            <p>{{ $shiftSale->transaction_date?->format('d M Y, H:i') }}</p>
                                            @if ($shiftSale->payment?->paid_at)
                                                <p class="text-xs text-slate-600">Lunas: {{ $shiftSale->payment->paid_at->format('d M Y, H:i') }}</p>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3.5 text-slate-800">
                                            {{ $shiftSale->user?->name ?? 'Pengguna' }}
                                        </td>
                                        <td class="px-5 py-3.5 text-slate-800 font-medium">
                                            {{ $txMethodLabel }}
                                        </td>
                                        <td class="px-5 py-3.5 text-right font-bold text-slate-900">
                                            {{ $formatRupiah($shiftSale->total_amount) }}
                                        </td>
                                        <td class="px-5 py-3.5">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold {{ $txBadge['class'] }}">
                                                {{ $txBadge['label'] }}
                                            </span>
                                        </td>
                                        <td class="px-5 py-3.5 text-right">
                                            <a
                                                href="{{ route('transactions.show', $shiftSale) }}"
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

                    {{-- Kartu mobile transaksi shift --}}
                    <div class="md:hidden divide-y divide-slate-200">
                        @foreach ($shiftTransactions as $shiftSale)
                            @php
                                $txBadge = $txStatusBadge($shiftSale->status);
                                $txMethodLabel = match ($shiftSale->payment?->method) {
                                    'cash' => 'Tunai',
                                    'qris' => 'QRIS',
                                    default => 'Belum dipilih',
                                };
                            @endphp
                            <div class="p-4 space-y-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="font-bold text-slate-900 truncate">{{ $shiftSale->invoice_number }}</p>
                                        <p class="text-xs text-slate-600">
                                            {{ $shiftSale->transaction_date?->format('d M Y, H:i') }} | {{ $shiftSale->user?->name ?? 'Pengguna' }}
                                        </p>
                                    </div>
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold shrink-0 {{ $txBadge['class'] }}">
                                        {{ $txBadge['label'] }}
                                    </span>
                                </div>

                                <div class="flex items-center justify-between gap-2 text-sm">
                                    <span class="text-slate-600">{{ $txMethodLabel }} ({{ $shiftSale->items_count }} item)</span>
                                    <span class="font-bold text-slate-900">{{ $formatRupiah($shiftSale->total_amount) }}</span>
                                </div>

                                <a
                                    href="{{ route('transactions.show', $shiftSale) }}"
                                    class="w-full inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-sm font-semibold"
                                >
                                    Lihat Detail Transaksi
                                </a>
                            </div>
                        @endforeach
                    </div>

                    @if ($shiftTransactions->hasPages())
                        <div class="p-5 border-t border-slate-200">
                            {{ $shiftTransactions->links() }}
                        </div>
                    @endif
                @endif
            </section>
        @endif

        {{-- Riwayat shift --}}
        <section class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
            <div class="p-5 sm:p-6 border-b border-slate-200 flex justify-between items-center flex-wrap gap-4">
                <div class="min-w-0">
                    <h2 class="text-lg font-bold text-slate-900">Riwayat Shift Kasir</h2>
                    <p class="mt-1 text-xs sm:text-sm text-slate-600">
                        {{ $isAdmin
                            ? 'Menampilkan seluruh riwayat shift kasir dan admin di toko untuk pemantauan dan penutupan.'
                            : 'Menampilkan riwayat shift kasir milik akun Anda sendiri.' }}
                    </p>
                </div>

                <form method="GET" action="{{ route('shifts.index') }}" class="flex flex-wrap items-end gap-2.5">
                    @if ($isAdmin)
                        <div class="min-w-42.5 flex-1 sm:flex-none">
                            <label for="filter-shift-user" class="block text-xs font-semibold text-slate-700 mb-1">
                                Kasir / Pengguna
                            </label>
                            <select
                                id="filter-shift-user"
                                name="user_id"
                                class="w-full min-h-11 px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                            >
                                <option value="">Semua Pengguna</option>
                                @foreach ($cashiers as $cashier)
                                    <option value="{{ $cashier->id }}" {{ $filters['user_id'] === (string) $cashier->id ? 'selected' : '' }}>
                                        {{ $cashier->name }} ({{ $cashier->role === 'admin' ? 'Admin' : 'Kasir' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="min-w-37.5 flex-1 sm:flex-none">
                        <label for="filter-shift-status" class="block text-xs font-semibold text-slate-700 mb-1">
                            Status Shift
                        </label>
                        <select
                            id="filter-shift-status"
                            name="status"
                            class="w-full min-h-11 px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                        >
                            <option value="">Semua Status</option>
                            <option value="open" {{ $filters['status'] === 'open' ? 'selected' : '' }}>Aktif</option>
                            <option value="closed" {{ $filters['status'] === 'closed' ? 'selected' : '' }}>Ditutup</option>
                        </select>
                    </div>

                    <button
                        type="submit"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold transition-colors"
                    >
                        Filter
                    </button>

                    @if ($hasActiveHistoryFilter)
                        <a
                            href="{{ route('shifts.index') }}"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-semibold"
                        >
                            Reset
                        </a>
                    @endif
                </form>
            </div>

            @if ($shifts->isEmpty())
                <div class="p-8 sm:p-10 text-center max-w-md mx-auto">
                    <p class="text-base font-semibold text-slate-900">
                        {{ $hasActiveHistoryFilter ? 'Tidak ada shift yang cocok dengan filter' : 'Belum ada riwayat shift kasir' }}
                    </p>
                    <p class="mt-1.5 text-sm text-slate-600">
                        {{ $hasActiveHistoryFilter
                            ? 'Ubah pilihan filter pengguna atau status shift untuk menampilkan catatan lainnya.'
                            : 'Buka shift pertama melalui formulir di atas untuk mulai mencatat operasional laci kasir.' }}
                    </p>
                    @if ($hasActiveHistoryFilter)
                        <div class="mt-4">
                            <a
                                href="{{ route('shifts.index') }}"
                                class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-sm font-semibold"
                            >
                                Reset Filter Shift
                            </a>
                        </div>
                    @endif
                </div>
            @else
                {{-- Tabel desktop --}}
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                                <th scope="col" class="px-5 py-3.5">Shift &amp; Kasir</th>
                                <th scope="col" class="px-4 py-3.5">Waktu</th>
                                <th scope="col" class="px-4 py-3.5">Status</th>
                                <th scope="col" class="px-4 py-3.5">Modal Awal</th>
                                <th scope="col" class="px-4 py-3.5">Kas Sistem</th>
                                <th scope="col" class="px-4 py-3.5">Kas Fisik</th>
                                <th scope="col" class="px-4 py-3.5">Selisih</th>
                                <th scope="col" class="px-5 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 text-sm">
                            @foreach ($shifts as $shiftRow)
                                @php
                                    $rowDiff = $shiftRow->difference !== null ? (float) $shiftRow->difference : null;
                                @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-4 align-top">
                                        <p class="font-semibold text-slate-900">
                                            #{{ $shiftRow->id }} ({{ $shiftRow->user?->name ?? 'Kasir' }})
                                        </p>
                                        @if ($shiftRow->notes)
                                            <p class="mt-0.5 text-xs text-slate-600 line-clamp-2 max-w-xs">
                                                {{ $shiftRow->notes }}
                                            </p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 align-top text-xs text-slate-700 whitespace-nowrap">
                                        <p>Buka: {{ $shiftRow->opened_at?->format('d M Y, H:i') }}</p>
                                        <p class="mt-0.5 text-slate-600">
                                            {{ $shiftRow->closed_at ? 'Tutup: '.$shiftRow->closed_at->format('d M Y, H:i') : 'Masih berjalan' }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-4 align-top whitespace-nowrap">
                                        @if ($shiftRow->isOpen())
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-[#DCFCE7] border border-emerald-200 text-[#166534] text-xs font-semibold">
                                                <span class="w-1.5 h-1.5 rounded-full bg-[#16A34A]" aria-hidden="true"></span>
                                                Aktif
                                            </span>
                                            @if (($shiftRow->pending_sales_count ?? 0) > 0)
                                                <p class="mt-1 text-xs font-semibold text-[#92400E]">
                                                    {{ $shiftRow->pending_sales_count }} pending
                                                </p>
                                            @endif
                                        @else
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-100 border border-slate-300 text-slate-800 text-xs font-semibold">
                                                Ditutup
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 align-top font-medium text-slate-900 whitespace-nowrap">
                                        {{ $formatRupiah($shiftRow->opening_cash) }}
                                    </td>
                                    <td class="px-4 py-4 align-top text-slate-800 whitespace-nowrap">
                                        {{ $shiftRow->expected_cash !== null ? $formatRupiah($shiftRow->expected_cash) : 'Berjalan' }}
                                    </td>
                                    <td class="px-4 py-4 align-top text-slate-800 whitespace-nowrap">
                                        {{ $shiftRow->closing_cash !== null ? $formatRupiah($shiftRow->closing_cash) : 'Belum hitung' }}
                                    </td>
                                    <td class="px-4 py-4 align-top font-semibold whitespace-nowrap">
                                        @if ($rowDiff === null)
                                            <span class="text-slate-600 font-normal">Menunggu tutup</span>
                                        @elseif (abs($rowDiff) < 0.005)
                                            <span class="text-[#166534]">Rp 0</span>
                                        @elseif ($rowDiff > 0)
                                            <span class="text-[#005BA6]">{{ $formatSignedRupiah($rowDiff) }}</span>
                                        @else
                                            <span class="text-[#991B1B]">{{ $formatSignedRupiah($rowDiff) }}</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 align-top text-right whitespace-nowrap">
                                        <a
                                            href="{{ route('shifts.show', $shiftRow) }}"
                                            class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-xs font-semibold transition-colors"
                                        >
                                            {{ $shiftRow->isOpen() ? 'Kelola Shift' : 'Lihat Detail' }}
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Kartu mobile --}}
                <div class="md:hidden divide-y divide-slate-200">
                    @foreach ($shifts as $shiftRow)
                        @php
                            $rowDiff = $shiftRow->difference !== null ? (float) $shiftRow->difference : null;
                        @endphp
                        <div class="p-4 space-y-3">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-slate-900">
                                        Shift #{{ $shiftRow->id }} ({{ $shiftRow->user?->name ?? 'Kasir' }})
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-600">
                                        Buka: {{ $shiftRow->opened_at?->format('d M Y, H:i') }}
                                        @if ($shiftRow->closed_at)
                                            | Tutup: {{ $shiftRow->closed_at->format('d M Y, H:i') }}
                                        @endif
                                    </p>
                                </div>
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border text-xs font-semibold shrink-0 {{ $shiftRow->isOpen() ? 'bg-[#DCFCE7] border-emerald-200 text-[#166534]' : 'bg-slate-100 border-slate-300 text-slate-800' }}">
                                    {{ $shiftRow->isOpen() ? 'Aktif' : 'Ditutup' }}
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-2 text-xs bg-slate-50 border border-slate-200 rounded-xl p-3">
                                <div class="min-w-0">
                                    <p class="text-slate-600">Modal Awal</p>
                                    <p class="font-semibold text-slate-900">{{ $formatRupiah($shiftRow->opening_cash) }}</p>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-slate-600">Kas Sistem</p>
                                    <p class="font-semibold text-slate-900">
                                        {{ $shiftRow->expected_cash !== null ? $formatRupiah($shiftRow->expected_cash) : 'Berjalan' }}
                                    </p>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-slate-600">Kas Fisik</p>
                                    <p class="font-semibold text-slate-900">
                                        {{ $shiftRow->closing_cash !== null ? $formatRupiah($shiftRow->closing_cash) : 'Belum hitung' }}
                                    </p>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-slate-600">Selisih</p>
                                    <p class="font-semibold {{ $rowDiff === null ? 'text-slate-600' : (abs($rowDiff) < 0.005 ? 'text-[#166534]' : ($rowDiff > 0 ? 'text-[#005BA6]' : 'text-[#991B1B]')) }}">
                                        {{ $rowDiff !== null ? $formatSignedRupiah($rowDiff) : 'Menunggu tutup' }}
                                    </p>
                                </div>
                            </div>

                            @if ($shiftRow->isOpen() && ($shiftRow->pending_sales_count ?? 0) > 0)
                                <p class="text-xs font-semibold text-[#92400E]">
                                    Masih ada {{ $shiftRow->pending_sales_count }} transaksi pending pada shift ini.
                                </p>
                            @endif

                            <div>
                                <a
                                    href="{{ route('shifts.show', $shiftRow) }}"
                                    class="w-full inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-xs font-semibold transition-colors"
                                >
                                    {{ $shiftRow->isOpen() ? 'Kelola Shift' : 'Lihat Detail Shift' }}
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($shifts->hasPages())
                    <div class="px-5 py-4 border-t border-slate-200">
                        {{ $shifts->links() }}
                    </div>
                @endif
            @endif
        </section>

        {{-- Modal batal pending dan tutup shift --}}
        @if ($focusedShift !== null && $focusedShift->isOpen() && $pendingCount > 0)
            <div
                x-show="cancelModalOpen"
                x-cloak
                role="dialog"
                aria-modal="true"
                aria-labelledby="cancel-pending-modal-title"
                class="fixed inset-0 z-50 flex items-center justify-center p-4"
            >
                <div class="fixed inset-0 bg-slate-900/50" @click="closeCancelPendingModal()" aria-hidden="true"></div>

                <div class="relative z-10 w-full max-w-lg max-h-[calc(100dvh-2rem)] overflow-y-auto bg-white border border-slate-200 rounded-2xl shadow-xl p-5 sm:p-6">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 id="cancel-pending-modal-title" class="text-lg font-bold text-slate-900">
                                Batalkan Semua Transaksi Pending &amp; Tutup Shift
                            </h2>
                            <p class="mt-1 text-xs text-slate-600">
                                Shift #{{ $focusedShift->id }} memiliki {{ $pendingCount }} transaksi pending yang akan dibatalkan permanen.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="closeCancelPendingModal()"
                            aria-label="Tutup dialog pembatalan massal shift"
                            class="inline-flex items-center justify-center min-w-[44px] min-h-[44px] rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100 shrink-0"
                        >
                            <x-lucide-x class="w-5 h-5" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="mt-4 rounded-xl border border-amber-300 bg-[#FEF3C7] p-3.5 text-xs text-[#92400E] space-y-1">
                        <p class="font-semibold">Konsekuensi tindakan ini:</p>
                        <p>
                            Semua {{ $pendingCount }} transaksi pending pada shift ini akan diubah menjadi dibatalkan dengan alasan "Dibatalkan saat penutupan shift" dan pembayaran ditandai gagal. Stok barang tidak berubah karena transaksi pending belum memotong stok.
                        </p>
                    </div>

                    <form
                        method="POST"
                        action="{{ route('shifts.close', $focusedShift) }}"
                        class="mt-4 space-y-4"
                        @submit="cancelModalSubmitting = true"
                    >
                        @csrf
                        <input type="hidden" name="cancel_pending" value="1">

                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                <label for="modal-closing-cash-input" class="block text-sm font-semibold text-slate-900">
                                    Kas Fisik di Laci (Rp)
                                </label>
                                <button
                                    type="button"
                                    @click="fillExpectedCash()"
                                    class="inline-flex items-center justify-center min-h-[44px] px-3 py-1.5 rounded-lg bg-[#EFF6FF] hover:bg-blue-100 text-[#005BA6] text-xs font-semibold"
                                >
                                    Isi Sesuai Kas Sistem
                                </button>
                            </div>
                            <input
                                id="modal-closing-cash-input"
                                x-ref="modalClosingCashInput"
                                name="closing_cash"
                                type="number"
                                min="0"
                                max="9999999999.99"
                                step="0.01"
                                required
                                x-model="closingCash"
                                placeholder="0"
                                class="w-full min-h-[44px] px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                            >
                        </div>

                        <div
                            class="rounded-xl border p-3.5 text-xs transition-colors"
                            :class="differenceTone()"
                        >
                            <p class="font-semibold">
                                Kas Sistem: {{ $formatRupiah($focusedSummary['expected_cash']) }}
                            </p>
                            <p class="mt-0.5 font-bold" x-text="'Selisih Kas: ' + differenceLabel()"></p>
                        </div>

                        <div>
                            <label for="modal-closing-notes-input" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                Catatan Penutupan Shift <span class="font-normal text-slate-600">(opsional)</span>
                            </label>
                            <textarea
                                id="modal-closing-notes-input"
                                name="notes"
                                rows="2"
                                maxlength="1000"
                                x-model="closingNotes"
                                placeholder="Catatan tambahan penutupan shift"
                                class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                            ></textarea>
                        </div>

                        <div class="flex flex-wrap items-center justify-end gap-2.5 pt-2">
                            <button
                                type="button"
                                x-ref="modalCancelBtn"
                                @click="closeCancelPendingModal()"
                                class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-sm font-semibold"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="cancelModalSubmitting"
                                class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 rounded-lg bg-[#DC2626] hover:bg-[#B91C1C] disabled:opacity-60 text-white text-sm font-semibold transition-colors"
                            >
                                <span x-text="cancelModalSubmitting ? 'Memproses...' : 'Ya, Batalkan Pending & Tutup Shift'">Ya, Batalkan Pending &amp; Tutup Shift</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
</x-layouts.app>

@php
    $formatRupiah = static function (float|int|string|null $value): string {
        $amount = (float) ($value ?? 0);
        $decimals = abs($amount - round($amount)) > 0.001 ? 2 : 0;

        return 'Rp '.number_format($amount, $decimals, ',', '.');
    };

    $badge = match ($sale->status) {
        'completed' => ['label' => 'Lunas', 'class' => 'border-emerald-200 bg-[#DCFCE7] text-[#166534]'],
        'pending' => ['label' => 'Pending', 'class' => 'border-amber-300 bg-[#FEF3C7] text-[#92400E]'],
        default => ['label' => 'Dibatalkan', 'class' => 'border-red-300 bg-[#FEE2E2] text-[#991B1B]'],
    };

    $paymentStatusLabel = match ($sale->payment?->payment_status) {
        'paid' => 'Lunas',
        'pending' => 'Menunggu Pembayaran',
        'refunded' => 'Dikembalikan (Refund)',
        'failed' => 'Dibatalkan',
        default => 'Belum ada',
    };

    $methodLabel = match ($sale->payment?->method) {
        'cash' => 'Tunai',
        'qris' => 'QRIS',
        default => 'Belum dipilih',
    };

    $safeOld = static function (string $key, mixed $default = ''): string {
        $val = old($key, $default);

        return is_scalar($val) ? (string) $val : (string) $default;
    };

    $defaultMethod = $sale->payment?->method === 'qris' ? 'qris' : 'cash';
    $initialMethodRaw = $safeOld('method', $defaultMethod);
    $initialMethod = in_array($initialMethodRaw, ['cash', 'qris'], true) ? $initialMethodRaw : $defaultMethod;
    $qrisImageUrl = $storeSetting->qrisImageUrl();
    $shiftIsClosed = $sale->cashShift !== null && ! $sale->cashShift->isOpen();
@endphp

<x-layouts.app :title="'Transaksi ' . $sale->invoice_number">
    <div
        class="space-y-6"
        x-data="{
            method: @js($initialMethod),
            amountPaid: @js($safeOld('amount_paid', '')),
            totalAmount: {{ (float) $sale->total_amount }},
            cancelCompletedOpen: @js($errors->has('reason') && $sale->status === 'completed'),
            lastTriggerEl: null,
            receiptPrintStatus: '',
            receiptPrintMessage: '',
            receiptPrintBusy: false,
            receiptConnectChooser: false,
            receiptDataUrl: @js(route('transactions.receipt-data', $sale)),
            receiptPrintUrl: @js(route('transactions.print', $sale)),

            async printThermalReceipt() {
                if (this.receiptPrintBusy) {
                    return;
                }
                this.receiptPrintBusy = true;
                this.receiptPrintStatus = 'printing';
                this.receiptPrintMessage = 'Mengambil data struk transaksi...';

                try {
                    const response = await fetch(this.receiptDataUrl, {
                        headers: { Accept: 'application/json' },
                    });
                    const payload = await response.json().catch(() => null);
                    if (!response.ok || !payload) {
                        this.receiptPrintStatus = 'error';
                        this.receiptPrintMessage = payload?.message || 'Gagal memuat data struk.';
                        return;
                    }

                    if (!window.KamartPrinter || typeof window.KamartPrinter.printReceipt !== 'function') {
                        this.receiptPrintStatus = 'unconnected';
                        this.receiptPrintMessage = 'Printer thermal belum terhubung.';
                        return;
                    }

                    const res = await window.KamartPrinter.printReceipt(payload);
                    if (res && res.printed) {
                        this.receiptPrintStatus = 'printed';
                        this.receiptPrintMessage = `Struk berhasil dikirim ke printer (mode ${res.mode}).`;
                        this.receiptConnectChooser = false;
                    } else {
                        this.receiptPrintStatus = 'unconnected';
                        this.receiptPrintMessage = res?.reason || 'Printer thermal belum terhubung.';
                    }
                } catch {
                    this.receiptPrintStatus = 'error';
                    this.receiptPrintMessage = 'Koneksi gagal saat mencetak struk.';
                } finally {
                    this.receiptPrintBusy = false;
                }
            },

            async connectPrinterAndPrint(transport) {
                if (!window.KamartPrinter || this.receiptPrintBusy) {
                    return;
                }
                this.receiptPrintBusy = true;
                try {
                    if (transport === 'usb') {
                        await window.KamartPrinter.connectWebUsb();
                    } else if (transport === 'serial') {
                        await window.KamartPrinter.connectWebSerial();
                    } else if (transport === 'bluetooth') {
                        await window.KamartPrinter.connectWebBluetooth();
                    } else if (transport === 'rawbt') {
                        window.KamartPrinter.setMode('rawbt');
                    }
                    this.receiptPrintBusy = false;
                    await this.printThermalReceipt();
                } catch (error) {
                    this.receiptPrintStatus = 'error';
                    this.receiptPrintMessage = error?.message || 'Gagal menghubungkan printer.';
                    this.receiptPrintBusy = false;
                }
            },

            parsedAmountPaid() {
                if (this.amountPaid === '' || this.amountPaid === null) {
                    return null;
                }
                const num = Number(this.amountPaid);
                return Number.isFinite(num) && num >= 0 ? num : null;
            },

            isCashInsufficient() {
                if (this.method !== 'cash') {
                    return false;
                }
                const paid = this.parsedAmountPaid();
                return paid === null || paid < this.totalAmount;
            },

            cashChange() {
                const paid = this.parsedAmountPaid();
                if (paid === null) {
                    return 0;
                }
                return Math.round((paid - this.totalAmount) * 100) / 100;
            },

            formatRupiah(amount) {
                const num = Number(amount) || 0;
                const hasDecimals = Math.abs(num - Math.round(num)) > 0.001;
                return 'Rp ' + num.toLocaleString('id-ID', {
                    minimumFractionDigits: hasDecimals ? 2 : 0,
                    maximumFractionDigits: hasDecimals ? 2 : 0,
                });
            },

            setExactCash() {
                const rounded = Math.round(this.totalAmount * 100) / 100;
                this.amountPaid = Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(2);
            },

            openCancelCompletedModal(triggerEl) {
                this.lastTriggerEl = triggerEl || document.activeElement;
                this.cancelCompletedOpen = true;
                this.$nextTick(() => {
                    if (this.$refs.adminCancelReasonInput) {
                        this.$refs.adminCancelReasonInput.focus();
                    }
                });
            },

            closeCancelCompletedModal() {
                const wasOpen = this.cancelCompletedOpen;
                this.cancelCompletedOpen = false;
                if (wasOpen && this.lastTriggerEl && typeof this.lastTriggerEl.focus === 'function') {
                    this.$nextTick(() => this.lastTriggerEl.focus());
                }
            }
        }"
        @keydown.escape.window="closeCancelCompletedModal()"
    >
        {{-- Bagian header --}}
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="flex flex-col sm:flex-row sm:items-center items-start gap-3">
                    <a
                        href="{{ route('transactions.index') }}"
                        class="inline-flex items-center justify-center gap-2 min-h-11 px-3 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-sm font-semibold"
                    >
                        <x-lucide-chevron-left class="w-4 h-4 shrink-0 hidden sm:inline-block" aria-hidden="true" />
                        <span class="sm:hidden">Kembali ke Riwayat</span>
                    </a>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <h1 class="text-2xl font-bold tracking-tight text-slate-900">{{ $sale->invoice_number }}</h1>
                            <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold {{ $badge['class'] }}">
                                {{ $badge['label'] }}
                            </span>
                        </div>
                        <p class="mt-1 text-sm text-slate-600">
                            Dibuat: {{ $sale->transaction_date?->format('d M Y, H:i') }}
                            @if ($sale->payment?->paid_at)
                                | Dilunasi: {{ $sale->payment->paid_at->format('d M Y, H:i') }}
                            @endif
                        </p>
                    </div>
                </div>

                <div class="shrink-0">
                    @if ($sale->status === 'completed' && $sale->payment?->payment_status === 'paid')
                        <button
                            type="button"
                            data-receipt-data-url="{{ route('transactions.receipt-data', $sale) }}"
                            @click="printThermalReceipt()"
                            :disabled="receiptPrintBusy"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] disabled:opacity-50 text-white text-sm font-semibold"
                        >
                            <span x-show="!receiptPrintBusy">Cetak Struk Thermal</span>
                            <span x-show="receiptPrintBusy" x-cloak>Memproses...</span>
                        </button>
                    @endif
                </div>
            </div>

            {{-- Status cetak struk --}}
            <template x-if="receiptPrintStatus === 'printing'">
                <div role="status" class="mt-4 rounded-xl border border-blue-200 bg-[#EFF6FF] px-4 py-3 text-xs font-semibold text-[#005BA6]" x-text="receiptPrintMessage"></div>
            </template>

            <template x-if="receiptPrintStatus === 'printed'">
                <div role="status" class="mt-4 rounded-xl border border-emerald-200 bg-[#DCFCE7] px-4 py-3 text-xs font-semibold text-[#166534]" x-text="receiptPrintMessage"></div>
            </template>

            <template x-if="receiptPrintStatus === 'error'">
                <div role="alert" class="mt-4 rounded-xl border border-red-300 bg-[#FEE2E2] px-4 py-3 text-xs font-semibold text-[#991B1B]" x-text="receiptPrintMessage"></div>
            </template>

            <template x-if="receiptPrintStatus === 'unconnected'">
                <div role="alert" class="mt-4 rounded-xl border border-amber-300 bg-[#FEF3C7] p-4 space-y-3 text-xs text-[#92400E]">
                    <p class="font-semibold" x-text="receiptPrintMessage || 'Printer thermal belum terhubung.'"></p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            @click="receiptConnectChooser = !receiptConnectChooser"
                            class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-xs font-semibold"
                        >
                            Hubungkan Printer
                        </button>
                        <a
                            href="{{ route('transactions.print', ['sale' => $sale, 'autoprint' => 1]) }}"
                            class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg border border-amber-400 bg-white hover:bg-amber-50 text-[#92400E] text-xs font-semibold"
                        >
                            Cetak via Dialog Sistem ({{ $storeSetting->receipt_paper_size }})
                        </a>
                        <button
                            type="button"
                            @click="receiptPrintStatus = ''; receiptConnectChooser = false"
                            class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 text-xs font-semibold"
                        >
                            Tutup
                        </button>
                    </div>

                    <div x-show="receiptConnectChooser" x-cloak class="flex flex-wrap gap-2 pt-2 border-t border-amber-300">
                        <button type="button" @click="connectPrinterAndPrint('usb')" class="min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold">WebUSB</button>
                        <button type="button" @click="connectPrinterAndPrint('serial')" class="min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold">Web Serial</button>
                        <button type="button" @click="connectPrinterAndPrint('bluetooth')" class="min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold">Bluetooth BLE</button>
                        <button type="button" @click="connectPrinterAndPrint('rawbt')" class="min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold">RawBT Android</button>
                    </div>
                </div>
            </template>
        </section>

        {{-- Pesan error validasi --}}
        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-300 bg-[#FEE2E2] p-4 space-y-1 text-sm text-[#991B1B]">
                @foreach ($errors->all() as $error)
                    <p class="font-medium">{{ $error }}</p>
                @endforeach
            </div>
        @endif

        {{-- Info pembatalan transaksi --}}
        @if ($sale->status === 'cancelled')
            <section class="rounded-2xl border border-red-300 bg-[#FEE2E2] p-5 space-y-1.5 text-sm text-[#991B1B]">
                <h2 class="font-bold">Transaksi Dibatalkan</h2>
                <p>
                    Dibatalkan oleh: <span class="font-semibold">{{ $sale->cancelledByUser?->name ?? 'Sistem' }}</span>
                    pada {{ $sale->cancelled_at?->format('d M Y, H:i') ?? '-' }}
                </p>
                <p>Alasan: <span class="font-semibold">{{ $sale->cancellation_reason }}</span></p>
            </section>
        @endif

        {{-- Kartu info transaksi --}}
        <section class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">Kasir &amp; Shift</p>
                <p class="text-base font-bold text-slate-900">{{ $sale->user?->name ?? 'Pengguna' }}</p>
                <p class="text-xs text-slate-600">
                    @if ($sale->cashShift)
                        Shift #{{ $sale->cashShift->id }} ({{ $sale->cashShift->isOpen() ? 'Aktif' : 'Ditutup' }})
                    @else
                        Tanpa Shift Terkait
                    @endif
                </p>
            </div>

            <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">Pembayaran</p>
                <p class="text-base font-bold text-slate-900">{{ $methodLabel }} ({{ $paymentStatusLabel }})</p>
                <p class="text-xs text-slate-600">
                    Dibayar: {{ $formatRupiah($sale->payment?->amount_paid) }} | Kembalian: {{ $formatRupiah($sale->payment?->change_amount) }}
                </p>
                @if ($sale->payment?->reference_number)
                    <p class="text-xs font-medium text-[#005BA6]">Ref: {{ $sale->payment->reference_number }}</p>
                @endif
            </div>

            <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">Total Transaksi</p>
                <p class="text-2xl font-bold text-[#005BA6]">{{ $formatRupiah($sale->total_amount) }}</p>
                <p class="text-xs text-slate-600">{{ $sale->items->count() }} baris item</p>
            </div>
        </section>

        {{-- Tabel daftar item --}}
        <section class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200">
                <h2 class="text-base font-bold text-slate-900">Rincian Barang</h2>
            </div>

            <div class="hidden md:block overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-5 py-3">Produk</th>
                            <th class="px-5 py-3 text-right">Harga Satuan</th>
                            <th class="px-5 py-3 text-right">Jumlah</th>
                            <th class="px-5 py-3 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @foreach ($sale->items as $item)
                            <tr>
                                <td class="px-5 py-3.5">
                                    <p class="font-semibold text-slate-900">{{ $item->product_name }}</p>
                                    @if ($item->product)
                                        <p class="text-xs text-slate-600">Kode: {{ $item->product->code }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 text-right text-slate-800">{{ $formatRupiah($item->price) }}</td>
                                <td class="px-5 py-3.5 text-right text-slate-800">{{ $item->quantity }}</td>
                                <td class="px-5 py-3.5 text-right font-bold text-slate-900">{{ $formatRupiah($item->subtotal) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-slate-50 border-t border-slate-200">
                        <tr>
                            <td colspan="3" class="px-5 py-3.5 text-right font-bold text-slate-900">Total Tagihan</td>
                            <td class="px-5 py-3.5 text-right text-base font-bold text-[#005BA6]">{{ $formatRupiah($sale->total_amount) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="md:hidden divide-y divide-slate-200">
                @foreach ($sale->items as $item)
                    <div class="p-4 space-y-1">
                        <p class="font-semibold text-slate-900">{{ $item->product_name }}</p>
                        <div class="flex items-center justify-between gap-2 text-xs text-slate-600">
                            <span>{{ $item->quantity }} x {{ $formatRupiah($item->price) }}</span>
                            <span class="text-sm font-bold text-slate-900">{{ $formatRupiah($item->subtotal) }}</span>
                        </div>
                    </div>
                @endforeach
                <div class="p-4 bg-slate-50 flex items-center justify-between gap-2">
                    <span class="text-sm font-bold text-slate-900">Total Tagihan</span>
                    <span class="text-base font-bold text-[#005BA6]">{{ $formatRupiah($sale->total_amount) }}</span>
                </div>
            </div>
        </section>

        {{-- Aksi konfirmasi bayar atau batal pending --}}
        @if ($sale->status === 'pending')
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                @can('confirmPayment', $sale)
                    <section class="lg:col-span-7 bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 space-y-4">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Konfirmasi Pelunasan</h2>
                            <p class="mt-1 text-xs text-slate-600">
                                Stok produk akan dipotong secara atomik saat pembayaran dikonfirmasi lunas.
                            </p>
                        </div>

                        @if ($shiftIsClosed)
                            <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] p-3.5 text-xs font-medium text-[#991B1B]">
                                Shift #{{ $sale->cashShift->id }} sudah ditutup sehingga transaksi ini tidak dapat dilunasi.
                            </div>
                        @else
                            <form method="POST" action="{{ route('transactions.confirm-payment', $sale) }}" class="space-y-4">
                                @csrf

                                <div class="grid grid-cols-2 gap-2">
                                    <label class="flex items-center justify-center min-h-11 px-3 py-2 rounded-xl border text-sm font-semibold transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-[#0072CE]"
                                        :class="method === 'cash' ? 'border-[#0072CE] bg-[#EFF6FF] text-[#005BA6]' : 'border-slate-300 bg-white text-slate-700'">
                                        <input type="radio" name="method" value="cash" x-model="method" class="sr-only">
                                        <span>Tunai</span>
                                    </label>
                                    <label class="flex items-center justify-center min-h-11 px-3 py-2 rounded-xl border text-sm font-semibold transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-[#0072CE]"
                                        :class="method === 'qris' ? 'border-[#0072CE] bg-[#EFF6FF] text-[#005BA6]' : 'border-slate-300 bg-white text-slate-700'">
                                        <input type="radio" name="method" value="qris" x-model="method" class="sr-only">
                                        <span>QRIS</span>
                                    </label>
                                </div>

                                <div x-show="method === 'cash'" class="space-y-3">
                                    <div>
                                        <label for="detail-amount-paid" class="block text-sm font-semibold text-slate-900 mb-1">
                                            Uang Tunai Diterima (Rp)
                                        </label>
                                        <div class="flex flex-wrap gap-2">
                                            <input
                                                id="detail-amount-paid"
                                                type="number"
                                                name="amount_paid"
                                                min="0"
                                                step="0.01"
                                                x-model="amountPaid"
                                                :disabled="method !== 'cash'"
                                                :required="method === 'cash'"
                                                placeholder="Masukkan nominal bayar"
                                                class="flex-1 min-w-45 min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                                            >
                                            <button
                                                type="button"
                                                @click="setExactCash()"
                                                class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border border-blue-200 bg-[#EFF6FF] hover:bg-blue-100 text-[#005BA6] text-xs font-semibold"
                                            >
                                                Uang Pas
                                            </button>
                                        </div>
                                    </div>

                                    <div
                                        class="rounded-xl border px-3.5 py-2.5 flex items-center justify-between gap-2 text-sm font-semibold"
                                        :class="isCashInsufficient() ? 'border-amber-300 bg-[#FEF3C7] text-[#92400E]' : 'border-emerald-200 bg-[#DCFCE7] text-[#166534]'"
                                    >
                                        <span x-text="isCashInsufficient() ? 'Status Tunai' : 'Kembalian'"></span>
                                        <span x-text="isCashInsufficient() ? 'Nominal belum mencukupi' : formatRupiah(cashChange())"></span>
                                    </div>
                                </div>

                                <div x-show="method === 'qris'" x-cloak class="space-y-3">
                                    @if ($qrisImageUrl)
                                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-center">
                                            <img
                                                src="{{ $qrisImageUrl }}"
                                                alt="Kode QRIS {{ $storeSetting->store_name }}"
                                                width="180"
                                                height="180"
                                                class="mx-auto w-44 h-44 object-contain rounded-xl border border-slate-200 bg-white p-2"
                                            >
                                        </div>
                                    @else
                                        <div class="rounded-xl border border-amber-300 bg-[#FEF3C7] p-3 text-xs font-medium text-[#92400E]">
                                            Gambar QRIS belum diunggah Admin. Pastikan dana QRIS sudah masuk ke rekening toko sebelum konfirmasi.
                                        </div>
                                    @endif

                                    <div>
                                        <label for="detail-qris-ref" class="block text-sm font-semibold text-slate-900 mb-1">
                                            Nomor Referensi / RRN (Opsional)
                                        </label>
                                        <input
                                            id="detail-qris-ref"
                                            type="text"
                                            name="reference_number"
                                            :disabled="method !== 'qris'"
                                            maxlength="100"
                                            value="{{ $safeOld('reference_number', '') }}"
                                            placeholder="Contoh: RRN 1234567890"
                                            class="w-full min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                                        >
                                    </div>
                                </div>

                                <button
                                    type="submit"
                                    class="w-full inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-xl bg-[#15803D] hover:bg-[#166534] text-white text-sm font-semibold"
                                >
                                    Konfirmasi Lunas
                                </button>
                            </form>
                        @endif
                    </section>
                @endcan

                @can('cancelPending', $sale)
                    <section class="lg:col-span-5 bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 space-y-4">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Batalkan Pesanan Pending</h2>
                            <p class="mt-1 text-xs text-slate-600">
                                Pembatalan pesanan pending tidak mengubah stok karena stok belum pernah dikurangi.
                            </p>
                        </div>

                        <form method="POST" action="{{ route('transactions.cancel-pending', $sale) }}" class="space-y-4">
                            @csrf
                            <div>
                                <label for="cancel-pending-reason" class="block text-sm font-semibold text-slate-900 mb-1">
                                    Alasan Pembatalan
                                </label>
                                <textarea
                                    id="cancel-pending-reason"
                                    name="reason"
                                    rows="3"
                                    maxlength="500"
                                    required
                                    placeholder="Contoh: Pembeli membatalkan pesanan"
                                    @error('reason')
                                        aria-invalid="true"
                                        aria-describedby="cancel-pending-reason-error"
                                    @enderror
                                    class="w-full px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('reason') ? 'border-red-600' : 'border-slate-300' }}"
                                >{{ $safeOld('reason', '') }}</textarea>
                                @error('reason')
                                    <p id="cancel-pending-reason-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                                @enderror
                            </div>

                            <button
                                type="submit"
                                class="w-full inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-xl bg-[#DC2626] hover:bg-[#B91C1C] text-white text-sm font-semibold"
                            >
                                Batalkan Transaksi Pending
                            </button>
                        </form>
                    </section>
                @endcan
            </div>
        @endif

        {{-- Bagian batal transaksi selesai (Admin) --}}
        @if ($sale->status === 'completed')
            @can('cancelCompleted', $sale)
                <section class="bg-white border border-red-200 rounded-2xl p-5 sm:p-6 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <div class="min-w-0">
                            <h2 class="text-lg font-bold text-slate-900">Pembatalan Transaksi Selesai (Khusus Admin)</h2>
                            <p class="mt-1 text-sm text-slate-600">
                                Membatalkan transaksi lunas akan mengembalikan stok barang tepat satu kali dan menandai status pembayaran sebagai refund.
                            </p>
                            @if ($shiftIsClosed)
                                <p class="mt-1.5 text-xs font-medium text-[#92400E]">
                                    Catatan: Shift #{{ $sale->cashShift->id }} sudah ditutup. Arsip expected_cash dan selisih shift tersebut tetap tidak diubah, dan pengembalian dana dicatat di log aktivitas sebagai koreksi pasca-shift.
                                </p>
                            @endif
                        </div>

                        <button
                            type="button"
                            @click="openCancelCompletedModal($el)"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-xl bg-[#DC2626] hover:bg-[#B91C1C] text-white text-sm font-semibold shrink-0"
                        >
                            Batalkan Transaksi Selesai
                        </button>
                    </div>
                </section>

                {{-- Modal batal transaksi selesai --}}
                <div
                    x-show="cancelCompletedOpen"
                    x-cloak
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="cancel-completed-title"
                    class="fixed inset-0 z-50 flex items-center justify-center p-4"
                >
                    <div class="fixed inset-0 bg-slate-900/50" @click="closeCancelCompletedModal()" aria-hidden="true"></div>
                    <div class="relative z-10 w-full max-w-md max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl bg-white border border-slate-200 shadow-xl p-5 sm:p-6 space-y-4">
                        <div>
                            <h3 id="cancel-completed-title" class="text-lg font-bold text-slate-900">
                                Konfirmasi Pembatalan {{ $sale->invoice_number }}
                            </h3>
                            <p class="mt-1 text-xs text-slate-600">
                                Aksi ini akan mengembalikan stok seluruh barang pada transaksi ini dan mengubah status pembayaran menjadi refunded.
                            </p>
                        </div>

                        <form method="POST" action="{{ route('transactions.cancel-completed', $sale) }}" class="space-y-4">
                            @csrf
                            <div>
                                <label for="admin-cancel-reason" class="block text-sm font-semibold text-slate-900 mb-1">
                                    Alasan Pembatalan
                                </label>
                                <textarea
                                    id="admin-cancel-reason"
                                    x-ref="adminCancelReasonInput"
                                    name="reason"
                                    rows="3"
                                    maxlength="500"
                                    required
                                    placeholder="Tuliskan alasan retur atau pembatalan transaksi..."
                                    @error('reason')
                                        aria-invalid="true"
                                        aria-describedby="admin-cancel-reason-error"
                                    @enderror
                                    class="w-full px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('reason') ? 'border-red-600' : 'border-slate-300' }}"
                                >{{ $safeOld('reason', '') }}</textarea>
                                @error('reason')
                                    <p id="admin-cancel-reason-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="flex flex-wrap items-center justify-end gap-2">
                                <button
                                    type="button"
                                    @click="closeCancelCompletedModal()"
                                    class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-sm font-semibold"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#DC2626] hover:bg-[#B91C1C] text-white text-sm font-semibold"
                                >
                                    Ya, Batalkan &amp; Kembalikan Stok
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            @endcan
        @endif
    </div>
</x-layouts.app>

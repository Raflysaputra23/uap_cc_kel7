@php
    $safeOld = static function (string $key, mixed $default = ''): string {
        $val = old($key, $default);

        return is_scalar($val) ? (string) $val : (string) $default;
    };

    $hasOpenShift = $activeShift !== null;
    $qrisImageUrl = $storeSetting->qrisImageUrl();
    $posConfig = [
        'products' => $productsPayload,
        'pendingSales' => $pendingPayload,
        'hasOpenShift' => $hasOpenShift,
        'autoPromptShift' => ! $hasOpenShift || $errors->has('opening_cash') || $errors->has('notes'),
        'qrisImageUrl' => $qrisImageUrl,
        'routes' => [
            'products' => route('pos.products'),
            'pending' => route('pos.pending'),
            'checkout' => route('pos.checkout'),
            'updatePendingItemsTemplate' => str_replace('999999', '__ID__', route('pos.sales.update-pending-items', ['sale' => 999999])),
            'confirmTemplate' => str_replace('999999', '__ID__', route('pos.sales.confirm-payment', ['sale' => 999999])),
            'cancelPendingTemplate' => str_replace('999999', '__ID__', route('pos.sales.cancel-pending', ['sale' => 999999])),
        ],
    ];
@endphp

<x-layouts.app title="Kasir (POS)" :focus="$hasOpenShift">
    <div
        class="space-y-5 pb-24 md:pb-0"
        x-data="kamartPosTerminal(@js($posConfig))"
        @keydown.escape.window="handleEscape()"
    >
        @if (! $hasOpenShift)
            <section class="bg-white border border-slate-200 rounded-2xl p-4 sm:p-5">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="min-w-0">
                        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Kasir (POS)</h1>
                        <p class="mt-0.5 text-sm text-slate-600">
                            Tambah barang ke keranjang, buat pesanan pending, lalu konfirmasi lunas Tunai atau QRIS.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <a
                            href="{{ route('transactions.index') }}"
                            class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-xs font-semibold"
                        >
                            Riwayat Transaksi
                        </a>
                    </div>
                </div>

                <div role="alert" class="mt-4 rounded-xl border border-amber-300 bg-[#FEF3C7] px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-[#92400E]">Shift kasir belum dibuka</p>
                        <p class="text-xs text-[#92400E]">Buka shift kasir terlebih dahulu dengan mengisi modal awal laci sebelum mencatat penjualan.</p>
                    </div>
                    <button
                        type="button"
                        @click="openShiftModal($el)"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-xs font-semibold shrink-0"
                    >
                        Buka Shift Sekarang
                    </button>
                </div>
            </section>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-12 gap-4 lg:gap-5 items-start">
            <section aria-label="Katalog produk POS" class="md:col-span-7 xl:col-span-8 min-w-0 space-y-4">
                <div class="bg-white border border-slate-200 rounded-2xl p-4 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-end gap-2.5">
                        <div class="flex-1 min-w-0">
                            <label for="pos-search-input" class="block text-xs font-semibold text-slate-700 mb-1">
                                Cari Produk
                            </label>
                            <input
                                id="pos-search-input"
                                x-ref="posSearchInput"
                                type="text"
                                x-model="search"
                                @keydown.enter.prevent="handleSearchEnter()"
                                placeholder="Ketik nama, kode SKU, atau scan barcode..."
                                class="w-full min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900 placeholder:text-slate-500"
                            >
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button
                                type="button"
                                @click="openCameraScanner($el)"
                                class="inline-flex items-center justify-center gap-1.5 min-h-11 px-3.5 py-2 rounded-xl border border-[#0072CE] bg-[#EFF6FF] hover:bg-blue-100 text-[#005BA6] text-xs font-semibold transition-colors"
                            >
                                <x-lucide-camera class="w-4 h-4 shrink-0" aria-hidden="true" />
                                <span>Scan Kamera</span>
                            </button>

                            <button
                                type="button"
                                @click="toggleScannerSound()"
                                :aria-pressed="scannerSoundEnabled ? 'true' : 'false'"
                                :title="scannerSoundEnabled ? 'Matikan suara beep scanner' : 'Aktifkan suara beep scanner'"
                                class="inline-flex items-center justify-center gap-1.5 min-h-11 px-3 py-2 rounded-xl border text-xs font-semibold transition-colors"
                                :class="scannerSoundEnabled ? 'border-slate-300 bg-white hover:bg-slate-100 text-slate-700' : 'border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900'"
                            >
                                <span x-show="scannerSoundEnabled">
                                    <x-lucide-volume-2 class="w-4 h-4 shrink-0" aria-hidden="true" />
                                </span>
                                <span x-show="!scannerSoundEnabled" x-cloak>
                                    <x-lucide-volume-x class="w-4 h-4 shrink-0" aria-hidden="true" />
                                </span>
                                <span x-text="scannerSoundEnabled ? 'Beep On' : 'Bisu'"></span>
                            </button>

                            <button
                                type="button"
                                x-show="search !== '' || selectedCategoryId !== 'all'"
                                x-cloak
                                @click="search = ''; selectedCategoryId = 'all'"
                                class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold"
                            >
                                Reset
                            </button>

                            <button
                                type="button"
                                @click="refreshProducts()"
                                :disabled="productsLoading"
                                class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold"
                            >
                                <span x-show="!productsLoading">
                                    <x-lucide-refresh-cw class="w-4 h-4 shrink-0" aria-hidden="true" />
                                </span>
                                <span x-show="productsLoading" x-cloak>
                                    <x-lucide-refresh-cw class="w-4 h-4 shrink-0 animate-spin" aria-hidden="true" />
                                </span>
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filter kategori produk">
                        <button
                            type="button"
                            @click="selectedCategoryId = 'all'"
                            class="min-h-11 px-3.5 py-2 rounded-xl border text-xs font-semibold transition-colors"
                            :class="selectedCategoryId === 'all' ? 'border-[#0072CE] bg-[#0072CE] text-white' : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100'"
                        >
                            Semua Kategori
                        </button>
                        @foreach ($categories as $category)
                            <button
                                type="button"
                                @click="selectedCategoryId = '{{ $category->id }}'"
                                class="min-h-11 px-3.5 py-2 rounded-xl border text-xs font-semibold transition-colors"
                                :class="selectedCategoryId === '{{ $category->id }}' ? 'border-[#0072CE] bg-[#0072CE] text-white' : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100'"
                            >
                                {{ $category->name }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <template x-if="scanNotice !== null">
                    <div
                        role="status"
                        aria-live="polite"
                        class="rounded-xl border px-4 py-3 flex items-center justify-between gap-3 text-xs font-semibold"
                        :class="scanNotice.status === 'success' ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : 'border-red-300 bg-[#FEE2E2] text-[#991B1B]'"
                    >
                        <p class="min-w-0" x-text="scanNotice.message"></p>
                        <button
                            type="button"
                            @click="clearScanNotice()"
                            class="shrink-0 inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-black/5"
                            aria-label="Tutup notifikasi scan"
                        >
                            <x-lucide-x class="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>
                </template>

                <div
                    x-show="productsLoading"
                    x-cloak
                    role="status"
                    class="rounded-xl border border-blue-200 bg-[#EFF6FF] px-4 py-3 text-xs font-semibold text-[#005BA6]"
                >
                    Memuat katalog produk terbaru...
                </div>

                <template x-if="productsError !== ''">
                    <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] p-4 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm font-medium text-[#991B1B]" x-text="productsError"></p>
                        <button
                            type="button"
                            @click="refreshProducts()"
                            class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg bg-[#DC2626] text-white text-xs font-semibold"
                        >
                            Coba Lagi
                        </button>
                    </div>
                </template>

                <template x-if="!productsLoading && productsError === '' && filteredProducts().length === 0">
                    <div class="bg-white border border-slate-200 rounded-2xl p-8 text-center">
                        <p class="text-base font-bold text-slate-900">Tidak ada produk aktif ditemukan</p>
                        <p class="mt-1 text-sm text-slate-600">
                            Ubah kata kunci pencarian atau pilih kategori lain untuk melihat produk yang tersedia.
                        </p>
                        <button
                            type="button"
                            @click="search = ''; selectedCategoryId = 'all'"
                            class="mt-4 inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                        >
                            Tampilkan Semua Produk
                        </button>
                    </div>
                </template>

                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-3">
                    <template x-for="product in filteredProducts()" :key="product.id">
                        <button
                            type="button"
                            @click="addToCart(product, $el)"
                            :disabled="product.stock <= 0"
                            class="group text-left bg-white border border-slate-200 rounded-2xl p-3.5 transition-colors flex flex-col justify-between gap-3 min-w-0 min-h-11"
                            :class="product.stock <= 0 ? 'opacity-65 bg-slate-50 border-slate-200' : 'hover:border-[#0072CE] hover:bg-[#EFF6FF]/40'"
                        >
                            <div class="flex items-start gap-3 min-w-0 w-full">
                                <template x-if="product.image_url">
                                    <img
                                        :src="product.image_url"
                                        :alt="product.name"
                                        width="48"
                                        height="48"
                                        class="w-12 h-12 rounded-xl object-cover border border-slate-200 bg-white shrink-0"
                                    >
                                </template>
                                <template x-if="!product.image_url">
                                    <div
                                        class="w-12 h-12 rounded-xl border border-[#BFDBFE] bg-[#EFF6FF] text-[#005BA6] flex items-center justify-center text-sm font-bold shrink-0"
                                        aria-hidden="true"
                                        x-text="productInitials(product)"
                                    ></div>
                                </template>

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-1.5">
                                        <p class="text-sm font-bold text-slate-900 line-clamp-2" x-text="product.name"></p>
                                        <template x-if="cartQtyFor(product.id) > 0">
                                            <span
                                                class="px-2 py-0.5 rounded-full bg-[#0072CE] text-white text-xs font-bold shrink-0"
                                                x-text="cartQtyFor(product.id) + 'x'"
                                            ></span>
                                        </template>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-600 truncate">
                                        <span x-text="product.code"></span>
                                        <template x-if="product.barcode">
                                            <span> | <span x-text="product.barcode"></span></span>
                                        </template>
                                        <span> | </span>
                                        <span x-text="product.category_name"></span>
                                    </p>
                                </div>
                            </div>

                            <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-2 w-full">
                                <span class="text-sm font-bold text-[#005BA6]" x-text="formatRupiah(product.selling_price)"></span>
                                <span
                                    class="px-2 py-0.5 rounded-md border text-[11px] font-semibold shrink-0"
                                    :class="product.stock <= 0
                                        ? 'border-red-300 bg-[#FEE2E2] text-[#991B1B]'
                                        : (product.is_low_stock
                                            ? 'border-amber-300 bg-[#FEF3C7] text-[#92400E]'
                                            : 'border-emerald-200 bg-[#DCFCE7] text-[#166534]')"
                                    x-text="product.stock <= 0 ? 'Stok Habis' : ('Stok: ' + product.stock + ' ' + product.unit)"
                                ></span>
                            </div>
                        </button>
                    </template>
                </div>
            </section>

            <aside aria-label="Keranjang belanja dan antrean pending" class="hidden md:block md:col-span-5 xl:col-span-4 md:sticky md:top-20 min-w-0">
                @include('pos._cart-panel', ['isMobileDrawer' => false])
            </aside>
        </div>

        <div class="md:hidden fixed inset-x-0 bottom-0 z-30 bg-white border-t border-slate-200 shadow-lg">
            <div
                x-show="checkoutError !== '' && !mobileDrawerOpen"
                x-cloak
                role="alert"
                class="border-b border-red-300 bg-[#FEE2E2] px-4 py-2 flex items-center justify-between gap-2 text-xs font-medium text-[#991B1B]"
            >
                <span class="min-w-0 flex-1" x-text="checkoutError"></span>
                <button
                    type="button"
                    @click="checkoutError = ''"
                    aria-label="Tutup peringatan keranjang"
                    class="inline-flex items-center justify-center min-w-8 min-h-8 rounded-md text-[#991B1B] hover:bg-red-200 shrink-0"
                >
                    <x-lucide-x class="w-4 h-4" aria-hidden="true" />
                </button>
            </div>
            <div class="px-4 py-3 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium text-slate-600">
                        <span x-text="cartCount()">0</span> item di keranjang
                        <template x-if="pendingSales.length > 0">
                            <span> | <span x-text="pendingSales.length"></span> pending</span>
                        </template>
                    </p>
                    <p class="text-base font-bold text-slate-900 truncate" x-text="formatRupiah(cartTotal())">Rp 0</p>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        @click="rightTab = 'pending'; mobileDrawerOpen = true"
                        x-show="pendingSales.length > 0"
                        x-cloak
                        class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-xl border border-amber-300 bg-[#FEF3C7] text-[#92400E] text-xs font-semibold"
                    >
                        Pending (<span x-text="pendingSales.length"></span>)
                    </button>

                    <button
                        type="button"
                        @click="rightTab = 'cart'; mobileDrawerOpen = true"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                    >
                        Lihat Keranjang
                    </button>
                </div>
            </div>
        </div>

        <div
            x-show="mobileDrawerOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-label="Keranjang belanja seluler"
            class="md:hidden fixed inset-0 z-40 flex items-end"
        >
            <div class="fixed inset-0 bg-slate-900/50" @click="mobileDrawerOpen = false" aria-hidden="true"></div>
            <div class="relative z-10 w-full max-h-[88dvh] overflow-y-auto rounded-t-2xl bg-white border-t border-slate-200 p-4 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-base font-bold text-slate-900">Keranjang &amp; Antrean</h2>
                    <button
                        type="button"
                        @click="mobileDrawerOpen = false"
                        class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-slate-700 text-xs font-semibold"
                    >
                        Tutup
                    </button>
                </div>

                @include('pos._cart-panel', ['isMobileDrawer' => true])
            </div>
        </div>

        <div
            x-show="openShiftModalOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="open-shift-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
        >
            <div class="fixed inset-0 bg-slate-900/50" @click="closeShiftModal()" aria-hidden="true"></div>
            <div class="relative z-10 w-full max-w-md max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl bg-white border border-slate-200 shadow-xl p-5 sm:p-6 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 id="open-shift-modal-title" class="text-lg font-bold text-slate-900">Buka Shift Kasir</h2>
                        <p class="mt-1 text-xs text-slate-600">
                            Masukkan modal awal uang tunai di laci kasir (boleh diisi Rp 0) untuk memulai transaksi POS.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeShiftModal()"
                        aria-label="Tutup dialog buka shift"
                        class="inline-flex items-center justify-center min-w-9 min-h-9 rounded-lg border border-red-200 text-red-700 hover:bg-red-100 text-sm font-semibold"
                    >
                        <x-lucide-x class="w-5 h-5 text-red-500" aria-hidden="true" />
                    </button>
                </div>

                <form method="POST" action="{{ route('shifts.open') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="redirect_to" value="pos">

                    <div x-data="{ val: @js($safeOld('opening_cash', '0')), get step() { const raw = String(this.val ?? '').trim(); if (raw === '') return '5000'; const n = Number(raw); return Number.isInteger(n) && n % 5000 === 0 ? '5000' : '0.01'; } }">
                        <label for="pos-opening-cash" class="block text-sm font-semibold text-slate-900 mb-1">
                            Modal Awal Kas (Rp)
                        </label>
                        <input
                            id="pos-opening-cash"
                            x-ref="shiftOpeningCashInput"
                            type="number"
                            name="opening_cash"
                            min="0"
                            step="5000"
                            x-model="val"
                            :step="step"
                            required
                            value="{{ $safeOld('opening_cash', '0') }}"
                            class="w-full min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                        >
                        @error('opening_cash')
                            <p class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="pos-opening-notes" class="block text-sm font-semibold text-slate-900 mb-1">
                            Catatan Shift (Opsional)
                        </label>
                        <textarea
                            id="pos-opening-notes"
                            name="notes"
                            rows="2"
                            maxlength="1000"
                            placeholder="Contoh: Shift pagi laci kasir siap"
                            @error('notes')
                                aria-invalid="true"
                                aria-describedby="pos-shift-notes-error"
                            @enderror
                            class="w-full px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('notes') ? 'border-red-600' : 'border-slate-300' }}"
                        >{{ $safeOld('notes', '') }}</textarea>
                        @error('notes')
                            <p id="pos-shift-notes-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="closeShiftModal()"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-sm font-semibold"
                        >
                            Nanti Saja
                        </button>
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center min-h-11 px-5 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                        >
                            Mulai Shift
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal konfirmasi pembayaran --}}
        <div
            x-show="paymentModalOpen && activePendingSale !== null"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="payment-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
        >
            <div class="fixed inset-0 bg-slate-900/50" @click="closePaymentModal()" aria-hidden="true"></div>
            <div class="relative z-10 w-full max-w-xl max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl bg-white border border-slate-200 shadow-xl p-5 sm:p-6 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md border border-amber-300 bg-[#FEF3C7] text-[#92400E] text-xs font-semibold">
                            Menunggu Pembayaran
                        </span>
                        <h2 id="payment-modal-title" class="mt-1.5 text-lg font-bold text-slate-900">
                            Konfirmasi Pembayaran <span class="text-xs px-2 py-1 rounded-xl bg-slate-200 border border-slate-300" x-text="activePendingSale ? activePendingSale.invoice_number : ''"></span>
                        </h2>
                    </div>
                    <button
                        type="button"
                        @click="closePaymentModal()"
                        :disabled="paymentLoading || pendingItemsSaving"
                        aria-label="Tutup modal pembayaran"
                        class="inline-flex items-center justify-center min-w-9 min-h-9 rounded-lg border border-red-200 text-red-700 hover:bg-red-100 disabled:opacity-40 text-xs font-semibold"
                    >
                        <x-lucide-x class="w-5 h-5 text-red-500" aria-hidden="true" />
                    </button>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-2.5">
                    <div class="flex items-center justify-between gap-2 pb-1.5 border-b border-slate-200">
                        <p class="text-[11px] font-semibold text-slate-600">
                            Daftar Barang: <span class="text-[10px] font-normal text-slate-500">(Tips: Hilangkan checklist untuk mencoret)</span>
                        </p>
                        <button
                            type="button"
                            x-show="hasPaymentItemChanges()"
                            x-cloak
                            @click="resetPaymentDraftItems()"
                            :disabled="paymentLoading || pendingItemsSaving"
                            class="text-[11px] font-semibold text-[#005BA6] hover:underline disabled:opacity-40 shrink-0"
                        >
                            Reset Perubahan
                        </button>
                    </div>

                    <div class="max-h-56 overflow-y-auto divide-y divide-slate-200 pr-1 text-xs">
                        <template x-for="line in paymentDraftItems" :key="line.sale_item_id">
                            <div class="py-2 first:pt-0 last:pb-0 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <label class="flex items-start gap-2.5 min-w-0 flex-1 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        :checked="!line.excluded"
                                        @change="toggleDraftItemExcluded(line)"
                                        :disabled="paymentLoading || pendingItemsSaving"
                                        class="mt-0.5 w-4 h-4 rounded border-slate-400 text-[#0072CE] focus:ring-[#0072CE] shrink-0 cursor-pointer"
                                    >
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block text-xs sm:text-sm font-semibold break-words"
                                            :class="line.excluded ? 'line-through text-slate-500' : 'text-slate-900'"
                                            x-text="line.product_name"
                                        ></span>
                                        <span class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-600">
                                            <span x-text="formatRupiah(line.price) + ' / ' + (line.product_unit || 'pcs')"></span>
                                            <template x-if="line.excluded">
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded border border-red-200 bg-[#FEE2E2] text-[#991B1B] font-semibold">
                                                    Dicoret
                                                </span>
                                            </template>
                                            <template x-if="!line.excluded && line.quantity !== line.original_quantity">
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded border border-blue-200 bg-[#EFF6FF] text-[#005BA6] font-semibold" x-text="'Awal: ' + line.original_quantity"></span>
                                            </template>
                                            <template x-if="!line.excluded">
                                                <span class="text-slate-500" x-text="isDraftItemProductActive(line) ? ('Stok: ' + availableStockForDraftItem(line)) : 'Produk nonaktif'"></span>
                                            </template>
                                        </span>
                                    </span>
                                </label>

                                <div class="flex items-center justify-between sm:justify-end gap-2.5 pl-6 sm:pl-0 shrink-0">
                                    <div class="inline-flex items-center gap-1">
                                        <button
                                            type="button"
                                            @click="decrementDraftQty(line)"
                                            :disabled="line.excluded || line.quantity <= 1 || paymentLoading || pendingItemsSaving"
                                            :aria-label="'Kurangi jumlah ' + line.product_name"
                                            class="inline-flex items-center justify-center min-w-9 min-h-9 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed text-slate-900"
                                        >
                                            <x-lucide-minus class="w-3.5 h-3.5" aria-hidden="true" />
                                        </button>
                                        <span
                                            class="w-8 text-center text-xs sm:text-sm font-bold"
                                            :class="line.excluded ? 'line-through text-slate-400' : 'text-slate-900'"
                                            x-text="line.quantity"
                                        ></span>
                                        <button
                                            type="button"
                                            @click="incrementDraftQty(line)"
                                            :disabled="!canIncrementDraftQty(line) || paymentLoading || pendingItemsSaving"
                                            :aria-label="'Tambah jumlah ' + line.product_name"
                                            class="inline-flex items-center justify-center min-w-9 min-h-9 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed text-slate-900"
                                        >
                                            <x-lucide-plus class="w-3.5 h-3.5" aria-hidden="true" />
                                        </button>
                                    </div>

                                    <span
                                        class="min-w-20 text-right font-semibold"
                                        :class="line.excluded ? 'line-through text-slate-400' : 'text-slate-900'"
                                        x-text="formatRupiah(line.price * line.quantity)"
                                    ></span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <template x-if="paymentDraftItems.length > 0 && activeDraftItemCount() === 0">
                        <div role="alert" class="rounded-lg border border-red-300 bg-[#FEE2E2] px-3 py-2 text-xs font-medium text-[#991B1B]">
                            Semua barang dicoret. Minimal 1 barang harus tetap aktif, atau gunakan tombol Batalkan di bawah.
                        </div>
                    </template>

                    <div class="pt-2 border-t border-slate-200 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="text-sm font-semibold text-slate-700">Total Tagihan</span>
                            <template x-if="hasPaymentItemChanges()">
                                <p class="text-[11px] font-medium text-[#005BA6]" x-text="activeDraftItemCount() + ' item aktif' + (excludedDraftItemCount() > 0 ? ', ' + excludedDraftItemCount() + ' dicoret' : '')"></p>
                            </template>
                        </div>
                        <div class="text-right shrink-0">
                            <template x-if="hasPaymentItemChanges()">
                                <span class="block text-xs line-through text-slate-500" x-text="formatRupiah(activePendingSale ? activePendingSale.total_amount : 0)"></span>
                            </template>
                            <span class="text-xl font-bold text-[#005BA6]" x-text="formatRupiah(effectivePaymentTotal())"></span>
                        </div>
                    </div>
                </div>

                {{-- Pilihan metode bayar --}}
                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        @click="paymentMethod = 'cash'; paymentError = ''"
                        class="min-h-11 px-3 py-2 rounded-xl border text-sm font-semibold transition-colors"
                        :class="paymentMethod === 'cash' ? 'border-[#0072CE] bg-[#EFF6FF] text-[#005BA6]' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'"
                    >
                        Pembayaran Tunai
                    </button>
                    <button
                        type="button"
                        @click="paymentMethod = 'qris'; paymentError = ''"
                        class="min-h-11 px-3 py-2 rounded-xl border text-sm font-semibold transition-colors"
                        :class="paymentMethod === 'qris' ? 'border-[#0072CE] bg-[#EFF6FF] text-[#005BA6]' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'"
                    >
                        Pembayaran QRIS
                    </button>
                </div>

                {{-- Input bayar tunai --}}
                <div x-show="paymentMethod === 'cash'" class="space-y-3">
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <label for="pos-cash-tendered" class="block text-sm font-semibold text-slate-900">
                                Uang Tunai Diterima (Rp)
                            </label>
                            <p class="text-sm font-semibold text-slate-600" x-text="formatRupiah(amountPaidInput)"></p>
                        </div>
                        <input
                            id="pos-cash-tendered"
                            x-ref="cashTenderedInput"
                            type="number"
                            min="0"
                            step="0.01"
                            x-model="amountPaidInput"
                            placeholder="Masukkan nominal uang dari pembeli"
                            class="w-full min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-base font-semibold text-slate-900"
                        >
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            @click="setExactCash()"
                            class="min-h-11 px-3 py-1.5 rounded-lg border border-blue-200 bg-[#EFF6FF] hover:bg-blue-100 text-[#005BA6] text-xs font-semibold"
                        >
                            Uang Pas
                        </button>
                        @foreach ([1000, 2000, 5000, 10000, 20000, 50000, 100000] as $denom)
                            <button
                                type="button"
                                @click="setQuickCash({{ $denom }})"
                                class="min-h-11 px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 text-xs font-semibold"
                            >
                                + Rp {{ number_format($denom, 0, ',', '.') }}
                            </button>
                        @endforeach
                    </div>

                    <div
                        class="rounded-xl border px-3.5 py-2.5 flex items-center justify-between gap-2 text-sm font-semibold"
                        :class="isCashInsufficient() ? 'border-amber-300 bg-[#FEF3C7] text-[#92400E]' : 'border-emerald-200 bg-[#DCFCE7] text-[#166534]'"
                    >
                        <span x-text="isCashInsufficient() ? 'Status Tunai' : 'Kembalian'"></span>
                        <span x-text="isCashInsufficient() ? 'Nominal belum cukup' : formatRupiah(cashChangeAmount())"></span>
                    </div>
                </div>

                <div x-show="paymentMethod === 'qris'" x-cloak class="space-y-3">
                    @if ($qrisImageUrl)
                        <div class="relative rounded-xl border border-slate-200 bg-slate-50 p-4 text-center space-y-2">
                            <button
                                type="button"
                                @click="openQrisZoomModal($el)"
                                aria-label="Perbesar gambar QRIS"
                                title="Perbesar gambar QRIS"
                                class="absolute top-2.5 right-2.5 z-10 inline-flex items-center justify-center min-w-11 min-h-11 rounded-xl border border-slate-400 bg-white text-slate-800 hover:border-[#0072CE] hover:bg-[#EFF6FF] hover:text-[#005BA6] active:bg-blue-100 transition-colors"
                            >
                                <x-lucide-expand class="w-4 h-4 shrink-0" aria-hidden="true" />
                            </button>

                            <img
                                src="{{ $qrisImageUrl }}"
                                alt="Kode QRIS {{ $storeSetting->store_name }}"
                                width="220"
                                height="220"
                                class="mx-auto w-52 h-52 object-contain rounded-xl border border-slate-200 bg-white p-2"
                            >
                        </div>
                    @else
                        <div class="rounded-xl border border-amber-300 bg-[#FEF3C7] p-3.5 text-sm font-medium text-[#92400E]">
                            <span class="text-xs">Gambar QRIS toko belum diunggah oleh Admin di menu Pengaturan Toko. Pastikan dana mutasi QRIS benar-benar masuk sebelum menekan Konfirmasi Lunas.</span>
                        </div>
                    @endif

                    <div>
                        <label for="pos-qris-reference" class="block text-sm font-semibold text-slate-900 mb-1">
                            Nomor Referensi / RRN (Opsional)
                        </label>
                        <input
                            id="pos-qris-reference"
                            type="text"
                            maxlength="100"
                            x-model="referenceNumber"
                            placeholder="Contoh: RRN 1234567890"
                            class="w-full min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                        >
                    </div>
                </div>

                <template x-if="paymentError !== ''">
                    <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] px-3.5 py-2.5 text-xs font-medium text-[#991B1B]">
                        <span x-text="paymentError"></span>
                    </div>
                </template>

                <div class="pt-2 flex flex-col gap-2">
                    <button
                        type="button"
                        x-ref="confirmPaymentBtn"
                        @click="confirmPayment()"
                        :disabled="paymentLoading || pendingItemsSaving || activeDraftItemCount() === 0 || (paymentMethod === 'cash' && isCashInsufficient())"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-xl bg-[#15803D] hover:bg-[#166534] disabled:opacity-50 text-white text-sm font-semibold"
                    >
                        <span x-show="!paymentLoading">Konfirmasi Lunas</span>
                        <span x-show="paymentLoading" x-cloak>Memproses...</span>
                    </button>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            @click="holdPendingAndClose()"
                            :disabled="paymentLoading || pendingItemsSaving || activeDraftItemCount() === 0"
                            class="flex-1 inline-flex items-center justify-center min-h-11 px-3.5 py-2.5 rounded-xl border border-amber-300 bg-[#FEF3C7] hover:bg-amber-200 disabled:opacity-50 text-[#92400E] text-sm font-semibold"
                        >
                            <span x-show="!pendingItemsSaving" x-text="hasPaymentItemChanges() ? 'Simpan Perubahan ke Antrean' : 'Simpan Antrean'">Simpan Antrean</span>
                            <span x-show="pendingItemsSaving" x-cloak>Menyimpan...</span>
                        </button>
    
                        <button
                            type="button"
                            @click="openCancelModal(activePendingSale, $el)"
                            :disabled="paymentLoading || pendingItemsSaving"
                            class="flex-1 inline-flex items-center justify-center min-h-11 px-3.5 py-2.5 rounded-xl border border-red-300 bg-[#FEE2E2] hover:bg-red-200 disabled:opacity-50 text-[#991B1B] text-sm font-semibold"
                        >
                            Batalkan
                        </button>
                    </div>
                </div>
            </div>
        </div>

        @if ($qrisImageUrl)
            <div
                x-show="qrisZoomModalOpen && paymentModalOpen && activePendingSale !== null"
                x-cloak
                role="dialog"
                aria-modal="true"
                aria-labelledby="qris-zoom-modal-title"
                class="fixed inset-0 z-60 flex items-center justify-center p-3 sm:p-4"
            >
                <div class="fixed inset-0 bg-slate-900/60" @click="closeQrisZoomModal()" aria-hidden="true"></div>
                <div class="relative z-10 w-full max-w-xl max-h-[calc(100dvh-1.5rem)] sm:max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl bg-white border border-slate-200 shadow-xl p-4 sm:p-6 space-y-3 sm:space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 id="qris-zoom-modal-title" class="text-base sm:text-lg font-bold text-slate-900 truncate">
                                QRIS {{ $storeSetting->store_name }}
                            </h2>
                            <p
                                class="mt-0.5 text-sm font-semibold text-[#005BA6]"
                                x-text="activePendingSale ? ('Total Tagihan: ' + formatRupiah(effectivePaymentTotal())) : ''"
                            ></p>
                        </div>
                        <button
                            type="button"
                            x-ref="qrisZoomCloseBtn"
                            @click="closeQrisZoomModal()"
                            aria-label="Tutup perbesaran QRIS"
                            class="inline-flex items-center justify-center min-w-11 min-h-11 rounded-xl border border-red-300 bg-white text-[#991B1B] hover:bg-[#FEE2E2] active:bg-red-200 transition-colors shrink-0"
                        >
                            <x-lucide-x class="w-5 h-5 text-red-600" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-white p-3 sm:p-4 flex items-center justify-center">
                        <img
                            src="{{ $qrisImageUrl }}"
                            alt="Kode QRIS {{ $storeSetting->store_name }} diperbesar"
                            width="448"
                            height="448"
                            class="w-full max-w-md max-h-[calc(100dvh-11rem)] object-contain mx-auto"
                        >
                    </div>
                </div>
            </div>
        @endif

        <div
            x-show="cancelModalOpen && cancelTargetSale !== null"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="cancel-pending-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
        >
            <div class="fixed inset-0 bg-slate-900/50" @click="closeCancelModal()" aria-hidden="true"></div>
            <div class="relative z-10 w-full max-w-md max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl bg-white border border-slate-200 shadow-xl p-5 sm:p-6 space-y-4">
                <div>
                    <h2 id="cancel-pending-modal-title" class="text-lg font-bold text-slate-900">
                        Batalkan Pesanan <span x-text="cancelTargetSale ? cancelTargetSale.invoice_number : ''"></span>
                    </h2>
                    <p class="mt-1 text-xs text-slate-600">
                        Pesanan berstatus pending belum memotong stok produk. Masukkan alasan pembatalan untuk catatan audit.
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    @foreach (['Pembeli batal membeli', 'Salah pilih barang', 'Ubah metode transaksi'] as $quickCancelReason)
                        <button
                            type="button"
                            @click="cancelReason = '{{ $quickCancelReason }}'"
                            class="min-h-11 px-3 py-1.5 rounded-lg border border-slate-300 bg-slate-50 hover:bg-slate-100 text-slate-800 text-xs font-medium"
                        >
                            {{ $quickCancelReason }}
                        </button>
                    @endforeach
                </div>

                <div>
                    <label for="pos-cancel-reason" class="block text-sm font-semibold text-slate-900 mb-1">
                        Alasan Pembatalan
                    </label>
                    <textarea
                        id="pos-cancel-reason"
                        x-ref="cancelReasonInput"
                        rows="3"
                        maxlength="500"
                        x-model="cancelReason"
                        placeholder="Tuliskan alasan pembatalan pesanan..."
                        class="w-full px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    ></textarea>
                </div>

                <template x-if="cancelError !== ''">
                    <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] px-3.5 py-2.5 text-xs font-medium text-[#991B1B]">
                        <span x-text="cancelError"></span>
                    </div>
                </template>

                <div class="flex flex-wrap items-center justify-end gap-2">
                    <button
                        type="button"
                        @click="closeCancelModal()"
                        :disabled="cancelLoading"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-sm font-semibold"
                    >
                        Kembali
                    </button>
                    <button
                        type="button"
                        @click="submitCancelPending()"
                        :disabled="cancelLoading"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#DC2626] hover:bg-[#B91C1C] disabled:opacity-50 text-white text-sm font-semibold"
                    >
                        <span x-show="!cancelLoading">Ya, Batalkan Pesanan</span>
                        <span x-show="cancelLoading" x-cloak>Membatalkan...</span>
                    </button>
                </div>
            </div>
        </div>

        <div
            x-show="successModalOpen && lastConfirmedPayload !== null"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="payment-success-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
        >
            <div class="fixed inset-0 bg-slate-900/50" @click="closeSuccessModal()" aria-hidden="true"></div>
            <div class="relative z-10 w-full max-w-md max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl bg-white border border-slate-200 shadow-xl p-5 sm:p-6 space-y-4">
                <div class="rounded-xl border border-emerald-200 bg-[#DCFCE7] p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-[#166534]">Pembayaran Lunas</p>
                    <h2 id="payment-success-modal-title" class="mt-1 text-lg font-bold text-[#166534]" x-text="lastConfirmedPayload?.sale?.invoice_number || ''"></h2>
                    <p class="mt-1 text-sm font-semibold text-[#166534]">
                        Total: <span x-text="formatRupiah(lastConfirmedPayload?.sale?.total_amount || 0)"></span>
                    </p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-sm space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-600">Metode</span>
                        <span class="font-semibold text-slate-900" x-text="lastConfirmedPayload?.sale?.payment?.method === 'qris' ? 'QRIS' : 'Tunai'"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-600">Dibayar</span>
                        <span class="font-semibold text-slate-900" x-text="formatRupiah(lastConfirmedPayload?.sale?.payment?.amount_paid || 0)"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-600">Kembalian</span>
                        <span class="font-bold text-[#166534] text-lg" x-text="formatRupiah(lastConfirmedPayload?.sale?.payment?.change_amount || 0)"></span>
                    </div>
                </div>

                <template x-if="printNoticeStatus === 'printing'">
                    <div role="status" class="rounded-xl border border-blue-200 bg-[#EFF6FF] px-3.5 py-2.5 text-xs font-semibold text-[#005BA6]" x-text="printNoticeMessage"></div>
                </template>

                <template x-if="printNoticeStatus === 'printed'">
                    <div role="status" class="rounded-xl border border-emerald-200 bg-[#DCFCE7] px-3.5 py-2.5 text-xs font-semibold text-[#166534]" x-text="printNoticeMessage"></div>
                </template>

                <template x-if="printNoticeStatus === 'unconnected'">
                    <div role="alert" class="rounded-xl border border-amber-300 bg-[#FEF3C7] p-3.5 space-y-3 text-xs text-[#92400E]">
                        <p class="font-semibold" x-text="printNoticeMessage || 'Pembayaran berhasil, namun printer thermal belum terhubung.'"></p>

                        <template x-if="printActionError !== ''">
                            <p class="rounded-lg border border-red-300 bg-[#FEE2E2] px-2.5 py-1.5 font-medium text-[#991B1B]" x-text="printActionError"></p>
                        </template>

                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                @click="printConnectChooserOpen = !printConnectChooserOpen"
                                class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-xs font-semibold"
                            >
                                Hubungkan Printer
                            </button>

                            <button
                                type="button"
                                @click="printViaSystemDialog()"
                                class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-amber-400 bg-white hover:bg-amber-50 text-[#92400E] text-xs font-semibold"
                            >
                                Cetak via Dialog Sistem (<span x-text="lastConfirmedPayload?.receipt_paper_size || '58mm'"></span>)
                            </button>

                            <button
                                type="button"
                                @click="printNoticeStatus = ''; printConnectChooserOpen = false"
                                class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 text-xs font-semibold"
                            >
                                Tutup
                            </button>
                        </div>

                        <div x-show="printConnectChooserOpen" x-cloak class="pt-2 border-t border-amber-300 grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                :disabled="printBusy"
                                @click="connectAndPrint('usb')"
                                class="inline-flex items-center justify-center min-h-11 px-2.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
                            >
                                WebUSB
                            </button>
                            <button
                                type="button"
                                :disabled="printBusy"
                                @click="connectAndPrint('serial')"
                                class="inline-flex items-center justify-center min-h-11 px-2.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
                            >
                                Web Serial
                            </button>
                            <button
                                type="button"
                                :disabled="printBusy"
                                @click="connectAndPrint('bluetooth')"
                                class="inline-flex items-center justify-center min-h-11 px-2.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
                            >
                                Bluetooth BLE
                            </button>
                            <button
                                type="button"
                                :disabled="printBusy"
                                @click="connectAndPrint('rawbt')"
                                class="inline-flex items-center justify-center min-h-11 px-2.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
                            >
                                RawBT Android
                            </button>
                        </div>
                    </div>
                </template>

                <div class="flex flex-col sm:flex-row sm:flex-wrap gap-2">
                    <button
                        type="button"
                        @click="triggerManualPrint()"
                        :disabled="printBusy"
                        class="flex-1 inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                    >
                        Cetak Struk
                    </button>

                    <a
                        x-show="Boolean(lastConfirmedPayload?.print_url)"
                        x-cloak
                        :href="lastConfirmedPayload?.print_url || '#'"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-sm font-semibold"
                    >
                        Cetak via Dialog Sistem
                    </a>

                    <a
                        x-show="Boolean(lastConfirmedPayload?.receipt_url)"
                        x-cloak
                        :href="lastConfirmedPayload?.receipt_url || '#'"
                        class="w-full inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-sm font-semibold"
                    >
                        Detail Transaksi
                    </a>
                    <div class="w-full h-px bg-slate-300 my-1"></div>
                    <button
                        type="button"
                        x-ref="successDoneBtn"
                        @click="closeSuccessModal()"
                        class="w-full inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-xl border border-red-300 bg-red-50 hover:bg-red-100 text-red-900 text-sm font-semibold"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>

        {{-- Modal Scan Kamera POS --}}
        <div
            x-show="cameraModalOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="pos-camera-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
        >
            <div class="fixed inset-0 bg-slate-900/60" @click="closeCameraScanner()" aria-hidden="true"></div>
            <div class="relative z-10 w-full max-w-lg max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl bg-white border border-slate-200 shadow-xl p-5 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 id="pos-camera-modal-title" class="text-base font-bold text-slate-900">
                            Scan Barcode via Kamera
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-600">
                            Arahkan garis barcode mendatar di dalam kotak (jarak 12-20 cm, dan pencahayaan yang cukup).
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeCameraScanner()"
                        class="inline-flex items-center justify-center min-h-11 min-w-11 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700"
                        aria-label="Tutup kamera scanner"
                    >
                        <x-lucide-x class="w-4 h-4" aria-hidden="true" />
                    </button>
                </div>

                <template x-if="scanNotice !== null">
                    <div
                        role="status"
                        aria-live="polite"
                        class="rounded-xl border px-3.5 py-2.5 text-xs font-semibold"
                        :class="scanNotice.status === 'success' ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : 'border-red-300 bg-[#FEE2E2] text-[#991B1B]'"
                    >
                        <span x-text="scanNotice.message"></span>
                    </div>
                </template>

                <template x-if="cameraError !== ''">
                    <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] px-3.5 py-3 text-xs font-medium text-[#991B1B]" x-text="cameraError"></div>
                </template>

                <div class="rounded-xl overflow-hidden bg-slate-900 border border-slate-200 relative">
                    <div id="pos-camera-scanner-region" class="relative w-full aspect-video bg-slate-900 overflow-hidden"></div>
                    <div x-show="cameraLoading" class="absolute inset-0 flex items-center justify-center bg-slate-900/80 text-white text-xs font-semibold px-4 text-center">
                        Mengaktifkan kamera...
                    </div>
                </div>

                <div x-show="cameraActiveLabel !== '' || cameraList.length > 1" x-cloak class="flex flex-col sm:flex-row sm:items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <div class="flex-1 min-w-0">
                        <p class="text-[11px] font-medium text-slate-500">Kamera aktif</p>
                        <p class="text-xs font-semibold text-slate-800 truncate" x-text="cameraActiveLabel || 'Kamera default'"></p>
                    </div>
                    <template x-if="cameraList.length > 1">
                        <select
                            aria-label="Pilih kamera scanner POS"
                            :value="selectedCameraId"
                            :disabled="cameraLoading"
                            @change="selectCameraScanner($event.target.value)"
                            class="w-full sm:w-auto sm:max-w-56 min-h-10 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-800"
                        >
                            <template x-for="cam in cameraList" :key="cam.id">
                                <option :value="cam.id" :selected="cam.id === selectedCameraId" x-text="cam.label"></option>
                            </template>
                        </select>
                    </template>
                </div>

                <input
                    type="file"
                    x-ref="posCameraFileInput"
                    accept="image/*"
                    class="sr-only"
                    @change="scanCameraFile($event)"
                >

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            x-show="cameraCount > 1"
                            x-cloak
                            @click="switchCameraScanner()"
                            :disabled="cameraLoading"
                            class="inline-flex items-center justify-center gap-1.5 min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 text-xs font-semibold"
                        >
                            <x-lucide-refresh-cw class="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Ganti Kamera</span>
                        </button>

                        <button
                            type="button"
                            @click="$refs.posCameraFileInput.click()"
                            :disabled="cameraFileBusy"
                            class="inline-flex items-center justify-center gap-1.5 min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 disabled:opacity-60 text-slate-800 text-xs font-semibold"
                        >
                            <x-lucide-camera class="w-3.5 h-3.5" aria-hidden="true" />
                            <span x-text="cameraFileBusy ? 'Membaca Foto...' : 'Scan dari Foto'"></span>
                        </button>

                        <button
                            type="button"
                            @click="toggleScannerSound()"
                            class="inline-flex items-center justify-center gap-1.5 min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 text-xs font-semibold"
                        >
                            <span x-text="scannerSoundEnabled ? 'Suara: On' : 'Suara: Bisu'"></span>
                        </button>
                    </div>

                    <button
                        type="button"
                        @click="closeCameraScanner()"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-xs font-semibold"
                    >
                        Selesai Scan
                    </button>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>

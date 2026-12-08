@php
    $safeOld = static function (string $key, mixed $default = ''): string {
        $val = old($key, $default);

        return is_scalar($val) ? (string) $val : (string) $default;
    };

    $oldTab = $safeOld('_stock_tab', '');
    $initialInProductId = $oldTab === 'in'
        ? $safeOld('product_id', '')
        : ($prefillProductId ?? '');
    $hasActiveHistoryFilter = $filters['product_id'] !== ''
        || $filters['type'] !== ''
        || $filters['start_date'] !== ''
        || $filters['end_date'] !== '';

    $productIndexMap = $products->mapWithKeys(fn ($product): array => [
        (string) $product->id => [
            'id' => $product->id,
            'code' => $product->code,
            'name' => $product->name,
            'stock' => (int) $product->stock,
            'min_stock' => (int) $product->min_stock,
            'unit' => $product->unit,
            'is_active' => (bool) $product->is_active,
        ],
    ])->all();

    $movementTypeLabels = [
        'in' => ['label' => 'Barang Masuk', 'badge' => 'bg-[#DCFCE7] text-[#166534] border-emerald-200'],
        'out' => ['label' => 'Barang Keluar', 'badge' => 'bg-[#FEE2E2] text-[#991B1B] border-red-200'],
        'adjustment' => ['label' => 'Penyesuaian', 'badge' => 'bg-[#EFF6FF] text-[#005BA6] border-blue-200'],
        'sale' => ['label' => 'Penjualan POS', 'badge' => 'bg-slate-100 text-slate-800 border-slate-300'],
        'cancellation' => ['label' => 'Pembatalan', 'badge' => 'bg-[#FEF3C7] text-[#92400E] border-amber-300'],
    ];

    $tabs = [
        ['id' => 'in', 'label' => 'Barang Masuk'],
        ['id' => 'out', 'label' => 'Barang Keluar'],
        ['id' => 'adjustment', 'label' => 'Penyesuaian Stok'],
        ['id' => 'history', 'label' => 'Riwayat Pergerakan Stok ('.$movements->total().')'],
    ];
@endphp

<x-layouts.app title="Manajemen Stok">
    <div
        class="space-y-6"
        x-data="{
            activeTab: @js($activeTab),
            lowStockExpanded: {{ $lowStockProducts->count() <= 8 ? 'true' : 'false' }},
            productsMap: @js($productIndexMap),
            inProductId: @js($initialInProductId),
            inQuantity: @js($oldTab === 'in' ? $safeOld('quantity', '1') : '1'),
            outProductId: @js($oldTab === 'out' ? $safeOld('product_id', '') : ''),
            outQuantity: @js($oldTab === 'out' ? $safeOld('quantity', '1') : '1'),
            outReason: @js($oldTab === 'out' ? $safeOld('reason', '') : ''),
            outReasonCustomSelected: @js($oldTab === 'out' && trim($safeOld('reason', '')) !== '' && !in_array(strtolower(trim($safeOld('reason', ''))), ['rusak', 'hilang', 'kedaluwarsa', 'kebutuhan internal'], true)),
            adjProductId: @js($oldTab === 'adjustment' ? $safeOld('product_id', '') : ''),
            adjActualStock: @js($oldTab === 'adjustment' ? $safeOld('actual_stock', '') : ''),
            inSubmitting: false,
            outSubmitting: false,
            adjSubmitting: false,

            selectedProduct(id) {
                if (!id || !this.productsMap[String(id)]) {
                    return null;
                }
                return this.productsMap[String(id)];
            },

            selectTab(tabId) {
                this.activeTab = tabId;
            },

            handleTabKeydown(event, currentIndex) {
                const tabIds = ['in', 'out', 'adjustment', 'history'];
                if (event.key === 'ArrowRight') {
                    event.preventDefault();
                    const nextIdx = (currentIndex + 1) % tabIds.length;
                    this.selectTab(tabIds[nextIdx]);
                    this.$nextTick(() => this.$refs['tab_' + tabIds[nextIdx]]?.focus());
                } else if (event.key === 'ArrowLeft') {
                    event.preventDefault();
                    const prevIdx = (currentIndex - 1 + tabIds.length) % tabIds.length;
                    this.selectTab(tabIds[prevIdx]);
                    this.$nextTick(() => this.$refs['tab_' + tabIds[prevIdx]]?.focus());
                }
            },

            prefillStockIn(productId) {
                this.inProductId = String(productId);
                this.activeTab = 'in';
                this.$nextTick(() => {
                    const workspace = document.getElementById('stock-workspace');
                    if (workspace) {
                        workspace.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                    if (this.$refs.inQuantityInput) {
                        this.$refs.inQuantityInput.focus();
                    }
                });
            },

            selectOutReason(reasonValue) {
                if (reasonValue === 'lainnya') {
                    this.outReasonCustomSelected = true;
                    this.outReason = '';
                    this.$nextTick(() => this.$refs.outReasonInput?.focus());
                    return;
                }
                this.outReasonCustomSelected = false;
                this.outReason = reasonValue;
            },

            isOutReasonActive(reasonValue) {
                const normalized = this.outReason.trim().toLowerCase();
                if (reasonValue === 'lainnya') {
                    return this.outReasonCustomSelected || normalized === 'lainnya';
                }
                return !this.outReasonCustomSelected && normalized === reasonValue;
            },

            syncOutReasonMode() {
                const normalized = this.outReason.trim().toLowerCase();
                const presets = ['rusak', 'hilang', 'kedaluwarsa', 'kebutuhan internal'];
                if (presets.includes(normalized)) {
                    this.outReasonCustomSelected = false;
                } else if (normalized !== '') {
                    this.outReasonCustomSelected = true;
                }
            },

            syncAdjDefaultStock() {
                const product = this.selectedProduct(this.adjProductId);
                this.adjActualStock = product ? String(product.stock) : '';
            },

            parsedInt(value) {
                if (value === '' || value === null || value === undefined) {
                    return null;
                }
                const parsed = Number(value);
                return Number.isInteger(parsed) ? parsed : null;
            }
        }"
    >
        {{-- Header dan ringkasan stok --}}
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                        Manajemen Stok
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Catat barang masuk, barang keluar dengan alasan wajib, penyesuaian stok fisik, dan pantau produk yang mendekati batas minimum.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <a
                        href="{{ route('products.index') }}"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-sm font-semibold transition-colors"
                    >
                        Lihat Daftar Produk
                    </a>
                </div>
            </div>

            <div class="mt-5 pt-4 border-t border-slate-200 flex flex-wrap items-center gap-3">
                <span class="inline-flex items-center gap-2 min-h-11 px-3 py-2 rounded-lg bg-[#EFF6FF] text-[#005BA6] text-xs font-semibold">
                    <span class="w-2 h-2 rounded-full bg-[#0072CE]" aria-hidden="true"></span>
                    <span>Produk Aktif: {{ $stats['active_products'] }}</span>
                </span>

                <span class="inline-flex items-center gap-2 min-h-11 px-3 py-2 rounded-lg border text-xs font-semibold {{ $stats['low_stock'] > 0 ? 'bg-[#FEF3C7] border-amber-300 text-[#92400E]' : 'bg-[#DCFCE7] border-emerald-200 text-[#166534]' }}">
                    <span class="w-2 h-2 rounded-full {{ $stats['low_stock'] > 0 ? 'bg-[#D97706]' : 'bg-[#16A34A]' }}" aria-hidden="true"></span>
                    <span>Stok Menipis: {{ $stats['low_stock'] }}</span>
                </span>

                @if ($stats['out_of_stock'] > 0)
                    <span class="inline-flex items-center gap-2 min-h-11 px-3 py-2 rounded-lg bg-[#FEE2E2] border border-red-200 text-[#991B1B] text-xs font-semibold">
                        <span class="w-2 h-2 rounded-full bg-[#DC2626]" aria-hidden="true"></span>
                        <span>Stok Habis: {{ $stats['out_of_stock'] }}</span>
                    </span>
                @endif
            </div>
        </section>

        {{-- Peringatan stok menipis --}}
        <section aria-label="Peringatan stok menipis" class="rounded-2xl border overflow-hidden {{ $lowStockProducts->isNotEmpty() ? 'border-amber-300 bg-white' : 'border-emerald-200 bg-white' }}">
            @if ($lowStockProducts->isEmpty())
                <div class="px-5 py-4 bg-[#DCFCE7] flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0 flex items-center gap-2.5 text-[#166534]">
                        <span class="w-2.5 h-2.5 rounded-full bg-[#16A34A] shrink-0" aria-hidden="true"></span>
                        <p class="text-sm font-semibold">
                            Semua stok produk aktif berada di atas batas minimum.
                        </p>
                    </div>
                </div>
            @else
                <div class="px-5 py-4 bg-[#FEF3C7] border-b border-amber-300 flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-sm sm:text-base font-bold text-[#92400E] flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-[#D97706] shrink-0" aria-hidden="true"></span>
                            <span>Peringatan Stok Menipis ({{ $lowStockProducts->count() }} Produk Aktif)</span>
                        </h2>
                        <p class="mt-0.5 text-xs text-[#92400E]">
                            Produk aktif berikut memiliki stok kurang dari atau sama dengan stok minimum dan perlu segera diisi ulang.
                        </p>
                    </div>

                    @if ($lowStockProducts->count() > 4)
                        <button
                            type="button"
                            @click="lowStockExpanded = !lowStockExpanded"
                            :aria-expanded="lowStockExpanded.toString()"
                            class="inline-flex items-center justify-center min-h-[44px] px-3.5 py-2 rounded-lg border border-amber-400 bg-white hover:bg-amber-50 text-[#92400E] text-xs font-semibold shrink-0"
                        >
                            <span x-text="lowStockExpanded ? 'Ringkas Daftar' : 'Tampilkan Semua ({{ $lowStockProducts->count() }})'">
                                Ringkas Daftar
                            </span>
                        </button>
                    @endif
                </div>

                <div
                    class="divide-y divide-slate-200"
                    x-show="lowStockExpanded || {{ $lowStockProducts->count() <= 4 ? 'true' : 'false' }}"
                >
                    @foreach ($lowStockProducts as $lowProduct)
                        <div class="p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-semibold text-slate-900 break-words min-w-0">
                                        {{ $lowProduct->name }}
                                    </p>
                                    @if ($lowProduct->stock === 0)
                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-[#FEE2E2] text-[#991B1B] border border-red-200 text-xs font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-[#DC2626]" aria-hidden="true"></span>
                                            Stok Habis
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-[#FEF3C7] text-[#92400E] border border-amber-300 text-xs font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-[#D97706]" aria-hidden="true"></span>
                                            Stok Menipis
                                        </span>
                                    @endif
                                </div>
                                <p class="mt-1 text-xs text-slate-600">
                                    Kode: {{ $lowProduct->code }}
                                    ({{ $lowProduct->category?->name ?? 'Tanpa Kategori' }})
                                    | Stok saat ini: <span class="font-semibold text-slate-900">{{ $lowProduct->stock }} {{ $lowProduct->unit }}</span>
                                    | Batas minimum: {{ $lowProduct->min_stock }} {{ $lowProduct->unit }}
                                </p>
                            </div>

                            <div class="flex items-center gap-2 shrink-0">
                                <button
                                    type="button"
                                    @click="prefillStockIn({{ $lowProduct->id }})"
                                    class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-xs font-semibold transition-colors"
                                >
                                    Tambah Stok
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($lowStockProducts->count() > 4)
                    <div
                        class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-700"
                        x-show="!lowStockExpanded"
                        x-cloak
                    >
                        <span>
                            Daftar peringatan diringkas. Tekan "Tampilkan Semua" untuk melihat seluruh {{ $lowStockProducts->count() }} produk menipis.
                        </span>
                    </div>
                @endif
            @endif
        </section>

        {{-- Area tab stok --}}
        <section id="stock-workspace" class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
            {{-- Header tab --}}
            <div class="p-4 sm:p-5 border-b border-slate-200 bg-slate-50/70">
                <div
                    role="tablist"
                    aria-label="Menu manajemen stok"
                    class="flex flex-wrap items-center gap-2"
                >
                    @foreach ($tabs as $tabIndex => $tab)
                        <button
                            type="button"
                            role="tab"
                            id="tab-{{ $tab['id'] }}"
                            x-ref="tab_{{ $tab['id'] }}"
                            aria-controls="panel-{{ $tab['id'] }}"
                            :aria-selected="(activeTab === '{{ $tab['id'] }}').toString()"
                            @click="selectTab('{{ $tab['id'] }}')"
                            @keydown="handleTabKeydown($event, {{ $tabIndex }})"
                            :class="activeTab === '{{ $tab['id'] }}'
                                ? 'bg-[#0072CE] text-white border-[#0072CE]'
                                : 'bg-white text-slate-800 border-slate-300 hover:bg-slate-100'"
                            class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 rounded-lg border text-sm font-semibold transition-colors"
                        >
                            {{ $tab['label'] }}
                        </button>
                    @endforeach
                </div>
            </div>

            {{-- Tab 1: Barang Masuk --}}
            <div
                id="panel-in"
                role="tabpanel"
                aria-labelledby="tab-in"
                x-show="activeTab === 'in'"
                @if ($activeTab !== 'in') x-cloak @endif
                class="p-5 sm:p-6"
            >
                <div class="max-w-2xl space-y-5">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Catat Barang Masuk</h2>
                        <p class="mt-1 text-sm text-slate-600">
                            Tambahkan stok barang dari pembelian supplier atau penambahan persediaan toko.
                        </p>
                    </div>

                    @if ($errors->any() && $oldTab === 'in')
                        <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#991B1B]">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    @if ($products->isEmpty())
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-6 text-center">
                            <p class="text-sm font-semibold text-slate-900">Belum ada produk terdaftar</p>
                            <p class="mt-1 text-xs text-slate-600">
                                Tambahkan produk terlebih dahulu di katalog agar dapat mencatat stok masuk.
                            </p>
                            <div class="mt-4">
                                <a
                                    href="{{ route('products.create') }}"
                                    class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                                >
                                    Tambah Produk Pertama
                                </a>
                            </div>
                        </div>
                    @else
                        <form
                            method="POST"
                            action="{{ route('stock.in') }}"
                            class="space-y-4"
                            @submit="inSubmitting = true"
                        >
                            @csrf
                            <input type="hidden" name="_stock_tab" value="in">

                            <div>
                                <label for="in-product-id" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                    Pilih Produk
                                </label>
                                <select
                                    id="in-product-id"
                                    name="product_id"
                                    x-model="inProductId"
                                    required
                                    @if ($errors->has('product_id') && $oldTab === 'in')
                                        aria-invalid="true"
                                        aria-describedby="in-product-error"
                                    @endif
                                    class="w-full min-h-[44px] px-3.5 py-2 rounded-lg border text-sm text-slate-900 bg-white {{ $errors->has('product_id') && $oldTab === 'in' ? 'border-red-600' : 'border-slate-300' }}"
                                >
                                    <option value="">-- Pilih produk --</option>
                                    @foreach ($products as $product)
                                        <option
                                            value="{{ $product->id }}"
                                            {{ $initialInProductId === (string) $product->id ? 'selected' : '' }}
                                        >
                                            {{ $product->name }} ({{ $product->code }}) - Stok: {{ $product->stock }} {{ $product->unit }}{{ ! $product->is_active ? ' [Nonaktif]' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                @if ($errors->has('product_id') && $oldTab === 'in')
                                    <p id="in-product-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                        {{ $errors->first('product_id') }}
                                    </p>
                                @endif
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
                                <div class="min-w-0">
                                    <label for="in-quantity" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                        Jumlah Masuk
                                    </label>
                                    <input
                                        id="in-quantity"
                                        x-ref="inQuantityInput"
                                        name="quantity"
                                        type="number"
                                        min="1"
                                        max="2147483647"
                                        step="1"
                                        value="{{ $oldTab === 'in' ? $safeOld('quantity', '1') : '1' }}"
                                        x-model="inQuantity"
                                        required
                                        @if ($errors->has('quantity') && $oldTab === 'in')
                                            aria-invalid="true"
                                            aria-describedby="in-quantity-error"
                                        @endif
                                        class="w-full min-h-[44px] px-3.5 py-2 rounded-lg border text-sm text-slate-900 bg-white {{ $errors->has('quantity') && $oldTab === 'in' ? 'border-red-600' : 'border-slate-300' }}"
                                    >
                                    @if ($errors->has('quantity') && $oldTab === 'in')
                                        <p id="in-quantity-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                            {{ $errors->first('quantity') }}
                                        </p>
                                    @endif
                                </div>

                                <div
                                    class="min-w-0 rounded-xl border border-blue-200 bg-[#EFF6FF] p-3.5 text-xs text-[#005BA6]"
                                    x-show="selectedProduct(inProductId) !== null"
                                    x-cloak
                                >
                                    <p class="font-semibold">Ringkasan Stok Masuk</p>
                                    <p class="mt-1">
                                        Stok saat ini:
                                        <span class="font-bold text-slate-900" x-text="(selectedProduct(inProductId)?.stock ?? 0) + ' ' + (selectedProduct(inProductId)?.unit ?? '')"></span>
                                    </p>
                                    <p class="mt-0.5">
                                        Estimasi stok akhir:
                                        <span
                                            class="font-bold text-[#166534]"
                                            x-text="((selectedProduct(inProductId)?.stock ?? 0) + Math.max(0, parsedInt(inQuantity) ?? 0)) + ' ' + (selectedProduct(inProductId)?.unit ?? '')"
                                        ></span>
                                    </p>
                                </div>
                            </div>

                            <div>
                                <label for="in-description" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                    Keterangan / Pemasok <span class="font-normal text-slate-600">(opsional)</span>
                                </label>
                                <textarea
                                    id="in-description"
                                    name="description"
                                    rows="3"
                                    maxlength="500"
                                    placeholder="Contoh: Pengiriman dari supplier PT Sejahtera atau nomor faktur"
                                    @if ($errors->has('description') && $oldTab === 'in')
                                        aria-invalid="true"
                                        aria-describedby="in-description-error"
                                    @endif
                                    class="w-full px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('description') && $oldTab === 'in' ? 'border-red-600' : 'border-slate-300' }}"
                                >{{ $oldTab === 'in' ? $safeOld('description', '') : '' }}</textarea>
                                @if ($errors->has('description') && $oldTab === 'in')
                                    <p id="in-description-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                        {{ $errors->first('description') }}
                                    </p>
                                @endif
                            </div>

                            <div class="pt-1">
                                <button
                                    type="submit"
                                    :disabled="inSubmitting"
                                    class="inline-flex items-center justify-center min-h-[44px] px-5 py-2.5 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] disabled:opacity-60 text-white text-sm font-semibold transition-colors"
                                >
                                    <span x-text="inSubmitting ? 'Menyimpan...' : 'Simpan Barang Masuk'">Simpan Barang Masuk</span>
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>

            {{-- Tab 2: Barang Keluar --}}
            <div
                id="panel-out"
                role="tabpanel"
                aria-labelledby="tab-out"
                x-show="activeTab === 'out'"
                @if ($activeTab !== 'out') x-cloak @endif
                class="p-5 sm:p-6"
            >
                <div class="max-w-2xl space-y-5">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Catat Barang Keluar</h2>
                        <p class="mt-1 text-sm text-slate-600">
                            Kurangi stok untuk barang rusak, hilang, kedaluwarsa, atau kebutuhan internal. Alasan wajib diisi dan stok tidak boleh minus.
                        </p>
                    </div>

                    @if ($errors->any() && $oldTab === 'out')
                        <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#991B1B]">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    @if ($products->isEmpty())
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-6 text-center">
                            <p class="text-sm font-semibold text-slate-900">Belum ada produk terdaftar</p>
                            <p class="mt-1 text-xs text-slate-600">
                                Tambahkan produk terlebih dahulu sebelum mencatat barang keluar.
                            </p>
                        </div>
                    @else
                        <form
                            method="POST"
                            action="{{ route('stock.out') }}"
                            class="space-y-4"
                            @submit="outSubmitting = true"
                        >
                            @csrf
                            <input type="hidden" name="_stock_tab" value="out">

                            <div>
                                <label for="out-product-id" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                    Pilih Produk
                                </label>
                                <select
                                    id="out-product-id"
                                    name="product_id"
                                    x-model="outProductId"
                                    required
                                    @if ($errors->has('product_id') && $oldTab === 'out')
                                        aria-invalid="true"
                                        aria-describedby="out-product-error"
                                    @endif
                                    class="w-full min-h-[44px] px-3.5 py-2 rounded-lg border text-sm text-slate-900 bg-white {{ $errors->has('product_id') && $oldTab === 'out' ? 'border-red-600' : 'border-slate-300' }}"
                                >
                                    <option value="">-- Pilih produk --</option>
                                    @foreach ($products as $product)
                                        <option
                                            value="{{ $product->id }}"
                                            {{ $oldTab === 'out' && $safeOld('product_id', '') === (string) $product->id ? 'selected' : '' }}
                                        >
                                            {{ $product->name }} ({{ $product->code }}) - Stok: {{ $product->stock }} {{ $product->unit }}{{ ! $product->is_active ? ' [Nonaktif]' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                @if ($errors->has('product_id') && $oldTab === 'out')
                                    <p id="out-product-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                        {{ $errors->first('product_id') }}
                                    </p>
                                @endif
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
                                <div class="min-w-0">
                                    <label for="out-quantity" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                        Jumlah Keluar
                                    </label>
                                    <input
                                        id="out-quantity"
                                        name="quantity"
                                        type="number"
                                        min="1"
                                        max="2147483647"
                                        step="1"
                                        value="{{ $oldTab === 'out' ? $safeOld('quantity', '1') : '1' }}"
                                        x-model="outQuantity"
                                        required
                                        @if ($errors->has('quantity') && $oldTab === 'out')
                                            aria-invalid="true"
                                            aria-describedby="out-quantity-error"
                                        @endif
                                        class="w-full min-h-[44px] px-3.5 py-2 rounded-lg border text-sm text-slate-900 bg-white {{ $errors->has('quantity') && $oldTab === 'out' ? 'border-red-600' : 'border-slate-300' }}"
                                    >
                                    @if ($errors->has('quantity') && $oldTab === 'out')
                                        <p id="out-quantity-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                            {{ $errors->first('quantity') }}
                                        </p>
                                    @endif
                                </div>

                                <div
                                    class="min-w-0 rounded-xl border p-3.5 text-xs"
                                    x-show="selectedProduct(outProductId) !== null"
                                    :class="(parsedInt(outQuantity) ?? 0) > (selectedProduct(outProductId)?.stock ?? 0)
                                        ? 'border-red-300 bg-[#FEE2E2] text-[#991B1B]'
                                        : 'border-slate-200 bg-slate-50 text-slate-700'"
                                    x-cloak
                                >
                                    <p class="font-semibold">Pemeriksaan Stok</p>
                                    <p class="mt-1">
                                        Stok tersedia:
                                        <span class="font-bold text-slate-900" x-text="(selectedProduct(outProductId)?.stock ?? 0) + ' ' + (selectedProduct(outProductId)?.unit ?? '')"></span>
                                    </p>
                                    <p
                                        class="mt-0.5 font-semibold"
                                        x-show="(parsedInt(outQuantity) ?? 0) > (selectedProduct(outProductId)?.stock ?? 0)"
                                    >
                                        Jumlah melebihi stok tersedia dan akan ditolak.
                                    </p>
                                    <p
                                        class="mt-0.5"
                                        x-show="(parsedInt(outQuantity) ?? 0) <= (selectedProduct(outProductId)?.stock ?? 0)"
                                    >
                                        Estimasi sisa stok:
                                        <span
                                            class="font-bold text-slate-900"
                                            x-text="Math.max(0, (selectedProduct(outProductId)?.stock ?? 0) - Math.max(0, parsedInt(outQuantity) ?? 0)) + ' ' + (selectedProduct(outProductId)?.unit ?? '')"
                                        ></span>
                                    </p>
                                </div>
                            </div>

                            <div>
                                <span class="block text-sm font-semibold text-slate-900 mb-2">
                                    Alasan Barang Keluar <span class="text-[#DC2626]">*</span>
                                </span>
                                <div class="flex flex-wrap gap-2 mb-2.5" role="group" aria-label="Pilihan cepat alasan barang keluar">
                                    @foreach ($quickReasons as $quickReason)
                                        <button
                                            type="button"
                                            @click="selectOutReason(@js($quickReason))"
                                            :aria-pressed="isOutReasonActive(@js($quickReason)).toString()"
                                            :class="isOutReasonActive(@js($quickReason))
                                                ? 'bg-[#EFF6FF] border-[#0072CE] text-[#005BA6]'
                                                : 'bg-white border-slate-300 text-slate-800 hover:bg-slate-50'"
                                            class="inline-flex items-center justify-center min-h-[44px] px-3.5 py-2 rounded-lg border text-xs font-semibold transition-colors"
                                        >
                                            {{ ucfirst($quickReason) }}
                                        </button>
                                    @endforeach
                                </div>

                                <label for="out-reason" class="sr-only">Detail alasan barang keluar</label>
                                <input
                                    id="out-reason"
                                    x-ref="outReasonInput"
                                    name="reason"
                                    type="text"
                                    maxlength="100"
                                    value="{{ $oldTab === 'out' ? $safeOld('reason', '') : '' }}"
                                    x-model="outReason"
                                    @input="syncOutReasonMode()"
                                    required
                                    placeholder="Pilih alasan cepat di atas atau tulis alasan spesifik (contoh: rusak)"
                                    @if ($errors->has('reason') && $oldTab === 'out')
                                        aria-invalid="true"
                                        aria-describedby="out-reason-error"
                                    @endif
                                    class="w-full min-h-[44px] px-3.5 py-2 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('reason') && $oldTab === 'out' ? 'border-red-600' : 'border-slate-300' }}"
                                >
                                <p class="mt-1 text-xs text-slate-600">
                                    Alasan cepat tersedia: rusak, hilang, kedaluwarsa, kebutuhan internal, atau lainnya.
                                </p>
                                @if ($errors->has('reason') && $oldTab === 'out')
                                    <p id="out-reason-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                        {{ $errors->first('reason') }}
                                    </p>
                                @endif
                            </div>

                            <div>
                                <label for="out-description" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                    Keterangan Tambahan <span class="font-normal text-slate-600">(opsional)</span>
                                </label>
                                <textarea
                                    id="out-description"
                                    name="description"
                                    rows="3"
                                    maxlength="500"
                                    placeholder="Contoh: Kemasan bocor saat penataan rak"
                                    @if ($errors->has('description') && $oldTab === 'out')
                                        aria-invalid="true"
                                        aria-describedby="out-description-error"
                                    @endif
                                    class="w-full px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('description') && $oldTab === 'out' ? 'border-red-600' : 'border-slate-300' }}"
                                >{{ $oldTab === 'out' ? $safeOld('description', '') : '' }}</textarea>
                                @if ($errors->has('description') && $oldTab === 'out')
                                    <p id="out-description-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                        {{ $errors->first('description') }}
                                    </p>
                                @endif
                            </div>

                            <div class="pt-1">
                                <button
                                    type="submit"
                                    :disabled="outSubmitting"
                                    class="inline-flex items-center justify-center min-h-[44px] px-5 py-2.5 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] disabled:opacity-60 text-white text-sm font-semibold transition-colors"
                                >
                                    <span x-text="outSubmitting ? 'Menyimpan...' : 'Simpan Barang Keluar'">Simpan Barang Keluar</span>
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>

            {{-- Tab 3: Penyesuaian Stok --}}
            <div
                id="panel-adjustment"
                role="tabpanel"
                aria-labelledby="tab-adjustment"
                x-show="activeTab === 'adjustment'"
                @if ($activeTab !== 'adjustment') x-cloak @endif
                class="p-5 sm:p-6"
            >
                <div class="max-w-2xl space-y-5">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Penyesuaian Stok (Stok Opname)</h2>
                        <p class="mt-1 text-sm text-slate-600">
                            Sesuaikan jumlah stok sistem agar sama dengan hasil hitung fisik aktual. Sistem otomatis menghitung selisih naik atau turun.
                        </p>
                    </div>

                    @if ($errors->any() && $oldTab === 'adjustment')
                        <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#991B1B]">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    @if ($products->isEmpty())
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-6 text-center">
                            <p class="text-sm font-semibold text-slate-900">Belum ada produk terdaftar</p>
                            <p class="mt-1 text-xs text-slate-600">
                                Tambahkan produk terlebih dahulu sebelum melakukan penyesuaian stok.
                            </p>
                        </div>
                    @else
                        <form
                            method="POST"
                            action="{{ route('stock.adjustment') }}"
                            class="space-y-4"
                            @submit="adjSubmitting = true"
                        >
                            @csrf
                            <input type="hidden" name="_stock_tab" value="adjustment">

                            <div>
                                <label for="adj-product-id" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                    Pilih Produk
                                </label>
                                <select
                                    id="adj-product-id"
                                    name="product_id"
                                    x-model="adjProductId"
                                    @change="syncAdjDefaultStock()"
                                    required
                                    @if ($errors->has('product_id') && $oldTab === 'adjustment')
                                        aria-invalid="true"
                                        aria-describedby="adj-product-error"
                                    @endif
                                    class="w-full min-h-[44px] px-3.5 py-2 rounded-lg border text-sm text-slate-900 bg-white {{ $errors->has('product_id') && $oldTab === 'adjustment' ? 'border-red-600' : 'border-slate-300' }}"
                                >
                                    <option value="">-- Pilih produk --</option>
                                    @foreach ($products as $product)
                                        <option
                                            value="{{ $product->id }}"
                                            {{ $oldTab === 'adjustment' && $safeOld('product_id', '') === (string) $product->id ? 'selected' : '' }}
                                        >
                                            {{ $product->name }} ({{ $product->code }}) - Stok Sistem: {{ $product->stock }} {{ $product->unit }}{{ ! $product->is_active ? ' [Nonaktif]' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                @if ($errors->has('product_id') && $oldTab === 'adjustment')
                                    <p id="adj-product-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                        {{ $errors->first('product_id') }}
                                    </p>
                                @endif
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
                                <div class="min-w-0">
                                    <label for="adj-actual-stock" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                        Stok Fisik Aktual
                                    </label>
                                    <input
                                        id="adj-actual-stock"
                                        name="actual_stock"
                                        type="number"
                                        min="0"
                                        max="2147483647"
                                        step="1"
                                        value="{{ $oldTab === 'adjustment' ? $safeOld('actual_stock', '') : '' }}"
                                        x-model="adjActualStock"
                                        required
                                        @if ($errors->has('actual_stock') && $oldTab === 'adjustment')
                                            aria-invalid="true"
                                            aria-describedby="adj-actual-stock-error"
                                        @endif
                                        class="w-full min-h-[44px] px-3.5 py-2 rounded-lg border text-sm text-slate-900 bg-white {{ $errors->has('actual_stock') && $oldTab === 'adjustment' ? 'border-red-600' : 'border-slate-300' }}"
                                    >
                                    @if ($errors->has('actual_stock') && $oldTab === 'adjustment')
                                        <p id="adj-actual-stock-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                            {{ $errors->first('actual_stock') }}
                                        </p>
                                    @endif
                                </div>

                                <div
                                    class="min-w-0 rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-xs text-slate-700"
                                    x-show="selectedProduct(adjProductId) !== null"
                                    x-cloak
                                >
                                    <p class="font-semibold text-slate-900">Perbandingan Stok Opname</p>
                                    <p class="mt-1">
                                        Stok sistem saat ini:
                                        <span class="font-bold text-slate-900" x-text="(selectedProduct(adjProductId)?.stock ?? 0) + ' ' + (selectedProduct(adjProductId)?.unit ?? '')"></span>
                                    </p>
                                    <p class="mt-0.5" x-show="parsedInt(adjActualStock) !== null && parsedInt(adjActualStock) >= 0">
                                        Selisih:
                                        <span
                                            class="font-bold"
                                            :class="{
                                                'text-[#166534]': (parsedInt(adjActualStock) ?? 0) > (selectedProduct(adjProductId)?.stock ?? 0),
                                                'text-[#92400E]': (parsedInt(adjActualStock) ?? 0) < (selectedProduct(adjProductId)?.stock ?? 0),
                                                'text-slate-800': (parsedInt(adjActualStock) ?? 0) === (selectedProduct(adjProductId)?.stock ?? 0)
                                            }"
                                            x-text="(() => {
                                                const sys = selectedProduct(adjProductId)?.stock ?? 0;
                                                const act = parsedInt(adjActualStock) ?? sys;
                                                const diff = act - sys;
                                                const unit = selectedProduct(adjProductId)?.unit ?? '';
                                                if (diff > 0) return '+' + diff + ' ' + unit + ' (Penambahan)';
                                                if (diff < 0) return diff + ' ' + unit + ' (Pengurangan)';
                                                return '0 ' + unit + ' (Sesuai)';
                                            })()"
                                        ></span>
                                    </p>
                                </div>
                            </div>

                            <div>
                                <label for="adj-reason" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                    Alasan Penyesuaian <span class="text-[#DC2626]">*</span>
                                </label>
                                <input
                                    id="adj-reason"
                                    name="reason"
                                    type="text"
                                    maxlength="100"
                                    value="{{ $oldTab === 'adjustment' ? $safeOld('reason', '') : '' }}"
                                    required
                                    placeholder="Contoh: Stok opname mingguan atau koreksi pencatatan"
                                    @if ($errors->has('reason') && $oldTab === 'adjustment')
                                        aria-invalid="true"
                                        aria-describedby="adj-reason-error"
                                    @endif
                                    class="w-full min-h-[44px] px-3.5 py-2 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('reason') && $oldTab === 'adjustment' ? 'border-red-600' : 'border-slate-300' }}"
                                >
                                @if ($errors->has('reason') && $oldTab === 'adjustment')
                                    <p id="adj-reason-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                        {{ $errors->first('reason') }}
                                    </p>
                                @endif
                            </div>

                            <div>
                                <label for="adj-description" class="block text-sm font-semibold text-slate-900 mb-1.5">
                                    Catatan Pemeriksaan <span class="font-normal text-slate-600">(opsional)</span>
                                </label>
                                <textarea
                                    id="adj-description"
                                    name="description"
                                    rows="3"
                                    maxlength="500"
                                    placeholder="Contoh: Ditemukan selisih saat pengecekan rak etalase depan"
                                    @if ($errors->has('description') && $oldTab === 'adjustment')
                                        aria-invalid="true"
                                        aria-describedby="adj-description-error"
                                    @endif
                                    class="w-full px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('description') && $oldTab === 'adjustment' ? 'border-red-600' : 'border-slate-300' }}"
                                >{{ $oldTab === 'adjustment' ? $safeOld('description', '') : '' }}</textarea>
                                @if ($errors->has('description') && $oldTab === 'adjustment')
                                    <p id="adj-description-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                        {{ $errors->first('description') }}
                                    </p>
                                @endif
                            </div>

                            <div class="pt-1">
                                <button
                                    type="submit"
                                    :disabled="adjSubmitting"
                                    class="inline-flex items-center justify-center min-h-[44px] px-5 py-2.5 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] disabled:opacity-60 text-white text-sm font-semibold transition-colors"
                                >
                                    <span x-text="adjSubmitting ? 'Menyimpan...' : 'Simpan Penyesuaian Stok'">Simpan Penyesuaian Stok</span>
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>

            {{-- Tab 4: Riwayat Pergerakan Stok --}}
            <div
                id="panel-history"
                role="tabpanel"
                aria-labelledby="tab-history"
                x-show="activeTab === 'history'"
                @if ($activeTab !== 'history') x-cloak @endif
                class="divide-y divide-slate-200"
            >
                {{-- Bagian filter --}}
                <div class="p-5 sm:p-6">
                    <div class="mb-4">
                        <h2 class="text-lg font-bold text-slate-900">Riwayat Pergerakan Stok</h2>
                        <p class="mt-1 text-sm text-slate-600">
                            Telusuri seluruh perubahan stok masuk, keluar, penyesuaian, penjualan POS, dan pembatalan transaksi.
                        </p>
                    </div>

                    <form method="GET" action="{{ route('stock.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                        <input type="hidden" name="tab" value="history">

                        <div class="min-w-0 lg:col-span-4">
                            <label for="filter-history-product" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Produk
                            </label>
                            <select
                                id="filter-history-product"
                                name="product_id"
                                class="w-full min-h-[44px] px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                            >
                                <option value="">Semua Produk</option>
                                @foreach ($products as $product)
                                    <option value="{{ $product->id }}" {{ $filters['product_id'] === (string) $product->id ? 'selected' : '' }}>
                                        {{ $product->name }} ({{ $product->code }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="min-w-0 lg:col-span-3">
                            <label for="filter-history-type" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Tipe Pergerakan
                            </label>
                            <select
                                id="filter-history-type"
                                name="type"
                                class="w-full min-h-[44px] px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                            >
                                <option value="">Semua Tipe</option>
                                @foreach ($movementTypeLabels as $typeKey => $typeMeta)
                                    <option value="{{ $typeKey }}" {{ $filters['type'] === $typeKey ? 'selected' : '' }}>
                                        {{ $typeMeta['label'] }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="min-w-0 lg:col-span-2">
                            <label for="filter-history-start" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Dari Tanggal
                            </label>
                            <input
                                id="filter-history-start"
                                name="start_date"
                                type="date"
                                value="{{ $filters['start_date'] }}"
                                class="w-full min-h-[44px] px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                            >
                        </div>

                        <div class="min-w-0 lg:col-span-3">
                            <label for="filter-history-end" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Sampai Tanggal
                            </label>
                            <input
                                id="filter-history-end"
                                name="end_date"
                                type="date"
                                value="{{ $filters['end_date'] }}"
                                class="w-full min-h-[44px] px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                            >
                        </div>

                        <div class="sm:col-span-2 lg:col-span-12 flex flex-wrap items-center sm:justify-end gap-2">
                            <button
                                type="submit"
                                class="flex-1 sm:flex-none min-w-[110px] inline-flex items-center justify-center min-h-[44px] px-5 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold transition-colors"
                            >
                                Filter
                            </button>
                            @if ($hasActiveHistoryFilter)
                                <a
                                    href="{{ route('stock.index', ['tab' => 'history']) }}"
                                    class="flex-1 sm:flex-none min-w-[96px] inline-flex items-center justify-center min-h-[44px] px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-semibold"
                                >
                                    Reset
                                </a>
                            @endif
                        </div>
                    </form>
                </div>

                @if ($movements->isEmpty())
                    <div class="p-10 text-center max-w-md mx-auto">
                        <p class="text-base font-semibold text-slate-900">
                            {{ $hasActiveHistoryFilter ? 'Tidak ada riwayat yang cocok dengan filter' : 'Belum ada riwayat pergerakan stok' }}
                        </p>
                        <p class="mt-1.5 text-sm text-slate-600">
                            {{ $hasActiveHistoryFilter
                                ? 'Ubah rentang tanggal, produk, atau tipe pergerakan untuk melihat catatan lainnya.'
                                : 'Catatan pergerakan akan muncul otomatis setiap kali stok masuk, keluar, penyesuaian, atau transaksi POS diproses.' }}
                        </p>
                        @if ($hasActiveHistoryFilter)
                            <div class="mt-4">
                                <a
                                    href="{{ route('stock.index', ['tab' => 'history']) }}"
                                    class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 rounded-lg bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-sm font-semibold"
                                >
                                    Reset Filter Riwayat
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
                                    <th scope="col" class="px-5 py-3.5">Waktu</th>
                                    <th scope="col" class="px-4 py-3.5">Produk</th>
                                    <th scope="col" class="px-4 py-3.5">Tipe</th>
                                    <th scope="col" class="px-4 py-3.5">Perubahan Stok</th>
                                    <th scope="col" class="px-4 py-3.5">Alasan & Catatan</th>
                                    <th scope="col" class="px-5 py-3.5">Petugas</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 text-sm">
                                @foreach ($movements as $movement)
                                    @php
                                        $typeMeta = $movementTypeLabels[$movement->type] ?? ['label' => $movement->type, 'badge' => 'bg-slate-100 text-slate-800 border-slate-300'];
                                        $delta = $movement->stock_after - $movement->stock_before;
                                        $deltaPrefix = $delta > 0 ? '+' : '';
                                        $unit = $movement->product?->unit ?? '';
                                    @endphp
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="px-5 py-4 align-top whitespace-nowrap text-xs text-slate-700">
                                            {{ $movement->created_at?->format('d M Y, H:i') }}
                                        </td>
                                        <td class="px-4 py-4 align-top min-w-0">
                                            <p class="font-semibold text-slate-900">
                                                {{ $movement->product?->name ?? 'Produk Dihapus' }}
                                            </p>
                                            <p class="text-xs text-slate-600 mt-0.5">
                                                {{ $movement->product?->code ?? '-' }}
                                                @if ($movement->product?->category)
                                                    ({{ $movement->product->category->name }})
                                                @endif
                                            </p>
                                        </td>
                                        <td class="px-4 py-4 align-top whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold {{ $typeMeta['badge'] }}">
                                                {{ $typeMeta['label'] }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-4 align-top whitespace-nowrap">
                                            <p class="font-bold {{ $delta > 0 ? 'text-[#166534]' : ($delta < 0 ? 'text-[#991B1B]' : 'text-slate-800') }}">
                                                {{ $deltaPrefix }}{{ $delta }} {{ $unit }}
                                            </p>
                                            <p class="text-xs text-slate-600 mt-0.5">
                                                {{ $movement->stock_before }} ke {{ $movement->stock_after }} {{ $unit }}
                                            </p>
                                        </td>
                                        <td class="px-4 py-4 align-top min-w-0 max-w-xs">
                                            @if ($movement->reason)
                                                <p class="font-medium text-slate-900">{{ $movement->reason }}</p>
                                            @endif
                                            @if ($movement->description)
                                                <p class="text-xs text-slate-600 mt-0.5 break-words">{{ $movement->description }}</p>
                                            @elseif (! $movement->reason)
                                                <p class="text-xs text-slate-600">-</p>
                                            @endif
                                        </td>
                                        <td class="px-5 py-4 align-top whitespace-nowrap text-xs font-medium text-slate-800">
                                            {{ $movement->user?->name ?? 'Sistem' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Kartu mobile --}}
                    <div class="md:hidden divide-y divide-slate-200">
                        @foreach ($movements as $movement)
                            @php
                                $typeMeta = $movementTypeLabels[$movement->type] ?? ['label' => $movement->type, 'badge' => 'bg-slate-100 text-slate-800 border-slate-300'];
                                $delta = $movement->stock_after - $movement->stock_before;
                                $deltaPrefix = $delta > 0 ? '+' : '';
                                $unit = $movement->product?->unit ?? '';
                            @endphp
                            <article class="p-4 space-y-2.5">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0 flex-1">
                                        <h3 class="text-sm font-semibold text-slate-900 break-words">
                                            {{ $movement->product?->name ?? 'Produk Dihapus' }}
                                        </h3>
                                        <p class="text-xs text-slate-600">
                                            {{ $movement->product?->code ?? '-' }} - {{ $movement->created_at?->format('d M Y, H:i') }}
                                        </p>
                                    </div>
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold shrink-0 {{ $typeMeta['badge'] }}">
                                        {{ $typeMeta['label'] }}
                                    </span>
                                </div>

                                <div class="grid grid-cols-2 gap-3 text-xs bg-slate-50 rounded-xl p-3 border border-slate-200">
                                    <div class="min-w-0">
                                        <p class="text-slate-600">Perubahan</p>
                                        <p class="font-bold text-sm {{ $delta > 0 ? 'text-[#166534]' : ($delta < 0 ? 'text-[#991B1B]' : 'text-slate-800') }}">
                                            {{ $deltaPrefix }}{{ $delta }} {{ $unit }}
                                        </p>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-slate-600">Stok Sebelum / Sesudah</p>
                                        <p class="font-semibold text-sm text-slate-900">
                                            {{ $movement->stock_before }} ke {{ $movement->stock_after }} {{ $unit }}
                                        </p>
                                    </div>
                                </div>

                                <div class="text-xs text-slate-700 space-y-0.5">
                                    @if ($movement->reason)
                                        <p><span class="font-semibold text-slate-900">Alasan:</span> {{ $movement->reason }}</p>
                                    @endif
                                    @if ($movement->description)
                                        <p class="break-words"><span class="font-semibold text-slate-900">Catatan:</span> {{ $movement->description }}</p>
                                    @endif
                                    <p><span class="font-semibold text-slate-900">Petugas:</span> {{ $movement->user?->name ?? 'Sistem' }}</p>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    @if ($movements->hasPages())
                        <div class="px-5 py-4 border-t border-slate-200">
                            {{ $movements->links() }}
                        </div>
                    @endif
                @endif
            </div>
        </section>
    </div>
</x-layouts.app>

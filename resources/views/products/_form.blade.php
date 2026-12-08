@props([
    'product' => null,
    'categories',
    'action',
    'method' => 'POST',
    'submitLabel' => 'Simpan Produk',
])

@php
    $isEdit = $product !== null;
    $existingImageUrl = $product?->imageUrl();
    $safeOld = static function (string $key, mixed $default = ''): string {
        $val = old($key, $default);

        return is_scalar($val) ? (string) $val : (string) $default;
    };
@endphp

@if ($categories->isEmpty())
    <div role="alert" class="mb-5 rounded-xl border border-amber-300 bg-[#FEF3C7] px-4 py-3 text-sm font-medium text-[#92400E]">
        Belum ada kategori produk. Silakan
        <a href="{{ route('categories.index') }}" class="underline font-semibold text-[#005BA6]">buat kategori terlebih dahulu</a>
        sebelum menambahkan produk.
    </div>
@endif

@if ($errors->any())
    <div role="alert" class="mb-5 rounded-xl border border-red-300 bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#991B1B]">
        {{ $errors->first() }}
    </div>
@endif

<form
    method="POST"
    action="{{ $action }}"
    enctype="multipart/form-data"
    class="space-y-6"
    x-data="{
        submitting: false,
        previewUrl: null,
        removeExisting: {{ $safeOld('remove_image', '0') === '1' ? 'true' : 'false' }},
        codeValue: @js($safeOld('code', $product?->code ?? '')),
        selectedCategoryId: @js($safeOld('category_id', $product?->category_id ?? '')),
        skuGenerating: false,
        skuGenerateError: '',
        generateSkuUrl: @js($isEdit ? '' : route('products.generate-sku')),
        barcodeValue: @js($safeOld('barcode', $product?->barcode ?? '')),
        cameraModalOpen: false,
        cameraLoading: false,
        cameraError: '',
        cameraCount: 0,
        cameraList: [],
        selectedCameraId: '',
        cameraActiveLabel: '',
        cameraFileBusy: false,
        cameraScanner: null,
        cameraTriggerEl: null,
        preventScannerEnter(event) {
            event.preventDefault();
        },
        async generateAutoSku() {
            if (!this.selectedCategoryId || this.skuGenerating || !this.generateSkuUrl) {
                return;
            }
            this.skuGenerating = true;
            this.skuGenerateError = '';
            try {
                const url = `${this.generateSkuUrl}?category_id=${encodeURIComponent(this.selectedCategoryId)}`;
                const response = await fetch(url, {
                    method: 'GET',
                    headers: { Accept: 'application/json' },
                });
                const payload = await response.json().catch(() => null);
                if (!response.ok || !payload?.code) {
                    this.skuGenerateError = payload?.message || 'Gagal membuat SKU otomatis.';
                    return;
                }
                this.codeValue = payload.code;
            } catch {
                this.skuGenerateError = 'Tidak dapat terhubung ke server saat membuat SKU.';
            } finally {
                this.skuGenerating = false;
            }
        },
        ensureBarcodeCamera() {
            if (!this.cameraScanner && window.KamartBarcodeScanner?.createCameraScanner) {
                this.cameraScanner = window.KamartBarcodeScanner.createCameraScanner({
                    elementId: 'product-camera-scanner-region',
                    continuous: false,
                    onDecode: (code) => {
                        this.barcodeValue = code;
                        const soundOn = window.KamartBarcodeScanner.getScannerSoundPreference();
                        window.KamartBarcodeScanner.playScanBeep('success', soundOn);
                        this.closeBarcodeCamera();
                    },
                    onError: (msg) => {
                        this.cameraError = msg;
                    },
                });
            }
            return this.cameraScanner;
        },
        applyBarcodeCameraResult(res) {
            this.cameraList = Array.isArray(res.cameras) ? res.cameras : [];
            this.cameraCount = this.cameraList.length;
            this.selectedCameraId = res.activeCamera?.id || '';
            this.cameraActiveLabel = res.activeCamera?.label || '';
        },
        async openBarcodeCamera(triggerEl = null) {
            if (!window.KamartBarcodeScanner?.createCameraScanner) {
                this.cameraError = 'Modul kamera scanner belum siap.';
                this.cameraModalOpen = true;
                return;
            }
            this.cameraTriggerEl = triggerEl || document.activeElement;
            this.cameraError = '';
            this.cameraLoading = true;
            this.cameraFileBusy = false;
            this.cameraModalOpen = true;

            const scanner = this.ensureBarcodeCamera();
            await this.$nextTick();
            const res = await scanner.start();
            if (res?.cancelled) {
                return;
            }
            this.cameraLoading = false;
            this.applyBarcodeCameraResult(res);
            if (!res.ok) {
                this.cameraError = res.error || 'Kamera tidak dapat diaktifkan.';
            }
        },
        async closeBarcodeCamera() {
            this.cameraModalOpen = false;
            this.cameraLoading = false;
            this.cameraFileBusy = false;
            this.cameraError = '';
            if (this.cameraScanner) {
                await this.cameraScanner.stop();
            }
            const target = this.cameraTriggerEl;
            this.cameraTriggerEl = null;
            if (target && typeof target.focus === 'function') {
                this.$nextTick(() => target.focus());
            }
        },
        async switchBarcodeCamera() {
            if (!this.cameraScanner || this.cameraLoading) {
                return;
            }
            this.cameraLoading = true;
            this.cameraError = '';
            const res = await this.cameraScanner.switchCamera();
            if (res?.cancelled) {
                return;
            }
            this.cameraLoading = false;
            if (res.ok) {
                this.applyBarcodeCameraResult(res);
            } else {
                this.cameraError = res.error || 'Gagal mengganti kamera.';
            }
        },
        async selectBarcodeCamera(cameraId) {
            if (!this.cameraScanner || this.cameraLoading || !cameraId) {
                return;
            }
            this.cameraLoading = true;
            this.cameraError = '';
            const res = await this.cameraScanner.selectCamera(cameraId);
            if (res?.cancelled) {
                return;
            }
            this.cameraLoading = false;
            if (res.ok) {
                this.applyBarcodeCameraResult(res);
            } else {
                this.cameraError = res.error || 'Gagal mengaktifkan kamera yang dipilih.';
            }
        },
        async scanBarcodeImageFile(event) {
            const file = event?.target?.files?.[0];
            if (event?.target) {
                event.target.value = '';
            }
            if (!file || this.cameraFileBusy) {
                return;
            }
            const scanner = this.ensureBarcodeCamera();
            if (!scanner) {
                this.cameraError = 'Modul kamera scanner belum siap.';
                return;
            }
            this.cameraFileBusy = true;
            this.cameraError = '';
            try {
                const res = await scanner.scanFile(file);
                if (!res.ok && !res.cancelled) {
                    this.cameraError = res.error || 'Barcode tidak terbaca dari foto.';
                    const soundOn = window.KamartBarcodeScanner.getScannerSoundPreference();
                    window.KamartBarcodeScanner.playScanBeep('error', soundOn);
                }
            } finally {
                this.cameraFileBusy = false;
            }
        },
        destroy() {
            if (this.cameraScanner) {
                this.cameraScanner.stop();
                this.cameraScanner = null;
            }
        },
        handleFileChange(event) {
            const file = event.target.files?.[0];
            if (this.previewUrl) {
                URL.revokeObjectURL(this.previewUrl);
                this.previewUrl = null;
            }
            if (file) {
                this.previewUrl = URL.createObjectURL(file);
                this.removeExisting = false;
            }
        },
        clearSelectedFile() {
            if (this.previewUrl) {
                URL.revokeObjectURL(this.previewUrl);
                this.previewUrl = null;
            }
            if (this.$refs.imageInput) {
                this.$refs.imageInput.value = '';
            }
        }
    }"
    @submit="submitting = true"
>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div>
            <label for="product-code" class="block text-sm font-semibold text-slate-900 mb-1.5">
                Kode Produk / SKU
            </label>
            <div class="flex flex-col sm:flex-row gap-2">
                <input
                    id="product-code"
                    name="code"
                    type="text"
                    maxlength="30"
                    required
                    x-model="codeValue"
                    value="{{ $safeOld('code', $product?->code ?? '') }}"
                    placeholder="Contoh: MNM-003"
                    @keydown.enter="preventScannerEnter($event)"
                    @error('code')
                        aria-invalid="true"
                        aria-describedby="product-code-error"
                    @enderror
                    class="flex-1 min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('code') ? 'border-red-600' : 'border-slate-300' }}"
                >
                @if (! $isEdit)
                    <button
                        type="button"
                        @click="generateAutoSku()"
                        :disabled="!selectedCategoryId || skuGenerating"
                        :title="!selectedCategoryId ? 'Pilih kategori produk terlebih dahulu' : 'Buat SKU otomatis berdasarkan kategori'"
                        class="inline-flex items-center justify-center gap-1.5 min-h-11 px-3.5 py-2.5 rounded-lg border border-[#0072CE] bg-[#EFF6FF] hover:bg-blue-100 text-[#005BA6] disabled:border-slate-200 disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed text-xs font-semibold shrink-0 transition-colors"
                    >
                        <span x-show="!skuGenerating">
                            <x-lucide-refresh-cw class="w-4 h-4 shrink-0" aria-hidden="true" />
                        </span>
                        <span x-show="skuGenerating" x-cloak>
                            <x-lucide-refresh-cw class="w-4 h-4 shrink-0 animate-spin" aria-hidden="true" />
                        </span>
                        <span x-text="skuGenerating ? 'Membuat...' : 'Generate SKU'">Generate SKU</span>
                    </button>
                @endif
            </div>
            @if (! $isEdit)
                <p x-show="!selectedCategoryId" class="mt-1 text-xs text-slate-500">
                    Pilih kategori produk terlebih dahulu untuk mengaktifkan tombol Generate SKU.
                </p>
                <p x-show="skuGenerateError !== ''" x-cloak role="alert" class="mt-1 text-xs font-medium text-[#991B1B]" x-text="skuGenerateError"></p>
            @endif
            @error('code')
                <p id="product-code-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="product-category" class="block text-sm font-semibold text-slate-900 mb-1.5">
                Kategori Produk
            </label>
            <select
                id="product-category"
                name="category_id"
                required
                x-model="selectedCategoryId"
                @change="skuGenerateError = ''"
                @error('category_id')
                    aria-invalid="true"
                    aria-describedby="product-category-error"
                @enderror
                class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 bg-white {{ $errors->has('category_id') ? 'border-red-600' : 'border-slate-300' }}"
            >
                <option value="">Pilih kategori</option>
                @foreach ($categories as $category)
                    <option
                        value="{{ $category->id }}"
                        {{ $safeOld('category_id', $product?->category_id ?? '') === (string) $category->id ? 'selected' : '' }}
                    >
                        {{ $category->name }}
                    </option>
                @endforeach
            </select>
            @error('category_id')
                <p id="product-category-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
            @enderror
        </div>

        <div class="md:col-span-2">
            <label for="product-barcode" class="block text-sm font-semibold text-slate-900 mb-1.5">
                Barcode Produk (Opsional)
            </label>
            <div class="flex flex-col sm:flex-row gap-2">
                <input
                    id="product-barcode"
                    name="barcode"
                    type="text"
                    maxlength="64"
                    x-model="barcodeValue"
                    @keydown.enter="preventScannerEnter($event)"
                    placeholder="Scan dengan alat barcode atau kamera (contoh: 8992761139014)"
                    @error('barcode')
                        aria-invalid="true"
                        aria-describedby="product-barcode-error"
                    @enderror
                    class="flex-1 min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('barcode') ? 'border-red-600' : 'border-slate-300' }}"
                >
                <button
                    type="button"
                    @click="openBarcodeCamera($el)"
                    class="inline-flex items-center justify-center gap-1.5 min-h-11 px-4 py-2.5 rounded-lg border border-[#0072CE] bg-[#EFF6FF] hover:bg-blue-100 text-[#005BA6] text-xs font-semibold shrink-0 transition-colors"
                >
                    <x-lucide-camera class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>Scan Kamera</span>
                </button>
            </div>
            <p class="mt-1 text-xs text-slate-600">
                Klik kolom ini lalu tembak barcode dengan scanner fisik, atau gunakan tombol Scan Kamera. Kosongkan jika produk tidak memiliki barcode pabrik.
            </p>
            @error('barcode')
                <p id="product-barcode-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
            @enderror
        </div>

        <div class="md:col-span-2">
            <label for="product-name" class="block text-sm font-semibold text-slate-900 mb-1.5">
                Nama Produk
            </label>
            <input
                id="product-name"
                name="name"
                type="text"
                maxlength="150"
                required
                value="{{ $safeOld('name', $product?->name ?? '') }}"
                placeholder="Contoh: Teh Hijau Botol 350ml"
                @error('name')
                    aria-invalid="true"
                    aria-describedby="product-name-error"
                @enderror
                class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('name') ? 'border-red-600' : 'border-slate-300' }}"
            >
            @error('name')
                <p id="product-name-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="product-purchase-price" class="block text-sm font-semibold text-slate-900 mb-1.5">
                Harga Beli (Rp)
            </label>
            <input
                id="product-purchase-price"
                name="purchase_price"
                type="number"
                step="0.01"
                min="0"
                required
                value="{{ $safeOld('purchase_price', $product ? (float) $product->purchase_price : '') }}"
                placeholder="0"
                @error('purchase_price')
                    aria-invalid="true"
                    aria-describedby="product-purchase-price-error"
                @enderror
                class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('purchase_price') ? 'border-red-600' : 'border-slate-300' }}"
            >
            @error('purchase_price')
                <p id="product-purchase-price-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="product-selling-price" class="block text-sm font-semibold text-slate-900 mb-1.5">
                Harga Jual (Rp)
            </label>
            <input
                id="product-selling-price"
                name="selling_price"
                type="number"
                step="0.01"
                min="0"
                required
                value="{{ $safeOld('selling_price', $product ? (float) $product->selling_price : '') }}"
                placeholder="0"
                @error('selling_price')
                    aria-invalid="true"
                    aria-describedby="product-selling-price-error"
                @enderror
                class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('selling_price') ? 'border-red-600' : 'border-slate-300' }}"
            >
            @error('selling_price')
                <p id="product-selling-price-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
            @enderror
        </div>

        <div>
            @if ($isEdit)
                <p class="block text-sm font-semibold text-slate-900 mb-1.5">
                    Stok Saat Ini
                </p>
                <div class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border border-slate-200 bg-slate-50 text-sm font-semibold text-slate-900 flex items-center justify-between gap-2">
                    <span>{{ $product->stock }} {{ $product->unit }}</span>
                    <a
                        href="{{ route('stock.index', ['tab' => 'adjustment']) }}"
                        class="text-xs font-semibold text-[#005BA6] hover:underline shrink-0"
                    >
                        Sesuaikan di Manajemen Stok
                    </a>
                </div>
                <p class="mt-1 text-xs text-slate-600">
                    Perubahan stok dilakukan melalui menu Manajemen Stok agar setiap mutasi tercatat di riwayat stok.
                </p>
            @else
                <label for="product-stock" class="block text-sm font-semibold text-slate-900 mb-1.5">
                    Stok Awal
                </label>
                <input
                    id="product-stock"
                    name="stock"
                    type="number"
                    step="1"
                    min="0"
                    required
                    value="{{ $safeOld('stock', 0) }}"
                    @error('stock')
                        aria-invalid="true"
                        aria-describedby="product-stock-error"
                    @enderror
                    class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 bg-white {{ $errors->has('stock') ? 'border-red-600' : 'border-slate-300' }}"
                >
                @error('stock')
                    <p id="product-stock-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                @enderror
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="product-min-stock" class="block text-sm font-semibold text-slate-900 mb-1.5">
                    Batas Stok Minimum
                </label>
                <input
                    id="product-min-stock"
                    name="min_stock"
                    type="number"
                    step="1"
                    min="0"
                    required
                    value="{{ $safeOld('min_stock', $product?->min_stock ?? 5) }}"
                    @error('min_stock')
                        aria-invalid="true"
                        aria-describedby="product-min-stock-error"
                    @enderror
                    class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 bg-white {{ $errors->has('min_stock') ? 'border-red-600' : 'border-slate-300' }}"
                >
                @error('min_stock')
                    <p id="product-min-stock-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="product-unit" class="block text-sm font-semibold text-slate-900 mb-1.5">
                    Satuan
                </label>
                <input
                    id="product-unit"
                    name="unit"
                    type="text"
                    maxlength="20"
                    required
                    value="{{ $safeOld('unit', $product?->unit ?? 'pcs') }}"
                    placeholder="pcs / botol / kotak"
                    @error('unit')
                        aria-invalid="true"
                        aria-describedby="product-unit-error"
                    @enderror
                    class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('unit') ? 'border-red-600' : 'border-slate-300' }}"
                >
                @error('unit')
                    <p id="product-unit-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                @enderror
            </div>
        </div>
    </div>

    {{-- Upload foto produk --}}
    <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 sm:p-5 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-start gap-4">
            <div class="shrink-0">
                <template x-if="previewUrl">
                    <img
                        :src="previewUrl"
                        alt="Pratinjau gambar produk baru"
                        width="96"
                        height="96"
                        class="w-24 h-24 rounded-xl object-cover border border-slate-200 bg-white"
                    >
                </template>

                <template x-if="!previewUrl">
                    <div>
                        @if ($isEdit && $existingImageUrl)
                            <div x-show="!removeExisting">
                                <img
                                    src="{{ $existingImageUrl }}"
                                    alt="{{ $product->name }}"
                                    width="96"
                                    height="96"
                                    class="w-24 h-24 rounded-xl object-cover border border-slate-200 bg-white"
                                >
                            </div>
                            <div x-show="removeExisting" x-cloak class="w-24 h-24 rounded-xl border border-dashed border-slate-300 bg-white flex items-center justify-center text-center p-2 text-xs font-medium text-slate-600">
                                Gambar akan dihapus
                            </div>
                        @elseif ($isEdit)
                            <x-product-thumbnail :product="$product" size="lg" />
                        @else
                            <div class="w-24 h-24 rounded-xl border border-dashed border-slate-300 bg-white flex items-center justify-center text-center p-2 text-xs font-medium text-slate-600">
                                Tanpa Foto
                            </div>
                        @endif
                    </div>
                </template>
            </div>

            <div class="flex-1 min-w-0 space-y-2">
                <label for="product-image" class="block text-sm font-semibold text-slate-900">
                    Foto Produk <span class="font-normal text-slate-600">(opsional)</span>
                </label>
                <p class="text-xs text-slate-600">
                    Format yang didukung: JPG, JPEG, PNG, atau WEBP dengan ukuran maksimal 2 MB. Jika dikosongkan, sistem menampilkan ikon inisial kategori.
                </p>

                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <input
                        id="product-image"
                        x-ref="imageInput"
                        name="image"
                        type="file"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        @change="handleFileChange($event)"
                        @error('image')
                            aria-invalid="true"
                            aria-describedby="product-image-error"
                        @enderror
                        class="block w-full sm:w-auto text-sm text-slate-700 file:mr-3 file:min-h-11 file:px-4 file:py-2 file:rounded-lg file:border file:border-slate-300 file:bg-white file:text-slate-900 file:text-xs file:font-semibold hover:file:bg-slate-50"
                    >
                    <button
                        type="button"
                        x-show="previewUrl"
                        x-cloak
                        @click="clearSelectedFile()"
                        class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-semibold"
                    >
                        Batalkan Pilihan
                    </button>
                </div>

                @error('image')
                    <p id="product-image-error" class="text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                @enderror

                @if ($isEdit && $existingImageUrl)
                    <div class="pt-1">
                        <label class="inline-flex items-center gap-2.5 min-h-11 text-sm font-medium text-[#991B1B]">
                            <input
                                type="checkbox"
                                name="remove_image"
                                value="1"
                                x-model="removeExisting"
                                @change="if (removeExisting) clearSelectedFile()"
                                class="w-4 h-4 rounded border-slate-300 text-[#DC2626]"
                            >
                            <span>Hapus gambar produk saat ini</span>
                        </label>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Toggle status aktif --}}
    <div class="pt-1">
        <input type="hidden" name="is_active" value="0">
        <label class="inline-flex items-center gap-2.5 min-h-11 text-sm font-medium text-slate-800">
            <input
                type="checkbox"
                name="is_active"
                value="1"
                {{ filter_var($safeOld('is_active', ($product?->is_active ?? true) ? '1' : '0'), FILTER_VALIDATE_BOOLEAN) ? 'checked' : '' }}
                class="w-4 h-4 rounded border-slate-300 text-[#0072CE]"
            >
            <span>Produk aktif dan ditampilkan di katalog POS</span>
        </label>
    </div>

    <div class="pt-4 border-t border-slate-200 flex flex-wrap items-center justify-end gap-3">
        <a
            href="{{ route('products.index') }}"
            class="inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-sm font-semibold transition-colors"
        >
            Batal
        </a>
        <button
            type="submit"
            :disabled="submitting"
            class="inline-flex items-center justify-center min-h-11 px-5 py-2.5 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] disabled:opacity-60 text-white text-sm font-semibold transition-colors"
        >
            <span x-text="submitting ? 'Menyimpan...' : @js($submitLabel)">{{ $submitLabel }}</span>
        </button>
    </div>

    <div
        x-show="cameraModalOpen"
        x-cloak
        role="dialog"
        aria-modal="true"
        aria-labelledby="product-camera-modal-title"
        @keydown.escape.window="if (cameraModalOpen) { closeBarcodeCamera(); }"
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
    >
        <div class="fixed inset-0 bg-slate-900/60" @click="closeBarcodeCamera()" aria-hidden="true"></div>
        <div class="relative z-10 w-full max-w-lg max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl bg-white border border-slate-200 shadow-xl p-5 space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="product-camera-modal-title" class="text-base font-bold text-slate-900">
                        Ambil Barcode Produk via Kamera
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-600">
                        Arahkan garis barcode mendatar di dalam kotak (jarak 12-20 cm, dan pencahayaan yang cukup).
                    </p>
                </div>
                <button
                    type="button"
                    @click="closeBarcodeCamera()"
                    class="inline-flex items-center justify-center min-h-11 min-w-11 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700"
                    aria-label="Tutup kamera"
                >
                    <x-lucide-x class="w-4 h-4" aria-hidden="true" />
                </button>
            </div>

            <template x-if="cameraError !== ''">
                <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] px-3.5 py-3 text-xs font-medium text-[#991B1B]" x-text="cameraError"></div>
            </template>

            <div class="rounded-xl overflow-hidden bg-slate-900 border border-slate-200 relative">
                <div id="product-camera-scanner-region" class="relative w-full aspect-video bg-slate-900 overflow-hidden"></div>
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
                        aria-label="Pilih kamera scanner produk"
                        :value="selectedCameraId"
                        :disabled="cameraLoading"
                        @change="selectBarcodeCamera($event.target.value)"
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
                x-ref="productCameraFileInput"
                accept="image/*"
                class="sr-only"
                @change="scanBarcodeImageFile($event)"
            >

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        x-show="cameraCount > 1"
                        x-cloak
                        @click="switchBarcodeCamera()"
                        :disabled="cameraLoading"
                        class="inline-flex items-center justify-center gap-1.5 min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 text-xs font-semibold"
                    >
                        <x-lucide-refresh-cw class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Ganti Kamera</span>
                    </button>

                    <button
                        type="button"
                        @click="$refs.productCameraFileInput.click()"
                        :disabled="cameraFileBusy"
                        class="inline-flex items-center justify-center gap-1.5 min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 disabled:opacity-60 text-slate-800 text-xs font-semibold"
                    >
                        <x-lucide-camera class="w-3.5 h-3.5" aria-hidden="true" />
                        <span x-text="cameraFileBusy ? 'Membaca Foto...' : 'Scan dari Foto'"></span>
                    </button>
                </div>

                <button
                    type="button"
                    @click="closeBarcodeCamera()"
                    class="ml-auto inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 text-xs font-semibold"
                >
                    Tutup
                </button>
            </div>
        </div>
    </div>
</form>

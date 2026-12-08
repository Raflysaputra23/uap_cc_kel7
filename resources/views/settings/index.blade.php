@php
    $safeOld = static function (string $key, mixed $default = ''): string {
        $val = old($key, $default);

        return is_scalar($val) ? (string) $val : (string) $default;
    };

    $initialStoreName = $safeOld('store_name', $setting->store_name);
    $initialAddress = $safeOld('address', $setting->address ?? '');
    $initialPhone = $safeOld('phone', $setting->phone ?? '');
    $initialReceiptTitle = $safeOld('receipt_title', $setting->receipt_title);
    $initialReceiptFooter = $safeOld('receipt_footer', $setting->receipt_footer ?? '');
    $initialPaperSize = $safeOld('receipt_paper_size', $setting->receipt_paper_size) === '80mm' ? '80mm' : '58mm';
    $initialShowLogo = old('show_logo_on_receipt', $setting->show_logo_on_receipt ? '1' : '0') === '1';
    $initialAutoPrint = old('auto_print_receipt', $setting->auto_print_receipt ? '1' : '0') === '1';

    $existingLogoUrl = $setting->logoUrl();
    $existingQrisUrl = $setting->qrisImageUrl();

    $settingsState = [
        'storeName' => $initialStoreName,
        'address' => $initialAddress,
        'phone' => $initialPhone,
        'receiptTitle' => $initialReceiptTitle,
        'receiptFooter' => $initialReceiptFooter,
        'paperSize' => $initialPaperSize,
        'showLogoOnReceipt' => $initialShowLogo,
        'autoPrintReceipt' => $initialAutoPrint,
        'existingLogoUrl' => $existingLogoUrl,
        'existingQrisUrl' => $existingQrisUrl,
    ];
@endphp

<x-layouts.app title="Pengaturan Toko">
    <div
        class="space-y-6"
        x-data="{
            storeName: @js($settingsState['storeName']),
            address: @js($settingsState['address']),
            phone: @js($settingsState['phone']),
            receiptTitle: @js($settingsState['receiptTitle']),
            receiptFooter: @js($settingsState['receiptFooter']),
            paperSize: @js($settingsState['paperSize']),
            showLogoOnReceipt: @js($settingsState['showLogoOnReceipt']),
            autoPrintReceipt: @js($settingsState['autoPrintReceipt']),
            existingLogoUrl: @js($settingsState['existingLogoUrl']),
            existingQrisUrl: @js($settingsState['existingQrisUrl']),
            previewLogoObjectUrl: null,
            previewQrisObjectUrl: null,
            removeLogo: @js(old('remove_logo') === '1'),
            removeQris: @js(old('remove_qris_image') === '1'),

            printerStatus: 'disconnected',
            printerMode: 'system',
            printerDeviceName: '',
            printerLabel: 'Belum Terhubung',
            printerBusy: false,
            printerMessage: '',
            printerError: '',

            activeLogoPreviewUrl() {
                if (this.previewLogoObjectUrl) {
                    return this.previewLogoObjectUrl;
                }
                if (this.removeLogo) {
                    return null;
                }
                return this.existingLogoUrl;
            },

            activeQrisPreviewUrl() {
                if (this.previewQrisObjectUrl) {
                    return this.previewQrisObjectUrl;
                }
                if (this.removeQris) {
                    return null;
                }
                return this.existingQrisUrl;
            },

            onLogoSelected(event) {
                const file = event.target.files?.[0];
                if (this.previewLogoObjectUrl) {
                    URL.revokeObjectURL(this.previewLogoObjectUrl);
                    this.previewLogoObjectUrl = null;
                }
                if (file) {
                    this.previewLogoObjectUrl = URL.createObjectURL(file);
                    this.removeLogo = false;
                }
            },

            onQrisSelected(event) {
                const file = event.target.files?.[0];
                if (this.previewQrisObjectUrl) {
                    URL.revokeObjectURL(this.previewQrisObjectUrl);
                    this.previewQrisObjectUrl = null;
                }
                if (file) {
                    this.previewQrisObjectUrl = URL.createObjectURL(file);
                    this.removeQris = false;
                }
            },

            clearSelectedLogo() {
                if (this.previewLogoObjectUrl) {
                    URL.revokeObjectURL(this.previewLogoObjectUrl);
                    this.previewLogoObjectUrl = null;
                }
                if (this.$refs.logoInput) {
                    this.$refs.logoInput.value = '';
                }
            },

            clearSelectedQris() {
                if (this.previewQrisObjectUrl) {
                    URL.revokeObjectURL(this.previewQrisObjectUrl);
                    this.previewQrisObjectUrl = null;
                }
                if (this.$refs.qrisInput) {
                    this.$refs.qrisInput.value = '';
                }
            },

            syncPrinter() {
                const bridge = window.KamartPrinter;
                if (!bridge || typeof bridge.getStatus !== 'function') {
                    return;
                }
                const state = bridge.getStatus();
                this.printerStatus = state.status || 'disconnected';
                this.printerMode = state.mode || 'system';
                this.printerDeviceName = state.deviceName || '';
                this.printerLabel = state.label || 'Belum Terhubung';
            },

            async runPrinterCommand(fn, successMsg = '') {
                const bridge = window.KamartPrinter;
                if (!bridge || this.printerBusy) {
                    return;
                }
                this.printerBusy = true;
                this.printerMessage = '';
                this.printerError = '';
                try {
                    await fn(bridge);
                    this.syncPrinter();
                    if (successMsg) {
                        this.printerMessage = successMsg;
                    }
                } catch (error) {
                    this.syncPrinter();
                    this.printerError = error?.message || 'Gagal menjalankan perintah printer.';
                } finally {
                    this.printerBusy = false;
                }
            },

            async runTestPrint() {
                await this.runPrinterCommand(
                    (bridge) => bridge.testPrint({
                        store_name: this.storeName || 'SK4MART',
                        address: this.address,
                        phone: this.phone,
                        logo_url: this.activeLogoPreviewUrl(),
                        receipt_title: this.receiptTitle || 'SK4MART - BUSINESS CENTER',
                        receipt_footer: this.receiptFooter,
                        show_logo_on_receipt: this.showLogoOnReceipt,
                        receipt_paper_size: this.paperSize,
                    }),
                    'Perintah tes cetak struk berhasil dikirim ke printer.'
                );
            },

            init() {
                this.syncPrinter();
                window.addEventListener('kamart:printer-status', (event) => {
                    const detail = event.detail || {};
                    this.printerStatus = detail.status || 'disconnected';
                    this.printerMode = detail.mode || 'system';
                    this.printerDeviceName = detail.deviceName || '';
                    this.printerLabel = detail.label || 'Belum Terhubung';
                });
            }
        }"
    >
        {{-- Header halaman --}}
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div>
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Pengaturan Toko</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Kelola identitas toko, unggah logo dan gambar QRIS, kustomisasi struk thermal, serta uji koneksi printer.
                    </p>
                </div>
            </div>
        </section>

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-300 bg-[#FEE2E2] p-4 space-y-1 text-sm text-[#991B1B]">
                <p class="font-bold">Periksa kembali data pengaturan toko:</p>
                <ul class="list-disc pl-5 space-y-0.5 text-xs font-medium">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            {{-- Kolom kiri form pengaturan --}}
            <form
                method="POST"
                action="{{ route('settings.update') }}"
                enctype="multipart/form-data"
                class="lg:col-span-7 space-y-6 min-w-0"
            >
                @csrf
                @method('PUT')

                {{-- Identitas toko dan QRIS --}}
                <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 space-y-5">
                    <div class="border-b border-slate-200 pb-3">
                        <h2 class="text-lg font-bold text-slate-900">Identitas Toko &amp; QRIS</h2>
                        <p class="mt-0.5 text-xs text-slate-600">
                            Informasi ini tampil pada header aplikasi, modal QRIS POS, dan bagian atas struk transaksi.
                        </p>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <label for="setting-store-name" class="block text-sm font-semibold text-slate-900 mb-1">
                                Nama Toko <span class="text-[#DC2626]">*</span>
                            </label>
                            <input
                                id="setting-store-name"
                                type="text"
                                name="store_name"
                                maxlength="150"
                                required
                                x-model="storeName"
                                class="w-full min-h-11 px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('store_name') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                            >
                            @error('store_name')
                                <p class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="setting-address" class="block text-sm font-semibold text-slate-900 mb-1">
                                Alamat Toko
                            </label>
                            <textarea
                                id="setting-address"
                                name="address"
                                rows="2"
                                maxlength="500"
                                x-model="address"
                                placeholder="Contoh: Jl. Pendidikan No. 1, Gedung Business Center"
                                class="w-full px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('address') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                            ></textarea>
                            @error('address')
                                <p class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="setting-phone" class="block text-sm font-semibold text-slate-900 mb-1">
                                Nomor Telepon / WhatsApp
                            </label>
                            <input
                                id="setting-phone"
                                type="text"
                                name="phone"
                                maxlength="30"
                                x-model="phone"
                                placeholder="Contoh: 021-5550199"
                                class="w-full min-h-11 px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('phone') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                            >
                            @error('phone')
                                <p class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Upload logo --}}
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label for="setting-logo" class="text-sm font-semibold text-slate-900">
                                    Logo Toko (Opsional)
                                </label>
                                <span class="text-xs text-slate-600">JPG, JPEG, PNG, WEBP (maks. 2 MB)</span>
                            </div>

                            <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                                <div class="w-16 h-16 rounded-xl border border-slate-200 bg-white flex items-center justify-center overflow-hidden shrink-0">
                                    <template x-if="activeLogoPreviewUrl()">
                                        <img
                                            :src="activeLogoPreviewUrl()"
                                            alt="Pratinjau logo toko"
                                            width="64"
                                            height="64"
                                            class="w-16 h-16 object-contain"
                                            x-on:error="if (!$event.target.src.includes('/icons/icon-192.png')) { $event.target.src = '/icons/icon-192.png?v=4'; }"
                                        >
                                    </template>
                                    <template x-if="!activeLogoPreviewUrl()">
                                        <img
                                            src="/icons/icon-192.png?v=4"
                                            alt="Logo bawaan SK4MART"
                                            width="64"
                                            height="64"
                                            class="w-16 h-16 object-contain"
                                        >
                                    </template>
                                </div>

                                <div class="flex-1 min-w-0 space-y-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <input
                                            id="setting-logo"
                                            x-ref="logoInput"
                                            type="file"
                                            name="logo"
                                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                            @change="onLogoSelected($event)"
                                            class="block w-full sm:w-auto text-xs text-slate-700 file:mr-3 file:min-h-11 file:px-3.5 file:py-2 file:rounded-lg file:border file:border-slate-300 file:bg-white file:text-xs file:font-semibold file:text-slate-900 hover:file:bg-slate-100"
                                        >
                                        <button
                                            type="button"
                                            x-show="previewLogoObjectUrl"
                                            x-cloak
                                            @click="clearSelectedLogo()"
                                            class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 text-xs font-semibold"
                                        >
                                            Batalkan Pilihan
                                        </button>
                                    </div>

                                    @if ($existingLogoUrl)
                                        <label class="inline-flex items-center gap-2 min-h-11 text-xs font-medium text-[#991B1B]">
                                            <input
                                                type="checkbox"
                                                name="remove_logo"
                                                value="1"
                                                x-model="removeLogo"
                                                @change="if (removeLogo) clearSelectedLogo()"
                                                class="w-4 h-4 rounded border-slate-300 text-[#DC2626]"
                                            >
                                            <span>Hapus logo unggahan saat ini (kembali ke ikon bawaan SK4MART)</span>
                                        </label>
                                    @endif
                                </div>
                            </div>
                            @error('logo')
                                <p class="text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Upload QRIS --}}
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label for="setting-qris-image" class="text-sm font-semibold text-slate-900">
                                    Gambar QRIS Toko
                                </label>
                                <span class="text-xs text-slate-600">Ditampilkan saat kasir memilih QRIS</span>
                            </div>

                            <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                                <div class="w-24 h-24 rounded-xl border border-slate-200 bg-white flex items-center justify-center overflow-hidden shrink-0">
                                    <template x-if="activeQrisPreviewUrl()">
                                        <img
                                            :src="activeQrisPreviewUrl()"
                                            alt="Pratinjau QRIS toko"
                                            width="96"
                                            height="96"
                                            class="w-24 h-24 object-contain p-1"
                                        >
                                    </template>
                                    <template x-if="!activeQrisPreviewUrl()">
                                        <span class="text-[11px] font-medium text-slate-600 text-center px-2">Belum ada QRIS</span>
                                    </template>
                                </div>

                                <div class="flex-1 min-w-0 space-y-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <input
                                            id="setting-qris-image"
                                            x-ref="qrisInput"
                                            type="file"
                                            name="qris_image"
                                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                            @change="onQrisSelected($event)"
                                            class="block w-full sm:w-auto text-xs text-slate-700 file:mr-3 file:min-h-11 file:px-3.5 file:py-2 file:rounded-lg file:border file:border-slate-300 file:bg-white file:text-xs file:font-semibold file:text-slate-900 hover:file:bg-slate-100"
                                        >
                                        <button
                                            type="button"
                                            x-show="previewQrisObjectUrl"
                                            x-cloak
                                            @click="clearSelectedQris()"
                                            class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 text-xs font-semibold"
                                        >
                                            Batalkan Pilihan
                                        </button>
                                    </div>

                                    @if ($existingQrisUrl)
                                        <label class="inline-flex items-center gap-2 min-h-11 text-xs font-medium text-[#991B1B]">
                                            <input
                                                type="checkbox"
                                                name="remove_qris_image"
                                                value="1"
                                                x-model="removeQris"
                                                @change="if (removeQris) clearSelectedQris()"
                                                class="w-4 h-4 rounded border-slate-300 text-[#DC2626]"
                                            >
                                            <span>Hapus gambar QRIS saat ini</span>
                                        </label>
                                    @endif
                                </div>
                            </div>
                            @error('qris_image')
                                <p class="text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </section>

                {{-- Pengaturan struk dan cetak otomatis --}}
                <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 space-y-5">
                    <div class="border-b border-slate-200 pb-3">
                        <h2 class="text-lg font-bold text-slate-900">Kustomisasi Struk &amp; Cetak Otomatis</h2>
                        <p class="mt-0.5 text-xs text-slate-600">
                            Perubahan judul, ukuran kertas, dan ucapan penutup langsung terlihat pada Live Preview Struk di samping.
                        </p>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <label for="setting-receipt-title" class="block text-sm font-semibold text-slate-900 mb-1">
                                Judul Header Struk <span class="text-[#DC2626]">*</span>
                            </label>
                            <input
                                id="setting-receipt-title"
                                type="text"
                                name="receipt_title"
                                maxlength="150"
                                required
                                x-model="receiptTitle"
                                class="w-full min-h-11 px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('receipt_title') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                            >
                            @error('receipt_title')
                                <p class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <span class="block text-sm font-semibold text-slate-900 mb-2">Ukuran Kertas Thermal</span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <label
                                    class="flex items-start gap-3 min-h-11 p-3.5 rounded-xl border transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-[#0072CE]"
                                    :class="paperSize === '58mm' ? 'border-[#0072CE] bg-[#EFF6FF]' : 'border-slate-300 bg-white hover:bg-slate-50'"
                                >
                                    <input
                                        type="radio"
                                        name="receipt_paper_size"
                                        value="58mm"
                                        x-model="paperSize"
                                        class="mt-1 w-4 h-4 text-[#0072CE]"
                                    >
                                    <span class="min-w-0">
                                        <span class="block text-sm font-bold text-slate-900">58mm (Mini Thermal)</span>
                                        <span class="block text-xs text-slate-600">Lebar 32 karakter/baris, cocok untuk printer Bluetooth portabel.</span>
                                    </span>
                                </label>

                                <label
                                    class="flex items-start gap-3 min-h-11 p-3.5 rounded-xl border transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-[#0072CE]"
                                    :class="paperSize === '80mm' ? 'border-[#0072CE] bg-[#EFF6FF]' : 'border-slate-300 bg-white hover:bg-slate-50'"
                                >
                                    <input
                                        type="radio"
                                        name="receipt_paper_size"
                                        value="80mm"
                                        x-model="paperSize"
                                        class="mt-1 w-4 h-4 text-[#0072CE]"
                                    >
                                    <span class="min-w-0">
                                        <span class="block text-sm font-bold text-slate-900">80mm (Kasir Meja)</span>
                                        <span class="block text-xs text-slate-600">Lebar 48 karakter/baris, cocok untuk printer kasir USB/Serial meja.</span>
                                    </span>
                                </label>
                            </div>
                            @error('receipt_paper_size')
                                <p class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="setting-receipt-footer" class="block text-sm font-semibold text-slate-900 mb-1">
                                Ucapan Penutup / Footer Struk
                            </label>
                            <textarea
                                id="setting-receipt-footer"
                                name="receipt_footer"
                                rows="3"
                                maxlength="1000"
                                x-model="receiptFooter"
                                placeholder="Contoh: Terima kasih telah berbelanja di SK4MART."
                                class="w-full px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('receipt_footer') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                            ></textarea>
                            @error('receipt_footer')
                                <p class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="space-y-3 pt-1">
                            <input type="hidden" name="show_logo_on_receipt" value="0">
                            <label class="flex items-start gap-3 min-h-11 p-3.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100/70 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-[#0072CE]">
                                <input
                                    id="setting-show-logo"
                                    type="checkbox"
                                    name="show_logo_on_receipt"
                                    value="1"
                                    x-model="showLogoOnReceipt"
                                    class="mt-0.5 w-5 h-5 rounded border-slate-300 text-[#0072CE]"
                                >
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-slate-900">Tampilkan Logo pada Struk</span>
                                    <span class="block text-xs text-slate-600">Menampilkan logo unggahan atau ikon SK4MART di bagian atas struk thermal dan cetak sistem.</span>
                                </span>
                            </label>

                            <input type="hidden" name="auto_print_receipt" value="0">
                            <label class="flex items-start gap-3 min-h-11 p-3.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100/70 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-[#0072CE]">
                                <input
                                    id="setting-auto-print"
                                    type="checkbox"
                                    name="auto_print_receipt"
                                    value="1"
                                    x-model="autoPrintReceipt"
                                    class="mt-0.5 w-5 h-5 rounded border-slate-300 text-[#0072CE]"
                                >
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-slate-900">Cetak Struk Otomatis saat Transaksi Lunas</span>
                                    <span class="block text-xs text-slate-600">Saat kasir menekan Konfirmasi Lunas di POS, struk otomatis dikirim ke printer atau menampilkan pilihan cetak jika belum terhubung.</span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="pt-2 flex flex-wrap items-center justify-end gap-3">
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center min-h-11 px-6 py-2.5 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold transition-colors"
                        >
                            Simpan Pengaturan Toko
                        </button>
                    </div>
                </section>
            </form>

            {{-- Kolom kanan pratinjau struk dan printer --}}
            <aside class="lg:col-span-5 space-y-6 lg:sticky lg:top-20 lg:max-h-[calc(100dvh-6rem)] lg:overflow-y-auto min-w-0">
                {{-- Pratinjau struk --}}
                <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Live Preview Struk</h2>
                            <p class="text-xs text-slate-600">Pratinjau tata letak contoh item untuk kertas <span class="font-semibold" x-text="paperSize"></span>.</p>
                        </div>

                        <div class="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-1 gap-1">
                            <button
                                type="button"
                                @click="paperSize = '58mm'"
                                class="min-h-11 px-3.5 py-2 rounded-md text-xs font-semibold transition-colors"
                                :class="paperSize === '58mm' ? 'bg-[#0072CE] text-white' : 'text-slate-700 hover:bg-slate-200'"
                            >
                                58mm
                            </button>
                            <button
                                type="button"
                                @click="paperSize = '80mm'"
                                class="min-h-11 px-3.5 py-2 rounded-md text-xs font-semibold transition-colors"
                                :class="paperSize === '80mm' ? 'bg-[#0072CE] text-white' : 'text-slate-700 hover:bg-slate-200'"
                            >
                                80mm
                            </button>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-100 p-4 overflow-x-auto">
                        <div
                            class="mx-auto bg-white border border-slate-300 rounded-lg shadow-sm p-4 font-mono text-[11px] leading-snug text-slate-900 transition-all"
                            :class="paperSize === '80mm' ? 'w-full max-w-77.5' : 'w-full max-w-57'"
                        >
                            <div x-show="showLogoOnReceipt" class="mb-2 text-center">
                                <template x-if="activeLogoPreviewUrl()">
                                    <img
                                        :src="activeLogoPreviewUrl()"
                                        alt="Pratinjau logo pada struk"
                                        width="48"
                                        height="48"
                                        class="mx-auto max-h-12 w-auto object-contain grayscale contrast-125"
                                        x-on:error="if (!$event.target.src.includes('/icons/icon-192.png')) { $event.target.src = '/icons/icon-192.png?v=4'; }"
                                    >
                                </template>
                                <template x-if="!activeLogoPreviewUrl()">
                                    <img
                                        src="/icons/icon-192.png?v=4"
                                        alt="Pratinjau logo bawaan SK4MART"
                                        width="40"
                                        height="40"
                                        class="mx-auto w-10 h-10 object-contain grayscale contrast-125"
                                    >
                                </template>
                            </div>

                            <div class="text-center space-y-0.5">
                                <p class="text-xs font-bold wrap-break-word" x-text="receiptTitle || 'SK4MART - BUSINESS CENTER'"></p>
                                <p x-show="address.trim() !== ''" class="whitespace-pre-line wrap-break-word text-[10px]" x-text="address"></p>
                                <p x-show="phone.trim() !== ''" class="text-[10px]">Telp: <span x-text="phone"></span></p>
                            </div>

                            <div class="my-2 border-t border-dashed border-slate-400"></div>

                            <div class="space-y-0.5 text-[10px]">
                                <div class="flex justify-between gap-2">
                                    <span>No</span>
                                    <span class="font-semibold">CONTOH-STRUK</span>
                                </div>
                                <div class="flex justify-between gap-2">
                                    <span>Kasir</span>
                                    <span>Kasir Contoh</span>
                                </div>
                                <div class="flex justify-between gap-2">
                                    <span>Metode</span>
                                    <span>Tunai</span>
                                </div>
                            </div>

                            <div class="my-2 border-t border-dashed border-slate-400"></div>

                            <div class="space-y-1.5 text-[10px]">
                                <div>
                                    <p class="font-semibold">Contoh Produk A</p>
                                    <div class="flex justify-between gap-2">
                                        <span>2 x Rp 5.000</span>
                                        <span class="font-semibold">Rp 10.000</span>
                                    </div>
                                </div>
                                <div>
                                    <p class="font-semibold">Contoh Produk B</p>
                                    <div class="flex justify-between gap-2">
                                        <span>1 x Rp 3.500</span>
                                        <span class="font-semibold">Rp 3.500</span>
                                    </div>
                                </div>
                            </div>

                            <div class="my-2 border-t border-dashed border-slate-400"></div>

                            <div class="space-y-0.5 text-[10px]">
                                <div class="flex justify-between gap-2 font-bold text-[11px]">
                                    <span>TOTAL</span>
                                    <span>Rp 13.500</span>
                                </div>
                                <div class="flex justify-between gap-2">
                                    <span>Dibayar</span>
                                    <span>Rp 15.000</span>
                                </div>
                                <div class="flex justify-between gap-2">
                                    <span>Kembalian</span>
                                    <span>Rp 1.500</span>
                                </div>
                            </div>

                            <div x-show="receiptFooter.trim() !== ''" class="mt-2 pt-2 border-t border-dashed border-slate-400 text-center">
                                <p class="whitespace-pre-line wrap-break-word text-[10px]" x-text="receiptFooter"></p>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Panel koneksi dan uji printer --}}
                <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 space-y-4">
                    <div class="border-b border-slate-200 pb-3">
                        <h2 class="text-lg font-bold text-slate-900">Koneksi &amp; Uji Printer Thermal</h2>
                        <p class="mt-0.5 text-xs text-slate-600">
                            Mendukung WebUSB, Web Serial, Bluetooth BLE ESC/POS, RawBT Android, serta dialog cetak sistem operasi.
                        </p>
                    </div>

                    <div
                        class="rounded-xl border px-3.5 py-3 flex items-center justify-between gap-2 text-xs font-semibold"
                        :class="{
                            'border-emerald-300 bg-[#DCFCE7] text-[#166534]': printerStatus === 'connected',
                            'border-amber-300 bg-[#FEF3C7] text-[#92400E]': printerStatus === 'connecting',
                            'border-slate-300 bg-slate-100 text-slate-800': printerStatus !== 'connected' && printerStatus !== 'connecting'
                        }"
                    >
                        <div class="flex items-center gap-2 min-w-0">
                            <span
                                class="w-2.5 h-2.5 rounded-full shrink-0"
                                :class="{
                                    'bg-[#16A34A]': printerStatus === 'connected',
                                    'bg-[#D97706]': printerStatus === 'connecting',
                                    'bg-slate-500': printerStatus !== 'connected' && printerStatus !== 'connecting'
                                }"
                                aria-hidden="true"
                            ></span>
                            <span class="truncate" x-text="printerLabel">Belum Terhubung</span>
                        </div>
                    </div>

                    <template x-if="printerMessage !== ''">
                        <div role="status" class="rounded-xl border border-emerald-200 bg-[#DCFCE7] px-3.5 py-2.5 text-xs font-medium text-[#166534]" x-text="printerMessage"></div>
                    </template>

                    <template x-if="printerError !== ''">
                        <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] px-3.5 py-2.5 text-xs font-medium text-[#991B1B]" x-text="printerError"></div>
                    </template>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <button
                            type="button"
                            :disabled="printerBusy"
                            @click="runPrinterCommand((b) => b.connectWebUsb(), 'Printer WebUSB berhasil terhubung.')"
                            class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
                        >
                            Hubungkan WebUSB
                        </button>

                        <button
                            type="button"
                            :disabled="printerBusy"
                            @click="runPrinterCommand((b) => b.connectWebSerial(), 'Port Web Serial berhasil dibuka.')"
                            class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
                        >
                            Hubungkan Web Serial
                        </button>

                        <button
                            type="button"
                            :disabled="printerBusy"
                            @click="runPrinterCommand((b) => b.connectWebBluetooth(), 'Printer Bluetooth BLE terhubung.')"
                            class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
                        >
                            Hubungkan Bluetooth BLE
                        </button>

                        <button
                            type="button"
                            :disabled="printerBusy"
                            @click="runPrinterCommand((b) => b.setMode('rawbt'), 'Mode RawBT Android diaktifkan.')"
                            class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-xl border text-xs font-semibold"
                            :class="printerMode === 'rawbt' && printerStatus === 'connected' ? 'border-[#0072CE] bg-[#EFF6FF] text-[#005BA6]' : 'border-slate-300 bg-white hover:bg-slate-100 text-slate-900'"
                        >
                            Mode RawBT Android
                        </button>

                        <button
                            type="button"
                            :disabled="printerBusy"
                            @click="runPrinterCommand((b) => b.setMode('system'), 'Mode Cetak Sistem OS diaktifkan.')"
                            class="sm:col-span-2 inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-xl border text-xs font-semibold"
                            :class="printerMode === 'system' && printerStatus === 'connected' ? 'border-[#0072CE] bg-[#EFF6FF] text-[#005BA6]' : 'border-slate-300 bg-white hover:bg-slate-100 text-slate-900'"
                        >
                            Aktifkan Mode Cetak Sistem (Driver OS)
                        </button>
                    </div>

                    <div class="flex flex-wrap gap-2 pt-1">
                        <button
                            type="button"
                            :disabled="printerBusy"
                            @click="runTestPrint()"
                            class="flex-1 inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] disabled:opacity-50 text-white text-xs font-semibold"
                        >
                            <span x-show="!printerBusy">Tes Cetak Struk</span>
                            <span x-show="printerBusy" x-cloak>Mencetak...</span>
                        </button>

                        <button
                            type="button"
                            x-show="printerStatus === 'connected'"
                            x-cloak
                            :disabled="printerBusy"
                            @click="runPrinterCommand((b) => b.disconnect(), 'Koneksi printer diputuskan.')"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-red-300 bg-[#FEE2E2] hover:bg-red-200 text-[#991B1B] text-xs font-semibold"
                        >
                            Putuskan
                        </button>
                    </div>
                </section>
            </aside>
        </div>
    </div>
</x-layouts.app>

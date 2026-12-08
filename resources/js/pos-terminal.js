import {
    createCameraScanner,
    createHardwareScannerListener,
    getScannerSoundPreference,
    playScanBeep,
    setScannerSoundPreference,
} from './barcode-scanner.js';

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function extractErrorMessage(payload, fallback) {
    if (payload && payload.errors && typeof payload.errors === 'object') {
        const firstField = Object.keys(payload.errors)[0];
        if (firstField && Array.isArray(payload.errors[firstField]) && payload.errors[firstField][0]) {
            return String(payload.errors[firstField][0]);
        }
    }

    if (payload && typeof payload.message === 'string' && payload.message.trim() !== '') {
        return payload.message;
    }

    return fallback;
}

async function requestJson(url, { method = 'GET', body = null, fallbackError = 'Terjadi kesalahan pada server.' } = {}) {
    const headers = {
        Accept: 'application/json',
    };

    if (method !== 'GET') {
        headers['Content-Type'] = 'application/json';
        headers['X-CSRF-TOKEN'] = csrfToken();
    }

    const response = await fetch(url, {
        method,
        headers,
        body: body !== null ? JSON.stringify(body) : undefined,
    });

    const data = await response.json().catch(() => null);
    if (!response.ok) {
        if (response.status === 401 || response.status === 419) {
            return {
                ok: false,
                status: response.status,
                data,
                error: 'Sesi Anda telah berakhir. Muat ulang halaman untuk masuk kembali.',
            };
        }

        return {
            ok: false,
            status: response.status,
            data,
            error: extractErrorMessage(data, fallbackError),
        };
    }

    return {
        ok: true,
        status: response.status,
        data: data || {},
        error: '',
    };
}

export function createPosTerminal(config = {}) {
    return {
        products: Array.isArray(config.products) ? config.products : [],
        pendingSales: Array.isArray(config.pendingSales) ? config.pendingSales : [],
        hasOpenShift: Boolean(config.hasOpenShift),
        qrisImageUrl: config.qrisImageUrl || null,
        routes: config.routes || {},

        search: '',
        selectedCategoryId: 'all',
        cart: [],
        preferredMethod: 'cash',
        rightTab: 'cart',
        mobileDrawerOpen: false,

        productsLoading: false,
        productsError: '',
        pendingLoading: false,
        pendingError: '',

        checkoutLoading: false,
        checkoutError: '',

        openShiftModalOpen: !config.hasOpenShift && Boolean(config.autoPromptShift),
        paymentModalOpen: false,
        activePendingSale: null,
        paymentDraftItems: [],
        pendingItemsSaving: false,
        paymentMethod: 'cash',
        amountPaidInput: '',
        referenceNumber: '',
        paymentLoading: false,
        paymentError: '',
        qrisZoomModalOpen: false,
        qrisZoomTriggerEl: null,

        cancelModalOpen: false,
        cancelTargetSale: null,
        cancelReason: '',
        cancelLoading: false,
        cancelError: '',

        successModalOpen: false,
        lastConfirmedPayload: null,
        lastTriggerEl: null,
        printNoticeStatus: '',
        printNoticeMessage: '',
        printConnectChooserOpen: false,
        printActionError: '',
        printBusy: false,

        scannerSoundEnabled: getScannerSoundPreference(),
        scanNotice: null,
        scanNoticeTimer: null,
        cameraModalOpen: false,
        cameraLoading: false,
        cameraActive: false,
        cameraError: '',
        cameraCount: 0,
        cameraList: [],
        selectedCameraId: '',
        cameraActiveLabel: '',
        cameraFileBusy: false,
        cameraLastTriggerEl: null,
        hardwareScannerListener: null,
        cameraScannerController: null,

        init() {
            if (typeof window === 'undefined' || this.hardwareScannerListener) {
                return;
            }

            this.hardwareScannerListener = createHardwareScannerListener({
                onScan: (code) => {
                    this.processScannedCode(code, 'hardware');
                },
                isSuspended: () => this.isHardwareScannerSuspended(),
            });
        },

        destroy() {
            if (this.hardwareScannerListener) {
                this.hardwareScannerListener.destroy();
                this.hardwareScannerListener = null;
            }
            if (this.cameraScannerController) {
                this.cameraScannerController.stop();
                this.cameraScannerController = null;
            }
            if (this.scanNoticeTimer) {
                clearTimeout(this.scanNoticeTimer);
                this.scanNoticeTimer = null;
            }
        },

        isHardwareScannerSuspended() {
            return Boolean(
                !this.hasOpenShift
                || this.openShiftModalOpen
                || this.paymentModalOpen
                || this.cancelModalOpen
                || this.successModalOpen
                || this.qrisZoomModalOpen
                || this.cameraModalOpen
                || this.checkoutLoading
                || this.paymentLoading
                || this.cancelLoading
            );
        },

        formatRupiah(amount) {
            const num = Number(amount) || 0;
            const hasDecimals = Math.abs(num - Math.round(num)) > 0.001;

            return 'Rp ' + num.toLocaleString('id-ID', {
                minimumFractionDigits: hasDecimals ? 2 : 0,
                maximumFractionDigits: hasDecimals ? 2 : 0,
            });
        },

        productInitials(product) {
            const source = String(product?.category_name || product?.name || 'PR').trim();
            const words = source.split(/\s+/).filter(Boolean);
            if (words.length >= 2) {
                return (words[0].charAt(0) + words[1].charAt(0)).toUpperCase();
            }

            return source.slice(0, 2).toUpperCase();
        },

        filteredProducts() {
            const term = this.search.trim().toLowerCase();
            const catFilter = this.selectedCategoryId;

            return this.products.filter((product) => {
                if (catFilter !== 'all' && String(product.category_id) !== String(catFilter)) {
                    return false;
                }

                if (term === '') {
                    return true;
                }

                const name = String(product.name || '').toLowerCase();
                const code = String(product.code || '').toLowerCase();
                const barcode = String(product.barcode || '').toLowerCase();

                return name.includes(term) || code.includes(term) || barcode.includes(term);
            });
        },

        findProductByScanCode(rawCode) {
            const term = String(rawCode || '').trim().toLowerCase();
            if (term === '') {
                return null;
            }

            const byBarcode = this.products.find(
                (product) => String(product.barcode || '').trim().toLowerCase() === term
            );
            if (byBarcode) {
                return byBarcode;
            }

            return this.products.find(
                (product) => String(product.code || '').trim().toLowerCase() === term
            ) || null;
        },

        handleSearchEnter() {
            const term = this.search.trim();
            if (term === '') {
                return;
            }

            const exactMatch = this.findProductByScanCode(term);
            if (exactMatch) {
                this.processScannedCode(term, 'search');
                this.search = '';
                return;
            }

            if (this.filteredProducts().length === 0) {
                this.processScannedCode(term, 'search');
                this.search = '';
            }
        },

        cartQtyFor(productId) {
            const item = this.cart.find((entry) => entry.product_id === productId);

            return item ? item.quantity : 0;
        },

        cartCount() {
            return this.cart.reduce((sum, item) => sum + item.quantity, 0);
        },

        cartTotal() {
            return Math.round(
                this.cart.reduce((sum, item) => sum + (Number(item.selling_price) * item.quantity), 0) * 100
            ) / 100;
        },

        addToCart(product, triggerEl = null) {
            this.checkoutError = '';

            if (!this.hasOpenShift) {
                this.openShiftModal(triggerEl);
                return {
                    added: false,
                    reason: 'no_shift',
                    message: 'Buka shift kasir terlebih dahulu sebelum menambah barang.',
                };
            }

            const availableStock = Number(product.stock) || 0;
            if (availableStock <= 0) {
                const message = `Stok ${product.name} sedang habis.`;
                this.checkoutError = message;
                return {
                    added: false,
                    reason: 'out_of_stock',
                    message,
                };
            }

            const existing = this.cart.find((entry) => entry.product_id === product.id);
            let newQty = 1;
            if (existing) {
                if (existing.quantity >= availableStock) {
                    const message = `Jumlah ${product.name} di keranjang sudah mencapai stok tersedia (${availableStock} ${product.unit}).`;
                    this.checkoutError = message;
                    return {
                        added: false,
                        reason: 'stock_limit',
                        message,
                    };
                }
                existing.quantity += 1;
                existing.stock = availableStock;
                existing.selling_price = Number(product.selling_price);
                newQty = existing.quantity;
            } else {
                this.cart.push({
                    product_id: product.id,
                    code: product.code,
                    name: product.name,
                    unit: product.unit,
                    selling_price: Number(product.selling_price),
                    stock: availableStock,
                    quantity: 1,
                });
            }

            this.rightTab = 'cart';
            return {
                added: true,
                quantity: newQty,
                message: `${product.name} ditambahkan (${newQty} ${product.unit}).`,
            };
        },

        showScanNotice(status, message, code = '') {
            if (this.scanNoticeTimer) {
                clearTimeout(this.scanNoticeTimer);
                this.scanNoticeTimer = null;
            }

            this.scanNotice = {
                status,
                message,
                code,
            };

            if (typeof setTimeout === 'function') {
                this.scanNoticeTimer = setTimeout(() => {
                    this.scanNotice = null;
                    this.scanNoticeTimer = null;
                }, 4000);
            }
        },

        clearScanNotice() {
            if (this.scanNoticeTimer) {
                clearTimeout(this.scanNoticeTimer);
                this.scanNoticeTimer = null;
            }
            this.scanNotice = null;
        },

        toggleScannerSound() {
            this.scannerSoundEnabled = setScannerSoundPreference(!this.scannerSoundEnabled);
            if (this.scannerSoundEnabled) {
                playScanBeep('success', true);
            }
        },

        processScannedCode(rawCode, source = 'hardware') {
            const code = String(rawCode || '').trim();
            if (code === '') {
                return { ok: false, reason: 'empty', message: '' };
            }

            if (!this.hasOpenShift) {
                playScanBeep('error', this.scannerSoundEnabled);
                this.openShiftModal();
                const message = 'Buka shift kasir terlebih dahulu sebelum memindai barang.';
                this.showScanNotice('error', message, code);
                return { ok: false, reason: 'no_shift', message };
            }

            const product = this.findProductByScanCode(code);
            if (!product) {
                const message = `Produk dengan kode/barcode "${code}" tidak ditemukan.`;
                this.checkoutError = message;
                playScanBeep('error', this.scannerSoundEnabled);
                this.showScanNotice('error', message, code);
                return { ok: false, reason: 'not_found', message };
            }

            const result = this.addToCart(product);
            if (!result || !result.added) {
                playScanBeep('error', this.scannerSoundEnabled);
                const message = result?.message || `Gagal menambahkan ${product.name}.`;
                this.showScanNotice('error', message, code);
                return { ok: false, reason: result?.reason || 'rejected', message };
            }

            const message = `${product.name} ditambahkan (${result.quantity} ${product.unit}).`;
            playScanBeep('success', this.scannerSoundEnabled);
            this.showScanNotice('success', message, code);
            return {
                ok: true,
                product,
                quantity: result.quantity,
                source,
                message,
            };
        },

        ensureCameraScannerController() {
            if (!this.cameraScannerController) {
                this.cameraScannerController = createCameraScanner({
                    elementId: 'pos-camera-scanner-region',
                    continuous: true,
                    onDecode: (code) => {
                        this.processScannedCode(code, 'camera');
                    },
                    onError: (msg) => {
                        this.cameraError = msg;
                    },
                });
            }
            return this.cameraScannerController;
        },

        applyCameraStreamResult(res) {
            this.cameraList = Array.isArray(res.cameras) ? res.cameras : [];
            this.cameraCount = this.cameraList.length;
            this.selectedCameraId = res.activeCamera?.id || '';
            this.cameraActiveLabel = res.activeCamera?.label || '';
        },

        async openCameraScanner(triggerEl = null) {
            if (!this.hasOpenShift) {
                this.openShiftModal(triggerEl);
                return;
            }

            this.cameraLastTriggerEl = triggerEl || (typeof document !== 'undefined' ? document.activeElement : null);
            this.cameraError = '';
            this.cameraLoading = true;
            this.cameraActive = false;
            this.cameraFileBusy = false;
            this.cameraModalOpen = true;

            const controller = this.ensureCameraScannerController();

            await this.$nextTick();

            const started = await controller.start();
            if (started?.cancelled) {
                return;
            }
            this.cameraLoading = false;
            if (started.ok) {
                this.cameraActive = true;
                this.applyCameraStreamResult(started);
            } else {
                this.cameraActive = false;
                this.applyCameraStreamResult(started);
                this.cameraError = started.error || 'Kamera tidak dapat diaktifkan.';
            }
        },

        async closeCameraScanner() {
            this.cameraModalOpen = false;
            this.cameraLoading = false;
            this.cameraActive = false;
            this.cameraFileBusy = false;
            this.cameraError = '';
            if (this.cameraScannerController) {
                await this.cameraScannerController.stop();
            }
            const target = this.cameraLastTriggerEl;
            this.cameraLastTriggerEl = null;
            if (target && typeof target.focus === 'function') {
                this.$nextTick(() => target.focus());
            }
        },

        async switchCameraScanner() {
            if (!this.cameraScannerController || this.cameraLoading) {
                return;
            }
            this.cameraLoading = true;
            this.cameraError = '';
            const res = await this.cameraScannerController.switchCamera();
            if (res?.cancelled) {
                return;
            }
            this.cameraLoading = false;
            if (res.ok) {
                this.cameraActive = true;
                this.applyCameraStreamResult(res);
            } else {
                this.cameraError = res.error || 'Gagal mengganti kamera.';
            }
        },

        async selectCameraScanner(cameraId) {
            if (!this.cameraScannerController || this.cameraLoading || !cameraId) {
                return;
            }
            this.cameraLoading = true;
            this.cameraError = '';
            const res = await this.cameraScannerController.selectCamera(cameraId);
            if (res?.cancelled) {
                return;
            }
            this.cameraLoading = false;
            if (res.ok) {
                this.cameraActive = true;
                this.applyCameraStreamResult(res);
            } else {
                this.cameraError = res.error || 'Gagal mengaktifkan kamera yang dipilih.';
            }
        },

        async scanCameraFile(event) {
            const file = event?.target?.files?.[0];
            if (event?.target) {
                event.target.value = '';
            }
            if (!file || this.cameraFileBusy) {
                return;
            }

            this.cameraFileBusy = true;
            this.cameraError = '';
            try {
                const controller = this.ensureCameraScannerController();
                const res = await controller.scanFile(file);
                if (!res.ok && !res.cancelled) {
                    this.cameraError = res.error || 'Barcode tidak terbaca dari foto.';
                    playScanBeep('error', this.scannerSoundEnabled);
                }
            } finally {
                this.cameraFileBusy = false;
            }
        },

        incrementQty(item) {
            this.checkoutError = '';
            const latest = this.products.find((p) => p.id === item.product_id);
            if (!latest || Number(latest.stock) <= 0) {
                this.checkoutError = `Stok ${item.name} sudah tidak tersedia atau produk dinonaktifkan.`;
                this.reconcileCartWithProducts();
                return;
            }

            const maxStock = Number(latest.stock);
            item.name = latest.name;
            item.unit = latest.unit;
            item.selling_price = Number(latest.selling_price);

            if (item.quantity >= maxStock) {
                item.stock = maxStock;
                this.checkoutError = `Stok ${item.name} tersedia maksimal ${maxStock} ${item.unit}.`;
                return;
            }

            item.quantity += 1;
            item.stock = maxStock;
        },

        reconcileCartWithProducts() {
            if (!Array.isArray(this.cart) || this.cart.length === 0) {
                return;
            }

            const byId = new Map(this.products.map((product) => [product.id, product]));
            const nextCart = [];
            const notices = [];

            for (const item of this.cart) {
                const latest = byId.get(item.product_id);
                if (!latest || Number(latest.stock) <= 0) {
                    notices.push(`${item.name} dihapus (tidak aktif / stok habis)`);
                    continue;
                }

                const latestStock = Number(latest.stock);
                const latestPrice = Number(latest.selling_price);
                let nextQty = Number(item.quantity) || 1;
                if (nextQty > latestStock) {
                    nextQty = latestStock;
                    notices.push(`jumlah ${latest.name} disesuaikan ke stok tersedia (${latestStock} ${latest.unit})`);
                }
                if (Math.abs(latestPrice - Number(item.selling_price)) > 0.001) {
                    notices.push(`harga ${latest.name} diperbarui ke ${this.formatRupiah(latestPrice)}`);
                }

                nextCart.push({
                    product_id: latest.id,
                    code: latest.code,
                    name: latest.name,
                    unit: latest.unit,
                    selling_price: latestPrice,
                    stock: latestStock,
                    quantity: nextQty,
                });
            }

            this.cart = nextCart;
            if (notices.length > 0) {
                this.checkoutError = 'Keranjang disinkronkan: ' + notices.join('; ') + '.';
            }
        },

        decrementQty(item) {
            this.checkoutError = '';
            if (item.quantity <= 1) {
                this.removeItem(item.product_id);
                return;
            }
            item.quantity -= 1;
        },

        removeItem(productId) {
            this.checkoutError = '';
            this.cart = this.cart.filter((item) => item.product_id !== productId);
        },

        clearCart() {
            this.checkoutError = '';
            this.cart = [];
        },

        async refreshProducts() {
            if (!this.routes.products) {
                return;
            }

            this.productsLoading = true;
            this.productsError = '';

            try {
                const result = await requestJson(this.routes.products, {
                    fallbackError: 'Gagal memuat katalog produk.',
                });

                if (!result.ok) {
                    this.productsError = result.error;
                    return;
                }

                this.products = Array.isArray(result.data.products) ? result.data.products : [];
                this.reconcileCartWithProducts();
            } catch {
                this.productsError = 'Koneksi gagal saat memuat katalog produk.';
            } finally {
                this.productsLoading = false;
            }
        },

        async refreshPending() {
            if (!this.routes.pending) {
                return;
            }

            this.pendingLoading = true;
            this.pendingError = '';

            try {
                const result = await requestJson(this.routes.pending, {
                    fallbackError: 'Gagal memuat antrean pending.',
                });

                if (!result.ok) {
                    this.pendingError = result.error;
                    return;
                }

                this.pendingSales = Array.isArray(result.data.pending_sales) ? result.data.pending_sales : [];
            } catch {
                this.pendingError = 'Koneksi gagal saat memuat antrean pending.';
            } finally {
                this.pendingLoading = false;
            }
        },

        async submitCheckout(triggerEl = null) {
            if (!this.hasOpenShift) {
                this.openShiftModal(triggerEl);
                return;
            }

            if (this.cart.length === 0 || this.checkoutLoading) {
                return;
            }

            this.checkoutLoading = true;
            this.checkoutError = '';

            try {
                const result = await requestJson(this.routes.checkout, {
                    method: 'POST',
                    body: {
                        method: this.preferredMethod,
                        items: this.cart.map((item) => ({
                            product_id: item.product_id,
                            quantity: item.quantity,
                        })),
                    },
                    fallbackError: 'Gagal membuat transaksi pending.',
                });

                if (!result.ok) {
                    this.checkoutError = result.error;
                    if (result.data?.errors?.shift) {
                        this.hasOpenShift = false;
                    }
                    return;
                }

                const createdSale = result.data.sale;
                if (createdSale) {
                    this.pendingSales = [
                        createdSale,
                        ...this.pendingSales.filter((entry) => entry.id !== createdSale.id),
                    ];
                    this.cart = [];
                    this.mobileDrawerOpen = false;
                    this.openPaymentModal(createdSale, triggerEl);
                }
            } catch {
                this.checkoutError = 'Koneksi ke server gagal saat membuat transaksi pending.';
            } finally {
                this.checkoutLoading = false;
            }
        },

        openShiftModal(triggerEl = null) {
            this.lastTriggerEl = triggerEl || document.activeElement;
            this.openShiftModalOpen = true;
            this.$nextTick(() => {
                const input = this.$refs.shiftOpeningCashInput || document.getElementById('pos-opening-cash');
                if (input && typeof input.focus === 'function') {
                    input.focus();
                }
            });
        },

        closeShiftModal() {
            const wasOpen = this.openShiftModalOpen;
            this.openShiftModalOpen = false;
            if (wasOpen && this.lastTriggerEl && typeof this.lastTriggerEl.focus === 'function') {
                this.$nextTick(() => this.lastTriggerEl.focus());
            }
        },

        openPaymentModal(sale, triggerEl = null) {
            this.lastTriggerEl = triggerEl || document.activeElement;
            this.activePendingSale = sale;
            this.paymentDraftItems = Array.isArray(sale?.items)
                ? sale.items.map((line) => ({
                    sale_item_id: Number(line.id),
                    product_id: Number(line.product_id),
                    product_name: String(line.product_name || ''),
                    price: Number(line.price) || 0,
                    original_quantity: Math.max(1, Number(line.quantity) || 1),
                    quantity: Math.max(1, Number(line.quantity) || 1),
                    product_stock: Math.max(0, Number(line.product_stock ?? 0) || 0),
                    product_unit: String(line.product_unit || 'pcs'),
                    product_is_active: line.product_is_active !== false,
                    excluded: false,
                }))
                : [];
            this.pendingItemsSaving = false;
            this.paymentMethod = sale?.payment?.method === 'qris' ? 'qris' : 'cash';
            this.amountPaidInput = '';
            this.referenceNumber = '';
            this.paymentError = '';
            this.qrisZoomModalOpen = false;
            this.qrisZoomTriggerEl = null;
            this.paymentModalOpen = true;

            this.$nextTick(() => {
                if (this.paymentMethod === 'cash' && this.$refs.cashTenderedInput) {
                    this.$refs.cashTenderedInput.focus();
                } else if (this.$refs.confirmPaymentBtn) {
                    this.$refs.confirmPaymentBtn.focus();
                }
            });
        },

        closePaymentModal() {
            if (this.paymentLoading || this.pendingItemsSaving) {
                return;
            }
            const wasOpen = this.paymentModalOpen;
            this.qrisZoomModalOpen = false;
            this.qrisZoomTriggerEl = null;
            this.paymentModalOpen = false;
            this.paymentDraftItems = [];
            this.paymentError = '';
            if (wasOpen && this.lastTriggerEl && typeof this.lastTriggerEl.focus === 'function') {
                this.$nextTick(() => this.lastTriggerEl.focus());
            }
        },

        isDraftItemProductActive(item) {
            if (!item || !item.product_is_active) {
                return false;
            }
            if (Array.isArray(this.products) && this.products.length > 0) {
                return this.products.some((product) => product.id === item.product_id);
            }

            return true;
        },

        availableStockForDraftItem(item) {
            if (!item) {
                return 0;
            }
            const live = Array.isArray(this.products)
                ? this.products.find((product) => product.id === item.product_id)
                : null;
            if (live) {
                return Math.max(0, Number(live.stock) || 0);
            }
            if ((Array.isArray(this.products) && this.products.length > 0) || !item.product_is_active) {
                return 0;
            }

            return Math.max(0, Number(item.product_stock) || 0);
        },

        canIncrementDraftQty(item) {
            if (!item || item.excluded || !this.isDraftItemProductActive(item)) {
                return false;
            }

            return item.quantity < this.availableStockForDraftItem(item);
        },

        toggleDraftItemExcluded(item) {
            if (!item || this.paymentLoading || this.pendingItemsSaving) {
                return;
            }
            this.paymentError = '';
            item.excluded = !item.excluded;
        },

        decrementDraftQty(item) {
            if (!item || item.excluded || item.quantity <= 1 || this.paymentLoading || this.pendingItemsSaving) {
                return;
            }
            this.paymentError = '';
            item.quantity -= 1;
        },

        incrementDraftQty(item) {
            if (!item || item.excluded || this.paymentLoading || this.pendingItemsSaving) {
                return;
            }
            this.paymentError = '';

            if (!this.isDraftItemProductActive(item)) {
                this.paymentError = `Produk ${item.product_name} sudah dinonaktifkan dan jumlahnya tidak dapat ditambah.`;
                return;
            }

            const maxStock = this.availableStockForDraftItem(item);
            if (item.quantity >= maxStock) {
                this.paymentError = `Stok ${item.product_name} tersedia maksimal ${maxStock} ${item.product_unit || 'pcs'}.`;
                return;
            }

            item.quantity += 1;
        },

        resetPaymentDraftItems() {
            if (this.paymentLoading || this.pendingItemsSaving) {
                return;
            }
            this.paymentError = '';
            for (const item of this.paymentDraftItems) {
                item.excluded = false;
                item.quantity = item.original_quantity;
            }
        },

        activeDraftItems() {
            return this.paymentDraftItems.filter((item) => !item.excluded);
        },

        activeDraftItemCount() {
            return this.activeDraftItems().length;
        },

        excludedDraftItemCount() {
            return this.paymentDraftItems.filter((item) => item.excluded).length;
        },

        changedQtyDraftItemCount() {
            return this.paymentDraftItems.filter(
                (item) => !item.excluded && item.quantity !== item.original_quantity
            ).length;
        },

        hasPaymentItemChanges() {
            return this.paymentDraftItems.some(
                (item) => item.excluded || item.quantity !== item.original_quantity
            );
        },

        activeDraftItemsPayload() {
            return this.activeDraftItems().map((item) => ({
                sale_item_id: item.sale_item_id,
                quantity: item.quantity,
            }));
        },

        effectivePaymentTotal() {
            if (Array.isArray(this.paymentDraftItems) && this.paymentDraftItems.length > 0) {
                const sum = this.paymentDraftItems.reduce((acc, item) => {
                    if (item.excluded) {
                        return acc;
                    }

                    return acc + (Number(item.price) * Number(item.quantity));
                }, 0);

                return Math.round(sum * 100) / 100;
            }

            return Math.round((Number(this.activePendingSale?.total_amount) || 0) * 100) / 100;
        },

        openQrisZoomModal(triggerEl = null) {
            if (!this.qrisImageUrl || !this.paymentModalOpen || this.paymentMethod !== 'qris') {
                return;
            }
            this.qrisZoomTriggerEl = triggerEl || document.activeElement;
            this.qrisZoomModalOpen = true;
            this.$nextTick(() => {
                if (this.$refs.qrisZoomCloseBtn) {
                    this.$refs.qrisZoomCloseBtn.focus();
                }
            });
        },

        closeQrisZoomModal() {
            const wasOpen = this.qrisZoomModalOpen;
            this.qrisZoomModalOpen = false;
            const trigger = this.qrisZoomTriggerEl;
            this.qrisZoomTriggerEl = null;
            if (wasOpen && trigger && typeof trigger.focus === 'function') {
                this.$nextTick(() => trigger.focus());
            }
        },

        updatePendingItemsUrl(saleId) {
            return String(this.routes.updatePendingItemsTemplate || '/pos/sales/__ID__/pending-items').replace('__ID__', String(saleId));
        },

        async holdPendingAndClose() {
            if (this.paymentLoading || this.pendingItemsSaving) {
                return;
            }

            if (!this.activePendingSale || !this.hasPaymentItemChanges()) {
                this.closePaymentModal();
                this.rightTab = 'pending';
                return;
            }

            if (this.activeDraftItemCount() === 0) {
                this.paymentError = 'Minimal 1 barang harus tetap aktif. Gunakan tombol Batalkan jika semua barang batal dibeli.';
                return;
            }

            this.pendingItemsSaving = true;
            this.paymentError = '';

            try {
                const result = await requestJson(this.updatePendingItemsUrl(this.activePendingSale.id), {
                    method: 'PATCH',
                    body: {
                        items: this.activeDraftItemsPayload(),
                    },
                    fallbackError: 'Gagal menyimpan penyesuaian barang ke antrean.',
                });

                if (!result.ok) {
                    this.paymentError = result.error;
                    this.refreshProducts();
                    this.refreshPending();
                    return;
                }

                const savedSale = result.data?.sale;
                if (savedSale) {
                    this.pendingSales = this.pendingSales.map((entry) => (
                        entry.id === savedSale.id ? savedSale : entry
                    ));
                    this.activePendingSale = savedSale;
                }

                this.pendingItemsSaving = false;
                this.closePaymentModal();
                this.rightTab = 'pending';
            } catch {
                this.paymentError = 'Koneksi ke server gagal saat menyimpan penyesuaian barang.';
            } finally {
                this.pendingItemsSaving = false;
            }
        },

        parsedAmountPaid() {
            if (this.amountPaidInput === '' || this.amountPaidInput === null || this.amountPaidInput === undefined) {
                return null;
            }
            const val = Number(this.amountPaidInput);

            return Number.isFinite(val) && val >= 0 ? val : null;
        },

        isCashInsufficient() {
            if (this.paymentMethod !== 'cash' || !this.activePendingSale) {
                return false;
            }
            const paid = this.parsedAmountPaid();
            if (paid === null) {
                return true;
            }

            return paid < this.effectivePaymentTotal();
        },

        cashChangeAmount() {
            if (!this.activePendingSale) {
                return 0;
            }
            const paid = this.parsedAmountPaid();
            if (paid === null) {
                return 0;
            }

            return Math.round((paid - this.effectivePaymentTotal()) * 100) / 100;
        },

        setExactCash() {
            if (!this.activePendingSale) {
                return;
            }
            const total = this.effectivePaymentTotal();
            this.amountPaidInput = Number.isInteger(total) ? String(total) : total.toFixed(2);
        },

        setQuickCash(amount) {
            this.amountPaidInput = String(amount + (this.parsedAmountPaid() || 0));
        },

        confirmPaymentUrl(saleId) {
            return String(this.routes.confirmTemplate || '/pos/sales/__ID__/confirm-payment').replace('__ID__', String(saleId));
        },

        cancelPendingUrl(saleId) {
            return String(this.routes.cancelPendingTemplate || '/pos/sales/__ID__/cancel-pending').replace('__ID__', String(saleId));
        },

        async confirmPayment() {
            if (!this.activePendingSale || this.paymentLoading || this.pendingItemsSaving) {
                return;
            }

            if (this.paymentDraftItems.length > 0 && this.activeDraftItemCount() === 0) {
                this.paymentError = 'Minimal 1 barang harus tetap aktif. Gunakan tombol Batalkan jika semua barang batal dibeli.';
                return;
            }

            if (this.paymentMethod === 'cash' && this.isCashInsufficient()) {
                this.paymentError = 'Nominal uang tunai belum mencukupi total tagihan.';
                return;
            }

            this.paymentLoading = true;
            this.paymentError = '';

            const requestBody = {
                method: this.paymentMethod,
                amount_paid: this.paymentMethod === 'cash' ? this.parsedAmountPaid() : null,
                reference_number: this.paymentMethod === 'qris' ? (this.referenceNumber.trim() || null) : null,
            };

            if (this.hasPaymentItemChanges()) {
                requestBody.items = this.activeDraftItemsPayload();
            }

            try {
                const result = await requestJson(this.confirmPaymentUrl(this.activePendingSale.id), {
                    method: 'POST',
                    body: requestBody,
                    fallbackError: 'Gagal mengonfirmasi pembayaran.',
                });

                if (!result.ok) {
                    this.paymentError = result.error;
                    this.refreshProducts();
                    this.refreshPending();
                    return;
                }

                const data = result.data;
                this.pendingSales = this.pendingSales.filter((entry) => entry.id !== this.activePendingSale.id);
                this.qrisZoomModalOpen = false;
                this.qrisZoomTriggerEl = null;
                this.paymentModalOpen = false;
                this.paymentDraftItems = [];
                this.activePendingSale = null;
                this.lastConfirmedPayload = data;
                this.printNoticeStatus = '';
                this.printNoticeMessage = '';
                this.printConnectChooserOpen = false;
                this.printActionError = '';
                this.successModalOpen = true;

                this.refreshProducts();

                window.dispatchEvent(new CustomEvent('kamart:payment-confirmed', { detail: data }));

                if (data.auto_print_receipt) {
                    this.runAutoPrint(data);
                }

                this.$nextTick(() => {
                    if (this.$refs.successDoneBtn) {
                        this.$refs.successDoneBtn.focus();
                    }
                });
            } catch {
                this.paymentError = 'Koneksi ke server gagal saat mengonfirmasi pembayaran.';
            } finally {
                this.paymentLoading = false;
            }
        },

        openCancelModal(sale, triggerEl = null) {
            this.lastTriggerEl = triggerEl || document.activeElement;
            this.cancelTargetSale = sale;
            this.cancelReason = '';
            this.cancelError = '';
            this.qrisZoomModalOpen = false;
            this.qrisZoomTriggerEl = null;
            this.paymentModalOpen = false;
            this.paymentDraftItems = [];
            this.pendingItemsSaving = false;
            this.cancelModalOpen = true;

            this.$nextTick(() => {
                if (this.$refs.cancelReasonInput) {
                    this.$refs.cancelReasonInput.focus();
                }
            });
        },

        closeCancelModal() {
            const wasOpen = this.cancelModalOpen;
            this.cancelModalOpen = false;
            this.cancelError = '';
            if (wasOpen && this.lastTriggerEl && typeof this.lastTriggerEl.focus === 'function') {
                this.$nextTick(() => this.lastTriggerEl.focus());
            }
        },

        async submitCancelPending() {
            if (!this.cancelTargetSale || this.cancelLoading) {
                return;
            }

            const trimmedReason = this.cancelReason.trim();
            if (trimmedReason === '') {
                this.cancelError = 'Alasan pembatalan wajib diisi.';
                return;
            }

            this.cancelLoading = true;
            this.cancelError = '';

            try {
                const result = await requestJson(this.cancelPendingUrl(this.cancelTargetSale.id), {
                    method: 'POST',
                    body: {
                        reason: trimmedReason,
                    },
                    fallbackError: 'Gagal membatalkan transaksi pending.',
                });

                if (!result.ok) {
                    this.cancelError = result.error;
                    this.refreshPending();
                    return;
                }

                this.pendingSales = this.pendingSales.filter((entry) => entry.id !== this.cancelTargetSale.id);
                this.cancelModalOpen = false;
                this.cancelTargetSale = null;
                this.activePendingSale = null;
            } catch {
                this.cancelError = 'Koneksi ke server gagal saat membatalkan transaksi.';
            } finally {
                this.cancelLoading = false;
            }
        },

        closeSuccessModal() {
            this.successModalOpen = false;
            this.lastConfirmedPayload = null;
            this.printNoticeStatus = '';
            this.printNoticeMessage = '';
            this.printConnectChooserOpen = false;
            this.printActionError = '';
            if (this.$refs.posSearchInput) {
                this.$nextTick(() => this.$refs.posSearchInput.focus());
            }
        },

        async runAutoPrint(payload) {
            const targetSaleId = payload?.sale?.id ?? null;
            const isSameConfirmedSale = () => (
                this.successModalOpen
                && this.lastConfirmedPayload !== null
                && (this.lastConfirmedPayload?.sale?.id ?? null) === targetSaleId
            );

            if (!window.KamartPrinter || typeof window.KamartPrinter.printReceipt !== 'function') {
                if (isSameConfirmedSale()) {
                    this.printNoticeStatus = 'unconnected';
                    this.printNoticeMessage = 'Pembayaran berhasil, namun printer thermal belum terhubung.';
                }
                return;
            }

            this.printBusy = true;
            this.printNoticeStatus = 'printing';
            this.printNoticeMessage = 'Mengirim struk ke printer...';
            try {
                const res = await window.KamartPrinter.printReceipt(payload);
                if (!isSameConfirmedSale()) {
                    return;
                }
                if (res && res.printed) {
                    this.printNoticeStatus = 'printed';
                    this.printNoticeMessage = `Struk dikirim ke printer (mode ${res.mode}).`;
                    this.printConnectChooserOpen = false;
                } else {
                    this.printNoticeStatus = 'unconnected';
                    this.printNoticeMessage = res?.reason || 'Pembayaran berhasil, namun printer thermal belum terhubung.';
                }
            } catch (error) {
                if (isSameConfirmedSale()) {
                    this.printNoticeStatus = 'unconnected';
                    this.printNoticeMessage = error?.message || 'Pembayaran berhasil, namun printer thermal belum terhubung.';
                }
            } finally {
                this.printBusy = false;
            }
        },

        async triggerManualPrint() {
            if (!this.lastConfirmedPayload || this.printBusy) {
                return;
            }

            this.printActionError = '';
            if (window.KamartPrinter && typeof window.KamartPrinter.printReceipt === 'function') {
                this.printBusy = true;
                try {
                    const res = await window.KamartPrinter.printReceipt(this.lastConfirmedPayload);
                    if (res && res.printed) {
                        this.printNoticeStatus = 'printed';
                        this.printNoticeMessage = `Struk dikirim ke printer (mode ${res.mode}).`;
                        this.printConnectChooserOpen = false;
                    } else {
                        this.printNoticeStatus = 'unconnected';
                        this.printNoticeMessage = res?.reason || 'Printer thermal belum terhubung.';
                    }
                } catch (error) {
                    this.printNoticeStatus = 'unconnected';
                    this.printNoticeMessage = error?.message || 'Printer thermal belum terhubung.';
                } finally {
                    this.printBusy = false;
                }
                return;
            }

            this.printViaSystemDialog();
        },

        async printViaSystemDialog() {
            if (!this.lastConfirmedPayload || this.printBusy) {
                return;
            }
            const printUrl = this.lastConfirmedPayload.print_url || this.lastConfirmedPayload.receipt_url;
            if (window.KamartPrinter && typeof window.KamartPrinter.printViaSystemDialog === 'function' && this.lastConfirmedPayload.print_url) {
                this.printBusy = true;
                this.printActionError = '';
                this.printNoticeStatus = 'printing';
                this.printNoticeMessage = 'Membuka dialog cetak sistem operasi...';
                try {
                    const res = await window.KamartPrinter.printViaSystemDialog(this.lastConfirmedPayload.print_url);
                    if (res && res.printed) {
                        this.printNoticeStatus = 'printed';
                        this.printNoticeMessage = 'Dialog cetak sistem operasi dibuka.';
                    } else {
                        this.printNoticeStatus = 'unconnected';
                        this.printNoticeMessage = res?.reason || 'Dialog cetak sistem gagal dibuka.';
                    }
                } catch (error) {
                    this.printNoticeStatus = 'unconnected';
                    this.printNoticeMessage = error?.message || 'Dialog cetak sistem gagal dibuka.';
                } finally {
                    this.printBusy = false;
                }
                return;
            }
            if (printUrl) {
                window.open(printUrl, '_blank', 'noopener');
            }
        },

        async connectAndPrint(transport) {
            if (!window.KamartPrinter || this.printBusy) {
                return;
            }
            this.printBusy = true;
            this.printActionError = '';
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

                if (this.lastConfirmedPayload) {
                    await this.runAutoPrint(this.lastConfirmedPayload);
                }
            } catch (error) {
                this.printActionError = error?.message || 'Gagal menghubungkan printer.';
            } finally {
                this.printBusy = false;
            }
        },

        handleEscape() {
            if (this.cameraModalOpen) {
                this.closeCameraScanner();
                return;
            }
            if (this.qrisZoomModalOpen) {
                this.closeQrisZoomModal();
                return;
            }
            if (this.cancelModalOpen) {
                this.closeCancelModal();
                return;
            }
            if (this.successModalOpen) {
                this.closeSuccessModal();
                return;
            }
            if (this.paymentModalOpen) {
                this.closePaymentModal();
                return;
            }
            if (this.openShiftModalOpen) {
                this.closeShiftModal();
                return;
            }
            if (this.mobileDrawerOpen) {
                this.mobileDrawerOpen = false;
            }
        },
    };
}

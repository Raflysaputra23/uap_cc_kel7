const STORAGE_MODE_KEY = 'kamart_printer_mode';
const VALID_MODES = ['usb', 'serial', 'bluetooth', 'rawbt', 'system', 'disconnected'];
const DEFAULT_RECEIPT_LOGO_URL = '/icons/icon-192.png?v=4';
const BLE_THERMAL_SERVICES = [
    '000018f0-0000-1000-8000-00805f9b34fb',
    '0000ffe0-0000-1000-8000-00805f9b34fb',
    '6e400001-b5a3-f393-e0a9-e50e24dcca9e',
    '49535343-fe7d-4ae5-8fa9-9fafd205e455',
    'e7810a71-73ae-499d-8c15-faa9aef0c3f2',
];

const ESC = 0x1b;
const GS = 0x1d;

function readSavedMode() {
    try {
        const value = window.localStorage.getItem(STORAGE_MODE_KEY);
        return VALID_MODES.includes(value) ? value : 'auto';
    } catch {
        return 'auto';
    }
}

function writeSavedMode(mode) {
    try {
        if (VALID_MODES.includes(mode)) {
            window.localStorage.setItem(STORAGE_MODE_KEY, mode);
        } else {
            window.localStorage.removeItem(STORAGE_MODE_KEY);
        }
    } catch { }
}

function normalizeAscii(text) {
    return String(text ?? '')
        .replace(/[\u2018\u2019]/g, "'")
        .replace(/[\u201C\u201D]/g, '"')
        .replace(/[\u2013\u2014]/g, '-')
        .replace(/\u00A0/g, ' ')
        .normalize('NFKD')
        .replace(/[^\x20-\x7E\n]/g, '');
}

function formatRupiah(amount) {
    const num = Number(amount) || 0;
    const hasDecimals = Math.abs(num - Math.round(num)) > 0.001;

    return 'Rp ' + num.toLocaleString('id-ID', {
        minimumFractionDigits: hasDecimals ? 2 : 0,
        maximumFractionDigits: hasDecimals ? 2 : 0,
    });
}

function wrapLine(text, maxCols) {
    const cleanLines = normalizeAscii(text).split(/\r?\n/);
    const output = [];

    for (const rawLine of cleanLines) {
        const trimmed = rawLine.trim();
        if (trimmed === '') {
            output.push('');
            continue;
        }

        const words = trimmed.split(/\s+/);
        let current = '';

        for (const word of words) {
            if (word.length > maxCols) {
                if (current !== '') {
                    output.push(current);
                    current = '';
                }
                for (let idx = 0; idx < word.length; idx += maxCols) {
                    output.push(word.slice(idx, idx + maxCols));
                }
                continue;
            }

            if (current === '') {
                current = word;
            } else if (current.length + 1 + word.length <= maxCols) {
                current += ' ' + word;
            } else {
                output.push(current);
                current = word;
            }
        }

        if (current !== '') {
            output.push(current);
        }
    }

    return output;
}

function formatPairLines(left, right, maxCols) {
    const safeLeft = normalizeAscii(left).trim();
    const safeRight = normalizeAscii(right).trim();
    const gap = maxCols - safeLeft.length - safeRight.length;

    if (gap >= 1) {
        return [safeLeft + ' '.repeat(gap) + safeRight];
    }

    const lines = wrapLine(safeLeft, maxCols);
    if (safeRight.length <= maxCols) {
        lines.push(' '.repeat(maxCols - safeRight.length) + safeRight);
        return lines;
    }

    return [...lines, ...wrapLine(safeRight, maxCols)];
}

function encodeAscii(str) {
    const normalized = normalizeAscii(str);
    const bytes = [];
    for (let i = 0; i < normalized.length; i += 1) {
        bytes.push(normalized.charCodeAt(i) & 0x7f);
    }
    return bytes;
}

function bytesToBase64(bytes) {
    let binary = '';
    const chunk = 0x8000;
    for (let i = 0; i < bytes.length; i += chunk) {
        binary += String.fromCharCode(...bytes.subarray(i, i + chunk));
    }
    return window.btoa(binary);
}

async function imageUrlToEscPosRaster(url, maxWidthPx) {
    if (!url || typeof document === 'undefined') {
        return null;
    }

    return new Promise((resolve) => {
        let settled = false;
        const finish = (value) => {
            if (!settled) {
                settled = true;
                resolve(value);
            }
        };

        const timer = window.setTimeout(() => finish(null), 2000);
        const img = new Image();
        img.crossOrigin = 'anonymous';

        img.onload = () => {
            window.clearTimeout(timer);
            try {
                const srcW = img.naturalWidth || img.width;
                const srcH = img.naturalHeight || img.height;
                if (!srcW || !srcH) {
                    finish(null);
                    return;
                }

                const scale = Math.min(1, maxWidthPx / srcW, 160 / srcH);
                const rawWidth = Math.max(8, Math.round(srcW * scale));
                const width = Math.ceil(rawWidth / 8) * 8;
                const height = Math.max(8, Math.round(srcH * scale));

                const canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;
                const ctx = canvas.getContext('2d');
                if (!ctx) {
                    finish(null);
                    return;
                }

                ctx.fillStyle = '#FFFFFF';
                ctx.fillRect(0, 0, width, height);
                ctx.drawImage(img, 0, 0, rawWidth, height);

                const imageData = ctx.getImageData(0, 0, width, height).data;
                const widthBytes = width / 8;
                const raster = [
                    GS,
                    0x76,
                    0x30,
                    0x00,
                    widthBytes & 0xff,
                    (widthBytes >> 8) & 0xff,
                    height & 0xff,
                    (height >> 8) & 0xff,
                ];

                for (let y = 0; y < height; y += 1) {
                    for (let xByte = 0; xByte < widthBytes; xByte += 1) {
                        let byte = 0;
                        for (let bit = 0; bit < 8; bit += 1) {
                            const x = xByte * 8 + bit;
                            const offset = (y * width + x) * 4;
                            const r = imageData[offset];
                            const g = imageData[offset + 1];
                            const b = imageData[offset + 2];
                            const a = imageData[offset + 3];
                            const luminance = 0.299 * r + 0.587 * g + 0.114 * b;
                            if (a > 128 && luminance < 165) {
                                byte |= 1 << (7 - bit);
                            }
                        }
                        raster.push(byte);
                    }
                }

                finish(raster);
            } catch {
                finish(null);
            }
        };

        img.onerror = () => {
            window.clearTimeout(timer);
            finish(null);
        };

        img.src = url;
    });
}

async function buildEscPosReceipt(payload = {}) {
    const sale = payload.sale || {};
    const store = payload.store_setting || {};
    const paperSize = (payload.receipt_paper_size || store.receipt_paper_size) === '80mm' ? '80mm' : '58mm';
    const maxCols = paperSize === '80mm' ? 48 : 32;
    const divider = '-'.repeat(maxCols);
    const bytes = [];

    const pushBytes = (...items) => {
        for (const item of items) {
            if (Array.isArray(item)) {
                bytes.push(...item);
            } else {
                bytes.push(item);
            }
        }
    };

    const pushLine = (line = '') => {
        pushBytes(encodeAscii(line), 0x0a);
    };

    const pushPairLines = (left, right) => {
        for (const line of formatPairLines(left, right, maxCols)) {
            pushLine(line);
        }
    };

    pushBytes(ESC, 0x40);

    pushBytes(ESC, 0x61, 0x01);

    if (store.show_logo_on_receipt) {
        const logoUrl = store.logo_url || DEFAULT_RECEIPT_LOGO_URL;
        const logoMaxPx = paperSize === '80mm' ? 224 : 160;
        const rasterLogo = await imageUrlToEscPosRaster(logoUrl, logoMaxPx);
        if (rasterLogo) {
            pushBytes(rasterLogo);
            pushBytes(0x0a);
        }
    }

    pushBytes(ESC, 0x45, 0x01, GS, 0x21, 0x01);
    for (const line of wrapLine(store.receipt_title || store.store_name || 'SK4MART - BUSINESS CENTER', maxCols)) {
        pushLine(line);
    }
    pushBytes(GS, 0x21, 0x00, ESC, 0x45, 0x00);

    if (store.address) {
        for (const line of wrapLine(store.address, maxCols)) {
            pushLine(line);
        }
    }

    if (store.phone) {
        for (const line of wrapLine('Telp: ' + store.phone, maxCols)) {
            pushLine(line);
        }
    }

    pushBytes(ESC, 0x61, 0x00);
    pushLine(divider);

    const payment = sale.payment || {};
    const paidDate = payment.paid_at_label || sale.transaction_date_label || new Date().toLocaleString('id-ID');
    const cashierName = sale.user?.name || 'Kasir';
    const methodLabel = payment.method === 'qris' ? 'QRIS' : 'Tunai';

    pushPairLines('No', sale.invoice_number || '-');
    pushPairLines('Waktu', paidDate);
    pushPairLines('Kasir', cashierName);
    pushPairLines('Metode', methodLabel);
    if (payment.reference_number) {
        pushPairLines('Ref', payment.reference_number);
    }

    pushLine(divider);

    const items = Array.isArray(sale.items) ? sale.items : [];
    for (const item of items) {
        for (const nameLine of wrapLine(item.product_name || 'Produk', maxCols)) {
            pushLine(nameLine);
        }
        const qtyPrice = `${item.quantity || 0} x ${formatRupiah(item.price || 0)}`;
        const subtotalText = formatRupiah(item.subtotal || 0);
        pushPairLines(qtyPrice, subtotalText);
    }

    pushLine(divider);

    pushBytes(ESC, 0x45, 0x01);
    pushPairLines('TOTAL', formatRupiah(sale.total_amount || 0));
    pushBytes(ESC, 0x45, 0x00);
    pushPairLines('Dibayar', formatRupiah(payment.amount_paid ?? sale.total_amount ?? 0));
    pushPairLines('Kembalian', formatRupiah(payment.change_amount || 0));

    if (store.receipt_footer && String(store.receipt_footer).trim() !== '') {
        pushLine(divider);
        pushBytes(ESC, 0x61, 0x01);
        for (const line of wrapLine(store.receipt_footer, maxCols)) {
            pushLine(line);
        }
    }

    pushBytes(ESC, 0x64, 0x03, GS, 0x56, 0x42, 0x03);

    return new Uint8Array(bytes);
}

function buildSamplePayload(overrides = {}) {
    return {
        sale: {
            invoice_number: 'TES-CETAK-001',
            transaction_date_label: new Date().toLocaleString('id-ID'),
            total_amount: 11500,
            user: { name: 'Uji Printer' },
            payment: {
                method: 'cash',
                amount_paid: 15000,
                change_amount: 3500,
                paid_at_label: new Date().toLocaleString('id-ID'),
            },
            items: [
                { product_name: 'Buku Tulis Sidu 38 Lbr', price: 4000, quantity: 2, subtotal: 8000 },
                { product_name: 'Air Mineral 600ml', price: 3500, quantity: 1, subtotal: 3500 },
            ],
        },
        store_setting: {
            store_name: overrides.store_name || 'SK4MART',
            address: overrides.address ?? '',
            phone: overrides.phone ?? '',
            logo_url: overrides.logo_url ?? null,
            receipt_title: overrides.receipt_title || 'SK4MART - BUSINESS CENTER',
            receipt_footer: overrides.receipt_footer ?? 'Tes cetak printer thermal berhasil.',
            show_logo_on_receipt: Boolean(overrides.show_logo_on_receipt ?? true),
            receipt_paper_size: overrides.receipt_paper_size === '80mm' ? '80mm' : '58mm',
        },
        receipt_paper_size: overrides.receipt_paper_size === '80mm' ? '80mm' : '58mm',
    };
}

export function createKamartPrinter() {
    const state = {
        savedMode: readSavedMode(),
        connecting: false,
        lastError: '',
        usbDevice: null,
        usbInterfaceNumber: null,
        usbEndpointNumber: null,
        serialPort: null,
        btDevice: null,
        btCharacteristic: null,
        listenersAttached: false,
        activeSystemPrintCleanup: null,
        activeHiddenHtmlCleanup: null,
    };

    function hasUsbHardware() {
        return Boolean(state.usbDevice && state.usbDevice.opened && state.usbEndpointNumber !== null);
    }

    function hasSerialHardware() {
        return Boolean(state.serialPort && state.serialPort.writable);
    }

    function hasBluetoothHardware() {
        return Boolean(state.btDevice && state.btDevice.gatt?.connected && state.btCharacteristic);
    }

    function activeHardwareTransport() {
        if (hasUsbHardware()) {
            return 'usb';
        }
        if (hasSerialHardware()) {
            return 'serial';
        }
        if (hasBluetoothHardware()) {
            return 'bluetooth';
        }
        return null;
    }

    function getStatus() {
        const hardware = activeHardwareTransport();
        let status = 'disconnected';
        let mode = (state.savedMode === 'auto' || state.savedMode === 'disconnected') ? 'system' : state.savedMode;
        let deviceName = '';
        let label = 'Belum Terhubung';

        if (state.connecting) {
            status = 'connecting';
            label = 'Menghubungkan Printer...';
        } else if (hardware === 'usb') {
            status = 'connected';
            mode = 'usb';
            deviceName = state.usbDevice?.productName || 'Printer Thermal USB';
            label = `Printer Terhubung: ${deviceName}`;
        } else if (hardware === 'serial') {
            status = 'connected';
            mode = 'serial';
            const info = typeof state.serialPort?.getInfo === 'function' ? state.serialPort.getInfo() : {};
            deviceName = info.usbProductId ? `Port Serial (${info.usbProductId})` : 'Printer Serial / COM';
            label = `Printer Terhubung: ${deviceName}`;
        } else if (hardware === 'bluetooth') {
            status = 'connected';
            mode = 'bluetooth';
            deviceName = state.btDevice?.name || 'Printer Bluetooth BLE';
            label = `Printer Terhubung: ${deviceName}`;
        } else if (state.savedMode === 'rawbt') {
            status = 'connected';
            mode = 'rawbt';
            deviceName = 'RawBT Android';
            label = 'Mode RawBT (Android Bluetooth)';
        } else if (state.savedMode === 'system') {
            status = 'connected';
            mode = 'system';
            deviceName = 'Dialog Sistem OS';
            label = 'Mode Cetak Sistem (Aktif)';
        }

        return {
            status,
            mode,
            deviceName,
            label,
            error: state.lastError,
            capabilities: {
                usb: typeof navigator !== 'undefined' && 'usb' in navigator,
                serial: typeof navigator !== 'undefined' && 'serial' in navigator,
                bluetooth: typeof navigator !== 'undefined' && 'bluetooth' in navigator,
                rawbt: true,
                system: true,
            },
        };
    }

    function emitStatus() {
        if (typeof window === 'undefined') {
            return;
        }
        window.dispatchEvent(new CustomEvent('kamart:printer-status', { detail: getStatus() }));
    }

    async function closeHardwareHandles() {
        const usbDevice = state.usbDevice;
        const usbInterfaceNumber = state.usbInterfaceNumber;
        const serialPort = state.serialPort;
        const btDevice = state.btDevice;

        state.usbDevice = null;
        state.usbInterfaceNumber = null;
        state.usbEndpointNumber = null;
        state.serialPort = null;
        state.btDevice = null;
        state.btCharacteristic = null;

        if (usbDevice) {
            try {
                if (usbInterfaceNumber !== null) {
                    await usbDevice.releaseInterface(usbInterfaceNumber);
                }
            } catch { }
            try {
                if (usbDevice.opened) {
                    await usbDevice.close();
                }
            } catch { }
        }

        if (serialPort) {
            try {
                await serialPort.close();
            } catch { }
        }

        if (btDevice) {
            try {
                if (btDevice.gatt?.connected) {
                    btDevice.gatt.disconnect();
                }
            } catch { }
        }
    }

    async function openUsbDevice(device) {
        if (!device.opened) {
            await device.open();
        }
        if (device.configuration === null && device.configurations?.length > 0) {
            await device.selectConfiguration(device.configurations[0].configurationValue);
        }

        let targetInterface = null;
        let targetEndpoint = null;
        const activeConfig = device.configuration || device.configurations?.[0];
        const interfaces = activeConfig?.interfaces || [];

        for (const iface of interfaces) {
            for (const alt of iface.alternates || []) {
                const outEp = (alt.endpoints || []).find((ep) => ep.direction === 'out');
                if (outEp) {
                    targetInterface = iface.interfaceNumber;
                    targetEndpoint = outEp.endpointNumber;
                    break;
                }
            }
            if (targetEndpoint !== null) {
                break;
            }
        }

        if (targetInterface === null || targetEndpoint === null) {
            throw new Error('Endpoint cetak OUT tidak ditemukan pada perangkat USB ini.');
        }

        await device.claimInterface(targetInterface);
        state.usbDevice = device;
        state.usbInterfaceNumber = targetInterface;
        state.usbEndpointNumber = targetEndpoint;
    }

    async function connectWebUsb() {
        if (typeof navigator === 'undefined' || !('usb' in navigator)) {
            const msg = 'Browser ini tidak mendukung WebUSB. Gunakan Chrome/Edge atau pilih Mode Cetak Sistem.';
            state.lastError = msg;
            emitStatus();
            throw new Error(msg);
        }

        state.connecting = true;
        state.lastError = '';
        emitStatus();

        try {
            const device = await navigator.usb.requestDevice({ filters: [] });
            await closeHardwareHandles();
            await openUsbDevice(device);
            state.savedMode = 'usb';
            writeSavedMode('usb');
        } catch (error) {
            const msg = error?.name === 'NotFoundError'
                ? 'Pemilihan printer USB dibatalkan.'
                : (error?.message || 'Gagal menghubungkan printer USB.');
            state.lastError = msg;
            throw new Error(msg);
        } finally {
            state.connecting = false;
            emitStatus();
        }
    }

    async function connectWebSerial() {
        if (typeof navigator === 'undefined' || !('serial' in navigator)) {
            const msg = 'Browser ini tidak mendukung Web Serial. Gunakan Chrome/Edge desktop atau pilih Mode Cetak Sistem.';
            state.lastError = msg;
            emitStatus();
            throw new Error(msg);
        }

        state.connecting = true;
        state.lastError = '';
        emitStatus();

        try {
            const port = await navigator.serial.requestPort();
            await closeHardwareHandles();
            if (!port.writable) {
                await port.open({ baudRate: 9600 });
            }
            state.serialPort = port;
            state.savedMode = 'serial';
            writeSavedMode('serial');
        } catch (error) {
            const msg = error?.name === 'NotFoundError'
                ? 'Pemilihan port Serial dibatalkan.'
                : (error?.message || 'Gagal membuka koneksi printer Serial.');
            state.lastError = msg;
            throw new Error(msg);
        } finally {
            state.connecting = false;
            emitStatus();
        }
    }

    async function connectWebBluetooth() {
        if (typeof navigator === 'undefined' || !('bluetooth' in navigator)) {
            const msg = 'Browser ini tidak mendukung Web Bluetooth BLE. Pada HP Android, gunakan mode RawBT.';
            state.lastError = msg;
            emitStatus();
            throw new Error(msg);
        }

        state.connecting = true;
        state.lastError = '';
        emitStatus();

        try {
            const device = await navigator.bluetooth.requestDevice({
                acceptAllDevices: true,
                optionalServices: BLE_THERMAL_SERVICES,
            });
            await closeHardwareHandles();

            const server = await device.gatt.connect();
            const services = await server.getPrimaryServices();
            let writableChar = null;

            for (const service of services) {
                let chars = [];
                try {
                    chars = await service.getCharacteristics();
                } catch {
                    continue;
                }
                writableChar = chars.find(
                    (char) => char.properties?.write || char.properties?.writeWithoutResponse
                ) || null;
                if (writableChar) {
                    break;
                }
            }

            if (!writableChar) {
                server.disconnect();
                throw new Error('Karakteristik tulis GATT tidak ditemukan pada printer Bluetooth ini.');
            }

            device.addEventListener('gattserverdisconnected', () => {
                if (state.btDevice === device) {
                    state.btDevice = null;
                    state.btCharacteristic = null;
                    state.lastError = 'Koneksi printer Bluetooth terputus.';
                    emitStatus();
                }
            });

            state.btDevice = device;
            state.btCharacteristic = writableChar;
            state.savedMode = 'bluetooth';
            writeSavedMode('bluetooth');
        } catch (error) {
            const msg = error?.name === 'NotFoundError'
                ? 'Pemilihan printer Bluetooth dibatalkan.'
                : (error?.message || 'Gagal menghubungkan printer Bluetooth BLE.');
            state.lastError = msg;
            throw new Error(msg);
        } finally {
            state.connecting = false;
            emitStatus();
        }
    }

    function setMode(mode) {
        if (!VALID_MODES.includes(mode)) {
            throw new Error(`Mode printer tidak valid: ${mode}`);
        }

        state.lastError = '';
        state.savedMode = mode;
        writeSavedMode(mode);

        if (mode === 'rawbt' || mode === 'system') {
            closeHardwareHandles().catch(() => {});
        }

        emitStatus();
    }

    async function disconnect() {
        state.lastError = '';
        await closeHardwareHandles();
        state.savedMode = 'disconnected';
        writeSavedMode('disconnected');
        emitStatus();
    }

    async function writeBytesToUsb(bytes) {
        if (!hasUsbHardware()) {
            throw new Error('Printer USB tidak terhubung.');
        }
        const result = await state.usbDevice.transferOut(state.usbEndpointNumber, bytes);
        if (result?.status && result.status !== 'ok') {
            throw new Error(`Pengiriman data USB gagal (${result.status}).`);
        }
    }

    async function writeBytesToSerial(bytes) {
        if (!hasSerialHardware()) {
            throw new Error('Port printer Serial tidak terhubung.');
        }
        const writer = state.serialPort.writable.getWriter();
        try {
            await writer.write(bytes);
        } finally {
            writer.releaseLock();
        }
    }

    async function writeBytesToBluetooth(bytes) {
        if (!hasBluetoothHardware()) {
            throw new Error('Printer Bluetooth BLE tidak terhubung.');
        }

        const chunkSize = 20;
        const characteristic = state.btCharacteristic;
        const canWriteWithResponse = Boolean(
            characteristic.properties?.write && typeof characteristic.writeValueWithResponse === 'function'
        );
        const canWriteWithoutResponse = Boolean(
            characteristic.properties?.writeWithoutResponse && typeof characteristic.writeValueWithoutResponse === 'function'
        );

        for (let offset = 0; offset < bytes.length; offset += chunkSize) {
            const slice = bytes.slice(offset, offset + chunkSize);
            if (canWriteWithResponse) {
                await characteristic.writeValueWithResponse(slice);
            } else if (canWriteWithoutResponse) {
                await characteristic.writeValueWithoutResponse(slice);
            } else {
                await characteristic.writeValue(slice);
            }

            if (offset + chunkSize < bytes.length) {
                await new Promise((resolve) => window.setTimeout(resolve, 15));
            }
        }
    }

    function triggerRawBtIntent(bytes) {
        const b64 = bytesToBase64(bytes);
        const link = document.createElement('a');
        link.href = `rawbt:base64,${b64}`;
        link.style.display = 'none';
        document.body.appendChild(link);
        link.click();
        link.remove();
    }

    function printViaSystemDialog(printUrl = null, timeoutMs = 9000) {
        if (!printUrl) {
            window.print();
            return Promise.resolve({ printed: true, mode: 'system' });
        }

        if (typeof state.activeSystemPrintCleanup === 'function') {
            state.activeSystemPrintCleanup();
            state.activeSystemPrintCleanup = null;
        }

        return new Promise((resolve) => {
            const existing = document.getElementById('kamart-system-print-frame');
            if (existing) {
                existing.remove();
            }

            const iframe = document.createElement('iframe');
            iframe.id = 'kamart-system-print-frame';
            iframe.title = 'Dialog Cetak Struk SK4MART';
            iframe.style.position = 'fixed';
            iframe.style.right = '0';
            iframe.style.bottom = '0';
            iframe.style.width = '1px';
            iframe.style.height = '1px';
            iframe.style.opacity = '0';
            iframe.style.pointerEvents = 'none';
            iframe.style.border = '0';

            let done = false;
            const cleanupLater = () => {
                window.setTimeout(() => {
                    if (iframe.parentNode) {
                        iframe.remove();
                    }
                }, 60000);
            };

            const loadTimer = window.setTimeout(() => {
                if (done) {
                    return;
                }
                done = true;
                state.activeSystemPrintCleanup = null;
                iframe.remove();
                const opened = typeof window.open === 'function' ? window.open(printUrl, '_blank', 'noopener') : null;
                if (opened) {
                    resolve({ printed: true, mode: 'system' });
                    return;
                }
                resolve({
                    printed: false,
                    mode: 'system',
                    reason: 'Dialog cetak sistem melebihi batas waktu muat. Buka halaman cetak secara manual.',
                });
            }, timeoutMs);

            state.activeSystemPrintCleanup = () => {
                if (done) {
                    return;
                }
                done = true;
                window.clearTimeout(loadTimer);
                iframe.onload = null;
                iframe.onerror = null;
                if (iframe.parentNode) {
                    iframe.remove();
                }
                resolve({
                    printed: false,
                    mode: 'system',
                    reason: 'Permintaan cetak digantikan oleh pencetakan baru.',
                });
            };

            iframe.onload = () => {
                if (done) {
                    return;
                }
                done = true;
                state.activeSystemPrintCleanup = null;
                window.clearTimeout(loadTimer);
                try {
                    const hasReceiptPaper = Boolean(iframe.contentDocument?.querySelector('.receipt-paper'));
                    if (!hasReceiptPaper) {
                        iframe.remove();
                        resolve({
                            printed: false,
                            mode: 'system',
                            reason: 'Halaman struk tidak dapat dimuat (sesi berakhir atau transaksi dibatalkan).',
                        });
                        return;
                    }
                    iframe.contentWindow?.focus();
                    iframe.contentWindow?.print();
                    cleanupLater();
                    resolve({ printed: true, mode: 'system' });
                } catch {
                    cleanupLater();
                    if (typeof window.open === 'function') {
                        window.open(printUrl, '_blank', 'noopener');
                    }
                    resolve({ printed: true, mode: 'system' });
                }
            };

            iframe.onerror = () => {
                if (done) {
                    return;
                }
                done = true;
                state.activeSystemPrintCleanup = null;
                window.clearTimeout(loadTimer);
                iframe.remove();
                const opened = typeof window.open === 'function' ? window.open(printUrl, '_blank', 'noopener') : null;
                if (opened) {
                    resolve({ printed: true, mode: 'system' });
                    return;
                }
                resolve({
                    printed: false,
                    mode: 'system',
                    reason: 'Gagal memuat halaman cetak dialog sistem.',
                });
            };

            iframe.src = printUrl;
            document.body.appendChild(iframe);
        });
    }

    async function printReceipt(receiptPayload = {}) {
        state.lastError = '';
        const hardware = activeHardwareTransport();

        if (hardware === 'usb') {
            try {
                const bytes = await buildEscPosReceipt(receiptPayload);
                await writeBytesToUsb(bytes);
                return { printed: true, mode: 'usb' };
            } catch (error) {
                const msg = error?.message || 'Gagal mencetak via WebUSB.';
                state.lastError = msg;
                emitStatus();
                return { printed: false, mode: 'usb', reason: msg };
            }
        }

        if (hardware === 'serial') {
            try {
                const bytes = await buildEscPosReceipt(receiptPayload);
                await writeBytesToSerial(bytes);
                return { printed: true, mode: 'serial' };
            } catch (error) {
                const msg = error?.message || 'Gagal mencetak via Web Serial.';
                state.lastError = msg;
                emitStatus();
                return { printed: false, mode: 'serial', reason: msg };
            }
        }

        if (hardware === 'bluetooth') {
            try {
                const bytes = await buildEscPosReceipt(receiptPayload);
                await writeBytesToBluetooth(bytes);
                return { printed: true, mode: 'bluetooth' };
            } catch (error) {
                const msg = error?.message || 'Gagal mencetak via Web Bluetooth.';
                state.lastError = msg;
                emitStatus();
                return { printed: false, mode: 'bluetooth', reason: msg };
            }
        }

        if (state.savedMode === 'rawbt') {
            try {
                const bytes = await buildEscPosReceipt(receiptPayload);
                triggerRawBtIntent(bytes);
                return { printed: true, mode: 'rawbt' };
            } catch (error) {
                const msg = error?.message || 'Gagal membuka aplikasi RawBT.';
                state.lastError = msg;
                emitStatus();
                return { printed: false, mode: 'rawbt', reason: msg };
            }
        }

        if (state.savedMode === 'system') {
            return printViaSystemDialog(receiptPayload.print_url || null);
        }

        const reason = 'Printer thermal belum terhubung.';
        return {
            printed: false,
            mode: state.savedMode === 'auto' ? 'system' : state.savedMode,
            reason,
        };
    }

    function escapeHtml(text) {
        return String(text ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function printHtmlInHiddenFrame(html, timeoutMs = 9000) {
        if (typeof state.activeHiddenHtmlCleanup === 'function') {
            state.activeHiddenHtmlCleanup();
            state.activeHiddenHtmlCleanup = null;
        }

        return new Promise((resolve) => {
            const existing = document.getElementById('kamart-system-print-frame');
            if (existing) {
                existing.remove();
            }

            const iframe = document.createElement('iframe');
            iframe.id = 'kamart-system-print-frame';
            iframe.title = 'Dialog Cetak Struk SK4MART';
            iframe.style.position = 'fixed';
            iframe.style.right = '0';
            iframe.style.bottom = '0';
            iframe.style.width = '1px';
            iframe.style.height = '1px';
            iframe.style.opacity = '0';
            iframe.style.pointerEvents = 'none';
            iframe.style.border = '0';

            let done = false;
            const loadTimer = window.setTimeout(() => {
                if (done) {
                    return;
                }
                done = true;
                state.activeHiddenHtmlCleanup = null;
                iframe.remove();
                window.print();
                resolve({ printed: true, mode: 'system' });
            }, timeoutMs);

            state.activeHiddenHtmlCleanup = () => {
                if (done) {
                    return;
                }
                done = true;
                window.clearTimeout(loadTimer);
                iframe.onload = null;
                if (iframe.parentNode) {
                    iframe.remove();
                }
                resolve({
                    printed: false,
                    mode: 'system',
                    reason: 'Permintaan tes cetak digantikan.',
                });
            };

            iframe.onload = () => {
                if (done) {
                    return;
                }
                done = true;
                state.activeHiddenHtmlCleanup = null;
                window.clearTimeout(loadTimer);
                try {
                    iframe.contentWindow?.focus();
                    iframe.contentWindow?.print();
                } catch {
                    window.print();
                }
                window.setTimeout(() => {
                    if (iframe.parentNode) {
                        iframe.remove();
                    }
                }, 60000);
                resolve({ printed: true, mode: 'system' });
            };

            iframe.srcdoc = html;
            document.body.appendChild(iframe);
        });
    }

    async function testPrint(overrides = {}) {
        const current = getStatus();
        if (current.status !== 'connected') {
            const msg = 'Hubungkan printer USB/Serial/Bluetooth atau aktifkan mode RawBT/Cetak Sistem terlebih dahulu.';
            state.lastError = msg;
            emitStatus();
            throw new Error(msg);
        }

        const payload = buildSamplePayload(overrides);
        if (current.mode === 'system') {
            const store = payload.store_setting;
            const paper = store.receipt_paper_size === '80mm' ? '80mm' : '58mm';
            const margin = paper === '80mm' ? '3mm' : '2mm';
            const printableMax = paper === '80mm' ? '74mm' : '54mm';
            const logoSrc = store.logo_url || DEFAULT_RECEIPT_LOGO_URL;
            const logoHtml = store.show_logo_on_receipt
                ? `<div style="text-align:center;margin-bottom:6px;"><img src="${escapeHtml(logoSrc)}" alt="${escapeHtml(store.store_name || 'SK4MART')}" style="max-height:48px;width:auto;object-fit:contain;filter:grayscale(1) contrast(1.25);"></div>`
                : '';
            const html = `<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><style>@page{size:${paper} auto;margin:${margin};}body{box-sizing:border-box;font-family:monospace;font-size:12px;width:100%;max-width:${printableMax};margin:0;padding:0;color:#000;}h1{font-size:13px;margin:0 0 4px;text-align:center;}p{margin:2px 0;}hr{border:0;border-top:1px dashed #333;margin:6px 0;}.row{display:flex;justify-content:space-between;gap:8px;}</style></head><body>${logoHtml}<h1>${escapeHtml(store.receipt_title)}</h1>${store.address ? `<p style="text-align:center">${escapeHtml(store.address)}</p>` : ''}${store.phone ? `<p style="text-align:center">Telp: ${escapeHtml(store.phone)}</p>` : ''}<hr><div class="row"><span>No</span><span>TES-CETAK-001</span></div><div class="row"><span>Kertas</span><span>${paper}</span></div><hr><p>Buku Tulis Sidu 38 Lbr</p><div class="row"><span>2 x Rp 4.000</span><span>Rp 8.000</span></div><p>Air Mineral 600ml</p><div class="row"><span>1 x Rp 3.500</span><span>Rp 3.500</span></div><hr><div class="row"><strong>TOTAL</strong><strong>Rp 11.500</strong></div><div class="row"><span>Dibayar</span><span>Rp 15.000</span></div><div class="row"><span>Kembali</span><span>Rp 3.500</span></div><hr><p style="text-align:center">${escapeHtml(store.receipt_footer)}</p></body></html>`;
            await printHtmlInHiddenFrame(html);
            return;
        }

        const result = await printReceipt(payload);
        if (!result.printed) {
            throw new Error(result.reason || 'Tes cetak struk gagal.');
        }
    }

    async function attemptAutoReconnect() {
        if (typeof navigator === 'undefined') {
            return;
        }

        if (!state.listenersAttached) {
            state.listenersAttached = true;

            if ('usb' in navigator && typeof navigator.usb.addEventListener === 'function') {
                navigator.usb.addEventListener('connect', async (event) => {
                    if (
                        state.connecting ||
                        activeHardwareTransport() ||
                        state.savedMode === 'disconnected' ||
                        (state.savedMode !== 'usb' && state.savedMode !== 'auto') ||
                        !event?.device
                    ) {
                        return;
                    }
                    try {
                        await openUsbDevice(event.device);
                        state.savedMode = 'usb';
                        state.lastError = '';
                        emitStatus();
                    } catch { }
                });

                navigator.usb.addEventListener('disconnect', (event) => {
                    if (state.usbDevice && event.device === state.usbDevice) {
                        state.usbDevice = null;
                        state.usbInterfaceNumber = null;
                        state.usbEndpointNumber = null;
                        state.lastError = 'Kabel printer USB dilepas.';
                        emitStatus();
                    }
                });
            }

            if ('serial' in navigator && typeof navigator.serial.addEventListener === 'function') {
                navigator.serial.addEventListener('connect', async (event) => {
                    const port = event?.port || event?.target;
                    if (
                        state.connecting ||
                        activeHardwareTransport() ||
                        state.savedMode === 'disconnected' ||
                        (state.savedMode !== 'serial' && state.savedMode !== 'auto') ||
                        !port
                    ) {
                        return;
                    }
                    try {
                        if (!port.writable) {
                            await port.open({ baudRate: 9600 });
                        }
                        state.serialPort = port;
                        state.savedMode = 'serial';
                        state.lastError = '';
                        emitStatus();
                    } catch { }
                });

                navigator.serial.addEventListener('disconnect', (event) => {
                    if (state.serialPort && (event.target === state.serialPort || event.port === state.serialPort)) {
                        state.serialPort = null;
                        state.lastError = 'Port printer Serial terputus.';
                        emitStatus();
                    }
                });
            }
        }

        if (state.savedMode === 'rawbt' || state.savedMode === 'system' || state.savedMode === 'disconnected') {
            emitStatus();
            return;
        }

        if ((state.savedMode === 'usb' || state.savedMode === 'auto') && 'usb' in navigator) {
            try {
                const devices = await navigator.usb.getDevices();
                if (devices.length > 0) {
                    await openUsbDevice(devices[0]);
                    state.savedMode = 'usb';
                    emitStatus();
                    return;
                }
            } catch { }
        }

        if ((state.savedMode === 'serial' || state.savedMode === 'auto') && 'serial' in navigator) {
            try {
                const ports = await navigator.serial.getPorts();
                if (ports.length > 0) {
                    if (!ports[0].writable) {
                        await ports[0].open({ baudRate: 9600 });
                    }
                    state.serialPort = ports[0];
                    state.savedMode = 'serial';
                    emitStatus();
                    return;
                }
            } catch { }
        }

        emitStatus();
    }

    attemptAutoReconnect();

    return {
        connectWebUsb,
        connectWebSerial,
        connectWebBluetooth,
        setMode,
        disconnect,
        testPrint,
        printReceipt,
        printViaSystemDialog,
        getStatus,
    };
}

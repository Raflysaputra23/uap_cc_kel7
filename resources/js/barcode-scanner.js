const SOUND_PREF_KEY = 'kamart.scanner.sound';
const IGNORED_MODIFIER_KEYS = new Set([
    'Shift',
    'CapsLock',
    'NumLock',
    'ScrollLock',
    'AltGraph',
]);

let sharedAudioContext = null;

export function getScannerSoundPreference() {
    try {
        if (typeof window === 'undefined' || !window.localStorage) {
            return true;
        }
        const saved = window.localStorage.getItem(SOUND_PREF_KEY);
        if (saved === null) {
            return true;
        }
        return saved !== '0' && saved !== 'false';
    } catch {
        return true;
    }
}

export function setScannerSoundPreference(enabled) {
    const normalized = Boolean(enabled);
    try {
        if (typeof window !== 'undefined' && window.localStorage) {
            window.localStorage.setItem(SOUND_PREF_KEY, normalized ? '1' : '0');
        }
    } catch {
        // Abaikan jika penyimpanan lokal dibatasi browser.
    }
    return normalized;
}

export function playScanBeep(type = 'success', enabled = true) {
    if (!enabled || typeof window === 'undefined') {
        return false;
    }

    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) {
        return false;
    }

    try {
        if (!sharedAudioContext) {
            sharedAudioContext = new AudioCtx();
        }
        if (sharedAudioContext.state === 'suspended' && typeof sharedAudioContext.resume === 'function') {
            sharedAudioContext.resume().catch(() => {});
        }

        const now = sharedAudioContext.currentTime;
        const osc = sharedAudioContext.createOscillator();
        const gain = sharedAudioContext.createGain();

        if (type === 'success') {
            osc.type = 'sine';
            osc.frequency.setValueAtTime(1760, now);
            osc.frequency.setValueAtTime(2200, now + 0.04);
            gain.gain.setValueAtTime(0.12, now);
            gain.gain.exponentialRampToValueAtTime(0.001, now + 0.11);
            osc.connect(gain);
            gain.connect(sharedAudioContext.destination);
            osc.start(now);
            osc.stop(now + 0.12);
        } else {
            osc.type = 'triangle';
            osc.frequency.setValueAtTime(280, now);
            osc.frequency.setValueAtTime(210, now + 0.08);
            gain.gain.setValueAtTime(0.14, now);
            gain.gain.exponentialRampToValueAtTime(0.001, now + 0.2);
            osc.connect(gain);
            gain.connect(sharedAudioContext.destination);
            osc.start(now);
            osc.stop(now + 0.21);
        }

        return true;
    } catch {
        return false;
    }
}

function isEditableElement(el) {
    if (!el || typeof el.tagName !== 'string') {
        return false;
    }
    const tag = el.tagName.toUpperCase();
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') {
        return true;
    }
    return Boolean(el.isContentEditable);
}

export function createHardwareScannerListener(options = {}) {
    const {
        onScan,
        isSuspended = () => false,
        minLength = 3,
        maxInterKeyDelayMs = 100,
        target = typeof window !== 'undefined' ? window : null,
        nowFn = () => Date.now(),
    } = options;

    let buffer = '';
    let lastKeyTime = 0;

    const reset = () => {
        buffer = '';
        lastKeyTime = 0;
    };

    const handleKeyDown = (event) => {
        if (!event || typeof onScan !== 'function') {
            return;
        }

        if (isSuspended()) {
            reset();
            return;
        }

        const activeEl = typeof document !== 'undefined' ? document.activeElement : null;
        if (isEditableElement(event.target) || isEditableElement(activeEl)) {
            reset();
            return;
        }

        const key = event.key;
        if (IGNORED_MODIFIER_KEYS.has(key)) {
            return;
        }

        if (event.ctrlKey || event.altKey || event.metaKey) {
            reset();
            return;
        }

        const now = nowFn();

        if (key === 'Enter' || key === 'NumpadEnter' || key === 'Tab') {
            const elapsed = lastKeyTime > 0 ? now - lastKeyTime : Number.POSITIVE_INFINITY;
            const candidate = buffer.trim();
            reset();

            if (candidate.length >= minLength && elapsed <= maxInterKeyDelayMs * 2) {
                if (typeof event.preventDefault === 'function') {
                    event.preventDefault();
                }
                if (typeof event.stopPropagation === 'function') {
                    event.stopPropagation();
                }
                onScan(candidate);
            }
            return;
        }

        if (typeof key === 'string' && key.length === 1) {
            if (lastKeyTime > 0 && now - lastKeyTime > maxInterKeyDelayMs) {
                buffer = '';
            }
            if (key === ' ' && buffer.length >= 2 && lastKeyTime > 0 && now - lastKeyTime <= maxInterKeyDelayMs) {
                if (typeof event.preventDefault === 'function') {
                    event.preventDefault();
                }
                if (typeof event.stopPropagation === 'function') {
                    event.stopPropagation();
                }
            }
            buffer += key;
            lastKeyTime = now;
            return;
        }

        reset();
    };

    if (target && typeof target.addEventListener === 'function') {
        target.addEventListener('keydown', handleKeyDown, true);
    }

    return {
        handleKeyDown,
        reset,
        destroy() {
            reset();
            if (target && typeof target.removeEventListener === 'function') {
                target.removeEventListener('keydown', handleKeyDown, true);
            }
        },
    };
}

export function decodeRgbaFrame(rgbaData, width, height, zxingMod, readerInstance = null) {
    if (!rgbaData || !zxingMod || width <= 0 || height <= 0) {
        return null;
    }

    const {
        MultiFormatReader,
        BarcodeFormat,
        DecodeHintType,
        RGBLuminanceSource,
        BinaryBitmap,
        HybridBinarizer,
        GlobalHistogramBinarizer,
    } = zxingMod;

    if (
        !MultiFormatReader
        || !BarcodeFormat
        || !DecodeHintType
        || !RGBLuminanceSource
        || !BinaryBitmap
        || !HybridBinarizer
    ) {
        return null;
    }

    const pixelCount = width * height;
    if (rgbaData.length < pixelCount * 4) {
        return null;
    }

    const grayscale = new Uint8ClampedArray(pixelCount);
    for (let i = 0, j = 0; i < pixelCount; i += 1, j += 4) {
        grayscale[i] = (rgbaData[j] * 306 + rgbaData[j + 1] * 601 + rgbaData[j + 2] * 117) >> 10;
    }

    const hints = new Map();
    hints.set(DecodeHintType.POSSIBLE_FORMATS, [
        BarcodeFormat.EAN_13,
        BarcodeFormat.EAN_8,
        BarcodeFormat.UPC_A,
        BarcodeFormat.UPC_E,
        BarcodeFormat.CODE_128,
        BarcodeFormat.CODE_39,
        BarcodeFormat.QR_CODE,
    ]);
    hints.set(DecodeHintType.TRY_HARDER, true);

    const reader = readerInstance || new MultiFormatReader();
    if (!reader.__kamartHintsConfigured) {
        reader.setHints(hints);
        reader.__kamartHintsConfigured = true;
    }

    const source = new RGBLuminanceSource(grayscale, width, height);

    try {
        try {
            const hybridBitmap = new BinaryBitmap(new HybridBinarizer(source));
            const result = reader.decodeWithState(hybridBitmap);
            const text = String(result?.getText?.() ?? result?.text ?? '').trim();
            if (text !== '') {
                return text;
            }
        } catch {
            // Lanjutkan ke binarizer kedua jika frame kurang tajam.
        }

        if (GlobalHistogramBinarizer) {
            try {
                reader.reset();
                const globalBitmap = new BinaryBitmap(new GlobalHistogramBinarizer(source));
                const result = reader.decodeWithState(globalBitmap);
                const text = String(result?.getText?.() ?? result?.text ?? '').trim();
                if (text !== '') {
                    return text;
                }
            } catch {
                // Frame ini belum memiliki barcode terbaca.
            }
        }
    } finally {
        try {
            reader.reset();
        } catch {
            // Abaikan error reset internal ZXing.
        }
    }

    return null;
}

const NATIVE_BARCODE_FORMATS = [
    'ean_13',
    'ean_8',
    'upc_a',
    'upc_e',
    'code_128',
    'code_39',
    'qr_code',
];

export function createLiveScanConfirmTracker(options = {}) {
    const {
        requiredReads = 2,
        windowMs = 1200,
        nowFn = () => Date.now(),
    } = options;

    let candidate = '';
    let count = 0;
    let lastSeenAt = 0;

    const reset = () => {
        candidate = '';
        count = 0;
        lastSeenAt = 0;
    };

    const record = (normalizedCode) => {
        if (requiredReads <= 1) {
            return true;
        }

        const now = nowFn();
        if (normalizedCode === candidate && lastSeenAt > 0 && now - lastSeenAt <= windowMs) {
            count += 1;
            lastSeenAt = now;
        } else {
            candidate = normalizedCode;
            count = 1;
            lastSeenAt = now;
        }

        if (count >= requiredReads) {
            reset();
            return true;
        }

        return false;
    };

    return {
        record,
        reset,
    };
}

async function createNativeBarcodeDetector() {
    if (typeof window === 'undefined' || typeof window.BarcodeDetector !== 'function') {
        return null;
    }

    try {
        let supported = NATIVE_BARCODE_FORMATS;
        if (typeof window.BarcodeDetector.getSupportedFormats === 'function') {
            const browserFormats = await window.BarcodeDetector.getSupportedFormats();
            if (Array.isArray(browserFormats)) {
                supported = NATIVE_BARCODE_FORMATS.filter((fmt) => browserFormats.includes(fmt));
            }
        }
        if (supported.length === 0) {
            return null;
        }
        return new window.BarcodeDetector({ formats: supported });
    } catch {
        return null;
    }
}

export function createCameraScanner(options = {}) {
    const {
        elementId,
        onDecode,
        onError,
        continuous = true,
        dedupeWindowMs = 1500,
        globalCooldownMs = 600,
        confirmReads = 2,
        confirmWindowMs = 1200,
        nowFn = () => Date.now(),
    } = options;

    const liveConfirmTracker = createLiveScanConfirmTracker({
        requiredReads: confirmReads,
        windowMs: confirmWindowMs,
        nowFn,
    });

    let zxingModule = null;
    let zxingReader = null;
    let nativeDetector = null;
    let nativeDetectorChecked = false;

    let mediaStream = null;
    let videoEl = null;
    let scanTimer = null;
    let running = false;
    let scanningFrame = false;
    let sessionToken = 0;
    let tickCount = 0;

    let workCanvas = null;
    let workCtx = null;

    let cameras = [];
    let currentCameraIndex = 0;
    let lastCode = '';
    let lastSameCodeAt = 0;
    let lastAnyScanAt = 0;

    async function loadZxingLibrary() {
        if (!zxingModule) {
            zxingModule = await import('@zxing/library');
        }
        return zxingModule;
    }

    async function ensureNativeDetector() {
        if (!nativeDetectorChecked) {
            nativeDetectorChecked = true;
            nativeDetector = await createNativeBarcodeDetector();
        }
        return nativeDetector;
    }

    function ensureWorkCanvas(width, height) {
        if (!workCanvas && typeof document !== 'undefined') {
            workCanvas = document.createElement('canvas');
            workCtx = workCanvas.getContext('2d', { willReadFrequently: true });
        }
        if (!workCanvas || !workCtx) {
            return null;
        }
        if (workCanvas.width !== width || workCanvas.height !== height) {
            workCanvas.width = width;
            workCanvas.height = height;
        }
        return { canvas: workCanvas, ctx: workCtx };
    }

    function pickPreferredCameraIndex(list) {
        if (!Array.isArray(list) || list.length === 0) {
            return 0;
        }
        const rearIdx = list.findIndex((cam) => /back|rear|environment|belakang/i.test(cam.label || ''));
        return rearIdx >= 0 ? rearIdx : 0;
    }

    function mapCameraError(error) {
        const msg = String(error?.message || error || '');
        if (/NotAllowedError|Permission denied|permission/i.test(msg)) {
            return 'Izin kamera ditolak. Izinkan akses kamera pada browser lalu coba lagi.';
        }
        if (/NotFoundError|Requested device not found|no camera/i.test(msg)) {
            return 'Kamera tidak ditemukan pada perangkat ini.';
        }
        if (/NotReadableError|TrackStartError|in use/i.test(msg)) {
            return 'Kamera sedang digunakan oleh aplikasi lain.';
        }
        if (/secure context|https/i.test(msg)) {
            return 'Kamera memerlukan koneksi HTTPS atau akses melalui localhost.';
        }
        return msg || 'Gagal mengaktifkan kamera scanner.';
    }

    function stopStreamTracks(stream) {
        if (!stream || typeof stream.getTracks !== 'function') {
            return;
        }
        for (const track of stream.getTracks()) {
            try {
                track.stop();
            } catch {
                // Abaikan error penghentian track.
            }
        }
    }

    function clearScannerContainer() {
        if (typeof document === 'undefined' || !elementId) {
            return;
        }
        const container = document.getElementById(elementId);
        if (container) {
            container.replaceChildren();
        }
    }

    async function stop() {
        sessionToken += 1;
        running = false;
        scanningFrame = false;
        liveConfirmTracker.reset();

        if (scanTimer) {
            clearTimeout(scanTimer);
            scanTimer = null;
        }

        if (videoEl) {
            try {
                videoEl.pause();
                videoEl.srcObject = null;
            } catch {
                // Abaikan error cleanup elemen video.
            }
            videoEl = null;
        }

        if (mediaStream) {
            stopStreamTracks(mediaStream);
            mediaStream = null;
        }

        clearScannerContainer();
    }

    function renderVideoSurface(stream) {
        const container = typeof document !== 'undefined' ? document.getElementById(elementId) : null;
        if (!container) {
            throw new Error(`Elemen kamera "${elementId}" tidak ditemukan.`);
        }

        container.replaceChildren();

        const video = document.createElement('video');
        video.autoplay = true;
        video.playsInline = true;
        video.muted = true;
        video.className = 'w-full h-full object-cover';
        video.srcObject = stream;

        const overlay = document.createElement('div');
        overlay.className = 'pointer-events-none absolute inset-0 flex items-center justify-center p-4';

        const frameBox = document.createElement('div');
        frameBox.className = 'relative w-[86%] max-w-sm h-[52%] rounded-xl border-2 border-emerald-400/90 shadow-[0_0_0_9999px_rgba(15,23,42,0.35)]';

        const scanLine = document.createElement('div');
        scanLine.className = 'absolute inset-x-3 top-1/2 -translate-y-1/2 h-0.5 bg-emerald-400/80 rounded-full';

        frameBox.appendChild(scanLine);
        overlay.appendChild(frameBox);
        container.appendChild(video);
        container.appendChild(overlay);

        return video;
    }

    async function waitForVideoReady(video) {
        if (video.readyState >= 1 && video.videoWidth > 0) {
            await video.play().catch(() => {});
            return;
        }

        await new Promise((resolve) => {
            let settled = false;
            const finish = () => {
                if (settled) {
                    return;
                }
                settled = true;
                video.removeEventListener('loadedmetadata', finish);
                video.removeEventListener('canplay', finish);
                clearTimeout(timer);
                resolve();
            };
            const timer = setTimeout(finish, 2500);
            video.addEventListener('loadedmetadata', finish, { once: true });
            video.addEventListener('canplay', finish, { once: true });
        });

        await video.play().catch(() => {});
    }

    async function acquireStreamWithFallback(deviceId) {
        const attempts = deviceId
            ? [
                  { video: { deviceId: { exact: deviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false },
                  { video: { deviceId: { exact: deviceId } }, audio: false },
              ]
            : [
                  { video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false },
                  { video: true, audio: false },
              ];

        let lastErr = null;
        for (const constraints of attempts) {
            try {
                return await navigator.mediaDevices.getUserMedia(constraints);
            } catch (err) {
                lastErr = err;
            }
        }
        throw lastErr || new Error('Gagal mengakses kamera.');
    }

    async function refreshCameraList(activeDeviceId = '') {
        if (!navigator?.mediaDevices?.enumerateDevices) {
            cameras = [];
            currentCameraIndex = 0;
            return;
        }
        try {
            const devices = await navigator.mediaDevices.enumerateDevices();
            const videoInputs = devices.filter((d) => d.kind === 'videoinput');
            cameras = videoInputs.map((d, idx) => ({
                id: d.deviceId,
                label: d.label || `Kamera ${idx + 1}`,
            }));
        } catch {
            cameras = [];
        }

        if (cameras.length === 0) {
            currentCameraIndex = 0;
            return;
        }

        if (activeDeviceId) {
            const matchedIdx = cameras.findIndex((cam) => cam.id === activeDeviceId);
            if (matchedIdx >= 0) {
                currentCameraIndex = matchedIdx;
                return;
            }
        }

        currentCameraIndex = pickPreferredCameraIndex(cameras);
    }

    function emitDecodedText(rawCode, bypassGuards = false) {
        const code = String(rawCode || '').trim();
        if (!code) {
            return false;
        }

        const now = nowFn();
        const normalized = code.toLowerCase();

        if (!bypassGuards) {
            if (continuous) {
                if (now - lastAnyScanAt < globalCooldownMs) {
                    return false;
                }
                if (normalized === lastCode && now - lastSameCodeAt < dedupeWindowMs) {
                    return false;
                }
            }

            if (!liveConfirmTracker.record(normalized)) {
                return false;
            }
        } else {
            liveConfirmTracker.reset();
        }

        lastCode = normalized;
        lastSameCodeAt = now;
        lastAnyScanAt = now;

        if (typeof onDecode === 'function') {
            onDecode(code);
        }

        if (!continuous) {
            stop();
        }

        return true;
    }

    function extractFrameImageData(video, sx, sy, sw, sh, rotate90 = false) {
        const scale = Math.min(1, 960 / Math.max(sw, sh));
        const dw = Math.max(1, Math.round(sw * scale));
        const dh = Math.max(1, Math.round(sh * scale));

        const targetWidth = rotate90 ? dh : dw;
        const targetHeight = rotate90 ? dw : dh;
        const surface = ensureWorkCanvas(targetWidth, targetHeight);
        if (!surface) {
            return null;
        }

        const { ctx } = surface;
        ctx.save();
        if (rotate90) {
            ctx.translate(targetWidth, 0);
            ctx.rotate(Math.PI / 2);
        }
        ctx.drawImage(video, sx, sy, sw, sh, 0, 0, dw, dh);
        ctx.restore();

        return ctx.getImageData(0, 0, targetWidth, targetHeight);
    }

    async function decodeCurrentVideoFrame(token) {
        if (!running || token !== sessionToken || !videoEl || scanningFrame) {
            return;
        }
        if (videoEl.readyState < 2 || videoEl.videoWidth <= 0 || videoEl.videoHeight <= 0) {
            return;
        }

        scanningFrame = true;
        tickCount += 1;

        try {
            const detector = await ensureNativeDetector();
            if (!running || token !== sessionToken) {
                return;
            }

            if (detector) {
                try {
                    const detected = await detector.detect(videoEl);
                    if (!running || token !== sessionToken) {
                        return;
                    }
                    const nativeCode = detected?.find((entry) => String(entry?.rawValue || '').trim() !== '')?.rawValue;
                    if (nativeCode) {
                        emitDecodedText(nativeCode);
                        return;
                    }
                } catch {
                    // Jatuhkan ke ZXing jika Native BarcodeDetector gagal pada frame ini.
                }
            }

            const zxing = await loadZxingLibrary();
            if (!running || token !== sessionToken) {
                return;
            }
            if (!zxingReader && zxing?.MultiFormatReader) {
                zxingReader = new zxing.MultiFormatReader();
            }

            const vw = videoEl.videoWidth;
            const vh = videoEl.videoHeight;
            const cropWidth = Math.max(1, Math.round(vw * 0.92));
            const cropHeight = Math.max(1, Math.round(vh * 0.55));
            const cropX = Math.max(0, Math.round((vw - cropWidth) / 2));
            const cropY = Math.max(0, Math.round((vh - cropHeight) / 2));

            const useFullFrame = tickCount % 2 === 1;
            const primaryImage = useFullFrame
                ? extractFrameImageData(videoEl, 0, 0, vw, vh, false)
                : extractFrameImageData(videoEl, cropX, cropY, cropWidth, cropHeight, false);

            if (primaryImage) {
                const text = decodeRgbaFrame(primaryImage.data, primaryImage.width, primaryImage.height, zxing, zxingReader);
                if (text) {
                    emitDecodedText(text);
                    return;
                }
            }

            if (tickCount % 4 === 3) {
                const rotatedImage = extractFrameImageData(videoEl, cropX, cropY, cropWidth, cropHeight, true);
                if (rotatedImage) {
                    const rotatedText = decodeRgbaFrame(
                        rotatedImage.data,
                        rotatedImage.width,
                        rotatedImage.height,
                        zxing,
                        zxingReader
                    );
                    if (rotatedText) {
                        emitDecodedText(rotatedText);
                    }
                }
            }
        } finally {
            scanningFrame = false;
        }
    }

    function scheduleNextScan(token) {
        if (!running || token !== sessionToken) {
            return;
        }
        scanTimer = setTimeout(async () => {
            await decodeCurrentVideoFrame(token);
            if (running && token === sessionToken) {
                scheduleNextScan(token);
            }
        }, 130);
    }

    async function openCameraStream(deviceId = '') {
        await stop();
        const myToken = sessionToken;
        tickCount = 0;

        let acquiredStream = null;
        try {
            acquiredStream = await acquireStreamWithFallback(deviceId);
            if (myToken !== sessionToken) {
                stopStreamTracks(acquiredStream);
                return { ok: false, cancelled: true, cameras };
            }

            mediaStream = acquiredStream;
            const primaryTrack = acquiredStream.getVideoTracks?.()[0];
            if (primaryTrack && typeof primaryTrack.applyConstraints === 'function') {
                primaryTrack.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});
            }

            const trackDeviceId = primaryTrack?.getSettings?.()?.deviceId || deviceId || '';
            await refreshCameraList(trackDeviceId);
            if (myToken !== sessionToken) {
                await stop();
                return { ok: false, cancelled: true, cameras };
            }

            videoEl = renderVideoSurface(acquiredStream);
            await waitForVideoReady(videoEl);
            if (myToken !== sessionToken) {
                await stop();
                return { ok: false, cancelled: true, cameras };
            }

            // Pra-muat pustaka scanner tanpa memblokir tampilan video.
            loadZxingLibrary().catch(() => {});
            ensureNativeDetector().catch(() => {});

            running = true;
            scheduleNextScan(myToken);

            return {
                ok: true,
                cameras,
                activeCamera: cameras[currentCameraIndex] || null,
            };
        } catch (error) {
            stopStreamTracks(acquiredStream);
            await stop();
            throw error;
        }
    }

    async function start() {
        if (typeof window === 'undefined' || !navigator?.mediaDevices?.getUserMedia) {
            const msg = 'Kamera memerlukan koneksi HTTPS (atau localhost) pada browser yang mendukung.';
            if (typeof onError === 'function') {
                onError(msg);
            }
            return { ok: false, error: msg, cameras: [] };
        }

        lastCode = '';
        lastSameCodeAt = 0;
        lastAnyScanAt = 0;
        liveConfirmTracker.reset();

        try {
            return await openCameraStream('');
        } catch (error) {
            const friendly = mapCameraError(error);
            if (typeof onError === 'function') {
                onError(friendly);
            }
            return { ok: false, error: friendly, cameras };
        }
    }

    async function selectCamera(cameraId) {
        const targetId = String(cameraId || '');
        if (!targetId) {
            return { ok: false, error: 'Kamera yang dipilih tidak valid.', cameras };
        }

        try {
            return await openCameraStream(targetId);
        } catch (error) {
            const friendly = mapCameraError(error);
            if (typeof onError === 'function') {
                onError(friendly);
            }
            return { ok: false, error: friendly, cameras };
        }
    }

    async function switchCamera() {
        if (!Array.isArray(cameras) || cameras.length < 2) {
            return { ok: false, cameras };
        }
        const nextIndex = (currentCameraIndex + 1) % cameras.length;
        return selectCamera(cameras[nextIndex]?.id || '');
    }

    async function scanFile(file) {
        if (!file) {
            return { ok: false, error: 'Pilih file foto terlebih dahulu.' };
        }
        if (typeof URL === 'undefined' || typeof Image === 'undefined' || typeof document === 'undefined') {
            return { ok: false, error: 'Browser tidak mendukung pembacaan file gambar.' };
        }

        const scanToken = sessionToken;
        const objectUrl = URL.createObjectURL(file);
        try {
            const image = await new Promise((resolve, reject) => {
                const img = new Image();
                img.onload = () => resolve(img);
                img.onerror = () => reject(new Error('File gambar tidak dapat dibuka.'));
                img.src = objectUrl;
            });
            if (scanToken !== sessionToken) {
                return { ok: false, cancelled: true };
            }

            const origW = image.naturalWidth || image.width;
            const origH = image.naturalHeight || image.height;
            if (!origW || !origH) {
                return { ok: false, error: 'Ukuran gambar tidak valid.' };
            }

            const scale = Math.min(1, 1600 / Math.max(origW, origH));
            const targetW = Math.max(1, Math.round(origW * scale));
            const targetH = Math.max(1, Math.round(origH * scale));

            const fileCanvas = document.createElement('canvas');
            fileCanvas.width = targetW;
            fileCanvas.height = targetH;
            const fileCtx = fileCanvas.getContext('2d', { willReadFrequently: true });
            fileCtx.drawImage(image, 0, 0, targetW, targetH);

            const detector = await ensureNativeDetector();
            if (scanToken !== sessionToken) {
                return { ok: false, cancelled: true };
            }
            if (detector) {
                try {
                    const detected = await detector.detect(fileCanvas);
                    if (scanToken !== sessionToken) {
                        return { ok: false, cancelled: true };
                    }
                    const nativeCode = detected?.find((entry) => String(entry?.rawValue || '').trim() !== '')?.rawValue;
                    if (nativeCode) {
                        const code = String(nativeCode).trim();
                        if (scanToken !== sessionToken) {
                            return { ok: false, cancelled: true };
                        }
                        emitDecodedText(code, true);
                        return { ok: true, code };
                    }
                } catch {
                    // Lanjutkan dengan ZXing.
                }
            }

            const zxing = await loadZxingLibrary();
            if (scanToken !== sessionToken) {
                return { ok: false, cancelled: true };
            }
            if (!zxingReader && zxing?.MultiFormatReader) {
                zxingReader = new zxing.MultiFormatReader();
            }

            const zeroDeg = fileCtx.getImageData(0, 0, targetW, targetH);
            const firstMatch = decodeRgbaFrame(zeroDeg.data, zeroDeg.width, zeroDeg.height, zxing, zxingReader);
            if (firstMatch) {
                if (scanToken !== sessionToken) {
                    return { ok: false, cancelled: true };
                }
                emitDecodedText(firstMatch, true);
                return { ok: true, code: firstMatch };
            }

            const rotatedCanvas = document.createElement('canvas');
            rotatedCanvas.width = targetH;
            rotatedCanvas.height = targetW;
            const rotatedCtx = rotatedCanvas.getContext('2d', { willReadFrequently: true });
            rotatedCtx.translate(targetH, 0);
            rotatedCtx.rotate(Math.PI / 2);
            rotatedCtx.drawImage(fileCanvas, 0, 0);

            const ninetyDeg = rotatedCtx.getImageData(0, 0, targetH, targetW);
            const rotatedMatch = decodeRgbaFrame(
                ninetyDeg.data,
                ninetyDeg.width,
                ninetyDeg.height,
                zxing,
                zxingReader
            );
            if (rotatedMatch) {
                if (scanToken !== sessionToken) {
                    return { ok: false, cancelled: true };
                }
                emitDecodedText(rotatedMatch, true);
                return { ok: true, code: rotatedMatch };
            }

            if (scanToken !== sessionToken) {
                return { ok: false, cancelled: true };
            }

            return {
                ok: false,
                error: 'Barcode tidak terbaca pada foto ini. Pastikan gambar fokus, terang, dan tidak buram.',
            };
        } catch (error) {
            return {
                ok: false,
                error: error?.message || 'Gagal membaca barcode dari foto.',
            };
        } finally {
            URL.revokeObjectURL(objectUrl);
        }
    }

    return {
        start,
        stop,
        selectCamera,
        switchCamera,
        scanFile,
        isRunning: () => running,
        getCameras: () => cameras,
    };
}

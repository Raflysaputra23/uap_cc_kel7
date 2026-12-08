import './bootstrap';
import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import { initPwa } from './pwa';
import { createPosTerminal } from './pos-terminal';
import { createKamartPrinter } from './thermal-printer';
import {
    createCameraScanner,
    createHardwareScannerListener,
    decodeRgbaFrame,
    getScannerSoundPreference,
    playScanBeep,
    setScannerSoundPreference,
} from './barcode-scanner.js';

window.Alpine = Alpine;
window.Chart = Chart;
window.kamartPosTerminal = createPosTerminal;
window.KamartPrinter = createKamartPrinter();
window.KamartBarcodeScanner = {
    createCameraScanner,
    createHardwareScannerListener,
    decodeRgbaFrame,
    getScannerSoundPreference,
    playScanBeep,
    setScannerSoundPreference,
};

window.kamartShell = function kamartShell(config = {}) {
    let savedCollapsed = false;
    try {
        savedCollapsed = window.localStorage.getItem('kamart.sidebarCollapsed') === 'true';
    } catch {
        savedCollapsed = false;
    }

    return {
        sidebarCollapsed: savedCollapsed,
        mobileMenuOpen: false,
        userMenuOpen: false,
        isFullscreen: false,
        fullscreenSupported: false,
        focusMode: Boolean(config.focus),
        isTouchDevice: false,
        isPortrait: false,
        orientationLockSupported: false,
        landscapeHintDismissed: false,

        init() {
            document.documentElement.classList.toggle('sidebar-collapsed', this.sidebarCollapsed);
            window.requestAnimationFrame(() => {
                window.requestAnimationFrame(() => {
                    document.documentElement.classList.add('sidebar-ready');
                });
            });

            const docEl = document.documentElement;
            this.fullscreenSupported = Boolean(
                document.fullscreenEnabled ||
                    document.webkitFullscreenEnabled ||
                    docEl?.requestFullscreen ||
                    docEl?.webkitRequestFullscreen,
            );

            const syncFullscreen = () => {
                this.isFullscreen = Boolean(document.fullscreenElement || document.webkitFullscreenElement);
            };

            syncFullscreen();
            document.addEventListener('fullscreenchange', syncFullscreen);
            document.addEventListener('webkitfullscreenchange', syncFullscreen);

            this.orientationLockSupported = typeof window.screen?.orientation?.lock === 'function';
            this.isTouchDevice = Boolean(
                window.matchMedia?.('(pointer: coarse)')?.matches ||
                    (navigator.maxTouchPoints > 0 &&
                        Math.min(window.screen?.width || 9999, window.screen?.height || 9999) <= 1024) ||
                    /Android|iPhone|iPad|iPod|Mobile|Tablet/i.test(navigator.userAgent || ''),
            );

            const portraitQuery = window.matchMedia?.('(orientation: portrait)');
            const syncPortrait = () => {
                this.isPortrait = portraitQuery ? portraitQuery.matches : window.innerHeight > window.innerWidth;
            };
            syncPortrait();
            if (portraitQuery?.addEventListener) {
                portraitQuery.addEventListener('change', syncPortrait);
            }
            window.addEventListener('orientationchange', syncPortrait);
            window.addEventListener('resize', syncPortrait);

            if (this.focusMode && this.isTouchDevice) {
                this.lockLandscape();
                window.addEventListener('pagehide', () => this.restoreOrientation());
            } else if (!this.focusMode) {
                this.restoreOrientation();
            }
        },

        async lockLandscape() {
            if (!this.orientationLockSupported) {
                return false;
            }

            try {
                await window.screen.orientation.lock('landscape');
                try {
                    window.sessionStorage.setItem('kamart.posLandscapeLocked', 'true');
                } catch { }

                return true;
            } catch {
                return false;
            }
        },

        restoreOrientation() {
            let wasLocked = false;
            try {
                wasLocked = window.sessionStorage.getItem('kamart.posLandscapeLocked') === 'true';
                window.sessionStorage.removeItem('kamart.posLandscapeLocked');
            } catch { }

            try {
                if ((wasLocked || this.focusMode || this.isTouchDevice) && typeof window.screen?.orientation?.unlock === 'function') {
                    window.screen.orientation.unlock();
                }
            } catch { }
        },

        async enterPosLandscapeMode() {
            if (this.fullscreenSupported && !(document.fullscreenElement || document.webkitFullscreenElement)) {
                try {
                    const docEl = document.documentElement;
                    await (docEl.requestFullscreen || docEl.webkitRequestFullscreen)?.call(docEl);
                } catch { }
            }

            const locked = await this.lockLandscape();
            this.landscapeHintDismissed = locked;

            return locked;
        },

        async toggleFullscreen() {
            try {
                if (document.fullscreenElement || document.webkitFullscreenElement) {
                    await (document.exitFullscreen || document.webkitExitFullscreen)?.call(document);
                } else {
                    const docEl = document.documentElement;
                    await (docEl.requestFullscreen || docEl.webkitRequestFullscreen)?.call(docEl);
                    if (this.focusMode && this.isTouchDevice) {
                        await this.lockLandscape();
                    }
                }
            } catch { }
        },

        exitFullscreenIfActive() {
            try {
                if (document.fullscreenElement || document.webkitFullscreenElement) {
                    (document.exitFullscreen || document.webkitExitFullscreen)?.call(document);
                }
            } catch { }
        },

        exitPosMode() {
            this.restoreOrientation();
            this.exitFullscreenIfActive();
        },

        toggleSidebar() {
            this.sidebarCollapsed = !this.sidebarCollapsed;
            document.documentElement.classList.toggle('sidebar-collapsed', this.sidebarCollapsed);
            try {
                window.localStorage.setItem('kamart.sidebarCollapsed', String(this.sidebarCollapsed));
            } catch { }
        },

        openMobileMenu() {
            this.mobileMenuOpen = true;
            this.$nextTick(() => {
                if (this.$refs.mobileCloseButton) {
                    this.$refs.mobileCloseButton.focus();
                }
            });
        },

        closeMobileMenu() {
            const wasOpen = this.mobileMenuOpen;
            this.mobileMenuOpen = false;
            if (wasOpen && this.$refs.mobileOpenButton) {
                this.$nextTick(() => this.$refs.mobileOpenButton.focus());
            }
        },
    };
};

initPwa();
Alpine.start();

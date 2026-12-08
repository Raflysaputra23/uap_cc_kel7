let deferredInstallPrompt = null;

function isStandaloneMode() {
    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        window.navigator.standalone === true
    );
}

function updateInstallButtonsVisibility() {
    const canInstall = Boolean(deferredInstallPrompt) && !isStandaloneMode();
    document.querySelectorAll('[data-pwa-install]').forEach((button) => {
        button.hidden = !canInstall;
        button.setAttribute('aria-hidden', canInstall ? 'false' : 'true');
    });
}

async function handleInstallClick() {
    if (!deferredInstallPrompt) {
        return;
    }

    deferredInstallPrompt.prompt();
    try {
        await deferredInstallPrompt.userChoice;
    } finally {
        deferredInstallPrompt = null;
        updateInstallButtonsVisibility();
    }
}

export function initPwa() {
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js').catch(() => { });
        });
    }

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredInstallPrompt = event;
        updateInstallButtonsVisibility();
    });

    window.addEventListener('appinstalled', () => {
        deferredInstallPrompt = null;
        updateInstallButtonsVisibility();
    });

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-pwa-install]');
        if (button) {
            event.preventDefault();
            handleInstallClick();
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', updateInstallButtonsVisibility);
    } else {
        updateInstallButtonsVisibility();
    }
}

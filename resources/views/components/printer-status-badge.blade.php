@php
    $isAdmin = auth()->user()?->isAdmin() ?? false;
@endphp

<div
    class="relative"
    x-data="{
        open: false,
        status: 'disconnected',
        mode: 'system',
        deviceName: '',
        label: 'Belum Terhubung',
        actionMessage: '',
        actionError: '',
        busy: false,
        applyState(state) {
            if (!state) {
                return;
            }
            this.status = state.status || 'disconnected';
            this.mode = state.mode || 'system';
            this.deviceName = state.deviceName || '';
            this.label = state.label || 'Belum Terhubung';
        },
        syncFromBridge() {
            const bridge = window.KamartPrinter;
            if (!bridge || typeof bridge.getStatus !== 'function') {
                return;
            }
            this.applyState(bridge.getStatus());
        },
        async runAction(fn) {
            const bridge = window.KamartPrinter;
            if (!bridge || this.busy) {
                return;
            }
            this.busy = true;
            this.actionMessage = '';
            this.actionError = '';
            try {
                await fn(bridge);
                this.syncFromBridge();
            } catch (error) {
                this.actionError = error?.message || 'Gagal memproses koneksi printer.';
                this.syncFromBridge();
            } finally {
                this.busy = false;
            }
        },
        init() {
            this.syncFromBridge();
            window.addEventListener('kamart:printer-status', (event) => {
                this.applyState(event.detail);
            });
        }
    }"
    @keydown.escape.window="open = false"
>
    <button
        type="button"
        @click="open = !open; syncFromBridge()"
        :aria-expanded="open.toString()"
        aria-haspopup="true"
        aria-label="Status koneksi printer thermal"
        class="inline-flex items-center gap-2 min-h-11 px-3 py-2 rounded-lg border text-xs font-medium transition-colors"
        :class="{
            'bg-[#DCFCE7] border-emerald-300 text-[#166534] hover:bg-emerald-100': status === 'connected',
            'bg-[#FEF3C7] border-amber-300 text-[#92400E] hover:bg-amber-100': status === 'connecting',
            'bg-[#F1F5F9] border-slate-300 text-[#334155] hover:bg-slate-200': status !== 'connected' && status !== 'connecting'
        }"
    >
        <span
            class="w-2 h-2 rounded-full shrink-0"
            :class="{
                'bg-[#16A34A]': status === 'connected',
                'bg-[#D97706]': status === 'connecting',
                'bg-slate-500': status !== 'connected' && status !== 'connecting'
            }"
            aria-hidden="true"
        ></span>
        <x-lucide-printer class="w-4 h-4 shrink-0" aria-hidden="true" />
        <span class="hidden md:inline truncate max-w-57.5" x-text="label">Belum Terhubung</span>
    </button>

    <div
        x-show="open"
        x-cloak
        @click.outside="open = false"
        role="region"
        aria-label="Detail status printer"
        class="fixed inset-x-4 top-[4.5rem] sm:absolute sm:inset-x-auto sm:top-auto sm:right-0 sm:mt-2 sm:w-80 rounded-xl bg-white border border-slate-200 shadow-lg p-4 z-40 space-y-3"
    >
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">Status Printer Thermal</p>
            <p class="mt-1 text-sm font-semibold text-slate-900" x-text="label">Belum Terhubung</p>
            <p class="mt-1 text-xs text-slate-600">
                Pilih koneksi USB, Serial, Bluetooth BLE, RawBT Android, atau Mode Cetak Sistem OS.
            </p>
        </div>

        <template x-if="actionError !== ''">
            <div role="alert" class="rounded-lg border border-red-300 bg-[#FEE2E2] px-3 py-2 text-xs font-medium text-[#991B1B]" x-text="actionError"></div>
        </template>

        <div class="grid grid-cols-2 gap-2">
            <button
                type="button"
                :disabled="busy"
                @click="runAction((b) => b.connectWebUsb())"
                class="inline-flex items-center justify-center min-h-11 px-2.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
            >
                WebUSB
            </button>
            <button
                type="button"
                :disabled="busy"
                @click="runAction((b) => b.connectWebSerial())"
                class="inline-flex items-center justify-center min-h-11 px-2.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
            >
                Web Serial
            </button>
            <button
                type="button"
                :disabled="busy"
                @click="runAction((b) => b.connectWebBluetooth())"
                class="inline-flex items-center justify-center min-h-11 px-2.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
            >
                Bluetooth BLE
            </button>
            <button
                type="button"
                :disabled="busy"
                @click="runAction((b) => b.setMode('rawbt'))"
                class="inline-flex items-center justify-center min-h-11 px-2.5 py-2 rounded-lg border text-xs font-semibold"
                :class="mode === 'rawbt' && status === 'connected' ? 'border-[#0072CE] bg-[#EFF6FF] text-[#005BA6]' : 'border-slate-300 bg-white hover:bg-slate-100 text-slate-900'"
            >
                RawBT Android
            </button>
            <button
                type="button"
                :disabled="busy"
                @click="runAction((b) => b.setMode('system'))"
                class="col-span-2 inline-flex items-center justify-center min-h-11 px-2.5 py-2 rounded-lg border text-xs font-semibold"
                :class="mode === 'system' && status === 'connected' ? 'border-[#0072CE] bg-[#EFF6FF] text-[#005BA6]' : 'border-slate-300 bg-white hover:bg-slate-100 text-slate-900'"
            >
                Aktifkan Mode Cetak Sistem (OS)
            </button>
        </div>

        <div x-show="status === 'connected'" x-cloak>
            <button
                type="button"
                :disabled="busy"
                @click="runAction((b) => b.disconnect())"
                class="inline-flex items-center justify-center w-full min-h-11 px-3 py-2 rounded-lg border border-red-300 bg-[#FEE2E2] hover:bg-red-200 text-[#991B1B] text-xs font-semibold"
            >
                Putuskan Koneksi Printer
            </button>
        </div>

        @if ($isAdmin && Route::has('settings.index'))
            <div class="pt-2 border-t border-slate-200">
                <a
                    href="{{ route('settings.index') }}"
                    class="inline-flex items-center justify-center w-full min-h-11 px-3 py-2 rounded-lg bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-xs font-semibold transition-colors"
                >
                    Atur Printer di Pengaturan Toko
                </a>
            </div>
        @endif
    </div>
</div>

@php
    $isMobileDrawer = $isMobileDrawer ?? false;
@endphp

<div class="bg-white border border-slate-200 rounded-2xl overflow-hidden flex flex-col">
    <div class="p-3 border-b border-slate-200 flex items-center gap-2 bg-slate-50" role="tablist" aria-label="Panel keranjang dan antrean">
        <button
            type="button"
            role="tab"
            :aria-selected="(rightTab === 'cart').toString()"
            @click="rightTab = 'cart'"
            class="flex-1 inline-flex items-center justify-center gap-2 min-h-11 px-3 py-2 rounded-xl text-sm font-semibold transition-colors"
            :class="rightTab === 'cart' ? 'bg-[#0072CE] text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-100'"
        >
            <span>Keranjang</span>
            <span
                class="px-2 py-0.5 rounded-full text-xs font-bold"
                :class="rightTab === 'cart' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-800'"
                x-text="cartCount()"
            >0</span>
        </button>

        <button
            type="button"
            role="tab"
            :aria-selected="(rightTab === 'pending').toString()"
            @click="rightTab = 'pending'"
            class="flex-1 inline-flex items-center justify-center gap-2 min-h-11 px-3 py-2 rounded-xl text-sm font-semibold transition-colors"
            :class="rightTab === 'pending' ? 'bg-[#0072CE] text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-100'"
        >
            <span>Antrean</span>
            <span
                class="px-2 py-0.5 rounded-full text-xs font-bold"
                :class="rightTab === 'pending' ? 'bg-white/20 text-white' : 'bg-[#FEF3C7] text-[#92400E]'"
                x-text="pendingSales.length"
            >0</span>
        </button>
    </div>

    <div x-show="checkoutError !== ''" x-cloak class="px-4 pt-4">
        <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] px-3.5 py-2.5 text-xs font-medium text-[#991B1B]">
            <span x-text="checkoutError"></span>
        </div>
    </div>

    <div x-show="rightTab === 'cart'" class="p-4 space-y-4">
        <template x-if="cart.length === 0">
            <div class="py-10 px-4 text-center border border-dashed border-slate-300 rounded-xl bg-slate-50">
                <p class="text-sm font-semibold text-slate-900">Keranjang masih kosong</p>
                <p class="mt-1 text-xs text-slate-600">Pilih produk di katalog untuk mulai mencatat pesanan.</p>
            </div>
        </template>

        <template x-if="cart.length > 0">
            <div class="space-y-3">
                <div class="{{ $isMobileDrawer ? 'max-h-[40dvh]' : 'max-h-90' }} overflow-y-auto divide-y divide-slate-200 pr-1">
                    <template x-for="item in cart" :key="item.product_id">
                        <div class="py-3 first:pt-0 last:pb-0 flex items-center justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-slate-900 truncate" x-text="item.name"></p>
                                <p class="text-xs text-slate-600">
                                    <span x-text="formatRupiah(item.selling_price)"></span>
                                    <span>/</span>
                                    <span x-text="item.unit"></span>
                                </p>
                                <p class="mt-1 text-xs font-semibold text-[#005BA6]" x-text="formatRupiah(item.selling_price * item.quantity)"></p>
                            </div>

                            <div class="flex items-center gap-1.5 shrink-0">
                                <button
                                    type="button"
                                    @click="decrementQty(item)"
                                    :aria-label="'Kurangi jumlah ' + item.name"
                                    class="inline-flex items-center justify-center min-w-9 min-h-9 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-sm font-bold"
                                >
                                    <x-lucide-minus class="w-4 h-4" aria-hidden="true" />
                                </button>
                                <span class="w-8 text-center text-sm font-bold text-slate-900" x-text="item.quantity"></span>
                                <button
                                    type="button"
                                    @click="incrementQty(item)"
                                    :aria-label="'Tambah jumlah ' + item.name"
                                    class="inline-flex items-center justify-center min-w-9 min-h-9 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-sm font-bold"
                                >
                                    <x-lucide-plus class="w-4 h-4" aria-hidden="true" />
                                </button>
                                <button
                                    type="button"
                                    @click="removeItem(item.product_id)"
                                    :aria-label="'Hapus ' + item.name + ' dari keranjang'"
                                    class="inline-flex items-center justify-center min-w-9 min-h-9 rounded-lg border border-red-200 bg-[#FEE2E2] hover:bg-red-200 text-[#991B1B] text-xs font-semibold px-2"
                                >
                                    <x-lucide-trash class="w-4 h-4" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="pt-3 border-t border-slate-200 space-y-2">
                    <p class="text-xs font-semibold text-slate-700">Metode Pembayaran Awal</p>
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            @click="preferredMethod = 'cash'"
                            class="min-h-11 px-3 py-2 rounded-xl border text-sm font-semibold transition-colors"
                            :class="preferredMethod === 'cash' ? 'border-[#0072CE] bg-[#EFF6FF] text-[#005BA6]' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'"
                        >
                            Tunai
                        </button>
                        <button
                            type="button"
                            @click="preferredMethod = 'qris'"
                            class="min-h-11 px-3 py-2 rounded-xl border text-sm font-semibold transition-colors"
                            :class="preferredMethod === 'qris' ? 'border-[#0072CE] bg-[#EFF6FF] text-[#005BA6]' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'"
                        >
                            QRIS
                        </button>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-200 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-medium text-slate-600">Total Tagihan (<span x-text="cartCount()"></span> item)</span>
                        <span class="text-xl font-bold text-slate-900" x-text="formatRupiah(cartTotal())"></span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            @click="submitCheckout($el)"
                            :disabled="checkoutLoading || cart.length === 0 || !hasOpenShift"
                            class="flex-1 inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] disabled:opacity-50 text-white text-sm font-semibold transition-colors"
                        >
                            <span x-show="!checkoutLoading">Bayar</span>
                            <span x-show="checkoutLoading" x-cloak>Memproses...</span>
                        </button>

                        <button
                            type="button"
                            @click="clearCart()"
                            :disabled="checkoutLoading"
                            class="inline-flex items-center justify-center min-h-11 px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-sm font-semibold transition-colors"
                        >
                            Kosongkan
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>

    <div x-show="rightTab === 'pending'" x-cloak class="p-4 space-y-3">
        <div class="flex items-start justify-between gap-2">
            <p class="text-xs font-semibold text-slate-600 max-w-40">Daftar pesanan menunggu pelunasan</p>
            <button
                type="button"
                @click="refreshPending()"
                :disabled="pendingLoading"
                class="inline-flex items-center justify-center min-h-9 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold"
            >
                <span x-show="!pendingLoading">
                    <x-lucide-refresh-cw class="w-4 h-4 shrink-0" aria-hidden="true" />
                </span>
                <span x-show="pendingLoading" x-cloak>
                    <x-lucide-refresh-cw class="w-4 h-4 shrink-0 animate-spin" aria-hidden="true" />
                </span>
            </button>
        </div>

        <div
            x-show="pendingLoading"
            x-cloak
            role="status"
            class="rounded-xl border border-blue-200 bg-[#EFF6FF] px-3.5 py-2.5 text-xs font-semibold text-[#005BA6]"
        >
            Memuat antrean transaksi pending...
        </div>

        <template x-if="pendingError !== ''">
            <div role="alert" class="rounded-xl border border-red-300 bg-[#FEE2E2] px-3.5 py-2.5 text-xs font-medium text-[#991B1B]">
                <span x-text="pendingError"></span>
            </div>
        </template>

        <template x-if="!pendingLoading && pendingError === '' && pendingSales.length === 0">
            <div class="py-10 px-4 text-center border border-dashed border-slate-300 rounded-xl bg-slate-50">
                <p class="text-sm font-semibold text-slate-900">Tidak ada antrean pending</p>
                <p class="mt-1 text-xs text-slate-600">Transaksi yang ditunda pembayarannya akan tampil di sini.</p>
            </div>
        </template>

        <template x-if="pendingSales.length > 0">
            <div class="{{ $isMobileDrawer ? 'max-h-[45dvh]' : 'max-h-110' }} overflow-y-auto space-y-2.5 pr-1">
                <template x-for="sale in pendingSales" :key="sale.id">
                    <div class="rounded-xl border border-amber-300 bg-amber-50/40 p-3 space-y-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-slate-900 truncate" x-text="sale.invoice_number"></p>
                                <p class="text-xs text-slate-600">
                                    <span x-text="sale.transaction_date_label || ''"></span>
                                    <template x-if="sale.user && sale.user.name">
                                        <span> | <span x-text="sale.user.name"></span></span>
                                    </template>
                                </p>
                            </div>
                            <span class="px-2 py-0.5 rounded-md border border-amber-300 bg-[#FEF3C7] text-[#92400E] text-xs font-semibold shrink-0">
                                Pending
                            </span>
                        </div>

                        <div class="text-xs text-slate-700 space-y-0.5">
                            <template x-for="line in (sale.items || [])" :key="line.id">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="truncate" x-text="line.quantity + 'x ' + line.product_name"></span>
                                    <span class="font-medium shrink-0" x-text="formatRupiah(line.subtotal)"></span>
                                </div>
                            </template>
                        </div>

                        <div class="pt-2 border-t border-amber-200 flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-slate-700">
                                Total (<span x-text="sale.payment && sale.payment.method === 'qris' ? 'QRIS' : 'Tunai'"></span>)
                            </span>
                            <span class="text-sm font-bold text-slate-900" x-text="formatRupiah(sale.total_amount)"></span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                @click="openPaymentModal(sale, $el)"
                                class="flex-1 inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-xs font-semibold"
                            >
                                Bayar Sekarang
                            </button>
                            <button
                                type="button"
                                @click="openCancelModal(sale, $el)"
                                class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-red-300 bg-[#FEE2E2] hover:bg-red-200 text-[#991B1B] text-xs font-semibold"
                            >
                                Batalkan
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </template>
    </div>
</div>

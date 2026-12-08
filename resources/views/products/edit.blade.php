<x-layouts.app title="Edit Produk">
    <div
        class="space-y-6"
        x-data="{
            deleteModalOpen: false,
            deleteSubmitting: false,
            lastTriggerEl: null,
            openDeleteModal(triggerEl) {
                this.lastTriggerEl = triggerEl || document.activeElement;
                this.deleteModalOpen = true;
                this.$nextTick(() => {
                    if (this.$refs.cancelDeleteBtn) {
                        this.$refs.cancelDeleteBtn.focus();
                    }
                });
            },
            closeDeleteModal() {
                const wasOpen = this.deleteModalOpen;
                this.deleteModalOpen = false;
                if (wasOpen && this.lastTriggerEl) {
                    this.$nextTick(() => this.lastTriggerEl.focus());
                }
            }
        }"
        @keydown.escape.window="closeDeleteModal()"
    >
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col sm:flex-row sm:items-center items-start gap-3">
                <a
                    href="{{ route('products.index') }}"
                    class="inline-flex items-center justify-center gap-2 min-h-11 px-3 py-2.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-sm font-semibold shrink-0"
                >
                    <x-lucide-chevron-left class="w-4 h-4 shrink-0 hidden sm:inline-block" />
                    <span class="sm:hidden">Kembali ke Daftar Produk</span>
                </a>
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900 truncate">
                        Edit Produk: {{ $product->name }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Kode SKU {{ $product->code }}. Perbarui informasi produk, ganti foto, atau hapus gambar produk.
                    </p>
                </div>
            </div>
        </section>

        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            @include('products._form', [
                'product' => $product,
                'categories' => $categories,
                'action' => route('products.update', $product),
                'method' => 'PUT',
                'submitLabel' => 'Simpan Perubahan',
            ])
        </section>

        @if (! $hasHistory || $product->is_active)
            <section class="bg-white border border-red-200 rounded-2xl p-5 sm:p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">
                            {{ $hasHistory ? 'Nonaktifkan Produk' : 'Hapus Produk' }}
                        </h2>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ $hasHistory
                                ? 'Produk ini tercatat pada riwayat transaksi atau pergerakan stok sehingga tidak dapat dihapus permanen. Menonaktifkannya akan menyembunyikan produk dari kasir POS.'
                                : 'Produk ini belum memiliki riwayat transaksi atau stok sehingga dapat dihapus permanen dari katalog.' }}
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="openDeleteModal($el)"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-lg bg-[#FEE2E2] hover:bg-red-200 text-[#991B1B] text-sm font-semibold shrink-0 transition-colors"
                    >
                        {{ $hasHistory ? 'Nonaktifkan Produk' : 'Hapus Permanen' }}
                    </button>
                </div>
            </section>

            {{-- Modal hapus atau nonaktifkan produk --}}
            <div
                x-show="deleteModalOpen"
                x-cloak
                role="dialog"
                aria-modal="true"
                aria-labelledby="edit-delete-modal-title"
                class="fixed inset-0 z-50 flex items-center justify-center p-4"
            >
                <div class="fixed inset-0 bg-slate-900/50" @click="closeDeleteModal()" aria-hidden="true"></div>

                <div class="relative z-10 w-full max-w-md bg-white border border-slate-200 rounded-2xl shadow-xl p-6">
                    <h2 id="edit-delete-modal-title" class="text-lg font-bold text-slate-900">
                        {{ $hasHistory ? 'Konfirmasi Nonaktifkan Produk' : 'Konfirmasi Hapus Produk' }}
                    </h2>
                    <p class="mt-2 text-sm text-slate-600">
                        {{ $hasHistory
                            ? "Produk \"{$product->name}\" akan diubah menjadi Nonaktif dan tidak lagi muncul di layar kasir POS."
                            : "Anda yakin ingin menghapus permanen produk \"{$product->name}\"? Tindakan ini tidak dapat dibatalkan." }}
                    </p>

                    <form
                        method="POST"
                        action="{{ route('products.destroy', $product) }}"
                        class="mt-5 flex flex-wrap items-center justify-end gap-2"
                        @submit="deleteSubmitting = true"
                    >
                        @csrf
                        @method('DELETE')

                        <button
                            type="button"
                            x-ref="cancelDeleteBtn"
                            @click="closeDeleteModal()"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-sm font-semibold"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="deleteSubmitting"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg bg-[#DC2626] hover:bg-[#B91C1C] disabled:opacity-60 text-white text-sm font-semibold"
                        >
                            <span x-text="deleteSubmitting ? 'Memproses...' : @js($hasHistory ? 'Ya, Nonaktifkan' : 'Ya, Hapus Permanen')">
                                {{ $hasHistory ? 'Ya, Nonaktifkan' : 'Ya, Hapus Permanen' }}
                            </span>
                        </button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</x-layouts.app>

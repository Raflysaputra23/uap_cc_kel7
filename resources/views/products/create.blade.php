<x-layouts.app title="Tambah Produk">
    <div class="space-y-6">
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col sm:flex-row sm:items-center items-start gap-3">
                <a
                    href="{{ route('products.index') }}"
                    class="inline-flex items-center justify-center gap-2 min-h-11 px-3 py-2.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-sm font-semibold shrink-0"
                >
                    <x-lucide-chevron-left class="w-4 h-4 shrink-0 hidden sm:inline-block" />
                    <span class="sm:hidden">Kembali ke Daftar Produk</span>
                </a>
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                        Tambah Produk
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Lengkapi detail barang, harga jual, stok awal, dan foto opsional untuk katalog SK4MART.
                    </p>
                </div>
            </div>
        </section>

        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            @include('products._form', [
                'categories' => $categories,
                'action' => route('products.store'),
                'method' => 'POST',
                'submitLabel' => 'Simpan Produk',
            ])
        </section>
    </div>
</x-layouts.app>

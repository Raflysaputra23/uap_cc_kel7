@php
    $formatRupiah = static function (float|int|string|null $value): string {
        $amount = (float) ($value ?? 0);
        $decimals = abs($amount - round($amount)) > 0.001 ? 2 : 0;

        return 'Rp '.number_format($amount, $decimals, ',', '.');
    };

    $hasActiveFilter = $filters['search'] !== ''
        || $filters['category_id'] !== ''
        || $filters['stock_status'] !== ''
        || ($isAdmin && $filters['status'] !== 'all');
@endphp

<x-layouts.app title="Daftar Produk">
    <div
        class="space-y-6"
        @if ($isAdmin)
            x-data="{
                deleteModalOpen: false,
                deleteTarget: {
                    name: '',
                    code: '',
                    hasHistory: false,
                    action: '',
                },
                lastTriggerEl: null,
                deleteSubmitting: false,

                openDeleteModal(target, triggerEl) {
                    this.lastTriggerEl = triggerEl || document.activeElement;
                    this.deleteTarget = target;
                    this.deleteModalOpen = true;
                    this.$nextTick(() => {
                        if (this.$refs.deleteCancelButton) {
                            this.$refs.deleteCancelButton.focus();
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
        @endif
    >
        {{-- Header halaman --}}
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                        Daftar Produk
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ $isAdmin
                            ? 'Kelola katalog barang, harga jual, batas stok minimum, dan foto produk SK4MART.'
                            : 'Lihat daftar produk aktif, harga jual, serta ketersediaan stok sebelum melayani transaksi POS.' }}
                    </p>
                </div>

                @if ($isAdmin)
                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                        <a
                            href="{{ route('categories.index') }}"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-sm font-semibold transition-colors"
                        >
                            Kelola Kategori
                        </a>
                        <a
                            href="{{ route('products.create') }}"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold transition-colors"
                        >
                            <span>Tambah Produk</span>
                        </a>
                    </div>
                @endif
            </div>

            {{-- Ringkasan katalog --}}
            <div class="mt-5 pt-4 border-t border-slate-200 flex flex-wrap items-center gap-3">
                <span class="inline-flex items-center gap-2 min-h-11 px-3 py-2 rounded-lg bg-[#EFF6FF] text-[#005BA6] text-xs font-semibold">
                    <span class="w-2 h-2 rounded-full bg-[#0072CE]" aria-hidden="true"></span>
                    <span>Produk Aktif: {{ $stats['active'] }}</span>
                </span>

                <a
                    href="{{ route('products.index', array_filter([
                        'stock_status' => $filters['stock_status'] === 'low' ? null : 'low',
                        'category_id' => $filters['category_id'] !== '' ? $filters['category_id'] : null,
                        'search' => $filters['search'] !== '' ? $filters['search'] : null,
                    ], fn ($value): bool => $value !== null)) }}"
                    class="inline-flex items-center gap-2 min-h-11 px-3 py-2 rounded-lg border text-xs font-semibold transition-colors {{ $stats['low_stock'] > 0 ? 'bg-[#FEF3C7] border-amber-300 text-[#92400E] hover:bg-amber-100' : 'bg-[#DCFCE7] border-emerald-200 text-[#166534] hover:bg-emerald-100' }}"
                >
                    <span class="w-2 h-2 rounded-full {{ $stats['low_stock'] > 0 ? 'bg-[#D97706]' : 'bg-[#16A34A]' }}" aria-hidden="true"></span>
                    <span>Stok Menipis: {{ $stats['low_stock'] }}</span>
                </a>

                @if ($isAdmin && $stats['inactive'] > 0)
                    <a
                        href="{{ route('products.index', ['status' => $filters['status'] === 'inactive' ? 'all' : 'inactive']) }}"
                        class="inline-flex items-center gap-2 min-h-11 px-3 py-2 rounded-lg bg-slate-100 border border-slate-200 text-slate-700 hover:bg-slate-200 text-xs font-semibold transition-colors"
                    >
                        <span>Nonaktif: {{ $stats['inactive'] }}</span>
                    </a>
                @endif
            </div>
        </section>

        {{-- Pencarian dan filter --}}
        <section aria-label="Filter produk" class="bg-white border border-slate-200 rounded-2xl p-4 sm:p-5">
            <form method="GET" action="{{ route('products.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="min-w-0 sm:col-span-2 {{ $isAdmin ? 'lg:col-span-4' : 'lg:col-span-5' }}">
                    <label for="product-search" class="block text-xs font-semibold text-slate-700 mb-1.5">
                        Cari Nama, SKU, atau Barcode
                    </label>
                    <input
                        id="product-search"
                        name="search"
                        type="search"
                        value="{{ $filters['search'] }}"
                        placeholder="Ketik nama, kode SKU, atau barcode..."
                        class="w-full min-h-11 px-3.5 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 placeholder:text-slate-500 bg-white"
                    >
                </div>

                <div class="min-w-0 {{ $isAdmin ? 'lg:col-span-3' : 'lg:col-span-4' }}">
                    <label for="filter-category" class="block text-xs font-semibold text-slate-700 mb-1.5">
                        Kategori
                    </label>
                    <select
                        id="filter-category"
                        name="category_id"
                        class="w-full min-h-11 px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                    >
                        <option value="">Semua Kategori</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" {{ $filters['category_id'] === (string) $category->id ? 'selected' : '' }}>
                                {{ $category->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="min-w-0 lg:col-span-3">
                    <label for="filter-stock" class="block text-xs font-semibold text-slate-700 mb-1.5">
                        Kondisi Stok
                    </label>
                    <select
                        id="filter-stock"
                        name="stock_status"
                        class="w-full min-h-11 px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                    >
                        <option value="">Semua Stok</option>
                        <option value="low" {{ $filters['stock_status'] === 'low' ? 'selected' : '' }}>Stok Menipis</option>
                        <option value="out" {{ $filters['stock_status'] === 'out' ? 'selected' : '' }}>Stok Habis</option>
                    </select>
                </div>

                @if ($isAdmin)
                    <div class="min-w-0 sm:col-span-2 lg:col-span-2">
                        <label for="filter-status" class="block text-xs font-semibold text-slate-700 mb-1.5">
                            Status Produk
                        </label>
                        <select
                            id="filter-status"
                            name="status"
                            class="w-full min-h-11 px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 bg-white"
                        >
                            <option value="all" {{ $filters['status'] === 'all' ? 'selected' : '' }}>Semua Status</option>
                            <option value="active" {{ $filters['status'] === 'active' ? 'selected' : '' }}>Aktif Saja</option>
                            <option value="inactive" {{ $filters['status'] === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                        </select>
                    </div>
                @endif

                <div class="sm:col-span-2 lg:col-span-12 flex flex-wrap items-center sm:justify-end gap-2">
                    <button
                        type="submit"
                        class="flex-1 sm:flex-none min-w-27.5 inline-flex items-center justify-center min-h-11 px-5 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold transition-colors"
                    >
                        Filter
                    </button>
                    @if ($hasActiveFilter)
                        <a
                            href="{{ route('products.index') }}"
                            class="flex-1 sm:flex-none min-w-24 inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-semibold"
                        >
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Daftar produk --}}
        <section class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
            @if ($products->isEmpty())
                <div class="p-10 text-center max-w-md mx-auto">
                    <p class="text-base font-semibold text-slate-900">
                        {{ $hasActiveFilter ? 'Tidak ada produk yang cocok dengan filter' : 'Belum ada produk di katalog' }}
                    </p>
                    <p class="mt-1.5 text-sm text-slate-600">
                        {{ $hasActiveFilter
                            ? 'Ubah kata kunci atau reset pilihan kategori dan status stok untuk melihat produk lainnya.'
                            : ($isAdmin
                                ? 'Tambahkan produk pertama agar kasir dapat mulai melakukan transaksi penjualan di layar POS.'
                                : 'Hubungi Admin untuk menambahkan atau mengaktifkan produk di katalog.') }}
                    </p>
                    <div class="mt-5 flex flex-wrap items-center justify-center gap-2.5">
                        @if ($hasActiveFilter)
                            <a
                                href="{{ route('products.index') }}"
                                class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-sm font-semibold"
                            >
                                Reset Filter
                            </a>
                        @elseif ($isAdmin)
                            <a
                                href="{{ route('products.create') }}"
                                class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                            >
                                Tambah Produk Pertama
                            </a>
                        @endif
                    </div>
                </div>
            @else
                {{-- Tabel desktop --}}
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                                <th scope="col" class="px-5 py-3.5">Produk</th>
                                <th scope="col" class="px-4 py-3.5">Kategori</th>
                                <th scope="col" class="px-4 py-3.5">Harga Jual</th>
                                <th scope="col" class="px-4 py-3.5">Stok</th>
                                @if ($isAdmin)
                                    <th scope="col" class="px-4 py-3.5">Status</th>
                                    <th scope="col" class="px-5 py-3.5 text-right">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 text-sm">
                            @foreach ($products as $product)
                                @php
                                    $isOut = $product->stock === 0;
                                    $isLow = $product->isLowStock() && ! $isOut;
                                    $hasHistory = $isAdmin ? $product->hasHistory() : false;
                                @endphp
                                <tr class="hover:bg-slate-50/70 {{ ! $product->is_active ? 'bg-slate-50/60' : '' }}">
                                    <td class="px-5 py-4 align-middle">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <x-product-thumbnail :product="$product" size="md" />
                                            <div class="min-w-0">
                                                <p class="font-semibold text-slate-900 truncate">{{ $product->name }}</p>
                                                <p class="text-xs font-medium text-slate-600 mt-0.5">
                                                    {{ $product->code }}@if ($product->barcode) <span class="text-slate-400">|</span> Barcode: {{ $product->barcode }}@endif
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-4 align-middle whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md bg-slate-100 text-slate-800 text-xs font-medium">
                                            {{ $product->category?->name ?? 'Tanpa Kategori' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-4 align-middle whitespace-nowrap">
                                        <p class="font-semibold text-slate-900">
                                            {{ $formatRupiah($product->selling_price) }}
                                        </p>
                                        @if ($isAdmin)
                                            <p class="text-xs text-slate-600 mt-0.5">
                                                Beli: {{ $formatRupiah($product->purchase_price) }}
                                            </p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 align-middle whitespace-nowrap">
                                        <div class="flex flex-col items-start gap-1">
                                            <span class="font-semibold text-slate-900">
                                                {{ $product->stock }} {{ $product->unit }}
                                            </span>
                                            @if (! $product->is_active)
                                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-slate-200 text-slate-800 border border-slate-300 text-xs font-semibold">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-500" aria-hidden="true"></span>
                                                    Stok Nonaktif
                                                </span>
                                            @elseif ($isOut)
                                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-[#FEE2E2] text-[#991B1B] border border-red-200 text-xs font-semibold">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-[#DC2626]" aria-hidden="true"></span>
                                                    Stok Habis
                                                </span>
                                            @elseif ($isLow)
                                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-[#FEF3C7] text-[#92400E] border border-amber-300 text-xs font-semibold">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-[#D97706]" aria-hidden="true"></span>
                                                    Stok Menipis (Min. {{ $product->min_stock }})
                                                </span>
                                            @else
                                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-[#DCFCE7] text-[#166534] border border-emerald-200 text-xs font-semibold">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-[#16A34A]" aria-hidden="true"></span>
                                                    Stok Aman
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    @if ($isAdmin)
                                        <td class="px-4 py-4 align-middle whitespace-nowrap">
                                            @if ($product->is_active)
                                                <span class="inline-flex items-center px-2.5 py-1 rounded-md bg-[#DCFCE7] text-[#166534] text-xs font-semibold">
                                                    Aktif
                                                </span>
                                            @else
                                                <span class="inline-flex items-center px-2.5 py-1 rounded-md bg-slate-200 text-slate-800 text-xs font-semibold">
                                                    Nonaktif
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-5 py-4 align-middle whitespace-nowrap text-right">
                                            <div class="inline-flex items-center justify-end gap-2">
                                                <a
                                                    href="{{ route('products.edit', $product) }}"
                                                    class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-semibold"
                                                >
                                                    Edit
                                                </a>
                                                @if (! $hasHistory || $product->is_active)
                                                    <button
                                                        type="button"
                                                        @click="openDeleteModal({
                                                            name: @js($product->name),
                                                            code: @js($product->code),
                                                            hasHistory: {{ $hasHistory ? 'true' : 'false' }},
                                                            action: @js(route('products.destroy', $product))
                                                        }, $el)"
                                                        class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg bg-[#FEE2E2] hover:bg-red-200 text-[#991B1B] text-xs font-semibold transition-colors"
                                                    >
                                                        {{ $hasHistory ? 'Nonaktifkan' : 'Hapus' }}
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Kartu mobile --}}
                <div class="md:hidden divide-y divide-slate-200">
                    @foreach ($products as $product)
                        @php
                            $isOut = $product->stock === 0;
                            $isLow = $product->isLowStock() && ! $isOut;
                            $hasHistory = $isAdmin ? $product->hasHistory() : false;
                        @endphp
                        <article class="p-4 space-y-3 {{ ! $product->is_active ? 'bg-slate-50/70' : '' }}">
                            <div class="flex items-start gap-3">
                                <x-product-thumbnail :product="$product" size="md" />
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-start justify-between gap-2">
                                        <h2 class="text-sm font-semibold text-slate-900 leading-snug">
                                            {{ $product->name }}
                                        </h2>
                                        @if ($isAdmin)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold shrink-0 {{ $product->is_active ? 'bg-[#DCFCE7] text-[#166534]' : 'bg-slate-200 text-slate-800' }}">
                                                {{ $product->is_active ? 'Aktif' : 'Nonaktif' }}
                                            </span>
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-600">
                                        {{ $product->code }}@if ($product->barcode) | {{ $product->barcode }}@endif - {{ $product->category?->name ?? 'Tanpa Kategori' }}
                                    </p>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-3 pt-1 text-sm">
                                <div>
                                    <p class="text-xs text-slate-600">Harga Jual</p>
                                    <p class="font-bold text-slate-900">
                                        {{ $formatRupiah($product->selling_price) }}
                                    </p>
                                    @if ($isAdmin)
                                        <p class="text-[11px] text-slate-600">
                                            Beli: {{ $formatRupiah($product->purchase_price) }}
                                        </p>
                                    @endif
                                </div>
                                <div>
                                    <p class="text-xs text-slate-600">Stok Tersedia</p>
                                    <p class="font-bold text-slate-900">
                                        {{ $product->stock }} {{ $product->unit }}
                                    </p>
                                    @if (! $product->is_active)
                                        <span class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-200 text-slate-800 text-[11px] font-semibold">
                                            Stok Nonaktif
                                        </span>
                                    @elseif ($isOut)
                                        <span class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-[#FEE2E2] text-[#991B1B] text-[11px] font-semibold">
                                            Stok Habis
                                        </span>
                                    @elseif ($isLow)
                                        <span class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-[#FEF3C7] text-[#92400E] text-[11px] font-semibold">
                                            Stok Menipis
                                        </span>
                                    @else
                                        <span class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-[#DCFCE7] text-[#166534] text-[11px] font-semibold">
                                            Stok Aman
                                        </span>
                                    @endif
                                </div>
                            </div>

                            @if ($isAdmin)
                                <div class="flex items-center gap-2 pt-1">
                                    <a
                                        href="{{ route('products.edit', $product) }}"
                                        class="flex-1 inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-semibold"
                                    >
                                        Edit
                                    </a>
                                    @if (! $hasHistory || $product->is_active)
                                        <button
                                            type="button"
                                            @click="openDeleteModal({
                                                name: @js($product->name),
                                                code: @js($product->code),
                                                hasHistory: {{ $hasHistory ? 'true' : 'false' }},
                                                action: @js(route('products.destroy', $product))
                                            }, $el)"
                                            class="flex-1 inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg bg-[#FEE2E2] hover:bg-red-200 text-[#991B1B] text-xs font-semibold"
                                        >
                                            {{ $hasHistory ? 'Nonaktifkan' : 'Hapus' }}
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>

                @if ($products->hasPages())
                    <div class="px-5 py-4 border-t border-slate-200">
                        {{ $products->links() }}
                    </div>
                @endif
            @endif
        </section>

        @if ($isAdmin)
            {{-- Modal hapus atau nonaktifkan produk --}}
            <div
                x-show="deleteModalOpen"
                x-cloak
                role="dialog"
                aria-modal="true"
                aria-labelledby="delete-product-modal-title"
                class="fixed inset-0 z-50 flex items-center justify-center p-4"
            >
                <div class="fixed inset-0 bg-slate-900/50" @click="closeDeleteModal()" aria-hidden="true"></div>

                <div class="relative z-10 w-full max-w-md bg-white border border-slate-200 rounded-2xl shadow-xl p-6">
                    <h2
                        id="delete-product-modal-title"
                        class="text-lg font-bold text-slate-900"
                        x-text="deleteTarget.hasHistory ? 'Nonaktifkan Produk' : 'Hapus Produk'"
                    >
                        Hapus Produk
                    </h2>
                    <p class="mt-2 text-sm text-slate-600">
                        Produk <span class="font-semibold text-slate-900" x-text="deleteTarget.name"></span>
                        (<span x-text="deleteTarget.code"></span>):
                        <span x-show="deleteTarget.hasHistory">
                            Produk ini sudah memiliki riwayat transaksi atau pergerakan stok, sehingga akan dinonaktifkan (status Nonaktif) dan disembunyikan dari katalog POS tanpa menghapus riwayat.
                        </span>
                        <span x-show="!deleteTarget.hasHistory">
                            Produk ini belum memiliki riwayat transaksi atau stok sehingga akan dihapus permanen beserta foto produknya.
                        </span>
                    </p>

                    <form
                        method="POST"
                        :action="deleteTarget.action"
                        class="mt-5 flex flex-wrap items-center justify-end gap-2"
                        @submit="deleteSubmitting = true"
                    >
                        @csrf
                        @method('DELETE')

                        <button
                            type="button"
                            x-ref="deleteCancelButton"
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
                            <span x-text="deleteSubmitting ? 'Memproses...' : (deleteTarget.hasHistory ? 'Ya, Nonaktifkan' : 'Ya, Hapus Permanen')">
                                Ya, Proses
                            </span>
                        </button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</x-layouts.app>

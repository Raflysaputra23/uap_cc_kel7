@php
    $rawEditingOldId = old('_editing_category_id');
    $editingOldId = is_scalar($rawEditingOldId) && ctype_digit((string) $rawEditingOldId) && (int) $rawEditingOldId > 0 && (int) $rawEditingOldId <= 2147483647
        ? (int) $rawEditingOldId
        : null;
    $initialEditingCategory = $editingOldId
        ? $categories->firstWhere('id', $editingOldId)
        : null;
    $safeOldName = is_scalar(old('name', '')) ? (string) old('name', '') : '';
    $safeOldDescription = is_scalar(old('description', '')) ? (string) old('description', '') : '';
@endphp

<x-layouts.app title="Kategori Produk">
    <div
        class="space-y-6"
        x-data="{
            editModalOpen: {{ $editingOldId ? 'true' : 'false' }},
            validationErrorCategoryId: {{ ($errors->any() && $editingOldId) ? $editingOldId : 'null' }},
            editCategory: {
                id: {{ $editingOldId ?? 'null' }},
                name: @js($editingOldId ? $safeOldName : ''),
                description: @js($editingOldId ? $safeOldDescription : ''),
                action: @js($editingOldId ? route('categories.update', $editingOldId) : ''),
            },
            deleteModalOpen: false,
            deleteCategory: {
                id: null,
                name: '',
                action: '',
            },
            lastTriggerEl: null,
            createSubmitting: false,
            editSubmitting: false,
            deleteSubmitting: false,

            openEditModal(category, triggerEl) {
                this.lastTriggerEl = triggerEl || document.activeElement;
                this.validationErrorCategoryId = null;
                this.editCategory = {
                    id: category.id,
                    name: category.name,
                    description: category.description || '',
                    action: category.action,
                };
                this.editModalOpen = true;
                this.$nextTick(() => {
                    if (this.$refs.editNameInput) {
                        this.$refs.editNameInput.focus();
                    }
                });
            },

            closeEditModal() {
                const wasOpen = this.editModalOpen;
                this.editModalOpen = false;
                this.validationErrorCategoryId = null;
                if (wasOpen && this.lastTriggerEl) {
                    this.$nextTick(() => this.lastTriggerEl.focus());
                }
            },

            openDeleteModal(category, triggerEl) {
                this.lastTriggerEl = triggerEl || document.activeElement;
                this.deleteCategory = category;
                this.deleteModalOpen = true;
                this.$nextTick(() => {
                    if (this.$refs.deleteCancelBtn) {
                        this.$refs.deleteCancelBtn.focus();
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
        @keydown.escape.window="closeEditModal(); closeDeleteModal()"
    >
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                        Kategori Produk
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Kelompokkan barang di katalog SK4MART agar pencarian di kasir dan laporan stok lebih teratur. Total {{ $totalCategories }} kategori terdaftar.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a
                        href="{{ route('products.index') }}"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-sm font-semibold transition-colors"
                    >
                        Lihat Daftar Produk
                    </a>
                    <a
                        href="{{ route('products.create') }}"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold transition-colors"
                    >
                        Tambah Produk
                    </a>
                </div>
            </div>
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <section class="lg:col-span-4 bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
                <h2 class="text-base font-bold text-slate-900">
                    Tambah Kategori Baru
                </h2>
                <p class="mt-1 text-xs text-slate-600">
                    Nama kategori bersifat unik dan akan tampil di pilihan produk serta filter POS.
                </p>

                @if ($errors->any() && ! $editingOldId)
                    <div role="alert" class="mt-4 rounded-xl border border-red-300 bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#991B1B]">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form
                    method="POST"
                    action="{{ route('categories.store') }}"
                    class="mt-4 space-y-4"
                    @submit="createSubmitting = true"
                >
                    @csrf

                    <div>
                        <label for="create-category-name" class="block text-sm font-semibold text-slate-900 mb-1.5">
                            Nama Kategori
                        </label>
                        <input
                            id="create-category-name"
                            name="name"
                            type="text"
                            maxlength="100"
                            required
                            value="{{ ! $editingOldId ? $safeOldName : '' }}"
                            placeholder="Contoh: Minuman Dingin"
                            @if ($errors->has('name') && ! $editingOldId)
                                aria-invalid="true"
                                aria-describedby="create-category-name-error"
                            @endif
                            class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('name') && ! $editingOldId ? 'border-red-600' : 'border-slate-300' }}"
                        >
                        @if ($errors->has('name') && ! $editingOldId)
                            <p id="create-category-name-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                {{ $errors->first('name') }}
                            </p>
                        @endif
                    </div>

                    <div>
                        <label for="create-category-description" class="block text-sm font-semibold text-slate-900 mb-1.5">
                            Deskripsi <span class="font-normal text-slate-600">(opsional)</span>
                        </label>
                        <textarea
                            id="create-category-description"
                            name="description"
                            rows="3"
                            maxlength="500"
                            placeholder="Catatan singkat jenis barang dalam kategori ini"
                            @if ($errors->has('description') && ! $editingOldId)
                                aria-invalid="true"
                                aria-describedby="create-category-description-error"
                            @endif
                            class="w-full px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('description') && ! $editingOldId ? 'border-red-600' : 'border-slate-300' }}"
                        >{{ ! $editingOldId ? $safeOldDescription : '' }}</textarea>
                        @if ($errors->has('description') && ! $editingOldId)
                            <p id="create-category-description-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                                {{ $errors->first('description') }}
                            </p>
                        @endif
                    </div>

                    <button
                        type="submit"
                        :disabled="createSubmitting"
                        class="w-full inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] disabled:opacity-60 text-white text-sm font-semibold transition-colors"
                    >
                        <span x-text="createSubmitting ? 'Menyimpan...' : 'Simpan Kategori'">Simpan Kategori</span>
                    </button>
                </form>
            </section>

            <section class="lg:col-span-8 bg-white border border-slate-200 rounded-2xl overflow-hidden">
                <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">
                            Daftar Kategori
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Kategori yang masih memiliki produk tidak dapat dihapus sebelum produknya dipindahkan.
                        </p>
                    </div>
                </div>
                <div class="px-5 sm:px-6 py-3 border-b border-slate-200">
                    <form method="GET" action="{{ route('categories.index') }}" class="flex flex-wrap items-center gap-2 w-full">
                        <label for="category-search" class="sr-only">Cari kategori</label>
                        <input
                            id="category-search"
                            name="search"
                            type="search"
                            value="{{ $search }}"
                            placeholder="Cari kategori..."
                            class="min-w-0 flex-1 sm:w-52 min-h-11 px-3 py-2 rounded-lg border border-slate-300 text-sm text-slate-900 placeholder:text-slate-500 bg-white"
                        >
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-sm font-semibold shrink-0"
                        >
                            Cari
                        </button>
                        @if ($search !== '')
                            <a
                                href="{{ route('categories.index') }}"
                                class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg text-xs font-semibold text-[#005BA6] bg-[#EFF6FF] hover:bg-blue-100 shrink-0"
                            >
                                Reset
                            </a>
                        @endif
                    </form>
                </div>

                @if ($categories->isEmpty())
                    <div class="p-8 text-center">
                        <p class="text-base font-semibold text-slate-900">
                            {{ $search !== '' ? 'Kategori tidak ditemukan' : 'Belum ada kategori produk' }}
                        </p>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ $search !== ''
                                ? "Tidak ada kategori yang cocok dengan kata kunci \"{$search}\"."
                                : 'Tambahkan kategori pertama melalui formulir di samping untuk mulai mengelompokkan produk.' }}
                        </p>
                        @if ($search !== '')
                            <div class="mt-4">
                                <a
                                    href="{{ route('categories.index') }}"
                                    class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-sm font-semibold"
                                >
                                    Tampilkan Semua Kategori
                                </a>
                            </div>
                        @endif
                    </div>
                @else
                    {{-- Tabel desktop --}}
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                                    <th scope="col" class="px-6 py-3.5">Kategori</th>
                                    <th scope="col" class="px-6 py-3.5">Jumlah Produk</th>
                                    <th scope="col" class="px-6 py-3.5 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 text-sm">
                                @foreach ($categories as $category)
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="px-6 py-4 align-top">
                                            <p class="font-semibold text-slate-900">{{ $category->name }}</p>
                                            <p class="mt-0.5 text-xs text-slate-600">
                                                {{ $category->description ?: 'Tanpa deskripsi tambahan.' }}
                                            </p>
                                        </td>
                                        <td class="px-6 py-4 align-top whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold {{ $category->products_count > 0 ? 'bg-[#EFF6FF] text-[#005BA6]' : 'bg-slate-100 text-slate-700' }}">
                                                {{ $category->products_count }} produk
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 align-top whitespace-nowrap text-right">
                                            <div class="inline-flex items-center justify-end gap-2">
                                                <button
                                                    type="button"
                                                    @click="openEditModal({
                                                        id: {{ $category->id }},
                                                        name: @js($category->name),
                                                        description: @js($category->description ?? ''),
                                                        action: @js(route('categories.update', $category))
                                                    }, $el)"
                                                    class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-semibold"
                                                >
                                                    Ubah
                                                </button>

                                                @if ($category->products_count > 0)
                                                    <span
                                                        class="inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-slate-600 text-xs font-medium"
                                                        title="Kategori masih digunakan oleh {{ $category->products_count }} produk"
                                                    >
                                                        Dipakai
                                                    </span>
                                                @else
                                                    <button
                                                        type="button"
                                                        @click="openDeleteModal({
                                                            id: {{ $category->id }},
                                                            name: @js($category->name),
                                                            action: @js(route('categories.destroy', $category))
                                                        }, $el)"
                                                        class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg bg-[#FEE2E2] hover:bg-red-200 text-[#991B1B] text-xs font-semibold transition-colors"
                                                    >
                                                        Hapus
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Daftar kartu mobile --}}
                    <div class="md:hidden divide-y divide-slate-200">
                        @foreach ($categories as $category)
                            <div class="p-4 space-y-3">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-slate-900">{{ $category->name }}</p>
                                        <p class="mt-0.5 text-xs text-slate-600">
                                            {{ $category->description ?: 'Tanpa deskripsi tambahan.' }}
                                        </p>
                                    </div>
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold shrink-0 {{ $category->products_count > 0 ? 'bg-[#EFF6FF] text-[#005BA6]' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $category->products_count }} produk
                                    </span>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        @click="openEditModal({
                                            id: {{ $category->id }},
                                            name: @js($category->name),
                                            description: @js($category->description ?? ''),
                                            action: @js(route('categories.update', $category))
                                        }, $el)"
                                        class="flex-1 inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-semibold"
                                    >
                                        Ubah
                                    </button>

                                    @if ($category->products_count > 0)
                                        <span class="flex-1 inline-flex items-center justify-center min-h-11 px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-slate-600 text-xs font-medium">
                                            Masih dipakai produk
                                        </span>
                                    @else
                                        <button
                                            type="button"
                                            @click="openDeleteModal({
                                                id: {{ $category->id }},
                                                name: @js($category->name),
                                                action: @js(route('categories.destroy', $category))
                                            }, $el)"
                                            class="flex-1 inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg bg-[#FEE2E2] hover:bg-red-200 text-[#991B1B] text-xs font-semibold"
                                        >
                                            Hapus
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if ($categories->hasPages())
                        <div class="px-5 py-4 border-t border-slate-200">
                            {{ $categories->links() }}
                        </div>
                    @endif
                @endif
            </section>
        </div>

        {{-- Modal ubah kategori --}}
        <div
            x-show="editModalOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="edit-category-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
        >
            <div class="fixed inset-0 bg-slate-900/50" @click="closeEditModal()" aria-hidden="true"></div>

            <div class="relative z-10 w-full max-w-md bg-white border border-slate-200 rounded-2xl shadow-xl p-6">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="edit-category-modal-title" class="text-lg font-bold text-slate-900">
                        Ubah Kategori
                    </h2>
                    <button
                        type="button"
                        @click="closeEditModal()"
                        aria-label="Tutup dialog ubah kategori"
                        class="inline-flex items-center justify-center min-w-11 min-h-11 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100"
                    >
                        <x-lucide-x class="w-5 h-5" aria-hidden="true" />
                    </button>
                </div>

                @if ($errors->any() && $editingOldId)
                    <div
                        x-show="validationErrorCategoryId !== null && editCategory.id === validationErrorCategoryId"
                        role="alert"
                        class="mt-4 rounded-xl border border-red-300 bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#991B1B]"
                    >
                        {{ $errors->first() }}
                    </div>
                @endif

                <form
                    method="POST"
                    :action="editCategory.action"
                    class="mt-4 space-y-4"
                    @submit="editSubmitting = true"
                >
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_editing_category_id" :value="editCategory.id">

                    <div>
                        <label for="edit-category-name" class="block text-sm font-semibold text-slate-900 mb-1.5">
                            Nama Kategori
                        </label>
                        <input
                            id="edit-category-name"
                            x-ref="editNameInput"
                            name="name"
                            type="text"
                            maxlength="100"
                            required
                            x-model="editCategory.name"
                            :aria-invalid="({{ $errors->has('name') && $editingOldId ? 'true' : 'false' }} && validationErrorCategoryId !== null && editCategory.id === validationErrorCategoryId) ? 'true' : null"
                            class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 bg-white"
                            :class="({{ $errors->has('name') && $editingOldId ? 'true' : 'false' }} && validationErrorCategoryId !== null && editCategory.id === validationErrorCategoryId) ? 'border-red-600' : 'border-slate-300'"
                        >
                        @if ($errors->has('name') && $editingOldId)
                            <p
                                id="edit-category-name-error"
                                x-show="validationErrorCategoryId !== null && editCategory.id === validationErrorCategoryId"
                                class="mt-1.5 text-xs font-medium text-[#991B1B]"
                            >
                                {{ $errors->first('name') }}
                            </p>
                        @endif
                    </div>

                    <div>
                        <label for="edit-category-description" class="block text-sm font-semibold text-slate-900 mb-1.5">
                            Deskripsi <span class="font-normal text-slate-600">(opsional)</span>
                        </label>
                        <textarea
                            id="edit-category-description"
                            name="description"
                            rows="3"
                            maxlength="500"
                            x-model="editCategory.description"
                            :aria-invalid="({{ $errors->has('description') && $editingOldId ? 'true' : 'false' }} && validationErrorCategoryId !== null && editCategory.id === validationErrorCategoryId) ? 'true' : null"
                            class="w-full px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 bg-white"
                            :class="({{ $errors->has('description') && $editingOldId ? 'true' : 'false' }} && validationErrorCategoryId !== null && editCategory.id === validationErrorCategoryId) ? 'border-red-600' : 'border-slate-300'"
                        ></textarea>
                        @if ($errors->has('description') && $editingOldId)
                            <p
                                id="edit-category-description-error"
                                x-show="validationErrorCategoryId !== null && editCategory.id === validationErrorCategoryId"
                                class="mt-1.5 text-xs font-medium text-[#991B1B]"
                            >
                                {{ $errors->first('description') }}
                            </p>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="closeEditModal()"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-sm font-semibold"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="editSubmitting"
                            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] disabled:opacity-60 text-white text-sm font-semibold"
                        >
                            <span x-text="editSubmitting ? 'Menyimpan...' : 'Simpan Perubahan'">Simpan Perubahan</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal hapus kategori --}}
        <div
            x-show="deleteModalOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="delete-category-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
        >
            <div class="fixed inset-0 bg-slate-900/50" @click="closeDeleteModal()" aria-hidden="true"></div>

            <div class="relative z-10 w-full max-w-md bg-white border border-slate-200 rounded-2xl shadow-xl p-6">
                <h2 id="delete-category-modal-title" class="text-lg font-bold text-slate-900">
                    Hapus Kategori
                </h2>
                <p class="mt-2 text-sm text-slate-600">
                    Anda yakin ingin menghapus kategori <span class="font-semibold text-slate-900" x-text="deleteCategory.name"></span>? Tindakan ini tidak dapat dibatalkan.
                </p>

                <form
                    method="POST"
                    :action="deleteCategory.action"
                    class="mt-5 flex flex-wrap items-center justify-end gap-2"
                    @submit="deleteSubmitting = true"
                >
                    @csrf
                    @method('DELETE')

                    <button
                        type="button"
                        x-ref="deleteCancelBtn"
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
                        <span x-text="deleteSubmitting ? 'Menghapus...' : 'Ya, Hapus Kategori'">Ya, Hapus Kategori</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>

@php
    $hasActiveFilter = $filters['search'] !== ''
        || $filters['role'] !== ''
        || $filters['status'] !== '';
@endphp

<x-layouts.app title="Manajemen Pengguna">
    <div class="space-y-6">
        {{-- Header dan ringkasan --}}
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Manajemen Pengguna</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Kelola akun Admin dan Kasir, atur status aktif akses masuk, serta reset password pengguna.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <a
                        href="{{ route('users.create') }}"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold transition-colors"
                    >
                        <span>Tambah Pengguna</span>
                    </a>
                </div>
            </div>

            <div class="mt-5 pt-4 border-t border-slate-200 flex flex-wrap items-center gap-2.5">
                <span class="inline-flex items-center min-h-9 px-3 py-1.5 rounded-lg bg-[#EFF6FF] text-[#005BA6] text-xs font-semibold">
                    Total Akun: {{ $stats['total'] }}
                </span>
                <span class="inline-flex items-center min-h-9 px-3 py-1.5 rounded-lg bg-[#DCFCE7] text-[#166534] text-xs font-semibold">
                    Aktif: {{ $stats['active'] }}
                </span>
                <span class="inline-flex items-center min-h-9 px-3 py-1.5 rounded-lg bg-slate-100 text-slate-800 text-xs font-semibold">
                    Admin Aktif: {{ $stats['active_admins'] }}
                </span>
                <span class="inline-flex items-center min-h-9 px-3 py-1.5 rounded-lg bg-slate-100 text-slate-800 text-xs font-semibold">
                    Kasir Aktif: {{ $stats['active_kasirs'] }}
                </span>
            </div>
        </section>

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-300 bg-[#FEE2E2] p-4 space-y-1 text-sm text-[#991B1B]">
                <p class="font-bold">Perubahan status atau data pengguna belum dapat disimpan:</p>
                <ul class="list-disc pl-5 space-y-0.5 text-xs font-medium">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Bagian filter --}}
        <section aria-label="Filter pengguna" class="bg-white border border-slate-200 rounded-2xl p-5">
            <form method="GET" action="{{ route('users.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="min-w-0 lg:col-span-5">
                    <label for="user-search" class="block text-xs font-semibold text-slate-700 mb-1">Cari Nama atau Username</label>
                    <input
                        id="user-search"
                        type="search"
                        name="search"
                        value="{{ $filters['search'] }}"
                        placeholder="Ketik nama atau username..."
                        class="w-full min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900 placeholder:text-slate-500"
                    >
                </div>

                <div class="min-w-0 lg:col-span-3">
                    <label for="user-role-filter" class="block text-xs font-semibold text-slate-700 mb-1">Peran</label>
                    <select
                        id="user-role-filter"
                        name="role"
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                        <option value="">Semua Peran</option>
                        <option value="admin" @selected($filters['role'] === 'admin')>Admin</option>
                        <option value="kasir" @selected($filters['role'] === 'kasir')>Kasir</option>
                    </select>
                </div>

                <div class="min-w-0 lg:col-span-2">
                    <label for="user-status-filter" class="block text-xs font-semibold text-slate-700 mb-1">Status</label>
                    <select
                        id="user-status-filter"
                        name="status"
                        class="w-full min-h-11 px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                    >
                        <option value="">Semua Status</option>
                        <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                        <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                    </select>
                </div>

                <div class="min-w-0 sm:col-span-2 lg:col-span-2 flex flex-wrap items-center gap-2">
                    <button
                        type="submit"
                        class="flex-1 inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                    >
                        Filter
                    </button>
                    @if ($hasActiveFilter)
                        <a
                            href="{{ route('users.index') }}"
                            class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold"
                        >
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Daftar pengguna --}}
        <section class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
            @if ($users->isEmpty())
                <div class="p-8 text-center max-w-md mx-auto">
                    <h2 class="text-base font-bold text-slate-900">
                        {{ $hasActiveFilter ? 'Tidak ada pengguna yang sesuai filter' : 'Belum ada akun pengguna' }}
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ $hasActiveFilter
                            ? 'Ubah kata kunci pencarian, peran, atau status untuk melihat akun lainnya.'
                            : 'Tambahkan akun Kasir atau Admin baru untuk operasional toko.' }}
                    </p>
                    <div class="mt-4">
                        @if ($hasActiveFilter)
                            <a
                                href="{{ route('users.index') }}"
                                class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-sm font-semibold"
                            >
                                Reset Filter
                            </a>
                        @else
                            <a
                                href="{{ route('users.create') }}"
                                class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                            >
                                Tambah Pengguna Pertama
                            </a>
                        @endif
                    </div>
                </div>
            @else
                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th class="px-5 py-3.5">Pengguna</th>
                                <th class="px-4 py-3.5">Username</th>
                                <th class="px-4 py-3.5">Peran</th>
                                <th class="px-4 py-3.5">Status</th>
                                <th class="px-5 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($users as $managedUser)
                                @php
                                    $isSoleActiveAdmin = $managedUser->isAdmin() && $managedUser->is_active && $stats['active_admins'] <= 1;
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="px-5 py-3.5">
                                        <p class="font-semibold text-slate-900">{{ $managedUser->name }}</p>
                                        <p class="text-xs text-slate-600">{{ $managedUser->email ?: 'Email belum diisi' }}</p>
                                    </td>
                                    <td class="px-4 py-3.5 font-medium text-slate-800">{{ '@' . $managedUser->username }}</td>
                                    <td class="px-4 py-3.5">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold {{ $managedUser->isAdmin() ? 'bg-[#EFF6FF] text-[#005BA6]' : 'bg-slate-100 text-slate-800' }}">
                                            {{ $managedUser->isAdmin() ? 'Admin' : 'Kasir' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold {{ $managedUser->is_active ? 'border-emerald-200 bg-[#DCFCE7] text-[#166534]' : 'border-red-300 bg-[#FEE2E2] text-[#991B1B]' }}">
                                            {{ $managedUser->is_active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        <div class="inline-flex items-center justify-end gap-2">
                                            <a
                                                href="{{ route('users.edit', $managedUser) }}"
                                                class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
                                            >
                                                Edit &amp; Password
                                            </a>

                                            @if (! $isSoleActiveAdmin)
                                                <form method="POST" action="{{ route('users.update', $managedUser) }}">
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="hidden" name="name" value="{{ $managedUser->name }}">
                                                    <input type="hidden" name="username" value="{{ $managedUser->username }}">
                                                    <input type="hidden" name="email" value="{{ $managedUser->email }}">
                                                    <input type="hidden" name="role" value="{{ $managedUser->role }}">
                                                    <input type="hidden" name="is_active" value="{{ $managedUser->is_active ? '0' : '1' }}">
                                                    <button
                                                        type="submit"
                                                        class="inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-lg border text-xs font-semibold {{ $managedUser->is_active ? 'border-red-300 bg-[#FEE2E2] hover:bg-red-200 text-[#991B1B]' : 'border-emerald-300 bg-[#DCFCE7] hover:bg-emerald-200 text-[#166534]' }}"
                                                    >
                                                        {{ $managedUser->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="md:hidden divide-y divide-slate-200">
                    @foreach ($users as $managedUser)
                        @php
                            $isSoleActiveAdmin = $managedUser->isAdmin() && $managedUser->is_active && $stats['active_admins'] <= 1;
                        @endphp
                        <div class="p-4 space-y-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-semibold text-slate-900 truncate">{{ $managedUser->name }}</p>
                                    <p class="text-xs text-slate-600">{{ '@' . $managedUser->username }} | {{ $managedUser->isAdmin() ? 'Admin' : 'Kasir' }}</p>
                                </div>
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold shrink-0 {{ $managedUser->is_active ? 'border-emerald-200 bg-[#DCFCE7] text-[#166534]' : 'border-red-300 bg-[#FEE2E2] text-[#991B1B]' }}">
                                    {{ $managedUser->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <a
                                    href="{{ route('users.edit', $managedUser) }}"
                                    class="flex-1 inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-900 text-xs font-semibold"
                                >
                                    Edit &amp; Password
                                </a>

                                @if (! $isSoleActiveAdmin)
                                    <form method="POST" action="{{ route('users.update', $managedUser) }}" class="flex-1">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="name" value="{{ $managedUser->name }}">
                                        <input type="hidden" name="username" value="{{ $managedUser->username }}">
                                        <input type="hidden" name="email" value="{{ $managedUser->email }}">
                                        <input type="hidden" name="role" value="{{ $managedUser->role }}">
                                        <input type="hidden" name="is_active" value="{{ $managedUser->is_active ? '0' : '1' }}">
                                        <button
                                            type="submit"
                                            class="w-full inline-flex items-center justify-center min-h-11 px-3.5 py-2 rounded-xl border text-xs font-semibold {{ $managedUser->is_active ? 'border-red-300 bg-[#FEE2E2] hover:bg-red-200 text-[#991B1B]' : 'border-emerald-300 bg-[#DCFCE7] hover:bg-emerald-200 text-[#166534]' }}"
                                        >
                                            {{ $managedUser->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($users->hasPages())
                    <div class="p-4 border-t border-slate-200">
                        {{ $users->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
</x-layouts.app>

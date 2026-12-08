@php
    $safeOld = static function (string $key, mixed $default = ''): string {
        $val = old($key, $default);

        return is_scalar($val) ? (string) $val : (string) $default;
    };

    $currentRole = $safeOld('role', $managedUser->role);
    $currentActive = $safeOld('is_active', $managedUser->is_active ? '1' : '0') === '1';
@endphp

<x-layouts.app :title="'Edit Pengguna: '.$managedUser->name">
    <div class="space-y-6">
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col sm:flex-row sm:items-center items-start gap-3">
                <a
                    href="{{ route('users.index') }}"
                    class="inline-flex items-center justify-center gap-2 min-h-11 px-3 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-900 text-sm font-semibold shrink-0"
                >
                    <x-lucide-chevron-left class="w-4 h-4 shrink-0 hidden sm:inline-block" />
                    <span class="sm:hidden">Kembali ke Daftar Pengguna</span>
                </a>
                
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900 truncate">
                        Edit Pengguna: {{ $managedUser->name }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Perbarui identitas akun, peran, status aktif, atau atur ulang password pengguna.
                    </p>
                </div>
            </div>
        </section>

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-300 bg-[#FEE2E2] p-4 space-y-1 text-sm text-[#991B1B]">
                <p class="font-bold">Perubahan belum dapat disimpan:</p>
                <ul class="list-disc pl-5 space-y-0.5 text-xs font-medium">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($isLastActiveAdmin)
            <div role="status" class="rounded-2xl border border-amber-300 bg-[#FEF3C7] p-4 text-sm text-[#92400E]">
                <p class="font-bold">Perlindungan Admin Aktif Terakhir</p>
                <p class="mt-1 text-xs">
                    Akun ini merupakan satu-satunya Admin yang aktif saat ini. Sistem menolak penonaktifan akun maupun perubahan peran menjadi Kasir hingga terdapat Admin aktif lainnya.
                </p>
            </div>
        @endif

        {{-- Profil, peran, dan status --}}
        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <h2 class="text-lg font-bold text-slate-900 border-b border-slate-200 pb-3">
                Profil &amp; Hak Akses
            </h2>

            <form method="POST" action="{{ route('users.update', $managedUser) }}" class="mt-5 space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label for="edit-user-name" class="block text-sm font-semibold text-slate-900 mb-1">
                        Nama Lengkap <span class="text-[#DC2626]">*</span>
                    </label>
                    <input
                        id="edit-user-name"
                        type="text"
                        name="name"
                        value="{{ $safeOld('name', $managedUser->name) }}"
                        maxlength="100"
                        required
                        @error('name') aria-invalid="true" aria-describedby="edit-name-error" @enderror
                        class="w-full min-h-11 px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('name') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                    >
                    @error('name')
                        <p id="edit-name-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="edit-user-username" class="block text-sm font-semibold text-slate-900 mb-1">
                            Username <span class="text-[#DC2626]">*</span>
                        </label>
                        <input
                            id="edit-user-username"
                            type="text"
                            name="username"
                            value="{{ $safeOld('username', $managedUser->username) }}"
                            maxlength="50"
                            required
                            @error('username') aria-invalid="true" aria-describedby="edit-username-error" @enderror
                            class="w-full min-h-11 px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('username') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                        >
                        @error('username')
                            <p id="edit-username-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="edit-user-email" class="block text-sm font-semibold text-slate-900 mb-1">
                            Email (Opsional)
                        </label>
                        <input
                            id="edit-user-email"
                            type="email"
                            name="email"
                            value="{{ $safeOld('email', $managedUser->email ?? '') }}"
                            maxlength="255"
                            @error('email') aria-invalid="true" aria-describedby="edit-email-error" @enderror
                            class="w-full min-h-11 px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('email') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                        >
                        @error('email')
                            <p id="edit-email-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="edit-user-role" class="block text-sm font-semibold text-slate-900 mb-1">
                        Peran Pengguna <span class="text-[#DC2626]">*</span>
                    </label>
                    <select
                        id="edit-user-role"
                        name="role"
                        required
                        @error('role') aria-invalid="true" aria-describedby="edit-role-error" @enderror
                        class="w-full min-h-11 px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('role') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                    >
                        <option value="kasir" @selected($currentRole === 'kasir')>Kasir (Operasional POS &amp; Shift)</option>
                        <option value="admin" @selected($currentRole === 'admin')>Admin (Akses Penuh Toko)</option>
                    </select>
                    @error('role')
                        <p id="edit-role-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <input type="hidden" name="is_active" value="0">
                    <label class="inline-flex items-center gap-2.5 min-h-11 text-sm font-medium text-slate-900">
                        <input
                            type="checkbox"
                            name="is_active"
                            value="1"
                            @checked($currentActive)
                            class="w-4 h-4 rounded border-slate-300 text-[#0072CE]"
                        >
                        <span>Akun aktif dan diizinkan masuk ke sistem</span>
                    </label>
                    @error('is_active')
                        <p class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                    @enderror
                </div>

                <div class="pt-3 border-t border-slate-200 flex flex-wrap items-center gap-3">
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center min-h-11 px-5 py-2.5 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                    >
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </section>

        {{-- Bagian reset password --}}
        <section id="reset-password" class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <h2 class="text-lg font-bold text-slate-900 border-b border-slate-200 pb-3">
                Reset Password Akun
            </h2>
            <p class="mt-2 text-xs text-slate-600">
                Tetapkan password baru untuk akun <span class="font-semibold text-slate-900">{{ '@' . $managedUser->username }}</span> tanpa perlu mengetahui password sebelumnya.
            </p>

            <form method="POST" action="{{ route('users.reset-password', $managedUser) }}" class="mt-4 space-y-4" x-data="{ showNewPassword: false }">
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="reset-password-input" class="block text-sm font-semibold text-slate-900 mb-1">
                            Password Baru <span class="text-[#DC2626]">*</span>
                        </label>
                        <div class="relative">
                            <input
                                id="reset-password-input"
                                :type="showNewPassword ? 'text' : 'password'"
                                name="password"
                                minlength="6"
                                required
                                placeholder="Minimal 6 karakter"
                                @error('password') aria-invalid="true" aria-describedby="reset-password-error" @enderror
                                class="w-full min-h-11 pl-3.5 pr-20 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('password') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                            >
                            <button
                                type="button"
                                @click="showNewPassword = !showNewPassword"
                                :aria-pressed="showNewPassword.toString()"
                                class="absolute inset-y-0 right-0 inline-flex items-center justify-center min-w-11 min-h-11 px-3 rounded-r-xl text-xs font-semibold text-slate-700 hover:bg-slate-100"
                            >
                                <span x-text="showNewPassword ? 'Sembunyi' : 'Lihat'">Lihat</span>
                            </button>
                        </div>
                        @error('password')
                            <p id="reset-password-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="reset-password-confirm" class="block text-sm font-semibold text-slate-900 mb-1">
                            Konfirmasi Password Baru <span class="text-[#DC2626]">*</span>
                        </label>
                        <input
                            id="reset-password-confirm"
                            :type="showNewPassword ? 'text' : 'password'"
                            name="password_confirmation"
                            minlength="6"
                            required
                            placeholder="Ulangi password baru"
                            class="w-full min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                        >
                    </div>
                </div>

                <div class="pt-2">
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center min-h-11 px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold"
                    >
                        Simpan Password Baru
                    </button>
                </div>
            </form>
        </section>
    </div>
</x-layouts.app>

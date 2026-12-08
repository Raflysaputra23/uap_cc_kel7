@php
    $safeOld = static function (string $key, string $default = ''): string {
        $val = old($key, $default);

        return is_scalar($val) ? (string) $val : $default;
    };
@endphp

<x-layouts.app title="Tambah Pengguna">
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

                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Tambah Pengguna Baru</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Buat akun Admin atau Kasir baru untuk mengakses sistem kasir SK4MART.
                    </p>
                </div>
            </div>
        </section>

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-red-300 bg-[#FEE2E2] p-4 space-y-1 text-sm text-[#991B1B]">
                <p class="font-bold">Periksa kembali data pengguna:</p>
                <ul class="list-disc pl-5 space-y-0.5 text-xs font-medium">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6">
            <form method="POST" action="{{ route('users.store') }}" class="space-y-4" x-data="{ showPassword: false }">
                @csrf

                <div>
                    <label for="create-user-name" class="block text-sm font-semibold text-slate-900 mb-1">
                        Nama Lengkap <span class="text-[#DC2626]">*</span>
                    </label>
                    <input
                        id="create-user-name"
                        type="text"
                        name="name"
                        value="{{ $safeOld('name') }}"
                        maxlength="100"
                        required
                        placeholder="Nama lengkap petugas"
                        @error('name') aria-invalid="true" aria-describedby="create-name-error" @enderror
                        class="w-full min-h-11 px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('name') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                    >
                    @error('name')
                        <p id="create-name-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="create-user-username" class="block text-sm font-semibold text-slate-900 mb-1">
                            Username <span class="text-[#DC2626]">*</span>
                        </label>
                        <input
                            id="create-user-username"
                            type="text"
                            name="username"
                            value="{{ $safeOld('username') }}"
                            maxlength="50"
                            required
                            placeholder="Contoh: kasir_pagi"
                            @error('username') aria-invalid="true" aria-describedby="create-username-error" @enderror
                            class="w-full min-h-11 px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('username') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                        >
                        @error('username')
                            <p id="create-username-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="create-user-email" class="block text-sm font-semibold text-slate-900 mb-1">
                            Email (Opsional)
                        </label>
                        <input
                            id="create-user-email"
                            type="email"
                            name="email"
                            value="{{ $safeOld('email') }}"
                            maxlength="255"
                            placeholder="petugas@sk4mart.local"
                            @error('email') aria-invalid="true" aria-describedby="create-email-error" @enderror
                            class="w-full min-h-11 px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('email') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                        >
                        @error('email')
                            <p id="create-email-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="create-user-role" class="block text-sm font-semibold text-slate-900 mb-1">
                        Peran Pengguna <span class="text-[#DC2626]">*</span>
                    </label>
                    <select
                        id="create-user-role"
                        name="role"
                        required
                        @error('role') aria-invalid="true" aria-describedby="create-role-error" @enderror
                        class="w-full min-h-11 px-3.5 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('role') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                    >
                        <option value="kasir" @selected($safeOld('role', 'kasir') === 'kasir')>Kasir (Operasional POS &amp; Shift)</option>
                        <option value="admin" @selected($safeOld('role') === 'admin')>Admin (Akses Penuh Toko)</option>
                    </select>
                    @error('role')
                        <p id="create-role-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="create-user-password" class="block text-sm font-semibold text-slate-900 mb-1">
                            Password <span class="text-[#DC2626]">*</span>
                        </label>
                        <div class="relative">
                            <input
                                id="create-user-password"
                                :type="showPassword ? 'text' : 'password'"
                                name="password"
                                minlength="6"
                                required
                                placeholder="Minimal 6 karakter"
                                @error('password') aria-invalid="true" aria-describedby="create-password-error" @enderror
                                class="w-full min-h-11 pl-3.5 pr-20 py-2 rounded-xl border bg-white text-sm text-slate-900 {{ $errors->has('password') ? 'border-[#DC2626]' : 'border-slate-300' }}"
                            >
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                :aria-pressed="showPassword.toString()"
                                class="absolute inset-y-0 right-0 inline-flex items-center justify-center min-w-11 min-h-11 px-3 rounded-r-xl text-xs font-semibold text-slate-700 hover:bg-slate-100"
                            >
                                <span x-text="showPassword ? 'Sembunyi' : 'Lihat'">Lihat</span>
                            </button>
                        </div>
                        @error('password')
                            <p id="create-password-error" class="mt-1 text-xs font-medium text-[#991B1B]">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="create-user-password-confirm" class="block text-sm font-semibold text-slate-900 mb-1">
                            Konfirmasi Password <span class="text-[#DC2626]">*</span>
                        </label>
                        <input
                            id="create-user-password-confirm"
                            :type="showPassword ? 'text' : 'password'"
                            name="password_confirmation"
                            minlength="6"
                            required
                            placeholder="Ulangi password"
                            class="w-full min-h-11 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm text-slate-900"
                        >
                    </div>
                </div>

                <div>
                    <input type="hidden" name="is_active" value="0">
                    <label class="inline-flex items-center gap-2.5 min-h-11 text-sm font-medium text-slate-900">
                        <input
                            type="checkbox"
                            name="is_active"
                            value="1"
                            @checked(old('is_active', '1') === '1')
                            class="w-4 h-4 rounded border-slate-300 text-[#0072CE]"
                        >
                        <span>Aktifkan akun segera setelah dibuat</span>
                    </label>
                </div>

                <div class="pt-3 border-t border-slate-200 flex flex-wrap items-center gap-3">
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center min-h-11 px-5 py-2.5 rounded-xl bg-[#0072CE] hover:bg-[#005BA6] text-white text-sm font-semibold"
                    >
                        Simpan Pengguna
                    </button>
                    <a
                        href="{{ route('users.index') }}"
                        class="inline-flex items-center justify-center min-h-11 px-4 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-sm font-semibold"
                    >
                        Batal
                    </a>
                </div>
            </form>
        </section>
    </div>
</x-layouts.app>

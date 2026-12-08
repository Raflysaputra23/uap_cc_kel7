<x-layouts.guest title="Masuk">
    <div class="w-full max-w-md bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="h-1.5 bg-[#0072CE]"></div>

        <div class="p-6 sm:p-8">
            <div class="mb-6">
                <x-kamart-logo size="lg" />
                <h1 class="mt-5 text-2xl font-bold tracking-tight text-slate-900">
                    Masuk ke SK4MART
                </h1>
                <p class="mt-1 text-sm text-slate-600">
                    Gunakan akun Admin atau Kasir untuk membuka operasional toko.
                </p>
            </div>

            @if (session('status'))
                <div role="status" class="mb-5 rounded-xl border border-blue-200 bg-[#EFF6FF] px-4 py-3 text-sm font-medium text-[#005BA6]">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div role="alert" class="mb-5 rounded-xl border border-red-300 bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#991B1B]">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4" x-data="{ showPassword: false }">
                @csrf

                <div>
                    @php
                        $safeOldUsername = is_scalar(old('username')) ? (string) old('username') : '';
                    @endphp
                    <label for="username" class="block text-sm font-semibold text-slate-900 mb-1.5">
                        Username
                    </label>
                    <input
                        id="username"
                        name="username"
                        type="text"
                        value="{{ $safeOldUsername }}"
                        autocomplete="username"
                        required
                        autofocus
                        placeholder="Masukkan username"
                        @error('username')
                            aria-invalid="true"
                            aria-describedby="username-error"
                        @enderror
                        class="w-full min-h-11 px-3.5 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('username') ? 'border-red-600' : 'border-slate-300' }}"
                    >
                    @error('username')
                        <p id="username-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-sm font-semibold text-slate-900 mb-1.5">
                        Password
                    </label>
                    <div class="relative">
                        <input
                            id="password"
                            name="password"
                            :type="showPassword ? 'text' : 'password'"
                            autocomplete="current-password"
                            required
                            placeholder="Masukkan password"
                            @error('password')
                                aria-invalid="true"
                                aria-describedby="password-error"
                            @enderror
                            class="w-full min-h-11 pl-3.5 pr-20 py-2.5 rounded-lg border text-sm text-slate-900 placeholder:text-slate-500 bg-white {{ $errors->has('password') ? 'border-red-600' : 'border-slate-300' }}"
                        >
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            :aria-pressed="showPassword.toString()"
                            class="absolute inset-y-0 right-1 my-auto inline-flex items-center justify-center min-w-11 min-h-11 px-2.5 rounded-md text-xs font-semibold text-slate-700 hover:bg-slate-100"
                        >
                            <span x-text="showPassword ? 'Sembunyi' : 'Lihat'">Lihat</span>
                        </button>
                    </div>
                    @error('password')
                        <p id="password-error" class="mt-1.5 text-xs font-medium text-[#991B1B]">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

                <div class="pt-1">
                    <label class="inline-flex items-center gap-2.5 min-h-11 text-sm text-slate-700">
                        <input
                            type="checkbox"
                            name="remember"
                            value="1"
                            {{ old('remember') ? 'checked' : '' }}
                            class="w-4 h-4 rounded border-slate-300 text-[#0072CE]"
                        >
                        <span>Ingat sesi saya di perangkat ini</span>
                    </label>
                </div>

                <button
                    type="submit"
                    class="w-full min-h-11 px-4 py-2.5 rounded-lg bg-[#0072CE] hover:bg-[#005BA6] active:bg-[#004A87] text-white text-sm font-semibold transition-colors"
                >
                    Masuk ke Sistem
                </button>
            </form>

            <div class="mt-5 pt-4 border-t border-slate-200 flex items-center justify-center">
                <button
                    type="button"
                    data-pwa-install
                    hidden
                    class="inline-flex gap-1 items-center justify-center min-h-11 px-3 py-2 rounded-lg bg-[#EFF6FF] text-[#005BA6] hover:bg-blue-100 text-xs font-semibold transition-colors"
                >
                <x-lucide-download class="w-5 h-5 shrink-0" aria-hidden="true" />
                    Unduh SK4MART
                </button>
            </div>
        </div>
    </div>
</x-layouts.guest>

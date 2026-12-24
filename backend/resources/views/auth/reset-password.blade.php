<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | EBPAWOS</title>
    <link rel="icon" type="image/png" href="{{ asset('images/ebpawos-logo.png') }}">
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-[#F5F7FA] px-5 py-10 text-slate-800">
    <main class="mx-auto mt-10 w-full max-w-md rounded-2xl border border-slate-200 bg-white p-7 shadow-lg sm:p-10">
        <div class="mb-6 flex items-center gap-3">
            <x-brand-logo :size="48" />
            <div>
                <p class="text-sm font-bold text-[#142D4E]">EBPAWOS</p>
                <p class="mt-0.5 text-xs font-semibold uppercase tracking-[0.15em] text-[#285CA3]">Account recovery</p>
            </div>
        </div>
        <h1 class="mt-3 text-2xl font-bold text-[#142D4E]">Set a new password</h1>
        <p class="mt-3 text-sm leading-6 text-slate-500">
            Choose a strong password. Reset links expire after {{ config('auth.passwords.'.config('auth.defaults.passwords').'.expire') }} minutes and can only be used once.
        </p>

        @if ($errors->any())
            <div class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div>
                <label for="company_email" class="block text-sm font-semibold text-slate-700">Company email</label>
                <input
                    id="company_email"
                    name="company_email"
                    type="email"
                    value="{{ old('company_email', $companyEmail) }}"
                    autocomplete="email"
                    required
                    autofocus
                    class="mt-2 w-full rounded-lg border border-slate-300 px-4 py-3 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-4 focus:ring-blue-100">
            </div>
            <div>
                <label for="password" class="block text-sm font-semibold text-slate-700">New password</label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="new-password"
                    required
                    class="mt-2 w-full rounded-lg border border-slate-300 px-4 py-3 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-4 focus:ring-blue-100">
            </div>
            <div>
                <label for="password_confirmation" class="block text-sm font-semibold text-slate-700">Confirm new password</label>
                <input
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    autocomplete="new-password"
                    required
                    class="mt-2 w-full rounded-lg border border-slate-300 px-4 py-3 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-4 focus:ring-blue-100">
            </div>
            <p class="text-xs text-slate-500">Use at least 12 characters with uppercase and lowercase letters, a number, and a symbol.</p>
            <button type="submit" class="w-full rounded-lg bg-[#142D4E] px-4 py-3 text-sm font-semibold text-white hover:bg-[#285CA3]">
                Reset password
            </button>
        </form>
    </main>
</body>
</html>

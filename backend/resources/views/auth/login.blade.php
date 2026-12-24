<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sign In | EBPAWOS</title>
    <link rel="icon" type="image/png" href="{{ asset('images/ebpawos-logo.png') }}">

    <script src="https://cdn.tailwindcss.com"></script>
    @if(config('services.recaptcha.site_key'))
    <script src="https://www.google.com/recaptcha/api.js?render={{ rawurlencode(config('services.recaptcha.site_key')) }}" async defer></script>
    @endif

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <style>
        body {
            font-family: 'Inter', sans-serif;
        }

        .auth-background {
            background:
                radial-gradient(circle at 85% 15%, rgba(255, 255, 255, 0.08), transparent 28%),
                radial-gradient(circle at 10% 90%, rgba(147, 197, 253, 0.12), transparent 30%),
                #142D4E;
        }

        input:focus {
            outline: none;
        }

        @media (min-width: 1024px) and (max-height: 560px) {
            body.login-body {
                height: auto !important;
                overflow-y: auto !important;
            }

            .login-layout {
                display: block !important;
                height: auto !important;
                overflow: visible !important;
            }

            .login-layout > section {
                display: none !important;
            }

            .login-main {
                width: 100% !important;
                height: auto !important;
                min-height: 100vh !important;
            }
        }
    </style>
</head>

<body class="login-body min-h-screen bg-[#F5F7FA] text-slate-800 antialiased lg:h-screen lg:overflow-hidden">

    <div class="login-layout min-h-screen flex flex-col lg:h-screen lg:flex-row lg:overflow-hidden">

        <!-- Left Branding Panel -->
        <section class="hidden lg:flex lg:h-full lg:min-h-0 lg:w-1/2 xl:w-[52%] auth-background text-white flex-col justify-between p-8 xl:p-10 relative overflow-hidden">

            <!-- Decorative Background -->
            <div class="absolute -top-32 -right-32 w-96 h-96 rounded-full border border-white/10"></div>
            <div class="absolute -top-20 -right-20 w-72 h-72 rounded-full border border-white/10"></div>
            <div class="absolute -bottom-40 -left-32 w-96 h-96 rounded-full bg-white/5"></div>

            <!-- Brand -->
            <div class="relative z-10 flex items-center gap-3.5">
                <x-brand-logo :size="56" />

                <div>
                    <h1 class="text-xl font-bold tracking-wide">
                        EBPAWOS
                    </h1>

                    <p class="text-[10px] tracking-[0.18em] text-blue-100 uppercase mt-1">
                        Enterprise Workflow System
                    </p>
                </div>

            </div>

            <!-- Main Branding Content -->
            <div class="relative z-10 my-auto max-w-xl">

                <span class="inline-flex items-center gap-2 text-xs font-semibold tracking-wider uppercase text-blue-100 mb-6">
                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                    Your Work, Connected
                </span>

                <h2 class="text-4xl xl:text-5xl font-bold tracking-tight leading-[1.2]">
                    Move Work Forward,
                    <span class="text-blue-200">Together.</span>
                </h2>

                <p class="text-sm xl:text-base text-blue-100/90 mt-6 leading-7 max-w-lg">
                    One connected workspace for employee requests,
                    reviews, and approvals. Bring every process
                    together and keep your organization moving.
                </p>

                <!-- Workflow Illustration -->
                <div class="mt-8 bg-white/10 border border-white/15 rounded-2xl p-5 xl:p-6 shadow-xl backdrop-blur-sm">

                    <p class="text-xs font-semibold text-blue-100 uppercase tracking-wider mb-4">
                        A Simpler Way to Get Things Done
                    </p>

                    <div class="flex items-center justify-between gap-3">

                        <!-- Submit -->
                        <div class="bg-white rounded-xl py-4 px-2 flex-1 flex flex-col items-center shadow-sm">
                            <span class="w-9 h-9 rounded-full bg-blue-100 text-[#142D4E] flex items-center justify-center mb-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M12 5v14m-7-7h14" />
                                </svg>
                            </span>
                            <span class="text-xs font-semibold text-slate-800">
                                Submit
                            </span>
                        </div>

                        <svg class="w-5 h-5 text-blue-200 shrink-0"
                            fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M14 5l7 7m0 0l-7 7m7-7H3" />
                        </svg>

                        <!-- Review -->
                        <div class="bg-white rounded-xl py-4 px-2 flex-1 flex flex-col items-center shadow-sm">
                            <span class="w-9 h-9 rounded-full bg-amber-100 text-amber-600 flex items-center justify-center mb-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </span>
                            <span class="text-xs font-semibold text-slate-800">
                                Review
                            </span>
                        </div>

                        <svg class="w-5 h-5 text-blue-200 shrink-0"
                            fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M14 5l7 7m0 0l-7 7m7-7H3" />
                        </svg>

                        <!-- Approve -->
                        <div class="bg-white rounded-xl py-4 px-2 flex-1 flex flex-col items-center shadow-sm">
                            <span class="w-9 h-9 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center mb-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M5 13l4 4L19 7" />
                                </svg>
                            </span>
                            <span class="text-xs font-semibold text-slate-800">
                                Approve
                            </span>
                        </div>

                    </div>
                </div>

            </div>

            <!-- Branding Footer -->
            <div class="relative z-10 text-xs text-blue-100/80 tracking-wide">
                Better Coordination. Clearer Decisions. Smarter Workflows.
            </div>

        </section>


        <!-- Right Login Panel -->
        <main class="login-main w-full lg:w-1/2 xl:w-[48%] min-h-screen lg:h-full lg:min-h-0 flex flex-col items-center justify-center px-5 py-6 sm:px-10 lg:px-12 lg:py-4">

            <div class="w-full max-w-md">

                <!-- Mobile Brand -->
                <div class="lg:hidden flex items-center gap-3 mb-6">
                    <x-brand-logo :size="52" />

                    <div>
                        <h1 class="text-lg font-bold text-[#142D4E] tracking-wide">
                            EBPAWOS
                        </h1>

                        <p class="text-[10px] text-slate-500 uppercase tracking-wider mt-0.5">
                            Enterprise Workflow System
                        </p>
                    </div>

                </div>


                <!-- Login Card -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-lg shadow-slate-200/50 p-6">

                    <!-- Heading -->
                    <div class="mb-4">

                        <h2 class="text-2xl font-bold text-slate-900 tracking-tight">
                            Welcome Back
                        </h2>

                        <p class="text-sm text-slate-500 mt-2 leading-6">
                            Sign in with your company email to access your workspace.
                        </p>

                    </div>

                    @if(session('success'))
                    <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                        {{ session('success') }}
                    </div>
                    @endif

                    <!-- Login Form -->
                    <form
                        id="login-form"
                        action="{{ route('login.store') }}"
                        method="POST"
                        data-recaptcha-site-key="{{ config('services.recaptcha.site_key') }}"
                        class="space-y-3">
                        @csrf
                        <input type="hidden" name="g-recaptcha-response" id="g-recaptcha-response">

                        <!-- Company Email -->
                        <div>

                            <label for="company_email" class="block text-sm font-semibold text-slate-700 mb-1">
                                Company Email
                            </label>

                            <input
                                type="email"
                                id="company_email"
                                name="company_email"
                                value="{{ old('company_email') }}"
                                placeholder="name@company.com"
                                autocomplete="username"
                                required
                                autofocus
                                class="w-full px-4 py-3 text-sm bg-white border border-slate-300 rounded-lg text-slate-800 placeholder-slate-400 focus:ring-4 focus:ring-[#142D4E]/10 focus:border-[#142D4E] transition duration-200">

                            @error('company_email')
                            <p class="text-xs text-red-600 mt-2">
                                {{ $message }}
                            </p>
                            @enderror

                        </div>


                        <!-- Password -->
                        <div>

                            <label for="password" class="block text-sm font-semibold text-slate-700 mb-1">
                                Password
                            </label>

                            <div class="relative">

                                <input
                                    type="password"
                                    id="password"
                                    name="password"
                                    placeholder="Enter your password"
                                    autocomplete="current-password"
                                    required
                                    class="w-full px-4 py-3 pr-12 text-sm bg-white border border-slate-300 rounded-lg text-slate-800 placeholder-slate-400 focus:ring-4 focus:ring-[#142D4E]/10 focus:border-[#142D4E] transition duration-200">

                                <button
                                    type="button"
                                    id="togglePassword"
                                    class="absolute inset-y-0 right-0 px-4 flex items-center text-slate-400 hover:text-[#142D4E] transition"
                                    aria-label="Show password"
                                    aria-controls="password">

                                    <svg id="eyeIcon" class="w-5 h-5"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.8"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>

                                </button>

                            </div>

                            @error('password')
                            <p class="text-xs text-red-600 mt-2">
                                {{ $message }}
                            </p>
                            @enderror

                        </div>


                        <!-- Remember Me & Forgot Password -->
                        <div class="flex items-center justify-between pt-0.5">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" class="w-3.5 h-3.5 rounded border-slate-300 text-[] focus:ring-blue-500/20">
                                <span class="text-xs text-slate-600">Remember me</span>
                            </label>
                            <a href="{{ route('password.request') }}" class="text-xs font-medium text-[#142D4E] hover:underline">Forgot Password?</a>
                        </div>

                        @if(config('services.recaptcha.site_key'))
                        <p class="text-right text-xs text-slate-400">
                            Protected by reCAPTCHA
                        </p>
                        @else
                        <p class="text-xs text-red-600" role="alert">
                            reCAPTCHA is not configured. Please contact the system administrator.
                        </p>
                        @endif

                        @error('g-recaptcha-response')
                        <p class="text-xs text-red-600" role="alert">{{ $message }}</p>
                        @enderror
                        <p id="recaptcha-error" class="text-xs text-red-600" role="alert" hidden></p>

                        <!-- Submit Button -->
                        <button
                            id="login-submit"
                            type="submit"
                            class="w-full min-h-[50px] bg-[#142D4E] hover:bg-[#0F223C] active:bg-[#0B1D32] text-white text-sm font-semibold rounded-lg shadow-md shadow-[#142D4E]/15 transition duration-200 focus:outline-none focus:ring-4 focus:ring-[#142D4E]/20 disabled:cursor-not-allowed disabled:opacity-70">

                            Sign In

                        </button>

                    </form>


                    <!-- Security Note -->
                    <div class="mt-4 pt-3 border-t border-slate-100 flex items-start justify-center gap-2.5 text-xs text-slate-500">

                        <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>

                        <span class="leading-5 text-center">
                            Your workspace is protected with secure authentication.
                        </span>

                    </div>

                </div>


                <!-- Footer -->
                <footer class="text-center mt-4">

                    <p class="text-xs text-slate-500">
                        &copy; {{ date('Y') }} EBPAWOS. All rights reserved.
                    </p>

                    <p class="text-[10px] text-slate-400 mt-2 leading-5">
                        Enterprise Business Process Automation and Workflow Orchestration System
                    </p>

                </footer>

            </div>

        </main>

    </div>


    <!-- Password Visibility -->
    <script>
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');

        if (togglePassword && passwordInput) {
            togglePassword.addEventListener('click', function() {
                const isPassword = passwordInput.type === 'password';

                passwordInput.type = isPassword ? 'text' : 'password';

                this.setAttribute(
                    'aria-label',
                    isPassword ? 'Hide password' : 'Show password'
                );

                this.innerHTML = isPassword ?
                    `<svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                           <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8M9.9 5.2A10.8 10.8 0 0112 5c4.5 0 8.3 2.9 9.5 7a10.9 10.9 0 01-3.1 4.7M6.2 6.2A11 11 0 002.5 12c1.3 4.1 5 7 9.5 7 1.1 0 2.1-.2 3-.5" />
                       </svg>` :
                    `<svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                           <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                           <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                       </svg>`;
            });
        }
    </script>

    <script>
        const loginForm = document.getElementById('login-form');
        const recaptchaToken = document.getElementById('g-recaptcha-response');
        const recaptchaError = document.getElementById('recaptcha-error');
        const loginSubmit = document.getElementById('login-submit');
        let recaptchaInProgress = false;

        if (loginForm && recaptchaToken && recaptchaError && loginSubmit) {
            loginForm.addEventListener('submit', (event) => {
                if (loginForm.dataset.recaptchaVerified === 'true') {
                    delete loginForm.dataset.recaptchaVerified;
                    return;
                }

                event.preventDefault();

                if (recaptchaInProgress) {
                    return;
                }

                if (!window.grecaptcha) {
                    recaptchaError.textContent = 'reCAPTCHA is not ready. Please try again.';
                    recaptchaError.hidden = false;
                    return;
                }

                recaptchaInProgress = true;
                loginSubmit.disabled = true;
                recaptchaError.hidden = true;

                window.grecaptcha.ready(() => {
                    window.grecaptcha.execute(loginForm.dataset.recaptchaSiteKey, {
                        action: 'login',
                    }).then((token) => {
                        if (!token) {
                            throw new Error('reCAPTCHA returned an empty token.');
                        }

                        recaptchaToken.value = token;
                        loginForm.dataset.recaptchaVerified = 'true';
                        loginForm.requestSubmit();
                    }).catch((error) => {
                        console.error('reCAPTCHA verification could not be completed.', error);
                        recaptchaInProgress = false;
                        loginSubmit.disabled = false;
                        recaptchaError.textContent = 'Unable to verify reCAPTCHA. Please try again.';
                        recaptchaError.hidden = false;
                    });
                });
            });
        }
    </script>

</body>

</html>
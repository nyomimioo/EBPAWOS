<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\RecaptchaVerifier;
use App\Services\SelectedRoleContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function __construct(
        private readonly RecaptchaVerifier $recaptchaVerifier
    ) {}

    /**
     * Display the login page.
     */
    public function create()
    {
        return view('auth.login');
    }

    /**
     * Handle the login request.
     */
    public function store(Request $request)
    {
        $credentials = $request->validate([
            'company_email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'g-recaptcha-response' => ['required', 'string', 'max:4096'],
        ], [
            'g-recaptcha-response.required' => 'Please complete the reCAPTCHA verification.',
        ]);
        $recaptchaToken = $credentials['g-recaptcha-response'];
        unset($credentials['g-recaptcha-response']);

        if (! $this->recaptchaVerifier->verify($recaptchaToken)) {
            throw ValidationException::withMessages([
                'g-recaptcha-response' => 'reCAPTCHA verification failed. Please try again.',
            ]);
        }

        if (! Auth::attempt(
            $credentials,
            $request->boolean('remember')
        )) {
            throw ValidationException::withMessages([
                'company_email' => 'The provided credentials do not match our records.',
            ]);
        }

        $accountStatus = $request->user()->accountStatus;
        if (
            $accountStatus?->value_code !== 'ACTIVE'
            || ! $accountStatus?->is_active
            || $accountStatus?->category?->category_code !== 'ACCOUNT_STATUS'
            || ! $accountStatus?->category?->is_active
        ) {
            Auth::logout();

            throw ValidationException::withMessages([
                'company_email' => 'The provided credentials do not match our records.',
            ]);
        }

        $request->session()->regenerate();
        $request->session()->forget(SelectedRoleContext::SESSION_KEY);

        $request->user()->forceFill([
            'last_login_at' => now(),
        ])->save();

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Log the user out.
     */
    public function destroy(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

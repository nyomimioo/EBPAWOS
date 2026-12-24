<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    private const GENERIC_STATUS = 'Request submitted successfully. If an active account matches that company email, password reset instructions will be sent. Please check your inbox.';

    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_email' => ['required', 'email', 'max:255'],
        ]);
        $companyEmail = Str::lower(trim($validated['company_email']));

        $activeAccountExists = User::query()
            ->where('company_email', $companyEmail)
            ->whereHas('accountStatus', fn ($query) => $query
                ->where('value_code', 'ACTIVE')
                ->where('is_active', true)
                ->whereHas('category', fn ($category) => $category
                    ->where('category_code', 'ACCOUNT_STATUS')
                    ->where('is_active', true)))
            ->exists();

        if ($activeAccountExists) {
            Password::broker()->sendResetLink([
                'company_email' => $companyEmail,
            ]);
        }

        return back()->with('status', self::GENERIC_STATUS);
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'companyEmail' => (string) $request->query('email', ''),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'company_email' => ['required', 'email', 'max:255'],
            'password' => [
                'required',
                'confirmed',
                PasswordRule::min(12)->mixedCase()->numbers()->symbols(),
            ],
        ]);
        $companyEmail = Str::lower(trim($validated['company_email']));
        $status = Password::broker()->reset([
            'company_email' => $companyEmail,
            'token' => $validated['token'],
            'password' => $validated['password'],
            'password_confirmation' => $request->input('password_confirmation'),
        ], function (User $user, string $password): void {
            $user->forceFill([
                'password' => Hash::make($password),
            ])->save();
        });

        if ($status === Password::PASSWORD_RESET) {
            return redirect()
                ->route('login')
                ->with('success', 'Your password has been reset. You can now sign in.');
        }

        return back()
            ->withErrors([
                'token' => 'This password reset link is invalid, expired, or has already been used.',
            ])
            ->withInput(['company_email' => $companyEmail]);
    }
}

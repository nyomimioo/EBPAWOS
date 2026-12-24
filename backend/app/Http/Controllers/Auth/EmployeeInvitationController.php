<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\EmployeeInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class EmployeeInvitationController extends Controller
{
    public function __construct(
        private readonly EmployeeInvitationService $invitations
    ) {}

    public function show(string $token): Response
    {
        $invitation = $this->invitations->findForActivation($token);
        if (! $invitation) {
            return response()->view('auth.employee-invitation-invalid', [
                'expired' => $this->invitations->isExpiredActivationToken($token),
                'token' => $token,
            ])->header('Cache-Control', 'no-store, private')
                ->header('Referrer-Policy', 'no-referrer');
        }

        return response()->view('auth.employee-invitation-activate', compact('invitation', 'token'))
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function activate(Request $request, string $token): RedirectResponse
    {
        $validated = Validator::make($request->all(), [
            'password' => [
                'required',
                'string',
                'max:255',
                'confirmed',
                Password::min(12)->mixedCase()->numbers()->symbols(),
            ],
        ])->validate();

        $this->invitations->activate(
            $token,
            $validated['password']
        );

        return redirect()
            ->route('login')
            ->with('success', 'Your account is active. You can now sign in with your company email.');
    }

    public function resend(Request $request, string $token): RedirectResponse
    {
        $this->invitations->requestResend($token, (string) $request->ip());

        return redirect()
            ->route('login')
            ->with('success', 'If an approved registration is eligible, a new invitation will be sent to its personal email address.');
    }
}

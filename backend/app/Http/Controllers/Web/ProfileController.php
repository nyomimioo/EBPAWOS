<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\PasswordUpdateRequest;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\LookupValue;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(
        private ProfileService $profileService
    ) {}

    /**
     * Display the user's profile.
     */
    public function show(Request $request): View
    {
        $user = $this->profileService->getProfile(
            $request->user()->id
        );

        return view('profile.show', compact('user'));
    }

    /**
     * Show the profile edit form.
     */
    public function edit(Request $request): View
    {
        $user = $this->profileService->getProfile(
            $request->user()->id
        );

        $genders = LookupValue::query()
            ->whereHas('category', function ($query) {
                $query->where('category_code', 'GENDER')
                    ->where('is_active', true);
            })
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'label']);

        return view('profile.edit', compact('user', 'genders'));
    }

    /**
     * Update the user's profile.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $this->profileService->updateProfile(
            $request->user(),
            $request->validated()
        );

        return redirect()
            ->route('profile.show')
            ->with('success', $this->systemMessageText('PROFILE_UPDATED'));
    }

    /**
     * Update the user's password.
     */
    public function updatePassword(
        PasswordUpdateRequest $request
    ): RedirectResponse {
        $this->profileService->updatePassword(
            $request->user(),
            $request->validated()
        );

        return redirect()
            ->route('profile.edit')
            ->with('password_success', 'Password changed successfully.');
    }
}

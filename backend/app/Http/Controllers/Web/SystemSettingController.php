<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateMaximumLeaveDurationRequest;
use App\Services\SystemSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SystemSettingController extends Controller
{
    public function __construct(
        private readonly SystemSettingService $systemSettingService
    ) {}

    public function edit(Request $request): View
    {
        $this->authorizeSystemAdministrator($request, 'system-settings.view');

        return view('system-settings.edit', [
            'maximumLeaveDurationDays' => $this->systemSettingService
                ->maximumLeaveDurationDays($request->user()),
        ]);
    }

    public function update(
        UpdateMaximumLeaveDurationRequest $request
    ): RedirectResponse {
        $this->systemSettingService->updateMaximumLeaveDurationDays(
            (int) $request->validated('maximum_leave_duration_days'),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('system-settings.edit')
            ->with('success', $this->systemMessageText('MAXIMUM_LEAVE_DURATION_UPDATED'));
    }

    private function authorizeSystemAdministrator(
        Request $request,
        string $permission
    ): void {
        $user = $request->user();

        abort_unless(
            $user
                && $user->hasSelectedRole('System Administrator')
                && $user->hasPermission($permission),
            403
        );
    }
}

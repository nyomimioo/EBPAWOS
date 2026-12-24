<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateMaximumLeaveDurationRequest;
use App\Services\AnnualLeaveBalanceService;
use App\Services\SystemSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SystemSettingController extends Controller
{
    public function __construct(
        private readonly SystemSettingService $systemSettingService,
        private readonly AnnualLeaveBalanceService $annualLeaveBalanceService
    ) {}

    public function edit(Request $request): View
    {
        $this->authorizeSystemAdministrator($request, 'system-settings.view');

        return view('system-settings.edit', [
            'maximumLeaveDurationDays' => $this->systemSettingService
                ->maximumLeaveDurationDays($request->user()),
            'annualLeavePolicy' => $this->annualLeaveBalanceService->policySettings(),
        ]);
    }

    public function update(
        UpdateMaximumLeaveDurationRequest $request
    ): RedirectResponse {
        $validated = $request->validated();
        DB::transaction(function () use ($request, $validated): void {
            $this->systemSettingService->updateMaximumLeaveDurationDays(
                (int) $validated['maximum_leave_duration_days'],
                $request->user(),
                (string) $request->ip()
            );

            if (
                array_key_exists('annual_leave_entitlement_days', $validated)
                && array_key_exists('annual_leave_waiting_period_months', $validated)
            ) {
                $this->annualLeaveBalanceService->updatePolicy(
                    (int) $validated['annual_leave_entitlement_days'],
                    (int) $validated['annual_leave_waiting_period_months'],
                    $request->user(),
                    (string) $request->ip()
                );
            }
        });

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

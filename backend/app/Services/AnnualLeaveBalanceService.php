<?php

namespace App\Services;

use App\Models\AnnualLeavePolicy;
use App\Models\AuditLog;
use App\Models\LookupValue;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestType;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AnnualLeaveBalanceService
{
    public const DEFAULT_ENTITLEMENT_DAYS = 20;

    public const DEFAULT_WAITING_PERIOD_MONTHS = 12;

    /**
     * @return array{
     *     effective_year: int,
     *     effective_date: Carbon,
     *     entitlement_days: int,
     *     waiting_period_months: int
     * }
     */
    public function policySettings(?Carbon $asOf = null): array
    {
        return $this->policyForDate($asOf ?? Carbon::today());
    }

    /**
     * @return array{
     *     effective_year: int,
     *     effective_date: Carbon,
     *     entitlement_days: int,
     *     waiting_period_months: int,
     *     used_days: int,
     *     remaining_days: int,
     *     eligible_again_at: Carbon|null
     * }
     */
    public function balanceFor(User $user, ?Carbon $asOf = null): array
    {
        $date = ($asOf ?? Carbon::today())->copy()->startOfDay();
        $policy = $this->policyForDate($date);
        $remainingDays = $policy['entitlement_days'];
        $eligibleAgainAt = null;
        $balanceYear = null;
        $policiesByYear = [$date->year => $policy];
        $leaveRequests = $this->approvedAnnualLeaveRequests($user);

        foreach ($leaveRequests as $leaveRequest) {
            $requestYear = $leaveRequest['start_date']->year;
            $requestPolicy = $policiesByYear[$requestYear]
                ??= $this->policyForDate($leaveRequest['start_date']);
            if ($leaveRequest['start_date']->lessThan($requestPolicy['effective_date'])) {
                continue;
            }

            if (
                $eligibleAgainAt !== null
                && $leaveRequest['start_date']->greaterThanOrEqualTo($eligibleAgainAt)
            ) {
                $remainingDays = $requestPolicy['entitlement_days'];
                $eligibleAgainAt = null;
            }
            if ($eligibleAgainAt === null && $balanceYear !== $requestYear) {
                $remainingDays = $requestPolicy['entitlement_days'];
            }

            if ($eligibleAgainAt !== null) {
                continue;
            }

            $remainingDays -= $leaveRequest['days'];
            $balanceYear = $requestYear;
            if ($remainingDays <= 0) {
                $remainingDays = 0;
                $eligibleAgainAt = $leaveRequest['end_date']
                    ->copy()
                    ->addMonthsNoOverflow($requestPolicy['waiting_period_months']);
            }
        }

        if ($eligibleAgainAt !== null) {
            if ($date->greaterThanOrEqualTo($eligibleAgainAt)) {
                $remainingDays = $policy['entitlement_days'];
                $eligibleAgainAt = null;
            } else {
                $remainingDays = 0;
            }
        } elseif ($balanceYear !== $date->year) {
            $remainingDays = $policy['entitlement_days'];
        }

        return [
            ...$policy,
            'used_days' => $policy['entitlement_days'] - $remainingDays,
            'remaining_days' => $remainingDays,
            'eligible_again_at' => $eligibleAgainAt,
        ];
    }

    public function assertRequestWithinBalance(
        User $user,
        array $requestData,
        ?int $requestedDays = null
    ): void {
        if (! $this->isAnnualLeave($requestData['leave_type'] ?? null)) {
            return;
        }

        $requestedDays ??= $this->durationDays($requestData);
        $balance = $this->balanceFor($user);
        if ($requestedDays <= $balance['remaining_days']) {
            return;
        }

        if ($balance['remaining_days'] === 0) {
            $message = $balance['eligible_again_at']
                ? 'Your Annual Leave balance is exhausted. You may request more Annual Leave on '.$balance['eligible_again_at']->format('d M Y').'.'
                : 'No Annual Leave balance is currently available. Please contact an administrator.';
        } else {
            $message = "Requested Annual Leave is {$requestedDays} day(s), but only {$balance['remaining_days']} day(s) remain.";
        }

        throw ValidationException::withMessages([
            'request_data.end_date' => $message,
        ]);
    }

    public function updatePolicy(
        int $entitlementDays,
        int $waitingPeriodMonths,
        User $actor,
        string $ipAddress
    ): AnnualLeavePolicy {
        if ($entitlementDays < 0 || $entitlementDays > 365) {
            throw new \InvalidArgumentException('Annual Leave entitlement must be between 0 and 365 days.');
        }
        if ($waitingPeriodMonths < 1 || $waitingPeriodMonths > 60) {
            throw new \InvalidArgumentException('Annual Leave waiting period must be between 1 and 60 months.');
        }

        return DB::transaction(function () use (
            $entitlementDays,
            $waitingPeriodMonths,
            $actor,
            $ipAddress
        ): AnnualLeavePolicy {
            $year = Carbon::today()->year;
            $policy = AnnualLeavePolicy::query()
                ->where('effective_year', $year)
                ->lockForUpdate()
                ->first();
            $effectiveDate = $policy?->effective_date
                ?? Carbon::create($year, 1, 1)->startOfDay();

            $policy ??= new AnnualLeavePolicy([
                'effective_year' => $year,
                'effective_date' => $effectiveDate,
            ]);
            $policy->fill([
                'effective_year' => $year,
                'effective_date' => $effectiveDate,
                'entitlement_days' => $entitlementDays,
                'waiting_period_months' => $waitingPeriodMonths,
                'is_active' => true,
                'reason' => "Shared Annual Leave policy updated for {$year}.",
            ]);
            if (! $policy->exists) {
                $policy->created_by = $actor->id;
            }
            $policy->save();

            AuditLog::query()->create([
                'user_id' => $actor->id,
                'action' => 'ANNUAL_LEAVE_POLICY_UPDATED',
                'module' => 'SYSTEM_SETTINGS',
                'description' => "Shared Annual Leave entitlement updated to {$entitlementDays} day(s) with a {$waitingPeriodMonths}-month waiting period for {$year}.",
                'target_type' => AnnualLeavePolicy::class,
                'target_id' => $policy->id,
                'ip_address' => $ipAddress,
            ]);

            return $policy;
        });
    }

    private function policyForDate(Carbon $date): array
    {
        $policy = AnnualLeavePolicy::query()
            ->where('effective_year', $date->year)
            ->where('is_active', true)
            ->whereDate('effective_date', '<=', $date->toDateString())
            ->first();

        return [
            'effective_year' => $date->year,
            'effective_date' => $policy?->effective_date
                ? Carbon::parse($policy->effective_date)->startOfDay()
                : Carbon::create($date->year, 1, 1)->startOfDay(),
            'entitlement_days' => $policy?->entitlement_days
                ?? self::DEFAULT_ENTITLEMENT_DAYS,
            'waiting_period_months' => $policy?->waiting_period_months
                ?? self::DEFAULT_WAITING_PERIOD_MONTHS,
        ];
    }

    /**
     * @return list<array{start_date: Carbon, end_date: Carbon, days: int}>
     */
    private function approvedAnnualLeaveRequests(User $user): array
    {
        $requestTypeId = RequestType::query()
            ->where('type_name', 'Leave Request')
            ->value('id');
        $approvedStatusId = LookupValue::query()
            ->where('value_code', 'APPROVED')
            ->whereHas('category', fn ($query) => $query
                ->where('category_code', 'REQUEST_STATUS'))
            ->value('id');

        if (! $requestTypeId || ! $approvedStatusId) {
            return [];
        }

        $query = EmployeeRequest::query()
            ->where('user_id', $user->id)
            ->where('request_type_id', $requestTypeId)
            ->where('status_id', $approvedStatusId);
        if (DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }
        $requests = $query->get(['id', 'request_data']);
        $approvedLeave = [];

        foreach ($requests as $request) {
            $requestData = $request->request_data;
            if (! is_array($requestData)) {
                throw new RuntimeException(
                    "Approved Leave Request {$request->id} has invalid request data."
                );
            }
            if (! $this->isAnnualLeave($requestData['leave_type'] ?? null)) {
                continue;
            }

            $startDate = $this->parseDate($requestData['start_date'] ?? null);
            $endDate = $this->parseDate($requestData['end_date'] ?? null);
            if (! $startDate || ! $endDate || $endDate->lessThan($startDate)) {
                throw new RuntimeException(
                    "Approved Annual Leave Request {$request->id} has invalid leave dates."
                );
            }
            $approvedLeave[] = [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'days' => (int) $startDate->diffInDays($endDate) + 1,
            ];
        }

        usort($approvedLeave, fn (array $left, array $right): int =>
            [$left['start_date']->timestamp, $left['end_date']->timestamp]
            <=> [$right['start_date']->timestamp, $right['end_date']->timestamp]
        );

        return $approvedLeave;
    }

    private function isAnnualLeave(mixed $leaveType): bool
    {
        return in_array(strtolower(trim((string) $leaveType)), [
            'annual',
            'annual leave',
        ], true);
    }

    private function durationDays(array $requestData): int
    {
        $startDate = $this->parseDate($requestData['start_date'] ?? null);
        $endDate = $this->parseDate($requestData['end_date'] ?? null);
        if (! $startDate || ! $endDate || $endDate->lessThan($startDate)) {
            throw ValidationException::withMessages([
                'request_data.start_date' => 'Enter valid Leave start and end dates.',
            ]);
        }

        return (int) $startDate->diffInDays($endDate) + 1;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (! $parsed || $parsed->format('Y-m-d') !== $value) {
            return null;
        }

        return Carbon::instance($parsed)->startOfDay();
    }
}

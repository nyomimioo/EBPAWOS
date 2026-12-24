@extends('layouts.app')

@section('title', 'System Settings | EBPAWOS')
@section('page-heading', 'System Settings')
@section('page-description', 'Configure organization-wide system settings.')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc pl-5">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="mb-6 border-b border-slate-100 pb-4">
            <h1 class="text-lg font-bold text-[#142D4E]">Leave Policy</h1>
            <p class="mt-1 text-sm text-slate-500">
                Configure the maximum duration for Leave Requests. This setting is separate from Annual Leave Entitlement.
            </p>
        </div>

        <form method="POST" action="{{ route('system-settings.update') }}" class="space-y-5">
            @csrf
            @method('PUT')

            <div>
                <label for="maximum_leave_duration_days" class="mb-1.5 block text-sm font-semibold text-slate-700">
                    Maximum Leave Duration (days)
                </label>
                <input
                    id="maximum_leave_duration_days"
                    name="maximum_leave_duration_days"
                    type="number"
                    min="1"
                    step="1"
                    required
                    value="{{ old('maximum_leave_duration_days', $maximumLeaveDurationDays) }}"
                    class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-800 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100"
                >
            </div>

            <div class="border-t border-slate-100 pt-5">
                <h2 class="text-base font-bold text-[#142D4E]">Annual Leave Allowance</h2>
                <p class="mt-1 text-sm text-slate-500">
                    This policy applies to employees individually. Approved Annual Leave uses the employee's allowance; once exhausted, it becomes available again the configured number of months after the ending date of the leave that exhausted it.
                </p>
            </div>

            <div>
                <label for="annual_leave_entitlement_days" class="mb-1.5 block text-sm font-semibold text-slate-700">
                    Annual Leave Entitlement (days)
                </label>
                <input
                    id="annual_leave_entitlement_days"
                    name="annual_leave_entitlement_days"
                    type="number"
                    min="0"
                    max="365"
                    step="1"
                    required
                    value="{{ old('annual_leave_entitlement_days', $annualLeavePolicy['entitlement_days']) }}"
                    class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-800 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100"
                >
            </div>

            <div>
                <label for="annual_leave_waiting_period_months" class="mb-1.5 block text-sm font-semibold text-slate-700">
                    Waiting Period After Allowance Is Exhausted (months)
                </label>
                <input
                    id="annual_leave_waiting_period_months"
                    name="annual_leave_waiting_period_months"
                    type="number"
                    min="1"
                    max="60"
                    step="1"
                    required
                    value="{{ old('annual_leave_waiting_period_months', $annualLeavePolicy['waiting_period_months']) }}"
                    class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-800 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100"
                >
            </div>

            <div class="flex justify-end border-t border-slate-100 pt-5">
                <button type="submit"
                    class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#285CA3]">
                    Save Setting
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

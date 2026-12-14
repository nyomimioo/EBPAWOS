@extends('layouts.app')

@section('content')
@php
    $statusTotals = collect($reportData['status_breakdown'] ?? []);

    $approvedTotal = $statusTotals->filter(
        fn ($item) => strtolower($item['label']) === 'approved'
    )->sum('total');

    $rejectedTotal = $statusTotals->filter(
        fn ($item) => strtolower($item['label']) === 'rejected'
    )->sum('total');

    $returnedTotal = $statusTotals->filter(
        fn ($item) => strtolower($item['label']) === 'returned'
    )->sum('total');

    $monthlyTrend = collect($reportData['monthly_trend'] ?? []);
    $maxMonthlyTotal = max(1, (int) ($monthlyTrend->max('total') ?? 0));
@endphp

<div class="space-y-6">

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-[#142D4E]">Reports</h1>
            <p class="mt-1 text-sm text-slate-500">
                View statistics and reporting information available to your account.
            </p>
        </div>

        @can('reports.export')
            <details class="relative group">
                <summary
                    class="inline-flex cursor-pointer list-none items-center gap-2 rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-300 [&::-webkit-details-marker]:hidden"
                >
                    <span>Export</span>
                    <svg class="h-4 w-4 transition-transform group-open:rotate-180"
                         xmlns="http://www.w3.org/2000/svg"
                         fill="none" viewBox="0 0 24 24"
                         stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="m19 9-7 7-7-7" />
                    </svg>
                </summary>

                <div class="absolute right-0 z-30 mt-2 w-48 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg">
                    <a href="{{ route('reports.export', array_merge(['format' => 'xlsx'], $filters)) }}"
                       class="flex items-center gap-3 px-4 py-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                        <span class="w-5 text-center font-bold text-emerald-600">X</span>
                        Excel (.xlsx)
                    </a>

                    <a href="{{ route('reports.export', array_merge(['format' => 'pdf'], $filters)) }}"
                       class="flex items-center gap-3 px-4 py-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                        <span class="w-5 text-center font-bold text-red-600">P</span>
                        PDF (.pdf)
                    </a>

                    <a href="{{ route('reports.export', array_merge(['format' => 'csv'], $filters)) }}"
                       class="flex items-center gap-3 px-4 py-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                        <span class="w-5 text-center font-bold text-blue-600">C</span>
                        CSV (.csv)
                    </a>
                </div>
            </details>
        @endcan
    </div>

    @if($reportData['aggregate_only'])
        <div class="rounded-xl border border-blue-200 bg-blue-50 p-4">
            <div class="flex items-start gap-3">
                <div class="mt-0.5 text-blue-700">
                    <i class="fas fa-chart-pie"></i>
                </div>
                <div>
                    <h2 class="font-semibold text-[#142D4E]">Aggregate Reporting</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        This report displays system-wide summary statistics only.
                        Individual employee and confidential request details are not displayed.
                    </p>
                </div>
            </div>
        </div>
    @endif

    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="mb-4">
            <h2 class="text-base font-semibold text-[#142D4E]">Report Filters</h2>
            <p class="mt-1 text-sm text-slate-500">
                Filter available reports by date and relevant categories.
            </p>
        </div>

        <form method="GET" action="{{ route('reports.index') }}">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">

                <div>
                    <label for="date_from" class="mb-1.5 block text-sm font-medium text-slate-700">
                        From Date
                    </label>
                    <input
                        type="date"
                        id="date_from"
                        name="date_from"
                        value="{{ $filters['date_from'] ?? '' }}"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100"
                    >
                </div>

                <div>
                    <label for="date_to" class="mb-1.5 block text-sm font-medium text-slate-700">
                        To Date
                    </label>
                    <input
                        type="date"
                        id="date_to"
                        name="date_to"
                        value="{{ $filters['date_to'] ?? '' }}"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100"
                    >
                </div>

                <div>
                    <label for="department_id" class="mb-1.5 block text-sm font-medium text-slate-700">
                        Department
                    </label>
                    <select
                        id="department_id"
                        name="department_id"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100"
                    >
                        <option value="">All Available Departments</option>
                        @foreach($filterOptions['departments'] as $department)
                            <option
                                value="{{ $department->id }}"
                                @selected(($filters['department_id'] ?? '') == $department->id)
                            >
                                {{ $department->department_name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="request_type_id" class="mb-1.5 block text-sm font-medium text-slate-700">
                        Request Type
                    </label>
                    <select
                        id="request_type_id"
                        name="request_type_id"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100"
                    >
                        <option value="">All Available Types</option>
                        @foreach($filterOptions['request_types'] as $type)
                            <option
                                value="{{ $type->id }}"
                                @selected(($filters['request_type_id'] ?? '') == $type->id)
                            >
                                {{ $type->type_name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="status_id" class="mb-1.5 block text-sm font-medium text-slate-700">
                        Request Status
                    </label>
                    <select
                        id="status_id"
                        name="status_id"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100"
                    >
                        <option value="">All Available Statuses</option>
                        @foreach($filterOptions['statuses'] as $status)
                            <option
                                value="{{ $status->id }}"
                                @selected(($filters['status_id'] ?? '') == $status->id)
                            >
                                {{ $status->label }}
                            </option>
                        @endforeach
                    </select>
                </div>

            </div>

            <div class="mt-4 flex flex-wrap justify-end gap-2">
                <a
                    href="{{ route('reports.index') }}"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-50"
                >
                    Reset Filters
                </a>
                <button
                    type="submit"
                    class="rounded-lg bg-[#285CA3] px-5 py-2 text-sm font-semibold text-white transition hover:bg-[#142D4E]"
                >
                    Apply Filters
                </button>
            </div>
        </form>
    </div>

    @if($reportData['show_request_reports'])

        <div>
            <h2 class="mb-3 text-lg font-semibold text-[#142D4E]">Request Overview</h2>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">

                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Total Requests</p>
                    <p class="mt-2 text-3xl font-bold text-[#142D4E] tabular-nums">
                        {{ number_format($reportData['request_summary']['total'] ?? 0) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-400">Matching report filters</p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Pending Requests</p>
                    <p class="mt-2 text-3xl font-bold text-amber-600 tabular-nums">
                        {{ number_format($reportData['request_summary']['pending'] ?? 0) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-400">Awaiting processing</p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Approved</p>
                    <p class="mt-2 text-3xl font-bold text-emerald-600 tabular-nums">
                        {{ number_format($approvedTotal) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-400">Approved requests</p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Rejected</p>
                    <p class="mt-2 text-3xl font-bold text-red-600 tabular-nums">
                        {{ number_format($rejectedTotal) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-400">Rejected requests</p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Returned</p>
                    <p class="mt-2 text-3xl font-bold text-orange-600 tabular-nums">
                        {{ number_format($returnedTotal) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-400">Returned for revision</p>
                </div>

            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="mb-5">
                    <h2 class="text-base font-semibold text-[#142D4E]">Monthly Request Trend</h2>
                    <p class="mt-1 text-sm text-slate-500">Request submissions by month.</p>
                </div>

                @if($monthlyTrend->isNotEmpty())
                    <div class="space-y-4">
                        @foreach($monthlyTrend as $month)
                            <div>
                                <div class="mb-1.5 flex items-center justify-between text-sm">
                                    <span class="font-medium text-slate-600">
                                        {{ \Carbon\Carbon::createFromFormat('Y-m', $month['period'])->format('F Y') }}
                                    </span>
                                    <span class="font-semibold text-[#142D4E] tabular-nums">
                                        {{ number_format($month['total']) }}
                                    </span>
                                </div>
                                <div class="h-2.5 overflow-hidden rounded-full bg-slate-100">
                                    <div
                                        class="h-full rounded-full bg-[#285CA3]"
                                        style="width: {{ min(100, ($month['total'] / $maxMonthlyTotal) * 100) }}%"
                                    ></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-lg bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">
                        No monthly request data available for the selected filters.
                    </div>
                @endif
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="mb-5">
                    <h2 class="text-base font-semibold text-[#142D4E]">Request Status Breakdown</h2>
                    <p class="mt-1 text-sm text-slate-500">Distribution of requests by status.</p>
                </div>

                @if($statusTotals->isNotEmpty())
                    <div class="space-y-3">
                        @foreach($statusTotals as $status)
                            <div class="flex items-center justify-between border-b border-slate-100 pb-3 last:border-0">
                                <span class="text-sm text-slate-600">{{ $status['label'] }}</span>
                                <span class="rounded-lg bg-slate-100 px-3 py-1 text-sm font-semibold text-[#142D4E] tabular-nums">
                                    {{ number_format($status['total']) }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-lg bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">
                        No request status data available.
                    </div>
                @endif
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="mb-5">
                    <h2 class="text-base font-semibold text-[#142D4E]">Request Type Breakdown</h2>
                    <p class="mt-1 text-sm text-slate-500">Request volume by request type.</p>
                </div>

                @if(count($reportData['type_breakdown'] ?? []) > 0)
                    <div class="space-y-3">
                        @foreach($reportData['type_breakdown'] as $type)
                            <div class="flex items-center justify-between border-b border-slate-100 pb-3 last:border-0">
                                <span class="text-sm text-slate-600">{{ $type['label'] }}</span>
                                <span class="rounded-lg bg-blue-50 px-3 py-1 text-sm font-semibold text-[#285CA3] tabular-nums">
                                    {{ number_format($type['total']) }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-lg bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">
                        No request type data available.
                    </div>
                @endif
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="mb-5">
                    <h2 class="text-base font-semibold text-[#142D4E]">Approval Activity</h2>
                    <p class="mt-1 text-sm text-slate-500">Approval actions recorded for accessible requests.</p>
                </div>

                @if(count($reportData['approval_activity'] ?? []) > 0)
                    <div class="space-y-3">
                        @foreach($reportData['approval_activity'] as $activity)
                            <div class="flex items-center justify-between border-b border-slate-100 pb-3 last:border-0">
                                <span class="text-sm text-slate-600">{{ $activity['label'] }}</span>
                                <span class="rounded-lg bg-slate-100 px-3 py-1 text-sm font-semibold text-[#142D4E] tabular-nums">
                                    {{ number_format($activity['total']) }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-lg bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">
                        No approval activity available.
                    </div>
                @endif
            </div>

        </div>
    @endif

    @if($reportData['show_onboarding_reports'])
        <div>
            <div class="mb-3">
                <h2 class="text-lg font-semibold text-[#142D4E]">Employee Onboarding Overview</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Authorized employee onboarding and account activation summaries.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">

                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Total Employees</p>
                    <p class="mt-2 text-3xl font-bold text-[#142D4E] tabular-nums">
                        {{ number_format($reportData['onboarding']['total_employees'] ?? 0) }}
                    </p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Active Accounts</p>
                    <p class="mt-2 text-3xl font-bold text-emerald-600 tabular-nums">
                        {{ number_format($reportData['onboarding']['active_accounts'] ?? 0) }}
                    </p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Pending Activation</p>
                    <p class="mt-2 text-3xl font-bold text-amber-600 tabular-nums">
                        {{ number_format($reportData['onboarding']['pending_activation'] ?? 0) }}
                    </p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Invitations Sent</p>
                    <p class="mt-2 text-3xl font-bold text-[#285CA3] tabular-nums">
                        {{ number_format($reportData['onboarding']['invitations_sent'] ?? 0) }}
                    </p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Pending Invitations</p>
                    <p class="mt-2 text-3xl font-bold text-orange-600 tabular-nums">
                        {{ number_format($reportData['onboarding']['pending_invitations'] ?? 0) }}
                    </p>
                </div>

            </div>
        </div>
    @endif

    @if(!$reportData['show_request_reports'] && !$reportData['show_onboarding_reports'])
        <div class="rounded-xl border border-slate-200 bg-white px-6 py-12 text-center shadow-sm">
            <div class="mb-3 text-3xl text-slate-300">
                <i class="fas fa-chart-bar"></i>
            </div>
            <h2 class="font-semibold text-[#142D4E]">No Report Sections Available</h2>
            <p class="mt-1 text-sm text-slate-500">
                Your current permissions do not provide access to these report categories.
            </p>
        </div>
    @endif

</div>
@endsection
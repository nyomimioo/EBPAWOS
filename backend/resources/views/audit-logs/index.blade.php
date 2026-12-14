@extends('layouts.app')

@section('title', 'Audit Trail | EBPAWOS')
@section('page-heading', 'Audit Trail')
@section('page-description', 'Review system activities and maintain an accountable activity history.')

@section('content')
@php
    $moduleLabels = [
        'RBAC' => 'Roles & Access Control',
        'ORGANIZATION' => 'Organization Management',
        'MASTER_DATA' => 'Master Data Management',
        'WORKFLOW' => 'Approval Workflow Management',
        'Workflow Version Management' => 'Workflow Version Management',
    ];
@endphp
<div class="space-y-5">

    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">Audit Logs</h1>
            <p class="mt-1 text-sm text-slate-500">
                View recorded activities across the EBPAWOS platform.
            </p>
        </div>

        <span class="inline-flex w-fit items-center gap-2 rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-[#285CA3]">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
            </svg>
            Read Only
        </span>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="mb-4">
            <h2 class="font-semibold text-[#142D4E]">Filter Audit Records</h2>
            <p class="mt-1 text-xs text-slate-500">
                Search activities or narrow the results using the available filters.
            </p>
        </div>

        <form method="GET" action="{{ route('audit-logs.index') }}" class="space-y-4">

            <div>
                <label for="search" class="mb-1.5 block text-xs font-semibold text-slate-600">
                    Search
                </label>
                <div class="relative">
                    <svg class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="7" />
                        <path stroke-linecap="round" d="m16 16 4 4" />
                    </svg>
                    <input
                        id="search"
                        type="text"
                        name="search"
                        value="{{ $filters['search'] }}"
                        maxlength="255"
                        placeholder="Search actor, employee number, action, description, target or IP address..."
                        class="w-full rounded-lg border border-slate-300 py-2.5 pl-10 pr-3 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">

                <div>
                    <label for="module" class="mb-1.5 block text-xs font-semibold text-slate-600">
                        Module
                    </label>
                    <select
                        id="module"
                        name="module"
                        onchange="this.form.elements['action'].value = ''; this.form.submit();"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                        <option value="">All Modules</option>
                        @foreach($modules as $module)
                        <option value="{{ $module }}" @selected($filters['module'] === $module)>
                            {{ $moduleLabels[$module] ?? ucwords(strtolower(str_replace('_', ' ', $module))) }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="action" class="mb-1.5 block text-xs font-semibold text-slate-600">
                        Action
                    </label>
                    <select
                        id="action"
                        name="action"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                        <option value="">All Actions</option>
                        @foreach($actions as $action)
                        <option value="{{ ucwords(strtolower(str_replace('_', ' ', $action))) }}" @selected($filters['action'] === $action)>
                            {{ ucwords(strtolower(str_replace('_', ' ', $action))) }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="date_from" class="mb-1.5 block text-xs font-semibold text-slate-600">
                        Date From
                    </label>
                    <input
                        id="date_from"
                        type="date"
                        name="date_from"
                        value="{{ $filters['date_from'] }}"
                        max="{{ $filters['date_to'] ?: '' }}"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                </div>

                <div>
                    <label for="date_to" class="mb-1.5 block text-xs font-semibold text-slate-600">
                        Date To
                    </label>
                    <input
                        id="date_to"
                        type="date"
                        name="date_to"
                        value="{{ $filters['date_to'] }}"
                        min="{{ $filters['date_from'] ?: '' }}"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                </div>

            </div>

            <div class="flex flex-col gap-2 border-t border-slate-100 pt-3 sm:flex-row sm:items-center">
                <button type="submit"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="7" />
                        <path stroke-linecap="round" d="m16 16 4 4" />
                    </svg>
                    Apply Filters
                </button>

                @if(collect($filters)->contains(fn ($value) => $value !== ''))
                <a href="{{ route('audit-logs.index') }}"
                    class="rounded-lg border border-slate-300 px-5 py-2.5 text-center text-sm font-medium text-slate-600 transition hover:bg-slate-50">
                    Clear Filters
                </a>
                @endif
            </div>

        </form>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">

        <div class="flex flex-col justify-between gap-2 border-b border-slate-200 px-5 py-4 sm:flex-row sm:items-center">
            <div>
                <h2 class="font-semibold text-[#142D4E]">Activity History</h2>
                <p class="mt-1 text-xs text-slate-500">
                    {{ number_format($auditLogs->total()) }} record(s) found
                </p>
            </div>

            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                Latest Activities First
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[1250px] text-left text-sm">

                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Actor</th>
                        <th class="px-5 py-3 font-semibold">Action</th>
                        <th class="px-5 py-3 font-semibold">Module</th>
                        <th class="px-5 py-3 font-semibold">Description</th>
                        <th class="px-5 py-3 font-semibold">Target</th>
                        <th class="px-5 py-3 font-semibold">IP Address</th>
                        <th class="px-5 py-3 font-semibold">Timestamp</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100">

                    @forelse($auditLogs as $auditLog)
                    <tr class="align-top transition hover:bg-slate-50/70">

                        <td class="px-5 py-4">
                            @if($auditLog->user)
                            <div class="font-semibold text-slate-800">
                                {{ $auditLog->user->name }}
                            </div>
                            <div class="mt-1 text-xs text-slate-500">
                                {{ $auditLog->user->employee_number ?: $auditLog->user->company_email ?: 'Employee' }}
                            </div>
                            @else
                            <span class="text-sm font-medium text-slate-500">
                                Unattributed
                            </span>
                            @endif
                        </td>

                        <td class="px-5 py-4">
                            <span class="inline-flex rounded-md bg-blue-50 px-2.5 py-1 text-xs font-semibold text-[#285CA3]">
                                {{ $auditLog->action }}
                            </span>
                        </td>

                        <td class="px-5 py-4">
                            <span class="font-medium text-slate-700">
                                {{ $moduleLabels[$auditLog->module] ?? ucwords(strtolower(str_replace('_', ' ', $auditLog->module))) }}
                            </span>
                        </td>

                        <td class="max-w-sm px-5 py-4 text-slate-600">
                            <div class="whitespace-normal break-words">
                                {{ $auditLog->description ?: '—' }}
                            </div>
                        </td>

                        <td class="px-5 py-4">
                            @if($auditLog->target_type || $auditLog->target_id)
                            <div class="font-medium text-slate-700">
                                {{ $auditLog->target_type ? class_basename($auditLog->target_type) : 'Record' }}
                            </div>
                            @if($auditLog->target_id)
                            <div class="mt-1 text-xs text-slate-500">
                                ID: {{ $auditLog->target_id }}
                            </div>
                            @endif
                            @else
                            <span class="text-slate-400">—</span>
                            @endif
                        </td>

                        <td class="px-5 py-4">
                            <span class="font-mono text-xs text-slate-600">
                                {{ $auditLog->ip_address ?: '—' }}
                            </span>
                        </td>

                        <td class="whitespace-nowrap px-5 py-4">
                            <div class="font-medium text-slate-700">
                                {{ $auditLog->created_at?->format('d M Y') ?? '—' }}
                            </div>
                            <div class="mt-1 text-xs text-slate-500">
                                {{ $auditLog->created_at?->format('h:i:s A') ?? '' }}
                            </div>
                        </td>

                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-5 py-14 text-center">
                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                            </div>

                            <h3 class="mt-3 font-semibold text-slate-700">
                                No audit records found
                            </h3>

                            <p class="mt-1 text-sm text-slate-500">
                                @if(collect($filters)->contains(fn ($value) => $value !== ''))
                                    Try adjusting or clearing your filters.
                                @else
                                    System activities will appear here when audit events are recorded.
                                @endif
                            </p>

                            @if(collect($filters)->contains(fn ($value) => $value !== ''))
                            <a href="{{ route('audit-logs.index') }}"
                                class="mt-4 inline-flex rounded-lg bg-[#142D4E] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                                Clear Filters
                            </a>
                            @endif
                        </td>
                    </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        @if($auditLogs->hasPages())
        <div class="border-t border-slate-100 px-5 py-4">
            {{ $auditLogs->links() }}
        </div>
        @endif

        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
            Audit records are retained as historical evidence. This page is read-only; editing and deletion are not available.
        </div>

    </div>
</div>
@endsection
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

    <x-filters.form action="{{ route('audit-logs.index') }}" class="flex flex-col gap-3 lg:flex-row lg:flex-wrap">
        <x-filters.search
            :value="$filters['search']"
            placeholder="Search actor, action, description, target, or IP address..." />
        <x-filters.select
            name="module"
            label="Module"
            all-label="All Modules"
            :options="collect($modules)->map(fn ($module) => ['id' => $module, 'label' => $moduleLabels[$module] ?? ucwords(strtolower(str_replace('_', ' ', $module)))])"
            :value="$filters['module']"
            onchange="this.form.elements['action'].value = ''; this.form.submit();" />
        <x-filters.select
            name="action"
            label="Action"
            all-label="All Actions"
            :options="collect($actions)->map(fn ($action) => ['id' => $action, 'label' => ucwords(strtolower(str_replace('_', ' ', $action)))])"
            :value="$filters['action']" />
        <x-filters.select
            name="actor_id"
            label="Actor"
            all-label="All Actors"
            option-label="name"
            :options="$actors"
            :value="$filters['actor_id']" />
        <x-filters.date-range
            :from="$filters['date_from']"
            :to="$filters['date_to']" />
        <x-filters.select
            name="sort_by"
            label="Sort By"
            all-label="Default Sort"
            :options="[
                ['id' => 'created_at', 'label' => 'Timestamp'],
                ['id' => 'action', 'label' => 'Action'],
                ['id' => 'module', 'label' => 'Module'],
            ]"
            :value="$filters['sort_by']" />
        <x-filters.select
            name="sort_direction"
            label="Direction"
            all-label="Default Direction"
            :options="[['id' => 'asc', 'label' => 'Ascending'], ['id' => 'desc', 'label' => 'Descending']]"
            :value="$filters['sort_direction']" />
        <x-filters.page-size :value="$filters['per_page']" />
        <div class="flex items-end gap-2">
            <x-filters.apply>Apply Filters</x-filters.apply>
            <x-filters.reset
                href="{{ route('audit-logs.index') }}"
                :active="count($activeFilterLabels) > 0">Clear</x-filters.reset>
        </div>
    </x-filters.form>
    <x-filters.active :filters="$activeFilterLabels" />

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
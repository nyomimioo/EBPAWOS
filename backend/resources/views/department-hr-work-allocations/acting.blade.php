@extends('layouts.app')

@section('title', 'Acting Officer Assignments | EBPAWOS')
@section('page-heading', 'Acting Officer Assignments')
@section('page-description', 'Temporarily delegate an exact Officer responsibility and Request Type scope from an active Primary to its eligible Backup.')

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    @if($errors->any())
    <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc space-y-1 pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    <nav aria-label="Officer assignment sections" class="flex flex-wrap gap-2">
        <a href="{{ route('department-hr-work-allocations.primary') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700">Primary Officers</a>
        <a href="{{ route('department-hr-work-allocations.backups') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700">Backup Officers</a>
        <a href="{{ route('department-hr-work-allocations.acting') }}" class="rounded-lg bg-[#142D4E] px-3 py-2 text-sm font-semibold text-white">Acting Officers</a>
        <a href="{{ route('department-hr-work-allocations.history') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700">Assignment History</a>
    </nav>

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-lg font-semibold text-[#142D4E]">Create Acting Assignment</h2>
        <p class="mt-1 text-sm text-slate-500">The Acting Backup must be linked to the active Primary for the selected department, responsibility, and Request Type.</p>
        <form method="POST" action="{{ route('department-hr-work-allocations.acting.save') }}" class="mt-5 space-y-4">
            @csrf
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <div>
                    <label for="primary_allocation_id" class="mb-1 block text-sm font-semibold text-slate-700">Primary Officer</label>
                    <select id="primary_allocation_id" name="primary_allocation_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                        <option value="">Select Primary</option>
                        @foreach($primaryAllocations as $allocation)
                        <option value="{{ $allocation->id }}" data-responsibility-id="{{ $allocation->responsibility_id }}" @selected((string) old('primary_allocation_id') === (string) $allocation->id)>
                            {{ $allocation->officer?->name }} — {{ $allocation->responsibility?->name }}
                        </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="acting_scope_id" class="mb-1 block text-sm font-semibold text-slate-700">Department + Request Type Scope</label>
                    <select id="acting_scope_id" name="acting_scope_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                        <option value="">Select Primary first</option>
                        @foreach($scopes as $scope)
                        <option value="{{ $scope->id }}" data-primary-allocation-id="{{ $scope->allocation_id }}"
                            data-scope-key="{{ $scope->department_id }}:{{ $scope->request_type_id }}"
                            @selected((string) old('acting_scope_id') === (string) $scope->id)>
                            {{ $scope->department?->department_name }} — {{ $scope->requestType?->type_name }}
                        </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="backup_allocation_id" class="mb-1 block text-sm font-semibold text-slate-700">Linked Backup Officer</label>
                    <select id="backup_allocation_id" name="backup_allocation_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                        <option value="">Select matching Backup</option>
                        @foreach($backupAllocations as $allocation)
                        <option value="{{ $allocation->id }}"
                            data-responsibility-id="{{ $allocation->responsibility_id }}"
                            data-scope-keys="{{ $allocation->scopes->map(fn ($scope) => $scope->department_id.':'.$scope->request_type_id)->implode(',') }}"
                            @selected((string) old('backup_allocation_id') === (string) $allocation->id)>
                            {{ $allocation->officer?->name }} — {{ $allocation->responsibility?->name }}
                        </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="effective_start_at" class="mb-1 block text-sm font-semibold text-slate-700">Effective Start</label>
                    <input id="effective_start_at" name="effective_start_at" type="datetime-local" value="{{ old('effective_start_at') }}" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                </div>
                <div>
                    <label for="effective_end_at" class="mb-1 block text-sm font-semibold text-slate-700">Effective End</label>
                    <input id="effective_end_at" name="effective_end_at" type="datetime-local" value="{{ old('effective_end_at') }}" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                </div>
                <div>
                    <label for="reason" class="mb-1 block text-sm font-semibold text-slate-700">Reason</label>
                    <input id="reason" name="reason" value="{{ old('reason') }}" required maxlength="2000" class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                </div>
            </div>
            <div class="flex justify-end">
                <button class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#285CA3]">Create Acting Assignment</button>
            </div>
        </form>
    </section>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">Acting Assignments</h2>
            <p class="mt-1 text-xs text-slate-500">{{ $assignments->total() }} matching assignment(s)</p>
        </div>
        <form method="GET" action="{{ route('department-hr-work-allocations.acting') }}" class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 xl:grid-cols-5">
            <input name="search" value="{{ request('search') }}" placeholder="Search primary or backup" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm xl:col-span-2">
            <select name="department_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All authorized departments</option>
                @foreach($departments as $department)
                <option value="{{ $department->id }}" @selected((string) request('department_id') === (string) $department->id)>{{ $department->department_name }}</option>
                @endforeach
            </select>
            <select name="request_type_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All Request Types</option>
                @foreach($requestTypes as $requestType)
                <option value="{{ $requestType->id }}" @selected((string) request('request_type_id') === (string) $requestType->id)>{{ $requestType->type_name }}</option>
                @endforeach
            </select>
            <select name="status" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All statuses</option>
                <option value="ACTIVE" @selected(request('status') === 'ACTIVE')>Active</option>
                <option value="INACTIVE" @selected(request('status') === 'INACTIVE')>Inactive</option>
            </select>
            <button class="min-h-10 rounded-lg bg-[#142D4E] px-4 text-sm font-semibold text-white">Filter</button>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-[1100px] w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Department / Request Type</th>
                        <th class="px-4 py-3">Primary</th>
                        <th class="px-4 py-3">Acting Backup</th>
                        <th class="px-4 py-3">Responsibility</th>
                        <th class="px-4 py-3">Effective Period</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Assigned By</th>
                        <th class="px-4 py-3">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($assignments as $assignment)
                    @php
                        $statusCode = $assignment->status?->value_code;
                        $statusLabel = $assignment->revoked_at || $statusCode !== 'ACTIVE'
                            ? 'Inactive'
                            : ($assignment->effective_start_at?->isFuture()
                                ? 'Scheduled'
                                : ($assignment->effective_end_at && $assignment->effective_end_at->lte(now())
                                    ? 'Expired'
                                    : 'Active'));
                    @endphp
                    <tr class="align-top hover:bg-slate-50">
                        <td class="px-4 py-3">
                            {{ $assignment->actingScope?->department?->department_name }}<br>
                            <span class="text-xs text-slate-500">{{ $assignment->actingScope?->requestType?->type_name }}</span>
                        </td>
                        <td class="px-4 py-3">{{ $assignment->primaryAllocation?->officer?->name }}</td>
                        <td class="px-4 py-3 font-semibold">{{ $assignment->backupAllocation?->officer?->name }}</td>
                        <td class="px-4 py-3">{{ $assignment->primaryAllocation?->responsibility?->name }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            {{ $assignment->effective_start_at?->format('d M Y H:i') }}
                            <span class="text-slate-400">to</span>
                            {{ $assignment->effective_end_at?->format('d M Y H:i') }}
                        </td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusLabel === 'Active' ? 'bg-green-50 text-green-700' : ($statusLabel === 'Scheduled' ? 'bg-blue-50 text-blue-700' : 'bg-slate-100 text-slate-600') }}">{{ $statusLabel }}</span>
                        </td>
                        <td class="px-4 py-3">{{ $assignment->assignedBy?->name ?? 'Unknown' }}</td>
                        <td class="px-4 py-3">
                            @if(!$assignment->revoked_at && in_array($statusLabel, ['Active', 'Scheduled'], true))
                            <x-table.actions :label="'Actions for '.$assignment->backupAllocation?->officer?->name">
                                <form method="POST" action="{{ route('department-hr-work-allocations.acting.revoke', $assignment) }}"
                                    class="flex min-w-40 flex-col gap-2" data-confirm-message="{{ __('Revoke this Acting Officer assignment?') }}">
                                    @csrf
                                    <input name="reason" required maxlength="2000" placeholder="Revocation reason" class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                                    <button class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-700">Revoke</button>
                                </form>
                            </x-table.actions>
                            @else
                            <span class="text-xs text-slate-400">No actions</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-5 py-10 text-center text-sm text-slate-500">No Acting Officer assignments match these filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-4">{{ $assignments->links() }}</div>
    </section>
</div>

<script>
    (() => {
        const primarySelect = document.getElementById('primary_allocation_id');
        const scopeSelect = document.getElementById('acting_scope_id');
        const backupSelect = document.getElementById('backup_allocation_id');
        if (!primarySelect || !scopeSelect || !backupSelect) return;

        const updateMatchingOptions = () => {
            const primary = primarySelect.selectedOptions[0];
            const responsibilityId = primary?.dataset.responsibilityId || '';
            let selectedScopeKey = '';

            Array.from(scopeSelect.options).forEach((option) => {
                if (!option.value) return;
                const matches = option.dataset.primaryAllocationId === primarySelect.value;
                option.hidden = !matches;
                option.disabled = !matches;
                if (matches && option.selected) selectedScopeKey = option.dataset.scopeKey || '';
                if (!matches && option.selected) option.selected = false;
            });

            Array.from(backupSelect.options).forEach((option) => {
                if (!option.value) return;
                const scopeKeys = (option.dataset.scopeKeys || '').split(',').filter(Boolean);
                const matches = !!responsibilityId
                    && option.dataset.responsibilityId === responsibilityId
                    && !!selectedScopeKey
                    && scopeKeys.includes(selectedScopeKey);
                option.hidden = !matches;
                option.disabled = !matches;
                if (!matches && option.selected) option.selected = false;
            });
        };

        primarySelect.addEventListener('change', updateMatchingOptions);
        scopeSelect.addEventListener('change', updateMatchingOptions);
        updateMatchingOptions();
    })();
</script>
@endsection

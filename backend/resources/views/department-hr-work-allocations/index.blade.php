@extends('layouts.app')

@php
    $isPrimaryPage = $designation === 'PRIMARY';
    $pageTitle = $isPrimaryPage ? 'Primary Officer Assignments' : 'Backup Officer Assignments';
    $listRoute = $isPrimaryPage
        ? 'department-hr-work-allocations.primary'
        : 'department-hr-work-allocations.backups';
    $selectedRequestTypeIds = collect(old(
        'request_type_ids',
        $editingAllocation?->scopes->pluck('request_type_id')->all() ?? $prefilledRequestTypeIds
    ))->map('strval')->all();
@endphp

@section('title', $pageTitle.' | EBPAWOS')
@section('page-heading', $pageTitle)
@section('page-description', 'Manage the Primary and Backup Officer role configured for departments where you currently hold Manager authority.')

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    <div class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
        Each department can assign only its configured Officer role. Employee Registration authority is managed separately.
    </div>
    @if($errors->any())
    <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc space-y-1 pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    <nav aria-label="Officer assignment sections" class="flex flex-wrap gap-2">
        <a href="{{ route('department-hr-work-allocations.primary') }}"
            class="rounded-lg px-3 py-2 text-sm font-semibold {{ $isPrimaryPage ? 'bg-[#142D4E] text-white' : 'border border-slate-300 bg-white text-slate-700' }}">
            Primary Officers
        </a>
        <a href="{{ route('department-hr-work-allocations.backups') }}"
            class="rounded-lg px-3 py-2 text-sm font-semibold {{ !$isPrimaryPage ? 'bg-[#142D4E] text-white' : 'border border-slate-300 bg-white text-slate-700' }}">
            Backup Officers
        </a>
        <a href="{{ route('department-hr-work-allocations.acting') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700">Acting Officers</a>
        <a href="{{ route('department-hr-work-allocations.history') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700">Assignment History</a>
    </nav>

    @if($editingAllocation)
    <div class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
        Replacing this allocation creates a dated record and preserves existing pending task assignments.
    </div>
    @endif

    @if($assignableDepartments->isEmpty())
    <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
        No Officer Role is configured for your authorized departments. Ask a System Administrator to map an Officer Role in Department settings.
    </p>
    @else
    <form method="POST" action="{{ route('department-hr-work-allocations.save') }}" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        @csrf
        @if($editingAllocation)
            <input type="hidden" name="allocation_id" value="{{ $editingAllocation->id }}">
        @endif
        <input type="hidden" name="designation" value="{{ $designation }}">

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div>
                <label for="department_id" class="mb-1 block text-sm font-semibold text-slate-700">Department</label>
                <select id="department_id" name="department_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="">Select department and Officer Role</option>
                    @foreach($assignableDepartments as $department)
                    <option value="{{ $department->id }}" data-officer-role-id="{{ $department->officer_role_id }}" @selected((string) old('department_id', $selectedDepartmentId ?? '') === (string) $department->id)>
                        {{ $department->department_name }} — {{ $department->officerRole?->role_name }}
                    </option>
                    @endforeach
                </select>
                @error('department_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="officer_user_id" class="mb-1 block text-sm font-semibold text-slate-700">Active Officer</label>
                <select id="officer_user_id" name="officer_user_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="">Select Officer</option>
                    @foreach($officers as $officer)
                    <option value="{{ $officer->id }}" data-officer-role-ids="{{ $officer->roles->pluck('id')->implode(',') }}" @selected((string) old('officer_user_id', $editingAllocation?->officer_user_id ?? '') === (string) $officer->id)>{{ $officer->name }}{{ $officer->employee_number ? ' ('.$officer->employee_number.')' : '' }}</option>
                    @endforeach
                </select>
                @error('officer_user_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="responsibility_id" class="mb-1 block text-sm font-semibold text-slate-700">Officer Responsibility</label>
                <select id="responsibility_id" name="responsibility_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="">Select responsibility</option>
                    @foreach($responsibilities as $responsibility)
                    <option value="{{ $responsibility->id }}" data-officer-role-id="{{ $responsibility->officer_role_id }}" @selected((string) old('responsibility_id', $editingAllocation?->responsibility_id ?? $prefilledResponsibilityId ?? '') === (string) $responsibility->id)>{{ $responsibility->name }} — {{ $responsibility->officerRole?->role_name }}</option>
                    @endforeach
                </select>
                @error('responsibility_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="request_type_ids" class="mb-1 block text-sm font-semibold text-slate-700">Covered Request Types</label>
                <select id="request_type_ids" name="request_type_ids[]" multiple size="4" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach($requestTypes as $requestType)
                    <option value="{{ $requestType->id }}" @selected(in_array((string) $requestType->id, $selectedRequestTypeIds, true))>{{ $requestType->type_name }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">Only Request Types configured for the selected responsibility are available.</p>
                @error('request_type_ids')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="effective_start_at" class="mb-1 block text-sm font-semibold text-slate-700">Effective Start</label>
                <input id="effective_start_at" name="effective_start_at" type="datetime-local" required
                    value="{{ old('effective_start_at', $editingAllocation?->effective_start_at?->format('Y-m-d\TH:i') ?? '') }}"
                    class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                @error('effective_start_at')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="effective_end_at" class="mb-1 block text-sm font-semibold text-slate-700">Effective End</label>
                <input id="effective_end_at" name="effective_end_at" type="datetime-local"
                    value="{{ old('effective_end_at', $editingAllocation?->effective_end_at?->format('Y-m-d\TH:i') ?? '') }}"
                    class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                @error('effective_end_at')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="md:col-span-2 xl:col-span-3">
                <label for="reason" class="mb-1 block text-sm font-semibold text-slate-700">Reason</label>
                <textarea id="reason" name="reason" rows="2" maxlength="2000" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('reason', $editingAllocation?->reason ?? '') }}</textarea>
                @error('reason')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="mt-5 flex flex-wrap justify-end gap-3">
            @if($editingAllocation)
            <a href="{{ route($listRoute) }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700">Cancel</a>
            @endif
            <button type="submit" class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#285CA3]">
                {{ $editingAllocation ? 'Replace Allocation' : 'Save '.($isPrimaryPage ? 'Primary' : 'Backup').' Allocation' }}
            </button>
        </div>
    </form>
    @endif

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">{{ $pageTitle }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ $allocations->total() }} matching allocation(s)</p>
        </div>

        <form method="GET" action="{{ route($listRoute) }}" class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 xl:grid-cols-6">
            <input name="search" value="{{ request('search') }}" placeholder="Search officer or responsibility" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm xl:col-span-2">
            <select name="department_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All authorized departments</option>
                @foreach($departments as $department)
                <option value="{{ $department->id }}" @selected((string) request('department_id') === (string) $department->id)>{{ $department->department_name }}</option>
                @endforeach
            </select>
            <select name="officer_user_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All Officers</option>
                @foreach($officers as $officer)
                <option value="{{ $officer->id }}" @selected((string) request('officer_user_id') === (string) $officer->id)>{{ $officer->name }}</option>
                @endforeach
            </select>
            <select name="responsibility_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All responsibilities</option>
                @foreach($responsibilities as $responsibility)
                <option value="{{ $responsibility->id }}" @selected((string) request('responsibility_id') === (string) $responsibility->id)>{{ $responsibility->name }}</option>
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
            <button class="min-h-10 rounded-lg bg-[#142D4E] px-4 text-sm font-semibold text-white">Search</button>
            @if(request()->query())
            <a href="{{ route($listRoute) }}" class="min-h-10 rounded-lg border border-slate-300 px-4 py-2 text-center text-sm font-semibold text-slate-700">Clear</a>
            @endif
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-[1150px] w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Department</th>
                        <th class="px-4 py-3">Officer</th>
                        <th class="px-4 py-3">Responsibility / Role</th>
                        <th class="px-4 py-3">Request Type</th>
                        <th class="px-4 py-3">Allocation</th>
                        <th class="px-4 py-3">Effective Period</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Assigned By</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($allocations as $allocation)
                    @php
                        $statusCode = $allocation->status?->value_code;
                        $displayStatus = $allocation->revoked_at || $statusCode !== 'ACTIVE'
                            ? 'Inactive'
                            : ($allocation->effective_start_at?->isFuture()
                                ? 'Scheduled'
                                : ($allocation->effective_end_at && $allocation->effective_end_at->lte(now())
                                    ? 'Expired'
                                    : 'Active'));
                        $canManageAllocation = $allocation->scopes_count === $allocation->scopes->count()
                            && $allocation->scopes->pluck('department_id')->unique()->count() === 1;
                    @endphp
                    @foreach($allocation->scopes as $scope)
                    <tr class="align-top hover:bg-slate-50">
                        <td class="px-4 py-3">{{ $scope->department?->department_name }}</td>
                        <td class="px-4 py-3 font-semibold text-slate-800">{{ $allocation->officer?->name }}</td>
                        <td class="px-4 py-3">{{ $allocation->responsibility?->name }}<span class="block text-xs text-slate-500">{{ $allocation->responsibility?->officerRole?->role_name }}</span></td>
                        <td class="px-4 py-3">{{ $scope->requestType?->type_name }}</td>
                        <td class="px-4 py-3">{{ $designation === 'PRIMARY' ? 'Primary' : 'Backup' }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            {{ $allocation->effective_start_at?->format('d M Y H:i') }}
                            <span class="text-slate-400">to</span>
                            {{ $allocation->effective_end_at?->format('d M Y H:i') ?? 'No end date' }}
                        </td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $displayStatus === 'Active' ? 'bg-green-50 text-green-700' : ($displayStatus === 'Scheduled' ? 'bg-blue-50 text-blue-700' : 'bg-slate-100 text-slate-600') }}">{{ $displayStatus }}</span>
                        </td>
                        <td class="px-4 py-3">{{ $allocation->assignedBy?->name ?? 'Unknown' }}</td>
                        <td class="px-4 py-3">
                            @if($canManageAllocation && !$allocation->revoked_at)
                            <x-table.actions :label="'Actions for '.$allocation->officer?->name">
                                <a href="{{ route($listRoute, array_merge(request()->query(), ['edit' => $allocation->id])) }}" class="font-semibold text-[#285CA3] hover:underline">Replace</a>
                                <form method="POST" action="{{ route('department-hr-work-allocations.revoke', $allocation) }}"
                                    class="flex flex-col gap-2" data-confirm-message="{{ __('Revoke this Officer allocation? Provide a reason to continue.') }}">
                                    @csrf
                                    <input name="reason" required maxlength="2000" placeholder="Revocation reason" class="min-w-40 rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                                    <button class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-700">Revoke</button>
                                </form>
                            </x-table.actions>
                            @elseif(!$canManageAllocation)
                            <span class="text-xs text-slate-500">Read-only multi-department allocation</span>
                            @else
                            <span class="text-xs text-slate-400">No actions</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                @empty
                    <tr><td colspan="9" class="px-5 py-10 text-center text-sm text-slate-500">No Officer allocations match these filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-4">{{ $allocations->links() }}</div>
    </section>
</div>

<script>
    (() => {
        const departmentSelect = document.getElementById('department_id');
        const responsibilitySelect = document.getElementById('responsibility_id');
        const requestTypeSelect = document.getElementById('request_type_ids');
        const officerSelect = document.getElementById('officer_user_id');
        if (!departmentSelect || !responsibilitySelect || !requestTypeSelect || !officerSelect) return;

        const requestTypeIdsByResponsibility = @json($requestTypeIdsByResponsibility);
        const updateOfficerRoleOptions = () => {
            const roleId = departmentSelect.selectedOptions[0]?.dataset.officerRoleId || '';
            [responsibilitySelect, officerSelect].forEach((select) => {
                Array.from(select.options).forEach((option) => {
                    if (!option.value) return;
                    const roleIds = (option.dataset.officerRoleIds || option.dataset.officerRoleId || '')
                        .split(',')
                        .filter(Boolean);
                    const matches = !!roleId && roleIds.includes(roleId);
                    option.hidden = !matches;
                    option.disabled = !matches;
                    if (!matches && option.selected) option.selected = false;
                });
            });
        };
        const updateRequestTypeOptions = () => {
            if (!responsibilitySelect.value) {
                Array.from(requestTypeSelect.options).forEach((option) => {
                    option.hidden = false;
                    option.disabled = false;
                });
                return;
            }
            const allowedIds = new Set(
                (requestTypeIdsByResponsibility[responsibilitySelect.value] || []).map(Number)
            );
            Array.from(requestTypeSelect.options).forEach((option) => {
                const allowed = allowedIds.has(Number(option.value));
                option.hidden = !allowed;
                option.disabled = !allowed;
                if (!allowed) option.selected = false;
            });
        };

        responsibilitySelect.addEventListener('change', updateRequestTypeOptions);
        departmentSelect.addEventListener('change', updateOfficerRoleOptions);
        updateOfficerRoleOptions();
        updateRequestTypeOptions();
    })();
</script>
@endsection

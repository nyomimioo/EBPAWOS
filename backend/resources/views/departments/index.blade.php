@extends('layouts.app')

@section('title', 'Department Management | EBPAWOS')
@section('page-heading', 'Department Management')
@section('page-description', 'Manage company departments and organizational structure.')

@section('content')
<div class="space-y-5">


    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <p class="font-semibold">Unable to complete the department action.</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">Departments</h1>
            <p class="mt-1 text-sm text-slate-500">View and manage your organization's departments.</p>
        </div>

        @if(auth()->user()->hasPermission('departments.create'))
        <a href="{{ route('departments.create') }}"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-[#142D4E] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
            </svg>
            Add Department
        </a>
        @endif
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <form method="GET" action="{{ route('departments.index') }}" class="flex flex-col gap-3 lg:flex-row">
            <input type="text" name="search" value="{{ $filters['search'] ?? '' }}"
                placeholder="Search department name or description..."
                class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">

            <select name="status"
                class="rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                <option value="">All Statuses</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
                <option value="merged" @selected(($filters['status'] ?? '') === 'merged')>Merged</option>
            </select>

            <select name="primary_manager_id"
                class="rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                <option value="">All Managers</option>
                @foreach($managerOptions as $manager)
                    <option value="{{ $manager->id }}" @selected((string) ($filters['primary_manager_id'] ?? '') === (string) $manager->id)>
                        {{ $manager->name }}
                    </option>
                @endforeach
            </select>

            <button type="submit"
                class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                Search
            </button>

            @if(($filters['search'] ?? '') !== '' || ($filters['status'] ?? '') !== '' || ($filters['primary_manager_id'] ?? '') !== '')
            <a href="{{ route('departments.index') }}"
                class="rounded-lg border border-slate-300 px-5 py-2.5 text-center text-sm font-medium text-slate-600 transition hover:bg-slate-50">
                Clear
            </a>
            @endif
        </form>
    </div>

    @if(auth()->user()->hasPermission('departments.merge'))
    <details class="rounded-xl border border-purple-200 bg-purple-50 p-4">
        <summary class="cursor-pointer font-semibold text-purple-900">Merge Departments</summary>
        <p class="mt-2 text-sm text-purple-800">
            Select at least two active departments. A new department will be created and the original departments can be restored later.
        </p>
        <form method="POST"
            action="{{ route('departments.merge') }}"
            class="mt-4 grid gap-4 md:grid-cols-2"
            data-confirm-message="{{ __('Create a new department and merge the selected departments into it? You can separate it later to restore the original departments.') }}">
            @csrf
            <fieldset class="rounded-lg border border-purple-200 bg-white p-3 md:row-span-3">
                <legend class="px-1 text-sm font-medium text-slate-700">Departments to merge</legend>
                <div class="max-h-56 space-y-2 overflow-y-auto">
                    @foreach($mergeCandidates as $candidate)
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="department_ids[]" value="{{ $candidate->id }}"
                            @checked(in_array($candidate->id, old('department_ids', [])))
                            class="rounded border-slate-300 text-purple-700 focus:ring-purple-500">
                        <span>{{ $candidate->department_name }}</span>
                    </label>
                    @endforeach
                    @if($mergeCandidates->count() < 2)
                    <p class="text-xs text-slate-500">At least two active departments are needed.</p>
                    @endif
                </div>
            </fieldset>

            <div>
                <label for="merge-department-name" class="block text-sm font-medium text-slate-700">New department name</label>
                <input id="merge-department-name" name="department_name" required maxlength="150"
                    value="{{ old('department_name') }}"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-purple-500 focus:ring-purple-100">
            </div>

            <div>
                <label for="merge-description" class="block text-sm font-medium text-slate-700">Description</label>
                <textarea id="merge-description" name="description" rows="2" maxlength="1000"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-purple-500 focus:ring-purple-100">{{ old('description') }}</textarea>
            </div>

            <div>
                <label for="merge-officer-role" class="block text-sm font-medium text-slate-700">Department Officer Role</label>
                <select id="merge-officer-role" name="officer_role_id"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-purple-500 focus:ring-purple-100">
                    <option value="">Not configured</option>
                    @foreach($officerRoles as $role)
                    <option value="{{ $role->id }}" @selected(old('officer_role_id') == $role->id)>{{ $role->role_name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="merge-primary-manager" class="block text-sm font-medium text-slate-700">Primary manager</label>
                <select id="merge-primary-manager" name="primary_manager_id"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-purple-500 focus:ring-purple-100">
                    <option value="">No primary manager</option>
                    @foreach($mergeManagerOptions as $manager)
                    <option value="{{ $manager->id }}"
                        data-department-id="{{ $manager->department_id }}"
                        @selected(old('primary_manager_id') == $manager->id)>
                        {{ $manager->name }} — {{ $manager->department?->department_name }}
                    </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="merge-backup-manager" class="block text-sm font-medium text-slate-700">Backup manager</label>
                <select id="merge-backup-manager" name="backup_manager_id"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-purple-500 focus:ring-purple-100">
                    <option value="">No backup manager</option>
                    @foreach($mergeManagerOptions as $manager)
                    <option value="{{ $manager->id }}"
                        data-department-id="{{ $manager->department_id }}"
                        @selected(old('backup_manager_id') == $manager->id)>
                        {{ $manager->name }} — {{ $manager->department?->department_name }}
                    </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="merge-reason" class="block text-sm font-medium text-slate-700">Reason</label>
                <textarea id="merge-reason" name="reason" rows="2" required maxlength="1000"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-purple-500 focus:ring-purple-100">{{ old('reason') }}</textarea>
            </div>

            <div class="md:col-start-2">
                <button type="submit"
                    class="rounded-lg bg-purple-700 px-4 py-2 text-sm font-semibold text-white hover:bg-purple-800">
                    Create Merged Department
                </button>
            </div>
        </form>
    </details>
    @endif

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <div>
                <h2 class="font-semibold text-[#142D4E]">Department Directory</h2>
                <p class="mt-1 text-xs text-slate-500">{{ $departments->total() }} department(s) found</p>
            </div>
            <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#285CA3]">
                Organization
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[1150px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Department Name</th>
                        <th class="px-5 py-3 font-semibold">Description</th>
                        <th class="px-5 py-3 font-semibold">Officer Role</th>
                        <th class="px-5 py-3 text-center font-semibold">Employees</th>
                        <th class="px-5 py-3 text-center font-semibold">Requests</th>
                        <th class="px-5 py-3 text-center font-semibold">Status</th>
                        <th class="px-5 py-3 text-right font-semibold">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100">
                    @forelse($departments as $department)
                    <tr class="align-top transition hover:bg-slate-50/70">
                        <td class="px-5 py-4">
                            <div class="font-semibold text-slate-800">{{ $department->department_name }}</div>
                            <div class="mt-1 text-xs text-slate-400">Department ID: {{ $department->id }}</div>

                            @if($department->merged_into_department_id)
                            <div class="mt-2 text-xs text-slate-500">
                                Merged into:
                                <span class="font-semibold text-slate-700">
                                    {{ $department->mergedIntoDepartment?->department_name ?? 'Unavailable' }}
                                </span>
                            </div>
                            @endif
                            @if($department->merged_departments_count > 0)
                            <div class="mt-2 text-xs text-slate-500">
                                Combined from {{ $department->merged_departments_count }} original departments
                            </div>
                            @endif
                        </td>

                        <td class="max-w-xs px-5 py-4 text-slate-600">
                            <div class="description-clamp" title="{{ $department->description ?: '—' }}">
                                {{ $department->description ?: '—' }}
                            </div>
                        </td>

                        <td class="px-5 py-4 text-slate-600">
                            {{ $department->officerRole?->role_name ?? 'Not configured' }}
                        </td>

                        <td class="px-5 py-4 text-center">
                            <span class="inline-flex min-w-9 justify-center rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-[#285CA3]">
                                {{ $department->users_count }}
                            </span>
                        </td>

                        <td class="px-5 py-4 text-center">
                            <span class="inline-flex min-w-9 justify-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                                {{ $department->requests_count }}
                            </span>
                        </td>

                        <td class="px-5 py-4 text-center">
                            @if($department->merged_into_department_id)
                            <span class="inline-flex rounded-full bg-purple-50 px-3 py-1 text-xs font-semibold text-purple-700">
                                Merged
                            </span>
                            @elseif($department->is_active)
                            <span class="inline-flex rounded-full bg-green-50 px-3 py-1 text-xs font-semibold text-green-700">
                                Active
                            </span>
                            @else
                            <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                                Inactive
                            </span>
                            @endif
                        </td>

                        <td class="px-5 py-4">
                            <x-table.actions :label="'Actions for '.$department->department_name">

                                @if($department->is_active && !$department->merged_into_department_id)
                                    @if(auth()->user()->hasPermission('departments.update'))
                                    <a href="{{ route('departments.edit', $department) }}"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#285CA3] transition hover:border-blue-200 hover:bg-blue-50">
                                        Edit
                                    </a>
                                    @endif

                                    @if(auth()->user()->hasPermission('departments.deactivate'))
                                    <details class="w-64 rounded-lg border border-amber-200 bg-amber-50 p-3 text-left">
                                        <summary class="cursor-pointer text-xs font-semibold text-amber-800">
                                            Deactivate Department
                                        </summary>
                                        <form method="POST"
                                            action="{{ route('departments.deactivate', $department) }}"
                                            class="mt-3 space-y-2"
                                            data-confirm-message="{{ __('Are you sure you want to deactivate this department?') }}">
                                            @csrf
                                            <label class="block text-xs font-medium text-slate-700">Reason</label>
                                            <textarea name="reason" rows="2" required maxlength="1000"
                                                placeholder="Enter reason for deactivation..."
                                                class="w-full rounded-lg border border-slate-300 p-2 text-xs outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"></textarea>
                                            <button type="submit"
                                                class="w-full rounded-lg bg-amber-600 px-3 py-2 text-xs font-semibold text-white hover:bg-amber-700">
                                                Confirm Deactivation
                                            </button>
                                        </form>
                                    </details>
                                    @endif

                                @elseif(!$department->is_active && !$department->merged_into_department_id)
                                    @if(auth()->user()->hasPermission('departments.reactivate'))
                                    <form method="POST"
                                        action="{{ route('departments.reactivate', $department) }}"
                                        data-confirm-message="{{ __('Are you sure you want to reactivate this department?') }}">
                                        @csrf
                                        <button type="submit"
                                            class="rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-xs font-semibold text-green-700 transition hover:bg-green-100">
                                            Reactivate
                                        </button>
                                    </form>
                                    @endif
                                @else
                                    <span class="text-xs text-slate-400">Historical record</span>
                                @endif

                                @if(
                                    $department->is_active
                                    && in_array($department->id, $separableDepartmentIds, true)
                                    && auth()->user()->hasPermission('departments.merge')
                                )
                                <details class="w-64 rounded-lg border border-indigo-200 bg-indigo-50 p-3 text-left">
                                    <summary class="cursor-pointer text-xs font-semibold text-indigo-800">
                                        Separate Department
                                    </summary>
                                    <p class="mt-2 text-xs text-indigo-700">
                                        Restore the original departments, employees, and manager assignments.
                                    </p>
                                    <form method="POST"
                                        action="{{ route('departments.separate', $department) }}"
                                        class="mt-3 space-y-2"
                                        data-confirm-message="{{ __('Separate this department and restore its original departments and assignments?') }}">
                                        @csrf
                                        <label class="block text-xs font-medium text-slate-700">Reason</label>
                                        <textarea name="reason" rows="2" required maxlength="1000"
                                            class="w-full rounded-lg border border-slate-300 p-2 text-xs outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"></textarea>
                                        <button type="submit"
                                            class="w-full rounded-lg bg-indigo-700 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-800">
                                            Restore Original Departments
                                        </button>
                                    </form>
                                </details>
                                @endif

                            </x-table.actions>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-5 py-14 text-center">
                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6" />
                                </svg>
                            </div>
                            <h3 class="mt-3 font-semibold text-slate-700">No departments found</h3>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ !empty($filters['search']) ? 'Try another search term or filter.' : 'Start by adding your company departments.' }}
                            </p>
                            @if(empty($filters['search']) && auth()->user()->hasPermission('departments.create'))
                            <a href="{{ route('departments.create') }}"
                                class="mt-4 inline-flex rounded-lg bg-[#142D4E] px-4 py-2 text-sm font-semibold text-white hover:bg-[#285CA3]">
                                Add First Department
                            </a>
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
            Department records are retained to preserve employee and request history. Deletion is not available.
        </div>
        @if($departments->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">
                {{ $departments->links() }}
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script id="department-merge-manager-dropdown">
    (() => {
        const departmentCheckboxes = Array.from(
            document.querySelectorAll('input[name="department_ids[]"]')
        );
        const managerSelects = [
            document.getElementById('merge-primary-manager'),
            document.getElementById('merge-backup-manager'),
        ].filter(Boolean);

        const updateManagerOptions = () => {
            const selectedDepartmentIds = new Set(
                departmentCheckboxes
                    .filter((checkbox) => checkbox.checked)
                    .map((checkbox) => String(checkbox.value))
            );

            managerSelects.forEach((select) => {
                let selectedManagerUnavailable = false;

                select.querySelectorAll('option[data-department-id]').forEach((option) => {
                    const isAvailable = selectedDepartmentIds.has(
                        String(option.dataset.departmentId)
                    );
                    option.hidden = !isAvailable;
                    option.disabled = !isAvailable;

                    if (!isAvailable && option.selected) {
                        selectedManagerUnavailable = true;
                    }
                });

                if (selectedManagerUnavailable) {
                    select.value = '';
                }
            });
        };

        departmentCheckboxes.forEach((checkbox) => {
            checkbox.addEventListener('change', updateManagerOptions);
        });

        updateManagerOptions();
    })();
</script>
@endpush
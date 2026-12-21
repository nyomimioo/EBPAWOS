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

    <x-filters.form action="{{ route('departments.index') }}" class="flex flex-col gap-3 lg:flex-row lg:flex-wrap">
        <x-filters.search
            :value="$filters['search'] ?? ''"
            placeholder="Search department name or description..." />
        <x-filters.select
            name="status"
            label="Status"
            all-label="All Statuses"
            :options="[
                ['id' => 'active', 'label' => 'Active'],
                ['id' => 'inactive', 'label' => 'Inactive'],
                ['id' => 'merged', 'label' => 'Merged'],
            ]"
            :value="$filters['status'] ?? ''" />
        <x-filters.select
            name="primary_manager_id"
            label="Primary Manager"
            all-label="All Managers"
            option-label="name"
            :options="$managerOptions"
            :value="$filters['primary_manager_id'] ?? ''" />
        <x-filters.select
            name="sort_by"
            label="Sort By"
            all-label="Default Sort"
            :options="[
                ['id' => 'department_name', 'label' => 'Department Name'],
                ['id' => 'created_at', 'label' => 'Created'],
                ['id' => 'is_active', 'label' => 'Status'],
            ]"
            :value="$filters['sort_by'] ?? ''" />
        <x-filters.select
            name="sort_direction"
            label="Direction"
            all-label="Default Direction"
            :options="[['id' => 'asc', 'label' => 'Ascending'], ['id' => 'desc', 'label' => 'Descending']]"
            :value="$filters['sort_direction'] ?? ''" />
        <x-filters.page-size :value="$filters['per_page'] ?? 15" />
        <div class="flex items-end gap-2">
            <x-filters.apply>Apply</x-filters.apply>
            <x-filters.reset
                href="{{ route('departments.index') }}"
                :active="count($activeFilterLabels) > 0">Reset</x-filters.reset>
        </div>
    </x-filters.form>
    <x-filters.active :filters="$activeFilterLabels" />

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
            <table class="w-full min-w-[1000px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Department Name</th>
                        <th class="px-5 py-3 font-semibold">Description</th>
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
                        </td>

                        <td class="max-w-xs px-5 py-4 text-slate-600">
                            {{ $department->description ?: '—' }}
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
                            <div class="flex flex-col items-end gap-2">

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
                                            onsubmit="return confirm('Are you sure you want to deactivate this department?');">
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

                                    @if(auth()->user()->hasPermission('departments.merge'))
                                    <details class="w-64 rounded-lg border border-purple-200 bg-purple-50 p-3 text-left">
                                        <summary class="cursor-pointer text-xs font-semibold text-purple-800">
                                            Merge Department
                                        </summary>
                                        <form method="POST"
                                            action="{{ route('departments.merge', $department) }}"
                                            class="mt-3 space-y-2"
                                            onsubmit="return confirm('Merge this department into the selected destination? This action cannot be undone through normal reactivation.');">
                                            @csrf

                                            <label class="block text-xs font-medium text-slate-700">
                                                Destination Department
                                            </label>
                                            <select name="destination_department_id" required
                                                class="w-full rounded-lg border border-slate-300 p-2 text-xs outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-100">
                                                <option value="">Select destination</option>
                                                @foreach($departments->where('is_active', true)->where('id', '!=', $department->id) as $destination)
                                                <option value="{{ $destination->id }}">
                                                    {{ $destination->department_name }}
                                                </option>
                                                @endforeach
                                            </select>

                                            <label class="block text-xs font-medium text-slate-700">Reason</label>
                                            <textarea name="reason" rows="2" required maxlength="1000"
                                                placeholder="Enter reason for merging..."
                                                class="w-full rounded-lg border border-slate-300 p-2 text-xs outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-100"></textarea>

                                            <button type="submit"
                                                class="w-full rounded-lg bg-purple-700 px-3 py-2 text-xs font-semibold text-white hover:bg-purple-800">
                                                Confirm Merge
                                            </button>
                                        </form>
                                    </details>
                                    @endif

                                @elseif(!$department->is_active && !$department->merged_into_department_id)
                                    @if(auth()->user()->hasPermission('departments.reactivate'))
                                    <form method="POST"
                                        action="{{ route('departments.reactivate', $department) }}"
                                        onsubmit="return confirm('Are you sure you want to reactivate this department?');">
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

                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-14 text-center">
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
@extends('layouts.app')

@section('title', 'User Management | EBPAWOS')
@section('page-heading', 'User Management')
@section('page-description', 'View and manage employee accounts and organizational assignments.')

@section('content')
<div class="space-y-5">

    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <p class="font-semibold">Unable to complete the user action.</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">Users</h1>
            <p class="mt-1 text-sm text-slate-500">View employee information, organizational assignments, and account statuses.</p>
        </div>
        @if(auth()->user()->hasPermission('users.register'))
        <a href="{{ route('users.create') }}"
            class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
            Register Employee
        </a>
        @endif
    </div>

    <x-filters.form action="{{ route('users.index') }}" class="flex flex-col gap-3 lg:flex-row lg:flex-wrap">
        <x-filters.search
            :value="$search"
            placeholder="Search employee number, name, or company email..." />
        <x-filters.select
            name="department_id"
            label="Department"
            all-label="All Departments"
            option-label="department_name"
            :options="$departments"
            :value="$departmentId" />
        <x-filters.select
            id="position-filter"
            name="position_id"
            label="Position"
            all-label="All Positions"
            option-label="position_name"
            option-department-id="department_id"
            :options="$positions"
            :value="$positionId" />
        <x-filters.select
            name="account_status_id"
            label="Account Status"
            all-label="All Account Statuses"
            :options="$accountStatuses"
            :value="$accountStatusId" />
        <x-filters.select
            name="onboarding_status_id"
            label="Onboarding Status"
            all-label="All Onboarding Statuses"
            :options="$onboardingStatuses"
            :value="$validated['onboarding_status_id'] ?? ''" />
        <x-filters.date-range
            :from="$validated['date_from'] ?? ''"
            :to="$validated['date_to'] ?? ''" />
        <x-filters.select
            name="sort_by"
            label="Sort By"
            all-label="Default Sort"
            :options="[
                ['id' => 'employee_number', 'label' => 'Employee Number'],
                ['id' => 'name', 'label' => 'Name'],
                ['id' => 'company_email', 'label' => 'Company Email'],
                ['id' => 'created_at', 'label' => 'Date Added'],
            ]"
            :value="$validated['sort_by'] ?? ''" />
        <x-filters.select
            name="sort_direction"
            label="Direction"
            all-label="Default Direction"
            :options="[['id' => 'asc', 'label' => 'Ascending'], ['id' => 'desc', 'label' => 'Descending']]"
            :value="$validated['sort_direction'] ?? ''" />
        <x-filters.page-size :value="$validated['per_page'] ?? 15" />
        <div class="flex items-end gap-2">
            <x-filters.apply>Apply</x-filters.apply>
            <x-filters.reset
                href="{{ route('users.index') }}"
                :active="count($activeFilterLabels) > 0">Clear</x-filters.reset>
        </div>
    </x-filters.form>
    <x-filters.active :filters="$activeFilterLabels" />

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <div>
                <h2 class="font-semibold text-[#142D4E]">Employee Directory</h2>
                <p class="mt-1 text-xs text-slate-500">{{ $users->total() }} employee(s) found</p>
            </div>
            <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#285CA3]">
                User Management
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[1600px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Employee</th>
                        <th class="px-5 py-3 font-semibold">Email Addresses</th>
                        <th class="px-5 py-3 font-semibold">Department</th>
                        <th class="px-5 py-3 font-semibold">Position</th>
                        <th class="px-5 py-3 font-semibold">Assigned Roles</th>
                        <th class="px-5 py-3 text-center font-semibold">Account Status</th>
                        <th class="px-5 py-3 text-center font-semibold">Onboarding Status</th>
                        <th class="px-5 py-3 font-semibold">Last Login</th>
                        <th class="px-5 py-3 text-center font-semibold">Action</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100">
                    @forelse($users as $user)
                    <tr class="align-top transition hover:bg-slate-50/70">
                        <td class="px-5 py-4">
                            <div class="font-semibold text-slate-800">{{ $user->name }}</div>
                            <div class="mt-1 text-xs text-slate-500">
                                {{ $user->employee_number ?: 'No employee number' }}
                            </div>
                        </td>

                        <td class="px-5 py-4">
                            <div class="text-slate-700">{{ $user->company_email ?: 'Not recorded' }}</div>
                            @if($user->can_view_personal_information)
                            <div class="mt-1 text-xs text-slate-500">
                                Personal: {{ $user->personal_email ?: 'Not available' }}
                            </div>
                            @endif
                        </td>

                        <td class="px-5 py-4 text-slate-600">
                            {{ $user->department?->department_name ?? 'Unassigned' }}
                        </td>

                        <td class="px-5 py-4 text-slate-600">
                            {{ $user->position?->position_name ?? 'Unassigned' }}
                        </td>

                        <td class="max-w-xs px-5 py-4">
                            @forelse($user->roles as $role)
                            <span class="mb-1 mr-1 inline-flex rounded-full bg-blue-50 px-2.5 py-1 text-xs font-medium text-[#285CA3]">
                                {{ $role->role_name }}
                            </span>
                            @empty
                            <span class="text-xs text-slate-400">No roles assigned</span>
                            @endforelse
                        </td>

                        <td class="px-5 py-4 text-center">
                            @php
                                $accountStatus = strtoupper($user->accountStatus?->value_code ?? '');
                            @endphp

                            @if($accountStatus === 'ACTIVE')
                            <span class="inline-flex rounded-full bg-green-50 px-3 py-1 text-xs font-semibold text-green-700">
                                {{ $user->accountStatus->label }}
                            </span>
                            @elseif($accountStatus === 'DEACTIVATED')
                            <span class="inline-flex rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-700">
                                {{ $user->accountStatus->label }}
                            </span>
                            @else
                            <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                                {{ $user->accountStatus?->label ?? 'Not set' }}
                            </span>
                            @endif
                        </td>

                        <td class="px-5 py-4 text-center">
                            @php
                                $onboardingStatus = strtoupper($user->onboardingStatus?->value_code ?? '');
                            @endphp

                            @if($onboardingStatus === 'ACTIVE')
                            <span class="inline-flex rounded-full bg-green-50 px-3 py-1 text-xs font-semibold text-green-700">
                                {{ $user->onboardingStatus->label }}
                            </span>
                            @elseif(in_array($onboardingStatus, ['DEACTIVATED', 'EXPIRED']))
                            <span class="inline-flex rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-700">
                                {{ $user->onboardingStatus->label }}
                            </span>
                            @else
                            <span class="inline-flex rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700">
                                {{ $user->onboardingStatus?->label ?? 'Not set' }}
                            </span>
                            @endif
                        </td>

                        <td class="px-5 py-4 text-slate-600">
                            @if($user->last_login_at)
                            <div class="font-medium text-slate-700">
                                {{ $user->last_login_at->format('d M Y') }}
                            </div>
                            <div class="mt-1 text-xs text-slate-500">
                                {{ $user->last_login_at->format('h:i A') }}
                            </div>
                            @else
                            <span class="text-xs text-slate-400">Never</span>
                            @endif
                        </td>

                        <td class="px-5 py-4 text-center">
                            <a href="{{ route('users.show', $user->id) }}"
                                class="inline-flex items-center rounded-lg border border-[#285CA3] px-3 py-2 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
                                View Details
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="px-5 py-14 text-center">
                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m6-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm8-1a4 4 0 1 0 0-8m4 19v-2a4 4 0 0 0-3-3.87" />
                                </svg>
                            </div>
                            <h3 class="mt-3 font-semibold text-slate-700">No employees found</h3>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ $search !== '' || $departmentId !== null || $positionId !== null || $accountStatusId !== null
                                    ? 'Try changing your search or filters.'
                                    : 'Employee records will appear here after registration.' }}
                            </p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
        <div class="border-t border-slate-100 px-5 py-4">
            {{ $users->links() }}
        </div>
        @endif

        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
            Employee records are retained to preserve organizational and workflow history. User deletion is not available.
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const departmentSelect = document.querySelector('select[name="department_id"]');
    const positionSelect = document.getElementById('position-filter');

    if (!departmentSelect || !positionSelect) return;

    function filterPositions(resetInvalidSelection = false) {
        const departmentId = departmentSelect.value;
        const currentOption = positionSelect.selectedOptions[0];

        Array.from(positionSelect.options).forEach(function (option) {
            if (!option.value) return;

            const matches = !departmentId ||
                option.dataset.departmentId === departmentId;

            option.hidden = !matches;
            option.disabled = !matches;
        });

        if (resetInvalidSelection && currentOption && currentOption.disabled) {
            positionSelect.value = '';
        }
    }

    filterPositions();

    departmentSelect.addEventListener('change', function () {
        filterPositions(true);
    });
});
</script>
@endsection



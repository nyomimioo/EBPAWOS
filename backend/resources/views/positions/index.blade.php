@extends('layouts.app')

@section('title', 'Position Management | EBPAWOS')
@section('page-heading', 'Position Management')
@section('page-description', 'Manage department-specific positions and role mappings.')

@section('content')
<div class="space-y-5">

    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <p class="font-semibold">Unable to complete the position action.</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif


    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">Positions</h1>
            <p class="mt-1 text-sm text-slate-500">View and manage positions within each department.</p>
        </div>

        @if(auth()->user()->hasPermission('positions.create'))
        <a href="{{ route('positions.create') }}"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-[#142D4E] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
            </svg>
            Add Position
        </a>
        @endif
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <form method="GET" action="{{ route('positions.index') }}" class="flex flex-col gap-3 lg:flex-row">
            <div class="relative flex-1">
                <svg class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <circle cx="11" cy="11" r="7" />
                    <path stroke-linecap="round" d="m16 16 4 4" />
                </svg>
                <input type="text" name="search" value="{{ $search }}"
                    placeholder="Search position name or description..."
                    class="w-full rounded-lg border border-slate-300 py-2.5 pl-10 pr-3 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
            </div>

            <select name="department_id"
                class="rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                <option value="">All Departments</option>
                @foreach($departments as $department)
                <option value="{{ $department->id }}" @selected((string) $departmentId === (string) $department->id)>
                    {{ $department->department_name }}
                </option>
                @endforeach
            </select>

            <select name="status"
                class="rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                <option value="">All Statuses</option>
                <option value="active" @selected($status === 'active')>Active</option>
                <option value="inactive" @selected($status === 'inactive')>Inactive</option>
            </select>

            <button type="submit"
                class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                Search
            </button>

            @if($search !== '' || $departmentId !== null || $status !== '')
            <a href="{{ route('positions.index') }}"
                class="rounded-lg border border-slate-300 px-5 py-2.5 text-center text-sm font-medium text-slate-600 transition hover:bg-slate-50">
                Clear
            </a>
            @endif
        </form>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <div>
                <h2 class="font-semibold text-[#142D4E]">Position Directory</h2>
                <p class="mt-1 text-xs text-slate-500">
                    Showing {{ $positions->firstItem() ?? 0 }} to {{ $positions->lastItem() ?? 0 }}
                    of {{ $positions->total() }} positions
                </p>
            </div>
            <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#285CA3]">
                Organization
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[1100px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Position Name</th>
                        <th class="px-5 py-3 font-semibold">Department</th>
                        <th class="px-5 py-3 font-semibold">Mapped Roles</th>
                        <th class="px-5 py-3 text-center font-semibold">Employees</th>
                        <th class="px-5 py-3 text-center font-semibold">Status</th>
                        <th class="px-5 py-3 text-right font-semibold">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100">
                    @forelse($positions as $position)
                    <tr class="align-top transition hover:bg-slate-50/70">
                        <td class="px-5 py-4">
                            <div class="font-semibold text-slate-800">{{ $position->position_name }}</div>
                            <div class="mt-1 text-xs text-slate-400">Position ID: {{ $position->id }}</div>
                            @if($position->description)
                            <p class="description-clamp mt-2 max-w-xs text-xs text-slate-500"
                                title="{{ $position->description }}">{{ $position->description }}</p>
                            @endif
                        </td>

                        <td class="px-5 py-4 text-slate-600">
                            {{ $position->department?->department_name ?? 'Unavailable' }}
                        </td>

                        <td class="px-5 py-4">
                            @forelse($position->roles as $role)
                            <span class="mb-1 mr-1 inline-flex rounded-full bg-blue-50 px-2.5 py-1 text-xs font-medium text-[#285CA3]">
                                {{ $role->role_name }}
                            </span>
                            @empty
                            <span class="text-xs text-slate-400">No roles mapped</span>
                            @endforelse
                        </td>

                        <td class="px-5 py-4 text-center">
                            <span class="inline-flex min-w-9 justify-center rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-[#285CA3]">
                                {{ $position->users_count }}
                            </span>
                        </td>

                        <td class="px-5 py-4 text-center">
                            @if($position->is_active)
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
                            <x-table.actions :label="'Actions for '.$position->position_name">
                                @if($position->is_active)
                                    @if(auth()->user()->hasPermission('positions.update'))
                                    <a href="{{ route('positions.edit', $position) }}"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#285CA3] transition hover:border-blue-200 hover:bg-blue-50">
                                        Edit
                                    </a>
                                    @endif

                                    @if(auth()->user()->hasPermission('positions.deactivate'))
                                    <details class="w-64 rounded-lg border border-amber-200 bg-amber-50 p-3 text-left">
                                        <summary class="cursor-pointer text-xs font-semibold text-amber-800">
                                            Deactivate Position
                                        </summary>
                                        <form method="POST"
                                            action="{{ route('positions.deactivate', $position) }}"
                                            class="mt-3 space-y-2"
                                            data-confirm-message="{{ __('Are you sure you want to deactivate this position?') }}">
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
                                @else
                                    @if(auth()->user()->hasPermission('positions.reactivate'))
                                    <form method="POST"
                                        action="{{ route('positions.reactivate', $position) }}"
                                        data-confirm-message="{{ __('Are you sure you want to reactivate this position?') }}">
                                        @csrf
                                        <button type="submit"
                                            class="rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-xs font-semibold text-green-700 transition hover:bg-green-100">
                                            Reactivate
                                        </button>
                                    </form>
                                    @endif
                                @endif
                            </x-table.actions>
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
                            <h3 class="mt-3 font-semibold text-slate-700">No positions found</h3>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ $search !== '' || $departmentId !== null || $status !== '' ? 'Try changing your search or filters.' : 'Start by adding department-specific positions.' }}
                            </p>
                            @if($search === '' && $departmentId === null && $status === '' && auth()->user()->hasPermission('positions.create'))
                            <a href="{{ route('positions.create') }}"
                                class="mt-4 inline-flex rounded-lg bg-[#142D4E] px-4 py-2 text-sm font-semibold text-white hover:bg-[#285CA3]">
                                Add First Position
                            </a>
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
            {{ $positions->onEachSide(1)->links() }}
        </div>

        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
            Position records are retained to preserve employee role and organizational history. Deletion is not available.
        </div>
    </div>
</div>
@endsection

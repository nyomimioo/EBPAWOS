@extends('layouts.app')

@section('title', 'Department Manager Assignments | EBPAWOS')
@section('page-heading', 'Department Manager Assignments')
@section('page-description', 'Manage formal Acting Department Manager authority.')

@section('content')
<div class="space-y-5">
    @if(session('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
        {{ session('success') }}
    </div>
    @endif

    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc pl-5">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">Department Manager Assignments</h1>
            <p class="mt-1 text-sm text-slate-500">
                Formal Acting assignments are separate from Backup Manager designation.
            </p>
        </div>
        @if(auth()->user()->hasPermission('department-manager-assignments.create'))
        <a href="{{ route('department-manager-assignments.create') }}"
            class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-4 py-2.5 text-sm font-semibold text-white">
            + Create Acting Assignment
        </a>
        @endif
    </div>

    <form method="GET" action="{{ route('department-manager-assignments.index') }}"
        class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <label for="department_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
            Department
        </label>
        <div class="flex flex-col gap-3 sm:flex-row">
            <select id="department_id" name="department_id"
                class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All departments</option>
                @foreach($departments as $department)
                <option value="{{ $department->id }}" @selected((int) $departmentId === (int) $department->id)>
                    {{ $department->department_name }}
                </option>
                @endforeach
            </select>
            <button type="submit"
                class="min-h-11 rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700">
                Filter
            </button>
        </div>
    </form>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1100px] divide-y divide-slate-100 text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-4">Department</th>
                        <th class="px-5 py-4">Primary Manager</th>
                        <th class="px-5 py-4">Acting Manager</th>
                        <th class="px-5 py-4">Effective Period</th>
                        <th class="px-5 py-4">Status</th>
                        <th class="px-5 py-4">Assigned By / Reason</th>
                        <th class="px-5 py-4">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($assignments as $assignment)
                    @php
                        $status = $assignment->derivedStatus();
                        $isBackup = $assignment->user?->departmentManagerAssignments
                            ?->contains(fn ($item) => $item->department_id === $assignment->department_id
                                && $item->assignment_type === 'BACKUP');
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-5 py-4 font-semibold text-slate-800">
                            {{ $assignment->department?->department_name ?? 'Unavailable' }}
                        </td>
                        <td class="px-5 py-4 text-slate-600">
                            {{ $assignment->department?->activePrimaryManagerAssignment?->user?->name ?? 'Unavailable' }}
                        </td>
                        <td class="px-5 py-4">
                            <p class="font-semibold text-slate-800">{{ $assignment->user?->name ?? 'Unavailable' }}</p>
                            @if($isBackup)
                            <p class="mt-1 text-xs text-amber-700">Existing Backup designation</p>
                            @endif
                            <p class="mt-1 text-xs text-blue-700">Formal ACTING authority</p>
                        </td>
                        <td class="px-5 py-4 text-slate-600">
                            {{ $assignment->effective_start_at?->format('d M Y, H:i') ?? '—' }}
                            <span class="text-slate-400">to</span>
                            {{ $assignment->effective_end_at?->format('d M Y, H:i') ?? '—' }}
                        </td>
                        <td class="px-5 py-4">
                            @if($status === 'Active')
                            <span class="rounded-full bg-green-50 px-3 py-1 text-xs font-semibold text-green-700">Active</span>
                            @elseif($status === 'Scheduled')
                            <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">Scheduled</span>
                            @elseif($status === 'Expired')
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Expired</span>
                            @else
                            <span class="rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-700">Revoked</span>
                            @endif
                        </td>
                        <td class="px-5 py-4 text-slate-600">
                            <p>{{ $assignment->assignedBy?->name ?? 'System' }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $assignment->reason ?: 'No reason provided' }}</p>
                        </td>
                        <td class="px-5 py-4">
                            <div class="flex flex-col items-start gap-2">
                                <a href="{{ route('department-manager-assignments.history', $assignment) }}"
                                    class="text-xs font-semibold text-[#285CA3] hover:underline">
                                    View History
                                </a>
                                @if($assignment->assignment_type === 'ACTING' && in_array($status, ['Active', 'Scheduled'], true))
                                @if(auth()->user()->hasPermission('department-manager-assignments.revoke'))
                                <details class="w-72 rounded-lg border border-red-200 bg-red-50 p-3">
                                    <summary class="cursor-pointer text-xs font-semibold text-red-700">Revoke Assignment</summary>
                                    <form method="POST"
                                        action="{{ route('department-manager-assignments.revoke', $assignment) }}"
                                        class="mt-3 space-y-2">
                                        @csrf
                                        <label class="block text-xs font-medium text-slate-700">Revocation reason</label>
                                        <textarea name="reason" rows="2" required maxlength="1000"
                                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
                                        <button type="submit"
                                            class="rounded-lg bg-red-700 px-3 py-2 text-xs font-semibold text-white">
                                            Revoke
                                        </button>
                                    </form>
                                </details>
                                @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-5 py-12 text-center text-sm text-slate-500">
                            No Department Manager assignments found.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

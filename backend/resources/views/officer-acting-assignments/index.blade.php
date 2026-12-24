@extends('layouts.app')

@section('title', 'Officer Acting Assignments | EBPAWOS')
@section('page-heading', 'Officer Acting Assignments')
@section('page-description', 'Manage legacy Finance and IT Acting assignments and review historical records.')

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('officer-acting-assignments.index') }}" class="flex items-end gap-2">
            <div>
                <label for="department_id" class="mb-1 block text-xs font-semibold text-slate-600">Department</label>
                <select id="department_id" name="department_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="">All authorized departments</option>
                    @foreach($departments as $department)
                    <option value="{{ $department->id }}" @selected((int) $departmentId === (int) $department->id)>
                        {{ $department->department_name }}
                    </option>
                    @endforeach
                </select>
            </div>
            <button class="min-h-10 rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700">Filter</button>
        </form>
        @if(auth()->user()->hasPermission('officer-acting-assignments.create'))
        <a href="{{ route('officer-acting-assignments.create') }}" class="rounded-lg bg-[#142D4E] px-4 py-2.5 text-sm font-semibold text-white">+ Create Acting Assignment</a>
        @endif
        @if(auth()->user()->hasPermission('officer-acting-assignments.manage'))
        <a href="{{ route('officer-acting-assignments.responsibilities') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-[#142D4E]">Manage Finance / IT Officers</a>
        @endif
    </div>

    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-5 py-3 text-left">Officer</th>
                    <th class="px-5 py-3 text-left">Department</th>
                    <th class="px-5 py-3 text-left">Original</th>
                    <th class="px-5 py-3 text-left">Acting</th>
                    <th class="px-5 py-3 text-left">Status</th>
                    <th class="px-5 py-3 text-left">Effective Period</th>
                    <th class="px-5 py-3 text-left">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-sm">
                @forelse($assignments as $assignment)
                <tr>
                    <td class="px-5 py-4 font-semibold">{{ $assignment->officerRole?->role_name }}</td>
                    <td class="px-5 py-4">{{ $assignment->department?->department_name }}</td>
                    <td class="px-5 py-4">{{ $assignment->originalOfficer?->name }}</td>
                    <td class="px-5 py-4">{{ $assignment->actingOfficer?->name }}</td>
                    <td class="px-5 py-4">{{ $assignment->derivedStatus() }}</td>
                    <td class="px-5 py-4">
                        {{ optional($assignment->effective_start_at)->format('Y-m-d H:i') }} -
                        {{ optional($assignment->effective_end_at)->format('Y-m-d H:i') }}
                    </td>
                    <td class="px-5 py-4">
                        <x-table.actions :label="'Actions for '.$assignment->actingOfficer?->name">
                        @if(auth()->user()->hasPermission('officer-acting-assignments.history'))
                        <a href="{{ route('officer-acting-assignments.history', $assignment) }}" class="text-xs font-semibold text-[#285CA3]">View History</a>
                        @endif
                        @if($assignment->officerRole?->role_name !== 'HR Officer'
                            && in_array($assignment->derivedStatus(), ['Active', 'Scheduled'], true)
                            && auth()->user()->hasPermission('officer-acting-assignments.revoke'))
                        <details class="mt-2 w-72 rounded-lg border border-red-200 bg-red-50 p-3">
                            <summary class="cursor-pointer text-xs font-semibold text-red-700">Revoke Assignment</summary>
                            <form method="POST" action="{{ route('officer-acting-assignments.revoke', $assignment) }}" class="mt-3 space-y-2">
                                @csrf
                                <textarea name="reason" rows="2" required maxlength="1000" class="w-full rounded border border-slate-300 px-2 py-1 text-xs" placeholder="Revocation reason"></textarea>
                                <button class="rounded bg-red-700 px-3 py-1.5 text-xs font-semibold text-white">Revoke</button>
                            </form>
                        </details>
                        @elseif($assignment->officerRole?->role_name === 'HR Officer')
                        <p class="mt-2 text-xs text-slate-500">Historical HR assignment · read only</p>
                        @endif
                        </x-table.actions>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-5 py-8 text-center text-slate-500">No Officer Acting assignments found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

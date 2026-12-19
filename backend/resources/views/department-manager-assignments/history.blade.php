@extends('layouts.app')

@section('title', 'Department Manager Assignment History | EBPAWOS')
@section('page-heading', 'Department Manager Assignment History')
@section('page-description', 'Review the lifecycle of a formal Acting assignment.')

@section('content')
<div class="space-y-5">
    <a href="{{ route('department-manager-assignments.index', ['department_id' => $assignment->department_id]) }}"
        class="text-sm font-semibold text-[#285CA3] hover:underline">
        ← Back to Assignments
    </a>

    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <p class="text-xs font-semibold uppercase text-slate-500">Department</p>
                <p class="mt-1 font-semibold text-slate-800">{{ $assignment->department?->department_name ?? 'Unavailable' }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase text-slate-500">Acting Manager</p>
                <p class="mt-1 font-semibold text-slate-800">{{ $assignment->user?->name ?? 'Unavailable' }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase text-slate-500">Previous Primary Manager</p>
                <p class="mt-1 font-semibold text-slate-800">{{ $assignment->previousPrimary?->name ?? 'Unavailable' }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase text-slate-500">Effective Period</p>
                <p class="mt-1 font-semibold text-slate-800">
                    {{ $assignment->effective_start_at?->format('d M Y, H:i') ?? '—' }}
                    to
                    {{ $assignment->effective_end_at?->format('d M Y, H:i') ?? '—' }}
                </p>
            </div>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] divide-y divide-slate-100 text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-5 py-4">Event</th>
                        <th class="px-5 py-4">Performed By</th>
                        <th class="px-5 py-4">Status</th>
                        <th class="px-5 py-4">Effective Period</th>
                        <th class="px-5 py-4">Reason</th>
                        <th class="px-5 py-4">Created</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($history as $event)
                    <tr>
                        <td class="px-5 py-4 font-semibold text-slate-800">{{ $event->event_type }}</td>
                        <td class="px-5 py-4 text-slate-600">{{ $event->performer?->name ?? 'System' }}</td>
                        <td class="px-5 py-4 text-slate-600">{{ $event->status?->value_code ?? 'Unavailable' }}</td>
                        <td class="px-5 py-4 text-slate-600">
                            {{ $event->effective_start_at?->format('d M Y, H:i') ?? '—' }}
                            to
                            {{ $event->effective_end_at?->format('d M Y, H:i') ?? '—' }}
                        </td>
                        <td class="px-5 py-4 text-slate-600">{{ $event->reason ?: '—' }}</td>
                        <td class="px-5 py-4 text-slate-600">{{ $event->created_at?->format('d M Y, H:i') ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-12 text-center text-sm text-slate-500">
                            No history records found.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

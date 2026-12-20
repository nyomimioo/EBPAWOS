@extends('layouts.app')

@section('title', 'Officer Acting Assignment History | EBPAWOS')
@section('page-heading', 'Officer Acting Assignment History')
@section('page-description', 'Creation, activation, and revocation lifecycle events.')

@section('content')
<div class="space-y-5">
    <a href="{{ route('officer-acting-assignments.index', ['department_id' => $assignment->department_id]) }}" class="text-sm font-semibold text-[#285CA3]">← Back to Assignments</a>
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <p class="font-semibold">{{ $assignment->officerRole?->role_name }} — {{ $assignment->department?->department_name }}</p>
        <p class="mt-2 text-sm text-slate-600">Original: {{ $assignment->originalOfficer?->name }} | Acting: {{ $assignment->actingOfficer?->name }}</p>
        <p class="mt-1 text-sm text-slate-600">Status: {{ $assignment->derivedStatus() }}</p>
        <p class="mt-1 text-sm text-slate-600">
            Effective period:
            {{ optional($assignment->effective_start_at)->format('Y-m-d H:i:s') }} -
            {{ optional($assignment->effective_end_at)->format('Y-m-d H:i:s') }}
        </p>
        <p class="mt-1 text-sm text-slate-600">
            Activated at: {{ optional($assignment->activated_at)->format('Y-m-d H:i:s') ?? '—' }}
        </p>
    </div>
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3 text-left">Event</th><th class="px-5 py-3 text-left">Performed By</th><th class="px-5 py-3 text-left">Effective Period</th><th class="px-5 py-3 text-left">Reason</th><th class="px-5 py-3 text-left">Timestamp</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach($history as $event)
            <tr><td class="px-5 py-4 font-semibold">{{ $event->event_type }}</td><td class="px-5 py-4">{{ $event->performer?->name }}</td><td class="px-5 py-4">{{ optional($event->effective_start_at)->format('Y-m-d H:i') }} - {{ optional($event->effective_end_at)->format('Y-m-d H:i') }}</td><td class="px-5 py-4">{{ $event->reason ?: '—' }}</td><td class="px-5 py-4">{{ optional($event->created_at)->format('Y-m-d H:i:s') }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('title', 'Officer Assignment History | EBPAWOS')
@section('page-heading', 'Officer Assignment History')
@section('page-description', 'Review the recorded changes to Officer and Acting allocations in your currently authorized departments.')

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    <nav aria-label="Officer assignment sections" class="flex flex-wrap gap-2">
        <a href="{{ route('department-hr-work-allocations.primary') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700">Primary Officers</a>
        <a href="{{ route('department-hr-work-allocations.backups') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700">Backup Officers</a>
        <a href="{{ route('department-hr-work-allocations.acting') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700">Acting Officers</a>
        <a href="{{ route('department-hr-work-allocations.history') }}" class="rounded-lg bg-[#142D4E] px-3 py-2 text-sm font-semibold text-white">Assignment History</a>
    </nav>

    <form method="GET" action="{{ route('department-hr-work-allocations.history') }}" class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:flex-row">
        <select name="department_id" class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm sm:max-w-md">
            <option value="">All currently authorized departments</option>
            @foreach($departments as $department)
            <option value="{{ $department->id }}" @selected((string) $departmentId === (string) $department->id)>{{ $department->department_name }}</option>
            @endforeach
        </select>
        <button class="min-h-11 rounded-lg bg-[#142D4E] px-5 text-sm font-semibold text-white">Filter History</button>
    </form>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">Primary and Backup Allocation Events</h2>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($allocationHistory as $event)
            @php
                $snapshot = collect($event->scope_snapshot ?? []);
                $scopeDetails = $snapshot
                    ->filter(fn ($scope) => in_array((int) ($scope['department_id'] ?? 0), $authorizedDepartmentIds, true))
                    ->map(fn ($scope) => $departmentNames->get((int) $scope['department_id'], 'Authorized Department')
                        .' — '.$requestTypeNames->get((int) ($scope['request_type_id'] ?? 0), 'Request Type'));
            @endphp
            <article class="px-5 py-4">
                <div class="flex flex-col justify-between gap-1 sm:flex-row">
                    <h3 class="font-semibold text-slate-800">
                        {{ $event->event_type }} · {{ $event->allocation?->officer?->name ?? 'Unknown Officer' }}
                    </h3>
                    <time class="text-xs text-slate-500">{{ $event->created_at?->format('d M Y H:i') }}</time>
                </div>
                <p class="mt-1 text-sm text-slate-600">
                    {{ $event->allocation?->responsibility?->name ?? 'Officer Responsibility' }}
                    · {{ $event->designation }}
                    · {{ $event->performedBy?->name ?? 'Unknown actor' }}
                </p>
                @if($scopeDetails->isNotEmpty())
                <p class="mt-1 text-xs text-slate-500">{{ $scopeDetails->implode('; ') }}</p>
                @elseif($snapshot->isEmpty() && $event->allocation?->scopes?->isNotEmpty())
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $event->allocation->scopes->map(fn ($scope) => $scope->department?->department_name.' — '.$scope->requestType?->type_name)->implode('; ') }}
                    </p>
                @endif
                @if($event->reason)
                <p class="mt-2 text-sm text-slate-600">Reason: {{ $event->reason }}</p>
                @endif
            </article>
            @empty
            <p class="px-5 py-8 text-center text-sm text-slate-500">No Officer allocation events found in your authorized departments.</p>
            @endforelse
        </div>
        <div class="border-t border-slate-100 px-5 py-4">{{ $allocationHistory->links() }}</div>
    </section>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">Acting Assignment Events</h2>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($actingHistory as $event)
            <article class="px-5 py-4">
                <div class="flex flex-col justify-between gap-1 sm:flex-row">
                    <h3 class="font-semibold text-slate-800">{{ str_replace('_', ' ', $event->action) }}</h3>
                    <time class="text-xs text-slate-500">{{ $event->created_at }}</time>
                </div>
                <p class="mt-1 text-sm text-slate-600">{{ $event->description }}</p>
                <p class="mt-1 text-xs text-slate-500">Recorded by {{ $event->actor_name ?? 'Unknown actor' }}</p>
            </article>
            @empty
            <p class="px-5 py-8 text-center text-sm text-slate-500">No Acting Officer assignment events found in your authorized departments.</p>
            @endforelse
        </div>
        <div class="border-t border-slate-100 px-5 py-4">{{ $actingHistory->links() }}</div>
    </section>
</div>
@endsection

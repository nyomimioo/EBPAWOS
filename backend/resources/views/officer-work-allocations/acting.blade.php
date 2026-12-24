@extends('layouts.app')

@section('title', 'Officer Acting Assignments | EBPAWOS')
@section('page-heading', 'Officer Acting Assignments')
@section('page-description', 'Activate formal, time-bounded authority for designated Backup officers.')

@section('content')
<div class="mx-auto max-w-6xl space-y-5">
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="GET" action="{{ route('officer-work-allocations.acting') }}" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 md:grid-cols-4">
        <input name="acting_search" value="{{ request('acting_search') }}" placeholder="Search primary or backup" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
        <select name="acting_department_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
            <option value="">All Departments</option>
            @foreach($departments as $department)<option value="{{ $department->id }}" @selected((string) request('acting_department_id') === (string) $department->id)>{{ $department->department_name }}</option>@endforeach
        </select>
        <select name="acting_request_type_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
            <option value="">All Request Types</option>
            @foreach($requestTypes as $requestType)<option value="{{ $requestType->id }}" @selected((string) request('acting_request_type_id') === (string) $requestType->id)>{{ $requestType->type_name }}</option>@endforeach
        </select>
        <select name="acting_status" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
            <option value="">All Statuses</option>
            <option value="ACTIVE" @selected(request('acting_status') === 'ACTIVE')>Active</option>
            <option value="INACTIVE" @selected(request('acting_status') === 'INACTIVE')>Inactive</option>
        </select>
        <button class="min-h-10 rounded-lg border border-slate-300 px-4 text-sm font-semibold text-[#142D4E] md:col-span-4">Filter</button>
    </form>

    <form method="POST" action="{{ route('officer-work-allocations.acting.save') }}" class="rounded-xl border border-slate-200 bg-white p-5">
        @csrf
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="primary_allocation_id">Primary Allocation</label>
                <select id="primary_allocation_id" name="primary_allocation_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="">Select Primary</option>
                    @foreach($primaryAllocations as $allocation)<option value="{{ $allocation->id }}">{{ $allocation->officer?->name }} — {{ $allocation->responsibility?->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="backup_allocation_id">Backup Allocation</label>
                <select id="backup_allocation_id" name="backup_allocation_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="">Select Backup</option>
                    @foreach($backupAllocations as $allocation)<option value="{{ $allocation->id }}">{{ $allocation->officer?->name }} — {{ $allocation->responsibility?->name }}</option>@endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="acting_scope_id">Exact Department / Request Type Scope</label>
                <select id="acting_scope_id" name="acting_scope_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="">Select Exact Scope</option>
                    @foreach($scopes as $scope)<option value="{{ $scope->id }}">{{ $scope->department?->department_name }} — {{ $scope->requestType?->type_name }}</option>@endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">Backup designation alone grants no authority. The end date is exclusive.</p>
            </div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="effective_start_at">Effective Start</label><input id="effective_start_at" name="effective_start_at" type="datetime-local" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="effective_end_at">Effective End</label><input id="effective_end_at" name="effective_end_at" type="datetime-local" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm"></div>
            <div class="md:col-span-2"><label class="mb-1 block text-sm font-semibold text-slate-700" for="reason">Reason</label><textarea id="reason" name="reason" rows="3" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea></div>
        </div>
        <div class="mt-5 flex justify-end"><button class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white">Activate Acting Assignment</button></div>
    </form>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-600"><tr><th class="px-5 py-3">Primary</th><th class="px-5 py-3">Acting Backup</th><th class="px-5 py-3">Scope</th><th class="px-5 py-3">Period</th><th class="px-5 py-3">Status</th><th class="px-5 py-3"></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($assignments as $assignment)
                <tr>
                    <td class="px-5 py-3">{{ $assignment->primaryAllocation?->officer?->name }}</td>
                    <td class="px-5 py-3 font-semibold">{{ $assignment->backupAllocation?->officer?->name }}</td>
                    <td class="px-5 py-3">{{ $assignment->actingScope?->department?->department_name }} — {{ $assignment->actingScope?->requestType?->type_name }}</td>
                    <td class="px-5 py-3">{{ $assignment->effective_start_at?->format('Y-m-d H:i') }} to {{ $assignment->effective_end_at?->format('Y-m-d H:i') }}</td>
                    <td class="px-5 py-3">{{ $assignment->status?->value_code }}</td>
                    <td class="px-5 py-3">
                        @if(!$assignment->revoked_at && $assignment->primaryAllocation?->responsibility?->officerRole?->role_name !== 'HR Officer')
                        <form method="POST" action="{{ route('officer-work-allocations.acting.revoke', $assignment) }}" class="flex gap-2">
                            @csrf
                            <input name="reason" required placeholder="Revocation reason" class="rounded-lg border border-slate-300 px-2 py-1 text-xs">
                            <button class="rounded-lg border border-red-200 px-2 py-1 text-xs font-semibold text-red-700">Revoke</button>
                        </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">No formal Acting assignments.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="px-5 py-4">{{ $assignments->links() }}</div>
    </div>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-200 px-5 py-4 font-semibold text-[#142D4E]">Acting Assignment History</h2>
        <div class="divide-y divide-slate-100">
            @forelse($auditHistory as $event)
                <div class="px-5 py-3 text-sm">
                    <p class="font-semibold">{{ $event->action }} · Assignment #{{ $event->target_id }}</p>
                    <p class="text-slate-600">{{ $event->description }} · {{ $event->actor_name ?? 'System' }}</p>
                    <p class="text-xs text-slate-500">{{ $event->created_at }}</p>
                </div>
            @empty
                <p class="px-5 py-6 text-center text-sm text-slate-500">No Acting history available.</p>
            @endforelse
        </div>
        <div class="px-5 py-4">{{ $auditHistory->links() }}</div>
    </section>
</div>
@endsection

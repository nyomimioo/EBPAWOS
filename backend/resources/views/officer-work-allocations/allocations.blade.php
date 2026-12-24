@extends('layouts.app')

@section('title', 'Officer Work Allocation | EBPAWOS')
@section('page-heading', 'Officer Work Allocation')
@section('page-description', 'Assign Primary and Backup officers across departments and Request Types.')

@section('content')
@php
    $editingScopes = $editingAllocation?->scopes->map(fn ($scope) => [
        'department_id' => (int) $scope->department_id,
        'request_type_id' => (int) $scope->request_type_id,
    ])->all() ?? [];
    $scopeRows = old('scopes', $editingScopes ?: [['department_id' => '', 'request_type_id' => '']]);
@endphp
<div class="mx-auto max-w-7xl space-y-5">
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    <div class="flex justify-end">
        <a href="{{ route('officer-work-allocations.tasks') }}" class="mr-3 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-[#142D4E]">Pending Officer Tasks</a>
    </div>

    @if(!$editingAllocation || $editingAllocation->responsibility?->officerRole?->role_name !== 'HR Officer')
    <form method="POST" action="{{ route('officer-work-allocations.allocations.save') }}" class="rounded-xl border border-slate-200 bg-white p-5">
        @csrf
        @if($editingAllocation)
            <input type="hidden" name="allocation_id" value="{{ $editingAllocation->id }}">
            <p class="mb-4 rounded-lg bg-blue-50 p-3 text-sm text-blue-800">
                Saving replaces this allocation with a new dated record. Existing task assignments remain unchanged.
            </p>
        @endif
        <div class="grid gap-4 md:grid-cols-3">
            <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="responsibility_id">Responsibility</label>
                <select id="responsibility_id" name="responsibility_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="">Select Responsibility</option>
                    @foreach($responsibilities as $responsibility)<option value="{{ $responsibility->id }}" @selected((string) old('responsibility_id', $editingAllocation?->responsibility_id ?? '') === (string) $responsibility->id)>{{ $responsibility->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="officer_user_id">Officer</label>
                <select id="officer_user_id" name="officer_user_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="">Select Active Officer</option>
                    @foreach($officers as $officer)<option value="{{ $officer->id }}" @selected((string) old('officer_user_id', $editingAllocation?->officer_user_id ?? '') === (string) $officer->id)>{{ $officer->name }} ({{ $officer->employee_number }})</option>@endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="designation">Designation</label>
                <select id="designation" name="designation" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="PRIMARY" @selected(old('designation', $editingAllocation?->designation ?? 'PRIMARY') === 'PRIMARY')>Primary</option>
                    <option value="BACKUP" @selected(old('designation', $editingAllocation?->designation ?? '') === 'BACKUP')>Backup</option>
                </select>
            </div>
            <div class="md:col-span-3">
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-slate-700">Exact Department / Request Type scopes</legend>
                    <div id="allocation-scopes" class="space-y-3">
                        @foreach($scopeRows as $index => $scopeRow)
                            <div class="allocation-scope-row grid gap-3 md:grid-cols-[1fr_1fr_auto]">
                                <select name="scopes[{{ $index }}][department_id]" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm" aria-label="Scope department">
                                    <option value="">Select Department</option>
                                    @foreach($departments as $department)
                                        <option value="{{ $department->id }}" @selected((string) ($scopeRow['department_id'] ?? '') === (string) $department->id)>{{ $department->department_name }}</option>
                                    @endforeach
                                </select>
                                <select name="scopes[{{ $index }}][request_type_id]" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm" aria-label="Scope request type">
                                    <option value="">Select Request Type</option>
                                    @foreach($requestTypes as $requestType)
                                        <option value="{{ $requestType->id }}" @selected((string) ($scopeRow['request_type_id'] ?? '') === (string) $requestType->id)>{{ $requestType->type_name }}</option>
                                    @endforeach
                                </select>
                                <button type="button" class="remove-allocation-scope rounded-lg border border-red-200 px-3 py-2 text-sm font-semibold text-red-700">Remove</button>
                            </div>
                        @endforeach
                    </div>
                    <button id="add-allocation-scope" type="button" class="mt-3 rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-[#142D4E]">Add scope</button>
                    @error('scopes')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </fieldset>
            </div>
            <div class="grid gap-4 md:col-span-3 md:grid-cols-4">
                <div>
                    <label class="mb-1 block text-sm font-semibold text-slate-700" for="effective_start_at">Effective Start</label>
                    <input id="effective_start_at" name="effective_start_at" type="datetime-local" required value="{{ old('effective_start_at', $editingAllocation?->effective_start_at?->format('Y-m-d\TH:i') ?? '') }}" class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-slate-700" for="effective_end_at">Effective End</label>
                    <input id="effective_end_at" name="effective_end_at" type="datetime-local" value="{{ old('effective_end_at', $editingAllocation?->effective_end_at?->format('Y-m-d\TH:i') ?? '') }}" class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-slate-700" for="reason">Reason</label>
                    <textarea id="reason" name="reason" rows="2" class="min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('reason') }}</textarea>
                </div>
            </div>
        </div>
        <div class="mt-5 flex justify-end gap-3">
            @if($editingAllocation)
                <a href="{{ route('officer-work-allocations.allocations') }}" class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold">Cancel Edit</a>
            @endif
            <button class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white">{{ $editingAllocation ? 'Replace Allocation' : 'Save Allocation' }}</button>
        </div>
    </form>
    @elseif($editingAllocation)
    <div class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
        Department Managers manage configured Officer allocations in their authorized departments. This record is shown read-only.
    </div>
    @endif

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <form method="GET" action="{{ route('officer-work-allocations.allocations') }}" class="grid gap-3 border-b border-slate-200 p-4 md:grid-cols-4">
            <select name="officer_role_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All Officer Roles</option>
                @foreach($roles as $role)<option value="{{ $role->id }}" @selected((string) request('officer_role_id') === (string) $role->id)>{{ $role->role_name }}</option>@endforeach
            </select>
            <select name="officer_user_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All Officers</option>
                @foreach($filterOfficers as $officer)<option value="{{ $officer->id }}" @selected((string) request('officer_user_id') === (string) $officer->id)>{{ $officer->name }}</option>@endforeach
            </select>
            <select name="designation" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">Primary and Backup</option>
                <option value="PRIMARY" @selected(request('designation') === 'PRIMARY')>Primary</option>
                <option value="BACKUP" @selected(request('designation') === 'BACKUP')>Backup</option>
            </select>
            <select name="responsibility_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All Responsibilities</option>
                @foreach($filterResponsibilities as $responsibility)<option value="{{ $responsibility->id }}" @selected((string) request('responsibility_id') === (string) $responsibility->id)>{{ $responsibility->name }}</option>@endforeach
            </select>
            <select name="department_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All Departments</option>
                @foreach($departments as $department)<option value="{{ $department->id }}" @selected((string) request('department_id') === (string) $department->id)>{{ $department->department_name }}</option>@endforeach
            </select>
            <select name="request_type_id" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All Request Types</option>
                @foreach($requestTypes as $requestType)<option value="{{ $requestType->id }}" @selected((string) request('request_type_id') === (string) $requestType->id)>{{ $requestType->type_name }}</option>@endforeach
            </select>
            <select name="status" class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">All Statuses</option>
                <option value="ACTIVE" @selected(request('status') === 'ACTIVE')>Active</option>
                <option value="INACTIVE" @selected(request('status') === 'INACTIVE')>Inactive</option>
            </select>
            <button class="min-h-10 rounded-lg border border-slate-300 px-4 text-sm font-semibold text-[#142D4E]">Filter</button>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-slate-600"><tr><th class="px-5 py-3">Responsibility</th><th class="px-5 py-3">Officer</th><th class="px-5 py-3">Designation</th><th class="px-5 py-3">Scope</th><th class="px-5 py-3">Status</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($allocations as $allocation)
                    <tr>
                        <td class="px-5 py-3 font-semibold">{{ $allocation->responsibility?->name }}</td>
                        <td class="px-5 py-3">{{ $allocation->officer?->name }}</td>
                        <td class="px-5 py-3">{{ $allocation->designation }}</td>
                        <td class="px-5 py-3">
                            @forelse($allocation->scopes as $scope)
                                <span class="block">{{ $scope->department?->department_name }} — {{ $scope->requestType?->type_name }}</span>
                            @empty
                                <span class="text-slate-400">No scopes</span>
                            @endforelse
                        </td>
                        <td class="px-5 py-3">{{ $allocation->status?->value_code }}</td>
                        <td class="px-5 py-3">
                            @if($allocation->responsibility?->officerRole?->role_name === 'HR Officer')
                                <span class="text-xs text-slate-500">Department Manager managed</span>
                            @elseif(!$allocation->revoked_at)
                                <a class="mr-3 font-semibold text-blue-700 hover:underline" href="{{ route('officer-work-allocations.allocations', array_merge(request()->query(), ['edit' => $allocation->id])) }}">Edit</a>
                                <form method="POST" action="{{ route('officer-work-allocations.allocations.revoke', $allocation) }}" class="flex gap-2">
                                    @csrf
                                    <input name="reason" required placeholder="Revocation reason" class="rounded-lg border border-slate-300 px-2 py-1 text-xs">
                                    <button class="rounded-lg border border-red-200 px-2 py-1 text-xs font-semibold text-red-700">Revoke</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">No work allocations configured.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4">{{ $allocations->links() }}</div>
    </div>

    @if($editingAllocation)
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <h2 class="border-b border-slate-200 px-5 py-4 font-semibold text-[#142D4E]">Allocation History</h2>
            <div class="divide-y divide-slate-100">
                @forelse($editingAllocation->histories as $event)
                    <div class="px-5 py-3 text-sm">
                        <p class="font-semibold">{{ $event->event_type }} · {{ $event->created_at?->format('Y-m-d H:i') }}</p>
                        <p class="text-slate-600">{{ $event->reason }}</p>
                        <p class="text-xs text-slate-500">Scope snapshot: {{ json_encode($event->scope_snapshot) }}</p>
                    </div>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-slate-500">No allocation history available.</p>
                @endforelse
            </div>
        </section>
    @endif
</div>
<template id="allocation-scope-template">
    <div class="allocation-scope-row grid gap-3 md:grid-cols-[1fr_1fr_auto]">
        <select name="scopes[__INDEX__][department_id]" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm" aria-label="Scope department">
            <option value="">Select Department</option>
            @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->department_name }}</option>
            @endforeach
        </select>
        <select name="scopes[__INDEX__][request_type_id]" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm" aria-label="Scope request type">
            <option value="">Select Request Type</option>
            @foreach($requestTypes as $requestType)
                <option value="{{ $requestType->id }}">{{ $requestType->type_name }}</option>
            @endforeach
        </select>
        <button type="button" class="remove-allocation-scope rounded-lg border border-red-200 px-3 py-2 text-sm font-semibold text-red-700">Remove</button>
    </div>
</template>
<script>
    (() => {
        const scopes = document.getElementById('allocation-scopes');
        const template = document.getElementById('allocation-scope-template');
        const addButton = document.getElementById('add-allocation-scope');
        if (!scopes || !template || !addButton) return;

        let nextIndex = scopes.querySelectorAll('.allocation-scope-row').length;
        addButton.addEventListener('click', () => {
            const row = template.content.cloneNode(true);
            row.querySelectorAll('[name]').forEach((field) => {
                field.name = field.name.replace('__INDEX__', String(nextIndex));
            });
            nextIndex += 1;
            scopes.appendChild(row);
        });
        scopes.addEventListener('click', (event) => {
            if (!event.target.closest('.remove-allocation-scope')) return;
            const rows = scopes.querySelectorAll('.allocation-scope-row');
            if (rows.length === 1) {
                rows[0].querySelectorAll('select').forEach((field) => { field.value = ''; });
                return;
            }
            event.target.closest('.allocation-scope-row').remove();
        });
    })();
</script>
@endsection

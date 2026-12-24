@extends('layouts.app')

@section('title', request('focus') === 'request-types' ? 'Responsibility Configuration | EBPAWOS' : 'HR Responsibilities | EBPAWOS')
@section('page-heading', request('focus') === 'request-types' ? 'Responsibility Configuration' : 'HR Responsibilities')
@section('page-description', request('focus') === 'request-types'
    ? 'Configure responsibilities and their eligible Request Types.'
    : 'Configure reusable HR, Finance, and IT request-handling responsibility definitions.')

@section('content')
@php
    $selectedRequestTypeIds = collect(old(
        'request_type_ids',
        $editingResponsibility?->requestTypes->pluck('id')->all()
            ?? $newResponsibilityDefaults['request_type_ids']
            ?? []
    ))->map(static fn ($id): string => (string) $id)->all();
@endphp
<div class="mx-auto max-w-6xl space-y-5">
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif
    <form method="GET" action="{{ route('officer-work-allocations.responsibilities') }}" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 md:grid-cols-4 xl:grid-cols-[1.2fr_1fr_1fr_1fr_auto]">
        <input type="hidden" name="focus" value="{{ request('focus', 'responsibilities') }}">
        <input name="search" value="{{ request('search') }}" placeholder="Search code or name" class="min-h-10 w-full min-w-0 rounded-lg border border-slate-300 px-3 text-sm">
        <select name="officer_role_id" class="min-h-10 w-full min-w-0 rounded-lg border border-slate-300 px-3 text-sm">
            <option value="">All Officer Roles</option>
            @foreach($roles as $role)<option value="{{ $role->id }}" @selected((string) request('officer_role_id') === (string) $role->id)>{{ $role->role_name }}</option>@endforeach
        </select>
        <select name="request_type_id" class="min-h-10 w-full min-w-0 rounded-lg border border-slate-300 px-3 text-sm">
            <option value="">All Request Types</option>
            @foreach($requestTypes as $requestType)<option value="{{ $requestType->id }}" @selected((string) request('request_type_id') === (string) $requestType->id)>{{ $requestType->type_name }}</option>@endforeach
        </select>
        <select name="status" class="min-h-10 w-full min-w-0 rounded-lg border border-slate-300 px-3 text-sm">
            <option value="">All Statuses</option>
            <option value="ACTIVE" @selected(request('status') === 'ACTIVE')>Active</option>
            <option value="INACTIVE" @selected(request('status') === 'INACTIVE')>Inactive</option>
        </select>
        <button class="min-h-10 rounded-lg bg-[#142D4E] px-5 text-sm font-semibold text-white transition hover:bg-[#285CA3] md:col-span-4 xl:col-span-1">Filter</button>
    </form>

    <form method="POST" action="{{ route('officer-work-allocations.responsibilities.save') }}" class="rounded-xl border border-slate-200 bg-white p-5">
        @csrf
        @if($editingResponsibility)
            <input type="hidden" name="id" value="{{ $editingResponsibility->id }}">
        @endif
        <div class="grid gap-x-8 gap-y-5 md:grid-cols-2">
            <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="name">Responsibility Name</label>
                <input id="name" name="name" value="{{ old('name', $editingResponsibility?->name ?? $newResponsibilityDefaults['name'] ?? '') }}" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="code">Responsibility Code</label>
                <input id="code" name="code" value="{{ old('code', $editingResponsibility?->code ?? $newResponsibilityDefaults['code'] ?? '') }}" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm" placeholder="HR_LEAVE">
            </div>
            <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="officer_role_id">Officer Role</label>
                <select id="officer_role_id" name="officer_role_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="">Select Role</option>
                    @foreach($roles as $role)<option value="{{ $role->id }}" @selected((string) old('officer_role_id', $editingResponsibility?->officer_role_id ?? $newResponsibilityDefaults['officer_role_id'] ?? '') === (string) $role->id)>{{ $role->role_name }}</option>@endforeach
                </select>
            </div>
            <div>
                <span id="request_type_ids_label" class="mb-1 block text-sm font-semibold text-slate-700">Associated Request Types</span>
                <details class="group relative" data-request-type-dropdown>
                    <summary aria-labelledby="request_type_ids_label"
                        class="flex min-h-11 cursor-pointer list-none items-center justify-between rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        <span data-request-type-summary>{{ count($selectedRequestTypeIds) ? count($selectedRequestTypeIds).' selected' : 'Select Request Types' }}</span>
                        <svg class="h-4 w-4 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.09 1.032l-4.25 4.5a.75.75 0 0 1-1.09 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" />
                        </svg>
                    </summary>
                    <div class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white p-2 shadow-lg"
                        role="group" aria-labelledby="request_type_ids_label">
                        @forelse($requestTypes as $requestType)
                            <label for="request_type_{{ $requestType->id }}" class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-2 text-sm text-slate-700 hover:bg-slate-50">
                                <input id="request_type_{{ $requestType->id }}" type="checkbox" name="request_type_ids[]"
                                    value="{{ $requestType->id }}" data-request-type-option
                                    @checked(in_array((string) $requestType->id, $selectedRequestTypeIds, true))
                                    class="rounded border-slate-300 text-[#285CA3] focus:ring-blue-300">
                                {{ $requestType->type_name }}
                            </label>
                        @empty
                            <p class="px-2 py-3 text-sm text-slate-500">No active Request Types available.</p>
                        @endforelse
                    </div>
                </details>
                <p class="mt-1 text-xs text-slate-500">
                    Choose one or more active types.
                    <a href="{{ route('request-types.index') }}" class="font-semibold text-blue-700 hover:underline">Manage Request Types</a>
                </p>
                @error('request_type_ids')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div class="md:col-span-2">
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="description">Description</label>
                <textarea id="description" name="description" rows="3" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('description', $editingResponsibility?->description ?? '') }}</textarea>
            </div>
        </div>
        <label class="mt-4 flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editingResponsibility?->is_active ?? true))>
            Active
        </label>
        <div class="mt-5 flex justify-end">
            @if($editingResponsibility)
                <a href="{{ route('officer-work-allocations.responsibilities', ['focus' => request('focus', 'responsibilities')]) }}" class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold">Cancel Edit</a>
            @endif
            <button class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white">{{ $editingResponsibility ? 'Update Responsibility' : 'Save Responsibility' }}</button>
        </div>
    </form>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">Configured Responsibilities</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-slate-600">
                    <tr><th class="px-5 py-3">Code</th><th class="px-5 py-3">Name</th><th class="px-5 py-3">Role</th><th class="px-5 py-3">Request Types</th><th class="px-5 py-3">Status</th><th class="px-5 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($responsibilities as $responsibility)
                    <tr>
                        <td class="px-5 py-3 font-semibold">{{ $responsibility->code }}</td>
                        <td class="px-5 py-3">{{ $responsibility->name }}</td>
                        <td class="px-5 py-3">{{ $responsibility->officerRole?->role_name }}</td>
                        <td class="px-5 py-3">{{ $responsibility->requestTypes->pluck('type_name')->implode(', ') }}</td>
                        <td class="px-5 py-3">{{ $responsibility->is_active ? 'Active' : 'Inactive' }}</td>
                        <td class="px-5 py-3"><a class="font-semibold text-blue-700 hover:underline" href="{{ route('officer-work-allocations.responsibilities', ['edit' => $responsibility->id, 'focus' => request('focus', 'responsibilities')]) }}">Edit / History</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">No responsibilities configured.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4">{{ $responsibilities->links() }}</div>
    </div>

    @if($editingResponsibility)
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <h2 class="border-b border-slate-200 px-5 py-4 font-semibold text-[#142D4E]">Responsibility History</h2>
            <div class="divide-y divide-slate-100">
                @forelse($responsibilityHistory as $event)
                    <div class="px-5 py-3 text-sm">
                        <p class="font-semibold">{{ $event->action }} · {{ $event->actor_name ?? 'System' }}</p>
                        <p class="text-slate-600">{{ $event->description }}</p>
                        <p class="text-xs text-slate-500">{{ $event->created_at }}</p>
                    </div>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-slate-500">No history available.</p>
                @endforelse
            </div>
        </section>
    @endif
</div>

@push('scripts')
<script>
    (() => {
        const dropdown = document.querySelector('[data-request-type-dropdown]');
        if (!dropdown) return;

        const summary = dropdown.querySelector('[data-request-type-summary]');
        const options = Array.from(dropdown.querySelectorAll('[data-request-type-option]'));
        const updateSummary = () => {
            const selectedCount = options.filter((option) => option.checked).length;
            summary.textContent = selectedCount ? `${selectedCount} selected` : 'Select Request Types';
        };

        options.forEach((option) => option.addEventListener('change', updateSummary));
    })();
</script>
@endpush
@endsection

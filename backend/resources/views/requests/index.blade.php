@extends('layouts.app')

@section('title', 'Requests | EBPAWOS')
@section('page-heading', 'Requests')
@section('page-description', 'Review requests within your selected role access scope.')

@section('content')
<div class="space-y-5">
    @if(session('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
        {{ session('success') }}
    </div>
    @endif

    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">
                {{ $selectedRole->role_name === 'Employee/Requester' ? 'My Requests' : 'Authorized Requests' }}
            </h1>
            <p class="mt-1 text-sm text-slate-500">
                @if($selectedRole->role_name === 'Employee/Requester')
                    Only requests submitted by your account are shown.
                @else
                    Results are limited to requests authorized for your selected role.
                @endif
            </p>
        </div>
        @can('requests.submit')
        <a href="{{ route('requests.create') }}"
            class="inline-flex min-h-11 items-center justify-center rounded-lg bg-[#142D4E] px-4 text-sm font-semibold text-white hover:bg-[#285CA3]">
            Submit Request
        </a>
        @endcan
    </div>

    <x-filters.form action="{{ route('requests.index') }}" class="flex flex-col gap-3 lg:flex-row lg:flex-wrap">
        <x-filters.search
            :value="$filters['search']"
            placeholder="Search request number, title, type, or requester..." />
        <x-filters.select
            name="department_id"
            label="Department"
            all-label="All Authorized Departments"
            option-label="department_name"
            :options="$departments"
            :value="$filters['department_id']" />
        <x-filters.select
            name="request_type_id"
            label="Request Type"
            all-label="All Authorized Types"
            option-label="type_name"
            :options="$requestTypes"
            :value="$filters['request_type_id']" />
        <x-filters.select
            name="status_id"
            label="Status"
            all-label="All Authorized Statuses"
            :options="$statuses"
            :value="$filters['status_id']" />
        @if($requesters->count() > 1)
            <x-filters.select
                name="requester_id"
                label="Requester"
                all-label="All Authorized Requesters"
                option-label="name"
                :options="$requesters"
                :value="$filters['requester_id']" />
        @endif
        <x-filters.date-range
            :from="$filters['date_from']"
            :to="$filters['date_to']" />
        <x-filters.select
            name="sort_by"
            label="Sort By"
            all-label="Default Sort"
            :options="[
                ['id' => 'submitted_at', 'label' => 'Submitted'],
                ['id' => 'created_at', 'label' => 'Created'],
                ['id' => 'reference_number', 'label' => 'Request Number'],
                ['id' => 'title', 'label' => 'Title'],
            ]"
            :value="$filters['sort_by']" />
        <x-filters.select
            name="sort_direction"
            label="Direction"
            all-label="Default Direction"
            :options="[['id' => 'asc', 'label' => 'Ascending'], ['id' => 'desc', 'label' => 'Descending']]"
            :value="$filters['sort_direction']" />
        <x-filters.page-size :value="$filters['per_page']" />
        <div class="flex items-end gap-2">
            <x-filters.apply>Apply</x-filters.apply>
            <x-filters.reset
                href="{{ route('requests.index') }}"
                :active="count($activeFilterLabels) > 0">Reset</x-filters.reset>
        </div>
    </x-filters.form>
    <x-filters.active :filters="$activeFilterLabels" />

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full divide-y divide-slate-100">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Reference</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Request Type</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Title</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Requester</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Department</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Status</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Submitted</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($requests as $requestItem)
                    <tr class="hover:bg-slate-50">
                        <td class="whitespace-nowrap px-5 py-4 text-sm font-semibold text-[#285CA3]">
                            <a href="{{ route('requests.show', $requestItem) }}">{{ $requestItem->reference_number }}</a>
                        </td>
                        <td class="px-5 py-4 text-sm text-slate-700">{{ $requestItem->requestType?->type_name ?? 'Unavailable' }}</td>
                        <td class="px-5 py-4 text-sm text-slate-700">{{ $requestItem->title }}</td>
                        <td class="px-5 py-4 text-sm text-slate-700">{{ $requestItem->user?->name ?? 'Unavailable' }}</td>
                        <td class="px-5 py-4 text-sm text-slate-700">{{ $requestItem->department?->department_name ?? 'Unavailable' }}</td>
                        <td class="px-5 py-4 text-sm text-slate-700">{{ $requestItem->status?->label ?? $requestItem->status?->value_code ?? 'Unknown' }}</td>
                        <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">{{ $requestItem->submitted_at?->format('d M Y, H:i') ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">
                            No requests match your authorized scope and filters.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-3">{{ $requests->links() }}</div>
    </div>
</div>
@endsection

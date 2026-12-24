@extends('layouts.app')

@section('content')
<div class="space-y-6">

    {{-- Page Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#142D4E]">
                Workflow Management
            </h1>
            <p class="mt-1 text-sm text-slate-500">
                Configure and manage approval workflows for request types.
            </p>
        </div>

        @can('workflows.create')
            <a href="{{ route('workflows.create') }}"
                class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
                <span class="mr-2 text-lg leading-none">+</span>
                Create Workflow
            </a>
        @endcan
    </div>


    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <p class="font-semibold">Unable to complete the workflow action.</p>
            <ul class="mt-1 list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-filters.form action="{{ route('workflows.index') }}" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-filters.search
            :value="$filters['search'] ?? ''"
            placeholder="Search workflow name, description, or request type..." />
        <x-filters.select
            name="request_type_id"
            label="Request Type"
            all-label="All Request Types"
            option-label="type_name"
            :options="$requestTypes"
            :value="$filters['request_type_id'] ?? ''" />
        <x-filters.select
            name="status_id"
            label="Workflow Status"
            all-label="All Statuses"
            :options="$workflowStatuses"
            :value="$filters['status_id'] ?? ''" />
        <x-filters.select
            name="version_number"
            label="Version"
            all-label="All Versions"
            :options="collect($versionNumbers)->map(fn ($number) => ['id' => $number, 'label' => 'Version '.$number])"
            :value="$filters['version_number'] ?? ''" />
        <x-filters.select
            name="publication_status_id"
            label="Publication Status"
            all-label="All Publication Statuses"
            :options="$publicationStatuses"
            :value="$filters['publication_status_id'] ?? ''" />
        <x-filters.date-range
            :from="$filters['date_from'] ?? ''"
            :to="$filters['date_to'] ?? ''" />
        <div class="flex items-end gap-2">
            <x-filters.apply>Apply</x-filters.apply>
            <x-filters.reset
                href="{{ route('workflows.index') }}"
                :active="true">Clear</x-filters.reset>
        </div>
    </x-filters.form>
    <x-filters.active :filters="$activeFilterLabels" />

    {{-- Workflow Table --}}
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
            <div>
                <h2 class="text-base font-bold text-[#142D4E]">
                    Workflow List
                </h2>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $workflows->total() }} workflow(s) found
                </p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-[1100px] w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Workflow Name
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Request Type
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Versions
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Status
                        </th>
                        <th class="px-6 py-4 text-right text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Actions
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($workflows as $workflow)
                        @php
                            $status = strtoupper($workflow->status?->value_code ?? '');
                        @endphp

                        <tr class="transition hover:bg-slate-50">
                            <td class="px-5 py-4">
                                <div class="text-sm font-semibold text-slate-800">
                                    {{ $workflow->workflow_name }}
                                </div>
                                <div class="description-clamp mt-1 max-w-sm text-xs text-slate-500"
                                    title="{{ $workflow->description ?: 'No description provided' }}">
                                    {{ $workflow->description ?: 'No description provided' }}
                                </div>
                            </td>

                            <td class="px-5 py-4 text-sm text-slate-500">
                                {{ $workflow->requestType?->type_name ?? '—' }}
                            </td>

                            <td class="px-5 py-4 text-center text-sm tabular-nums text-slate-600">
                                {{ $workflow->versions_count }}
                            </td>

                            <td class="px-7 py-4 text-center">
                                @if ($status === 'ACTIVE')
                                    <span class="inline-flex rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">
                                        Active
                                    </span>
                                @elseif ($status === 'DRAFT')
                                    <span class="inline-flex rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700">
                                        Draft
                                    </span>
                                @elseif ($status === 'INACTIVE')
                                    <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                                        Inactive
                                    </span>
                                @elseif ($status === 'ARCHIVED')
                                    <span class="inline-flex rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-700">
                                        Archived
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                                        Unknown
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-4">
                                <x-table.actions :label="'Actions for '.$workflow->workflow_name">
                                    @can('workflows.view')
                                        <a href="{{ route('workflows.versions.index', $workflow) }}"
                                            class="rounded-md border border-blue-200 px-3 py-1.5 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
                                            Manage Versions
                                        </a>
                                    @endcan

                                    @if ($status !== 'ARCHIVED')
                                        @can('workflows.update')
                                            <a href="{{ route('workflows.edit', $workflow) }}"
                                                class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100">
                                                Edit
                                            </a>
                                        @endcan

                                        @if ($status === 'ACTIVE')
                                            @can('workflows.deactivate')
                                                <form method="POST"
                                                    action="{{ route('workflows.deactivate', $workflow) }}"
                                                    data-confirm-title="{{ __('Confirm workflow action') }}"
                                                    data-confirm-message="{{ __('Are you sure you want to deactivate the workflow :workflow?', ['workflow' => $workflow->workflow_name]) }}"
                                                    data-confirm-continue-label="{{ __('Deactivate') }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit"
                                                        class="rounded-md border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-50">
                                                        Deactivate
                                                    </button>
                                                </form>
                                            @endcan
                                        @elseif ($status === 'INACTIVE')
                                            @can('workflows.activate')
                                                <form method="POST"
                                                    action="{{ route('workflows.reactivate', $workflow) }}"
                                                    data-confirm-title="{{ __('Confirm workflow action') }}"
                                                    data-confirm-message="{{ __('Are you sure you want to reactivate the workflow :workflow?', ['workflow' => $workflow->workflow_name]) }}"
                                                    data-confirm-continue-label="{{ __('Reactivate') }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit"
                                                        class="rounded-md border border-emerald-200 px-3 py-1.5 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-50">
                                                        Reactivate
                                                    </button>
                                                </form>
                                            @endcan
                                        @else
                                            @can('workflows.activate')
                                                <form method="POST"
                                                    action="{{ route('workflows.activate', $workflow) }}"
                                                    data-confirm-title="{{ __('Confirm workflow action') }}"
                                                    data-confirm-message="{{ __('Are you sure you want to activate the workflow :workflow?', ['workflow' => $workflow->workflow_name]) }}"
                                                    data-confirm-continue-label="{{ __('Activate') }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit"
                                                        class="rounded-md border border-emerald-200 px-3 py-1.5 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-50">
                                                        Activate
                                                    </button>
                                                </form>
                                            @endcan
                                        @endif
                                    @else
                                        <span class="text-xs text-slate-400">
                                            No actions available
                                        </span>
                                    @endif
                                </x-table.actions>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-14 text-center">
                                <div class="text-sm font-semibold text-slate-700">
                                    No workflows found
                                </div>
                                <p class="mt-1 text-sm text-slate-500">
                                    Create a workflow to start configuring approval processes.
                                </p>

                                @can('workflows.create')
                                    <a href="{{ route('workflows.create') }}"
                                        class="mt-4 inline-flex rounded-lg bg-[#142D4E] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                                        Create Your First Workflow
                                    </a>
                                @endcan
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($workflows->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">
                {{ $workflows->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
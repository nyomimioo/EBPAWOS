@extends('layouts.app')

@section('title', 'Workflow Rules | EBPAWOS')
@section('page-heading', 'Workflow Rule Management')
@section('page-description', 'Configure conditional workflow routing rules.')

@section('content')
<div class="space-y-5">
@if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <p class="font-semibold">Unable to complete the workflow rule action.</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">Workflow Rules</h1>
            <p class="mt-1 text-sm text-slate-500">
                Configure routing rules for {{ $workflow->workflow_name }}.
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('workflows.versions.index', $workflow) }}"
                class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                Back to Versions
            </a>

            <a href="{{ route('workflows.versions.steps.index', [$workflow, $version]) }}"
                class="inline-flex items-center justify-center rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-semibold text-[#285CA3] transition hover:bg-blue-50">
                Manage Steps
            </a>

            @if($version->status?->value_code === 'DRAFT')
            @can('workflows.update')
            <a href="{{ route('workflows.versions.rules.create', [$workflow, $version]) }}"
                class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
                + Add Rule
            </a>
            @endcan
            @endif
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Workflow Name</p>
                <p class="mt-1 text-sm font-semibold text-slate-800">{{ $workflow->workflow_name }}</p>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Request Type</p>
                <p class="mt-1 text-sm font-semibold text-slate-800">{{ $workflow->requestType?->type_name ?? 'Unavailable' }}</p>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Version Status</p>
                <p class="mt-1 text-sm font-semibold text-slate-800">{{ $version->status?->value_code ?? 'Unknown' }}</p>
            </div>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <div>
                <h2 class="font-semibold text-[#142D4E]">Rule Configuration</h2>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $rules->count() }} rule(s) found
                </p>
            </div>
            <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#285CA3]">
                Conditional Routing
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[1000px] divide-y divide-slate-100 text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-4 font-semibold">Priority</th>
                        <th class="px-5 py-4 font-semibold">Rule Name</th>
                        <th class="px-5 py-4 font-semibold">Target Route</th>
                        <th class="px-5 py-4 font-semibold">Conditions</th>
                        <th class="px-5 py-4 font-semibold">Status</th>
                        <th class="px-5 py-4 font-semibold">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100">
                    @forelse($rules as $rule)
                    <tr class="transition hover:bg-slate-50/70">
                        <td class="whitespace-nowrap px-5 py-4">
                            <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-blue-50 text-xs font-bold text-[#285CA3]">
                                {{ $rule->priority }}
                            </span>
                        </td>

                        <td class="px-5 py-4 font-semibold text-slate-800">
                            {{ $rule->rule_name }}
                        </td>

                        <td class="px-5 py-4 text-slate-600">
                            {{ $rule->targetApprovalRoute?->route_name ?? 'Not configured' }}
                        </td>

                        <td class="px-5 py-4">
                            <div class="flex flex-col items-start gap-1">
                                <span class="text-slate-600">
                                    {{ $rule->conditions->count() }} condition(s)
                                </span>
                                <a href="{{ route('workflows.versions.rules.conditions.index', [$workflow, $version, $rule]) }}"
                                    class="text-xs font-semibold text-[#285CA3] hover:underline">
                                    Manage Conditions &rarr;
                                </a>
                            </div>
                        </td>

                        <td class="whitespace-nowrap px-5 py-4">
                            @if($rule->is_active)
                            <span class="inline-flex rounded-full bg-green-50 px-3 py-1 text-xs font-semibold text-green-700">
                                Active
                            </span>
                            @else
                            <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                                Inactive
                            </span>
                            @endif
                        </td>

                        <td class="whitespace-nowrap px-5 py-4">
                            <x-table.actions :label="'Actions for '.$rule->rule_name">
                                @if($version->status?->value_code === 'DRAFT')
                                @can('workflows.update')
                                <a href="{{ route('workflows.versions.rules.edit', [$workflow, $version, $rule]) }}"
                                    class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
                                    Edit
                                </a>
                                @endcan
                                @endif

                                @if($version->status?->value_code === 'DRAFT')
                                    @can('workflows.update')
                                    @if($rule->is_active)
                                    <form method="POST"
                                        action="{{ route('workflows.versions.rules.deactivate', [$workflow, $version, $rule]) }}"
                                        data-confirm-message="{{ __('Deactivate this workflow rule? The rule will be retained for audit history.') }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                            class="rounded-lg border border-amber-200 px-3 py-2 text-xs font-semibold text-amber-700 transition hover:bg-amber-50">
                                            Deactivate
                                        </button>
                                    </form>
                                    @else
                                    <form method="POST"
                                        action="{{ route('workflows.versions.rules.reactivate', [$workflow, $version, $rule]) }}"
                                        data-confirm-message="{{ __('Reactivate this workflow rule?') }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                            class="rounded-lg border border-green-200 px-3 py-2 text-xs font-semibold text-green-700 transition hover:bg-green-50">
                                            Reactivate
                                        </button>
                                    </form>
                                    @endif
                                    @endcan
                                @else
                                    <span class="text-xs text-slate-400">Read only</span>
                                @endif
                            </x-table.actions>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-14 text-center">
                            <h3 class="font-semibold text-slate-700">No workflow rules configured</h3>
                            <p class="mt-1 text-sm text-slate-500">
                                Add rules to route requests according to their submitted data.
                            </p>

                            @if($version->status?->value_code === 'DRAFT')
                            @can('workflows.update')
                            <a href="{{ route('workflows.versions.rules.create', [$workflow, $version]) }}"
                                class="mt-4 inline-flex rounded-lg bg-[#142D4E] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                                Add First Rule
                            </a>
                            @endcan
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
            Rules are evaluated by ascending priority. Inactive rules are retained for audit history and are not evaluated.
        </div>
    </div>
</div>
@endsection



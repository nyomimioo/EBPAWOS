@extends('layouts.app')

@section('title', 'Workflow Rule Conditions | EBPAWOS')
@section('page-heading', 'Workflow Rule Condition Management')
@section('page-description', 'Configure the conditions used to evaluate workflow routing rules.')

@section('content')
<div class="space-y-5">
    @if(session('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
        {{ session('success') }}
    </div>
    @endif

    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <p class="font-semibold">Unable to complete the condition action.</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">Rule Conditions</h1>
            <p class="mt-1 text-sm text-slate-500">
                Manage conditions for {{ $rule->rule_name }}.
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('workflows.versions.rules.index', [$workflow, $version]) }}"
                class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                Back to Rules
            </a>

            @if($version->status?->value_code === 'DRAFT')
            @can('workflows.update')
            <a href="{{ route('workflows.versions.rules.conditions.create', [$workflow, $version, $rule]) }}"
                class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
                + Add Condition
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
                <p class="mt-1 text-sm font-semibold text-slate-800">
                    {{ $workflow->requestType?->type_name ?? 'Unavailable' }}
                </p>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Version / Rule</p>
                <p class="mt-1 text-sm font-semibold text-slate-800">
                    {{ $version->version_number }} · {{ $rule->rule_name }}
                </p>
            </div>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <div>
                <h2 class="font-semibold text-[#142D4E]">Condition Configuration</h2>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $conditions->count() }} condition(s) found
                </p>
            </div>

            <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#285CA3]">
                AND Logic
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] divide-y divide-slate-100 text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-4 font-semibold">Order</th>
                        <th class="px-5 py-4 font-semibold">Field</th>
                        <th class="px-5 py-4 font-semibold">Operator</th>
                        <th class="px-5 py-4 font-semibold">Condition Value</th>
                        <th class="px-5 py-4 font-semibold">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100">
                    @forelse($conditions as $condition)
                    <tr class="transition hover:bg-slate-50/70">
                        <td class="whitespace-nowrap px-5 py-4">
                            <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-blue-50 text-xs font-bold text-[#285CA3]">
                                {{ $condition->condition_order }}
                            </span>
                        </td>

                        <td class="px-5 py-4 font-semibold text-slate-800">
                            {{ str($condition->field_key)->replace('_', ' ')->title() }}
                            <p class="mt-1 text-xs font-normal text-slate-400">
                                {{ $condition->field_key }}
                            </p>
                        </td>

                        <td class="whitespace-nowrap px-5 py-4 text-slate-600">
                            {{ str($condition->operator)->replace('_', ' ')->title() }}
                        </td>

                        <td class="px-5 py-4 text-slate-600">
                            @if($condition->operator === 'BETWEEN')
                                <span>{{ $condition->condition_value }}</span>
                                <span class="mx-1 text-slate-400">to</span>
                                <span>{{ $condition->condition_value_to }}</span>
                            @else
                                {{ $condition->condition_value }}
                            @endif
                        </td>

                        <td class="whitespace-nowrap px-5 py-4">
                            @if($version->status?->value_code === 'DRAFT')
                            @can('workflows.update')
                            <div class="flex items-center gap-2">
                                <a href="{{ route('workflows.versions.rules.conditions.edit', [$workflow, $version, $rule, $condition]) }}"
                                    class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
                                    Edit
                                </a>

                                <form method="POST"
                                    action="{{ route('workflows.versions.rules.conditions.destroy', [$workflow, $version, $rule, $condition]) }}"
                                    onsubmit="return confirm('Delete this condition? This action will be recorded in the audit log.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                        class="rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-700 transition hover:bg-red-50">
                                        Delete
                                    </button>
                                </form>
                            </div>
                            @endcan
                            @else
                            <span class="text-xs text-slate-400">Read only</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-5 py-14 text-center">
                            <h3 class="font-semibold text-slate-700">No conditions configured</h3>
                            <p class="mt-1 text-sm text-slate-500">
                                Add conditions to define when this workflow rule should match.
                            </p>

                            @if($version->status?->value_code === 'DRAFT')
                            @can('workflows.update')
                            <a href="{{ route('workflows.versions.rules.conditions.create', [$workflow, $version, $rule]) }}"
                                class="mt-4 inline-flex rounded-lg bg-[#142D4E] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                                Add First Condition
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
            All conditions in this rule must match (AND logic). Conditions are evaluated in ascending order.
        </div>
    </div>
</div>
@endsection

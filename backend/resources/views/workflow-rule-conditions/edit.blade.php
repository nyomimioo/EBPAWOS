@extends('layouts.app')

@section('title', 'Edit Workflow Rule Condition | EBPAWOS')
@section('page-heading', 'Edit Workflow Rule Condition')
@section('page-description', 'Update the condition used to evaluate this workflow rule.')

@section('content')
<div class="space-y-5">
    <div>
        <a href="{{ route('workflows.versions.rules.conditions.index', [$workflow, $version, $rule]) }}"
            class="text-sm font-semibold text-[#285CA3] hover:underline">
            &larr; Back to Conditions
        </a>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="mb-5 border-b border-slate-100 pb-4">
            <h2 class="text-lg font-bold text-[#142D4E]">Condition Information</h2>
            <p class="mt-1 text-sm text-slate-500">
                Update the field, operator, and value used by this rule.
            </p>
        </div>

        <form method="POST"
            action="{{ route('workflows.versions.rules.conditions.update', [$workflow, $version, $rule, $condition]) }}"
            class="space-y-6">
            @csrf
            @method('PUT')

            @include('workflow-rule-conditions._form')

            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-5">
                <a href="{{ route('workflows.versions.rules.conditions.index', [$workflow, $version, $rule]) }}"
                    class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                    Cancel
                </a>

                <button type="submit"
                    @disabled(empty($fields))
                    class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3] disabled:cursor-not-allowed disabled:opacity-50">
                    Update Condition
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

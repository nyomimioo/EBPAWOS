@extends('layouts.app')

@section('title', 'Add Workflow Rule | EBPAWOS')
@section('page-heading', 'Add Workflow Rule')
@section('page-description', 'Create a rule for selecting the appropriate workflow version.')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <div>
        <a href="{{ route('workflows.versions.rules.index', [$workflow, $version]) }}"
            class="text-sm font-semibold text-[#285CA3] hover:underline">
            ? Back to Workflow Rules
        </a>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="mb-6 border-b border-slate-100 pb-4">
            <h2 class="font-semibold text-[#142D4E]">Rule Details</h2>
            <p class="mt-1 text-xs text-slate-500">
                {{ $workflow->workflow_name }} · Version {{ $version->version_number }}
            </p>
        </div>

        <form method="POST"
            action="{{ route('workflows.versions.rules.store', [$workflow, $version]) }}"
            class="space-y-5">
            @csrf
            @include('workflow-rules._form', ['submitLabel' => 'Create Rule'])
        </form>
    </div>
</div>
@endsection

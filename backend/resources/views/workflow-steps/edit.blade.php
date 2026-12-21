@extends('layouts.app')

@section('title', 'Edit Workflow Step | EBPAWOS')
@section('page-heading', 'Edit Workflow Step')
@section('page-description', 'Update this approval step in the draft workflow version.')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <div>
        <a href="{{ route('workflows.versions.steps.index', [$workflow, $version]) }}"
            class="text-sm font-semibold text-[#285CA3] hover:underline">
            ← Back to Workflow Steps
        </a>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="mb-6 border-b border-slate-100 pb-4">
            <h2 class="font-semibold text-[#142D4E]">Step Details</h2>
            <p class="mt-1 text-xs text-slate-500">
                {{ $workflow->workflow_name }} · Version {{ $version->version_number }}
            </p>
            <p class="mt-1 text-sm font-semibold text-[#285CA3]">
                Current Approval Route: {{ $step->approvalRoute?->route_name ?? 'Legacy route' }}
            </p>
        </div>

        <form method="POST" action="{{ route('workflows.versions.steps.update', [$workflow, $version, $step]) }}" class="space-y-5">
            @csrf
            @method('PUT')
            @include('workflow-steps._form', ['submitLabel' => 'Save Changes'])
        </form>
    </div>
</div>
@endsection
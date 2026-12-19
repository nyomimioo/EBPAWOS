@extends('layouts.app')

@section('title', 'Request Details | EBPAWOS')
@section('page-heading', 'Request Details')
@section('page-description', 'Review the status and initial assignment for your request.')

@section('content')
<div class="mx-auto max-w-4xl space-y-5">
    @if(session('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
        {{ session('success') }}
    </div>
    @endif

    <div class="flex items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">{{ $requestItem->title }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $requestItem->reference_number }}</p>
        </div>
        <a href="{{ route('requests.index') }}"
            class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">
            My Requests
        </a>
    </div>

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <dl class="grid gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Request Type</dt>
                <dd class="mt-1 text-sm font-medium text-slate-800">{{ $requestItem->requestType?->type_name ?? 'Unavailable' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Status</dt>
                <dd class="mt-1 text-sm font-medium text-slate-800">{{ $requestItem->status?->label ?? $requestItem->status?->value_code ?? 'Unknown' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Submitted</dt>
                <dd class="mt-1 text-sm font-medium text-slate-800">{{ $requestItem->submitted_at?->format('d M Y, H:i') ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Pinned Workflow Version</dt>
                <dd class="mt-1 text-sm font-medium text-slate-800">
                    @if($requestItem->workflowInstance?->workflowVersion)
                    {{ $requestItem->workflowInstance->workflowVersion->workflow?->workflow_name }}
                    · V{{ $requestItem->workflowInstance->workflowVersion->version_number }}
                    @else
                    Unavailable
                    @endif
                </dd>
            </div>
        </dl>

        @if($requestItem->description)
        <div class="mt-5 border-t border-slate-100 pt-4">
            <h2 class="text-sm font-semibold text-slate-700">Description</h2>
            <p class="mt-2 whitespace-pre-wrap text-sm text-slate-600">{{ $requestItem->description }}</p>
        </div>
        @endif

        @if($requestItem->request_data)
        <div class="mt-5 border-t border-slate-100 pt-4">
            <h2 class="text-sm font-semibold text-slate-700">Submitted information</h2>
            <dl class="mt-3 grid gap-3 sm:grid-cols-2">
                @foreach($requestItem->request_data as $key => $value)
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ str($key)->replace('_', ' ')->title() }}</dt>
                    <dd class="mt-1 break-words text-sm text-slate-700">{{ is_scalar($value) ? $value : json_encode($value) }}</dd>
                </div>
                @endforeach
            </dl>
        </div>
        @endif
    </section>

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-base font-bold text-[#142D4E]">Initial approval task</h2>
        @forelse($requestItem->tasks as $task)
        <div class="mt-3 rounded-lg bg-slate-50 p-4">
            <p class="text-sm font-semibold text-slate-800">{{ $task->task_title }}</p>
            <p class="mt-1 text-sm text-slate-600">
                Step: {{ $task->workflowStep?->step_name ?? 'Unavailable' }}
                · Assigned to {{ $task->assignee?->name ?? 'Unavailable' }}
            </p>
        </div>
        @empty
        <p class="mt-2 text-sm text-slate-500">No approval task is available.</p>
        @endforelse
    </section>
</div>
@endsection

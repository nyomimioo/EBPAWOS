@extends('layouts.app')

@section('title', 'Approval Task | EBPAWOS')
@section('page-heading', 'Approval Task')
@section('page-description', 'Review the request and record your workflow decision.')

@section('content')
<div class="mx-auto max-w-4xl space-y-5">
    @if(session('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h1 class="text-xl font-bold text-[#142D4E]">{{ $task->task_title }}</h1>
        <p class="mt-1 text-sm text-slate-500">
            {{ $task->request?->reference_number }} · {{ $task->request?->requestType?->type_name }}
        </p>
        <dl class="mt-5 grid gap-4 sm:grid-cols-2">
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Requester</dt><dd class="mt-1 text-sm text-slate-800">{{ $task->request?->user?->name }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Department</dt><dd class="mt-1 text-sm text-slate-800">{{ $task->request?->department?->department_name }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Workflow step</dt><dd class="mt-1 text-sm text-slate-800">{{ $task->workflowStep?->step_name }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Status</dt><dd class="mt-1 text-sm text-slate-800">{{ $task->status?->label ?? $task->status?->value_code }}</dd></div>
        </dl>
        <h2 class="mt-5 border-t border-slate-100 pt-4 text-sm font-semibold text-slate-700">{{ $task->request?->title }}</h2>
        @if($task->request?->description)
        <p class="mt-2 whitespace-pre-wrap text-sm text-slate-600">{{ $task->request->description }}</p>
        @endif
        @if($task->request?->request_data)
        <dl class="mt-4 grid gap-3 sm:grid-cols-2">
            @foreach($task->request->request_data as $key => $value)
            <div><dt class="text-xs font-semibold uppercase text-slate-500">{{ str($key)->replace('_', ' ')->title() }}</dt><dd class="mt-1 break-words text-sm text-slate-700">{{ is_scalar($value) ? $value : json_encode($value) }}</dd></div>
            @endforeach
        </dl>
        @endif
    </section>

    @if(in_array($task->status?->value_code, ['PENDING', 'IN_PROGRESS'], true))
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-base font-bold text-[#142D4E]">Record a decision</h2>
        <div class="mt-4 grid gap-4 md:grid-cols-3">
            @can('approvals.approve')
            <form method="POST" action="{{ route('tasks.approve', $task) }}" class="space-y-3">
                @csrf
                <label class="block text-sm font-semibold text-slate-700">Approval comments (optional)
                    <textarea name="comments" rows="3" maxlength="2000" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('comments') }}</textarea>
                </label>
                <button class="min-h-10 rounded-lg bg-green-700 px-4 text-sm font-semibold text-white">Approve</button>
            </form>
            @endcan
            @can('approvals.reject')
            <form method="POST" action="{{ route('tasks.reject', $task) }}" class="space-y-3">
                @csrf
                <label class="block text-sm font-semibold text-slate-700">Rejection reason
                    <textarea name="comments" rows="3" maxlength="2000" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('comments') }}</textarea>
                </label>
                <button class="min-h-10 rounded-lg bg-red-700 px-4 text-sm font-semibold text-white">Reject</button>
            </form>
            @endcan
            @can('approvals.return')
            <form method="POST" action="{{ route('tasks.return', $task) }}" class="space-y-3">
                @csrf
                <label class="block text-sm font-semibold text-slate-700">Correction reason
                    <textarea name="comments" rows="3" maxlength="2000" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('comments') }}</textarea>
                </label>
                <button class="min-h-10 rounded-lg bg-amber-700 px-4 text-sm font-semibold text-white">Return for correction</button>
            </form>
            @endcan
        </div>
    </section>
    @endif
    <a href="{{ route('tasks.index') }}" class="inline-flex text-sm font-semibold text-[#285CA3] hover:underline">Back to approval tasks</a>
</div>
@endsection

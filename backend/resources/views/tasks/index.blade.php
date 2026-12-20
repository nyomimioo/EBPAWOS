@extends('layouts.app')

@section('title', 'Approval Tasks | EBPAWOS')
@section('page-heading', 'Approval Tasks')
@section('page-description', 'Review workflow tasks currently assigned to your selected role.')

@section('content')
<div class="mx-auto max-w-5xl space-y-4">
    @if(session('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="divide-y divide-slate-100">
            @forelse($tasks as $task)
            <a href="{{ route('tasks.show', $task) }}" class="block px-5 py-4 hover:bg-slate-50">
                <p class="font-semibold text-[#142D4E]">{{ $task->task_title }}</p>
                <p class="mt-1 text-sm text-slate-600">
                    {{ $task->request?->reference_number }} · {{ $task->request?->title }}
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $task->workflowStep?->step_name }} · {{ $task->request?->requestType?->type_name }}
                </p>
            </a>
            @empty
            <p class="px-5 py-8 text-center text-sm text-slate-500">There are no approval tasks for your selected role.</p>
            @endforelse
        </div>
    </section>
</div>
@endsection

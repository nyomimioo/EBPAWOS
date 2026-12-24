@extends('layouts.app')

@section('title', 'Pending Officer Tasks | EBPAWOS')
@section('page-heading', 'Pending Officer Tasks')
@section('page-description', 'Review and explicitly reassign current dynamic Officer tasks with an audit reason.')

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    <div class="flex justify-end">
        <a href="{{ route('officer-work-allocations.allocations') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-[#142D4E]">Back to Work Allocations</a>
    </div>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-3 text-xs text-slate-500">
            {{ $tasks->total() }} current pending Officer task(s). Reassignment resolves the currently effective allocation and requires an audit reason.
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($tasks as $task)
            <article class="space-y-4 p-5">
                <div class="grid gap-3 md:grid-cols-4">
                    <div>
                        <p class="font-semibold text-[#142D4E]">{{ $task->task_title }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ $task->request?->reference_number }} · {{ $task->request?->requestType?->type_name }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase text-slate-500">Department / workflow step</p>
                        <p class="mt-1 text-sm text-slate-800">{{ $task->request?->department?->department_name }} · {{ $task->workflowStep?->step_name }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase text-slate-500">Currently assigned to</p>
                        <p class="mt-1 text-sm text-slate-800">{{ $task->assignee?->name ?? 'Unassigned' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase text-slate-500">Status</p>
                        <p class="mt-1 text-sm text-slate-800">{{ $task->status?->label ?? $task->status?->value_code }}</p>
                    </div>
                </div>

                @if($task->assignmentHistories->isNotEmpty())
                <details class="rounded-lg border border-slate-200 px-4 py-3">
                    <summary class="cursor-pointer text-sm font-semibold text-slate-700">Assignment history</summary>
                    <ol class="mt-3 space-y-2">
                        @foreach($task->assignmentHistories->sortByDesc('assigned_at') as $history)
                        <li class="text-xs text-slate-600">
                            {{ $history->previousAssignee?->name ?? 'Initial assignment' }}
                            → {{ $history->newAssignee?->name ?? 'Unknown assignee' }}
                            · {{ $history->assignment_basis ?? 'Legacy' }}
                            · {{ $history->reason }}
                            · {{ $history->reassignedBy?->name ?? 'Unknown actor' }}
                            · {{ $history->assigned_at?->format('Y-m-d H:i') }}
                        </li>
                        @endforeach
                    </ol>
                </details>
                @endif

                <form method="POST" action="{{ route('officer-work-allocations.tasks.reassign', $task) }}" class="grid gap-3 md:grid-cols-[1fr_auto]">
                    @csrf
                    <label class="block text-sm font-semibold text-slate-700">
                        Reassignment reason
                        <input name="reason" type="text" maxlength="2000" required value="{{ old('reason') }}" class="mt-1 min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm" placeholder="Explain why this pending task needs reassignment">
                    </label>
                    <div class="flex items-end">
                        <button class="min-h-11 rounded-lg bg-[#142D4E] px-4 text-sm font-semibold text-white">Reassign to current authorized Officer</button>
                    </div>
                </form>
            </article>
            @empty
            <p class="px-5 py-8 text-center text-sm text-slate-500">There are no current pending dynamic Officer tasks.</p>
            @endforelse
        </div>
        @if($tasks->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">
                {{ $tasks->links() }}
            </div>
        @endif
    </section>
</div>
@endsection

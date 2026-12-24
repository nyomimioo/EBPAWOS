@extends('layouts.app')

@section('title', 'Approval Tasks | EBPAWOS')
@section('page-heading', 'Approval Tasks')
@section('page-description', 'Review workflow tasks currently assigned to your selected role.')

@section('content')
<div class="space-y-5">
    <x-filters.form action="{{ route('tasks.index') }}" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-filters.search
            :value="$filters['search']"
            placeholder="Search task number, request reference, title, or assignee..." />
        <x-filters.select
            name="status_id"
            label="Status"
            all-label="All Available Statuses"
            :options="$options['statuses']"
            :value="$filters['status_id']" />
        <x-filters.select
            name="assigned_role_id"
            label="Assigned Role"
            all-label="All Available Roles"
            option-label="role_name"
            :options="$options['roles']"
            :value="$filters['assigned_role_id']" />
        <x-filters.select
            name="assignee_id"
            label="Assignee"
            all-label="All Available Assignees"
            option-label="name"
            :options="$options['assignees']"
            :value="$filters['assignee_id']" />
        <x-filters.select
            name="workflow_id"
            label="Workflow"
            all-label="All Available Workflows"
            option-label="workflow_name"
            :options="$options['workflows']"
            :value="$filters['workflow_id']" />
        <x-filters.date-range
            :from="$filters['date_from']"
            :to="$filters['date_to']" />
        <div class="flex items-end gap-2">
            <x-filters.apply>Apply</x-filters.apply>
            <x-filters.reset
                href="{{ route('tasks.index') }}"
                :active="true">Clear</x-filters.reset>
        </div>
    </x-filters.form>
    <x-filters.active :filters="$activeFilterLabels" />
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-6 py-4 text-sm text-slate-500">
            {{ $tasks->total() }} task(s) in your selected-role scope
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($tasks as $task)
            <a href="{{ route('tasks.show', $task) }}" class="block px-6 py-5 hover:bg-slate-50">
                <p class="text-base font-semibold text-[#142D4E]">{{ $task->task_title }}</p>
                <p class="mt-1 text-sm text-slate-600">
                    {{ $task->request?->reference_number }} · {{ $task->request?->title }}
                </p>
                <p class="mt-2 text-sm text-slate-500">
                    {{ $task->workflowStep?->step_name }} · {{ $task->request?->requestType?->type_name }}
                </p>
            </a>
            @empty
            <p class="px-6 py-12 text-center text-base text-slate-500">There are no approval tasks for your selected role.</p>
            @endforelse
        </div>
        @if($tasks->hasPages())
            <div class="border-t border-slate-100 px-6 py-4">
                {{ $tasks->links() }}
            </div>
        @endif
    </section>
</div>
@endsection

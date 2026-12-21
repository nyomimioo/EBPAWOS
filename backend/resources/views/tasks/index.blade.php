@extends('layouts.app')

@section('title', 'Approval Tasks | EBPAWOS')
@section('page-heading', 'Approval Tasks')
@section('page-description', 'Review workflow tasks currently assigned to your selected role.')

@section('content')
<div class="mx-auto max-w-5xl space-y-4">
    @if(session('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif
    <x-filters.form action="{{ route('tasks.index') }}" class="flex flex-col gap-3 lg:flex-row lg:flex-wrap">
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
        <x-filters.select
            name="sort_by"
            label="Sort By"
            all-label="Default Sort"
            :options="[
                ['id' => 'created_at', 'label' => 'Created'],
                ['id' => 'due_date', 'label' => 'Due Date'],
                ['id' => 'task_title', 'label' => 'Task Title'],
                ['id' => 'id', 'label' => 'Task Number'],
            ]"
            :value="$filters['sort_by']" />
        <x-filters.select
            name="sort_direction"
            label="Direction"
            all-label="Default Direction"
            :options="[['id' => 'asc', 'label' => 'Ascending'], ['id' => 'desc', 'label' => 'Descending']]"
            :value="$filters['sort_direction']" />
        <x-filters.page-size :value="$filters['per_page']" />
        <div class="flex items-end gap-2">
            <x-filters.apply>Apply</x-filters.apply>
            <x-filters.reset
                href="{{ route('tasks.index') }}"
                :active="count($activeFilterLabels) > 0">Reset</x-filters.reset>
        </div>
    </x-filters.form>
    <x-filters.active :filters="$activeFilterLabels" />
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-3 text-xs text-slate-500">
            {{ $tasks->total() }} task(s) in your selected-role scope
        </div>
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
        @if($tasks->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">
                {{ $tasks->links() }}
            </div>
        @endif
    </section>
</div>
@endsection

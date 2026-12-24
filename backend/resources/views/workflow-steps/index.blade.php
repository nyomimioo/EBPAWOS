@extends('layouts.app')

@section('title', 'Workflow Steps | EBPAWOS')
@section('page-heading', 'Workflow Step Management')
@section('page-description', 'Configure sequential approval steps for this workflow version.')

@section('content')
<div class="space-y-5">
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <p class="font-semibold">Unable to complete the workflow step action.</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">Workflow Steps</h1>
            <p class="mt-1 text-sm text-slate-500">
                {{ $workflow->workflow_name }} · Version {{ $version->version_number }}
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('workflows.versions.index', $workflow) }}"
                class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                Back to Versions
            </a>
            <a href="{{ route('workflows.versions.routes.index', [$workflow, $version]) }}"
                class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-[#285CA3]">
                Manage Routes
            </a>

            @php($activeRoutes = $routes->where('is_active', true))
            @if($canEditVersion && auth()->user()->hasPermission('workflows.update'))
                @if($activeRoutes->isNotEmpty())
                <details class="group relative">
                    <summary
                        aria-label="Add a workflow step"
                        class="flex cursor-pointer list-none items-center gap-2 rounded-lg bg-[#142D4E] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-300">
                        <span>+ Add Step</span>
                        <svg class="h-4 w-4 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.09 1.032l-4.25 4.5a.75.75 0 0 1-1.09 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" />
                        </svg>
                    </summary>
                    <div class="absolute right-0 z-30 mt-2 min-w-64 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
                        @foreach($activeRoutes as $route)
                        <a href="{{ route('workflows.versions.steps.create', [
                            'workflow' => $workflow,
                            'version' => $version,
                            'approval_route_id' => $route->id,
                        ]) }}"
                            class="block px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-blue-50 hover:text-[#285CA3]">
                            Add to {{ $route->route_name }}
                        </a>
                        @endforeach
                    </div>
                </details>
                @else
                <span class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm font-medium text-amber-800">
                    No active routes available for steps
                </span>
                @endif
            @endif
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Version Status</p>
                <p class="mt-1 font-semibold text-[#142D4E]">
                    {{ $version->status?->value_code ?? 'Unknown' }}
                </p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-semibold
                {{ $version->status?->value_code === 'DRAFT' ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700' }}">
                {{ $version->status?->value_code ?? 'Unknown' }}
            </span>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">Approval Sequence</h2>
            <p class="mt-1 text-xs text-slate-500">
                {{ $steps->count() }} step(s) configured. Each route has its own independent sequence.
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[1000px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Order</th>
                        <th class="px-5 py-3 font-semibold">Approval Route</th>
                        <th class="px-5 py-3 font-semibold">Step Name</th>
                        <th class="px-5 py-3 font-semibold">Assignee Type</th>
                        <th class="px-5 py-3 font-semibold">Assigned To</th>
                        <th class="px-5 py-3 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($steps as $step)
                    <tr class="transition hover:bg-slate-50/70">
                        <td class="px-5 py-4">
                            <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-blue-50 text-xs font-bold text-[#285CA3]">
                                {{ $step->route_step_order ?? $step->step_order }}
                            </span>
                        </td>
                        <td class="px-5 py-4 text-slate-600">{{ $step->approvalRoute?->route_name ?? 'Legacy route' }}</td>
                        <td class="px-5 py-4 font-semibold text-slate-800">
                            {{ $step->step_name }}
                        </td>
                        <td class="px-5 py-4">
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">
                                {{ $step->assignee_type }}
                            </span>
                        </td>
                        <td class="px-5 py-4 text-slate-600">
                            @if($step->assignee_type === 'ROLE')
                                {{ $step->assignedRole?->role_name ?? 'Unavailable role' }}
                            @else
                                <span>{{ $step->assignedUser?->full_name ?? 'Unavailable user' }}</span>
                                @if($step->eligibility_role_id && $step->eligibility_department_id)
                                    <span class="mt-1 block text-xs text-slate-400">
                                        Eligible as {{ $step->eligibilityRole?->role_name ?? 'Unavailable role' }}
                                        in {{ $step->eligibilityDepartment?->department_name ?? 'Unavailable department' }}
                                    </span>
                                @else
                                    <span class="mt-1 block text-xs text-amber-600">
                                        Eligibility restrictions are not saved.
                                    </span>
                                @endif
                            @endif
                        </td>
                        <td class="px-5 py-4">
                            @if($canEditVersion && auth()->user()->hasPermission('workflows.update'))
                            <x-table.actions :label="'Actions for '.$step->step_name">
                                <form method="POST"
                                    action="{{ route('workflows.versions.steps.move', [$workflow, $version, $step]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit"
                                        class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                        aria-label="Move {{ $step->step_name }} up">
                                        Move up
                                    </button>
                                </form>
                                <form method="POST"
                                    action="{{ route('workflows.versions.steps.move', [$workflow, $version, $step]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit"
                                        class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                        aria-label="Move {{ $step->step_name }} down">
                                        Move down
                                    </button>
                                </form>
                                <a href="{{ route('workflows.versions.steps.edit', [$workflow, $version, $step]) }}"
                                    class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
                                    Edit
                                </a>
                                <form method="POST"
                                    action="{{ route('workflows.versions.steps.destroy', [$workflow, $version, $step]) }}"
                                    data-confirm-message="{{ __('Delete this workflow step?') }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                        class="rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-600 transition hover:bg-red-50">
                                        Delete
                                    </button>
                                </form>
                            </x-table.actions>
                            @else
                            <span class="text-xs text-slate-400">Read only</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-14 text-center">
                            <h3 class="font-semibold text-slate-700">No workflow steps configured</h3>
                            <p class="mt-1 text-sm text-slate-500">
                                Choose an active route from the Add Step menu above to add the first step.
                            </p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
            Steps are executed sequentially in ascending order. Published versions are read-only.
        </div>
    </div>
</div>
@endsection
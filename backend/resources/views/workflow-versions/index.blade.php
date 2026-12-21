@extends('layouts.app')

@section('title', 'Workflow Versions | EBPAWOS')
@section('page-heading', 'Workflow Version Management')
@section('page-description', 'Manage workflow versions and their configuration.')

@section('content')
<div class="space-y-5">

    @if(session('success'))
    <div role="status" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
        {{ session('success') }}
    </div>
    @endif

    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <p class="font-semibold">Unable to complete the workflow version action.</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">Workflow Versions</h1>
            <p class="mt-1 text-sm text-slate-500">
                Manage versions for {{ $workflow->workflow_name }}.
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('workflows.index') }}"
                class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                Back to Workflows
            </a>

            @can('workflows.update')
            <form method="POST" action="{{ route('workflows.versions.store', $workflow) }}"
                onsubmit="return confirm('Create a new draft version for this workflow?');">
                @csrf
                <button type="submit"
                    class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
                    + Create Version
                </button>
            </form>
            @endcan
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Workflow Name</p>
                <p class="mt-1 text-sm font-semibold text-slate-800">{{ $workflow->workflow_name }}</p>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Request Type</p>
                <p class="mt-1 text-sm font-semibold text-slate-800">{{ $workflow->requestType?->type_name ?? 'Unavailable' }}</p>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Workflow Status</p>
                <p class="mt-1 text-sm font-semibold text-slate-800">{{ $workflow->status?->label ?? 'Unknown' }}</p>
            </div>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <div>
                <h2 class="font-semibold text-[#142D4E]">Version History</h2>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $versions->count() }} version(s) found
                </p>
            </div>
            <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#285CA3]">
                Version Control
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-[1100px] w-full divide-y divide-slate-100">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Version</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Status</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Created By</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Activated At</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Created At</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100">
                    @forelse($versions as $version)
                    @php($status = $version->status?->value_code)

                    <tr class="transition hover:bg-slate-50">
                        <td class="whitespace-nowrap px-5 py-4 text-sm font-semibold text-slate-800">
                            Version {{ $version->version_number }}
                            <span class="mt-1 block text-xs font-normal text-slate-600">
                                Pinned Form Schema:
                                @if($version->requestFormSchemaVersion)
                                    v{{ $version->requestFormSchemaVersion->version_number }}
                                    ({{ $version->requestFormSchemaVersion->status }})
                                @else
                                    Not configured
                                @endif
                            </span>

                            @if($status === 'DRAFT' && (int) $version->instances_count === 0)
                                @can('workflows.update')
                                    @if($formSchemaVersions->isNotEmpty())
                                    <form method="POST"
                                        action="{{ route('workflows.versions.schema-pin.update', [$workflow, $version]) }}"
                                        class="mt-3 flex max-w-md flex-col items-start gap-2 sm:flex-row sm:items-end">
                                        @csrf
                                        @method('PUT')
                                        <div class="min-w-0 flex-1">
                                            <label for="form-schema-version-{{ $version->id }}"
                                                class="mb-1 block text-xs font-semibold text-slate-600">
                                                Select a Published Form Schema
                                            </label>
                                            <select id="form-schema-version-{{ $version->id }}"
                                                name="request_form_schema_version_id"
                                                required
                                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                                                <option value="">Choose a version</option>
                                                @foreach($formSchemaVersions as $formSchemaVersion)
                                                <option value="{{ $formSchemaVersion->id }}"
                                                    @selected((int) $version->request_form_schema_version_id === (int) $formSchemaVersion->id)>
                                                    Form Schema v{{ $formSchemaVersion->version_number }}
                                                </option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <button type="submit"
                                            class="inline-flex items-center justify-center rounded-lg border border-[#285CA3] px-3 py-2 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
                                            Save Pin
                                        </button>
                                    </form>
                                    @else
                                    <p class="mt-2 text-xs font-medium text-amber-700">
                                        No usable Published Form Schema Versions are available for this Request Type.
                                    </p>
                                    @endif
                                @endcan
                            @elseif($status === 'DRAFT')
                                <span class="mt-2 block text-xs font-medium text-amber-700">
                                    Schema pin locked because this Workflow Version has already been used.
                                </span>
                            @else
                                <span class="mt-2 block text-xs text-slate-500">
                                    Published Workflow Version schema pins are immutable.
                                </span>
                            @endif
                        </td>

                        <td class="whitespace-nowrap px-5 py-4">
                            @if($status === 'PUBLISHED')
                            <span class="inline-flex rounded-full bg-green-50 px-3 py-1 text-xs font-semibold text-green-700">Published</span>
                            @elseif($status === 'SUPERSEDED')
                            <span class="inline-flex rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700">Superseded</span>
                            @elseif($status === 'ARCHIVED')
                            <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Archived</span>
                            @else
                            <span class="inline-flex rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#285CA3]">Draft</span>
                            @endif
                        </td>

                        <td class="px-5 py-4 text-sm text-slate-600">
                            {{ $version->creator?->full_name ?? $version->creator?->name ?? 'System' }}
                        </td>

                        <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">
                            {{ $version->activated_at?->format('d M Y, h:i A') ?? 'â€”' }}
                        </td>

                        <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">
                            {{ $version->created_at?->format('d M Y, h:i A') ?? 'â€”' }}
                        </td>

                        <td class="whitespace-nowrap px-5 py-4">
    <div class="flex items-center gap-2">
        @can('workflows.view')
        <a href="{{ route('workflows.versions.steps.index', [$workflow, $version]) }}"
            class="inline-flex items-center justify-center rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
            Manage Steps
        </a>

        <a href="{{ route('workflows.versions.routes.index', [$workflow, $version]) }}"
            class="inline-flex items-center justify-center rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
            Approval Routes
        </a>

        <a href="{{ route('workflows.versions.rules.index', [$workflow, $version]) }}"
            class="inline-flex items-center justify-center rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
            Manage Rules
        </a>
        @endcan

        @if($status === 'DRAFT')
            @can('workflow-versions.publish')
            <form method="POST"
                action="{{ route('workflows.versions.publish', [$workflow, $version]) }}"
                onsubmit="return confirm('Publish this workflow version? Published versions cannot be edited.');">
                @csrf
                <button type="submit"
                    class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-4 py-2 text-xs font-semibold text-white transition hover:bg-[#285CA3]">
                    Publish
                </button>
            </form>
            @endcan
        @endif
    </div>
</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-600">No workflow versions found.</p>
                            <p class="mt-1 text-xs text-slate-400">
                                Create the first version to start configuring this workflow.
                            </p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-slate-100 px-5 py-3">
            <p class="text-xs text-slate-400">
                Published workflow versions must remain unchanged for requests already using them. New changes should use a new version.
            </p>
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('title', 'Approval Routes | EBPAWOS')
@section('page-heading', 'Approval Route Management')
@section('page-description', 'Configure ordered approval paths for this Workflow Version.')

@section('content')
<div class="space-y-5">
    @if(session('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">Approval Routes</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $workflow->workflow_name }} · Version {{ $version->version_number }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('workflows.versions.index', $workflow) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600">Back to Versions</a>
            <a href="{{ route('workflows.versions.steps.index', [$workflow, $version]) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-[#285CA3]">Manage Steps</a>
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Pinned Form Schema</p>
        <p class="mt-1 text-sm font-semibold text-[#142D4E]">
            @if($version->requestFormSchemaVersion)
                Version {{ $version->requestFormSchemaVersion->version_number }} ({{ $version->requestFormSchemaVersion->status }})
            @else
                Not configured — this Workflow Version cannot be published.
            @endif
        </p>
    </div>

    @if($version->status?->value_code === 'DRAFT' && auth()->user()->hasPermission('workflows.update'))
    <form method="POST" action="{{ route('workflows.versions.routes.store', [$workflow, $version]) }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        @csrf
        <div class="min-w-[220px] flex-1">
            <label for="route_name" class="mb-1 block text-sm font-semibold text-slate-700">New route name</label>
            <input id="route_name" name="route_name" required maxlength="150" value="{{ old('route_name') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <button class="rounded-lg bg-[#142D4E] px-4 py-2 text-sm font-semibold text-white hover:bg-[#285CA3]">Add Route</button>
    </form>
    @endif

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                <tr><th class="px-5 py-3">Route</th><th class="px-5 py-3">Key</th><th class="px-5 py-3">Steps</th><th class="px-5 py-3">Rules</th><th class="px-5 py-3">Default</th><th class="px-5 py-3 text-right">Actions</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($routes as $route)
                <tr>
                    <td class="px-5 py-4 font-semibold text-slate-800">{{ $route->route_name }}</td>
                    <td class="px-5 py-4 text-slate-500">{{ $route->route_key }}</td>
                    <td class="px-5 py-4">{{ $route->steps_count }}</td>
                    <td class="px-5 py-4">{{ $route->target_rules_count }}</td>
                    <td class="px-5 py-4">@if($route->is_default)<span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#285CA3]">Default</span>@else—@endif</td>
                    <td class="px-5 py-4">
                        <div class="flex justify-end gap-2">
                            @if($version->status?->value_code === 'DRAFT' && auth()->user()->hasPermission('workflows.update'))
                                @unless($route->is_default)
                                <form method="POST" action="{{ route('workflows.versions.routes.default', [$workflow, $version, $route]) }}">@csrf @method('PATCH')<button class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#285CA3]">Set default</button></form>
                                @endunless
                                @if(!$route->is_default && !$route->steps_count && !$route->target_rules_count)
                                <form method="POST" action="{{ route('workflows.versions.routes.destroy', [$workflow, $version, $route]) }}" onsubmit="return confirm('Delete this unused route?')">@csrf @method('DELETE')<button class="rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-700">Delete</button></form>
                                @endif
                            @else
                                <span class="text-xs text-slate-400">Read only</span>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-5 py-10 text-center text-slate-500">No routes configured.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

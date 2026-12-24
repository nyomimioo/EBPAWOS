@extends('layouts.app')

@section('title', 'Request Type Management')

@section('content')
<div class="space-y-6">

    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-bold text-[#142D4E]">Request Type Management</h1>
            <p class="mt-1 text-sm text-slate-500">
                Manage the types of requests employees can submit.
            </p>
        </div>

        @can('request-types.create')
        <a href="{{ route('request-types.create') }}"
            class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
            + Add Request Type
        </a>
        @endcan
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <form method="GET" action="{{ route('request-types.index') }}"
            class="flex flex-col gap-3 sm:flex-row">
            <input type="text" name="search" value="{{ $search }}"
                placeholder="Search request type name or description..."
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">

            <div class="flex gap-2">
                <button type="submit"
                    class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                    Search
                </button>
                @if($search !== '')
                <a href="{{ route('request-types.index') }}"
                    class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                    Clear
                </a>
                @endif
            </div>
        </form>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <div>
                <h2 class="font-semibold text-[#142D4E]">Request Types</h2>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $requestTypes->count() }} {{ Str::plural('record', $requestTypes->count()) }} found
                </p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-[1100px] w-full divide-y divide-slate-100">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Request Type</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Description</th>
                        <th class="px-6 py-4 text-center text-xs font-semibold uppercase tracking-wider text-slate-500">Requests</th>
                        <th class="px-6 py-4 text-center text-xs font-semibold uppercase tracking-wider text-slate-500">Workflows</th>
                        <th class="px-6 py-4 text-center text-xs font-semibold uppercase tracking-wider text-slate-500">Status</th>
                        <th class="px-6 py-4 text-right text-xs font-semibold uppercase tracking-wider text-slate-500">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100">
                    @forelse($requestTypes as $requestType)
                    <tr class="transition hover:bg-slate-50">
                        <td class="whitespace-nowrap px-5 py-4 text-sm font-semibold text-slate-800">
                            {{ $requestType->type_name }}
                        </td>

                        <td class="max-w-xs px-5 py-4 text-sm text-slate-500">
                            <div class="description-clamp" title="{{ $requestType->description ?: '—' }}">
                                {{ $requestType->description ?: '—' }}
                            </div>
                        </td>

                        <td class="px-5 py-4 text-center text-sm tabular-nums text-slate-600">
                            {{ $requestType->requests_count }}
                        </td>

                        <td class="px-5 py-4 text-center text-sm tabular-nums text-slate-600">
                            {{ $requestType->workflows_count }}
                        </td>

                        <td class="whitespace-nowrap px-5 py-4 text-center">
                            @if($requestType->is_active)
                            <span class="inline-flex rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">
                                Active
                            </span>
                            @else
                            <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                                Inactive
                            </span>
                            @endif
                        </td>

                        <td class="whitespace-nowrap px-5 py-4 text-right">
                            <x-table.actions :label="'Actions for '.$requestType->type_name">
                                @can('request-types.update')
                                <a href="{{ route('request-types.form-schemas.index', $requestType) }}"
                                    class="rounded-md border border-slate-200 px-3 py-1.5 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
                                    Form Schema
                                </a>
                                @endcan

                                @if($requestType->is_active)
                                @can('request-types.update')
                                <a href="{{ route('request-types.edit', $requestType) }}"
                                    class="rounded-md border border-slate-200 px-3 py-1.5 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
                                    Edit
                                </a>
                                @endcan

                                @can('request-types.deactivate')
                                <form method="POST"
                                    action="{{ route('request-types.deactivate', $requestType) }}"
                                    data-confirm-message="{{ __('Deactivate this request type? Existing requests and workflow records will remain linked. This type will no longer be available for new requests.') }}">
                                    @csrf
                                    <button type="submit"
                                        class="rounded-md border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-50">
                                        Deactivate
                                    </button>
                                </form>
                                @endcan
                                @else
                                @can('request-types.reactivate')
                                <form method="POST"
                                    action="{{ route('request-types.reactivate', $requestType) }}"
                                    data-confirm-message="{{ __('Reactivate this request type?') }}">
                                    @csrf
                                    <button type="submit"
                                        class="rounded-md border border-emerald-200 px-3 py-1.5 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-50">
                                        Reactivate
                                    </button>
                                </form>
                                @endcan
                                @endif
                            </x-table.actions>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-600">No request types found.</p>
                            <p class="mt-1 text-xs text-slate-400">
                                @if($search !== '')
                                Try adjusting your search keyword.
                                @else
                                Create a request type to get started.
                                @endif
                            </p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-slate-100 px-5 py-3">
            <p class="text-xs text-slate-400">
                Request types are retained to preserve historical request and workflow records. Deletion is not available.
            </p>
        </div>
    </div>
</div>
@endsection
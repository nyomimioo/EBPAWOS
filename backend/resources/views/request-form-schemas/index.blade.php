@extends('layouts.app')

@section('title', 'Request Form Schema')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <a href="{{ route('request-types.index') }}" class="text-sm font-semibold text-[#285CA3] hover:underline">
                &larr; Request Types
            </a>
            <h1 class="mt-2 text-2xl font-bold text-[#142D4E]">{{ $requestType->type_name }} Form Schema</h1>
            <p class="mt-1 text-sm text-slate-500">Manage versioned form definitions for this Request Type.</p>
        </div>

        @if(!$versions->contains('status', \App\Models\RequestFormSchemaVersion::STATUS_DRAFT))
        <form method="POST" action="{{ route('request-types.form-schemas.store', $requestType) }}">
            @csrf
            <button type="submit"
                class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
                Create Draft Version
            </button>
        </form>
        @else
        <p class="rounded-lg bg-amber-50 px-4 py-2.5 text-sm text-amber-800">A Draft version already exists.</p>
        @endif
    </div>

    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        {{ $errors->first() }}
    </div>
    @endif

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">Schema Versions</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Version</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Status</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Fields</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Published</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($versions as $version)
                    <tr>
                        <td class="px-5 py-4 text-sm font-semibold text-slate-800">Version {{ $version->version_number }}</td>
                        <td class="px-5 py-4">
                            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $version->status === 'PUBLISHED' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' }}">
                                {{ ucfirst(strtolower($version->status)) }}
                            </span>
                        </td>
                        <td class="px-5 py-4 text-sm text-slate-600">{{ $version->fields->count() }}</td>
                        <td class="px-5 py-4 text-sm text-slate-600">{{ $version->published_at?->format('Y-m-d H:i') ?? '—' }}</td>
                        <td class="px-5 py-4 text-right">
                            <x-table.actions :label="'Actions for schema version '.$version->version_number">
                                <a href="{{ route('request-types.form-schemas.show', [$requestType, $version]) }}"
                                    class="rounded-md border border-slate-200 px-3 py-1.5 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
                                    View
                                </a>
                            </x-table.actions>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-5 py-10 text-center text-sm text-slate-500">
                            No schema versions exist yet. Create a Draft to begin defining this Request Type's form.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

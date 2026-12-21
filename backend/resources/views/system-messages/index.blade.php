@extends('layouts.app')

@section('title', 'System Messages')
@section('page-heading', 'System Messages')

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-600">Manage application message codes and localized text.</p>
        @can('system-messages.create')
            <a href="{{ route('system-messages.create') }}"
                class="rounded-lg bg-[#285CA3] px-4 py-2 text-sm font-semibold text-white hover:bg-[#142D4E]">
                Create message
            </a>
        @endcan
    </div>

    <form method="GET" action="{{ route('system-messages.index') }}"
        class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4">
        <label class="text-sm font-medium text-slate-700">
            Search code
            <input name="search" value="{{ $filters['search'] ?? '' }}"
                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
        </label>
        <label class="text-sm font-medium text-slate-700">
            Category
            <select name="category" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
                <option value="">All categories</option>
                @foreach($categories as $category)
                    <option value="{{ $category }}" @selected(($filters['category'] ?? '') === $category)>{{ $category }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-medium text-slate-700">
            Type
            <select name="message_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
                <option value="">All types</option>
                @foreach(['SUCCESS', 'ERROR', 'WARNING', 'INFO'] as $type)
                    <option value="{{ $type }}" @selected(($filters['message_type'] ?? '') === $type)>{{ $type }}</option>
                @endforeach
            </select>
        </label>
        <div class="flex items-end gap-2">
            <button type="submit" class="rounded-lg bg-[#142D4E] px-4 py-2 text-sm font-semibold text-white">Apply</button>
            <a href="{{ route('system-messages.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Reset</a>
        </div>
    </form>

    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Code</th>
                    <th class="px-4 py-3">Category</th>
                    <th class="px-4 py-3">Type</th>
                    <th class="px-4 py-3">Translations</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($messages as $message)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-[#142D4E]">{{ $message->message_code }}</td>
                        <td class="px-4 py-3">{{ $message->category }}</td>
                        <td class="px-4 py-3">{{ $message->message_type }}</td>
                        <td class="px-4 py-3">{{ $message->translations_count }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $message->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                {{ $message->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @can('system-messages.view')
                                <a href="{{ route('system-messages.edit', $message) }}" class="font-semibold text-[#285CA3] hover:underline">Edit</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No messages match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $messages->links() }}
</div>
@endsection

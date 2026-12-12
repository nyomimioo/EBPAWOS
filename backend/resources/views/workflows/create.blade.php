@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl space-y-5">

    {{-- Page Header --}}
    <div>
        <a href="{{ route('workflows.index') }}"
            class="inline-flex items-center text-sm font-medium text-slate-500 transition hover:text-[#142D4E]">
            <span class="mr-2">&larr;</span>
            Back to Workflow Management
        </a>

        <h1 class="mt-4 text-xl font-bold text-[#142D4E]">
            Create Workflow
        </h1>
        <p class="mt-1 text-sm text-slate-500">
            Create a workflow configuration for a request type.
        </p>
    </div>

    {{-- Form Card --}}
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4">
            <h2 class="text-base font-bold text-[#142D4E]">
                Workflow Information
            </h2>
            <p class="mt-1 text-sm text-slate-500">
                Enter the basic information before configuring workflow versions and approval steps.
            </p>
        </div>

        <form method="POST" action="{{ route('workflows.store') }}" class="space-y-5 p-5">
            @csrf

            {{-- Request Type --}}
            <div>
                <label for="request_type_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
                    Request Type <span class="text-red-500">*</span>
                </label>

                <select
                    id="request_type_id"
                    name="request_type_id"
                    required
                    class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100 @error('request_type_id') border-red-500 @enderror">
                    <option value="">Select a request type</option>

                    @foreach ($requestTypes as $requestType)
                        <option value="{{ $requestType->id }}"
                            {{ (string) old('request_type_id') === (string) $requestType->id ? 'selected' : '' }}>
                            {{ $requestType->type_name }}
                        </option>
                    @endforeach
                </select>

                @error('request_type_id')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror

                @if ($requestTypes->isEmpty())
                    <p class="mt-1.5 text-sm text-amber-600">
                        No active request types are available. Please activate a request type before creating a workflow.
                    </p>
                @endif
            </div>

            {{-- Workflow Name --}}
            <div>
                <label for="workflow_name" class="mb-1.5 block text-sm font-semibold text-slate-700">
                    Workflow Name <span class="text-red-500">*</span>
                </label>

                <input
                    type="text"
                    id="workflow_name"
                    name="workflow_name"
                    value="{{ old('workflow_name') }}"
                    maxlength="255"
                    required
                    placeholder="e.g. Standard Leave Approval Workflow"
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100 @error('workflow_name') border-red-500 @enderror">

                @error('workflow_name')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            {{-- Description --}}
            <div>
                <label for="description" class="mb-1.5 block text-sm font-semibold text-slate-700">
                    Description
                </label>

                <textarea
                    id="description"
                    name="description"
                    rows="4"
                    maxlength="1000"
                    placeholder="Describe the purpose of this workflow..."
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100 @error('description') border-red-500 @enderror">{{ old('description') }}</textarea>

                @error('description')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror

                <p class="mt-1.5 text-xs text-slate-400">
                    Maximum 1,000 characters.
                </p>
            </div>

            {{-- Initial Status Information --}}
            <div class="rounded-lg border border-blue-100 bg-blue-50/70 p-4">
                <div class="flex items-start gap-3">
                    <span class="mt-0.5 text-blue-600">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M18 10A8 8 0 1 1 2 10a8 8 0 0 1 16 0ZM9 9a1 1 0 1 1 2 0v4a1 1 0 1 1-2 0V9Zm1-4a1 1 0 1 0 0 2 1 1 0 0 0 0-2Z" clip-rule="evenodd"/>
                        </svg>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-[#142D4E]">
                            Initial Workflow Status: Draft
                        </p>
                        <p class="mt-1 text-sm leading-5 text-slate-600">
                            New workflows are created as drafts. You can configure workflow versions and approval steps before publishing a version and activating the workflow.
                        </p>
                    </div>
                </div>
            </div>

            {{-- Actions --}}
            <div class="flex flex-col-reverse gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:justify-end">
                <a href="{{ route('workflows.index') }}"
                    class="inline-flex justify-center rounded-lg border border-slate-300 px-5 py-2.5 text-center text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                    Cancel
                </a>

                <button
                    type="submit"
                    {{ $requestTypes->isEmpty() ? 'disabled' : '' }}
                    class="inline-flex justify-center rounded-lg bg-[#142D4E] px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3] disabled:cursor-not-allowed disabled:opacity-50">
                    Create Workflow
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
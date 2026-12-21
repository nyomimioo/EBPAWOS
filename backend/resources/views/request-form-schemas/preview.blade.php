@extends('layouts.app')

@section('title', 'Preview Request Form')

@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    <div>
        <a href="{{ route('request-types.form-schemas.show', [$requestType, $schemaVersion]) }}" class="text-sm font-semibold text-[#285CA3] hover:underline">
            &larr; Version {{ $schemaVersion->version_number }} fields
        </a>
        <h1 class="mt-2 text-2xl font-bold text-[#142D4E]">{{ $requestType->type_name }} Form Preview</h1>
        <p class="mt-1 text-sm text-slate-500">Schema version {{ $schemaVersion->version_number }} · {{ ucfirst(strtolower($schemaVersion->status)) }}</p>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <form class="space-y-5">
            @foreach($schemaVersion->fields as $field)
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-slate-700">
                    {{ $field->label }}
                    @if($field->is_required)<span class="text-red-600">*</span>@endif
                </label>
                @if($field->source === 'COMPUTED')
                <div class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-3.5 py-3 text-sm text-slate-500">
                    Computed field preview ({{ $field->calculator_key }}) — not evaluated in this phase.
                </div>
                @elseif($field->field_type === 'textarea')
                <textarea disabled rows="3" class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm"></textarea>
                @elseif($field->field_type === 'select')
                <select disabled class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm">
                    <option value="">Select an option</option>
                    @foreach($field->options->where('is_active', true) as $option)
                    <option value="{{ $option->option_value }}">{{ $option->label }}</option>
                    @endforeach
                </select>
                @elseif($field->field_type === 'radio')
                <div class="space-y-2">
                    @foreach($field->options->where('is_active', true) as $option)
                    <label class="flex items-center gap-2 text-sm text-slate-600">
                        <input type="radio" disabled class="border-slate-300">
                        {{ $option->label }}
                    </label>
                    @endforeach
                </div>
                @elseif($field->field_type === 'checkbox')
                <label class="flex items-center gap-2 text-sm text-slate-600">
                    <input type="checkbox" disabled class="rounded border-slate-300">
                    {{ $field->label }}
                </label>
                @else
                <input type="{{ in_array($field->field_type, ['integer', 'decimal'], true) ? 'number' : $field->field_type }}"
                    disabled class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm">
                @endif
                <p class="mt-1 text-xs text-slate-400">
                    Key: <span class="font-mono">{{ $field->field_key }}</span>
                    @if($field->is_conditionable) · Available to workflow conditions @endif
                </p>
            </div>
            @endforeach
            @if($schemaVersion->fields->isEmpty())
            <p class="text-sm text-slate-500">This schema version has no fields to preview.</p>
            @endif
            <button type="button" disabled class="rounded-lg bg-slate-300 px-5 py-2.5 text-sm font-semibold text-white">Preview only</button>
        </form>
    </div>
</div>
@endsection

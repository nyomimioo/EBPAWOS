@extends('layouts.app')

@php
    $editing = $field !== null;
    $validationConfig = old('validation_config', $field?->validation_config ?? []);
    $validationConfig = is_array($validationConfig) ? $validationConfig : [];
    $fieldOptions = old('options', $field
        ? $field->options->map(fn ($option) => ['value' => $option->option_value, 'label' => $option->label])->all()
        : []);
@endphp

@section('title', $editing ? 'Edit Form Field' : 'Add Form Field')

@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    <div>
        <a href="{{ route('request-types.form-schemas.show', [$requestType, $schemaVersion]) }}" class="text-sm font-semibold text-[#285CA3] hover:underline">
            &larr; Version {{ $schemaVersion->version_number }} fields
        </a>
        <h1 class="mt-2 text-2xl font-bold text-[#142D4E]">{{ $editing ? 'Edit Form Field' : 'Add Form Field' }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $requestType->type_name }} · Draft schema version {{ $schemaVersion->version_number }}</p>
    </div>

    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-inside list-disc space-y-1">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
    @endif

    <form method="POST"
        action="{{ $editing
            ? route('request-types.form-schemas.fields.update', [$requestType, $schemaVersion, $field])
            : route('request-types.form-schemas.fields.store', [$requestType, $schemaVersion]) }}"
        class="space-y-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if($editing) @method('PUT') @endif

        <div class="grid gap-5 sm:grid-cols-2">
            <label class="block">
                <span class="mb-1.5 block text-sm font-semibold text-slate-700">Stable field key</span>
                <input name="field_key" value="{{ old('field_key', $field?->field_key) }}" required maxlength="80"
                    pattern="[a-z][a-z0-9_]*"
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                <span class="mt-1 block text-xs text-slate-500">Lowercase letters, numbers, and underscores; starts with a letter.</span>
            </label>

            <label class="block">
                <span class="mb-1.5 block text-sm font-semibold text-slate-700">Label</span>
                <input name="label" value="{{ old('label', $field?->label) }}" required maxlength="150"
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
            </label>

            <label class="block">
                <span class="mb-1.5 block text-sm font-semibold text-slate-700">Field type</span>
                <select id="field-type" name="field_type" required
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                    @foreach($fieldTypes as $value => $label)
                    <option value="{{ $value }}" @selected(old('field_type', $field?->field_type ?? 'text') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>

            <label class="block">
                <span class="mb-1.5 block text-sm font-semibold text-slate-700">Source</span>
                <select id="field-source" name="source" required
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                    <option value="INPUT" @selected(old('source', $field?->source ?? 'INPUT') === 'INPUT')>Input</option>
                    <option value="COMPUTED" @selected(old('source', $field?->source ?? 'INPUT') === 'COMPUTED')>Computed</option>
                </select>
            </label>
        </div>

        <label id="calculator-key-wrap" class="hidden block">
            <span class="mb-1.5 block text-sm font-semibold text-slate-700">Calculator key</span>
            <input id="calculator-key" name="calculator_key" value="{{ old('calculator_key', $field?->calculator_key) }}" maxlength="100"
                pattern="[a-z][a-z0-9_]*"
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
            <span class="mt-1 block text-xs text-amber-700">Use a registry key only. Executable expressions are not accepted; publishing is blocked until that calculator is registered.</span>
        </label>

        <div class="grid gap-5 sm:grid-cols-2">
            <label class="block">
                <span class="mb-1.5 block text-sm font-semibold text-slate-700">Required</span>
                <select name="is_required" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm">
                    <option value="0" @selected(old('is_required', $field?->is_required ? '1' : '0') === '0')>No</option>
                    <option value="1" @selected(old('is_required', $field?->is_required ? '1' : '0') === '1')>Yes</option>
                </select>
            </label>
            <label class="block">
                <span class="mb-1.5 block text-sm font-semibold text-slate-700">Available to workflow conditions</span>
                <select name="is_conditionable" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm">
                    <option value="0" @selected(old('is_conditionable', $field?->is_conditionable ? '1' : '0') === '0')>No</option>
                    <option value="1" @selected(old('is_conditionable', $field?->is_conditionable ? '1' : '0') === '1')>Yes</option>
                </select>
            </label>
        </div>

        <section id="validation-settings" class="space-y-3 rounded-lg border border-slate-200 p-4">
            <div>
                <h2 class="text-sm font-semibold text-slate-800">Validation limits</h2>
                <p class="mt-1 text-xs text-slate-500">Only the limits supported by the selected field type are stored.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <label data-supported-types="integer,decimal,date,time" class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-600">Minimum value (number, date, or time)</span>
                    <input name="validation_config[minimum]" value="{{ old('validation_config.minimum', $validationConfig['minimum'] ?? '') }}"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </label>
                <label data-supported-types="integer,decimal,date,time" class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-600">Maximum value (number, date, or time)</span>
                    <input name="validation_config[maximum]" value="{{ old('validation_config.maximum', $validationConfig['maximum'] ?? '') }}"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </label>
                <label data-supported-types="text,textarea" class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-600">Minimum text length</span>
                    <input type="number" min="0" name="validation_config[min_length]" value="{{ old('validation_config.min_length', $validationConfig['min_length'] ?? '') }}"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </label>
                <label data-supported-types="text,textarea" class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-600">Maximum text length (up to 5000)</span>
                    <input type="number" min="0" max="5000" name="validation_config[max_length]" value="{{ old('validation_config.max_length', $validationConfig['max_length'] ?? '') }}"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </label>
            </div>
        </section>

        <section id="options-section" class="space-y-3 rounded-lg border border-slate-200 p-4">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-slate-800">Dropdown options</h2>
                    <p class="mt-1 text-xs text-slate-500">Required for Dropdown fields. Option values must be unique.</p>
                </div>
                <button id="add-option" type="button" class="shrink-0 rounded-md border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    Add option
                </button>
            </div>
            <div id="option-list" class="space-y-2">
                @foreach($fieldOptions as $index => $option)
                <div class="option-row grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                    <input name="options[{{ $index }}][value]" value="{{ $option['value'] ?? '' }}" maxlength="100" placeholder="Stable value"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <input name="options[{{ $index }}][label]" value="{{ $option['label'] ?? '' }}" maxlength="150" placeholder="Display label"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <button type="button" class="remove-option rounded-md border border-red-200 px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50">
                        Remove
                    </button>
                </div>
                @endforeach
            </div>
        </section>

        <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
            <a href="{{ route('request-types.form-schemas.show', [$requestType, $schemaVersion]) }}"
                class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                Cancel
            </a>
            <button type="submit" class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#285CA3]">
                Save Field
            </button>
        </div>
    </form>
</div>

<script>
    (function () {
        const type = document.getElementById('field-type');
        const source = document.getElementById('field-source');
        const optionList = document.getElementById('option-list');
        const optionsSection = document.getElementById('options-section');
        const validationSection = document.getElementById('validation-settings');
        const calculatorWrap = document.getElementById('calculator-key-wrap');
        const calculatorKey = document.getElementById('calculator-key');
        let nextIndex = optionList.querySelectorAll('.option-row').length;

        function updateFieldControls() {
            const computed = source.value === 'COMPUTED';
            const dropdown = type.value === 'select' && !computed;
            validationSection.classList.toggle('opacity-50', computed);
            validationSection.querySelectorAll('[data-supported-types]').forEach(function (controlGroup) {
                const supportedTypes = controlGroup.dataset.supportedTypes.split(',');
                const visible = !computed && supportedTypes.includes(type.value);
                controlGroup.classList.toggle('hidden', !visible);
                controlGroup.querySelectorAll('input').forEach(function (input) {
                    input.disabled = !visible;
                });
            });
            optionsSection.classList.toggle('opacity-50', !dropdown);
            optionList.querySelectorAll('input, button').forEach(function (control) {
                control.disabled = !dropdown;
            });
            document.getElementById('add-option').disabled = !dropdown;
            calculatorWrap.classList.toggle('hidden', !computed);
            calculatorKey.disabled = !computed;
        }

        document.getElementById('add-option').addEventListener('click', function () {
            const row = document.createElement('div');
            row.className = 'option-row grid gap-2 sm:grid-cols-[1fr_1fr_auto]';
            row.innerHTML = '<input name="options[' + nextIndex + '][value]" maxlength="100" placeholder="Stable value" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">' +
                '<input name="options[' + nextIndex + '][label]" maxlength="150" placeholder="Display label" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">' +
                '<button type="button" class="remove-option rounded-md border border-red-200 px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50">Remove</button>';
            nextIndex += 1;
            optionList.appendChild(row);
            updateFieldControls();
        });

        optionList.addEventListener('click', function (event) {
            if (event.target.closest('.remove-option')) {
                event.target.closest('.option-row').remove();
            }
        });

        type.addEventListener('change', updateFieldControls);
        source.addEventListener('change', updateFieldControls);
        updateFieldControls();
    }());
</script>
@endsection

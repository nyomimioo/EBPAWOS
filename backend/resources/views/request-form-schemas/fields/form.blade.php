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
        <p class="mt-3 rounded-lg border border-blue-100 bg-blue-50 px-4 py-3 text-sm text-blue-900">
            This draft field is not available to workflow conditions yet. Save the fields, publish this form schema,
            then create a new workflow version to pin it. Existing workflow versions keep their original schema.
        </p>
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

        <section id="dynamic-data-source-wrap" class="hidden space-y-3 rounded-lg border border-blue-100 bg-blue-50 p-4">
            <label class="block">
                <span class="mb-1.5 block text-sm font-semibold text-slate-700">Data Source</span>
                <select id="dynamic-data-source" name="validation_config[data_source]" disabled
                    class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                    <option value="">Static choice options</option>
                    <option value="departments" @selected(($validationConfig['data_source'] ?? '') === 'departments')>Departments</option>
                    <option value="department_positions" @selected(($validationConfig['data_source'] ?? '') === 'department_positions')>Department Positions</option>
                </select>
                <span id="dynamic-data-source-help" class="mt-1 block text-xs text-slate-600">Dynamic choices are loaded from current organization data.</span>
            </label>
            <p id="dynamic-data-source-mapping" class="hidden text-xs text-slate-700">
                Option value: Department ID · Option label: Department name · The requester's current department is excluded.
            </p>
        </section>

        <label id="calculator-key-wrap" class="hidden block">
            <span class="mb-1.5 block text-sm font-semibold text-slate-700">Calculator key</span>
            <select id="calculator-key" name="calculator_key"
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                <option value="">Choose a calculator</option>
                @foreach($calculatorKeys as $calculatorKey)
                <option value="{{ $calculatorKey }}" @selected(old('calculator_key', $field?->calculator_key) === $calculatorKey)>
                    {{ str($calculatorKey)->replace('_', ' ')->title() }}
                </option>
                @endforeach
            </select>
            <span class="mt-1 block text-xs text-slate-500">Computed fields are evaluated from configured input fields and are not submitted by employees.</span>
        </label>

        <section id="date-duration-settings" class="hidden space-y-3 rounded-lg border border-slate-200 p-4">
            <div>
                <h2 class="text-sm font-semibold text-slate-800">Date duration inputs</h2>
                <p class="mt-1 text-xs text-slate-500">The result is the inclusive number of calendar days between these Date fields.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach(['start_field' => 'Start date field', 'end_field' => 'End date field'] as $configKey => $configLabel)
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-600">{{ $configLabel }}</span>
                    <select name="validation_config[{{ $configKey }}]" data-duration-config
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Choose a Date field</option>
                        @foreach($dateFields as $dateField)
                        <option value="{{ $dateField->field_key }}"
                            @selected(old("validation_config.{$configKey}", $validationConfig[$configKey] ?? '') === $dateField->field_key)>
                            {{ $dateField->label }} ({{ $dateField->field_key }})
                        </option>
                        @endforeach
                    </select>
                </label>
                @endforeach
            </div>
        </section>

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
                    <h2 class="text-sm font-semibold text-slate-800">Choice options</h2>
                    <p class="mt-1 text-xs text-slate-500">Dropdown and Radio fields need at least one option. Enter a unique stored value and its display label.</p>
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
                    <div class="flex gap-1">
                        <button type="button" class="move-option-up rounded-md border border-slate-300 px-2 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50" aria-label="Move option up">Up</button>
                        <button type="button" class="move-option-down rounded-md border border-slate-300 px-2 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50" aria-label="Move option down">Down</button>
                        <button type="button" class="remove-option rounded-md border border-red-200 px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50">
                            Remove
                        </button>
                    </div>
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
        const dateDurationSettings = document.getElementById('date-duration-settings');
        const dynamicDataSourceWrap = document.getElementById('dynamic-data-source-wrap');
        const dynamicDataSource = document.getElementById('dynamic-data-source');
        const dynamicDataSourceHelp = document.getElementById('dynamic-data-source-help');
        const dynamicDataSourceMapping = document.getElementById('dynamic-data-source-mapping');
        let nextIndex = optionList.querySelectorAll('.option-row').length;
        const dynamicSourceDetails = {
            departments: {
                help: 'Department choices are loaded from active departments for each requester.',
                mapping: 'Option value: Department ID - Option label: Department name - The requester\'s current department is excluded.'
            },
            department_positions: {
                help: 'Position choices are loaded when the requester selects a department.',
                mapping: 'Option value: Position ID - Option label: Position name - Parent field: requested_department_id.'
            }
        };

        function addOptionRow() {
            const row = document.createElement('div');
            row.className = 'option-row grid gap-2 sm:grid-cols-[1fr_1fr_auto]';
            row.innerHTML = '<input name="options[' + nextIndex + '][value]" maxlength="100" placeholder="Stored value" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">' +
                '<input name="options[' + nextIndex + '][label]" maxlength="150" placeholder="Display label" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">' +
                '<div class="flex gap-1">' +
                '<button type="button" class="move-option-up rounded-md border border-slate-300 px-2 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50" aria-label="Move option up">Up</button>' +
                '<button type="button" class="move-option-down rounded-md border border-slate-300 px-2 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50" aria-label="Move option down">Down</button>' +
                '<button type="button" class="remove-option rounded-md border border-red-200 px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50">Remove</button>' +
                '</div>';
            nextIndex += 1;
            optionList.appendChild(row);
        }

        function updateFieldControls() {
            const computed = source.value === 'COMPUTED';
            const dropdown = ['select', 'radio'].includes(type.value) && !computed;
            const departmentSourceAvailable = type.value === 'select' && !computed;
            dynamicDataSourceWrap.classList.toggle('hidden', !departmentSourceAvailable);
            dynamicDataSource.disabled = !departmentSourceAvailable;
            const dynamicSource = dynamicSourceDetails[dynamicDataSource.value];
            const hasDynamicSource = departmentSourceAvailable && Boolean(dynamicSource);
            dynamicDataSourceMapping.classList.toggle('hidden', !hasDynamicSource);
            if (hasDynamicSource) {
                dynamicDataSourceHelp.textContent = dynamicSource.help;
                dynamicDataSourceMapping.textContent = dynamicSource.mapping;
            }
            if (dropdown && !hasDynamicSource && !optionList.querySelector('.option-row')) {
                addOptionRow();
            }
            validationSection.classList.toggle('opacity-50', computed);
            validationSection.querySelectorAll('[data-supported-types]').forEach(function (controlGroup) {
                const supportedTypes = controlGroup.dataset.supportedTypes.split(',');
                const visible = !computed && supportedTypes.includes(type.value);
                controlGroup.classList.toggle('hidden', !visible);
                controlGroup.querySelectorAll('input').forEach(function (input) {
                    input.disabled = !visible;
                });
            });
            optionsSection.classList.toggle('hidden', hasDynamicSource);
            optionsSection.classList.toggle('opacity-50', !dropdown);
            optionList.querySelectorAll('input').forEach(function (input) {
                input.disabled = !dropdown || hasDynamicSource;
                input.required = dropdown && !hasDynamicSource;
            });
            optionList.querySelectorAll('button').forEach(function (button) {
                button.disabled = !dropdown || hasDynamicSource;
            });
            document.getElementById('add-option').disabled = !dropdown || hasDynamicSource;
            calculatorWrap.classList.toggle('hidden', !computed);
            calculatorKey.disabled = !computed;
            const dateDuration = computed && calculatorKey.value === 'date_duration_days';
            dateDurationSettings.classList.toggle('hidden', !dateDuration);
            dateDurationSettings.querySelectorAll('[data-duration-config]').forEach(function (control) {
                control.disabled = !dateDuration;
            });
        }

        document.getElementById('add-option').addEventListener('click', function () {
            addOptionRow();
            updateFieldControls();
        });

        optionList.addEventListener('click', function (event) {
            const button = event.target.closest('button');
            const row = button?.closest('.option-row');
            if (!row) {
                return;
            }

            if (button.classList.contains('remove-option')) {
                row.remove();
            } else if (button.classList.contains('move-option-up') && row.previousElementSibling) {
                optionList.insertBefore(row, row.previousElementSibling);
            } else if (button.classList.contains('move-option-down') && row.nextElementSibling) {
                optionList.insertBefore(row.nextElementSibling, row);
            }
            updateFieldControls();
        });

        type.addEventListener('change', updateFieldControls);
        source.addEventListener('change', updateFieldControls);
        dynamicDataSource.addEventListener('change', updateFieldControls);
        calculatorKey.addEventListener('change', updateFieldControls);
        updateFieldControls();
    }());
</script>
@endsection

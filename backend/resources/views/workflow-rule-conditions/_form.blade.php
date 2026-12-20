@php
    $selectedField = old('field_key', $condition->field_key ?? '');
    $selectedOperator = old('operator', $condition->operator ?? 'EQUALS');
    $selectedValue = old('condition_value', $condition->condition_value ?? '');
    $selectedValueTo = old('condition_value_to', $condition->condition_value_to ?? '');

    $fieldTypes = $fields;
    $selectedGroupId = old('condition_group_id', $condition->condition_group_id ?? $selectedGroup?->id ?? '');
@endphp

<div class="space-y-5">
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <p class="font-semibold">Please correct the following errors:</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div>
        <label for="field_key" class="mb-2 block text-sm font-semibold text-slate-700">
            Condition Field <span class="text-red-500">*</span>
        </label>

        <select id="field_key" name="field_key" required
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-700 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
            <option value="">Select a field</option>
            @foreach($fields as $key => $field)
            <option value="{{ $key }}" {{ $selectedField === $key ? 'selected' : '' }}>
                {{ $field['label'] }}
            </option>
            @endforeach
        </select>

        @error('field_key')
        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    @if($groups->isNotEmpty())
    <div>
        <label for="condition_group_id" class="mb-2 block text-sm font-semibold text-slate-700">
            Condition Group <span class="text-red-500">*</span>
        </label>
        <select id="condition_group_id" name="condition_group_id" required
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-700 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
            @foreach($groups as $group)
            <option value="{{ $group->id }}" @selected((string) $selectedGroupId === (string) $group->id)>
                Alternative {{ $group->group_order }} — AND conditions
            </option>
            @endforeach
        </select>
        @error('condition_group_id')
        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>
    @endif

    <div>
        <label for="operator" class="mb-2 block text-sm font-semibold text-slate-700">
            Operator <span class="text-red-500">*</span>
        </label>

        <select id="operator" name="operator" required
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-700 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
            <option value="">Select an operator</option>
        </select>

        @error('operator')
        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="condition_value_input" class="mb-2 block text-sm font-semibold text-slate-700">
            Condition Value <span class="text-red-500">*</span>
        </label>

        <input id="condition_value_input" name="condition_value"
            value="{{ $selectedValue }}" required maxlength="255"
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-700 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
        <select id="condition_value_select" name="condition_value" disabled
            class="hidden w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-700 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
        </select>

        @error('condition_value')
        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <div id="condition-value-to-wrapper" class="hidden">
        <label for="condition_value_to" class="mb-2 block text-sm font-semibold text-slate-700">
            Second Condition Value <span class="text-red-500">*</span>
        </label>

        <input id="condition_value_to" name="condition_value_to"
            value="{{ $selectedValueTo }}" maxlength="255"
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-700 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">

        @error('condition_value_to')
        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <div class="rounded-lg border border-blue-100 bg-blue-50 px-4 py-3">
        <p class="text-xs leading-5 text-[#285CA3]">
            <strong>Condition logic:</strong>             All conditions in this group use AND logic. Alternative groups use OR logic.
            BETWEEN uses inclusive boundaries; text comparisons are case-insensitive.
        </p>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const fields = @json($fieldTypes);
    const operators = @json($operatorOptions);

    const fieldSelect = document.getElementById('field_key');
    const operatorSelect = document.getElementById('operator');
    const valueInput = document.getElementById('condition_value_input');
    const valueSelect = document.getElementById('condition_value_select');
    const valueToInput = document.getElementById('condition_value_to');
    const valueToWrapper = document.getElementById('condition-value-to-wrapper');

    const oldOperator = @json($selectedOperator);
    const oldValue = @json($selectedValue);

    function updateValueInputType() {
        const field = fields[fieldSelect.value] || {};
        const fieldType = field.type || 'string';
        const rawType = field.field_type || fieldType;

        const inputTypes = {
            string: 'text',
            integer: 'number',
            decimal: 'number',
            date: 'date',
            time: 'time'
        };

        const useSelect = rawType === 'select' || rawType === 'checkbox';
        valueInput.disabled = useSelect;
        valueInput.required = !useSelect;
        valueSelect.disabled = !useSelect;
        valueSelect.required = useSelect;
        valueInput.classList.toggle('hidden', useSelect);
        valueSelect.classList.toggle('hidden', !useSelect);
        valueInput.type = inputTypes[fieldType] || 'text';
        valueToInput.type = inputTypes[fieldType] || 'text';
        valueSelect.innerHTML = '';
        if (useSelect) {
            const empty = document.createElement('option');
            empty.value = '';
            empty.textContent = 'Select a value';
            valueSelect.appendChild(empty);

            const options = rawType === 'checkbox'
                ? [{value: 'true', label: 'True'}, {value: 'false', label: 'False'}]
                : (field.options || []);
            options.forEach(item => {
                const option = document.createElement('option');
                option.value = item.value;
                option.textContent = item.label;
                option.selected = String(item.value) === String(oldValue);
                valueSelect.appendChild(option);
            });
        }

        if (fieldType === 'integer') {
            valueInput.step = '1';
            valueToInput.step = '1';
        } else if (fieldType === 'decimal') {
            valueInput.step = 'any';
            valueToInput.step = 'any';
        } else {
            valueInput.removeAttribute('step');
            valueToInput.removeAttribute('step');
        }
    }

    function updateOperators(preferredOperator = '') {
        const fieldKey = fieldSelect.value;
        const availableOperators = operators[fieldKey] || [];

        operatorSelect.innerHTML = '<option value="">Select an operator</option>';

        Object.entries(availableOperators).forEach(function ([operator, label]) {
            const option = document.createElement('option');
            option.value = operator;
            option.textContent = label;
            operatorSelect.appendChild(option);
        });

        if (Object.prototype.hasOwnProperty.call(availableOperators, preferredOperator)) {
            operatorSelect.value = preferredOperator;
        } else {
            const operatorKeys = Object.keys(availableOperators);

            if (operatorKeys.length === 1) {
                operatorSelect.value = operatorKeys[0];
            }
        }

        updateBetweenVisibility();
    }

    function updateBetweenVisibility() {
        const isBetween = operatorSelect.value === 'BETWEEN';

        valueToWrapper.classList.toggle('hidden', !isBetween);
        valueToInput.required = isBetween;

        updateValueInputType();
    }

    fieldSelect.addEventListener('change', function () {
        updateOperators();
    });

    operatorSelect.addEventListener('change', updateBetweenVisibility);

    updateOperators(oldOperator);
});
</script>


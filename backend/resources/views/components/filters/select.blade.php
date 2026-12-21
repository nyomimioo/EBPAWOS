@props([
    'name',
    'label',
    'options' => [],
    'value' => '',
    'allLabel' => 'All',
    'optionValue' => 'id',
    'optionLabel' => 'label',
    'optionDepartmentId' => null,
    'id' => null,
])

<div class="min-w-0 flex-1">
    <label for="{{ $id ?? $name.'-filter' }}" class="mb-1.5 block text-xs font-semibold text-slate-600">
        {{ $label }}
    </label>
    <select
        id="{{ $id ?? $name.'-filter' }}"
        name="{{ $name }}"
        {{ $attributes->merge(['class' => 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100']) }}>
        <option value="">{{ $allLabel }}</option>
        @foreach($options as $option)
            @php
                $optionKey = data_get($option, $optionValue);
                $optionText = data_get($option, $optionLabel);
            @endphp
            <option
                value="{{ $optionKey }}"
                @if($optionDepartmentId !== null) data-department-id="{{ data_get($option, $optionDepartmentId) }}" @endif
                @selected((string) $value === (string) $optionKey)>
                {{ $optionText }}
            </option>
        @endforeach
    </select>
</div>

@props([
    'name' => 'search',
    'label' => 'Search',
    'value' => '',
    'placeholder' => 'Search...',
])

<div class="min-w-0 flex-1">
    <label for="{{ $name }}-filter" class="mb-1.5 block text-xs font-semibold text-slate-600">
        {{ $label }}
    </label>
    <input
        id="{{ $name }}-filter"
        type="search"
        name="{{ $name }}"
        value="{{ $value }}"
        placeholder="{{ $placeholder }}"
        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
</div>

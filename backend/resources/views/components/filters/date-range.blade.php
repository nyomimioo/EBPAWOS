@props([
    'from' => '',
    'to' => '',
])

<div class="grid min-w-0 flex-1 grid-cols-1 gap-3 sm:grid-cols-2">
    <div>
        <label for="date-from-filter" class="mb-1.5 block text-xs font-semibold text-slate-600">
            Date From
        </label>
        <input
            id="date-from-filter"
            type="date"
            name="date_from"
            value="{{ $from }}"
            max="{{ $to }}"
            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
    </div>
    <div>
        <label for="date-to-filter" class="mb-1.5 block text-xs font-semibold text-slate-600">
            Date To
        </label>
        <input
            id="date-to-filter"
            type="date"
            name="date_to"
            value="{{ $to }}"
            min="{{ $from }}"
            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
    </div>
</div>

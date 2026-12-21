@props([
    'value' => 15,
    'options' => [10, 15, 25, 50, 100],
])

<div class="w-full sm:w-36">
    <label for="per-page-filter" class="mb-1.5 block text-xs font-semibold text-slate-600">
        Rows per page
    </label>
    <select
        id="per-page-filter"
        name="per_page"
        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
        @foreach($options as $option)
            <option value="{{ $option }}" @selected((int) $value === (int) $option)>
                {{ $option }}
            </option>
        @endforeach
    </select>
</div>

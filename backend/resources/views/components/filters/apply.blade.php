<button
    type="submit"
    class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
    {{ $slot->isEmpty() ? 'Apply Filters' : $slot }}
</button>

@props(['label' => 'Row actions'])

@php($menuId = 'row-actions-'.\Illuminate\Support\Str::uuid())

<div class="flex justify-end" data-row-action-root>
    <button type="button"
        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 hover:text-[#142D4E] focus:outline-none focus:ring-2 focus:ring-blue-200"
        aria-label="{{ $label }}"
        aria-haspopup="true"
        aria-expanded="false"
        aria-controls="{{ $menuId }}"
        data-row-action-toggle>
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <circle cx="5" cy="12" r="1.75" />
            <circle cx="12" cy="12" r="1.75" />
            <circle cx="19" cy="12" r="1.75" />
        </svg>
    </button>

    <div id="{{ $menuId }}"
        class="fixed z-[100] hidden max-h-[min(32rem,calc(100vh-1rem))] min-w-48 max-w-[calc(100vw-1rem)] overflow-y-auto rounded-lg border border-slate-200 bg-white p-2 shadow-xl ring-1 ring-black/5"
        role="group"
        aria-label="{{ $label }}"
        data-row-action-menu
        hidden>
        <div class="flex flex-col items-stretch gap-1">
            {{ $slot }}
        </div>
    </div>
</div>

@props([
    'href',
    'active' => false,
])

@if($active)
    <a
        href="{{ $href }}"
        class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-5 py-2.5 text-center text-sm font-medium text-slate-600 transition hover:bg-slate-50">
        {{ $slot->isEmpty() ? 'Reset' : $slot }}
    </a>
@endif

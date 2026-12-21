@props([
    'type' => 'info',
    'title' => null,
    'message' => null,
    'dismissible' => true,
])

@php
    $alertType = in_array($type, ['success', 'error', 'warning', 'info'], true) ? $type : 'info';
    $styles = [
        'success' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
        'error' => 'border-red-200 bg-red-50 text-red-800',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-900',
        'info' => 'border-blue-200 bg-blue-50 text-blue-900',
    ];
    $role = $alertType === 'error' ? 'alert' : 'status';
@endphp

<div
    {{ $attributes->merge([
        'class' => 'mb-4 flex items-start justify-between gap-4 rounded-lg border px-4 py-3 text-sm '.$styles[$alertType],
    ]) }}
    role="{{ $role }}"
    aria-live="{{ $alertType === 'error' ? 'assertive' : 'polite' }}"
    data-system-message
    data-message-type="{{ $alertType }}"
>
    <div class="min-w-0 flex-1">
        @if($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        @if($message)
            <p @class(['mt-1' => $title])>{{ $message }}</p>
        @endif
        {{ $slot }}
    </div>
    @if($dismissible)
        <button
            type="button"
            class="shrink-0 rounded p-1 opacity-70 transition hover:bg-black/5 hover:opacity-100 focus:outline-none focus:ring-2 focus:ring-current"
            aria-label="Dismiss alert"
            data-dismiss-alert
        >
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path d="M4.293 4.293a1 1 0 0 1 1.414 0L10 8.586l4.293-4.293a1 1 0 1 1 1.414 1.414L11.414 10l4.293 4.293a1 1 0 0 1-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 0 1-1.414-1.414L8.586 10 4.293 5.707a1 1 0 0 1 0-1.414Z" />
            </svg>
        </button>
    @endif
</div>

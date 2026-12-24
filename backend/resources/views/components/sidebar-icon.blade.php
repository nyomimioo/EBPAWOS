@props(['name'])

@php
    $paths = [
        'assignments' => [
            'M8 6h13M8 12h13M8 18h13',
            'M3 6h.01M3 12h.01M3 18h.01',
        ],
        'user-plus' => [
            'M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2',
            'M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM19 8v6m3-3h-6',
        ],
        'user-check' => [
            'M15 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2',
            'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm8 2 2 2 4-4',
        ],
        'history' => [
            'M3 12a9 9 0 1 0 2.64-6.36L3 8',
            'M3 3v5h5m4-1v5l3 2',
        ],
        'settings' => [
            'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z',
            'm19.4 15 .1.1 1.4 1.1-1.5 2.6-1.7-.6a7.9 7.9 0 0 1-1.5.9L16 21h-3l-.3-1.9a7.9 7.9 0 0 1-1.5-.9l-1.7.6L8 16.2l1.4-1.1a7.3 7.3 0 0 1 0-1.8L8 12.2l1.5-2.6 1.7.6a7.9 7.9 0 0 1 1.5-.9L13 7h3l.3 2.3a7.9 7.9 0 0 1 1.5.9l1.7-.6 1.5 2.6-1.4 1.1a7.3 7.3 0 0 1 0 1.7Z',
        ],
        'request-type' => [
            'M4 5h16M4 12h16M4 19h16',
            'M8 3v4m8 3v4m-8 3v4',
        ],
    ];
@endphp

<svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
    @foreach ($paths[$name] ?? $paths['assignments'] as $path)
        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $path }}" />
    @endforeach
</svg>

@props(['size' => 56])

<img
    src="{{ asset('images/ebpawos-logo.png') }}"
    alt="EBPAWOS logo"
    width="{{ $size }}"
    height="{{ $size }}"
    {{ $attributes->merge(['style' => "width: {$size}px; height: {$size}px; flex-shrink: 0; object-fit: contain;"]) }}
>

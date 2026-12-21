@props(['action'])

<form method="GET" action="{{ $action }}" {{ $attributes->merge(['class' => 'rounded-xl border border-slate-200 bg-white p-4 shadow-sm']) }}>
    {{ $slot }}
</form>

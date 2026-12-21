@props(['filters' => []])

@if(count($filters) > 0)
    <div class="flex flex-wrap items-center gap-2" aria-label="Active filters">
        @foreach($filters as $label)
            <span class="inline-flex rounded-full bg-blue-50 px-3 py-1 text-xs font-medium text-[#285CA3]">
                {{ $label }}
            </span>
        @endforeach
    </div>
@endif

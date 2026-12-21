@if($errors->any())
    <x-system-messages.error>
        <ul class="list-inside list-disc space-y-1">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </x-system-messages.error>
@endif

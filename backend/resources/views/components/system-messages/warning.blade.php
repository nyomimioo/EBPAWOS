@props(['title' => null, 'message' => null, 'dismissible' => true])
<x-system-messages.alert type="warning" :title="$title" :message="$message" :dismissible="$dismissible">
    {{ $slot }}
</x-system-messages.alert>

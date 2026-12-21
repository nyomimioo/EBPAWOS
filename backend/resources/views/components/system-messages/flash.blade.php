@foreach(['success', 'error', 'warning', 'info', 'password_success'] as $flashKey)
    @if(session($flashKey))
        <x-system-messages.alert
            :type="session('system_message_type', $flashKey === 'password_success' ? 'success' : $flashKey)"
            :message="session($flashKey)"
        />
    @endif
@endforeach

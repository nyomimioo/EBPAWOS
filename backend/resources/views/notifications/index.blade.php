@extends('layouts.app')

@section('title', 'Notifications | EBPAWOS')
@section('page-heading', 'Notifications')
@section('page-description', 'Review notifications addressed to your account.')

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-xl font-bold text-[#142D4E]">My Notifications</h1>
        <p class="mt-1 text-sm text-slate-500">
            Review notifications sent to your account.
        </p>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <form method="GET" action="{{ route('notifications.index') }}" class="space-y-4">
            <div>
                <label for="search" class="mb-1.5 block text-xs font-semibold text-slate-600">
                    Search
                </label>
                <input
                    id="search"
                    type="search"
                    name="search"
                    value="{{ $filters['search'] }}"
                    maxlength="255"
                    placeholder="Search notification title or message..."
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label for="notification_type_id" class="mb-1.5 block text-xs font-semibold text-slate-600">
                        Notification Type
                    </label>
                    <select
                        id="notification_type_id"
                        name="notification_type_id"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                        <option value="">All Types</option>
                        @foreach($notificationTypes as $notificationType)
                        <option
                            value="{{ $notificationType->id }}"
                            @selected((string) $filters['notification_type_id'] === (string) $notificationType->id)>
                            {{ $notificationType->label }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="status" class="mb-1.5 block text-xs font-semibold text-slate-600">
                        Read Status
                    </label>
                    <select
                        id="status"
                        name="status"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                        <option value="">All Statuses</option>
                        <option value="unread" @selected($filters['status'] === 'unread')>Unread</option>
                        <option value="read" @selected($filters['status'] === 'read')>Read</option>
                    </select>
                </div>
            </div>

            <div class="flex flex-col gap-2 border-t border-slate-100 pt-3 sm:flex-row sm:items-center">
                <button
                    type="submit"
                    class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                    Apply Filters
                </button>

                @if(collect($filters)->contains(fn ($value) => $value !== ''))
                <a
                    href="{{ route('notifications.index') }}"
                    class="rounded-lg border border-slate-300 px-5 py-2.5 text-center text-sm font-medium text-slate-600 transition hover:bg-slate-50">
                    Clear Filters
                </a>
                @endif
            </div>
        </form>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col justify-between gap-2 border-b border-slate-200 px-5 py-4 sm:flex-row sm:items-center">
            <div>
                <h2 class="font-semibold text-[#142D4E]">Notification History</h2>
                <p class="mt-1 text-xs text-slate-500">
                    {{ number_format($notifications->total()) }} notification(s) found
                </p>
            </div>
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                    Latest First
                </span>
                @if($unreadNotificationCount > 0 && auth()->user()->hasPermission('notifications.mark-read'))
                <form
                    method="POST"
                    action="{{ route('notifications.read-all', $filters) }}">
                    @csrf
                    <button
                        type="submit"
                        class="inline-flex w-full items-center justify-center rounded-lg bg-[#142D4E] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#285CA3] sm:w-auto">
                        Mark All as Read
                    </button>
                </form>
                @endif
            </div>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse($notifications as $notification)
            <article class="px-5 py-4 transition hover:bg-slate-50/70">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <h3 class="break-words font-semibold text-[#142D4E]">
                            {{ $notification->title ?: 'Notification' }}
                        </h3>
                        <p class="mt-1 whitespace-pre-line break-words text-sm text-slate-600">
                            {{ $notification->message ?: '—' }}
                        </p>
                        @if($notification->related_type === \App\Models\DepartmentManagerAssignment::class && $notification->related_id)
                        <a href="{{ route('department-manager-assignments.notification', $notification->related_id) }}"
                            class="mt-2 inline-flex text-xs font-semibold text-[#285CA3] hover:underline">
                            View Department Manager Assignment
                        </a>
                        @endif
                        @if($notification->related_type === \App\Models\OfficerActingAssignment::class && $notification->related_id)
                        <a href="{{ route('officer-acting-assignments.notification', $notification->related_id) }}"
                            class="mt-2 inline-flex text-xs font-semibold text-[#285CA3] hover:underline">
                            View Officer Acting Assignment
                        </a>
                        @endif
                        @if($notification->related_type === \App\Models\Task::class && $notification->related_id)
                        <a href="{{ route('tasks.show', $notification->related_id) }}"
                            class="mt-2 inline-flex text-xs font-semibold text-[#285CA3] hover:underline">
                            Review Approval Task
                        </a>
                        @endif
                        @if($notification->related_type === \App\Models\Request::class && $notification->related_id)
                        <a href="{{ route('requests.show', $notification->related_id) }}"
                            class="mt-2 inline-flex text-xs font-semibold text-[#285CA3] hover:underline">
                            View Request
                        </a>
                        @endif
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-2 sm:justify-end">
                        <span class="inline-flex rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#285CA3]">
                            {{ $notification->notificationType?->label ?? 'Unknown type' }}
                        </span>
                        <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $notification->read_at ? 'bg-slate-100 text-slate-600' : 'bg-amber-50 text-amber-700' }}">
                            {{ $notification->read_at ? 'Read' : 'Unread' }}
                        </span>
                    </div>
                </div>

                <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-xs text-slate-500">
                        {{ $notification->created_at?->format('d M Y, h:i A') ?? 'Timestamp unavailable' }}
                    </p>

                    @if($notification->read_at === null)
                    <form
                        method="POST"
                        action="{{ route('notifications.read', ['notification' => $notification->id] + $filters) }}">
                        @csrf
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center rounded-lg border border-[#285CA3] px-3 py-2 text-xs font-semibold text-[#285CA3] transition hover:bg-blue-50">
                            Mark as Read
                        </button>
                    </form>
                    @endif
                </div>
            </article>
            @empty
            <div class="px-5 py-14 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0" />
                    </svg>
                </div>
                <h3 class="mt-3 font-semibold text-slate-700">No notifications found</h3>
                <p class="mt-1 text-sm text-slate-500">
                    @if(collect($filters)->contains(fn ($value) => $value !== ''))
                        Try adjusting or clearing your filters.
                    @else
                        Notifications sent to your account will appear here.
                    @endif
                </p>
                @if(collect($filters)->contains(fn ($value) => $value !== ''))
                <a
                    href="{{ route('notifications.index') }}"
                    class="mt-4 inline-flex rounded-lg bg-[#142D4E] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                    Clear Filters
                </a>
                @endif
            </div>
            @endforelse
        </div>

        @if($notifications->hasPages())
        <div class="border-t border-slate-100 px-5 py-4">
            {{ $notifications->links() }}
        </div>
        @endif
    </div>
</div>
@endsection

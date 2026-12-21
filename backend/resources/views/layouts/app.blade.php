<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'EBPAWOS')</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-[#F5F7FA] font-sans text-slate-800 antialiased">

    @auth

    <div class="flex min-h-screen flex-col lg:h-screen lg:flex-row lg:overflow-hidden">

        {{-- Sidebar --}}
        <aside class="flex w-full shrink-0 flex-col bg-[#0F223C] text-slate-200 lg:h-screen lg:w-64 lg:overflow-hidden">

            {{-- Brand --}}
            <div class="shrink-0 border-b border-white/10 px-5 py-4">
                <h1 class="text-xl font-extrabold tracking-wide text-white">
                    EBPAWOS
                </h1>
                <p class="mt-1 text-[11px] text-blue-200">
                    Enterprise Workflow System
                </p>
            </div>

            {{-- Navigation --}}
            <nav class="min-h-0 flex-1 space-y-2 overflow-y-auto px-3 py-3 text-sm">

                {{-- Main Menu --}}
                <details class="group" @if(request()->routeIs('dashboard')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[10px] font-bold uppercase tracking-widest text-blue-300 transition hover:bg-white/5">
                        <span>Main Menu</span>
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                        </svg>
                    </summary>

                    <div class="mt-1 space-y-1">
                        <a href="{{ route('dashboard') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition
                            {{ request()->routeIs('dashboard') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100 hover:bg-white/10' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-6v-7h-4v7H4a1 1 0 0 1-1-1V10.5Z" />
                            </svg>
                            Dashboard
                        </a>
                    </div>
                </details>

                {{-- Organization --}}
                <details class="group" @if(request()->routeIs('users.*', 'departments.*', 'positions.*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[10px] font-bold uppercase tracking-widest text-blue-300 transition hover:bg-white/5">
                        <span>Organization</span>
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                        </svg>
                    </summary>

                    <div class="mt-1 space-y-1">

                        @if(auth()->user()->hasPermission('users.view'))
                        <a href="{{ route('users.index') }}" class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('users.*') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
    <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
        <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m6-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm8-1a4 4 0 1 0 0-8m4 19v-2a4 4 0 0 0-3-3.87" />
    </svg>
    User Management
</a>
                        @endif

                        @if(auth()->user()->hasPermission('departments.view'))
                        <a href="{{ route('departments.index') }}" class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('departments.*') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6M9 9h.01M15 9h.01" />
                            </svg>
                            Department Management
                        </a>
                        @endif

                                                @if(auth()->user()->hasPermission('department-manager-assignments.view'))
                                                <a href="{{ route('department-manager-assignments.index') }}"
                                                    class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('department-manager-assignments.*') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                                                    <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m6-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm6 0a3 3 0 0 0 0-6m3 17v-2a4 4 0 0 0-3-3.87" />
                                                    </svg>
                                                    Manager Assignments
                                                </a>
                                                @endif

                                                @if(auth()->user()->hasPermission('officer-acting-assignments.view'))
                                                <a href="{{ route('officer-acting-assignments.index') }}"
                                                    class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('officer-acting-assignments.*') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                                                    <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m6-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm6 0a3 3 0 0 0 0-6m3 17v-2a4 4 0 0 0-3-3.87" />
                                                    </svg>
                                                    Officer Assignments
                                                </a>
                                                @endif

                        @if(auth()->user()->hasPermission('positions.view'))
                        <a href="{{ route('positions.index') }}" class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('positions.*') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 21h16M6 21V7l6-4 6 4v14M9 10h.01M15 10h.01M9 14h.01M15 14h.01M10 21v-4h4v4" />
                            </svg>
                            Position Management
                        </a>
                        @endif

                    </div>
                </details>

                {{-- Access Control --}}
                <details class="group" @if(request()->routeIs('roles.permissions.*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[10px] font-bold uppercase tracking-widest text-blue-300 transition hover:bg-white/5">
                        <span>Access Control</span>
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                        </svg>
                    </summary>

                    <div class="mt-1 space-y-1">

                        @if(auth()->user()->hasPermission('roles.view') || auth()->user()->hasPermission('permissions.view'))
                        <a href="{{ route('roles.permissions.index') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('roles.permissions.*') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">

                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4 6v5c0 5 3.5 8.5 8 10 4.5-1.5 8-5 8-10V6l-8-3Zm-3 9 2 2 4-4" />
                            </svg>
                            Role &amp; Permission Management
                        </a>
                        @endif

                    </div>
                </details>

                {{-- Workflow --}}
                <details class="group" @if(request()->routeIs('request-types.*', 'workflows.*', 'requests.*', 'tasks.*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[10px] font-bold uppercase tracking-widest text-blue-300 transition hover:bg-white/5">
                        <span>Workflow</span>
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                        </svg>
                    </summary>

                    <div class="mt-1 space-y-1">
                        @if(auth()->user()->hasPermission('request-types.view'))
                        <a href="{{ route('request-types.index') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('request-types.*') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 5h16M4 12h16M4 19h16M8 3v4m8 3v4m-8 3v4" />
                            </svg>
                            Request Type Management
                        </a>
                        @endif

                        @if(auth()->user()->hasPermission('workflows.view'))
                        <a href="{{ route('workflows.index') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('workflows.*') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h12l-3-3m3 3-3 3M20 17H8l3 3m-3-3 3-3" />
                            </svg>
                            Workflow Management
                        </a>
                        @endif

                        @if(auth()->user()->hasPermission('requests.view'))
                        <a href="{{ route('requests.index') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('requests.*') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v13H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm7 0v5h5M9 13h6m-6 4h6" />
                            </svg>
                            Request Management
                        </a>
                        @endif

                        @if(auth()->user()->hasPermission('approvals.view'))
                        <a href="{{ route('tasks.index') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('tasks.*') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" />
                            </svg>
                            Approval Tasks
                        </a>
                        @endif
                    </div>
                </details>

                {{-- Monitoring --}}
                <details class="group" @if(request()->routeIs('reports.*', 'audit-logs.*', 'notifications.*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[10px] font-bold uppercase tracking-widest text-blue-300 transition hover:bg-white/5">
                        <span>Monitoring</span>
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                        </svg>
                    </summary>

                    <div class="mt-1 space-y-1">
                        @if(auth()->user()->hasPermission('notifications.view'))
                        <a href="{{ route('notifications.index') }}"
                           class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('notifications.*') ? 'bg-white/10 text-white font-semibold' : 'text-blue-100/90 hover:bg-white/5 hover:text-white' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0" />
                            </svg>
                            Notifications
                            @if($unreadNotificationCount > 0)
                            <span
                                aria-label="{{ $unreadNotificationCount }} unread notifications"
                                class="inline-flex min-w-5 items-center justify-center rounded-full bg-white px-1.5 py-0.5 text-[10px] font-bold text-[#142D4E]">
                                {{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}
                            </span>
                            @endif
                        </a>
                        @endif

                        @if(auth()->user()->hasPermission('reports.view'))
                        <a href="{{ route('reports.index') }}"
                           class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('reports.*') ? 'bg-white/10 text-white font-semibold' : 'text-blue-100/90 hover:bg-white/5 hover:text-white' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 19V5m0 14h16M8 15v-4m4 4V8m4 7v-6m4 6V4" />
                            </svg>
                            Reports
                        </a>
                        @endif

                        @if(auth()->user()->hasPermission('audit-logs.view'))
                        <a href="{{ route('audit-logs.index') }}"
                           class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('audit-logs.*') ? 'bg-white/10 text-white font-semibold' : 'text-blue-100/90 hover:bg-white/5 hover:text-white' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                            </svg>
                            Audit Logs
                        </a>
                        @endif

                        @if(auth()->user()->hasPermission('system-settings.view'))
                        <a href="{{ route('system-settings.edit') }}"
                           class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('system-settings.*') ? 'bg-white/10 text-white font-semibold' : 'text-blue-100/90 hover:bg-white/5 hover:text-white' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm8-3.5a7.8 7.8 0 0 0-.1-1l2-1.5-2-3.4-2.4 1a8 8 0 0 0-1.7-1L15.5 3h-4l-.3 3.1a8 8 0 0 0-1.7 1l-2.4-1-2 3.4 2 1.5a7.8 7.8 0 0 0 0 2l-2 1.5 2 3.4 2.4-1a8 8 0 0 0 1.7 1l.3 3.1h4l.3-3.1a8 8 0 0 0 1.7-1l2.4 1 2-3.4-2-1.5c.1-.3.1-.7.1-1Z" />
                            </svg>
                            System Settings
                        </a>
                        @endif

                        @if(auth()->user()->hasPermission('system-messages.view'))
                        <a href="{{ route('system-messages.index') }}"
                           class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('system-messages.*') ? 'bg-white/10 text-white font-semibold' : 'text-blue-100/90 hover:bg-white/5 hover:text-white' }}">
                            System Messages
                        </a>
                        @endif
                    </div>
                </details>

                {{-- Account --}}
                <details class="group" @if(request()->routeIs('profile.*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[10px] font-bold uppercase tracking-widest text-blue-300 transition hover:bg-white/5">
                        <span>Account</span>
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                        </svg>
                    </summary>

                    <div class="mt-1">
                        <a href="{{ route('profile.edit') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition
                            {{ request()->routeIs('profile.*') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100 hover:bg-white/10' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m8-8a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" />
                            </svg>
                            My Profile
                        </a>
                    </div>
                </details>

            </nav>

            {{-- User Information and Logout --}}
            <div class="shrink-0 border-t border-white/10 p-3">

                <div class="mb-3 flex items-center gap-3">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[#285CA3] text-sm font-semibold text-white">
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    </div>

                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-white">
                            {{ auth()->user()->name }}
                        </p>
                        <p class="truncate text-[11px] text-blue-200">
                            {{ auth()->user()->selectedRoleName() ?? auth()->user()->company_email }}
                        </p>
                    </div>
                </div>

                @if(auth()->user()->roles()->where('roles.is_active', true)->count() > 1)
                <a href="{{ route('role-context.show') }}"
                    class="mb-2 block rounded-lg px-3 py-2 text-sm text-blue-100 transition hover:bg-white/10 hover:text-white">
                    Switch role
                </a>
                @endif

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"
                        class="w-full rounded-lg px-3 py-2 text-left text-sm text-blue-100 transition hover:bg-red-700/80 hover:text-white">
                        <span class="inline-flex items-center gap-3">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17l5-5-5-5m5 5H9m4 5v1a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v1" />
                            </svg>
                            Logout
                        </span>
                    </button>
                </form>

            </div>

        </aside>

        {{-- Main Area --}}
        <div class="flex min-h-0 min-w-0 flex-1 flex-col lg:overflow-hidden">

            {{-- Top Header --}}
            <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3 shadow-sm sm:px-5">

                <div class="min-w-0">
                    <h2 class="truncate text-base font-bold text-[#142D4E]">
                        @yield('page-heading', 'Dashboard')
                    </h2>

                    <p class="mt-0.5 hidden text-[11px] text-slate-500 sm:block">
                        @yield('page-description', 'Enterprise Business Process Automation and Workflow Orchestration System')
                    </p>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    @if(count($systemMessageLocales) > 1)
                    <form method="POST" action="{{ route('locale.update') }}">
                        @csrf
                        <label class="sr-only" for="system-message-locale">Language</label>
                        <select id="system-message-locale" name="locale" onchange="this.form.submit()"
                            class="max-w-24 rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-700">
                            @foreach($systemMessageLocales as $locale)
                                <option value="{{ $locale }}" @selected($selectedSystemMessageLocale === $locale)>{{ $locale }}</option>
                            @endforeach
                        </select>
                    </form>
                    @endif
                    <div class="hidden text-right sm:block">
                        <p class="text-xs font-semibold text-slate-800">
                            {{ auth()->user()->name }}
                        </p>
                        <p class="text-[11px] text-slate-500">
                            {{ auth()->user()->company_email }}
                        </p>
                    </div>

                    <div class="flex h-9 w-9 items-center justify-center rounded-full bg-[#E8EFF8] text-sm font-bold text-[#142D4E]">
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    </div>
                </div>

            </header>

            {{-- Page Content --}}
            <main class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-5 lg:p-6">

                <x-system-messages.flash />

                @yield('content')

            </main>

        </div>

    </div>
    @endauth
    @stack('scripts')

</body>

</html>

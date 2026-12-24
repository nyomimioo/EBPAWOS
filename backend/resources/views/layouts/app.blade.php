<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'EBPAWOS')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/ebpawos-logo.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-[#F5F7FA] font-sans text-slate-800 antialiased">

    @auth
    @php
        $registrationRole = app(\App\Services\SelectedRoleContext::class)
            ->currentRole(auth()->user(), request());
        $registrationAuthority = app(\App\Services\EmployeeRegistrationAuthority::class);
        $canRegisterEmployees = $registrationAuthority->canRegister(auth()->user(), $registrationRole);
        $canReviewEmployeeRegistrations = $registrationAuthority->canReview(auth()->user(), $registrationRole);
    @endphp

    <div class="flex min-h-screen flex-col lg:flex-row">

        {{-- Sidebar --}}
        <aside class="app-sidebar flex w-full shrink-0 flex-col lg:sticky lg:top-0 lg:h-screen lg:w-64 lg:overflow-hidden">

            {{-- Brand --}}
            <div class="shrink-0 border-b border-slate-200 px-5 py-4">
                <div class="flex items-center gap-3">
                    <x-brand-logo :size="52" />
                    <div>
                        <h1 class="text-xl font-extrabold tracking-wide text-[#142D4E]">
                            EBPAWOS
                        </h1>
                        <p class="mt-1 text-[11px] text-slate-500">
                            Enterprise Workflow System
                        </p>
                    </div>
                </div>
            </div>

            {{-- Navigation --}}
            <nav class="min-h-0 flex-1 space-y-2 overflow-y-auto px-3 py-3 text-xs">

                {{-- Main Menu --}}
                <details class="group" @if(request()->routeIs('dashboard')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[13px] font-bold uppercase tracking-wide text-blue-300 transition hover:bg-white/5">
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

                @if(auth()->user()->hasSelectedRole('Department Manager'))
                <details class="group" @if(request()->routeIs('department-hr-work-allocations.*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[13px] font-bold uppercase tracking-wide text-blue-300 transition hover:bg-white/5">
                        <span>My Department</span>
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                        </svg>
                    </summary>
                    <div class="mt-1 space-y-1">
                        @if(auth()->user()->hasPermission('officer-acting-assignments.manage'))
                        <a href="{{ route('dashboard') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('dashboard') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-6v-7h-4v7H4a1 1 0 0 1-1-1V10.5Z" />
                            </svg>
                            Department Overview
                        </a>
                        <a href="{{ route('department-hr-work-allocations.primary') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('department-hr-work-allocations.primary') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                            <x-sidebar-icon name="assignments" />
                            Primary Officer Assignments
                        </a>
                        <a href="{{ route('department-hr-work-allocations.backups') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('department-hr-work-allocations.backups') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                            <x-sidebar-icon name="assignments" />
                            Backup Officer Assignments
                        </a>
                        <a href="{{ route('department-hr-work-allocations.acting') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('department-hr-work-allocations.acting') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                            <x-sidebar-icon name="user-check" />
                            Acting Officer Assignments
                        </a>
                        <a href="{{ route('department-hr-work-allocations.history') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('department-hr-work-allocations.history') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">
                            <x-sidebar-icon name="history" />
                            Officer Assignment History
                        </a>
                        @else
                        <p class="rounded-lg px-3 py-2.5 text-xs text-amber-200" aria-disabled="true">
                            Officer assignment access is not enabled for this role.
                        </p>
                        @endif
                    </div>
                </details>
                @endif

                {{-- Organization --}}
                <details class="group" @if(request()->routeIs('users.*', 'departments.*', 'positions.*', 'department-manager-assignments.*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[13px] font-bold uppercase tracking-wide text-blue-300 transition hover:bg-white/5">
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
                                                    Department Manager Assignments
                                                </a>
                                                @elseif(auth()->user()->hasSelectedRole('System Administrator'))
                                                <span class="flex items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-blue-100/60" aria-disabled="true" title="Required permission: department-manager-assignments.view">
                                                    <x-sidebar-icon name="assignments" />
                                                    <span>Department Manager Assignments</span>
                                                    <span class="text-[10px] uppercase tracking-wide">Permission required</span>
                                                </span>
                                                @endif

                                                @if(auth()->user()->hasPermission('officer-acting-assignments.view')
                                                    && !auth()->user()->hasSelectedRole('Department Manager'))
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

                @if($canRegisterEmployees)
                <details class="group" @if(request()->routeIs('employee-registrations.*') && !request()->routeIs('employee-registrations.review*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[13px] font-bold uppercase tracking-wide text-blue-300 transition hover:bg-white/5">
                        <span>Employee Registration</span>
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                        </svg>
                    </summary>
                    <div class="mt-1 space-y-1">
                        <a href="{{ route('employee-registrations.create') }}" class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-blue-100/90 transition hover:bg-white/10">
                            <x-sidebar-icon name="user-plus" />
                            Register Employee
                        </a>
                        <a href="{{ route('employee-registrations.index') }}" class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-blue-100/90 transition hover:bg-white/10">
                            <x-sidebar-icon name="history" />
                            Registration History
                        </a>
                    </div>
                </details>
                @endif

                @if($canReviewEmployeeRegistrations)
                <details class="group" @if(request()->routeIs('employee-registrations.review*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[13px] font-bold uppercase tracking-wide text-blue-300 transition hover:bg-white/5">
                        <span>Employee Registration Review</span>
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                            <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </summary>
                    <div class="mt-1 space-y-1">
                        <a href="{{ route('employee-registrations.review') }}" class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-blue-100/90 transition hover:bg-white/10">
                            <x-sidebar-icon name="user-check" />
                            Pending Registrations
                        </a>
                    </div>
                </details>
                @endif

                @if(auth()->user()->hasSelectedRole('System Administrator'))
                <details class="group" @if(request()->routeIs('employee-registration-settings.*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[13px] font-bold uppercase tracking-wide text-blue-300 transition hover:bg-white/5">
                        <span>Registration Settings</span>
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                        </svg>
                    </summary>
                    <div class="mt-1 space-y-1">
                        @if(auth()->user()->hasPermission('employee-registration-settings.manage'))
                        <a href="{{ route('employee-registration-settings.index') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-blue-100/90 transition hover:bg-white/10">
                            <x-sidebar-icon name="settings" />
                            Assign Registration HR Officer
                        </a>
                        @else
                        <span class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-blue-100/60" aria-disabled="true">
                            <x-sidebar-icon name="settings" />
                            Assign Registration HR Officer
                        </span>
                        @endif
                    </div>
                </details>
                @endif

                @if(auth()->user()->hasSelectedRole('System Administrator'))
                <details class="group" @if(request()->routeIs('officer-work-allocations.responsibilities')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-1 rounded-lg px-2 py-2.5 text-[13px] font-bold uppercase tracking-tight text-blue-300 transition hover:bg-white/5">
                        <span class="whitespace-nowrap">Responsibility Configuration</span>
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                        </svg>
                    </summary>
                    <div class="mt-1 space-y-1">
                        @if(auth()->user()->hasPermission('officer-work-allocations.manage-non-hr'))
                        <a href="{{ route('officer-work-allocations.responsibilities', ['focus' => 'request-types']) }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-blue-100/90 transition hover:bg-white/10">
                            <x-sidebar-icon name="request-type" />
                            Responsibility Configuration
                        </a>
                        @else
                        <span class="flex items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-blue-100/60" aria-disabled="true" title="Required permission: officer-work-allocations.manage-non-hr">
                            <x-sidebar-icon name="request-type" />
                            <span>Responsibility Configuration</span>
                            <span class="text-[10px] uppercase tracking-wide">Permission required</span>
                        </span>
                        @endif
                    </div>
                </details>
                @endif

                {{-- Access Control --}}
                <details class="group" @if(request()->routeIs('access-control.*', 'roles.permissions.*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[13px] font-bold uppercase tracking-wide text-blue-300 transition hover:bg-white/5">
                        <span>Access Control</span>
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                        </svg>
                    </summary>

                    <div class="mt-1 space-y-1">

                        @if(auth()->user()->hasPermission('roles.view') || auth()->user()->hasPermission('permissions.view'))
                        <a href="{{ route('access-control.index') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('access-control.*', 'roles.permissions.*') ? 'bg-[#285CA3] font-semibold text-white' : 'text-blue-100/90 hover:bg-white/10' }}">

                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4 6v5c0 5 3.5 8.5 8 10 4.5-1.5 8-5 8-10V6l-8-3Zm-3 9 2 2 4-4" />
                            </svg>
                            Access Control
                        </a>
                        @endif

                    </div>
                </details>

                {{-- Workflow --}}
                <details class="group" @if(request()->routeIs('request-types.*', 'workflows.*', 'requests.*', 'tasks.*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[13px] font-bold uppercase tracking-wide text-blue-300 transition hover:bg-white/5">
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

                        @if(auth()->user()->hasPermission('requests.view') && !auth()->user()->hasSelectedRole('System Administrator'))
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
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-2.5 text-[13px] font-bold uppercase tracking-wide text-blue-300 transition hover:bg-white/5">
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

                        <!-- @if(auth()->user()->hasPermission('system-messages.view'))
                        <a href="{{ route('system-messages.index') }}"
                           class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ request()->routeIs('system-messages.*') ? 'bg-white/10 text-white font-semibold' : 'text-blue-100/90 hover:bg-white/5 hover:text-white' }}">
                            System Messages
                        </a>
                        @endif -->
                    </div>
                </details>

            </nav>

        </aside>

        {{-- Main Area --}}
        <div class="flex min-w-0 flex-1 flex-col">

            {{-- Top Header --}}
            <header class="sticky top-0 z-20 flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3 shadow-sm sm:px-5">

                <div class="min-w-0">
                    <h2 class="truncate text-base font-bold text-[#142D4E]">
                        @yield('page-heading', 'Dashboard')
                    </h2>

                    <p class="description-clamp mt-0.5 hidden text-[11px] text-slate-500 sm:block">
                        @yield('page-description', 'Enterprise Business Process Automation and Workflow Orchestration System')
                    </p>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <details class="group relative">
                        <summary aria-label="Open {{ auth()->user()->selectedRoleName() ?? 'account' }} menu"
                            class="flex cursor-pointer list-none items-center gap-2 rounded-full p-1 transition hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#285CA3]">
                            <span class="hidden max-w-48 text-right sm:block">
                                <span class="block truncate text-xs font-semibold text-slate-700">
                                    {{ auth()->user()->selectedRoleName() ?? auth()->user()->name }}
                                </span>
                                <span class="block truncate text-[11px] text-slate-500">
                                    {{ auth()->user()->company_email }}
                                </span>
                            </span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-[#E8EFF8] text-sm font-bold text-[#142D4E]">
                                {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                            </span>
                            <svg class="h-4 w-4 text-slate-500 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                            </svg>
                        </summary>

                        <div class="absolute right-0 top-full z-50 mt-2 w-64 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-xl">
                            <div class="border-b border-slate-100 px-4 py-3">
                                <p class="truncate text-sm font-semibold text-slate-800">{{ auth()->user()->name }}</p>
                                <p class="truncate text-xs text-slate-500">{{ auth()->user()->selectedRoleName() ?? auth()->user()->company_email }}</p>
                                @if(auth()->user()->selectedRoleName())
                                <p class="mt-1 truncate text-[11px] text-slate-400">{{ auth()->user()->company_email }}</p>
                                @endif
                            </div>

                            <a href="{{ route('profile.show') }}"
                                class="flex items-center gap-3 px-4 py-2.5 text-sm text-slate-700 transition hover:bg-slate-50 {{ request()->routeIs('profile.*') ? 'font-semibold text-[#285CA3]' : '' }}">
                                <svg class="h-4 w-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m8-8a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" />
                                </svg>
                                My Profile
                            </a>

                            @if(auth()->user()->roles()->where('roles.is_active', true)->count() > 1)
                            <a href="{{ route('role-context.show') }}"
                                class="flex items-center gap-3 px-4 py-2.5 text-sm text-slate-700 transition hover:bg-slate-50">
                                <svg class="h-4 w-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 3l4 4-4 4M20 7H4m4 14-4-4 4-4m-4 4h16" />
                                </svg>
                                Switch role
                            </a>
                            @endif

                            <form method="POST" action="{{ route('logout') }}" class="border-t border-slate-100">
                                @csrf
                                <button type="submit" class="flex w-full items-center gap-3 px-4 py-2.5 text-left text-sm text-red-600 transition hover:bg-red-50">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17l5-5-5-5m5 5H9m4 5v1a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v1" />
                                    </svg>
                                    Logout
                                </button>
                            </form>
                        </div>
                    </details>
                </div>

            </header>

            {{-- Page Content --}}
            <main class="flex-1 p-4 sm:p-5 lg:p-6">

                <x-system-messages.flash />

                @yield('content')

            </main>

        </div>

    </div>
    @endauth

    <dialog id="app-confirmation-dialog"
        aria-labelledby="app-confirmation-title"
        aria-describedby="app-confirmation-message"
        class="w-[calc(100%-2rem)] max-w-lg rounded-xl border-0 bg-transparent p-0 shadow-2xl backdrop:bg-slate-950/50">
        <div class="rounded-xl bg-white p-6 shadow-xl">
            <h2 id="app-confirmation-title" class="text-lg font-bold text-[#142D4E]">Confirm action</h2>
            <p id="app-confirmation-message" class="mt-2 text-sm leading-6 text-slate-600"></p>
            <div class="mt-6 flex justify-end gap-3">
                <button id="app-confirmation-cancel" type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                    Cancel
                </button>
                <button id="app-confirmation-continue" type="button"
                    class="rounded-lg bg-[#142D4E] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                    Continue
                </button>
            </div>
        </div>
    </dialog>

    @stack('scripts')

</body>

</html>

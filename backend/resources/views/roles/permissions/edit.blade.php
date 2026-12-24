@extends('layouts.app')

@section('title', 'Access Control Details | EBPAWOS')
@section('page-heading', 'Role Access Details')
@section('page-description', 'View the permissions currently assigned to this role.')

@section('content')

@php
    $assignedPermissionIds = is_array($assignedPermissionIds)
        ? array_map('intval', $assignedPermissionIds)
        : [];

    $assignedPermissions = $permissions->whereIn('id', $assignedPermissionIds);
    $permissionGroups = $assignedPermissions->groupBy(
        fn ($permission) => explode('.', $permission->permission_name, 2)[0]
    );
@endphp

<div class="space-y-6">

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <p class="text-sm font-medium text-slate-500">Selected Role</p>
                <h2 class="mt-1 text-xl font-semibold text-[#142D4E]">
                    {{ $role->role_name }}
                </h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $role->description ?: 'Permissions currently assigned to this role.' }}
                </p>
                <p class="mt-2 text-sm font-medium text-slate-600">
                    {{ $assignedPermissions->count() }} granted {{ \Illuminate\Support\Str::plural('permission', $assignedPermissions->count()) }}
                </p>
            </div>

            <a
                href="{{ route('access-control.index') }}"
                class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
            >
                Back
            </a>
        </div>
    </section>

    @if ($permissionGroups->isEmpty())
        <section class="rounded-xl border border-slate-200 bg-white px-5 py-10 text-center shadow-sm">
            <p class="text-sm text-slate-500">
                No permissions are assigned to this role.
            </p>
        </section>
    @else
        @foreach ($permissionGroups as $groupName => $groupPermissions)
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">

                <div class="border-b border-slate-200 bg-slate-50 px-5 py-4">
                    <h3 class="text-base font-semibold capitalize text-[#142D4E]">
                        {{ str_replace('-', ' ', $groupName) }}
                    </h3>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $groupPermissions->count() }} granted {{ \Illuminate\Support\Str::plural('permission', $groupPermissions->count()) }}
                    </p>
                </div>

                <div class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($groupPermissions as $permission)
                        <div class="flex items-start gap-3 rounded-lg border border-slate-200 p-3">
                            <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-green-100 text-green-700">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.704 5.29a1 1 0 0 1 .006 1.414l-7.2 7.25a1 1 0 0 1-1.42.002l-3.8-3.8a1 1 0 1 1 1.414-1.414l3.09 3.09 6.493-6.536a1 1 0 0 1 1.417-.006Z" clip-rule="evenodd" />
                                </svg>
                                <span class="sr-only">Granted</span>
                            </span>

                            <span class="min-w-0 flex-1">
                                <span class="block break-words text-sm font-medium text-slate-800">
                                    {{ $permission->permission_name }}
                                </span>

                                @if ($permission->description)
                                    <span class="mt-1 block text-xs text-slate-500">
                                        {{ $permission->description }}
                                    </span>
                                @endif
                            </span>
                        </div>
                    @endforeach
                </div>

            </section>
        @endforeach
    @endif
</div>

@endsection
@extends('layouts.app')

@section('title', 'Manage Role Permissions | EBPAWOS')
@section('page-heading', 'Manage Role Permissions')
@section('page-description', 'Assign and manage permissions for organizational roles.')

@section('content')

@php
    $selectedPermissions = old('permissions', $assignedPermissionIds);

    $selectedPermissions = is_array($selectedPermissions)
        ? array_map('intval', $selectedPermissions)
        : [];

    $permissionGroups = $permissions->groupBy(
        fn ($permission) => explode('.', $permission->permission_name, 2)[0]
    );

    $protectedAdminPermissions = [
        'dashboard.view',
        'roles.view',
        'roles.update',
        'permissions.view',
        'audit-logs.view',
    ];
@endphp

<div class="space-y-6">

    @if (session('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <p class="font-semibold">Please correct the following errors:</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <p class="text-sm font-medium text-slate-500">Selected Role</p>
                <h2 class="mt-1 text-xl font-semibold text-[#142D4E]">
                    {{ $role->role_name }}
                </h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $role->description ?: 'Manage the permissions assigned to this role.' }}
                </p>
            </div>

            <a
                href="{{ url()->previous() }}"
                class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
            >
                Back
            </a>
        </div>
    </section>

    <form
        method="POST"
        action="{{ route('roles.permissions.update', $role) }}"
        class="space-y-6"
    >
        @csrf
        @method('PUT')

        @foreach ($permissionGroups as $groupName => $groupPermissions)
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">

                <div class="border-b border-slate-200 bg-slate-50 px-5 py-4">
                    <h3 class="text-base font-semibold capitalize text-[#142D4E]">
                        {{ str_replace('-', ' ', $groupName) }}
                    </h3>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $groupPermissions->count() }} available permissions
                    </p>
                </div>

                <div class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($groupPermissions as $permission)
                        @php
                            $isProtected = $role->role_name === 'System Administrator'
                                && in_array(
                                    $permission->permission_name,
                                    $protectedAdminPermissions,
                                    true
                                );
                        @endphp

                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 p-3 transition hover:border-blue-300 hover:bg-slate-50">

                            <input
                                type="checkbox"
                                name="permissions[]"
                                value="{{ $permission->id }}"
                                @checked(in_array((int) $permission->id, $selectedPermissions, true))
                                @disabled($isProtected)
                                class="mt-1 h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 disabled:cursor-not-allowed"
                            >

                            <span class="min-w-0 flex-1">
                                <span class="block break-words text-sm font-medium text-slate-800">
                                    {{ $permission->permission_name }}
                                </span>

                                @if ($permission->description)
                                    <span class="mt-1 block text-xs text-slate-500">
                                        {{ $permission->description }}
                                    </span>
                                @endif

                                @if ($isProtected)
                                    <span class="mt-1 inline-block text-xs font-medium text-amber-700">
                                        Protected permission
                                    </span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>

            </section>
        @endforeach

        <div class="flex flex-col-reverse justify-end gap-3 sm:flex-row">
            <a
                href="{{ url()->previous() }}"
                class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
            >
                Cancel
            </a>

            <button
                type="submit"
                class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#1e416b] focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
            >
                Save Permissions
            </button>
        </div>

    </form>
</div>

@endsection
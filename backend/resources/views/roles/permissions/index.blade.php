@extends('layouts.app')

@section('title', 'Access Control | EBPAWOS')
@section('page-heading', 'Access Control')
@section('page-description', 'Manage roles and control which permissions each role can use.')

@section('content')

<div class="space-y-5">

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
            <div>
                <h2 class="text-lg font-semibold text-[#142D4E]">
                    Roles &amp; Permissions
                </h2>
                <p class="mt-1 text-sm text-slate-500">
                    Select a role to manage its access permissions.
                </p>
            </div>

            <div class="rounded-lg bg-slate-100 px-4 py-2">
                <span class="text-sm text-slate-500">Total Roles</span>
                <span class="ml-2 text-lg font-semibold text-[#142D4E]">
                    {{ $roles->count() }}
                </span>
            </div>
        </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Role
                        </th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Description
                        </th>
                        <th class="px-5 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Permissions
                        </th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Role Access Details
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100">
                    @forelse ($roles as $role)
                        <tr class="transition hover:bg-slate-50">
                            <td class="whitespace-nowrap px-5 py-4">
                                <span class="font-medium text-slate-800">
                                    {{ $role->role_name }}
                                </span>
                            </td>

                            <td class="max-w-sm px-5 py-4 text-sm text-slate-600">
                                <div class="description-clamp"
                                    title="{{ $role->description ?: 'No description available.' }}">
                                {{ $role->description ?: 'No description available.' }}
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-center">
                                <span class="inline-flex rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">
                                    {{ $role->permissions_count }}
                                </span>
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right">
                                <a
                                    href="{{ route('access-control.roles.edit', $role) }}"
                                    class="inline-flex items-center rounded-lg bg-[#142D4E] px-3 py-2 text-xs font-semibold text-white transition hover:bg-[#1e416b]"
                                >
                                    Role Access Details
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-5 py-10 text-center text-sm text-slate-500">
                                No organizational roles found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

</div>

@endsection
@extends('layouts.app')

@section('title', 'Select Role | EBPAWOS')
@section('page-heading', 'Select Your Role')
@section('page-description', 'Choose the active role to use for this session.')

@section('content')
<div class="mx-auto max-w-2xl space-y-5">
    @if(session('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
        {{ session('success') }}
    </div>
    @endif

    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-inside list-disc">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h1 class="text-xl font-bold text-[#142D4E]">Choose an active role</h1>
        <p class="mt-1 text-sm text-slate-600">
            Permissions are limited to the role selected for this session.
        </p>

        <form method="POST" action="{{ route('role-context.store') }}" class="mt-5 space-y-4">
            @csrf
            <label for="role_id" class="block text-sm font-semibold text-slate-700">
                Role
            </label>
            <select id="role_id" name="role_id" required
                class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-800 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                <option value="">Choose a role</option>
                @foreach($roles as $role)
                <option value="{{ $role->id }}"
                    @selected((int) old('role_id', $selectedRole?->id) === (int) $role->id)>
                    {{ $role->role_name }}
                </option>
                @endforeach
            </select>

            <button type="submit"
                class="inline-flex min-h-11 items-center justify-center rounded-lg bg-[#142D4E] px-5 text-sm font-semibold text-white hover:bg-[#285CA3]">
                Use this role
            </button>
        </form>
    </section>
</div>
@endsection

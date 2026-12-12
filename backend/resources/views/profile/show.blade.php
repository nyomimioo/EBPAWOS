@extends('layouts.app')

@section('title', 'My Profile')
@section('page-heading', 'My Profile')
@section('page-description', 'View your personal information and account details.')

@section('content')

@php
$address = $user->address;
$building = $address?->buildingNumber;
$street = $building?->street;
$ward = $street?->ward;
$township = $ward?->township;
$city = $township?->city;
$region = $city?->region;
$country = $region?->country;

$photoUrl = $user->profile_image_path
? asset('storage/' . $user->profile_image_path)
: null;

$fullAddress = collect([
$building?->building_number,
$street?->street_name,
$ward?->ward_name,
$township?->township_name,
$city?->city_name,
$region?->region_name,
$country?->country_name,
])->filter()->implode(', ');

$roles = $user->roles
->pluck('role_name')
->filter()
->join(', ');
@endphp

<div class="mx-auto max-w-6xl space-y-5">

    {{-- Profile Overview --}}
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center">

            {{-- Profile Photo --}}
            <div class="h-24 w-24 shrink-0">
                @if($photoUrl)
                <img
                    src="{{ $photoUrl }}"
                    alt="Profile Photo"
                    class="h-24 w-24 rounded-full border-2 border-slate-200 object-cover">
                @else
                <div class="flex h-24 w-24 items-center justify-center rounded-full bg-[#E8EFF8] text-3xl font-bold text-[#142D4E]">
                    {{ strtoupper(substr($user->name, 0, 1)) }}
                </div>
                @endif
            </div>

            {{-- Basic Information --}}
            <div class="min-w-0 flex-1">
                <h3 class="text-xl font-bold text-[#142D4E]">
                    {{ $user->name }}
                </h3>

                <p class="mt-1 text-sm text-slate-500">
                    {{ $user->employee_number ?? 'Employee number not assigned' }}
                </p>

                <p class="mt-1 text-sm text-slate-500">
                    {{ $user->department?->department_name ?? 'No department assigned' }}
                </p>

                <div class="mt-3">
                    <span class="inline-flex rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#285CA3]">
                        {{ $user->accountStatus?->label ?? 'Account' }}
                    </span>
                </div>
            </div>

            {{-- Edit Profile --}}
            <div>
                <a
                    href="{{ route('profile.edit') }}"
                    class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
                    Edit Profile
                </a>
            </div>

        </div>
    </section>

    {{-- Personal Information --}}
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">

        <div class="mb-5">
            <h3 class="text-base font-bold text-[#142D4E]">
                Personal Information
            </h3>

            <p class="mt-1 text-xs text-slate-500">
                Your personal and contact details.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">

            <div>
                <p class="text-xs font-medium text-slate-500">Full Name</p>
                <p class="mt-1 text-sm font-semibold text-slate-800">
                    {{ $user->name }}
                </p>
            </div>

            <div>
                <p class="text-xs font-medium text-slate-500">Personal Email</p>
                <p class="mt-1 break-all text-sm font-semibold text-slate-800">
                    {{ $user->personal_email ?: 'Not provided' }}
                </p>
            </div>

            <div>
                <p class="text-xs font-medium text-slate-500">Phone Number</p>
                <p class="mt-1 text-sm font-semibold text-slate-800">
                    {{ $user->phone_number ?: 'Not provided' }}
                </p>
            </div>

            <div>
                <p class="text-xs font-medium text-slate-500">Date of Birth</p>
                <p class="mt-1 text-sm font-semibold text-slate-800">
                    {{ $user->date_of_birth?->format('d M Y') ?? 'Not provided' }}
                </p>
            </div>

            <div>
                <p class="text-xs font-medium text-slate-500">Gender</p>
                <p class="mt-1 text-sm font-semibold text-slate-800">
                    {{ $user->gender?->label ?? 'Not provided' }}
                </p>
            </div>

        </div>
    </section>

    {{-- Residential Address --}}
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">

        <h3 class="text-base font-bold text-[#142D4E]">
            Residential Address
        </h3>

        <p class="mt-1 text-xs text-slate-500">
            Your current residential address.
        </p>

        <div class="mt-5">
            <p class="text-xs font-medium text-slate-500">
                Full Address
            </p>

            <p class="mt-1 text-sm font-semibold leading-6 text-slate-800">
                {{ $fullAddress ?: 'Address not provided' }}
            </p>
        </div>

    </section>

    {{-- Employment and Account Information --}}
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">

        {{-- Employment Information --}}
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">

            <h3 class="mb-5 text-base font-bold text-[#142D4E]">
                Employment Information
            </h3>

            <dl class="space-y-4 text-sm">

                <div>
                    <dt class="text-xs text-slate-500">Employee Number</dt>
                    <dd class="mt-1 font-semibold text-slate-800">
                        {{ $user->employee_number ?? 'Not assigned' }}
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">Department</dt>
                    <dd class="mt-1 font-semibold text-slate-800">
                        {{ $user->department?->department_name ?? 'Not assigned' }}
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">Company Email</dt>
                    <dd class="mt-1 break-all font-semibold text-slate-800">
                        {{ $user->company_email ?? 'Not recorded' }}
                    </dd>
                </div>

            </dl>
        </section>

        {{-- Account Information --}}
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">

            <h3 class="mb-5 text-base font-bold text-[#142D4E]">
                Account Information
            </h3>

            <dl class="space-y-4 text-sm">

                <div>
                    <dt class="text-xs text-slate-500">Account Status</dt>
                    <dd class="mt-1 font-semibold text-slate-800">
                        {{ $user->accountStatus?->label ?? 'Not available' }}
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">Assigned Roles</dt>
                    <dd class="mt-1 font-semibold text-slate-800">
                        {{ $roles ?: 'No roles assigned' }}
                    </dd>
                </div>

            </dl>
        </section>

    </div>

</div>

@endsection
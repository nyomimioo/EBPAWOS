@extends('layouts.app')

@section('title', 'Employee Details | EBPAWOS')
@section('page-heading', 'Employee Details')
@section('page-description', 'View complete employee information and organizational details.')

@section('content')
<div class="space-y-5">

    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">Employee Profile</h1>
            <p class="mt-1 text-sm text-slate-500">Complete employee information and account details.</p>
        </div>

        <a href="{{ route('users.index') }}"
            class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
            Back to Employee Directory
        </a>
    </div>

    {{-- Employee Overview --}}
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-blue-50 text-xl font-bold text-[#285CA3]">
                {{ strtoupper(substr($employee->name ?? 'U', 0, 1)) }}
            </div>

            <div class="min-w-0 flex-1">
                <h2 class="text-xl font-bold text-[#142D4E]">{{ $employee->name }}</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $employee->employee_number ?: 'No employee number' }}
                </p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach($employee->roles as $role)
                    <span class="inline-flex rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#285CA3]">
                        {{ $role->role_name }}
                    </span>
                    @endforeach
                </div>
            </div>

            <div class="sm:text-right">
                @php
                    $statusCode = strtoupper($employee->accountStatus?->value_code ?? '');
                @endphp

                @if($statusCode === 'ACTIVE')
                <span class="inline-flex rounded-full bg-green-50 px-3 py-1 text-xs font-semibold text-green-700">
                    {{ $employee->accountStatus->label }}
                </span>
                @elseif($statusCode === 'DEACTIVATED')
                <span class="inline-flex rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-700">
                    {{ $employee->accountStatus->label }}
                </span>
                @else
                <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                    {{ $employee->accountStatus?->label ?? 'Not set' }}
                </span>
                @endif
            </div>
        </div>
    </div>

    {{-- Personal Information --}}
    <div class="rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">Personal Information</h2>
            <p class="mt-1 text-xs text-slate-500">Employee identity and personal contact information.</p>
        </div>

        <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Full Name</p>
                <p class="mt-1 text-sm font-medium text-slate-800">{{ $employee->name }}</p>
            </div>

            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Employee Number</p>
                <p class="mt-1 text-sm font-medium text-slate-800">{{ $employee->employee_number ?: 'Not available' }}</p>
            </div>

            @if($canViewPersonalInformation)
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Personal Email</p>
                <p class="mt-1 break-all text-sm text-slate-700">{{ $employee->personal_email ?: 'Not available' }}</p>
            </div>
            @endif

            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Phone Number</p>
                <p class="mt-1 text-sm text-slate-700">{{ $employee->phone_number ?: 'Not provided' }}</p>
            </div>

            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Date of Birth</p>
                <p class="mt-1 text-sm text-slate-700">{{ $employee->date_of_birth?->format('d M Y') ?? 'Not provided' }}</p>
            </div>

            @if($canViewPersonalInformation)
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Gender</p>
                <p class="mt-1 text-sm text-slate-700">{{ $employee->gender?->label ?? 'Not provided' }}</p>
            </div>
            @endif
        </div>
    </div>

    {{-- Employment Information --}}
    <div class="rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">Employment Information</h2>
            <p class="mt-1 text-xs text-slate-500">Department, position, and assigned system roles.</p>
        </div>

        <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Department</p>
                <p class="mt-1 text-sm font-medium text-slate-800">{{ $employee->department?->department_name ?? 'Unassigned' }}</p>
            </div>

            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Position</p>
                <p class="mt-1 text-sm font-medium text-slate-800">{{ $employee->position?->position_name ?? 'Unassigned' }}</p>
            </div>

            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Assigned Roles</p>
                <div class="mt-1 flex flex-wrap gap-1.5">
                    @forelse($employee->roles as $role)
                    <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-medium text-[#285CA3]">
                        {{ $role->role_name }}
                    </span>
                    @empty
                    <span class="text-sm text-slate-500">No roles assigned</span>
                    @endforelse
                </div>
            </div>

            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Registered By</p>
                <p class="mt-1 text-sm text-slate-700">{{ $employee->registeredBy?->name ?? 'Not available' }}</p>
            </div>
        </div>
    </div>

    {{-- Company Account Information --}}
    <div class="rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">Company Account Information</h2>
            <p class="mt-1 text-xs text-slate-500">Company email, onboarding, and account activity.</p>
        </div>

        <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Company Email</p>
                <p class="mt-1 break-all text-sm font-medium text-slate-800">{{ $employee->company_email ?: 'Not recorded' }}</p>
            </div>

            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Account Status</p>
                <p class="mt-1 text-sm text-slate-700">{{ $employee->accountStatus?->label ?? 'Not set' }}</p>
            </div>

            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Onboarding Status</p>
                <p class="mt-1 text-sm text-slate-700">{{ $employee->onboardingStatus?->label ?? 'Not set' }}</p>
            </div>

            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Last Login</p>
                <p class="mt-1 text-sm text-slate-700">
                    {{ $employee->last_login_at?->format('d M Y, h:i A') ?? 'Never logged in' }}
                </p>
            </div>

            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Company Email Recorded By</p>
                <p class="mt-1 text-sm text-slate-700">{{ $employee->companyEmailRecordedBy?->name ?? 'Not available' }}</p>
            </div>

            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Company Email Recorded At</p>
                <p class="mt-1 text-sm text-slate-700">
                    {{ $employee->company_email_recorded_at?->format('d M Y, h:i A') ?? 'Not recorded' }}
                </p>
            </div>
        </div>
    </div>

    {{-- Confirmed Address Only --}}
    @if($canViewPersonalInformation)
    <div class="rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">Confirmed Address</h2>
            <p class="mt-1 text-xs text-slate-500">Employee's saved and confirmed residential address.</p>
        </div>

        <div class="p-5">
            @php
                $address = $employee->address;
                $building = $address?->buildingNumber;
                $street = $building?->street;
                $ward = $street?->ward;
                $township = $ward?->township;
                $city = $township?->city;
                $region = $city?->region;
                $country = $region?->country;

                $addressParts = collect([
                    $building?->building_number,
                    $street?->street_name,
                    $ward?->ward_name,
                    $township?->township_name,
                    $city?->city_name,
                    $region?->region_name,
                    $country?->country_name,
                ])->filter(fn ($part) => filled($part));
            @endphp

            @if($address && $addressParts->isNotEmpty())
            <div class="space-y-2">
                <p class="text-sm font-medium leading-6 text-slate-800">
                    {{ $addressParts->implode(', ') }}
                </p>
                <p class="text-xs text-green-700">Saved confirmed address</p>
            </div>
            @else
            <p class="text-sm text-slate-500">No confirmed address available.</p>
            @endif
        </div>
    </div>
    @endif

</div>
@endsection
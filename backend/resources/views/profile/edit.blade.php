@extends('layouts.app')

@section('title', 'My Profile')
@section('page-heading', 'My Profile')
@section('page-description', 'Manage your personal information and account details.')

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
@endphp

<div class="mx-auto max-w-6xl space-y-5">

    {{-- Profile Overview --}}
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">

            <div class="relative h-20 w-20 shrink-0">
                @if($photoUrl)
                <img
                    id="profile-photo-preview"
                    src="{{ $photoUrl }}"
                    alt="Profile Photo"
                    class="h-20 w-20 rounded-full border-2 border-slate-200 object-cover">
                @else
                <div
                    id="profile-photo-placeholder"
                    class="flex h-20 w-20 items-center justify-center rounded-full bg-[#E8EFF8] text-2xl font-bold text-[#142D4E]">
                    {{ strtoupper(substr($user->name, 0, 1)) }}
                </div>

                <img
                    id="profile-photo-preview"
                    src=""
                    alt="Profile Photo Preview"
                    class="hidden h-20 w-20 rounded-full border-2 border-slate-200 object-cover">
                @endif
            </div>

            <div class="min-w-0 flex-1">
                <h3 class="text-lg font-bold text-[#142D4E]">
                    {{ $user->name }}
                </h3>

                <p class="mt-1 text-sm text-slate-500">
                    {{ $user->employee_number ?? 'Employee number not assigned' }}
                </p>

                <p class="mt-1 text-sm text-slate-500">
                    {{ $user->department?->department_name ?? 'No department assigned' }}
                </p>
            </div>

            <div class="sm:text-right">
                <span class="inline-flex rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#285CA3]">
                    {{ $user->accountStatus?->label ?? 'Account' }}
                </span>
            </div>

        </div>
    </section>

    {{-- Profile Form --}}
    <form
        method="POST"
        action="{{ route('profile.update') }}"
        enctype="multipart/form-data"
        class="space-y-5">
        @csrf
        @method('PUT')

        {{-- Personal Information --}}
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-5">
                <h3 class="text-base font-bold text-[#142D4E]">
                    Personal Information
                </h3>
                <p class="mt-1 text-xs text-slate-500">
                    Update your contact details and profile photo.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">

                <div class="md:col-span-2">
                    <label class="mb-1.5 block text-sm font-medium text-slate-700">
                        Profile Photo
                    </label>

                    <input
                        id="profile_photo"
                        name="profile_photo"
                        type="file"
                        accept=".jpg,.jpeg,.png,.webp"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-[#285CA3] hover:file:bg-blue-100">

                    <p class="mt-1 text-xs text-slate-500">
                        JPG, JPEG, PNG or WebP. Maximum file size: 2 MB.
                    </p>

                    @error('profile_photo')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700">
                        Full Name
                    </label>
                    <input
                        type="text"
                        value="{{ $user->name }}"
                        disabled
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-500">
                    <p class="mt-1 text-xs text-slate-400">
                        Contact HR Officer to correct your name.
                    </p>
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700">
                        Personal Email
                    </label>
                    <input
                        type="email"
                        value="{{ $user->personal_email }}"
                        disabled
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-500">
                    <p class="mt-1 text-xs text-slate-400">
                        Contact HR Officer to change your personal email.
                    </p>
                </div>

                <div>
                    <label for="phone_number" class="mb-1.5 block text-sm font-medium text-slate-700">
                        Phone Number <span class="text-red-500">*</span>
                    </label>
                    <input
                        id="phone_number"
                        name="phone_number"
                        type="text"
                        value="{{ old('phone_number', $user->phone_number) }}"
                        maxlength="30"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                    @error('phone_number')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="date_of_birth" class="mb-1.5 block text-sm font-medium text-slate-700">
                        Date of Birth
                    </label>
                    <input
                        id="date_of_birth"
                        name="date_of_birth"
                        type="date"
                        value="{{ old('date_of_birth', $user->date_of_birth?->format('Y-m-d')) }}"
                        max="{{ now()->format('Y-m-d') }}"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                    @error('date_of_birth')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="gender_id" class="mb-1.5 block text-sm font-medium text-slate-700">
                        Gender
                    </label>
                    <select
                        id="gender_id"
                        name="gender_id"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                        <option value="">Select Gender</option>
                        @foreach($genders as $gender)
                        <option
                            value="{{ $gender->id }}"
                            @selected((string) old('gender_id', $user->gender_id) === (string) $gender->id)
                            >
                            {{ $gender->label }}
                        </option>
                        @endforeach
                    </select>
                    @error('gender_id')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

            </div>
        </section>

        {{-- Residential Address --}}
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <details open>
                <summary class="cursor-pointer list-none">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h3 class="text-base font-bold text-[#142D4E]">
                                Residential Address
                            </h3>
                            <p class="mt-1 text-xs text-slate-500">
                                Update your current residential address.
                            </p>
                        </div>
                        <span class="text-xs font-semibold text-[#285CA3]">
                            Expand / Collapse
                        </span>
                    </div>
                </summary>

                <div class="mt-5 grid grid-cols-1 gap-4 md:grid-cols-2">

                    <div>
                        <label for="country_id" class="mb-1.5 block text-sm font-medium text-slate-700">
                            Country <span class="text-red-500">*</span>
                        </label>
                        <select
                            id="country_id"
                            name="country_id"
                            data-selected="{{ old('country_id', $country?->id) }}"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                            <option value="">Select Country</option>
                        </select>
                        @error('country_id')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="region_id" class="mb-1.5 block text-sm font-medium text-slate-700">
                            Region / State <span class="text-red-500">*</span>
                        </label>
                        <select
                            id="region_id"
                            name="region_id"
                            data-selected="{{ old('region_id', $region?->id) }}"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                            <option value="">Select Region / State</option>
                        </select>
                        @error('region_id')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="city_id" class="mb-1.5 block text-sm font-medium text-slate-700">
                            City <span class="text-red-500">*</span>
                        </label>
                        <select
                            id="city_id"
                            name="city_id"
                            data-selected="{{ old('city_id', $city?->id) }}"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                            <option value="">Select City</option>
                        </select>
                        @error('city_id')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="township_id" class="mb-1.5 block text-sm font-medium text-slate-700">
                            Township <span class="text-red-500">*</span>
                        </label>
                        <select
                            id="township_id"
                            name="township_id"
                            data-selected="{{ old('township_id', $township?->id) }}"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                            <option value="">Select Township</option>
                        </select>
                        @error('township_id')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="ward_id" class="mb-1.5 block text-sm font-medium text-slate-700">
                            Ward <span class="text-red-500">*</span>
                        </label>
                        <select
                            id="ward_id"
                            name="ward_id"
                            data-selected="{{ old('ward_id', $ward?->id) }}"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                            <option value="">Select Ward</option>
                        </select>
                        @error('ward_id')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="street_id" class="mb-1.5 block text-sm font-medium text-slate-700">
                            Street <span class="text-red-500">*</span>
                        </label>
                        <select
                            id="street_id"
                            name="street_id"
                            data-selected="{{ old('street_id', $street?->id) }}"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                            <option value="">Select Street</option>
                        </select>
                        @error('street_id')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="building_number" class="mb-1.5 block text-sm font-medium text-slate-700">
                            Building Number <span class="text-red-500">*</span>
                        </label>
                        <input
                            id="building_number"
                            name="building_number"
                            type="text"
                            maxlength="50"
                            value="{{ old('building_number', $building?->building_number) }}"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                        @error('building_number')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                </div>
            </details>
        </section>

        {{-- Employment and Account Information --}}
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="mb-4 text-base font-bold text-[#142D4E]">
                    Employment Information
                </h3>

                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">Employee Number</dt>
                        <dd class="mt-1 font-medium text-slate-800">
                            {{ $user->employee_number ?? 'Not assigned' }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs text-slate-500">Department</dt>
                        <dd class="mt-1 font-medium text-slate-800">
                            {{ $user->department?->department_name ?? 'Not assigned' }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs text-slate-500">Company Email</dt>
                        <dd class="mt-1 break-all font-medium text-slate-800">
                            {{ $user->company_email }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="mb-4 text-base font-bold text-[#142D4E]">
                    Account Information
                </h3>

                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">Account Status</dt>
                        <dd class="mt-1 font-medium text-slate-800">
                            {{ $user->accountStatus?->label ?? 'Not available' }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs text-slate-500">Assigned Roles</dt>
                        <dd class="mt-1 font-medium text-slate-800">
                            {{ $user->roles->pluck('role_name')->join(', ') ?: 'No roles assigned' }}
                        </dd>
                    </div>
                </dl>
            </section>

        </div>

        {{-- Save Profile --}}
        <div class="flex justify-end">
            <button
                type="submit"
                class="rounded-lg bg-[#142D4E] px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-200">
                Save Changes
            </button>
        </div>

    </form>

    {{-- Change Password --}}
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <details>
            <summary class="cursor-pointer list-none">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-base font-bold text-[#142D4E]">
                            Change Password
                        </h3>
                        <p class="mt-1 text-xs text-slate-500">
                            Update your account password.
                        </p>
                    </div>
                    <span class="text-xs font-semibold text-[#285CA3]">
                        Expand / Collapse
                    </span>
                </div>
            </summary>

            <form
                method="POST"
                action="{{ route('profile.password.update') }}"
                class="mt-5 grid grid-cols-1 gap-4 md:grid-cols-2">
                @csrf
                @method('PUT')

                <div class="md:col-span-2">
                    <label for="current_password" class="mb-1.5 block text-sm font-medium text-slate-700">
                        Current Password
                    </label>
                    <input
                        id="current_password"
                        name="current_password"
                        type="password"
                        autocomplete="current-password"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                    @error('current_password')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">
                        New Password
                    </label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        autocomplete="new-password"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                    @error('password')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="mb-1.5 block text-sm font-medium text-slate-700">
                        Confirm New Password
                    </label>
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        autocomplete="new-password"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                </div>

                <div class="md:col-span-2 flex justify-end">
                    <button
                        type="submit"
                        class="rounded-lg border border-[#142D4E] px-5 py-2.5 text-sm font-semibold text-[#142D4E] transition hover:bg-[#142D4E] hover:text-white">
                        Update Password
                    </button>
                </div>
            </form>
        </details>
    </section>

</div>

@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const photoInput = document.getElementById('profile_photo');
        const photoPreview = document.getElementById('profile-photo-preview');
        const photoPlaceholder = document.getElementById('profile-photo-placeholder');

        if (!photoInput || !photoPreview) {
            return;
        }

        photoInput.addEventListener('change', function() {
            const file = this.files && this.files[0];

            if (!file) {
                return;
            }

            const allowedTypes = [
                'image/jpeg',
                'image/png',
                'image/webp'
            ];

            if (!allowedTypes.includes(file.type)) {
                alert('Please select a JPG, PNG or WebP image.');
                this.value = '';
                return;
            }

            if (file.size > 2 * 1024 * 1024) {
                alert('Profile photo must not exceed 2 MB.');
                this.value = '';
                return;
            }

            const reader = new FileReader();

            reader.onload = function(event) {
                photoPreview.src = event.target.result;
                photoPreview.classList.remove('hidden');

                if (photoPlaceholder) {
                    photoPlaceholder.classList.add('hidden');
                }
            };

            reader.readAsDataURL(file);
        });
    });
</script>
@endpush
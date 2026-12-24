@extends('layouts.app')

@section('title', 'Register Employee | EBPAWOS')
@section('page-heading', 'Register Employee')
@section('page-description', 'Submit an employee registration for IT review and account activation.')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <a href="{{ route('employee-registrations.index') }}"
        class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-[#285CA3]">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6" />
        </svg>
        Back to Employee Directory
    </a>

    <div>
        <h1 class="text-xl font-bold text-[#142D4E]">Register Employee</h1>
        <p class="mt-1 text-sm text-slate-500">The employee account stays inactive until IT review and one-time email activation are complete.</p>
    </div>

    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
        <p class="font-semibold">Unable to register the employee.</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        <div class="mb-6 flex items-center gap-3 border-b border-slate-100 pb-5">
            <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-blue-50 text-[#285CA3]">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m6-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm8 0v6m-3-3h6" />
                </svg>
            </div>
            <div>
                <h2 class="font-semibold text-slate-800">Employee Information</h2>
                <p class="mt-0.5 text-xs text-slate-500">Enter the personal email address where the activation invitation can be delivered.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('employee-registrations.store') }}" class="space-y-5">
            @csrf

            <div>
                <label for="name" class="mb-1.5 block text-sm font-medium text-slate-700">Full Name</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" required maxlength="150" autocomplete="name"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                @error('name')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="personal_email" class="mb-1.5 block text-sm font-medium text-slate-700">Personal Email</label>
                <input id="personal_email" name="personal_email" type="email" value="{{ old('personal_email') }}" required maxlength="255" autocomplete="email"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                @error('personal_email')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="department_id" class="mb-1.5 block text-sm font-medium text-slate-700">Department</label>
                <select id="department_id" name="department_id" required
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
                    <option value="">Select a department</option>
                    @foreach($departments as $department)
                    <option value="{{ $department->id }}" @selected((string) old('department_id') === (string) $department->id)>
                        {{ $department->department_name }}
                    </option>
                    @endforeach
                </select>
                @error('department_id')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="position_id" class="mb-1.5 block text-sm font-medium text-slate-700">Position</label>
                <select id="position_id" name="position_id" required disabled
                    data-selected-position="{{ old('position_id') }}"
                    data-url-template="{{ route('positions.by-department', ['department' => 'DEPARTMENT_ID']) }}"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">
                    <option value="">Select a department first</option>
                </select>
                @error('position_id')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
                <p id="position-status" class="mt-1 text-sm text-slate-500" aria-live="polite">
                    Choose a department to load positions and their assigned roles. System Administrator is excluded.
                </p>
                <button id="position-retry" type="button" hidden
                    class="mt-2 text-sm font-semibold text-[#285CA3] underline hover:text-[#142D4E]">
                    Try loading positions again
                </button>
                <noscript>
                    <p class="mt-1 text-sm text-amber-700">JavaScript is required to load positions for the selected department.</p>
                </noscript>
            </div>

            <div>
                <label for="registration_notes" class="mb-1.5 block text-sm font-medium text-slate-700">Notes for IT review <span class="font-normal text-slate-400">(optional)</span></label>
                <textarea id="registration_notes" name="registration_notes" rows="4" maxlength="2000"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">{{ old('registration_notes') }}</textarea>
                @error('registration_notes')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:justify-end">
                <a href="{{ route('employee-registrations.index') }}"
                    class="rounded-lg border border-slate-300 px-5 py-2.5 text-center text-sm font-medium text-slate-600 transition hover:bg-slate-50">
                    Cancel
                </a>
                <button type="submit"
                    class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                    Register Employee
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const departmentSelect = document.getElementById('department_id');
    const positionSelect = document.getElementById('position_id');
    const statusMessage = document.getElementById('position-status');
    const retryButton = document.getElementById('position-retry');

    if (!departmentSelect || !positionSelect || !statusMessage || !retryButton) return;

    const urlTemplate = positionSelect.dataset.urlTemplate;
    const previouslySelectedPosition = positionSelect.dataset.selectedPosition;
    let activeRequest = null;

    async function loadPositions(restoreSelection) {
        const departmentId = departmentSelect.value;

        if (activeRequest) activeRequest.abort();
        activeRequest = null;
        positionSelect.replaceChildren(new Option(
            departmentId ? 'Loading positions...' : 'Select a department first',
            ''
        ));
        positionSelect.disabled = true;
        retryButton.hidden = true;
        statusMessage.textContent = departmentId
            ? 'Loading active positions...'
            : 'Choose a department to load positions and their assigned roles. System Administrator is excluded.';

        if (!departmentId) return;

        const controller = new AbortController();
        activeRequest = controller;

        try {
            const url = urlTemplate.replace(
                'DEPARTMENT_ID',
                encodeURIComponent(departmentId)
            );
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal
            });

            if (!response.ok) throw new Error('Position lookup failed.');

            const positions = await response.json();
            if (!Array.isArray(positions)) throw new Error('Invalid position response.');

            positionSelect.replaceChildren(new Option(
                positions.length ? 'Select a position' : 'No positions with assignable roles available',
                ''
            ));

            positions.forEach(function (position) {
                const roles = Array.isArray(position.roles) ? position.roles.join(', ') : '';
                const label = roles ? `${position.name} - ${roles}` : position.name;
                positionSelect.add(new Option(label, position.id));
            });

            if (positions.length === 0) {
                statusMessage.textContent = 'No active positions with assignable roles are available in this department.';
                return;
            }

            positionSelect.disabled = false;
            statusMessage.textContent = 'The listed active roles will be assigned after IT approval and account activation.';

            if (restoreSelection && previouslySelectedPosition) {
                const hasPreviousSelection = Array.from(positionSelect.options)
                    .some(option => option.value === previouslySelectedPosition);

                if (hasPreviousSelection) positionSelect.value = previouslySelectedPosition;
            }
        } catch (error) {
            if (error.name === 'AbortError') return;

            positionSelect.replaceChildren(new Option('Unable to load positions', ''));
            positionSelect.disabled = true;
            statusMessage.textContent = 'Positions could not be loaded. Please try again.';
            retryButton.hidden = false;
        } finally {
            if (activeRequest === controller) activeRequest = null;
        }
    }

    departmentSelect.addEventListener('change', function () {
        positionSelect.value = '';
        loadPositions(false);
    });

    retryButton.addEventListener('click', function () {
        loadPositions(false);
    });

    if (departmentSelect.value) loadPositions(true);
});
</script>
@endsection

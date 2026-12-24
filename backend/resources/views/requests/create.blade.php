@extends('layouts.app')

@section('title', 'Submit Request | EBPAWOS')
@section('page-heading', 'Submit a Request')
@section('page-description', 'Submit a request for approval.')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <x-system-messages.validation />

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h1 class="text-xl font-bold text-[#142D4E]">Request details</h1>
        <p class="mt-1 text-sm text-slate-500">
            Your request will be routed through the currently Published Workflow. It will be submitted under your account.
        </p>

        <x-filters.form action="{{ route('requests.create') }}" class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-end">
            <x-filters.search
                :value="$filters['search']"
                label="Search available Request Types"
                placeholder="Search name or description..." />
            <div class="flex items-end gap-2">
                <x-filters.apply>Search</x-filters.apply>
                <x-filters.reset
                    href="{{ route('requests.create') }}"
                    :active="$filters['search'] !== '' || $selectedRequestTypeId !== false">Reset</x-filters.reset>
            </div>
        </x-filters.form>

        @if(!$selectedType && !$unavailableSelection && $requestTypes->isNotEmpty())
        <div class="mt-4 grid gap-3 md:grid-cols-2">
            @foreach($requestTypes as $requestType)
            <article class="rounded-lg border border-slate-200 bg-white p-4">
                <h2 class="font-semibold text-[#142D4E]">{{ $requestType->type_name }}</h2>
                @if($requestType->description)
                <p class="mt-1 text-sm text-slate-600">{{ $requestType->description }}</p>
                @endif
                @if($requestType->required_field_labels->isNotEmpty())
                <p class="mt-3 text-xs font-semibold text-slate-600">Required information</p>
                <ul class="mt-1 list-inside list-disc text-xs text-slate-600">
                    @foreach($requestType->required_field_labels as $fieldLabel)
                    <li>{{ $fieldLabel }}</li>
                    @endforeach
                </ul>
                @endif
                <a href="{{ route('requests.create', array_filter([
                    'request_type_id' => $requestType->id,
                    'search' => $filters['search'],
                ])) }}"
                    class="mt-4 inline-flex min-h-10 items-center justify-center rounded-lg bg-[#142D4E] px-4 text-sm font-semibold text-white hover:bg-[#285CA3]">
                    Select Request Type
                </a>
            </article>
            @endforeach
        </div>
        @endif

        @if($requestTypes->isEmpty())
        <p class="mt-4 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
            No available Request Types match your search.
        </p>
        @endif

        @if($unavailableSelection)
        <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
            This Request Type is not available for submission. Choose an available type or contact an administrator.
        </div>
        @endif

        @if($selectedType)
        @if($selectedType->description)
        <p class="mt-4 text-sm text-slate-600">{{ $selectedType->description }}</p>
        @endif
        @if($annualLeaveBalance)
        <div class="mt-4 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-950" role="status">
            <p class="font-semibold">Annual Leave balance: {{ $annualLeaveBalance['remaining_days'] }} of {{ $annualLeaveBalance['entitlement_days'] }} day(s) remaining</p>
            <p class="mt-1 text-blue-900">
                Only your approved Annual Leave reduces this balance. Other Leave types do not use it.
                @if($annualLeaveBalance['eligible_again_at'] && $annualLeaveBalance['remaining_days'] === 0)
                You may request more Annual Leave on {{ $annualLeaveBalance['eligible_again_at']->format('d M Y') }}.
                @endif
            </p>
        </div>
        @endif
        <a href="{{ route('requests.create', array_filter(['search' => $filters['search']])) }}"
            class="mt-3 inline-flex text-sm font-semibold text-[#285CA3] hover:underline">
            Choose a different Request Type
        </a>
        @if($schemaUnavailable)
        <div class="mt-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
            <p class="font-semibold">This Request Type is not available for submission yet.</p>
            <p class="mt-1">An active Published Workflow Version, usable Published request form, and valid active approval route are required. Please contact an administrator.</p>
        </div>
        @else
        <form method="POST" action="{{ route('requests.store') }}" class="mt-6 space-y-5">
            @csrf
            <input type="hidden" name="request_type_id" value="{{ $selectedType->id }}">

            <div>
                <label for="title" class="mb-1.5 block text-sm font-semibold text-slate-700">
                    Title
                </label>
                <input id="title" name="title" type="text" maxlength="255" required
                    value="{{ old('title') }}"
                    class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-800 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                @error('title')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="description" class="mb-1.5 block text-sm font-semibold text-slate-700">
                    Description
                </label>
                <textarea id="description" name="description" rows="4"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">{{ old('description') }}</textarea>
                @error('description')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            @if($fields)
            <div class="space-y-4 rounded-lg border border-slate-200 bg-slate-50 p-4">
                <h2 class="text-sm font-bold text-[#142D4E]">Request information</h2>
                @foreach($fields as $key => $field)
                @php
                    $config = $field->validation_config ?? [];
                    $isDepartmentSource = ($config['data_source'] ?? null) === 'departments';
                    $isDepartmentPositionSource = ($config['data_source'] ?? null) === 'department_positions';
                    $inputType = match ($field->field_type) {
                        'integer', 'decimal' => 'number',
                        'date', 'time' => $field->field_type,
                        'email' => 'email',
                        default => 'text',
                    };
                    $errorKey = 'request_data.'.$key;
                    $inputId = 'request_data_'.$key;
                    $oldValue = old($errorKey);
                    $displayValue = is_scalar($oldValue) ? (string) $oldValue : '';
                @endphp
                <div>
                    <label @if($field->field_type !== 'radio') for="{{ $inputId }}" @endif id="{{ $inputId }}_label" class="mb-1.5 block text-sm font-semibold text-slate-700">
                        {{ $field->label }}@if($field->is_required)<span class="ml-1 text-red-600" aria-hidden="true">*</span>@endif
                    </label>
                    @if($field->field_type === 'textarea')
                    <textarea id="{{ $inputId }}" name="request_data[{{ $key }}]" rows="4"
                        @if($field->is_required) required @endif
                        @if(isset($config['min_length'])) minlength="{{ $config['min_length'] }}" @endif
                        @if(isset($config['max_length'])) maxlength="{{ $config['max_length'] }}" @endif
                        aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">{{ $displayValue }}</textarea>
                    @elseif($field->field_type === 'select')
                    <select id="{{ $inputId }}" name="request_data[{{ $key }}]"
                        @if($field->is_required) required @endif
                        @if($isDepartmentPositionSource)
                        disabled
                        data-dependent-position-select
                        data-parent-id="request_data_{{ $config['parent_field'] }}"
                        data-status-id="{{ $inputId }}_status"
                        data-retry-id="{{ $inputId }}_retry"
                        data-url-template="{{ route('requests.department-positions', ['department' => 'DEPARTMENT_ID']) }}"
                        data-selected-value="{{ $displayValue }}"
                        @endif
                        aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}"
                        class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-800 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                        @if($isDepartmentPositionSource)
                        <option value="">Select a department first</option>
                        @else
                        <option value="">Choose an option</option>
                        @endif
                        @if($isDepartmentSource)
                        @foreach($dynamicDepartments as $department)
                        <option value="{{ $department->id }}" @selected($displayValue === (string) $department->id)>
                            {{ $department->department_name }}
                        </option>
                        @endforeach
                        @elseif(!$isDepartmentPositionSource)
                        @foreach($field->options->where('is_active', true) as $option)
                        <option value="{{ $option->option_value }}" @selected($displayValue === (string) $option->option_value)>
                            {{ $option->label }}
                        </option>
                        @endforeach
                        @endif
                    </select>
                    @if($isDepartmentSource && $dynamicDepartments->isEmpty())
                    <p class="mt-1 text-sm text-slate-500">No other active departments are available.</p>
                    @endif
                    @if($isDepartmentPositionSource)
                    <p id="{{ $inputId }}_status" class="mt-1 text-sm text-slate-500" aria-live="polite">
                        Select a department to load available positions.
                    </p>
                    <button id="{{ $inputId }}_retry" type="button" hidden
                        class="mt-1 text-sm font-semibold text-[#285CA3] underline hover:text-[#142D4E]">
                        Retry loading positions
                    </button>
                    @endif
                    @elseif($field->field_type === 'radio')
                    <div role="group" aria-labelledby="{{ $inputId }}_label" class="space-y-2">
                        @foreach($field->options->where('is_active', true) as $option)
                        <label for="{{ $inputId }}_{{ $loop->index }}" class="flex items-center gap-2 text-sm text-slate-700">
                            <input id="{{ $inputId }}_{{ $loop->index }}" name="request_data[{{ $key }}]" type="radio"
                                value="{{ $option->option_value }}"
                                @if($field->is_required) required @endif
                                @checked($displayValue === (string) $option->option_value)
                                aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}"
                                class="h-4 w-4 border-slate-300 text-[#285CA3] focus:ring-[#285CA3]">
                            {{ $option->label }}
                        </label>
                        @endforeach
                    </div>
                    @elseif($field->field_type === 'checkbox')
                    <input type="hidden" name="request_data[{{ $key }}]" value="0">
                    <input id="{{ $inputId }}" name="request_data[{{ $key }}]" type="checkbox" value="1"
                        @if($field->is_required) required @endif
                        @checked($displayValue === '1')
                        aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}"
                        class="h-4 w-4 rounded border-slate-300 text-[#285CA3] focus:ring-[#285CA3]">
                    @else
                    <input id="{{ $inputId }}" name="request_data[{{ $key }}]" type="{{ $inputType }}"
                        @if($field->field_type === 'decimal') step="any" @endif
                        @if($field->field_type === 'integer') step="1" @endif
                        @if($field->is_required) required @endif
                        @if(isset($config['minimum'])) min="{{ $config['minimum'] }}" @endif
                        @if(isset($config['maximum'])) max="{{ $config['maximum'] }}" @endif
                        @if(isset($config['min_length'])) minlength="{{ $config['min_length'] }}" @endif
                        @if(isset($config['max_length'])) maxlength="{{ $config['max_length'] }}" @endif
                        value="{{ $displayValue }}"
                        aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}"
                        class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-800 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                    @endif
                    @error($errorKey)
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
                @endforeach

            </div>
            @endif

            <div class="flex flex-wrap justify-end gap-3">
                <a href="{{ route('requests.index') }}"
                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    Cancel
                </a>
                <button id="request-submit-button" type="submit"
                    class="inline-flex min-h-11 items-center justify-center rounded-lg bg-[#142D4E] px-5 text-sm font-semibold text-white hover:bg-[#285CA3]">
                    Submit Request
                </button>
            </div>
        </form>
        @endif
        @endif
    </section>
</div>
@include('requests._dependent-position-dropdown-script')
@endsection

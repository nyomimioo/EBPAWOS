@extends('layouts.app')

@section('title', 'Submit Request | EBPAWOS')
@section('page-heading', 'Submit a Request')
@section('page-description', 'Submit a request for approval.')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <p class="font-semibold">Unable to submit your request.</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h1 class="text-xl font-bold text-[#142D4E]">Request details</h1>
        <p class="mt-1 text-sm text-slate-500">
            Your request will be routed through the currently Published Workflow. It will be submitted under your account.
        </p>

        <form method="GET" action="{{ route('requests.create') }}" class="mt-5">
            <label for="request_type_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
                Request Type
            </label>
            <div class="flex flex-col gap-3 sm:flex-row">
                <select id="request_type_id" name="request_type_id" required
                    class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-800 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                    <option value="">Choose a Request Type</option>
                    @foreach($requestTypes as $requestType)
                    <option value="{{ $requestType->id }}"
                        @selected((int) request('request_type_id') === (int) $requestType->id)>
                        {{ $requestType->type_name }}
                    </option>
                    @endforeach
                </select>
                <button type="submit"
                    class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    Select Type
                </button>
            </div>
        </form>

        @if($selectedType)
        @if($schemaUnavailable)
        <div class="mt-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
            <p class="font-semibold">This Request Type is not available for submission yet.</p>
            <p class="mt-1">An active Published Workflow Version linked to a usable Published request form has not been configured. Please contact an administrator.</p>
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
                    $inputType = match ($field->field_type) {
                        'integer', 'decimal' => 'number',
                        'date', 'time' => $field->field_type,
                        default => 'text',
                    };
                    $errorKey = 'request_data.'.$key;
                    $inputId = 'request_data_'.$key;
                    $oldValue = old($errorKey);
                    $displayValue = is_scalar($oldValue) ? (string) $oldValue : '';
                @endphp
                <div>
                    <label for="{{ $inputId }}" class="mb-1.5 block text-sm font-semibold text-slate-700">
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
                        aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}"
                        class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-800 focus:border-[#285CA3] focus:outline-none focus:ring-2 focus:ring-blue-100">
                        <option value="">Choose an option</option>
                        @foreach($field->options->where('is_active', true) as $option)
                        <option value="{{ $option->option_value }}" @selected($displayValue === (string) $option->option_value)>
                            {{ $option->label }}
                        </option>
                        @endforeach
                    </select>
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

                @if($selectedType->type_name === 'Leave Request')
                <div id="leave-duration-summary" class="rounded-lg border border-slate-200 bg-white p-4 text-sm">
                    <p class="font-semibold text-slate-700">Select start and end dates to calculate Leave duration.</p>
                </div>
                @endif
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
        @if($selectedType->type_name === 'Leave Request')
        <script>
            (() => {
                const startInput = document.getElementById('request_data_start_date');
                const endInput = document.getElementById('request_data_end_date');
                const summary = document.getElementById('leave-duration-summary');
                const submitButton = document.getElementById('request-submit-button');
                const maximum = Number(@json($maximumLeaveDurationDays));

                if (!startInput || !endInput || !summary || !submitButton) {
                    return;
                }

                const parseDate = (value) => {
                    if (!value) return null;
                    const date = new Date(`${value}T00:00:00`);
                    return Number.isNaN(date.getTime()) ? null : date;
                };

                const updateDuration = () => {
                    const start = parseDate(startInput.value);
                    const end = parseDate(endInput.value);

                    if (!start || !end) {
                        summary.className = 'rounded-lg border border-slate-200 bg-white p-4 text-sm';
                        summary.innerHTML = '<p class="font-semibold text-slate-700">Select start and end dates to calculate Leave duration.</p>';
                        submitButton.disabled = false;
                        submitButton.classList.remove('opacity-50', 'cursor-not-allowed');
                        return;
                    }

                    if (end < start) {
                        summary.className = 'rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700';
                        summary.innerHTML = '<p class="font-semibold">Leave end date cannot be earlier than start date.</p>';
                        submitButton.disabled = true;
                        submitButton.classList.add('opacity-50', 'cursor-not-allowed');
                        return;
                    }

                    const duration = Math.floor((end - start) / 86400000) + 1;
                    const remaining = maximum - duration;

                    if (duration <= maximum) {
                        summary.className = 'rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-700';
                        summary.innerHTML = `
                            <p class="font-semibold">Requested Leave Duration: ${duration} day(s)</p>
                            <p>Maximum Allowed Duration: ${maximum} day(s)</p>
                            <p>Remaining allowance for this request: ${remaining} day(s)</p>
                        `;
                        submitButton.disabled = false;
                        submitButton.classList.remove('opacity-50', 'cursor-not-allowed');
                        return;
                    }

                    summary.className = 'rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700';
                    summary.innerHTML = `
                        <p class="font-semibold">Requested Leave duration is ${duration} day(s); maximum allowed duration is ${maximum} day(s).</p>
                        <p>This request exceeds the maximum allowed duration.</p>
                    `;
                    submitButton.disabled = true;
                    submitButton.classList.add('opacity-50', 'cursor-not-allowed');
                };

                startInput.addEventListener('change', updateDuration);
                endInput.addEventListener('change', updateDuration);
                updateDuration();
            })();
        </script>
        @endif
        @endif
        @endif
    </section>
</div>
@endsection

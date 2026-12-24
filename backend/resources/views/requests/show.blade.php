@extends('layouts.app')

@section('title', 'Request Details | EBPAWOS')
@section('page-heading', 'Request Details')
@section('page-description', 'Review the status and initial assignment for your request.')

@section('content')
<div class="mx-auto max-w-4xl space-y-5">
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif
    <div class="flex items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">{{ $requestItem->title }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $requestItem->reference_number }}</p>
        </div>
        <a href="{{ route('requests.index') }}"
            class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">
            My Requests
        </a>
    </div>

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        @if($annualLeaveBalance)
        <div class="mb-5 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-950" role="status">
            <p class="font-semibold">Your Annual Leave balance: {{ $annualLeaveBalance['remaining_days'] }} of {{ $annualLeaveBalance['entitlement_days'] }} day(s) remaining</p>
            @if($annualLeaveBalance['eligible_again_at'] && $annualLeaveBalance['remaining_days'] === 0)
            <p class="mt-1 text-blue-900">You may request more Annual Leave on {{ $annualLeaveBalance['eligible_again_at']->format('d M Y') }}.</p>
            @endif
        </div>
        @endif
        <dl class="grid gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Request Type</dt>
                <dd class="mt-1 text-sm font-medium text-slate-800">{{ $requestItem->requestType?->type_name ?? 'Unavailable' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Status</dt>
                <dd class="mt-1 text-sm font-medium text-slate-800">{{ $requestItem->status?->label ?? $requestItem->status?->value_code ?? 'Unknown' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Submitted</dt>
                <dd class="mt-1 text-sm font-medium text-slate-800">{{ $requestItem->submitted_at?->format('d M Y, H:i') ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Pinned Workflow Version</dt>
                <dd class="mt-1 text-sm font-medium text-slate-800">
                    @if($requestItem->workflowInstance?->workflowVersion)
                    {{ $requestItem->workflowInstance->workflowVersion->workflow?->workflow_name }}
                    · V{{ $requestItem->workflowInstance->workflowVersion->version_number }}
                    @else
                    Unavailable
                    @endif
                </dd>
            </div>
        </dl>

        @if($requestItem->description)
        <div class="mt-5 border-t border-slate-100 pt-4">
            <h2 class="text-sm font-semibold text-slate-700">Description</h2>
            <p class="mt-2 whitespace-pre-wrap text-sm text-slate-600">{{ $requestItem->description }}</p>
        </div>
        @endif

        @if($requestItem->request_data)
        <div class="mt-5 border-t border-slate-100 pt-4">
            <h2 class="text-sm font-semibold text-slate-700">Submitted information</h2>
            <dl class="mt-3 grid gap-3 sm:grid-cols-2">
                @foreach($requestItem->request_data as $key => $value)
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ str($key)->replace('_', ' ')->title() }}</dt>
                    <dd class="mt-1 break-words text-sm text-slate-700">{{ is_scalar($value) ? $value : json_encode($value) }}</dd>
                </div>
                @endforeach
            </dl>
        </div>
        @endif
    </section>

    @if(auth()->user()?->hasSelectedRole('System Administrator') && auth()->user()?->can('workflows.update'))
    <section class="rounded-xl border border-amber-300 bg-amber-50 p-5 shadow-sm">
        <h2 class="text-base font-bold text-amber-950">Audited approval recovery</h2>
        <p class="mt-1 text-sm text-amber-900">
            For an eligible submitted Leave Request only. This preserves its pinned workflow and existing Final task.
        </p>
        <form method="POST" action="{{ route('requests.recover-leave-approval-sequence', $requestItem) }}" class="mt-4 space-y-3">
            @csrf
            <div>
                <label for="recovery_reason" class="mb-1 block text-sm font-semibold text-slate-700">Recovery reason</label>
                <textarea id="recovery_reason" name="reason" rows="3" maxlength="2000" required
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('reason') }}</textarea>
                @error('reason')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <button type="submit"
                class="inline-flex min-h-11 items-center rounded-lg border border-amber-700 bg-amber-700 px-5 text-sm font-semibold text-white hover:bg-amber-800">
                Recover approval sequence
            </button>
        </form>
    </section>
    @endif

    @if($requestItem->status?->value_code === 'RETURNED')
    <section class="rounded-xl border border-amber-200 bg-amber-50 p-5 shadow-sm">
        <h2 class="text-base font-bold text-amber-900">Correct and resubmit</h2>
        <p class="mt-1 text-sm text-amber-800">Update the request details and resubmit it to the same workflow step.</p>
        @if($resubmissionForm['mode'] === 'unavailable')
        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
            {{ $resubmissionForm['message'] }}
        </div>
        @else
        <form method="POST" action="{{ route('requests.resubmit', $requestItem) }}" class="mt-4 space-y-4">
            @csrf
            <input type="hidden" name="request_type_id" value="{{ $requestItem->request_type_id }}">
            <div>
                <label for="resubmit_title" class="mb-1 block text-sm font-semibold text-slate-700">Title</label>
                <input id="resubmit_title" name="title" type="text" maxlength="255" required
                    value="{{ old('title', $requestItem->title) }}"
                    class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                @error('title')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="resubmit_description" class="mb-1 block text-sm font-semibold text-slate-700">Description</label>
                <textarea id="resubmit_description" name="description" rows="3"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('description', $requestItem->description) }}</textarea>
                @error('description')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            @if($resubmissionForm['fields'])
            <div class="space-y-3 rounded-lg border border-amber-200 bg-white p-4">
                <h3 class="text-sm font-bold text-[#142D4E]">{{ $requestItem->requestType?->type_name }} information</h3>
                @foreach($resubmissionForm['fields'] as $key => $field)
                @php
                    $config = $field['validation_config'];
                    $isDepartmentSource = ($config['data_source'] ?? null) === 'departments';
                    $isDepartmentPositionSource = ($config['data_source'] ?? null) === 'department_positions';
                    $inputType = match ($field['field_type']) {
                        'date' => 'date',
                        'time' => 'time',
                        'integer', 'decimal' => 'number',
                        'email' => 'email',
                        default => 'text',
                    };
                    $errorKey = 'request_data.'.$key;
                    $inputId = 'resubmit_request_data_'.$key;
                    $oldValue = old($errorKey, $requestItem->request_data[$key] ?? '');
                    $displayValue = is_scalar($oldValue) ? (string) $oldValue : '';
                @endphp
                <div>
                    <label @if($field['field_type'] !== 'radio') for="{{ $inputId }}" @endif id="{{ $inputId }}_label" class="mb-1 block text-sm font-semibold text-slate-700">
                        {{ $field['label'] }}@if($field['is_required'])<span class="ml-1 text-red-600" aria-hidden="true">*</span>@endif
                    </label>
                    @if($field['field_type'] === 'textarea')
                    <textarea id="{{ $inputId }}" name="request_data[{{ $key }}]" rows="4"
                        @if($field['is_required']) required @endif
                        @if(isset($config['min_length'])) minlength="{{ $config['min_length'] }}" @endif
                        @if(isset($config['max_length'])) maxlength="{{ $config['max_length'] }}" @endif
                        aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ $displayValue }}</textarea>
                    @elseif($field['field_type'] === 'select')
                    <select id="{{ $inputId }}" name="request_data[{{ $key }}]"
                        @if($field['is_required']) required @endif
                        @if($isDepartmentPositionSource)
                        disabled
                        data-dependent-position-select
                        data-parent-id="resubmit_request_data_{{ $config['parent_field'] }}"
                        data-status-id="{{ $inputId }}_status"
                        data-retry-id="{{ $inputId }}_retry"
                        data-url-template="{{ route('requests.department-positions', ['department' => 'DEPARTMENT_ID']) }}"
                        data-selected-value="{{ $displayValue }}"
                        @endif
                        aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}"
                        class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                        @if($isDepartmentPositionSource)
                        <option value="">Select a department first</option>
                        @else
                        <option value="">Choose an option</option>
                        @endif
                        @if($isDepartmentSource || !$isDepartmentPositionSource)
                        @foreach($field['options'] as $option)
                        <option value="{{ $option['value'] }}" @selected($displayValue === (string) $option['value'])>
                            {{ $option['label'] }}
                        </option>
                        @endforeach
                        @endif
                    </select>
                    @if($isDepartmentPositionSource)
                    <p id="{{ $inputId }}_status" class="mt-1 text-sm text-slate-500" aria-live="polite">
                        Select a department to load available positions.
                    </p>
                    <button id="{{ $inputId }}_retry" type="button" hidden
                        class="mt-1 text-sm font-semibold text-[#285CA3] underline hover:text-[#142D4E]">
                        Retry loading positions
                    </button>
                    @endif
                    @elseif($field['field_type'] === 'radio')
                    <div role="group" aria-labelledby="{{ $inputId }}_label" class="space-y-2">
                        @foreach($field['options'] as $option)
                        <label for="{{ $inputId }}_{{ $loop->index }}" class="flex items-center gap-2 text-sm text-slate-700">
                            <input id="{{ $inputId }}_{{ $loop->index }}" name="request_data[{{ $key }}]" type="radio"
                                value="{{ $option['value'] }}"
                                @if($field['is_required']) required @endif
                                @checked($displayValue === (string) $option['value'])
                                aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}"
                                class="h-4 w-4 border-slate-300 text-[#285CA3] focus:ring-[#285CA3]">
                            {{ $option['label'] }}
                        </label>
                        @endforeach
                    </div>
                    @elseif($field['field_type'] === 'checkbox')
                    <input type="hidden" name="request_data[{{ $key }}]" value="0">
                    <input id="{{ $inputId }}" name="request_data[{{ $key }}]" type="checkbox" value="1"
                        @if($field['is_required']) required @endif
                        @checked($displayValue === '1')
                        aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}"
                        class="h-4 w-4 rounded border-slate-300 text-[#285CA3] focus:ring-[#285CA3]">
                    @else
                    <input id="{{ $inputId }}" name="request_data[{{ $key }}]" type="{{ $inputType }}"
                        @if($field['field_type'] === 'decimal') step="any" @endif
                        @if($field['field_type'] === 'integer') step="1" @endif
                        @if($field['is_required']) required @endif
                        @if(isset($config['minimum'])) min="{{ $config['minimum'] }}" @endif
                        @if(isset($config['maximum'])) max="{{ $config['maximum'] }}" @endif
                        @if(isset($config['min_length'])) minlength="{{ $config['min_length'] }}" @endif
                        @if(isset($config['max_length'])) maxlength="{{ $config['max_length'] }}" @endif
                        value="{{ $displayValue }}"
                        aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}"
                        class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    @endif
                    @error($errorKey)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                @endforeach
            </div>
            @endif
            <button type="submit" class="inline-flex min-h-11 items-center rounded-lg bg-[#142D4E] px-5 text-sm font-semibold text-white hover:bg-[#285CA3]">
                Resubmit Request
            </button>
        </form>
        @endif
    </section>
    @endif

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-base font-bold text-[#142D4E]">Workflow tasks</h2>
        @forelse($requestItem->tasks as $task)
        <div class="mt-3 rounded-lg bg-slate-50 p-4">
            <p class="text-sm font-semibold text-slate-800">{{ $task->task_title }}</p>
            <p class="mt-1 text-sm text-slate-600">
                Step: {{ $task->workflowStep?->step_name ?? 'Unavailable' }}
                · Assigned to {{ $task->assignee?->name ?? 'Unavailable' }}
                · {{ $task->status?->label ?? $task->status?->value_code ?? 'Unknown' }}
            </p>
        </div>
        @empty
        <p class="mt-2 text-sm text-slate-500">No approval task is available.</p>
        @endforelse
    </section>

    @if($requestItem->workflowInstance?->approvalActions?->isNotEmpty())
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-base font-bold text-[#142D4E]">Approval history</h2>
        <div class="mt-3 divide-y divide-slate-100">
            @foreach($requestItem->workflowInstance->approvalActions->sortBy('acted_at') as $action)
            <article class="py-3">
                <p class="text-sm font-semibold text-slate-800">
                    {{ $action->action?->label ?? $action->action?->value_code ?? 'Decision' }}
                    · {{ $action->workflowStep?->step_name ?? 'Workflow step' }}
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $action->actedBy?->name ?? 'Unavailable' }}
                    · {{ $action->selectedRole?->role_name ?? 'Unavailable role' }}
                    · {{ $action->acted_at?->format('d M Y, H:i') ?? 'Timestamp unavailable' }}
                </p>
                @if($action->comments)
                <p class="mt-2 whitespace-pre-wrap text-sm text-slate-600">{{ $action->comments }}</p>
                @endif
            </article>
            @endforeach
        </div>
    </section>
    @endif
</div>
@include('requests._dependent-position-dropdown-script')
@endsection

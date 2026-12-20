@extends('layouts.app')

@section('title', 'Request Form Schema Version')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <a href="{{ route('request-types.form-schemas.index', $requestType) }}" class="text-sm font-semibold text-[#285CA3] hover:underline">
                &larr; {{ $requestType->type_name }} Schema Versions
            </a>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold text-[#142D4E]">Version {{ $schemaVersion->version_number }}</h1>
                <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $schemaVersion->isDraft() ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700' }}">
                    {{ ucfirst(strtolower($schemaVersion->status)) }}
                </span>
            </div>
            <p class="mt-1 text-sm text-slate-500">{{ $requestType->type_name }} form definition</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('request-types.form-schemas.preview', [$requestType, $schemaVersion]) }}"
                class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                Preview
            </a>
            @if($schemaVersion->isDraft())
            <a href="{{ route('request-types.form-schemas.fields.create', [$requestType, $schemaVersion]) }}"
                class="rounded-lg bg-[#142D4E] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
                Add Field
            </a>
            <form method="POST" action="{{ route('request-types.form-schemas.publish', [$requestType, $schemaVersion]) }}"
                onsubmit="return confirm('Publish this schema version? Published versions cannot be edited.');">
                @csrf
                <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800">
                    Publish
                </button>
            </form>
            @endif
        </div>
    </div>

    @if(session('success'))
    <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        {{ $errors->first() }}
    </div>
    @endif

    @if($schemaVersion->isDraft())
    <form id="field-order-form" method="POST"
        action="{{ route('request-types.form-schemas.fields.reorder', [$requestType, $schemaVersion]) }}"
        class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-5 py-3 shadow-sm">
        @csrf
        <div id="field-order-inputs"></div>
        <p class="text-sm text-slate-500">Use the arrows on each field to change its position.</p>
        <button type="submit" class="rounded-md border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
            Save Order
        </button>
    </form>
    @endif

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">Form Fields</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Order</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Field</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Type / Source</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Settings</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500">Actions</th>
                    </tr>
                </thead>
                <tbody id="sortable-fields" class="divide-y divide-slate-100">
                    @forelse($schemaVersion->fields as $field)
                    <tr data-field-id="{{ $field->id }}">
                        <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">
                            <span class="field-order-number">{{ $field->sort_order }}</span>
                            @if($schemaVersion->isDraft())
                            <div class="mt-2 flex gap-1">
                                <button type="button" data-move="up" aria-label="Move up" class="rounded border border-slate-200 px-2 py-1 text-xs text-slate-600 hover:bg-slate-50">&uarr;</button>
                                <button type="button" data-move="down" aria-label="Move down" class="rounded border border-slate-200 px-2 py-1 text-xs text-slate-600 hover:bg-slate-50">&darr;</button>
                            </div>
                            @endif
                        </td>
                        <td class="px-5 py-4">
                            <div class="text-sm font-semibold text-slate-800">{{ $field->label }}</div>
                            <div class="mt-1 font-mono text-xs text-slate-500">{{ $field->field_key }}</div>
                        </td>
                        <td class="px-5 py-4 text-sm text-slate-600">
                            {{ ucfirst($field->field_type) }} / {{ ucfirst(strtolower($field->source)) }}
                            @if($field->calculator_key)
                            <div class="mt-1 font-mono text-xs text-slate-500">{{ $field->calculator_key }}</div>
                            @endif
                        </td>
                        <td class="px-5 py-4 text-sm text-slate-600">
                            <div>{{ $field->is_required ? 'Required' : 'Optional' }} · {{ $field->is_conditionable ? 'Conditionable' : 'Not conditionable' }}</div>
                            @if($field->options->isNotEmpty())
                            <div class="mt-1 text-xs text-slate-500">
                                Options: {{ $field->options->pluck('label')->join(', ') }}
                            </div>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-5 py-4 text-right">
                            @if($schemaVersion->isDraft())
                            <div class="flex justify-end gap-2">
                                <a href="{{ route('request-types.form-schemas.fields.edit', [$requestType, $schemaVersion, $field]) }}"
                                    class="rounded-md border border-slate-200 px-3 py-1.5 text-xs font-semibold text-[#285CA3] hover:bg-blue-50">
                                    Edit
                                </a>
                                <form method="POST" action="{{ route('request-types.form-schemas.fields.destroy', [$requestType, $schemaVersion, $field]) }}"
                                    onsubmit="return confirm('Remove this field from the Draft schema?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-md border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50">
                                        Remove
                                    </button>
                                </form>
                            </div>
                            @else
                            <span class="text-xs text-slate-400">Immutable</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-5 py-10 text-center text-sm text-slate-500">
                            This version has no fields yet.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($schemaVersion->isDraft())
        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
            Computed field definitions are stored as calculator keys only. Publishing remains blocked until a backend calculator is registered.
        </div>
        @endif
    </div>
</div>

@if($schemaVersion->isDraft() && $schemaVersion->fields->isNotEmpty())
<script>
    (function () {
        const table = document.getElementById('sortable-fields');
        const form = document.getElementById('field-order-form');
        const hiddenInputs = document.getElementById('field-order-inputs');

        table.addEventListener('click', function (event) {
            const button = event.target.closest('[data-move]');
            if (!button) return;

            const row = button.closest('tr');
            const sibling = button.dataset.move === 'up' ? row.previousElementSibling : row.nextElementSibling;
            if (!sibling || !sibling.dataset.fieldId) return;

            if (button.dataset.move === 'up') {
                table.insertBefore(row, sibling);
            } else {
                table.insertBefore(sibling, row);
            }
            Array.from(table.querySelectorAll('tr[data-field-id]')).forEach(function (item, index) {
                item.querySelector('.field-order-number').textContent = String(index + 1);
            });
        });

        form.addEventListener('submit', function () {
            hiddenInputs.replaceChildren();
            Array.from(table.querySelectorAll('tr[data-field-id]')).forEach(function (row) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'field_ids[]';
                input.value = row.dataset.fieldId;
                hiddenInputs.appendChild(input);
            });
        });
    }());
</script>
@endif
@endsection

@extends('layouts.app')

@section('title', 'Create Acting Department Manager | EBPAWOS')
@section('page-heading', 'Create Acting Department Manager Assignment')
@section('page-description', 'Formally delegate Department Manager authority for a defined period.')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <a href="{{ route('department-manager-assignments.index') }}"
        class="text-sm font-semibold text-[#285CA3] hover:underline">
        ← Back to Assignments
    </a>

    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc pl-5">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <form method="GET" action="{{ route('department-manager-assignments.create') }}" class="space-y-4">
            <div>
                <label for="department_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
                    Department
                </label>
                <select id="department_id" name="department_id" required
                    class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="">Select Department</option>
                    @foreach($departments as $item)
                    <option value="{{ $item->id }}" @selected((int) optional($department)->id === (int) $item->id)>
                        {{ $item->department_name }}
                    </option>
                    @endforeach
                </select>
            </div>
            <button type="submit"
                class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">
                Load Eligible Managers
            </button>
        </form>

        @if($department)
        <div class="mt-6 border-t border-slate-100 pt-6">
            <div class="mb-5 rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800">
                <p class="font-semibold">Current Primary Manager</p>
                <p class="mt-1">{{ $primaryManager?->user?->name ?? 'Unavailable' }}</p>
                <p class="mt-2 text-xs">
                    BACKUP designation alone does not grant authority. The formal ACTING assignment below controls authority.
                </p>
            </div>

            <form method="POST" action="{{ route('department-manager-assignments.store') }}" class="space-y-5">
                @csrf
                <input type="hidden" name="department_id" value="{{ $department->id }}">

                <div>
                    <label for="acting_user_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
                        Acting Manager
                    </label>
                    <select id="acting_user_id" name="acting_user_id" required
                        class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                        <option value="">Select eligible Department Manager</option>
                        @foreach($eligibleCandidates as $candidate)
                        <option value="{{ $candidate->id }}"
                            @selected((string) old('acting_user_id') === (string) $candidate->id)>
                            {{ $candidate->name }}{{ $candidate->company_email ? ' — '.$candidate->company_email : '' }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="effective_start_at" class="mb-1.5 block text-sm font-semibold text-slate-700">
                            Effective Start
                        </label>
                        <input id="effective_start_at" name="effective_start_at" type="datetime-local" required
                            value="{{ old('effective_start_at') }}"
                            class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    </div>
                    <div>
                        <label for="effective_end_at" class="mb-1.5 block text-sm font-semibold text-slate-700">
                            Effective End
                        </label>
                        <input id="effective_end_at" name="effective_end_at" type="datetime-local" required
                            value="{{ old('effective_end_at') }}"
                            class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    </div>
                </div>

                <div>
                    <label for="reason" class="mb-1.5 block text-sm font-semibold text-slate-700">
                        Reason
                    </label>
                    <textarea id="reason" name="reason" rows="3" required maxlength="1000"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('reason') }}</textarea>
                </div>

                <div class="flex justify-end border-t border-slate-100 pt-5">
                    <button type="submit"
                        class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white">
                        Create Acting Assignment
                    </button>
                </div>
            </form>
        </div>
        @else
        <p class="mt-6 border-t border-slate-100 pt-6 text-sm text-slate-500">
            Select a Department to load its Primary Manager and eligible Acting Managers.
        </p>
        @endif
    </div>
</div>
@endsection

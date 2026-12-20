@extends('layouts.app')

@section('title', 'Create Officer Acting Assignment | EBPAWOS')
@section('page-heading', 'Create Officer Acting Assignment')
@section('page-description', 'Delegate HR, Finance, or IT Officer approval authority for a defined period.')

@section('content')
<div class="mx-auto max-w-3xl rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    @if($errors->any())
    <div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="GET" action="{{ route('officer-acting-assignments.create') }}" class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm font-semibold text-slate-700" for="department_id">Department</label>
            <select id="department_id" name="department_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">Select Department</option>
                @foreach($departments as $item)<option value="{{ $item->id }}" @selected(optional($department)->id === $item->id)>{{ $item->department_name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-sm font-semibold text-slate-700" for="officer_role_id">Officer Responsibility</label>
            <select id="officer_role_id" name="officer_role_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">Select Officer</option>
                @foreach($officerRoles as $role)<option value="{{ $role->id }}" @selected((int) $officerRoleId === (int) $role->id)>{{ $role->role_name }}</option>@endforeach
            </select>
        </div>
        <button class="sm:col-span-2 w-fit rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Load Eligible Officers</button>
    </form>

    @if($department && $officerRoleId && !$responsibility)
    <div class="mt-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
        A Primary Officer responsibility must be configured before this Acting assignment can be created.
        <a href="{{ route('officer-acting-assignments.responsibilities', ['department_id' => $department->id]) }}" class="ml-1 font-semibold underline">Manage Officer responsibilities</a>
    </div>
    @elseif($department && $officerRoleId)
    <form method="POST" action="{{ route('officer-acting-assignments.store') }}" class="mt-6 space-y-5 border-t border-slate-100 pt-6">
        @csrf
        <input type="hidden" name="department_id" value="{{ $department->id }}">
        <input type="hidden" name="officer_role_id" value="{{ $officerRoleId }}">
        <div>
            <label class="mb-1 block text-sm font-semibold text-slate-700" for="acting_officer_id">Acting Officer</label>
            <select id="acting_officer_id" name="acting_officer_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                <option value="">Select eligible Officer</option>
                @foreach($eligibleCandidates as $candidate)<option value="{{ $candidate->id }}" @selected((string) old('acting_officer_id') === (string) $candidate->id)>{{ $candidate->name }}</option>@endforeach
            </select>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="effective_start_at">Effective Start</label><input id="effective_start_at" name="effective_start_at" type="datetime-local" required value="{{ old('effective_start_at') }}" class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="effective_end_at">Effective End</label><input id="effective_end_at" name="effective_end_at" type="datetime-local" required value="{{ old('effective_end_at') }}" class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm"></div>
        </div>
        <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="reason">Reason</label><textarea id="reason" name="reason" rows="3" required maxlength="1000" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('reason') }}</textarea></div>
        <div class="flex justify-end"><button class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white">Create Acting Assignment</button></div>
    </form>
    @endif
</div>
@endsection

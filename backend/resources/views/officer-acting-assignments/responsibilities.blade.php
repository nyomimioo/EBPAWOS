@extends('layouts.app')

@section('title', 'Officer Responsibilities | EBPAWOS')
@section('page-heading', 'Officer Responsibilities')
@section('page-description', 'Explicitly designate the Primary and Backup Officer for each responsibility.')

@section('content')
<div class="mx-auto max-w-4xl space-y-5">
    @if(session('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    @if(!$department)
    <form method="GET" action="{{ route('officer-acting-assignments.responsibilities') }}" class="rounded-xl border border-slate-200 bg-white p-5">
        <label for="department_id" class="mb-1 block text-sm font-semibold text-slate-700">Authorized Department</label>
        <select id="department_id" name="department_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
            <option value="">Select Department</option>
            @foreach($departments as $item)<option value="{{ $item->id }}">{{ $item->department_name }}</option>@endforeach
        </select>
        <button class="mt-4 rounded-lg bg-[#142D4E] px-4 py-2 text-sm font-semibold text-white">Load Responsibilities</button>
    </form>
    @else
    <a href="{{ route('officer-acting-assignments.index', ['department_id' => $department->id]) }}" class="text-sm font-semibold text-[#285CA3]">← Back to Acting Assignments</a>
    <form method="POST" action="{{ route('officer-acting-assignments.responsibilities.save') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="department_id" value="{{ $department->id }}">
        @foreach($roles as $role)
        @php
            $responsibility = $responsibilities->get($role->id);
            $users = $candidates->get($role->id, collect());
        @endphp
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-base font-semibold text-[#142D4E]">{{ $role->role_name }} — {{ $department->department_name }}</h2>
            <input type="hidden" name="responsibilities[{{ $loop->index }}][officer_role_id]" value="{{ $role->id }}">
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-semibold text-slate-700">Primary Officer</label>
                    <select name="responsibilities[{{ $loop->index }}][primary_officer_id]" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                        <option value="">Select Primary Officer</option>
                        @foreach($users as $candidate)
                        <option value="{{ $candidate->id }}" @selected((int) $responsibility?->primary_officer_id === (int) $candidate->id)>{{ $candidate->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-semibold text-slate-700">Backup Officers</label>
                    <select name="responsibilities[{{ $loop->index }}][backup_officer_ids][]" multiple size="4" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        @foreach($users as $candidate)
                        @if((int) $responsibility?->primary_officer_id !== (int) $candidate->id)
                        <option value="{{ $candidate->id }}" @selected($responsibility?->backups?->contains(fn ($backup) => (int) $backup->user_id === (int) $candidate->id))>{{ $candidate->name }}</option>
                        @endif
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">Backup designation alone never grants approval authority.</p>
                </div>
            </div>
        </section>
        @endforeach
        <div class="flex justify-end"><button class="rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white">Save Responsibilities</button></div>
    </form>
    @endif
</div>
@endsection

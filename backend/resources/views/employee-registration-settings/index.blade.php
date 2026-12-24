@extends('layouts.app')

@section('title', 'Employee Registration Settings | EBPAWOS')
@section('page-heading', 'Employee Registration Settings')
@section('page-description', 'Designate and audit the single HR Officer authorized to submit Employee Registrations.')

@section('content')
<div class="mx-auto max-w-6xl space-y-5">
    @if($errors->any())
    <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc space-y-1 pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    @unless($schemaInstalled)
    <div role="status" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Employee Registration Settings are unavailable until the pending Employee Registration migration is applied.
    </div>
    @else
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="font-semibold text-[#142D4E]">Current Registration HR Officer</h2>
                @if($currentAssignment)
                @php
                    $currentOfficerIsEligible = $eligibleOfficers->contains(
                        fn ($officer) => (int) $officer->id === (int) $currentAssignment->hr_officer_user_id
                    );
                @endphp
                <p class="mt-2 text-sm text-slate-800">
                    <span class="font-semibold">{{ $currentAssignment->hrOfficer?->name ?? 'Unknown user' }}</span>
                    <span class="text-slate-500">({{ $currentAssignment->hrOfficer?->employee_number ?? 'No employee number' }})</span>
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    Assigned by {{ $currentAssignment->assignedBy?->name ?? 'Unknown' }}
                    on {{ $currentAssignment->assigned_at?->format('M j, Y H:i') }}.
                </p>
                <p class="mt-2 inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $currentOfficerIsEligible ? 'bg-green-50 text-green-700' : 'bg-amber-50 text-amber-800' }}">
                    {{ $currentOfficerIsEligible ? 'Active and eligible' : 'Assigned, but no longer eligible' }}
                </p>
                @else
                <p class="mt-2 text-sm text-amber-800">No Registration HR Officer is currently designated.</p>
                @endif
                <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-600">
                    This assignment is independent of department request allocations. Only this active HR Officer can submit new employee registrations. The System Administrator cannot submit or review registrations.
                </p>
            </div>
            @if($currentAssignment)
            <form method="POST" action="{{ route('employee-registration-settings.revoke') }}" class="w-full max-w-md space-y-2">
                @csrf
                <label for="reason" class="block text-sm font-semibold text-slate-700">Revocation reason</label>
                <input id="reason" name="reason" required maxlength="2000" value="{{ old('reason') }}"
                    class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm">
                <button type="submit" class="rounded-lg border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">
                    Revoke Registration HR Officer
                </button>
            </form>
            @endif
        </div>
    </section>

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="font-semibold text-[#142D4E]">{{ $currentAssignment ? 'Replace Registration HR Officer' : 'Assign Registration HR Officer' }}</h2>
        <form method="POST" action="{{ route('employee-registration-settings.assign') }}" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
            @csrf
            <div class="w-full max-w-xl">
                <label for="hr_officer_user_id" class="mb-1 block text-sm font-semibold text-slate-700">Active HR Officer</label>
                <select id="hr_officer_user_id" name="hr_officer_user_id" required class="min-h-11 w-full rounded-lg border border-slate-300 px-3 text-sm">
                    <option value="">Select an eligible HR Officer</option>
                    @foreach($eligibleOfficers as $officer)
                    <option value="{{ $officer->id }}" @selected((string) old('hr_officer_user_id') === (string) $officer->id)>
                        {{ $officer->name }}{{ $officer->employee_number ? ' ('.$officer->employee_number.')' : '' }}
                    </option>
                    @endforeach
                </select>
                @error('hr_officer_user_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                @if($eligibleOfficers->isEmpty())
                <p class="mt-1 text-sm text-amber-800">No active user with the active HR Officer role is currently eligible.</p>
                @endif
            </div>
            <button type="submit" @disabled($eligibleOfficers->isEmpty())
                class="min-h-11 rounded-lg bg-[#142D4E] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#285CA3] disabled:cursor-not-allowed disabled:opacity-50">
                {{ $currentAssignment ? 'Replace Assignment' : 'Assign Officer' }}
            </button>
        </form>
    </section>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold text-[#142D4E]">Registration HR Assignment History</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-[900px] w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">HR Officer</th>
                        <th class="px-4 py-3">Assigned By</th>
                        <th class="px-4 py-3">Assigned At</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Ended By / At</th>
                        <th class="px-4 py-3">Reason / Replacement</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($history as $assignment)
                    <tr>
                        <td class="px-4 py-3 font-medium">{{ $assignment->hrOfficer?->name ?? 'Unknown user' }}</td>
                        <td class="px-4 py-3">{{ $assignment->assignedBy?->name ?? 'Unknown' }}</td>
                        <td class="px-4 py-3">{{ $assignment->assigned_at?->format('M j, Y H:i') }}</td>
                        <td class="px-4 py-3">{{ str($assignment->status)->headline() }}</td>
                        <td class="px-4 py-3">
                            {{ $assignment->endedBy?->name ?? '—' }}
                            @if($assignment->ended_at)<br>{{ $assignment->ended_at->format('M j, Y H:i') }}@endif
                        </td>
                        <td class="px-4 py-3">
                            {{ $assignment->end_reason ?? '—' }}
                            @if($assignment->replacement)<br>Replaced by {{ $assignment->replacement->hrOfficer?->name ?? 'another officer' }}@endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">No assignment history is available.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-4">{{ $history->links() }}</div>
    </section>
    @endunless
</div>
@endsection

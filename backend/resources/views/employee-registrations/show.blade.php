@extends('layouts.app')

@section('title', 'Registration Details | EBPAWOS')
@section('page-heading', 'Employee Registration Details')
@section('page-description', 'Review the submitted employee registration and its IT decision.')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <a href="{{ route('employee-registrations.index') }}"
        class="text-sm font-semibold text-[#285CA3] hover:underline">Back to registration history</a>

    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-5">
            <div>
                <h1 class="text-xl font-bold text-[#142D4E]">{{ $registration->employee?->name }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $registration->employee?->employee_number }}</p>
            </div>
            <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-800">
                {{ str_replace('_', ' ', $registration->status) }}
            </span>
        </div>

        @if($canResendInvitation)
        <form method="POST" action="{{ route('employee-registrations.resend-invitation', $registration) }}"
            class="mt-5">
            @csrf
            <button type="submit"
                class="rounded-lg border border-[#285CA3] px-4 py-2 text-sm font-semibold text-[#285CA3] hover:bg-blue-50">
                Send activation invitation again
            </button>
        </form>
        @endif

        <dl class="mt-5 grid gap-5 sm:grid-cols-2">
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Personal email</dt><dd class="mt-1 text-sm text-slate-800">{{ $registration->employee?->personal_email }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Company email</dt><dd class="mt-1 text-sm text-slate-800">{{ $registration->employee?->company_email ?? 'Pending IT approval' }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Department</dt><dd class="mt-1 text-sm text-slate-800">{{ $registration->department?->department_name }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Position</dt><dd class="mt-1 text-sm text-slate-800">{{ $registration->position?->position_name }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Submitted by</dt><dd class="mt-1 text-sm text-slate-800">{{ $registration->registeredBy?->name }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Submitted</dt><dd class="mt-1 text-sm text-slate-800">{{ $registration->submitted_at?->format('M j, Y H:i') }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Reviewed by</dt><dd class="mt-1 text-sm text-slate-800">{{ $registration->reviewedBy?->name ?? 'Not reviewed' }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Reviewed</dt><dd class="mt-1 text-sm text-slate-800">{{ $registration->reviewed_at?->format('M j, Y H:i') ?? '—' }}</dd></div>
        </dl>

        @if($registration->registration_notes)
        <div class="mt-6 border-t border-slate-100 pt-5">
            <h2 class="text-sm font-semibold text-slate-700">Registration notes</h2>
            <p class="mt-2 whitespace-pre-line text-sm text-slate-600">{{ $registration->registration_notes }}</p>
        </div>
        @endif

        @if($registration->review_comments)
        <div class="mt-6 border-t border-slate-100 pt-5">
            <h2 class="text-sm font-semibold text-slate-700">IT review comments</h2>
            <p class="mt-2 whitespace-pre-line text-sm text-slate-600">{{ $registration->review_comments }}</p>
        </div>
        @endif
    </section>
</div>
@endsection

@extends('layouts.app')

@section('title', 'Review Employee Registration | EBPAWOS')
@section('page-heading', 'Review Employee Registration')
@section('page-description', 'Approve or reject this submission independently of standard workflow approvals.')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <a href="{{ route('employee-registrations.review') }}" class="text-sm font-semibold text-[#285CA3] hover:underline">
        Back to pending reviews
    </a>
    @if($errors->any())
    <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-disc space-y-1 pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-5">
            <div>
                <h1 class="text-xl font-bold text-[#142D4E]">{{ $registration->employee?->name }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $registration->employee?->employee_number }}</p>
            </div>
            <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">Pending IT review</span>
        </div>
        <dl class="mt-5 grid gap-5 sm:grid-cols-2">
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Personal email</dt><dd class="mt-1 text-sm">{{ $registration->employee?->personal_email }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Department</dt><dd class="mt-1 text-sm">{{ $registration->department?->department_name }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Position</dt><dd class="mt-1 text-sm">{{ $registration->position?->position_name }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Submitted by</dt><dd class="mt-1 text-sm">{{ $registration->registeredBy?->name }}</dd></div>
            <div><dt class="text-xs font-semibold uppercase text-slate-500">Submitted</dt><dd class="mt-1 text-sm">{{ $registration->submitted_at?->format('M j, Y H:i') }}</dd></div>
        </dl>
        <p class="mt-5 rounded-lg border border-blue-100 bg-blue-50 px-4 py-3 text-sm text-blue-900">
            The company email is generated after approval. The employee will receive an account activation link at their personal email address.
        </p>
        @if($registration->registration_notes)
        <div class="mt-6 border-t border-slate-100 pt-5">
            <h2 class="text-sm font-semibold text-slate-700">Registration notes</h2>
            <p class="mt-2 whitespace-pre-line text-sm text-slate-600">{{ $registration->registration_notes }}</p>
        </div>
        @endif
        <div class="mt-6 grid gap-4 border-t border-slate-100 pt-5 md:grid-cols-2">
            <form method="POST" action="{{ route('employee-registrations.review.approve', $registration) }}" class="space-y-2">
                @csrf
                <label for="approval-comments" class="block text-sm font-semibold text-slate-700">Approval comments (optional)</label>
                <textarea id="approval-comments" name="comments" maxlength="2000" rows="3" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('comments') }}</textarea>
                <button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Approve and send invitation</button>
            </form>
            <form method="POST" action="{{ route('employee-registrations.review.reject', $registration) }}" class="space-y-2">
                @csrf
                <label for="rejection-reason" class="block text-sm font-semibold text-slate-700">Rejection reason (required)</label>
                <textarea id="rejection-reason" name="reason" required maxlength="2000" rows="3" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('reason') }}</textarea>
                <button class="rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800">Reject registration</button>
            </form>
        </div>
    </section>
</div>
@endsection

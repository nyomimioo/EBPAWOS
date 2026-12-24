@extends('layouts.app')

@section('title', 'Employee Registration Review | EBPAWOS')
@section('page-heading', 'Employee Registration Review')
@section('page-description', 'Review pending employee registrations using dedicated IT review authority.')

@section('content')
<div class="space-y-5">
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Employee</th>
                        <th class="px-5 py-3">Department / Position</th>
                        <th class="px-5 py-3">Submitted By</th>
                        <th class="px-5 py-3">Submitted</th>
                        <th class="px-5 py-3"><span class="sr-only">Review</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($registrations as $registration)
                    <tr>
                        <td class="px-5 py-4">
                            <p class="font-semibold">{{ $registration->employee?->name }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">{{ $registration->employee?->employee_number }}</p>
                        </td>
                        <td class="px-5 py-4">
                            {{ $registration->department?->department_name }}<br>
                            <span class="text-xs text-slate-500">{{ $registration->position?->position_name }}</span>
                        </td>
                        <td class="px-5 py-4">{{ $registration->registeredBy?->name }}</td>
                        <td class="px-5 py-4">{{ $registration->submitted_at?->format('M j, Y H:i') }}</td>
                        <td class="px-5 py-4 text-right">
                            <a class="font-semibold text-[#285CA3] hover:underline"
                                href="{{ route('employee-registrations.review.show', $registration) }}">Review</a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-5 py-12 text-center text-slate-500">No Employee Registrations are pending review.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-4">{{ $registrations->links() }}</div>
    </section>
</div>
@endsection

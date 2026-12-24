@extends('layouts.app')

@section('title', 'Employee Registrations | EBPAWOS')
@section('page-heading', 'Employee Registrations')
@section('page-description', 'Track registrations submitted by your authorized departments.')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">Employee Registration History</h1>
            <p class="mt-1 text-sm text-slate-500">IT approval is required before company-email activation.</p>
        </div>
        <a href="{{ route('employee-registrations.create') }}"
            class="inline-flex items-center justify-center rounded-lg bg-[#142D4E] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#285CA3]">
            Register Employee
        </a>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Employee</th>
                        <th class="px-5 py-3">Department / Position</th>
                        <th class="px-5 py-3">Submitted</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3">Reviewed By</th>
                        <th class="px-5 py-3"><span class="sr-only">Details</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($registrations as $registration)
                    <tr class="hover:bg-slate-50">
                        <td class="px-5 py-4">
                            <p class="font-semibold text-slate-800">{{ $registration->employee?->name }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">{{ $registration->employee?->employee_number }}</p>
                        </td>
                        <td class="px-5 py-4 text-slate-600">
                            {{ $registration->department?->department_name }}<br>
                            <span class="text-xs text-slate-500">{{ $registration->position?->position_name }}</span>
                        </td>
                        <td class="px-5 py-4 text-slate-600">
                            {{ $registration->submitted_at?->format('M j, Y H:i') }}
                        </td>
                        <td class="px-5 py-4">
                            <span class="inline-flex rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-800">
                                {{ str_replace('_', ' ', $registration->status) }}
                            </span>
                        </td>
                        <td class="px-5 py-4 text-slate-600">{{ $registration->reviewedBy?->name ?? '—' }}</td>
                        <td class="px-5 py-4 text-right">
                            <a class="font-semibold text-[#285CA3] hover:underline"
                                href="{{ route('employee-registrations.show', $registration) }}">
                                View details
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-12 text-center text-slate-500">
                            No employee registrations have been submitted for your authorized departments.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-4">{{ $registrations->links() }}</div>
    </div>
</div>
@endsection

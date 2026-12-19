@extends('layouts.app')

@section('title', 'My Requests | EBPAWOS')
@section('page-heading', 'My Requests')
@section('page-description', 'Track the requests you have submitted.')

@section('content')
<div class="space-y-5">
    @if(session('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
        {{ session('success') }}
    </div>
    @endif

    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-xl font-bold text-[#142D4E]">My Requests</h1>
            <p class="mt-1 text-sm text-slate-500">Only requests submitted by your account are shown.</p>
        </div>
        @can('requests.submit')
        <a href="{{ route('requests.create') }}"
            class="inline-flex min-h-11 items-center justify-center rounded-lg bg-[#142D4E] px-4 text-sm font-semibold text-white hover:bg-[#285CA3]">
            Submit Request
        </a>
        @endcan
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full divide-y divide-slate-100">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Reference</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Request Type</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Title</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Status</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Submitted</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($requests as $requestItem)
                    <tr class="hover:bg-slate-50">
                        <td class="whitespace-nowrap px-5 py-4 text-sm font-semibold text-[#285CA3]">
                            <a href="{{ route('requests.show', $requestItem) }}">{{ $requestItem->reference_number }}</a>
                        </td>
                        <td class="px-5 py-4 text-sm text-slate-700">{{ $requestItem->requestType?->type_name ?? 'Unavailable' }}</td>
                        <td class="px-5 py-4 text-sm text-slate-700">{{ $requestItem->title }}</td>
                        <td class="px-5 py-4 text-sm text-slate-700">{{ $requestItem->status?->label ?? $requestItem->status?->value_code ?? 'Unknown' }}</td>
                        <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">{{ $requestItem->submitted_at?->format('d M Y, H:i') ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-5 py-10 text-center text-sm text-slate-500">
                            You have not submitted any requests yet.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-3">{{ $requests->links() }}</div>
    </div>
</div>
@endsection

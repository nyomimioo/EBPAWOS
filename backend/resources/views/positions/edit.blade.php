@extends('layouts.app')

@section('title', 'Edit Position | EBPAWOS')
@section('page-heading', 'Edit Position')
@section('page-description', 'Update position information and role mappings.')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">

    <a href="{{ route('positions.index') }}"
        class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-[#285CA3]">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6" />
        </svg>
        Back to Positions
    </a>

    <div>
        <h1 class="text-xl font-bold text-[#142D4E]">Edit Position</h1>
        <p class="mt-1 text-sm text-slate-500">Update the selected position's information and role mappings.</p>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        <div class="mb-6 flex items-center gap-3 border-b border-slate-100 pb-5">
            <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-blue-50 text-[#285CA3]">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m16 4 4 4M4 20l4-.8L19 8a2.1 2.1 0 0 0-3-3L5 16l-1 4Z" />
                </svg>
            </div>
            <div>
                <h2 class="font-semibold text-slate-800">{{ $position->position_name }}</h2>
                <p class="mt-0.5 text-xs text-slate-500">Position ID: {{ $position->id }}</p>
            </div>
        </div>

        <form method="POST" action="{{ route('positions.update', $position) }}" class="space-y-5">
            @csrf
            @method('PUT')
            @include('positions._form', ['submitLabel' => 'Save Changes'])
        </form>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('title', 'Add Department | EBPAWOS')
@section('page-heading', 'Add Department')
@section('page-description', 'Create a new department in your organization.')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">

    <a href="{{ route('departments.index') }}"
        class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-[#285CA3]">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6" />
        </svg>
        Back to Departments
    </a>

    <div>
        <h1 class="text-xl font-bold text-[#142D4E]">Create Department</h1>
        <p class="mt-1 text-sm text-slate-500">Enter the details of the new department.</p>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        <div class="mb-6 flex items-center gap-3 border-b border-slate-100 pb-5">
            <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-blue-50 text-[#285CA3]">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6" />
                </svg>
            </div>
            <div>
                <h2 class="font-semibold text-slate-800">Department Information</h2>
                <p class="mt-0.5 text-xs text-slate-500">Fields marked with * are required.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('departments.store') }}" class="space-y-5">
            @csrf
            @include('departments._form', ['submitLabel' => 'Create Department'])
        </form>
    </div>
</div>
@endsection
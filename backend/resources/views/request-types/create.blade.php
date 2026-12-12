@extends('layouts.app')

@section('title', 'Create Request Type')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-[#142D4E]">Create Request Type</h1>
        <p class="mt-1 text-sm text-slate-500">
            Add a new request type to the system.
        </p>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <form method="POST" action="{{ route('request-types.store') }}" class="space-y-5">
            @csrf

            @include('request-types._form', [
                'submitLabel' => 'Create Request Type'
            ])
        </form>
    </div>
</div>
@endsection
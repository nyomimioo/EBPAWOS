@extends('layouts.app')

@section('title', 'Edit Request Type')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-[#142D4E]">Edit Request Type</h1>
        <p class="mt-1 text-sm text-slate-500">
            Update the details of this request type.
        </p>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <form method="POST" action="{{ route('request-types.update', $requestType) }}" class="space-y-5">
            @csrf
            @method('PUT')

            @include('request-types._form', [
                'submitLabel' => 'Save Changes'
            ])
        </form>
    </div>
</div>
@endsection
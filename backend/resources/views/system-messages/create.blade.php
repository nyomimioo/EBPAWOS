@extends('layouts.app')

@section('title', 'Create System Message')
@section('page-heading', 'Create System Message')

@section('content')
<div class="mx-auto max-w-4xl rounded-xl border border-slate-200 bg-white p-5 sm:p-7">
    <form method="POST" action="{{ route('system-messages.store') }}" class="space-y-6">
        @csrf
        @include('system-messages._form', ['creating' => true])
        <div class="flex justify-end gap-3 border-t border-slate-100 pt-5">
            <a href="{{ route('system-messages.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Cancel</a>
            <button type="submit" class="rounded-lg bg-[#285CA3] px-4 py-2 text-sm font-semibold text-white">Create message</button>
        </div>
    </form>
</div>
@endsection

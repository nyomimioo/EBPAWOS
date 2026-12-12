<div>
    <label for="type_name" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Request Type Name <span class="text-red-500">*</span>
    </label>
    <input type="text" id="type_name" name="type_name"
        value="{{ old('type_name', $requestType->type_name ?? '') }}"
        maxlength="150" required
        placeholder="e.g. Leave Request"
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
    @error('type_name')
    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="description" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Description <span class="font-normal text-slate-400">(Optional)</span>
    </label>
    <textarea id="description" name="description" rows="4" maxlength="1000"
        placeholder="Enter a brief description of this request type..."
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">{{ old('description', $requestType->description ?? '') }}</textarea>
    @error('description')
    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

@if($errors->has('request_type'))
<div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
    {{ $errors->first('request_type') }}
</div>
@endif

<div class="flex flex-col-reverse justify-end gap-3 border-t border-slate-100 pt-5 sm:flex-row">
    <a href="{{ route('request-types.index') }}"
        class="rounded-lg border border-slate-300 px-5 py-2.5 text-center text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
        Cancel
    </a>
    <button type="submit"
        class="rounded-lg bg-[#142D4E] px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
        {{ $submitLabel }}
    </button>
</div>
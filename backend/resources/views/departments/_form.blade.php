<div>
    <label for="department_name" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Department Name <span class="text-red-500">*</span>
    </label>
    <input type="text" id="department_name" name="department_name"
        value="{{ old('department_name', $department->department_name ?? '') }}"
        maxlength="255" required
        placeholder="e.g. Human Resources"
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
    @error('department_name')
    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="officer_role_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Department Officer Role <span class="font-normal text-slate-400">(Optional)</span>
    </label>
    <select id="officer_role_id" name="officer_role_id"
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
        <option value="">Not configured</option>
        @foreach($officerRoles as $role)
        <option value="{{ $role->id }}" @selected((string) old('officer_role_id', $department->officer_role_id ?? '') === (string) $role->id)>
            {{ $role->role_name }}
        </option>
        @endforeach
    </select>
    <p class="mt-1 text-xs text-slate-500">Department Managers can assign Primary and Backup Officers only for this role.</p>
    @error('officer_role_id')
    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="description" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Description <span class="font-normal text-slate-400">(Optional)</span>
    </label>
    <textarea id="description" name="description" rows="4" maxlength="1000"
        placeholder="Enter a brief description of this department..."
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">{{ old('description', $department->description ?? '') }}</textarea>
    @error('description')
    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

@if($errors->has('department'))
<div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
    {{ $errors->first('department') }}
</div>
@endif

<div class="flex flex-col-reverse justify-end gap-3 border-t border-slate-100 pt-5 sm:flex-row">
    <a href="{{ route('departments.index') }}"
        class="rounded-lg border border-slate-300 px-5 py-2.5 text-center text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
        Cancel
    </a>
    <button type="submit"
        class="rounded-lg bg-[#142D4E] px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
        {{ $submitLabel }}
    </button>
</div>
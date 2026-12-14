<div>
    <label for="department_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Department <span class="text-red-500">*</span>
    </label>
    <select id="department_id" name="department_id" required
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
        <option value="">Select Department</option>
        @foreach($departments as $department)
        <option value="{{ $department->id }}"
            @selected((string) old('department_id', $position->department_id ?? '') === (string) $department->id)>
            {{ $department->department_name }}
        </option>
        @endforeach
    </select>
    @error('department_id')
    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="position_name" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Position Name <span class="text-red-500">*</span>
    </label>
    <input type="text" id="position_name" name="position_name"
        value="{{ old('position_name', $position->position_name ?? '') }}"
        maxlength="150" required
        placeholder="e.g. Senior HR Officer"
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
    @error('position_name')
    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="description" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Description <span class="font-normal text-slate-400">(Optional)</span>
    </label>
    <textarea id="description" name="description" rows="4" maxlength="1000"
        placeholder="Enter a brief description of this position..."
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">{{ old('description', $position->description ?? '') }}</textarea>
    @error('description')
    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

<div>
    <div class="mb-2">
        <label class="block text-sm font-semibold text-slate-700">
            Role Mapping <span class="font-normal text-slate-400">(Optional)</span>
        </label>
        <p class="mt-1 text-xs text-slate-500">
            Select the roles associated with this position. Multiple roles can be selected.
        </p>
    </div>

    @php
        $selectedRoleIds = old(
            'role_ids',
            isset($position) ? $position->roles->pluck('id')->all() : []
        );
    @endphp

    <div class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2">
        @forelse($roles as $role)
        <label for="role_{{ $role->id }}"
            class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 bg-white p-3 transition hover:border-blue-200 hover:bg-blue-50/40">
            <input type="checkbox" id="role_{{ $role->id }}" name="role_ids[]"
                value="{{ $role->id }}"
                @checked(in_array((string) $role->id, array_map('strval', (array) $selectedRoleIds), true))
                class="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#285CA3] focus:ring-blue-200">
            <span class="min-w-0">
                <span class="block text-sm font-medium text-slate-700">{{ $role->role_name }}</span>
                @if($role->description)
                <span class="mt-0.5 block text-xs text-slate-500">{{ $role->description }}</span>
                @endif
            </span>
        </label>
        @empty
        <p class="col-span-full text-sm text-slate-500">No available roles found.</p>
        @endforelse
    </div>

    @error('role_ids')
    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
    @error('role_ids.*')
    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

@if($errors->has('department'))
<div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
    {{ $errors->first('department') }}
</div>
@endif

<div class="flex flex-col-reverse justify-end gap-3 border-t border-slate-100 pt-5 sm:flex-row">
    <a href="{{ route('positions.index') }}"
        class="rounded-lg border border-slate-300 px-5 py-2.5 text-center text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
        Cancel
    </a>
    <button type="submit"
        class="rounded-lg bg-[#142D4E] px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
        {{ $submitLabel }}
    </button>
</div>

@php
    $rule = $rule ?? null;
@endphp

<div>
    <label for="target_approval_route_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Approval Route <span class="text-red-500">*</span>
    </label>
    <select id="target_approval_route_id" name="target_approval_route_id" required
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
        <option value="">Select route</option>
        @foreach($routes as $route)
        <option value="{{ $route->id }}" @selected((string) old('target_approval_route_id', $rule?->target_approval_route_id ?? $routes->firstWhere('is_default', true)?->id) === (string) $route->id)>
            {{ $route->route_name }}{{ $route->is_default ? ' (Default)' : '' }}
        </option>
        @endforeach
    </select>
    @error('target_approval_route_id')
    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="rule_name" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Rule Name <span class="text-red-500">*</span>
    </label>
    <input type="text" id="rule_name" name="rule_name"
        value="{{ old('rule_name', $rule?->rule_name ?? '') }}"
        maxlength="150" required
        placeholder="e.g. Short Leave Approval"
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
    @error('rule_name')
        <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="priority" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Priority <span class="text-red-500">*</span>
    </label>
    <input type="number" id="priority" name="priority"
        value="{{ old('priority', $rule?->priority ?? '') }}"
        min="1" step="1" required
        placeholder="e.g. 1"
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
    @error('priority')
        <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
    <p class="mt-1.5 text-xs text-slate-500">
        Rules are evaluated in ascending priority order. A lower number is evaluated first.
    </p>
</div>

<div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
    <h3 class="text-sm font-semibold text-[#142D4E]">Rule Evaluation</h3>
    <p class="mt-1 text-xs leading-5 text-slate-500">
        Conditions will be configured separately. When multiple active rules exist,
        the system evaluates them by priority and selects the first matching rule.
        If no rule matches, the default Approval Route is used. Rules choose a route only and do not grant approval authority.
    </p>
</div>

<div class="flex flex-col-reverse justify-end gap-3 border-t border-slate-100 pt-5 sm:flex-row">
    <a href="{{ route('workflows.versions.rules.index', [$workflow, $version]) }}"
        class="rounded-lg border border-slate-300 px-5 py-2.5 text-center text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
        Cancel
    </a>
    <button type="submit"
        class="rounded-lg bg-[#142D4E] px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
        {{ $submitLabel }}
    </button>
</div>

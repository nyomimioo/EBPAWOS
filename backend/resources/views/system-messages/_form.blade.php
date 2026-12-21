<x-system-messages.validation />

<div class="grid gap-4 sm:grid-cols-2">
    <label class="text-sm font-medium text-slate-700">
        Message code
        @if($creating)
            <input name="message_code" value="{{ old('message_code') }}" required maxlength="100" pattern="[A-Z][A-Z0-9_]*"
                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono font-normal">
            @error('message_code')<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror
        @else
            <input value="{{ $systemMessage->message_code }}" readonly
                class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 font-mono font-normal">
        @endif
    </label>
    <label class="text-sm font-medium text-slate-700">
        Message type
        <select name="message_type" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
            @foreach(['SUCCESS', 'ERROR', 'WARNING', 'INFO'] as $type)
                <option value="{{ $type }}" @selected(old('message_type', $systemMessage->message_type ?? 'INFO') === $type)>{{ $type }}</option>
            @endforeach
        </select>
        @error('message_type')<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror
    </label>
    <label class="text-sm font-medium text-slate-700 sm:col-span-2">
        Category
        <input name="category" value="{{ old('category', $systemMessage->category ?? '') }}" required maxlength="100"
            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
        @error('category')<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror
    </label>
</div>

<fieldset class="space-y-4">
    <legend class="text-sm font-semibold text-[#142D4E]">Translations</legend>
    @foreach($locales as $locale)
        @php($translation = $systemMessage->translations?->firstWhere('locale', $locale))
        <section class="rounded-lg border border-slate-200 p-4">
            <h3 class="mb-3 text-sm font-semibold">{{ $locale }}</h3>
            <label class="mb-3 block text-sm font-medium text-slate-700">
                Title
                <input name="translations[{{ $locale }}][title]"
                    value="{{ old("translations.{$locale}.title", $translation?->title) }}" maxlength="255"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">
            </label>
            <label class="block text-sm font-medium text-slate-700">
                Message
                <textarea name="translations[{{ $locale }}][message]" rows="3" maxlength="5000"
                        @required($locale === str_replace('_', '-', config('app.fallback_locale')))
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-normal">{{ old("translations.{$locale}.message", $translation?->message ?? ($locale === str_replace('_', '-', config('app.fallback_locale')) ? $systemMessage->message_template : '')) }}</textarea>
            </label>
            @error("translations.{$locale}.message")<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror
        </section>
    @endforeach
</fieldset>

<label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700">
    <input type="hidden" name="is_active" value="0">
    <input type="checkbox" name="is_active" value="1"
        @checked(old('is_active', $systemMessage->is_active ?? true))
        class="rounded border-slate-300 text-[#285CA3] focus:ring-[#285CA3]">
    Active
</label>

<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\SystemMessage;
use App\Services\SystemMessageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SystemMessageController extends Controller
{
    public function __construct(
        private readonly SystemMessageService $systemMessages
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', SystemMessage::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'message_type' => ['nullable', Rule::in(['SUCCESS', 'ERROR', 'WARNING', 'INFO'])],
        ]);

        $messages = SystemMessage::query()
            ->withCount('translations')
            ->when($filters['search'] ?? null, fn ($query, $search) => $query
                ->where('message_code', 'like', '%'.$search.'%'))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query
                ->where('category', $category))
            ->when($filters['message_type'] ?? null, fn ($query, $type) => $query
                ->where('message_type', $type))
            ->orderBy('category')
            ->orderBy('message_code')
            ->paginate(25)
            ->withQueryString();

        return view('system-messages.index', [
            'messages' => $messages,
            'filters' => $filters,
            'categories' => SystemMessage::query()
                ->distinct()
                ->orderBy('category')
                ->pluck('category'),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', SystemMessage::class);

        return view('system-messages.create', [
            'systemMessage' => new SystemMessage(['is_active' => true]),
            'locales' => $this->systemMessages->supportedLocales(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', SystemMessage::class);

        $data = $request->validate($this->rules(true));
        $translations = $data['translations'];
        unset($data['translations']);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        $this->systemMessages->create(
            $data,
            $translations,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('system-messages.index')
            ->with('success', $this->systemMessageText('SYSTEM_MESSAGE_CREATED'));
    }

    public function edit(SystemMessage $systemMessage): View
    {
        $this->authorize('view', $systemMessage);

        return view('system-messages.edit', [
            'systemMessage' => $systemMessage->load('translations'),
            'locales' => $this->systemMessages->supportedLocales(),
        ]);
    }

    public function update(Request $request, SystemMessage $systemMessage): RedirectResponse
    {
        $this->authorize('update', $systemMessage);

        $data = $request->validate($this->rules(false));
        $translations = $data['translations'];
        unset($data['translations']);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        $this->systemMessages->update(
            $systemMessage,
            $data,
            $translations,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('system-messages.index')
            ->with('success', $this->systemMessageText('SYSTEM_MESSAGE_UPDATED'));
    }

    private function rules(bool $creating): array
    {
        $fallbackLocale = str_replace(
            '_',
            '-',
            (string) config('app.fallback_locale', 'en')
        );
        $rules = [
            'message_code' => [
                $creating ? 'required' : 'prohibited',
                'string',
                'max:100',
                'regex:/^[A-Z][A-Z0-9_]*$/',
                Rule::unique('system_messages', 'message_code'),
            ],
            'message_type' => ['required', Rule::in(['SUCCESS', 'ERROR', 'WARNING', 'INFO'])],
            'category' => ['required', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'translations' => [
                'required',
                'array:'.implode(',', $this->systemMessages->supportedLocales()),
            ],
        ];

        foreach ($this->systemMessages->supportedLocales() as $locale) {
            $messageRules = ['nullable', 'string', 'max:5000'];
            if ($locale === $fallbackLocale) {
                $messageRules = ['required', 'string', 'max:5000'];
            }

            $rules["translations.{$locale}.message"] = $messageRules;
            $rules["translations.{$locale}.title"] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }
}

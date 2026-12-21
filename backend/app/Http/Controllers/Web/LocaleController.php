<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\SystemMessageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function update(Request $request, SystemMessageService $systemMessages): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', 'string', Rule::in($systemMessages->supportedLocales())],
        ]);

        $request->session()->put('locale', $data['locale']);
        app()->setLocale($data['locale']);

        return back();
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetSystemMessageLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = str_replace('_', '-', (string) $request->session()->get('locale', ''));
        $supported = app(\App\Services\SystemMessageService::class)->supportedLocales();

        if (in_array($locale, $supported, true)) {
            app()->setLocale($locale);
        } else {
            app()->setLocale((string) config('app.locale', 'en'));
        }

        return $next($request);
    }
}

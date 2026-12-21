<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use App\Services\SystemMessageService;

abstract class Controller
{
    use AuthorizesRequests;
    use ValidatesRequests;

    protected function systemMessageText(string $code, array $parameters = []): string
    {
        $resolved = app(SystemMessageService::class)
            ->getMessageByCode($code, $parameters);

        if (request()->hasSession()) {
            request()->session()->flash('system_message_type', strtolower($resolved->type));
        }

        return $resolved->message;
    }
}
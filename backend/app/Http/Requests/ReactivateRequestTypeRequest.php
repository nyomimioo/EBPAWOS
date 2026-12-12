<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReactivateRequestTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('request-types.reactivate') ?? false;
    }

    public function rules(): array
    {
        return [];
    }
}
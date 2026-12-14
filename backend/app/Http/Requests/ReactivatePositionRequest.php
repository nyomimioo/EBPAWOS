<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReactivatePositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('positions.reactivate') ?? false;
    }

    public function rules(): array
    {
        return [];
    }
}

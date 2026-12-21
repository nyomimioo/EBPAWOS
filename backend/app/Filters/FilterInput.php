<?php

namespace App\Filters;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class FilterInput
{
    public static function validateQuery(
        Request $request,
        BaseFilter $filter,
        array $additionalRules = []
    ): array {
        $rules = array_replace($filter->rules(), $additionalRules);

        if (
            isset($rules['date_to'])
            && $request->query('date_from') !== null
            && $request->query('date_from') !== ''
        ) {
            $rules['date_to'][] = 'after_or_equal:date_from';
        }

        return Validator::make($request->query(), $rules)->validate();
    }
}

<?php

namespace App\Support\RequestForms;

final class RequestFormFieldTypes
{
    public const LABELS = [
        'text' => 'Short text',
        'textarea' => 'Long text',
        'integer' => 'Whole number',
        'decimal' => 'Decimal number',
        'date' => 'Date',
        'time' => 'Time',
        'select' => 'Dropdown',
        'radio' => 'Radio buttons',
        'checkbox' => 'Checkbox',
        'email' => 'Email',
    ];

    public static function values(): array
    {
        return array_keys(self::LABELS);
    }
}

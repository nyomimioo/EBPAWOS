<?php

return [
    'numeric' => [
        // Technical precision defaults, not request-type business limits.
        'max_integer_digits' => (int) env('REQUEST_FORM_SCHEMA_MAX_INTEGER_DIGITS', 15),
        'max_decimal_places' => (int) env('REQUEST_FORM_SCHEMA_MAX_DECIMAL_PLACES', 10),
    ],
];

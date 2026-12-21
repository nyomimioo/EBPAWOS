<?php

return [
    'supported_locales' => array_values(array_unique(array_filter(
        array_map('trim', explode(',', (string) env('SYSTEM_MESSAGE_LOCALES', 'en,my')))
    ))),
    'cache_minutes' => (int) env('SYSTEM_MESSAGE_CACHE_MINUTES', 60),
    'generic_fallback' => 'This message is currently unavailable. Please try again later.',
];

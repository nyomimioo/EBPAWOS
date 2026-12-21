<?php

namespace App\Support;

final class ResolvedSystemMessage
{
    public function __construct(
        public readonly string $code,
        public readonly ?int $id,
        public readonly ?string $title,
        public readonly string $message,
        public readonly string $type,
        public readonly bool $fallback = false
    ) {}
}

<?php

namespace App\Support\Database;

use RuntimeException;

final class IrreversibleMigrationPolicy
{
    public static function refuse(string $migration, string $reason): never
    {
        throw new RuntimeException(
            "{$migration} is intentionally irreversible: {$reason}"
        );
    }
}

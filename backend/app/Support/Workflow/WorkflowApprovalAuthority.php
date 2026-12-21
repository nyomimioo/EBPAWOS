<?php

namespace App\Support\Workflow;

final class WorkflowApprovalAuthority
{
    public const SYSTEM_ADMINISTRATOR_ROLE = 'System Administrator';

    public static function mayActInRole(string $roleName): bool
    {
        return $roleName !== self::SYSTEM_ADMINISTRATOR_ROLE;
    }

    public static function mayReceivePermission(
        string $roleName,
        string $permissionName
    ): bool {
        return self::mayActInRole($roleName)
            || ! str_starts_with($permissionName, 'approvals.');
    }
}

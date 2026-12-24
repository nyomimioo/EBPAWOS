<?php

namespace App\Contracts;

use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Collection;

interface DepartmentServiceInterface
{
    public function getDepartments(string $search = ''): Collection;

    public function createDepartment(array $data): Department;

    public function updateDepartment(Department $department, array $data): Department;

    public function deactivateDepartment(
        Department $department,
        string $reason,
        User $actor,
        string $ipAddress
    ): Department;

    public function mergeDepartments(
        array $data,
        User $actor,
        string $ipAddress
    ): Department;

    public function separateDepartment(
        Department $department,
        string $reason,
        User $actor,
        string $ipAddress
    ): Department;

    public function reactivateDepartment(
        Department $department,
        User $actor,
        string $ipAddress
    ): Department;
}

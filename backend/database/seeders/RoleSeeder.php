<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'role_name' => 'System Administrator',
                'description' => 'Manages system configuration, users, roles, permissions, and master data.',
            ],
            [
                'role_name' => 'Employee/Requester',
                'description' => 'Submits and manages personal employee requests.',
            ],
            [
                'role_name' => 'Department Manager',
                'description' => 'Reviews and approves requests within the assigned department.',
            ],
            [
                'role_name' => 'HR Officer',
                'description' => 'Manages employee information and HR-related requests.',
            ],
            [
                'role_name' => 'Finance Officer',
                'description' => 'Reviews finance-related employee requests.',
            ],
            [
                'role_name' => 'IT Officer',
                'description' => 'Handles IT-related requests and employee system access.',
            ],
            [
                'role_name' => 'Final Approver',
                'description' => 'Provides final approval for requests according to workflow rules.',
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(
                ['role_name' => $role['role_name']],
                ['description' => $role['description']]
            );
        }
    }
}

<?php

namespace App\Services;

use App\Models\User;

final readonly class OfficerAssigneeProvenance
{
    public function __construct(
        public User $user,
        public ?int $allocationId = null,
        public ?int $responsibilityId = null,
        public ?int $actingAllocationId = null,
        public string $basis = 'PRIMARY'
    ) {}
}

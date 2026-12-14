<?php

namespace App\Events;

class EmployeeRegistered
{
    public function __construct(
        public readonly int $employeeId
    ) {}
}

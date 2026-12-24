<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;
use RuntimeException;

class CompanyEmailGeneratorService
{
    public function generate(User $employee): string
    {
        if (! $employee->employee_number) {
            throw new RuntimeException('An employee number is required to generate a company email.');
        }

        $name = Str::ascii(Str::lower(trim($employee->name)));
        $name = trim((string) preg_replace('/[^a-z0-9]+/', '.', $name), '.');
        $number = preg_replace('/\D+/', '', $employee->employee_number);

        if ($name === '' || $number === '') {
            throw new RuntimeException('The employee name or number cannot be normalized into a company email.');
        }

        $base = $name.'.'.$number;
        $suffix = 0;

        do {
            $localPart = $base.($suffix > 0 ? '.'.$suffix : '');
            $email = $localPart.'@ebpawos.com';
            $suffix++;
        } while (User::query()
            ->where('company_email', $email)
            ->whereKeyNot($employee->id)
            ->exists());

        return $email;
    }
}

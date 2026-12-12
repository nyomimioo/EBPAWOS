<?php

namespace App\Contracts;

use App\Models\User;
//use Illuminate\Database\Eloquent\Model;

interface ProfileRepositoryInterface
{
    public function findUserWithAddress(int $userId): User;

    public function updateProfile(User $user, array $data): User;

    public function updatePassword(User $user, string $password): void;
}

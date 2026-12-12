<?php

namespace App\Repositories;

use App\Contracts\ProfileRepositoryInterface;
use App\Models\BuildingNumber;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProfileRepository extends BaseRepository implements ProfileRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(new User());
    }

    public function findUserWithAddress(int $userId): User
    {
        return User::query()
            ->with([
                'department',
                'roles',
                'accountStatus',
                'gender',
                'address.buildingNumber.street.ward.township.city.region.country',
            ])
            ->findOrFail($userId);
    }

    public function updateProfile(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data) {
            $attributes = [
                'phone_number' => $data['phone_number'],
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'gender_id' => $data['gender_id'] ?? null,
            ];

            if (array_key_exists('profile_image_path', $data)) {
                $attributes['profile_image_path'] = $data['profile_image_path'];
            }

            $user->update($attributes);

            $buildingNumber = BuildingNumber::query()->firstOrCreate([
                'street_id' => $data['street_id'],
                'building_number' => trim($data['building_number']),
            ]);

            $user->address()->updateOrCreate(
                ['user_id' => $user->id],
                ['building_number_id' => $buildingNumber->id]
            );

            return $this->findUserWithAddress($user->id);
        });
    }

    public function updatePassword(User $user, string $password): void
    {
        $user->update(['password' => $password]);
    }
}

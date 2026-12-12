<?php

namespace App\Services;

use App\Contracts\ProfileRepositoryInterface;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProfileService
{
    public function __construct(
        private ProfileRepositoryInterface $profileRepository
    ) {}

    public function getProfile(int $userId): User
    {
        return $this->profileRepository->findUserWithAddress($userId);
    }

    public function updateProfile(User $user, array $data): User
    {
        $oldPhotoPath = $user->profile_image_path;
        $newPhotoPath = null;

        if (($data['profile_photo'] ?? null) instanceof UploadedFile) {
            $newPhotoPath = $data['profile_photo']->store(
                'profile-photos',
                'public'
            );

            if ($newPhotoPath === false) {
                throw new RuntimeException('Unable to store the profile photo.');
            }

            $data['profile_image_path'] = $newPhotoPath;
        }

        unset($data['profile_photo']);

        try {
            $updatedUser = $this->profileRepository->updateProfile(
                $user,
                $data
            );
        } catch (Throwable $exception) {
            if ($newPhotoPath !== null) {
                Storage::disk('public')->delete($newPhotoPath);
            }

            throw $exception;
        }

        if (
            $newPhotoPath !== null
            && $oldPhotoPath !== null
            && str_starts_with($oldPhotoPath, 'profile-photos/')
        ) {
            Storage::disk('public')->delete($oldPhotoPath);
        }

        return $updatedUser;
    }

    public function updatePassword(User $user, array $data): void
    {
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Your current password is incorrect.',
            ]);
        }

        $this->profileRepository->updatePassword(
            $user,
            $data['password']
        );
    }
}
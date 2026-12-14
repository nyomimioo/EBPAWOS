<?php

namespace App\Services;

use App\Contracts\NotificationRepositoryInterface;
use App\Contracts\NotificationServiceInterface;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class NotificationService implements NotificationServiceInterface
{
    public function __construct(
        private NotificationRepositoryInterface $notificationRepository
    ) {}

    public function getNotificationsForUser(int $userId, array $filters = []): LengthAwarePaginator
    {
        return $this->notificationRepository->searchForUser($userId, $filters);
    }

    public function getNotificationTypes(): Collection
    {
        return $this->notificationRepository->getNotificationTypes();
    }

    public function getUnreadNotificationCountForUser(int $userId): int
    {
        return $this->notificationRepository->countUnreadForUser($userId);
    }

    public function markAsReadForUser(int $userId, int $notificationId): bool
    {
        return $this->notificationRepository->markAsReadForUser($userId, $notificationId);
    }

    public function markAllAsReadForUser(int $userId): int
    {
        return $this->notificationRepository->markAllAsReadForUser($userId);
    }

    public function createForUser(
        User $recipient,
        string $typeCode,
        string $title,
        string $message,
        ?string $relatedType = null,
        ?int $relatedId = null
    ): Notification {
        return $this->notificationRepository->createForUser(
            $recipient,
            $typeCode,
            $title,
            $message,
            $relatedType,
            $relatedId
        );
    }
}

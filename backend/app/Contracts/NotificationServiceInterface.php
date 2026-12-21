<?php

namespace App\Contracts;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface NotificationServiceInterface
{
    public function getNotificationsForUser(int $userId, array $filters = []): LengthAwarePaginator;

    public function getNotificationTypes(): Collection;

    public function getUnreadNotificationCountForUser(int $userId): int;

    public function markAsReadForUser(int $userId, int $notificationId): bool;

    public function markAllAsReadForUser(int $userId): int;

    public function createForUser(
        User $recipient,
        string $typeCode,
        string $title,
        string $message,
        ?string $relatedType = null,
        ?int $relatedId = null,
        ?int $systemMessageId = null,
        array $messageParameters = []
    ): Notification;

    public function createForUserWithSystemMessage(
        User $recipient,
        string $typeCode,
        string $messageCode,
        array $parameters = [],
        ?string $relatedType = null,
        ?int $relatedId = null
    ): Notification;
}

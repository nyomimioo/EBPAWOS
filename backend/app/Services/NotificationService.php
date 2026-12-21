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
        private NotificationRepositoryInterface $notificationRepository,
        private SystemMessageService $systemMessages
    ) {}

    public function getNotificationsForUser(int $userId, array $filters = []): LengthAwarePaginator
    {
        $notifications = $this->notificationRepository->searchForUser($userId, $filters);
        $notifications->getCollection()->each(function (Notification $notification): void {
            $message = $notification->systemMessage;
            if (! $message) {
                return;
            }

            $resolved = $this->systemMessages->getMessageByCode(
                $message->message_code,
                $notification->message_parameters ?? []
            );
            $notification->setAttribute('title', $resolved->title);
            $notification->setAttribute('message', $resolved->message);
        });

        return $notifications;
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
        ?int $relatedId = null,
        ?int $systemMessageId = null,
        array $messageParameters = []
    ): Notification {
        return $this->notificationRepository->createForUser(
            $recipient,
            $typeCode,
            $title,
            $message,
            $relatedType,
            $relatedId,
            $systemMessageId,
            $messageParameters
        );
    }

    public function createForUserWithSystemMessage(
        User $recipient,
        string $typeCode,
        string $messageCode,
        array $parameters = [],
        ?string $relatedType = null,
        ?int $relatedId = null
    ): Notification {
        $resolved = $this->systemMessages->getMessageByCode($messageCode, $parameters);

        return $this->notificationRepository->createForUser(
            $recipient,
            $typeCode,
            $resolved->title ?? '',
            $resolved->message,
            $relatedType,
            $relatedId,
            $resolved->id,
            $parameters
        );
    }
}

<?php

namespace App\Repositories;

use App\Contracts\NotificationRepositoryInterface;
use App\Models\LookupValue;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class NotificationRepository implements NotificationRepositoryInterface
{
    public function __construct(
        private Notification $model
    ) {}

    public function searchForUser(int $userId, array $filters = []): LengthAwarePaginator
    {
        $search = trim($filters['search'] ?? '');
        $notificationTypeId = $filters['notification_type_id'] ?? null;
        $status = $filters['status'] ?? null;

        return $this->model->newQuery()
            ->where('user_id', $userId)
            ->with('notificationType')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('message', 'like', "%{$search}%");
                });
            })
            ->when(
                $notificationTypeId !== null && $notificationTypeId !== '',
                fn ($query) => $query->where('notification_type_id', $notificationTypeId)
            )
            ->when($status === 'read', fn ($query) => $query->whereNotNull('read_at'))
            ->when($status === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
    }

    public function getNotificationTypes(): Collection
    {
        return LookupValue::query()
            ->where('is_active', true)
            ->whereHas('category', function ($query) {
                $query->where('category_code', 'NOTIFICATION_TYPE')
                    ->where('is_active', true);
            })
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get(['id', 'label', 'value_code']);
    }

    public function countUnreadForUser(int $userId): int
    {
        return $this->model->newQuery()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->count();
    }

    public function markAsReadForUser(int $userId, int $notificationId): bool
    {
        $notification = $this->model->newQuery()
            ->where('user_id', $userId)
            ->whereKey($notificationId)
            ->firstOrFail();

        if ($notification->read_at !== null) {
            return false;
        }

        $updated = $this->model->newQuery()
            ->where('user_id', $userId)
            ->whereKey($notificationId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        if ($updated > 0) {
            return true;
        }

        $this->model->newQuery()
            ->where('user_id', $userId)
            ->whereKey($notificationId)
            ->firstOrFail();

        return false;
    }

    public function markAllAsReadForUser(int $userId): int
    {
        return $this->model->newQuery()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function createForUser(
        User $recipient,
        string $typeCode,
        string $title,
        string $message,
        ?string $relatedType = null,
        ?int $relatedId = null
    ): Notification {
        $notificationType = LookupValue::query()
            ->where('value_code', $typeCode)
            ->where('is_active', true)
            ->whereHas('category', function ($query) {
                $query->where('category_code', 'NOTIFICATION_TYPE')
                    ->where('is_active', true);
            })
            ->firstOrFail();

        return $recipient->notifications()->create([
            'notification_type_id' => $notificationType->id,
            'title' => $title,
            'message' => $message,
            'related_type' => $relatedType,
            'related_id' => $relatedId,
        ]);
    }
}

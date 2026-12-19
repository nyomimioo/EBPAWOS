<?php

namespace App\Http\Controllers\Web;

use App\Contracts\NotificationServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\IndexNotificationsRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        private NotificationServiceInterface $notificationService
    ) {}

    public function index(IndexNotificationsRequest $request): View
    {
        $validated = $request->validated();
        $filters = [
            'search' => $validated['search'] ?? '',
            'notification_type_id' => $validated['notification_type_id'] ?? '',
            'status' => $validated['status'] ?? '',
        ];

        return view('notifications.index', [
            'notifications' => $this->notificationService->getNotificationsForUser(
                (int) $request->user()->getAuthIdentifier(),
                $filters
            ),
            'notificationTypes' => $this->notificationService->getNotificationTypes(),
            'filters' => $filters,
            'unreadNotificationCount' => $this->notificationService
                ->getUnreadNotificationCountForUser(
                    (int) $request->user()->getAuthIdentifier()
                ),
        ]);
    }

    public function markAsRead(Request $request, int $notification): RedirectResponse
    {
        $wasMarkedAsRead = $this->notificationService->markAsReadForUser(
            (int) $request->user()->getAuthIdentifier(),
            $notification
        );

        $filters = array_intersect_key(
            $request->query(),
            array_flip(['search', 'notification_type_id', 'status'])
        );

        return redirect()
            ->route('notifications.index', $filters)
            ->with(
                'success',
                $wasMarkedAsRead
                    ? 'Notification marked as read.'
                    : 'This notification was already read.'
            );
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $updatedCount = $this->notificationService->markAllAsReadForUser(
            (int) $request->user()->getAuthIdentifier()
        );

        $filters = array_intersect_key(
            $request->query(),
            array_flip(['search', 'notification_type_id', 'status'])
        );

        $message = match ($updatedCount) {
            0 => 'There were no unread notifications to mark as read.',
            1 => '1 notification marked as read.',
            default => "{$updatedCount} notifications marked as read.",
        };

        return redirect()
            ->route('notifications.index', $filters)
            ->with('success', $message);
    }
}

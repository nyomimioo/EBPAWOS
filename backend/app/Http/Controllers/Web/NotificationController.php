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
            'date_from' => $validated['date_from'] ?? '',
            'date_to' => $validated['date_to'] ?? '',
            'sort_by' => $validated['sort_by'] ?? 'created_at',
            'sort_direction' => $validated['sort_direction'] ?? 'desc',
            'per_page' => $validated['per_page'] ?? 15,
        ];
        $notificationTypes = $this->notificationService->getNotificationTypes();
        $activeFilterLabels = array_filter([
            $filters['search'] !== '' ? 'Search applied' : null,
            $filters['notification_type_id'] !== ''
                ? 'Type: '.($notificationTypes->firstWhere(
                    'id',
                    (int) $filters['notification_type_id']
                )?->label ?? '')
                : null,
            $filters['status'] !== '' ? 'Status: '.ucfirst($filters['status']) : null,
            $filters['date_from'] !== '' ? 'From: '.$filters['date_from'] : null,
            $filters['date_to'] !== '' ? 'To: '.$filters['date_to'] : null,
            $filters['sort_by'] !== 'created_at'
                ? 'Sort: '.ucwords(str_replace('_', ' ', $filters['sort_by']))
                : null,
            $filters['sort_direction'] !== 'desc'
                ? 'Direction: '.$filters['sort_direction']
                : null,
            (int) $filters['per_page'] !== 15 ? 'Rows: '.$filters['per_page'] : null,
        ]);

        return view('notifications.index', [
            'notifications' => $this->notificationService->getNotificationsForUser(
                (int) $request->user()->getAuthIdentifier(),
                $filters
            ),
            'notificationTypes' => $notificationTypes,
            'filters' => $filters,
            'activeFilterLabels' => $activeFilterLabels,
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
            array_flip([
                'search',
                'notification_type_id',
                'status',
                'date_from',
                'date_to',
                'sort_by',
                'sort_direction',
                'per_page',
            ])
        );

        return redirect()
            ->route('notifications.index', $filters)
            ->with(
                'success',
                $wasMarkedAsRead
                    ? $this->systemMessageText('NOTIFICATION_MARKED_READ')
                    : $this->systemMessageText('NOTIFICATION_ALREADY_READ')
            );
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $updatedCount = $this->notificationService->markAllAsReadForUser(
            (int) $request->user()->getAuthIdentifier()
        );

        $filters = array_intersect_key(
            $request->query(),
            array_flip([
                'search',
                'notification_type_id',
                'status',
                'date_from',
                'date_to',
                'sort_by',
                'sort_direction',
                'per_page',
            ])
        );

        $message = match ($updatedCount) {
            0 => $this->systemMessageText('NO_UNREAD_NOTIFICATIONS'),
            1 => $this->systemMessageText('ONE_NOTIFICATION_MARKED_READ'),
            default => $this->systemMessageText('NOTIFICATIONS_MARKED_READ', [
                'count' => $updatedCount,
            ]),
        };

        return redirect()
            ->route('notifications.index', $filters)
            ->with('success', $message);
    }
}

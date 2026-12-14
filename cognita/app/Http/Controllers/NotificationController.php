<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lists the signed-in user's notifications for the dashboard bell and page.
 *
 * The same route serves both: JSON requests feed the bell panel, while
 * browser and Inertia visits render the full notifications page. Entries are
 * the database copies of the notifications also broadcast over Reverb.
 */
class NotificationController extends Controller
{
    /**
     * Returns the latest notifications for the bell, or renders the full page.
     *
     * @param  Request  $request  Current request.
     * @return JsonResponse|Response JSON responses contain `data` items plus an `unread` count. Page responses render `Notifications/Index` with a paginated `notifications` prop and the `unread` count.
     */
    public function index(Request $request): JsonResponse|Response
    {
        $user = $request->user();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            $items = $user->notifications()
                ->latest()
                ->limit(20)
                ->get()
                ->map(static fn (DatabaseNotification $notification): array => self::describe($notification))
                ->all();

            return response()->json([
                'data' => $items,
                'unread' => $user->unreadNotifications()->count(),
            ]);
        }

        $notifications = $user->notifications()
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(static fn (DatabaseNotification $notification): array => self::describe($notification));

        return Inertia::render('Notifications/Index', [
            'notifications' => $notifications,
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }

    /**
     * Marks one notification as read and returns the new unread count.
     *
     * @param  Request  $request  Current request.
     * @param  string  $id  The notification ID.
     * @return JsonResponse JSON body contains `data.unread`.
     */
    public function read(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->first();

        abort_if($notification === null, 404);

        $notification->markAsRead();

        return response()->json([
            'data' => ['unread' => $request->user()->fresh()->unreadNotifications()->count()],
        ]);
    }

    /**
     * Marks every unread notification as read.
     *
     * @param  Request  $request  Current request.
     * @return JsonResponse JSON body contains `data.unread`, always zero.
     */
    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json([
            'data' => ['unread' => 0],
        ]);
    }

    /**
     * Returns the panel and page representation of one notification.
     *
     * @return array{id: string, title: string, body: string, kind: string, url: string|null, read: bool, created_at: string|null}
     */
    private static function describe(DatabaseNotification $notification): array
    {
        return [
            'id' => $notification->getKey(),
            'title' => $notification->data['title'] ?? 'Class update',
            'body' => $notification->data['body'] ?? '',
            'kind' => $notification->data['kind'] ?? 'notification',
            'url' => $notification->data['url'] ?? null,
            'read' => $notification->read_at !== null,
            'created_at' => $notification->created_at?->diffForHumans(),
        ];
    }
}

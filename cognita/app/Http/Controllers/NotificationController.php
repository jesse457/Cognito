<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Lists the signed-in user's notifications for the dashboard bell panel.
 *
 * The panel reads the database copies of the notifications that are also
 * broadcast over Reverb, so alerts remain available after the toast fades.
 */
class NotificationController extends Controller
{
    /**
     * Returns the latest notifications and the unread count as JSON.
     *
     * @param  Request  $request  Current request.
     * @return JsonResponse JSON body contains `data` items with id, title, body, kind, url, read, and a human created_at, plus an `unread` count.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $items = $user->notifications()
            ->latest()
            ->limit(20)
            ->get()
            ->map(static fn (DatabaseNotification $notification): array => [
                'id' => $notification->getKey(),
                'title' => $notification->data['title'] ?? 'Class update',
                'body' => $notification->data['body'] ?? '',
                'kind' => $notification->data['kind'] ?? 'notification',
                'url' => $notification->data['url'] ?? null,
                'read' => $notification->read_at !== null,
                'created_at' => $notification->created_at?->diffForHumans(),
            ])
            ->all();

        return response()->json([
            'data' => $items,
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
}

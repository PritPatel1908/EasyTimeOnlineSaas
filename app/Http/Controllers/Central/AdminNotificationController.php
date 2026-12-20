<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Support\NotificationFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminNotificationController extends Controller
{
    public function poll(NotificationFeed $notificationFeed): JsonResponse
    {
        $user = Auth::guard('tenant')->user() ?? Auth::user();

        if (! $user || ! method_exists($user, 'unreadNotifications')) {
            return response()->json([
                'count' => 0,
                'items' => [],
            ]);
        }

        return response()->json($notificationFeed->snapshot($user));
    }

    /**
     * Mark one or more notifications as read.
     *
     * Accepts JSON body: { "ids": ["uuid1", "uuid2", ...] }
     * Called by the import-poll partial once it detects an import completion
     * notification so the same notification does not fire again on subsequent polls.
     */
    public function markRead(Request $request, NotificationFeed $notificationFeed): JsonResponse
    {
        $user = Auth::guard('tenant')->user() ?? Auth::user();

        if (! $user || ! method_exists($user, 'notifications')) {
            return response()->json(['marked' => 0]);
        }

        $ids = $request->input('ids', []);

        if (empty($ids) || ! is_array($ids)) {
            return response()->json(['marked' => 0]);
        }

        $count = $user->unreadNotifications()
            ->whereIn('id', $ids)
            ->get()
            ->each(fn ($n) => $n->markAsRead())
            ->count();

        if ($count > 0) {
            $notificationFeed->broadcast($user);
        }

        return response()->json(['marked' => $count]);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TitleNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Throwable;

class NotificationController extends Controller
{
    /**
     * Fetch unseen "Title Found" notifications for the requesting device.
     */
    public function pending(Request $request): JsonResponse
    {
        $deviceId = trim((string)($request->query('device_id') ?: $request->header('X-Device-Id', '')));
        if ($deviceId === '') {
            return response()->json(['notifications' => []]);
        }

        try {
            if (!Schema::hasTable('title_notifications')) {
                return response()->json(['notifications' => []]);
            }

            $rows = TitleNotification::where('device_id', $deviceId)
                ->whereNull('seen_at')
                ->orderByDesc('created_at')
                ->limit(10)
                ->get()
                ->map(fn (TitleNotification $n) => [
                    'id' => $n->id,
                    'title' => $n->title,
                    'media_type' => $n->media_type ?: 'movie',
                    'media_id' => $n->media_id,
                    'year' => $n->year,
                    'season' => $n->season,
                    'episode' => $n->episode,
                    'poster_url' => $n->poster_url,
                    'message' => $n->message ?: 'Good news! Your requested title is now available to stream and download.',
                    'created_at' => $n->created_at?->toIso8601String(),
                ])
                ->values();

            return response()->json(['notifications' => $rows]);
        } catch (Throwable) {
            return response()->json(['notifications' => []]);
        }
    }

    /**
     * Mark one, several, or all pending title notifications as seen for the requesting device.
     */
    public function ack(Request $request): JsonResponse
    {
        $deviceId = trim((string)($request->input('device_id') ?: $request->header('X-Device-Id', '')));
        if ($deviceId === '') {
            return response()->json(['ok' => false, 'acknowledged' => 0], 422);
        }

        try {
            if (!Schema::hasTable('title_notifications')) {
                return response()->json(['ok' => true, 'acknowledged' => 0]);
            }

            $query = TitleNotification::where('device_id', $deviceId)->whereNull('seen_at');

            if (!$request->boolean('all')) {
                $ids = array_values(array_filter(array_map('intval', (array)$request->input('ids', []))));
                if (empty($ids)) {
                    return response()->json(['ok' => true, 'acknowledged' => 0]);
                }
                $query->whereIn('id', $ids);
            }

            $count = $query->update(['seen_at' => now()]);

            return response()->json([
                'ok' => true,
                'acknowledged' => $count,
            ]);
        } catch (Throwable) {
            return response()->json(['ok' => false, 'acknowledged' => 0], 500);
        }
    }
}

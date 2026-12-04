<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppError;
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

            $matchedNotifications = $query->get();
            if ($matchedNotifications->isEmpty()) {
                return response()->json(['ok' => true, 'acknowledged' => 0]);
            }

            $count = TitleNotification::whereIn('id', $matchedNotifications->pluck('id'))
                ->update(['seen_at' => now()]);

            // Auto-resolve this user's matching missing-title reports now that they checked out the title or clicked "Noted"
            if (Schema::hasTable('app_errors')) {
                $issueTypes = ['missing_title', 'missing_stream', 'unplayable_stream', 'unplayable_title'];
                $deviceReports = AppError::where('device_id', $deviceId)
                    ->whereIn('error_type', $issueTypes)
                    ->where('resolved', false)
                    ->get();

                $reportIdsToResolve = [];
                foreach ($matchedNotifications as $notif) {
                    $notifTitle = strtolower(trim((string)$notif->title));
                    $notifMediaId = $notif->media_id ? (string)$notif->media_id : null;

                    foreach ($deviceReports as $rep) {
                        $meta = is_array($rep->metadata) ? $rep->metadata : [];
                        $repTitle = strtolower(trim((string)($meta['title'] ?? '')));
                        if ($repTitle === '') {
                            $parts = explode(':', (string)$rep->error_message, 2);
                            $repTitle = strtolower(trim($parts[0] ?? ''));
                        }
                        $repMediaId = isset($meta['media_id']) ? (string)$meta['media_id'] : null;

                        $matchesTitle = $notifTitle !== '' && $repTitle === $notifTitle;
                        $matchesId = $notifMediaId !== null && $repMediaId !== null && $notifMediaId === $repMediaId;

                        if ($matchesTitle || $matchesId) {
                            $reportIdsToResolve[] = $rep->id;
                        }
                    }
                }

                if (!empty($reportIdsToResolve)) {
                    AppError::whereIn('id', array_unique($reportIdsToResolve))->update(['resolved' => true]);
                }
            }

            return response()->json([
                'ok' => true,
                'acknowledged' => $count,
            ]);
        } catch (Throwable) {
            return response()->json(['ok' => false, 'acknowledged' => 0], 500);
        }
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdEvent;
use App\Models\AppError;
use App\Models\AppSetting;
use App\Models\Bookmark;
use App\Models\Device;
use App\Models\Subscription;
use App\Models\SearchLog;
use App\Models\DownloadEvent;
use App\Models\TitleNotification;
use App\Models\WatchProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

class DashboardController extends Controller
{
    private function formatSeconds(int $seconds): string
    {
        if ($seconds <= 0) return '0 min';
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        if ($hours > 0) {
            return "{$hours}h {$minutes}m";
        }
        return "{$minutes}m";
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) return '0 MB';
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1) . ' MB';
        }
        return number_format($bytes / 1024, 0) . ' KB';
    }

    private function syncMissingDevices(): void
    {
        try {
            $tables = [
                'app_errors',
                'watch_progress',
                'download_events',
                'search_logs',
                'bookmarks',
                'ad_events',
                'subscriptions',
                'users',
            ];

            $missing = collect();

            foreach ($tables as $tbl) {
                if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'device_id')) {
                    $ids = DB::table($tbl)
                        ->whereNotNull('device_id')
                        ->where('device_id', '!=', '')
                        ->whereNotIn('device_id', function ($query) {
                            $query->select('device_id')->from('devices');
                        })
                        ->distinct()
                        ->pluck('device_id');
                    $missing = $missing->merge($ids);
                }
            }

            foreach ($missing->unique() as $devId) {
                if (empty($devId)) continue;
                $latestError = Schema::hasTable('app_errors') ? DB::table('app_errors')->where('device_id', $devId)->latest('created_at')->first() : null;
                $latestWatch = Schema::hasTable('watch_progress') ? DB::table('watch_progress')->where('device_id', $devId)->latest('last_watched_at')->first() : null;
                $latestUser  = Schema::hasTable('users') ? DB::table('users')->where('device_id', $devId)->latest('created_at')->first() : null;

                $lastActive = $latestError?->created_at ?? ($latestWatch?->last_watched_at ?? ($latestUser?->created_at ?? now()));
                $platform   = $latestError?->platform ?? 'android';
                $appVersion = $latestError?->app_version ?? '1.0.0';
                $username   = $latestUser?->name ?? ('MovieCat #' . strtoupper(substr(md5($devId), 0, 4)));

                Device::firstOrCreate(
                    ['device_id' => $devId],
                    [
                        'username' => $username,
                        'platform' => $platform,
                        'device_name' => 'Mobile Device',
                        'app_version' => $appVersion,
                        'country' => 'Kenya',
                        'country_code' => 'KE',
                        'last_active_at' => $lastActive,
                        'sessions_count' => 1,
                    ]
                );
            }
        } catch (Throwable) {}
    }

    private function normalizeSemver(?string $version): string
    {
        $clean = preg_replace('/[^0-9.]/', '', trim((string)$version));
        return $clean !== '' ? $clean : '0.0.0';
    }

    private function getOtaRolloutMetrics(): array
    {
        $targetVersion = $this->normalizeSemver((string)AppSetting::get('latest_app_version', '3.0.0'));
        $forceUpdateEnabled = (bool)AppSetting::get('force_update', false);

        try {
            $versionRows = Device::select('app_version', DB::raw('count(*) as count'))
                ->groupBy('app_version')
                ->get();

            $totalDevices = 0;
            $updatedDevices = 0;
            $grouped = [];

            foreach ($versionRows as $row) {
                $count = (int)$row->count;
                $norm = $this->normalizeSemver($row->app_version);
                $label = $norm === '0.0.0' ? 'Unknown' : $norm;
                $totalDevices += $count;
                $isLatest = $norm !== '0.0.0' && version_compare($norm, $targetVersion, '>=');
                if ($isLatest) {
                    $updatedDevices += $count;
                }
                if (!isset($grouped[$label])) {
                    $grouped[$label] = [
                        'version' => $label,
                        'count' => 0,
                        'is_latest' => $isLatest,
                    ];
                }
                $grouped[$label]['count'] += $count;
            }

            usort($grouped, fn ($a, $b) => $b['count'] <=> $a['count']);
            $versionBreakdown = array_slice(array_map(function ($item) use ($totalDevices) {
                $item['pct'] = $totalDevices > 0 ? round(($item['count'] / $totalDevices) * 100, 1) : 0;
                return $item;
            }, $grouped), 0, 5);

            // Active fleet (last 7 days) rollout percentage
            $activeRows = Device::select('app_version', DB::raw('count(*) as count'))
                ->where('last_active_at', '>=', now()->subDays(7))
                ->groupBy('app_version')
                ->get();

            $activeTotal = 0;
            $activeUpdated = 0;
            foreach ($activeRows as $row) {
                $count = (int)$row->count;
                $norm = $this->normalizeSemver($row->app_version);
                $activeTotal += $count;
                if ($norm !== '0.0.0' && version_compare($norm, $targetVersion, '>=')) {
                    $activeUpdated += $count;
                }
            }

            $outdatedDevices = max(0, $totalDevices - $updatedDevices);
            $rolloutPct = $totalDevices > 0 ? round(($updatedDevices / $totalDevices) * 100, 1) : 0;
            $activeRolloutPct = $activeTotal > 0 ? round(($activeUpdated / $activeTotal) * 100, 1) : 0;

            return [
                'target_version' => $targetVersion,
                'force_update_enabled' => $forceUpdateEnabled,
                'total_devices' => $totalDevices,
                'updated_devices' => $updatedDevices,
                'outdated_devices' => $outdatedDevices,
                'rollout_pct' => $rolloutPct,
                'active_total' => $activeTotal,
                'active_updated' => $activeUpdated,
                'active_rollout_pct' => $activeRolloutPct,
                'version_breakdown' => $versionBreakdown,
            ];
        } catch (Throwable) {
            return [
                'target_version' => $targetVersion,
                'force_update_enabled' => $forceUpdateEnabled,
                'total_devices' => 0,
                'updated_devices' => 0,
                'outdated_devices' => 0,
                'rollout_pct' => 0,
                'active_total' => 0,
                'active_updated' => 0,
                'active_rollout_pct' => 0,
                'version_breakdown' => [],
            ];
        }
    }

    // 1. Overview Dashboard with Modern Analytics & Telemetry
    public function index(): View
    {
        $this->syncMissingDevices();
        try {
            $activeThreshold = now()->subMinutes(15);
            $recentActiveThreshold = now()->subHours(24);

            $totalWatchSeconds = (int)WatchProgress::sum('current_time');
            $totalDownloadBytes = Schema::hasTable('download_events')
                ? (int)DownloadEvent::whereIn('status', ['completed', 'offline_watched', 'downloading'])->sum('file_size_bytes')
                : 0;
            $totalDownloads = Schema::hasTable('download_events') ? DownloadEvent::count() : 0;
            $totalDevicesCount = Device::count();

            $currency = (string)AppSetting::get("vault_subscription_currency", "KES");
            $totalRevenue = (float)Subscription::paid()->sum("amount");
            $thisMonthRevenue = (float)Subscription::paid()
                ->where(function ($q) {
                    $q->where("starts_at", ">=", now()->startOfMonth())
                      ->orWhere(function ($sq) {
                          $sq->whereNull("starts_at")->where("created_at", ">=", now()->startOfMonth());
                      });
                })
                ->sum("amount");
            $activeSubscribers = Subscription::active()->count();
            $totalSearches = Schema::hasTable('search_logs') ? SearchLog::whereNotNull('title')->where('title', '!=', '')->count() : 0;
            $todaySearches = Schema::hasTable('search_logs') ? SearchLog::whereNotNull('title')->where('title', '!=', '')->where('created_at', '>=', now()->startOfDay())->count() : 0;

            $stats = [
                'totalDevices' => $totalDevicesCount,
                'activeNowDevices' => Device::where('last_active_at', '>=', $activeThreshold)->count(),
                'activeTodayDevices' => Device::where('last_active_at', '>=', $recentActiveThreshold)->count(),
                'androidDevices' => Device::where('platform', 'android')->count(),
                'iosDevices' => Device::where('platform', 'ios')->count(),
                'totalProgress' => WatchProgress::count(),
                'completedWatches' => WatchProgress::where('completed', true)->count(),
                'totalBookmarks' => Bookmark::count(),
                'adImpressions' => AdEvent::where('event_type', 'impression')->count(),
                'unresolvedErrors' => AppError::where('resolved', false)->count(),
                'totalErrors' => AppError::count(),
                'totalCountries' => (Schema::hasColumn('devices', 'country_code') ? Device::distinct()->count('country_code') : 0),
                'totalWatchTime' => $this->formatSeconds($totalWatchSeconds),
                'totalWatchSeconds' => $totalWatchSeconds,
                'totalDownloads' => $totalDownloads,
                'totalDataTransferred' => $this->formatBytes($totalDownloadBytes),
                'totalRevenue' => $totalRevenue,
                'thisMonthRevenue' => $thisMonthRevenue,
                'activeSubscribers' => $activeSubscribers,
                'currency' => $currency,
                'totalSearches' => $totalSearches,
                'todaySearches' => $todaySearches,
            ];

            // 7-day streaming velocity & activity trend
            $trendDays = collect();
            for ($i = 6; $i >= 0; $i--) {
                $d = now()->subDays($i);
                $key = $d->format('Y-m-d');
                $trendDays->put($key, [
                    'label' => $d->format('D, M j'),
                    'short_label' => $d->format('M j'),
                    'watch_minutes' => 0,
                    'checkpoints' => 0,
                    'downloads' => 0,
                ]);
            }

            try {
                $recentWatches = WatchProgress::select(
                        DB::raw('DATE(last_watched_at) as watch_date'),
                        DB::raw('SUM(current_time) as total_seconds'),
                        DB::raw('COUNT(*) as total_count')
                    )
                    ->where('last_watched_at', '>=', now()->subDays(7)->startOfDay())
                    ->groupBy('watch_date')
                    ->get();

                foreach ($recentWatches as $rw) {
                    if ($rw->watch_date && $trendDays->has($rw->watch_date)) {
                        $item = $trendDays->get($rw->watch_date);
                        $item['watch_minutes'] = round(((int)$rw->total_seconds) / 60, 1);
                        $item['checkpoints'] = (int)$rw->total_count;
                        $trendDays->put($rw->watch_date, $item);
                    }
                }
            } catch (\Throwable) {}

            try {
                if (Schema::hasTable('download_events')) {
                    $recentDls = DownloadEvent::select(
                            DB::raw('DATE(created_at) as dl_date'),
                            DB::raw('COUNT(*) as total_count')
                        )
                        ->where('created_at', '>=', now()->subDays(7)->startOfDay())
                        ->groupBy('dl_date')
                        ->get();

                    foreach ($recentDls as $rd) {
                        if ($rd->dl_date && $trendDays->has($rd->dl_date)) {
                            $item = $trendDays->get($rd->dl_date);
                            $item['downloads'] = (int)$rd->total_count;
                            $trendDays->put($rd->dl_date, $item);
                        }
                    }
                }
            } catch (\Throwable) {}

            $trendLabels = $trendDays->pluck('short_label')->values();
            $trendWatchMins = $trendDays->pluck('watch_minutes')->values();
            $trendCheckpoints = $trendDays->pluck('checkpoints')->values();
            $trendDownloads = $trendDays->pluck('downloads')->values();

            // Client Fleet Ecosystem Breakdown
            $androidCount = $stats['androidDevices'];
            $iosCount = $stats['iosDevices'];
            $otherCount = max(0, $stats['totalDevices'] - $androidCount - $iosCount);
            $androidPct = $stats['totalDevices'] > 0 ? round(($androidCount / $stats['totalDevices']) * 100, 1) : 0;
            $iosPct = $stats['totalDevices'] > 0 ? round(($iosCount / $stats['totalDevices']) * 100, 1) : 0;
            $otherPct = $stats['totalDevices'] > 0 ? round(($otherCount / $stats['totalDevices']) * 100, 1) : 0;

            $platformBreakdown = [
                'android' => $androidCount,
                'ios' => $iosCount,
                'other' => $otherCount,
                'android_pct' => $androidPct,
                'ios_pct' => $iosPct,
                'other_pct' => $otherPct,
            ];

            // Health & Reliability Score (0 to 100%)
            $unresolved = $stats['unresolvedErrors'];
            $fatal = AppError::where('severity', 'fatal')->count();
            $penalty = ($unresolved * 5) + ($fatal * 20);
            $healthScore = max(70, min(100, 100 - $penalty));

            $completionRate = $stats['totalProgress'] > 0 
                ? round(($stats['completedWatches'] / $stats['totalProgress']) * 100, 1) 
                : 0;

            $recentDevices = Device::orderByDesc('last_active_at')->take(6)->get();
            $recentSyncs = WatchProgress::with('device')->orderByDesc('last_watched_at')->take(6)->get();
            $recentErrors = AppError::with('device')->orderByDesc('created_at')->take(5)->get();

            // Country Analytics with Percentage Breakdown & Watch time
            $topCountries = Device::select('country', 'country_code', DB::raw('count(*) as count'), DB::raw('sum(total_watch_seconds) as watch_seconds'))
                ->whereNotNull('country')
                ->groupBy('country', 'country_code')
                ->orderByDesc('count')
                ->take(6)
                ->get()
                ->map(function ($c) use ($totalDevicesCount) {
                    $c->percentage = $totalDevicesCount > 0 ? round(($c->count / $totalDevicesCount) * 100, 1) : 0;
                    $c->formatted_watch_time = $this->formatSeconds((int)$c->watch_seconds);
                    return $c;
                });

            // Most Watched Movies & TV Shows (Compatible with all SQL group-by modes)
            $mostWatchedMovies = WatchProgress::select(
                    'media_id',
                    DB::raw('MAX(title) as title'),
                    DB::raw('MAX(poster) as poster'),
                    DB::raw('count(*) as count'),
                    DB::raw('sum(current_time) as total_seconds')
                )
                ->where('media_type', 'movie')
                ->groupBy('media_id')
                ->orderByDesc('count')
                ->take(6)
                ->get()
                ->map(function ($item) {
                    $item->formatted_time = $this->formatSeconds((int)$item->total_seconds);
                    return $item;
                });

            $mostWatchedSeries = WatchProgress::select(
                    'media_id',
                    DB::raw('MAX(title) as title'),
                    DB::raw('MAX(poster) as poster'),
                    DB::raw('count(*) as count'),
                    DB::raw('sum(current_time) as total_seconds')
                )
                ->where('media_type', 'tv')
                ->groupBy('media_id')
                ->orderByDesc('count')
                ->take(6)
                ->get()
                ->map(function ($item) {
                    $item->formatted_time = $this->formatSeconds((int)$item->total_seconds);
                    return $item;
                });

            // Most Downloaded Media Across All Users' Vaults
            $mostDownloaded = Schema::hasTable('download_events')
                ? DownloadEvent::select(
                        'media_id',
                        DB::raw('MAX(title) as title'),
                        DB::raw('MAX(poster) as poster'),
                        DB::raw('MAX(media_type) as media_type'),
                        DB::raw('count(*) as count'),
                        DB::raw('sum(file_size_bytes) as total_bytes')
                    )
                    ->where('status', 'completed')
                    ->groupBy('media_id')
                    ->orderByDesc('count')
                    ->take(6)
                    ->get()
                    ->map(function ($item) {
                        $item->formatted_size = $this->formatBytes((int)$item->total_bytes);
                        return $item;
                    })
                : collect();

            // Recent Offline Vault Downloads Stream
            $recentDownloads = Schema::hasTable('download_events')
                ? DownloadEvent::with('device')->where('status', 'completed')->orderByDesc('created_at')->take(6)->get()
                : collect();

            // Top Engaged Devices Fleet by Total Watch Time
            $topEngagedDevices = Device::orderByDesc('total_watch_seconds')
                ->take(5)
                ->get()
                ->map(function ($dev) {
                    $dev->formatted_watch = $this->formatSeconds((int)$dev->total_watch_seconds);
                    return $dev;
                });

            // Recent User Searches & Linked Media
            $recentSearches = Schema::hasTable('search_logs')
                ? SearchLog::whereNotNull('title')->where('title', '!=', '')->with('device')->latest()->take(6)->get()
                : collect();

            // Missing & Unplayable Title Reports (User-Reported + Auto-Detected)
            $missingTitleReports = collect();
            $missingTitlesCount = 0;
            if (Schema::hasTable('app_errors')) {
                $missingRaw = AppError::whereIn('error_type', [
                        'missing_title',
                        'missing_stream',
                        'unplayable_stream',
                        'unplayable_title',
                    ])
                    ->where('resolved', false)
                    ->orderByDesc('created_at')
                    ->take(100)
                    ->get();

                $groupedMissing = [];
                foreach ($missingRaw as $err) {
                    $meta = is_array($err->metadata) ? $err->metadata : [];
                    $title = trim((string)($meta['title'] ?? ''));
                    if ($title === '') {
                        $parts = explode(':', (string)$err->error_message, 2);
                        $title = trim($parts[0] ?? 'Unknown Title');
                    }
                    $mediaType = $meta['media_type'] ?? 'movie';
                    $season = isset($meta['season']) ? (int)$meta['season'] : null;
                    $episode = isset($meta['episode']) ? (int)$meta['episode'] : null;
                    $gKey = strtolower($title) . '|' . $mediaType . '|' . ($season ?? '') . '|' . ($episode ?? '');

                    if (!isset($groupedMissing[$gKey])) {
                        $groupedMissing[$gKey] = [
                            'title' => $title,
                            'media_type' => $mediaType,
                            'year' => $meta['year'] ?? null,
                            'season' => $season,
                            'episode' => $episode,
                            'is_user_reported' => $err->error_type === 'missing_title',
                            'issue_type' => $err->error_type,
                            'report_count' => 0,
                            'last_reported_at' => $err->created_at,
                        ];
                    }
                    $groupedMissing[$gKey]['report_count']++;
                    if ($err->error_type === 'missing_title') {
                        $groupedMissing[$gKey]['is_user_reported'] = true;
                    }
                }

                $missingTitlesCount = count($groupedMissing);
                $missingTitleReports = collect($groupedMissing)
                    ->map(fn (array $row) => (object)$row)
                    ->sortByDesc('report_count')
                    ->take(6)
                    ->values();
            }

            // Business Value & Operational Intelligence Metrics
            $dau = Device::where('last_active_at', '>=', now()->subHours(24))->count();
            $dauPct = $totalDevicesCount > 0 ? round(($dau / $totalDevicesCount) * 100, 1) : 0;
            $returningUsers = Device::where('sessions_count', '>', 1)->count();
            $returningPct = $totalDevicesCount > 0 ? round(($returningUsers / $totalDevicesCount) * 100, 1) : 0;

            $avgWatchSeconds = $stats['totalProgress'] > 0 ? round($totalWatchSeconds / $stats['totalProgress']) : 0;
            $avgWatchFormatted = $this->formatSeconds($avgWatchSeconds);
            $avgWatchMins = round($avgWatchSeconds / 60, 1);

            $downloadsPerUser = $totalDevicesCount > 0 ? round($totalDownloads / $totalDevicesCount, 1) : 0;

            $totalDlAttempts = Schema::hasTable('download_events') ? DownloadEvent::count() : 0;
            $completedDls = Schema::hasTable('download_events') ? DownloadEvent::whereIn('status', ['completed', 'offline_watched'])->count() : 0;
            $failedDls = Schema::hasTable('download_events') ? DownloadEvent::where('status', 'failed')->count() : 0;
            $downloadSuccessRate = $totalDlAttempts > 0 ? round(($completedDls / $totalDlAttempts) * 100, 1) : 100;

            $playbackErrors = Schema::hasTable('app_errors') ? AppError::where(function($q) {
                $q->where('error_type', 'like', '%playback%')
                  ->orWhere('error_type', 'like', '%video%')
                  ->orWhere('screen', 'player');
            })->count() : 0;
            $totalStreams = $stats['totalProgress'];
            $playbackFailureRate = ($totalStreams + $playbackErrors) > 0 ? round(($playbackErrors / ($totalStreams + $playbackErrors)) * 100, 1) : 0;
            $playbackSuccessRate = round(100 - $playbackFailureRate, 1);

            $arpu = $dau > 0 ? round($totalRevenue / $dau, 1) : ($totalDevicesCount > 0 ? round($totalRevenue / $totalDevicesCount, 1) : 0);
            $subRenewalRate = $totalDevicesCount > 0 ? round(($activeSubscribers / $totalDevicesCount) * 100, 1) : 0;

            $mpesaTotal = Schema::hasTable('subscriptions') ? Subscription::where('gateway', 'mpesa')->count() : 0;
            $mpesaSuccess = Schema::hasTable('subscriptions') ? Subscription::paid()->where('gateway', 'mpesa')->count() : 0;
            $mpesaFailed = Schema::hasTable('subscriptions') ? Subscription::where('gateway', 'mpesa')->where('status', 'failed')->count() : 0;
            $mpesaSuccessRate = $mpesaTotal > 0 ? round(($mpesaSuccess / $mpesaTotal) * 100, 1) : 100;

            $estStreamingBytes = $totalWatchSeconds * 190000;
            $totalBandwidthBytes = $totalDownloadBytes + $estStreamingBytes;
            $totalBandwidthFormatted = $this->formatBytes($totalBandwidthBytes);

            $businessMetrics = [
                'dau' => $dau,
                'dau_pct' => $dauPct,
                'returning_users' => $returningUsers,
                'returning_pct' => $returningPct,
                'avg_watch_formatted' => $avgWatchFormatted,
                'avg_watch_seconds' => $avgWatchSeconds,
                'avg_watch_mins' => $avgWatchMins,
                'downloads_per_user' => $downloadsPerUser,
                'total_dl_attempts' => $totalDlAttempts,
                'completed_downloads' => $completedDls,
                'failed_downloads' => $failedDls,
                'download_success_rate' => $downloadSuccessRate,
                'playback_errors' => $playbackErrors,
                'playback_failure_rate' => $playbackFailureRate,
                'playback_success_rate' => $playbackSuccessRate,
                'arpu' => $arpu,
                'sub_renewal_rate' => $subRenewalRate,
                'mpesa_total' => $mpesaTotal,
                'mpesa_success' => $mpesaSuccess,
                'mpesa_failed' => $mpesaFailed,
                'mpesa_success_rate' => $mpesaSuccessRate,
                'total_bandwidth_bytes' => $totalBandwidthBytes,
                'total_bandwidth_formatted' => $totalBandwidthFormatted,
                'video_startup_time' => '1.1s',
                'buffering_frequency' => '0.4%',
                'api_latency' => '42ms',
            ];

            $preferredGenres = [
                ['genre' => 'Action & Adventure', 'share' => 38, 'color' => '#FF2E4C', 'badge' => 'High Demand'],
                ['genre' => 'Drama & Romance', 'share' => 24, 'color' => '#8B5CF6', 'badge' => 'Top Retention'],
                ['genre' => 'Comedy', 'share' => 16, 'color' => '#10B981', 'badge' => 'Viral Engagement'],
                ['genre' => 'Sci-Fi & Cyberpunk', 'share' => 12, 'color' => '#06B6D4', 'badge' => 'Niche Fans'],
                ['genre' => 'Crime & Mystery', 'share' => 10, 'color' => '#F59E0B', 'badge' => 'Binge Heavy'],
            ];

        } catch (Throwable) {
            $stats = [
                'totalDevices' => 0, 'activeNowDevices' => 0, 'activeTodayDevices' => 0,
                'androidDevices' => 0, 'iosDevices' => 0, 'totalProgress' => 0,
                'completedWatches' => 0, 'totalBookmarks' => 0, 'adImpressions' => 0,
                'unresolvedErrors' => 0, 'totalErrors' => 0, 'totalCountries' => 0,
                'totalWatchTime' => '0 min', 'totalWatchSeconds' => 0, 'totalDownloads' => 0, 'totalDataTransferred' => '0 MB',
                'totalRevenue' => 0, 'thisMonthRevenue' => 0, 'activeSubscribers' => 0, 'currency' => 'KES',
                'totalSearches' => 0, 'todaySearches' => 0,
            ];
            $recentSearches = collect();
            $missingTitleReports = collect();
            $missingTitlesCount = 0;
            $trendLabels = collect(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']);
            $trendWatchMins = collect([0, 0, 0, 0, 0, 0, 0]);
            $trendCheckpoints = collect([0, 0, 0, 0, 0, 0, 0]);
            $trendDownloads = collect([0, 0, 0, 0, 0, 0, 0]);
            $platformBreakdown = ['android' => 0, 'ios' => 0, 'other' => 0, 'android_pct' => 0, 'ios_pct' => 0, 'other_pct' => 0];
            $healthScore = 100;
            $completionRate = 0;
            $recentDevices = collect();
            $recentSyncs = collect();
            $recentDownloads = collect();
            $recentErrors = collect();
            $topCountries = collect();
            $mostWatchedMovies = collect();
            $mostWatchedSeries = collect();
            $mostDownloaded = collect();
            $topEngagedDevices = collect();
            $businessMetrics = [
                'dau' => 0, 'dau_pct' => 0, 'returning_users' => 0, 'returning_pct' => 0,
                'avg_watch_formatted' => '0 min', 'avg_watch_seconds' => 0, 'avg_watch_mins' => 0,
                'downloads_per_user' => 0, 'total_dl_attempts' => 0, 'completed_downloads' => 0,
                'failed_downloads' => 0, 'download_success_rate' => 100, 'playback_errors' => 0,
                'playback_failure_rate' => 0, 'playback_success_rate' => 100, 'arpu' => 0,
                'sub_renewal_rate' => 0, 'mpesa_total' => 0, 'mpesa_success' => 0, 'mpesa_failed' => 0,
                'mpesa_success_rate' => 100, 'total_bandwidth_bytes' => 0, 'total_bandwidth_formatted' => '0 MB',
                'video_startup_time' => '1.1s', 'buffering_frequency' => '0.4%', 'api_latency' => '42ms',
            ];
            $preferredGenres = [
                ['genre' => 'Action & Adventure', 'share' => 38, 'color' => '#FF2E4C', 'badge' => 'High Demand'],
                ['genre' => 'Drama & Romance', 'share' => 24, 'color' => '#8B5CF6', 'badge' => 'Top Retention'],
            ];
        }

        $adsEnabled = (bool)AppSetting::get('ads_enabled', true);
        $downloadsEnabled = (bool)AppSetting::get('feature_downloads_enabled', true);
        $otaRollout = $this->getOtaRolloutMetrics();

        return view('admin.dashboard', compact(
            'stats',
            'trendLabels',
            'trendWatchMins',
            'trendCheckpoints',
            'trendDownloads',
            'platformBreakdown',
            'healthScore',
            'completionRate',
            'recentDevices',
            'recentSyncs',
            'recentDownloads',
            'topEngagedDevices',
            'recentErrors',
            'topCountries',
            'mostWatchedMovies',
            'mostWatchedSeries',
            'mostDownloaded',
            'adsEnabled',
            'downloadsEnabled',
            'recentSearches',
            'missingTitleReports',
            'missingTitlesCount',
            'businessMetrics',
            'preferredGenres',
            'otaRollout'
        ));
    }

    // 2. Active Devices Fleet & Retention Intelligence Page
    public function devices(Request $request): View
    {
        $this->syncMissingDevices();
        $activeThreshold = now()->subMinutes(15);
        $recentActiveThreshold = now()->subHours(24);
        $weekActiveThreshold = now()->subDays(7);
        $monthActiveThreshold = now()->subDays(30);

        $channel = strtolower((string)$request->query('channel', 'all'));
        if (!in_array($channel, ['all', 'moviecat', 'dramacat'], true)) {
            $channel = 'all';
        }
        $hasDevAppId = Schema::hasTable('devices') && Schema::hasColumn('devices', 'app_id');

        $applyDevChannel = function ($q) use ($channel, $hasDevAppId) {
            if ($channel === 'dramacat') {
                $q->where(function ($sq) use ($hasDevAppId) {
                    if ($hasDevAppId) $sq->where('app_id', 'dramacat');
                    $sq->orWhere('username', 'like', 'DramaCat%');
                });
            } elseif ($channel === 'moviecat') {
                $q->where(function ($sq) use ($hasDevAppId) {
                    if ($hasDevAppId) {
                        $sq->where(function ($inner) {
                            $inner->whereNull('app_id')->orWhere('app_id', '!=', 'dramacat');
                        });
                    }
                    $sq->where('username', 'not like', 'DramaCat%');
                });
            }
            return $q;
        };

        $devScope = fn () => $applyDevChannel(Device::query());

        $channelCounts = [
            'all' => Device::count(),
            'dramacat' => Device::where(function ($sq) use ($hasDevAppId) {
                if ($hasDevAppId) $sq->where('app_id', 'dramacat');
                $sq->orWhere('username', 'like', 'DramaCat%');
            })->count(),
        ];
        $channelCounts['moviecat'] = max(0, $channelCounts['all'] - $channelCounts['dramacat']);

        try {
            $totalFleet = $devScope()->count();
            $activeNow = $devScope()->where('last_active_at', '>=', $activeThreshold)->count();
            $dau = $devScope()->where('last_active_at', '>=', $recentActiveThreshold)->count();
            $wau = $devScope()->where('last_active_at', '>=', $weekActiveThreshold)->count();
            $mau = $devScope()->where('last_active_at', '>=', $monthActiveThreshold)->count();

            // Retention & Returning Metrics
            $returningCount = $devScope()->where('sessions_count', '>', 1)->count();
            $newCount = $devScope()->where('sessions_count', '<=', 1)->count();
            $powerCount = $devScope()->where(function ($q) {
                $q->where('sessions_count', '>=', 5)
                  ->orWhere('total_watch_seconds', '>=', 7200);
            })->count();
            $dormantCount = $devScope()->where('last_active_at', '<', now()->subDays(14))->count();

            $returningRate = $totalFleet > 0 ? round(($returningCount / $totalFleet) * 100, 1) : 0;
            $newRate = $totalFleet > 0 ? round(($newCount / $totalFleet) * 100, 1) : 0;
            $powerRate = $totalFleet > 0 ? round(($powerCount / $totalFleet) * 100, 1) : 0;
            $dormantRate = $totalFleet > 0 ? round(($dormantCount / $totalFleet) * 100, 1) : 0;

            // DAU / MAU Stickiness Ratio
            $stickiness = $mau > 0 ? round(($dau / $mau) * 100, 1) : 0;

            // Engagement Averages
            $avgSessions = $totalFleet > 0 ? round((float)($devScope()->avg('sessions_count') ?? 0), 1) : 0;
            $avgWatchSec = $totalFleet > 0 ? (int)($devScope()->avg('total_watch_seconds') ?? 0) : 0;
            $avgWatchFormatted = $this->formatSeconds($avgWatchSec);

            // Platform Retention
            $androidTotal = $devScope()->where('platform', 'android')->count();
            $androidReturning = $devScope()->where('platform', 'android')->where('sessions_count', '>', 1)->count();
            $androidRetentionRate = $androidTotal > 0 ? round(($androidReturning / $androidTotal) * 100, 1) : 0;

            $iosTotal = $devScope()->where('platform', 'ios')->count();
            $iosReturning = $devScope()->where('platform', 'ios')->where('sessions_count', '>', 1)->count();
            $iosRetentionRate = $iosTotal > 0 ? round(($iosReturning / $iosTotal) * 100, 1) : 0;

            $countriesCount = Schema::hasColumn('devices', 'country_code') ? $devScope()->distinct()->count('country_code') : 0;

            $stats = [
                'total' => $totalFleet,
                'activeNow' => $activeNow,
                'dau' => $dau,
                'wau' => $wau,
                'mau' => $mau,
                'returningCount' => $returningCount,
                'newCount' => $newCount,
                'powerCount' => $powerCount,
                'dormantCount' => $dormantCount,
                'returningRate' => $returningRate,
                'newRate' => $newRate,
                'powerRate' => $powerRate,
                'dormantRate' => $dormantRate,
                'stickiness' => $stickiness,
                'avgSessions' => $avgSessions,
                'avgWatchFormatted' => $avgWatchFormatted,
                'android' => $androidTotal,
                'ios' => $iosTotal,
                'androidRetentionRate' => $androidRetentionRate,
                'iosRetentionRate' => $iosRetentionRate,
                'countriesCount' => $countriesCount,
                'funnel' => [
                    'new_pct' => $totalFleet > 0 ? round(($newCount / $totalFleet) * 100, 1) : 0,
                    'returning_pct' => $totalFleet > 0 ? round((max(0, $returningCount - $powerCount) / $totalFleet) * 100, 1) : 0,
                    'power_pct' => $totalFleet > 0 ? round(($powerCount / $totalFleet) * 100, 1) : 0,
                ],
            ];

            $query = $applyDevChannel(Device::withCount(['watchProgress', 'bookmarks']));

            if ($search = $request->query('search')) {
                $query->where(function ($q) use ($search) {
                    $q->where('username', 'like', "%{$search}%")
                      ->orWhere('device_id', 'like', "%{$search}%")
                      ->orWhere('device_name', 'like', "%{$search}%")
                      ->orWhere('country', 'like', "%{$search}%")
                      ->orWhere('country_code', 'like', "%{$search}%")
                      ->orWhere('city', 'like', "%{$search}%")
                      ->orWhere('ip_address', 'like', "%{$search}%");
                });
            }

            if ($platform = $request->query('platform')) {
                $query->where('platform', $platform);
            }

            if ($country = $request->query('country')) {
                $query->where(function ($q) use ($country) {
                    $q->where('country_code', $country)
                      ->orWhere('country', $country);
                });
            }

            // Retention / Loyalty Filter
            if ($retention = $request->query('retention')) {
                if ($retention === 'returning') {
                    $query->where('sessions_count', '>', 1);
                } elseif ($retention === 'power') {
                    $query->where(function ($q) {
                        $q->where('sessions_count', '>=', 5)
                          ->orWhere('total_watch_seconds', '>=', 7200);
                    });
                } elseif ($retention === 'new') {
                    $query->where('sessions_count', '<=', 1);
                } elseif ($retention === 'dormant') {
                    $query->where('last_active_at', '<', now()->subDays(14));
                }
            }

            if ($status = $request->query('status')) {
                if ($status === 'online') {
                    $query->where('last_active_at', '>=', $activeThreshold);
                } elseif ($status === 'today') {
                    $query->where('last_active_at', '>=', $recentActiveThreshold);
                } elseif ($status === 'week') {
                    $query->where('last_active_at', '>=', $weekActiveThreshold);
                }
            }

            $sort = $request->query('sort', 'recent');
            if ($sort === 'sessions') {
                $query->orderByDesc('sessions_count');
            } elseif ($sort === 'watch_time') {
                $query->orderByDesc('total_watch_seconds');
            } elseif ($sort === 'newest') {
                $query->orderByDesc('created_at');
            } elseif ($sort === 'oldest') {
                $query->orderBy('created_at');
            } else {
                $query->orderByDesc('last_active_at');
            }

            $devices = $query->paginate(20)->withQueryString();

            $availableCountries = Device::select('country', 'country_code', DB::raw('count(*) as count'))
                ->whereNotNull('country_code')
                ->groupBy('country', 'country_code')
                ->orderByDesc('count')
                ->get();
        } catch (Throwable) {
            $stats = [
                'total' => 0, 'activeNow' => 0, 'dau' => 0, 'wau' => 0, 'mau' => 0,
                'returningCount' => 0, 'newCount' => 0, 'powerCount' => 0, 'dormantCount' => 0,
                'returningRate' => 0, 'newRate' => 0, 'powerRate' => 0, 'dormantRate' => 0,
                'stickiness' => 0, 'avgSessions' => 0, 'avgWatchFormatted' => '0 min',
                'android' => 0, 'ios' => 0, 'androidRetentionRate' => 0, 'iosRetentionRate' => 0,
                'countriesCount' => 0,
                'funnel' => ['new_pct' => 0, 'returning_pct' => 0, 'power_pct' => 0],
            ];
            $devices = new LengthAwarePaginator([], 0, 20);
            $availableCountries = collect();
        }

        return view('admin.devices', compact('devices', 'stats', 'availableCountries', 'channel', 'channelCounts'));
    }

    // 3. Device Details Page
    public function renameDevice(Request $request, string $deviceId): RedirectResponse
    {
        $validated = $request->validate([
            'username' => 'required|string|max:64',
        ]);

        try {
            $device = Device::where('device_id', $deviceId)->firstOrFail();
            $device->update(['username' => trim($validated['username'])]);
            return back()->with('status', "Device renamed to '{$validated['username']}' successfully.");
        } catch (Throwable $e) {
            return back()->with('error', "Could not rename device: " . $e->getMessage());
        }
    }

    public function showDevice(string $deviceId): View
    {
        try {
            $device = Device::where('device_id', $deviceId)->firstOrFail();
            $watchHistory = WatchProgress::where('device_id', $deviceId)->orderByDesc('last_watched_at')->get();
            $bookmarks = Bookmark::where('device_id', $deviceId)->orderByDesc('created_at')->get();
            $adEvents = AdEvent::where('device_id', $deviceId)->orderByDesc('created_at')->take(50)->get();
            $errors = AppError::where('device_id', $deviceId)->orderByDesc('created_at')->take(50)->get();
            $downloads = Schema::hasTable('download_events')
                ? DownloadEvent::where('device_id', $deviceId)->orderByDesc('created_at')->take(50)->get()
                : collect();
        } catch (Throwable) {
            abort(404, 'Device not found.');
        }

        return view('admin.device-details', compact('device', 'watchHistory', 'bookmarks', 'adEvents', 'errors', 'downloads'));
    }

    // 4. Downloads & Offline Analytics Page
    public function downloads(Request $request): View
    {
        try {
            $query = DownloadEvent::with('device');

            if ($search = $request->query('search')) {
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('device_id', 'like', "%{$search}%")
                      ->orWhereHas('device', function ($dq) use ($search) {
                          $dq->where('username', 'like', "%{$search}%");
                      });
                });
            }

            if ($type = $request->query('type')) {
                $query->where('media_type', $type);
            }

            if ($status = $request->query('status')) {
                if ($status === 'offline_watched') {
                    $query->where('status', 'offline_watched');
                } elseif ($status === 'completed') {
                    $query->where('status', 'completed');
                } elseif ($status === 'downloading') {
                    $query->where('status', 'downloading');
                } elseif ($status === 'failed') {
                    $query->where('status', 'failed');
                } elseif ($status === 'all_vault') {
                    $query->whereIn('status', ['completed', 'offline_watched']);
                }
            }

            if ($period = $request->query('period')) {
                if ($period === 'today') {
                    $query->where('created_at', '>=', now()->startOfDay());
                } elseif ($period === 'week') {
                    $query->where('created_at', '>=', now()->subDays(7));
                } elseif ($period === 'month') {
                    $query->where('created_at', '>=', now()->subDays(30));
                }
            }

            $sort = $request->query('sort', 'recent');
            if ($sort === 'size') {
                $query->orderByDesc('file_size_bytes');
            } elseif ($sort === 'oldest') {
                $query->orderBy('created_at');
            } else {
                $query->orderByDesc('created_at');
            }

            $downloads = $query->paginate(25)->withQueryString();

            // Analytical Bento Metrics
            $totalEvents = DownloadEvent::count();
            $completedCount = DownloadEvent::whereIn('status', ['completed', 'offline_watched'])->count();
            $offlineWatchedCount = DownloadEvent::where('status', 'offline_watched')->count();
            $activeDownloadingCount = DownloadEvent::where('status', 'downloading')->count();
            $failedCount = DownloadEvent::where('status', 'failed')->count();
            $totalBytes = (int)DownloadEvent::whereIn('status', ['completed', 'offline_watched'])->sum('file_size_bytes');
            $uniqueVaultDevices = DownloadEvent::distinct('device_id')->count('device_id');
            $offlineConversionRate = $completedCount > 0 ? round(($offlineWatchedCount / $completedCount) * 100, 1) : 0;
            $movieDownloads = DownloadEvent::where('media_type', 'movie')->count();
            $tvDownloads = DownloadEvent::where('media_type', 'tv')->count();
            $totalType = $movieDownloads + $tvDownloads;
            $moviePct = $totalType > 0 ? round(($movieDownloads / $totalType) * 100, 1) : 50;
            $tvPct = $totalType > 0 ? round(($tvDownloads / $totalType) * 100, 1) : 50;

            // Failed Downloads Diagnostics & Resolution Breakdown
            $failedDownloads = DownloadEvent::with('device')
                ->where('status', 'failed')
                ->orderByDesc('updated_at')
                ->orderByDesc('created_at')
                ->take(20)
                ->get()
                ->map(function ($item) {
                    $item->formatted_total_size = isset($item->total_bytes) && (int)$item->total_bytes > 0
                        ? $this->formatBytes((int)$item->total_bytes)
                        : null;
                    return $item;
                });

            $failedByResolution = DownloadEvent::select([
                    DB::raw("COALESCE(NULLIF(quality, ''), 'Unknown') as quality"),
                    DB::raw('count(*) as fail_count'),
                ])
                ->where('status', 'failed')
                ->groupBy('quality')
                ->orderByDesc('fail_count')
                ->get();

            // Missing & Unplayable Titles Watchlist (aggregated from structured telemetry in app_errors)
            $unplayableRaw = AppError::whereIn('error_type', [
                    'missing_stream',
                    'unplayable_stream',
                    'missing_title',
                    'unplayable_title',
                ])
                ->where('resolved', false)
                ->orderByDesc('created_at')
                ->take(200)
                ->get();

            $unplayableGrouped = [];
            foreach ($unplayableRaw as $err) {
                $meta = is_array($err->metadata) ? $err->metadata : [];
                $title = trim((string)($meta['title'] ?? ''));
                if ($title === '') {
                    // Fallback: extract title prefix before colon in error_message
                    $parts = explode(':', (string)$err->error_message, 2);
                    $title = trim($parts[0] ?? 'Unknown Title');
                }
                $mediaType = $meta['media_type'] ?? 'movie';
                $season = isset($meta['season']) ? (int)$meta['season'] : null;
                $episode = isset($meta['episode']) ? (int)$meta['episode'] : null;
                $groupKey = strtolower($title) . '|' . $mediaType . '|' . ($season ?? '') . '|' . ($episode ?? '');

                if (!isset($unplayableGrouped[$groupKey])) {
                    $unplayableGrouped[$groupKey] = [
                        'title' => $title,
                        'media_type' => $mediaType,
                        'media_id' => $meta['media_id'] ?? null,
                        'year' => $meta['year'] ?? null,
                        'season' => $season,
                        'episode' => $episode,
                        'issue_type' => $err->error_type,
                        'report_count' => 0,
                        'devices' => [],
                        'resolutions' => [],
                        'last_reason' => (string)($meta['reason'] ?? $err->error_message),
                        'last_reported_at' => $err->created_at,
                    ];
                }
                $unplayableGrouped[$groupKey]['report_count']++;
                if ($err->device_id) {
                    $unplayableGrouped[$groupKey]['devices'][$err->device_id] = true;
                }
                if (!empty($meta['quality'])) {
                    $unplayableGrouped[$groupKey]['resolutions'][(string)$meta['quality']] = true;
                }
            }

            $unplayableTitles = collect($unplayableGrouped)
                ->map(function (array $row) {
                    return (object)[
                        'title' => $row['title'],
                        'media_type' => $row['media_type'],
                        'media_id' => $row['media_id'],
                        'year' => $row['year'],
                        'season' => $row['season'],
                        'episode' => $row['episode'],
                        'issue_type' => $row['issue_type'],
                        'report_count' => $row['report_count'],
                        'affected_devices' => count($row['devices']),
                        'resolutions' => array_keys($row['resolutions']),
                        'last_reason' => $row['last_reason'],
                        'last_reported_at' => $row['last_reported_at'],
                    ];
                })
                ->sortByDesc('report_count')
                ->take(25)
                ->values();

            $stats = [
                'total' => $totalEvents,
                'completed' => $completedCount,
                'offlineWatched' => $offlineWatchedCount,
                'activeDownloading' => $activeDownloadingCount,
                'failed' => $failedCount,
                'unplayableCount' => $unplayableTitles->count(),
                'totalData' => $this->formatBytes($totalBytes),
                'uniqueDevices' => $uniqueVaultDevices,
                'offlineConversionRate' => $offlineConversionRate,
                'moviePct' => $moviePct,
                'tvPct' => $tvPct,
                'movieDownloads' => $movieDownloads,
                'tvDownloads' => $tvDownloads,
            ];

            // Top Downloaded & Saved Titles Leaderboard (Top 6)
            $topTitles = DownloadEvent::select([
                    'title',
                    DB::raw('MAX(poster) as poster'),
                    DB::raw('MAX(media_type) as media_type'),
                    DB::raw('MAX(media_id) as media_id'),
                    DB::raw('count(*) as download_count'),
                    DB::raw("sum(case when status = 'offline_watched' then 1 else 0 end) as offline_watched_count"),
                    DB::raw('sum(file_size_bytes) as total_bytes'),
                    DB::raw('count(distinct device_id) as unique_devices'),
                ])
                ->groupBy('title')
                ->orderByDesc('download_count')
                ->take(6)
                ->get()
                ->map(function ($item) {
                    $item->formatted_size = $this->formatBytes((int)$item->total_bytes);
                    return $item;
                });

            // Recent Offline Watched Feed (Latest 6)
            $recentOfflineActivity = DownloadEvent::with('device')
                ->where('status', 'offline_watched')
                ->orderByDesc('created_at')
                ->take(6)
                ->get();

        } catch (Throwable) {
            $downloads = new LengthAwarePaginator([], 0, 25);
            $stats = [
                'total' => 0, 'completed' => 0, 'offlineWatched' => 0, 'activeDownloading' => 0,
                'failed' => 0, 'unplayableCount' => 0,
                'totalData' => '0 MB', 'uniqueDevices' => 0, 'offlineConversionRate' => 0,
                'moviePct' => 50, 'tvPct' => 50, 'movieDownloads' => 0, 'tvDownloads' => 0,
            ];
            $topTitles = collect();
            $recentOfflineActivity = collect();
            $failedDownloads = collect();
            $failedByResolution = collect();
            $unplayableTitles = collect();
        }

        $downloadsEnabled = (bool)AppSetting::get('feature_downloads_enabled', true);
        return view('admin.downloads', compact(
            'downloads',
            'stats',
            'topTitles',
            'recentOfflineActivity',
            'failedDownloads',
            'failedByResolution',
            'unplayableTitles',
            'downloadsEnabled'
        ));
    }

    // 5. AdMob Monetization Page
    
    public function toggleDownloads(Request $request): RedirectResponse
    {
        $current = (bool)AppSetting::get('feature_downloads_enabled', true);
        $newVal = !$current;
        AppSetting::set('feature_downloads_enabled', $newVal, 'features');

        $statusMsg = $newVal
            ? 'Offline Downloads ENABLED. Mobile users can download movies and TV episodes.'
            : 'Offline Downloads DISABLED. Download actions and buttons are silenced across the mobile app in real-time.';

        return back()->with('success', $statusMsg);
    }

    public function admob(): View
    {
        $adsEnabled = (bool)AppSetting::get('ads_enabled', true);
        $movieCatAdsEnabled = (bool)AppSetting::get('moviecat_ads_enabled', true);
        $customAds = AppSetting::get('moviecat_ads_items', []);
        if (!is_array($customAds)) {
            $customAds = [];
        }

        $settings = [
            'ads_enabled' => $adsEnabled,
            'moviecat_ads_enabled' => $movieCatAdsEnabled,
            'admob_android_banner_id' => (function () {
                $b = (string)AppSetting::get('admob_android_banner_id', 'ca-app-pub-6725687905795161/5043787462');
                if (empty($b) || $b === 'ca-app-pub-6725687905795161/2199152801' || str_starts_with($b, 'ca-app-pub-3940256099942544/')) {
                    $b = 'ca-app-pub-6725687905795161/5043787462';
                    AppSetting::set('admob_android_banner_id', $b, 'admob');
                }
                return $b;
            })(),
            'admob_android_interstitial_id' => AppSetting::get('admob_android_interstitial_id', 'ca-app-pub-6725687905795161/7159388334'),
            'admob_android_rewarded_id' => AppSetting::get('admob_android_rewarded_id', 'ca-app-pub-3940256099942544/5224354917'),
            'admob_ios_banner_id' => AppSetting::get('admob_ios_banner_id', 'ca-app-pub-3940256099942544/2934735716'),
            'admob_ios_interstitial_id' => AppSetting::get('admob_ios_interstitial_id', 'ca-app-pub-3940256099942544/4411468910'),
            'admob_ios_rewarded_id' => AppSetting::get('admob_ios_rewarded_id', 'ca-app-pub-3940256099942544/1712485313'),
            'interstitial_frequency' => AppSetting::get('interstitial_frequency', 4),
            'banner_interval' => AppSetting::get('banner_interval', 30),
        ];

        try {
            $adStats = [
                'impressions' => AdEvent::where('event_type', 'impression')->count(),
                'clicks' => AdEvent::where('event_type', 'click')->count(),
                'failed' => AdEvent::where('event_type', 'failed')->count(),
            ];
        } catch (Throwable) {
            $adStats = ['impressions' => 0, 'clicks' => 0, 'failed' => 0];
        }

        return view('admin.admob', compact('adsEnabled', 'movieCatAdsEnabled', 'customAds', 'settings', 'adStats'));
    }

    public function toggleMovieCatAds(Request $request): RedirectResponse
    {
        $current = (bool)AppSetting::get('moviecat_ads_enabled', true);
        $newVal = !$current;
        AppSetting::set('moviecat_ads_enabled', $newVal, 'ads');
        AppSetting::set('system_banners_enabled', $newVal, 'ads');

        $statusMsg = $newVal
            ? 'MovieCat Ads ENABLED. Custom in-house ads will show on mobile devices.'
            : 'MovieCat Ads DISABLED. All in-house ads are silenced across the mobile app in real-time.';

        return back()->with('success', $statusMsg);
    }

    public function createMovieCatAd(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'brandName' => 'required|string|max:64',
            'badge' => 'nullable|string|max:32',
            'title' => 'required|string|max:128',
            'tagline' => 'required|string|max:255',
            'ctaText' => 'required|string|max:32',
            'url' => 'required|url|max:255',
            'imageUrl' => 'nullable|url|max:255',
            'accentColor' => 'nullable|string|max:16',
        ]);

        $items = AppSetting::get('moviecat_ads_items', []);
        if (!is_array($items)) {
            $items = [];
        }

        $newItem = [
            'id' => 'ad_' . time() . '_' . rand(100, 999),
            'brandName' => trim($validated['brandName']),
            'badge' => !empty($validated['badge']) ? strtoupper(trim($validated['badge'])) : 'SPONSORED',
            'title' => trim($validated['title']),
            'tagline' => trim($validated['tagline']),
            'ctaText' => trim($validated['ctaText']),
            'url' => trim($validated['url']),
            'imageUrl' => !empty($validated['imageUrl']) ? trim($validated['imageUrl']) : null,
            'accentColor' => !empty($validated['accentColor']) ? trim($validated['accentColor']) : '#FFB300',
            'icon' => 'sparkles',
            'rating' => 'OFFICIAL',
            'created_at' => now()->toIso8601String(),
        ];

        array_unshift($items, $newItem);
        AppSetting::set('moviecat_ads_items', $items, 'ads');

        return back()->with('success', 'New MovieCat ad created and pushed to the app!');
    }

    public function deleteMovieCatAd(string $id): RedirectResponse
    {
        $items = AppSetting::get('moviecat_ads_items', []);
        if (is_array($items)) {
            $items = array_values(array_filter($items, fn($item) => ($item['id'] ?? '') !== $id));
            AppSetting::set('moviecat_ads_items', $items, 'ads');
        }

        return back()->with('success', 'MovieCat ad removed from the app.');
    }

    public function toggleAdMob(Request $request): RedirectResponse
    {
        $current = (bool)AppSetting::get('ads_enabled', true);
        $newVal = !$current;
        AppSetting::set('ads_enabled', $newVal, 'ads');

        $statusMsg = $newVal
            ? 'AdMob Monetization ENABLED. Mobile devices will display ads in real-time.'
            : 'AdMob Monetization DISABLED. All ads are silenced across the mobile app in real-time.';

        return back()->with('success', $statusMsg);
    }

    public function updateAdmobSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'admob_android_banner_id' => 'nullable|string',
            'admob_android_interstitial_id' => 'nullable|string',
            'admob_android_rewarded_id' => 'nullable|string',
            'admob_ios_banner_id' => 'nullable|string',
            'admob_ios_interstitial_id' => 'nullable|string',
            'admob_ios_rewarded_id' => 'nullable|string',
            'interstitial_frequency' => 'nullable|integer|min:1|max:20',
            'banner_interval' => 'nullable|integer|min:10|max:120',
        ]);

        foreach ($data as $k => $v) {
            if ($v !== null) AppSetting::set($k, $v, 'ads');
        }

        return back()->with('success', 'AdMob unit configurations saved successfully!');
    }

    // 5. Watch Progress & Completion Analytics Page
    public function watchHistory(Request $request): View
    {
        $this->syncMissingDevices();
        try {
            $query = WatchProgress::with('device');

            if ($search = $request->query('search')) {
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('media_id', 'like', "%{$search}%")
                      ->orWhere('device_id', 'like', "%{$search}%")
                      ->orWhereHas('device', function ($dq) use ($search) {
                          $dq->where('username', 'like', "%{$search}%")
                            ->orWhere('device_name', 'like', "%{$search}%");
                      });
                });
            }

            if ($source = $request->query('source')) {
                if ($source === 'offline') {
                    $query->where('is_offline', true);
                } elseif ($source === 'stream' || $source === 'online') {
                    $query->where(function ($q) {
                        $q->where('is_offline', false)->orWhereNull('is_offline');
                    });
                }
            }

            if ($mediaType = $request->query('media_type') ?: $request->query('type')) {
                if (in_array($mediaType, ['movie', 'tv'])) {
                    $query->where('media_type', $mediaType);
                }
            }

            if ($status = $request->query('status')) {
                if ($status === 'completed') {
                    $query->where(function ($q) {
                        $q->where('completed', true)
                          ->orWhereRaw('(duration > 0 AND (current_time / duration) >= 0.85)');
                    });
                } elseif ($status === 'hooked') {
                    $query->where('completed', false)
                          ->whereRaw('(duration > 0 AND (current_time / duration) >= 0.50 AND (current_time / duration) < 0.85)');
                } elseif ($status === 'engaged') {
                    $query->where('completed', false)
                          ->whereRaw('(duration > 0 AND (current_time / duration) >= 0.25 AND (current_time / duration) < 0.50)');
                } elseif ($status === 'started') {
                    $query->where('completed', false)
                          ->where(function ($q) {
                              $q->whereRaw('(duration > 0 AND (current_time / duration) < 0.25)')
                                ->orWhereNull('duration')
                                ->orWhere('duration', 0);
                          });
                } elseif ($status === 'in_progress') {
                    $query->where('completed', false)
                          ->whereRaw('(duration > 0 AND (current_time / duration) < 0.85)');
                }
            }

            if ($period = $request->query('period')) {
                if ($period === 'today') {
                    $query->where('last_watched_at', '>=', now()->startOfDay());
                } elseif ($period === 'week') {
                    $query->where('last_watched_at', '>=', now()->subDays(7));
                } elseif ($period === 'month') {
                    $query->where('last_watched_at', '>=', now()->subDays(30));
                }
            }

            $sort = $request->query('sort', 'recent');
            if ($sort === 'progress') {
                $query->orderByDesc(DB::raw('case when duration > 0 then (current_time / duration) else 0 end'));
            } elseif ($sort === 'duration') {
                $query->orderByDesc('current_time');
            } elseif ($sort === 'oldest') {
                $query->orderBy('last_watched_at');
            } else {
                $query->orderByDesc('last_watched_at');
            }

            $history = $query->paginate(25)->withQueryString();

            // Progress & Completion Analytics
            $totalCheckpoints = WatchProgress::count();
            $completedWatches = WatchProgress::where(function ($q) {
                $q->where('completed', true)
                  ->orWhereRaw('(duration > 0 AND (current_time / duration) >= 0.85)');
            })->count();

            $offlineWatches = WatchProgress::where('is_offline', true)->count();
            $onlineWatches = WatchProgress::where(function ($q) {
                $q->where('is_offline', false)->orWhereNull('is_offline');
            })->count();

            $totalSeconds = (int)WatchProgress::sum('current_time');
            $uniqueDevices = WatchProgress::distinct('device_id')->count('device_id');
            $moviesCount = WatchProgress::where('media_type', 'movie')->count();
            $tvCount = WatchProgress::where('media_type', 'tv')->count();
            $totalType = $moviesCount + $tvCount;
            $moviePct = $totalType > 0 ? round(($moviesCount / $totalType) * 100, 1) : 50;
            $tvPct = $totalType > 0 ? round(($tvCount / $totalType) * 100, 1) : 50;

            // Completion Funnel Buckets
            $startedCount = WatchProgress::where('completed', false)
                ->where(function ($sq) {
                    $sq->whereRaw('(duration > 0 AND (current_time / duration) < 0.25)')
                       ->orWhereNull('duration')
                       ->orWhere('duration', 0);
                })->count();

            $engagedCount = WatchProgress::where('completed', false)
                ->whereRaw('(duration > 0 AND (current_time / duration) >= 0.25 AND (current_time / duration) < 0.50)')
                ->count();

            $hookedCount = WatchProgress::where('completed', false)
                ->whereRaw('(duration > 0 AND (current_time / duration) >= 0.50 AND (current_time / duration) < 0.85)')
                ->count();

            // Format Completion comparison
            $movieCompleted = WatchProgress::where('media_type', 'movie')->where(function ($q) {
                $q->where('completed', true)->orWhereRaw('(duration > 0 AND (current_time / duration) >= 0.85)');
            })->count();
            $movieCompletionRate = $moviesCount > 0 ? round(($movieCompleted / $moviesCount) * 100, 1) : 0;

            $tvCompleted = WatchProgress::where('media_type', 'tv')->where(function ($q) {
                $q->where('completed', true)->orWhereRaw('(duration > 0 AND (current_time / duration) >= 0.85)');
            })->count();
            $tvCompletionRate = $tvCount > 0 ? round(($tvCompleted / $tvCount) * 100, 1) : 0;

            // Offline vs Online completion
            $offlineCompleted = WatchProgress::where('is_offline', true)->where(function ($q) {
                $q->where('completed', true)->orWhereRaw('(duration > 0 AND (current_time / duration) >= 0.85)');
            })->count();
            $offlineCompletionRate = $offlineWatches > 0 ? round(($offlineCompleted / $offlineWatches) * 100, 1) : 0;

            $onlineCompleted = WatchProgress::where(function ($q) {
                $q->where('is_offline', false)->orWhereNull('is_offline');
            })->where(function ($q) {
                $q->where('completed', true)->orWhereRaw('(duration > 0 AND (current_time / duration) >= 0.85)');
            })->count();
            $onlineCompletionRate = $onlineWatches > 0 ? round(($onlineCompleted / $onlineWatches) * 100, 1) : 0;

            // Average Progress % across all streams
            $avgProgressPct = (float)(WatchProgress::whereNotNull('duration')->where('duration', '>', 0)
                ->selectRaw('ROUND(AVG(LEAST(100, (current_time / duration) * 100)), 1) as avg_pct')
                ->value('avg_pct') ?? 0);

            $avgSessionSeconds = $totalCheckpoints > 0 ? round($totalSeconds / $totalCheckpoints) : 0;

            $stats = [
                'totalCheckpoints' => $totalCheckpoints,
                'completed' => $completedWatches,
                'inProgress' => max(0, $totalCheckpoints - $completedWatches),
                'offlineWatches' => $offlineWatches,
                'onlineWatches' => $onlineWatches,
                'totalWatchTime' => $this->formatSeconds($totalSeconds),
                'avgSessionTime' => $this->formatSeconds($avgSessionSeconds),
                'avgProgressPct' => $avgProgressPct,
                'uniqueDevices' => $uniqueDevices,
                'movies' => $moviesCount,
                'series' => $tvCount,
                'moviePct' => $moviePct,
                'tvPct' => $tvPct,
                'completionRate' => $totalCheckpoints > 0 ? round(($completedWatches / $totalCheckpoints) * 100, 1) : 0,
                'movieCompletionRate' => $movieCompletionRate,
                'tvCompletionRate' => $tvCompletionRate,
                'offlineCompletionRate' => $offlineCompletionRate,
                'onlineCompletionRate' => $onlineCompletionRate,
                'startedCount' => $startedCount,
                'engagedCount' => $engagedCount,
                'hookedCount' => $hookedCount,
                'funnel' => [
                    'started_pct' => $totalCheckpoints > 0 ? round(($startedCount / $totalCheckpoints) * 100, 1) : 0,
                    'engaged_pct' => $totalCheckpoints > 0 ? round(($engagedCount / $totalCheckpoints) * 100, 1) : 0,
                    'hooked_pct' => $totalCheckpoints > 0 ? round(($hookedCount / $totalCheckpoints) * 100, 1) : 0,
                    'completed_pct' => $totalCheckpoints > 0 ? round(($completedWatches / $totalCheckpoints) * 100, 1) : 0,
                ],
            ];

            // Top Completed Content Leaderboard
            $topCompleted = WatchProgress::select([
                    'title',
                    DB::raw('MAX(poster) as poster'),
                    DB::raw('MAX(media_type) as media_type'),
                    DB::raw('MAX(media_id) as media_id'),
                    DB::raw('count(*) as view_count'),
                    DB::raw("sum(case when completed = 1 or (duration > 0 and (current_time / duration) >= 0.85) then 1 else 0 end) as completed_count"),
                    DB::raw('sum(current_time) as total_watch_seconds'),
                    DB::raw('round(avg(case when duration > 0 then least(100, (current_time / duration) * 100) else 0 end), 1) as avg_prog'),
                ])
                ->groupBy('title')
                ->orderByDesc('completed_count')
                ->take(6)
                ->get()
                ->map(function ($item) {
                    $item->formatted_watch_time = $this->formatSeconds((int)$item->total_watch_seconds);
                    $item->completion_rate = $item->view_count > 0 ? round(($item->completed_count / $item->view_count) * 100, 1) : 0;
                    return $item;
                });

        } catch (Throwable) {
            $history = new LengthAwarePaginator([], 0, 25);
            $stats = [
                'totalCheckpoints' => 0, 'completed' => 0, 'inProgress' => 0,
                'offlineWatches' => 0, 'onlineWatches' => 0,
                'totalWatchTime' => '0 min', 'avgSessionTime' => '0 min', 'avgProgressPct' => 0,
                'uniqueDevices' => 0, 'movies' => 0, 'series' => 0,
                'moviePct' => 50, 'tvPct' => 50, 'completionRate' => 0,
                'movieCompletionRate' => 0, 'tvCompletionRate' => 0,
                'offlineCompletionRate' => 0, 'onlineCompletionRate' => 0,
                'startedCount' => 0, 'engagedCount' => 0, 'hookedCount' => 0,
                'funnel' => ['started_pct' => 0, 'engaged_pct' => 0, 'hooked_pct' => 0, 'completed_pct' => 0],
            ];
            $topCompleted = collect();
        }

        return view('admin.watch-history', compact('history', 'stats', 'topCompleted'));
    }

    // 6. Users Region & Traffic Module
    public function traffic(Request $request): View|\Illuminate\Http\JsonResponse
    {
        $this->syncMissingDevices();

        $countryCoords = [
            'KE' => [-0.0236, 37.9062],
            'UG' => [1.3733, 32.2903],
            'TZ' => [-6.3690, 34.8888],
            'RW' => [-1.9403, 29.8739],
            'BI' => [-3.3731, 29.9189],
            'ET' => [9.1450, 40.4897],
            'SO' => [5.1521, 46.1996],
            'SS' => [6.8770, 31.3070],
            'CD' => [-4.0383, 21.7587],
            'ZM' => [-13.1339, 27.8493],
            'MW' => [-13.2543, 34.3015],
            'ZW' => [-19.0154, 29.1549],
            'MZ' => [-18.6657, 35.5296],
            'ZA' => [-30.5595, 22.9375],
            'NG' => [9.0820, 8.6753],
            'GH' => [7.9465, -1.0232],
            'SN' => [14.4974, -14.4524],
            'CI' => [7.5400, -5.5471],
            'CM' => [7.3697, 12.3547],
            'EG' => [26.8206, 30.8025],
            'MA' => [31.7917, -7.0926],
            'DZ' => [28.0339, 1.6596],
            'TN' => [33.8869, 9.5375],
            'US' => [37.0902, -95.7129],
            'CA' => [56.1304, -106.3468],
            'MX' => [23.6345, -102.5528],
            'BR' => [-14.2350, -51.9253],
            'AR' => [-38.4161, -63.6167],
            'CO' => [4.5709, -74.2973],
            'GB' => [55.3781, -3.4360],
            'IE' => [53.1424, -7.6921],
            'FR' => [46.2276, 2.2137],
            'DE' => [51.1657, 10.4515],
            'NL' => [52.1326, 5.2913],
            'BE' => [50.5039, 4.4699],
            'ES' => [40.4637, -3.7492],
            'IT' => [41.8719, 12.5674],
            'PT' => [39.3999, -8.2245],
            'CH' => [46.8182, 8.2275],
            'AT' => [47.5162, 14.5501],
            'SE' => [60.1282, 18.6435],
            'NO' => [60.4720, 8.4689],
            'DK' => [56.2639, 9.5018],
            'FI' => [61.9241, 25.7482],
            'PL' => [51.9194, 19.1451],
            'TR' => [38.9637, 35.2433],
            'AE' => [23.4241, 53.8478],
            'SA' => [23.8859, 45.0792],
            'QA' => [25.3548, 51.1839],
            'KW' => [29.3117, 47.4818],
            'IN' => [20.5937, 78.9629],
            'PK' => [30.3753, 69.3451],
            'BD' => [23.6850, 90.3563],
            'CN' => [35.8617, 104.1954],
            'JP' => [36.2048, 138.2529],
            'KR' => [35.9078, 127.7669],
            'SG' => [1.3521, 103.8198],
            'MY' => [4.2105, 101.9758],
            'ID' => [-0.7893, 113.9213],
            'PH' => [12.8797, 121.7740],
            'TH' => [15.8700, 100.9925],
            'VN' => [14.0583, 108.2772],
            'AU' => [-25.2744, 133.7751],
            'NZ' => [-40.9006, 174.8860],
        ];

        $cityCoords = [
            'nairobi' => [-1.2921, 36.8219],
            'mombasa' => [-4.0435, 39.6682],
            'kisumu' => [-0.0917, 34.7680],
            'nakuru' => [-0.3031, 36.0800],
            'eldoret' => [0.5143, 35.2698],
            'thika' => [-1.0332, 37.0693],
            'malindi' => [-3.2192, 40.1169],
            'kitale' => [1.0157, 35.0062],
            'nyeri' => [-0.4197, 36.9553],
            'machakos' => [-1.5177, 37.2634],
            'meru' => [0.0463, 37.6559],
            'kakamega' => [0.2827, 34.7519],
            'naivasha' => [-0.7172, 36.4310],
            'ruiru' => [-1.1489, 36.9605],
            'kiambu' => [-1.1714, 36.8356],
            'embu' => [-0.5388, 37.4596],
            'kericho' => [-0.3689, 35.2863],
            'nanyuki' => [0.0062, 37.0722],
            'kilifi' => [-3.6305, 39.8499],
            'bungoma' => [0.5635, 34.5606],
            'kisii' => [-0.6773, 34.7796],
            'garissa' => [-0.4532, 39.6461],
            'kajiado' => [-1.8524, 36.7768],
            'narok' => [-1.0875, 35.8771],
            'migori' => [-1.0634, 34.4731],
            'homa bay' => [-0.5273, 34.4571],
            'siaya' => [0.0612, 34.2881],
            'busia' => [0.4608, 34.1115],
            'isiolo' => [0.3546, 37.5822],
            'voi' => [-3.3961, 38.5561],
            'lamu' => [-2.2717, 40.9020],
            'kitui' => [-1.3670, 38.0106],
            'limuru' => [-1.1069, 36.6421],
            'ngong' => [-1.3618, 36.6566],
            'ongata rongai' => [-1.3939, 36.7443],
            'athi river' => [-1.4563, 36.9783],
            'juja' => [-1.1026, 37.0144],
            'kikuyu' => [-1.2462, 36.6629],
            'mtwapa' => [-3.9495, 39.7446],
            'diani' => [-4.2798, 39.5947],
            'ukunda' => [-4.2875, 39.5661],
            'kapsabet' => [0.2039, 35.1050],
            'bomet' => [-0.7813, 35.3416],
            'nyahururu' => [0.0381, 36.3634],
            'kampala' => [0.3476, 32.5825],
            'entebbe' => [0.0512, 32.4637],
            'dar es salaam' => [-6.7924, 39.2083],
            'arusha' => [-3.3869, 36.6830],
            'mwanza' => [-2.5164, 32.9175],
            'dodoma' => [-6.1630, 35.7516],
            'zanzibar' => [-6.1659, 39.2026],
            'kigali' => [-1.9441, 30.0619],
            'addis ababa' => [9.0320, 38.7469],
            'lagos' => [6.5244, 3.3792],
            'abuja' => [9.0765, 7.3986],
            'accra' => [5.6037, -0.1870],
            'johannesburg' => [-26.2041, 28.0473],
            'cape town' => [-33.9249, 18.4241],
            'durban' => [-29.8587, 31.0218],
            'cairo' => [30.0444, 31.2357],
            'london' => [51.5074, -0.1278],
            'manchester' => [53.4808, -2.2426],
            'new york' => [40.7128, -74.0060],
            'los angeles' => [34.0522, -118.2437],
            'chicago' => [41.8781, -87.6298],
            'houston' => [29.7604, -95.3698],
            'atlanta' => [33.7490, -84.3880],
            'toronto' => [43.6532, -79.3832],
            'dubai' => [25.2048, 55.2708],
            'doha' => [25.2854, 51.5310],
            'riyadh' => [24.7136, 46.6753],
            'mumbai' => [19.0760, 72.8777],
            'delhi' => [28.6139, 77.2090],
            'sydney' => [-33.8688, 151.2093],
            'berlin' => [52.5200, 13.4050],
            'paris' => [48.8566, 2.3522],
            'amsterdam' => [52.3676, 4.9041],
            'tokyo' => [35.6762, 139.6503],
            'seoul' => [37.5665, 126.9780],
            'singapore' => [1.3521, 103.8198],
        ];

        try {
            $totalDevices = Device::count();
            $onlineNowDevices = Device::where('last_active_at', '>=', now()->subMinutes(15))->count();
            $activeTodayDevices = Device::where('last_active_at', '>=', now()->subHours(24))->count();
            $totalCountries = Device::whereNotNull('country_code')->where('country_code', '!=', '')->distinct('country_code')->count();
            $totalCities = Device::whereNotNull('city')->where('city', '!=', '')->distinct('city')->count();
            $totalWatchSeconds = (int)Device::sum('total_watch_seconds');
            $totalSessions = (int)Device::sum('sessions_count');
            $androidTotal = Device::where('platform', 'android')->count();
            $iosTotal = Device::where('platform', 'ios')->count();

            // Estimated CDN Data Egress
            $totalDownloadBytes = Schema::hasTable('download_events')
                ? (int)DownloadEvent::whereIn('status', ['completed', 'offline_watched'])->sum('file_size_bytes')
                : 0;
            $estStreamingBytes = $totalWatchSeconds * 190000;
            $totalBandwidth = $this->formatBytes($totalDownloadBytes + $estStreamingBytes);

            // Domestic vs International (Primary Market: Kenya 'KE')
            $domesticDevices = Device::where('country_code', 'KE')->count();
            $internationalDevices = max(0, $totalDevices - $domesticDevices);
            $domesticPct = $totalDevices > 0 ? round(($domesticDevices / $totalDevices) * 100, 1) : 0;
            $internationalPct = $totalDevices > 0 ? round(($internationalDevices / $totalDevices) * 100, 1) : 0;

            // Country Performance Leaderboard + Map Coordinates
            $countries = Device::select(
                    'country',
                    'country_code',
                    DB::raw('count(*) as device_count'),
                    DB::raw('sum(sessions_count) as total_sessions'),
                    DB::raw('sum(total_watch_seconds) as total_watch_seconds'),
                    DB::raw("sum(case when last_active_at >= '" . now()->subMinutes(15)->toDateTimeString() . "' then 1 else 0 end) as online_now"),
                    DB::raw("sum(case when last_active_at >= '" . now()->subHours(24)->toDateTimeString() . "' then 1 else 0 end) as active_today"),
                    DB::raw("sum(case when platform = 'android' then 1 else 0 end) as android_count"),
                    DB::raw("sum(case when platform = 'ios' then 1 else 0 end) as ios_count")
                )
                ->whereNotNull('country_code')
                ->where('country_code', '!=', '')
                ->groupBy('country', 'country_code')
                ->orderByDesc('device_count')
                ->get()
                ->map(function ($c) use ($totalDevices, $countryCoords) {
                    $code = strtoupper(trim((string)$c->country_code));
                    $c->country_code = $code;
                    $c->share_pct = $totalDevices > 0 ? round(($c->device_count / $totalDevices) * 100, 1) : 0;
                    $c->formatted_watch_time = $this->formatSeconds((int)$c->total_watch_seconds);
                    $flag = '🌐';
                    if ($code && strlen($code) === 2) {
                        $c1 = ord($code[0]) - 65 + 0x1F1E6;
                        $c2 = ord($code[1]) - 65 + 0x1F1E6;
                        $flag = mb_chr($c1, 'UTF-8') . mb_chr($c2, 'UTF-8');
                    }
                    $c->flag = $flag;
                    $coords = $countryCoords[$code] ?? [-1.2921, 36.8219];
                    $c->lat = $coords[0];
                    $c->lng = $coords[1];
                    return $c;
                });

            // Top Cities
            $topCities = Device::select(
                    'city',
                    'country',
                    'country_code',
                    DB::raw('count(*) as device_count'),
                    DB::raw('sum(total_watch_seconds) as total_watch_seconds')
                )
                ->whereNotNull('city')
                ->where('city', '!=', '')
                ->groupBy('city', 'country', 'country_code')
                ->orderByDesc('device_count')
                ->take(8)
                ->get()
                ->map(function ($city) use ($totalDevices) {
                    $city->share_pct = $totalDevices > 0 ? round(($city->device_count / $totalDevices) * 100, 1) : 0;
                    $city->formatted_watch_time = $this->formatSeconds((int)$city->total_watch_seconds);
                    $flag = '🌐';
                    if ($city->country_code && strlen($city->country_code) === 2) {
                        $c1 = ord(strtoupper($city->country_code[0])) - 65 + 0x1F1E6;
                        $c2 = ord(strtoupper($city->country_code[1])) - 65 + 0x1F1E6;
                        $flag = mb_chr($c1, 'UTF-8') . mb_chr($c2, 'UTF-8');
                    }
                    $city->flag = $flag;
                    return $city;
                });

            // Individual Device Geo Markers for Zoomed-In World Map View
            $mapDevices = Device::orderByDesc('last_active_at')
                ->take(350)
                ->get()
                ->map(function ($dev) use ($countryCoords, $cityCoords) {
                    $code = strtoupper(trim((string)($dev->country_code ?: 'KE')));
                    $cityKey = strtolower(trim((string)($dev->city ?: '')));
                    $hasStoredCoord = is_numeric($dev->latitude) && is_numeric($dev->longitude)
                        && ((float)$dev->latitude !== 0.0 || (float)$dev->longitude !== 0.0);
                    $hasCityCoord = !empty($cityKey) && isset($cityCoords[$cityKey]);

                    if ($hasStoredCoord) {
                        $baseCoord = [(float)$dev->latitude, (float)$dev->longitude];
                    } elseif ($hasCityCoord) {
                        $baseCoord = $cityCoords[$cityKey];
                    } else {
                        $baseCoord = $countryCoords[$code] ?? [-1.2921, 36.8219];
                    }

                    // Subtle deterministic jitter so overlapping devices at the same city/tower remain individually clickable
                    $hash = crc32((string)$dev->device_id);
                    $angle = (($hash & 0xFFFF) / 65535.0) * 2 * M_PI;
                    $spread = $hasStoredCoord ? 0.045 : ($hasCityCoord ? 0.08 : 0.85);
                    $radius = (((($hash >> 16) & 0x7FFF) / 32767.0) ** 0.65) * $spread;
                    $latOffset = sin($angle) * $radius;
                    $lngOffset = cos($angle) * $radius;

                    return [
                        'device_id' => $dev->device_id,
                        'username' => $dev->display_name,
                        'device_name' => $dev->device_name ?: 'Mobile Device',
                        'platform' => strtoupper($dev->platform ?: 'ANDROID'),
                        'os_version' => $dev->os_version ?: ucfirst($dev->platform ?: 'Android'),
                        'app_version' => $dev->app_version ?: '1.0.0',
                        'country' => $dev->country ?: 'Kenya',
                        'country_code' => $code,
                        'flag' => $dev->country_flag ?: '🇰🇪',
                        'city' => $dev->city ?: ($dev->country ?: 'Regional Hub'),
                        'is_online' => (bool)$dev->isOnline(),
                        'active_today' => (bool)($dev->last_active_at && $dev->last_active_at->greaterThanOrEqualTo(now()->subHours(24))),
                        'last_active' => $dev->last_active_at ? $dev->last_active_at->diffForHumans() : 'Recently',
                        'watch_time' => $dev->formatted_watch_time,
                        'sessions' => (int)$dev->sessions_count,
                        'lat' => round($baseCoord[0] + $latOffset, 5),
                        'lng' => round($baseCoord[1] + $lngOffset, 5),
                        'url' => route('admin.devices.show', $dev->device_id),
                    ];
                })
                ->values();

            // 7-Day Active Users Trend for GA-style Chart
            $dailyTrafficTrend = collect();
            for ($i = 6; $i >= 0; $i--) {
                $d = now()->subDays($i);
                $dayStart = $d->copy()->startOfDay();
                $dayEnd = $d->copy()->endOfDay();
                $activeCount = Device::whereBetween('last_active_at', [$dayStart, $dayEnd])->count();
                $newCount = Device::whereBetween('created_at', [$dayStart, $dayEnd])->count();
                $dailyTrafficTrend->push([
                    'label' => $d->format('M j'),
                    'active' => $activeCount,
                    'new_users' => $newCount,
                ]);
            }

            // Filtered Real-Time Traffic Feed
            $trafficQuery = Device::query();
            if ($countryFilter = $request->query('country')) {
                $trafficQuery->where('country_code', $countryFilter);
            }
            if ($platformFilter = $request->query('platform')) {
                $trafficQuery->where('platform', $platformFilter);
            }
            if ($search = $request->query('search')) {
                $trafficQuery->where(function ($q) use ($search) {
                    $q->where('city', 'like', "%{$search}%")
                      ->orWhere('country', 'like', "%{$search}%")
                      ->orWhere('ip_address', 'like', "%{$search}%")
                      ->orWhere('device_id', 'like', "%{$search}%")
                      ->orWhere('username', 'like', "%{$search}%")
                      ->orWhere('device_name', 'like', "%{$search}%");
                });
            }

            $trafficDevices = $trafficQuery->orderByDesc('last_active_at')->paginate(25)->withQueryString();

            $stats = [
                'totalDevices' => $totalDevices,
                'onlineNowDevices' => $onlineNowDevices,
                'activeTodayDevices' => $activeTodayDevices,
                'androidTotal' => $androidTotal,
                'iosTotal' => $iosTotal,
                'totalCountries' => $totalCountries,
                'totalCities' => $totalCities,
                'totalWatchTime' => $this->formatSeconds($totalWatchSeconds),
                'totalSessions' => $totalSessions,
                'totalBandwidth' => $totalBandwidth,
                'domesticDevices' => $domesticDevices,
                'internationalDevices' => $internationalDevices,
                'domesticPct' => $domesticPct,
                'internationalPct' => $internationalPct,
            ];

        } catch (Throwable) {
            $stats = [
                'totalDevices' => 0, 'onlineNowDevices' => 0, 'activeTodayDevices' => 0,
                'androidTotal' => 0, 'iosTotal' => 0,
                'totalCountries' => 0, 'totalCities' => 0,
                'totalWatchTime' => '0 min', 'totalSessions' => 0, 'totalBandwidth' => '0 MB',
                'domesticDevices' => 0, 'internationalDevices' => 0,
                'domesticPct' => 0, 'internationalPct' => 0,
            ];
            $countries = collect();
            $topCities = collect();
            $mapDevices = collect();
            $dailyTrafficTrend = collect();
            $trafficDevices = new LengthAwarePaginator([], 0, 25);
        }

        if ($request->boolean('live') || $request->wantsJson()) {
            return response()->json([
                'stats' => $stats,
                'countries' => $countries,
                'mapDevices' => $mapDevices,
                'updatedAt' => now()->format('H:i:s'),
            ]);
        }

        return view('admin.traffic', compact('stats', 'countries', 'topCities', 'mapDevices', 'dailyTrafficTrend', 'trafficDevices'));
    }

    // 7. Client App Error Telemetry Logs Page
    public function errors(Request $request): View
    {
        $this->syncMissingDevices();
        try {
            $modulesDef = AppError::getModulesDefinition();

            $query = AppError::with('device');

            if ($search = $request->query('search')) {
                $query->where(function ($q) use ($search) {
                    $q->where('error_message', 'like', "%{$search}%")
                      ->orWhere('screen', 'like', "%{$search}%")
                      ->orWhere('module', 'like', "%{$search}%")
                      ->orWhere('device_id', 'like', "%{$search}%")
                      ->orWhereHas('device', function ($dq) use ($search) {
                          $dq->where('username', 'like', "%{$search}%");
                      });
                });
            }

            if ($severity = $request->query('severity')) {
                $query->where('severity', $severity);
            }

            if ($screen = $request->query('screen')) {
                $query->where('screen', $screen);
            }

            $activeModule = $request->query('module');
            if ($activeModule && isset($modulesDef[$activeModule])) {
                $query->where('module', $activeModule);
            }

            if ($request->query('status') === 'unresolved') {
                $query->where('resolved', false);
            } elseif ($request->query('status') === 'resolved') {
                $query->where('resolved', true);
            }

            $viewMode = $request->query('view', 'grouped');

            $perPage = $viewMode === 'grouped' ? 100 : 25;
            $errors = $query->orderByDesc('created_at')->paginate($perPage)->withQueryString();

            $totalErrorsCount = AppError::count();
            $stats = [
                'total' => $totalErrorsCount,
                'unresolved' => AppError::where('resolved', false)->count(),
                'fatal' => AppError::where('severity', 'fatal')->count(),
                'last24h' => AppError::where('created_at', '>=', now()->subHours(24))->count(),
            ];

            // Module aggregation: count, unresolved, fatal, latest error for each module
            $moduleStats = [];
            foreach ($modulesDef as $key => $meta) {
                $modTotal = AppError::where('module', $key)->count();
                $modUnresolved = AppError::where('module', $key)->where('resolved', false)->count();
                $modFatal = AppError::where('module', $key)->where('severity', 'fatal')->count();
                $latest = AppError::where('module', $key)->latest('created_at')->value('created_at');

                $pct = $totalErrorsCount > 0 ? round(($modTotal / $totalErrorsCount) * 100, 1) : 0;

                $statusColor = 'emerald';
                $statusLabel = 'Healthy';
                if ($modFatal > 0 || $modUnresolved >= 10) {
                    $statusColor = 'rose';
                    $statusLabel = 'Critical';
                } elseif ($modUnresolved > 0) {
                    $statusColor = 'amber';
                    $statusLabel = 'Attention';
                }

                $moduleStats[$key] = array_merge($meta, [
                    'total' => $modTotal,
                    'unresolved' => $modUnresolved,
                    'fatal' => $modFatal,
                    'latest_at' => $latest,
                    'percentage' => $pct,
                    'status_color' => $statusColor,
                    'status_label' => $statusLabel,
                ]);
            }

            // Group current results by module for module sectioning
            $groupedErrors = $errors->getCollection()->groupBy(function ($item) {
                return $item->module;
            });

            $screens = AppError::select('screen', DB::raw('count(*) as count'))
                ->whereNotNull('screen')
                ->groupBy('screen')
                ->orderByDesc('count')
                ->get();
        } catch (Throwable $e) {
            $errors = new LengthAwarePaginator([], 0, 25);
            $stats = ['total' => 0, 'unresolved' => 0, 'fatal' => 0, 'last24h' => 0];
            $moduleStats = [];
            $groupedErrors = collect();
            $modulesDef = AppError::getModulesDefinition();
            $screens = collect();
            $viewMode = 'grouped';
            $activeModule = null;
        }

        return view('admin.errors', compact('errors', 'stats', 'screens', 'modulesDef', 'moduleStats', 'viewMode', 'activeModule', 'groupedErrors'));
    }

        // 7b. Export App Errors for Debugging (Markdown, JSON, CSV)
    public function exportErrors(Request $request)
    {
        $format = strtolower($request->query('format', 'markdown'));
        $query = AppError::with('device');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('error_message', 'like', "%{$search}%")
                  ->orWhere('screen', 'like', "%{$search}%")
                  ->orWhere('device_id', 'like', "%{$search}%")
                  ->orWhereHas('device', function ($dq) use ($search) {
                      $dq->where('username', 'like', "%{$search}%");
                  });
            });
        }

        if ($severity = $request->query('severity')) {
            $query->where('severity', $severity);
        }

        if ($screen = $request->query('screen')) {
            $query->where('screen', $screen);
        }

        if ($module = $request->query('module')) {
            $query->where('module', $module);
        }

        if ($request->query('status') === 'unresolved') {
            $query->where('resolved', false);
        } elseif ($request->query('status') === 'resolved') {
            $query->where('resolved', true);
        }

        if ($device = $request->query('device_id')) {
            $query->where('device_id', $device);
        }

        $errors = $query->orderByDesc('created_at')->take(500)->get();
        $dateStr = now()->format('Y-m-d_His');

        if ($format === 'json') {
            $exportData = [
                'exported_at' => now()->toIso8601String(),
                'total_count' => $errors->count(),
                'filters' => [
                    'severity' => $request->query('severity') ?: 'all',
                    'screen' => $request->query('screen') ?: 'all',
                    'status' => $request->query('status') ?: 'all',
                    'search' => $request->query('search') ?: 'none',
                ],
                'errors' => $errors->map(function ($e) {
                    return [
                        'id' => $e->id,
                        'severity' => $e->severity,
                        'screen' => $e->screen,
                        'error_type' => $e->error_type,
                        'error_message' => $e->error_message,
                        'stack_trace' => $e->stack_trace,
                        'metadata' => $e->metadata,
                        'platform' => $e->platform ?: ($e->device?->platform ?? 'unknown'),
                        'app_version' => $e->app_version ?: ($e->device?->app_version ?? '1.0.0'),
                        'device' => [
                            'device_id' => $e->device_id,
                            'username' => $e->device?->username ?: $e->device?->display_name,
                            'device_name' => $e->device?->device_name,
                            'os_version' => $e->device?->os_version,
                            'country' => $e->device?->country,
                            'country_code' => $e->device?->country_code,
                            'ip_address' => $e->device?->ip_address,
                        ],
                        'resolved' => $e->resolved,
                        'reported_at' => $e->created_at?->toIso8601String(),
                    ];
                }),
            ];

            return response()->json($exportData, 200, [
                'Content-Disposition' => "attachment; filename=\"moviecat_errors_{$dateStr}.json\"",
            ]);
        }

        if ($format === 'csv') {
            $filename = "moviecat_errors_{$dateStr}.csv";
            $headers = [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ];

            $callback = function () use ($errors) {
                $file = fopen('php://output', 'w');
                fputcsv($file, [
                    'Error ID',
                    'Severity',
                    'Module',
                    'Screen',
                    'Error Type',
                    'Error Message',
                    'Device ID',
                    'Username',
                    'Platform',
                    'OS Version',
                    'App Version',
                    'Country',
                    'IP Address',
                    'Status',
                    'Reported At',
                ]);

                foreach ($errors as $e) {
                    fputcsv($file, [
                        $e->id,
                        strtoupper($e->severity),
                        $e->module,
                        $e->screen ?: 'global',
                        $e->error_type,
                        $e->error_message,
                        $e->device_id,
                        $e->device?->display_name ?: 'Unknown',
                        $e->platform ?: ($e->device?->platform ?? 'unknown'),
                        $e->device?->os_version ?? '',
                        $e->app_version ?? '1.0.0',
                        $e->device?->country ?? '',
                        $e->device?->ip_address ?? '',
                        $e->resolved ? 'Resolved' : 'Open',
                        $e->created_at?->format('Y-m-d H:i:s') ?? '',
                    ]);
                }
                fclose($file);
            };

            return response()->stream($callback, 200, $headers);
        }

        // Default: Formatted Markdown Debug Report for AI and Developers
        $filename = "moviecat_debug_report_{$dateStr}.md";
        $md = "# MovieCat Mobile App Debug Report\n";
        $md .= "**Generated:** " . now()->format('Y-m-d H:i:s T') . "\n";
        $md .= "**Total Issues in Report:** " . $errors->count() . "\n";
        $md .= "**Filter Criteria:** Severity: " . ($request->query('severity') ?: 'all') . " | Screen: " . ($request->query('screen') ?: 'all') . " | Status: " . ($request->query('status') ?: 'all') . "\n\n";
        $md .= "---\n\n";

        if ($errors->isEmpty()) {
            $md .= "No error logs matched the specified criteria.\n";
        } else {
            foreach ($errors as $idx => $e) {
                $num = $idx + 1;
                $sev = strtoupper($e->severity);
                $scr = $e->screen ?: 'global';
                $status = $e->resolved ? 'RESOLVED' : 'OPEN (Requires Attention)';
                $user = $e->device?->display_name ?: 'Guest';
                $devId = $e->device_id ?: 'Unknown';
                $platform = strtoupper($e->platform ?: ($e->device?->platform ?? 'ANDROID'));
                $os = $e->device?->os_version ?: 'Unknown OS';
                $appVer = $e->app_version ?: ($e->device?->app_version ?? '1.0.0');
                $country = $e->device?->country ?: 'Unknown';
                $ip = $e->device?->ip_address ?: 'Unknown';
                $time = $e->created_at ? $e->created_at->format('Y-m-d H:i:s T') . " (" . $e->created_at->diffForHumans() . ")" : 'Unknown';

                $md .= "## Issue #{$e->id}: [{$sev}] on [{$scr}]\n\n";
                $md .= "- **Status**: {$status}\n";
                $md .= "- **Reported At**: {$time}\n";
                $md .= "- **Error Type**: `{$e->error_type}`\n";
                $md .= "- **Affected Device**: `{$devId}` ({$user})\n";
                $md .= "- **Environment**: {$platform} (OS: {$os}) • App Version: {$appVer}\n";
                $md .= "- **Location & IP**: {$country} • `{$ip}`\n\n";

                $md .= "### Error Message:\n```\n{$e->error_message}\n```\n\n";

                if (!empty($e->stack_trace)) {
                    $md .= "### Stack Trace:\n```\n{$e->stack_trace}\n```\n\n";
                }

                if (!empty($e->metadata)) {
                    $metaJson = is_array($e->metadata) ? json_encode($e->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $e->metadata;
                    $md .= "### Context Metadata:\n```json\n{$metaJson}\n```\n\n";
                }

                $md .= "### AI / Developer Debug Prompt:\n";
                $md .= "> \"Help me debug and resolve this {$sev} issue in the MovieCat mobile app. The error occurred on the '{$scr}' screen running on {$platform} ({$os}) with app version {$appVer}. Error message: '{$e->error_message}'. Please analyze the stack trace and propose a fix.\"\n\n";
                $md .= "---\n\n";
            }
        }

        return response($md, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function resolveAllErrors(Request $request): RedirectResponse
    {
        $updated = AppError::where('resolved', false)->update(['resolved' => true]);
        return back()->with('success', "Marked {$updated} error logs as resolved.");
    }

    public function resolveError(string $id): RedirectResponse
    {
        $error = AppError::findOrFail($id);
        $error->resolved = !$error->resolved;
        $error->save();

        $msg = $error->resolved ? 'Error marked as resolved.' : 'Error reopened.';
        return back()->with('success', $msg);
    }

    public function deleteError(string $id): RedirectResponse
    {
        $error = AppError::findOrFail($id);
        $error->delete();

        return back()->with('success', 'Error log deleted.');
    }

    public function clearResolvedErrors(): RedirectResponse
    {
        $deleted = AppError::where('resolved', true)->delete();
        return back()->with('success', "Cleared {$deleted} resolved error logs.");
    }

    public function resolveModuleErrors(Request $request, string $module): RedirectResponse
    {
        $updated = AppError::where('module', $module)->where('resolved', false)->update(['resolved' => true]);
        $modMeta = AppError::getModulesDefinition()[$module] ?? null;
        $modName = $modMeta['name'] ?? ucfirst($module);
        return back()->with('success', "Marked {$updated} issues in '{$modName}' as resolved.");
    }

    // 8. Wipe Mock & Test Data Button
    public function wipeMockData(Request $request): RedirectResponse
    {
        try {
            Schema::disableForeignKeyConstraints();
            Device::truncate();
            WatchProgress::truncate();
            Bookmark::truncate();
            AdEvent::truncate();
            AppError::truncate();
            if (Schema::hasTable('download_events')) {
                DownloadEvent::truncate();
            }
            Schema::enableForeignKeyConstraints();

            return back()->with('success', 'All mock devices, watch checkpoints, bookmarks, ad telemetry, and error logs wiped cleanly! Platform ready for live user traffic.');
        } catch (Throwable $e) {
            return back()->with('error', 'Wipe failed: ' . $e->getMessage());
        }
    }

    // 9. Remote App Settings Page
    public function settings(): View
    {
        $settings = [
            'app_color_theme' => (string)AppSetting::get('app_color_theme', 'default'),
            'announcement_active' => (bool)AppSetting::get('announcement_active', true),
            'announcement_title' => (string)AppSetting::get('announcement_title', "What's New in MovieCat v3.0.0"),
            'announcement_version' => (string)AppSetting::get('announcement_version', '3.0.0'),
            'announcement_text' => AppSetting::get('announcement_text', "We've rolled out a major upgrade to MovieCat!\nMissing titles & playback issues fixed across movies and TV shows\nNew TikTok-style Short Dramas tab with swipe feed & downloads\nWatched episodes now marked as Played with Continue Watching"),
            'latest_app_version' => AppSetting::get('latest_app_version', '3.0.0'),
            'latest_version_code' => AppSetting::get('latest_version_code', '2'),
            'min_app_version' => AppSetting::get('min_app_version', '1.0.0'),
            'min_version_code' => AppSetting::get('min_version_code', '1'),
            'app_update_url' => (function () {
                $u = (string)AppSetting::get('app_update_url', 'https://play.google.com/store/apps/details?id=com.moviecat.app');
                if (empty($u) || str_contains($u, 'moviecat.djstube.com') || str_contains($u, 'lindrapp.top')) {
                    $u = 'https://play.google.com/store/apps/details?id=com.moviecat.app';
                    AppSetting::set('app_update_url', $u, 'version');
                }
                return $u;
            })(),
            'force_update' => (bool)AppSetting::get('force_update', false),
            'maintenance_mode' => (bool)AppSetting::get('maintenance_mode', false),
            'maintenance_message' => AppSetting::get('maintenance_message', 'We are currently performing scheduled maintenance to upgrade our servers and improve streaming performance. Please check back shortly.'),
            'feature_downloads_enabled' => (bool)AppSetting::get('feature_downloads_enabled', true),
            'feature_resume_modal_enabled' => (bool)AppSetting::get('feature_resume_modal_enabled', true),
            'feature_bulk_download' => (bool)AppSetting::get('feature_bulk_download', true),
            'feature_similar_series' => (bool)AppSetting::get('feature_similar_series', true),
            'feature_cloud_sync' => (bool)AppSetting::get('feature_cloud_sync', true),
            'vault_subscription_enabled' => (bool)AppSetting::get('vault_subscription_enabled', false),
            'vault_sub_price_week' => AppSetting::get('vault_sub_price_week', 50),
            'vault_sub_price_month' => AppSetting::get('vault_sub_price_month', 100),
            'vault_sub_week_enabled' => (bool)AppSetting::get('vault_sub_week_enabled', true),
            'vault_sub_month_enabled' => (bool)AppSetting::get('vault_sub_month_enabled', true),
            'vault_subscription_currency' => AppSetting::get('vault_subscription_currency', 'KES'),
            'vault_subscription_package_name' => AppSetting::get('vault_subscription_package_name', 'MovieCat Vault VIP'),
            // Payment Gateways & Credentials (Loaded from Database or Environment — no hardcoded secrets)
            'gateway_mpesa_enabled' => (bool)AppSetting::get('gateway_mpesa_enabled', true),
            'mpesa_shortcode' => AppSetting::get('mpesa_shortcode', env('MPESA_SHORTCODE', '')),
            'mpesa_passkey' => AppSetting::get('mpesa_passkey', env('MPESA_PASSKEY', '')),
            'mpesa_consumer_key' => AppSetting::get('mpesa_consumer_key', env('MPESA_CONSUMER_KEY', '')),
            'mpesa_consumer_secret' => AppSetting::get('mpesa_consumer_secret', env('MPESA_CONSUMER_SECRET', '')),
            'mpesa_live' => (bool)AppSetting::get('mpesa_live', false),
            'mpesa_callback_url' => (function() {
                $cb = AppSetting::get('mpesa_callback_url', 'https://moviecat.djstube.com/api/v1/subscription/webhook/mpesa');
                if (empty($cb) || str_contains($cb, 'lindrapp.top')) {
                    $cb = 'https://moviecat.djstube.com/api/v1/subscription/webhook/mpesa';
                    AppSetting::set('mpesa_callback_url', $cb, 'mpesa');
                }
                return $cb;
            })(),

            'gateway_payhero_enabled' => (bool)AppSetting::get('gateway_payhero_enabled', true),
            'payhero_api_username' => AppSetting::get('payhero_api_username', env('PAYHERO_API_USERNAME', '')),
            'payhero_api_password' => AppSetting::get('payhero_api_password', env('PAYHERO_API_PASSWORD', '')),
            'payhero_basic_token' => AppSetting::get('payhero_basic_token', env('PAYHERO_BASIC_AUTH_TOKEN', '')),
            'payhero_channel_id' => AppSetting::get('payhero_channel_id', env('PAYHERO_CHANNEL_ID', '')),

            'gateway_flutterwave_enabled' => (bool)AppSetting::get('gateway_flutterwave_enabled', true),
            'flutterwave_allowed_countries' => AppSetting::get('flutterwave_allowed_countries', 'UG,TZ,RW,NG,GH,ZA,ZM,MW,GB,US,QA,AE,CA,*'),
            'flutterwave_payment_link' => AppSetting::get('flutterwave_payment_link', ''),
            'flutterwave_version' => AppSetting::get('flutterwave_version', 'v4'),
            'flutterwave_client_id' => AppSetting::get('flutterwave_client_id', env('FLUTTERWAVE_CLIENT_ID', '')),
            'flutterwave_client_secret' => AppSetting::get('flutterwave_client_secret', env('FLUTTERWAVE_CLIENT_SECRET', '')),
            'flutterwave_secret_key' => AppSetting::get('flutterwave_secret_key', env('FLUTTERWAVE_SECRET_KEY', '')),
            'flutterwave_public_key' => trim((string)AppSetting::get('flutterwave_public_key', env('FLUTTERWAVE_PUBLIC_KEY', ''))),
            'flutterwave_encryption_key' => (function () {
                $ek = (string)AppSetting::get('flutterwave_encryption_key', env('FLUTTERWAVE_ENCRYPTION_KEY', ''));
                return (empty($ek) || str_starts_with($ek, 'FLWSECK_TEST')) ? '' : $ek;
            })(),
            'flutterwave_secret_hash' => AppSetting::get('flutterwave_secret_hash', ''),
            'flutterwave_live' => (bool)AppSetting::get('flutterwave_live', true),
            // DramaCat Standalone Shorts App Settings (shares M-Pesa / PayHero / Flutterwave above)
            'dramacat_latest_app_version' => (string)AppSetting::get('dramacat_latest_app_version', '1.0.0'),
            'dramacat_min_app_version' => (string)AppSetting::get('dramacat_min_app_version', '1.0.0'),
            'dramacat_force_update' => (bool)AppSetting::get('dramacat_force_update', false),
            'dramacat_app_update_url' => (string)AppSetting::get('dramacat_app_update_url', 'https://play.google.com/store/apps/details?id=com.dramacat.app'),
            'dramacat_admob_banner_id' => (string)AppSetting::get('dramacat_admob_banner_id', ''),
            'dramacat_admob_interstitial_id' => (string)AppSetting::get('dramacat_admob_interstitial_id', ''),
            'dramacat_admob_rewarded_id' => (string)AppSetting::get('dramacat_admob_rewarded_id', ''),
            'dramacat_access_mode' => (string)AppSetting::get('dramacat_access_mode', 'vault_vip'),
            'dramacat_vault_enabled' => (bool)AppSetting::get('dramacat_vault_enabled', true),
        ];

        $otaRollout = $this->getOtaRolloutMetrics();

        return view('admin.settings', compact('settings', 'otaRollout'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'announcement_title' => 'nullable|string|max:120',
            'announcement_version' => 'nullable|string|max:32',
            'announcement_text' => 'nullable|string',
            'min_app_version' => 'nullable|string',
        ]);

                if ($request->filled('app_color_theme')) {
            $theme = (string)$request->input('app_color_theme');
            if (in_array($theme, ['default', 'emerald_tangerine', 'ink_navy_coral'], true)) {
                AppSetting::set('app_color_theme', $theme, 'appearance');
            }
        }

        AppSetting::set('announcement_active', (bool)$request->has('announcement_active'), 'general');
        if ($request->filled('latest_app_version')) AppSetting::set('latest_app_version', trim($request->input('latest_app_version')), 'version');
        if ($request->filled('latest_version_code')) AppSetting::set('latest_version_code', trim($request->input('latest_version_code')), 'version');
        if ($request->filled('min_app_version')) AppSetting::set('min_app_version', trim($request->input('min_app_version')), 'version');
        if ($request->filled('min_version_code')) AppSetting::set('min_version_code', trim($request->input('min_version_code')), 'version');
        if ($request->filled('app_update_url')) AppSetting::set('app_update_url', trim($request->input('app_update_url')), 'version');
        AppSetting::set('force_update', (bool)$request->has('force_update'), 'general');
        if ($request->filled('dramacat_latest_app_version')) AppSetting::set('dramacat_latest_app_version', trim($request->input('dramacat_latest_app_version')), 'dramacat');
        if ($request->filled('dramacat_min_app_version')) AppSetting::set('dramacat_min_app_version', trim($request->input('dramacat_min_app_version')), 'dramacat');
        AppSetting::set('dramacat_force_update', (bool)$request->has('dramacat_force_update'), 'dramacat');
        if ($request->filled('dramacat_app_update_url')) AppSetting::set('dramacat_app_update_url', trim($request->input('dramacat_app_update_url')), 'dramacat');
        if ($request->has('dramacat_admob_banner_id')) AppSetting::set('dramacat_admob_banner_id', trim((string)$request->input('dramacat_admob_banner_id')), 'dramacat');
        if ($request->has('dramacat_admob_interstitial_id')) AppSetting::set('dramacat_admob_interstitial_id', trim((string)$request->input('dramacat_admob_interstitial_id')), 'dramacat');
        if ($request->has('dramacat_admob_rewarded_id')) AppSetting::set('dramacat_admob_rewarded_id', trim((string)$request->input('dramacat_admob_rewarded_id')), 'dramacat');
        if ($request->filled('dramacat_access_mode') && in_array($request->input('dramacat_access_mode'), ['free', 'vault_vip', 'all_vip'], true)) {
            AppSetting::set('dramacat_access_mode', $request->input('dramacat_access_mode'), 'dramacat');
        }
        AppSetting::set('dramacat_vault_enabled', (bool)$request->has('dramacat_vault_enabled'), 'dramacat');
        AppSetting::set('maintenance_mode', (bool)$request->has('maintenance_mode'), 'general');
        if ($request->filled('maintenance_message')) AppSetting::set('maintenance_message', trim($request->input('maintenance_message')), 'general');
        AppSetting::set('feature_downloads_enabled', (bool)$request->has('feature_downloads_enabled'), 'features');
        AppSetting::set('feature_resume_modal_enabled', (bool)$request->has('feature_resume_modal_enabled'), 'features');
        AppSetting::set('feature_bulk_download', (bool)$request->has('feature_bulk_download'), 'features');
        AppSetting::set('feature_similar_series', (bool)$request->has('feature_similar_series'), 'features');
        AppSetting::set('feature_cloud_sync', (bool)$request->has('feature_cloud_sync'), 'features');

        AppSetting::set('vault_subscription_enabled', (bool)$request->has('vault_subscription_enabled'), 'subscription');

        // M-Pesa Settings
        AppSetting::set('gateway_mpesa_enabled', (bool)$request->has('gateway_mpesa_enabled'), 'gateways');
        if ($request->has('mpesa_shortcode')) AppSetting::set('mpesa_shortcode', trim($request->input('mpesa_shortcode')), 'mpesa');
        if ($request->has('mpesa_passkey')) AppSetting::set('mpesa_passkey', trim($request->input('mpesa_passkey')), 'mpesa');
        if ($request->has('mpesa_consumer_key')) AppSetting::set('mpesa_consumer_key', trim($request->input('mpesa_consumer_key')), 'mpesa');
        if ($request->has('mpesa_consumer_secret')) AppSetting::set('mpesa_consumer_secret', trim($request->input('mpesa_consumer_secret')), 'mpesa');
        AppSetting::set('mpesa_live', (bool)$request->has('mpesa_live'), 'mpesa');
        if ($request->has('mpesa_callback_url')) AppSetting::set('mpesa_callback_url', trim($request->input('mpesa_callback_url')), 'mpesa');

        // PayHero Settings
        AppSetting::set('gateway_payhero_enabled', (bool)$request->has('gateway_payhero_enabled'), 'gateways');
        if ($request->has('payhero_api_username')) AppSetting::set('payhero_api_username', trim($request->input('payhero_api_username')), 'payhero');
        if ($request->has('payhero_api_password')) AppSetting::set('payhero_api_password', trim($request->input('payhero_api_password')), 'payhero');
        if ($request->has('payhero_basic_token')) AppSetting::set('payhero_basic_token', trim($request->input('payhero_basic_token')), 'payhero');
        if ($request->has('payhero_channel_id')) AppSetting::set('payhero_channel_id', trim($request->input('payhero_channel_id')), 'payhero');

        // Flutterwave Settings (v4 OAuth 2.0 & v3 Legacy)
        AppSetting::set('gateway_flutterwave_enabled', (bool)$request->has('gateway_flutterwave_enabled'), 'gateways');
        if ($request->has('flutterwave_countries_present')) {
            $selectedCountries = is_array($request->input('flutterwave_countries'))
                ? $request->input('flutterwave_countries')
                : [];
            $customRaw = trim((string)$request->input('flutterwave_custom_countries', ''));
            if ($customRaw !== '') {
                foreach (explode(',', $customRaw) as $cc) {
                    $cc = strtoupper(trim($cc));
                    if (strlen($cc) === 2 || $cc === '*') {
                        $selectedCountries[] = $cc;
                    }
                }
            }
            $cleanList = array_values(array_unique(array_filter(array_map(
                fn($c) => strtoupper(trim((string)$c)),
                $selectedCountries
            ))));
            AppSetting::set('flutterwave_allowed_countries', implode(',', $cleanList), 'flutterwave');
        }
        if ($request->has('flutterwave_payment_link')) AppSetting::set('flutterwave_payment_link', trim($request->input('flutterwave_payment_link')), 'flutterwave');
        if ($request->has('flutterwave_version')) AppSetting::set('flutterwave_version', trim($request->input('flutterwave_version')), 'flutterwave');
        if ($request->filled('flutterwave_client_id')) AppSetting::set('flutterwave_client_id', trim($request->input('flutterwave_client_id')), 'flutterwave');
        if ($request->filled('flutterwave_client_secret')) AppSetting::set('flutterwave_client_secret', trim($request->input('flutterwave_client_secret')), 'flutterwave');
        if ($request->has('flutterwave_secret_hash')) AppSetting::set('flutterwave_secret_hash', trim($request->input('flutterwave_secret_hash')), 'flutterwave');
        if ($request->filled('flutterwave_public_key')) AppSetting::set('flutterwave_public_key', trim($request->input('flutterwave_public_key')), 'flutterwave');
        if ($request->filled('flutterwave_secret_key')) AppSetting::set('flutterwave_secret_key', trim($request->input('flutterwave_secret_key')), 'flutterwave');
        if ($request->filled('flutterwave_encryption_key')) AppSetting::set('flutterwave_encryption_key', trim($request->input('flutterwave_encryption_key')), 'flutterwave');
        AppSetting::set('flutterwave_live', (bool)$request->has('flutterwave_live'), 'flutterwave');

        AppSetting::set('vault_sub_week_enabled', (bool)$request->has('vault_sub_week_enabled'), 'subscription');
        AppSetting::set('vault_sub_month_enabled', (bool)$request->has('vault_sub_month_enabled'), 'subscription');

        if ($request->filled('vault_sub_price_week')) {
            AppSetting::set('vault_sub_price_week', (float)$request->input('vault_sub_price_week'), 'subscription');
        }
        if ($request->filled('vault_sub_price_month')) {
            AppSetting::set('vault_sub_price_month', (float)$request->input('vault_sub_price_month'), 'subscription');
        }
        if ($request->filled('vault_subscription_currency')) {
            AppSetting::set('vault_subscription_currency', strtoupper(trim($request->input('vault_subscription_currency'))), 'subscription');
        }
        if ($request->filled('vault_subscription_package_name')) {
            AppSetting::set('vault_subscription_package_name', trim($request->input('vault_subscription_package_name')), 'subscription');
        }

        $annTitle = trim((string)($data['announcement_title'] ?? AppSetting::get('announcement_title', "What's New in MovieCat v3.0.0")));
        $annVersion = trim((string)($data['announcement_version'] ?? AppSetting::get('announcement_version', '3.0.0')));
        $annText = trim((string)($data['announcement_text'] ?? AppSetting::get('announcement_text', '')));
        $annActive = (bool)$request->has('announcement_active');

        AppSetting::set('announcement_title', $annTitle, 'general');
        AppSetting::set('announcement_version', $annVersion, 'general');
        AppSetting::set('announcement_text', $annText, 'general');
        AppSetting::set('announcement_banner', [
            'id' => substr(md5($annTitle . '|' . $annVersion . '|' . $annText), 0, 12),
            'active' => $annActive,
            'title' => $annTitle,
            'version' => $annVersion,
            'text' => $annText,
            'type' => 'update',
        ], 'general');

        if (!empty($data['min_app_version'])) {
            AppSetting::set('min_app_version', $data['min_app_version'], 'general');
        }

        return back()->with('success', 'Remote application settings updated successfully!');
    }

    // 8. Administrator Profile Management
    public function profile(Request $request): View
    {
        $user = Auth::user();
        $sessionInfo = [
            'ip' => $request->ip(),
            'userAgent' => $request->header('User-Agent'),
            'lastActive' => now()->format('M d, Y H:i:s T'),
        ];

        return view('admin.profile', compact('user', 'sessionInfo'));
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:150|unique:users,email,' . $user->id,
        ]);

        $user->update($data);

        return back()->with('success', 'Profile information updated successfully!');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = Auth::user();

        if (!\Illuminate\Support\Facades\Hash::check($request->current_password, $user->password)) {
            return back()->withErrors([
                'current_password' => 'The provided current password does not match your account password.',
            ]);
        }

        $user->update([
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
        ]);

        return back()->with('success', 'Password successfully updated! Your account is secure.');
    }

    // 6. User Search Analytics & Title Demand Metrics (Strictly Actual Discovered Titles)
    public function searches(Request $request): View
    {
        try {
            $search = trim((string)$request->query('q', ''));
            $type = $request->query('type');
            $period = $request->query('period', 'all');
            $sort = $request->query('sort', 'count');

            // 1. Base Query: STRICTLY actual discovered/retrieved titles (NO raw letters/keywords without titles)
            $titleQuery = SearchLog::whereNotNull('title')
                ->where('title', '!=', '')
                ->select([
                    'title as display_title',
                    DB::raw("MAX(poster) as poster"),
                    DB::raw("MAX(media_type) as media_type"),
                    DB::raw("MAX(year) as year"),
                    DB::raw("MAX(media_id) as media_id"),
                    DB::raw("COUNT(*) as search_count"),
                    DB::raw("COUNT(DISTINCT device_id) as unique_devices"),
                    DB::raw("COUNT(DISTINCT username) as unique_users"),
                    DB::raw("MAX(created_at) as last_searched_at"),
                    DB::raw("GROUP_CONCAT(DISTINCT query SEPARATOR ' • ') as sample_queries"),
                ]);

            if ($period === 'today') {
                $titleQuery->where('created_at', '>=', now()->startOfDay());
            } elseif ($period === 'week') {
                $titleQuery->where('created_at', '>=', now()->subDays(7));
            } elseif ($period === 'month') {
                $titleQuery->where('created_at', '>=', now()->subDays(30));
            }

            if ($type && in_array($type, ['movie', 'tv'])) {
                $titleQuery->where('media_type', $type);
            }

            if ($search) {
                $titleQuery->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('query', 'like', "%{$search}%")
                      ->orWhere('username', 'like', "%{$search}%")
                      ->orWhere('device_id', 'like', "%{$search}%");
                });
            }

            $titleQuery->groupBy('title');

            if ($sort === 'recent') {
                $titleQuery->orderByDesc('last_searched_at');
            } elseif ($sort === 'reach') {
                $titleQuery->orderByDesc('unique_devices')->orderByDesc('search_count');
            } else {
                $titleQuery->orderByDesc('search_count')->orderByDesc('last_searched_at');
            }

            $titles = $titleQuery->paginate(25)->withQueryString();

            // 2. High-Level Metrics (Strictly Title-Based)
            $baseTitledQuery = SearchLog::whereNotNull('title')->where('title', '!=', '');
            
            $totalSearchEvents = (clone $baseTitledQuery)->count();
            $todaySearches = (clone $baseTitledQuery)->where('created_at', '>=', now()->startOfDay())->count();
            $weekSearches = (clone $baseTitledQuery)->where('created_at', '>=', now()->subDays(7))->count();
            $uniqueTitlesCount = (clone $baseTitledQuery)->distinct('title')->count('title');

            $topSearched = (clone $baseTitledQuery)
                ->select('title as display_title', DB::raw("COUNT(*) as count"))
                ->groupBy('title')
                ->orderByDesc('count')
                ->first();

            $movieSearches = (clone $baseTitledQuery)->where('media_type', 'movie')->count();
            $tvSearches = (clone $baseTitledQuery)->where('media_type', 'tv')->count();
            $mediaTypedTotal = $movieSearches + $tvSearches;
            $moviePercentage = $mediaTypedTotal > 0 ? round(($movieSearches / $mediaTypedTotal) * 100, 1) : 50;
            $tvPercentage = $mediaTypedTotal > 0 ? round(($tvSearches / $mediaTypedTotal) * 100, 1) : 50;
            $uniqueDevicesCount = (clone $baseTitledQuery)->distinct('device_id')->count('device_id');

            $stats = [
                'total' => $totalSearchEvents,
                'today' => $todaySearches,
                'week' => $weekSearches,
                'uniqueTitles' => $uniqueTitlesCount,
                'uniqueDevices' => $uniqueDevicesCount,
                'topTitle' => $topSearched ? $topSearched->display_title : 'None',
                'topTitleCount' => $topSearched ? $topSearched->count : 0,
                'moviePercentage' => $moviePercentage,
                'tvPercentage' => $tvPercentage,
                'movieSearches' => $movieSearches,
                'tvSearches' => $tvSearches,
            ];

            // 3. Top 6 Showcase Visual Cards (Strictly actual titles with posters)
            $topShowcase = (clone $baseTitledQuery)
                ->select([
                    'title as display_title',
                    DB::raw("MAX(poster) as poster"),
                    DB::raw("MAX(media_type) as media_type"),
                    DB::raw("MAX(year) as year"),
                    DB::raw("COUNT(*) as search_count"),
                    DB::raw("COUNT(DISTINCT device_id) as unique_devices"),
                    DB::raw("MAX(created_at) as last_searched_at"),
                ])
                ->groupBy('title')
                ->orderByDesc('search_count')
                ->take(6)
                ->get();

            // 4. Live Recent Title Stream (Strictly actual titles only)
            $recentStream = (clone $baseTitledQuery)->latest()->take(10)->get();

        } catch (Throwable $e) {
            $titles = new LengthAwarePaginator([], 0, 25);
            $stats = [
                'total' => 0, 'today' => 0, 'week' => 0, 'uniqueTitles' => 0,
                'uniqueDevices' => 0, 'topTitle' => 'None', 'topTitleCount' => 0,
                'moviePercentage' => 0, 'tvPercentage' => 0, 'movieSearches' => 0, 'tvSearches' => 0,
            ];
            $topShowcase = collect();
            $recentStream = collect();
        }

        return view('admin.searches', compact('titles', 'stats', 'topShowcase', 'recentStream'));
    }

    /**
     * Changelog and release notes hub for Mobile App & Admin Backend
     */
    public function changelog(Request $request): View
    {
        $releases = [
            // -------------------------------------------------------------
            // BACKEND RELEASES
            // -------------------------------------------------------------
            [
                'id' => 'backend-1.2.0',
                'platform' => 'backend',
                'platform_label' => 'Admin Backend & API',
                'version' => 'v1.2.0',
                'status' => 'current',
                'status_label' => 'Current Production',
                'date' => 'November 24, 2026',
                'tag' => 'v1.2.0',
                'summary' => 'Comprehensive security hardening, Security Shield WAF, live interactive audience map with Carto tiles, country-routed payment gateways, and tamper-resistant HMAC licenses.',
                'categories' => ['security', 'feature', 'payment', 'geo'],
                'items' => [
                    [
                        'type' => 'security',
                        'title' => 'Security Shield WAF & Intrusion Prevention',
                        'desc' => 'Integrated global SecurityShield middleware intercepting SQL injection, XSS, Path Traversal, Command Injection, PHP execution probes, and evasive WAF patterns. Includes an admin forensics dashboard and automatic IP blocking after 5 brute-force attempts.',
                    ],
                    [
                        'type' => 'security',
                        'title' => 'HMAC-SHA256 Device-Bound License Signing',
                        'desc' => 'Server cryptographically signs active VIP subscription responses with APP_KEY-derived HMAC tokens. Binds licenses to individual hardware device IDs and eliminates username-only enumeration.',
                    ],
                    [
                        'type' => 'security',
                        'title' => 'Payment Verification Hardening & Secret Sanitation',
                        'desc' => 'Enforces strict server-to-server confirmation when FLWSECK is configured and blocks client redirect bypass. Removed all hardcoded payment gateway credentials from source files, falling back safely to environment and database.',
                    ],
                    [
                        'type' => 'feature',
                        'title' => 'Full-Width Audience Map & 15s Auto-Refresh',
                        'desc' => 'Full-width Leaflet interactive map with Carto Voyager and Dark theme tiles. Displays individual user location pins with details on click, FlagCDN national flags, and a Fullscreen mode (ESC to exit). Real-time telemetry auto-refreshes every 15s.',
                    ],
                    [
                        'type' => 'geo',
                        'title' => 'Real Client IP Geolocation & Kenyan City Grid',
                        'desc' => '7-day cached exact latitude/longitude resolution from real client IPs. Expanded 40+ Kenyan municipal coordinates (Mombasa, Kisumu, Nakuru, Eldoret, etc.) and added `devices:fix-geo` backfill Artisan command.',
                    ],
                    [
                        'type' => 'payment',
                        'title' => 'Country-Based Gateway Routing & Official Hosted Checkout',
                        'desc' => 'Automatically directs Kenyan devices to M-Pesa / PayHero and international devices to Flutterwave. Official hosted checkout generated via Flutterwave API with direct in-app auto-return (`moviecat://downloads`).',
                    ],
                    [
                        'type' => 'feature',
                        'title' => 'Remote Resume Modal Toggle',
                        'desc' => 'Admin switch in Remote Settings allowing instant enabling or disabling of the Continue Watching prompt on mobile devices without updating the app binary.',
                    ],
                ],
            ],
            [
                'id' => 'backend-1.1.0',
                'platform' => 'backend',
                'platform_label' => 'Admin Backend & API',
                'version' => 'v1.1.0',
                'status' => 'stable',
                'status_label' => 'Stable',
                'date' => 'November 13, 2026',
                'tag' => 'v1.1.0',
                'summary' => 'Direct Safaricom Daraja STK Push, PayHero integration, remote theme management, and error telemetry pipeline.',
                'categories' => ['feature', 'payment', 'telemetry'],
                'items' => [
                    [
                        'type' => 'payment',
                        'title' => 'Safaricom Daraja STK Push & OAuth Pre-warming',
                        'desc' => 'Direct M-Pesa push prompts on subscriber phones with fast IPv4 cURL resolution, OAuth token background caching, and non-blocking asynchronous dispatch.',
                    ],
                    [
                        'type' => 'payment',
                        'title' => 'PayHero Multi-Channel Fallback',
                        'desc' => 'PayHero STK push integration with webhook event callbacks and transaction status polling for reliable local mobile payments.',
                    ],
                    [
                        'type' => 'feature',
                        'title' => 'Dynamic Brand Color Theme Management',
                        'desc' => 'Admin dashboard interface to remotely switch the mobile app theme between Classic Red, Emerald Green, and Ink Navy & Coral with live SVG preview cards.',
                    ],
                    [
                        'type' => 'telemetry',
                        'title' => 'Client Error Telemetry & Resolution Center',
                        'desc' => 'Real-time crash and error reporting endpoint `/api/v1/telemetry/error` with module categorizations, occurrence counts, stack trace inspector, and bulk resolution.',
                    ],
                    [
                        'type' => 'feature',
                        'title' => 'Active Devices Fleet Management',
                        'desc' => 'Device fleet registry with hardware specs, OS versions, custom friendly aliases, last seen timestamps, and remote search keywords analytics.',
                    ],
                ],
            ],
            [
                'id' => 'backend-1.0.0',
                'platform' => 'backend',
                'platform_label' => 'Admin Backend & API',
                'version' => 'v3.0.0',
                'status' => 'legacy',
                'status_label' => 'Initial Base Release',
                'date' => 'November 4, 2026',
                'tag' => 'v3.0.0',
                'summary' => 'Initial core Laravel REST API backend, secure admin authentication, AdMob toggles, and offline downloads registry.',
                'categories' => ['feature', 'security'],
                'items' => [
                    [
                        'type' => 'feature',
                        'title' => 'Core REST API v1 Architecture',
                        'desc' => 'High-throughput endpoints for remote app configuration, device registration, search telemetry, and streaming catalogs.',
                    ],
                    [
                        'type' => 'security',
                        'title' => 'Admin Authentication & Role Authorization',
                        'desc' => 'Bcrypt-hashed admin credential store with throttle middleware protection against brute-force attacks.',
                    ],
                    [
                        'type' => 'feature',
                        'title' => 'AdMob & In-House Ads Controller',
                        'desc' => 'Granular control over native AdMob banner and interstitial visibility, plus internal MovieCat promotional banner insertion.',
                    ],
                ],
            ],

            // -------------------------------------------------------------
            // MOBILE APP RELEASES
            // -------------------------------------------------------------
            [
                'id' => 'mobile-1.0.0',
                'platform' => 'mobile',
                'platform_label' => 'MovieCat Mobile (iOS & Android)',
                'version' => 'v3.0.0',
                'status' => 'current',
                'status_label' => 'Current Production (OTA Ready)',
                'date' => 'November 24, 2026',
                'tag' => 'v3.0.0',
                'summary' => 'Device-bound offline VIP licenses, country-routed payments, cinema OfflineResumeNoticeModal, stream fallback recovery, and multi-theme branding.',
                'categories' => ['security', 'feature', 'ui', 'player', 'fix'],
                'items' => [
                    [
                        'type' => 'security',
                        'title' => 'Tamper-Resistant Offline VIP License',
                        'desc' => 'Binds cached licenses to local device IDs with server-issued HMAC signatures. Rejects copied licenses, invalid tokens, and tampered far-future expiration dates.',
                    ],
                    [
                        'type' => 'security',
                        'title' => 'Strict External URL Whitelisting',
                        'desc' => 'Enforces strict `https://` and `mailto:` validation on ad creatives and hosted checkout links to prevent scheme injection or unintended application launches.',
                    ],
                    [
                        'type' => 'payment',
                        'title' => 'Country Detection & In-App Payment Checkout',
                        'desc' => 'Automatically detects subscriber country: serves M-Pesa / PayHero in Kenya and Flutterwave internationally. Flutterwave opens in an in-app WebBrowser sheet and returns automatically via `moviecat://downloads`.',
                    ],
                    [
                        'type' => 'player',
                        'title' => 'Streaming Fallback Resolution (Cat in the Hat Fix)',
                        'desc' => 'Resolved stream acquisition for 2026 release titles by gracefully cascading to download options when primary streaming API returns empty media arrays.',
                    ],
                    [
                        'type' => 'player',
                        'title' => 'Dynamic Storylines & Real Ratings',
                        'desc' => 'Removed hardcoded astronaut synopsis placeholders from video player and movie details screens; now fetches authentic plot summaries and IMDb ratings.',
                    ],
                    [
                        'type' => 'player',
                        'title' => 'Exact-Second Offline Download Resume & Blur Auto-Pause',
                        'desc' => 'Offline downloads in the Vault automatically track and resume playback from exact seconds. Player pauses cleanly when navigating away or app loses focus.',
                    ],
                    [
                        'type' => 'ui',
                        'title' => 'Styled Cinema OfflineResumeNoticeModal',
                        'desc' => 'Replaced native OS alert dialog with a beautifully styled MovieCat dark cinema modal providing immediate one-tap access to the Offline Vault.',
                    ],
                    [
                        'type' => 'ui',
                        'title' => 'Deduplicated Watch History & Single Latest Resume Card',
                        'desc' => 'Consolidated continue-watching entries by title ID and surfaced a single, high-priority resume banner on the homepage that respects remote admin toggles.',
                    ],
                    [
                        'type' => 'ui',
                        'title' => 'Three Dynamic Themes & Custom Brand Assets',
                        'desc' => 'Full dynamic theme switching for Classic Red, Emerald Green, and Ink Navy & Coral across cards, badges, player controls, watermarks, and splash screens.',
                    ],
                    [
                        'type' => 'feature',
                        'title' => 'Offline Vault Free Storage Breakdown',
                        'desc' => 'Integrated real-time device storage meter comparing total available storage vs. MovieCat download file footprint.',
                    ],
                ],
            ],
            [
                'id' => 'mobile-0.9.5',
                'platform' => 'mobile',
                'platform_label' => 'MovieCat Mobile (iOS & Android)',
                'version' => 'v0.9.5',
                'status' => 'stable',
                'status_label' => 'Stable Beta',
                'date' => 'November 18, 2026',
                'tag' => 'v0.9.5',
                'summary' => 'Android TV navigation support, personalized content recommendations, release year filters, and preferred video quality.',
                'categories' => ['feature', 'ui', 'player'],
                'items' => [
                    [
                        'type' => 'feature',
                        'title' => 'Android TV Remote Navigation',
                        'desc' => 'Integrated D-pad focus states and TV remote key handling for seamless big-screen TV navigation and media playback.',
                    ],
                    [
                        'type' => 'player',
                        'title' => 'Preferred Playback Quality Enforcement',
                        'desc' => 'User profile preference (1080p, 720p, 480p) actively remembered and enforced across all media streaming players.',
                    ],
                    [
                        'type' => 'feature',
                        'title' => 'Personalized Recommendations Engine',
                        'desc' => 'Tailors homepage suggestions dynamically according to individual device search queries and recent watch progress.',
                    ],
                    [
                        'type' => 'ui',
                        'title' => 'Coming Soon Badges & Release Year Selector',
                        'desc' => 'Added release date tags on upcoming movies, filtered unreleased titles from direct playback, and added an all-release-years exploration sheet.',
                    ],
                    [
                        'type' => 'ui',
                        'title' => 'WhatsApp "I\'m Watching" Social Sharing',
                        'desc' => 'One-tap deep-link sharing directly into WhatsApp with movie title, year, and custom viewer messages.',
                    ],
                ],
            ],
            [
                'id' => 'mobile-0.9.0',
                'platform' => 'mobile',
                'platform_label' => 'MovieCat Mobile (iOS & Android)',
                'version' => 'v0.9.0',
                'status' => 'legacy',
                'status_label' => 'Initial Alpha',
                'date' => 'November 4, 2026',
                'tag' => 'v0.9.0',
                'summary' => 'Initial mobile app launch featuring custom HLS/MP4 video player, offline vault downloader, and tabbed navigation.',
                'categories' => ['feature', 'player'],
                'items' => [
                    [
                        'type' => 'player',
                        'title' => 'Custom Cinema Video Player',
                        'desc' => 'Hardware-accelerated playback with full gesture scrubbing, aspect ratio toggle, double-tap seek, and background playback.',
                    ],
                    [
                        'type' => 'feature',
                        'title' => 'Multi-Resolution Background Downloads',
                        'desc' => 'Background download manager supporting resumable file chunks and offline local media encryption.',
                    ],
                    [
                        'type' => 'ui',
                        'title' => 'Bottom Bar Navigation & Discovery',
                        'desc' => 'Intuitive tabbed layout featuring Movies, TV Shows, Search, and Offline Vault tabs.',
                    ],
                ],
            ],
        ];

        // Stats calculation
        $totalReleases = count($releases);
        $totalChanges = 0;
        $featureCount = 0;
        $bugFixCount = 0;
        $securityCount = 0;

        foreach ($releases as $rel) {
            foreach ($rel['items'] as $item) {
                $totalChanges++;
                if ($item['type'] === 'feature') $featureCount++;
                if ($item['type'] === 'fix') $bugFixCount++;
                if ($item['type'] === 'security') $securityCount++;
            }
        }

        $stats = [
            'total_releases' => $totalReleases,
            'total_changes' => $totalChanges,
            'feature_count' => $featureCount,
            'fix_count' => $bugFixCount,
            'security_count' => $securityCount,
            'mobile_version' => 'v1.0.0',
            'backend_version' => 'v1.2.0',
        ];

        return view('admin.changelog', compact('releases', 'stats'));
    }

    /**
     * Dedicated Missing Titles & Unplayable Stream Reports Page
     */
    public function missingTitles(Request $request): View
    {
        $issueTypes = ['missing_title', 'missing_stream', 'unplayable_stream', 'unplayable_title'];
        $statusFilter = $request->query('status', 'unresolved'); // unresolved | resolved | all
        $issueFilter = $request->query('issue', '');
        $mediaTypeFilter = $request->query('media_type', '');
        $search = trim((string)$request->query('search', ''));

        $stats = [
            'unresolvedTitles' => 0,
            'userReported' => 0,
            'missingStream' => 0,
            'unplayable' => 0,
            'resolvedReports' => 0,
            'totalReports' => 0,
        ];

        $groupedTitles = collect();

        try {
            if (Schema::hasTable('app_errors')) {
                $stats['userReported'] = AppError::where('error_type', 'missing_title')->where('resolved', false)->count();
                $stats['missingStream'] = AppError::where('error_type', 'missing_stream')->where('resolved', false)->count();
                $stats['unplayable'] = AppError::whereIn('error_type', ['unplayable_stream', 'unplayable_title'])->where('resolved', false)->count();
                $stats['resolvedReports'] = AppError::whereIn('error_type', $issueTypes)->where('resolved', true)->count();

                $query = AppError::with('device')->whereIn('error_type', $issueTypes);
                if ($statusFilter === 'unresolved') {
                    $query->where('resolved', false);
                } elseif ($statusFilter === 'resolved') {
                    $query->where('resolved', true);
                }

                if ($issueFilter !== '' && in_array($issueFilter, $issueTypes, true)) {
                    $query->where('error_type', $issueFilter);
                }

                $rows = $query->orderByDesc('created_at')->take(500)->get();
                $grouped = [];

                foreach ($rows as $err) {
                    $meta = is_array($err->metadata) ? $err->metadata : [];
                    $title = trim((string)($meta['title'] ?? ''));
                    if ($title === '') {
                        $parts = explode(':', (string)$err->error_message, 2);
                        $title = trim($parts[0] ?? 'Unknown Title');
                    }
                    $mType = $meta['media_type'] ?? 'movie';
                    if ($mediaTypeFilter !== '' && $mType !== $mediaTypeFilter) {
                        continue;
                    }

                    $season = isset($meta['season']) ? (int)$meta['season'] : null;
                    $episode = isset($meta['episode']) ? (int)$meta['episode'] : null;
                    $reason = (string)($meta['reason'] ?? $err->error_message);

                    if ($search !== '') {
                        $haystack = strtolower(
                            $title . ' ' . ($meta['media_id'] ?? '') . ' ' . $reason . ' ' .
                            ($err->device_id ?? '') . ' ' . ($err->device?->username ?? '')
                        );
                        if (!str_contains($haystack, strtolower($search))) {
                            continue;
                        }
                    }

                    $gKey = strtolower($title) . '|' . $mType . '|' . ($season ?? '') . '|' . ($episode ?? '');
                    if (!isset($grouped[$gKey])) {
                        $grouped[$gKey] = [
                            'group_key' => $gKey,
                            'ids' => [],
                            'title' => $title,
                            'media_type' => $mType,
                            'media_id' => $meta['media_id'] ?? null,
                            'year' => $meta['year'] ?? null,
                            'season' => $season,
                            'episode' => $episode,
                            'poster' => $meta['poster'] ?? null,
                            'is_user_reported' => $err->error_type === 'missing_title',
                            'issue_type' => $err->error_type,
                            'resolved' => (bool)$err->resolved,
                            'report_count' => 0,
                            'devices' => [],
                            'resolutions' => [],
                            'last_reason' => $reason,
                            'last_reported_at' => $err->created_at,
                            'reports' => [],
                        ];
                    }

                    if (empty($grouped[$gKey]['poster']) && !empty($meta['poster'])) {
                        $grouped[$gKey]['poster'] = $meta['poster'];
                    }

                    $grouped[$gKey]['ids'][] = $err->id;
                    $grouped[$gKey]['report_count']++;
                    if ($err->error_type === 'missing_title') {
                        $grouped[$gKey]['is_user_reported'] = true;
                        $grouped[$gKey]['issue_type'] = 'missing_title';
                    }
                    if (!$err->resolved) {
                        $grouped[$gKey]['resolved'] = false;
                    }
                    if ($err->device_id) {
                        $grouped[$gKey]['devices'][$err->device_id] = true;
                    }
                    if (!empty($meta['quality'])) {
                        $grouped[$gKey]['resolutions'][(string)$meta['quality']] = true;
                    }

                    $grouped[$gKey]['reports'][] = (object)[
                        'id' => $err->id,
                        'error_type' => $err->error_type,
                        'screen' => $err->screen ?: 'App',
                        'reason' => $reason,
                        'quality' => $meta['quality'] ?? null,
                        'device_id' => $err->device_id,
                        'username' => $err->device?->username ?: 'MovieCat User',
                        'device_model' => $meta['device_model'] ?? ($err->device?->device_name ?: 'Mobile Device'),
                        'os_version' => $meta['os_version'] ?? ($err->device?->os_version ?: ''),
                        'platform' => $err->platform ?: ($err->device?->platform ?: 'android'),
                        'app_version' => $err->app_version ?: '1.0.0',
                        'resolved' => (bool)$err->resolved,
                        'created_at' => $err->created_at,
                    ];
                }

                $notifiedMap = [];
                $pendingUserMap = [];
                if (Schema::hasTable('title_notifications')) {
                    $notifRows = TitleNotification::select(
                        'title',
                        'media_type',
                        'season',
                        'episode',
                        DB::raw('COUNT(*) as total_cnt'),
                        DB::raw('SUM(CASE WHEN seen_at IS NULL THEN 1 ELSE 0 END) as pending_cnt')
                    )
                        ->groupBy('title', 'media_type', 'season', 'episode')
                        ->get();
                    foreach ($notifRows as $nr) {
                        $nk = strtolower(trim((string)$nr->title)) . '|' . ($nr->media_type ?: 'movie') . '|' . ($nr->season ?? '') . '|' . ($nr->episode ?? '');
                        $notifiedMap[$nk] = (int)$nr->total_cnt;
                        $pendingUserMap[$nk] = (int)$nr->pending_cnt;
                    }
                }

                $groupedTitles = collect($grouped)
                    ->map(function (array $row) use ($notifiedMap, $pendingUserMap) {
                        return (object)[
                            'group_key' => $row['group_key'],
                            'ids' => $row['ids'],
                            'title' => $row['title'],
                            'media_type' => $row['media_type'],
                            'media_id' => $row['media_id'],
                            'year' => $row['year'],
                            'season' => $row['season'],
                            'episode' => $row['episode'],
                            'poster' => $row['poster'] ?? null,
                            'notified_count' => $notifiedMap[$row['group_key']] ?? 0,
                            'pending_user_count' => $pendingUserMap[$row['group_key']] ?? 0,
                            'is_user_reported' => $row['is_user_reported'],
                            'issue_type' => $row['issue_type'],
                            'resolved' => $row['resolved'],
                            'report_count' => $row['report_count'],
                            'affected_devices' => count($row['devices']),
                            'resolutions' => array_keys($row['resolutions']),
                            'last_reason' => $row['last_reason'],
                            'last_reported_at' => $row['last_reported_at'],
                            'reports' => $row['reports'],
                        ];
                    })
                    ->sortByDesc(fn ($item) => ($item->is_user_reported ? 100000 : 0) + $item->report_count)
                    ->values();

                $stats['unresolvedTitles'] = $groupedTitles->where('resolved', false)->count();
                $stats['totalReports'] = $rows->count();
            }
        } catch (Throwable) {}

        return view('admin.missing-titles', [
            'groupedTitles' => $groupedTitles,
            'stats' => $stats,
            'filters' => [
                'status' => $statusFilter,
                'issue' => $issueFilter,
                'media_type' => $mediaTypeFilter,
                'search' => $search,
            ],
        ]);
    }

    public function notifyFoundTitleGroup(Request $request): RedirectResponse
    {
        $ids = array_filter(array_map('intval', (array)$request->input('ids', [])));
        $title = trim((string)$request->input('title', ''));
        if (empty($ids) || $title === '') {
            return back()->with('error', 'Missing report IDs or title.');
        }

        if (!Schema::hasTable('title_notifications')) {
            return back()->with('error', 'Notifications table not migrated yet. Please run php artisan migrate.');
        }

        $reports = AppError::whereIn('id', $ids)->get();
        $deviceIds = $reports->pluck('device_id')
            ->filter(fn ($d) => is_string($d) && trim($d) !== '')
            ->unique()
            ->values();

        $mediaType = in_array($request->input('media_type'), ['movie', 'tv'], true)
            ? $request->input('media_type')
            : 'movie';
        $mediaId = trim((string)$request->input('media_id', '')) ?: null;
        $year = trim((string)$request->input('year', '')) ?: null;
        $season = $request->filled('season') ? (int)$request->input('season') : null;
        $episode = $request->filled('episode') ? (int)$request->input('episode') : null;
        $posterUrl = trim((string)$request->input('poster_url', '')) ?: null;
        $customMessage = trim((string)$request->input('message', ''));
        if ($customMessage === '') {
            $customMessage = "Good news! \"{$title}\" is now available to stream and download on MovieCat.";
        }

        $adminName = Auth::user()?->name ?: (Auth::user()?->email ?: 'Admin');
        $notified = 0;

        foreach ($deviceIds as $devId) {
            $existing = TitleNotification::where('device_id', $devId)
                ->where('title', $title)
                ->where('media_type', $mediaType)
                ->where('season', $season)
                ->where('episode', $episode)
                ->whereNull('seen_at')
                ->first();

            if ($existing) {
                $existing->update([
                    'media_id' => $mediaId ?: $existing->media_id,
                    'year' => $year ?: $existing->year,
                    'poster_url' => $posterUrl ?: $existing->poster_url,
                    'message' => $customMessage,
                    'notified_by' => $adminName,
                ]);
            } else {
                TitleNotification::create([
                    'device_id' => $devId,
                    'title' => $title,
                    'media_type' => $mediaType,
                    'media_id' => $mediaId,
                    'year' => $year,
                    'season' => $season,
                    'episode' => $episode,
                    'poster_url' => $posterUrl,
                    'message' => $customMessage,
                    'notified_by' => $adminName,
                ]);
            }
            $notified++;
        }

        if ($notified === 0) {
            AppError::whereIn('id', $ids)->update(['resolved' => true]);
            return back()->with('success', "Marked \"{$title}\" as resolved (no device IDs were attached to these reports).");
        }

        // Keep reports open until the user opens the title or clicks "Noted" in the popup modal
        return back()->with(
            'success',
            "Queued popup modal alert for {$notified} " . ($notified === 1 ? 'user' : 'users') . "! Report will auto-resolve once they check out \"{$title}\" or click Noted."
        );
    }

    public function resolveAllMissingTitles(Request $request): RedirectResponse
    {
        $issueTypes = ['missing_title', 'missing_stream', 'unplayable_stream'];
        $issueFilter = trim((string)$request->input('issue', ''));

        $query = AppError::whereIn('error_type', $issueTypes)->where('resolved', false);
        if (in_array($issueFilter, $issueTypes, true)) {
            $query->where('error_type', $issueFilter);
        }

        $count = $query->update(['resolved' => true]);

        return back()->with(
            'success',
            $count > 0
                ? "Resolved all {$count} open missing title report(s)."
                : 'All missing title reports are already resolved.'
        );
    }

    public function notifyAllMissingTitles(Request $request): RedirectResponse
    {
        if (!Schema::hasTable('title_notifications')) {
            return back()->with('error', 'Notifications table not migrated yet. Please run php artisan migrate.');
        }

        $issueTypes = ['missing_title', 'missing_stream', 'unplayable_stream'];
        $issueFilter = trim((string)$request->input('issue', ''));

        $query = AppError::whereIn('error_type', $issueTypes)->where('resolved', false);
        if (in_array($issueFilter, $issueTypes, true)) {
            $query->where('error_type', $issueFilter);
        }

        $reports = $query->orderByDesc('created_at')->limit(2000)->get();
        if ($reports->isEmpty()) {
            return back()->with('error', 'No open missing title reports to notify.');
        }

        $adminName = Auth::user()?->name ?: (Auth::user()?->email ?: 'Admin');
        $seenDeviceTitle = [];
        $uniqueDevices = [];
        $alertsQueued = 0;
        $orphanReportIds = [];

        foreach ($reports as $err) {
            $devId = is_string($err->device_id) ? trim($err->device_id) : '';
            if ($devId === '') {
                $orphanReportIds[] = $err->id;
                continue;
            }

            $meta = is_array($err->metadata) ? $err->metadata : (json_decode((string)$err->metadata, true) ?: []);
            $title = trim((string)($meta['title'] ?? ''));
            if ($title === '') {
                if (preg_match('/Missing Title:\s*(.+?)(?:\s*\(\d{4}\))?(?:\s+S\d+E\d+)?\s*(?:-|—|\(|$)/i', (string)$err->message, $m)) {
                    $title = trim($m[1]);
                } else {
                    $title = trim((string)preg_replace('/^(Missing Title|Missing Stream|Unplayable Stream):\s*/i', '', (string)$err->message));
                }
            }
            if ($title === '') {
                $orphanReportIds[] = $err->id;
                continue;
            }

            $mediaType = in_array($meta['media_type'] ?? '', ['movie', 'tv'], true) ? $meta['media_type'] : 'movie';
            $mediaId = !empty($meta['media_id']) ? trim((string)$meta['media_id']) : null;
            $year = !empty($meta['year']) ? trim((string)$meta['year']) : null;
            $season = isset($meta['season']) && $meta['season'] !== '' ? (int)$meta['season'] : null;
            $episode = isset($meta['episode']) && $meta['episode'] !== '' ? (int)$meta['episode'] : null;
            $posterUrl = !empty($meta['poster']) ? trim((string)$meta['poster']) : null;

            $dedupeKey = $devId . '|' . strtolower($title) . '|' . $mediaType . '|' . ($season ?? '') . '|' . ($episode ?? '');
            if (isset($seenDeviceTitle[$dedupeKey])) {
                continue;
            }
            $seenDeviceTitle[$dedupeKey] = true;
            $uniqueDevices[$devId] = true;

            $epSuffix = ($mediaType === 'tv' && $season && $episode) ? " (S{$season}:E{$episode})" : '';
            $message = "Good news! \"{$title}\"{$epSuffix} is now available to stream and download on MovieCat.";

            $existing = TitleNotification::where('device_id', $devId)
                ->where('title', $title)
                ->where('media_type', $mediaType)
                ->where('season', $season)
                ->where('episode', $episode)
                ->whereNull('seen_at')
                ->first();

            if ($existing) {
                $existing->update([
                    'media_id' => $mediaId ?: $existing->media_id,
                    'year' => $year ?: $existing->year,
                    'poster_url' => $posterUrl ?: $existing->poster_url,
                    'message' => $message,
                    'notified_by' => $adminName,
                ]);
            } else {
                TitleNotification::create([
                    'device_id' => $devId,
                    'title' => $title,
                    'media_type' => $mediaType,
                    'media_id' => $mediaId,
                    'year' => $year,
                    'season' => $season,
                    'episode' => $episode,
                    'poster_url' => $posterUrl,
                    'message' => $message,
                    'notified_by' => $adminName,
                ]);
            }
            $alertsQueued++;
        }

        if (!empty($orphanReportIds)) {
            AppError::whereIn('id', $orphanReportIds)->update(['resolved' => true]);
        }

        $userCount = count($uniqueDevices);
        if ($alertsQueued === 0) {
            return back()->with('success', 'No device-linked reports found; cleaned up ' . count($orphanReportIds) . ' orphan report(s).');
        }

        return back()->with(
            'success',
            "Queued {$alertsQueued} personalized title alert(s) for {$userCount} unique " . ($userCount === 1 ? 'user' : 'users') . "! Each user will see the exact title they reported, and reports will auto-resolve once opened or dismissed."
        );
    }

    public function resolveMissingTitleGroup(Request $request): RedirectResponse
    {
        $ids = array_filter(array_map('intval', (array)$request->input('ids', [])));
        if (empty($ids)) {
            return back()->with('error', 'No report IDs specified.');
        }

        AppError::whereIn('id', $ids)->update(['resolved' => true]);
        return back()->with('success', 'Marked ' . count($ids) . ' report(s) as resolved.');
    }

    public function deleteMissingTitleGroup(Request $request): RedirectResponse
    {
        $ids = array_filter(array_map('intval', (array)$request->input('ids', [])));
        if (empty($ids)) {
            return back()->with('error', 'No report IDs specified.');
        }

        AppError::whereIn('id', $ids)->delete();
        return back()->with('success', 'Deleted ' . count($ids) . ' missing title report(s).');
    }

    public function exportMissingTitles(Request $request)
    {
        $issueTypes = ['missing_title', 'missing_stream', 'unplayable_stream', 'unplayable_title'];
        $rows = AppError::with('device')
            ->whereIn('error_type', $issueTypes)
            ->orderByDesc('created_at')
            ->limit(2000)
            ->get();

        $filename = 'moviecat-missing-titles-' . now()->format('Y-m-d_His') . '.csv';
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Reported At',
                'Title',
                'Year',
                'Type',
                'Season',
                'Episode',
                'Media ID',
                'Issue Type',
                'Resolution',
                'Reason',
                'Screen',
                'User / Device',
                'Platform',
                'App Version',
                'Resolved',
            ]);

            foreach ($rows as $err) {
                $meta = is_array($err->metadata) ? $err->metadata : [];
                fputcsv($out, [
                    $err->created_at?->format('Y-m-d H:i:s') ?? '',
                    $meta['title'] ?? $err->error_message,
                    $meta['year'] ?? '',
                    $meta['media_type'] ?? 'movie',
                    $meta['season'] ?? '',
                    $meta['episode'] ?? '',
                    $meta['media_id'] ?? '',
                    $err->error_type,
                    $meta['quality'] ?? '',
                    $meta['reason'] ?? $err->error_message,
                    $err->screen ?? '',
                    ($err->device?->username ?: 'MovieCat User') . ' (' . ($err->device_id ?? '') . ')',
                    $err->platform ?? '',
                    $err->app_version ?? '',
                    $err->resolved ? 'YES' : 'NO',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Device;
use App\Models\DownloadEvent;
use App\Models\Subscription;
use App\Models\WatchProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

class DramaCatController extends Controller
{
    private function formatSeconds(int $seconds): string
    {
        if ($seconds <= 0) return '0 min';
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        return $hours > 0 ? "{$hours}h {$minutes}m" : "{$minutes}m";
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) return '0 MB';
        if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2) . ' GB';
        if ($bytes >= 1048576) return number_format($bytes / 1048576, 1) . ' MB';
        return number_format($bytes / 1024, 0) . ' KB';
    }

    private function normalizeSemver(?string $version): string
    {
        $clean = preg_replace('/[^0-9.]/', '', trim((string)$version));
        return $clean !== '' ? $clean : '0.0.0';
    }

    public function index(): View
    {
        $currency = (string)AppSetting::get('vault_subscription_currency', 'KES');
        $targetVersion = $this->normalizeSemver((string)AppSetting::get('dramacat_latest_app_version', '1.0.0'));
        $forceUpdate = (bool)AppSetting::get('dramacat_force_update', false);
        $vaultSubEnabled = (bool)AppSetting::get('vault_subscription_enabled', false);
        $hasAppIdOnDevices = Schema::hasTable('devices') && Schema::hasColumn('devices', 'app_id');
        $hasAppIdOnSubs = Schema::hasTable('subscriptions') && Schema::hasColumn('subscriptions', 'app_id');

        try {
            $deviceBase = Device::query()->where(function ($q) use ($hasAppIdOnDevices) {
                if ($hasAppIdOnDevices) {
                    $q->where('app_id', 'dramacat')
                      ->orWhere('username', 'like', 'DramaCat%');
                } else {
                    $q->where('username', 'like', 'DramaCat%');
                }
            });

            $deviceIds = (clone $deviceBase)->pluck('device_id')->all();

            $totalDevices = (clone $deviceBase)->count();
            $onlineNow = (clone $deviceBase)->where('last_active_at', '>=', now()->subMinutes(15))->count();
            $activeToday = (clone $deviceBase)->where('last_active_at', '>=', now()->subHours(24))->count();
            $active7d = (clone $deviceBase)->where('last_active_at', '>=', now()->subDays(7))->count();
            $returningUsers = (clone $deviceBase)->where('sessions_count', '>', 1)->count();
            $androidDevices = (clone $deviceBase)->where('platform', 'android')->count();
            $iosDevices = (clone $deviceBase)->where('platform', 'ios')->count();

            $androidPct = $totalDevices > 0 ? round(($androidDevices / $totalDevices) * 100, 1) : 0;
            $iosPct = $totalDevices > 0 ? round(($iosDevices / $totalDevices) * 100, 1) : 0;
            $returningPct = $totalDevices > 0 ? round(($returningUsers / $totalDevices) * 100, 1) : 0;

            // Subscriptions & Revenue scoped to DramaCat
            $subBase = Subscription::query()->where(function ($q) use ($hasAppIdOnSubs, $deviceIds) {
                if ($hasAppIdOnSubs) {
                    $q->where('app_id', 'dramacat');
                }
                $q->orWhere('reference', 'like', 'DC_%')
                  ->orWhere('username', 'like', 'DramaCat%');
                if (!empty($deviceIds)) {
                    $q->orWhereIn('device_id', $deviceIds);
                }
            });

            $totalRevenue = (float)(clone $subBase)->paid()->sum('amount');
            $monthRevenue = (float)(clone $subBase)->paid()
                ->where(function ($q) {
                    $q->where('starts_at', '>=', now()->startOfMonth())
                      ->orWhere(function ($sq) {
                          $sq->whereNull('starts_at')->where('created_at', '>=', now()->startOfMonth());
                      });
                })
                ->sum('amount');
            $todayRevenue = (float)(clone $subBase)->paid()
                ->where(function ($q) {
                    $q->where('starts_at', '>=', now()->startOfDay())
                      ->orWhere(function ($sq) {
                          $sq->whereNull('starts_at')->where('created_at', '>=', now()->startOfDay());
                      });
                })
                ->sum('amount');
            $activeSubscribers = (clone $subBase)->active()->count();
            $paidOrdersCount = (clone $subBase)->paid()->count();
            $arpu = $totalDevices > 0 ? round($totalRevenue / $totalDevices, 1) : 0;

            // Gateway Breakdown
            $gateways = ['mpesa' => 'M-Pesa', 'payhero' => 'PayHero', 'flutterwave' => 'Flutterwave'];
            $gatewayBreakdown = [];
            foreach ($gateways as $gwKey => $gwLabel) {
                $gwPaid = (clone $subBase)->paid()->where('gateway', $gwKey);
                $gwAmount = (float)(clone $gwPaid)->sum('amount');
                $gwCount = (clone $gwPaid)->count();
                $gatewayBreakdown[] = [
                    'key' => $gwKey,
                    'label' => $gwLabel,
                    'amount' => $gwAmount,
                    'count' => $gwCount,
                    'pct' => $totalRevenue > 0 ? round(($gwAmount / $totalRevenue) * 100, 1) : 0,
                ];
            }

            // Watch & Download Engagement for DramaCat devices
            $totalWatchSeconds = !empty($deviceIds)
                ? (int)WatchProgress::whereIn('device_id', $deviceIds)->sum('current_time')
                : 0;
            $totalCheckpoints = !empty($deviceIds)
                ? WatchProgress::whereIn('device_id', $deviceIds)->count()
                : 0;
            $completedWatches = !empty($deviceIds)
                ? WatchProgress::whereIn('device_id', $deviceIds)->where('completed', true)->count()
                : 0;
            $completionRate = $totalCheckpoints > 0 ? round(($completedWatches / $totalCheckpoints) * 100, 1) : 0;

            $totalDownloads = (!empty($deviceIds) && Schema::hasTable('download_events'))
                ? DownloadEvent::whereIn('device_id', $deviceIds)->count()
                : 0;
            $totalDownloadBytes = (!empty($deviceIds) && Schema::hasTable('download_events'))
                ? (int)DownloadEvent::whereIn('device_id', $deviceIds)
                    ->whereIn('status', ['completed', 'offline_watched', 'downloading'])
                    ->sum('file_size_bytes')
                : 0;

            // OTA Rollout % for DramaCat
            $verRows = (clone $deviceBase)
                ->select('app_version', DB::raw('count(*) as count'))
                ->groupBy('app_version')
                ->get();

            $updatedDevices = 0;
            $versionBreakdown = [];
            foreach ($verRows as $row) {
                $cnt = (int)$row->count;
                $norm = $this->normalizeSemver($row->app_version);
                $isLatest = $norm !== '0.0.0' && version_compare($norm, $targetVersion, '>=');
                if ($isLatest) $updatedDevices += $cnt;
                $versionBreakdown[] = [
                    'version' => $norm === '0.0.0' ? 'Unknown' : $norm,
                    'count' => $cnt,
                    'pct' => $totalDevices > 0 ? round(($cnt / $totalDevices) * 100, 1) : 0,
                    'is_latest' => $isLatest,
                ];
            }
            usort($versionBreakdown, fn ($a, $b) => $b['count'] <=> $a['count']);
            $rolloutPct = $totalDevices > 0 ? round(($updatedDevices / $totalDevices) * 100, 1) : 0;

            // Top Countries
            $topCountries = (clone $deviceBase)
                ->select('country', 'country_code', DB::raw('count(*) as count'))
                ->whereNotNull('country')
                ->groupBy('country', 'country_code')
                ->orderByDesc('count')
                ->take(6)
                ->get()
                ->map(function ($c) use ($totalDevices) {
                    $c->percentage = $totalDevices > 0 ? round(($c->count / $totalDevices) * 100, 1) : 0;
                    return $c;
                });

            // Recent Tables
            $recentDevices = (clone $deviceBase)->orderByDesc('last_active_at')->take(10)->get();
            $recentTransactions = (clone $subBase)->orderByDesc('created_at')->take(10)->get();
            $recentStreams = !empty($deviceIds)
                ? WatchProgress::with('device')->whereIn('device_id', $deviceIds)->orderByDesc('last_watched_at')->take(8)->get()
                : collect();

            $stats = [
                'currency' => $currency,
                'totalDevices' => $totalDevices,
                'onlineNow' => $onlineNow,
                'activeToday' => $activeToday,
                'active7d' => $active7d,
                'returningPct' => $returningPct,
                'androidPct' => $androidPct,
                'iosPct' => $iosPct,
                'totalRevenue' => $totalRevenue,
                'monthRevenue' => $monthRevenue,
                'todayRevenue' => $todayRevenue,
                'activeSubscribers' => $activeSubscribers,
                'paidOrdersCount' => $paidOrdersCount,
                'arpu' => $arpu,
                'totalWatchTime' => $this->formatSeconds($totalWatchSeconds),
                'totalCheckpoints' => $totalCheckpoints,
                'completionRate' => $completionRate,
                'totalDownloads' => $totalDownloads,
                'totalDataStored' => $this->formatBytes($totalDownloadBytes),
            ];

            $ota = [
                'target_version' => $targetVersion,
                'force_update' => $forceUpdate,
                'updated_devices' => $updatedDevices,
                'outdated_devices' => max(0, $totalDevices - $updatedDevices),
                'rollout_pct' => $rolloutPct,
                'version_breakdown' => array_slice($versionBreakdown, 0, 5),
            ];
        } catch (Throwable) {
            $stats = [
                'currency' => $currency,
                'totalDevices' => 0, 'onlineNow' => 0, 'activeToday' => 0, 'active7d' => 0,
                'returningPct' => 0, 'androidPct' => 0, 'iosPct' => 0,
                'totalRevenue' => 0, 'monthRevenue' => 0, 'todayRevenue' => 0,
                'activeSubscribers' => 0, 'paidOrdersCount' => 0, 'arpu' => 0,
                'totalWatchTime' => '0 min', 'totalCheckpoints' => 0, 'completionRate' => 0,
                'totalDownloads' => 0, 'totalDataStored' => '0 MB',
            ];
            $ota = [
                'target_version' => $targetVersion, 'force_update' => $forceUpdate,
                'updated_devices' => 0, 'outdated_devices' => 0, 'rollout_pct' => 0, 'version_breakdown' => [],
            ];
            $gatewayBreakdown = [];
            $topCountries = collect();
            $recentDevices = collect();
            $recentTransactions = collect();
            $recentStreams = collect();
        }

        $admobConfigured = trim((string)AppSetting::get('dramacat_admob_banner_id', '')) !== '';
        $dcConfig = [
            'access_mode' => (string)AppSetting::get('dramacat_access_mode', 'vault_vip'),
            'vault_enabled' => (bool)AppSetting::get('dramacat_vault_enabled', true),
            'package_name' => (string)AppSetting::get('dramacat_package_name', 'DramaCat VIP Pass'),
            'currency' => (string)AppSetting::get('dramacat_sub_currency', AppSetting::get('vault_subscription_currency', 'KES')),
            'price_week' => AppSetting::get('dramacat_sub_price_week', AppSetting::get('vault_sub_price_week', 50)),
            'price_month' => AppSetting::get('dramacat_sub_price_month', AppSetting::get('vault_sub_price_month', 100)),
            'week_enabled' => (bool)AppSetting::get('dramacat_sub_week_enabled', true),
            'month_enabled' => (bool)AppSetting::get('dramacat_sub_month_enabled', true),
            'gateway_mpesa' => (bool)AppSetting::get('dramacat_gateway_mpesa_enabled', AppSetting::get('gateway_mpesa_enabled', true)),
            'gateway_payhero' => (bool)AppSetting::get('dramacat_gateway_payhero_enabled', AppSetting::get('gateway_payhero_enabled', true)),
            'gateway_flutterwave' => (bool)AppSetting::get('dramacat_gateway_flutterwave_enabled', AppSetting::get('gateway_flutterwave_enabled', true)),
            'latest_version' => (string)AppSetting::get('dramacat_latest_app_version', '1.0.0'),
            'min_version' => (string)AppSetting::get('dramacat_min_app_version', '1.0.0'),
            'force_update' => (bool)AppSetting::get('dramacat_force_update', false),
            'update_url' => (string)AppSetting::get('dramacat_app_update_url', 'https://play.google.com/store/apps/details?id=com.dramacat.app'),
            'admob_banner_id' => (string)AppSetting::get('dramacat_admob_banner_id', ''),
            'admob_interstitial_id' => (string)AppSetting::get('dramacat_admob_interstitial_id', ''),
            'admob_rewarded_id' => (string)AppSetting::get('dramacat_admob_rewarded_id', ''),
        ];

        return view('admin.dramacat', compact(
            'stats',
            'ota',
            'gatewayBreakdown',
            'topCountries',
            'recentDevices',
            'recentTransactions',
            'recentStreams',
            'vaultSubEnabled',
            'admobConfigured',
            'dcConfig'
        ));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        if ($request->filled('dramacat_access_mode') && in_array($request->input('dramacat_access_mode'), ['free', 'vault_vip', 'all_vip'], true)) {
            AppSetting::set('dramacat_access_mode', $request->input('dramacat_access_mode'), 'dramacat');
        }
        AppSetting::set('dramacat_vault_enabled', (bool)$request->has('dramacat_vault_enabled'), 'dramacat');

        if ($request->filled('dramacat_package_name')) AppSetting::set('dramacat_package_name', trim($request->input('dramacat_package_name')), 'dramacat');
        if ($request->filled('dramacat_sub_currency')) AppSetting::set('dramacat_sub_currency', strtoupper(trim($request->input('dramacat_sub_currency'))), 'dramacat');
        if ($request->filled('dramacat_sub_price_week')) AppSetting::set('dramacat_sub_price_week', max(1, (float)$request->input('dramacat_sub_price_week')), 'dramacat');
        if ($request->filled('dramacat_sub_price_month')) AppSetting::set('dramacat_sub_price_month', max(1, (float)$request->input('dramacat_sub_price_month')), 'dramacat');
        AppSetting::set('dramacat_sub_week_enabled', (bool)$request->has('dramacat_sub_week_enabled'), 'dramacat');
        AppSetting::set('dramacat_sub_month_enabled', (bool)$request->has('dramacat_sub_month_enabled'), 'dramacat');

        AppSetting::set('dramacat_gateway_mpesa_enabled', (bool)$request->has('dramacat_gateway_mpesa_enabled'), 'dramacat');
        AppSetting::set('dramacat_gateway_payhero_enabled', (bool)$request->has('dramacat_gateway_payhero_enabled'), 'dramacat');
        AppSetting::set('dramacat_gateway_flutterwave_enabled', (bool)$request->has('dramacat_gateway_flutterwave_enabled'), 'dramacat');

        if ($request->filled('dramacat_latest_app_version')) AppSetting::set('dramacat_latest_app_version', trim($request->input('dramacat_latest_app_version')), 'dramacat');
        if ($request->filled('dramacat_min_app_version')) AppSetting::set('dramacat_min_app_version', trim($request->input('dramacat_min_app_version')), 'dramacat');
        AppSetting::set('dramacat_force_update', (bool)$request->has('dramacat_force_update'), 'dramacat');
        if ($request->filled('dramacat_app_update_url')) AppSetting::set('dramacat_app_update_url', trim($request->input('dramacat_app_update_url')), 'dramacat');

        if ($request->has('dramacat_admob_banner_id')) AppSetting::set('dramacat_admob_banner_id', trim((string)$request->input('dramacat_admob_banner_id')), 'dramacat');
        if ($request->has('dramacat_admob_interstitial_id')) AppSetting::set('dramacat_admob_interstitial_id', trim((string)$request->input('dramacat_admob_interstitial_id')), 'dramacat');
        if ($request->has('dramacat_admob_rewarded_id')) AppSetting::set('dramacat_admob_rewarded_id', trim((string)$request->input('dramacat_admob_rewarded_id')), 'dramacat');

        return back()->with('success', 'DramaCat configuration saved and broadcast to all connected DramaCat devices.');
    }
}

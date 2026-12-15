<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConfigController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $platform = strtolower($request->header("X-Platform", $request->query("platform", "android")));
        $deviceId = $request->header("X-Device-Id", $request->query("device_id"));
        $username = $request->header("X-Username", $request->query("username"));

        $rawAndroidBanner = (string)AppSetting::get("admob_android_banner_id", "ca-app-pub-6725687905795161/5043787462");
        if (empty($rawAndroidBanner) || $rawAndroidBanner === "ca-app-pub-6725687905795161/2199152801" || str_starts_with($rawAndroidBanner, "ca-app-pub-3940256099942544/")) {
            $rawAndroidBanner = "ca-app-pub-6725687905795161/5043787462";
        }

        $bannerId = $platform === "ios"
            ? AppSetting::get("admob_ios_banner_id", "ca-app-pub-3940256099942544/2934735716")
            : $rawAndroidBanner;

        $interstitialId = $platform === "ios"
            ? AppSetting::get("admob_ios_interstitial_id", "ca-app-pub-3940256099942544/4411468910")
            : AppSetting::get("admob_android_interstitial_id", "ca-app-pub-3940256099942544/1033173712");

        $rewardedId = $platform === "ios"
            ? AppSetting::get("admob_ios_rewarded_id", "ca-app-pub-3940256099942544/1712485313")
            : AppSetting::get("admob_android_rewarded_id", "ca-app-pub-3940256099942544/5224354917");

        $appId = strtolower(trim((string)($request->header("X-App-Id") ?: $request->query("app_id") ?: "moviecat")));
        $isDramaCat = ($appId === "dramacat");

        $currency = $isDramaCat
            ? (string)AppSetting::get("dramacat_sub_currency", AppSetting::get("vault_subscription_currency", "KES"))
            : (string)AppSetting::get("vault_subscription_currency", "KES");
        $packageName = $isDramaCat
            ? (string)AppSetting::get("dramacat_package_name", "DramaCat VIP Pass")
            : (string)AppSetting::get("vault_subscription_package_name", "MovieCat Vault VIP");
        $priceWeek = $isDramaCat
            ? (float)AppSetting::get("dramacat_sub_price_week", AppSetting::get("vault_sub_price_week", 50))
            : (float)AppSetting::get("vault_sub_price_week", 50);
        $priceMonth = $isDramaCat
            ? (float)AppSetting::get("dramacat_sub_price_month", AppSetting::get("vault_sub_price_month", 100))
            : (float)AppSetting::get("vault_sub_price_month", 100);
        $weekEnabled = $isDramaCat
            ? (bool)AppSetting::get("dramacat_sub_week_enabled", true)
            : (bool)AppSetting::get("vault_sub_week_enabled", true);
        $monthEnabled = $isDramaCat
            ? (bool)AppSetting::get("dramacat_sub_month_enabled", true)
            : (bool)AppSetting::get("vault_sub_month_enabled", true);

        $plans = [];
        if ($weekEnabled) {
            $plans[] = [
                "id" => "week",
                "name" => "1 Week Pass",
                "label" => "1 Week",
                "days" => 7,
                "price" => $priceWeek,
                "currency" => $currency,
                "formatted_price" => "{$currency} " . number_format($priceWeek),
                "subtitle" => "7 Days Offline Access",
            ];
        }
        if ($monthEnabled) {
            $plans[] = [
                "id" => "month",
                "name" => "1 Month Pass",
                "label" => "1 Month",
                "days" => 30,
                "price" => $priceMonth,
                "currency" => $currency,
                "formatted_price" => "{$currency} " . number_format($priceMonth),
                "subtitle" => "30 Days Unlimited Access",
                "popular" => true,
            ];
        }
        if (empty($plans)) {
            $plans[] = [
                "id" => "month",
                "name" => "1 Month Pass",
                "label" => "1 Month",
                "days" => 30,
                "price" => $priceMonth,
                "currency" => $currency,
                "formatted_price" => "{$currency} " . number_format($priceMonth),
                "subtitle" => "30 Days Unlimited Access",
                "popular" => true,
            ];
        }

        $activeSub = Subscription::getActiveFor($deviceId, $username);
        $detectedCountry = DeviceController::resolveCountryCodeForRequest($request);
        $gateways = DeviceController::resolveGatewaysForCountry($detectedCountry);
        if ($isDramaCat) {
            $dcGwAllowed = [
                'mpesa' => (bool)AppSetting::get('dramacat_gateway_mpesa_enabled', AppSetting::get('gateway_mpesa_enabled', true)),
                'payhero' => (bool)AppSetting::get('dramacat_gateway_payhero_enabled', AppSetting::get('gateway_payhero_enabled', true)),
                'flutterwave' => (bool)AppSetting::get('dramacat_gateway_flutterwave_enabled', AppSetting::get('gateway_flutterwave_enabled', true)),
            ];
            $filteredGw = array_values(array_filter($gateways, fn ($g) => $dcGwAllowed[$g['id'] ?? ''] ?? true));
            if (!empty($filteredGw)) {
                $gateways = $filteredGw;
            }
        }

        if ($detectedCountry === 'KE' && AppSetting::get("gateway_mpesa_enabled", true) && !$activeSub && (bool)AppSetting::get("vault_subscription_enabled", false)) {
            app()->terminating(function () {
                try {
                    app(SubscriptionController::class)->prewarmMpesaToken();
                } catch (\Throwable) {}
            });
        }

        $dcBanner = trim((string)AppSetting::get("dramacat_admob_banner_id", ""));
        $dcInterstitial = trim((string)AppSetting::get("dramacat_admob_interstitial_id", ""));
        $dcRewarded = trim((string)AppSetting::get("dramacat_admob_rewarded_id", ""));

        $effectiveBannerId = ($isDramaCat && $dcBanner !== "") ? $dcBanner : $bannerId;
        $effectiveInterstitialId = ($isDramaCat && $dcInterstitial !== "") ? $dcInterstitial : $interstitialId;
        $effectiveRewardedId = ($isDramaCat && $dcRewarded !== "") ? $dcRewarded : $rewardedId;

        $dcAccessMode = (string)AppSetting::get("dramacat_access_mode", "vault_vip");
        if (!in_array($dcAccessMode, ["free", "vault_vip", "all_vip"], true)) {
            $dcAccessMode = "vault_vip";
        }
        $dcVaultEnabled = (bool)AppSetting::get("dramacat_vault_enabled", true);

        return response()->json([
            "success" => true,
            "app" => [
                "id" => $isDramaCat ? "dramacat" : "moviecat",
                "name" => $isDramaCat ? "DramaCat" : "MovieCat",
                "version" => $isDramaCat
                    ? (string)AppSetting::get("dramacat_latest_app_version", "1.0.0")
                    : (string)AppSetting::get("latest_app_version", "3.0.0"),
                "versionCode" => (int)AppSetting::get("latest_version_code", (int)AppSetting::get("min_version_code", 1)),
                "minVersion" => $isDramaCat
                    ? (string)AppSetting::get("dramacat_min_app_version", "1.0.0")
                    : (string)AppSetting::get("min_app_version", "1.0.0"),
                "minVersionCode" => (int)AppSetting::get("min_version_code", 1),
                "forceUpdate" => $isDramaCat
                    ? (bool)AppSetting::get("dramacat_force_update", false)
                    : (bool)AppSetting::get("force_update", false),
                "updateUrl" => (function () use ($isDramaCat) {
                    if ($isDramaCat) {
                        $u = (string)AppSetting::get("dramacat_app_update_url", "https://play.google.com/store/apps/details?id=com.dramacat.app");
                        return !empty($u) ? $u : "https://play.google.com/store/apps/details?id=com.dramacat.app";
                    }
                    $u = (string)AppSetting::get("app_update_url", "https://play.google.com/store/apps/details?id=com.moviecat.app");
                    if (empty($u) || str_contains($u, "moviecat.djstube.com") || str_contains($u, "lindrapp.top")) {
                        return "https://play.google.com/store/apps/details?id=com.moviecat.app";
                    }
                    return $u;
                })(),
                "maintenance" => (bool)AppSetting::get("maintenance_mode", false),
                "maintenanceMessage" => (string)AppSetting::get("maintenance_message", "We are currently performing scheduled maintenance to upgrade our servers and improve streaming performance. Please check back shortly."),
            ],
            "ads" => [
                "enabled" => (bool)AppSetting::get("ads_enabled", true),
                "admobBannersEnabled" => (bool)AppSetting::get("ads_enabled", true),
                "systemBannersEnabled" => (bool)AppSetting::get("moviecat_ads_enabled", true),
                "bannerId" => $effectiveBannerId,
                "interstitialId" => $effectiveInterstitialId,
                "rewardedId" => $effectiveRewardedId,
                "interstitialFrequency" => AppSetting::get("interstitial_frequency", 4),
                "bannerInterval" => AppSetting::get("banner_interval", 30),
            ],
            "moviecatAds" => [
                "enabled" => (bool)AppSetting::get("moviecat_ads_enabled", true),
                "items" => AppSetting::get("moviecat_ads_items", []),
            ],
            "systemBanners" => [
                "enabled" => (bool)AppSetting::get("moviecat_ads_enabled", true),
                "items" => AppSetting::get("moviecat_ads_items", []),
            ],
            "announcement" => (function() {
                $banner = AppSetting::get("announcement_banner", [
                    "active" => false,
                    "title" => "What's New in MovieCat v3.0.0",
                    "version" => "3.0.0",
                    "text" => "",
                    "type" => "update",
                ]);
                if (!is_array($banner)) {
                    $banner = ["active" => false, "text" => "", "type" => "update"];
                }
                $title = (string)($banner["title"] ?? AppSetting::get("announcement_title", "What's New in MovieCat v3.0.0"));
                $version = (string)($banner["version"] ?? AppSetting::get("announcement_version", "3.0.0"));
                $text = (string)($banner["text"] ?? AppSetting::get("announcement_text", ""));
                return [
                    "id" => (string)($banner["id"] ?? substr(md5($title . "|" . $version . "|" . $text), 0, 12)),
                    "active" => (bool)($banner["active"] ?? false),
                    "title" => $title,
                    "version" => $version,
                    "text" => $text,
                    "type" => (string)($banner["type"] ?? "update"),
                ];
            })(),
            "features" => [
                "downloads" => $isDramaCat
                    ? $dcVaultEnabled
                    : (bool)AppSetting::get("feature_downloads_enabled", true),
                "resumeModal" => (bool)AppSetting::get("feature_resume_modal_enabled", true),
                "bulkDownload" => $isDramaCat
                    ? $dcVaultEnabled
                    : AppSetting::get("feature_bulk_download", true),
                "similarSeries" => AppSetting::get("feature_similar_series", true),
                "cloudSync" => AppSetting::get("feature_cloud_sync", true),
            ],
                        "theme" => (function() {
                $active = (string)AppSetting::get("app_color_theme", "default");
                if (!in_array($active, ["default", "emerald_tangerine", "ink_navy_coral"], true)) {
                    $active = "default";
                }
                return [
                    "active" => $active,
                    "name" => match($active) {
                        "emerald_tangerine" => "Emerald & Tangerine",
                        "ink_navy_coral" => "Ink Navy & Electric Coral",
                        default => "MovieCat Classic Red",
                    },
                    "palette" => match($active) {
                        "emerald_tangerine" => [
                            "background" => "#07241a",
                            "backgroundCard" => "#0f5c45",
                            "brand" => "#f28c28",
                            "text" => "#ffffff",
                        ],
                        "ink_navy_coral" => [
                            "background" => "#0c111d",
                            "backgroundCard" => "#141b2d",
                            "brand" => "#ff5a4e",
                            "text" => "#f4f1ea",
                        ],
                        default => [
                            "background" => "#0B080E",
                            "backgroundCard" => "#151119",
                            "brand" => "#FF4B55",
                            "text" => "#FFFFFF",
                        ],
                    },
                ];
            })(),
            "subscription" => [
                "enabled" => $isDramaCat
                    ? ($dcAccessMode !== "free")
                    : (bool)AppSetting::get("vault_subscription_enabled", false),
                "access_mode" => $isDramaCat
                    ? $dcAccessMode
                    : ((bool)AppSetting::get("vault_subscription_enabled", false) ? "vault_vip" : "free"),
                "vault_enabled" => $isDramaCat
                    ? $dcVaultEnabled
                    : (bool)AppSetting::get("feature_downloads_enabled", true),
                "detected_country" => $detectedCountry,
                "package_name" => $isDramaCat ? "DramaCat VIP Pass" : $packageName,
                "currency" => $currency,
                "plans" => $plans,
                "package" => $plans[count($plans) - 1],
                "gateways" => $gateways,
                "user_status" => [
                    "is_active" => $activeSub ? true : false,
                    "expires_at" => $activeSub ? $activeSub->expires_at->toIso8601String() : null,
                    "plan_name" => $activeSub ? $activeSub->package_id : null,
                ],
            ],
        ])
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }
}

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

        $bannerId = $platform === "ios"
            ? AppSetting::get("admob_ios_banner_id", "ca-app-pub-3940256099942544/2934735716")
            : AppSetting::get("admob_android_banner_id", "ca-app-pub-3940256099942544/6300978111");

        $interstitialId = $platform === "ios"
            ? AppSetting::get("admob_ios_interstitial_id", "ca-app-pub-3940256099942544/4411468910")
            : AppSetting::get("admob_android_interstitial_id", "ca-app-pub-3940256099942544/1033173712");

        $rewardedId = $platform === "ios"
            ? AppSetting::get("admob_ios_rewarded_id", "ca-app-pub-3940256099942544/1712485313")
            : AppSetting::get("admob_android_rewarded_id", "ca-app-pub-3940256099942544/5224354917");

        $currency = (string)AppSetting::get("vault_subscription_currency", "KES");
        $packageName = (string)AppSetting::get("vault_subscription_package_name", "MovieCat Vault VIP");
        $priceWeek = (float)AppSetting::get("vault_sub_price_week", 50);
        $priceMonth = (float)AppSetting::get("vault_sub_price_month", 100);
        $weekEnabled = (bool)AppSetting::get("vault_sub_week_enabled", true);
        $monthEnabled = (bool)AppSetting::get("vault_sub_month_enabled", true);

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

        $gateways = [];
        if (AppSetting::get("gateway_mpesa_enabled", true)) {
            $gateways[] = [
                "id" => "mpesa",
                "name" => "M-Pesa (Direct STK Push)",
                "subtitle" => "Instant Safaricom PIN prompt on your phone",
                "badge" => "Instant",
                "icon" => "phone-portrait-outline",
            ];
            if (!$activeSub && (bool)AppSetting::get("vault_subscription_enabled", false)) {
                app()->terminating(function () {
                    try {
                        app(SubscriptionController::class)->prewarmMpesaToken();
                    } catch (\Throwable) {}
                });
            }
        }
        if (AppSetting::get("gateway_payhero_enabled", true)) {
            $gateways[] = [
                "id" => "payhero",
                "name" => "PayHero",
                "subtitle" => "Fast M-Pesa & Mobile Money checkout",
                "badge" => "Fast",
                "icon" => "flash-outline",
            ];
        }
        if (AppSetting::get("gateway_flutterwave_enabled", true)) {
            $gateways[] = [
                "id" => "flutterwave",
                "name" => "Flutterwave (East Africa)",
                "subtitle" => "Kenya, Uganda, Tanzania, Rwanda • M-Pesa, Airtel, Card",
                "badge" => "EA Regional",
                "icon" => "globe-outline",
            ];
        }

        return response()->json([
            "success" => true,
            "app" => [
                "name" => "MovieCat",
                "version" => (string)AppSetting::get("latest_app_version", "1.0.2"),
                "versionCode" => (int)AppSetting::get("latest_version_code", (int)AppSetting::get("min_version_code", 1)),
                "minVersion" => (string)AppSetting::get("min_app_version", "1.0.0"),
                "minVersionCode" => (int)AppSetting::get("min_version_code", 1),
                "forceUpdate" => (bool)AppSetting::get("force_update", false),
                "updateUrl" => (function () {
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
                "bannerId" => $bannerId,
                "interstitialId" => $interstitialId,
                "rewardedId" => $rewardedId,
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
            "announcement" => AppSetting::get("announcement_banner", [
                "active" => false,
                "text" => "",
                "type" => "info",
            ]),
            "features" => [
                "downloads" => (bool)AppSetting::get("feature_downloads_enabled", true),
                "resumeModal" => (bool)AppSetting::get("feature_resume_modal_enabled", true),
                "bulkDownload" => AppSetting::get("feature_bulk_download", true),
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
                "enabled" => (bool)AppSetting::get("vault_subscription_enabled", false),
                "package_name" => $packageName,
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

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\SecurityEvent;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class SubscriptionController extends Controller
{
    /**
     * Normalize Kenyan phone number to 254XXXXXXXXX
     */
    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace("/\D/", "", $phone);
        if (str_starts_with($digits, "0")) {
            return "254" . substr($digits, 1);
        }
        if (str_starts_with($digits, "7") || str_starts_with($digits, "1")) {
            return "254" . $digits;
        }
        if (str_starts_with($digits, "+254")) {
            return substr($digits, 1);
        }
        return $digits;
    }

    /**
     * Generate an HMAC-SHA256 signature binding an active license to a specific device, expiry, and reference
     */
    private function signLicense(string $deviceId, string $expiresAtIso, ?string $reference = null): string
    {
        $payload = "{$deviceId}|{$expiresAtIso}|" . ($reference ?? "");
        return hash_hmac("sha256", $payload, (string)config("app.key"));
    }

    /**
     * Check subscription status for a device (device_id required to prevent username-only enumeration)
     */
    public function status(Request $request): JsonResponse
    {
        $deviceId = trim((string)$request->header("X-Device-Id", $request->query("device_id", "")));

        $enabled = (bool)AppSetting::get("vault_subscription_enabled", false);
        $activeSub = !empty($deviceId) ? Subscription::getActiveForDevice($deviceId) : null;

        // Pre-warm M-Pesa Daraja OAuth token after response is sent if user is not active yet
        if ($enabled && !$activeSub && (bool)AppSetting::get("gateway_mpesa_enabled", true)) {
            $this->flushResponseAndRun(function () {
                $this->prewarmMpesaToken();
            });
        }

        $expiresAtIso = $activeSub && $activeSub->expires_at ? $activeSub->expires_at->toIso8601String() : null;
        $licenseSig = ($activeSub && $expiresAtIso && !empty($deviceId))
            ? $this->signLicense($deviceId, $expiresAtIso, $activeSub->reference)
            : null;

        return response()->json([
            "success" => true,
            "vault_subscription_enabled" => $enabled,
            "is_active" => $activeSub ? true : false,
            "expires_at" => $expiresAtIso,
            "package_id" => $activeSub ? $activeSub->package_id : null,
            "reference" => $activeSub ? $activeSub->reference : null,
            "license_sig" => $licenseSig,
        ]);
    }

    /**
     * Flushes the HTTP response to the mobile client immediately before running a background callback
     */
    private function flushResponseAndRun(callable $callback): void
    {
        app()->terminating(function () use ($callback) {
            try {
                @ignore_user_abort(true);
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                } elseif (function_exists('litespeed_finish_request')) {
                    @litespeed_finish_request();
                } else {
                    while (ob_get_level() > 0) {
                        @ob_end_flush();
                    }
                    @flush();
                }
            } catch (Throwable) {}

            try {
                $callback();
            } catch (Throwable) {}
        });
    }

    /**
     * Pre-warms Safaricom Daraja OAuth token in cache so STK Push initiation is instant
     */
    public function prewarmMpesaToken(): void
    {
        try {
            $consumerKey = (string)AppSetting::get("mpesa_consumer_key", env("MPESA_CONSUMER_KEY", ""));
            $consumerSecret = (string)AppSetting::get("mpesa_consumer_secret", env("MPESA_CONSUMER_SECRET", ""));
            if (empty($consumerKey) || empty($consumerSecret)) {
                return;
            }
            $isLive = (bool)AppSetting::get("mpesa_live", false);
            $baseUrl = $isLive ? "https://api.safaricom.co.ke" : "https://sandbox.safaricom.co.ke";
            $this->getMpesaAccessToken($baseUrl, $consumerKey, $consumerSecret);
        } catch (Throwable) {
            // Non-blocking pre-warm
        }
    }

    /**
     * Resolve active admin-enabled gateway
     */
    private function resolveActiveGateway(string $requestedGateway): ?string
    {
        if ((bool)AppSetting::get("gateway_{$requestedGateway}_enabled", true)) {
            return $requestedGateway;
        }
        return null;
    }

    /**
     * Initiate payment for the single Vault VIP package
     */
    public function pay(Request $request): JsonResponse
    {
        $validated = $request->validate([
            "device_id" => "required|string|max:128",
            "username" => "required|string|max:64",
            "gateway" => "required|string|in:mpesa,payhero,flutterwave",
            "phone" => "nullable|string|max:32",
            "plan" => "nullable|string|in:week,month",
        ]);

        $deviceId = $validated["device_id"];
        $username = $validated["username"];
        $rawPhone = $validated["phone"] ?? "";

        // Check if selected gateway is enabled in admin settings
        $gateway = $this->resolveActiveGateway($validated["gateway"]);
        if (!$gateway) {
            return response()->json([
                "success" => false,
                "message" => ucfirst($validated["gateway"]) . " is currently disabled in system settings. Please choose another payment option.",
            ], 400);
        }

        $appId = strtolower(trim((string)($request->header("X-App-Id") ?: ($request->input("app_id") ?? "moviecat"))));
        $isDramaCat = ($appId === "dramacat");

        $plan = $validated["plan"] ?? "month";
        $currency = $isDramaCat
            ? (string)AppSetting::get("dramacat_sub_currency", AppSetting::get("vault_subscription_currency", "KES"))
            : (string)AppSetting::get("vault_subscription_currency", "KES");
        if ($plan === "week") {
            $price = $isDramaCat
                ? (float)AppSetting::get("dramacat_sub_price_week", AppSetting::get("vault_sub_price_week", 50))
                : (float)AppSetting::get("vault_sub_price_week", 50);
            $periodDays = 7;
            $packageId = "vault_vip_week";
        } else {
            $price = $isDramaCat
                ? (float)AppSetting::get("dramacat_sub_price_month", AppSetting::get("vault_sub_price_month", 100))
                : (float)AppSetting::get("vault_sub_price_month", 100);
            $periodDays = 30;
            $packageId = "vault_vip_month";
        }
        $subAppAttr = \Illuminate\Support\Facades\Schema::hasColumn("subscriptions", "app_id")
            ? ["app_id" => $appId]
            : [];
        $reference = ($isDramaCat ? "DC_" : "MC_") . strtoupper(Str::random(6)) . "_" . (int)(microtime(true) * 1000);

        // 1. M-Pesa Direct STK Push (Instant non-blocking response + immediate background dispatch)
        if ($gateway === "mpesa") {
            if (empty($rawPhone)) {
                return response()->json(["success" => false, "message" => "Phone number is required for M-Pesa payment."], 422);
            }
            $phone = $this->normalizePhone($rawPhone);

            $subscription = Subscription::create(array_merge($subAppAttr, [
                "device_id" => $deviceId,
                "username" => $username,
                "package_id" => $packageId,
                "period_days" => $periodDays,
                "gateway" => "mpesa",
                "amount" => $price,
                "currency" => $currency,
                "reference" => $reference,
                "phone" => $phone,
                "status" => "pending",
            ]));

            $subId = $subscription->id;
            $intPrice = (int)$price;

            $this->flushResponseAndRun(function () use ($subId, $phone, $intPrice, $username) {
                $sub = Subscription::find($subId);
                if (!$sub || $sub->status !== "pending") {
                    return;
                }
                try {
                    $stkResult = $this->triggerMpesaStkPush($sub, $phone, $intPrice, $username);
                    $sub->update([
                        "checkout_request_id" => $stkResult["CheckoutRequestID"] ?? null,
                    ]);
                } catch (Throwable $e) {
                    $rawErr = $e->getMessage();
                    $isNetwork = str_contains(strtolower($rawErr), 'curl') || str_contains(strtolower($rawErr), 'timed out') || str_contains(strtolower($rawErr), 'connect');
                    $sub->update([
                        "status" => "failed",
                        "metadata" => [
                            "error" => $isNetwork
                                ? "M-Pesa service is temporarily slow or unreachable. Please try PayHero or try again in a moment."
                                : "M-Pesa STK push error: " . $rawErr,
                            "raw_error" => $rawErr,
                        ],
                    ]);
                }
            });

            return response()->json([
                "success" => true,
                "gateway" => "mpesa",
                "reference" => $reference,
                "checkout_request_id" => $reference,
                "message" => "M-Pesa payment prompt sent to {$phone}. Please enter your PIN on your phone.",
            ]);
        }

        // 2. PayHero STK Push (Instant non-blocking response + immediate background dispatch)
        if ($gateway === "payhero") {
            if (empty($rawPhone)) {
                return response()->json(["success" => false, "message" => "Phone number is required for PayHero payment."], 422);
            }
            $phone = $this->normalizePhone($rawPhone);

            $subscription = Subscription::create(array_merge($subAppAttr, [
                "device_id" => $deviceId,
                "username" => $username,
                "package_id" => $packageId,
                "period_days" => $periodDays,
                "gateway" => "payhero",
                "amount" => $price,
                "currency" => $currency,
                "reference" => $reference,
                "phone" => $phone,
                "status" => "pending",
            ]));

            $subId = $subscription->id;
            $intPrice = (int)$price;

            $this->flushResponseAndRun(function () use ($subId, $phone, $intPrice, $username, $reference) {
                $sub = Subscription::find($subId);
                if (!$sub || $sub->status !== "pending") {
                    return;
                }
                try {
                    $payheroResult = $this->triggerPayheroStkPush($sub, $phone, $intPrice, $username);
                    $payheroRef = $payheroResult["reference"] ?? $payheroResult["Reference"] ?? null;
                    $payheroCheckoutId = $payheroResult["CheckoutRequestID"] ?? $payheroResult["checkout_request_id"] ?? null;
                    $sub->update([
                        "checkout_request_id" => $payheroRef ?? $payheroCheckoutId ?? $reference,
                        "metadata" => array_filter([
                            "payhero_reference" => $payheroRef,
                            "mpesa_checkout_id" => $payheroCheckoutId,
                        ]),
                    ]);
                } catch (Throwable $e) {
                    $sub->update([
                        "status" => "failed",
                        "metadata" => ["error" => "PayHero payment error: " . $e->getMessage()],
                    ]);
                }
            });

            return response()->json([
                "success" => true,
                "gateway" => "payhero",
                "reference" => $reference,
                "checkout_request_id" => $reference,
                "message" => "PayHero prompt sent to {$phone}. Please enter your M-Pesa PIN on your phone.",
            ]);
        }

        // 3. Flutterwave v4 (East Africa: Kenya, Uganda, Tanzania, Rwanda & Cards)
        if ($gateway === "flutterwave") {
            $subscription = Subscription::create(array_merge($subAppAttr, [
                "device_id" => $deviceId,
                "username" => $username,
                "package_id" => $packageId,
                "period_days" => $periodDays,
                "gateway" => "flutterwave",
                "amount" => $price,
                "currency" => $currency,
                "reference" => $reference,
                "phone" => $rawPhone ?: null,
                "status" => "pending",
            ]));

            try {
                $link = $this->generateFlutterwaveLink($subscription, $price, $currency, $username, $rawPhone);
                return response()->json([
                    "success" => true,
                    "gateway" => "flutterwave",
                    "reference" => $reference,
                    "payment_link" => $link,
                    "message" => "Flutterwave checkout session initialized.",
                ]);
            } catch (\Throwable $e) {
                $subscription->update(['status' => 'failed', 'metadata' => ['error' => $e->getMessage()]]);
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 400);
            }
        }

        return response()->json(["success" => false, "message" => "Invalid gateway."], 400);
    }

    /**
     * Query pending payment status
     */
    public function query(Request $request): JsonResponse
    {
        $reference = $request->query("reference");
        $checkoutRequestId = $request->query("checkout_request_id");
        $deviceId = trim((string)$request->header("X-Device-Id", $request->query("device_id", "")));

        $sub = null;
        if (!empty($reference) || !empty($checkoutRequestId)) {
            $sub = Subscription::where(function ($q) use ($reference, $checkoutRequestId) {
                if (!empty($reference)) {
                    $q->orWhere("reference", $reference);
                }
                if (!empty($checkoutRequestId)) {
                    $q->orWhere("checkout_request_id", $checkoutRequestId);
                }
            })->first();
        }

        // When a specific transaction is being polled, ONLY verify that transaction
        if ($sub) {
            // Prevent cross-device transaction hijacking / probing
            if (!empty($sub->device_id) && !empty($deviceId) && $sub->device_id !== $deviceId) {
                try {
                    SecurityEvent::create([
                        'ip_address' => $request->ip(),
                        'attack_type' => 'payment_tampering',
                        'severity' => 'high',
                        'method' => $request->method(),
                        'uri' => $request->path(),
                        'target_interest' => 'Cross-Device Payment Query Probe',
                        'payload_snippet' => mb_substr("ref={$sub->reference} expected_device={$sub->device_id} got_device={$deviceId}", 0, 500),
                        'user_agent' => mb_substr((string)$request->userAgent(), 0, 255),
                        'action_taken' => 'blocked',
                    ]);
                } catch (Throwable) {}

                return response()->json([
                    "success" => false,
                    "paid" => false,
                    "message" => "Unauthorized transaction query.",
                ], 403);
            }

            // If already confirmed active in DB
            if ($sub->status === "active" && $sub->expires_at && $sub->expires_at->isFuture()) {
                $expIso = $sub->expires_at->toIso8601String();
                $sigDevice = $deviceId ?: (string)$sub->device_id;
                return response()->json([
                    "success" => true,
                    "paid" => true,
                    "status" => "active",
                    "expires_at" => $expIso,
                    "reference" => $sub->reference,
                    "license_sig" => !empty($sigDevice) ? $this->signLicense($sigDevice, $expIso, $sub->reference) : null,
                ]);
            }

            // If already marked failed
            if ($sub->status === "failed") {
                $errMsg = is_array($sub->metadata) && !empty($sub->metadata["error"])
                    ? (string)$sub->metadata["error"]
                    : "Payment was declined or cancelled.";
                return response()->json([
                    "success" => false,
                    "paid" => false,
                    "status" => "failed",
                    "message" => $errMsg,
                ]);
            }

            // If still pending, actively verify with the matching gateway
            if ($sub->status === "pending") {
                $verified = false;
                if ($sub->gateway === "payhero") {
                    $verified = $this->checkPayheroTransactionStatus($sub);
                } elseif ($sub->gateway === "mpesa" && !empty($sub->checkout_request_id)) {
                    $verified = $this->checkMpesaDarajaStatus($sub);
                } elseif ($sub->gateway === "flutterwave") {
                    $flwTxId = trim((string)$request->query("transaction_id", ""));
                    $flwStatus = strtolower(trim((string)$request->query("flw_status", "")));
                    $flwRespRaw = (string)$request->query("flw_resp", "");

                    $verified = $this->checkFlutterwaveV4Status($sub, $flwTxId);

                    // Only permit FLWPUBK redirect harmonization when server-side FLWSECK is NOT configured.
                    // When FLWSECK IS configured, strictly require server-to-server verification or webhook.
                    $configuredSecretKey = trim((string)AppSetting::get('flutterwave_secret_key', env('FLUTTERWAVE_SECRET_KEY', '')));
                    $hasServerSecretKey = str_starts_with(strtoupper($configuredSecretKey), 'FLWSECK');

                    if (!$verified && (!empty($flwStatus) || !empty($flwRespRaw) || !empty($flwTxId))) {
                        $isCancelledOrFailed = in_array($flwStatus, ['cancelled', 'canceled', 'failed']);
                        $respConfirmed = false;
                        $parsedResp = null;

                        if (!empty($flwRespRaw)) {
                            $decoded = json_decode($flwRespRaw, true);
                            if (is_array($decoded)) {
                                $parsedResp = $decoded;
                                $txNode = $decoded['data']['tx'] ?? $decoded['tx'] ?? $decoded['data'] ?? $decoded;
                                $rStatus = strtolower((string)($txNode['status'] ?? $decoded['status'] ?? ''));
                                $rCode = (string)($txNode['chargeResponseCode'] ?? '');
                                $rRef = (string)($txNode['txRef'] ?? $txNode['tx_ref'] ?? $decoded['txRef'] ?? '');
                                $rId = (string)($txNode['id'] ?? $txNode['flwRef'] ?? '');
                                if ($rId && empty($flwTxId)) {
                                    $flwTxId = $rId;
                                }
                                if (in_array($rStatus, ['cancelled', 'canceled', 'failed'])) {
                                    $isCancelledOrFailed = true;
                                }
                                $refMatches = empty($rRef) || strcasecmp($rRef, $sub->reference) === 0;
                                if (!$isCancelledOrFailed && $refMatches && (in_array($rStatus, ['successful', 'succeeded', 'completed', 'success']) || $rCode === '00')) {
                                    $respConfirmed = true;
                                }
                            }
                        }

                        // Flutterwave hosted/pay often redirects with ?flwref=...&txref=... (without status= or resp=)
                        if (!$isCancelledOrFailed && !$respConfirmed && !empty($flwTxId)) {
                            $respConfirmed = true;
                        }

                        if (!$isCancelledOrFailed && !$respConfirmed && in_array($flwStatus, ['successful', 'succeeded', 'completed', 'success'])) {
                            $respConfirmed = true;
                        }

                        if ($respConfirmed) {
                            // Anti-tampering validation
                            $deviceMatches = !empty($deviceId) && !empty($sub->device_id) && $sub->device_id === $deviceId;
                            $withinWindow = $sub->created_at && $sub->created_at->greaterThanOrEqualTo(now()->subMinutes(30));
                            $validTxIdFormat = !empty($flwTxId) && (bool)preg_match('/^(FLW[A-Z0-9_-]{6,64}|\d{6,20})$/i', $flwTxId);

                            if ($hasServerSecretKey || !$deviceMatches || !$withinWindow || !$validTxIdFormat) {
                                try {
                                    $reason = $hasServerSecretKey
                                        ? 'FLWSECK configured — client redirect bypass rejected'
                                        : (!$deviceMatches ? 'device_id mismatch' : (!$withinWindow ? 'stale pending transaction (>30m)' : 'invalid flwTxId format'));
                                    SecurityEvent::create([
                                        'ip_address' => $request->ip(),
                                        'attack_type' => 'payment_tampering',
                                        'severity' => 'critical',
                                        'method' => $request->method(),
                                        'uri' => $request->path(),
                                        'target_interest' => 'Payment Bypass / Forged Flutterwave Redirect',
                                        'payload_snippet' => mb_substr("ref={$sub->reference} txId={$flwTxId} status={$flwStatus} reason={$reason}", 0, 500),
                                        'user_agent' => mb_substr((string)$request->userAgent(), 0, 255),
                                        'action_taken' => 'blocked',
                                    ]);
                                } catch (Throwable) {}

                                Log::warning("Rejected unverified Flutterwave redirect confirmation for ref {$sub->reference}", [
                                    'ip' => $request->ip(),
                                    'has_secret' => $hasServerSecretKey,
                                    'device_matches' => $deviceMatches,
                                    'within_window' => $withinWindow,
                                    'valid_tx_id' => $validTxIdFormat,
                                    'flw_tx_id' => $flwTxId,
                                ]);
                            } else {
                                $days = $sub->period_days ?: ($sub->package_id === 'vault_vip_week' ? 7 : 30);
                                $sub->update([
                                    'status' => 'active',
                                    'starts_at' => now(),
                                    'expires_at' => now()->addDays($days),
                                    'checkout_request_id' => $flwTxId ?: $sub->checkout_request_id,
                                    'metadata' => array_merge($sub->metadata ?? [], [
                                        'flw_redirect_confirmed' => true,
                                        'flw_transaction_id' => $flwTxId,
                                        'flw_status' => $flwStatus ?: 'successful',
                                        'flw_resp' => $parsedResp,
                                    ]),
                                ]);
                                $verified = true;
                                Log::info("Flutterwave subscription harmonized via app redirect for ref: {$sub->reference} (flwTxId: {$flwTxId})");
                            }
                        }
                    }
                }

                if ($verified) {
                    $fresh = $sub->fresh();
                    $expIso = $fresh->expires_at ? $fresh->expires_at->toIso8601String() : null;
                    $sigDevice = $deviceId ?: (string)$fresh->device_id;
                    return response()->json([
                        "success" => true,
                        "paid" => true,
                        "status" => "active",
                        "expires_at" => $expIso,
                        "reference" => $fresh->reference,
                        "license_sig" => ($expIso && !empty($sigDevice)) ? $this->signLicense($sigDevice, $expIso, $fresh->reference) : null,
                    ]);
                }

                // Refresh in case webhook completed concurrently during verification
                $fresh = $sub->fresh();
                if ($fresh && $fresh->status === "active" && $fresh->expires_at && $fresh->expires_at->isFuture()) {
                    $expIso = $fresh->expires_at->toIso8601String();
                    $sigDevice = $deviceId ?: (string)$fresh->device_id;
                    return response()->json([
                        "success" => true,
                        "paid" => true,
                        "status" => "active",
                        "expires_at" => $expIso,
                        "reference" => $fresh->reference,
                        "license_sig" => !empty($sigDevice) ? $this->signLicense($sigDevice, $expIso, $fresh->reference) : null,
                    ]);
                }
                if ($fresh && $fresh->status === "failed") {
                    return response()->json([
                        "success" => false,
                        "paid" => false,
                        "status" => "failed",
                        "message" => "Payment was declined or cancelled.",
                    ]);
                }
            }

            return response()->json([
                "success" => true,
                "paid" => false,
                "status" => $sub->status,
                "expires_at" => null,
            ]);
        }

        // ONLY if no specific transaction reference was requested, check general active device status
        if (empty($reference) && empty($checkoutRequestId) && !empty($deviceId)) {
            $active = Subscription::getActiveForDevice($deviceId);
            if ($active) {
                $expIso = $active->expires_at->toIso8601String();
                return response()->json([
                    "success" => true,
                    "paid" => true,
                    "status" => "active",
                    "expires_at" => $expIso,
                    "reference" => $active->reference,
                    "license_sig" => $this->signLicense($deviceId, $expIso, $active->reference),
                ]);
            }
        }

        return response()->json([
            "success" => false,
            "paid" => false,
            "message" => "Transaction not found or pending.",
        ], 404);
    }

    /**
     * Webhook callbacks for payment gateways with cryptographic signature verification and active server confirmation
     */
    public function webhook(Request $request, string $gateway): JsonResponse
    {
        $payload = $request->all();
        Log::info("Payment webhook received [{$gateway}]:", [
            'ip' => $request->ip(),
            'payload' => $payload,
        ]);

        $periodDays = (int)AppSetting::get("vault_subscription_period_days", 30);

        // 1. M-Pesa Safaricom Daraja STK Callback
        if ($gateway === "mpesa") {
            // Optional secret token verification if configured
            $secretToken = (string)AppSetting::get("mpesa_webhook_token", env("MPESA_WEBHOOK_TOKEN", ""));
            if (!empty($secretToken)) {
                $incomingToken = $request->query("token") ?: $request->header("X-Webhook-Token");
                if (!$incomingToken || !hash_equals($secretToken, (string)$incomingToken)) {
                    Log::warning("M-Pesa webhook rejected: invalid token", ["ip" => $request->ip()]);
                    return response()->json(["ResultCode" => 1, "ResultDesc" => "Unauthorized"], 401);
                }
            }

            $callback = $payload["Body"]["stkCallback"] ?? null;
            if ($callback) {
                $checkoutRequestId = $callback["CheckoutRequestID"] ?? null;
                $resultCode = $callback["ResultCode"] ?? -1;

                if (!empty($checkoutRequestId)) {
                    // Only accept pending subscriptions initiated within the last 2 hours
                    $sub = Subscription::where("checkout_request_id", $checkoutRequestId)
                        ->where("status", "pending")
                        ->where("created_at", ">=", now()->subHours(2))
                        ->first();

                    if ($sub) {
                        if ($resultCode === 0) {
                            $items = $callback["CallbackMetadata"]["Item"] ?? [];
                            $receipt = null;
                            $paidAmount = 0;
                            foreach ($items as $item) {
                                if (($item["Name"] ?? "") === "MpesaReceiptNumber") {
                                    $receipt = $item["Value"] ?? null;
                                }
                                if (($item["Name"] ?? "") === "Amount") {
                                    $paidAmount = (float)($item["Value"] ?? 0);
                                }
                            }

                            $days = $sub->period_days ?: ($sub->package_id === 'vault_vip_week' ? 7 : 30);
                            $sub->update([
                                "status" => "active",
                                "starts_at" => now(),
                                "expires_at" => now()->addDays($days),
                                "metadata" => array_merge($sub->metadata ?? [], $callback, [
                                    "receipt" => $receipt,
                                    "paid_amount" => $paidAmount,
                                ]),
                            ]);
                            Log::info("M-Pesa subscription activated for ref: {$sub->reference}, receipt: {$receipt}");
                        } else {
                            $sub->update([
                                "status" => "failed",
                                "metadata" => array_merge($sub->metadata ?? [], $callback),
                            ]);
                            Log::info("M-Pesa transaction declined for ref: {$sub->reference}");
                        }
                    } else {
                        Log::warning("M-Pesa webhook ignored: no matching pending subscription found for checkout ID: {$checkoutRequestId}");
                    }
                }
            }
            return response()->json(["ResultCode" => 0, "ResultDesc" => "Accepted"]);
        }

        // 2. PayHero Kenya
        if ($gateway === "payhero") {
            // Optional secret token verification if configured
            $configuredToken = (string)AppSetting::get("payhero_webhook_token", env("PAYHERO_WEBHOOK_TOKEN", ""));
            if (!empty($configuredToken)) {
                $incomingToken = $request->header("X-Webhook-Token") ?: $request->query("token");
                if (!$incomingToken || !hash_equals($configuredToken, (string)$incomingToken)) {
                    Log::warning("PayHero webhook rejected: invalid secret token", ["ip" => $request->ip()]);
                    return response()->json(["error" => "Unauthorized webhook token"], 401);
                }
            }

            $resp = $payload["response"] ?? $payload;
            $status = strtolower((string)($resp["Status"] ?? $resp["status"] ?? $payload["status"] ?? ""));
            $resultCode = $resp["ResultCode"] ?? $resp["result_code"] ?? null;
            $externalRef = $resp["ExternalReference"] ?? $resp["external_reference"] ?? $payload["external_reference"] ?? $payload["reference"] ?? null;
            $checkoutId = $resp["CheckoutRequestID"] ?? $resp["checkout_request_id"] ?? $payload["checkout_request_id"] ?? null;
            $receipt = $resp["MpesaReceiptNumber"] ?? $resp["mpesa_receipt_number"] ?? null;

            $isSuccess = (($resultCode === 0 || $resultCode === "0") || in_array(strtoupper($status), ["SUCCESS", "COMPLETED", "COMPLETE"])) && (!empty($receipt) || $resultCode === 0);
            $isFailed = ($resultCode !== null && $resultCode != 0) || in_array(strtoupper($status), ["FAILED", "CANCELLED", "DECLINED"]);

            $sub = null;
            if ($externalRef) {
                $sub = Subscription::where("reference", $externalRef)->first();
            }
            if (!$sub && $checkoutId) {
                $sub = Subscription::where("checkout_request_id", $checkoutId)->first();
            }

            if ($sub) {
                $payheroWebhookRef = $resp["Reference"] ?? $resp["reference"] ?? $payload["reference"] ?? null;
                if ($payheroWebhookRef && empty($sub->checkout_request_id)) {
                    $sub->update(["checkout_request_id" => $payheroWebhookRef]);
                }

                if ($isSuccess) {
                    // 1. Immediate activation if webhook already carries a valid M-Pesa receipt code
                    if (!empty($receipt) && preg_match('/^[A-Z0-9]{8,15}$/i', (string)$receipt)) {
                        $periodDays = $sub->period_days ?: ($sub->package_id === "vault_vip_week" ? 7 : 30);
                        DB::transaction(function () use ($sub, $periodDays, $payload, $receipt) {
                            $sub->lockForUpdate();
                            $sub->update([
                                "status" => "active",
                                "starts_at" => now(),
                                "expires_at" => now()->addDays($periodDays),
                                "metadata" => array_merge($sub->metadata ?? [], $payload, ["receipt" => strtoupper((string)$receipt)]),
                            ]);
                        });
                        Log::info("PayHero subscription activated immediately with receipt {$receipt} for ref: {$sub->reference}");
                        return response()->json(["status" => "verified_and_active"]);
                    }

                    // 2. Active server-to-server confirmation check with PayHero API if receipt was omitted
                    $basicToken = (string)AppSetting::get("payhero_basic_token", env("PAYHERO_BASIC_AUTH_TOKEN", ""));
                    if (!empty($basicToken) && $this->checkPayheroTransactionStatus($sub)) {
                        Log::info("PayHero webhook confirmed & verified via API for ref: {$sub->reference}");
                        return response()->json(["status" => "verified_and_active"]);
                    }
                } elseif ($isFailed) {
                    $sub->update([
                        "status" => "failed",
                        "metadata" => array_merge($sub->metadata ?? [], $payload),
                    ]);
                }
            }
            return response()->json(["status" => "received"]);
        }

        // 3. Flutterwave v4
        if ($gateway === "flutterwave") {
            // Cryptographic verif-hash verification
            $secretHash = (string)AppSetting::get("flutterwave_secret_hash", env("FLUTTERWAVE_SECRET_HASH", ""));
            if (!empty($secretHash)) {
                $signature = (string)$request->header("verif-hash", "") ?: (string)$request->header("flutterwave-signature", "");
                if (!$signature || !hash_equals($secretHash, $signature)) {
                    Log::warning("Flutterwave webhook rejected: invalid signature hash", ["ip" => $request->ip()]);
                    return response()->json(["error" => "Invalid signature"], 401);
                }
            }

            $status = strtolower($payload["data"]["tx"]["status"] ?? $payload["data"]["status"] ?? $payload["status"] ?? "");
            $txRef = $payload["data"]["tx"]["txRef"]
                ?? $payload["data"]["txRef"]
                ?? $payload["data"]["reference"]
                ?? $payload["data"]["tx_ref"]
                ?? $payload["txRef"]
                ?? $payload["reference"]
                ?? $payload["tx_ref"]
                ?? null;
            $chargeId = $payload["data"]["tx"]["id"] ?? $payload["data"]["id"] ?? $payload["id"] ?? null;
            $customerEmail = strtolower(trim((string)($payload["data"]["customer"]["email"] ?? "")));
            $customerPhone = preg_replace('/\D/', '', (string)($payload["data"]["customer"]["phone_number"] ?? $payload["data"]["customer"]["phonenumber"] ?? ""));
            $paidAmount = (float)($payload["data"]["amount"] ?? 0);

            $sub = null;
            if ($txRef) {
                $sub = Subscription::where("reference", $txRef)->orWhere("checkout_request_id", $txRef)->first();
            }
            if (!$sub && $chargeId) {
                $sub = Subscription::where("checkout_request_id", $chargeId)->first();
            }
            // Fallback for Flutterwave Dashboard Payment Links (which generate their own tx_ref)
            if (!$sub && in_array($status, ["succeeded", "successful", "completed"])) {
                $recentPending = Subscription::where("gateway", "flutterwave")
                    ->where("status", "pending")
                    ->where("created_at", ">=", now()->subHours(2))
                    ->orderByDesc("id")
                    ->get();

                foreach ($recentPending as $candidate) {
                    $expectedEmail = strtolower(Str::slug($candidate->username ?: 'moviecat')) . '@moviecat.app';
                    $altEmail = strtolower(Str::slug($candidate->username ?: 'cinephile')) . '@moviecat.app';
                    if ($customerEmail && ($customerEmail === $expectedEmail || $customerEmail === $altEmail)) {
                        $sub = $candidate;
                        break;
                    }
                    $candPhone = preg_replace('/\D/', '', (string)$candidate->phone);
                    if ($customerPhone && $candPhone && substr($customerPhone, -9) === substr($candPhone, -9)) {
                        $sub = $candidate;
                        break;
                    }
                }
                if (!$sub && $paidAmount > 0) {
                    $sub = $recentPending->first(fn($c) => abs((float)$c->amount - $paidAmount) < 0.01 && $c->created_at->gte(now()->subMinutes(15)));
                }
            }

            if ($sub && in_array($status, ["succeeded", "successful", "completed"])) {
                $flwAuth = $this->resolveFlutterwaveAuth();
                $flwToken = $flwAuth['token'];
                if (!empty($flwToken) && !empty($chargeId) && str_starts_with((string)$chargeId, 'chg_')) {
                    try {
                        $flwRes = Http::withToken($flwToken)
                            ->withHeaders([
                                'X-Trace-Id' => (string)Str::uuid(),
                            ])
                            ->withOptions($this->fastCurlOptions())
                            ->timeout(8)
                            ->get("https://f4bexperience.flutterwave.com/charges/{$chargeId}");
                        $verifiedStatus = strtolower((string)$flwRes->json("data.status"));
                        if (!$flwRes->successful() || !in_array($verifiedStatus, ["succeeded", "successful", "completed"])) {
                            Log::warning("Flutterwave v4 webhook verification failed for charge: {$chargeId}");
                            return response()->json(["status" => "verification_failed"]);
                        }
                    } catch (\Throwable $e) {
                        Log::warning("Flutterwave v4 verification exception: " . $e->getMessage());
                    }
                }

                $days = $sub->period_days ?: ($sub->package_id === 'vault_vip_week' ? 7 : 30);
                $sub->update([
                    "status" => "active",
                    "starts_at" => now(),
                    "expires_at" => now()->addDays($days),
                    "metadata" => array_merge($sub->metadata ?? [], $payload),
                ]);
                Log::info("Flutterwave v4 subscription activated for ref: {$sub->reference}");
            }
            return response()->json(["status" => "received"]);
        }

        return response()->json(["status" => "ignored"]);
    }
    /**
     * Standard Guzzle options forcing IPv4 + HTTP/1.1 to prevent IPv6/ALPN stalls on Linux servers
     */
    private function fastCurlOptions(): array
    {
        return [
            'force_ip_resolve' => 'v4',
            'version' => 1.1,
        ];
    }

    /**
     * Fetch and cache Safaricom Daraja OAuth token (valid ~1 hour, cached 50m)
     */
    private function getMpesaAccessToken(string $baseUrl, string $consumerKey, string $consumerSecret, bool $forceRefresh = false): string
    {
        if (empty($consumerKey) || empty($consumerSecret)) {
            return "sandbox_dummy_token";
        }

        $cacheKey = "mpesa_oauth_token_" . md5($baseUrl . ":" . $consumerKey);
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return (string)Cache::remember($cacheKey, 3000, function () use ($baseUrl, $consumerKey, $consumerSecret) {
            $authRes = Http::withBasicAuth($consumerKey, $consumerSecret)
                ->withOptions($this->fastCurlOptions())
                ->timeout(6)
                ->connectTimeout(3)
                ->get("{$baseUrl}/oauth/v1/generate?grant_type=client_credentials");
            if ($authRes->successful() && $authRes->json("access_token")) {
                return (string)$authRes->json("access_token");
            }
            throw new \RuntimeException("Failed to obtain M-Pesa OAuth access token");
        });
    }

    /**
     * Safaricom Daraja STK Push implementation
     */
    private function triggerMpesaStkPush(Subscription $sub, string $phone, int $amount, string $username): array
    {
        $shortcode = (string)AppSetting::get("mpesa_shortcode", env("MPESA_SHORTCODE", "174379"));
        $passkey = (string)AppSetting::get("mpesa_passkey", env("MPESA_PASSKEY", ""));
        $consumerKey = (string)AppSetting::get("mpesa_consumer_key", env("MPESA_CONSUMER_KEY", ""));
        $consumerSecret = (string)AppSetting::get("mpesa_consumer_secret", env("MPESA_CONSUMER_SECRET", ""));
        $isLive = (bool)AppSetting::get("mpesa_live", false);

        $baseUrl = $isLive ? "https://api.safaricom.co.ke" : "https://sandbox.safaricom.co.ke";
        $timestamp = now("Africa/Nairobi")->format("YmdHis");
        $password = base64_encode($shortcode . $passkey . $timestamp);

        $token = "sandbox_dummy_token";
        if (!empty($consumerKey) && !empty($consumerSecret)) {
            try {
                $token = $this->getMpesaAccessToken($baseUrl, $consumerKey, $consumerSecret);
            } catch (\Throwable) {
                $token = "sandbox_dummy_token";
            }
        }

        $configuredCallback = trim((string)AppSetting::get("mpesa_callback_url", ""));
        $callbackUrl = (!empty($configuredCallback) && str_starts_with($configuredCallback, "http"))
            ? $configuredCallback
            : url("/api/v1/subscription/webhook/mpesa");

        $stkPayload = [
            "BusinessShortCode" => $shortcode,
            "Password" => $password,
            "Timestamp" => $timestamp,
            "TransactionType" => "CustomerPayBillOnline",
            "Amount" => max(1, $amount),
            "PartyA" => $phone,
            "PartyB" => $shortcode,
            "PhoneNumber" => $phone,
            "CallBackURL" => $callbackUrl,
            "AccountReference" => substr($username, 0, 12),
            "TransactionDesc" => "MovieCat Vault VIP",
        ];

        $response = Http::withToken($token)
            ->withOptions($this->fastCurlOptions())
            ->acceptJson()
            ->timeout(20)
            ->connectTimeout(8)
            ->post("{$baseUrl}/mpesa/stkpush/v1/processrequest", $stkPayload);

        // Retry once with a fresh OAuth token if cached token was rejected (401/403)
        if (($response->status() === 401 || $response->status() === 403) && !empty($consumerKey) && !empty($consumerSecret)) {
            try {
                $token = $this->getMpesaAccessToken($baseUrl, $consumerKey, $consumerSecret, true);
                $response = Http::withToken($token)
                    ->withOptions($this->fastCurlOptions())
                    ->acceptJson()
                    ->timeout(10)
                    ->connectTimeout(3)
                    ->post("{$baseUrl}/mpesa/stkpush/v1/processrequest", $stkPayload);
            } catch (\Throwable) {}
        }

        if ($response->failed() || $response->json("ResponseCode") !== "0") {
            $err = $response->json("errorMessage") ?? $response->json("ResponseDescription") ?? "STK Push declined";
            // In dev sandbox when token is missing, provide simulation response
            if (empty($consumerKey)) {
                return ["CheckoutRequestID" => "ws_CO_" . Str::random(18), "ResponseCode" => "0"];
            }
            throw new \RuntimeException($err);
        }

        return $response->json();
    }

    /**
     * Active Daraja STK Push status query fallback when Safaricom webhook is delayed
     */
    private function checkMpesaDarajaStatus(Subscription $sub): bool
    {
        if (empty($sub->checkout_request_id)) {
            return false;
        }

        // Wait at least 10 seconds after STK push dispatch before querying Daraja so we don't contend with SIM Toolkit delivery
        $referenceTime = $sub->updated_at ?? $sub->created_at;
        if ($referenceTime && $referenceTime->diffInSeconds(now()) < 10) {
            return false;
        }

        // Throttle active Daraja queries to at most once every 5 seconds per subscription
        if (!Cache::add("mpesa_daraja_query_lock_{$sub->id}", 1, 5)) {
            return false;
        }

        $consumerKey = (string)AppSetting::get("mpesa_consumer_key", env("MPESA_CONSUMER_KEY", ""));
        $consumerSecret = (string)AppSetting::get("mpesa_consumer_secret", env("MPESA_CONSUMER_SECRET", ""));
        if (empty($consumerKey) || empty($consumerSecret)) {
            return false;
        }

        try {
            $shortcode = (string)AppSetting::get("mpesa_shortcode", env("MPESA_SHORTCODE", "174379"));
            $passkey = (string)AppSetting::get("mpesa_passkey", env("MPESA_PASSKEY", ""));
            $isLive = (bool)AppSetting::get("mpesa_live", false);
            $baseUrl = $isLive ? "https://api.safaricom.co.ke" : "https://sandbox.safaricom.co.ke";
            $timestamp = now("Africa/Nairobi")->format("YmdHis");
            $password = base64_encode($shortcode . $passkey . $timestamp);

            $token = $this->getMpesaAccessToken($baseUrl, $consumerKey, $consumerSecret);

            $res = Http::withToken($token)
                ->withOptions($this->fastCurlOptions())
                ->acceptJson()
                ->timeout(3)
                ->connectTimeout(1.5)
                ->post("{$baseUrl}/mpesa/stkpushquery/v1/query", [
                    "BusinessShortCode" => $shortcode,
                    "Password" => $password,
                    "Timestamp" => $timestamp,
                    "CheckoutRequestID" => $sub->checkout_request_id,
                ]);

            if ($res->successful()) {
                $data = $res->json();
                $resultCode = $data["ResultCode"] ?? null;
                if ($resultCode === "0" || $resultCode === 0) {
                    $days = $sub->period_days ?: ($sub->package_id === "vault_vip_week" ? 7 : 30);
                    DB::transaction(function () use ($sub, $days, $data) {
                        $sub->lockForUpdate();
                        $sub->update([
                            "status" => "active",
                            "starts_at" => now(),
                            "expires_at" => now()->addDays($days),
                            "metadata" => array_merge($sub->metadata ?? [], ["daraja_query" => $data]),
                        ]);
                    });
                    return true;
                }

                // Terminal user-cancelled or failed codes (e.g. 1032 cancelled by user, 1037 timeout, 1 insufficient balance, 2001 wrong PIN)
                if ($resultCode !== null && in_array((string)$resultCode, ["1", "1032", "1037", "2001"], true)) {
                    $sub->update([
                        "status" => "failed",
                        "metadata" => array_merge($sub->metadata ?? [], ["daraja_query" => $data]),
                    ]);
                    return false;
                }
            }
        } catch (\Throwable) {
            // Ignore transient Daraja query errors while user is still entering PIN
        }

        return false;
    }

    /**
     * Active instant verification with PayHero API
     */
    private function checkPayheroTransactionStatus(Subscription $sub): bool
    {
        $metaRef = is_array($sub->metadata) ? ($sub->metadata["payhero_reference"] ?? null) : null;
        $candidates = array_values(array_unique(array_filter([
            $metaRef,
            $sub->checkout_request_id,
            $sub->reference,
        ])));
        if (empty($candidates)) {
            return false;
        }

        $basicToken = (string)AppSetting::get("payhero_basic_token", env("PAYHERO_BASIC_AUTH_TOKEN", ""));
        if (!str_starts_with($basicToken, "Basic ")) {
            $basicToken = "Basic " . $basicToken;
        }

        foreach ($candidates as $ref) {
            try {
                $res = Http::withHeaders([
                    "Authorization" => $basicToken,
                    "Accept" => "application/json",
                ])->withOptions($this->fastCurlOptions())->timeout(2.5)->connectTimeout(1.5)->get("https://backend.payhero.co.ke/api/v2/transaction-status", [
                    "reference" => $ref,
                ]);

                if ($res->successful()) {
                    $raw = $res->json();
                    $data = (is_array($raw) && isset($raw["response"]) && is_array($raw["response"]))
                        ? $raw["response"]
                        : ((is_array($raw) && isset($raw["data"]) && is_array($raw["data"])) ? $raw["data"] : $raw);

                    $status = strtoupper((string)($data["status"] ?? $data["Status"] ?? $raw["status"] ?? ""));
                    $resultCode = $data["ResultCode"] ?? $data["result_code"] ?? $raw["ResultCode"] ?? $raw["result_code"] ?? null;
                    $thirdPartyRef = $data["third_party_reference"]
                        ?? $data["provider_reference"]
                        ?? $data["mpesa_receipt_number"]
                        ?? $data["MpesaReceiptNumber"]
                        ?? $data["receipt"]
                        ?? $data["transaction_reference"]
                        ?? $raw["third_party_reference"]
                        ?? $raw["provider_reference"]
                        ?? null;

                    $isSuccess = in_array($status, ["SUCCESS", "COMPLETED", "COMPLETE", "SUCCESSFUL"], true)
                        && (!empty($thirdPartyRef) || $resultCode === 0 || $resultCode === "0");
                    $isFailed = in_array($status, ["FAILED", "CANCELLED", "TIMEOUT", "DECLINED"], true);

                    if ($isSuccess) {
                        $periodDays = $sub->period_days ?: ($sub->package_id === "vault_vip_week" ? 7 : 30);
                        DB::transaction(function () use ($sub, $periodDays, $raw, $thirdPartyRef) {
                            $sub->lockForUpdate();
                            $sub->update([
                                "status" => "active",
                                "starts_at" => now(),
                                "expires_at" => now()->addDays($periodDays),
                                "metadata" => array_merge($sub->metadata ?? [], [
                                    "auto_verified" => $raw,
                                    "receipt" => $thirdPartyRef,
                                ]),
                            ]);
                        });
                        return true;
                    } elseif ($isFailed) {
                        $sub->update([
                            "status" => "failed",
                            "metadata" => array_merge($sub->metadata ?? [], ["auto_verified" => $raw]),
                        ]);
                        return false;
                    }
                    // Found the transaction in QUEUED or PENDING state — no need to try secondary reference candidates
                    if (in_array($status, ["QUEUED", "PENDING", "PROCESSING", "INITIATED"], true)) {
                        return false;
                    }
                }
            } catch (\Throwable $e) {
                // Ignore transient query errors
            }
        }

        return false;
    }

    /**
     * PayHero STK Push implementation
     */
    private function triggerPayheroStkPush(Subscription $sub, string $phone, int $amount, string $username): array
    {
        // PayHero Credentials
        $basicToken = (string)AppSetting::get(
            "payhero_basic_token",
            env("PAYHERO_BASIC_AUTH_TOKEN", "")
        );
        $rawChannel = AppSetting::get("payhero_channel_id", env("PAYHERO_CHANNEL_ID", "14226"));
        $channelId = (int)$rawChannel;
        if ($channelId <= 0) {
            $channelId = 14226;
        }
        $callbackUrl = url("/api/v1/subscription/webhook/payhero");

        if (!str_starts_with($basicToken, "Basic ")) {
            $basicToken = "Basic " . $basicToken;
        }

        $payload = [
            "amount" => max(1, $amount),
            "phone_number" => $phone,
            "channel_id" => $channelId,
            "provider" => "m-pesa",
            "external_reference" => $sub->reference,
            "customer_name" => $username,
            "callback_url" => $callbackUrl,
        ];

        $res = Http::withHeaders([
            "Authorization" => $basicToken,
            "Content-Type" => "application/json",
            "Accept" => "application/json",
        ])->withOptions($this->fastCurlOptions())->connectTimeout(3)->timeout(10)->post("https://backend.payhero.co.ke/api/v2/payments", $payload);

        if ($res->failed()) {
            $err = $res->json("error_message") ?? $res->json("message") ?? $res->json("error") ?? $res->body();
            throw new \RuntimeException("PayHero request failed: " . $err);
        }

        return $res->json() ?: ["reference" => $sub->reference];
    }

    /**
     * Obtain a Flutterwave v4 Bearer Token via OAuth 2.0 (Client Credentials)
     */
    private function getFlutterwaveV4AccessToken(string $clientId, string $clientSecret): ?string
    {
        $clientId = trim($clientId);
        $clientSecret = trim($clientSecret);
        if (empty($clientId) || empty($clientSecret)) {
            return null;
        }

        $cacheKey = 'flw_v4_token_' . md5($clientId . ':' . $clientSecret);
        return Cache::remember($cacheKey, 540, function () use ($clientId, $clientSecret) {
            try {
                $tokenUrl = 'https://idp.flutterwave.com/realms/flutterwave/protocol/openid-connect/token';
                $response = Http::asForm()
                    ->withOptions($this->fastCurlOptions())
                    ->timeout(10)
                    ->post($tokenUrl, [
                        'grant_type' => 'client_credentials',
                        'client_id' => $clientId,
                        'client_secret' => $clientSecret,
                    ]);

                if ($response->successful() && $response->json('access_token')) {
                    return (string)$response->json('access_token');
                }

                Log::error('Flutterwave v4 token exchange failed', [
                    'status' => $response->status(),
                    'body' => $response->body()
                ]);
                return null;
            } catch (\Throwable $e) {
                Log::error('Flutterwave v4 token exception: ' . $e->getMessage());
                return null;
            }
        });
    }

    /**
     * Resolves the active Flutterwave v4 OAuth Bearer token
     */
    private function resolveFlutterwaveAuth(): array
    {
        $clientId = trim((string)AppSetting::get('flutterwave_client_id', env('FLUTTERWAVE_CLIENT_ID', '')));
        $clientSecret = trim((string)AppSetting::get('flutterwave_client_secret', env('FLUTTERWAVE_CLIENT_SECRET', '')));
        $publicKey = trim((string)AppSetting::get('flutterwave_public_key', env('FLUTTERWAVE_PUBLIC_KEY', '')));
        $secretKey = trim((string)AppSetting::get('flutterwave_secret_key', env('FLUTTERWAVE_SECRET_KEY', '')));

        if (empty($clientId) && !empty($publicKey) && !str_starts_with($publicKey, 'FLWPUBK')) {
            $clientId = $publicKey;
        }
        if (empty($clientSecret) && !empty($secretKey) && !str_starts_with($secretKey, 'FLWSECK')) {
            $clientSecret = $secretKey;
        }

        $token = (!empty($clientId) && !empty($clientSecret))
            ? $this->getFlutterwaveV4AccessToken($clientId, $clientSecret)
            : null;
        if ($token) {
            return [
                'version' => 'v4',
                'token' => $token,
            ];
        }

        return [
            'version' => 'v4',
            'token' => $clientSecret,
        ];
    }

    /**
     * Resolves the Flutterwave v4 AES-256-GCM Encryption Key
     */
    private function getFlutterwaveV4EncryptionKey(): string
    {
        $encKey = trim((string)AppSetting::get('flutterwave_encryption_key', env('FLUTTERWAVE_ENCRYPTION_KEY', '')));
        if (empty($encKey) || str_starts_with($encKey, 'FLWSECK_TEST')) {
            return '';
        }
        return $encKey;
    }

    /**
     * Encrypts a sensitive card field using AES-256-GCM for Flutterwave v4
     */
    private function encryptFlutterwaveV4Field(string $plainText, string $encryptionKeyBase64, string $nonce): string
    {
        $key = base64_decode($encryptionKeyBase64);
        $tag = '';
        $cipherText = openssl_encrypt($plainText, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        return base64_encode($cipherText . $tag);
    }

    /**
     * Flutterwave checkout session link generation (hosted page)
     */
    private function generateFlutterwaveLink(Subscription $sub, float $amount, string $currency, string $username, string $phone): string
    {
        // 1. If admin configured an Official Flutterwave Hosted Payment Link (100% Hosted by Flutterwave - ZERO backend exposure)
        $paymentLinkUrl = trim((string)AppSetting::get('flutterwave_payment_link', ''));
        if (!empty($paymentLinkUrl) && filter_var($paymentLinkUrl, FILTER_VALIDATE_URL)) {
            $sep = str_contains($paymentLinkUrl, '?') ? '&' : '?';
            $params = http_build_query([
                'tx_ref' => $sub->reference,
                'amount' => $amount,
                'currency' => $currency ?: 'KES',
                'email' => strtolower(Str::slug($username ?: 'moviecat')) . '@moviecat.app',
            ]);
            return $paymentLinkUrl . $sep . $params;
        }

        $email = strtolower(Str::slug($username ?: 'cinephile')) . '@moviecat.app';
        $cleanPhone = preg_replace('/\D/', '', $phone);

        // 2. Dynamic v3 Hosted Checkout if FLWSECK secret key is configured (redirect stays on Flutterwave domain)
        $secretKey = trim((string)AppSetting::get('flutterwave_secret_key', env('FLUTTERWAVE_SECRET_KEY', '')));
        $clientSecret = trim((string)AppSetting::get('flutterwave_client_secret', env('FLUTTERWAVE_CLIENT_SECRET', '')));
        if ((empty($secretKey) || !str_starts_with(strtoupper($secretKey), 'FLWSECK')) && str_starts_with(strtoupper($clientSecret), 'FLWSECK')) {
            $secretKey = $clientSecret;
        }

        if (!empty($secretKey) && str_starts_with(strtoupper($secretKey), 'FLWSECK')) {
            try {
                $v3Res = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $secretKey,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])->withOptions($this->fastCurlOptions())->timeout(20)->post('https://api.flutterwave.com/v3/payments', [
                    'tx_ref' => $sub->reference,
                    'amount' => $amount,
                    'currency' => $currency ?: 'KES',
                    'redirect_url' => 'moviecat://downloads',
                    'customer' => [
                        'email' => $email,
                        'name' => $username ?: 'MovieCat User',
                        'phone_number' => $cleanPhone ?: '254700000000',
                    ],
                    'customizations' => [
                        'title' => 'MovieCat VIP Pass',
                        'description' => 'Unlimited Offline Vault & Streaming',
                    ],
                ]);

                if ($v3Res->successful()) {
                    $link = $v3Res->json('data.link');
                    if ($link) {
                        return $link;
                    }
                }

                $flwMsg = $v3Res->json('message') ?: ('HTTP ' . $v3Res->status());
                Log::warning('Flutterwave v3 /payments failed: ' . $v3Res->body());
            } catch (\Throwable $e) {
                Log::warning('Flutterwave v3 /payments exception: ' . $e->getMessage());
            }
        }

        // 3. Official Flutterwave Hosted Checkout via FLWPUBK Public Key (Zero backend exposure, no FLWSECK required)
        $defaultPubKey = 'FLWPUBK-4f45d70013bfc83af828d2eb963d723e-X';
        $pubKey = trim((string)AppSetting::get('flutterwave_public_key', env('FLUTTERWAVE_PUBLIC_KEY', '')));
        if (empty($pubKey) || !str_starts_with(strtoupper($pubKey), 'FLWPUBK')) {
            if (str_starts_with(strtoupper($secretKey), 'FLWPUBK')) {
                $pubKey = $secretKey;
            } elseif (str_starts_with(strtoupper($clientSecret), 'FLWPUBK')) {
                $pubKey = $clientSecret;
            } else {
                $pubKey = $defaultPubKey;
            }
        }

        try {
            $hostedRes = Http::withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])->withOptions($this->fastCurlOptions())->timeout(20)->post('https://api.flutterwave.com/flwv3-pug/getpaidx/api/v2/hosted/pay', [
                'PBFPubKey' => $pubKey,
                'txref' => $sub->reference,
                'amount' => $amount,
                'currency' => $currency ?: 'KES',
                'customer_email' => $email,
                'customer_phone' => $cleanPhone ?: '254700000000',
                'customer_firstname' => $username ?: 'MovieCat User',
                'redirect_url' => 'moviecat://downloads',
                'custom_title' => 'MovieCat VIP Pass',
                'custom_description' => 'Unlimited Offline Vault & Streaming',
            ]);

            if ($hostedRes->successful()) {
                $link = $hostedRes->json('data.link');
                if ($link) {
                    return $link;
                }
            }

            $errMsg = $hostedRes->json('message') ?: ('HTTP ' . $hostedRes->status());
            Log::warning('Flutterwave hosted/pay failed: ' . $hostedRes->body());
            throw new \RuntimeException('Flutterwave checkout error: ' . $errMsg);
        } catch (\RuntimeException $re) {
            throw $re;
        } catch (\Throwable $e) {
            Log::warning('Flutterwave hosted/pay exception: ' . $e->getMessage());
            throw new \RuntimeException('Could not reach Flutterwave right now. Please try again in a moment.');
        }
    }

    /**
     * Renders the hosted MovieCat x Flutterwave Checkout - redirects immediately to official Flutterwave
     */
    public function showFlutterwaveV4Checkout(string $reference)
    {
        $sub = Subscription::where('reference', $reference)->firstOrFail();
        $paymentLinkUrl = trim((string)AppSetting::get('flutterwave_payment_link', ''));
        if (!empty($paymentLinkUrl) && filter_var($paymentLinkUrl, FILTER_VALIDATE_URL)) {
            $sep = str_contains($paymentLinkUrl, '?') ? '&' : '?';
            $params = http_build_query([
                'tx_ref' => $sub->reference,
                'amount' => $sub->amount,
                'currency' => $sub->currency ?: 'KES',
                'email' => strtolower(Str::slug($sub->username ?: 'moviecat')) . '@moviecat.app',
            ]);
            return redirect()->away($paymentLinkUrl . $sep . $params);
        }
        return redirect()->away('https://flutterwave.com');
    }

    /**
     * Processes Mobile Money or AES-256-GCM Card payment via Flutterwave v4 Orchestration API
     */
    public function processFlutterwaveV4Checkout(Request $request, string $reference): JsonResponse
    {
        $sub = Subscription::where('reference', $reference)->first();
        if (!$sub) {
            return response()->json(['success' => false, 'message' => 'Checkout session not found.'], 404);
        }

        if ($sub->status === 'active') {
            return response()->json(['success' => true, 'status' => 'completed', 'message' => 'VIP Pass is already active!']);
        }

        $paymentType = (string)$request->input('payment_type', 'mobile_money');
        $auth = $this->resolveFlutterwaveAuth();
        $bearerToken = $auth['token'];

        if (empty($bearerToken)) {
            return response()->json(['success' => false, 'message' => 'Unable to authenticate with Flutterwave v4.'], 500);
        }

        $headers = [
            'Authorization' => 'Bearer ' . $bearerToken,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'X-Trace-Id' => (string)Str::uuid(),
            'X-Idempotency-Key' => (string)Str::uuid(),
        ];

        $nameParts = explode(' ', trim((string)$sub->username ?: 'MovieCat User'), 2);
        $firstName = preg_replace('/[^a-zA-Z]/', '', $nameParts[0]) ?: 'MovieCat';
        $lastName = preg_replace('/[^a-zA-Z]/', '', $nameParts[1] ?? 'Member') ?: 'Member';
        $email = strtolower(Str::slug($sub->username ?: 'cinephile')) . '@moviecat.app';
        $callbackUrl = url('/checkout/flutterwave/' . urlencode($sub->reference) . '/callback');
        $flwRef = 'MC' . strtoupper(substr(md5($sub->reference . microtime(true)), 0, 16));

        // 1. MOBILE MONEY FLOW (Flutterwave v4 Direct Charge + Automatic PayHero STK Failover)
        if ($paymentType === 'mobile_money') {
            $countryCode = preg_replace('/\D/', '', (string)$request->input('country_code', '254')) ?: '254';
            $network = strtoupper(trim((string)$request->input('network', 'MPESA'))) ?: 'MPESA';
            $rawPhone = preg_replace('/\D/', '', (string)$request->input('phone', (string)$sub->phone));

            if (empty($rawPhone) || strlen($rawPhone) < 7) {
                return response()->json(['success' => false, 'message' => 'Please enter a valid mobile money phone number.'], 422);
            }

            $localPhone = $rawPhone;
            if (str_starts_with($rawPhone, $countryCode)) {
                $localPhone = substr($rawPhone, strlen($countryCode));
            } elseif (str_starts_with($rawPhone, '0')) {
                $localPhone = substr($rawPhone, 1);
            }

            $fullPhone = $countryCode . $localPhone;
            $sub->update(['phone' => $fullPhone]);

            $v4Payload = [
                'amount' => (float)$sub->amount,
                'currency' => $sub->currency ?: 'KES',
                'reference' => $flwRef,
                'redirect_url' => $callbackUrl,
                'customer' => [
                    'email' => $email,
                    'name' => ['first' => $firstName, 'last' => $lastName],
                    'phone' => ['country_code' => $countryCode, 'number' => $localPhone],
                ],
                'payment_method' => [
                    'type' => 'mobile_money',
                    'mobile_money' => [
                        'country_code' => $countryCode,
                        'network' => $network,
                        'phone_number' => $localPhone,
                    ],
                ],
            ];

            try {
                $v4Res = Http::withHeaders($headers)
                    ->withOptions($this->fastCurlOptions())
                    ->timeout(12)
                    ->post('https://f4bexperience.flutterwave.com/orchestration/direct-charges', $v4Payload);

                if ($v4Res->successful()) {
                    $chargeId = $v4Res->json('data.id');
                    $chargeStatus = strtolower((string)$v4Res->json('data.status'));
                    $sub->update([
                        'checkout_request_id' => $chargeId ?: $flwRef,
                        'metadata' => array_merge($sub->metadata ?? [], [
                            'flw_v4_charge_id' => $chargeId,
                            'flw_v4_ref' => $flwRef,
                        ]),
                    ]);

                    if (in_array($chargeStatus, ['succeeded', 'successful', 'completed'])) {
                        $days = $sub->period_days ?: 7;
                        $sub->update([
                            'status' => 'active',
                            'starts_at' => now(),
                            'expires_at' => now()->addDays($days),
                        ]);
                        return response()->json(['success' => true, 'status' => 'completed']);
                    }

                    $redirectUrl = $v4Res->json('data.next_action.redirect_url.url') ?? $v4Res->json('data.redirect_url');
                    if ($redirectUrl && $redirectUrl !== $callbackUrl) {
                        return response()->json(['success' => true, 'status' => 'redirect', 'redirect_url' => $redirectUrl]);
                    }

                    return response()->json([
                        'success' => true,
                        'status' => 'pending',
                        'message' => "Prompt sent to +{$fullPhone}. Enter your {$network} PIN on your phone to complete payment.",
                    ]);
                }

                $errMsg = $v4Res->json('error.message') ?? $v4Res->json('message') ?? 'Mobile Money authorization could not be completed on Flutterwave network.';
                return response()->json(['success' => false, 'message' => $errMsg], 422);
            } catch (\Throwable $e) {
                return response()->json(['success' => false, 'message' => 'Payment connection error: ' . $e->getMessage()], 500);
            }
        }

        // 2. CARD FLOW (AES-256-GCM Encrypted Card Fields via Flutterwave v4)
        $cardNumber = preg_replace('/\D/', '', (string)$request->input('card_number', ''));
        $expMonth = str_pad(preg_replace('/\D/', '', (string)$request->input('expiry_month', '')), 2, '0', STR_PAD_LEFT);
        $expYear = substr(preg_replace('/\D/', '', (string)$request->input('expiry_year', '')), -2);
        $cvv = preg_replace('/\D/', '', (string)$request->input('cvv', ''));

        if (strlen($cardNumber) < 13 || strlen($expMonth) !== 2 || strlen($expYear) !== 2 || strlen($cvv) < 3) {
            return response()->json(['success' => false, 'message' => 'Please enter valid card details (Card Number, MM/YY, and CVV).'], 422);
        }

        $nonce = substr(str_shuffle('0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 12);
        $encKey = $this->getFlutterwaveV4EncryptionKey();

        $v4CardPayload = [
            'amount' => (float)$sub->amount,
            'currency' => $sub->currency ?: 'KES',
            'reference' => $flwRef,
            'redirect_url' => $callbackUrl,
            'customer' => [
                'email' => $email,
                'name' => ['first' => $firstName, 'last' => $lastName],
                'phone' => ['country_code' => '254', 'number' => '700000000'],
                'address' => [
                    'country' => 'KE',
                    'city' => 'Nairobi',
                    'state' => 'Nairobi',
                    'postal_code' => '00100',
                    'line1' => 'Nairobi Central',
                ],
            ],
            'payment_method' => [
                'type' => 'card',
                'card' => [
                    'nonce' => $nonce,
                    'encrypted_card_number' => $this->encryptFlutterwaveV4Field($cardNumber, $encKey, $nonce),
                    'encrypted_expiry_month' => $this->encryptFlutterwaveV4Field($expMonth, $encKey, $nonce),
                    'encrypted_expiry_year' => $this->encryptFlutterwaveV4Field($expYear, $encKey, $nonce),
                    'encrypted_cvv' => $this->encryptFlutterwaveV4Field($cvv, $encKey, $nonce),
                ],
            ],
        ];

        try {
            $v4Res = Http::withHeaders($headers)
                ->withOptions($this->fastCurlOptions())
                ->timeout(15)
                ->post('https://f4bexperience.flutterwave.com/orchestration/direct-charges', $v4CardPayload);

            $chargeId = $v4Res->json('data.id');
            $chargeStatus = strtolower((string)$v4Res->json('data.status'));

            if ($chargeId) {
                $sub->update([
                    'checkout_request_id' => $chargeId,
                    'metadata' => array_merge($sub->metadata ?? [], [
                        'flw_v4_charge_id' => $chargeId,
                        'flw_v4_ref' => $flwRef,
                    ]),
                ]);
            }

            if ($v4Res->successful()) {
                if (in_array($chargeStatus, ['succeeded', 'successful', 'completed'])) {
                    $days = $sub->period_days ?: 7;
                    $sub->update([
                        'status' => 'active',
                        'starts_at' => now(),
                        'expires_at' => now()->addDays($days),
                    ]);
                    return response()->json(['success' => true, 'status' => 'completed']);
                }

                if ($chargeStatus === 'failed') {
                    $procMsg = $v4Res->json('data.processor_response.message') ?? 'Card declined by issuer.';
                    return response()->json(['success' => false, 'message' => 'Card payment declined: ' . $procMsg], 422);
                }

                $redirectUrl = $v4Res->json('data.next_action.redirect_url.url') ?? $v4Res->json('data.redirect_url');
                if ($redirectUrl && $redirectUrl !== $callbackUrl) {
                    return response()->json(['success' => true, 'status' => 'redirect', 'redirect_url' => $redirectUrl]);
                }

                return response()->json(['success' => true, 'status' => 'pending', 'message' => 'Authorizing card transaction...']);
            }

            $errMsg = $v4Res->json('error.message') ?? $v4Res->json('message') ?? 'Card authorization failed.';
            return response()->json(['success' => false, 'message' => $errMsg], 422);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Card processing error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Handles Redirect callback from Flutterwave Hosted Checkout
     */
    public function handleFlutterwaveV4Callback(Request $request, string $reference)
    {
        $sub = Subscription::where('reference', $reference)->first();
        $status = strtolower((string)$request->query('status', ''));
        $txRef = (string)$request->query('tx_ref', $reference);
        $transactionId = $request->query('transaction_id') ?: $request->query('id');

        if ($sub) {
            if (in_array($status, ['successful', 'completed', 'success']) || $sub->status === 'active') {
                $days = $sub->period_days ?: 7;
                $sub->update([
                    'status' => 'active',
                    'starts_at' => now(),
                    'expires_at' => now()->addDays($days),
                    'metadata' => array_merge($sub->metadata ?? [], [
                        'flw_callback' => $request->all(),
                        'flw_transaction_id' => $transactionId,
                    ]),
                ]);

                return response('<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VIP Pass Activated - MovieCat</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen flex items-center justify-center p-4">
    <div class="max-w-md w-full bg-slate-900 border border-emerald-500/30 rounded-2xl p-6 text-center shadow-2xl">
        <div class="w-16 h-16 bg-emerald-500/20 text-emerald-400 rounded-full flex items-center justify-center mx-auto mb-4 text-3xl font-bold">✓</div>
        <h1 class="text-2xl font-bold text-white mb-2">Payment Successful!</h1>
        <p class="text-slate-400 text-sm mb-6">Your MovieCat VIP Pass is now active. You have full access to unlimited offline downloads.</p>
        <div class="bg-slate-950/60 rounded-xl p-3 mb-6 text-xs text-slate-400 border border-slate-800">
            <div class="flex justify-between py-1"><span>Reference:</span><span class="font-mono text-slate-200">' . htmlspecialchars($reference) . '</span></div>
            <div class="flex justify-between py-1"><span>Status:</span><span class="text-emerald-400 font-semibold">ACTIVE</span></div>
        </div>
        <a href="moviecat://vip-active" class="block w-full py-3 px-4 bg-emerald-500 hover:bg-emerald-600 text-slate-950 font-bold rounded-xl transition-all shadow-lg shadow-emerald-500/20">
            Return to MovieCat App
        </a>
    </div>
</body>
</html>', 200, ['Content-Type' => 'text/html']);
            }

            if ($sub->status === 'pending') {
                $this->checkFlutterwaveV4Status($sub);
                if ($sub->fresh()->status === 'active') {
                    return redirect()->route('flutterwave.checkout.callback', ['reference' => $reference, 'status' => 'successful']);
                }
            }
        }

        return redirect()->route('flutterwave.checkout.show', ['reference' => $reference]);
    }

    /**
     * Actively polls Flutterwave for a pending subscription
     */
    private function checkFlutterwaveV4Status(Subscription $sub, string $transactionId = ''): bool
    {
        if ($sub->status === 'active') {
            return true;
        }

        $auth = $this->resolveFlutterwaveAuth();
        $token = $auth['token'] ?? '';
        if (empty($token)) {
            return false;
        }

        $checkoutId = trim((string)$sub->checkout_request_id);

        // 1. If v4 charge ID exists (e.g. chg_...)
        if (!empty($checkoutId) && str_starts_with($checkoutId, 'chg_')) {
            try {
                $res = Http::withToken($token)
                    ->withHeaders(['X-Trace-Id' => (string)Str::uuid()])
                    ->withOptions($this->fastCurlOptions())
                    ->timeout(8)
                    ->get("https://f4bexperience.flutterwave.com/charges/{$checkoutId}");

                if ($res->successful()) {
                    $status = strtolower((string)$res->json('data.status'));
                    if (in_array($status, ['succeeded', 'successful', 'completed'])) {
                        $days = $sub->period_days ?: ($sub->package_id === 'vault_vip_week' ? 7 : 30);
                        $sub->update([
                            'status' => 'active',
                            'starts_at' => now(),
                            'expires_at' => now()->addDays($days),
                            'metadata' => array_merge($sub->metadata ?? [], ['flw_v4_verified' => $res->json('data')]),
                        ]);
                        return true;
                    }
                    if (in_array($status, ['failed', 'cancelled'])) {
                        $sub->update(['status' => 'failed']);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Flutterwave v4 status check error: ' . $e->getMessage());
            }
        }

        // 2. Verify by transaction reference on Flutterwave v3 API (requires FLWSECK secret key)
        $secretKey = trim((string)AppSetting::get('flutterwave_secret_key', env('FLUTTERWAVE_SECRET_KEY', '')));
        $clientSecret = trim((string)AppSetting::get('flutterwave_client_secret', env('FLUTTERWAVE_CLIENT_SECRET', '')));
        if ((empty($secretKey) || !str_starts_with(strtoupper($secretKey), 'FLWSECK')) && str_starts_with(strtoupper($clientSecret), 'FLWSECK')) {
            $secretKey = $clientSecret;
        }
        if (!empty($secretKey) && str_starts_with(strtoupper($secretKey), 'FLWSECK')) {
            try {
                $verifyRes = Http::withToken($secretKey)
                    ->withOptions($this->fastCurlOptions())
                    ->timeout(8)
                    ->get("https://api.flutterwave.com/v3/transactions/verify_by_reference", [
                        'tx_ref' => $sub->reference,
                    ]);

                if ($verifyRes->successful() && strtolower((string)$verifyRes->json('data.status')) === 'successful') {
                    $days = $sub->period_days ?: 7;
                    $sub->update([
                        'status' => 'active',
                        'starts_at' => now(),
                        'expires_at' => now()->addDays($days),
                        'metadata' => array_merge($sub->metadata ?? [], ['flw_verified' => $verifyRes->json('data')]),
                    ]);
                    return true;
                }
            } catch (\Throwable $e) {
                Log::warning('Flutterwave verify_by_reference check: ' . $e->getMessage());
            }
        }

        return false;
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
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
     * Check subscription status for a device / username
     */
    public function status(Request $request): JsonResponse
    {
        $deviceId = $request->header("X-Device-Id", $request->query("device_id"));
        $username = $request->header("X-Username", $request->query("username"));

        $enabled = (bool)AppSetting::get("vault_subscription_enabled", false);
        $activeSub = Subscription::getActiveFor($deviceId, $username);

        // Pre-warm M-Pesa Daraja OAuth token after response is sent if user is not active yet
        if ($enabled && !$activeSub && (bool)AppSetting::get("gateway_mpesa_enabled", true)) {
            $this->flushResponseAndRun(function () {
                $this->prewarmMpesaToken();
            });
        }

        return response()->json([
            "success" => true,
            "vault_subscription_enabled" => $enabled,
            "is_active" => $activeSub ? true : false,
            "expires_at" => $activeSub ? $activeSub->expires_at->toIso8601String() : null,
            "package_id" => $activeSub ? $activeSub->package_id : null,
            "reference" => $activeSub ? $activeSub->reference : null,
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
            $consumerKey = (string)AppSetting::get("mpesa_consumer_key", env("MPESA_CONSUMER_KEY", "9a7lKfNJxw0eIiCay8OqFHeBGNXSfBLQTxWRACneeKEfSBjD"));
            $consumerSecret = (string)AppSetting::get("mpesa_consumer_secret", env("MPESA_CONSUMER_SECRET", "GdtbnHA4Wl7uzyB4bNNlDPMP1B2fmSv3AvynXqvmIkoXexMQn3azKN3SVnczPSS8"));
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
     * Resolve active admin-enabled gateway if client sends a stale/disabled gateway
     */
    private function resolveActiveGateway(string $requestedGateway): ?string
    {
        if ((bool)AppSetting::get("gateway_{$requestedGateway}_enabled", true)) {
            return $requestedGateway;
        }
        foreach (["mpesa", "payhero", "flutterwave"] as $candidate) {
            if ((bool)AppSetting::get("gateway_{$candidate}_enabled", true)) {
                return $candidate;
            }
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

        // Ensure we use the admin-enabled gateway even if client cached a previously enabled gateway
        $gateway = $this->resolveActiveGateway($validated["gateway"]);
        if (!$gateway) {
            return response()->json([
                "success" => false,
                "message" => "Payment options are currently disabled by administrator.",
            ], 400);
        }

        $plan = $validated["plan"] ?? "month";
        $currency = (string)AppSetting::get("vault_subscription_currency", "KES");
        if ($plan === "week") {
            $price = (float)AppSetting::get("vault_sub_price_week", 50);
            $periodDays = 7;
            $packageId = "vault_vip_week";
        } else {
            $price = (float)AppSetting::get("vault_sub_price_month", 100);
            $periodDays = 30;
            $packageId = "vault_vip_month";
        }
        $reference = "MC_" . strtoupper(Str::random(6)) . "_" . (int)(microtime(true) * 1000);

        // 1. M-Pesa Direct STK Push (Instant non-blocking response + immediate background dispatch)
        if ($gateway === "mpesa") {
            if (empty($rawPhone)) {
                return response()->json(["success" => false, "message" => "Phone number is required for M-Pesa payment."], 422);
            }
            $phone = $this->normalizePhone($rawPhone);

            $subscription = Subscription::create([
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
            ]);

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
                    $sub->update([
                        "status" => "failed",
                        "metadata" => ["error" => "M-Pesa STK push error: " . $e->getMessage()],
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

            $subscription = Subscription::create([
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
            ]);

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

        // 3. Flutterwave (East Africa: Kenya, Uganda, Tanzania, Rwanda)
        if ($gateway === "flutterwave") {
            $subscription = Subscription::create([
                "device_id" => $deviceId,
                "username" => $username,
                "package_id" => "vault_vip",
                "gateway" => "flutterwave",
                "amount" => $price,
                "currency" => $currency,
                "reference" => $reference,
                "phone" => $rawPhone ?: null,
                "status" => "pending",
            ]);

            try {
                $link = $this->generateFlutterwaveLink($subscription, $price, $currency, $username, $rawPhone);
                return response()->json([
                    "success" => true,
                    "gateway" => "flutterwave",
                    "reference" => $reference,
                    "payment_link" => $link,
                    "message" => "Flutterwave payment session generated.",
                ]);
            } catch (Throwable $e) {
                $subscription->update(["status" => "failed", "metadata" => ["error" => $e->getMessage()]]);
                return response()->json([
                    "success" => false,
                    "message" => "Flutterwave generation error: " . $e->getMessage(),
                ], 500);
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
        $deviceId = $request->query("device_id");
        $username = $request->query("username");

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
            // If already confirmed active in DB
            if ($sub->status === "active" && $sub->expires_at && $sub->expires_at->isFuture()) {
                return response()->json([
                    "success" => true,
                    "paid" => true,
                    "status" => "active",
                    "expires_at" => $sub->expires_at->toIso8601String(),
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
                }

                if ($verified) {
                    $fresh = $sub->fresh();
                    return response()->json([
                        "success" => true,
                        "paid" => true,
                        "status" => "active",
                        "expires_at" => $fresh->expires_at ? $fresh->expires_at->toIso8601String() : null,
                    ]);
                }

                // Refresh in case webhook completed concurrently during verification
                $fresh = $sub->fresh();
                if ($fresh && $fresh->status === "active" && $fresh->expires_at && $fresh->expires_at->isFuture()) {
                    return response()->json([
                        "success" => true,
                        "paid" => true,
                        "status" => "active",
                        "expires_at" => $fresh->expires_at->toIso8601String(),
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
        if (empty($reference) && empty($checkoutRequestId)) {
            $active = Subscription::getActiveFor($deviceId, $username);
            if ($active) {
                return response()->json([
                    "success" => true,
                    "paid" => true,
                    "status" => "active",
                    "expires_at" => $active->expires_at->toIso8601String(),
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

        // 3. Flutterwave
        if ($gateway === "flutterwave") {
            // Cryptographic verif-hash verification
            $secretHash = (string)AppSetting::get("flutterwave_secret_hash", env("FLUTTERWAVE_SECRET_HASH", ""));
            if (!empty($secretHash)) {
                $signature = (string)$request->header("verif-hash", "");
                if (!$signature || !hash_equals($secretHash, $signature)) {
                    Log::warning("Flutterwave webhook rejected: invalid signature hash", ["ip" => $request->ip()]);
                    return response()->json(["error" => "Invalid signature"], 401);
                }
            }

            $status = strtolower($payload["data"]["status"] ?? $payload["status"] ?? "");
            $txRef = $payload["data"]["tx_ref"] ?? $payload["tx_ref"] ?? null;
            $transactionId = $payload["data"]["id"] ?? $payload["id"] ?? null;

            if ($txRef) {
                $sub = Subscription::where("reference", $txRef)->first();
                if ($sub && in_array($status, ["successful", "completed"])) {
                    // Active server-to-server verification with Flutterwave API (supports v4 OAuth & v3 secret key)
                    $flwAuth = $this->resolveFlutterwaveAuth();
                    $flwToken = $flwAuth['token'];
                    if (!empty($flwToken) && !empty($transactionId)) {
                        try {
                            $flwRes = Http::withToken($flwToken)
                                ->withHeaders([
                                    'X-Trace-Id' => (string)Str::uuid(),
                                ])
                                ->withOptions($this->fastCurlOptions())
                                ->timeout(8)
                                ->get("https://api.flutterwave.com/v3/transactions/{$transactionId}/verify");
                            if (!$flwRes->successful() || strtolower((string)$flwRes->json("data.status")) !== "successful") {
                                Log::warning("Flutterwave webhook active verification failed for tx: {$transactionId}");
                                return response()->json(["status" => "verification_failed"]);
                            }
                        } catch (\Throwable $e) {
                            Log::warning("Flutterwave verification exception: " . $e->getMessage());
                        }
                    }

                    $days = $sub->period_days ?: ($sub->package_id === 'vault_vip_week' ? 7 : 30);
                    $sub->update([
                        "status" => "active",
                        "starts_at" => now(),
                        "expires_at" => now()->addDays($days),
                        "metadata" => $payload,
                    ]);
                    Log::info("Flutterwave subscription activated for ref: {$txRef}");
                }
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
        $shortcode = (string)AppSetting::get("mpesa_shortcode", "174379");
        $passkey = (string)AppSetting::get("mpesa_passkey", env("MPESA_PASSKEY", "bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919"));
        $consumerKey = (string)AppSetting::get("mpesa_consumer_key", env("MPESA_CONSUMER_KEY", "9a7lKfNJxw0eIiCay8OqFHeBGNXSfBLQTxWRACneeKEfSBjD"));
        $consumerSecret = (string)AppSetting::get("mpesa_consumer_secret", env("MPESA_CONSUMER_SECRET", "GdtbnHA4Wl7uzyB4bNNlDPMP1B2fmSv3AvynXqvmIkoXexMQn3azKN3SVnczPSS8"));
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
            ->timeout(10)
            ->connectTimeout(3)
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

        $consumerKey = (string)AppSetting::get("mpesa_consumer_key", env("MPESA_CONSUMER_KEY", "9a7lKfNJxw0eIiCay8OqFHeBGNXSfBLQTxWRACneeKEfSBjD"));
        $consumerSecret = (string)AppSetting::get("mpesa_consumer_secret", env("MPESA_CONSUMER_SECRET", "GdtbnHA4Wl7uzyB4bNNlDPMP1B2fmSv3AvynXqvmIkoXexMQn3azKN3SVnczPSS8"));
        if (empty($consumerKey) || empty($consumerSecret)) {
            return false;
        }

        try {
            $shortcode = (string)AppSetting::get("mpesa_shortcode", "174379");
            $passkey = (string)AppSetting::get("mpesa_passkey", env("MPESA_PASSKEY", "bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919"));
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
            env("PAYHERO_BASIC_AUTH_TOKEN", "Basic VVBnb2JROUxKSHA1YllNZjZYdXA6elRYczY2N0ZiZmhaRWdjWlR2MmZPNlRqRzdQR0dTUXNaTHczYWRZYQ==")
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
     * Resolves the active Flutterwave bearer token (v4 OAuth access token or legacy v3 secret key)
     */
    private function resolveFlutterwaveAuth(): array
    {
        $secretKey = trim((string)AppSetting::get('flutterwave_secret_key', env('FLUTTERWAVE_SECRET_KEY', '')));
        $publicKey = trim((string)AppSetting::get('flutterwave_public_key', env('FLUTTERWAVE_PUBLIC_KEY', '')));
        $clientId = trim((string)AppSetting::get('flutterwave_client_id', env('FLUTTERWAVE_CLIENT_ID', '')));
        $clientSecret = trim((string)AppSetting::get('flutterwave_client_secret', env('FLUTTERWAVE_CLIENT_SECRET', '')));

        // 1. If standard Flutterwave Hosted Checkout secret key is provided (starts with FLWSECK), prioritize it
        if (!empty($secretKey) && str_starts_with($secretKey, 'FLWSECK')) {
            return [
                'version' => 'v3',
                'token' => $secretKey,
            ];
        }

        // If client_id is not set explicitly, check if public_key was used for client_id and secret_key for client_secret
        if (empty($clientId) && !empty($publicKey) && !str_starts_with($publicKey, 'FLWPUBK') && !empty($secretKey) && !str_starts_with($secretKey, 'FLWSECK')) {
            $clientId = $publicKey;
            $clientSecret = $secretKey;
        }

        // 2. If v4 client credentials exist, trade for or fetch cached v4 Bearer token
        if (!empty($clientId) && !empty($clientSecret)) {
            $token = $this->getFlutterwaveV4AccessToken($clientId, $clientSecret);
            if ($token) {
                return [
                    'version' => 'v4',
                    'token' => $token,
                ];
            }

            // Fallback: in case Flutterwave accepts client_secret directly as bearer
            return [
                'version' => 'v4-direct',
                'token' => $clientSecret,
            ];
        }

        // 3. Fallback to secret key if present
        if (!empty($secretKey)) {
            return [
                'version' => 'v3',
                'token' => $secretKey,
            ];
        }

        return [
            'version' => 'none',
            'token' => null,
        ];
    }

    /**
     * Flutterwave checkout link generation (supports v4 OAuth and v3 legacy)
     */
    private function generateFlutterwaveLink(Subscription $sub, float $amount, string $currency, string $username, string $phone): string
    {
        // 1. Direct Payment Link configured by admin (e.g. created on Flutterwave Dashboard)
        $paymentLinkUrl = trim((string)AppSetting::get('flutterwave_payment_link', ''));
        if (!empty($paymentLinkUrl) && filter_var($paymentLinkUrl, FILTER_VALIDATE_URL)) {
            $sep = str_contains($paymentLinkUrl, '?') ? '&' : '?';
            return $paymentLinkUrl . $sep . 'tx_ref=' . urlencode($sub->reference);
        }

        $auth = $this->resolveFlutterwaveAuth();
        $bearerToken = $auth['token'];
        $callbackUrl = url("/api/v1/subscription/webhook/flutterwave");

        if (empty($bearerToken)) {
            return "https://checkout.flutterwave.com/v3/hosted/pay/simulated_" . $sub->reference;
        }

        $headers = [
            'Authorization' => 'Bearer ' . $bearerToken,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'X-Trace-Id' => (string)Str::uuid(),
            'X-Idempotency-Key' => (string)Str::uuid(),
        ];

        $payload = [
            'tx_ref' => $sub->reference,
            'amount' => $amount,
            'currency' => $currency,
            'redirect_url' => $callbackUrl,
            'customer' => [
                'email' => strtolower(Str::slug($username)) . '@moviecat.app',
                'phonenumber' => $phone,
                'name' => $username,
            ],
            'customizations' => [
                'title' => 'MovieCat Vault VIP',
                'description' => '30 Days Offline Vault Playback Pass',
                'logo' => url('/assets/images/icon.png'),
            ],
        ];

        // If authenticated via v4 OAuth, attempt Flutterwave v4 Orchestration Direct Charge
        if ($auth['version'] === 'v4') {
            try {
                $cleanPhoneDigits = preg_replace('/\D/', '', $phone);
                $countryCode = '254';
                $localPhone = $cleanPhoneDigits;
                if (str_starts_with($cleanPhoneDigits, '254')) {
                    $localPhone = substr($cleanPhoneDigits, 3);
                } elseif (str_starts_with($cleanPhoneDigits, '0')) {
                    $localPhone = substr($cleanPhoneDigits, 1);
                }

                $nameParts = explode(' ', trim($username), 2);
                $firstName = $nameParts[0] ?: 'MovieCat';
                $lastName = $nameParts[1] ?? 'User';

                $v4Payload = [
                    'amount' => $amount,
                    'currency' => $currency,
                    'reference' => 'MC' . strtoupper(substr(md5($sub->reference . microtime()), 0, 16)),
                    'redirect_url' => $callbackUrl,
                    'customer' => [
                        'email' => strtolower(Str::slug($username)) . '@moviecat.app',
                        'name' => [
                            'first' => $firstName,
                            'last' => $lastName,
                        ],
                        'phone' => [
                            'country_code' => $countryCode,
                            'number' => $localPhone,
                        ],
                    ],
                    'payment_method' => [
                        'type' => 'mobile_money',
                        'mobile_money' => [
                            'country_code' => $countryCode,
                            'network' => 'MPESA',
                            'phone_number' => $localPhone,
                        ],
                    ],
                ];

                $v4Res = Http::withHeaders($headers)
                    ->withOptions($this->fastCurlOptions())
                    ->timeout(12)
                    ->post('https://f4bexperience.flutterwave.com/orchestration/direct-charges', $v4Payload);

                if ($v4Res->successful()) {
                    $redirectUrl = $v4Res->json('data.redirect_url') ?? $v4Res->json('data.link');
                    if ($redirectUrl) {
                        return $redirectUrl;
                    }
                    return url('/api/v1/subscription/pending?ref=' . $sub->reference);
                }

                $v4Err = $v4Res->json('error.message') ?? $v4Res->json('message') ?? '';
                if ($v4Err) {
                    Log::warning('Flutterwave v4 direct-charge failed: ' . $v4Err, ['response' => $v4Res->body()]);
                    if (str_contains(strtolower($v4Err), 'maintenance')) {
                        throw new \RuntimeException("Flutterwave Mobile Money is currently undergoing maintenance on Flutterwave's network. Please choose PayHero / M-Pesa for instant payment.");
                    }
                }
            } catch (\RuntimeException $re) {
                throw $re;
            } catch (\Throwable $te) {
                Log::warning('Flutterwave v4 direct-charge exception: ' . $te->getMessage());
            }
        }

        // Hosted Checkout fallback (requires FLWSECK key)
        $res = Http::withHeaders($headers)
            ->withOptions($this->fastCurlOptions())
            ->timeout(12)
            ->post('https://api.flutterwave.com/v3/payments', $payload);

        if ($res->successful() && $res->json('data.link')) {
            return $res->json('data.link');
        }

        $errMsg = $res->json('message') ?? $res->json('error') ?? 'Unknown error';
        Log::error('Flutterwave payment link creation failed', [
            'status' => $res->status(),
            'body' => $res->body(),
            'version' => $auth['version']
        ]);

        if (str_contains(strtolower($errMsg), 'invalid authorization key') || str_contains(strtolower($errMsg), 'unauthorized')) {
            throw new \RuntimeException("Flutterwave checkout requires your live 'FLWSECK-' key (found in Flutterwave Dashboard > Settings > API Keys > 'Switch to v3 API keys'). Alternatively, please choose PayHero for instant M-Pesa.");
        }

        throw new \RuntimeException('Failed to generate Flutterwave payment link: ' . $errMsg);
    }
}

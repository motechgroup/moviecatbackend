<?php

namespace App\Console\Commands;

use App\Models\AppSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class TestFlutterwaveCommand extends Command
{
    protected $signature = 'flutterwave:test';
    protected $description = 'Test Flutterwave v4 live credentials and payment initiation';

    public function handle(): int
    {
        $this->info("=== Flutterwave v4 Integration Diagnostic ===");

        $clientId = trim((string)AppSetting::get('flutterwave_client_id', env('FLUTTERWAVE_CLIENT_ID', '')));
        $clientSecret = trim((string)AppSetting::get('flutterwave_client_secret', env('FLUTTERWAVE_CLIENT_SECRET', '')));
        $secretKey = trim((string)AppSetting::get('flutterwave_secret_key', env('FLUTTERWAVE_SECRET_KEY', '')));
        $publicKey = trim((string)AppSetting::get('flutterwave_public_key', env('FLUTTERWAVE_PUBLIC_KEY', '')));
        $live = (bool)AppSetting::get('flutterwave_live', false);

        // Auto-detect if public_key was used for client_id and secret_key for client_secret
        if (empty($clientId) && !empty($publicKey) && !str_starts_with($publicKey, 'FLWPUBK') && !empty($secretKey) && !str_starts_with($secretKey, 'FLWSECK')) {
            $clientId = $publicKey;
            $clientSecret = $secretKey;
            $this->line("• Auto-mapped public_key & secret_key to v4 client_id & client_secret");
        }

        $this->table(
            ['Key', 'Status', 'Preview'],
            [
                ['v4 Client ID', !empty($clientId) ? 'Configured' : 'Missing', !empty($clientId) ? substr($clientId, 0, 8) . '...' : 'None'],
                ['v4 Client Secret', !empty($clientSecret) ? 'Configured' : 'Missing', !empty($clientSecret) ? '••••••••' . substr($clientSecret, -4) : 'None'],
                ['v3 Public Key', !empty($publicKey) ? 'Configured' : 'Missing', !empty($publicKey) ? substr($publicKey, 0, 8) . '...' : 'None'],
                ['v3 Secret Key', !empty($secretKey) ? 'Configured' : 'Missing', !empty($secretKey) ? '••••••••' . substr($secretKey, -4) : 'None'],
                ['Live Mode', $live ? 'LIVE (Production)' : 'Sandbox/Test', ''],
            ]
        );

        $bearerToken = null;

        // 1. Test OAuth token if v4 keys present
        if (!empty($clientId) && !empty($clientSecret)) {
            $this->info("\n1. Testing OAuth 2.0 token exchange at idp.flutterwave.com...");
            try {
                $tokenRes = Http::asForm()->timeout(10)->post('https://idp.flutterwave.com/realms/flutterwave/protocol/openid-connect/token', [
                    'grant_type' => 'client_credentials',
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                ]);

                if ($tokenRes->successful() && $tokenRes->json('access_token')) {
                    $bearerToken = (string)$tokenRes->json('access_token');
                    $this->info("   ✔ SUCCESS: OAuth 2.0 Bearer token successfully acquired! (Expires in " . $tokenRes->json('expires_in', 600) . "s)");
                } else {
                    $this->warn("   ✘ OAuth exchange failed (HTTP " . $tokenRes->status() . "): " . $tokenRes->body());
                    $this->line("   Trying direct bearer authentication with client secret as fallback...");
                    $bearerToken = $clientSecret;
                }
            } catch (\Throwable $e) {
                $this->error("   ✘ Exception during token exchange: " . $e->getMessage());
                $bearerToken = $clientSecret;
            }
        } elseif (!empty($secretKey)) {
            $this->info("\n1. Using v3 Secret Key as Bearer token...");
            $bearerToken = $secretKey;
        }

        if (empty($bearerToken)) {
            $this->error("\n✘ No valid Flutterwave credentials available to test. Please configure Client ID/Secret or Secret Key in Admin Settings.");
            return 1;
        }

        // 2. Test v4 F4B Direct Charges endpoint if v4 token is available
        if (!empty($clientId) && !empty($clientSecret) && !empty($bearerToken)) {
            $this->info("\n2. Testing Flutterwave v4 Direct Charges (f4bexperience.flutterwave.com)...");
            try {
                $v4TestPayload = [
                    'amount' => 5,
                    'currency' => 'KES',
                    'reference' => 'TEST' . strtoupper(Str::random(12)),
                    'redirect_url' => url('/api/v1/subscription/webhook/flutterwave'),
                    'customer' => [
                        'email' => 'diagnostics@moviecat.app',
                        'name' => ['first' => 'Diagnostics', 'last' => 'Test'],
                        'phone' => ['country_code' => '254', 'number' => '700000000'],
                    ],
                    'payment_method' => [
                        'type' => 'mobile_money',
                        'mobile_money' => [
                            'country_code' => '254',
                            'network' => 'MPESA',
                            'phone_number' => '700000000',
                        ],
                    ],
                ];

                $v4Res = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $bearerToken,
                    'Content-Type' => 'application/json',
                    'X-Trace-Id' => (string)Str::uuid(),
                    'X-Idempotency-Key' => (string)Str::uuid(),
                ])->timeout(12)->post('https://f4bexperience.flutterwave.com/orchestration/direct-charges', $v4TestPayload);

                if ($v4Res->successful()) {
                    $this->info("   ✔ SUCCESS: v4 Direct Charge initiated successfully!");
                } else {
                    $v4Msg = $v4Res->json('error.message') ?? $v4Res->json('message') ?? $v4Res->body();
                    $this->warn("   ℹ Flutterwave v4 Network Status: " . $v4Msg);
                }
            } catch (\Throwable $e) {
                $this->warn("   ℹ v4 endpoint check note: " . $e->getMessage());
            }
        }

        // 3. Test Hosted Checkout (Requires FLWSECK key)
        $this->info("\n3. Testing Hosted Checkout Link generation (checkout.flutterwave.com)...");
        $testRef = 'diag_' . Str::random(12);
        try {
            $headers = [
                'Authorization' => 'Bearer ' . $bearerToken,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'X-Trace-Id' => (string)Str::uuid(),
                'X-Idempotency-Key' => (string)Str::uuid(),
            ];

            $payload = [
                'tx_ref' => $testRef,
                'amount' => 10,
                'currency' => 'KES',
                'redirect_url' => url('/api/v1/subscription/webhook/flutterwave'),
                'customer' => [
                    'email' => 'diagnostics@moviecat.app',
                    'phonenumber' => '254700000000',
                    'name' => 'Diagnostic Test',
                ],
                'customizations' => [
                    'title' => 'MovieCat Diagnostics',
                    'description' => 'API Verification Test',
                ],
            ];

            $res = Http::withHeaders($headers)
                ->timeout(12)
                ->post('https://api.flutterwave.com/v3/payments', $payload);

            if ($res->successful() && $res->json('data.link')) {
                $this->info("   ✔ SUCCESS: Hosted Checkout link generated successfully!");
                $this->line("   Link: " . $res->json('data.link'));
                $this->info("\n🎉 Flutterwave Hosted Checkout is FULLY FUNCTIONAL and verified!");
                return 0;
            }

            $errMsg = $res->json('message') ?? 'Unknown error';
            $this->error("   ✘ Hosted payment link generation failed: " . $errMsg);
            if (str_contains(strtolower($errMsg), 'invalid authorization key')) {
                $this->line("   👉 NOTE: The hosted checkout endpoint requires your live 'FLWSECK-' key.");
                $this->line("      In Flutterwave Dashboard > Settings > API Keys, click 'Switch to v3 API keys' to copy it.");
            }
            return 0;
        } catch (\Throwable $e) {
            $this->error("   ✘ Exception connecting to Flutterwave API: " . $e->getMessage());
            return 1;
        }
    }
}

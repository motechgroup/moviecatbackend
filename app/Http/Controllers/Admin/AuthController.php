<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SecurityShield;
use App\Models\BlockedIp;
use App\Models\SecurityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        try {
            if (Auth::check() && Auth::user()->role === 'admin') {
                return redirect()->route('admin.dashboard');
            }
        } catch (Throwable) {}

        return view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $realIp = SecurityShield::resolveIp($request);

        // Hidden bot honeypot field: real humans never populate 'website_url'
        if ($request->filled('website_url')) {
            try {
                $geo = DeviceController::lookupGeoByIp($realIp);
                if (Schema::hasTable('security_events')) {
                    SecurityEvent::create([
                        'ip_address' => $realIp,
                        'country_code' => $geo['country_code'] ?? null,
                        'country' => $geo['country'] ?? null,
                        'city' => $geo['city'] ?? null,
                        'attack_type' => 'malicious_bot',
                        'severity' => 'critical',
                        'target_interest' => 'Admin Login Bot Honeypot Triggered',
                        'method' => 'POST',
                        'path' => '/admin/login',
                        'user_agent' => substr((string)$request->userAgent(), 0, 250),
                        'payload_snippet' => 'Honeypot field populated by automated bot',
                        'blocked' => true,
                    ]);
                }
                BlockedIp::ban(
                    ip: $realIp,
                    reason: 'Auto-banned: Triggered admin login bot honeypot',
                    attackType: 'malicious_bot',
                    countryCode: $geo['country_code'] ?? null,
                    country: $geo['country'] ?? null,
                    isAutoBanned: true,
                    durationHours: null,
                    blockedBy: 'Auth Honeypot'
                );
            } catch (Throwable) {}
            abort(403, 'Forbidden');
        }

        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $throttleKey = Str::transliterate(Str::lower($credentials['email']) . '|' . $realIp);

        // Lock out after 5 consecutive failed attempts for 60 seconds + log & auto-ban IP
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $ip = $realIp;
            Log::warning('Brute-force login attempt locked out for: ' . $credentials['email'] . ' from IP: ' . $ip);
            try {
                $geo = DeviceController::lookupGeoByIp($ip);
                if (Schema::hasTable('security_events')) {
                    SecurityEvent::create([
                        'ip_address' => $ip,
                        'country_code' => $geo['country_code'] ?? null,
                        'country' => $geo['country'] ?? null,
                        'city' => $geo['city'] ?? null,
                        'attack_type' => 'brute_force',
                        'severity' => 'critical',
                        'target_interest' => 'Admin Panel Brute-Force Lockout (' . $credentials['email'] . ')',
                        'method' => 'POST',
                        'path' => '/admin/login',
                        'user_agent' => substr((string)$request->userAgent(), 0, 250),
                        'payload_snippet' => 'Targeted admin email: ' . $credentials['email'],
                        'blocked' => true,
                    ]);
                }
                BlockedIp::ban(
                    ip: $ip,
                    reason: 'Auto-banned (24h): Admin login brute-force targeting ' . $credentials['email'],
                    attackType: 'brute_force',
                    countryCode: $geo['country_code'] ?? null,
                    country: $geo['country'] ?? null,
                    isAutoBanned: true,
                    durationHours: 24,
                    blockedBy: 'Auth Shield'
                );
            } catch (Throwable) {}
            return back()->withErrors([
                'email' => "Too many failed login attempts. For security, access is temporarily locked for {$seconds} seconds.",
            ])->onlyInput('email');
        }

        try {
            if (Auth::attempt($credentials, (bool)$request->has('remember'))) {
                RateLimiter::clear($throttleKey);
                $request->session()->regenerate();

                if (Auth::user()->role !== 'admin') {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                    return back()->withErrors(['email' => 'Access denied. Administrator privileges required.']);
                }

                Log::info('Administrator authenticated: ' . Auth::user()->email . ' from IP: ' . $request->ip());
                return redirect()->route('admin.dashboard')->with('success', 'Welcome back, ' . (Auth::user()->name ?: 'Administrator') . '!');
            }

            RateLimiter::hit($throttleKey, 60);
            Log::warning('Failed admin login attempt for: ' . $credentials['email'] . ' from IP: ' . $request->ip());
            try {
                if (Schema::hasTable('security_events')) {
                    $ip = (string)$request->ip();
                    $geo = DeviceController::lookupGeoByIp($ip);
                    SecurityEvent::create([
                        'ip_address' => $ip,
                        'country_code' => $geo['country_code'] ?? null,
                        'country' => $geo['country'] ?? null,
                        'city' => $geo['city'] ?? null,
                        'attack_type' => 'brute_force',
                        'severity' => 'high',
                        'target_interest' => 'Admin Panel Unauthorized Login Attempt (' . $credentials['email'] . ')',
                        'method' => 'POST',
                        'path' => '/admin/login',
                        'user_agent' => substr((string)$request->userAgent(), 0, 250),
                        'payload_snippet' => 'Failed credentials for: ' . $credentials['email'],
                        'blocked' => false,
                    ]);
                }
            } catch (Throwable) {}
        } catch (Throwable $e) {
            Log::error('Admin Auth Exception: ' . $e->getMessage());
            return back()->withErrors([
                'email' => 'Authentication error occurred. Please try again.',
            ])->onlyInput('email');
        }

        return back()->withErrors([
            'email' => 'Invalid email or password provided.',
        ])->onlyInput('email');
    }

    public function logout(Request $request): RedirectResponse
    {
        try {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        } catch (Throwable) {}

        return redirect()->route('admin.login')->with('success', 'You have been securely signed out.');
    }
}

@extends('layouts.app', ['title' => 'Remote App Settings'])

@section('content')
<style>
    .settings-wrap {
        max-width: 1120px;
        margin: 0 auto;
    }
    .settings-card {
        background: rgba(18, 20, 30, 0.88);
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 22px;
        padding: 24px;
        box-shadow: 0 18px 40px -15px rgba(0, 0, 0, 0.7);
        backdrop-filter: blur(18px);
    }
    .theme-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
    }
    @media (max-width: 900px) {
        .theme-grid {
            grid-template-columns: 1fr;
        }
    }
    .theme-toggle-card {
        position: relative;
        display: flex;
        flex-direction: column;
        border-radius: 18px;
        overflow: hidden;
        background: rgba(255, 255, 255, 0.025);
        border: 2px solid rgba(255, 255, 255, 0.08);
        cursor: pointer;
        transition: all 0.22s ease;
        user-select: none;
    }
    .theme-toggle-card:hover {
        transform: translateY(-2px);
        border-color: rgba(255, 255, 255, 0.22);
        background: rgba(255, 255, 255, 0.045);
    }
    .theme-toggle-card.is-active-default {
        border-color: #FF4B55;
        background: linear-gradient(180deg, rgba(255, 75, 85, 0.14) 0%, rgba(20, 16, 26, 0.95) 100%);
        box-shadow: 0 12px 32px -8px rgba(255, 75, 85, 0.35);
    }
    .theme-toggle-card.is-active-emerald {
        border-color: #10b981;
        background: linear-gradient(180deg, rgba(16, 185, 129, 0.14) 0%, rgba(11, 28, 23, 0.95) 100%);
        box-shadow: 0 12px 32px -8px rgba(16, 185, 129, 0.35);
    }
    .theme-toggle-card.is-active-navy {
        border-color: #38bdf8;
        background: linear-gradient(180deg, rgba(56, 189, 248, 0.14) 0%, rgba(14, 21, 36, 0.95) 100%);
        box-shadow: 0 12px 32px -8px rgba(56, 189, 248, 0.35);
    }
    .theme-art-box {
        position: relative;
        width: 100%;
        height: 175px;
        overflow: hidden;
        background: #07080d;
    }
    .theme-art-box img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.35s ease;
    }
    .theme-toggle-card:hover .theme-art-box img {
        transform: scale(1.04);
    }
    .theme-art-scrim {
        position: absolute;
        inset: 0;
        background: linear-gradient(180deg, rgba(0,0,0,0.1) 0%, rgba(10,12,18,0.85) 100%);
    }
    .theme-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 14px 16px;
        gap: 10px;
    }
    .theme-name {
        font-size: 14px;
        font-weight: 800;
        color: #ffffff;
        letter-spacing: 0.1px;
    }
    .switch-pill {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 5px 11px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 0.4px;
        text-transform: uppercase;
        transition: all 0.2s ease;
    }
    .switch-pill.on {
        background: rgba(16, 185, 129, 0.2);
        color: #34d399;
        border: 1px solid rgba(16, 185, 129, 0.45);
    }
    .switch-pill.off {
        background: rgba(255, 255, 255, 0.06);
        color: #94a3b8;
        border: 1px solid rgba(255, 255, 255, 0.1);
    }
    .switch-dot {
        width: 8px;
        height: 8px;
        border-radius: 999px;
    }
    .switch-pill.on .switch-dot {
        background: #10b981;
        box-shadow: 0 0 8px #10b981;
    }
    .switch-pill.off .switch-dot {
        background: #64748b;
    }
    .field-input {
        width: 100%;
        background: #0D0F17;
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: 12px;
        padding: 9px 13px;
        font-size: 12px;
        color: #f1f5f9;
        transition: border-color 0.15s ease;
    }
    .field-input:focus {
        outline: none;
        border-color: #14b8a6;
    }
    .toggle-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 12px 14px;
        border-radius: 14px;
        background: rgba(255, 255, 255, 0.025);
        border: 1px solid rgba(255, 255, 255, 0.06);
        cursor: pointer;
        transition: background 0.15s ease, border-color 0.15s ease;
    }
    .toggle-row:hover {
        background: rgba(255, 255, 255, 0.045);
        border-color: rgba(255, 255, 255, 0.14);
    }
    .sticky-save-bar {
        position: sticky;
        bottom: 16px;
        z-index: 40;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 14px 20px;
        border-radius: 18px;
        background: rgba(14, 16, 25, 0.94);
        border: 1px solid rgba(255, 255, 255, 0.12);
        backdrop-filter: blur(16px);
        box-shadow: 0 15px 35px rgba(0, 0, 0, 0.75);
    }
</style>

<div class="settings-wrap space-y-6">
    <!-- Page Header -->
    <div class="settings-card flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-bold bg-teal-500/15 text-teal-300 border border-teal-500/30 mb-2">
                <span class="w-2 h-2 rounded-full bg-teal-400 animate-pulse"></span>
                Live Remote Configuration
            </div>
            <h1 class="text-2xl font-black text-white tracking-tight">Remote App Settings & Features</h1>
            <p class="text-xs text-slate-400 mt-1">Click any theme or feature card below to toggle it on or off across all connected mobile devices.</p>
        </div>
        <button type="submit" form="remote-settings-form" class="px-6 py-2.5 rounded-xl bg-gradient-to-r from-rose-600 to-pink-600 hover:from-rose-500 hover:to-pink-500 text-white text-xs font-bold shadow-lg shadow-rose-600/30 transition-all shrink-0">
            Save All Changes
        </button>
    </div>

    <form id="remote-settings-form" action="{{ route('admin.settings.update') }}" method="POST" class="space-y-6">
        @csrf

        <!-- 1. MOBILE APP THEME SELECTOR (CLEAN CLICK-TO-TOGGLE CARDS) -->
        @php
            $activeTheme = $settings['app_color_theme'] ?? 'default';
            $isDefault = $activeTheme === 'default';
            $isEmerald = $activeTheme === 'emerald_tangerine';
            $isNavy = $activeTheme === 'ink_navy_coral';
        @endphp
        <div class="settings-card space-y-5">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-base sm:text-lg font-extrabold text-white">App Theme</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Click a card to toggle the active theme on or off.</p>
                </div>
            </div>

            <div class="theme-grid">
                <!-- Card 1: Classic Red -->
                <label class="theme-toggle-card {{ $isDefault ? 'is-active-default' : '' }}" data-theme-card="default" onclick="selectThemeCard('default')">
                    <input type="radio" name="app_color_theme" value="default" {{ $isDefault ? 'checked' : '' }} class="hidden">
                    <div class="theme-art-box">
                        <img src="{{ asset('images/themes/splash_classic_red.png') }}" alt="Classic Red">
                        <div class="theme-art-scrim"></div>
                    </div>
                    <div class="theme-bar">
                        <span class="theme-name">Classic Red</span>
                        <span id="theme-pill-default" class="switch-pill {{ $isDefault ? 'on' : 'off' }}">
                            <span class="switch-dot"></span>
                            <span id="theme-state-default">{{ $isDefault ? 'ON' : 'OFF' }}</span>
                        </span>
                    </div>
                </label>

                <!-- Card 2: Emerald & Tangerine -->
                <label class="theme-toggle-card {{ $isEmerald ? 'is-active-emerald' : '' }}" data-theme-card="emerald_tangerine" onclick="selectThemeCard('emerald_tangerine')">
                    <input type="radio" name="app_color_theme" value="emerald_tangerine" {{ $isEmerald ? 'checked' : '' }} class="hidden">
                    <div class="theme-art-box">
                        <img src="{{ asset('images/themes/splash_emerald.png') }}" alt="Emerald & Tangerine">
                        <div class="theme-art-scrim"></div>
                    </div>
                    <div class="theme-bar">
                        <span class="theme-name">Emerald & Tangerine</span>
                        <span id="theme-pill-emerald_tangerine" class="switch-pill {{ $isEmerald ? 'on' : 'off' }}">
                            <span class="switch-dot"></span>
                            <span id="theme-state-emerald_tangerine">{{ $isEmerald ? 'ON' : 'OFF' }}</span>
                        </span>
                    </div>
                </label>

                <!-- Card 3: Ink Navy & Coral -->
                <label class="theme-toggle-card {{ $isNavy ? 'is-active-navy' : '' }}" data-theme-card="ink_navy_coral" onclick="selectThemeCard('ink_navy_coral')">
                    <input type="radio" name="app_color_theme" value="ink_navy_coral" {{ $isNavy ? 'checked' : '' }} class="hidden">
                    <div class="theme-art-box">
                        <img src="{{ asset('images/themes/splash_ink_navy.png') }}" alt="Ink Navy & Coral">
                        <div class="theme-art-scrim"></div>
                    </div>
                    <div class="theme-bar">
                        <span class="theme-name">Ink Navy & Coral</span>
                        <span id="theme-pill-ink_navy_coral" class="switch-pill {{ $isNavy ? 'on' : 'off' }}">
                            <span class="switch-dot"></span>
                            <span id="theme-state-ink_navy_coral">{{ $isNavy ? 'ON' : 'OFF' }}</span>
                        </span>
                    </div>
                </label>
            </div>
        </div>

        <!-- 2. TWO-COLUMN GRID: VERSION / MAINTENANCE & ANNOUNCEMENT / FEATURES -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Left Column: App Version, Force Update & Maintenance -->
            <div class="settings-card space-y-4">
                <div>
                    <h2 class="text-base font-extrabold text-white">Version Control & Maintenance</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Manage in-app OTA force updates and system maintenance mode.</p>
                </div>

                @if(isset($otaRollout))
                <div class="p-3.5 rounded-2xl bg-emerald-500/[0.06] border border-emerald-500/20 space-y-2">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold text-emerald-300">OTA Rollout (v{{ $otaRollout['target_version'] }}+)</span>
                        <span class="font-mono font-black text-emerald-400">{{ $otaRollout['rollout_pct'] }}% ({{ $otaRollout['updated_devices'] }}/{{ $otaRollout['total_devices'] }})</span>
                    </div>
                    <div class="w-full bg-white/10 rounded-full h-1.5 overflow-hidden">
                        <div class="bg-gradient-to-r from-emerald-500 to-teal-400 h-full rounded-full" style="width: {{ min(100, max(0, $otaRollout['rollout_pct'])) }}%"></div>
                    </div>
                    <div class="flex items-center justify-between text-[10px] text-slate-400 font-mono">
                        <span>Active 7d: {{ $otaRollout['active_rollout_pct'] }}% ({{ $otaRollout['active_updated'] }}/{{ $otaRollout['active_total'] }})</span>
                        <span>{{ $otaRollout['outdated_devices'] }} devices pending update</span>
                    </div>
                </div>
                @endif

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">Latest Version</label>
                        <input type="text" name="latest_app_version" value="{{ $settings['latest_app_version'] ?? '3.0.0' }}" placeholder="3.0.0" class="field-input font-mono">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">Latest Version Code</label>
                        <input type="number" name="latest_version_code" value="{{ $settings['latest_version_code'] ?? '2' }}" placeholder="2" class="field-input font-mono">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">Min Required Version</label>
                        <input type="text" name="min_app_version" value="{{ $settings['min_app_version'] ?? '1.0.0' }}" placeholder="1.0.0" class="field-input font-mono">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">Min Version Code</label>
                        <input type="number" name="min_version_code" value="{{ $settings['min_version_code'] ?? '1' }}" placeholder="1" class="field-input font-mono">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Google Play Store Update URL</label>
                    <input type="url" name="app_update_url" value="{{ $settings['app_update_url'] ?? 'https://play.google.com/store/apps/details?id=com.moviecat.app' }}" placeholder="https://play.google.com/store/apps/details?id=com.moviecat.app" class="field-input font-mono">
                </div>

                <label class="toggle-row">
                    <div>
                        <span class="text-xs font-bold text-white block">Force In-App OTA Update</span>
                        <span class="text-[11px] text-slate-400">Prompts devices below Latest Version to pull & reload the latest OTA update in-app (no Play Store needed)</span>
                    </div>
                    <input type="checkbox" name="force_update" value="1" {{ ($settings['force_update'] ?? false) ? 'checked' : '' }} class="w-4 h-4 accent-teal-500 rounded">
                </label>

                <div class="pt-2 border-t border-white/10 space-y-3">
                    <label class="toggle-row">
                        <div>
                            <span class="text-xs font-bold text-rose-400 block">System Maintenance Mode</span>
                            <span class="text-[11px] text-slate-400">Displays maintenance notice screen across all devices</span>
                        </div>
                        <input type="checkbox" name="maintenance_mode" value="1" {{ ($settings['maintenance_mode'] ?? false) ? 'checked' : '' }} class="w-4 h-4 accent-rose-500 rounded">
                    </label>

                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">Maintenance Notice Message</label>
                        <textarea name="maintenance_message" rows="2" class="field-input">{{ $settings['maintenance_message'] ?? 'We are currently performing scheduled maintenance to upgrade our servers and improve streaming performance. Please check back shortly.' }}</textarea>
                    </div>
                </div>
            </div>

            <!-- Right Column: Feature Flags & Announcement Banner -->
            <div class="settings-card space-y-5 flex flex-col justify-between">
                <div class="space-y-3">
                    <div>
                        <h2 class="text-base font-extrabold text-white">App Feature Toggles</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Click any feature row to toggle capability on or off.</p>
                    </div>

                    <div class="space-y-2.5">
                        <label class="toggle-row">
                            <div>
                                <span class="text-xs font-bold text-white block">Offline Vault Downloads</span>
                                <span class="text-[11px] text-slate-400">Allow users to download movies & series to device</span>
                            </div>
                            <input type="checkbox" name="feature_downloads_enabled" value="1" {{ ($settings['feature_downloads_enabled'] ?? true) ? 'checked' : '' }} class="w-4 h-4 accent-teal-500 rounded">
                        </label>

                        <label class="toggle-row">
                            <div>
                                <span class="text-xs font-bold text-white block">Bulk Series Downloads</span>
                                <span class="text-[11px] text-slate-400">Allow multi-episode season batch downloads</span>
                            </div>
                            <input type="checkbox" name="feature_bulk_download" value="1" {{ ($settings['feature_bulk_download'] ?? true) ? 'checked' : '' }} class="w-4 h-4 accent-teal-500 rounded">
                        </label>

                        <label class="toggle-row">
                            <div>
                                <span class="text-xs font-bold text-white block">Similar Titles Recommendations</span>
                                <span class="text-[11px] text-slate-400">Show related movies & series in player and details</span>
                            </div>
                            <input type="checkbox" name="feature_similar_series" value="1" {{ ($settings['feature_similar_series'] ?? true) ? 'checked' : '' }} class="w-4 h-4 accent-teal-500 rounded">
                        </label>

                        <label class="toggle-row">
                            <div>
                                <span class="text-xs font-bold text-white block">Cloud Watch Progress Sync</span>
                                <span class="text-[11px] text-slate-400">Sync playback resume timestamps across devices</span>
                            </div>
                            <input type="checkbox" name="feature_cloud_sync" value="1" {{ ($settings['feature_cloud_sync'] ?? true) ? 'checked' : '' }} class="w-4 h-4 accent-teal-500 rounded">
                        </label>

                        <label class="toggle-row">
                            <div>
                                <span class="text-xs font-bold text-white block">Continue Watching / Resume Modal</span>
                                <span class="text-[11px] text-slate-400">Show startup modal prompting users to resume unfinished titles or Vault downloads</span>
                            </div>
                            <input type="checkbox" name="feature_resume_modal_enabled" value="1" {{ ($settings['feature_resume_modal_enabled'] ?? true) ? 'checked' : '' }} class="w-4 h-4 accent-teal-500 rounded">
                        </label>
                    </div>
                </div>

                <!-- Update Announcement Modal (What's New + Forced OTA Refresh) -->
                <div class="pt-4 border-t border-white/10 space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-extrabold text-white">What's New Update Modal</h3>
                            <p class="text-[11px] text-slate-400">Shown once per announcement to all users. Tapping "Noted" closes it forever and refreshes the app for OTA updates.</p>
                        </div>
                        <label class="inline-flex items-center gap-2 text-xs text-slate-300 cursor-pointer shrink-0">
                            <input type="checkbox" name="announcement_active" value="1" {{ ($settings['announcement_active'] ?? false) ? 'checked' : '' }} class="w-4 h-4 accent-amber-500 rounded">
                            <span class="font-bold">Broadcast Active</span>
                        </label>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-400 mb-1">Modal Title</label>
                            <input type="text" name="announcement_title" value="{{ $settings['announcement_title'] ?? "What's New in MovieCat v3.0.0" }}" placeholder="What's New in MovieCat v3.0.0" class="field-input">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-400 mb-1">Version Badge</label>
                            <input type="text" name="announcement_version" value="{{ $settings['announcement_version'] ?? '3.0.0' }}" placeholder="3.0.0" class="field-input">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-400 mb-1">Update Highlights (one line per bullet)</label>
                        <textarea name="announcement_text" rows="4" placeholder="Enter intro line + one update highlight per line..." class="field-input">{{ $settings['announcement_text'] }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. VAULT OFFLINE SUBSCRIPTION & PAYMENT GATEWAYS -->
        <div class="settings-card space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-white/10">
                <div>
                    <h2 class="text-base sm:text-lg font-extrabold text-white">Vault Offline Subscription & Payment Gateways</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Online streaming is always free. When enabled, playing downloaded media in the Vault requires an active pass.</p>
                </div>
                <span class="text-[11px] font-bold px-3 py-1 rounded-full {{ ($settings['vault_subscription_enabled'] ?? false) ? 'bg-amber-500/20 text-amber-300 border border-amber-500/30' : 'bg-white/5 text-slate-400 border border-white/10' }}">
                    {{ ($settings['vault_subscription_enabled'] ?? false) ? 'SUBSCRIPTION ACTIVE' : 'FREE VAULT PLAYBACK' }}
                </span>
            </div>

            <label class="toggle-row">
                <div>
                    <span class="text-xs font-bold text-white block">Enable Vault Offline Subscription Requirement</span>
                    <span class="text-[11px] text-slate-400">Prompts users to unlock a pass when playing downloaded videos offline</span>
                </div>
                <input type="checkbox" name="vault_subscription_enabled" value="1" {{ ($settings['vault_subscription_enabled'] ?? false) ? 'checked' : '' }} class="w-4 h-4 accent-amber-500 rounded">
            </label>

            <!-- Subscription Package & Period Plans (1 Week & 1 Month) -->
            <div class="space-y-3 pt-1">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">Package Display Name</label>
                        <input type="text" name="vault_subscription_package_name" value="{{ $settings['vault_subscription_package_name'] ?? 'MovieCat Vault VIP' }}" class="field-input">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">Currency</label>
                        <input type="text" name="vault_subscription_currency" value="{{ $settings['vault_subscription_currency'] ?? 'KES' }}" class="field-input font-mono uppercase">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                    <!-- 1 WEEK PLAN -->
                    <div class="p-4 rounded-2xl bg-white/[0.02] border border-white/10 space-y-3">
                        <div class="flex items-center justify-between">
                            <label class="flex items-center gap-2 text-xs text-white cursor-pointer font-bold">
                                <input type="checkbox" name="vault_sub_week_enabled" value="1" {{ ($settings['vault_sub_week_enabled'] ?? true) ? 'checked' : '' }} class="w-4 h-4 accent-amber-500 rounded">
                                <span>1 Week Pass (7 Days)</span>
                            </label>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-amber-500/15 text-amber-300 border border-amber-500/30">7 Days</span>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-400 mb-1">Price ({{ $settings['vault_subscription_currency'] ?? 'KES' }})</label>
                            <input type="number" step="1" name="vault_sub_price_week" value="{{ $settings['vault_sub_price_week'] ?? 50 }}" class="field-input font-mono">
                        </div>
                    </div>

                    <!-- 1 MONTH PLAN -->
                    <div class="p-4 rounded-2xl bg-white/[0.02] border border-white/10 space-y-3">
                        <div class="flex items-center justify-between">
                            <label class="flex items-center gap-2 text-xs text-white cursor-pointer font-bold">
                                <input type="checkbox" name="vault_sub_month_enabled" value="1" {{ ($settings['vault_sub_month_enabled'] ?? true) ? 'checked' : '' }} class="w-4 h-4 accent-amber-500 rounded">
                                <span>1 Month Pass (30 Days)</span>
                            </label>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">Best Value • 30 Days</span>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-400 mb-1">Price ({{ $settings['vault_subscription_currency'] ?? 'KES' }})</label>
                            <input type="number" step="1" name="vault_sub_price_month" value="{{ $settings['vault_sub_price_month'] ?? 100 }}" class="field-input font-mono">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payment Gateways Management -->
            <div class="pt-4 border-t border-white/10 space-y-4">
                <div>
                    <h3 class="text-sm font-extrabold text-white">Payment Gateways</h3>
                    <p class="text-[11px] text-slate-400">Enable or disable payment gateways and manage API credentials.</p>
                </div>

                <div class="space-y-4">
                    <!-- 1. M-PESA DARAJA STK PUSH -->
                    <div class="p-4 rounded-2xl bg-white/[0.02] border border-white/10 space-y-3">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <label class="flex items-center gap-2.5 text-xs text-white cursor-pointer font-bold">
                                <input type="checkbox" name="gateway_mpesa_enabled" value="1" {{ ($settings['gateway_mpesa_enabled'] ?? true) ? 'checked' : '' }} class="w-4 h-4 accent-emerald-500 rounded">
                                <span class="text-sm">Safaricom M-Pesa (Direct STK Push)</span>
                            </label>
                            <label class="flex items-center gap-2 text-[11px] text-slate-300 cursor-pointer">
                                <input type="checkbox" name="mpesa_live" value="1" {{ ($settings['mpesa_live'] ?? false) ? 'checked' : '' }} class="w-3.5 h-3.5 accent-amber-500 rounded">
                                <span>Live Production Mode</span>
                            </label>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-1">
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-400 mb-1">Shortcode (Paybill/Till)</label>
                                <input type="text" name="mpesa_shortcode" value="{{ $settings['mpesa_shortcode'] ?? '174379' }}" class="field-input font-mono">
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-400 mb-1">Passkey</label>
                                <input type="text" name="mpesa_passkey" value="{{ $settings['mpesa_passkey'] ?? 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919' }}" class="field-input font-mono">
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-400 mb-1">Consumer Key</label>
                                <input type="text" name="mpesa_consumer_key" value="{{ $settings['mpesa_consumer_key'] ?? '' }}" placeholder="Consumer Key" class="field-input font-mono">
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-400 mb-1">Consumer Secret</label>
                                <input type="text" name="mpesa_consumer_secret" value="{{ $settings['mpesa_consumer_secret'] ?? '' }}" placeholder="Consumer Secret" class="field-input font-mono">
                            </div>
                            <div class="sm:col-span-2 lg:col-span-4">
                                <label class="block text-[10px] font-semibold text-slate-400 mb-1">Webhook Callback URL</label>
                                <input type="text" name="mpesa_callback_url" value="{{ $settings['mpesa_callback_url'] ?? 'https://moviecat.djstube.com/api/v1/subscription/webhook/mpesa' }}" class="field-input font-mono">
                            </div>
                        </div>
                    </div>

                    <!-- 2. PAYHERO MOBILE MONEY -->
                    <div class="p-4 rounded-2xl bg-white/[0.02] border border-white/10 space-y-3">
                        <div class="flex items-center justify-between">
                            <label class="flex items-center gap-2.5 text-xs text-white cursor-pointer font-bold">
                                <input type="checkbox" name="gateway_payhero_enabled" value="1" {{ ($settings['gateway_payhero_enabled'] ?? true) ? 'checked' : '' }} class="w-4 h-4 accent-emerald-500 rounded">
                                <span class="text-sm">PayHero Gateway</span>
                            </label>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-1">
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-400 mb-1">API Username</label>
                                <input type="text" name="payhero_api_username" value="{{ $settings['payhero_api_username'] ?? '' }}" placeholder="API Username" class="field-input font-mono">
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-400 mb-1">API Password</label>
                                <input type="text" name="payhero_api_password" value="{{ $settings['payhero_api_password'] ?? '' }}" placeholder="API Password" class="field-input font-mono">
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-400 mb-1">Basic Auth Token</label>
                                <input type="text" name="payhero_basic_token" value="{{ $settings['payhero_basic_token'] ?? '' }}" placeholder="Basic ..." class="field-input font-mono">
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-400 mb-1">Channel ID</label>
                                <input type="text" name="payhero_channel_id" value="{{ $settings['payhero_channel_id'] ?? '14226' }}" placeholder="14226" class="field-input font-mono">
                            </div>
                        </div>
                    </div>

                    <!-- 3. FLUTTERWAVE (V4 OAUTH 2.0 & REGIONAL) -->
                    <div class="p-4 rounded-2xl bg-white/[0.02] border border-white/10 space-y-4">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div class="flex items-center gap-2.5">
                                <label class="flex items-center gap-2.5 text-xs text-white cursor-pointer font-bold">
                                    <input type="checkbox" name="gateway_flutterwave_enabled" value="1" {{ ($settings['gateway_flutterwave_enabled'] ?? true) ? 'checked' : '' }} class="w-4 h-4 accent-emerald-500 rounded">
                                    <span class="text-sm">Flutterwave (East Africa & Cards)</span>
                                </label>
                                <span class="px-2 py-0.5 rounded-full bg-emerald-500/15 border border-emerald-500/30 text-[10px] font-bold text-emerald-400">
                                    v4 Live Ready
                                </span>
                            </div>
                            <label class="flex items-center gap-2 text-[11px] text-slate-300 cursor-pointer">
                                <input type="checkbox" name="flutterwave_live" value="1" {{ ($settings['flutterwave_live'] ?? false) ? 'checked' : '' }} class="w-3.5 h-3.5 accent-amber-500 rounded">
                                <span>Live Production Mode</span>
                            </label>
                        </div>

                        <!-- v4 Primary Credentials (OAuth 2.0 & AES-256-GCM) -->
                        <div>
                            <div class="text-[11px] font-semibold text-rose-400 mb-2 flex items-center gap-1.5">
                                <span>⚡ Flutterwave v4 Live Credentials (OAuth 2.0 + AES-256-GCM)</span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-400 mb-1">v4 Client ID</label>
                                    <input type="text" name="flutterwave_client_id" value="{{ $settings['flutterwave_client_id'] ?? '' }}" placeholder="41b13e0a-1bc2-..." class="field-input font-mono">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-400 mb-1">v4 Client Secret</label>
                                    <input type="password" name="flutterwave_client_secret" value="{{ $settings['flutterwave_client_secret'] ?? '' }}" placeholder="v4 live client secret" class="field-input font-mono">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-400 mb-1">v4 Encryption Key</label>
                                    <input type="text" name="flutterwave_encryption_key" value="{{ $settings['flutterwave_encryption_key'] ?? '' }}" placeholder="6e5uIDm7Xcmr..." class="field-input font-mono">
                                </div>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-2.5">
                                <div>
                                    <label class="block text-[10px] font-semibold text-emerald-400 mb-1">Flutterwave Hosted Checkout Secret Key (FLWSECK-...) (Recommended)</label>
                                    <input type="password" name="flutterwave_secret_key" value="{{ $settings['flutterwave_secret_key'] ?? '' }}" placeholder="FLWSECK-..." class="field-input font-mono">
                                    <p class="text-[9px] text-slate-400 mt-1">Generates official dynamic <code class="bg-black/30 px-1 rounded">checkout.flutterwave.com</code> pages automatically. Get it from Flutterwave Dashboard &gt; Settings &gt; API Keys &gt; 'Switch to v3 API keys'.</p>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-400 mb-1">Webhook Secret Hash (Optional)</label>
                                    <input type="text" name="flutterwave_secret_hash" value="{{ $settings['flutterwave_secret_hash'] ?? '' }}" placeholder="verif-hash signature" class="field-input font-mono">
                                </div>
                            </div>
                            <div class="mt-2.5">
                                <label class="block text-[10px] font-semibold text-slate-400 mb-1">Custom Payment Link URL (Optional Fallback)</label>
                                <input type="url" name="flutterwave_payment_link" value="{{ $settings['flutterwave_payment_link'] ?? '' }}" placeholder="Leave blank to use Flutterwave's dynamic hosted checkout page" class="field-input font-mono w-full">
                            </div>

                            <!-- Flutterwave Country Routing Controls -->
                            @php
                                $flwAllowedArr = array_values(array_filter(array_map(
                                    fn($c) => strtoupper(trim($c)),
                                    explode(',', (string)($settings['flutterwave_allowed_countries'] ?? 'UG,TZ,RW,NG,GH,ZA,ZM,MW,GB,US,QA,AE,CA,*'))
                                )));
                                $presetCountries = [
                                    'UG' => 'Uganda (UG)',
                                    'TZ' => 'Tanzania (TZ)',
                                    'RW' => 'Rwanda (RW)',
                                    'NG' => 'Nigeria (NG)',
                                    'GH' => 'Ghana (GH)',
                                    'ZA' => 'South Africa (ZA)',
                                    'ZM' => 'Zambia (ZM)',
                                    'MW' => 'Malawi (MW)',
                                    'GB' => 'United Kingdom (GB)',
                                    'US' => 'United States (US)',
                                    'QA' => 'Qatar (QA)',
                                    'AE' => 'UAE (AE)',
                                    'CA' => 'Canada (CA)',
                                    'KE' => 'Kenya (KE)',
                                    '*'  => 'All Other International (*)',
                                ];
                                $extraCustom = array_diff($flwAllowedArr, array_keys($presetCountries));
                            @endphp
                            <div class="mt-3 p-3.5 rounded-xl bg-teal-500/5 border border-teal-500/20 space-y-2.5">
                                <input type="hidden" name="flutterwave_countries_present" value="1">
                                <div>
                                    <label class="block text-[11px] font-bold text-teal-300">🌍 Flutterwave Allowed Countries (Geo-Routing)</label>
                                    <p class="text-[10px] text-slate-400 mt-0.5">
                                        Kenya (KE) users automatically see your active <strong>M-Pesa / PayHero</strong> gateway. Select which countries should display <strong>Flutterwave</strong> below (check Kenya too only if you want Flutterwave offered alongside M-Pesa/PayHero in Kenya).
                                    </p>
                                </div>
                                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
                                    @foreach($presetCountries as $code => $label)
                                        <label class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg bg-white/[0.03] border border-white/10 hover:border-teal-500/40 text-[11px] text-slate-200 cursor-pointer">
                                            <input type="checkbox" name="flutterwave_countries[]" value="{{ $code }}" {{ in_array($code, $flwAllowedArr, true) ? 'checked' : '' }} class="w-3.5 h-3.5 accent-teal-500 rounded">
                                            <span class="truncate">{{ $label }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-400 mb-1">Additional Country ISO Codes (comma-separated, optional)</label>
                                    <input type="text" name="flutterwave_custom_countries" value="{{ implode(',', $extraCustom) }}" placeholder="e.g. DE,FR,AU,IN" class="field-input font-mono w-full">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. DRAMACAT STANDALONE SHORTS APP (X-App-Id: dramacat) -->
        <div id="dramacat-settings" class="settings-card space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-white/10">
                <div>
                    <h2 class="text-base sm:text-lg font-extrabold text-white">DramaCat Standalone Shorts App</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Shares your M-Pesa, PayHero &amp; Flutterwave gateways above while keeping separate AdMob IDs and OTA version control via <code class="text-teal-300">X-App-Id: dramacat</code>.</p>
                </div>
                <span class="text-[11px] font-bold px-3 py-1 rounded-full bg-rose-500/15 text-rose-300 border border-rose-500/30">
                    SHORTS APP
                </span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">DramaCat Latest Version</label>
                    <input type="text" name="dramacat_latest_app_version" value="{{ $settings['dramacat_latest_app_version'] ?? '1.0.0' }}" placeholder="1.0.0" class="field-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">DramaCat Min Version</label>
                    <input type="text" name="dramacat_min_app_version" value="{{ $settings['dramacat_min_app_version'] ?? '1.0.0' }}" placeholder="1.0.0" class="field-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">DramaCat Play Store URL</label>
                    <input type="url" name="dramacat_app_update_url" value="{{ $settings['dramacat_app_update_url'] ?? 'https://play.google.com/store/apps/details?id=com.dramacat.app' }}" placeholder="https://play.google.com/store/apps/details?id=com.dramacat.app" class="field-input font-mono">
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 pt-1">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">DramaCat Billing &amp; Access Mode (Weekly / Monthly Pass)</label>
                    @php $dcMode = $settings['dramacat_access_mode'] ?? 'vault_vip'; @endphp
                    <select name="dramacat_access_mode" class="field-input">
                        <option value="free" {{ $dcMode === 'free' ? 'selected' : '' }}>Free Watch &amp; Free Download (Ads Only)</option>
                        <option value="vault_vip" {{ $dcMode === 'vault_vip' ? 'selected' : '' }}>Free Online + Active Package Required for Vault Downloads</option>
                        <option value="all_vip" {{ $dcMode === 'all_vip' ? 'selected' : '' }}>Active Package Required for Online Watch &amp; Downloads</option>
                    </select>
                </div>
                <label class="toggle-row self-end">
                    <div>
                        <span class="text-xs font-bold text-white block">Enable DramaCat Offline Vault</span>
                        <span class="text-[11px] text-slate-400">Turn OFF to hide Vault &amp; downloads (Online Watch Only)</span>
                    </div>
                    <input type="checkbox" name="dramacat_vault_enabled" value="1" {{ ($settings['dramacat_vault_enabled'] ?? true) ? 'checked' : '' }} class="w-4 h-4 accent-teal-500 rounded">
                </label>
            </div>

            <label class="toggle-row">
                <div>
                    <span class="text-xs font-bold text-white block">Force In-App OTA Update (DramaCat)</span>
                    <span class="text-[11px] text-slate-400">Only affects DramaCat installs below DramaCat Latest Version</span>
                </div>
                <input type="checkbox" name="dramacat_force_update" value="1" {{ ($settings['dramacat_force_update'] ?? false) ? 'checked' : '' }} class="w-4 h-4 accent-teal-500 rounded">
            </label>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">DramaCat AdMob Banner ID</label>
                    <input type="text" name="dramacat_admob_banner_id" value="{{ $settings['dramacat_admob_banner_id'] ?? '' }}" placeholder="ca-app-pub-..." class="field-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">DramaCat AdMob Interstitial ID</label>
                    <input type="text" name="dramacat_admob_interstitial_id" value="{{ $settings['dramacat_admob_interstitial_id'] ?? '' }}" placeholder="ca-app-pub-..." class="field-input font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">DramaCat AdMob Rewarded ID</label>
                    <input type="text" name="dramacat_admob_rewarded_id" value="{{ $settings['dramacat_admob_rewarded_id'] ?? '' }}" placeholder="ca-app-pub-..." class="field-input font-mono">
                </div>
            </div>
        </div>

        <!-- Sticky Bottom Save Bar -->
        <div class="sticky-save-bar">
            <span class="text-xs text-slate-300">Changes broadcast immediately to all connected mobile devices.</span>
            <button type="submit" class="px-7 py-2.5 rounded-xl bg-gradient-to-r from-rose-600 to-pink-600 hover:from-rose-500 hover:to-pink-500 text-white text-xs font-bold shadow-lg shadow-rose-600/30 transition-all">
                Save Remote App Settings
            </button>
        </div>
    </form>
</div>

<script>
function selectThemeCard(themeKey) {
    const activeClassMap = {
        'default': 'is-active-default',
        'emerald_tangerine': 'is-active-emerald',
        'ink_navy_coral': 'is-active-navy',
    };

    ['default', 'emerald_tangerine', 'ink_navy_coral'].forEach(function (key) {
        const card = document.querySelector('[data-theme-card="' + key + '"]');
        const pill = document.getElementById('theme-pill-' + key);
        const stateText = document.getElementById('theme-state-' + key);
        const radio = card ? card.querySelector('input[type="radio"]') : null;

        if (!card) return;
        card.classList.remove('is-active-default', 'is-active-emerald', 'is-active-navy');

        if (key === themeKey) {
            card.classList.add(activeClassMap[key]);
            if (radio) radio.checked = true;
            if (pill) {
                pill.classList.remove('off');
                pill.classList.add('on');
            }
            if (stateText) stateText.textContent = 'ON';
        } else {
            if (radio) radio.checked = false;
            if (pill) {
                pill.classList.remove('on');
                pill.classList.add('off');
            }
            if (stateText) stateText.textContent = 'OFF';
        }
    });

    // Persist theme toggle immediately in background
    const form = document.getElementById('remote-settings-form');
    if (form) {
        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        }).catch(function () {});
    }
}
</script>
@endsection
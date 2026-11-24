<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BlockedIp extends Model
{
    protected $fillable = [
        'ip_address',
        'reason',
        'attack_type',
        'country_code',
        'country',
        'hits_blocked',
        'is_auto_banned',
        'expires_at',
        'blocked_by',
    ];

    protected function casts(): array
    {
        return [
            'is_auto_banned' => 'boolean',
            'hits_blocked' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    public static function cacheKey(string $ip): string
    {
        return 'waf_blocked_ip_' . md5(trim($ip));
    }

    public static function isBlocked(string $ip): bool
    {
        $ip = trim($ip);
        if (!$ip || in_array($ip, ['127.0.0.1', '::1'], true)) {
            return false;
        }

        try {
            $cached = Cache::get(self::cacheKey($ip));
            if ($cached !== null) {
                return $cached === '1';
            }

            if (!Schema::hasTable('blocked_ips')) {
                return false;
            }

            $record = self::where('ip_address', $ip)->first();
            if (!$record) {
                Cache::put(self::cacheKey($ip), '0', now()->addMinutes(5));
                return false;
            }

            if ($record->expires_at && $record->expires_at->isPast()) {
                $record->delete();
                Cache::put(self::cacheKey($ip), '0', now()->addMinutes(5));
                return false;
            }

            Cache::put(self::cacheKey($ip), '1', now()->addMinutes(15));
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function ban(
        string $ip,
        string $reason,
        ?string $attackType = null,
        ?string $countryCode = null,
        ?string $country = null,
        bool $isAutoBanned = false,
        ?int $durationHours = null,
        string $blockedBy = 'System WAF'
    ): ?self {
        $ip = trim($ip);
        if (!$ip || in_array($ip, ['127.0.0.1', '::1'], true)) {
            return null;
        }

        try {
            if (!Schema::hasTable('blocked_ips')) {
                return null;
            }

            $record = self::updateOrCreate(
                ['ip_address' => $ip],
                [
                    'reason' => substr($reason, 0, 250),
                    'attack_type' => $attackType,
                    'country_code' => $countryCode,
                    'country' => $country,
                    'is_auto_banned' => $isAutoBanned,
                    'expires_at' => $durationHours ? now()->addHours($durationHours) : null,
                    'blocked_by' => $blockedBy,
                ]
            );

            Cache::put(self::cacheKey($ip), '1', now()->addMinutes(15));
            return $record;
        } catch (Throwable) {
            return null;
        }
    }

    public static function unban(string $ip): void
    {
        $ip = trim($ip);
        try {
            if (Schema::hasTable('blocked_ips')) {
                self::where('ip_address', $ip)->delete();
            }
            Cache::put(self::cacheKey($ip), '0', now()->addMinutes(5));
        } catch (Throwable) {}
    }
}

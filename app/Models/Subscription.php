<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class Subscription extends Model
{
    protected $fillable = [
        "device_id",
        "app_id",
        "username",
        "package_id",
        "gateway",
        "amount",
        "period_days",
        "currency",
        "reference",
        "checkout_request_id",
        "phone",
        "status",
        "starts_at",
        "expires_at",
        "metadata",
    ];

    protected function casts(): array
    {
        return [
            "amount" => "decimal:2",
            "starts_at" => "datetime",
            "expires_at" => "datetime",
            "metadata" => "json",
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, "device_id", "device_id");
    }

    public function isActive(): bool
    {
        return $this->status === "active" && $this->expires_at && $this->expires_at->isFuture();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where("status", "active")->where("expires_at", ">", now());
    }

    /**
     * All subscriptions where payment was actually received (active, expired, or revoked after activation).
     * Excludes unpaid pending/failed attempts so lifetime & periodic revenue never drops when a pass expires or is revoked.
     */
    public function scopePaid(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereIn("status", ["active", "expired"])
              ->orWhere(function (Builder $rq) {
                  $rq->whereIn("status", ["revoked", "cancelled"])
                     ->whereNotNull("starts_at");
              });
        });
    }

    public static function hasActiveFor(?string $deviceId, ?string $username): bool
    {
        if (blank($deviceId) && blank($username)) {
            return false;
        }

        return static::active()
            ->where(function (Builder $query) use ($deviceId, $username) {
                if (!empty($deviceId)) {
                    $query->orWhere("device_id", $deviceId);
                }
                if (!empty($username)) {
                    $query->orWhere("username", $username);
                }
            })
            ->exists();
    }

    public static function getActiveForDevice(?string $deviceId): ?static
    {
        if (blank($deviceId)) {
            return null;
        }

        return static::active()
            ->where("device_id", $deviceId)
            ->latest("expires_at")
            ->first();
    }

    public static function getActiveFor(?string $deviceId, ?string $username): ?static
    {
        if (blank($deviceId) && blank($username)) {
            return null;
        }

        return static::active()
            ->where(function (Builder $query) use ($deviceId, $username) {
                if (!empty($deviceId)) {
                    $query->orWhere("device_id", $deviceId);
                }
                if (!empty($username)) {
                    $query->orWhere("username", $username);
                }
            })
            ->latest("expires_at")
            ->first();
    }
}

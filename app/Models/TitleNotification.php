<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TitleNotification extends Model
{
    protected $table = 'title_notifications';

    protected $fillable = [
        'device_id',
        'title',
        'media_type',
        'media_id',
        'year',
        'season',
        'episode',
        'poster_url',
        'message',
        'notified_by',
        'seen_at',
    ];

    protected $casts = [
        'season' => 'integer',
        'episode' => 'integer',
        'seen_at' => 'datetime',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id', 'device_id');
    }
}

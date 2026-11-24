<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecurityEvent extends Model
{
    protected $fillable = [
        'ip_address',
        'country_code',
        'country',
        'city',
        'attack_type',
        'severity',
        'target_interest',
        'method',
        'path',
        'query_string',
        'user_agent',
        'payload_snippet',
        'blocked',
    ];

    protected function casts(): array
    {
        return [
            'blocked' => 'boolean',
        ];
    }
}

<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class CalendarEvent extends Model
{
    protected $table = 'events';

    protected $fillable = [
        'title',
        'event_type',
        'start_at',
        'end_at',
        'all_day',
        'location',
        'master_ids',
        'jitsi_room',
        'description',
        'created_by',
    ];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'all_day' => 'boolean',
        'master_ids' => 'array',
    ];
}

<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class OutDutyApplicationUser extends Model
{
    protected $table = 'out_duty_application_users';

    protected $casts = [
        'out_duty_application_id' => 'int',
        'user_id' => 'int',
    ];

    protected $fillable = [
        'out_duty_application_id',
        'user_id',
    ];

    public function out_duty_application()
    {
        return $this->belongsTo(OutDutyApplication::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Membership extends Model
{
    protected $fillable = [
        'mahasiswa_id',
        'membership_plan_id',
        'status',
        'start_date',
        'end_date',
        'order_id',
        'snap_token',
        'redirect_url',
    ];

    protected function casts(): array
    {
        return [
            'mahasiswa_id' => 'integer',
            'membership_plan_id' => 'integer',
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
        ];
    }

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'membership_plan_id');
    }
}

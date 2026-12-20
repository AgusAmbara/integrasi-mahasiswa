<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipPlan extends Model
{
    protected $fillable = [
        'nama',
        'harga',
        'durasi_hari',
    ];

    protected function casts(): array
    {
        return [
            'harga' => 'integer',
            'durasi_hari' => 'integer',
        ];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}

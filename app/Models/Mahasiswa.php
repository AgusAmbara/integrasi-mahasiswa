<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Mahasiswa extends Model
{
    protected $fillable = [
        'nim', 'nama', 'angkatan', 'jurusan'
    ];

    protected function casts(): array
    {
        return ['angkatan' => 'integer'];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}

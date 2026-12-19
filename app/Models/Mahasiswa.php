<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Mahasiswa extends Model
{
    protected $fillable = [
        'nim', 'nama', 'angkatan', 'jurusan'
    ];

    protected function casts(): array
    {
        return ['angkatan' => 'integer'];
    }
}
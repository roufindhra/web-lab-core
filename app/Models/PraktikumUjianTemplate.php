<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'nama',
    'scope',
    'praktikum_id',
    'komponen',
    'logika',
])]
class PraktikumUjianTemplate extends Model
{
    protected $table = 'praktikum_ujian_template';

    protected function casts(): array
    {
        return [
            'komponen' => 'array',
            'logika' => 'array',
        ];
    }

    public function praktikum(): BelongsTo
    {
        return $this->belongsTo(Praktikum::class);
    }
}

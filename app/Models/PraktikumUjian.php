<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'praktikum_id',
    'nama',
    'tipe',
    'plug',
    'tanggal',
    'status',
    'komponen',
    'logika',
])]
class PraktikumUjian extends Model
{
    protected $table = 'praktikum_ujian';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'komponen' => 'array',
            'logika' => 'array',
        ];
    }

    public function praktikum(): BelongsTo
    {
        return $this->belongsTo(Praktikum::class);
    }

    public function nilai(): HasMany
    {
        return $this->hasMany(PraktikumUjianNilai::class, 'ujian_id');
    }
}

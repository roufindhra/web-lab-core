<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'kegiatan_id',
    'kode',
    'sesi',
    'nama',
    'bobot',
    'tingkat_keparahan',
    'deskripsi',
])]
class KemahKerjaAturan extends Model
{
    protected $table = 'kemah_kerja_aturan';

    protected function casts(): array
    {
        return [
            'bobot' => 'float',
            'tingkat_keparahan' => 'array',
        ];
    }

    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(KemahKerja::class, 'kegiatan_id');
    }

    public function kejadian(): HasMany
    {
        return $this->hasMany(KemahKerjaKejadian::class, 'aturan_id');
    }
}

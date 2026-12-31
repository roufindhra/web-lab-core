<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'kegiatan_id',
    'nama',
    'area',
    'ketua_id',
])]
class KemahKerjaKelompok extends Model
{
    protected $table = 'kemah_kerja_kelompok';

    protected function casts(): array
    {
        return [
            'ketua_id' => 'integer',
        ];
    }

    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(KemahKerja::class, 'kegiatan_id');
    }

    public function ketua(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class, 'ketua_id');
    }

    public function peserta(): HasMany
    {
        return $this->hasMany(KemahKerjaPeserta::class, 'kelompok_id');
    }
}

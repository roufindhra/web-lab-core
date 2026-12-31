<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'kegiatan_id',
    'mahasiswa_id',
    'kelompok_id',
])]
class KemahKerjaPeserta extends Model
{
    protected $table = 'kemah_kerja_peserta';

    protected function casts(): array
    {
        return [
            'mahasiswa_id' => 'integer',
            'kelompok_id' => 'integer',
        ];
    }

    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(KemahKerja::class, 'kegiatan_id');
    }

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    public function kelompok(): BelongsTo
    {
        return $this->belongsTo(KemahKerjaKelompok::class, 'kelompok_id');
    }
}

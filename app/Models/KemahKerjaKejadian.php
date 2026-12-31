<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'kegiatan_id',
    'hari_ke',
    'sesi',
    'aturan_id',
    'kelompok_id',
    'alokasi',
    'bobot_anggota',
    'keparahan',
    'catatan',
])]
class KemahKerjaKejadian extends Model
{
    protected $table = 'kemah_kerja_kejadian';

    protected function casts(): array
    {
        return [
            'hari_ke' => 'integer',
            'aturan_id' => 'integer',
            'kelompok_id' => 'integer',
            'bobot_anggota' => 'array',
        ];
    }

    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(KemahKerja::class, 'kegiatan_id');
    }

    public function aturan(): BelongsTo
    {
        return $this->belongsTo(KemahKerjaAturan::class, 'aturan_id');
    }

    public function kelompok(): BelongsTo
    {
        return $this->belongsTo(KemahKerjaKelompok::class, 'kelompok_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'praktikum_id',
    'pertemuan_id',
    'nama',
    'deskripsi',
    'jenis',
    'cakupan',
    'plug',
    'tanggal',
    'status',
    'mode_penilaian',
    'pakai_bobot_kontribusi',
    'parameter',
])]
class PraktikumTugas extends Model
{
    protected $table = 'praktikum_tugas';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'pakai_bobot_kontribusi' => 'boolean',
            'parameter' => 'array',
        ];
    }

    public function praktikum(): BelongsTo
    {
        return $this->belongsTo(Praktikum::class);
    }

    public function pertemuan(): BelongsTo
    {
        return $this->belongsTo(PraktikumPertemuan::class, 'pertemuan_id');
    }

    public function nilai(): HasMany
    {
        return $this->hasMany(PraktikumTugasNilai::class, 'tugas_id');
    }

    public function kontribusi(): HasMany
    {
        return $this->hasMany(PraktikumTugasKontribusi::class, 'tugas_id');
    }
}

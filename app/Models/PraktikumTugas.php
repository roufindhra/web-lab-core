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
    'parameter',
])]
class PraktikumTugas extends Model
{
    protected $table = 'praktikum_tugas';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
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
}

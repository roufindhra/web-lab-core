<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tugas_id',
    'mahasiswa_id',
    'nilai',
    'status',
    'catatan',
    'revisi',
])]
class PraktikumTugasNilai extends Model
{
    protected $table = 'praktikum_tugas_nilai';

    protected function casts(): array
    {
        return [
            'nilai' => 'array',
            'revisi' => 'integer',
        ];
    }

    public function tugas(): BelongsTo
    {
        return $this->belongsTo(PraktikumTugas::class, 'tugas_id');
    }

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class);
    }
}

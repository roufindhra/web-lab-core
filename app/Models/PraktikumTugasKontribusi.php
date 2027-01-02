<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tugas_id',
    'mahasiswa_id',
    'bobot',
])]
class PraktikumTugasKontribusi extends Model
{
    protected $table = 'praktikum_tugas_kontribusi';

    protected function casts(): array
    {
        return [
            'bobot' => 'float',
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

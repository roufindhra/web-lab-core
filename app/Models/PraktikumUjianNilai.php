<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'ujian_id',
    'entitas_key',
    'nilai',
    'revisi',
])]
class PraktikumUjianNilai extends Model
{
    protected $table = 'praktikum_ujian_nilai';

    protected function casts(): array
    {
        return [
            'nilai' => 'array',
            'revisi' => 'integer',
        ];
    }

    public function ujian(): BelongsTo
    {
        return $this->belongsTo(PraktikumUjian::class, 'ujian_id');
    }
}

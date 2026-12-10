<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'praktikum_id',
    'bobot',
    'mode',
    'mapping',
])]
class PraktikumEksporKampus extends Model
{
    protected $table = 'praktikum_ekspor_kampus';

    protected function casts(): array
    {
        return [
            'bobot' => 'array',
            'mapping' => 'array',
        ];
    }

    public function praktikum(): BelongsTo
    {
        return $this->belongsTo(Praktikum::class);
    }
}

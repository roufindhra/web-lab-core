<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'kunci',
    'nilai',
])]
class Pengaturan extends Model
{
    protected $table = 'pengaturan';

    protected function casts(): array
    {
        return [
            'nilai' => 'array',
        ];
    }
}

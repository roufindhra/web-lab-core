<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'nama',
    'slug',
    'angkatan',
    'desa',
    'tanggal_mulai',
    'tanggal_selesai',
    'status',
    'deskripsi',
])]
class KemahKerja extends Model
{
    protected $table = 'kemah_kerja';

    protected function casts(): array
    {
        return [
            'angkatan' => 'integer',
            'tanggal_mulai' => 'date:Y-m-d',
            'tanggal_selesai' => 'date:Y-m-d',
        ];
    }

    public function kelompok(): HasMany
    {
        return $this->hasMany(KemahKerjaKelompok::class, 'kegiatan_id');
    }

    public function peserta(): HasMany
    {
        return $this->hasMany(KemahKerjaPeserta::class, 'kegiatan_id');
    }

    public function aturan(): HasMany
    {
        return $this->hasMany(KemahKerjaAturan::class, 'kegiatan_id');
    }

    public function kejadian(): HasMany
    {
        return $this->hasMany(KemahKerjaKejadian::class, 'kegiatan_id');
    }

    public function alokasi(): HasMany
    {
        return $this->hasMany(KemahKerjaAlokasiHarian::class, 'kegiatan_id');
    }
}

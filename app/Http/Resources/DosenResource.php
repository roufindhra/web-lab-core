<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DosenResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'nip' => $this->nip,
            'surel' => $this->surel,
            'kepakaran' => $this->kepakaran,
            'pengampu' => $this->pengampu,
            'pengampu_slug' => $this->pengampu_slug,
            'is_active' => $this->is_active,
            'role' => $this->role,
        ];
    }
}

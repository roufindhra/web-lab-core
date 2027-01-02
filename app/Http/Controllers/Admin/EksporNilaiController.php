<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Praktikum;
use App\Services\EksporNilaiMentahService;
use Illuminate\Http\Response;

class EksporNilaiController extends Controller
{
    public function __construct(private readonly EksporNilaiMentahService $ekspor) {}

    public function download(Praktikum $praktikum): Response
    {
        $hasil = $this->ekspor->buat($praktikum);

        return response($hasil['content'], 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.addslashes($hasil['filename']).'"',
        ]);
    }
}

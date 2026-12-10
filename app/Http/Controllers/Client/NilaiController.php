<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Mahasiswa;
use App\Models\Praktikum;
use App\Services\NilaiMahasiswaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NilaiController extends Controller
{
    public function __construct(private readonly NilaiMahasiswaService $nilai) {}

    public function index(Request $request): JsonResponse
    {
        /** @var Mahasiswa $mahasiswa */
        $mahasiswa = $request->user();

        return response()->json([
            'data' => $this->nilai->daftarPraktikum($mahasiswa),
        ]);
    }

    public function show(Request $request, Praktikum $praktikum): JsonResponse
    {
        /** @var Mahasiswa $mahasiswa */
        $mahasiswa = $request->user();

        abort_unless(
            in_array($praktikum->praktikum_slug, (array) ($mahasiswa->praktikum ?? []), true),
            404,
            'Praktikum tidak ditemukan.',
        );

        return response()->json([
            'data' => $this->nilai->detail($praktikum, $mahasiswa),
        ]);
    }
}

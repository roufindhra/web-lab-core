<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KemahKerja;
use App\Services\KemahKerjaPenilaianService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KemahKerjaRekapController extends Controller
{
    public function __construct(private readonly KemahKerjaPenilaianService $penilaian) {}

    public function index(Request $request, KemahKerja $kegiatan): JsonResponse
    {
        $rekap = $this->penilaian->rekap($kegiatan);

        if ($request->filled('hari_ke')) {
            $data = $request->validate([
                'hari_ke' => ['integer', 'min:1', 'max:'.count($rekap['hari'])],
            ]);
            $hari = collect($rekap['hari'])->firstWhere('hari_ke', (int) $data['hari_ke']);
            if ($hari !== null) {
                $hari['pengukuran'] = (object) $hari['pengukuran'];
                $hari['laporan']['nilai'] = (object) $hari['laporan']['nilai'];
            }

            return response()->json(['hari' => $hari, 'akhir' => $rekap['akhir']]);
        }

        return response()->json($rekap);
    }
}

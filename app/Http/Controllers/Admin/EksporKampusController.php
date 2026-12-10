<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Praktikum;
use App\Services\EksporKampusService;
use App\Services\RekapKampusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class EksporKampusController extends Controller
{
    public function __construct(
        private readonly RekapKampusService $rekap,
        private readonly EksporKampusService $ekspor,
    ) {}

    public function pengaturan(Praktikum $praktikum): JsonResponse
    {
        return response()->json([
            'bobot' => $this->rekap->bobotPraktikum($praktikum),
            'huruf_mutu' => $this->rekap->hurufMutu(),
        ]);
    }

    public function simpanPengaturan(Request $request, Praktikum $praktikum): JsonResponse
    {
        if ($request->user()->role !== 'dosen') {
            abort(403, 'Pengaturan bobot ekspor kampus hanya dapat diubah oleh dosen.');
        }

        $data = $request->validate([
            'bobot' => ['required', 'array'],
            'bobot.case_based' => ['required', 'numeric', 'min:0', 'max:100'],
            'bobot.project_based' => ['required', 'numeric', 'min:0', 'max:100'],
            'bobot.tugas' => ['required', 'numeric', 'min:0', 'max:100'],
            'bobot.kuis' => ['required', 'numeric', 'min:0', 'max:100'],
            'bobot.ets' => ['required', 'numeric', 'min:0', 'max:100'],
            'bobot.eas' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $total = array_sum($data['bobot']);

        if (abs($total - 100) > 0.01) {
            throw ValidationException::withMessages([
                'bobot' => "Total bobot harus 100, sekarang {$total}.",
            ]);
        }

        return response()->json([
            'bobot' => $this->rekap->simpanBobotPraktikum($praktikum, $data['bobot']),
        ]);
    }

    public function download(Praktikum $praktikum): Response
    {
        $hasil = $this->ekspor->buat($praktikum);

        return response($hasil['content'], 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.addslashes($hasil['filename']).'"',
        ]);
    }
}

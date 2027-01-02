<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Praktikum;
use App\Services\EksporKampusService;
use App\Services\RekapKampusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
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
            'mode' => $this->rekap->modePraktikum($praktikum),
            'bobot' => $this->rekap->bobotPraktikum($praktikum),
            'mapping' => $this->rekap->mappingPraktikum($praktikum),
            'agenda' => $this->rekap->agendaPraktikum($praktikum),
            'huruf_mutu' => $this->rekap->hurufMutu(),
        ]);
    }

    public function distribusi(Praktikum $praktikum): JsonResponse
    {
        $mode = $this->rekap->modePraktikum($praktikum);
        $bobot = $this->rekap->bobotPraktikum($praktikum);
        $mapping = $this->rekap->mappingPraktikum($praktikum);
        $rekap = $this->rekap->rekapDenganAturan(
            $praktikum,
            $mode,
            $bobot,
            $mapping,
            $this->rekap->hurufMutu(),
        );

        return response()->json([
            'data' => array_merge([
                'mode' => $mode,
                'bobot' => $bobot,
                'mapping' => $mapping,
            ], $this->rekap->distribusi($rekap)),
        ]);
    }

    public function preview(Request $request, Praktikum $praktikum): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['sometimes', Rule::in([RekapKampusService::MODE_KOMPONEN, RekapKampusService::MODE_AGENDA])],
            'bobot' => ['sometimes', 'nullable', 'array'],
            'bobot.case_based' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'bobot.project_based' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'bobot.tugas' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'bobot.kuis' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'bobot.ets' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'bobot.eas' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'mapping' => ['sometimes', 'nullable', 'array'],
            'mapping.*.tipe' => ['required', Rule::in(['pertemuan', 'ujian', 'tugas'])],
            'mapping.*.id' => ['required', 'integer', 'min:1'],
            'mapping.*.kategori' => ['required', Rule::in(RekapKampusService::KATEGORI)],
            'mapping.*.bobot' => ['required', 'numeric', 'min:0', 'max:100'],
            'mapping.*.urutan' => ['nullable', 'integer', 'min:0'],
        ]);

        $mode = $data['mode'] ?? $this->rekap->modePraktikum($praktikum);
        $bobot = $this->rekap->bobotPraktikum($praktikum);

        if (is_array($data['bobot'] ?? null)) {
            foreach (RekapKampusService::KATEGORI as $kategori) {
                if (array_key_exists($kategori, $data['bobot']) && $data['bobot'][$kategori] !== null) {
                    $bobot[$kategori] = (float) $data['bobot'][$kategori];
                }
            }
        }

        $bobot = $this->rekap->normalisasiBobot($bobot);
        $mapping = array_key_exists('mapping', $data)
            ? $this->rekap->normalisasiMapping($data['mapping'] ?? [])
            : $this->rekap->mappingPraktikum($praktikum);

        $rekap = $this->rekap->rekapDenganAturan(
            $praktikum,
            $mode,
            $bobot,
            $mapping,
            $this->rekap->hurufMutu(),
        );

        return response()->json([
            'data' => array_merge([
                'mode' => $mode,
                'bobot' => $bobot,
                'mapping' => $mapping,
            ], $this->rekap->distribusi($rekap)),
        ]);
    }

    public function simpanPengaturan(Request $request, Praktikum $praktikum): JsonResponse
    {
        if ($request->user()->role !== 'dosen') {
            abort(403, 'Pengaturan bobot ekspor kampus hanya dapat diubah oleh dosen.');
        }

        $data = $request->validate([
            'mode' => ['sometimes', Rule::in([RekapKampusService::MODE_KOMPONEN, RekapKampusService::MODE_AGENDA])],
            'bobot' => ['required', 'array'],
            'bobot.case_based' => ['required', 'numeric', 'min:0', 'max:100'],
            'bobot.project_based' => ['required', 'numeric', 'min:0', 'max:100'],
            'bobot.tugas' => ['required', 'numeric', 'min:0', 'max:100'],
            'bobot.kuis' => ['required', 'numeric', 'min:0', 'max:100'],
            'bobot.ets' => ['required', 'numeric', 'min:0', 'max:100'],
            'bobot.eas' => ['required', 'numeric', 'min:0', 'max:100'],
            'mapping' => ['nullable', 'array'],
            'mapping.*.tipe' => ['required', Rule::in(['pertemuan', 'ujian', 'tugas'])],
            'mapping.*.id' => ['required', 'integer', 'min:1'],
            'mapping.*.kategori' => ['required', Rule::in(RekapKampusService::KATEGORI)],
            'mapping.*.bobot' => ['required', 'numeric', 'min:0', 'max:100'],
            'mapping.*.urutan' => ['nullable', 'integer', 'min:0'],
        ]);

        $total = array_sum($data['bobot']);

        if (abs($total - 100) > 0.01) {
            throw ValidationException::withMessages([
                'bobot' => "Total bobot harus 100, sekarang {$total}.",
            ]);
        }

        $mapping = $data['mapping'] ?? [];
        $this->validasiMapping($praktikum, $mapping);

        return response()->json($this->rekap->simpanPengaturan(
            $praktikum,
            $data['mode'] ?? $this->rekap->modePraktikum($praktikum),
            $data['bobot'],
            $mapping,
        ));
    }

    public function download(Praktikum $praktikum): Response
    {
        if (
            $this->rekap->modePraktikum($praktikum) === RekapKampusService::MODE_AGENDA
            && $this->rekap->mappingPraktikum($praktikum) === []
        ) {
            throw ValidationException::withMessages([
                'mapping' => 'Mapping agenda belum diatur. Petakan minimal satu card sebelum ekspor.',
            ]);
        }

        $hasil = $this->ekspor->buat($praktikum);

        return response($hasil['content'], 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.addslashes($hasil['filename']).'"',
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $mapping
     */
    private function validasiMapping(Praktikum $praktikum, array $mapping): void
    {
        $pertemuanIds = $praktikum->pertemuan()->pluck('id')->all();
        $ujianIds = $praktikum->ujian()->pluck('id')->all();
        $tugasIds = $praktikum->tugas()
            ->where('mode_penilaian', 'nilai')
            ->pluck('id')
            ->all();
        $terlihat = [];

        foreach ($mapping as $index => $item) {
            $id = (int) ($item['id'] ?? 0);
            $tipe = (string) ($item['tipe'] ?? '');
            $valid = match ($tipe) {
                'pertemuan' => in_array($id, $pertemuanIds, true),
                'ujian' => in_array($id, $ujianIds, true),
                'tugas' => in_array($id, $tugasIds, true),
                default => false,
            };

            if (! $valid) {
                throw ValidationException::withMessages([
                    "mapping.{$index}.id" => 'Card tidak ditemukan pada praktikum ini.',
                ]);
            }

            $key = $tipe.':'.$id;

            if (isset($terlihat[$key])) {
                throw ValidationException::withMessages([
                    "mapping.{$index}.id" => 'Card tidak boleh dipetakan lebih dari sekali.',
                ]);
            }

            $terlihat[$key] = true;
        }
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KemahKerja;
use App\Models\KemahKerjaAlokasiHarian;
use App\Models\KemahKerjaPeserta;
use App\Services\KemahKerjaPenilaianService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KemahKerjaAlokasiController extends Controller
{
    public function __construct(private readonly KemahKerjaPenilaianService $penilaian) {}

    public function index(KemahKerja $kegiatan): JsonResponse
    {
        $items = $kegiatan->alokasi()
            ->orderBy('hari_ke')
            ->orderBy('kelompok_id')
            ->get()
            ->map(fn (KemahKerjaAlokasiHarian $alokasi): array => $this->format($alokasi));

        return response()->json(['data' => $items]);
    }

    public function save(Request $request, KemahKerja $kegiatan): JsonResponse
    {
        $jumlahHari = $this->penilaian->jumlahHari($kegiatan);
        $data = $request->validate([
            'hari_ke' => ['required', 'integer', 'min:1', 'max:'.$jumlahHari],
            'kelompok_id' => [
                'required',
                'integer',
                Rule::exists('kemah_kerja_kelompok', 'id')
                    ->where(fn ($query) => $query->where('kegiatan_id', $kegiatan->id)),
            ],
            'alokasi' => ['required', 'string', Rule::in(['rata', 'anggota'])],
            'bobot_anggota' => ['nullable', 'array'],
            'bobot_anggota.*' => ['numeric', 'min:0', 'max:100'],
        ]);

        $alokasi = $data['alokasi'];
        $bobotAnggota = $data['bobot_anggota'] ?? [];

        if ($alokasi === 'anggota') {
            $bobotAnggota = $this->validasiBobotAnggota(
                $kegiatan,
                (int) $data['kelompok_id'],
                $bobotAnggota,
            );
            $total = array_sum($bobotAnggota);
            if ($bobotAnggota === [] || abs($total - 100) > 0.01) {
                throw ValidationException::withMessages([
                    'bobot_anggota' => 'Total persentase bobot anggota harus 100%.',
                ]);
            }
        } else {
            $bobotAnggota = [];
        }

        $model = KemahKerjaAlokasiHarian::updateOrCreate(
            [
                'kegiatan_id' => $kegiatan->id,
                'hari_ke' => (int) $data['hari_ke'],
                'kelompok_id' => (int) $data['kelompok_id'],
            ],
            [
                'alokasi' => $alokasi,
                'bobot_anggota' => $bobotAnggota === [] ? null : $bobotAnggota,
            ],
        );

        return response()->json($this->format($model));
    }

    /**
     * @param  array<int|string, mixed>  $bobotAnggota
     * @return array<string, float>
     */
    private function validasiBobotAnggota(
        KemahKerja $kegiatan,
        int $kelompokId,
        array $bobotAnggota,
    ): array {
        $anggotaIds = KemahKerjaPeserta::where('kegiatan_id', $kegiatan->id)
            ->where('kelompok_id', $kelompokId)
            ->pluck('mahasiswa_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $normalized = [];
        foreach ($bobotAnggota as $mahasiswaId => $bobot) {
            $id = (int) $mahasiswaId;
            if (! in_array($id, $anggotaIds, true)) {
                throw ValidationException::withMessages([
                    'bobot_anggota' => 'Bobot anggota hanya boleh untuk anggota kelompok yang dipilih.',
                ]);
            }
            $nilai = (float) $bobot;
            if ($nilai > 0) {
                $normalized[(string) $id] = $nilai;
            }
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    private function format(KemahKerjaAlokasiHarian $alokasi): array
    {
        return [
            'kegiatan_id' => $alokasi->kegiatan_id,
            'hari_ke' => (int) $alokasi->hari_ke,
            'kelompok_id' => (int) $alokasi->kelompok_id,
            'alokasi' => $alokasi->alokasi,
            'bobot_anggota' => (object) (is_array($alokasi->bobot_anggota) ? $alokasi->bobot_anggota : []),
        ];
    }
}

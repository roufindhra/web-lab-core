<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KemahKerja;
use App\Models\KemahKerjaAturan;
use App\Models\KemahKerjaKejadian;
use App\Models\KemahKerjaPeserta;
use App\Services\KemahKerjaPenilaianService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KemahKerjaKejadianController extends Controller
{
    public function __construct(private readonly KemahKerjaPenilaianService $penilaian) {}

    public function index(KemahKerja $kegiatan): JsonResponse
    {
        $items = $kegiatan->kejadian()
            ->orderBy('hari_ke')
            ->orderBy('id')
            ->with('aturan')
            ->get()
            ->map(fn (KemahKerjaKejadian $kejadian): array => $this->format($kejadian));

        return response()->json(['data' => $items]);
    }

    public function store(Request $request, KemahKerja $kegiatan): JsonResponse
    {
        $payload = $this->validateKejadian($request, $kegiatan);
        $kejadian = $kegiatan->kejadian()->create($payload);

        return response()->json($this->format($kejadian), 201);
    }

    public function update(Request $request, KemahKerja $kegiatan, KemahKerjaKejadian $kejadian): JsonResponse
    {
        $this->pastikanMilik($kegiatan, $kejadian);
        $payload = $this->validateKejadian($request, $kegiatan);
        $kejadian->update($payload);

        return response()->json($this->format($kejadian->fresh()));
    }

    public function destroy(KemahKerja $kegiatan, KemahKerjaKejadian $kejadian): JsonResponse
    {
        $this->pastikanMilik($kegiatan, $kejadian);
        $kejadian->delete();

        return response()->json(['message' => 'Catatan pelanggaran dihapus.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateKejadian(Request $request, KemahKerja $kegiatan): array
    {
        $jumlahHari = $this->penilaian->jumlahHari($kegiatan);

        $data = $request->validate([
            'hari_ke' => ['required', 'integer', 'min:1', 'max:'.$jumlahHari],
            'sesi' => ['required', 'string', Rule::in(['pengukuran', 'laporan'])],
            'aturan_id' => [
                'required',
                'integer',
                Rule::exists('kemah_kerja_aturan', 'id')
                    ->where(fn ($query) => $query->where('kegiatan_id', $kegiatan->id)),
            ],
            'kelompok_id' => [
                'nullable',
                'integer',
                Rule::exists('kemah_kerja_kelompok', 'id')
                    ->where(fn ($query) => $query->where('kegiatan_id', $kegiatan->id)),
            ],
            'alokasi' => ['required', 'string', Rule::in(['rata', 'anggota', 'kelompok'])],
            'bobot_anggota' => ['nullable', 'array'],
            'bobot_anggota.*' => ['numeric', 'min:0', 'max:100'],
            'keparahan' => ['nullable', 'string', 'in:1,2,3,4,5'],
            'catatan' => ['nullable', 'string'],
        ]);

        $aturan = KemahKerjaAturan::findOrFail($data['aturan_id']);
        if ($aturan->sesi !== $data['sesi']) {
            throw ValidationException::withMessages([
                'aturan_id' => 'Aturan pelanggaran tidak sesuai dengan sesi yang dipilih.',
            ]);
        }

        $keparahan = $data['keparahan'] ?? null;

        $alokasi = $data['alokasi'];
        $kelompokId = $data['kelompok_id'] ?? null;
        $bobotAnggota = $data['bobot_anggota'] ?? [];

        if ($data['sesi'] === 'pengukuran') {
            if ($kelompokId === null) {
                throw ValidationException::withMessages([
                    'kelompok_id' => 'Kelompok wajib dipilih untuk pelanggaran pengukuran.',
                ]);
            }
            $alokasi = 'rata';
            $bobotAnggota = [];
        } else {
            if ($alokasi === 'anggota') {
                throw ValidationException::withMessages([
                    'alokasi' => 'Alokasi anggota hanya untuk sesi pengukuran.',
                ]);
            }
            if ($alokasi === 'kelompok') {
                if ($kelompokId === null) {
                    throw ValidationException::withMessages([
                        'kelompok_id' => 'Kelompok wajib dipilih jika dibebankan ke kelompok.',
                    ]);
                }
                $bobotAnggota = $this->validasiBobotAnggota(
                    $kegiatan,
                    $kelompokId,
                    $bobotAnggota,
                );
            } else {
                $kelompokId = null;
                $bobotAnggota = [];
            }
        }

        return [
            'hari_ke' => (int) $data['hari_ke'],
            'sesi' => $data['sesi'],
            'aturan_id' => (int) $data['aturan_id'],
            'kelompok_id' => $kelompokId,
            'alokasi' => $alokasi,
            'bobot_anggota' => $bobotAnggota === [] ? null : $bobotAnggota,
            'keparahan' => $keparahan,
            'catatan' => $data['catatan'] ?? '',
        ];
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

        if ($anggotaIds === [] && $bobotAnggota !== []) {
            throw ValidationException::withMessages([
                'bobot_anggota' => 'Kelompok ini belum memiliki anggota.',
            ]);
        }

        $normalized = [];
        $total = 0.0;
        foreach ($bobotAnggota as $mahasiswaId => $bobot) {
            $id = (int) $mahasiswaId;
            if (! in_array($id, $anggotaIds, true)) {
                throw ValidationException::withMessages([
                    'bobot_anggota' => 'Bobot anggota hanya boleh untuk anggota kelompok yang dipilih.',
                ]);
            }
            $nilai = (float) $bobot;
            if ($nilai <= 0) {
                continue;
            }
            $normalized[(string) $id] = $nilai;
            $total += $nilai;
        }

        if ($total > 0 && abs($total - 100) > 0.01) {
            throw ValidationException::withMessages([
                'bobot_anggota' => 'Total persentase bobot anggota harus 100%.',
            ]);
        }

        return $normalized;
    }

    private function pastikanMilik(KemahKerja $kegiatan, KemahKerjaKejadian $kejadian): void
    {
        abort_unless($kejadian->kegiatan_id === $kegiatan->id, 404, 'Catatan pelanggaran tidak ditemukan pada kegiatan ini.');
    }

    /**
     * @return array<string, mixed>
     */
    private function format(KemahKerjaKejadian $kejadian): array
    {
        $aturan = $kejadian->aturan;
        $tingkat = (int) $kejadian->keparahan;
        $bobotEfektif = 0.0;

        if ($aturan) {
            $bobotEfektif = $tingkat >= 1 && $tingkat <= 5
                ? (float) $aturan->bobot * $tingkat / 5
                : (float) $aturan->bobot;
        }

        return [
            'id' => $kejadian->id,
            'kegiatan_id' => $kejadian->kegiatan_id,
            'hari_ke' => (int) $kejadian->hari_ke,
            'sesi' => $kejadian->sesi,
            'aturan_id' => (int) $kejadian->aturan_id,
            'kelompok_id' => $kejadian->kelompok_id,
            'alokasi' => $kejadian->alokasi,
            'bobot_anggota' => (object) (is_array($kejadian->bobot_anggota) ? $kejadian->bobot_anggota : []),
            'keparahan' => $kejadian->keparahan,
            'bobot_efektif' => $bobotEfektif,
            'catatan' => $kejadian->catatan ?? '',
        ];
    }
}

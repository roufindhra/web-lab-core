<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KemahKerja;
use App\Models\KemahKerjaAlokasiHarian;
use App\Models\KemahKerjaKejadian;
use App\Models\KemahKerjaKelompok;
use App\Models\KemahKerjaPeserta;
use App\Models\Mahasiswa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KemahKerjaPesertaController extends Controller
{
    public function index(KemahKerja $kegiatan): JsonResponse
    {
        $items = $kegiatan->peserta()
            ->with('mahasiswa')
            ->orderBy('id')
            ->get()
            ->map(fn (KemahKerjaPeserta $peserta): array => $this->format($peserta));

        return response()->json(['data' => $items]);
    }

    public function store(Request $request, KemahKerja $kegiatan): JsonResponse
    {
        $data = $request->validate([
            'mahasiswa_ids' => ['required', 'array', 'min:1'],
            'mahasiswa_ids.*' => ['required', 'integer', 'distinct', 'exists:user_mahasiswa,id'],
        ]);

        $existingIds = $kegiatan->peserta()->pluck('mahasiswa_id')->all();
        $mahasiswa = Mahasiswa::whereIn('id', $data['mahasiswa_ids'])->get()->keyBy('id');

        $added = [];
        foreach ($data['mahasiswa_ids'] as $mahasiswaId) {
            if (in_array((int) $mahasiswaId, array_map('intval', $existingIds), true)) {
                continue;
            }
            $peserta = $kegiatan->peserta()->create([
                'mahasiswa_id' => $mahasiswaId,
                'kelompok_id' => null,
            ]);
            $peserta->setRelation('mahasiswa', $mahasiswa->get((int) $mahasiswaId));
            $added[] = $this->format($peserta);
            $existingIds[] = $mahasiswaId;
        }

        return response()->json(['data' => $added], 201);
    }

    public function update(Request $request, KemahKerja $kegiatan, KemahKerjaPeserta $peserta): JsonResponse
    {
        $this->pastikanMilik($kegiatan, $peserta);
        $data = $request->validate([
            'kelompok_id' => [
                'nullable',
                'integer',
                Rule::exists('kemah_kerja_kelompok', 'id')
                    ->where(fn ($query) => $query->where('kegiatan_id', $kegiatan->id)),
            ],
        ]);

        $kelompokId = $data['kelompok_id'] ?? null;
        $peserta->update(['kelompok_id' => $kelompokId]);

        // Lepas status ketua jika peserta keluar dari kelompoknya.
        $queryKetua = KemahKerjaKelompok::where('kegiatan_id', $kegiatan->id)
            ->where('ketua_id', $peserta->mahasiswa_id);
        if ($kelompokId !== null) {
            $queryKetua->where('id', '!=', $kelompokId);
        }
        $queryKetua->update(['ketua_id' => null]);

        $peserta->load('mahasiswa');

        return response()->json($this->format($peserta));
    }

    public function syncKelompok(Request $request, KemahKerja $kegiatan): JsonResponse
    {
        $data = $request->validate([
            'assignments' => ['present', 'array'],
        ]);

        $pesertaList = $kegiatan->peserta()->get()->keyBy('id');
        $kelompokIds = $kegiatan->kelompok()->pluck('id')->all();
        $validKelompokIds = array_map('intval', $kelompokIds);

        $clean = [];
        foreach ($data['assignments'] as $pesertaId => $kelompokId) {
            if (! $pesertaList->has((int) $pesertaId)) {
                throw ValidationException::withMessages([
                    'assignments' => 'Data peserta tidak ditemukan pada kegiatan ini.',
                ]);
            }
            if ($kelompokId !== null && ! in_array((int) $kelompokId, $validKelompokIds, true)) {
                throw ValidationException::withMessages([
                    'assignments' => 'Kelompok tujuan tidak ditemukan pada kegiatan ini.',
                ]);
            }
            $clean[(int) $pesertaId] = $kelompokId === null ? null : (int) $kelompokId;
        }

        DB::transaction(function () use ($kegiatan, $pesertaList, $clean): void {
            foreach ($clean as $pesertaId => $kelompokId) {
                $pesertaList->get($pesertaId)?->update(['kelompok_id' => $kelompokId]);
            }
            $pesertaById = $kegiatan->peserta()->get()->keyBy('id');
            foreach ($kegiatan->kelompok()->get() as $kelompok) {
                if ($kelompok->ketua_id === null) {
                    continue;
                }
                $ketua = $pesertaById->firstWhere('mahasiswa_id', $kelompok->ketua_id);
                if (! $ketua || $ketua->kelompok_id !== $kelompok->id) {
                    $kelompok->update(['ketua_id' => null]);
                }
            }
        });

        return response()->json(['message' => 'Pembagian kelompok disimpan.']);
    }

    public function destroy(KemahKerja $kegiatan, KemahKerjaPeserta $peserta): JsonResponse
    {
        $this->pastikanMilik($kegiatan, $peserta);
        $mahasiswaId = $peserta->mahasiswa_id;

        DB::transaction(function () use ($kegiatan, $peserta, $mahasiswaId): void {
            $key = (string) $mahasiswaId;

            $kegiatan->kejadian()->get()->each(function (KemahKerjaKejadian $kejadian) use ($key): void {
                $bobot = is_array($kejadian->bobot_anggota) ? $kejadian->bobot_anggota : [];
                if (! array_key_exists($key, $bobot)) {
                    return;
                }
                unset($bobot[$key]);
                if ($bobot === [] && $kejadian->alokasi === 'anggota') {
                    $kejadian->update(['alokasi' => 'rata', 'bobot_anggota' => null]);
                } else {
                    $kejadian->update(['bobot_anggota' => $bobot ?: null]);
                }
            });

            $kegiatan->alokasi()->get()->each(function (KemahKerjaAlokasiHarian $alokasi) use ($key): void {
                $bobot = is_array($alokasi->bobot_anggota) ? $alokasi->bobot_anggota : [];
                if (! array_key_exists($key, $bobot)) {
                    return;
                }
                unset($bobot[$key]);
                if ($bobot === []) {
                    $alokasi->update(['alokasi' => 'rata', 'bobot_anggota' => null]);
                } else {
                    $alokasi->update(['bobot_anggota' => $bobot]);
                }
            });

            KemahKerjaKelompok::where('kegiatan_id', $kegiatan->id)
                ->where('ketua_id', $mahasiswaId)
                ->update(['ketua_id' => null]);

            $peserta->delete();
        });

        return response()->json(['message' => 'Peserta dikeluarkan.']);
    }

    private function pastikanMilik(KemahKerja $kegiatan, KemahKerjaPeserta $peserta): void
    {
        abort_unless($peserta->kegiatan_id === $kegiatan->id, 404, 'Peserta tidak ditemukan pada kegiatan ini.');
    }

    /**
     * @return array<string, mixed>
     */
    private function format(KemahKerjaPeserta $peserta): array
    {
        $mahasiswa = $peserta->mahasiswa;

        return [
            'id' => $peserta->id,
            'kegiatan_id' => $peserta->kegiatan_id,
            'mahasiswa_id' => $peserta->mahasiswa_id,
            'nama' => $mahasiswa?->nama ?? '',
            'nim' => $mahasiswa?->nim ?? 0,
            'kelompok_id' => $peserta->kelompok_id,
        ];
    }
}

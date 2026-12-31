<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KemahKerja;
use App\Models\KemahKerjaKelompok;
use App\Models\KemahKerjaPeserta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KemahKerjaKelompokController extends Controller
{
    public function index(KemahKerja $kegiatan): JsonResponse
    {
        $items = $kegiatan->kelompok()
            ->orderBy('id')
            ->get()
            ->map(fn (KemahKerjaKelompok $kelompok): array => $this->format($kelompok));

        return response()->json(['data' => $items]);
    }

    public function store(Request $request, KemahKerja $kegiatan): JsonResponse
    {
        $data = $this->validateKelompok($request, $kegiatan);

        $kelompok = $kegiatan->kelompok()->create([
            'nama' => $data['nama'],
            'area' => $data['area'] ?? null,
            'ketua_id' => $data['ketua_id'] ?? null,
        ]);

        if (! empty($data['ketua_id'])) {
            KemahKerjaPeserta::where('kegiatan_id', $kegiatan->id)
                ->where('mahasiswa_id', $data['ketua_id'])
                ->update(['kelompok_id' => $kelompok->id]);
        }

        return response()->json($this->format($kelompok), 201);
    }

    public function generate(Request $request, KemahKerja $kegiatan): JsonResponse
    {
        $data = $request->validate([
            'jumlah' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $existing = $kegiatan->kelompok()->pluck('nama');
        $usedNames = $existing->map(fn (string $nama): string => mb_strtolower($nama))->all();
        $nextNumber = 1;
        foreach ($existing as $nama) {
            if (preg_match('/^Kelompok\s+(\d+)$/i', $nama, $match)) {
                $nextNumber = max($nextNumber, ((int) $match[1]) + 1);
            }
        }

        $created = [];
        for ($i = 0; $i < $data['jumlah']; $i++) {
            $nama = 'Kelompok '.$nextNumber;
            while (in_array(mb_strtolower($nama), $usedNames, true)) {
                $nextNumber++;
                $nama = 'Kelompok '.$nextNumber;
            }
            $kelompok = $kegiatan->kelompok()->create([
                'nama' => $nama,
                'area' => null,
                'ketua_id' => null,
            ]);
            $usedNames[] = mb_strtolower($nama);
            $nextNumber++;
            $created[] = $this->format($kelompok);
        }

        return response()->json(['data' => $created], 201);
    }

    public function update(Request $request, KemahKerja $kegiatan, KemahKerjaKelompok $kelompok): JsonResponse
    {
        $this->pastikanMilik($kegiatan, $kelompok);
        $data = $this->validateKelompok($request, $kegiatan, $kelompok);

        $kelompok->update([
            'nama' => $data['nama'],
            'area' => $data['area'] ?? null,
            'ketua_id' => $data['ketua_id'] ?? null,
        ]);

        if (! empty($data['ketua_id'])) {
            KemahKerjaPeserta::where('kegiatan_id', $kegiatan->id)
                ->where('mahasiswa_id', $data['ketua_id'])
                ->update(['kelompok_id' => $kelompok->id]);
        }

        return response()->json($this->format($kelompok->fresh()));
    }

    public function destroy(KemahKerja $kegiatan, KemahKerjaKelompok $kelompok): JsonResponse
    {
        $this->pastikanMilik($kegiatan, $kelompok);
        $kelompok->peserta()->update(['kelompok_id' => null]);
        $kelompok->delete();

        return response()->json(['message' => 'Kelompok dihapus.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateKelompok(
        Request $request,
        KemahKerja $kegiatan,
        ?KemahKerjaKelompok $kelompok = null,
    ): array {
        return $request->validate([
            'nama' => [
                'required',
                'string',
                'max:255',
                Rule::unique('kemah_kerja_kelompok', 'nama')
                    ->where(fn ($query) => $query->where('kegiatan_id', $kegiatan->id))
                    ->ignore($kelompok?->id),
            ],
            'area' => ['nullable', 'string', 'max:255'],
            'ketua_id' => [
                'nullable',
                'integer',
                Rule::exists('kemah_kerja_peserta', 'mahasiswa_id')
                    ->where(fn ($query) => $query->where('kegiatan_id', $kegiatan->id)),
            ],
        ]);
    }

    private function pastikanMilik(KemahKerja $kegiatan, KemahKerjaKelompok $kelompok): void
    {
        abort_unless($kelompok->kegiatan_id === $kegiatan->id, 404, 'Kelompok tidak ditemukan pada kegiatan ini.');
    }

    /**
     * @return array<string, mixed>
     */
    private function format(KemahKerjaKelompok $kelompok): array
    {
        return [
            'id' => $kelompok->id,
            'kegiatan_id' => $kelompok->kegiatan_id,
            'nama' => $kelompok->nama,
            'area' => $kelompok->area ?? '',
            'ketua_id' => $kelompok->ketua_id,
        ];
    }
}

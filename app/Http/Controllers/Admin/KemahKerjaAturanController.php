<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KemahKerja;
use App\Models\KemahKerjaAturan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KemahKerjaAturanController extends Controller
{
    public function index(KemahKerja $kegiatan): JsonResponse
    {
        $items = $kegiatan->aturan()
            ->orderBy('id')
            ->get()
            ->map(fn (KemahKerjaAturan $aturan): array => $this->format($aturan));

        return response()->json(['data' => $items]);
    }

    public function store(Request $request, KemahKerja $kegiatan): JsonResponse
    {
        $data = $this->validateAturan($request, $kegiatan);
        $aturan = $kegiatan->aturan()->create([
            'kode' => $data['kode'],
            'sesi' => $data['sesi'],
            'nama' => $data['nama'],
            'bobot' => $data['bobot'],
            'deskripsi' => $data['deskripsi'] ?? '',
        ]);

        return response()->json($this->format($aturan), 201);
    }

    public function update(Request $request, KemahKerja $kegiatan, KemahKerjaAturan $aturan): JsonResponse
    {
        $this->pastikanMilik($kegiatan, $aturan);
        $data = $this->validateAturan($request, $kegiatan, $aturan);
        $aturan->update([
            'kode' => $data['kode'],
            'sesi' => $data['sesi'],
            'nama' => $data['nama'],
            'bobot' => $data['bobot'],
            'deskripsi' => $data['deskripsi'] ?? '',
        ]);

        return response()->json($this->format($aturan->fresh()));
    }

    public function destroy(KemahKerja $kegiatan, KemahKerjaAturan $aturan): JsonResponse
    {
        $this->pastikanMilik($kegiatan, $aturan);
        $aturan->delete();

        return response()->json(['message' => 'Aturan pelanggaran dihapus.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAturan(
        Request $request,
        KemahKerja $kegiatan,
        ?KemahKerjaAturan $aturan = null,
    ): array {
        return $request->validate([
            'kode' => [
                'required',
                'string',
                'max:20',
                Rule::unique('kemah_kerja_aturan', 'kode')
                    ->where(fn ($query) => $query->where('kegiatan_id', $kegiatan->id))
                    ->ignore($aturan?->id),
            ],
            'sesi' => ['required', 'string', Rule::in(['pengukuran', 'laporan'])],
            'nama' => ['required', 'string', 'max:255'],
            'bobot' => ['required', 'numeric', 'gt:0', 'lte:100'],
            'deskripsi' => ['nullable', 'string'],
        ]);
    }

    private function pastikanMilik(KemahKerja $kegiatan, KemahKerjaAturan $aturan): void
    {
        abort_unless($aturan->kegiatan_id === $kegiatan->id, 404, 'Aturan tidak ditemukan pada kegiatan ini.');
    }

    /**
     * @return array<string, mixed>
     */
    private function format(KemahKerjaAturan $aturan): array
    {
        return [
            'id' => $aturan->id,
            'kegiatan_id' => $aturan->kegiatan_id,
            'kode' => $aturan->kode,
            'sesi' => $aturan->sesi,
            'nama' => $aturan->nama,
            'bobot' => (float) $aturan->bobot,
            'deskripsi' => $aturan->deskripsi ?? '',
        ];
    }
}

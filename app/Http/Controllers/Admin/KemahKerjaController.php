<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KemahKerja;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class KemahKerjaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $items = KemahKerja::query()
            ->when($user->role === 'asisten', fn ($query) => $query->whereIn(
                'slug',
                $user->pengampu_kemah_kerja ?? [],
            ))
            ->orderByDesc('angkatan')
            ->orderBy('nama')
            ->get()
            ->map(fn (KemahKerja $item): array => $this->format($item));

        return response()->json(['data' => $items]);
    }

    public function show(KemahKerja $kegiatan): JsonResponse
    {
        return response()->json($this->format($kegiatan));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateKegiatan($request);

        $base = Str::slug($data['nama'].'-'.$data['angkatan']) ?: 'kemah-kerja';
        $slug = $base;
        $counter = 2;
        while (KemahKerja::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        $kegiatan = KemahKerja::create([
            ...$data,
            'slug' => $slug,
            'status' => $data['status'] ?? 'draft',
            'deskripsi' => $data['deskripsi'] ?? '',
        ]);

        return response()->json($this->format($kegiatan), 201);
    }

    public function update(Request $request, KemahKerja $kegiatan): JsonResponse
    {
        $data = $this->validateKegiatan($request);

        $durasiBaru = max(1, (int) Carbon::parse($data['tanggal_mulai'])
            ->startOfDay()
            ->diffInDays(Carbon::parse($data['tanggal_selesai'])->startOfDay(), false));

        $adaKejadianLuar = $kegiatan->kejadian()->where('hari_ke', '>', $durasiBaru)->exists();
        $adaAlokasiLuar = $kegiatan->alokasi()->where('hari_ke', '>', $durasiBaru)->exists();

        if ($adaKejadianLuar || $adaAlokasiLuar) {
            throw ValidationException::withMessages([
                'tanggal_selesai' => 'Rentang tanggal baru lebih pendek dari data pelanggaran/alokasi yang sudah tercatat. Hapus data pada hari di luar rentang terlebih dahulu.',
            ]);
        }

        $kegiatan->update([
            ...$data,
            'status' => $data['status'] ?? $kegiatan->status,
            'deskripsi' => $data['deskripsi'] ?? '',
        ]);

        return response()->json($this->format($kegiatan->fresh()));
    }

    public function destroy(KemahKerja $kegiatan): JsonResponse
    {
        $kegiatan->delete();

        return response()->json(['message' => 'Kegiatan Kemah Kerja dihapus.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateKegiatan(Request $request): array
    {
        return $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'angkatan' => ['required', 'integer', 'min:2000', 'max:2100'],
            'desa' => ['required', 'string', 'max:255'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'status' => ['sometimes', 'string', 'in:draft,aktif,selesai'],
            'deskripsi' => ['nullable', 'string'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function format(KemahKerja $kegiatan): array
    {
        return [
            'id' => $kegiatan->id,
            'nama' => $kegiatan->nama,
            'slug' => $kegiatan->slug,
            'angkatan' => (int) $kegiatan->angkatan,
            'desa' => $kegiatan->desa,
            'tanggal_mulai' => $kegiatan->tanggal_mulai->format('Y-m-d'),
            'tanggal_selesai' => $kegiatan->tanggal_selesai->format('Y-m-d'),
            'jumlah_hari' => max(1, (int) Carbon::parse($kegiatan->tanggal_mulai)->startOfDay()->diffInDays(Carbon::parse($kegiatan->tanggal_selesai)->startOfDay(), false)),
            'status' => $kegiatan->status,
            'deskripsi' => $kegiatan->deskripsi ?? '',
        ];
    }
}

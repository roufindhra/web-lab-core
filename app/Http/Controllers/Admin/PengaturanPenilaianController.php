<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\RekapKampusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PengaturanPenilaianController extends Controller
{
    public function __construct(private readonly RekapKampusService $rekap) {}

    public function show(): JsonResponse
    {
        return response()->json([
            'huruf_mutu' => $this->rekap->hurufMutu(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'huruf_mutu' => ['required', 'array', 'min:1'],
            'huruf_mutu.*.min' => ['required', 'numeric', 'min:0', 'max:100'],
            'huruf_mutu.*.huruf' => ['required', 'string', 'max:5'],
        ]);

        $daftar = collect($data['huruf_mutu'])->map(fn (array $item): array => [
            'min' => (float) $item['min'],
            'huruf' => trim((string) $item['huruf']),
        ]);

        if ($daftar->pluck('min')->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages([
                'huruf_mutu' => 'Ambang batas huruf mutu tidak boleh duplikat.',
            ]);
        }

        if ($daftar->contains(fn (array $item): bool => $item['huruf'] === '')) {
            throw ValidationException::withMessages([
                'huruf_mutu' => 'Huruf mutu tidak boleh kosong.',
            ]);
        }

        return response()->json([
            'huruf_mutu' => $this->rekap->simpanHurufMutu($daftar->all()),
        ]);
    }
}

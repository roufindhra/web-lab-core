<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Praktikum;
use App\Models\PraktikumUjianTemplate;
use App\Services\UjianPenilaianService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UjianTemplateController extends Controller
{
    private const CAKUPAN = ['individu', 'kelompok', 'plug'];

    private const TIPE_KOMPONEN = ['angka', 'pilihan', 'teks', 'checkbox', 'timer', 'rentang'];

    public function __construct(private readonly UjianPenilaianService $penilaian) {}

    public function index(Praktikum $praktikum): JsonResponse
    {
        $data = PraktikumUjianTemplate::query()
            ->where('scope', 'global')
            ->orWhere('praktikum_id', $praktikum->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (PraktikumUjianTemplate $template): array => $this->serialize($template))
            ->values();

        return response()->json(['data' => $data]);
    }

    public function store(Request $request, Praktikum $praktikum): JsonResponse
    {
        $data = $this->validateTemplate($request);

        if ($data['scope'] === 'global' && $request->user()->role !== 'dosen') {
            abort(403, 'Template global hanya dapat dibuat oleh dosen.');
        }

        $template = PraktikumUjianTemplate::create([
            'nama' => $data['nama'],
            'scope' => $data['scope'],
            'praktikum_id' => $data['scope'] === 'global' ? null : $praktikum->id,
            'komponen' => $this->penilaian->normalisasiKomponen($data['komponen']),
            'logika' => $this->penilaian->normalisasiLogika($data['logika']),
        ]);

        return response()->json($this->serialize($template), 201);
    }

    public function destroy(Request $request, Praktikum $praktikum, PraktikumUjianTemplate $template): JsonResponse
    {
        abort_unless(
            $template->scope === 'global' || $template->praktikum_id === $praktikum->id,
            404,
            'Template tidak ditemukan pada praktikum ini.',
        );

        if ($template->scope === 'global' && $request->user()->role !== 'dosen') {
            abort(403, 'Template global hanya dapat dihapus oleh dosen.');
        }

        $template->delete();

        return response()->json(['message' => 'Template dihapus.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTemplate(Request $request): array
    {
        return $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'scope' => ['required', Rule::in(['global', 'praktikum'])],
            'komponen' => ['required', 'array'],
            'komponen.*.id' => ['required', 'string', 'max:100'],
            'komponen.*.key' => ['required', 'string', 'max:100'],
            'komponen.*.label' => ['required', 'string', 'max:255'],
            'komponen.*.tipe' => ['required', Rule::in(self::TIPE_KOMPONEN)],
            'komponen.*.cakupan' => ['required', Rule::in(self::CAKUPAN)],
            'komponen.*.bobot' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'komponen.*.opsi' => ['nullable', 'array'],
            'komponen.*.aturanWaktu' => ['nullable', 'array'],
            'komponen.*.labelMin' => ['nullable', 'string', 'max:100'],
            'komponen.*.labelMax' => ['nullable', 'string', 'max:100'],
            'komponen.*.kategoriResmi' => [
                'nullable',
                Rule::in(UjianPenilaianService::KATEGORI_RESMI),
            ],
            'komponen.*.wajib' => ['boolean'],
            'komponen.*.deskripsi' => ['nullable', 'string', 'max:5000'],
            'logika' => ['required', 'array'],
            'logika.normalisasi' => ['required', Rule::in(['0-100', 'mentah'])],
            'logika.pembulatan' => ['required', 'integer', 'min:0', 'max:3'],
            'logika.kkm' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(PraktikumUjianTemplate $template): array
    {
        return [
            'id' => $template->id,
            'nama' => $template->nama,
            'scope' => $template->scope,
            'praktikum_id' => $template->praktikum_id,
            'komponen' => $this->penilaian->normalisasiKomponen($template->komponen ?? []),
            'logika' => $this->penilaian->normalisasiLogika($template->logika ?? []),
            'created_at' => $template->created_at?->toISOString(),
            'updated_at' => $template->updated_at?->toISOString(),
        ];
    }
}

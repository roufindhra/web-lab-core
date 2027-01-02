<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Praktikum;
use App\Models\PraktikumUjian;
use App\Services\UjianPenilaianService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UjianController extends Controller
{
    private const CAKUPAN = ['individu', 'kelompok', 'plug'];

    private const TIPE_UJIAN = ['uts', 'uas', 'kuis', 'lain'];

    private const TIPE_KOMPONEN = ['angka', 'pilihan', 'teks', 'checkbox', 'timer', 'rentang'];

    public function __construct(private readonly UjianPenilaianService $penilaian) {}

    public function index(Request $request, Praktikum $praktikum): JsonResponse
    {
        $data = $praktikum->ujian()
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (PraktikumUjian $ujian): bool => $this->bolehAksesUjian($request, $praktikum, $ujian))
            ->values()
            ->map(fn (PraktikumUjian $ujian): array => $this->penilaian->ujianData($ujian));

        return response()->json(['data' => $data]);
    }

    public function show(Request $request, Praktikum $praktikum, PraktikumUjian $ujian): JsonResponse
    {
        $this->pastikanMilikPraktikum($praktikum, $ujian);
        $this->pastikanBolehAkses($request, $praktikum, $ujian);

        return response()->json($this->penilaian->ujianData($ujian));
    }

    public function store(Request $request, Praktikum $praktikum): JsonResponse
    {
        $data = $this->validateUjian($request, $praktikum);
        $this->pastikanBolehBuat($request, $praktikum, $data['plug'] ?? null);

        $ujian = $praktikum->ujian()->create([
            'nama' => $data['nama'],
            'tipe' => $data['tipe'],
            'plug' => $data['plug'] ?? null,
            'tanggal' => $data['tanggal'] ?? null,
            'status' => $data['status'],
            'komponen' => $this->penilaian->normalisasiKomponen($data['komponen']),
            'logika' => $this->penilaian->normalisasiLogika($data['logika']),
        ]);

        return response()->json($this->penilaian->ujianData($ujian), 201);
    }

    public function update(Request $request, Praktikum $praktikum, PraktikumUjian $ujian): JsonResponse
    {
        $this->pastikanMilikPraktikum($praktikum, $ujian);
        $this->pastikanBolehAkses($request, $praktikum, $ujian);

        if ($ujian->status === 'selesai' && $request->user()->role !== 'dosen') {
            abort(403, 'Ujian yang sudah selesai hanya dapat dibuka kembali oleh dosen.');
        }

        $data = $this->validateUjian($request, $praktikum);
        $this->pastikanBolehTipePlug($request, $praktikum, $data['tipe'], $data['plug'] ?? null);

        $ujian->update([
            'nama' => $data['nama'],
            'tipe' => $data['tipe'],
            'plug' => $data['plug'] ?? null,
            'tanggal' => $data['tanggal'] ?? null,
            'status' => $data['status'],
            'komponen' => $this->penilaian->normalisasiKomponen($data['komponen']),
            'logika' => $this->penilaian->normalisasiLogika($data['logika']),
        ]);

        return response()->json($this->penilaian->ujianData($ujian));
    }

    public function destroy(Request $request, Praktikum $praktikum, PraktikumUjian $ujian): JsonResponse
    {
        $this->pastikanMilikPraktikum($praktikum, $ujian);
        $this->pastikanBolehAkses($request, $praktikum, $ujian);

        if ($ujian->status === 'selesai' && $request->user()->role !== 'dosen') {
            abort(403, 'Ujian yang sudah selesai hanya dapat dihapus oleh dosen.');
        }

        $ujian->delete();

        return response()->json(['message' => 'Ujian dihapus.']);
    }

    public function sheet(Request $request, Praktikum $praktikum, PraktikumUjian $ujian): JsonResponse
    {
        $this->pastikanMilikPraktikum($praktikum, $ujian);
        $this->pastikanBolehAkses($request, $praktikum, $ujian);

        $params = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'filters' => ['nullable'],
            'sorts' => ['nullable'],
        ]);

        return response()->json($this->penilaian->sheet($praktikum, $ujian, [
            'search' => $params['search'] ?? '',
            'filters' => $this->decodeArray($params['filters'] ?? []),
            'sorts' => $this->decodeArray($params['sorts'] ?? []),
        ]));
    }

    public function simpanNilai(Request $request, Praktikum $praktikum, PraktikumUjian $ujian): JsonResponse
    {
        $this->pastikanMilikPraktikum($praktikum, $ujian);
        $this->pastikanBolehAkses($request, $praktikum, $ujian);

        if ($ujian->status === 'selesai') {
            throw ValidationException::withMessages([
                'status' => 'Ujian yang sudah selesai tidak bisa diisi nilainya.',
            ]);
        }

        $data = $request->validate([
            'perubahan' => ['required', 'array', 'min:1'],
            'perubahan.*.cakupan' => ['required', Rule::in(self::CAKUPAN)],
            'perubahan.*.entitas' => ['required', 'string', 'max:191'],
            'perubahan.*.komponen' => ['required', 'string', 'max:191'],
            'perubahan.*.nilai' => ['nullable'],
            'perubahan.*.revisi' => ['nullable', 'integer', 'min:0'],
            'search' => ['nullable', 'string', 'max:255'],
            'filters' => ['nullable'],
            'sorts' => ['nullable'],
        ]);

        $this->penilaian->simpanNilai($ujian, $data['perubahan']);

        return response()->json($this->penilaian->sheet($praktikum, $ujian, [
            'search' => $data['search'] ?? '',
            'filters' => $this->decodeArray($data['filters'] ?? []),
            'sorts' => $this->decodeArray($data['sorts'] ?? []),
        ]));
    }

    public function rekap(Request $request, Praktikum $praktikum, PraktikumUjian $ujian): JsonResponse
    {
        $this->pastikanMilikPraktikum($praktikum, $ujian);
        $this->pastikanBolehAkses($request, $praktikum, $ujian);

        $search = (string) $request->query('search', '');

        return response()->json([
            'data' => $this->penilaian->rekap($praktikum, $ujian, $search),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeArray(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return is_array($value) ? $value : [];
    }

    private function pastikanMilikPraktikum(Praktikum $praktikum, PraktikumUjian $ujian): void
    {
        abort_unless($ujian->praktikum_id === $praktikum->id, 404, 'Ujian tidak ditemukan pada praktikum ini.');
    }

    private function bolehAksesUjian(Request $request, Praktikum $praktikum, PraktikumUjian $ujian): bool
    {
        $user = $request->user();

        if ($user->role === 'dosen') {
            return true;
        }

        $slug = $praktikum->praktikum_slug;

        if (! in_array($slug, $user->pengampu_praktikum ?? [], true)) {
            return false;
        }

        if (in_array($ujian->tipe, ['uts', 'uas'], true)) {
            return true;
        }

        return is_string($ujian->plug)
            && in_array($ujian->plug, $user->pengampu_plug[$slug] ?? [], true);
    }

    private function pastikanBolehAkses(Request $request, Praktikum $praktikum, PraktikumUjian $ujian): void
    {
        abort_unless(
            $this->bolehAksesUjian($request, $praktikum, $ujian),
            403,
            'Anda tidak dapat mengakses ujian ini.',
        );
    }

    /**
     * Membuat ujian baru tetap terbatas pada plug ampuan asisten.
     */
    private function pastikanBolehBuat(Request $request, Praktikum $praktikum, ?string $plug): void
    {
        $user = $request->user();

        if ($user->role === 'dosen') {
            return;
        }

        if ($plug === null) {
            abort(403, 'Ujian semua plug hanya dapat dibuat oleh dosen.');
        }

        $slug = $praktikum->praktikum_slug;

        if (! in_array($plug, $user->pengampu_plug[$slug] ?? [], true)) {
            abort(403, 'Anda hanya dapat membuat ujian pada plug yang Anda ampu.');
        }
    }

    /**
     * UTS/UAS boleh memakai plug mana pun di praktikum yang diampu.
     * Kuis/lainnya wajib memakai plug yang diampu.
     */
    private function pastikanBolehTipePlug(Request $request, Praktikum $praktikum, string $tipe, ?string $plug): void
    {
        $user = $request->user();

        if ($user->role === 'dosen') {
            return;
        }

        $slug = $praktikum->praktikum_slug;

        if (! in_array($slug, $user->pengampu_praktikum ?? [], true)) {
            abort(403, 'Anda hanya dapat mengelola ujian pada praktikum yang Anda ampu.');
        }

        if (in_array($tipe, ['uts', 'uas'], true)) {
            return;
        }

        if ($plug === null) {
            abort(403, 'Ujian semua plug hanya dapat dikelola dosen.');
        }

        if (! in_array($plug, $user->pengampu_plug[$slug] ?? [], true)) {
            abort(403, 'Anda hanya dapat mengelola ujian pada plug yang Anda ampu.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateUjian(Request $request, Praktikum $praktikum): array
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'tipe' => ['required', Rule::in(self::TIPE_UJIAN)],
            'plug' => [
                'nullable',
                'string',
                'max:50',
                Rule::exists('praktikum_jadwal', 'plug')
                    ->where('praktikum_id', $praktikum->id),
            ],
            'tanggal' => ['nullable', 'date'],
            'status' => ['required', Rule::in(['draft', 'aktif', 'selesai'])],
            'komponen' => ['present', 'array'],
            'komponen.*.id' => ['required', 'string', 'max:100'],
            'komponen.*.key' => ['required', 'string', 'max:100'],
            'komponen.*.label' => ['required', 'string', 'max:255'],
            'komponen.*.tipe' => ['required', Rule::in(self::TIPE_KOMPONEN)],
            'komponen.*.cakupan' => ['required', Rule::in(self::CAKUPAN)],
            'komponen.*.bobot' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'komponen.*.opsi' => ['nullable', 'array'],
            'komponen.*.aturanWaktu' => ['nullable', 'array'],
            'komponen.*.aturanWaktu.*.detik' => ['required', 'numeric', 'min:0'],
            'komponen.*.aturanWaktu.*.nilai' => ['required', 'numeric', 'min:0', 'max:100'],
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

        $ids = collect($data['komponen'])->pluck('id');
        $keys = collect($data['komponen'])->pluck('key');

        if ($ids->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['komponen' => 'ID komponen tidak boleh duplikat.']);
        }

        if ($keys->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['komponen' => 'Key komponen tidak boleh duplikat.']);
        }

        foreach ($data['komponen'] as $index => $komponen) {
            if ($komponen['tipe'] === 'timer' && ($komponen['aturanWaktu'] ?? []) === []) {
                throw ValidationException::withMessages([
                    "komponen.{$index}.aturanWaktu" => 'Komponen timer wajib memiliki minimal satu aturan waktu.',
                ]);
            }

            if ($komponen['tipe'] !== 'pilihan') {
                continue;
            }

            $opsi = $komponen['opsi'] ?? [];

            if ($opsi === []) {
                throw ValidationException::withMessages([
                    "komponen.{$index}.opsi" => 'Komponen pilihan wajib memiliki minimal satu opsi.',
                ]);
            }

            $labelTerpakai = [];

            foreach ($opsi as $opsiIndex => $item) {
                $label = is_array($item)
                    ? trim((string) ($item['label'] ?? ''))
                    : trim((string) $item);

                if ($label === '') {
                    throw ValidationException::withMessages([
                        "komponen.{$index}.opsi.{$opsiIndex}" => 'Label opsi wajib diisi.',
                    ]);
                }

                if (isset($labelTerpakai[$label])) {
                    throw ValidationException::withMessages([
                        "komponen.{$index}.opsi.{$opsiIndex}" => "Label opsi '{$label}' tidak boleh sama.",
                    ]);
                }
                $labelTerpakai[$label] = true;

                if (is_array($item)) {
                    $nilai = $item['nilai'] ?? null;

                    if (! is_numeric($nilai) || $nilai < 0 || $nilai > 100) {
                        throw ValidationException::withMessages([
                            "komponen.{$index}.opsi.{$opsiIndex}.nilai" => "Nilai opsi '{$label}' harus 0-100.",
                        ]);
                    }
                }
            }
        }

        return $data;
    }
}

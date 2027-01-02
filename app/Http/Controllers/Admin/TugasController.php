<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mahasiswa;
use App\Models\Praktikum;
use App\Models\PraktikumTugas;
use App\Models\PraktikumTugasKontribusi;
use App\Models\PraktikumTugasNilai;
use App\Services\RekapKampusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TugasController extends Controller
{
    private const JENIS = ['laporan_praktikum', 'tugas', 'proyek', 'lainnya'];

    private const CAKUPAN = ['individu', 'kelompok'];

    private const STATUS = ['draft', 'aktif', 'selesai'];

    private const MODE_PENILAIAN = ['nilai', 'persetujuan'];

    private const STATUS_PERSETUJUAN = ['approved', 'rejected'];

    public function index(Request $request, Praktikum $praktikum): JsonResponse
    {
        $user = $request->user();
        $query = $praktikum->tugas()
            ->with('pertemuan:id,nomor')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($user->role !== 'dosen') {
            $slug = $praktikum->praktikum_slug;
            $plugs = $user->pengampu_plug[$slug] ?? [];
            $query->whereIn('plug', $plugs);
        }

        return response()->json([
            'data' => $query->get()
                ->map(fn (PraktikumTugas $tugas): array => $this->serializeTugas($tugas))
                ->values()
                ->all(),
        ]);
    }

    public function store(Request $request, Praktikum $praktikum): JsonResponse
    {
        $data = $this->validateTugas($request, $praktikum);
        $this->pastikanBolehKelolaPlug($request, $praktikum, $data['plug']);

        $tugas = $praktikum->tugas()->create([
            'pertemuan_id' => $data['pertemuan_id'],
            'nama' => $data['nama'],
            'deskripsi' => $data['deskripsi'],
            'jenis' => $data['jenis'],
            'cakupan' => $data['cakupan'],
            'plug' => $data['plug'],
            'tanggal' => $data['tanggal'],
            'status' => $data['status'],
            'mode_penilaian' => $data['mode_penilaian'],
            'pakai_bobot_kontribusi' => $data['pakai_bobot_kontribusi'],
            'parameter' => $data['parameter'],
        ]);

        return response()->json(
            $this->serializeTugas($tugas->load('pertemuan:id,nomor')),
            201,
        );
    }

    public function update(Request $request, Praktikum $praktikum, PraktikumTugas $tugas): JsonResponse
    {
        $this->pastikanMilikPraktikum($praktikum, $tugas);
        $this->pastikanBolehAkses($request, $praktikum, $tugas);

        $data = $this->validateTugas($request, $praktikum);
        $this->pastikanBolehKelolaPlug($request, $praktikum, $data['plug']);

        $tugas->update([
            'pertemuan_id' => $data['pertemuan_id'],
            'nama' => $data['nama'],
            'deskripsi' => $data['deskripsi'],
            'jenis' => $data['jenis'],
            'cakupan' => $data['cakupan'],
            'plug' => $data['plug'],
            'tanggal' => $data['tanggal'],
            'status' => $data['status'],
            'mode_penilaian' => $data['mode_penilaian'],
            'pakai_bobot_kontribusi' => $data['pakai_bobot_kontribusi'],
            'parameter' => $data['parameter'],
        ]);

        return response()->json(
            $this->serializeTugas($tugas->load('pertemuan:id,nomor')),
        );
    }

    public function destroy(Request $request, Praktikum $praktikum, PraktikumTugas $tugas): JsonResponse
    {
        $this->pastikanMilikPraktikum($praktikum, $tugas);
        $this->pastikanBolehAkses($request, $praktikum, $tugas);

        $tugas->delete();

        return response()->json(['message' => 'Tugas dihapus.']);
    }

    public function nilai(Request $request, Praktikum $praktikum, PraktikumTugas $tugas): JsonResponse
    {
        $this->pastikanMilikPraktikum($praktikum, $tugas);
        $this->pastikanBolehAkses($request, $praktikum, $tugas);

        $plug = $request->query('plug');
        if ($plug !== null) {
            $this->pastikanPlugPraktikum($praktikum, $plug);
        }

        return response()->json([
            'data' => $this->nilaiData($praktikum, $tugas, is_string($plug) ? $plug : null),
        ]);
    }

    public function simpanNilai(Request $request, Praktikum $praktikum, PraktikumTugas $tugas): JsonResponse
    {
        $this->pastikanMilikPraktikum($praktikum, $tugas);
        $this->pastikanBolehAkses($request, $praktikum, $tugas);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.mahasiswa_id' => ['required', 'integer', 'distinct'],
            'items.*.nilai' => ['nullable', 'array'],
            'items.*.status' => ['nullable', Rule::in(self::STATUS_PERSETUJUAN)],
            'items.*.catatan' => ['nullable', 'string', 'max:2000'],
            'items.*.revisi' => ['nullable', 'integer', 'min:0'],
        ]);

        $plugRequest = $request->query('plug');
        if ($plugRequest !== null) {
            if (! is_string($plugRequest)) {
                throw ValidationException::withMessages(['plug' => 'Plug tidak valid.']);
            }
            $this->pastikanPlugPraktikum($praktikum, $plugRequest);
        }

        $slug = $praktikum->praktikum_slug;
        $mahasiswaMap = Mahasiswa::query()
            ->whereIn('id', collect($data['items'])->pluck('mahasiswa_id'))
            ->get()
            ->keyBy('id');

        $parameter = collect($tugas->parameter ?? [])
            ->filter(fn (mixed $item): bool => is_array($item) && isset($item['nama']))
            ->keyBy(fn (array $item): string => (string) $item['nama']);

        $parsed = [];

        foreach ($data['items'] as $index => $item) {
            $mahasiswa = $mahasiswaMap->get((int) $item['mahasiswa_id']);

            if (! $mahasiswa instanceof Mahasiswa) {
                throw ValidationException::withMessages([
                    "items.{$index}.mahasiswa_id" => 'Mahasiswa tidak ditemukan.',
                ]);
            }

            $plugMahasiswa = (string) (($mahasiswa->praktikum_plug ?? [])[$slug] ?? '');

            if ($plugMahasiswa === '') {
                throw ValidationException::withMessages([
                    "items.{$index}.mahasiswa_id" => 'Mahasiswa tidak terdaftar pada praktikum ini.',
                ]);
            }

            if ($tugas->plug !== null && $plugMahasiswa !== $tugas->plug) {
                throw ValidationException::withMessages([
                    "items.{$index}.mahasiswa_id" => 'Mahasiswa tidak berada pada plug tugas ini.',
                ]);
            }

            if (is_string($plugRequest) && $plugMahasiswa !== $plugRequest) {
                throw ValidationException::withMessages([
                    "items.{$index}.mahasiswa_id" => 'Mahasiswa tidak berada pada plug yang dipilih.',
                ]);
            }

            $revisi = $item['revisi'] ?? null;
            $revisi = $revisi === null ? null : (int) $revisi;

            if ($tugas->mode_penilaian === 'nilai') {
                $nilaiMentah = $item['nilai'] ?? [];

                if (! is_array($nilaiMentah)) {
                    throw ValidationException::withMessages([
                        "items.{$index}.nilai" => 'Nilai mahasiswa tidak valid.',
                    ]);
                }

                $patch = [];

                foreach ($nilaiMentah as $nama => $value) {
                    if (! $parameter->has((string) $nama)) {
                        throw ValidationException::withMessages([
                            "items.{$index}.nilai" => "Parameter '{$nama}' tidak ditemukan pada tugas ini.",
                        ]);
                    }

                    if ($value === null || $value === '') {
                        $patch[(string) $nama] = null;

                        continue;
                    }

                    if (! is_numeric($value) || (float) $value < 0 || (float) $value > 100) {
                        throw ValidationException::withMessages([
                            "items.{$index}.nilai" => "Nilai parameter '{$nama}' harus angka 0-100.",
                        ]);
                    }

                    $patch[(string) $nama] = (float) $value;
                }

                $parsed[] = [
                    'mahasiswa_id' => $mahasiswa->id,
                    'patch' => $patch,
                    'revisi' => $revisi,
                ];
            } else {
                $patch = [];

                if (array_key_exists('status', $item)) {
                    $status = $item['status'];
                    $patch['status'] = in_array($status, self::STATUS_PERSETUJUAN, true) ? $status : null;
                }

                if (array_key_exists('catatan', $item)) {
                    $catatan = trim((string) ($item['catatan'] ?? ''));
                    $patch['catatan'] = $catatan === '' ? null : $catatan;
                }

                $parsed[] = [
                    'mahasiswa_id' => $mahasiswa->id,
                    'patch' => $patch,
                    'revisi' => $revisi,
                ];
            }
        }

        usort($parsed, fn (array $a, array $b): int => $a['mahasiswa_id'] <=> $b['mahasiswa_id']);

        DB::transaction(function () use ($tugas, $parsed): void {
            foreach ($parsed as $item) {
                $kunci = [
                    'tugas_id' => $tugas->id,
                    'mahasiswa_id' => $item['mahasiswa_id'],
                ];

                if ($item['patch'] === []) {
                    continue;
                }

                $row = PraktikumTugasNilai::query()
                    ->where($kunci)
                    ->lockForUpdate()
                    ->first();

                $currentRevisi = (int) ($row?->revisi ?? 0);

                if ($item['revisi'] !== null && $item['revisi'] !== $currentRevisi) {
                    abort(409, 'Nilai tugas sudah diubah pengguna lain. Muat ulang data terbaru.');
                }

                if ($tugas->mode_penilaian === 'nilai') {
                    $nilai = is_array($row?->nilai) ? $row->nilai : [];

                    foreach ($item['patch'] as $nama => $value) {
                        if ($value === null) {
                            unset($nilai[$nama]);
                        } else {
                            $nilai[$nama] = $value;
                        }
                    }

                    if ($nilai === []) {
                        $row?->delete();

                        continue;
                    }

                    PraktikumTugasNilai::updateOrCreate($kunci, [
                        'nilai' => $nilai,
                        'status' => null,
                        'catatan' => null,
                        'revisi' => $currentRevisi + 1,
                    ]);

                    continue;
                }

                $status = array_key_exists('status', $item['patch'])
                    ? $item['patch']['status']
                    : $row?->status;
                $catatan = array_key_exists('catatan', $item['patch'])
                    ? $item['patch']['catatan']
                    : $row?->catatan;

                if ($status === null && $catatan === null) {
                    $row?->delete();

                    continue;
                }

                PraktikumTugasNilai::updateOrCreate($kunci, [
                    'nilai' => null,
                    'status' => $status,
                    'catatan' => $catatan,
                    'revisi' => $currentRevisi + 1,
                ]);
            }
        });

        return response()->json([
            'data' => $this->nilaiData(
                $praktikum,
                $tugas,
                is_string($plugRequest) ? $plugRequest : null,
            ),
        ]);
    }

    public function simpanKontribusi(Request $request, Praktikum $praktikum, PraktikumTugas $tugas): JsonResponse
    {
        $this->pastikanMilikPraktikum($praktikum, $tugas);
        $this->pastikanBolehAkses($request, $praktikum, $tugas);

        if ($tugas->cakupan !== 'kelompok' || $tugas->mode_penilaian !== 'nilai') {
            throw ValidationException::withMessages([
                'items' => 'Bobot kontribusi hanya berlaku untuk tugas kelompok dengan mode nilai angka.',
            ]);
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.mahasiswa_id' => ['required', 'integer', 'distinct'],
            'items.*.bobot' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $plugRequest = $request->query('plug');
        if ($plugRequest !== null) {
            if (! is_string($plugRequest)) {
                throw ValidationException::withMessages(['plug' => 'Plug tidak valid.']);
            }
            $this->pastikanPlugPraktikum($praktikum, $plugRequest);
        }

        $slug = $praktikum->praktikum_slug;
        $mahasiswaMap = Mahasiswa::query()
            ->whereIn('id', collect($data['items'])->pluck('mahasiswa_id'))
            ->get()
            ->keyBy('id');

        $parsed = [];
        foreach ($data['items'] as $index => $item) {
            $mahasiswa = $mahasiswaMap->get((int) $item['mahasiswa_id']);
            if (! $mahasiswa instanceof Mahasiswa) {
                throw ValidationException::withMessages([
                    "items.{$index}.mahasiswa_id" => 'Mahasiswa tidak ditemukan.',
                ]);
            }

            $plugMahasiswa = (string) (($mahasiswa->praktikum_plug ?? [])[$slug] ?? '');
            if ($plugMahasiswa === '' || ($tugas->plug !== null && $plugMahasiswa !== $tugas->plug)) {
                throw ValidationException::withMessages([
                    "items.{$index}.mahasiswa_id" => 'Mahasiswa tidak berada pada plug tugas ini.',
                ]);
            }

            $parsed[] = [
                'mahasiswa_id' => $mahasiswa->id,
                'bobot' => (float) $item['bobot'],
            ];
        }

        DB::transaction(function () use ($tugas, $parsed): void {
            foreach ($parsed as $item) {
                PraktikumTugasKontribusi::updateOrCreate(
                    ['tugas_id' => $tugas->id, 'mahasiswa_id' => $item['mahasiswa_id']],
                    ['bobot' => $item['bobot']],
                );
            }
        });

        return response()->json([
            'data' => $this->nilaiData(
                $praktikum,
                $tugas,
                is_string($plugRequest) ? $plugRequest : null,
            ),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTugas(Request $request, Praktikum $praktikum): array
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
            'jenis' => ['required', Rule::in(self::JENIS)],
            'cakupan' => ['required', Rule::in(self::CAKUPAN)],
            'pertemuan_id' => [
                'nullable',
                'integer',
                Rule::exists('praktikum_pertemuan', 'id')
                    ->where('praktikum_id', $praktikum->id),
            ],
            'plug' => [
                'nullable',
                'string',
                'max:50',
                Rule::exists('praktikum_jadwal', 'plug')
                    ->where('praktikum_id', $praktikum->id),
            ],
            'tanggal' => ['nullable', 'date'],
            'status' => ['required', Rule::in(self::STATUS)],
            'mode_penilaian' => ['required', Rule::in(self::MODE_PENILAIAN)],
            'pakai_bobot_kontribusi' => ['sometimes', 'boolean'],
            'parameter' => ['nullable', 'array'],
        ]);

        $parameter = [];

        if ($data['mode_penilaian'] === 'nilai') {
            $mentah = $data['parameter'] ?? [];

            if (! is_array($mentah) || $mentah === []) {
                throw ValidationException::withMessages([
                    'parameter' => 'Parameter rubrik wajib diisi untuk mode nilai.',
                ]);
            }

            $namaTerpakai = [];
            $totalBobot = 0;

            foreach ($mentah as $index => $item) {
                if (! is_array($item)) {
                    throw ValidationException::withMessages([
                        "parameter.{$index}" => 'Parameter rubrik tidak valid.',
                    ]);
                }

                $nama = trim((string) ($item['nama'] ?? ''));

                if ($nama === '') {
                    throw ValidationException::withMessages([
                        "parameter.{$index}.nama" => 'Nama parameter wajib diisi.',
                    ]);
                }

                if (isset($namaTerpakai[$nama])) {
                    throw ValidationException::withMessages([
                        "parameter.{$index}.nama" => "Nama parameter '{$nama}' tidak boleh sama.",
                    ]);
                }
                $namaTerpakai[$nama] = true;

                $bobot = $item['bobot'] ?? null;
                if (! is_numeric($bobot) || (float) $bobot !== (float) (int) $bobot || (int) $bobot < 1 || (int) $bobot > 100) {
                    throw ValidationException::withMessages([
                        "parameter.{$index}.bobot" => "Bobot parameter '{$nama}' harus bilangan bulat 1-100.",
                    ]);
                }

                $kategori = $item['kategoriResmi'] ?? null;
                if ($kategori !== null && ! in_array($kategori, RekapKampusService::KATEGORI, true)) {
                    throw ValidationException::withMessages([
                        "parameter.{$index}.kategoriResmi" => 'Kategori resmi tidak valid.',
                    ]);
                }

                $parameter[] = [
                    'nama' => $nama,
                    'bobot' => (int) $bobot,
                    'kategoriResmi' => $kategori,
                ];
                $totalBobot += (int) $bobot;
            }

            if ($totalBobot !== 100) {
                throw ValidationException::withMessages([
                    'parameter' => "Total bobot parameter harus 100, sekarang {$totalBobot}.",
                ]);
            }
        }

        return [
            'nama' => $data['nama'],
            'deskripsi' => $data['deskripsi'] ?? null,
            'jenis' => $data['jenis'],
            'cakupan' => $data['cakupan'],
            'pertemuan_id' => $data['pertemuan_id'] ?? null,
            'plug' => $data['plug'] ?? null,
            'tanggal' => $data['tanggal'] ?? null,
            'status' => $data['status'],
            'mode_penilaian' => $data['mode_penilaian'],
            'pakai_bobot_kontribusi' => ($data['cakupan'] === 'kelompok' && $data['mode_penilaian'] === 'nilai')
                ? (bool) ($data['pakai_bobot_kontribusi'] ?? false)
                : false,
            'parameter' => $parameter,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function nilaiData(Praktikum $praktikum, PraktikumTugas $tugas, ?string $plug): array
    {
        $slug = $praktikum->praktikum_slug;
        $targetPlug = $tugas->plug ?? $plug;

        $mahasiswa = Mahasiswa::query()
            ->orderBy('nim')
            ->get()
            ->map(function (Mahasiswa $item) use ($slug): array {
                $kelompok = trim((string) (($item->praktikum_kelompok ?? [])[$slug] ?? ''));

                return [
                    'id' => $item->id,
                    'nama' => $item->nama,
                    'nim' => $item->nim,
                    'kelompok' => $kelompok === '' ? null : $kelompok,
                    'plug' => (string) (($item->praktikum_plug ?? [])[$slug] ?? ''),
                ];
            })
            ->filter(fn (array $item): bool => $item['plug'] !== '')
            ->filter(fn (array $item): bool => $targetPlug === null || $item['plug'] === $targetPlug)
            ->values();

        $nilaiRows = PraktikumTugasNilai::query()
            ->where('tugas_id', $tugas->id)
            ->whereIn('mahasiswa_id', $mahasiswa->pluck('id'))
            ->get()
            ->keyBy('mahasiswa_id');

        $kontribusiRows = PraktikumTugasKontribusi::query()
            ->where('tugas_id', $tugas->id)
            ->whereIn('mahasiswa_id', $mahasiswa->pluck('id'))
            ->get()
            ->keyBy('mahasiswa_id');

        $parameter = collect($tugas->parameter ?? [])
            ->filter(fn (mixed $item): bool => is_array($item) && isset($item['nama']))
            ->values();

        $modeNilai = $tugas->mode_penilaian === 'nilai';

        $pakaiKontribusi = $tugas->cakupan === 'kelompok'
            && $modeNilai
            && (bool) $tugas->pakai_bobot_kontribusi;

        return $mahasiswa->map(function (array $item) use ($nilaiRows, $kontribusiRows, $parameter, $modeNilai, $pakaiKontribusi): array {
            $row = $nilaiRows->get($item['id']);
            $nilaiMentah = is_array($row?->nilai) ? $row->nilai : [];
            $nilai = [];
            $total = 0.0;
            $bobot = 0.0;

            if ($modeNilai) {
                foreach ($parameter as $param) {
                    $nama = (string) $param['nama'];
                    $raw = $nilaiMentah[$nama] ?? null;
                    $angka = is_numeric($raw) ? (float) $raw : null;
                    $nilai[$nama] = $angka;

                    $bobotItem = (float) ($param['bobot'] ?? 0);
                    if ($angka !== null && $bobotItem > 0) {
                        $total += max(0.0, min(100.0, $angka)) * $bobotItem;
                        $bobot += $bobotItem;
                    }
                }
            }

            $totalKelompok = $bobot > 0 ? round($total / $bobot, 2) : null;
            $bobotKontribusi = (float) ($kontribusiRows->get($item['id'])?->bobot ?? 100);
            $faktorKontribusi = $pakaiKontribusi
                ? max(0.0, min(100.0, $bobotKontribusi)) / 100
                : 1.0;
            $totalAkhir = $totalKelompok !== null
                ? round($totalKelompok * $faktorKontribusi, 2)
                : null;

            return [
                'mahasiswa_id' => $item['id'],
                'nim' => $item['nim'],
                'nama' => $item['nama'],
                'kelompok' => $item['kelompok'],
                'plug' => $item['plug'],
                'nilai' => (object) $nilai,
                'total' => $totalAkhir,
                'total_kelompok' => $totalKelompok,
                'bobot_kontribusi' => $bobotKontribusi,
                'status' => $modeNilai ? null : $row?->status,
                'catatan' => $modeNilai ? null : $row?->catatan,
                'revisi' => (int) ($row?->revisi ?? 0),
            ];
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTugas(PraktikumTugas $tugas): array
    {
        return [
            'id' => $tugas->id,
            'praktikum_id' => $tugas->praktikum_id,
            'pertemuan_id' => $tugas->pertemuan_id,
            'pertemuan' => $tugas->pertemuan
                ? ['id' => $tugas->pertemuan->id, 'nomor' => $tugas->pertemuan->nomor]
                : null,
            'nama' => $tugas->nama,
            'deskripsi' => $tugas->deskripsi,
            'jenis' => $tugas->jenis,
            'cakupan' => $tugas->cakupan,
            'plug' => $tugas->plug,
            'tanggal' => $tugas->tanggal?->format('Y-m-d'),
            'status' => $tugas->status,
            'mode_penilaian' => $tugas->mode_penilaian,
            'pakai_bobot_kontribusi' => (bool) $tugas->pakai_bobot_kontribusi,
            'parameter' => array_values(is_array($tugas->parameter) ? $tugas->parameter : []),
            'created_at' => $tugas->created_at?->toISOString(),
            'updated_at' => $tugas->updated_at?->toISOString(),
        ];
    }

    private function pastikanMilikPraktikum(Praktikum $praktikum, PraktikumTugas $tugas): void
    {
        abort_unless(
            $tugas->praktikum_id === $praktikum->id,
            404,
            'Tugas tidak ditemukan pada praktikum ini.',
        );
    }

    private function pastikanBolehAkses(Request $request, Praktikum $praktikum, PraktikumTugas $tugas): void
    {
        $user = $request->user();

        if ($user->role === 'dosen') {
            return;
        }

        $slug = $praktikum->praktikum_slug;
        $boleh = in_array($slug, $user->pengampu_praktikum ?? [], true)
            && is_string($tugas->plug)
            && in_array($tugas->plug, $user->pengampu_plug[$slug] ?? [], true);

        abort_unless($boleh, 403, 'Anda tidak dapat mengakses tugas ini.');
    }

    private function pastikanBolehKelolaPlug(Request $request, Praktikum $praktikum, ?string $plug): void
    {
        $user = $request->user();

        if ($user->role === 'dosen') {
            return;
        }

        if ($plug === null) {
            abort(403, 'Tugas semua plug hanya dapat dikelola dosen.');
        }

        $slug = $praktikum->praktikum_slug;

        if (! in_array($plug, $user->pengampu_plug[$slug] ?? [], true)) {
            abort(403, 'Anda hanya dapat mengelola tugas pada plug yang Anda ampu.');
        }
    }

    private function pastikanPlugPraktikum(Praktikum $praktikum, string $plug): void
    {
        if (! $praktikum->jadwal()->where('plug', $plug)->exists()) {
            throw ValidationException::withMessages([
                'plug' => "Plug {$plug} tidak ditemukan pada praktikum ini.",
            ]);
        }
    }
}

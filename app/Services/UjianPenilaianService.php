<?php

namespace App\Services;

use App\Models\Mahasiswa;
use App\Models\Praktikum;
use App\Models\PraktikumUjian;
use App\Models\PraktikumUjianNilai;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UjianPenilaianService
{
    private const CAKUPAN = ['individu', 'kelompok', 'plug'];

    private const LABEL_CAKUPAN = [
        'individu' => 'Individu',
        'kelompok' => 'Kelompok',
        'plug' => 'Plug',
    ];

    public const TIPE_BERBOBOT = ['angka', 'timer', 'rentang', 'checkbox', 'pilihan'];

    public const KATEGORI_RESMI = ['case_based', 'project_based', 'tugas', 'kuis', 'ets', 'eas'];

    /**
     * Bangun data sheet penilaian yang sudah difilter dan diurutkan server-side.
     *
     * @param  array{search?: string, filters?: array<string, array<string, array<int, string>>>, sorts?: array<string, array<int, array{key: string, direction: string}>>}  $params
     * @return array{ujian: array<string, mixed>, sections: array<int, array<string, mixed>>}
     */
    public function sheet(Praktikum $praktikum, PraktikumUjian $ujian, array $params = []): array
    {
        $komponen = $this->normalisasiKomponen($ujian->komponen ?? []);
        $logika = $this->normalisasiLogika($ujian->logika ?? []);
        $students = $this->students($praktikum, $ujian->plug);
        $plugs = $this->plugs($praktikum, $ujian->plug);
        $nilaiMap = $this->nilaiMap($ujian);
        $revisiMap = $this->revisiMap($ujian);

        $search = trim((string) ($params['search'] ?? ''));
        $filters = $params['filters'] ?? [];
        $sorts = $params['sorts'] ?? [];

        $sections = [];

        foreach (self::CAKUPAN as $cakupan) {
            $komponenCakupan = array_values(array_filter(
                $komponen,
                fn (array $item): bool => $item['cakupan'] === $cakupan,
            ));

            if ($komponenCakupan === []) {
                continue;
            }

            $baris = $this->buildRows(
                $cakupan,
                $komponenCakupan,
                $logika,
                $students,
                $plugs,
                $nilaiMap,
                $revisiMap,
            );

            $filterOptions = $this->filterOptions($cakupan, $baris, $komponenCakupan);
            $filterSection = $filters[$cakupan] ?? [];
            $filtered = $this->applyFilters($baris, $filterSection, $search);
            $sorted = $this->applySorts($cakupan, $filtered, $sorts[$cakupan] ?? []);

            $sections[] = [
                'cakupan' => $cakupan,
                'judul' => 'Penilaian '.self::LABEL_CAKUPAN[$cakupan],
                'komponen' => $komponenCakupan,
                'baris' => array_map(fn (array $row): array => $this->serializeRow($row), $sorted),
                'filterOptions' => $filterOptions,
                'totalBaris' => count($baris),
            ];
        }

        return [
            'ujian' => $this->serializeUjian($ujian, $komponen, $logika),
            'sections' => $sections,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function ujianData(PraktikumUjian $ujian): array
    {
        return $this->serializeUjian(
            $ujian,
            $this->normalisasiKomponen($ujian->komponen ?? []),
            $this->normalisasiLogika($ujian->logika ?? []),
        );
    }

    /**
     * Rekap nilai akhir per mahasiswa, dihitung dari seluruh komponen ujian.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rekap(Praktikum $praktikum, PraktikumUjian $ujian, string $search = ''): array
    {
        $komponen = $this->normalisasiKomponen($ujian->komponen ?? []);
        $logika = $this->normalisasiLogika($ujian->logika ?? []);
        $students = $this->students($praktikum, $ujian->plug);
        $nilaiMap = $this->nilaiMap($ujian);
        $search = mb_strtolower(trim($search));

        $hasil = $students->map(function (array $student) use ($komponen, $logika, $nilaiMap): array {
            $nilaiPerKomponen = [];

            foreach ($komponen as $item) {
                $entitas = $this->entitasUntukKomponen($item, $student);
                $nilaiPerKomponen[$item['key']] = $nilaiMap[$item['cakupan'].':'.$entitas][$item['key']] ?? null;
            }

            $hasilNilai = $this->hitungNilai($komponen, $nilaiPerKomponen, $logika);

            return [
                'id' => $student['id'],
                'nim' => $student['nim'],
                'nama' => $student['nama'],
                'kelompok' => $student['kelompok'],
                'plug' => $student['plug'],
                'nilai' => $hasilNilai['nilai'],
                'status' => $this->statusPenilaian($hasilNilai),
                'lengkap' => $hasilNilai['lengkap'],
            ];
        })->filter(function (array $row) use ($search): bool {
            if ($search === '') {
                return true;
            }

            $teks = mb_strtolower(implode(' ', [
                $row['nim'],
                $row['nama'],
                (string) $row['kelompok'],
                $row['plug'],
            ]));

            return str_contains($teks, $search);
        })->values();

        $hasil = $hasil->sort(function (array $a, array $b): int {
            return $this->bandingAlami($a['plug'], $b['plug'])
                ?: $this->bandingAlami($a['kelompok'], $b['kelompok'])
                ?: ((int) $a['nim'] <=> (int) $b['nim']);
        })->values();

        return $hasil->all();
    }

    /**
     * Simpan perubahan nilai secara bulk.
     *
     * @param  array<int, array{cakupan: string, entitas: string, komponen: string, nilai: mixed}>  $perubahan
     */
    public function simpanNilai(PraktikumUjian $ujian, array $perubahan): void
    {
        $komponen = collect($this->normalisasiKomponen($ujian->komponen ?? []))
            ->keyBy('key');

        /** @var array<string, array<string, mixed>> $perEntitas */
        $perEntitas = [];
        /** @var array<string, int|null> $expectedRevisi */
        $expectedRevisi = [];

        foreach ($perubahan as $item) {
            $cakupan = $item['cakupan'];
            $entitas = (string) $item['entitas'];
            $komponenKey = $item['komponen'];
            $nilaiBaru = $item['nilai'] ?? null;
            $entitasKey = $cakupan.':'.$entitas;
            $revisi = $item['revisi'] ?? null;
            $revisi = $revisi === null ? null : (int) $revisi;

            if (! in_array($cakupan, self::CAKUPAN, true)) {
                throw ValidationException::withMessages([
                    'perubahan' => "Cakupan '{$cakupan}' tidak valid.",
                ]);
            }

            $komponenItem = $komponen->get($komponenKey);
            if ($komponenItem === null) {
                throw ValidationException::withMessages([
                    'perubahan' => "Komponen '{$komponenKey}' tidak ditemukan pada ujian ini.",
                ]);
            }

            if ($komponenItem['cakupan'] !== $cakupan) {
                throw ValidationException::withMessages([
                    'perubahan' => "Komponen '{$komponenKey}' bukan milik cakupan {$cakupan}.",
                ]);
            }

            if ($revisi !== null) {
                if (array_key_exists($entitasKey, $expectedRevisi)
                    && $expectedRevisi[$entitasKey] !== null
                    && $expectedRevisi[$entitasKey] !== $revisi) {
                    throw ValidationException::withMessages([
                        'perubahan' => 'Revisi untuk entitas yang sama tidak konsisten.',
                    ]);
                }
                $expectedRevisi[$entitasKey] = $revisi;
            } else {
                $expectedRevisi[$entitasKey] ??= null;
            }

            if ($nilaiBaru === null || $nilaiBaru === '') {
                $perEntitas[$entitasKey][$komponenKey] = null;

                continue;
            }

            if (! $this->nilaiValid($komponenItem, $nilaiBaru)) {
                throw ValidationException::withMessages([
                    'perubahan' => "Nilai untuk '{$komponenItem['label']}' tidak valid.",
                ]);
            }

            $perEntitas[$entitasKey][$komponenKey] = $nilaiBaru;
        }

        ksort($perEntitas);

        DB::transaction(function () use ($ujian, $perEntitas, $expectedRevisi): void {
            foreach ($perEntitas as $entitasKey => $perubahanKomponen) {
                $row = PraktikumUjianNilai::query()
                    ->where('ujian_id', $ujian->id)
                    ->where('entitas_key', $entitasKey)
                    ->lockForUpdate()
                    ->first();

                $currentRevisi = (int) ($row?->revisi ?? 0);
                $expected = $expectedRevisi[$entitasKey] ?? null;

                if ($expected !== null && $expected !== $currentRevisi) {
                    abort(409, 'Nilai ujian sudah diubah pengguna lain. Muat ulang data terbaru.');
                }

                $nilai = is_array($row?->nilai) ? $row->nilai : [];

                foreach ($perubahanKomponen as $key => $value) {
                    if ($value === null) {
                        unset($nilai[$key]);
                    } else {
                        $nilai[$key] = $value;
                    }
                }

                if ($nilai === []) {
                    $row?->delete();

                    continue;
                }

                PraktikumUjianNilai::updateOrCreate(
                    ['ujian_id' => $ujian->id, 'entitas_key' => $entitasKey],
                    ['nilai' => $nilai, 'revisi' => $currentRevisi + 1],
                );
            }
        });
    }

    /**
     * Normalisasi komponen agar bentuknya konsisten untuk frontend dan perhitungan.
     *
     * @param  array<int, array<string, mixed>>  $komponen
     * @return array<int, array<string, mixed>>
     */
    public function normalisasiKomponen(array $komponen): array
    {
        $hasil = [];

        foreach ($komponen as $item) {
            if (! is_array($item)) {
                continue;
            }

            $tipe = in_array($item['tipe'] ?? null, ['angka', 'pilihan', 'teks', 'checkbox', 'timer', 'rentang'], true)
                ? $item['tipe']
                : 'angka';
            $cakupan = in_array($item['cakupan'] ?? null, self::CAKUPAN, true)
                ? $item['cakupan']
                : 'individu';
            $berbobot = in_array($tipe, self::TIPE_BERBOBOT, true);

            $aturanWaktu = collect($item['aturanWaktu'] ?? [])
                ->filter(fn ($aturan): bool => is_array($aturan)
                    && is_numeric($aturan['detik'] ?? null)
                    && is_numeric($aturan['nilai'] ?? null))
                ->map(fn (array $aturan): array => [
                    'detik' => (float) $aturan['detik'],
                    'nilai' => (float) $aturan['nilai'],
                ])
                ->sortBy('detik')
                ->values()
                ->all();

            $hasil[] = [
                'id' => (string) ($item['id'] ?? $item['key'] ?? ''),
                'key' => (string) ($item['key'] ?? $item['id'] ?? ''),
                'label' => (string) ($item['label'] ?? ''),
                'tipe' => $tipe,
                'cakupan' => $cakupan,
                'bobot' => $berbobot ? (float) ($item['bobot'] ?? 0) : 0,
                'min' => in_array($tipe, ['angka', 'rentang'], true) ? 0 : null,
                'max' => in_array($tipe, ['angka', 'rentang'], true) ? 100 : null,
                'opsi' => $tipe === 'pilihan'
                    ? $this->normalisasiOpsi($item['opsi'] ?? [])
                    : [],
                'aturanWaktu' => $tipe === 'timer' ? $aturanWaktu : [],
                'labelMin' => $tipe === 'rentang' ? (string) ($item['labelMin'] ?? '') : '',
                'labelMax' => $tipe === 'rentang' ? (string) ($item['labelMax'] ?? '') : '',
                'kategoriResmi' => in_array($item['kategoriResmi'] ?? null, self::KATEGORI_RESMI, true)
                    ? $item['kategoriResmi']
                    : null,
                'wajib' => (bool) ($item['wajib'] ?? true),
                'deskripsi' => (string) ($item['deskripsi'] ?? ''),
            ];
        }

        return $hasil;
    }

    /**
     * Opsi pilihan lama hanya berupa label (string); beri nilai 0 agar admin
     * dapat mengaturnya tanpa mengubah skor secara diam-diam.
     *
     * @return array<int, array{label: string, nilai: float}>
     */
    private function normalisasiOpsi(mixed $opsi): array
    {
        if (! is_array($opsi)) {
            return [];
        }

        $hasil = [];
        $labelTerpakai = [];

        foreach ($opsi as $item) {
            if (is_string($item)) {
                $label = trim($item);
                $nilai = 0.0;
            } elseif (is_array($item)) {
                $label = trim((string) ($item['label'] ?? ''));
                $nilai = is_numeric($item['nilai'] ?? null)
                    ? (float) $item['nilai']
                    : 0.0;
            } else {
                continue;
            }

            if ($label === '' || isset($labelTerpakai[$label])) {
                continue;
            }

            $labelTerpakai[$label] = true;
            $hasil[] = [
                'label' => $label,
                'nilai' => max(0.0, min(100.0, $nilai)),
            ];
        }

        return $hasil;
    }

    /**
     * @param  array<string, mixed>  $logika
     * @return array{normalisasi: string, pembulatan: int, kkm: float|null}
     */
    public function normalisasiLogika(array $logika): array
    {
        return [
            'normalisasi' => ($logika['normalisasi'] ?? '0-100') === 'mentah' ? 'mentah' : '0-100',
            'pembulatan' => max(0, min(3, (int) ($logika['pembulatan'] ?? 0))),
            'kkm' => isset($logika['kkm']) && $logika['kkm'] !== '' && $logika['kkm'] !== null
                ? (float) $logika['kkm']
                : null,
        ];
    }

    /**
     * Nilai mentah seluruh komponen untuk tiap mahasiswa, sudah termasuk
     * warisan kelompok/plug.
     *
     * @return array<int, array<string, mixed>>
     */
    public function nilaiMahasiswa(Praktikum $praktikum, PraktikumUjian $ujian): array
    {
        $komponen = $this->normalisasiKomponen($ujian->komponen ?? []);
        $students = $this->students($praktikum, $ujian->plug);
        $nilaiMap = $this->nilaiMap($ujian);
        $hasil = [];

        foreach ($students as $student) {
            $hasil[$student['id']] = [];

            foreach ($komponen as $item) {
                $entitas = $this->entitasUntukKomponen($item, $student);
                $hasil[$student['id']][$item['key']] =
                    $nilaiMap[$item['cakupan'].':'.$entitas][$item['key']] ?? null;
            }
        }

        return $hasil;
    }

    /**
     * @return Collection<int, array{id: int, nama: string, nim: int, kelompok: string|null, plug: string}>
     */
    public function mahasiswaUntuk(Praktikum $praktikum, ?string $plug = null): Collection
    {
        return $this->students($praktikum, $plug);
    }

    /**
     * @param  array<int, array<string, mixed>>  $komponen
     * @param  array<string, mixed>  $nilai
     * @param  array{normalisasi: string, pembulatan: int, kkm: float|null}  $logika
     * @return array{nilai: float|null, lengkap: bool, lulus: bool|null}
     */
    private function hitungNilai(array $komponen, array $nilai, array $logika): array
    {
        $jumlahTerbobot = 0.0;
        $jumlahBobot = 0.0;

        foreach ($komponen as $item) {
            if (! in_array($item['tipe'], self::TIPE_BERBOBOT, true) || $item['bobot'] <= 0) {
                continue;
            }

            $mentah = $nilai[$item['key']] ?? null;
            if (! $this->terisi($item, $mentah)) {
                continue;
            }

            $skor = $this->skorKomponen($item, $mentah);
            if ($skor === null) {
                continue;
            }

            $jumlahTerbobot += $skor * $item['bobot'];
            $jumlahBobot += $item['bobot'];
        }

        $faktor = 10 ** $logika['pembulatan'];
        $nilaiAkhir = $jumlahBobot > 0
            ? round($jumlahTerbobot / $jumlahBobot * $faktor) / $faktor
            : null;

        $lengkap = collect($komponen)
            ->filter(fn (array $item): bool => $item['wajib'])
            ->every(fn (array $item): bool => $this->terisi($item, $nilai[$item['key']] ?? null));

        $lulus = $nilaiAkhir === null || $logika['kkm'] === null
            ? null
            : $nilaiAkhir >= $logika['kkm'];

        return ['nilai' => $nilaiAkhir, 'lengkap' => $lengkap, 'lulus' => $lulus];
    }

    /**
     * @param  array<string, mixed>  $komponen
     */
    public function skorKomponen(array $komponen, mixed $value): ?float
    {
        if ($komponen['bobot'] <= 0) {
            return null;
        }

        return match ($komponen['tipe']) {
            'angka' => is_numeric($value)
                ? max(0.0, min(100.0, (float) $value))
                : null,
            'timer' => is_numeric($value)
                ? $this->nilaiTimer((float) $value, $komponen['aturanWaktu'])
                : null,
            'rentang' => ($rentang = $this->parseRentang((string) $value)) !== null
                ? ($rentang['min'] + $rentang['max']) / 2
                : null,
            'checkbox' => is_bool($value)
                ? ($value ? 100.0 : 0.0)
                : null,
            'pilihan' => ($opsi = collect($komponen['opsi'] ?? [])->firstWhere('label', (string) $value)) !== null
                ? max(0.0, min(100.0, (float) $opsi['nilai']))
                : null,
            default => null,
        };
    }

    /**
     * Interpolasi linear skor timer dari aturan titik waktu.
     *
     * @param  array<int, array{detik: float, nilai: float}>  $aturan
     */
    private function nilaiTimer(float $detik, array $aturan): ?float
    {
        if ($aturan === []) {
            return null;
        }

        if ($detik <= $aturan[0]['detik']) {
            return max(0.0, min(100.0, $aturan[0]['nilai']));
        }

        $jumlah = count($aturan);

        for ($index = 1; $index < $jumlah; $index++) {
            $sebelum = $aturan[$index - 1];
            $sesudah = $aturan[$index];

            if ($detik <= $sesudah['detik']) {
                if ($sesudah['detik'] === $sebelum['detik']) {
                    return max(0.0, min(100.0, $sesudah['nilai']));
                }

                $posisi = ($detik - $sebelum['detik']) / ($sesudah['detik'] - $sebelum['detik']);

                return max(0.0, min(100.0, $sebelum['nilai'] + $posisi * ($sesudah['nilai'] - $sebelum['nilai'])));
            }
        }

        return max(0.0, min(100.0, $aturan[$jumlah - 1]['nilai']));
    }

    /**
     * @return array{min: float, max: float}|null
     */
    private function parseRentang(string $value): ?array
    {
        if (str_contains($value, '|')) {
            [$mentahMin, $mentahMax] = explode('|', $value, 2);
            $min = (float) $mentahMin;
            $max = (float) $mentahMax;

            return $min >= 0 && $max <= 100 && $min <= $max
                ? ['min' => $min, 'max' => $max]
                : null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        $angka = (float) $value;

        return $angka >= 0 && $angka <= 100
            ? ['min' => $angka, 'max' => $angka]
            : null;
    }

    /**
     * @param  array<string, mixed>  $komponen
     */
    private function terisi(array $komponen, mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        if ($komponen['tipe'] === 'checkbox') {
            return is_bool($value);
        }

        if ($komponen['tipe'] === 'timer') {
            return is_numeric($value) && (float) $value >= 0;
        }

        if ($komponen['tipe'] === 'rentang') {
            return $this->parseRentang((string) $value) !== null;
        }

        return trim((string) $value) !== '';
    }

    /**
     * @param  array<string, mixed>  $komponen
     */
    private function nilaiValid(array $komponen, mixed $value): bool
    {
        return match ($komponen['tipe']) {
            'angka' => is_numeric($value) && (float) $value >= 0 && (float) $value <= 100,
            'timer' => is_numeric($value) && (float) $value >= 0,
            'rentang' => $this->parseRentang((string) $value) !== null,
            'pilihan' => collect($komponen['opsi'] ?? [])
                ->contains(fn (array $opsi): bool => $opsi['label'] === (string) $value),
            'checkbox' => is_bool($value),
            'teks' => is_string($value),
            default => false,
        };
    }

    /**
     * @param  array{nilai: float|null, lengkap: bool, lulus: bool|null}  $hasil
     */
    private function statusPenilaian(array $hasil): string
    {
        if (! $hasil['lengkap'] || $hasil['nilai'] === null) {
            return 'belum';
        }

        return $hasil['lulus'] === false ? 'gagal' : 'lulus';
    }

    /**
     * @return Collection<int, array{id: int, nama: string, nim: int, kelompok: string|null, plug: string}>
     */
    private function students(Praktikum $praktikum, ?string $plug): Collection
    {
        $slug = $praktikum->praktikum_slug;

        return Mahasiswa::query()
            ->orderBy('nim')
            ->get()
            ->map(function (Mahasiswa $mahasiswa) use ($slug): array {
                $plug = (string) (($mahasiswa->praktikum_plug ?? [])[$slug] ?? '');

                return [
                    'id' => $mahasiswa->id,
                    'nama' => $mahasiswa->nama,
                    'nim' => $mahasiswa->nim,
                    'kelompok' => ($mahasiswa->praktikum_kelompok ?? [])[$slug] ?? null,
                    'plug' => $plug,
                ];
            })
            ->filter(fn (array $student): bool => $student['plug'] !== '')
            ->filter(fn (array $student): bool => $plug === null || $student['plug'] === $plug)
            ->values();
    }

    /**
     * @return array<int, string>
     */
    private function plugs(Praktikum $praktikum, ?string $plug): array
    {
        return $praktikum->jadwal()
            ->when($plug !== null, fn ($query) => $query->where('plug', $plug))
            ->pluck('plug')
            ->sort(fn (string $a, string $b): int => strnatcasecmp($a, $b))
            ->values()
            ->all();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function nilaiMap(PraktikumUjian $ujian): array
    {
        return PraktikumUjianNilai::query()
            ->where('ujian_id', $ujian->id)
            ->get()
            ->mapWithKeys(fn (PraktikumUjianNilai $row): array => [$row->entitas_key => $row->nilai ?? []])
            ->all();
    }

    /**
     * @return array<string, int>
     */
    private function revisiMap(PraktikumUjian $ujian): array
    {
        return PraktikumUjianNilai::query()
            ->where('ujian_id', $ujian->id)
            ->get()
            ->mapWithKeys(fn (PraktikumUjianNilai $row): array => [$row->entitas_key => (int) $row->revisi])
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $komponen
     * @param  Collection<int, array{id: int, nama: string, nim: int, kelompok: string|null, plug: string}>  $students
     * @param  array<int, string>  $plugs
     * @param  array<string, array<string, mixed>>  $nilaiMap
     * @param  array<string, int>  $revisiMap
     * @return array<int, array<string, mixed>>
     */
    private function buildRows(
        string $cakupan,
        array $komponen,
        array $logika,
        Collection $students,
        array $plugs,
        array $nilaiMap,
        array $revisiMap,
    ): array {
        return match ($cakupan) {
            'individu' => $this->buildIndividuRows($komponen, $logika, $students, $nilaiMap, $revisiMap),
            'kelompok' => $this->buildKelompokRows($komponen, $logika, $students, $plugs, $nilaiMap, $revisiMap),
            'plug' => $this->buildPlugRows($komponen, $logika, $students, $plugs, $nilaiMap, $revisiMap),
            default => [],
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $komponen
     * @param  array{normalisasi: string, pembulatan: int, kkm: float|null}  $logika
     * @param  Collection<int, array{id: int, nama: string, nim: int, kelompok: string|null, plug: string}>  $students
     * @param  array<string, array<string, mixed>>  $nilaiMap
     * @param  array<string, int>  $revisiMap
     * @return array<int, array<string, mixed>>
     */
    private function buildIndividuRows(array $komponen, array $logika, Collection $students, array $nilaiMap, array $revisiMap): array
    {
        return $students
            ->sort(fn (array $a, array $b): int => $this->bandingAlami($a['kelompok'], $b['kelompok'])
                ?: ((int) $a['nim'] <=> (int) $b['nim']))
            ->values()
            ->map(function (array $student) use ($komponen, $logika, $nilaiMap, $revisiMap): array {
                return $this->makeRow(
                    cakupan: 'individu',
                    key: (string) $student['id'],
                    label: $student['nama'],
                    sublabel: $student['nim'].($student['kelompok'] ? ' · '.$student['kelompok'] : ''),
                    memberCount: 1,
                    nim: $student['nim'],
                    nama: $student['nama'],
                    kelompok: $student['kelompok'],
                    plug: $student['plug'],
                    komponen: $komponen,
                    logika: $logika,
                    nilaiMap: $nilaiMap,
                    revisiMap: $revisiMap,
                );
            })
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $komponen
     * @param  array{normalisasi: string, pembulatan: int, kkm: float|null}  $logika
     * @param  Collection<int, array{id: int, nama: string, nim: int, kelompok: string|null, plug: string}>  $students
     * @param  array<int, string>  $plugs
     * @param  array<string, array<string, mixed>>  $nilaiMap
     * @param  array<string, int>  $revisiMap
     * @return array<int, array<string, mixed>>
     */
    private function buildKelompokRows(
        array $komponen,
        array $logika,
        Collection $students,
        array $plugs,
        array $nilaiMap,
        array $revisiMap,
    ): array {
        $rows = [];

        foreach ($plugs as $plug) {
            $anggota = $students->where('plug', $plug);
            $perKelompok = $anggota
                ->groupBy(fn (array $student): string => trim((string) ($student['kelompok'] ?? '')) ?: 'Tanpa kelompok');

            foreach ($perKelompok as $kelompok => $items) {
                $kelompok = (string) $kelompok;

                $rows[] = $this->makeRow(
                    cakupan: 'kelompok',
                    key: $plug.'::'.$kelompok,
                    label: $kelompok,
                    sublabel: 'Plug '.$plug,
                    memberCount: $items->count(),
                    nim: null,
                    nama: null,
                    kelompok: $kelompok,
                    plug: $plug,
                    komponen: $komponen,
                    logika: $logika,
                    nilaiMap: $nilaiMap,
                    revisiMap: $revisiMap,
                );
            }
        }

        usort($rows, fn (array $a, array $b): int => $this->bandingAlami($a['plug'], $b['plug'])
            ?: $this->bandingAlami($a['label'], $b['label']));

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $komponen
     * @param  array{normalisasi: string, pembulatan: int, kkm: float|null}  $logika
     * @param  Collection<int, array{id: int, nama: string, nim: int, kelompok: string|null, plug: string}>  $students
     * @param  array<int, string>  $plugs
     * @param  array<string, array<string, mixed>>  $nilaiMap
     * @param  array<string, int>  $revisiMap
     * @return array<int, array<string, mixed>>
     */
    private function buildPlugRows(
        array $komponen,
        array $logika,
        Collection $students,
        array $plugs,
        array $nilaiMap,
        array $revisiMap,
    ): array {
        return collect($plugs)
            ->map(fn (string $plug): array => $this->makeRow(
                cakupan: 'plug',
                key: $plug,
                label: 'Plug '.$plug,
                sublabel: $students->where('plug', $plug)->count().' mahasiswa',
                memberCount: $students->where('plug', $plug)->count(),
                nim: null,
                nama: null,
                kelompok: null,
                plug: $plug,
                komponen: $komponen,
                logika: $logika,
                nilaiMap: $nilaiMap,
                revisiMap: $revisiMap,
            ))
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $komponen
     * @param  array{normalisasi: string, pembulatan: int, kkm: float|null}  $logika
     * @param  array<string, array<string, mixed>>  $nilaiMap
     * @param  array<string, int>  $revisiMap
     * @return array<string, mixed>
     */
    private function makeRow(
        string $cakupan,
        string $key,
        string $label,
        string $sublabel,
        int $memberCount,
        int|string|null $nim,
        ?string $nama,
        ?string $kelompok,
        ?string $plug,
        array $komponen,
        array $logika,
        array $nilaiMap,
        array $revisiMap,
    ): array {
        $entitasKey = $cakupan.':'.$key;
        $nilai = $nilaiMap[$entitasKey] ?? [];
        $tampilan = [];
        $sort = [];

        foreach ($komponen as $item) {
            $value = $nilai[$item['key']] ?? null;
            $tampilan['komponen:'.$item['id']] = $this->tampilanKomponen($item, $value);
            $sort['komponen:'.$item['id']] = $this->sortValueKomponen($item, $value);
        }

        $tampilan += [
            'nim' => $nim === null ? '' : (string) $nim,
            'nama' => $nama ?? '',
            'kelompok' => $kelompok ?? '',
            'plug' => $plug ?? '',
            'anggota' => (string) $memberCount,
            'jumlah' => (string) $memberCount,
        ];

        $hasil = $this->hitungNilai($komponen, $nilai, $logika);

        return [
            'key' => $key,
            'cakupan' => $cakupan,
            'label' => $label,
            'sublabel' => $sublabel,
            'memberCount' => $memberCount,
            'nim' => $nim,
            'nama' => $nama,
            'kelompok' => $kelompok,
            'plug' => $plug,
            'nilai' => $nilai,
            'revisi' => (int) ($revisiMap[$entitasKey] ?? 0),
            'tampilan' => $tampilan,
            'sortValues' => $sort + [
                'nim' => $nim,
                'nama' => $nama,
                'kelompok' => $kelompok,
                'plug' => $plug,
                'anggota' => $memberCount,
                'jumlah' => $memberCount,
            ],
            'subtotal' => $hasil['nilai'],
            'lengkap' => $hasil['lengkap'],
            'status' => $this->statusPenilaian($hasil),
        ];
    }

    /**
     * @param  array<string, mixed>  $komponen
     */
    private function tampilanKomponen(array $komponen, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        if ($komponen['tipe'] === 'timer' && is_numeric($value)) {
            return $this->formatDurasi((float) $value);
        }

        if ($komponen['tipe'] === 'rentang') {
            $rentang = $this->parseRentang((string) $value);

            if ($rentang === null) {
                return (string) $value;
            }

            return $rentang['min'] === $rentang['max']
                ? (string) $rentang['min']
                : $rentang['min'].'–'.$rentang['max'];
        }

        return (string) $value;
    }

    /**
     * @param  array<string, mixed>  $komponen
     */
    private function sortValueKomponen(array $komponen, mixed $value): string|float|bool|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        return match ($komponen['tipe']) {
            'angka', 'timer' => is_numeric($value) ? (float) $value : null,
            'rentang' => ($rentang = $this->parseRentang((string) $value)) !== null
                ? ($rentang['min'] + $rentang['max']) / 2
                : null,
            'pilihan' => ($index = collect($komponen['opsi'] ?? [])
                ->search(fn (array $opsi): bool => $opsi['label'] === (string) $value)) !== false
                ? $index
                : (string) $value,
            default => (string) $value,
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $baris
     * @param  array<string, array<int, string>>  $filters
     * @return array<int, array<string, mixed>>
     */
    private function applyFilters(array $baris, array $filters, string $search): array
    {
        $search = mb_strtolower(trim($search));

        return collect($baris)->filter(function (array $row) use ($filters, $search): bool {
            foreach ($filters as $key => $values) {
                if (! is_array($values)) {
                    continue;
                }

                if (! in_array($row['tampilan'][$key] ?? '', $values, true)) {
                    return false;
                }
            }

            if ($search === '') {
                return true;
            }

            foreach ($row['tampilan'] as $value) {
                if (str_contains(mb_strtolower((string) $value), $search)) {
                    return true;
                }
            }

            $teks = mb_strtolower(implode(' ', [
                (string) ($row['nim'] ?? ''),
                (string) ($row['nama'] ?? ''),
                (string) ($row['kelompok'] ?? ''),
                (string) ($row['plug'] ?? ''),
            ]));

            return str_contains($teks, $search);
        })->values()->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $baris
     * @param  array<int, array{key: string, direction: string}>  $sorts
     * @return array<int, array<string, mixed>>
     */
    private function applySorts(string $cakupan, array $baris, array $sorts): array
    {
        if ($sorts === []) {
            $sorts = match ($cakupan) {
                'individu' => [
                    ['key' => 'kelompok', 'direction' => 'asc'],
                    ['key' => 'nim', 'direction' => 'asc'],
                ],
                'kelompok' => [
                    ['key' => 'plug', 'direction' => 'asc'],
                    ['key' => 'kelompok', 'direction' => 'asc'],
                ],
                default => [['key' => 'plug', 'direction' => 'asc']],
            };
        }

        $denganIndex = array_map(fn (array $row, int $index): array => $row + ['__index' => $index], $baris, array_keys($baris));

        usort($denganIndex, function (array $a, array $b) use ($sorts): int {
            foreach ($sorts as $sort) {
                $key = $sort['key'];
                $direction = $sort['direction'] === 'desc' ? -1 : 1;
                $nilaiA = $a['sortValues'][$key] ?? null;
                $nilaiB = $b['sortValues'][$key] ?? null;
                $kosongA = $nilaiA === null || $nilaiA === '';
                $kosongB = $nilaiB === null || $nilaiB === '';

                if ($kosongA || $kosongB) {
                    if ($kosongA && $kosongB) {
                        continue;
                    }

                    return $kosongA ? 1 : -1;
                }

                $hasil = $this->bandingNilai($nilaiA, $nilaiB);

                if ($hasil !== 0) {
                    return $hasil * $direction;
                }
            }

            return $a['__index'] <=> $b['__index'];
        });

        return array_map(function (array $row) {
            unset($row['__index']);

            return $row;
        }, $denganIndex);
    }

    private function bandingNilai(mixed $a, mixed $b): int
    {
        if (is_bool($a) && is_bool($b)) {
            return $a === $b ? 0 : ($a ? 1 : -1);
        }

        if (is_numeric($a) && is_numeric($b)) {
            return (float) $a <=> (float) $b;
        }

        return $this->bandingAlami((string) $a, (string) $b);
    }

    private function bandingAlami(?string $a, ?string $b): int
    {
        return strnatcasecmp((string) $a, (string) $b);
    }

    /**
     * @param  array<int, array<string, mixed>>  $baris
     * @param  array<int, array<string, mixed>>  $komponen
     * @return array<string, array<int, string>>
     */
    private function filterOptions(string $cakupan, array $baris, array $komponen): array
    {
        $keys = match ($cakupan) {
            'individu' => ['nim', 'nama', 'kelompok', 'plug'],
            'kelompok' => ['kelompok', 'plug', 'anggota'],
            default => ['plug', 'jumlah'],
        };

        $options = [];

        foreach ($keys as $key) {
            $options[$key] = $this->uniqueSorted(
                array_map(fn (array $row): string => (string) ($row['tampilan'][$key] ?? ''), $baris),
            );
        }

        foreach ($komponen as $item) {
            $options['komponen:'.$item['id']] = $this->uniqueSorted(
                array_map(fn (array $row): string => (string) ($row['tampilan']['komponen:'.$item['id']] ?? ''), $baris),
            );
        }

        return $options;
    }

    /**
     * @param  array<int, string>  $values
     * @return array<int, string>
     */
    private function uniqueSorted(array $values): array
    {
        $values = array_values(array_unique($values));
        sort($values, SORT_NATURAL | SORT_FLAG_CASE);

        return $values;
    }

    private function formatDurasi(float $detik): string
    {
        $total = max(0, (int) round($detik));
        $jam = intdiv($total, 3600);
        $menit = intdiv($total % 3600, 60);
        $sisa = $total % 60;

        return $jam > 0
            ? sprintf('%d:%02d:%02d', $jam, $menit, $sisa)
            : sprintf('%02d:%02d', $menit, $sisa);
    }

    /**
     * @param  array<int, array<string, mixed>>  $komponen
     * @param  array{normalisasi: string, pembulatan: int, kkm: float|null}  $logika
     * @return array<string, mixed>
     */
    private function serializeUjian(PraktikumUjian $ujian, array $komponen, array $logika): array
    {
        return [
            'id' => $ujian->id,
            'praktikum_id' => $ujian->praktikum_id,
            'nama' => $ujian->nama,
            'tipe' => $ujian->tipe,
            'plug' => $ujian->plug,
            'tanggal' => $ujian->tanggal?->format('Y-m-d'),
            'status' => $ujian->status,
            'komponen' => $komponen,
            'logika' => $logika,
            'created_at' => $ujian->created_at?->toISOString(),
            'updated_at' => $ujian->updated_at?->toISOString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function serializeRow(array $row): array
    {
        unset($row['cakupan'], $row['sortValues']);

        $row['nilai'] = (object) $row['nilai'];
        $row['tampilan'] = (object) $row['tampilan'];

        return $row;
    }

    /**
     * @param  array<string, mixed>  $komponen
     * @param  array{id: int, nama: string, nim: int, kelompok: string|null, plug: string}  $student
     */
    private function entitasUntukKomponen(array $komponen, array $student): string
    {
        return match ($komponen['cakupan']) {
            'kelompok' => $student['plug'].'::'.(trim((string) ($student['kelompok'] ?? '')) ?: 'Tanpa kelompok'),
            'plug' => $student['plug'],
            default => (string) $student['id'],
        };
    }
}

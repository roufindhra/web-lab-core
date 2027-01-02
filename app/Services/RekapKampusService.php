<?php

namespace App\Services;

use App\Models\Pengaturan;
use App\Models\Praktikum;
use App\Models\PraktikumEksporKampus;
use App\Models\PraktikumNilai;
use App\Models\PraktikumPertemuan;
use App\Models\PraktikumTugas;
use App\Models\PraktikumTugasKontribusi;
use App\Models\PraktikumTugasNilai;
use App\Models\PraktikumUjian;
use Illuminate\Support\Collection;

class RekapKampusService
{
    public const KATEGORI = ['case_based', 'project_based', 'tugas', 'kuis', 'ets', 'eas'];

    public const MODE_KOMPONEN = 'komponen';

    public const MODE_AGENDA = 'agenda';

    public const BOBOT_DEFAULT = [
        'case_based' => 10,
        'project_based' => 20,
        'tugas' => 20,
        'kuis' => 10,
        'ets' => 20,
        'eas' => 20,
    ];

    public const HURUF_DEFAULT = [
        ['min' => 80, 'huruf' => 'A'],
        ['min' => 75, 'huruf' => 'AB'],
        ['min' => 70, 'huruf' => 'B'],
        ['min' => 65, 'huruf' => 'BC'],
        ['min' => 60, 'huruf' => 'C'],
        ['min' => 50, 'huruf' => 'D'],
        ['min' => 0, 'huruf' => 'E'],
    ];

    private const TIPE_MAPPING = ['pertemuan', 'ujian', 'tugas'];

    public function __construct(private readonly UjianPenilaianService $penilaian) {}

    /**
     * @return array<string, float>
     */
    public function bobotPraktikum(Praktikum $praktikum): array
    {
        $config = $praktikum->eksporKampus()->first();
        $bobot = is_array($config?->bobot) ? $config->bobot : [];

        return $this->normalisasiBobot($bobot);
    }

    public function modePraktikum(Praktikum $praktikum): string
    {
        $config = $praktikum->eksporKampus()->first();

        return $config?->mode === self::MODE_AGENDA
            ? self::MODE_AGENDA
            : self::MODE_KOMPONEN;
    }

    /**
     * @return array<int, array{tipe: string, id: int, kategori: string, bobot: float, urutan: int}>
     */
    public function mappingPraktikum(Praktikum $praktikum): array
    {
        $config = $praktikum->eksporKampus()->first();

        return $this->normalisasiMapping(
            is_array($config?->mapping) ? $config->mapping : [],
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function agendaPraktikum(Praktikum $praktikum): array
    {
        $cards = [];

        $pertemuanList = $praktikum->pertemuan()
            ->with('materi:id,materi_nama')
            ->orderBy('nomor')
            ->get();

        foreach ($pertemuanList as $pertemuan) {
            /** @var PraktikumPertemuan $pertemuan */
            $parameter = collect($pertemuan->parameter ?? []);
            $kategori = $parameter
                ->pluck('kategoriResmi')
                ->filter(fn (mixed $item): bool => in_array($item, self::KATEGORI, true))
                ->unique()
                ->values();

            $cards[] = [
                'key' => 'pertemuan:'.$pertemuan->id,
                'tipe' => 'pertemuan',
                'id' => $pertemuan->id,
                'kode' => 'M:'.$pertemuan->nomor,
                'label' => $pertemuan->materi?->materi_nama ?? 'Pertemuan '.$pertemuan->nomor,
                'bobot' => (float) $pertemuan->bobot,
                'kategori_saran' => $kategori->count() === 1 ? $kategori->first() : null,
                'jumlah_item' => $parameter->count(),
                'plug' => null,
            ];
        }

        $ujianList = $praktikum->ujian()->orderBy('created_at')->get();

        foreach ($ujianList as $ujian) {
            /** @var PraktikumUjian $ujian */
            $komponen = $this->penilaian->normalisasiKomponen($ujian->komponen ?? []);
            $kategori = collect($komponen)
                ->pluck('kategoriResmi')
                ->filter(fn (mixed $item): bool => in_array($item, self::KATEGORI, true))
                ->unique()
                ->values();

            $cards[] = [
                'key' => 'ujian:'.$ujian->id,
                'tipe' => 'ujian',
                'id' => $ujian->id,
                'kode' => strtoupper($ujian->tipe),
                'label' => $ujian->nama,
                'bobot' => (float) collect($komponen)->sum('bobot'),
                'kategori_saran' => $kategori->count() === 1 ? $kategori->first() : null,
                'jumlah_item' => count($komponen),
                'plug' => $ujian->plug,
            ];
        }

        $tugasList = $praktikum->tugas()
            ->where('mode_penilaian', 'nilai')
            ->orderBy('created_at')
            ->get();

        foreach ($tugasList as $tugas) {
            /** @var PraktikumTugas $tugas */
            $parameter = collect($tugas->parameter ?? [])
                ->filter(fn (mixed $item): bool => is_array($item))
                ->values();
            $kategori = $parameter
                ->pluck('kategoriResmi')
                ->filter(fn (mixed $item): bool => in_array($item, self::KATEGORI, true))
                ->unique()
                ->values();

            $cards[] = [
                'key' => 'tugas:'.$tugas->id,
                'tipe' => 'tugas',
                'id' => $tugas->id,
                'kode' => 'T:'.$tugas->id,
                'label' => $tugas->nama,
                'bobot' => (float) $parameter->sum(fn (array $item): float => (float) ($item['bobot'] ?? 0)),
                'kategori_saran' => $kategori->count() === 1 ? $kategori->first() : null,
                'jumlah_item' => $parameter->count(),
                'plug' => $tugas->plug,
            ];
        }

        return $cards;
    }

    /**
     * @param  array<string, mixed>  $bobot
     * @return array<string, float>
     */
    public function normalisasiBobot(array $bobot): array
    {
        $hasil = [];

        foreach (self::KATEGORI as $kategori) {
            $hasil[$kategori] = max(0, min(100, (float) ($bobot[$kategori] ?? self::BOBOT_DEFAULT[$kategori])));
        }

        return $hasil;
    }

    /**
     * @param  array<int, array<string, mixed>>  $mapping
     * @return array<int, array{tipe: string, id: int, kategori: string, bobot: float, urutan: int}>
     */
    public function normalisasiMapping(array $mapping): array
    {
        $terlihat = [];

        return collect($mapping)
            ->filter(fn (mixed $item): bool => is_array($item))
            ->map(function (array $item): ?array {
                $tipe = in_array($item['tipe'] ?? null, self::TIPE_MAPPING, true)
                    ? (string) $item['tipe']
                    : null;
                $id = (int) ($item['id'] ?? 0);
                $kategori = in_array($item['kategori'] ?? null, self::KATEGORI, true)
                    ? (string) $item['kategori']
                    : null;

                if ($tipe === null || $id <= 0 || $kategori === null) {
                    return null;
                }

                return [
                    'tipe' => $tipe,
                    'id' => $id,
                    'kategori' => $kategori,
                    'bobot' => max(0, min(100, (float) ($item['bobot'] ?? 1))),
                    'urutan' => max(0, (int) ($item['urutan'] ?? 0)),
                ];
            })
            ->filter()
            ->filter(function (array $item) use (&$terlihat): bool {
                $key = $item['tipe'].':'.$item['id'];

                if (isset($terlihat[$key])) {
                    return false;
                }

                $terlihat[$key] = true;

                return true;
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $bobot
     * @param  array<int, array<string, mixed>>  $mapping
     * @return array{mode: string, bobot: array<string, float>, mapping: array<int, array{tipe: string, id: int, kategori: string, bobot: float, urutan: int}>}
     */
    public function simpanPengaturan(
        Praktikum $praktikum,
        string $mode,
        array $bobot,
        array $mapping,
    ): array {
        $normalBobot = $this->normalisasiBobot($bobot);
        $normalMapping = $this->normalisasiMapping($mapping);
        $mode = $mode === self::MODE_AGENDA ? self::MODE_AGENDA : self::MODE_KOMPONEN;

        PraktikumEksporKampus::updateOrCreate(
            ['praktikum_id' => $praktikum->id],
            [
                'bobot' => $normalBobot,
                'mode' => $mode,
                'mapping' => $normalMapping,
            ],
        );

        return [
            'mode' => $mode,
            'bobot' => $normalBobot,
            'mapping' => $normalMapping,
        ];
    }

    /**
     * @param  array<string, mixed>  $bobot
     * @return array<string, float>
     */
    public function simpanBobotPraktikum(Praktikum $praktikum, array $bobot): array
    {
        $hasil = $this->simpanPengaturan(
            $praktikum,
            $this->modePraktikum($praktikum),
            $bobot,
            $this->mappingPraktikum($praktikum),
        );

        return $hasil['bobot'];
    }

    /**
     * @return array<int, array{min: float, huruf: string}>
     */
    public function hurufMutu(): array
    {
        $nilai = Pengaturan::query()->where('kunci', 'huruf_mutu')->first()?->nilai;
        $daftar = is_array($nilai) ? $nilai : self::HURUF_DEFAULT;

        return collect($daftar)
            ->filter(fn ($item): bool => is_array($item)
                && is_numeric($item['min'] ?? null)
                && is_string($item['huruf'] ?? null))
            ->map(fn (array $item): array => [
                'min' => (float) $item['min'],
                'huruf' => (string) $item['huruf'],
            ])
            ->sortByDesc('min')
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{min: float, huruf: string}>  $daftar
     * @return array<int, array{min: float, huruf: string}>
     */
    public function simpanHurufMutu(array $daftar): array
    {
        $normal = collect($daftar)
            ->map(fn (array $item): array => [
                'min' => max(0, min(100, (float) $item['min'])),
                'huruf' => trim((string) $item['huruf']),
            ])
            ->sortByDesc('min')
            ->values()
            ->all();

        Pengaturan::updateOrCreate(
            ['kunci' => 'huruf_mutu'],
            ['nilai' => $normal],
        );

        return $normal;
    }

    /**
     * @return array{mahasiswa: array<int, array<string, mixed>>, bobot: array<string, float>, huruf_mutu: array<int, array{min: float, huruf: string}>}
     */
    public function rekap(Praktikum $praktikum): array
    {
        return $this->rekapDenganAturan(
            $praktikum,
            $this->modePraktikum($praktikum),
            $this->bobotPraktikum($praktikum),
            $this->mappingPraktikum($praktikum),
            $this->hurufMutu(),
        );
    }

    /**
     * Hitung rekap memakai aturan yang diberikan tanpa mengubah data tersimpan.
     *
     * @param  array<string, mixed>  $bobot
     * @param  array<int, array<string, mixed>>  $mapping
     * @param  array<int, array{min: float, huruf: string}>|null  $hurufMutu
     * @return array{mahasiswa: array<int, array<string, mixed>>, bobot: array<string, float>, huruf_mutu: array<int, array{min: float, huruf: string}>}
     */
    public function rekapDenganAturan(
        Praktikum $praktikum,
        string $mode,
        array $bobot,
        array $mapping,
        ?array $hurufMutu = null,
    ): array {
        $students = $this->penilaian->mahasiswaUntuk($praktikum);
        $bobot = $this->normalisasiBobot($bobot);
        $mapping = $this->normalisasiMapping($mapping);
        $hurufMutu ??= $this->hurufMutu();
        usort($hurufMutu, fn (array $a, array $b): int => $b['min'] <=> $a['min']);

        $skor = [];

        foreach ($students as $student) {
            $skor[$student['id']] = [];
        }

        if ($mode === self::MODE_AGENDA) {
            $this->kumpulkanSkorAgenda($praktikum, $students, $skor, $mapping);
        } else {
            $this->kumpulkanSkorUjian($praktikum, $students, $skor);
            $this->kumpulkanSkorPertemuan($praktikum, $students, $skor);
            $this->kumpulkanSkorTugas($praktikum, $students, $skor);
        }

        return $this->susunMahasiswa($students, $skor, $bobot, $hurufMutu);
    }

    /**
     * Susun ringkasan distribusi nilai dari hasil rekap.
     *
     * @param  array{mahasiswa: array<int, array<string, mixed>>, bobot: array<string, float>, huruf_mutu: array<int, array{min: float, huruf: string}>}  $rekap
     * @return array<string, mixed>
     */
    public function distribusi(array $rekap): array
    {
        $mahasiswa = $rekap['mahasiswa'];
        $total = count($mahasiswa);
        $nilai = collect($mahasiswa)
            ->pluck('nilai_akhir')
            ->filter(fn (mixed $value): bool => $value !== null)
            ->map(fn (mixed $value): float => (float) $value)
            ->values();
        $dinilai = $nilai->count();
        $belum = $total - $dinilai;

        $urutan = $nilai->sort()->values();
        $median = null;
        if ($dinilai > 0) {
            $tengah = intdiv($dinilai, 2);
            $median = $dinilai % 2 === 1
                ? (float) $urutan[$tengah]
                : round(((float) $urutan[$tengah - 1] + (float) $urutan[$tengah]) / 2, 2);
        }

        $hurufMutu = collect($rekap['huruf_mutu'])->sortByDesc('min')->values();

        $distribusiHuruf = $hurufMutu->map(function (array $item) use ($mahasiswa, $dinilai): array {
            $jumlah = collect($mahasiswa)->where('huruf', $item['huruf'])->count();

            return [
                'huruf' => $item['huruf'],
                'min' => (float) $item['min'],
                'jumlah' => $jumlah,
                'persentase' => $dinilai > 0 ? round($jumlah / $dinilai * 100, 2) : 0.0,
            ];
        })->values()->all();

        $bins = [];
        for ($i = 0; $i < 10; $i++) {
            $bins[$i] = [
                'label' => $i === 9 ? '90–100' : ($i * 10).'–<'.(($i + 1) * 10),
                'min' => $i * 10,
                'max' => $i === 9 ? 100 : ($i + 1) * 10,
                'jumlah' => 0,
            ];
        }

        foreach ($nilai as $angka) {
            $index = $angka >= 100 ? 9 : max(0, min(9, (int) floor($angka / 10)));
            $bins[$index]['jumlah']++;
        }

        return [
            'total_mahasiswa' => $total,
            'dinilai' => $dinilai,
            'belum_dinilai' => $belum,
            'rata_rata' => $dinilai > 0 ? round((float) $nilai->avg(), 2) : null,
            'median' => $median,
            'nilai_min' => $dinilai > 0 ? (float) $nilai->min() : null,
            'nilai_maks' => $dinilai > 0 ? (float) $nilai->max() : null,
            'distribusi_huruf' => $distribusiHuruf,
            'histogram' => array_values($bins),
        ];
    }

    /**
     * @param  Collection<int, array{id: int, nama: string, nim: int, kelompok: string|null, plug: string}>  $students
     * @param  array<int, array<string, array{total: float, bobot: float}>>  $skor
     * @param  array<string, float>  $bobot
     * @param  array<int, array{min: float, huruf: string}>  $hurufMutu
     * @return array{mahasiswa: array<int, array<string, mixed>>, bobot: array<string, float>, huruf_mutu: array<int, array{min: float, huruf: string}>}
     */
    private function susunMahasiswa(
        Collection $students,
        array $skor,
        array $bobot,
        array $hurufMutu,
    ): array {
        $mahasiswa = [];

        foreach ($students as $student) {
            $kategori = [];
            $totalBobot = 0.0;
            $totalNilai = 0.0;

            foreach (self::KATEGORI as $nama) {
                $data = $skor[$student['id']][$nama] ?? ['total' => 0.0, 'bobot' => 0.0];
                $nilai = $data['bobot'] > 0
                    ? round($data['total'] / $data['bobot'], 2)
                    : null;
                $kategori[$nama] = $nilai;

                if ($nilai !== null && $bobot[$nama] > 0) {
                    $totalNilai += $nilai * $bobot[$nama];
                    $totalBobot += $bobot[$nama];
                }
            }

            $nilaiAkhir = $totalBobot > 0
                ? round($totalNilai / $totalBobot, 2)
                : null;

            $mahasiswa[] = [
                'id' => $student['id'],
                'nim' => $student['nim'],
                'nama' => $student['nama'],
                'kelompok' => $student['kelompok'],
                'plug' => $student['plug'],
                'kategori' => $kategori,
                'nilai_akhir' => $nilaiAkhir,
                'huruf' => $this->hurufUntuk($nilaiAkhir, $hurufMutu),
            ];
        }

        usort($mahasiswa, fn (array $a, array $b): int => ((int) $a['nim']) <=> ((int) $b['nim']));

        return [
            'mahasiswa' => $mahasiswa,
            'bobot' => $bobot,
            'huruf_mutu' => $hurufMutu,
        ];
    }

    /**
     * @param  Collection<int, array{id: int, nama: string, nim: int, kelompok: string|null, plug: string}>  $students
     * @param  array<int, array<string, array{total: float, bobot: float}>>  $skor
     */
    private function kumpulkanSkorAgenda(
        Praktikum $praktikum,
        Collection $students,
        array &$skor,
        array $mapping,
    ): void {
        if ($mapping === []) {
            return;
        }

        $pertemuanList = $praktikum->pertemuan()->get()->keyBy('id');
        $ujianList = $praktikum->ujian()->get()->keyBy('id');
        $tugasList = $praktikum->tugas()
            ->where('mode_penilaian', 'nilai')
            ->get()
            ->keyBy('id');
        $nilaiPertemuan = PraktikumNilai::query()
            ->whereIn('pertemuan_id', $pertemuanList->keys())
            ->get()
            ->groupBy('mahasiswa_id');
        $nilaiTugas = PraktikumTugasNilai::query()
            ->whereIn('tugas_id', $tugasList->keys())
            ->get()
            ->groupBy('tugas_id');
        $kontribusiTugas = PraktikumTugasKontribusi::query()
            ->whereIn('tugas_id', $tugasList->keys())
            ->get()
            ->groupBy('tugas_id');
        $cacheUjian = [];

        foreach ($mapping as $item) {
            $bobotCard = (float) $item['bobot'];

            if ($bobotCard <= 0) {
                continue;
            }

            if ($item['tipe'] === 'pertemuan') {
                $pertemuan = $pertemuanList->get($item['id']);

                if (! $pertemuan instanceof PraktikumPertemuan) {
                    continue;
                }

                foreach ($students as $student) {
                    $nilai = $this->nilaiPertemuan(
                        $pertemuan,
                        $nilaiPertemuan->get($student['id']),
                    );

                    if ($nilai === null) {
                        continue;
                    }

                    $this->tambahSkor($skor, $student['id'], $item['kategori'], $nilai, $bobotCard);
                }

                continue;
            }

            if ($item['tipe'] === 'ujian') {
                $ujian = $ujianList->get($item['id']);

                if (! $ujian instanceof PraktikumUjian) {
                    continue;
                }

                if (! isset($cacheUjian[$ujian->id])) {
                    $cacheUjian[$ujian->id] = [
                        'komponen' => $this->penilaian->normalisasiKomponen($ujian->komponen ?? []),
                        'logika' => $this->penilaian->normalisasiLogika($ujian->logika ?? []),
                        'nilai' => $this->penilaian->nilaiMahasiswa($praktikum, $ujian),
                    ];
                }

                $cache = $cacheUjian[$ujian->id];

                foreach ($students as $student) {
                    $nilaiMentah = $cache['nilai'][$student['id']] ?? null;

                    if ($nilaiMentah === null) {
                        continue;
                    }

                    $nilai = $this->nilaiUjian($cache['komponen'], $cache['logika'], $nilaiMentah);

                    if ($nilai === null) {
                        continue;
                    }

                    $this->tambahSkor($skor, $student['id'], $item['kategori'], $nilai, $bobotCard);
                }

                continue;
            }

            $tugas = $tugasList->get($item['id']);

            if (! $tugas instanceof PraktikumTugas) {
                continue;
            }

            $barisTugas = $nilaiTugas->get($tugas->id)?->keyBy('mahasiswa_id');
            $bobotKontribusi = $kontribusiTugas->get($tugas->id)?->keyBy('mahasiswa_id');

            foreach ($students as $student) {
                $row = $barisTugas?->get($student['id']);
                $nilai = $this->nilaiTugas($tugas, $row?->nilai);

                if ($nilai === null) {
                    continue;
                }

                $nilai *= $this->faktorKontribusi(
                    $tugas,
                    $bobotKontribusi?->get($student['id'])?->bobot,
                );

                $this->tambahSkor($skor, $student['id'], $item['kategori'], $nilai, $bobotCard);
            }
        }
    }

    /**
     * @param  Collection<int, PraktikumNilai>|null  $nilaiRows
     */
    private function nilaiPertemuan(PraktikumPertemuan $pertemuan, ?Collection $nilaiRows): ?float
    {
        $row = $nilaiRows?->firstWhere('pertemuan_id', $pertemuan->id);
        $nilai = is_array($row?->nilai) ? $row->nilai : [];
        $parameter = collect($pertemuan->parameter ?? []);

        $total = 0.0;
        $bobot = 0.0;

        foreach ($parameter as $item) {
            if (! is_array($item) || ! is_numeric($item['bobot'] ?? null)) {
                continue;
            }

            $bobotItem = (float) $item['bobot'];
            $mentah = $nilai[$item['nama'] ?? ''] ?? null;

            if ($bobotItem <= 0 || ! is_numeric($mentah)) {
                continue;
            }

            $total += max(0.0, min(100.0, (float) $mentah)) * $bobotItem;
            $bobot += $bobotItem;
        }

        if ($bobot > 0) {
            return $total / $bobot;
        }

        $nilaiNumerik = collect($nilai)->filter(fn (mixed $item): bool => is_numeric($item));

        return $nilaiNumerik->isEmpty()
            ? null
            : $nilaiNumerik->sum(fn (mixed $item): float => max(0.0, min(100.0, (float) $item))) / $nilaiNumerik->count();
    }

    /**
     * @param  array<int, array<string, mixed>>  $komponen
     * @param  array{normalisasi: string, pembulatan: int, kkm: float|null}  $logika
     * @param  array<string, mixed>  $nilai
     */
    private function nilaiUjian(array $komponen, array $logika, array $nilai): ?float
    {
        $total = 0.0;
        $bobot = 0.0;

        foreach ($komponen as $item) {
            if (! in_array($item['tipe'], UjianPenilaianService::TIPE_BERBOBOT, true) || $item['bobot'] <= 0) {
                continue;
            }

            $mentah = $nilai[$item['key']] ?? null;

            if ($mentah === null || $mentah === '') {
                continue;
            }

            $skor = $this->penilaian->skorKomponen($item, $mentah);

            if ($skor === null) {
                continue;
            }

            $total += $skor * $item['bobot'];
            $bobot += $item['bobot'];
        }

        if ($bobot <= 0) {
            return null;
        }

        $faktor = 10 ** $logika['pembulatan'];

        return round($total / $bobot * $faktor) / $faktor;
    }

    /**
     * @param  array<int, array<string, array{total: float, bobot: float}>>  $skor
     */
    private function tambahSkor(
        array &$skor,
        int $mahasiswaId,
        string $kategori,
        float $nilai,
        float $bobot,
    ): void {
        $skor[$mahasiswaId][$kategori] ??= ['total' => 0.0, 'bobot' => 0.0];
        $skor[$mahasiswaId][$kategori]['total'] += $nilai * $bobot;
        $skor[$mahasiswaId][$kategori]['bobot'] += $bobot;
    }

    /**
     * @param  Collection<int, array{id: int, nama: string, nim: int, kelompok: string|null, plug: string}>  $students
     * @param  array<int, array<string, array{total: float, bobot: float}>>  $skor
     */
    private function kumpulkanSkorUjian(Praktikum $praktikum, $students, array &$skor): void
    {
        $daftarUjian = $praktikum->ujian()->get();

        foreach ($daftarUjian as $ujian) {
            /** @var PraktikumUjian $ujian */
            $komponen = $this->penilaian->normalisasiKomponen($ujian->komponen ?? []);
            $nilai = $this->penilaian->nilaiMahasiswa($praktikum, $ujian);

            foreach ($komponen as $item) {
                $kategori = $item['kategoriResmi'] ?? null;
                if ($kategori === null || $item['bobot'] <= 0) {
                    continue;
                }

                foreach ($nilai as $mahasiswaId => $perKomponen) {
                    $raw = $perKomponen[$item['key']] ?? null;
                    if ($raw === null || $raw === '') {
                        continue;
                    }

                    $nilaiKomponen = $this->penilaian->skorKomponen($item, $raw);
                    if ($nilaiKomponen === null) {
                        continue;
                    }

                    $skor[$mahasiswaId][$kategori] ??= ['total' => 0.0, 'bobot' => 0.0];
                    $skor[$mahasiswaId][$kategori]['total'] += $nilaiKomponen * $item['bobot'];
                    $skor[$mahasiswaId][$kategori]['bobot'] += $item['bobot'];
                }
            }
        }

        // Pastikan mahasiswa yang tidak masuk plug ujian tetap punya bucket kosong.
        foreach ($students as $student) {
            foreach (self::KATEGORI as $kategori) {
                $skor[$student['id']][$kategori] ??= ['total' => 0.0, 'bobot' => 0.0];
            }
        }
    }

    /**
     * @param  Collection<int, array{id: int, nama: string, nim: int, kelompok: string|null, plug: string}>  $students
     * @param  array<int, array<string, array{total: float, bobot: float}>>  $skor
     */
    private function kumpulkanSkorPertemuan(Praktikum $praktikum, $students, array &$skor): void
    {
        $pertemuanList = $praktikum->pertemuan()->get();
        $nilaiRows = PraktikumNilai::query()
            ->whereIn('pertemuan_id', $pertemuanList->pluck('id'))
            ->get()
            ->groupBy('mahasiswa_id');

        foreach ($pertemuanList as $pertemuan) {
            $parameter = collect($pertemuan->parameter ?? []);

            foreach ($parameter as $item) {
                $kategori = $item['kategoriResmi'] ?? null;
                if ($kategori === null || ! is_numeric($item['bobot'] ?? null)) {
                    continue;
                }

                $bobotSumber = (float) $pertemuan->bobot * (float) $item['bobot'];
                if ($bobotSumber <= 0) {
                    continue;
                }

                foreach ($students as $student) {
                    $row = $nilaiRows->get($student['id'])?->firstWhere('pertemuan_id', $pertemuan->id);
                    $raw = $row?->nilai[$item['nama']] ?? null;

                    if (! is_numeric($raw)) {
                        continue;
                    }

                    $nilai = max(0.0, min(100.0, (float) $raw));
                    $skor[$student['id']][$kategori] ??= ['total' => 0.0, 'bobot' => 0.0];
                    $skor[$student['id']][$kategori]['total'] += $nilai * $bobotSumber;
                    $skor[$student['id']][$kategori]['bobot'] += $bobotSumber;
                }
            }
        }
    }

    private function nilaiTugas(PraktikumTugas $tugas, mixed $nilaiMentah): ?float
    {
        $nilai = is_array($nilaiMentah) ? $nilaiMentah : [];
        $total = 0.0;
        $bobot = 0.0;

        foreach ($tugas->parameter ?? [] as $item) {
            if (! is_array($item) || ! is_numeric($item['bobot'] ?? null)) {
                continue;
            }

            $bobotItem = (float) $item['bobot'];
            $raw = $nilai[(string) ($item['nama'] ?? '')] ?? null;

            if ($bobotItem <= 0 || ! is_numeric($raw)) {
                continue;
            }

            $total += max(0.0, min(100.0, (float) $raw)) * $bobotItem;
            $bobot += $bobotItem;
        }

        return $bobot > 0 ? $total / $bobot : null;
    }

    /**
     * @param  Collection<int, array{id: int, nama: string, nim: int, kelompok: string|null, plug: string}>  $students
     * @param  array<int, array<string, array{total: float, bobot: float}>>  $skor
     */
    private function kumpulkanSkorTugas(Praktikum $praktikum, $students, array &$skor): void
    {
        $daftarTugas = $praktikum->tugas()
            ->where('mode_penilaian', 'nilai')
            ->get();

        if ($daftarTugas->isEmpty()) {
            return;
        }

        $nilaiRows = PraktikumTugasNilai::query()
            ->whereIn('tugas_id', $daftarTugas->pluck('id'))
            ->get()
            ->groupBy('tugas_id');
        $kontribusiRows = PraktikumTugasKontribusi::query()
            ->whereIn('tugas_id', $daftarTugas->pluck('id'))
            ->get()
            ->groupBy('tugas_id');

        foreach ($daftarTugas as $tugas) {
            /** @var PraktikumTugas $tugas */
            $parameter = collect($tugas->parameter ?? []);
            $barisTugas = $nilaiRows->get($tugas->id)?->keyBy('mahasiswa_id');
            $bobotKontribusi = $kontribusiRows->get($tugas->id)?->keyBy('mahasiswa_id');

            foreach ($students as $student) {
                $row = $barisTugas?->get($student['id']);
                $faktor = $this->faktorKontribusi(
                    $tugas,
                    $bobotKontribusi?->get($student['id'])?->bobot,
                );

                foreach ($parameter as $item) {
                    if (! is_array($item) || ! isset($item['nama'])) {
                        continue;
                    }

                    $kategori = $item['kategoriResmi'] ?? null;
                    if (! in_array($kategori, self::KATEGORI, true)) {
                        continue;
                    }

                    $bobotItem = (float) ($item['bobot'] ?? 0);
                    if ($bobotItem <= 0) {
                        continue;
                    }

                    $raw = is_array($row?->nilai) ? ($row->nilai[$item['nama']] ?? null) : null;

                    if (! is_numeric($raw)) {
                        continue;
                    }

                    $nilai = max(0.0, min(100.0, (float) $raw)) * $faktor;
                    $skor[$student['id']][$kategori] ??= ['total' => 0.0, 'bobot' => 0.0];
                    $skor[$student['id']][$kategori]['total'] += $nilai * $bobotItem;
                    $skor[$student['id']][$kategori]['bobot'] += $bobotItem;
                }
            }
        }
    }

    private function faktorKontribusi(PraktikumTugas $tugas, mixed $bobot): float
    {
        if ($tugas->cakupan !== 'kelompok'
            || $tugas->mode_penilaian !== 'nilai'
            || ! $tugas->pakai_bobot_kontribusi) {
            return 1.0;
        }

        $nilai = is_numeric($bobot) ? (float) $bobot : 100.0;

        return max(0.0, min(100.0, $nilai)) / 100;
    }

    /**
     * @param  array<int, array{min: float, huruf: string}>  $hurufMutu
     */
    private function hurufUntuk(?float $nilai, array $hurufMutu): ?string
    {
        if ($nilai === null) {
            return null;
        }

        foreach ($hurufMutu as $item) {
            if ($nilai >= $item['min']) {
                return $item['huruf'];
            }
        }

        return null;
    }
}

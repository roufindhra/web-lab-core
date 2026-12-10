<?php

namespace App\Services;

use App\Models\Pengaturan;
use App\Models\Praktikum;
use App\Models\PraktikumEksporKampus;
use App\Models\PraktikumNilai;
use App\Models\PraktikumUjian;
use Illuminate\Support\Collection;

class RekapKampusService
{
    public const KATEGORI = ['case_based', 'project_based', 'tugas', 'kuis', 'ets', 'eas'];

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
     * @param  array<string, mixed>  $bobot
     * @return array<string, float>
     */
    public function simpanBobotPraktikum(Praktikum $praktikum, array $bobot): array
    {
        $normal = $this->normalisasiBobot($bobot);

        PraktikumEksporKampus::updateOrCreate(
            ['praktikum_id' => $praktikum->id],
            ['bobot' => $normal],
        );

        return $normal;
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
        $students = $this->penilaian->mahasiswaUntuk($praktikum);
        $bobot = $this->bobotPraktikum($praktikum);
        $hurufMutu = $this->hurufMutu();

        $skor = [];

        foreach ($students as $student) {
            $skor[$student['id']] = [];
        }

        $this->kumpulkanSkorUjian($praktikum, $students, $skor);
        $this->kumpulkanSkorPertemuan($praktikum, $students, $skor);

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

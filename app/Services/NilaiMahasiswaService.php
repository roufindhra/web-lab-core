<?php

namespace App\Services;

use App\Models\Mahasiswa;
use App\Models\Praktikum;
use App\Models\PraktikumNilai;
use App\Models\PraktikumPertemuan;
use App\Models\PraktikumTugas;
use App\Models\PraktikumTugasKontribusi;
use App\Models\PraktikumTugasNilai;
use App\Models\PraktikumUjian;
use App\Models\PraktikumUjianNilai;
use Illuminate\Support\Collection;

class NilaiMahasiswaService
{
    public function __construct(private readonly UjianPenilaianService $penilaian) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function daftarPraktikum(Mahasiswa $mahasiswa): array
    {
        $slugs = array_values(array_filter(
            (array) ($mahasiswa->praktikum ?? []),
            fn (mixed $slug): bool => is_string($slug) && $slug !== '',
        ));

        if ($slugs === []) {
            return [];
        }

        return Praktikum::query()
            ->whereIn('praktikum_slug', $slugs)
            ->orderBy('praktikum_label')
            ->get()
            ->map(function (Praktikum $praktikum) use ($mahasiswa): array {
                $detail = $this->detail($praktikum, $mahasiswa);

                return [
                    'praktikum' => $this->serializePraktikum($praktikum),
                    'plug' => $detail['plug'],
                    'kelompok' => $detail['kelompok'],
                    'nilai_terbaru' => $this->nilaiTerbaru($detail),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Praktikum $praktikum, Mahasiswa $mahasiswa): array
    {
        $slug = $praktikum->praktikum_slug;
        $plug = (string) (($mahasiswa->praktikum_plug ?? [])[$slug] ?? '');
        $kelompok = ($mahasiswa->praktikum_kelompok ?? [])[$slug] ?? null;

        return [
            'praktikum' => $this->serializePraktikum($praktikum),
            'plug' => $plug,
            'kelompok' => $kelompok,
            'pertemuan' => $this->pertemuan($praktikum, $mahasiswa),
            'tugas' => $this->tugas($praktikum, $mahasiswa, $plug, $kelompok),
            'ujian' => $this->ujian($praktikum, $mahasiswa, $plug, $kelompok),
        ];
    }

    /**
     * @return array{id: int, label: string, slug: string, semester: string}
     */
    private function serializePraktikum(Praktikum $praktikum): array
    {
        return [
            'id' => $praktikum->id,
            'label' => $praktikum->praktikum_label,
            'slug' => $praktikum->praktikum_slug,
            'semester' => $praktikum->semester,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function pertemuan(Praktikum $praktikum, Mahasiswa $mahasiswa): array
    {
        $daftar = $praktikum->pertemuan()
            ->with('materi:id,praktikum_id,materi_id,materi_nama')
            ->orderBy('nomor')
            ->get();

        /** @var Collection<int, PraktikumNilai> $nilaiMap */
        $nilaiMap = PraktikumNilai::query()
            ->where('mahasiswa_id', $mahasiswa->id)
            ->whereIn('pertemuan_id', $daftar->pluck('id'))
            ->get()
            ->keyBy('pertemuan_id');

        return $daftar->map(function (PraktikumPertemuan $pertemuan) use ($nilaiMap): array {
            $batas = ($pertemuan->tanggal_selesai ?? $pertemuan->tanggal_mulai)
                ->copy()
                ->addWeek()
                ->startOfDay();
            $tersedia = now()->startOfDay()->greaterThanOrEqualTo($batas);

            $nilai = $tersedia
                ? ($nilaiMap->get($pertemuan->id)?->nilai ?? [])
                : [];
            $parameter = $tersedia ? $this->parameter($pertemuan, $nilai) : [];

            return [
                'id' => $pertemuan->id,
                'nomor' => $pertemuan->nomor,
                'materi' => $pertemuan->materi?->materi_nama ?? '',
                'tanggal_mulai' => $pertemuan->tanggal_mulai->format('Y-m-d'),
                'tanggal_selesai' => $pertemuan->tanggal_selesai?->format('Y-m-d'),
                'tersedia' => $tersedia,
                'tersedia_pada' => $batas->format('Y-m-d'),
                'total' => $tersedia ? $this->totalParameter($parameter) : null,
                'parameter' => $parameter,
            ];
        })->values()->all();
    }

    /**
     * @param  array<string, mixed>  $nilai
     * @return array<int, array{nama: string, bobot: float, nilai: float|null}>
     */
    private function parameter(PraktikumPertemuan $pertemuan, array $nilai): array
    {
        return collect($pertemuan->parameter ?? [])
            ->filter(fn (mixed $item): bool => is_array($item) && isset($item['nama']))
            ->map(function (array $item) use ($nilai): array {
                $mentah = $nilai[$item['nama']] ?? null;

                return [
                    'nama' => (string) $item['nama'],
                    'bobot' => (float) ($item['bobot'] ?? 0),
                    'nilai' => is_numeric($mentah) ? (float) $mentah : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{nama: string, bobot: float, nilai: float|null}>  $parameter
     */
    private function totalParameter(array $parameter): ?float
    {
        $jumlahTerbobot = 0.0;
        $jumlahBobot = 0.0;

        foreach ($parameter as $item) {
            if ($item['nilai'] === null || $item['bobot'] <= 0) {
                continue;
            }

            $jumlahTerbobot += $item['nilai'] * $item['bobot'];
            $jumlahBobot += $item['bobot'];
        }

        return $jumlahBobot > 0
            ? round($jumlahTerbobot / $jumlahBobot, 2)
            : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tugas(Praktikum $praktikum, Mahasiswa $mahasiswa, string $plug, ?string $kelompok): array
    {
        $daftar = $praktikum->tugas()
            ->with('pertemuan:id,nomor')
            ->whereIn('status', ['aktif', 'selesai'])
            ->where(function ($query) use ($plug): void {
                $query->whereNull('plug')->orWhere('plug', $plug);
            })
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();

        $nilaiRows = PraktikumTugasNilai::query()
            ->whereIn('tugas_id', $daftar->pluck('id'))
            ->where('mahasiswa_id', $mahasiswa->id)
            ->get()
            ->keyBy('tugas_id');
        $kontribusiRows = PraktikumTugasKontribusi::query()
            ->whereIn('tugas_id', $daftar->pluck('id'))
            ->where('mahasiswa_id', $mahasiswa->id)
            ->get()
            ->keyBy('tugas_id');

        return $daftar->map(fn (PraktikumTugas $tugas): array => $this->satuTugas(
            $tugas,
            $nilaiRows->get($tugas->id),
            $kontribusiRows->get($tugas->id),
        ))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function satuTugas(
        PraktikumTugas $tugas,
        ?PraktikumTugasNilai $row,
        ?PraktikumTugasKontribusi $kontribusi = null,
    ): array {
        $modeNilai = $tugas->mode_penilaian === 'nilai';
        $nilaiMentah = is_array($row?->nilai) ? $row->nilai : [];
        $parameter = [];
        $totalTerbobot = 0.0;
        $jumlahBobot = 0.0;

        if ($modeNilai) {
            foreach ($tugas->parameter ?? [] as $item) {
                if (! is_array($item) || ! isset($item['nama'])) {
                    continue;
                }

                $nama = (string) $item['nama'];
                $bobotItem = (float) ($item['bobot'] ?? 0);
                $raw = $nilaiMentah[$nama] ?? null;
                $angka = is_numeric($raw) ? (float) $raw : null;

                $parameter[] = [
                    'nama' => $nama,
                    'bobot' => $bobotItem,
                    'nilai' => $angka,
                ];

                if ($angka !== null && $bobotItem > 0) {
                    $totalTerbobot += max(0.0, min(100.0, $angka)) * $bobotItem;
                    $jumlahBobot += $bobotItem;
                }
            }
        }

        $pakaiKontribusi = $tugas->cakupan === 'kelompok'
            && $modeNilai
            && (bool) $tugas->pakai_bobot_kontribusi;
        $bobotKontribusi = (float) ($kontribusi?->bobot ?? 100);
        $faktor = $pakaiKontribusi
            ? max(0.0, min(100.0, $bobotKontribusi)) / 100
            : 1.0;
        $totalKelompok = $jumlahBobot > 0 ? round($totalTerbobot / $jumlahBobot, 2) : null;

        return [
            'id' => $tugas->id,
            'nama' => $tugas->nama,
            'deskripsi' => $tugas->deskripsi,
            'jenis' => $tugas->jenis,
            'cakupan' => $tugas->cakupan,
            'tanggal' => $tugas->tanggal?->format('Y-m-d'),
            'status' => $tugas->status,
            'mode_penilaian' => $tugas->mode_penilaian,
            'pertemuan_nomor' => $tugas->pertemuan?->nomor,
            'parameter' => $parameter,
            'total' => $totalKelompok !== null ? round($totalKelompok * $faktor, 2) : null,
            'bobot_kontribusi' => $bobotKontribusi,
            'pakai_bobot_kontribusi' => $pakaiKontribusi,
            'status_persetujuan' => $modeNilai ? null : $row?->status,
            'catatan' => $modeNilai ? null : $row?->catatan,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function ujian(Praktikum $praktikum, Mahasiswa $mahasiswa, string $plug, ?string $kelompok): array
    {
        return $praktikum->ujian()
            ->where('status', 'selesai')
            ->where(function ($query) use ($plug): void {
                $query->whereNull('plug')->orWhere('plug', $plug);
            })
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get()
            ->map(fn (PraktikumUjian $ujian): array => $this->satuUjian($ujian, $mahasiswa, $plug, $kelompok))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function satuUjian(
        PraktikumUjian $ujian,
        Mahasiswa $mahasiswa,
        string $plug,
        ?string $kelompok,
    ): array {
        $komponen = $this->penilaian->normalisasiKomponen($ujian->komponen ?? []);
        $logika = $this->penilaian->normalisasiLogika($ujian->logika ?? []);
        $nilaiMentah = $this->nilaiMentahUjian($ujian, $mahasiswa, $plug, $kelompok);
        $hasil = $this->hitungNilai($komponen, $nilaiMentah, $logika);

        $komponenTampilan = array_map(function (array $item) use ($nilaiMentah): array {
            $mentah = $nilaiMentah[$item['key']] ?? null;

            return [
                'key' => $item['key'],
                'label' => $item['label'],
                'tipe' => $item['tipe'],
                'bobot' => (float) $item['bobot'],
                'nilai' => $mentah,
                'nilai_tampilan' => $this->tampilanKomponen($item, $mentah),
                'sumber' => $item['cakupan'],
            ];
        }, $komponen);

        return [
            'id' => $ujian->id,
            'nama' => $ujian->nama,
            'tipe' => $ujian->tipe,
            'tanggal' => $ujian->tanggal?->format('Y-m-d'),
            'status' => $ujian->status,
            'kkm' => $logika['kkm'],
            'nilai' => $hasil['nilai'],
            'status_kelulusan' => $this->statusKelulusan($hasil),
            'komponen' => $komponenTampilan,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function nilaiMentahUjian(
        PraktikumUjian $ujian,
        Mahasiswa $mahasiswa,
        string $plug,
        ?string $kelompok,
    ): array {
        $komponen = $this->penilaian->normalisasiKomponen($ujian->komponen ?? []);

        $entitasKeys = [];

        foreach ($komponen as $item) {
            $entitasKeys[$this->entitasKey($item['cakupan'], $mahasiswa, $plug, $kelompok)] = true;
        }

        $keys = array_keys($entitasKeys);

        if ($keys === []) {
            return [];
        }

        $rows = PraktikumUjianNilai::query()
            ->where('ujian_id', $ujian->id)
            ->whereIn('entitas_key', $keys)
            ->get()
            ->keyBy('entitas_key');

        $hasil = [];

        foreach ($komponen as $item) {
            $key = $this->entitasKey($item['cakupan'], $mahasiswa, $plug, $kelompok);
            $nilai = $rows->get($key)?->nilai;
            $hasil[$item['key']] = is_array($nilai) ? ($nilai[$item['key']] ?? null) : null;
        }

        return $hasil;
    }

    private function entitasKey(
        string $cakupan,
        Mahasiswa $mahasiswa,
        string $plug,
        ?string $kelompok,
    ): string {
        return match ($cakupan) {
            'kelompok' => 'kelompok:'.$plug.'::'.(trim((string) $kelompok) ?: 'Tanpa kelompok'),
            'plug' => 'plug:'.$plug,
            default => 'individu:'.$mahasiswa->id,
        };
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
            if (! in_array($item['tipe'], UjianPenilaianService::TIPE_BERBOBOT, true) || $item['bobot'] <= 0) {
                continue;
            }

            $mentah = $nilai[$item['key']] ?? null;
            if (! $this->terisi($item, $mentah)) {
                continue;
            }

            $skor = $this->penilaian->skorKomponen($item, $mentah);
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
     * @param  array{nilai: float|null, lengkap: bool, lulus: bool|null}  $hasil
     */
    private function statusKelulusan(array $hasil): string
    {
        if (! $hasil['lengkap'] || $hasil['nilai'] === null) {
            return 'belum';
        }

        return $hasil['lulus'] === false ? 'gagal' : 'lulus';
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return array<int, array<string, mixed>>
     */
    private function nilaiTerbaru(array $detail): array
    {
        $items = [];

        foreach ($detail['pertemuan'] as $pertemuan) {
            if (! $pertemuan['tersedia'] || $pertemuan['total'] === null) {
                continue;
            }

            $items[] = [
                'tipe' => 'pertemuan',
                'judul' => 'M'.$pertemuan['nomor'].' · '.$pertemuan['materi'],
                'tanggal' => $pertemuan['tanggal_mulai'],
                'nilai' => $pertemuan['total'],
            ];
        }

        foreach ($detail['tugas'] as $tugas) {
            if ($tugas['mode_penilaian'] !== 'nilai' || $tugas['total'] === null) {
                continue;
            }

            $items[] = [
                'tipe' => 'tugas',
                'judul' => $tugas['nama'],
                'tanggal' => $tugas['tanggal'],
                'nilai' => $tugas['total'],
            ];
        }

        foreach ($detail['ujian'] as $ujian) {
            if ($ujian['nilai'] === null) {
                continue;
            }

            $items[] = [
                'tipe' => 'ujian',
                'judul' => $ujian['nama'],
                'tanggal' => $ujian['tanggal'],
                'nilai' => $ujian['nilai'],
                'status_kelulusan' => $ujian['status_kelulusan'],
            ];
        }

        usort(
            $items,
            fn (array $a, array $b): int => strcmp(
                (string) ($b['tanggal'] ?? ''),
                (string) ($a['tanggal'] ?? ''),
            ),
        );

        return array_slice($items, 0, 3);
    }
}

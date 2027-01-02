<?php

namespace App\Services;

use App\Models\KemahKerja;
use App\Models\KemahKerjaAlokasiHarian;
use App\Models\KemahKerjaAturan;
use App\Models\KemahKerjaKejadian;
use App\Models\KemahKerjaKelompok;
use App\Models\KemahKerjaPeserta;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class KemahKerjaPenilaianService
{
    /**
     * @return array<int, array{hari_ke: int, tanggal: string}>
     */
    public function daftarHari(KemahKerja $kegiatan): array
    {
        $mulai = Carbon::parse($kegiatan->tanggal_mulai)->startOfDay();
        $selesai = Carbon::parse($kegiatan->tanggal_selesai)->startOfDay();
        $jumlahHari = max(1, (int) $mulai->diffInDays($selesai, false));

        $hasil = [];
        for ($i = 0; $i < $jumlahHari; $i++) {
            $hasil[] = [
                'hari_ke' => $i + 1,
                'tanggal' => $mulai->copy()->addDays($i)->toDateString(),
            ];
        }

        return $hasil;
    }

    public function jumlahHari(KemahKerja $kegiatan): int
    {
        return count($this->daftarHari($kegiatan));
    }

    /**
     * @return array{hari: array<int, array<string, mixed>>, akhir: object}
     */
    public function rekap(KemahKerja $kegiatan): array
    {
        $kelompok = $kegiatan->kelompok()->orderBy('id')->get();
        $peserta = $kegiatan->peserta()->with('mahasiswa')->orderBy('id')->get();
        $aturan = $kegiatan->aturan()->get();
        $kejadian = $kegiatan->kejadian()->get();
        $alokasi = $kegiatan->alokasi()->get();
        $hariList = $this->daftarHari($kegiatan);

        $hari = [];
        foreach ($hariList as $sesi) {
            $hari[] = $this->hitungHari(
                $sesi['hari_ke'],
                $sesi['tanggal'],
                $aturan,
                $kejadian,
                $alokasi,
                $kelompok,
                $peserta,
            );
        }

        $jumlahHari = count($hari) ?: 1;
        $akhir = [];
        foreach ($peserta as $row) {
            $id = $row->mahasiswa_id;
            $totalPengukuran = 0.0;
            $totalLaporan = 0.0;
            foreach ($hari as $item) {
                $nilaiPengukuranHari = (array) $item['pengukuran'];
                $nilaiLaporanHari = (array) $item['laporan']['nilai'];
                $totalPengukuran += (float) ($nilaiPengukuranHari[$id] ?? 100);
                $totalLaporan += (float) ($nilaiLaporanHari[$id] ?? 100);
            }
            $akhir[(string) $id] = [
                'pengukuran' => $totalPengukuran / $jumlahHari,
                'laporan' => $totalLaporan / $jumlahHari,
            ];
        }

        return ['hari' => $hari, 'akhir' => (object) $akhir];
    }

    /**
     * @param  Collection<int, KemahKerjaAturan>  $aturanList
     * @param  Collection<int, KemahKerjaKejadian>  $kejadianList
     * @param  Collection<int, KemahKerjaAlokasiHarian>  $alokasiList
     * @param  Collection<int, KemahKerjaKelompok>  $kelompokList
     * @param  Collection<int, KemahKerjaPeserta>  $pesertaList
     * @return array<string, mixed>
     */
    private function hitungHari(
        int $hariKe,
        string $tanggal,
        Collection $aturanList,
        Collection $kejadianList,
        Collection $alokasiList,
        Collection $kelompokList,
        Collection $pesertaList,
    ): array {
        $aturanById = $aturanList->keyBy('id');
        $kejadianHariIni = $kejadianList->where('hari_ke', $hariKe);

        // ---- Pengukuran: pool per kelompok = 100 × jumlah anggota ----
        $nilaiPengukuran = [];
        foreach ($pesertaList as $peserta) {
            $nilaiPengukuran[$peserta->mahasiswa_id] = 100.0;
        }

        $alokasiByKelompok = $alokasiList
            ->where('hari_ke', $hariKe)
            ->keyBy('kelompok_id');

        $pengukuranKelompok = [];
        foreach ($kelompokList as $kelompok) {
            $anggota = $pesertaList->where('kelompok_id', $kelompok->id)->values();
            $pool = 100.0 * $anggota->count();
            $totalPersen = 0.0;
            $totalPotongan = 0.0;

            $kejadianKelompok = $kejadianHariIni
                ->where('sesi', 'pengukuran')
                ->where('kelompok_id', $kelompok->id);

            foreach ($kejadianKelompok as $kejadian) {
                /** @var KemahKerjaAturan|null $aturan */
                $aturan = $aturanById->get($kejadian->aturan_id);
                if (! $aturan) {
                    continue;
                }
                $bobot = $this->bobotKejadian($aturan, $kejadian);
                $totalPersen += $bobot;
                $totalPotongan += ($pool * $bobot) / 100;
            }

            $potonganAnggota = [];
            foreach ($anggota as $peserta) {
                $potonganAnggota[$peserta->mahasiswa_id] = 0.0;
            }

            if ($anggota->count() > 0 && $totalPotongan > 0) {
                $alokasi = $alokasiByKelompok->get($kelompok->id);
                $bobotAnggota = is_array($alokasi?->bobot_anggota)
                    ? $alokasi->bobot_anggota
                    : [];
                $totalBobot = 0.0;
                $bobotPerAnggota = [];
                foreach ($anggota as $peserta) {
                    $bobot = max(0.0, (float) ($bobotAnggota[(string) $peserta->mahasiswa_id] ?? 0));
                    $bobotPerAnggota[$peserta->mahasiswa_id] = $bobot;
                    $totalBobot += $bobot;
                }

                if ($alokasi && $alokasi->alokasi === 'anggota' && $totalBobot > 0) {
                    foreach ($bobotPerAnggota as $mahasiswaId => $bobot) {
                        $potonganAnggota[$mahasiswaId] += $totalPotongan * ($bobot / $totalBobot);
                    }
                } else {
                    foreach ($anggota as $peserta) {
                        $potonganAnggota[$peserta->mahasiswa_id] += $totalPotongan / $anggota->count();
                    }
                }
            }

            $nilaiAnggota = [];
            $sisa = 0.0;
            foreach ($anggota as $peserta) {
                $nilai = max(0.0, 100.0 - $potonganAnggota[$peserta->mahasiswa_id]);
                $nilaiAnggota[$peserta->mahasiswa_id] = $nilai;
                $nilaiPengukuran[$peserta->mahasiswa_id] = $nilai;
                $sisa += $nilai;
            }

            $pengukuranKelompok[] = [
                'kelompok_id' => $kelompok->id,
                'nama' => $kelompok->nama,
                'area' => $kelompok->area,
                'kelompok' => [
                    'id' => $kelompok->id,
                    'kegiatan_id' => $kelompok->kegiatan_id,
                    'nama' => $kelompok->nama,
                    'area' => $kelompok->area ?? '',
                    'ketua_id' => $kelompok->ketua_id,
                ],
                'jumlah_anggota' => $anggota->count(),
                'pool' => $pool,
                'total_persen' => $totalPersen,
                'total_potongan' => $totalPotongan,
                'sisa' => $sisa,
                'nilai_anggota' => (object) $nilaiAnggota,
            ];
        }

        // ---- Laporan progress harian: pool angkatan = 100 × total peserta ----
        $poolLaporan = 100.0 * $pesertaList->count();
        $potonganLaporan = [];
        foreach ($pesertaList as $peserta) {
            $potonganLaporan[$peserta->mahasiswa_id] = 0.0;
        }

        $totalPersenLaporan = 0.0;
        $totalPotonganLaporan = 0.0;
        $kejadianLaporan = $kejadianHariIni->where('sesi', 'laporan');

        foreach ($kejadianLaporan as $kejadian) {
            /** @var KemahKerjaAturan|null $aturan */
            $aturan = $aturanById->get($kejadian->aturan_id);
            if (! $aturan) {
                continue;
            }
            $bobot = $this->bobotKejadian($aturan, $kejadian);
            $totalPersenLaporan += $bobot;
            $potongan = ($poolLaporan * $bobot) / 100;
            $totalPotonganLaporan += $potongan;

            if ($pesertaList->count() === 0) {
                continue;
            }

            if ($kejadian->alokasi === 'kelompok' && $kejadian->kelompok_id !== null) {
                $anggota = $pesertaList->where('kelompok_id', $kejadian->kelompok_id)->values();
                if ($anggota->count() > 0) {
                    $bobotAnggota = is_array($kejadian->bobot_anggota)
                        ? $kejadian->bobot_anggota
                        : [];
                    $totalBobot = 0.0;
                    $bobotPerAnggota = [];
                    foreach ($anggota as $peserta) {
                        $bobot = max(0.0, (float) ($bobotAnggota[(string) $peserta->mahasiswa_id] ?? 0));
                        $bobotPerAnggota[$peserta->mahasiswa_id] = $bobot;
                        $totalBobot += $bobot;
                    }
                    if ($totalBobot > 0) {
                        foreach ($bobotPerAnggota as $mahasiswaId => $bobot) {
                            $potonganLaporan[$mahasiswaId] += $potongan * ($bobot / $totalBobot);
                        }
                    } else {
                        foreach ($anggota as $peserta) {
                            $potonganLaporan[$peserta->mahasiswa_id] += $potongan / $anggota->count();
                        }
                    }

                    continue;
                }
            }

            // Default / fallback: dibagi rata seluruh angkatan.
            foreach ($pesertaList as $peserta) {
                $potonganLaporan[$peserta->mahasiswa_id] += $potongan / $pesertaList->count();
            }
        }

        $nilaiLaporan = [];
        $sisaLaporan = 0.0;
        foreach ($pesertaList as $peserta) {
            $nilai = max(0.0, 100.0 - $potonganLaporan[$peserta->mahasiswa_id]);
            $nilaiLaporan[$peserta->mahasiswa_id] = $nilai;
            $sisaLaporan += $nilai;
        }

        return [
            'hari_ke' => $hariKe,
            'tanggal' => $tanggal,
            'pengukuran_kelompok' => $pengukuranKelompok,
            'pengukuran' => (object) $nilaiPengukuran,
            'laporan' => [
                'pool' => $poolLaporan,
                'total_persen' => $totalPersenLaporan,
                'total_potongan' => $totalPotonganLaporan,
                'sisa' => $sisaLaporan,
                'nilai' => (object) $nilaiLaporan,
            ],
        ];
    }

    private function bobotKejadian(
        KemahKerjaAturan $aturan,
        KemahKerjaKejadian $kejadian,
    ): float {
        $tingkat = (int) $kejadian->keparahan;
        if ($tingkat >= 1 && $tingkat <= 5) {
            return (float) $aturan->bobot * $tingkat / 5;
        }

        return (float) $aturan->bobot;
    }
}

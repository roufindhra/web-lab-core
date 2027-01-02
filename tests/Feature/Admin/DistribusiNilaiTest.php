<?php

namespace Tests\Feature\Admin;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\Praktikum;
use App\Models\PraktikumKurikulum;
use App\Models\PraktikumNilai;
use App\Models\PraktikumPertemuan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DistribusiNilaiTest extends TestCase
{
    use RefreshDatabase;

    public function test_distribusi_memakai_aturan_tersimpan_dan_bisa_di_preview_draft(): void
    {
        [$praktikum, $budi, $ani] = $this->siapkanData();
        Sanctum::actingAs($this->makeDosen());
        $slug = $praktikum->praktikum_slug;

        $bobotAwal = [
            'case_based' => 0,
            'project_based' => 0,
            'tugas' => 50,
            'kuis' => 0,
            'ets' => 50,
            'eas' => 0,
        ];

        $this->putJson("/api/admin/praktikum/{$slug}/ekspor-kampus/pengaturan", [
            'mode' => 'komponen',
            'bobot' => $bobotAwal,
        ])->assertOk();

        $data = $this->getJson("/api/admin/praktikum/{$slug}/ekspor-kampus/distribusi")
            ->assertOk()
            ->json('data');

        $this->assertSame(3, $data['total_mahasiswa']);
        $this->assertSame(2, $data['dinilai']);
        $this->assertSame(1, $data['belum_dinilai']);
        $this->assertSame(50.0, (float) $data['rata_rata']);
        $this->assertSame(50.0, (float) $data['median']);
        $this->assertSame(50.0, (float) $data['nilai_min']);
        $this->assertSame(50.0, (float) $data['nilai_maks']);

        $huruf = collect($data['distribusi_huruf'])->keyBy('huruf');
        $this->assertSame(2, $huruf['D']['jumlah']);
        $this->assertSame(0, $huruf['A']['jumlah']);

        $preview = $this->postJson("/api/admin/praktikum/{$slug}/ekspor-kampus/preview", [
            'mode' => 'komponen',
            'bobot' => array_merge($bobotAwal, ['tugas' => 100, 'ets' => 0]),
        ])->assertOk()->json('data');

        $this->assertSame(50.0, (float) $preview['rata_rata']);
        $this->assertSame(0.0, (float) $preview['nilai_min']);
        $this->assertSame(100.0, (float) $preview['nilai_maks']);

        $hurufPreview = collect($preview['distribusi_huruf'])->keyBy('huruf');
        $this->assertSame(1, $hurufPreview['A']['jumlah']);
        $this->assertSame(1, $hurufPreview['E']['jumlah']);

        $histogram = collect($preview['histogram'])->keyBy('label');
        $this->assertSame(1, $histogram['90–100']['jumlah']);
        $this->assertSame(1, $histogram['0–<10']['jumlah']);

        // Draft yang total bobotnya belum 100 tetap boleh dipreview.
        $this->postJson("/api/admin/praktikum/{$slug}/ekspor-kampus/preview", [
            'bobot' => array_merge($bobotAwal, ['tugas' => 60, 'ets' => 60]),
        ])->assertOk();

        // Pastikan preview tidak mengubah pengaturan tersimpan.
        $tersimpan = $this->getJson("/api/admin/praktikum/{$slug}/ekspor-kampus/pengaturan")
            ->assertOk()
            ->json('bobot');
        $this->assertSame(50.0, (float) $tersimpan['tugas']);
        $this->assertSame(50.0, (float) $tersimpan['ets']);
    }

    public function test_preview_mode_agenda_memakai_mapping_draft(): void
    {
        [$praktikum] = $this->siapkanData();
        Sanctum::actingAs($this->makeDosen());
        $slug = $praktikum->praktikum_slug;

        $pertemuan = PraktikumPertemuan::query()->first();

        $data = $this->postJson("/api/admin/praktikum/{$slug}/ekspor-kampus/preview", [
            'mode' => 'agenda',
            'bobot' => [
                'case_based' => 0,
                'project_based' => 0,
                'tugas' => 100,
                'kuis' => 0,
                'ets' => 0,
                'eas' => 0,
            ],
            'mapping' => [
                ['tipe' => 'pertemuan', 'id' => $pertemuan->id, 'kategori' => 'tugas', 'bobot' => 1, 'urutan' => 0],
            ],
        ])->assertOk()->json('data');

        $this->assertSame(2, $data['dinilai']);
        $this->assertSame(50.0, (float) $data['rata_rata']);
    }

    /**
     * @return array{0: Praktikum, 1: Mahasiswa, 2: Mahasiswa}
     */
    private function siapkanData(): array
    {
        $praktikum = Praktikum::create([
            'praktikum_label' => 'Sistem Geospasial',
            'semester' => 'Ganjil 2025/2026',
            'is_active' => true,
            'praktikum_slug' => 'sig',
        ]);

        $praktikum->jadwal()->create([
            'plug' => 'Plug A',
            'hari' => 'Senin',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
            'is_active' => true,
        ]);

        $budi = $this->makeMahasiswa(117250001, 'sig');
        $ani = $this->makeMahasiswa(117250002, 'sig');
        $this->makeMahasiswa(117250003, 'sig');

        $materi = PraktikumKurikulum::create([
            'praktikum_id' => $praktikum->id,
            'materi_id' => 1,
            'materi_nama' => 'Materi 1',
            'deskripsi' => '-',
            'is_active' => true,
        ]);

        $pertemuan = PraktikumPertemuan::create([
            'praktikum_id' => $praktikum->id,
            'materi_id' => $materi->id,
            'nomor' => 1,
            'tanggal_mulai' => '2026-09-01',
            'tanggal_selesai' => null,
            'bobot' => 10,
            'parameter' => [
                ['nama' => 'Tugas', 'bobot' => 50, 'kategoriResmi' => 'tugas'],
                ['nama' => 'ETS', 'bobot' => 50, 'kategoriResmi' => 'ets'],
            ],
        ]);

        PraktikumNilai::create([
            'pertemuan_id' => $pertemuan->id,
            'mahasiswa_id' => $budi->id,
            'nilai' => ['Tugas' => 100, 'ETS' => 0],
        ]);
        PraktikumNilai::create([
            'pertemuan_id' => $pertemuan->id,
            'mahasiswa_id' => $ani->id,
            'nilai' => ['Tugas' => 0, 'ETS' => 100],
        ]);

        return [$praktikum, $budi, $ani];
    }

    private function makeMahasiswa(int $nim, string $slug): Mahasiswa
    {
        return Mahasiswa::create([
            'nama' => 'Mahasiswa '.$nim,
            'nim' => $nim,
            'surel' => $nim.'@student.upnyk.ac.id',
            'angkatan' => 2025,
            'password' => (string) $nim,
            'praktikum' => [$slug],
            'praktikum_plug' => [$slug => 'Plug A'],
            'praktikum_kelompok' => [$slug => '1'],
            'is_asisten' => false,
            'is_active_asisten' => false,
            'is_active_user' => true,
            'pengampu_praktikum' => [],
            'pengampu_plug' => [],
        ]);
    }

    private function makeDosen(): Dosen
    {
        return Dosen::create([
            'nama' => 'Dosen Penguji',
            'nip' => '1234567890',
            'surel' => 'dosen@upnyk.ac.id',
            'kepakaran' => [],
            'pengampu' => [],
            'password' => 'rahasia',
            'is_active' => true,
        ]);
    }
}

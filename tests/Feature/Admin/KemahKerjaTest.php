<?php

namespace Tests\Feature\Admin;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class KemahKerjaTest extends TestCase
{
    use RefreshDatabase;

    public function test_dosen_can_manage_kegiatan_and_hitung_rekap(): void
    {
        Sanctum::actingAs($this->makeDosen());

        $kegiatan = $this->postJson('/api/admin/kemah-kerja', [
            'nama' => 'Kemah Kerja Desa Uji',
            'angkatan' => 2024,
            'desa' => 'Desa Uji',
            'tanggal_mulai' => '2026-08-04',
            'tanggal_selesai' => '2026-08-14',
            'status' => 'aktif',
            'deskripsi' => 'Uji coba',
        ])->assertCreated()->json();

        $slug = $kegiatan['slug'];
        $this->assertSame('kemah-kerja-desa-uji-2024', $slug);

        $generate = $this->postJson("/api/admin/kemah-kerja/{$slug}/kelompok/generate", [
            'jumlah' => 1,
        ])->assertCreated()->json();
        $kelompokId = $generate['data'][0]['id'];
        $this->assertSame('Kelompok 1', $generate['data'][0]['nama']);

        $m1 = $this->makeMahasiswa(117250001, 'Mhs Satu');
        $m2 = $this->makeMahasiswa(117250002, 'Mhs Dua');

        $this->postJson("/api/admin/kemah-kerja/{$slug}/peserta", [
            'mahasiswa_ids' => [$m1->id, $m2->id],
        ])->assertCreated();

        $peserta = $this->getJson("/api/admin/kemah-kerja/{$slug}/peserta")
            ->assertOk()
            ->json('data');
        $this->assertCount(2, $peserta);

        $this->putJson("/api/admin/kemah-kerja/{$slug}/peserta/kelompok", [
            'assignments' => [
                (string) $peserta[0]['id'] => $kelompokId,
                (string) $peserta[1]['id'] => $kelompokId,
            ],
        ])->assertOk();

        $aturanLapangan = $this->postJson("/api/admin/kemah-kerja/{$slug}/aturan", [
            'kode' => 'L.1',
            'sesi' => 'pengukuran',
            'nama' => 'Safety',
            'bobot' => 10,
            'deskripsi' => 'Tidak memakai safety gear',
        ])->assertCreated()->json();

        $aturanLaporan = $this->postJson("/api/admin/kemah-kerja/{$slug}/aturan", [
            'kode' => 'P.1',
            'sesi' => 'laporan',
            'nama' => 'Keterlambatan',
            'bobot' => 5,
            'deskripsi' => 'Terlambat evaluasi',
        ])->assertCreated()->json();

        $this->postJson("/api/admin/kemah-kerja/{$slug}/kejadian", [
            'hari_ke' => 1,
            'sesi' => 'pengukuran',
            'aturan_id' => $aturanLapangan['id'],
            'kelompok_id' => $kelompokId,
            'alokasi' => 'rata',
            'bobot_anggota' => [],
            'catatan' => 'Satu orang',
        ])->assertCreated();

        $this->putJson("/api/admin/kemah-kerja/{$slug}/alokasi", [
            'hari_ke' => 1,
            'kelompok_id' => $kelompokId,
            'alokasi' => 'anggota',
            'bobot_anggota' => [(string) $m1->id => 100],
        ])->assertOk();

        // Tingkat keparahan hanya boleh 1–5.
        $this->postJson("/api/admin/kemah-kerja/{$slug}/kejadian", [
            'hari_ke' => 1,
            'sesi' => 'laporan',
            'aturan_id' => $aturanLaporan['id'],
            'kelompok_id' => null,
            'alokasi' => 'rata',
            'bobot_anggota' => [],
            'keparahan' => '6',
            'catatan' => '',
        ])->assertStatus(422);

        $this->postJson("/api/admin/kemah-kerja/{$slug}/kejadian", [
            'hari_ke' => 1,
            'sesi' => 'laporan',
            'aturan_id' => $aturanLaporan['id'],
            'kelompok_id' => null,
            'alokasi' => 'rata',
            'bobot_anggota' => [],
            'keparahan' => '5',
            'catatan' => '',
        ])->assertCreated();

        $this->postJson("/api/admin/kemah-kerja/{$slug}/kejadian", [
            'hari_ke' => 2,
            'sesi' => 'laporan',
            'aturan_id' => $aturanLaporan['id'],
            'kelompok_id' => $kelompokId,
            'alokasi' => 'kelompok',
            'bobot_anggota' => [(string) $m1->id => 100],
            'keparahan' => '2',
            'catatan' => '',
        ])->assertCreated();

        // Total bobot anggota tidak 100% harus ditolak.
        $this->postJson("/api/admin/kemah-kerja/{$slug}/kejadian", [
            'hari_ke' => 2,
            'sesi' => 'laporan',
            'aturan_id' => $aturanLaporan['id'],
            'kelompok_id' => $kelompokId,
            'alokasi' => 'kelompok',
            'bobot_anggota' => [(string) $m1->id => 60],
            'catatan' => '',
        ])->assertStatus(422);

        $rekap = $this->getJson("/api/admin/kemah-kerja/{$slug}/rekap")
            ->assertOk()
            ->json();

        $hari1 = $rekap['hari'][0];
        $this->assertEquals(80, round($hari1['pengukuran'][(string) $m1->id], 2));
        $this->assertEquals(100, round($hari1['pengukuran'][(string) $m2->id], 2));
        $this->assertEquals(95, round($hari1['laporan']['nilai'][(string) $m1->id], 2));
        $this->assertEquals(95, round($hari1['laporan']['nilai'][(string) $m2->id], 2));

        $hari2 = $rekap['hari'][1];
        $this->assertEquals(96, round($hari2['laporan']['nilai'][(string) $m1->id], 2));
        $this->assertEquals(100, round($hari2['laporan']['nilai'][(string) $m2->id], 2));
    }

    public function test_asisten_pengampu_hanya_bisa_mengakses_kegiatan_yang_diampu(): void
    {
        $dosen = $this->makeDosen();
        Sanctum::actingAs($dosen);

        $kegiatanA = $this->postJson('/api/admin/kemah-kerja', [
            'nama' => 'Kegiatan A',
            'angkatan' => 2024,
            'desa' => 'Desa A',
            'tanggal_mulai' => '2026-08-04',
            'tanggal_selesai' => '2026-08-14',
            'status' => 'aktif',
            'deskripsi' => '',
        ])->assertCreated()->json();

        $kegiatanB = $this->postJson('/api/admin/kemah-kerja', [
            'nama' => 'Kegiatan B',
            'angkatan' => 2024,
            'desa' => 'Desa B',
            'tanggal_mulai' => '2026-08-04',
            'tanggal_selesai' => '2026-08-14',
            'status' => 'aktif',
            'deskripsi' => '',
        ])->assertCreated()->json();

        $asisten = $this->makeMahasiswa(117250009, 'Asisten Uji', true);

        $this->putJson("/api/admin/mahasiswa/{$asisten->id}/asisten", [
            'is_asisten' => true,
            'is_active_asisten' => true,
            'pengampu_praktikum' => [],
            'pengampu_plug' => [],
            'pengampu_kemah_kerja' => [$kegiatanA['slug']],
        ])->assertOk()->assertJsonPath('pengampu_kemah_kerja', [$kegiatanA['slug']]);

        $this->assertSame(
            [$kegiatanA['slug']],
            $asisten->fresh()->pengampu_kemah_kerja,
        );

        Sanctum::actingAs($asisten->fresh());

        $list = $this->getJson('/api/admin/kemah-kerja')->assertOk()->json('data');
        $this->assertCount(1, $list);
        $this->assertSame($kegiatanA['slug'], $list[0]['slug']);

        $this->getJson("/api/admin/kemah-kerja/{$kegiatanA['slug']}")->assertOk();
        $this->getJson("/api/admin/kemah-kerja/{$kegiatanB['slug']}")->assertForbidden();
        $this->postJson('/api/admin/kemah-kerja', [
            'nama' => 'Kegiatan C',
            'angkatan' => 2024,
            'desa' => 'Desa C',
            'tanggal_mulai' => '2026-08-04',
            'tanggal_selesai' => '2026-08-14',
            'status' => 'aktif',
            'deskripsi' => '',
        ])->assertForbidden();
    }

    public function test_tanggal_tidak_bisa_dipendekkan_jika_ada_catatan_di_luar_rentang(): void
    {
        Sanctum::actingAs($this->makeDosen());

        $kegiatan = $this->postJson('/api/admin/kemah-kerja', [
            'nama' => 'Kegiatan Rentang',
            'angkatan' => 2024,
            'desa' => 'Desa Rentang',
            'tanggal_mulai' => '2026-08-04',
            'tanggal_selesai' => '2026-08-14',
            'status' => 'aktif',
            'deskripsi' => '',
        ])->assertCreated()->json();
        $slug = $kegiatan['slug'];
        $id = $kegiatan['id'];

        $aturan = $this->postJson("/api/admin/kemah-kerja/{$slug}/aturan", [
            'kode' => 'L.1',
            'sesi' => 'pengukuran',
            'nama' => 'Safety',
            'bobot' => 1,
            'deskripsi' => '',
        ])->assertCreated()->json();

        $kelompok = $this->postJson("/api/admin/kemah-kerja/{$slug}/kelompok", [
            'nama' => 'Kelompok 1',
            'area' => '',
            'ketua_id' => null,
        ])->assertCreated()->json();

        $this->postJson("/api/admin/kemah-kerja/{$slug}/kejadian", [
            'hari_ke' => 10,
            'sesi' => 'pengukuran',
            'aturan_id' => $aturan['id'],
            'kelompok_id' => $kelompok['id'],
            'alokasi' => 'rata',
            'bobot_anggota' => [],
            'catatan' => '',
        ])->assertCreated();

        $this->putJson("/api/admin/kemah-kerja/{$id}", [
            'nama' => 'Kegiatan Rentang',
            'angkatan' => 2024,
            'desa' => 'Desa Rentang',
            'tanggal_mulai' => '2026-08-04',
            'tanggal_selesai' => '2026-08-07',
            'status' => 'aktif',
            'deskripsi' => '',
        ])->assertStatus(422);
    }

    private function makeDosen(): Dosen
    {
        return Dosen::create([
            'nama' => 'Dosen Kemah Kerja',
            'nip' => '1234567890',
            'surel' => 'dosen-kemah@upnyk.ac.id',
            'kepakaran' => [],
            'pengampu' => [],
            'password' => 'rahasia',
            'is_active' => true,
        ]);
    }

    private function makeMahasiswa(int $nim, string $nama, bool $isAsisten = false): Mahasiswa
    {
        return Mahasiswa::create([
            'nama' => $nama,
            'nim' => $nim,
            'surel' => $nim.'@student.upnyk.ac.id',
            'angkatan' => 2024,
            'password' => (string) $nim,
            'is_asisten' => $isAsisten,
            'is_active_asisten' => $isAsisten,
            'is_active_user' => true,
            'pengampu_praktikum' => [],
            'pengampu_plug' => [],
        ]);
    }
}

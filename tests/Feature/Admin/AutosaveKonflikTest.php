<?php

namespace Tests\Feature\Admin;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\Praktikum;
use App\Models\PraktikumKurikulum;
use App\Models\PraktikumPertemuan;
use App\Models\PraktikumTugas;
use App\Models\PraktikumUjian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AutosaveKonflikTest extends TestCase
{
    use RefreshDatabase;

    public function test_patch_pertemuan_merges_fields_and_rejects_stale_revision(): void
    {
        [$praktikum, $mahasiswa] = $this->siapkanPraktikum();
        Sanctum::actingAs($this->makeDosen());
        $slug = $praktikum->praktikum_slug;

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
                ['nama' => 'Isi', 'bobot' => 60, 'kategoriResmi' => null],
                ['nama' => 'Format', 'bobot' => 40, 'kategoriResmi' => null],
            ],
        ]);

        $uri = "/api/admin/praktikum/{$slug}/plugs/".rawurlencode('Plug A')."/pertemuan/{$pertemuan->id}/nilai";
        $id = (string) $mahasiswa->id;

        $this->putJson($uri, [
            'nilai' => [$id => ['Isi' => 80]],
            'revisi' => [$id => 0],
        ])->assertOk()->assertJsonPath("revisi.{$id}", 1);

        $this->putJson($uri, [
            'nilai' => [$id => ['Format' => 90]],
            'revisi' => [$id => 1],
        ])->assertOk()->assertJsonPath("revisi.{$id}", 2);

        $data = collect(
            $this->getJson("/api/admin/praktikum/{$slug}/plugs/".rawurlencode('Plug A').'/nilai')
                ->assertOk()
                ->json('data'),
        )->firstWhere('mahasiswa_id', $mahasiswa->id);

        $this->assertSame(80.0, (float) $data['nilai'][(string) $pertemuan->id]['Isi']);
        $this->assertSame(90.0, (float) $data['nilai'][(string) $pertemuan->id]['Format']);
        $this->assertSame(2, (int) $data['revisi'][(string) $pertemuan->id]);

        $this->putJson($uri, [
            'nilai' => [$id => ['Isi' => 70]],
            'revisi' => [$id => 1],
        ])->assertStatus(409);
    }

    public function test_patch_tugas_numeric_approval_and_stale_revision(): void
    {
        [$praktikum, $mahasiswa] = $this->siapkanPraktikum();
        Sanctum::actingAs($this->makeDosen());
        $slug = $praktikum->praktikum_slug;

        $numeric = PraktikumTugas::create([
            'praktikum_id' => $praktikum->id,
            'pertemuan_id' => null,
            'nama' => 'Laporan',
            'jenis' => 'laporan_praktikum',
            'cakupan' => 'individu',
            'plug' => 'Plug A',
            'tanggal' => null,
            'status' => 'aktif',
            'mode_penilaian' => 'nilai',
            'parameter' => [
                ['nama' => 'Isi', 'bobot' => 50, 'kategoriResmi' => 'tugas'],
                ['nama' => 'Format', 'bobot' => 50, 'kategoriResmi' => 'tugas'],
            ],
        ]);

        $uri = "/api/admin/praktikum/{$slug}/tugas/{$numeric->id}/nilai";

        $this->putJson($uri, [
            'items' => [
                ['mahasiswa_id' => $mahasiswa->id, 'nilai' => ['Isi' => 80], 'revisi' => 0],
            ],
        ])->assertOk();

        $response = $this->putJson($uri, [
            'items' => [
                ['mahasiswa_id' => $mahasiswa->id, 'nilai' => ['Format' => 90], 'revisi' => 1],
            ],
        ])->assertOk();

        $row = collect($response->json('data'))->firstWhere('mahasiswa_id', $mahasiswa->id);
        $this->assertSame(85.0, (float) $row['total']);
        $this->assertSame(2, $row['revisi']);

        $this->putJson($uri, [
            'items' => [
                ['mahasiswa_id' => $mahasiswa->id, 'nilai' => ['Isi' => 70], 'revisi' => 1],
            ],
        ])->assertStatus(409);

        $approval = PraktikumTugas::create([
            'praktikum_id' => $praktikum->id,
            'pertemuan_id' => null,
            'nama' => 'Progress',
            'jenis' => 'laporan_praktikum',
            'cakupan' => 'individu',
            'plug' => 'Plug A',
            'tanggal' => null,
            'status' => 'aktif',
            'mode_penilaian' => 'persetujuan',
            'parameter' => [],
        ]);

        $uriApproval = "/api/admin/praktikum/{$slug}/tugas/{$approval->id}/nilai";

        $this->putJson($uriApproval, [
            'items' => [
                ['mahasiswa_id' => $mahasiswa->id, 'status' => 'approved', 'revisi' => 0],
            ],
        ])->assertOk();

        $response = $this->putJson($uriApproval, [
            'items' => [
                ['mahasiswa_id' => $mahasiswa->id, 'catatan' => 'Sudah lengkap', 'revisi' => 1],
            ],
        ])->assertOk();

        $row = collect($response->json('data'))->firstWhere('mahasiswa_id', $mahasiswa->id);
        $this->assertSame('approved', $row['status']);
        $this->assertSame('Sudah lengkap', $row['catatan']);
        $this->assertSame(2, $row['revisi']);

        $this->putJson($uriApproval, [
            'items' => [
                ['mahasiswa_id' => $mahasiswa->id, 'status' => 'rejected', 'revisi' => 1],
            ],
        ])->assertStatus(409);
    }

    public function test_patch_ujian_returns_revision_and_rejects_stale_revision(): void
    {
        [$praktikum, $mahasiswa] = $this->siapkanPraktikum();
        Sanctum::actingAs($this->makeDosen());
        $slug = $praktikum->praktikum_slug;

        $ujian = PraktikumUjian::create([
            'praktikum_id' => $praktikum->id,
            'nama' => 'UAS',
            'tipe' => 'uas',
            'plug' => 'Plug A',
            'tanggal' => '2026-12-01',
            'status' => 'aktif',
            'komponen' => [
                [
                    'id' => 'k1',
                    'key' => 'k1',
                    'label' => 'Bagian 1',
                    'tipe' => 'angka',
                    'cakupan' => 'individu',
                    'bobot' => 50,
                ],
                [
                    'id' => 'k2',
                    'key' => 'k2',
                    'label' => 'Bagian 2',
                    'tipe' => 'angka',
                    'cakupan' => 'individu',
                    'bobot' => 50,
                ],
            ],
            'logika' => ['normalisasi' => '0-100', 'pembulatan' => 0, 'kkm' => 60],
        ]);

        $uri = "/api/admin/praktikum/{$slug}/ujian/{$ujian->id}/nilai";
        $entitas = (string) $mahasiswa->id;

        $this->putJson($uri, [
            'perubahan' => [
                ['cakupan' => 'individu', 'entitas' => $entitas, 'komponen' => 'k1', 'nilai' => '80', 'revisi' => 0],
            ],
        ])->assertOk();

        $sheet = $this->getJson("/api/admin/praktikum/{$slug}/ujian/{$ujian->id}/sheet")->assertOk();
        $row = collect($sheet->json('sections'))->firstWhere('cakupan', 'individu')['baris'][0];
        $this->assertSame(1, $row['revisi']);

        $this->putJson($uri, [
            'perubahan' => [
                ['cakupan' => 'individu', 'entitas' => $entitas, 'komponen' => 'k2', 'nilai' => '90', 'revisi' => 1],
            ],
        ])->assertOk();

        $sheet = $this->getJson("/api/admin/praktikum/{$slug}/ujian/{$ujian->id}/sheet")->assertOk();
        $row = collect($sheet->json('sections'))->firstWhere('cakupan', 'individu')['baris'][0];
        $this->assertSame(85.0, (float) $row['subtotal']);
        $this->assertSame(2, $row['revisi']);

        $this->putJson($uri, [
            'perubahan' => [
                ['cakupan' => 'individu', 'entitas' => $entitas, 'komponen' => 'k1', 'nilai' => '70', 'revisi' => 1],
            ],
        ])->assertStatus(409);
    }

    /**
     * @return array{0: Praktikum, 1: Mahasiswa}
     */
    private function siapkanPraktikum(): array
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

        $mahasiswa = Mahasiswa::create([
            'nama' => 'Mahasiswa 117250001',
            'nim' => 117250001,
            'surel' => '117250001@student.upnyk.ac.id',
            'angkatan' => 2025,
            'password' => '117250001',
            'praktikum' => ['sig'],
            'praktikum_plug' => ['sig' => 'Plug A'],
            'praktikum_kelompok' => ['sig' => '1'],
            'is_asisten' => false,
            'is_active_asisten' => false,
            'is_active_user' => true,
            'pengampu_praktikum' => [],
            'pengampu_plug' => [],
        ]);

        return [$praktikum, $mahasiswa];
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

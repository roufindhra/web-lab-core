<?php

namespace Tests\Feature\Admin;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\Praktikum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class TugasPenilaianTest extends TestCase
{
    use RefreshDatabase;

    public function test_dosen_can_create_numeric_tugas_and_save_scores(): void
    {
        Sanctum::actingAs($this->makeDosen());
        $praktikum = $this->makePraktikum();
        $slug = $praktikum->praktikum_slug;

        $budi = $this->makeMahasiswa(117250001, $slug, 'Plug A', '1');
        $ani = $this->makeMahasiswa(117250002, $slug, 'Plug A', '2');

        $payload = [
            'nama' => 'Laporan 1',
            'deskripsi' => 'Laporan praktikum pertama.',
            'jenis' => 'laporan_praktikum',
            'cakupan' => 'individu',
            'pertemuan_id' => null,
            'plug' => 'Plug A',
            'tanggal' => '2026-12-10',
            'status' => 'aktif',
            'mode_penilaian' => 'nilai',
            'parameter' => [
                ['nama' => 'Isi', 'bobot' => 40, 'kategoriResmi' => 'tugas'],
                ['nama' => 'Format', 'bobot' => 60, 'kategoriResmi' => 'tugas'],
            ],
        ];

        $tugasId = $this->postJson("/api/admin/praktikum/{$slug}/tugas", $payload)
            ->assertCreated()
            ->assertJsonPath('parameter.0.nama', 'Isi')
            ->assertJsonPath('pertemuan', null)
            ->json('id');

        $this->getJson("/api/admin/praktikum/{$slug}/tugas")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $tugasId);

        $this->getJson("/api/admin/praktikum/{$slug}/tugas/{$tugasId}/nilai")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $response = $this->putJson("/api/admin/praktikum/{$slug}/tugas/{$tugasId}/nilai", [
            'items' => [
                ['mahasiswa_id' => $budi->id, 'nilai' => ['Isi' => 80, 'Format' => 90]],
                ['mahasiswa_id' => $ani->id, 'nilai' => ['Isi' => 70, 'Format' => null]],
            ],
        ])->assertOk();

        $rows = collect($response->json('data'))->keyBy('mahasiswa_id');

        $this->assertSame(86.0, (float) $rows[$budi->id]['total']);
        $this->assertSame(70.0, (float) $rows[$ani->id]['total']);
        $this->assertSame(80.0, (float) $rows[$budi->id]['nilai']['Isi']);
        $this->assertNull($rows[$ani->id]['nilai']['Format']);

        $this->assertDatabaseHas('praktikum_tugas_nilai', [
            'tugas_id' => $tugasId,
            'mahasiswa_id' => $budi->id,
        ]);

        $payload['parameter'][0]['bobot'] = 30;
        $this->postJson("/api/admin/praktikum/{$slug}/tugas", $payload)
            ->assertUnprocessable();
    }

    public function test_persetujuan_mode_stores_status_and_note_without_score(): void
    {
        Sanctum::actingAs($this->makeDosen());
        $praktikum = $this->makePraktikum();
        $slug = $praktikum->praktikum_slug;
        $budi = $this->makeMahasiswa(117250001, $slug, 'Plug A', '1');

        $tugasId = $this->postJson("/api/admin/praktikum/{$slug}/tugas", [
            'nama' => 'Progress Laporan',
            'jenis' => 'laporan_praktikum',
            'cakupan' => 'kelompok',
            'pertemuan_id' => null,
            'plug' => null,
            'tanggal' => null,
            'status' => 'aktif',
            'mode_penilaian' => 'persetujuan',
            'parameter' => [],
        ])->assertCreated()->json('id');

        $response = $this->putJson("/api/admin/praktikum/{$slug}/tugas/{$tugasId}/nilai", [
            'items' => [
                ['mahasiswa_id' => $budi->id, 'status' => 'approved', 'catatan' => 'Sudah lengkap'],
            ],
        ])->assertOk();

        $row = collect($response->json('data'))->firstWhere('mahasiswa_id', $budi->id);

        $this->assertSame('approved', $row['status']);
        $this->assertSame('Sudah lengkap', $row['catatan']);
        $this->assertNull($row['total']);

        $this->assertDatabaseHas('praktikum_tugas_nilai', [
            'tugas_id' => $tugasId,
            'mahasiswa_id' => $budi->id,
            'status' => 'approved',
            'nilai' => null,
        ]);
    }

    public function test_asisten_can_only_manage_tugas_on_their_plug(): void
    {
        $praktikum = $this->makePraktikum();
        $slug = $praktikum->praktikum_slug;

        Sanctum::actingAs($this->makeDosen());
        $tugasPlugA = $this->createTugas($slug, ['plug' => 'Plug A']);
        $tugasSemua = $this->createTugas($slug, ['plug' => null]);
        $mahasiswaPlugB = $this->makeMahasiswa(117250001, $slug, 'Plug B', '1');

        $asisten = $this->makeMahasiswa(
            117250099,
            $slug,
            'Plug B',
            '1',
            isAsisten: true,
            pengampuPlug: [$slug => ['Plug B']],
        );

        Sanctum::actingAs($asisten);

        $ids = collect($this->getJson("/api/admin/praktikum/{$slug}/tugas")->assertOk()->json('data'))
            ->pluck('id')
            ->all();
        $this->assertSame([], $ids);

        $this->getJson("/api/admin/praktikum/{$slug}/tugas/{$tugasPlugA}/nilai")->assertForbidden();
        $this->putJson("/api/admin/praktikum/{$slug}/tugas/{$tugasPlugA}", $this->tugasPayload([
            'plug' => 'Plug A',
        ]))->assertForbidden();
        $this->putJson("/api/admin/praktikum/{$slug}/tugas/{$tugasSemua}", $this->tugasPayload([
            'plug' => 'Plug B',
        ]))->assertForbidden();
        $this->deleteJson("/api/admin/praktikum/{$slug}/tugas/{$tugasSemua}")->assertForbidden();

        $this->postJson("/api/admin/praktikum/{$slug}/tugas", $this->tugasPayload([
            'plug' => 'Plug A',
        ]))->assertForbidden();
        $this->postJson("/api/admin/praktikum/{$slug}/tugas", $this->tugasPayload([
            'plug' => null,
        ]))->assertForbidden();

        $tugasPlugB = $this->postJson("/api/admin/praktikum/{$slug}/tugas", $this->tugasPayload([
            'plug' => 'Plug B',
        ]))->assertCreated()->json('id');

        $this->putJson("/api/admin/praktikum/{$slug}/tugas/{$tugasPlugB}/nilai", [
            'items' => [
                ['mahasiswa_id' => $mahasiswaPlugB->id, 'nilai' => ['Isi' => 85]],
            ],
        ])->assertOk();
    }

    public function test_bobot_kontribusi_kelompok_dipakai_dan_tetap_tersimpan_saat_nonaktif(): void
    {
        Sanctum::actingAs($this->makeDosen());
        $praktikum = $this->makePraktikum();
        $slug = $praktikum->praktikum_slug;
        $budi = $this->makeMahasiswa(117250001, $slug, 'Plug A', '1');
        $ani = $this->makeMahasiswa(117250002, $slug, 'Plug A', '1');

        $payload = $this->tugasPayload([
            'cakupan' => 'kelompok',
            'pakai_bobot_kontribusi' => true,
        ]);
        $tugasId = $this->postJson("/api/admin/praktikum/{$slug}/tugas", $payload)
            ->assertCreated()
            ->assertJsonPath('pakai_bobot_kontribusi', true)
            ->json('id');

        $this->putJson("/api/admin/praktikum/{$slug}/tugas/{$tugasId}/nilai", [
            'items' => [
                ['mahasiswa_id' => $budi->id, 'nilai' => ['Isi' => 80]],
                ['mahasiswa_id' => $ani->id, 'nilai' => ['Isi' => 80]],
            ],
        ])->assertOk();

        $kontribusi = $this->putJson("/api/admin/praktikum/{$slug}/tugas/{$tugasId}/kontribusi", [
            'items' => [
                ['mahasiswa_id' => $budi->id, 'bobot' => 100],
                ['mahasiswa_id' => $ani->id, 'bobot' => 50],
            ],
        ])->assertOk();

        $rows = collect($kontribusi->json('data'))->keyBy('mahasiswa_id');
        $this->assertSame(80.0, (float) $rows[$budi->id]['total']);
        $this->assertSame(80.0, (float) $rows[$budi->id]['total_kelompok']);
        $this->assertSame(40.0, (float) $rows[$ani->id]['total']);
        $this->assertSame(50.0, (float) $rows[$ani->id]['bobot_kontribusi']);

        $nonaktif = $this->tugasPayload([
            'cakupan' => 'kelompok',
            'pakai_bobot_kontribusi' => false,
        ]);
        $this->putJson("/api/admin/praktikum/{$slug}/tugas/{$tugasId}", $nonaktif)
            ->assertOk()
            ->assertJsonPath('pakai_bobot_kontribusi', false);

        $rowsNonaktif = collect(
            $this->getJson("/api/admin/praktikum/{$slug}/tugas/{$tugasId}/nilai")->json('data')
        )->keyBy('mahasiswa_id');
        $this->assertSame(80.0, (float) $rowsNonaktif[$budi->id]['total']);
        $this->assertSame(80.0, (float) $rowsNonaktif[$ani->id]['total']);
        $this->assertSame(50.0, (float) $rowsNonaktif[$ani->id]['bobot_kontribusi']);

        $aktifLagi = $this->tugasPayload([
            'cakupan' => 'kelompok',
            'pakai_bobot_kontribusi' => true,
        ]);
        $this->putJson("/api/admin/praktikum/{$slug}/tugas/{$tugasId}", $aktifLagi)->assertOk();

        $rowsAktif = collect(
            $this->getJson("/api/admin/praktikum/{$slug}/tugas/{$tugasId}/nilai")->json('data')
        )->keyBy('mahasiswa_id');
        $this->assertSame(80.0, (float) $rowsAktif[$budi->id]['total']);
        $this->assertSame(40.0, (float) $rowsAktif[$ani->id]['total']);
    }

    public function test_tugas_is_aggregated_for_campus_export_and_can_be_mapped_by_agenda(): void
    {
        Sanctum::actingAs($this->makeDosen());
        $praktikum = $this->makePraktikum();
        $slug = $praktikum->praktikum_slug;
        $budi = $this->makeMahasiswa(117250001, $slug, 'Plug A', '1');
        $ani = $this->makeMahasiswa(117250002, $slug, 'Plug A', '2');

        $tugasId = $this->createTugas($slug, [
            'plug' => 'Plug A',
            'parameter' => [
                ['nama' => 'Isi', 'bobot' => 100, 'kategoriResmi' => 'tugas'],
            ],
        ]);

        $this->createTugas($slug, [
            'plug' => 'Plug A',
            'parameter' => [
                ['nama' => 'Latihan', 'bobot' => 100, 'kategoriResmi' => null],
            ],
        ]);

        $approvalId = $this->createTugas($slug, [
            'plug' => 'Plug A',
            'mode_penilaian' => 'persetujuan',
            'parameter' => [],
        ]);

        $this->putJson("/api/admin/praktikum/{$slug}/tugas/{$tugasId}/nilai", [
            'items' => [
                ['mahasiswa_id' => $budi->id, 'nilai' => ['Isi' => 80]],
                ['mahasiswa_id' => $ani->id, 'nilai' => ['Isi' => 60]],
            ],
        ])->assertOk();

        $bobot = [
            'case_based' => 0,
            'project_based' => 0,
            'tugas' => 100,
            'kuis' => 0,
            'ets' => 0,
            'eas' => 0,
        ];

        $this->putJson("/api/admin/praktikum/{$slug}/ekspor-kampus/pengaturan", [
            'mode' => 'komponen',
            'bobot' => $bobot,
        ])->assertOk();

        $response = $this->get("/api/admin/praktikum/{$slug}/ekspor-kampus/download")->assertOk();
        $sheet = $this->loadSheet($response->getContent());

        $this->assertSame(80.0, (float) $sheet->getCell('F7')->getValue());
        $this->assertSame(80.0, (float) $sheet->getCell('J7')->getValue());
        $this->assertSame(60.0, (float) $sheet->getCell('F8')->getValue());
        $this->assertSame(60.0, (float) $sheet->getCell('J8')->getValue());

        $pengaturan = $this->getJson("/api/admin/praktikum/{$slug}/ekspor-kampus/pengaturan")
            ->assertOk()
            ->json();
        $agendaTugas = collect($pengaturan['agenda'])->firstWhere('key', 'tugas:'.$tugasId);

        $this->assertNotNull($agendaTugas);
        $this->assertSame('tugas', $agendaTugas['tipe']);
        $this->assertSame('tugas', $agendaTugas['kategori_saran']);
        $this->assertFalse(collect($pengaturan['agenda'])->contains('key', 'tugas:'.$approvalId));

        $this->putJson("/api/admin/praktikum/{$slug}/ekspor-kampus/pengaturan", [
            'mode' => 'agenda',
            'bobot' => $bobot,
            'mapping' => [
                ['tipe' => 'tugas', 'id' => $tugasId, 'kategori' => 'tugas', 'bobot' => 1, 'urutan' => 0],
            ],
        ])->assertOk()->assertJsonPath('mapping.0.tipe', 'tugas');

        $this->putJson("/api/admin/praktikum/{$slug}/ekspor-kampus/pengaturan", [
            'mode' => 'agenda',
            'bobot' => $bobot,
            'mapping' => [
                ['tipe' => 'tugas', 'id' => $approvalId, 'kategori' => 'tugas', 'bobot' => 1, 'urutan' => 0],
            ],
        ])->assertUnprocessable();
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function tugasPayload(array $override = []): array
    {
        return array_merge([
            'nama' => 'Laporan Praktikum',
            'deskripsi' => null,
            'jenis' => 'laporan_praktikum',
            'cakupan' => 'individu',
            'pertemuan_id' => null,
            'plug' => 'Plug A',
            'tanggal' => null,
            'status' => 'aktif',
            'mode_penilaian' => 'nilai',
            'parameter' => [
                ['nama' => 'Isi', 'bobot' => 100, 'kategoriResmi' => 'tugas'],
            ],
        ], $override);
    }

    /**
     * @param  array<string, mixed>  $override
     */
    private function createTugas(string $slug, array $override = []): int
    {
        return (int) $this->postJson(
            "/api/admin/praktikum/{$slug}/tugas",
            $this->tugasPayload($override),
        )->assertCreated()->json('id');
    }

    /**
     * @return \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
     */
    private function loadSheet(string $content)
    {
        $path = tempnam(sys_get_temp_dir(), 'kampus-tugas-');
        file_put_contents($path, $content);
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        return $sheet;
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

    private function makePraktikum(): Praktikum
    {
        $praktikum = Praktikum::create([
            'praktikum_label' => 'Sistem Geospasial',
            'semester' => 'Ganjil 2025/2026',
            'is_active' => true,
            'praktikum_slug' => 'sig',
        ]);

        foreach (['Plug A', 'Plug B'] as $plug) {
            $praktikum->jadwal()->create([
                'plug' => $plug,
                'hari' => 'Senin',
                'jam_mulai' => '08:00',
                'jam_selesai' => '10:00',
                'is_active' => true,
            ]);
        }

        return $praktikum;
    }

    private function makeMahasiswa(
        int $nim,
        string $slug,
        string $plug,
        ?string $kelompok,
        bool $isAsisten = false,
        ?array $pengampuPlug = null,
    ): Mahasiswa {
        return Mahasiswa::create([
            'nama' => $isAsisten ? 'Asisten Uji' : 'Mahasiswa '.$nim,
            'nim' => $nim,
            'surel' => $nim.'@student.upnyk.ac.id',
            'angkatan' => 2025,
            'password' => (string) $nim,
            'praktikum' => [$slug],
            'praktikum_plug' => [$slug => $plug],
            'praktikum_kelompok' => $kelompok === null ? [] : [$slug => $kelompok],
            'is_asisten' => $isAsisten,
            'is_active_asisten' => $isAsisten,
            'is_active_user' => true,
            'pengampu_praktikum' => $isAsisten ? [$slug] : [],
            'pengampu_plug' => $pengampuPlug ?? [],
        ]);
    }
}

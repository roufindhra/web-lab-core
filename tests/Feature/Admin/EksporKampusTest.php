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
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class EksporKampusTest extends TestCase
{
    use RefreshDatabase;

    public function test_exam_and_pertemuan_are_aggregated_into_campus_columns(): void
    {
        Sanctum::actingAs($this->makeDosen());
        $praktikum = $this->makePraktikum();
        $slug = $praktikum->praktikum_slug;

        $budi = $this->makeMahasiswa(117250001, $slug, 'Plug A', '1');
        $ani = $this->makeMahasiswa(117250002, $slug, 'Plug A', '2');

        $exam = $this->postJson("/api/admin/praktikum/{$slug}/ujian", [
            'nama' => 'UAS',
            'tipe' => 'uas',
            'plug' => 'Plug A',
            'status' => 'draft',
            'komponen' => [
                $this->komponen('k1', 'ets', 'ETS', 'ets', 50),
                $this->komponen('k2', 'eas', 'EAS', 'eas', 50),
            ],
            'logika' => ['normalisasi' => '0-100', 'pembulatan' => 0, 'kkm' => 60],
        ])->assertCreated()->json('id');

        $this->putJson("/api/admin/praktikum/{$slug}/ujian/{$exam}/nilai", [
            'perubahan' => [
                ['cakupan' => 'individu', 'entitas' => (string) $budi->id, 'komponen' => 'ets', 'nilai' => '80'],
                ['cakupan' => 'individu', 'entitas' => (string) $budi->id, 'komponen' => 'eas', 'nilai' => '90'],
                ['cakupan' => 'individu', 'entitas' => (string) $ani->id, 'komponen' => 'ets', 'nilai' => '70'],
                ['cakupan' => 'individu', 'entitas' => (string) $ani->id, 'komponen' => 'eas', 'nilai' => '60'],
            ],
        ])->assertOk();

        $materi = PraktikumKurikulum::create([
            'praktikum_id' => $praktikum->id,
            'materi_id' => 1,
            'materi_nama' => 'Proyek',
            'deskripsi' => '-',
            'is_active' => true,
        ]);

        $pertemuan = PraktikumPertemuan::create([
            'praktikum_id' => $praktikum->id,
            'materi_id' => $materi->id,
            'nomor' => 1,
            'tanggal_mulai' => '2026-09-01',
            'tanggal_selesai' => null,
            'bobot' => 50,
            'parameter' => [
                ['nama' => 'Proyek', 'bobot' => 100, 'kategoriResmi' => 'project_based'],
            ],
        ]);

        PraktikumNilai::create([
            'pertemuan_id' => $pertemuan->id,
            'mahasiswa_id' => $budi->id,
            'nilai' => ['Proyek' => 85],
        ]);
        PraktikumNilai::create([
            'pertemuan_id' => $pertemuan->id,
            'mahasiswa_id' => $ani->id,
            'nilai' => ['Proyek' => 75],
        ]);

        $this->putJson("/api/admin/praktikum/{$slug}/ekspor-kampus/pengaturan", [
            'bobot' => [
                'case_based' => 0,
                'project_based' => 20,
                'tugas' => 0,
                'kuis' => 0,
                'ets' => 40,
                'eas' => 40,
            ],
        ])->assertOk();

        $response = $this->get("/api/admin/praktikum/{$slug}/ekspor-kampus/download");
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'kampus-');
        file_put_contents($path, $response->getContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        $this->assertSame('No', $sheet->getCell('A5')->getValue());
        $this->assertSame('NIM', $sheet->getCell('B5')->getValue());
        $this->assertSame(117250001, (int) $sheet->getCell('B7')->getValue());
        $this->assertSame('Mahasiswa 117250001', $sheet->getCell('C7')->getValue());
        $this->assertSame(85.0, (float) $sheet->getCell('E7')->getValue());
        $this->assertNull($sheet->getCell('D7')->getValue());
        $this->assertSame(80.0, (float) $sheet->getCell('H7')->getValue());
        $this->assertSame(90.0, (float) $sheet->getCell('I7')->getValue());
        $this->assertSame(85.0, (float) $sheet->getCell('J7')->getValue());
        $this->assertSame('A', $sheet->getCell('K7')->getValue());

        $this->assertSame(117250002, (int) $sheet->getCell('B8')->getValue());
        $this->assertSame(67.0, (float) $sheet->getCell('J8')->getValue());
        $this->assertSame('BC', $sheet->getCell('K8')->getValue());
    }

    public function test_total_bobot_must_be_100(): void
    {
        Sanctum::actingAs($this->makeDosen());
        $praktikum = $this->makePraktikum();

        $this->putJson(
            "/api/admin/praktikum/{$praktikum->praktikum_slug}/ekspor-kampus/pengaturan",
            [
                'bobot' => [
                    'case_based' => 10,
                    'project_based' => 20,
                    'tugas' => 20,
                    'kuis' => 10,
                    'ets' => 20,
                    'eas' => 10,
                ],
            ],
        )->assertUnprocessable();
    }

    public function test_global_huruf_mutu_can_be_updated(): void
    {
        Sanctum::actingAs($this->makeDosen());

        $this->putJson('/api/admin/pengaturan/penilaian', [
            'huruf_mutu' => [
                ['min' => 90, 'huruf' => 'A'],
                ['min' => 0, 'huruf' => 'E'],
            ],
        ])->assertOk();

        $this->getJson('/api/admin/pengaturan/penilaian')
            ->assertOk()
            ->assertJsonPath('huruf_mutu.0.min', 90)
            ->assertJsonPath('huruf_mutu.0.huruf', 'A');
    }

    /**
     * @return array<string, mixed>
     */
    private function komponen(string $id, string $key, string $label, string $kategori, int $bobot): array
    {
        return [
            'id' => $id,
            'key' => $key,
            'label' => $label,
            'tipe' => 'angka',
            'cakupan' => 'individu',
            'bobot' => $bobot,
            'min' => 0,
            'max' => 100,
            'opsi' => [],
            'aturanWaktu' => [],
            'labelMin' => '',
            'labelMax' => '',
            'kategoriResmi' => $kategori,
            'wajib' => true,
            'deskripsi' => '',
        ];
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

        $praktikum->jadwal()->create([
            'plug' => 'Plug A',
            'hari' => 'Senin',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
            'is_active' => true,
        ]);

        return $praktikum;
    }

    private function makeMahasiswa(int $nim, string $slug, string $plug, ?string $kelompok): Mahasiswa
    {
        return Mahasiswa::create([
            'nama' => 'Mahasiswa '.$nim,
            'nim' => $nim,
            'surel' => $nim.'@student.upnyk.ac.id',
            'angkatan' => 2025,
            'password' => (string) $nim,
            'praktikum' => [$slug],
            'praktikum_plug' => [$slug => $plug],
            'praktikum_kelompok' => $kelompok === null ? [] : [$slug => $kelompok],
            'is_asisten' => false,
            'is_active_asisten' => false,
            'is_active_user' => true,
            'pengampu_praktikum' => [],
            'pengampu_plug' => [],
        ]);
    }
}

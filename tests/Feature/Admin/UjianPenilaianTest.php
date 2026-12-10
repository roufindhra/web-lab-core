<?php

namespace Tests\Feature\Admin;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\Praktikum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UjianPenilaianTest extends TestCase
{
    use RefreshDatabase;

    public function test_dosen_can_create_exam_save_scores_and_get_computed_status(): void
    {
        Sanctum::actingAs($this->makeDosen());
        $praktikum = $this->makePraktikum();
        $slug = $praktikum->praktikum_slug;

        $budi = $this->makeMahasiswa(117250001, $slug, 'Plug A', '1');
        $ani = $this->makeMahasiswa(117250002, $slug, 'Plug A', '2');
        $cici = $this->makeMahasiswa(117250003, $slug, 'Plug A', '2');

        $exam = $this->createExam($slug);

        $this->putJson($this->nilaiUri($slug, $exam), [
            'perubahan' => [
                ['cakupan' => 'individu', 'entitas' => (string) $budi->id, 'komponen' => 'nilai', 'nilai' => '80'],
                ['cakupan' => 'individu', 'entitas' => (string) $ani->id, 'komponen' => 'nilai', 'nilai' => '50'],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('praktikum_ujian_nilai', [
            'ujian_id' => $exam,
            'entitas_key' => 'individu:'.$budi->id,
        ]);

        $section = $this->section($this->getJson($this->sheetUri($slug, $exam))->json('sections'), 'individu');

        $rows = collect($section['baris'])->keyBy('key');

        $this->assertSame(80.0, (float) $rows[(string) $budi->id]['subtotal']);
        $this->assertSame('lulus', $rows[(string) $budi->id]['status']);
        $this->assertSame(50.0, (float) $rows[(string) $ani->id]['subtotal']);
        $this->assertSame('gagal', $rows[(string) $ani->id]['status']);
        $this->assertNull($rows[(string) $cici->id]['subtotal']);
        $this->assertSame('belum', $rows[(string) $cici->id]['status']);
        $this->assertSame(3, $section['totalBaris']);
    }

    public function test_exam_can_be_created_without_components(): void
    {
        Sanctum::actingAs($this->makeDosen());
        $praktikum = $this->makePraktikum();
        $slug = $praktikum->praktikum_slug;

        $this->postJson("/api/admin/praktikum/{$slug}/ujian", [
            'nama' => 'Ujian Baru',
            'tipe' => 'uas',
            'plug' => null,
            'status' => 'draft',
            'komponen' => [],
            'logika' => ['normalisasi' => '0-100', 'pembulatan' => 0, 'kkm' => 60],
        ])
            ->assertCreated()
            ->assertJsonPath('komponen', []);
    }

    public function test_sheet_filter_and_sort_are_processed_server_side(): void
    {
        Sanctum::actingAs($this->makeDosen());
        $praktikum = $this->makePraktikum();
        $slug = $praktikum->praktikum_slug;

        $budi = $this->makeMahasiswa(117250001, $slug, 'Plug A', '1');
        $ani = $this->makeMahasiswa(117250002, $slug, 'Plug A', '2');
        $this->makeMahasiswa(117250003, $slug, 'Plug A', '2');

        $exam = $this->createExam($slug);

        $this->putJson($this->nilaiUri($slug, $exam), [
            'perubahan' => [
                ['cakupan' => 'individu', 'entitas' => (string) $budi->id, 'komponen' => 'nilai', 'nilai' => '80'],
                ['cakupan' => 'individu', 'entitas' => (string) $ani->id, 'komponen' => 'nilai', 'nilai' => '50'],
            ],
        ])->assertOk();

        $filters = json_encode(['individu' => ['komponen:k1' => ['50', '80']]], JSON_THROW_ON_ERROR);
        $sorts = json_encode(['individu' => [['key' => 'komponen:k1', 'direction' => 'desc']]], JSON_THROW_ON_ERROR);

        $response = $this->getJson(
            $this->sheetUri($slug, $exam).'?'.http_build_query([
                'filters' => $filters,
                'sorts' => $sorts,
            ]),
        )->assertOk();

        $section = $this->section($response->json('sections'), 'individu');

        $this->assertSame(3, $section['totalBaris']);
        $this->assertCount(2, $section['baris']);
        $this->assertSame((string) $budi->id, $section['baris'][0]['key']);
        $this->assertSame((string) $ani->id, $section['baris'][1]['key']);
    }

    public function test_timer_score_is_interpolated_on_server(): void
    {
        Sanctum::actingAs($this->makeDosen());
        $praktikum = $this->makePraktikum();
        $slug = $praktikum->praktikum_slug;
        $budi = $this->makeMahasiswa(117250001, $slug, 'Plug A', '1');

        $exam = $this->createExam($slug, [
            [
                'id' => 'k1',
                'key' => 'waktu',
                'label' => 'Waktu',
                'tipe' => 'timer',
                'cakupan' => 'individu',
                'bobot' => 100,
                'aturanWaktu' => [
                    ['detik' => 120, 'nilai' => 100],
                    ['detik' => 150, 'nilai' => 85],
                    ['detik' => 180, 'nilai' => 60],
                ],
            ],
        ]);

        $this->putJson($this->nilaiUri($slug, $exam), [
            'perubahan' => [
                ['cakupan' => 'individu', 'entitas' => (string) $budi->id, 'komponen' => 'waktu', 'nilai' => '150'],
            ],
        ])->assertOk();

        $section = $this->section($this->getJson($this->sheetUri($slug, $exam))->json('sections'), 'individu');

        $this->assertSame(85.0, (float) $section['baris'][0]['subtotal']);
        $this->assertSame('lulus', $section['baris'][0]['status']);
    }

    public function test_exam_show_recap_and_template_endpoints(): void
    {
        Sanctum::actingAs($this->makeDosen());
        $praktikum = $this->makePraktikum();
        $slug = $praktikum->praktikum_slug;
        $budi = $this->makeMahasiswa(117250001, $slug, 'Plug A', '1');

        $exam = $this->createExam($slug);

        $this->putJson($this->nilaiUri($slug, $exam), [
            'perubahan' => [
                ['cakupan' => 'individu', 'entitas' => (string) $budi->id, 'komponen' => 'nilai', 'nilai' => '80'],
            ],
        ])->assertOk();

        $this->getJson("/api/admin/praktikum/{$slug}/ujian/{$exam}")
            ->assertOk()
            ->assertJsonPath('id', $exam);

        $this->getJson("/api/admin/praktikum/{$slug}/ujian/{$exam}/rekap")
            ->assertOk()
            ->assertJsonPath('data.0.nama', 'Mahasiswa 117250001')
            ->assertJsonPath('data.0.nilai', 80)
            ->assertJsonPath('data.0.status', 'lulus');

        $template = $this->postJson("/api/admin/praktikum/{$slug}/ujian-template", [
            'nama' => 'Template Uji',
            'scope' => 'praktikum',
            'komponen' => [$this->komponenAngka()],
            'logika' => ['normalisasi' => '0-100', 'pembulatan' => 0, 'kkm' => 60],
        ])->assertCreated();

        $this->getJson("/api/admin/praktikum/{$slug}/ujian-template")
            ->assertOk()
            ->assertJsonPath('data.0.id', $template->json('id'));
    }

    public function test_asisten_cannot_manage_exam_outside_their_plug(): void
    {
        $praktikum = $this->makePraktikum();
        $slug = $praktikum->praktikum_slug;

        $asisten = $this->makeMahasiswa(
            117250099,
            $slug,
            'Plug A',
            '1',
            isAsisten: true,
            pengampuPlug: [$slug => ['Plug B']],
        );

        Sanctum::actingAs($asisten);

        $this->postJson("/api/admin/praktikum/{$slug}/ujian", [
            'nama' => 'UAS',
            'tipe' => 'uas',
            'plug' => 'Plug A',
            'status' => 'draft',
            'komponen' => [$this->komponenAngka()],
            'logika' => ['normalisasi' => '0-100', 'pembulatan' => 0, 'kkm' => 60],
        ])->assertForbidden();
    }

    private function createExam(string $slug, ?array $komponen = null): int
    {
        $response = $this->postJson("/api/admin/praktikum/{$slug}/ujian", [
            'nama' => 'Ujian Akhir',
            'tipe' => 'uas',
            'plug' => 'Plug A',
            'tanggal' => '2026-12-10',
            'status' => 'draft',
            'komponen' => $komponen ?? [$this->komponenAngka()],
            'logika' => ['normalisasi' => '0-100', 'pembulatan' => 0, 'kkm' => 60],
        ])->assertCreated();

        return (int) $response->json('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function komponenAngka(): array
    {
        return [
            'id' => 'k1',
            'key' => 'nilai',
            'label' => 'Nilai',
            'tipe' => 'angka',
            'cakupan' => 'individu',
            'bobot' => 100,
            'min' => 0,
            'max' => 100,
            'opsi' => [],
            'aturanWaktu' => [],
            'labelMin' => '',
            'labelMax' => '',
            'wajib' => true,
            'deskripsi' => '',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<string, mixed>
     */
    private function section(array $sections, string $cakupan): array
    {
        return collect($sections)->firstWhere('cakupan', $cakupan);
    }

    private function sheetUri(string $slug, int $exam): string
    {
        return "/api/admin/praktikum/{$slug}/ujian/{$exam}/sheet";
    }

    private function nilaiUri(string $slug, int $exam): string
    {
        return "/api/admin/praktikum/{$slug}/ujian/{$exam}/nilai";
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

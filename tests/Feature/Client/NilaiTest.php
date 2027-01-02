<?php

namespace Tests\Feature\Client;

use App\Models\Mahasiswa;
use App\Models\Praktikum;
use App\Models\PraktikumKurikulum;
use App\Models\PraktikumNilai;
use App\Models\PraktikumPertemuan;
use App\Models\PraktikumTugas;
use App\Models\PraktikumTugasNilai;
use App\Models\PraktikumUjian;
use App\Models\PraktikumUjianNilai;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NilaiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_grades(): void
    {
        $this->getJson('/api/client/nilai')->assertUnauthorized();
    }

    public function test_client_gets_own_praktikum_and_latest_grades(): void
    {
        $praktikum = $this->makePraktikum();
        $mahasiswa = $this->makeMahasiswa(117250001, 'Plug A', '1');
        $materi = $this->makeMateri($praktikum);

        $pertemuan = $this->makePertemuan(
            $praktikum,
            $materi,
            1,
            now()->subDays(8)->toDateString(),
            now()->subDays(8)->toDateString(),
            [
                ['nama' => 'Kehadiran', 'bobot' => 20],
                ['nama' => 'Laporan', 'bobot' => 80],
            ],
        );

        PraktikumNilai::create([
            'pertemuan_id' => $pertemuan->id,
            'mahasiswa_id' => $mahasiswa->id,
            'nilai' => ['Kehadiran' => 100, 'Laporan' => 80],
        ]);

        $ujian = $this->makeUjian(
            $praktikum,
            [$this->komponenAngka()],
            'selesai',
            'Plug A',
            now()->subDay()->toDateString(),
            'UTS',
        );

        PraktikumUjianNilai::create([
            'ujian_id' => $ujian->id,
            'entitas_key' => 'individu:'.$mahasiswa->id,
            'nilai' => ['nilai' => 90],
        ]);

        Sanctum::actingAs($mahasiswa);

        $data = $this->getJson('/api/client/nilai')->assertOk()->json('data');

        $this->assertCount(1, $data);
        $this->assertSame('sig', $data[0]['praktikum']['slug']);
        $this->assertSame('Plug A', $data[0]['plug']);
        $this->assertSame('1', $data[0]['kelompok']);
        $this->assertCount(2, $data[0]['nilai_terbaru']);
        $this->assertSame('ujian', $data[0]['nilai_terbaru'][0]['tipe']);
        $this->assertSame(90.0, (float) $data[0]['nilai_terbaru'][0]['nilai']);
        $this->assertSame('pertemuan', $data[0]['nilai_terbaru'][1]['tipe']);
        $this->assertSame(84.0, (float) $data[0]['nilai_terbaru'][1]['nilai']);
    }

    public function test_pertemuan_grade_is_hidden_until_one_week_after_end_date(): void
    {
        $praktikum = $this->makePraktikum();
        $mahasiswa = $this->makeMahasiswa(117250001, 'Plug A', '1');
        $materi = $this->makeMateri($praktikum);

        $hidden = $this->makePertemuan(
            $praktikum,
            $materi,
            1,
            now()->subDays(6)->toDateString(),
            now()->subDays(6)->toDateString(),
            [['nama' => 'Nilai', 'bobot' => 100]],
        );
        PraktikumNilai::create([
            'pertemuan_id' => $hidden->id,
            'mahasiswa_id' => $mahasiswa->id,
            'nilai' => ['Nilai' => 95],
        ]);

        $visible = $this->makePertemuan(
            $praktikum,
            $materi,
            2,
            now()->subDays(8)->toDateString(),
            now()->subDays(8)->toDateString(),
            [['nama' => 'Nilai', 'bobot' => 100]],
        );
        PraktikumNilai::create([
            'pertemuan_id' => $visible->id,
            'mahasiswa_id' => $mahasiswa->id,
            'nilai' => ['Nilai' => 80],
        ]);

        Sanctum::actingAs($mahasiswa);

        $data = $this->getJson('/api/client/nilai/sig')->assertOk()->json('data');
        $rows = collect($data['pertemuan'])->keyBy('nomor');

        $this->assertFalse($rows[1]['tersedia']);
        $this->assertNull($rows[1]['total']);
        $this->assertSame([], $rows[1]['parameter']);
        $this->assertTrue($rows[2]['tersedia']);
        $this->assertSame(80.0, (float) $rows[2]['total']);
    }

    public function test_pertemuan_without_end_date_uses_start_date_for_visibility(): void
    {
        $praktikum = $this->makePraktikum();
        $mahasiswa = $this->makeMahasiswa(117250001, 'Plug A', '1');
        $materi = $this->makeMateri($praktikum);

        $hidden = $this->makePertemuan(
            $praktikum,
            $materi,
            1,
            now()->subDays(6)->toDateString(),
            null,
            [['nama' => 'Nilai', 'bobot' => 100]],
        );
        PraktikumNilai::create([
            'pertemuan_id' => $hidden->id,
            'mahasiswa_id' => $mahasiswa->id,
            'nilai' => ['Nilai' => 70],
        ]);

        $visible = $this->makePertemuan(
            $praktikum,
            $materi,
            2,
            now()->subDays(8)->toDateString(),
            null,
            [['nama' => 'Nilai', 'bobot' => 100]],
        );
        PraktikumNilai::create([
            'pertemuan_id' => $visible->id,
            'mahasiswa_id' => $mahasiswa->id,
            'nilai' => ['Nilai' => 88],
        ]);

        Sanctum::actingAs($mahasiswa);

        $data = $this->getJson('/api/client/nilai/sig')->assertOk()->json('data');
        $rows = collect($data['pertemuan'])->keyBy('nomor');

        $this->assertFalse($rows[1]['tersedia']);
        $this->assertNull($rows[1]['total']);
        $this->assertTrue($rows[2]['tersedia']);
        $this->assertSame(88.0, (float) $rows[2]['total']);
    }

    public function test_only_finished_exams_for_student_plug_are_returned(): void
    {
        $praktikum = $this->makePraktikum();
        $mahasiswa = $this->makeMahasiswa(117250001, 'Plug A', '1');
        $komponen = [$this->komponenAngka()];

        $this->makeUjian($praktikum, $komponen, 'selesai', 'Plug A', '2026-12-01', 'UTS Plug A');
        $this->makeUjian($praktikum, $komponen, 'selesai', 'Plug B', '2026-12-02', 'UTS Plug B');
        $this->makeUjian($praktikum, $komponen, 'selesai', null, '2026-12-03', 'UTS Semua Plug');
        $this->makeUjian($praktikum, $komponen, 'draft', 'Plug A', '2026-12-04', 'Draft');
        $this->makeUjian($praktikum, $komponen, 'aktif', null, '2026-12-05', 'Aktif');

        Sanctum::actingAs($mahasiswa);

        $data = $this->getJson('/api/client/nilai/sig')->assertOk()->json('data');
        $nama = array_column($data['ujian'], 'nama');

        $this->assertCount(2, $nama);
        $this->assertContains('UTS Plug A', $nama);
        $this->assertContains('UTS Semua Plug', $nama);
        $this->assertNotContains('UTS Plug B', $nama);
        $this->assertNotContains('Draft', $nama);
        $this->assertNotContains('Aktif', $nama);
    }

    public function test_group_and_plug_component_scores_are_resolved_for_the_student(): void
    {
        $praktikum = $this->makePraktikum();
        $mahasiswa = $this->makeMahasiswa(117250001, 'Plug A', '1');
        $other = $this->makeMahasiswa(117250002, 'Plug A', '2');

        $ujian = $this->makeUjian($praktikum, [
            $this->komponenAngka('i', 'individu', 40),
            $this->komponenAngka('k', 'kelompok', 30),
            $this->komponenAngka('p', 'plug', 30),
        ], 'selesai', 'Plug A', '2026-12-01', 'UAS', 75);

        PraktikumUjianNilai::create([
            'ujian_id' => $ujian->id,
            'entitas_key' => 'individu:'.$mahasiswa->id,
            'nilai' => ['i' => 80],
        ]);
        PraktikumUjianNilai::create([
            'ujian_id' => $ujian->id,
            'entitas_key' => 'individu:'.$other->id,
            'nilai' => ['i' => 100],
        ]);
        PraktikumUjianNilai::create([
            'ujian_id' => $ujian->id,
            'entitas_key' => 'kelompok:Plug A::1',
            'nilai' => ['k' => 90],
        ]);
        PraktikumUjianNilai::create([
            'ujian_id' => $ujian->id,
            'entitas_key' => 'plug:Plug A',
            'nilai' => ['p' => 70],
        ]);

        Sanctum::actingAs($mahasiswa);

        $data = $this->getJson('/api/client/nilai/sig')->assertOk()->json('data');
        $hasil = $data['ujian'][0];
        $komponen = collect($hasil['komponen'])->keyBy('sumber');

        $this->assertSame(80.0, (float) $hasil['nilai']);
        $this->assertSame('lulus', $hasil['status_kelulusan']);
        $this->assertSame('80', $komponen['individu']['nilai_tampilan']);
        $this->assertSame('90', $komponen['kelompok']['nilai_tampilan']);
        $this->assertSame('70', $komponen['plug']['nilai_tampilan']);
    }

    public function test_exam_score_includes_checkbox_and_pilihan_but_not_teks(): void
    {
        $praktikum = $this->makePraktikum();
        $mahasiswa = $this->makeMahasiswa(117250001, 'Plug A', '1');

        $ujian = $this->makeUjian($praktikum, [
            [
                'id' => 'hadir',
                'key' => 'hadir',
                'label' => 'Kehadiran',
                'tipe' => 'checkbox',
                'cakupan' => 'individu',
                'bobot' => 30,
            ],
            [
                'id' => 'jawab',
                'key' => 'jawab',
                'label' => 'Jawaban',
                'tipe' => 'pilihan',
                'cakupan' => 'individu',
                'bobot' => 70,
                'opsi' => [
                    ['label' => 'Benar', 'nilai' => 100],
                    ['label' => 'Salah', 'nilai' => 25],
                ],
            ],
            [
                'id' => 'catatan',
                'key' => 'catatan',
                'label' => 'Catatan',
                'tipe' => 'teks',
                'cakupan' => 'individu',
                'bobot' => 0,
                'wajib' => false,
            ],
        ], 'selesai', 'Plug A', '2026-12-01', 'UAS');

        PraktikumUjianNilai::create([
            'ujian_id' => $ujian->id,
            'entitas_key' => 'individu:'.$mahasiswa->id,
            'nilai' => ['hadir' => true, 'jawab' => 'Salah', 'catatan' => 'Perlu latihan'],
        ]);

        Sanctum::actingAs($mahasiswa);

        $data = $this->getJson('/api/client/nilai/sig')->assertOk()->json('data');
        $hasil = $data['ujian'][0];

        // (100 * 30% + 25 * 70%) = 47.5, dibulatkan 0 desimal menjadi 48.
        $this->assertSame(48.0, (float) $hasil['nilai']);
        $this->assertSame('gagal', $hasil['status_kelulusan']);

        $komponen = collect($hasil['komponen'])->keyBy('key');

        $this->assertSame('Ya', $komponen['hadir']['nilai_tampilan']);
        $this->assertSame('Salah', $komponen['jawab']['nilai_tampilan']);
    }

    public function test_client_gets_numeric_and_approval_tugas_for_their_plug(): void
    {
        $praktikum = $this->makePraktikum();
        $mahasiswa = $this->makeMahasiswa(117250001, 'Plug A', '1');

        $numeric = PraktikumTugas::create([
            'praktikum_id' => $praktikum->id,
            'pertemuan_id' => null,
            'nama' => 'Laporan 1',
            'deskripsi' => 'Laporan praktikum pertama.',
            'jenis' => 'laporan_praktikum',
            'cakupan' => 'individu',
            'plug' => 'Plug A',
            'tanggal' => '2026-12-10',
            'status' => 'aktif',
            'mode_penilaian' => 'nilai',
            'parameter' => [
                ['nama' => 'Isi', 'bobot' => 40, 'kategoriResmi' => 'tugas'],
                ['nama' => 'Format', 'bobot' => 60, 'kategoriResmi' => 'tugas'],
            ],
        ]);

        PraktikumTugasNilai::create([
            'tugas_id' => $numeric->id,
            'mahasiswa_id' => $mahasiswa->id,
            'nilai' => ['Isi' => 80, 'Format' => 90],
        ]);

        $approval = PraktikumTugas::create([
            'praktikum_id' => $praktikum->id,
            'pertemuan_id' => null,
            'nama' => 'Progress Laporan',
            'deskripsi' => null,
            'jenis' => 'laporan_praktikum',
            'cakupan' => 'kelompok',
            'plug' => null,
            'tanggal' => null,
            'status' => 'aktif',
            'mode_penilaian' => 'persetujuan',
            'parameter' => [],
        ]);

        PraktikumTugasNilai::create([
            'tugas_id' => $approval->id,
            'mahasiswa_id' => $mahasiswa->id,
            'nilai' => null,
            'status' => 'approved',
            'catatan' => 'Sudah lengkap',
        ]);

        PraktikumTugas::create([
            'praktikum_id' => $praktikum->id,
            'pertemuan_id' => null,
            'nama' => 'Draft Tugas',
            'deskripsi' => null,
            'jenis' => 'tugas',
            'cakupan' => 'individu',
            'plug' => 'Plug A',
            'tanggal' => null,
            'status' => 'draft',
            'mode_penilaian' => 'nilai',
            'parameter' => [
                ['nama' => 'Nilai', 'bobot' => 100, 'kategoriResmi' => 'tugas'],
            ],
        ]);

        PraktikumTugas::create([
            'praktikum_id' => $praktikum->id,
            'pertemuan_id' => null,
            'nama' => 'Tugas Plug B',
            'deskripsi' => null,
            'jenis' => 'tugas',
            'cakupan' => 'individu',
            'plug' => 'Plug B',
            'tanggal' => null,
            'status' => 'aktif',
            'mode_penilaian' => 'nilai',
            'parameter' => [
                ['nama' => 'Nilai', 'bobot' => 100, 'kategoriResmi' => 'tugas'],
            ],
        ]);

        Sanctum::actingAs($mahasiswa);

        $data = $this->getJson('/api/client/nilai/sig')->assertOk()->json('data');

        $this->assertCount(2, $data['tugas']);

        $tugas = collect($data['tugas'])->keyBy('nama');

        $this->assertSame(86.0, (float) $tugas['Laporan 1']['total']);
        $this->assertCount(2, $tugas['Laporan 1']['parameter']);
        $this->assertSame(80.0, (float) $tugas['Laporan 1']['parameter'][0]['nilai']);

        $this->assertSame('persetujuan', $tugas['Progress Laporan']['mode_penilaian']);
        $this->assertSame('approved', $tugas['Progress Laporan']['status_persetujuan']);
        $this->assertSame('Sudah lengkap', $tugas['Progress Laporan']['catatan']);
    }

    public function test_client_cannot_view_praktikum_they_are_not_enrolled_in(): void
    {
        $this->makePraktikum();
        $lain = $this->makePraktikum('lain');
        $mahasiswa = $this->makeMahasiswa(117250001, 'Plug A', '1');

        Sanctum::actingAs($mahasiswa);

        $this->getJson("/api/client/nilai/{$lain->praktikum_slug}")->assertNotFound();
    }

    private function makePraktikum(string $slug = 'sig'): Praktikum
    {
        $praktikum = Praktikum::create([
            'praktikum_label' => 'Sistem Geospasial',
            'semester' => 'Ganjil 2026/2027',
            'is_active' => true,
            'praktikum_slug' => $slug,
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

    private function makeMahasiswa(int $nim, string $plug, ?string $kelompok): Mahasiswa
    {
        return Mahasiswa::create([
            'nama' => 'Mahasiswa '.$nim,
            'nim' => $nim,
            'surel' => $nim.'@student.upnyk.ac.id',
            'angkatan' => 2026,
            'password' => (string) $nim,
            'praktikum' => ['sig'],
            'praktikum_plug' => ['sig' => $plug],
            'praktikum_kelompok' => $kelompok === null ? [] : ['sig' => $kelompok],
            'is_asisten' => false,
            'is_active_asisten' => false,
            'is_active_user' => true,
            'pengampu_praktikum' => [],
            'pengampu_plug' => [],
        ]);
    }

    private function makeMateri(Praktikum $praktikum): PraktikumKurikulum
    {
        return PraktikumKurikulum::create([
            'praktikum_id' => $praktikum->id,
            'materi_id' => 1,
            'materi_nama' => 'Pengenalan',
            'deskripsi' => 'Materi pengenalan.',
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<int, array{nama: string, bobot: int}>  $parameter
     */
    private function makePertemuan(
        Praktikum $praktikum,
        PraktikumKurikulum $materi,
        int $nomor,
        string $tanggalMulai,
        ?string $tanggalSelesai,
        array $parameter,
    ): PraktikumPertemuan {
        return PraktikumPertemuan::create([
            'praktikum_id' => $praktikum->id,
            'materi_id' => $materi->id,
            'nomor' => $nomor,
            'tanggal_mulai' => $tanggalMulai,
            'tanggal_selesai' => $tanggalSelesai,
            'bobot' => 10,
            'parameter' => $parameter,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $komponen
     */
    private function makeUjian(
        Praktikum $praktikum,
        array $komponen,
        string $status,
        ?string $plug,
        ?string $tanggal,
        string $nama,
        float $kkm = 60,
    ): PraktikumUjian {
        return PraktikumUjian::create([
            'praktikum_id' => $praktikum->id,
            'nama' => $nama,
            'tipe' => 'uts',
            'plug' => $plug,
            'tanggal' => $tanggal,
            'status' => $status,
            'komponen' => $komponen,
            'logika' => ['normalisasi' => '0-100', 'pembulatan' => 0, 'kkm' => $kkm],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function komponenAngka(string $key = 'nilai', string $cakupan = 'individu', int $bobot = 100): array
    {
        return [
            'id' => $key,
            'key' => $key,
            'label' => 'Nilai '.$key,
            'tipe' => 'angka',
            'cakupan' => $cakupan,
            'bobot' => $bobot,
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
}

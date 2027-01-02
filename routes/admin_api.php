<?php

use App\Http\Controllers\Admin\AlatController;
use App\Http\Controllers\Admin\AlatLogController;
use App\Http\Controllers\Admin\AlatTokenController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DosenController;
use App\Http\Controllers\Admin\EksporKampusController;
use App\Http\Controllers\Admin\EksporNilaiController;
use App\Http\Controllers\Admin\HargaSewaController;
use App\Http\Controllers\Admin\KemahKerjaAlokasiController;
use App\Http\Controllers\Admin\KemahKerjaAturanController;
use App\Http\Controllers\Admin\KemahKerjaController;
use App\Http\Controllers\Admin\KemahKerjaKejadianController;
use App\Http\Controllers\Admin\KemahKerjaKelompokController;
use App\Http\Controllers\Admin\KemahKerjaPesertaController;
use App\Http\Controllers\Admin\KemahKerjaRekapController;
use App\Http\Controllers\Admin\KurikulumController;
use App\Http\Controllers\Admin\MahasiswaController;
use App\Http\Controllers\Admin\PeminjamanController;
use App\Http\Controllers\Admin\PengaturanPenilaianController;
use App\Http\Controllers\Admin\PertemuanController;
use App\Http\Controllers\Admin\PraktikumController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\TugasController;
use App\Http\Controllers\Admin\UjianController;
use App\Http\Controllers\Admin\UjianTemplateController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'role:dosen,asisten'])->group(function (): void {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/ubah-password', [ProfileController::class, 'updatePassword']);
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/mahasiswa', [MahasiswaController::class, 'index']);
    Route::put('/mahasiswa/{mahasiswa}', [MahasiswaController::class, 'update']);
    Route::post('/mahasiswa/import', [MahasiswaController::class, 'importCsv']);
    Route::get('/mahasiswa/import/latest', [MahasiswaController::class, 'latestImport']);
    Route::get('/mahasiswa/import/{import}', [MahasiswaController::class, 'importStatus']);
    Route::get('/praktikum', [PraktikumController::class, 'index']);
    Route::get('/alat', [AlatController::class, 'index']);
    Route::post('/alat', [AlatController::class, 'store']);
    Route::put('/alat/{alat}', [AlatController::class, 'update']);
    Route::delete('/alat/{alat}', [AlatController::class, 'destroy']);
    Route::post('/alat-token/claim', [AlatTokenController::class, 'claim'])->middleware('role:asisten');
    Route::get('/peminjaman', [PeminjamanController::class, 'index']);
    Route::get('/peminjaman/alat-options', [PeminjamanController::class, 'alatOptions']);
    Route::put('/peminjaman/{peminjaman}/items', [PeminjamanController::class, 'revisiItems']);
    Route::post('/peminjaman/{peminjaman}/setujui', [PeminjamanController::class, 'setujui']);
    Route::post('/peminjaman/{peminjaman}/tolak', [PeminjamanController::class, 'tolak']);
    Route::post('/peminjaman/{peminjaman}/kembalikan', [PeminjamanController::class, 'kembalikan']);

    Route::middleware('ampu')->group(function (): void {
        Route::get('/praktikum/{praktikum:praktikum_slug}', [PraktikumController::class, 'show']);
        Route::get('/praktikum/{praktikum:praktikum_slug}/plugs/{plug}/mahasiswa', [PraktikumController::class, 'listMahasiswa']);
        Route::put('/praktikum/{praktikum:praktikum_slug}/plugs/{plug}/mahasiswa', [PraktikumController::class, 'syncMahasiswa'])
            ->middleware('ampu-plug');
        Route::put('/praktikum/{praktikum:praktikum_slug}/mahasiswa/{mahasiswa}/kelompok', [PraktikumController::class, 'updateKelompok']);
        Route::put('/praktikum/{praktikum:praktikum_slug}/plugs/{plug}/kelompok', [PraktikumController::class, 'syncKelompok'])
            ->middleware('ampu-plug');
        Route::get('/praktikum/{praktikum:praktikum_slug}/kurikulum', [KurikulumController::class, 'index']);
        Route::post('/praktikum/{praktikum:praktikum_slug}/kurikulum', [KurikulumController::class, 'store']);
        Route::put('/praktikum/{praktikum:praktikum_slug}/kurikulum/reorder', [KurikulumController::class, 'reorder']);
        Route::put('/praktikum/{praktikum:praktikum_slug}/kurikulum/{kurikulum}', [KurikulumController::class, 'update'])->scopeBindings();
        Route::delete('/praktikum/{praktikum:praktikum_slug}/kurikulum/{kurikulum}', [KurikulumController::class, 'destroy'])->scopeBindings();
        Route::post('/praktikum/{praktikum:praktikum_slug}/kurikulum/{kurikulum}/restore', [KurikulumController::class, 'restore'])->scopeBindings();
        Route::get('/praktikum/{praktikum:praktikum_slug}/pertemuan', [PertemuanController::class, 'index']);
        Route::post('/praktikum/{praktikum:praktikum_slug}/pertemuan', [PertemuanController::class, 'store']);
        Route::put('/praktikum/{praktikum:praktikum_slug}/pertemuan/{pertemuan}', [PertemuanController::class, 'update']);
        Route::delete('/praktikum/{praktikum:praktikum_slug}/pertemuan/{pertemuan}', [PertemuanController::class, 'destroy']);
        Route::get('/praktikum/{praktikum:praktikum_slug}/plugs/{plug}/nilai', [PertemuanController::class, 'nilaiPlug']);
        Route::put('/praktikum/{praktikum:praktikum_slug}/plugs/{plug}/pertemuan/{pertemuan}/nilai', [PertemuanController::class, 'saveNilai'])
            ->middleware('ampu-plug');
        Route::get('/praktikum/{praktikum:praktikum_slug}/tugas', [TugasController::class, 'index']);
        Route::post('/praktikum/{praktikum:praktikum_slug}/tugas', [TugasController::class, 'store']);
        Route::put('/praktikum/{praktikum:praktikum_slug}/tugas/{tugas}', [TugasController::class, 'update']);
        Route::delete('/praktikum/{praktikum:praktikum_slug}/tugas/{tugas}', [TugasController::class, 'destroy']);
        Route::get('/praktikum/{praktikum:praktikum_slug}/tugas/{tugas}/nilai', [TugasController::class, 'nilai']);
        Route::put('/praktikum/{praktikum:praktikum_slug}/tugas/{tugas}/nilai', [TugasController::class, 'simpanNilai']);
        Route::put('/praktikum/{praktikum:praktikum_slug}/tugas/{tugas}/kontribusi', [TugasController::class, 'simpanKontribusi']);
        Route::get('/praktikum/{praktikum:praktikum_slug}/ujian', [UjianController::class, 'index']);
        Route::post('/praktikum/{praktikum:praktikum_slug}/ujian', [UjianController::class, 'store']);
        Route::get('/praktikum/{praktikum:praktikum_slug}/ujian/{ujian}', [UjianController::class, 'show']);
        Route::get('/praktikum/{praktikum:praktikum_slug}/ujian/{ujian}/sheet', [UjianController::class, 'sheet']);
        Route::get('/praktikum/{praktikum:praktikum_slug}/ujian/{ujian}/rekap', [UjianController::class, 'rekap']);
        Route::put('/praktikum/{praktikum:praktikum_slug}/ujian/{ujian}', [UjianController::class, 'update']);
        Route::delete('/praktikum/{praktikum:praktikum_slug}/ujian/{ujian}', [UjianController::class, 'destroy']);
        Route::put('/praktikum/{praktikum:praktikum_slug}/ujian/{ujian}/nilai', [UjianController::class, 'simpanNilai']);
        Route::get('/praktikum/{praktikum:praktikum_slug}/ujian-template', [UjianTemplateController::class, 'index']);
        Route::post('/praktikum/{praktikum:praktikum_slug}/ujian-template', [UjianTemplateController::class, 'store']);
        Route::delete('/praktikum/{praktikum:praktikum_slug}/ujian-template/{template}', [UjianTemplateController::class, 'destroy']);
        Route::get('/praktikum/{praktikum:praktikum_slug}/ekspor-kampus/pengaturan', [EksporKampusController::class, 'pengaturan']);
        Route::get('/praktikum/{praktikum:praktikum_slug}/ekspor-kampus/distribusi', [EksporKampusController::class, 'distribusi']);
        Route::post('/praktikum/{praktikum:praktikum_slug}/ekspor-kampus/preview', [EksporKampusController::class, 'preview']);
        Route::put('/praktikum/{praktikum:praktikum_slug}/ekspor-kampus/pengaturan', [EksporKampusController::class, 'simpanPengaturan']);
        Route::get('/praktikum/{praktikum:praktikum_slug}/ekspor-kampus/download', [EksporKampusController::class, 'download']);
        Route::get('/praktikum/{praktikum:praktikum_slug}/ekspor-nilai', [EksporNilaiController::class, 'download']);
    });

    Route::get('/kemah-kerja', [KemahKerjaController::class, 'index']);
    Route::get('/kemah-kerja/{kegiatan:slug}', [KemahKerjaController::class, 'show'])
        ->middleware('ampu-kemah-kerja');
    Route::put('/kemah-kerja/{kegiatan}', [KemahKerjaController::class, 'update'])
        ->middleware('ampu-kemah-kerja');

    Route::middleware('ampu-kemah-kerja')
        ->prefix('/kemah-kerja/{kegiatan:slug}')
        ->group(function (): void {
            Route::get('/kelompok', [KemahKerjaKelompokController::class, 'index']);
            Route::post('/kelompok', [KemahKerjaKelompokController::class, 'store']);
            Route::post('/kelompok/generate', [KemahKerjaKelompokController::class, 'generate']);
            Route::put('/kelompok/{kelompok}', [KemahKerjaKelompokController::class, 'update']);
            Route::delete('/kelompok/{kelompok}', [KemahKerjaKelompokController::class, 'destroy']);

            Route::get('/peserta', [KemahKerjaPesertaController::class, 'index']);
            Route::post('/peserta', [KemahKerjaPesertaController::class, 'store']);
            Route::put('/peserta/kelompok', [KemahKerjaPesertaController::class, 'syncKelompok']);
            Route::put('/peserta/{peserta}', [KemahKerjaPesertaController::class, 'update']);
            Route::delete('/peserta/{peserta}', [KemahKerjaPesertaController::class, 'destroy']);

            Route::get('/aturan', [KemahKerjaAturanController::class, 'index']);
            Route::post('/aturan', [KemahKerjaAturanController::class, 'store']);
            Route::put('/aturan/{aturan}', [KemahKerjaAturanController::class, 'update']);
            Route::delete('/aturan/{aturan}', [KemahKerjaAturanController::class, 'destroy']);

            Route::get('/kejadian', [KemahKerjaKejadianController::class, 'index']);
            Route::post('/kejadian', [KemahKerjaKejadianController::class, 'store']);
            Route::put('/kejadian/{kejadian}', [KemahKerjaKejadianController::class, 'update']);
            Route::delete('/kejadian/{kejadian}', [KemahKerjaKejadianController::class, 'destroy']);

            Route::get('/alokasi', [KemahKerjaAlokasiController::class, 'index']);
            Route::put('/alokasi', [KemahKerjaAlokasiController::class, 'save']);

            Route::get('/rekap', [KemahKerjaRekapController::class, 'index']);
        });

    Route::middleware('role:dosen')->group(function (): void {
        Route::post('/kemah-kerja', [KemahKerjaController::class, 'store']);
        Route::delete('/kemah-kerja/{kegiatan}', [KemahKerjaController::class, 'destroy']);
        Route::get('/dosen', [DosenController::class, 'index']);
        Route::get('/dosen', [DosenController::class, 'index']);
        Route::post('/dosen', [DosenController::class, 'store']);
        Route::put('/dosen/{dosen}', [DosenController::class, 'update']);
        Route::delete('/dosen/{dosen}', [DosenController::class, 'destroy']);
        Route::post('/dosen/{dosen}/reset-password', [DosenController::class, 'resetPassword']);
        Route::put('/mahasiswa/{mahasiswa}/asisten', [MahasiswaController::class, 'updateAsisten']);
        Route::put('/mahasiswa/{mahasiswa}/status', [MahasiswaController::class, 'updateStatus']);
        Route::post('/mahasiswa/{mahasiswa}/reset-password', [MahasiswaController::class, 'resetPassword']);
        Route::post('/praktikum', [PraktikumController::class, 'store']);
        Route::put('/praktikum/{praktikum}', [PraktikumController::class, 'update']);
        Route::delete('/praktikum/{praktikum}', [PraktikumController::class, 'destroy']);
        Route::get('/alat-log', [AlatLogController::class, 'index']);
        Route::get('/alat-token', [AlatTokenController::class, 'index']);
        Route::post('/alat-token', [AlatTokenController::class, 'store']);
        Route::post('/alat-token/{token}/revoke', [AlatTokenController::class, 'revoke']);
        Route::apiResource('harga-sewa', HargaSewaController::class);
        Route::get('/pengaturan/penilaian', [PengaturanPenilaianController::class, 'show']);
        Route::put('/pengaturan/penilaian', [PengaturanPenilaianController::class, 'update']);
    });
});

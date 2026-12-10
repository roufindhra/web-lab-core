# Lab SGG Core — Backend API Laboratorium

**Proyek:** Lab SGG Core
**Versi:** 2.1.0

Backend Laravel untuk Laboratorium Survei Geodesi dan Geometri UPN "Veteran" Yogyakarta. Repo ini melayani API panel admin, portal mahasiswa, dan situs publik.

## Tech Stack

| Komponen | Versi |
|---|---|
| PHP | 8.3+ (lingkungan pengembangan 8.5) |
| Laravel | 13.17.x |
| PostgreSQL | 13+ |
| Laravel Sanctum | 4.3.x |
| PHPUnit | 12.x |
| PhpSpreadsheet | 5.x |

Pendukung: Laravel Pint, Laravel Boost (dev), dan Docker.

## Fitur

### 1. Autentikasi dan Otorisasi

- Login admin (dosen/asisten) dengan NIP/NIM.
- Login mahasiswa/asisten untuk portal client.
- Token API memakai Laravel Sanctum.
- Middleware role `dosen`, `asisten`, dan `mahasiswa`.
- Middleware `ampu` untuk akses praktikum dan `ampu-plug` untuk akses per plug.
- Ubah password dan profil pengguna.

### 2. Manajemen Praktikum

- CRUD praktikum: label, semester, slug, status aktif, dan plug/jadwal.
- Assign mahasiswa ke plug, pengaturan kelompok, dan daftar mahasiswa per plug.
- Kurikulum praktikum: CRUD materi, urutan, arsip/pulihkan, dan rich text.
- Pertemuan: CRUD rule penilaian, parameter berbobot, dan tanggal pelaksanaan.
- Nilai pertemuan per plug: simpan bulk, validasi 0–100, dan endpoint baca per plug.

### 3. Penilaian Ujian (Server-side)

- CRUD ujian per praktikum dengan tipe UTS/UAS/Kuis/Lainnya, plug, tanggal, dan status.
- Komponen penilaian JSON:
  - tipe `angka`, `pilihan`, `teks`, `checkbox`, `timer`, `rentang`/slider,
  - cakupan `individu`, `kelompok`, `plug`,
  - bobot, aturan waktu timer, label slider, kategori resmi ekspor kampus.
- Perhitungan di server:
  - angka 0–100,
  - interpolasi skor timer,
  - slider 0–100,
  - rata-rata berbobot,
  - KKM dan status `lulus`/`gagal`/`belum`,
  - warisan nilai kelompok/plug ke mahasiswa.
- Sheet penilaian:
  - filter per kolom, multi-sort, dan search diproses server,
  - opsi filter nilai unik,
  - rekap mahasiswa.
- Simpan nilai bulk; respons mengembalikan sheet terbaru sesuai filter/sort aktif.
- Template ujian global/praktikum.
- Ekspor data mentah (data dari API; file dibuat di frontend admin).
- Ekspor format kampus server-side:
  - kolom Case-based, Project-based, Tugas, Kuis, ETS, EAS,
  - Nilai Akhir dan Huruf Mutu,
  - bobot kolom per praktikum,
  - mode **komponen** (kategori resmi per parameter/komponen) atau **agenda** (card pertemuan/ujian dipetakan ke kolom),
  - mapping card agenda disimpan per praktikum,
  - ambang huruf mutu global.
- Pengaturan global huruf mutu.

### 4. Mahasiswa dan Asisten

- Daftar mahasiswa dengan search/filter/sort.
- Import mahasiswa CSV secara asynchronous melalui job queue.
- Status mahasiswa, penugasan praktikum/plug, dan pengaturan asisten.
- Reset password mahasiswa/asisten oleh dosen.

### 5. Alat dan Peminjaman

- Inventaris alat: CRUD, kondisi unit, ketersediaan, dan log perubahan.
- Token akses sementara untuk asisten:
  - generate oleh dosen,
  - klaim oleh asisten,
  - permission terbatas dan masa berlaku,
  - pencabutan token.
- Peminjaman alat:
  - pengajuan mahasiswa,
  - persetujuan/penolakan,
  - revisi item,
  - pengembalian dan pencatatan kondisi.
- Harga sewa per grup alat.

### 6. API Portal Mahasiswa

- Profil dan ubah password.
- Daftar alat dan katalog peminjaman.
- Pengajuan peminjaman dan riwayat.
- Daftar nilai praktikum dan detail nilai:
  - pertemuan beserta parameter,
  - ujian selesai beserta komponen, nilai akhir, KKM, dan status kelulusan.

### 7. API Publik

- Daftar praktikum aktif.
- Data akademik: praktikum, dosen pengampu, jadwal, materi.
- Agenda jadwal praktikum.
- Opsi sewa dan pengajuan sewa alat tanpa akun.
- Rate limit pada endpoint pengajuan sewa.

### 8. Dashboard Admin

- Statistik pengajuan peminjaman menunggu.
- Alat yang sedang keluar.
- Jadwal praktikum 8 hari ke depan.

## Struktur Backend

```text
app/
├── Enums/                # enum domain
├── Http/
│   ├── Controllers/
│   │   ├── Admin/        # API panel admin
│   │   └── Client/       # API portal + publik
│   ├── Middleware/       # role, ampu, ampu-plug
│   ├── Requests/         # form request
│   └── Resources/        # API resource
├── Jobs/                 # import mahasiswa async
├── Mail/                 # email peminjaman/sewa
├── Models/               # Eloquent model
├── Services/             # logika bisnis dan perhitungan
└── Providers/
database/
├── migrations/           # migration produksi
└── seeders/
routes/
├── admin_api.php
├── client_api.php
└── public_api.php
tests/
├── Feature/
└── Unit/
```

Service penting:

- `UjianPenilaianService` — perhitungan dan sheet ujian.
- `RekapKampusService` — agregasi nilai format kampus dan huruf mutu.
- `EksporKampusService` — generate `.xlsx` dengan PhpSpreadsheet.
- `NilaiMahasiswaService` — nilai untuk portal mahasiswa.
- `PeminjamanService`, `AlatLogService`, `AuthService`, `CrudService`.

## Instalasi

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Konfigurasi database PostgreSQL ada di `.env`:

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=lab_sgg-core
DB_USERNAME=postgres
DB_PASSWORD=
```

Backend berjalan di `http://127.0.0.1:8000`. Frontend admin/client mem-proxy `/api` ke alamat ini pada mode development.

## Migration dan Produksi

- Jangan mengubah migration yang sudah berjalan di produksi.
- Setiap perubahan skema wajib memakai file migration baru.
- Setelah deploy:

```bash
php artisan migrate --force
```

- Jalankan queue worker untuk import mahasiswa dan job lain:

```bash
php artisan queue:work
```

## Testing dan Formatting

```bash
php artisan test --compact
vendor/bin/pint
```

Gunakan tes fitur untuk perubahan perilaku API dan tes unit untuk logika perhitungan yang berdiri sendiri.

## API

- Admin: `/api/admin/*`
- Client: `/api/client/*`
- Publik: `/api/public/*`

Autentikasi memakai header:

```http
Authorization: Bearer <sanctum-token>
Accept: application/json
```

## Catatan Keamanan

- Semua route admin dan client memakai Sanctum.
- Akses dosen/asisten dibatasi role dan pengampuan praktikum/plug.
- Endpoint publik sewa dibatasi rate limit.
- Validasi input dilakukan di server; file Excel dibuat di server untuk format kampus.

# AquaQuest Backend (API)

REST API untuk **AquaQuest**, platform edukasi biota laut berbasis kuis dan koleksi kartu, mendukung **SDG 14: Life Below Water**.
Repo ini adalah **backend**. Antarmukanya (SPA Vue 3) ada di repo pasangan **`aquaquest-frontend`**.

- Frontend (produksi): https://aquaquest-frontend.vercel.app
- API (produksi): https://aquaquest-backend.hostless.app/api/v1
- Kontrak API lengkap: [`docs/KONTRAK-API.md`](docs/KONTRAK-API.md)
- Koleksi Postman: [`docs/postman/`](docs/postman/)

> Proyek Politeknik Negeri Madiun, TRPL 3A. v2 adalah arsitektur terpisah (API + SPA) dari AquaQuest v1 yang berupa monolith Laravel (Blade).

---

## Arsitektur

```
Browser ──► Frontend (Vue SPA, Vercel)
              │  alamat relatif /api/v1/...   (Vercel meneruskan ke backend; di lokal diteruskan oleh Vite)
              ▼
            Backend (Laravel API, Docker)  ──►  Database (MySQL / TiDB)
              Route → Middleware → Form Request → Controller → Service → Model → Resource
```

Prinsip yang dipakai:

1. **Kontrak dulu.** Bentuk permintaan, respons, dan kode error ditulis di `docs/KONTRAK-API.md` sebelum kode, sehingga backend dan frontend bisa dikerjakan paralel.
2. **Server adalah sumber kebenaran.** Aturan permainan (skor, XP, level, kartu) dihitung di server; kunci jawaban tidak pernah dikirim ke klien sebelum soal dijawab.
3. **Controller tipis, service tebal.** Aturan bisnis ada di `app/Services`, bukan di controller.
4. **Satu pintu masuk `/api/v1`.** Frontend memanggil alamat relatif, sehingga tidak ada masalah CORS dan pindah hosting cukup mengubah satu konfigurasi proxy.

## Fitur

- **Publik:** beranda (statistik dan sorotan), ensiklopedia biota (cari, filter kategori, paginasi, koordinat untuk peta), materi edukasi, peringkat 20 pemain teratas.
- **Pemain (login):** kuis 5 soal dalam 5 menit (soal teks dan tebak gambar), XP dan level, koleksi kartu yang terbuka otomatis, dashboard, ubah profil dan kata sandi.
- **Admin:** dashboard statistik dan CRUD **biota, edukasi, soal, kartu** dengan unggah gambar.

### Aturan permainan

- 5 soal acak per sesi, batas **5 menit** (`deadline_at` dari server).
- XP sesi = jumlah poin soal yang benar. **Hanya sesi pertama yang selesai setiap hari yang menambah XP** (anti-farming); sesi berikutnya tetap bisa dimainkan sebagai latihan.
- `level = floor(total_xp / 100) + 1`.
- Kartu terbuka otomatis saat `total_xp` mencapai `xp_syarat` kartu. Satu biota memiliki satu kartu.
- Zona waktu aplikasi: `Asia/Jakarta`.

## Teknologi

| Bagian                  | Teknologi                                                |
| ----------------------- | -------------------------------------------------------- |
| Bahasa dan framework    | PHP 8.4, Laravel 12                                      |
| Autentikasi             | Laravel Sanctum (token Bearer, berlaku 7 hari)           |
| Database                | MySQL 8 (lokal), TiDB Cloud (produksi, kompatibel MySQL) |
| Pengujian dan gaya kode | Pest, Laravel Pint                                       |
| Kontainer               | Docker (`php:8.3-apache`, build bertahap)                |
| CI/CD                   | GitHub Actions                                           |

## Struktur kode

```
app/
  Http/
    Controllers/Api/        # Tipis: menerjemahkan HTTP ke pemanggilan service
      Admin/                # CRUD admin
    Middleware/             # EnsureUserHasRole (role:admin), cache publik singkat
    Requests/               # Form Request: validasi (422 dengan galat per kolom)
      Admin/
    Resources/              # Bentuk respons JSON (tidak membocorkan kolom internal)
      Admin/
  Models/
  Services/                 # Aturan bisnis: KuisService, LevelService, KartuService, GambarService, SlugService
bootstrap/app.php           # Middleware, alias, dan bentuk respons error
config/aquaquest.php        # Konfigurasi aplikasi (disk gambar, kata sandi seed)
database/                   # migrations, factories, seeders, images (gambar seed)
docker/                     # Konfigurasi Apache, PHP, dan entrypoint
docs/                       # Kontrak API dan koleksi Postman
routes/api.php              # Seluruh endpoint
tests/Feature/              # Pengujian fitur (Pest)
```

## Endpoint ringkas

Semua di bawah `/api/v1`. Rincian bentuk data ada di [`docs/KONTRAK-API.md`](docs/KONTRAK-API.md).

| Kelompok | Endpoint                                                                                                                    | Akses                                    |
| -------- | --------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------- |
| Auth     | `POST /auth/register`, `POST /auth/login`, `GET /auth/me`, `POST /auth/logout`                                              | register dan login publik; lainnya login |
| Publik   | `GET /beranda`, `/biota`, `/biota/kategori`, `/biota/{slug}`, `/edukasi`, `/edukasi/{slug}`, `/leaderboard`                 | publik                                   |
| Pemain   | `GET /dashboard`, `POST /kuis/mulai`, `POST /kuis/{game}/jawab`, `POST /kuis/{game}/selesai`, `GET /koleksi`, `PUT /profil` | login                                    |
| Admin    | `GET /admin/dashboard`; CRUD `/admin/biota` (+ `/admin/biota/opsi`), `/admin/edukasi`, `/admin/soal`, `/admin/kartu`        | login + `role:admin`                     |

### Konvensi

- Header: `Accept: application/json`; untuk rute terlindungi `Authorization: Bearer <token>`.
- Respons sukses: `{ "data": ... }`. Daftar dipaginasi: `{ "data": [...], "links": {...}, "meta": {...} }` (10 per halaman pada admin).
- Unggah file: `multipart/form-data`. **Ubah data yang berisi file memakai `POST` dengan field `_method=PUT`** (PHP tidak membaca multipart pada PUT asli).
- Admin memakai **`id`** pada URL, sedangkan rute publik memakai `slug`.

| Status | Arti                                  | Bentuk                                                                                        |
| ------ | ------------------------------------- | --------------------------------------------------------------------------------------------- |
| 401    | Belum login atau token tidak valid    | `{ "message": "Unauthenticated." }`                                                           |
| 403    | Login tetapi tidak berhak             | `{ "message": "..." }`                                                                        |
| 404    | Data atau rute tidak ada              | `{ "message": "Data tidak ditemukan." }`                                                      |
| 405    | Metode tidak diizinkan                | `{ "message": "..." }`                                                                        |
| 422    | Validasi gagal (login salah juga 422) | `{ "message": "...", "errors": { "kolom": ["pesan"] } }`                                      |
| 429    | Terlalu banyak permintaan             | `{ "message": "Terlalu banyak permintaan. Coba lagi sebentar lagi." }` + header `Retry-After` |
| 5xx    | Kesalahan server                      | `{ "message": "Server Error" }` (tanpa detail)                                                |

Pembatas laju: login dan daftar dibatasi per menit; endpoint kuis 60 permintaan per menit per pengguna.

---

## Menjalankan secara lokal

**Prasyarat:** PHP 8.3 (ekstensi `pdo_mysql`, `gd`, `mbstring`, `intl`, `zip`, `bcmath`, `exif`), Composer 2, MySQL 8 atau MariaDB, Git.

```bash
git clone <url-repo> aquaquest-backend && cd aquaquest-backend
composer install
cp .env.example .env
php artisan key:generate
```

Buat database kosong (contoh `aquaquest_api`), isi `DB_*` di `.env`, lalu:

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve          # http://localhost:8000
```

Cek: `curl -H "Accept: application/json" http://localhost:8000/api/v1/biota`

**Akun demo** (hasil seeder; kata sandi bawaan lokal `password`, di server ditentukan `SEED_PASSWORD`):

| Peran                    | Email                                                    |
| ------------------------ | -------------------------------------------------------- |
| Admin                    | `admin@aquaquest.test`                                   |
| Pemain demo (XP awal 80) | `demo@aquaquest.test`                                    |
| Pemain contoh            | `pemain1@aquaquest.test` sampai `pemain8@aquaquest.test` |

Untuk menjalankan bersama frontend, lihat README `aquaquest-frontend` (Vite meneruskan `/api` dan `/storage` ke `localhost:8000`).

### Pengujian dan gaya kode

```bash
php artisan test              # seluruh test (Pest)
vendor/bin/pint --test        # cek gaya kode; tanpa --test untuk memperbaiki otomatis
```

Test mencakup: alur kuis (anti-farming, batas waktu, kepemilikan sesi, kunci jawaban tidak bocor), koleksi, dashboard, leaderboard, profil, seluruh CRUD admin (termasuk unggah dan penggantian file), hak akses 401 dan 403,
serta bentuk semua respons error.

## Variabel lingkungan

| Variabel                                                                           | Keterangan                                                                | Lokal                   | Produksi                                                          |
| ---------------------------------------------------------------------------------- | ------------------------------------------------------------------------- | ----------------------- | ----------------------------------------------------------------- |
| `APP_ENV`                                                                          | Lingkungan                                                                | `local`                 | `production`                                                      |
| `APP_DEBUG`                                                                        | Tampilkan detail error                                                    | `true`                  | **`false`**                                                       |
| `APP_KEY`                                                                          | Kunci enkripsi (`php artisan key:generate`)                               | otomatis                | **rahasia**, di dasbor layanan                                    |
| `APP_URL`                                                                          | URL publik                                                                | `http://localhost:8000` | `https://...`                                                     |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database                                                                  | MySQL lokal             | database terkelola, user berhak minimum                           |
| `MYSQL_ATTR_SSL_CA`                                                                | Berkas CA untuk koneksi TLS                                               | kosong                  | wajib bila database mewajibkan TLS                                |
| `DB_PERSISTENT`                                                                    | Koneksi PDO dipakai ulang antar permintaan                                | `false`                 | `true` bila stabil (mengurangi biaya membuka koneksi)             |
| `CACHE_STORE`                                                                      | Penyimpanan cache                                                         | `database`              | `file` (jangan `database`: cache jadi ikut kena latensi database) |
| `GAMBAR_DISK`                                                                      | Disk gambar unggahan (`config/aquaquest.php`)                             | `public`                | `public`, atau disk S3 untuk penyimpanan permanen                 |
| `SEED_PASSWORD`                                                                    | Kata sandi akun seed                                                      | `password`              | **kata sandi acak yang kuat**                                     |
| `CORS_ALLOWED_ORIGINS`                                                             | Asal frontend yang diizinkan                                              | `http://localhost:5173` | alamat frontend                                                   |
| `LOG_CHANNEL`                                                                      | Saluran log                                                               | `stack`                 | `stderr` (di kontainer)                                           |
| `AUTO_MIGRATE`, `AUTO_SEED`                                                        | Khusus kontainer: migrasi otomatis, dan seeder hanya bila database kosong |                         | `true`                                                            |

Jangan pernah meng-commit `.env`. Hanya `.env.example` yang ada di repo.

## Docker

```bash
docker build -t aquaquest-api .
docker run --rm -p 8080:80 --env-file .env.docker aquaquest-api
curl http://localhost:8080/up
curl http://localhost:8080/api/v1/biota
```

`.env.docker` berisi variabel di atas (`APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `DB_*`, `AUTO_MIGRATE=true`, `AUTO_SEED=true`, `SEED_PASSWORD`); jangan di-commit.
Entrypoint menjalankan migrasi (dengan percobaan ulang sampai database siap), seeder hanya bila database kosong, lalu `config:cache` dan `route:cache`. Apache mengikuti variabel `PORT` bila platform memberikannya.

## Deploy produksi

| Bagian   | Layanan                                    | Catatan                                                                                |
| -------- | ------------------------------------------ | -------------------------------------------------------------------------------------- |
| Frontend | Vercel                                     | `vercel.json` meneruskan `/api` dan `/storage` ke backend dan menyediakan SPA fallback |
| Backend  | Layanan PaaS yang menjalankan image Docker | Deploy dari tag atau `main`, bukan `dev`                                               |
| Database | TiDB Cloud (kompatibel MySQL)              | Koneksi TLS wajib                                                                      |

**Checklist sebelum live:** `APP_DEBUG=false`, `APP_ENV=production`, `APP_URL` HTTPS, `.env` tidak ada di Git, kata sandi admin sudah diganti dari kata sandi seed,
`php artisan test` hijau, backup database, dan `/up` merespons setelah deploy.

**Catatan performa (temuan nyata proyek ini):** letakkan **aplikasi dan database di region yang berdekatan.** Pada uji awal, aplikasi di Finlandia dan database di Singapura membuat setiap endpoint yang menyentuh database
memakan sekitar 3 detik (jalur tanpa database, `/up`, hanya sekitar 0,4 detik). Penyebabnya banyaknya bolak-balik jaringan antara aplikasi dan database, bukan beban komputasi.
Setelah database dipindah ke region yang sama dan endpoint publik diberi cache singkat (60 detik, dibersihkan otomatis saat admin mengubah data), respons turun menjadi sekitar 1 detik.

**Pemulihan (rollback):** deploy ulang tag sebelumnya; untuk database `php artisan migrate:rollback --step=N` atau pulihkan dari backup pra-rilis.

## Keamanan

- Autentikasi token Sanctum; **hak akses ditegakkan di API** (`auth:sanctum` lalu `role:admin`), guard di frontend hanya merapikan tampilan.
- Validasi seluruh input dengan Form Request; unggahan diperiksa **isi file** (`image`, `mimes`, maksimal 2 MB), bukan hanya ekstensi.
- Kunci jawaban kuis tidak pernah dikirim ke klien; semua perhitungan di server; sesi kuis dicek kepemilikan dan batas waktunya.
- Resource JSON hanya mengeluarkan kolom yang disepakati; email pemain lain tidak keluar di peringkat.
- Pesan error produksi tidak membocorkan detail internal (`APP_DEBUG=false`, 404 dan 5xx berpesan seragam).
- Pembatas laju pada login dan kuis; gambar yang dipakai bersama tidak ikut terhapus saat salah satu pemakainya dihapus.
- Risiko yang dicatat: token disimpan di `localStorage` pada frontend (rentan XSS); dimitigasi dengan escape otomatis dan tanpa `v-html`.

## Alur kerja Git dan rilis

- Branch: `main` (stabil, dirilis), `dev` (integrasi), `feature/*`, `fix/*`, `hotfix/*`. Commit mengikuti Conventional Commits.
- Perubahan lewat Pull Request dengan review silang dan CI hijau; `main` dan `dev` dilindungi.
- Rilis: PR `dev` ke `main`, tag `v2.0.0`, lalu GitHub Release. Perbaikan darurat lewat `hotfix/*` dari `main`.

## Keterbatasan yang diketahui

- Hosting gratis dapat **tidur saat sepi** (cold start); bangunkan dengan membuka `/up` sebelum demo.
- Filesystem hosting gratis bersifat **sementara**: gambar yang diunggah admin dapat hilang saat server restart bila `GAMBAR_DISK` masih `public`.
  Gambar seed disalin ulang saat kontainer mulai; untuk penyimpanan permanen, gunakan disk S3.
- Kartu baru atau syarat XP yang diturunkan baru terbuka bagi pemain pada sesi kuis berikutnya.

## Tim

| Nama                  | Peran                                  |
| --------------------- | -------------------------------------- |
| Bangkit Cahya Linuwih | Backend, repo master, Docker dan CI/CD |
| Aisyah Nur Fadillah   | Backend                                |
| Abdul Aziz Mushthofa  | Frontend                               |
| Silfina Nur Fadilah   | Frontend                               |

Politeknik Negeri Madiun, Teknologi Rekayasa Perangkat Lunak (TRPL) 3A.

## Lisensi dan kredit

Dibuat untuk keperluan akademik. Sumber dan lisensi gambar seed dicatat di `docs/KREDIT-GAMBAR.md`.

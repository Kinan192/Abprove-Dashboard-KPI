# Deploy ke Dokploy (self-host)

Aplikasi dibangun dari `Dockerfile` di root repo menjadi **satu container** berisi:

| Proses | Keterangan |
|---|---|
| Nginx + PHP-FPM 8.4 | Laravel, port 80 di dalam container (Traefik Dokploy yang memasang HTTPS) |
| Server login (Better Auth, Node 22) | Hanya di `127.0.0.1:3031` di dalam container; tidak perlu domain/subdomain sendiri |
| Scheduler | `php artisan schedule:work`, pengganti cron tiap menit |

Setiap container start, `docker/entrypoint.sh` menyusun `.env` dari tab **Environment** Dokploy, menunggu database,
menjalankan `php artisan migrate --force` lalu `php artisan optimize`. Jadi tidak perlu terminal untuk migrasi.

---

## 1. Kode di Git

Dokploy menarik kode dari Git (GitHub, GitLab, Gitea, atau Git biasa lewat SSH). Pastikan branch yang akan
dideploy sudah berisi `Dockerfile`, `.dockerignore` dan folder `docker/`.

## 2. Database (MySQL/MariaDB + phpMyAdmin)

**Bila belum punya database di Dokploy:** Project › **Create Service › Database › MariaDB** (disarankan, versi 11).
Isi Database Name `kpi`, User `kpi`, password kuat. Setelah dibuat, catat **Internal Host** di halaman database
(misalnya `abprove-kpidb-x1y2z3`). Itulah `DB_HOST`.

**Bila sudah punya MySQL/MariaDB yang dikelola lewat phpMyAdmin:**

1. phpMyAdmin › tab **Databases** › buat `kpi` dengan collation `utf8mb4_unicode_ci`.
2. Tab **User accounts › Add user account**: user `kpi`, host `%`, password kuat, lalu beri
   **ALL PRIVILEGES** pada database `kpi` saja (bukan global).
3. `DB_HOST` = nama service/container database tersebut. Container aplikasi dan database harus satu network
   Docker (service yang dibuat Dokploy otomatis ada di `dokploy-network`). Bila database di luar Docker,
   pakai IP server tersebut.

**Khusus MySQL 8 (bukan MariaDB):** migrasi membuat *trigger*. Bila deploy gagal dengan pesan
`You do not have the SUPER privilege and binary logging is enabled`, jalankan sekali di phpMyAdmin sebagai root
(tab **SQL**), lalu Redeploy:

```sql
SET GLOBAL log_bin_trust_function_creators = 1;
```

**Pindah data dari cPanel:** phpMyAdmin cPanel › database lama › **Export** (SQL) → phpMyAdmin self-host ›
database `kpi` › **Import**. Lakukan sebelum deploy pertama; migrasi yang sudah tercatat tidak dijalankan ulang.
Salin juga isi `~/abprove/storage/app/private` ke volume storage (langkah 5).

## 3. Buat aplikasi

Project › **Create Service › Application**:

| Isian | Nilai |
|---|---|
| Provider | Git/GitHub sesuai repo, pilih branch |
| Build Type | **Dockerfile** |
| Docker File | `Dockerfile` |
| Docker Context Path | `.` |

## 4. Environment

Tab **Environment**, tempel lalu ganti nilai `<...>`:

```dotenv
APP_NAME=ABprove KPI Kinerja
APP_ENV=production
APP_DEBUG=false
APP_KEY=<base64:...>
APP_URL=https://<domain-anda>
APP_TIMEZONE=UTC

LOG_CHANNEL=stderr
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=<internal host database>
DB_PORT=3306
DB_DATABASE=kpi
DB_USERNAME=kpi
DB_PASSWORD=<kata sandi database>

SESSION_DRIVER=file
SESSION_LIFETIME=30
SESSION_ENCRYPT=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_SECURE_COOKIE=true
CACHE_STORE=file
QUEUE_CONNECTION=sync

MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=<smtp host>
MAIL_PORT=465
MAIL_USERNAME=<akun email pengirim>
MAIL_PASSWORD=<kata sandi email>
MAIL_FROM_ADDRESS=<akun email pengirim>
MAIL_FROM_NAME=ABprove KPI Kinerja

BETTER_AUTH_SECRET=<64 karakter hex>
```

Buat dua rahasia di komputer (simpan di tempat aman; **jangan diganti** setelah aplikasi dipakai, karena
mengganti `APP_KEY` membuat sesi/data terenkripsi tidak terbaca dan mengganti `BETTER_AUTH_SECRET`
mengeluarkan semua pengguna):

```bash
echo "base64:$(openssl rand -base64 32)"
```

```bash
openssl rand -hex 32
```

Catatan:

- `BETTER_AUTH_INTERNAL_URL` tidak perlu diisi (bawaan `http://127.0.0.1:3031`, di dalam container).
- Tulis `MAIL_FROM_NAME` apa adanya; referensi seperti `${APP_NAME}` tidak diolah.
- `RUN_MIGRATIONS=false` mematikan migrasi otomatis saat start, bila suatu saat diperlukan.

## 5. Volume storage

Tab **Advanced › Volumes/Mounts › Add Volume**: tipe **Volume**, nama misalnya `kpi-storage`,
Mount Path `/var/www/html/storage`.

Tanpa ini, file unggahan (`storage/app/private`) dan sesi login hilang setiap redeploy.

## 6. Domain + HTTPS

Tab **Domains › Add Domain**: host `<domain-anda>`, path `/`, **Container Port `80`**, HTTPS aktif,
Certificate **Let's Encrypt**. DNS domain (A record) harus sudah mengarah ke IP server Dokploy.
Pastikan `APP_URL` sama persis dengan domain ini (pakai `https://`).

## 7. Deploy dan akun Admin pertama

1. Tekan **Deploy**, pantau tab **Logs**. Deploy sukses bila muncul `Better Auth siap pada loopback.` dan
   status container *healthy*.
2. Buat Admin. Dokploy › aplikasi › tab **Docker Terminal** (atau SSH ke server lalu
   `docker exec -it -u www-data <nama-container> sh`):

```bash
php artisan kpi:create-admin --name="Administrator" --email=<email admin>
```

   Perintah menanyakan kata sandi (minimal 12 karakter, huruf dan angka). Bila terminal masuk sebagai root,
   awali dengan `su -s /bin/sh www-data -c '...'` agar file log tetap milik `www-data`.

3. Buka `https://<domain-anda>/login` dan masuk sebagai Admin.

## 8. Memperbarui aplikasi

Push ke branch yang dipakai, lalu **Deploy** di Dokploy (atau aktifkan **Auto Deploy** / webhook di tab
Deployments). Migrasi baru dan cache dijalankan otomatis saat container baru start; volume storage tetap.

---

## Bila ada masalah

| Gejala | Periksa |
|---|---|
| Log: `Variabel ... wajib diisi` | Tab Environment, lalu Redeploy. |
| Log: `Database tidak bisa dihubungi` | `DB_HOST` = Internal Host database; database dan aplikasi satu network; user punya hak akses dari host `%`. |
| Migrasi gagal soal `SUPER privilege` | MySQL 8: jalankan `SET GLOBAL log_bin_trust_function_creators = 1;` (langkah 2), Redeploy. |
| Halaman tampil tanpa gembok / redirect ke `http://` | `APP_URL` harus `https://...`; HTTPS di tab Domains aktif. |
| Login berhasil tapi langsung keluar lagi | `SESSION_SECURE_COOKIE=true` butuh HTTPS. Untuk uji tanpa HTTPS sementara set `false`. |
| "Layanan autentikasi belum siap/berjalan" | Tab Logs: cari error dari proses `auth` (biasanya database atau `BETTER_AUTH_SECRET`). |
| Error 500 | Tab Logs (`LOG_CHANNEL=stderr` menulis log Laravel ke sana). |
| Email tidak terkirim | Admin › Log sistem › Email; periksa `MAIL_*`. Banyak VPS memblokir port 25, pakai 465/587. |

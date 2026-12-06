# Deploy ke cPanel (ArenHost · abprove.my.id)

Panduan ini untuk hosting cPanel dengan **Setup Node.js App**, **Select PHP Version**, **Terminal** dan **Cron Jobs**.
Contoh memakai akun cPanel `abprovem` (folder home `/home/abprovem`) dan domain `abprove.my.id`.

Susunan di server:

| Bagian | Lokasi | Keterangan |
|---|---|---|
| Aplikasi Laravel | `/home/abprovem/abprove` | Di luar `public_html`, sehingga `.env` dan kode tidak bisa diakses dari web |
| Halaman web | `public_html` → tautan ke `abprove/public` | Domain utama menampilkan aplikasi |
| Server login (Better Auth) | Node.js App, root `abprove/services/auth`, URL `auth.abprove.my.id` | Hanya melayani Laravel; permintaan dari luar dijawab 404 |
| Jadwal | Cron tiap menit `php artisan schedule:run` | Pengingat email otomatis, email tenggat, dan `kpi:auth-ping` tiap 4 menit agar server login tidak tertidur |

---

## 1. Siapkan paket di komputer

```powershell
npm run deploy:package
```

Hasilnya `dist/abprove-deploy.zip`: aset sudah dibuild, `vendor` tanpa paket pengembangan, **tanpa** `.env`, log, backup dan `audit-data`.

## 2. PHP

cPanel › **Select PHP Version**:

1. Pilih versi **8.5** (atau yang lebih baru bila tersedia), tekan **Set as current**. Aplikasi mendukung PHP 8.3 ke atas; 8.5 dipakai di produksi karena masih menerima pembaruan keamanan paling lama.
2. Tab **Extensions**: pastikan tercentang `bcmath`, `curl`, `dom`, `fileinfo`, `intl`, `mbstring`, `mysqlnd`, `nd_pdo_mysql` (atau `pdo_mysql`), `openssl`, `xml`, `zip`. Di PHP 8.5 OPcache sudah bawaan; bila ada pilihan `opcache`, centang juga.

## 3. Database

cPanel › **Database Wizard**:

1. Nama database: `kpi` → menjadi `abprovem_kpi`.
2. User: `kpi` → menjadi `abprovem_kpi`, kata sandi kuat (tekan *Password Generator*, simpan di tempat aman).
3. Hak akses: **ALL PRIVILEGES**.

## 4. Subdomain untuk server login

cPanel › **Domains** › *Create A New Domain*: `auth.abprove.my.id` (biarkan document root bawaan, misalnya `/home/abprovem/auth.abprove.my.id`).

## 5. Upload aplikasi

1. cPanel › **File Manager** › buka `/home/abprovem` (folder home, **bukan** `public_html`).
2. **Upload** `abprove-deploy.zip`, lalu klik kanan › **Extract** ke `/home/abprovem`. Hasilnya folder `/home/abprovem/abprove`.
3. Hapus file zip setelah diekstrak.

## 6. Konfigurasi dan database (Terminal)

cPanel › **Terminal**:

```bash
cd ~/abprove
php -v                                   # pastikan 8.5 (sesuai Select PHP Version)
cp .env.production.example .env
nano .env                                # isi DB_DATABASE, DB_USERNAME, DB_PASSWORD (dan MAIL_PASSWORD bila sudah ada)
php artisan key:generate --force
php artisan kpi:auth-key                 # mengisi BETTER_AUTH_SECRET
php artisan migrate --force              # membuat seluruh tabel
php artisan kpi:create-admin --name="Administrator" --email=lovabion@gmail.com
php artisan optimize
chmod -R 775 storage bootstrap/cache
```

`kpi:create-admin` menanyakan kata sandi Admin (minimal 12 karakter, huruf dan angka).
Di `nano`: simpan dengan `Ctrl+O`, Enter, keluar dengan `Ctrl+X`.

## 7. Arahkan domain ke aplikasi

Masih di Terminal:

```bash
mv ~/public_html ~/public_html_lama
ln -s ~/abprove/public ~/public_html
```

`public_html_lama` boleh dihapus setelah situs berjalan.

## 8. Server login (Node.js App)

cPanel › **Setup Node.js App** › **Create Application**:

| Isian | Nilai |
|---|---|
| Node.js version | 20 atau lebih baru (pilih yang tertinggi) |
| Application mode | Production |
| Application root | `abprove/services/auth` |
| Application URL | `auth.abprove.my.id` (kosongkan kolom path di sebelahnya) |
| Application startup file | `app.cjs` |

Tekan **Create**, lalu **Run NPM Install**, lalu **Restart**. Variabel lingkungan tidak perlu diisi: server login membaca `~/abprove/.env`.

## 9. SSL

cPanel › **SSL/TLS Status** › centang `abprove.my.id`, `www.abprove.my.id` dan `auth.abprove.my.id` › **Run AutoSSL**.
Tunggu sampai ketiganya bergembok hijau (bisa beberapa menit, setelah DNS domain mengarah ke server).

## 10. Cron job

cPanel › **Cron Jobs** › *Common Settings*: **Once Per Minute**. Command:

```bash
cd /home/abprovem/abprove && php artisan schedule:run >> /dev/null 2>&1
```

## 11. Email pengirim

1. cPanel › **Email Accounts** › buat `no-reply@abprove.my.id`.
2. Isi `MAIL_PASSWORD` di `~/abprove/.env` dengan kata sandinya.
3. Terminal: `cd ~/abprove && php artisan optimize`.

## 12. Uji

1. Buka `https://abprove.my.id/login`, masuk sebagai Admin.
2. Buka `https://auth.abprove.my.id/health`: jawaban **404 "Not found"** itu benar (server login menolak akses langsung).
3. Terminal: `cd ~/abprove && php artisan kpi:auth-check`. Harus berakhir dengan **Layanan masuk siap.** Bila tidak, perintah ini menyebutkan penyebabnya (alamat salah, secret berbeda, database Node.js App, atau diblokir firewall hosting).
4. Uji **Lupa kata sandi?** di halaman masuk dengan email akun Anda sendiri: email tautan harus masuk (cek folder spam).
5. Lanjutkan pengisian data: Admin membuat akun dari `audit-data/Akun-Audit-v2.xlsx`, Super HC mengimpor `audit-data/Template-Impor-Staf-Dummy-v2.xlsx`, lalu KPI & Periode.

---

## Bila ada masalah

| Gejala | Periksa |
|---|---|
| Login gagal padahal kata sandi benar | Jalankan `php artisan kpi:auth-check`. Pesan di halaman masuk kini membedakan: *Identitas atau kata sandi tidak sesuai* (memang salah), *Kata sandi benar, tetapi akun belum aktif atau belum ditugaskan* (kepala belum ditunjuk di Struktur & Staf), *Layanan masuk sedang bermasalah* (lihat `storage/logs`, baris "Layanan masuk menjawab tidak terduga"), dan *Terlalu banyak percobaan…* (tunggu sesuai detik yang tertera). |
| Pengguna terus keluar sendiri | Satu akun hanya aktif di satu perangkat: masuk di perangkat lain mengeluarkan sesi sebelumnya (pesan "masuk di perangkat lain" tampil di halaman masuk). Pastikan akun tidak dipakai bersama. |
| "Layanan autentikasi belum siap/berjalan" saat login | Node.js App berstatus *started*; `BETTER_AUTH_INTERNAL_URL=https://auth.abprove.my.id`; SSL subdomain sudah aktif (sementara bisa `http://auth.abprove.my.id`). Log ada di `~/abprove/services/auth/stderr.log`. |
| Server login gagal terhubung ke database | Ubah `DB_HOST` menjadi `localhost` atau `127.0.0.1` (coba yang lain), lalu **Restart** Node.js App. |
| Halaman error 500 | `~/abprove/storage/logs/laravel-*.log`. Pastikan `storage` dan `bootstrap/cache` bisa ditulis (`chmod -R 775`). |
| Perubahan `.env` tidak terbaca | `php artisan optimize`, lalu Restart Node.js App. |
| Email tidak terkirim | Admin › Log sistem › Email. Periksa `MAIL_*` dan kata sandi akun email. |

## Memperbarui aplikasi

1. Di komputer: `npm run deploy:package`.
2. Upload zip ke `/home/abprovem`, ekstrak ke folder sementara (misalnya `abprove_baru`).
3. Terminal:

```bash
cd ~
cp abprove/.env abprove_baru/.env
cp -r abprove/storage/app/private/. abprove_baru/storage/app/private/
mv abprove abprove_lama && mv abprove_baru abprove
cd abprove && php artisan migrate --force && php artisan optimize && chmod -R 775 storage bootstrap/cache
```

   `migrate --force` wajib setiap update: perubahan bisa membawa tabel baru (misalnya `password_reset_tokens` untuk Lupa kata sandi).

4. Setup Node.js App › aplikasi server login › **Run NPM Install** (bila ada perubahan dependensi) › **Restart**.
5. Setelah situs dicek berjalan, hapus `~/abprove_lama`.

Tautan `public_html` tetap mengarah ke `~/abprove/public`, jadi tidak perlu dibuat ulang.

## Data demo (sementara)

Untuk demo ke pengguna dan uji performa, satu tahun kalender 2026: 4 divisi, 15 unit, 122 staf beserta Kepala Unit/Ruang
dan Kepala Divisi, pola KPI tiap bulan, penilaian Januari – Oktober 2026 (ditutup, lengkap dengan pengembalian, koreksi KD,
perpanjangan, mutasi dan staf keluar), pola KPI November 2026 (periode berjalan) dan periode Desember 2026 yang dibuat dan
dibuka oleh demo (staf asli mendapat salinan pola November-nya). Laporan tahunan menghitung Januari–Desember. Nama terlihat seperti data asli; email akun demo
memakai domain `.test` dan email pengingatnya mati, dan tidak ada email yang terkirim saat data dibuat.

1. Ekspor cadangan database di phpMyAdmin.
2. Terminal: `cd ~/abprove && php artisan migrate --force && php artisan kpi:demo-seed`
   Perintah meminta kata sandi untuk semua akun demo (tidak ditampilkan). Lama proses sekitar 1–5 menit.
3. Akun demo masuk dengan NIP `AB26900` (Super HC demo) dan `AB26901` dst. (Kepala Divisi/Unit), lihat menu Akun Pengguna Admin.
4. Opsional, setelah periode November 2026 dibuka: `php artisan kpi:demo-seed --current` mengisi penilaian November
   staf demo dengan status campuran (diajukan, dikembalikan, final, belum diisi) agar antrean persetujuan terlihat.
5. Selesai demo: `php artisan kpi:demo-clear` menghapus seluruh data demo (akun, divisi, unit, staf, periode demo, pola,
   penilaian, riwayat dan log aktivitas akun demo). Data asli tidak disentuh.

Selama data demo ada, staf demo ikut dihitung di periode berjalan (KPI & Periode, kesiapan buka periode, rekap).
Hapus data demo sebelum penilaian sungguhan dimulai bila tidak ingin bercampur. Periode Desember 2026 milik demo ikut
terhapus; bila sudah ada penilaian staf asli di periode demo, `kpi:demo-clear` menolak berjalan agar penilaian itu tidak hilang.

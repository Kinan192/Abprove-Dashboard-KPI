# Routes v4

Sumber aktif: `routes/web.php` (login/logout dan include), `routes/web/roles.php` (halaman dan data bersama KU/KD/HC, termasuk bacaan JSON Super HC), `routes/web/hc.php` (halaman dan mutasi Super HC), dan `routes/web/admin.php` (Admin). Daftar lengkap: `php artisan route:list --except-vendor`.

Seluruh route bisnis memakai web/CSRF, guard Better Auth, konteks role (`context:<role>`, scope data ditentukan server) dan `schema.v2`. Prefix role: `unit` (Kepala Unit), `division` (Kepala Divisi), `hc` (Super HC), `admin`.

## Konvensi URL

| Jenis | Bentuk | Catatan |
|---|---|---|
| Halaman | `GET /{role}/<halaman>` | Selalu HTML (Blade lewat `FrontendController`), tidak pernah JSON. Dikirim dengan `Vary: Accept`. |
| Bacaan JSON | `GET /{role}/data/<sumber>` | Selalu JSON, tidak pernah HTML. |
| Mutasi | `POST/PUT/PATCH/DELETE /{role}/<resource>[/{id}][/<aksi>]` | Aksi berupa kata kerja: `approve`, `return`, `adjust`, `resubmit`, `withdraw`, `bulk-approve`, `transfer`, `reassign`, `import`, `grant`, `reject`, `cancel`, `close`, `read`. |
| Pratinjau mutasi | `POST /{role}/<resource>/<aksi>-preview` | Tidak menyimpan apa pun: `employees/import-preview`, `employees/transfer-preview`, `heads/reassign-preview`, `kpi-workspace/import-preview`. |

## Konvensi respons

- **Kunci respons camelCase** (`lockVersion`, `unitName`, `assessmentId`). Konversi dilakukan terpusat oleh middleware `CamelCaseJson` untuk semua JSON di bawah `/unit`, `/division`, `/hc`, `/admin`; ekspor periode yang di-stream dikonversi di `ReportingController`. Helper: `App\Support\ApiJson`.
- **Yang tidak dikonversi:**
  - kode enum yang dipakai sebagai kunci map (`not_started`, `not_assessed`, `unit_head`, `kepala_unit`, `kepala_divisi`, `super_hc`), karena itu data, bukan nama field;
  - isi snapshot tersimpan (`before`, `after`, `actorSnapshot`, `details`, `metadata`, `payload`);
  - `errors` validasi, karena kuncinya nama field request.
- **Field request tetap snake_case** (nama field form dan aturan FormRequest), misalnya `lock_version`, `cycle_id`, `request_id`.
- **Daftar berpaginasi:** `{ data: [...], meta: { currentPage, lastPage, perPage, total } }`.
- **Mutasi:** `{ data, replayed }` lewat `MutationRunner` (idempoten per `request_id`), ditambah `workspace` (delta section halaman) atau `workspaceRefreshRequired: true` dari `AppendWorkspaceUpdate`.
- **Error:** `{ message, code }` dengan status yang sesuai (403, 404, 409, 422, 503); error validasi menambah `errors`.

## Kinerja dan keamanan

- **Autentikasi per request:** guard Better Auth memuat user dan me-resolve scope sekali; `ActiveContext` memakai hasil yang sama (atribut request `better_auth_context`), dan cek schema v2 (`DomainSchema::ready`) dijalankan sekali per request. `auth_sessions.last_activity_at` ditulis paling sering sekali per menit, sehingga batas idle 30 menit bisa berakhir paling cepat satu menit lebih awal, tidak pernah lebih lambat.
- **Konversi camelCase** dilakukan dari data asli respons (`JsonResponse::$original`), tanpa decode JSON ulang.
- **Header keamanan** (`SecurityHeaders`) di semua respons web: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: same-origin`, HSTS saat HTTPS, dan `X-Powered-By` dihapus. JSON selalu `Cache-Control: no-store, private`.
- **Masuk dan kata sandi:** `GET/POST /login`, `POST /logout`, `GET /forgot-password` (form), `POST /forgot-password` (kirim tautan ke email akun; jawaban sama untuk akun yang ada maupun tidak), `GET /reset-password/{token}?email=` (form kata sandi baru), `POST /reset-password`. Tautan berlaku 60 menit dan sekali pakai; token disimpan sebagai hash di `password_reset_tokens`. Pembatasan: `throttle:login` (5/menit per akun+IP, 60/menit per IP) dan `throttle:password-reset` (3/15 menit per akun+IP, 10/menit per IP), keduanya kembali ke form dengan pesan waktu tunggu.
- **Satu sesi per akun:** login yang berhasil menghapus sesi akun itu di perangkat lain. Perangkat lama menerima 401 `SESSION_REPLACED` (JSON) atau dialihkan ke `/login` dengan pesan. Ganti kata sandi (profil, lupa kata sandi, atau Admin) dan perubahan status/peran/email mengakhiri semua sesi akun.
- **Server login (Better Auth):** hanya dipanggil Laravel dan hanya menjawab permintaan yang membawa header `X-Kpi-Internal` (HMAC dari `BETTER_AUTH_SECRET`). Permintaan lain dijawab 404, sehingga aman walau di cPanel layanan ini berjalan sebagai Node.js App dengan alamat web sendiri. Lihat `docs/deploy/DEPLOY-CPANEL.md`.
- **Pencarian:** teks pencarian pengguna dipakai di `LIKE` lewat `App\Support\Like`, sehingga `%`, `_` dan `\` dicari apa adanya (bukan wildcard).
- **Log:** penolakan aturan bisnis (`BusinessRule`, dijawab 4xx ke pengguna) tidak ditulis ke log error.
- **Server:** `npm start` menjalankan PHP dengan OPcache bila ekstensinya tersedia (timestamp tetap dicek tiap request). Produksi wajib OPcache, `php artisan optimize`, dan `APP_DEBUG=false` (dengan debug aktif, respons error JSON memuat stack trace).

## Bacaan JSON

Untuk semua role assessment (`/{unit|division|hc}/data/...`):

- `workspace?page=<profil>&only[]=…`: DTO terikat scope; section dan jendela bulan mengikuti profil halaman (`AbproveDesign::WORKSPACE_PROFILES`). Profil `kerja` membawa section `drafts`: draft milik pengguna (KU/KD) pada periode terbuka, sehingga draft termuat tanpa request tambahan.
- `dashboard?cycle=YYYY-MM`: ringkasan dashboard teragregasi SQL (metrik dan pembanding bulan lalu, ketuntasan, sebaran nilai, tugas, jadwal periode UTC beserta perpanjangan, progres per divisi/unit/staf).
- `insights?cycle_id=…`: data halaman laporan/analitik (status per unit, progres divisi, skor, temuan, peringkat).
- `report-export?period=month|quarter|semester|year&year=…[&index=…]`: data ekspor periode; `items` dan `definitions` berupa baris posisional yang di-stream.
- `notifications?cycle_id=…&filter=all|unread|action|reminder|monitor` (berpaginasi). Setiap baris punya kategori:
  - `action`: perlu tindakan akun ini, misalnya pengajuan dikembalikan (KU), pengajuan menunggu keputusan (KD), permintaan perpanjangan (Super HC), atau keputusan/pemberian perpanjangan (KU/KD);
  - `reminder`: penilaian sendiri yang belum diisi (KU/KD);
  - `monitor`: progres organisasi (Super HC).

  Ringkasan di workspace (`notifications`) memuat item `action` terbaru, total per kategori/status/jenis (`groups`), dan `unread` untuk lonceng: item `action` yang belum dibaca ditambah satu per kelompok pengingat yang belum dibaca.
- `assessments/{id}/timeline` dan `assessment-history?cycle_id=…&employee_id|subject_user_id=…`: riwayat penilaian.

Khusus Super HC (`/hc/data/...`): `activities` (berpaginasi) dan `activities/{id}`, `extensions?cycle=YYYY-MM`, `kpi-workspace?cycle=YYYY-MM[&include_assessments=1|&only=patterns]` (dokumen KPI & Periode: `periods`, `patterns`, `patternAssignments`, kesiapan, KPI lama yang dapat dikonversi), dan `organization/{divisions|units|positions|employees}/{id}` (riwayat kepala/penempatan).

Admin (`/admin/data/...`): `accounts` (berpaginasi), `logs/{audit|login|email}` (berpaginasi) dan `logs/audit/{id}`, `reminders/settings`, `reminders/cycles`, `reminders/preview`.

## Mutasi per role

- **Kepala Unit:** `POST assessments`, `assessments/{id}/resubmit|withdraw`, `extensions`, `extensions/{id}/cancel`.
- **Kepala Divisi:** `POST assessments` (nilai Kepala Unit), `assessments/{id}/approve|adjust|return|resubmit`, `assessments/bulk-approve`, `extensions`, `extensions/{id}/cancel`.
- **Super HC:**
  - Organisasi: `POST/PATCH/DELETE organization/{resource}[/{id}]`.
  - Staf: `employees/import-preview` + `employees/import`, `employees/transfer-preview` + `employees/transfer`.
    - Impor menerima `rows` (sheet Staf) dan `masters` (sheet Jabatan, Divisi dan Unit dari template XLSX).
    - Kode master yang belum ada dibuat dalam transaksi yang sama, berurutan jabatan, divisi, lalu unit. Divisi dan unit baru wajib menyertakan `head` (NIP login atau email akun kepala yang belum memimpin area lain).
    - Kode yang sudah ada tidak diubah.
    - File boleh berisi master saja tanpa staf.
  - Kepala: `heads/reassign-preview` + `heads/reassign`.
  - KPI & Periode: `PUT kpi-workspace`, `DELETE kpi-workspace/periods/{YYYY-MM}` (hanya periode Direncanakan tanpa penilaian/riwayat; pola dan penugasannya ikut terhapus), `kpi-workspace/import-preview` + `kpi-workspace/import` (`edits[].skip` melewati satu KPI dari impor).
  - Periode dan perpanjangan: `cycles/{id}/close`, `extensions/grant`, `extensions/{id}/approve|reject`.
- **Draft pengisian nilai (KU dan KD):**
  - `PUT assessment-drafts` (simpan otomatis) dan `DELETE assessment-drafts` (buang draft), body `{cycle_id, kind: score|review, subject_id[, payload]}`.
  - Draft `score` = lembar yang belum dikirim (KU untuk staf, KD untuk Kepala Unit). Draft `review` = Nilai KD, catatan KPI dan catatan umum KD pada pengajuan staf.
  - Draft hanya milik penulisnya, bukan bagian dari penilaian, riwayat, audit maupun laporan.
  - Server memeriksa scope orang yang dinilai dan menolak draft untuk lembar yang sudah dikirim.
  - Draft dihapus otomatis saat lembar dikirim atau diajukan ulang, atau saat pengajuan disetujui, dikoreksi, dikembalikan atau dibatalkan.
- **Semua role:** `POST notifications/read` (semua, `keys[]` tertentu, atau satu `category`), `POST profile`.
- **Admin:** `POST/PATCH/DELETE accounts[/{id}]`, `POST reminders`, `PUT reminders/settings`, `POST profile`.
  - Role `kepala_unit` ditampilkan sebagai "Kepala Unit/Ruang". Satu role ini dipakai untuk kepala unit maupun kepala ruang rawat inap.

Selain draft pribadi di atas, tidak ada endpoint start/submit parsial/publish terpisah atau finalisasi HC. Master KPI lama (`kpi-templates` CRUD, `/hc/import`) dan CRUD periode (`/hc/cycles`) sudah dihapus; KPI dan periode dikelola lewat `kpi-workspace`.

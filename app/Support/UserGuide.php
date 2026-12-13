<?php

namespace App\Support;

/**
 * Content of the in-app guide (Panduan) per role: a short monthly flow, one section per feature with its purpose,
 * steps and notes, the status glossary and frequent questions. Sections link to their page through the view keys
 * of AbproveDesign::link(). Keep the wording in line with the labels on screen.
 */
final class UserGuide
{
    /** Role intro, flow, sections, statuses and questions. */
    public static function for(string $role): array
    {
        return match ($role) {
            'ku' => self::unitHead(),
            'kd' => self::divisionHead(),
            'hc' => self::superHc(),
            default => self::admin(),
        };
    }

    private static function unitHead(): array
    {
        return [
            'title' => 'Panduan Kepala Unit/Ruang',
            'intro' => 'Anda menilai kinerja bulanan setiap staf di unit Anda berdasarkan KPI yang disusun Super HC, lalu mengajukannya ke Kepala Divisi untuk diputuskan.',
            'flow' => [
                ['Periode dibuka', 'Super HC membuka periode bulan penilaian beserta jadwal dan tenggatnya.'],
                ['Isi nilai staf', 'Isi nilai setiap KPI untuk tiap staf. Isian tersimpan otomatis sebagai draft.'],
                ['Ajukan', 'Ajukan penilaian yang lengkap ke Kepala Divisi. Angka terkunci selama menunggu keputusan.'],
                ['Final atau perbaiki', 'Kepala Divisi menetapkan Final, mengoreksi nilai, atau mengembalikan untuk diperbaiki.'],
            ],
            'sections' => [
                [
                    'id' => 'dashboard', 'title' => 'Dashboard', 'icon' => 'chart', 'page' => 'dashboard',
                    'lead' => 'Ringkasan pekerjaan unit Anda pada periode yang dipilih.',
                    'steps' => [
                        'Lihat progres penilaian unit: berapa staf yang belum diisi, diajukan, dikembalikan dan sudah Final.',
                        'Periksa jadwal periode dan sisa waktu sampai tenggat pengajuan (semua jam dalam WIB).',
                        'Buka daftar tugas untuk langsung menuju staf yang perlu diisi atau diperbaiki.',
                        'Lihat sebaran nilai Final, rata-rata per KPI dan laporan lengkap melalui tautan laporan.',
                    ],
                    'notes' => ['Ganti bulan yang dilihat melalui tombol periode di bagian atas layar.'],
                ],
                [
                    'id' => 'isi-nilai', 'title' => 'Isi nilai staf', 'icon' => 'edit', 'page' => 'nilai',
                    'lead' => 'Tempat utama mengisi penilaian setiap staf di unit Anda.',
                    'steps' => [
                        'Pilih staf di daftar sebelah kiri. Gunakan kolom cari (nama atau NIP) atau tombol "Perlu diisi" untuk menyaring staf yang belum selesai. Di layar kecil, pilih staf dari menu di bagian atas.',
                        'Isi nilai setiap KPI. KPI manual diisi bilangan bulat 10–100. KPI berformula diisi angka pengukurannya (misalnya pekerjaan selesai dan total pekerjaan); nilainya dihitung otomatis.',
                        'Periksa kolom Hasil (nilai × bobot), Total dan Kategori yang dihitung otomatis di bawah lembar.',
                        'Isi temuan positif dan temuan negatif bila perlu (opsional).',
                        'Tekan "Ajukan ke Kepala Divisi", periksa total pada jendela konfirmasi, lalu konfirmasi.',
                    ],
                    'notes' => [
                        'Isian tersimpan otomatis sebagai draft beberapa saat setelah Anda berhenti mengetik. Anda boleh pindah ke staf lain atau menutup halaman; isian tetap ada. Staf dengan draft ditandai label "Draft".',
                        'Tombol "Buang draft" mengembalikan lembar ke kondisi sebelum diisi.',
                        '"Salin bulan lalu" mengisi KPI yang sama persis dengan nilai Final bulan sebelumnya; periksa kembali sebelum mengajukan.',
                        'Tekan Enter untuk pindah ke KPI berikutnya. Tombol "Berikutnya" membuka staf berikutnya yang perlu diisi.',
                        'Bila muncul pesan KPI belum disusun, hubungi Super HC.',
                    ],
                ],
                [
                    'id' => 'perbaiki', 'title' => 'Memperbaiki penilaian yang dikembalikan', 'icon' => 'back', 'page' => 'nilai',
                    'lead' => 'Kepala Divisi dapat mengembalikan pengajuan beserta catatan agar Anda memperbaikinya.',
                    'steps' => [
                        'Buka staf berstatus "Dikembalikan" (muncul paling atas di daftar dan di notifikasi). Pengembalian juga dikirim ke email Anda beserta alasan, catatan per KPI dan batas ajuan ulang.',
                        'Baca catatan Kepala Divisi di atas lembar dan catatan per KPI.',
                        'Ubah nilai pada KPI yang dibuka. Jika pengembalian hanya untuk KPI tertentu, KPI lain terkunci.',
                        'Tekan "Ajukan ke Kepala Divisi" untuk mengajukan ulang.',
                    ],
                    'notes' => [
                        'Tab Riwayat pada lembar menampilkan seluruh perjalanan pengajuan, termasuk pengembalian dan koreksi sebelumnya.',
                        'Bila Kepala Divisi mengoreksi nilai lalu menetapkan Final, Anda menerima notifikasi dan email "Nilai … dikoreksi Kepala Divisi" berisi KPI yang diubah, nilai usulan, nilai Final dan catatannya. KPI yang dikoreksi ditandai pada lembar beserta nilai usulan Anda.',
                    ],
                ],
                [
                    'id' => 'pengajuan', 'title' => 'Pengajuan', 'icon' => 'inbox', 'page' => 'pengajuan',
                    'lead' => 'Daftar seluruh penilaian unit pada periode ini beserta statusnya.',
                    'steps' => [
                        'Saring berdasarkan status, misalnya Diajukan atau Dikembalikan, atau cari nama.',
                        'Tekan "Tinjau" untuk membaca lembar dan riwayatnya, atau "Isi nilai"/"Perbaiki" untuk membuka lembar.',
                    ],
                    'notes' => ['Selama status masih Diajukan, Anda dapat menekan "Batalkan pengajuan" di halaman Isi nilai. Seluruh angka pengajuan dihapus dan staf harus diisi ulang.'],
                ],
                [
                    'id' => 'riwayat', 'title' => 'Riwayat dan laporan', 'icon' => 'clock', 'page' => 'riwayat',
                    'lead' => 'Rekap hasil penilaian unit Anda sepanjang tahun.',
                    'steps' => [
                        'Lihat rata-rata nilai per KPI, status penilaian, peringkat dan nilai per karyawan.',
                        'Saring berdasarkan staf atau kelompok KPI, dan pilih tahun melalui tombol periode.',
                        'Ekspor ke Excel per bulan, kuartal, semester atau tahun.',
                    ],
                    'notes' => ['Bulan-bulan sebelumnya hanya menampilkan hasil Final. Nilai Final tersimpan beserta snapshot KPI saat penilaian dan hanya dapat dibaca.'],
                ],
                [
                    'id' => 'kpi', 'title' => 'KPI Unit', 'icon' => 'table', 'page' => 'kpi',
                    'lead' => 'KPI, target, formula dan bobot yang berlaku untuk staf unit Anda.',
                    'steps' => ['Periksa indikator setiap staf sebelum mengisi nilai, termasuk cara perhitungan KPI berformula.'],
                    'notes' => ['KPI disusun dan diterapkan oleh Super HC. Ajukan perubahan KPI kepada Super HC.'],
                ],
                [
                    'id' => 'tim', 'title' => 'Anggota Unit', 'icon' => 'users', 'page' => 'tim',
                    'lead' => 'Daftar staf yang ditempatkan di unit Anda pada periode ini.',
                    'steps' => ['Lihat jabatan dan status penilaian tiap staf, lalu tekan "Buka penilaian" untuk mengisinya.'],
                    'notes' => ['Penambahan staf dan mutasi dilakukan oleh Super HC.'],
                ],
                [
                    'id' => 'tenggat', 'title' => 'Tenggat dan perpanjangan', 'icon' => 'calendar', 'page' => 'dashboard',
                    'lead' => 'Setiap periode punya tenggat pengajuan. Setelah lewat, pengisian terkunci.',
                    'steps' => [
                        'Jika butuh waktu tambahan, buka Dashboard lalu tekan "Ajukan perpanjangan".',
                        'Pilih +3 hari, +7 hari atau tanggal sendiri, tulis alasannya, lalu "Kirim permintaan".',
                        'Super HC memutuskan; hasilnya muncul di notifikasi dan email.',
                    ],
                    'notes' => ['Saat periode ditutup, penilaian yang belum diajukan ditandai "Tidak dinilai" dan tidak masuk perhitungan rerata.'],
                ],
                ...self::shared('ku'),
            ],
            'statuses' => self::statuses(),
            'faq' => [
                ['Mengapa saya tidak bisa mengisi nilai?', 'Periksa bahwa periode sudah dibuka, tenggat belum lewat, KPI staf sudah disusun Super HC, dan status penilaian masih Belum diisi atau Dikembalikan. Penilaian yang Diajukan atau Final terkunci.'],
                ['Apakah isian hilang jika saya pindah staf atau menutup halaman?', 'Tidak. Isian tersimpan otomatis sebagai draft. Jika muncul tulisan "Draft belum tersimpan", periksa koneksi lalu ketik lagi agar draft dikirim ulang.'],
                ['Saya salah mengajukan nilai, bagaimana?', 'Selama status masih Diajukan, tekan "Batalkan pengajuan" di halaman Isi nilai, lalu isi dan ajukan kembali. Setelah Final, nilai tidak dapat diubah.'],
                ['Staf saya tidak muncul di daftar.', 'Penempatan staf diatur Super HC. Minta Super HC memeriksa unit dan bulan efektif penempatan staf tersebut.'],
            ],
        ];
    }

    private static function divisionHead(): array
    {
        return [
            'title' => 'Panduan Kepala Divisi',
            'intro' => 'Anda memutuskan pengajuan nilai staf dari Kepala Unit/Ruang di divisi Anda, dan menilai langsung setiap Kepala Unit/Ruang.',
            'flow' => [
                ['Pengajuan masuk', 'Kepala Unit/Ruang mengajukan nilai staf. Pengajuan muncul di Persetujuan dan notifikasi.'],
                ['Tinjau', 'Bandingkan dengan bulan lalu, baca temuan dan riwayat pengajuan.'],
                ['Putuskan', 'Setujui menjadi Final, koreksi nilainya, atau kembalikan dengan catatan.'],
                ['Nilai Kepala Unit/Ruang', 'Isi nilai setiap Kepala Unit/Ruang; hasilnya langsung Final.'],
            ],
            'sections' => [
                [
                    'id' => 'dashboard', 'title' => 'Dashboard divisi', 'icon' => 'chart', 'page' => 'dashboard',
                    'lead' => 'Ringkasan progres penilaian seluruh unit di divisi Anda.',
                    'steps' => [
                        'Lihat progres per unit: pengajuan yang menunggu Anda, yang dikembalikan dan yang sudah Final.',
                        'Periksa jadwal periode dan tenggat persetujuan (WIB).',
                        'Buka laporan untuk melihat rata-rata per KPI, peringkat dan nilai per karyawan.',
                    ],
                    'notes' => ['Ganti bulan yang dilihat melalui tombol periode di bagian atas layar.'],
                ],
                [
                    'id' => 'persetujuan', 'title' => 'Persetujuan', 'icon' => 'check', 'page' => 'persetujuan',
                    'lead' => 'Daftar pengajuan nilai staf. Secara bawaan hanya menampilkan yang berstatus Diajukan.',
                    'steps' => [
                        'Tekan "Tinjau" pada sebuah pengajuan untuk membuka lembarnya.',
                        'Pilih keputusan di bagian atas dialog: "Setujui", "Koreksi nilai" atau "Kembalikan".',
                        'Setujui: tekan "Tetapkan Final". Nilai usulan Kepala Unit/Ruang menjadi hasil resmi.',
                        'Koreksi nilai: isi kotak "Nilai koreksi Anda" hanya pada KPI yang ingin diubah (kosongkan untuk memakai usulan Kepala Unit/Ruang). Tekan "Simpan koreksi" untuk menyimpan tanpa memutuskan, atau "Tetapkan Final dengan nilai koreksi".',
                        'Kembalikan: pilih "KPI tertentu" lalu centang KPI dan tulis catatannya, atau "Seluruh penilaian" dengan alasan. Tekan "Kembalikan ke Kepala Unit/Ruang".',
                        'Tekan "Pengajuan berikutnya" untuk lanjut ke pengajuan lain tanpa menutup dialog.',
                    ],
                    'notes' => [
                        'Nilai koreksi untuk KPI manual berupa bilangan bulat 10–100; untuk KPI berformula 0–100 dengan maksimal 2 desimal. Usulan Kepala Unit/Ruang tetap tercatat di riwayat, dan Kepala Unit/Ruang mendapat notifikasi dan email saat penilaian yang dikoreksi menjadi Final.',
                        'Nilai koreksi, catatan dan keputusan yang belum disimpan tersimpan otomatis sebagai draft, termasuk saat Anda membuka pengajuan lain.',
                        'Kolom "Nilai bulan lalu" membantu membandingkan indikator yang sama dengan hasil Final bulan sebelumnya.',
                        'Untuk menyetujui banyak pengajuan sekaligus, centang pengajuan di tabel lalu tekan "Finalkan pilihan". Cara ini memakai nilai usulan tanpa koreksi.',
                    ],
                ],
                [
                    'id' => 'nilai-kepala', 'title' => 'Nilai Kepala Unit/Ruang', 'icon' => 'clipboard', 'page' => 'nilai-kepala',
                    'lead' => 'Anda menilai langsung setiap Kepala Unit/Ruang di divisi Anda.',
                    'steps' => [
                        'Pilih Kepala Unit/Ruang di daftar kiri (atau dari menu di layar kecil).',
                        'Isi nilai setiap KPI: KPI manual bilangan bulat 10–100, KPI berformula diisi angka pengukurannya.',
                        'Isi temuan positif dan negatif bila perlu, lalu tekan "Tetapkan Final".',
                    ],
                    'notes' => [
                        'Penilaian Kepala Unit/Ruang tidak melalui persetujuan: setelah Anda konfirmasi, hasilnya langsung Final dan hanya dapat dibaca.',
                        'Isian tersimpan otomatis sebagai draft; Anda boleh berpindah Kepala Unit/Ruang tanpa kehilangan isian. "Buang draft" mengosongkan kembali lembar.',
                    ],
                ],
                [
                    'id' => 'kpi', 'title' => 'KPI Divisi', 'icon' => 'table', 'page' => 'kpi',
                    'lead' => 'KPI, target, formula dan bobot yang berlaku untuk Kepala Unit/Ruang dan staf di divisi Anda.',
                    'steps' => ['Periksa indikator sebelum meninjau atau menilai, termasuk cara perhitungan KPI berformula.'],
                    'notes' => ['KPI disusun dan diterapkan oleh Super HC.'],
                ],
                [
                    'id' => 'tim', 'title' => 'Tim Divisi', 'icon' => 'users', 'page' => 'tim',
                    'lead' => 'Daftar Kepala Unit/Ruang dan staf per unit di divisi Anda.',
                    'steps' => ['Pilih unit untuk melihat anggotanya dan status penilaiannya, lalu tekan "Buka penilaian".'],
                    'notes' => [],
                ],
                [
                    'id' => 'tenggat', 'title' => 'Tenggat persetujuan dan perpanjangan', 'icon' => 'calendar', 'page' => 'dashboard',
                    'lead' => 'Keputusan atas pengajuan staf dan penilaian Kepala Unit/Ruang punya tenggat sendiri.',
                    'steps' => [
                        'Jika butuh waktu tambahan, buka Dashboard lalu tekan "Ajukan perpanjangan".',
                        'Pilih +3 hari, +7 hari atau tanggal sendiri, tulis alasannya, lalu "Kirim permintaan".',
                        'Super HC memutuskan; hasilnya muncul di notifikasi dan email.',
                    ],
                    'notes' => ['Saat periode ditutup, pengajuan staf yang belum diputuskan difinalkan otomatis dengan nilai Kepala Unit/Ruang, dan Kepala Unit/Ruang yang belum dinilai ditandai "Tidak dinilai".'],
                ],
                ...self::shared('kd'),
            ],
            'statuses' => self::statuses(),
            'faq' => [
                ['Apa beda "Simpan koreksi" dan "Tetapkan Final dengan nilai koreksi"?', 'Simpan koreksi menyimpan koreksi Anda sementara pengajuan tetap menunggu keputusan. Tetapkan Final menyimpan koreksi sekaligus mengunci nilai sebagai hasil resmi.'],
                ['Kapan memakai "Kembalikan" dibanding "Koreksi nilai"?', 'Kembalikan bila Kepala Unit/Ruang perlu memperbaiki data atau pengukurannya sendiri. Koreksi nilai bila Anda sudah yakin dengan nilai yang benar.'],
                ['Mengapa tombol keputusan tidak dapat ditekan?', 'Dialog menjelaskan alasannya, misalnya pengajuan sudah Final, sudah dikembalikan, berasal dari periode lain, atau tenggat persetujuan sudah lewat.'],
                ['Apakah koreksi saya terlihat oleh Kepala Unit/Ruang?', 'Ya. Setelah Final, Kepala Unit/Ruang menerima notifikasi dan email "Nilai … dikoreksi Kepala Divisi". Lembar penilaiannya menandai KPI yang dikoreksi beserta nilai usulan, dan riwayat mencatat catatan serta siapa yang memutuskan.'],
            ],
        ];
    }

    private static function superHc(): array
    {
        return [
            'title' => 'Panduan Super HC',
            'intro' => 'Anda menyiapkan struktur organisasi, staf, KPI dan periode penilaian, memantau progres seluruh organisasi, serta memutuskan perpanjangan tenggat. Keputusan atas nilai tetap ada pada Kepala Divisi.',
            'flow' => [
                ['Siapkan struktur', 'Divisi, unit, jabatan dan kepala tiap area. Akun kepala dibuat Admin.'],
                ['Masukkan staf', 'Tambah satu per satu atau impor dari berkas CSV/XLSX.'],
                ['Siapkan KPI & periode', 'Susun pola KPI, terapkan ke penerima, lalu buka periode.'],
                ['Pantau dan tutup', 'Pantau progres, putuskan perpanjangan, tutup periode, lalu ekspor laporan.'],
            ],
            'sections' => [
                [
                    'id' => 'dashboard', 'title' => 'Dashboard', 'icon' => 'chart', 'page' => 'dashboard',
                    'lead' => 'Ringkasan progres penilaian seluruh organisasi.',
                    'steps' => [
                        'Lihat progres per divisi dan unit, jadwal periode, sebaran nilai Final dan aktivitas terbaru.',
                        'Buka laporan lengkap untuk rata-rata per KPI, status per unit, peringkat dan nilai per karyawan.',
                        'Ekspor laporan per bulan, kuartal, semester atau tahun untuk seluruh organisasi, satu divisi atau satu unit.',
                    ],
                    'notes' => [],
                ],
                [
                    'id' => 'rekap', 'title' => 'Rekap penilaian', 'icon' => 'check', 'page' => 'rekap',
                    'lead' => 'Seluruh penilaian staf dan Kepala Unit/Ruang pada periode yang dipilih.',
                    'steps' => [
                        'Saring berdasarkan divisi, unit, jenis, status atau nama.',
                        'Tekan "Tinjau" untuk membaca lembar penilaian beserta riwayat lengkapnya.',
                    ],
                    'notes' => ['Rekap hanya dapat dibaca. Keputusan Final, koreksi dan pengembalian dilakukan oleh Kepala Divisi.'],
                ],
                [
                    'id' => 'struktur', 'title' => 'Struktur & Staf', 'icon' => 'users', 'page' => 'struktur',
                    'lead' => 'Data divisi, unit/ruang, jabatan, staf dan kepala setiap area. Isi berurutan: Divisi, Unit/Ruang, lalu Staf.',
                    'steps' => [
                        'Pastikan Admin sudah membuat akun Kepala Divisi dan Kepala Unit/Ruang; setiap divisi dan unit/ruang wajib dipilihkan kepalanya saat dibuat.',
                        'Tab Divisi: tambah divisi dan pilih Kepala Divisi-nya.',
                        'Tab Unit: tambah unit atau ruang rawat inap, pilih divisinya dan Kepala Unit/Ruang-nya.',
                        'Tab Jabatan: jabatan staf tetap dua, yaitu Ketua Unit dan Pelaksana. Jabatan tidak dapat ditambah, diubah atau dihapus.',
                        'Tab Staf: tambah staf dengan NIP unik, jabatan, unit/ruang dan bulan efektif penempatan.',
                        'Impor staf: unduh "Template XLSX", isi sheet Staf (kode jabatan dan unit dipilih dari dropdown), pilih berkas, periksa pratinjau, lalu tekan "Impor".',
                        'Divisi atau unit yang belum ada dapat ditambahkan di file yang sama: isi baris baru di sheet Divisi atau Unit dengan kode unik. Kode jabatan hanya KETUA-UNIT atau PELAKSANA. Divisi dan unit baru wajib mengisi akun_kepala (email atau NIP login akun kepala dari Admin yang belum memimpin area lain). Semua dibuat sekaligus saat impor; kode yang sudah ada tidak diubah.',
                        'Mutasi staf massal: pilih staf, unit tujuan dan bulan efektif, periksa pratinjau, lalu simpan.',
                        'Staf dan kepala ikut KPI & Periode mulai bulan tertentu: "Mulai dinilai sejak" (staf) dan "Kepala mulai menjabat sejak" (unit/divisi). Isi bawaannya periode tertua yang belum ditutup, karena penilaian suatu bulan disiapkan setelah bulan itu berakhir. Bila staf atau kepala tidak muncul di KPI suatu periode, buka Ubah lalu majukan bulannya.',
                        'Ubah kepala area melalui "Ubah kepala…": ganti kepala, lepas kepala dengan pengganti, pindahkan kepala ke area lain, atau tukar kepala dua area.',
                    ],
                    'notes' => [
                        'Akun Kepala Divisi dan Kepala Unit/Ruang dibuat oleh Admin; akun baru dapat masuk setelah Anda menunjuknya sebagai kepala area.',
                        'Pratinjau perubahan kepala menunjukkan penilaian non-Final yang akan dilanjutkan oleh kepala baru.',
                        'Staf tidak memerlukan akun untuk dinilai.',
                        'Staf keluar/resign: tekan "Hapus" pada baris staf. Staf yang belum pernah dinilai dihapus permanen; staf yang sudah punya riwayat penilaian dinonaktifkan agar nilai dan riwayatnya tetap ada di laporan.',
                        'Divisi dan unit yang sudah dipakai tidak dihapus, melainkan dinonaktifkan lewat "Ubah".',
                    ],
                ],
                [
                    'id' => 'kpi', 'title' => 'KPI & Periode', 'icon' => 'table', 'page' => 'kpi',
                    'lead' => 'Pola KPI untuk staf dan Kepala Unit/Ruang, serta periode penilaian bulanan.',
                    'steps' => [
                        'Periode: tekan "Buat periode", isi bulan, jadwal (WIB) pembukaan, tenggat pengisian, tenggat persetujuan dan penutupan, serta batas kategori nilai.',
                        'Pola KPI: tekan "Buat pola KPI", isi identitas pola dan jenis penerima (staf atau Kepala Unit/Ruang).',
                        'Isi KPI & bobot hingga total 100%. Pilih metode manual atau formula; untuk formula isi variabel, target dan arah ("Semakin tinggi semakin baik" atau "Semakin rendah semakin baik").',
                        'Tekan "Terapkan pola" lalu pilih penerima. Gunakan "Cek bobot per orang" untuk memastikan setiap orang tepat 100%.',
                        'Pantau "Kesiapan pola KPI" dan "Lihat staf tanpa pola" sampai semua penerima siap, lalu tekan "Buka periode".',
                    ],
                    'notes' => [
                        '"Duplikat", "Gunakan KPI sebelumnya" dan "Impor pola" mempercepat penyusunan bulan berikutnya.',
                        'Penilaian yang sudah diajukan memakai snapshot KPI saat itu. Perubahan pola tidak mengubah penilaian lama.',
                        'Periode tertutup hanya dapat dibaca.',
                    ],
                ],
                [
                    'id' => 'perpanjangan', 'title' => 'Perpanjangan tenggat dan penutupan periode', 'icon' => 'calendar', 'page' => 'perpanjangan',
                    'lead' => 'Permintaan perpanjangan dari Kepala Unit/Ruang atau Kepala Divisi dan area yang tertahan karena tenggat lewat.',
                    'steps' => [
                        'Buka tab Permintaan. Tekan "Setujui perpanjangan", tentukan tenggat baru (dan batas persetujuan Kepala Divisi untuk unit), tambahkan catatan bila perlu.',
                        'Untuk menolak, tekan "Tolak permintaan" dan tulis alasan penolakan.',
                        'Tab "Tertahan tanpa permintaan" menampilkan area yang tenggatnya lewat; Anda dapat memberi perpanjangan langsung.',
                        '"Perpanjang semua area" memperpanjang tenggat seluruh organisasi sekaligus.',
                        'Di akhir periode tekan "Tutup periode" dan periksa pratinjaunya sebelum mengonfirmasi.',
                    ],
                    'notes' => [
                        'Saat periode ditutup, pengajuan yang masih Diajukan difinalkan otomatis dengan nilai Kepala Unit/Ruang; penilaian yang belum selesai ditandai "Tidak dinilai".',
                        'Pemohon menerima keputusan melalui notifikasi dan email.',
                    ],
                ],
                [
                    'id' => 'aktivitas', 'title' => 'Riwayat aktivitas', 'icon' => 'clock', 'page' => 'aktivitas',
                    'lead' => 'Jejak seluruh perubahan data: struktur, staf, KPI, periode dan penilaian.',
                    'steps' => [
                        'Saring berdasarkan tindakan, periode atau rentang tanggal.',
                        'Buka sebuah baris untuk melihat nilai sebelum dan sesudah perubahan beserta pelakunya.',
                    ],
                    'notes' => ['Riwayat hanya dapat dibaca. Pelaku tercatat sesuai identitasnya saat tindakan dilakukan.'],
                ],
                ...self::shared('hc'),
            ],
            'statuses' => self::statuses(),
            'faq' => [
                ['Kepala Unit/Ruang tidak dapat mengisi nilai seorang staf.', 'Periksa bahwa staf ditempatkan di unit yang benar pada bulan tersebut, mendapat pola KPI dengan bobot 100%, dan periode sudah dibuka.'],
                ['Bagaimana mengubah KPI di tengah periode?', 'Ubah atau terapkan pola baru. Penilaian yang sudah diajukan tetap memakai snapshot KPI lama; perubahan berlaku untuk penilaian yang belum diajukan.'],
                ['Staf atau Kepala Unit/Ruang tidak muncul di KPI & Periode.', 'Mereka baru ikut mulai bulan yang tercatat. Di Struktur & Staf, buka Ubah pada staf ("Mulai dinilai sejak") atau pada unit ("Kepala mulai menjabat sejak"), pilih bulan periode yang dimaksud, lalu simpan. Bulan pada periode yang sudah ditutup atau yang sudah memiliki penilaian tidak dapat diubah.'],
                ['Kepala area berhenti atau diganti.', 'Gunakan "Ubah kepala…" di Struktur & Staf. Penilaian non-Final di area tersebut dilanjutkan oleh kepala pengganti; riwayat tetap mencatat penilai sebelumnya.'],
                ['Apa yang terjadi pada penilaian yang belum selesai saat periode ditutup?', 'Pengajuan yang menunggu keputusan difinalkan otomatis dengan nilai Kepala Unit/Ruang. Penilaian yang belum diajukan ditandai Tidak dinilai dan tidak masuk rerata.'],
            ],
        ];
    }

    private static function admin(): array
    {
        return [
            'title' => 'Panduan Admin',
            'intro' => 'Anda mengelola akun pengguna, pengingat email dan memantau log sistem. Data penilaian dikelola Super HC dan para kepala.',
            'flow' => [
                ['Buat akun', 'Buat akun Super HC, Kepala Divisi, Kepala Unit/Ruang dan Admin.'],
                ['Penunjukan area', 'Super HC menunjuk akun kepala sebagai kepala divisi atau unit.'],
                ['Pengingat', 'Atur pengingat email otomatis atau kirim manual.'],
                ['Pantau log', 'Periksa aktivitas, login dan pengiriman email.'],
            ],
            'sections' => [
                [
                    'id' => 'akun', 'title' => 'Akun pengguna', 'icon' => 'users', 'page' => 'akun',
                    'lead' => 'Daftar seluruh akun beserta perannya.',
                    'steps' => [
                        'Tambah akun: isi nama, email, NIP login, peran dan kata sandi awal, lalu simpan. Klik ikon mata untuk melihat kata sandi yang diketik, atau "Buat kata sandi acak" untuk membuat kata sandi kuat otomatis.',
                        'Peran "Kepala Unit/Ruang" dipakai untuk kepala unit maupun kepala ruang rawat inap keperawatan; hak akses dan alurnya sama.',
                        'Ubah data akun atau atur ulang kata sandinya bila pengguna lupa.',
                        'Nonaktifkan akun yang tidak lagi dipakai.',
                    ],
                    'notes' => [
                        'Email dan NIP login harus unik. Akun yang sudah punya riwayat dinonaktifkan, bukan dihapus.',
                        'Akun Kepala Divisi/Unit/Ruang baru dapat masuk setelah Super HC menunjuknya sebagai kepala area. Admin dan Super HC langsung aktif.',
                    ],
                ],
                [
                    'id' => 'pengingat', 'title' => 'Pengingat email', 'icon' => 'bell', 'page' => 'pengingat',
                    'lead' => 'Email pengingat kepada kepala yang pekerjaannya belum selesai.',
                    'steps' => [
                        'Pengingat otomatis: atur jadwal pengiriman lalu tekan "Simpan". Jadwal berikutnya ditampilkan di halaman.',
                        'Kirim manual: pilih periode dan penerima, periksa "Daftar penerima" beserta jumlah pekerjaan yang belum selesai, lalu kirim.',
                    ],
                    'notes' => ['Pengingat otomatis tidak dikirim pada hari yang dicentang di "Tidak mengirim pada" (bawaan: Minggu); pengingat yang jatuh di hari itu dikirim di hari sebelumnya.', 'Unit atau divisi yang mendapat perpanjangan tenggat diingatkan berdasarkan batas barunya.', 'Akun yang mematikan email pemberitahuan di Profil dilewati. Hasil pengiriman (Terkirim, Gagal atau Antre) tercatat di bagian Riwayat pengiriman di halaman ini.'],
                ],
                [
                    'id' => 'log', 'title' => 'Log sistem', 'icon' => 'clock', 'page' => 'log',
                    'lead' => 'Catatan aktivitas perubahan data serta login/keluar (termasuk percobaan gagal, perangkat dan alamat IP).',
                    'steps' => ['Pilih tab Aktivitas atau Login & keluar, saring bila perlu, lalu buka baris aktivitas untuk melihat rinciannya.'],
                    'notes' => ['Log hanya dapat dibaca. Pelaku tercatat sesuai identitasnya saat tindakan.'],
                ],
                ...self::shared('adm'),
            ],
            'statuses' => [],
            'faq' => [
                ['Kepala baru tidak dapat masuk.', 'Pastikan akun aktif dan Super HC sudah menunjuknya sebagai kepala divisi atau unit.'],
                ['Pengguna lupa kata sandi.', 'Pengguna dapat memakai "Lupa kata sandi?" di halaman masuk, atau Admin mengatur ulang kata sandinya di Akun pengguna.'],
                ['Email pengingat tidak diterima.', 'Periksa Riwayat pengiriman di halaman Pengingat Email untuk status pengiriman, dan pastikan penerima tidak mematikan email pemberitahuan di profilnya.'],
            ],
        ];
    }

    /** Sections every role has: notifications and top bar, profile. */
    private static function shared(string $role): array
    {
        $sections = [];
        if ($role !== 'adm') {
            $sections[] = [
                'id' => 'notifikasi', 'title' => 'Notifikasi, periode dan pencarian', 'icon' => 'bell', 'page' => 'notifikasi',
                'lead' => 'Alat di bagian atas layar yang tersedia di setiap halaman.',
                'steps' => [
                    'Ikon lonceng menampilkan hal yang perlu Anda tindak lanjuti. Angka pada lonceng hanya menghitung yang penting dan belum dibaca.',
                    'Tekan sebuah notifikasi untuk langsung membuka halaman atau penilaian terkait; notifikasi itu otomatis ditandai dibaca.',
                    $role === 'hc'
                        ? 'Bagian "Pemantauan periode" merangkum progres organisasi per status. Tekan untuk membuka rekap yang sudah tersaring.'
                        : 'Bagian "Pengingat" merangkum penilaian Anda yang belum diisi dalam satu baris.',
                    'Tekan "Lihat semua notifikasi" untuk membuka halaman Notifikasi dengan filter Perlu tindakan, '.($role === 'hc' ? 'Pemantauan' : 'Pengingat').' dan Belum dibaca.',
                    'Tombol periode memilih bulan yang dilihat. Pencarian (Ctrl K) menemukan halaman, nama atau NIP dengan cepat.',
                ],
                'notes' => [],
            ];
        }
        $sections[] = [
            'id' => 'profil', 'title' => 'Profil dan keamanan akun', 'icon' => 'user', 'page' => 'profil',
            'lead' => 'Data diri, foto, kata sandi dan pengaturan pemberitahuan.',
            'steps' => [
                'Ubah nama, email, nomor telepon dan foto profil, lalu simpan.',
                'Ubah kata sandi di tab Keamanan: isi kata sandi saat ini, lalu kata sandi baru dua kali. Daftar syarat (minimal 12 karakter, huruf, angka, berbeda dari yang lama) dicentang otomatis, dan tombol Ubah kata sandi aktif setelah semua terpenuhi. Ikon mata menampilkan isi kolom.',
                'Lupa kata sandi? Keluar, lalu pilih "Lupa kata sandi?" di halaman masuk. Masukkan email atau NIP; tautan untuk membuat kata sandi baru dikirim ke email akun dan berlaku 60 menit.',
                'Atur apakah Anda menerima email pemberitahuan.',
                'Pilih tema tampilan (Sistem, Terang atau Gelap) dari menu akun di pojok kanan atas.',
            ],
            'notes' => [
                'Demi keamanan, sesi berakhir otomatis setelah 30 menit tanpa aktivitas. Masuk kembali untuk melanjutkan; draft penilaian tetap tersimpan.',
                'Satu akun hanya aktif di satu perangkat. Masuk di perangkat lain mengeluarkan sesi di perangkat sebelumnya. Bila Anda keluar tanpa merasa masuk di tempat lain, segera ganti kata sandi.',
                'Setelah kata sandi diubah, semua perangkat dikeluarkan dan Anda masuk kembali dengan kata sandi baru.',
            ],
        ];

        return $sections;
    }

    /** Status labels shown on assessments. */
    private static function statuses(): array
    {
        return [
            ['Belum', 'Belum diisi', 'Penilaian belum dibuat untuk periode ini.'],
            ['Diajukan', 'Diajukan', 'Kepala Unit/Ruang sudah mengajukan; angka terkunci sampai Kepala Divisi memutuskan.'],
            ['Dikembalikan', 'Dikembalikan', 'Kepala Divisi meminta perbaikan; Kepala Unit/Ruang memperbaiki lalu mengajukan ulang.'],
            ['Final', 'Final', 'Hasil resmi. Nilai, bobot dan kategori terkunci dan hanya dapat dibaca.'],
            ['Tidak dinilai', 'Tidak dinilai', 'Belum selesai saat periode ditutup; tidak masuk perhitungan rerata.'],
        ];
    }
}

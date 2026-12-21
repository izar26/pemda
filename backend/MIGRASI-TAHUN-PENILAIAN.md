# Migrasi tahun penilaian

Setiap tahun dalam RPJMD memiliki UUID sendiri. Migrasi mempertahankan UUID dan jadwal tahun lama, lalu membuat tahun yang belum ada. Data historis yang pernah ditulis ke satu UUID tetap terikat ke UUID tersebut. Bila beberapa tahun sebelumnya sudah tercampur, telusuri dokumen sumber dan sepakati pemetaannya sebelum migrasi. Tanggal pembuatan baris saja tidak cukup untuk menentukan tahun penilaian.

## Sebelum rilis

1. Uji di salinan basis data terbaru. Jalankan perintah berikut dari direktori backend versi baru sebelum migrasi. Simpan hasilnya di lokasi terbatas karena berisi ID OPD dan pengajuan per status.

   ```sh
   php artisan periode:audit --json > audit-sebelum.json
   ```

2. Hentikan proses bila perintah gagal atau `issues` berisi masalah. Periksa rentang bertumpuk, tahun duplikat dan penugasan auditor tanpa tahun. Cocokkan tahun aktif dengan keputusan pengelola. Daftar `missing_years` menunjukkan tahun yang akan dibuat.
3. Saat rilis, hentikan akses tulis termasuk worker, ambil cadangan dan uji pemulihannya di basis data terpisah. Ulangi audit pada basis data tujuan. Skrip `docker-deploy.sh` dapat melanjutkan proses ketika pencadangan gagal, jadi periksa cadangan secara terpisah.

## Pemetaan penugasan auditor lama

Jalankan `php artisan periode:audit` untuk simulasi tanpa perubahan data. Keluaran JSON mencatat jumlah penugasan kosong di `auditor_mapping.unassigned`, jumlah yang dapat dipetakan di `to_map`, tahun tujuan di `target_year` dan UUID tujuan di `target_id`. Periksa hasil simulasi dengan surat tugas sebelum melanjutkan.

Jika masih ada penugasan tanpa tahun pada skema lama, migrasi mensyaratkan tepat satu tahun tersimpan dengan status aktif dan rentang RPJMD valid. Tanggal mulai dan selesai boleh kosong. Setiap tanggal yang terisi harus berada dalam tahun kalender tujuan dan tanggal selesai tidak boleh mendahului tanggal mulai. Satu konflik menghentikan seluruh pemetaan. Tentukan tahun dari dokumen sumber bila data ambigu. Jangan menebak berdasarkan tahun aktif atau waktu pembuatan baris.

Migrasi hanya mengisi `periode_penilaian_id` yang kosong, termasuk pada penugasan nonaktif. Status, surat tugas dan waktu perubahan tetap sama. Tidak ada penyalinan penugasan ke tahun berikutnya. PostgreSQL mengunci penulisan pada tabel periode dan penugasan selama transaksi. Bila perubahan skema gagal, pemetaan ikut dibatalkan.

Instalasi yang sudah menyelesaikan migrasi `2026_12_14_000000` tidak menjalankannya lagi. Jangan memaksa rollback untuk mengulang pemetaan. Jika audit menemukan penugasan kosong pada skema tahunan, periksa manual.

## Penerapan dan pemeriksaan

Jalankan sekali dengan kode baru. Bila memakai skrip deploy, langkah migrasi sudah termasuk di dalamnya. **Jangan jalankan `db:seed` atau opsi deploy `--seed` pada instalasi berisi data.** `DatabaseSeeder` memanggil `UserAccountSeeder` yang menghapus akun selain akun bawaan dan mengatur ulang kata sandi Superadmin. `RbacSeeder` juga menyinkronkan seluruh izin peran bawaan. Migrasi izin tahunan sudah menambahkan izin yang dibutuhkan.

```sh
php artisan migrate --force
php artisan periode:audit --json > audit-sesudah.json
```

- Pastikan `issues` dan `missing_years` kosong. Pastikan `auditor_mapping.unassigned` bernilai nol. Pada penugasan yang dipetakan, kelompok UUID kosong berpindah ke UUID tujuan dengan jumlah per OPD tetap. Cocokkan UUID tahun lama dan jumlah data per tabel, UUID, OPD serta status pengajuan dengan hasil awal. Bandingkan berdasarkan kunci kelompok karena urutan baris dapat berbeda.
- Periksa jadwal dan perpanjangan tahun lama. Tinjau jadwal bawaan 2 Januari sampai 30 Desember untuk tahun baru sebelum digunakan.
- Pastikan hanya Superadmin yang mendapat izin baru secara default. Di lingkungan uji, coba aktivasi biasa saat ada pengajuan berjalan, lalu aktivasi paksa dengan alasan. Periksa log, status pengajuan lama dan penolakan simpan dari tab lama.
- Gunakan frontend dan backend versi yang sama. Mulai ulang worker dan buka akses setelah pemeriksaan berhasil.

## Pemulihan

Jika pemeriksaan gagal, pertahankan penghentian akses tulis. Setelah satu siklus memiliki beberapa tahun, rollback skema diblokir untuk menjaga histori. Pulihkan cadangan terverifikasi dan versi aplikasi sebelumnya sebagai satu kesatuan. Jika sudah ada transaksi baru, amankan transaksi tersebut dan rekonsiliasi dahulu sebelum pemulihan.

## Regresi otomatis

Dari direktori `frontend`, jalankan `npm run test:annual` setelah dependensi Composer dan pnpm tersedia. Gunakan Node 24, Chromium dari Playwright, PHP 8.4 dengan SQLite dan ZIP, serta Bash. Perintah ini menggunakan SQLite sementara, membangun frontend, lalu menjalankan tiga sesi Chromium dengan API Laravel lokal. Data uji memakai waktu server 10 Juni 2026. Proses mengembalikan kode gagal bila salah satu tahap gagal.

- Tes API memeriksa daftar tujuan, sasaran dan indikator, termasuk permintaan dengan filter OPD lain. Untuk risiko, laporan dan survei, tes mencari ID dan teks dari tahun lain. Pemeriksaan penanda yang wajib muncul mencakup konteks strategis, identifikasi OPD serta laporan 2B dan 3B. Empat ekspor Excel diperiksa sampai isi lembar kerja.
- Tes mutasi memakai salinan model di direktori sementara. Masing-masing filter tahun dinonaktifkan secara bergantian. Kegagalan tes selain jumlah data yang meleset tidak dihitung sebagai keberhasilan deteksi.
- Tes dengan data seeder memeriksa migrasi dua siklus, rentang bertumpuk, penugasan tanpa tahun, dan hak akses kustom. Tes tab lama menelusuri rute tulis perencanaan, risiko, pengawasan dan survei kecuali pengelolaan periode itu sendiri. Pemeriksaan ini menguji penolakan permintaan sebelum validasi bisnis.
- Tes browser mencakup pemilihan tahun, simpan Form 3B, penolakan Administrator tanpa izin paksa, aktivasi paksa oleh Superadmin, konflik pada tab lama dan aktivasi kembali tahun arsip. Hasil terakhir ada di `frontend/annual-results/index.html` setelah tahap browser. Bila browser gagal, tangkapan layar dan rekaman Playwright disimpan di direktori yang sama. Rekaman dapat memuat token uji. Batasi akses ke artefak.
- Jalankan `php artisan test` secara terpisah pada lingkungan pengujian untuk seluruh regresi backend termasuk alur persetujuan. Pengujian PostgreSQL memerlukan basis data pengujian tersendiri. Jangan arahkan PHPUnit ke basis data operasional karena tes dapat membuat ulang skema.

## Pemantauan dan Pengendalian

Jalankan `php artisan migrate` saat deploy backend bersama frontend yang baru. Migrasi jadwal menambah empat kolom nullable pada `periode_penilaians` dan dua izin untuk Superadmin. Tidak perlu reset, seeding ulang, atau memindahkan data lama. Sebelum deploy, pastikan backup dapat dipulihkan dan jalankan `php artisan periode:audit`.

1. Buka Perencanaan Kinerja → Periode Penilaian dengan akun Superadmin. Pada bagian Pemantauan, periksa tahun evaluasi dan atur jadwal tahun aktif. Tahun yang sudah ada sebelum migrasi tetap terkunci sampai jadwal diisi. Tahun yang dibuat lewat aplikasi setelah migrasi mendapat jadwal awal 2 Januari sampai 31 Maret.
2. Berikan `periode.monitoring_schedule` untuk mengatur jadwal dan `periode.monitoring_extend` untuk memperpanjang jika diperlukan. Penambahan waktu setelah jadwal ditetapkan memerlukan alasan. Tanggal mulai dan akhir termasuk hari pengisian menurut zona waktu aplikasi.
3. Saat tahun aktif 2027, cek satu OPD dengan pengajuan 2026 yang sudah disahkan. Form 9 dan 10 memakai dokumen 2026. Tanggal kejadian harus dalam 2026. Pengisian mengikuti jadwal pemantauan 2027 meskipun jadwal pengelolaan risiko 2027 telah berakhir.
4. Jika 2026 belum tersedia, aplikasi tidak memilih tahun lain. Pengajuan 2027 tidak menunggu Form 9 dan 10. Progres OPD menampilkan pemantauan terpisah. Laporan Form 9 dan 10 mengikuti tahun data yang dipilih secara langsung.
5. Saat tahun aktif diganti, muat ulang tab lama. Klien API harus mengirim `X-Periode-Id` tahun aktif untuk perubahan Form 9 dan 10. Gunakan ID tahun evaluasi untuk `periode_penilaian_id`. Ambil kedua ID dan hak akses melalui `GET /api/risiko/monitoring/context?opd_id=...`.

Jalankan `npm run test:monitoring` dari folder frontend untuk pengujian terfokus dan `npm run test:annual` untuk pengujian lengkap termasuk browser. Kedua perintah menggunakan data uji terisolasi. Rollback skema menghapus jadwal dan izin baru. Simpan konfigurasi tersebut sebelum rollback.

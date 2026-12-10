# Fondasi ops Ledger

Ledger dipakai orang lain juga, jadi datanya wajib aman dan kita harus tahu duluan kalau ada yang rusak. Bagian kode sudah siap; langkah di bawah ini yang perlu kamu kerjakan di server dan di dashboard layanan luar.

## 1. Scheduler (wajib, dasar semua otomatisasi)

Pastikan cron server menjalankan scheduler tiap menit:

```cron
* * * * * cd /path/ke/ledger && php artisan schedule:run >> /dev/null 2>&1
```

Scheduler sekarang juga menulis "detak" tiap menit yang dibaca `/health`.

## 2. Backup database harian

- Perintah: `php artisan db:backup` (otomatis tiap 03:00 WIB). Hasilnya `storage/app/private/backups/ledger-*.sql.gz`, disimpan 14 hari (`BACKUP_KEEP_DAYS`).
- Server butuh `mysqldump` dan `gzip` (`apt install mariadb-client` atau `mysql-client`).
- **Salinan di luar server (sangat disarankan):** pakai [rclone](https://rclone.org) ke Google Drive (gratis 15 GB) atau Cloudflare R2 (gratis 10 GB).
  1. `curl https://rclone.org/install.sh | sudo bash`
  2. `rclone config` → buat remote `gdrive` (Google Drive), lalu remote `gdrive-crypt` bertipe **crypt** yang menunjuk ke `gdrive:ledger-backups`. Crypt mengenkripsi file sebelum diunggah, penting karena isinya data keuangan orang lain. Simpan password crypt di password manager.
  3. Jalankan rclone config sebagai user yang sama dengan yang menjalankan cron.
  4. Isi `.env`: `BACKUP_RCLONE_REMOTE=gdrive-crypt:` lalu `php artisan config:cache`.
  5. Tes: `php artisan db:backup` dan cek file muncul di Drive.
- **Uji restore sekali** supaya yakin backup bisa dipakai: `gunzip -c ledger-xxx.sql.gz | mysql -u USER -p ledger_restore_test`.

## 3. Monitor uptime

Endpoint `GET /health` membalas:
- `200 {"status":"ok"}` kalau database dan scheduler sehat,
- `200 {"status":"degraded"}` kalau backup terakhir lebih tua dari 30 jam,
- `503 {"status":"fail"}` kalau database mati atau scheduler berhenti lebih dari 10 menit.

Langkah: daftar [UptimeRobot](https://uptimerobot.com) (gratis 50 monitor, cek tiap 5 menit) atau Better Stack.
1. Monitor **HTTP(s)** ke `https://DOMAIN/health`, alert ke email atau Telegram.
2. Opsional: monitor **Keyword** ke URL yang sama dengan kata `"ok"` supaya status `degraded` (backup basi) juga ketahuan.

## 4. Error tracking (Sentry, tier gratis)

1. Daftar di [sentry.io](https://sentry.io), buat project **Laravel**, salin DSN-nya.
2. Di Mac: `composer require sentry/sentry-laravel` lalu commit `composer.json` dan `composer.lock`.
3. Di server: isi `SENTRY_LARAVEL_DSN=...` di `.env`, lalu `php artisan config:cache`.
4. Tes: `php artisan sentry:test`.

`bootstrap/app.php` sudah otomatis menyambungkan Sentry begitu paketnya terpasang. `SENTRY_TRACES_SAMPLE_RATE=0` supaya kuota gratis tidak habis untuk tracing. Sentry tidak mengirim isi request body secara default, jadi nominal dan catatan transaksi tidak ikut terkirim.

## 5. Batas pemakaian Gemini

`AI_DAILY_LIMIT_PER_USER` (default 60 panggilan per orang per hari, reset tengah malam WIB). Kalau habis, Ledger diam-diam kembali ke parser biasa; tidak ada yang error. Hitungannya disimpan di cache, jadi pakai `CACHE_STORE=database` atau `redis` di production (bukan `array`).

## 6. Gmail: keluar dari mode "Testing"

Selama OAuth app berstatus *Testing*, token Gmail kedaluwarsa tiap 7 hari dan user harus sambung ulang.
1. Buka [Google Cloud Console → Google Auth Platform → Audience](https://console.cloud.google.com/auth/audience) untuk project Ledger.
2. Klik **Publish app** → status jadi *In production*.
3. Karena `gmail.readonly` adalah scope *restricted* dan kita tidak mengajukan verifikasi, user akan melihat layar "Google hasn't verified this app". Mereka klik **Advanced → Go to Ledger (unsafe)**. Beri tahu teman-teman soal ini sebelumnya.
4. Batasnya 100 user seumur hidup app tanpa verifikasi. Cukup untuk lingkaran sendiri.
5. User yang sudah tersambung sebaiknya sambung ulang sekali setelah publish supaya dapat refresh token yang tidak kedaluwarsa.

## 7. WhatsApp bot

- Pakai **nomor khusus bot** (kartu prabayar terpisah), jangan nomor pribadi. Kalau kena blokir, nomor pribadimu aman.
- Pesan proaktif (rekap mingguan, peringatan anggaran, pengingat jatuh tempo) hanya dikirim ke yang menyalakannya di halaman WhatsApp, maksimal satu per orang per jenis, dan diberi jeda acak beberapa detik antar penerima lewat antrean. Pastikan queue worker jalan: `php artisan queue:work --tries=3`.
- Simpan nomor bot di kontak teman-teman dan minta mereka membalas sekali; nomor yang sering dibalas lebih jarang ditandai spam.

## 8. Harga emas harian (halaman Aset)

- Scheduler menjalankan `php artisan prices:gold` jam 09.00 dan 15.00 WIB.
- Emas fisik memakai harga **buyback Logam Mulia** (diambil dari halaman publik mereka, bukan API resmi).
  Emas digital memakai **estimasi harga emas dunia × kurs USD/IDR** (gold-api.com + open.er-api.com, gratis tanpa key).
- Kalau sumbernya berubah tampilan atau memblokir, perintahnya cuma mencatat peringatan di log dan harga terakhir tetap dipakai.
  Pengguna selalu bisa isi harga manual dari detail aset.
- Cek manual setelah deploy: `php artisan prices:gold`. Harus muncul dua baris harga. Kalau baris buyback gagal,
  buka URL di `GOLD_BUYBACK_URL` dan pastikan masih ada teks "Buyback" diikuti "Rp …"; kalau formatnya berubah,
  ganti URL-nya atau kosongkan (emas fisik otomatis pakai estimasi harga dunia).
- RDPU/deposito gak punya sumber harga gratis. Nilainya naik pelan sesuai "perkiraan imbal hasil" yang diisi pengguna,
  dan pengingat WA bulanan (ikut opsi *pengingat*) menyuruh koreksi kalau udah 30 hari gak diperbarui.

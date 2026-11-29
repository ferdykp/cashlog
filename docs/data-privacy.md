# Aliran data dan privasi

Dokumen ini menjelaskan perilaku teknis yang terlihat di kode. Ini bukan pengganti pemberitahuan privasi untuk pengguna atau penilaian hukum.

Dokumen sumber OCR disimpan pada private disk. Dokumen dan hasil ekstraksi sensitif dihapus setelah periode `OCR_RETENTION_DAYS` (default 30 hari) melalui scheduler. Pengguna dapat menghapus file bukti lebih awal; tindakan itu juga menghapus teks mentah, hasil parsing, dan confidence OCR. Baris lama tanpa tanggal kedaluwarsa memakai `created_at` untuk pembersihan hasil ekstraksi, sementara file sumbernya tidak diberi tanggal kedaluwarsa yang ditebak.

## Data yang diproses

- Data akun, kategori, transaksi, anggaran, tujuan, dan aset disimpan di database aplikasi.
- Jika pengguna menghubungkan Gmail, Gmail API memeriksa header email baru dan hanya mengambil isi pesan dari domain pengirim bank yang diizinkan administrator. Isi mentah tidak disimpan. Token OAuth disimpan dengan cast enkripsi Laravel; ID pesan dan hasil ekstraksi minimum disimpan untuk deduplikasi dan tinjauan. Pemetaan rekening dapat menyimpan empat digit terakhir, bukan nomor lengkap. Semua hasil menunggu konfirmasi pengguna sebelum menjadi transaksi. Memutus koneksi mencabut token Google dan menghapus koneksi, pemetaan, serta draft impor; transaksi Ledger yang sudah dicatat tetap tersimpan.
- Gambar OCR disimpan pada disk privat selama periode retensi; teks mentah, hasil parsing, dan confidence disimpan sementara untuk membantu pemeriksaan draft dan kemudian dihapus. Ringkasan status impor tetap disimpan.
- Webhook WhatsApp menyimpan nomor telepon, isi pesan, status pemrosesan, dan balasan untuk deduplikasi serta retry. Webhook baru tidak lagi menyimpan payload mentah provider; payload yang tersimpan dari versi sebelumnya tetap ada sampai pengelola menetapkan prosedur penghapusannya.
- Parser Gemini untuk WhatsApp dapat menerima teks pesan serta nama akun/kategori yang relevan saat `DEVFLOW_AI_ENABLED` aktif dan API key tersedia. Parser Gmail hanya mengirim potongan teks transaksi yang disamarkan saat pengelola mengaktifkan AI, pengguna menyalakannya per koneksi Gmail, dan aturan deterministik belum cukup atau email tampak sebagai transfer. Alamat email, nomor referensi, dan nomor rekening lengkap tidak dikirim; isi Gmail mentah tidak disimpan. Hasil AI divalidasi dan hanya menjadi saran untuk antrean review, bukan perintah pencatatan.

## Pengaturan yang harus dikonfirmasi sebelum penggunaan publik

1. Pemberitahuan pemrosesan WhatsApp dan Gmail AI ditampilkan di pengaturan integrasi; tinjau teksnya jika cakupan provider atau penyamaran data berubah.
2. Tetapkan dan jalankan scheduler untuk retensi hasil OCR. Riwayat pesan WhatsApp belum dihapus otomatis.
3. Tetapkan prosedur penghapusan akun dan ekspor data pengguna.
4. Batasi akses staf ke database dan backup; enkripsi backup dan gunakan HTTPS untuk semua integrasi.
5. Tinjau syarat dan lokasi pemrosesan penyedia eksternal sesuai kebutuhan pengguna dan wilayah operasi.
6. Sebelum Gmail tersedia untuk publik, lengkapi verifikasi OAuth Google untuk scope `gmail.readonly`, kebijakan privasi yang menjelaskan pemrosesan email, dan security assessment yang diwajibkan Google untuk data restricted scope yang diakses lewat server. Fitur tetap nonaktif secara default sampai langkah ini selesai.

## Token akses

SPA menggunakan sesi Sanctum dalam cookie HttpOnly dan menghapus bearer token lama dari `localStorage`. Endpoint bearer Sanctum tetap tersedia bagi klien API eksternal; token API berumur 7 hari secara default (`SANCTUM_EXPIRATION=10080` menit), dan deployment dapat memilih masa berlaku yang lebih pendek.

## Siklus berkas OCR

Berkas gambar yang gagal diproses dibersihkan segera. Berkas berhasil diproses tetap pada disk privat sampai dihapus pengguna atau melewati `OCR_RETENTION_DAYS`; penghapusan juga menghapus teks OCR dan hasil parsing. Pastikan scheduler aktif dan direktori privat tidak dipublikasikan oleh web server.

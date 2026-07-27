# Integrasi RumahOTP

Tampilan dan alur website lama tidak diubah. Folder controller/model lama juga tetap memakai nama `Turbootp` supaya route, view, dan struktur project lama tidak perlu dirombak.

## Instalasi pada database lama

1. Backup file dan database website.
2. Jalankan salah satu cara berikut:
   - `php spark migrate`, atau
   - import file `rumahotp_migration.sql` melalui phpMyAdmin.
3. Buka menu **Admin → Settings Web**.
4. Masukkan API key RumahOTP pada kolom API key provider lama (`turbootp_apikey`). Nama kolom tersebut sengaja dipertahankan agar tampilan dan database lama tetap kompatibel.
5. Sinkronkan layanan sekali dengan membuka:

   ```text
   https://domain-anda.com/sistem/get-services
   ```

6. Setelah respons sinkronisasi selesai, buka halaman pembelian nomor seperti biasa.

## Alur provider

- Website tetap menampilkan satu pilihan aplikasi seperti versi lama.
- Sistem otomatis memilih negara Indonesia.
- Sistem memprioritaskan provider yang sebelumnya tersimpan jika masih tersedia; jika tidak, sistem memilih provider termurah yang memiliki stok.
- Operator `any` digunakan jika tersedia.
- Harga dan saldo diverifikasi ulang di server sebelum pembelian.
- Tombol Batal, Resend OTP, dan Done sekarang benar-benar memanggil endpoint RumahOTP.
- Status OTP diperiksa maksimal sekali per 10 detik per order untuk membantu mematuhi rate limit RumahOTP.

## Catatan

Sinkronisasi layanan dapat membutuhkan waktu karena RumahOTP membatasi API menjadi 5 permintaan per 10 detik. Jangan menutup proses sinkronisasi sebelum respons selesai.

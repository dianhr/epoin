# Panduan Deploy Hybrid Exam Node (VPS Ujian Skala Besar 1.000+ Siswa)

Folder `exam_node/` memungkinkan E-Poin sekolah (4 core) bekerja berdampingan dengan **VPS kuat sementara** (8–16 vCPU, 16–32 GB RAM) khusus saat musim ujian (UTS/UAS/US).

## 1. File yang Perlu Di-upload ke VPS Ujian (`https://ujian.kur2021.my.id`)
Cukup upload file/folder minimal berikut dari `epoin2025`:
- `config/koneksi.php` (arahkan ke database MySQL/MariaDB **lokal di VPS**, bukan ke server sekolah!)
- `quiz.php`
- `guru/evaluasi/_init.php` dan `guru/banksoal/_akses.php`
- `exam_node/` (seluruh folder)
- Folder kosong `assets/uploads/soal/` (izin tulis `chmod 755` agar gambar soal yang di-push tersimpan)

## 2. Aktifkan Mode Worker di VPS
Buat file `exam_node/node_role.php` **di VPS saja** (jangan di server sekolah):

```php
<?php
return [
    'role'        => 'worker',
    'api_secret'  => 'TEMPEL_API_SECRET_YANG_SAMA_DENGAN_PANEL_ADMIN_EPOIN',
    'allowed_ips' => [], // Opsional: isi ['IP_PUBLIK_SERVER_SEKOLAH'] untuk keamanan ekstra
];
```

## 3. Contoh Konfigurasi Nginx di VPS (Aman & Siap 1.000 Siswa)
Blokir seluruh halaman lain di VPS selain `quiz.php`, `assets/`, dan `exam_node/api/`:

```nginx
server {
    listen 443 ssl http2;
    server_name ujian.kur2021.my.id;
    root /var/www/ujian;
    index quiz.php;

    client_max_body_size 32M;

    # Hanya izinkan halaman ujian, aset, dan REST API Exam Node
    location ~ ^/(quiz\.php|exam_node/api/[a-z_]+\.php)$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_read_timeout 60s;
    }

    location ^~ /assets/ {
        expires 7d;
        access_log off;
    }

    location / {
        return 403;
    }
}
```

## 4. Tuning Singkat VPS untuk 1.000 Siswa Serentak
- **PHP-FPM (`/etc/php/8.2/fpm/pool.d/www.conf`)**: `pm = static` atau `dynamic` dengan `pm.max_children = 120` (untuk RAM 16 GB), aktifkan `opcache.enable=1` dan `opcache.memory_consumption=256`.
- **MariaDB (`/etc/mysql/mariadb.conf.d/50-server.cnf`)**: `max_connections = 500`, `innodb_buffer_pool_size = 4G`.
- **Sinkronisasi Jam (NTP)**: pastikan `timedatectl` aktif agar validasi HMAC timestamp (toleransi 5 menit) selalu cocok antara server sekolah dan VPS.

## 5. Alur Penggunaan di E-Poin Sekolah
1. Admin buka `exam_node/panel.php` → isi **URL VPS** (`https://ujian.kur2021.my.id`) dan **API Secret Key** → klik **Simpan** → klik **Test Koneksi VPS**.
2. Aktifkan **Mode Hybrid (`AKTIF`)**.
3. Guru / Admin klik **Push VPS** pada quiz yang akan diujikan (mengirim soal, gambar, dan daftar siswa peserta).
4. Siswa membuka Dashboard E-Poin seperti biasa → tombol **Kerjakan Quiz** otomatis mengarah ke VPS kuat!
5. Guru memantau peserta secara live dari tombol **Live VPS** di `exam_node/panel.php`.
6. Setelah ujian selesai, klik **Tarik Nilai** untuk menyalin seluruh hasil nilai dari VPS kembali ke database E-Poin sekolah, lalu matikan **Mode Hybrid (`NONAKTIF`)** dan hentikan sewa VPS.

# Cara membuat user **admin_perpus**

Modul perpustakaan memakai tabel `pustakawan` dengan kolom:
- `nama`
- `username`
- `password` (hasil `password_hash`)
- `level` (mis. `admin_perpus`)

## Opsi A (paling cepat): lewat UI
1. Login sebagai user admin perpus (kalau sudah ada).
2. Buka `perpus/users/index.php`.
3. Klik `+ Tambah User`.
4. Isi `level = admin_perpus`.

## Opsi B: pakai SQL + hash dari PHP (disarankan)
Ada file template: `perpus/create_admin_perpus.sql`.
Namun password di tabel harus berupa hash `password_hash()` (bcrypt).

### Langkah
1. Tentukan password yang diinginkan, misalnya `admin123`.
2. Jalankan snippet PHP berikut untuk menghasilkan hash.
3. Masukkan hash tersebut ke file `perpus/create_admin_perpus.sql` pada bagian `PASTE_PASSWORD_HASH_BUTUH_SEDIAKAN_DARI_PHP`.
4. Jalankan query di phpMyAdmin.

### Snippet PHP untuk generate hash
Buat/eksekusi sementara (mis. di browser via php), atau jalankan dari CLI PHP:

```php
<?php
$password = 'admin123';
echo password_hash($password, PASSWORD_DEFAULT);
?>
```

Copy output hash, lalu ganti pada file `create_admin_perpus.sql`.

## Opsi C: generate user lewat script PHP helper
Jika kamu ingin, bisa saya buatkan file helper yang langsung membuat user tersebut (sekali jalan).

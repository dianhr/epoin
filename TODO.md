# TODO - Perbaikan login kosong & akun KM tidak bisa login

## Langkah 1
- Analisis sumber autentikasi yang dipakai saat login akun KM.
- Bedakan: `login.php` (pakai tb_user + password hash) vs `login_siswa.php` (hanya NIS, tanpa password).

## Langkah 2
- Periksa `pages/edit_siswa.php` yang saat KM diset, membuat/update user `tb_user` level `km`.
- Validasi apakah field password yang disimpan sesuai cara verifikasi di `login.php`.

## Langkah 3
- Pastikan `login.php` benar-benar membandingkan password dengan `password_verify()`.
- Jika belum, implementasikan perubahan agar password hash berfungsi.

## Langkah 4
- Setelah fix, lakukan test:
  1) Set siswa jadi KM lewat edit_siswa.
  2) Coba login sebagai KM.
  3) Pastikan redirect ke halaman KM/kegunaannya berjalan dan tidak kosong.

## Langkah 5
- Tambahkan fallback error message bila login gagal (supaya tidak “kosong”).


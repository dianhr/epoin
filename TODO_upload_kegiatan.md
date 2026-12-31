# TODO: Perbaiki upload_kegiatan.php untuk Tambah List, Edit, dan Hapus Foto

## Langkah-langkah:
- [x] 1. Edit upload_kegiatan.php: Tambahkan CSRF token generation dan validasi untuk semua POST.
- [x] 2. Edit upload_kegiatan.php: Tambahkan handling POST untuk 'edit' (update record, optional new foto dengan unlink lama) dan 'hapus' (delete record + unlink foto).
- [x] 3. Edit upload_kegiatan.php: Tambahkan query SELECT * FROM kegiatan ORDER BY created_at DESC untuk list setelah handling POST.
- [x] 4. Edit upload_kegiatan.php: Tambahkan section tabel list dengan kolom Foto (thumbnail), Judul, Deskripsi, Tanggal, Aksi (Edit/Hapus buttons dengan modal per row).
- [x] 5. Edit upload_kegiatan.php: Tambahkan modal edit: Form judul, deskripsi, file opsional + preview foto lama; Modal hapus: Konfirmasi.
- [x] 6. Edit upload_kegiatan.php: Pastikan form upload baru tetap ada di atas tabel, dengan hidden action='tambah' dan csrf_token.
- [x] 7. Verifikasi: Jalankan halaman, upload test, cek list; edit/hapus test.
- [x] 8. Selesai: Konfirmasi dengan pengguna.

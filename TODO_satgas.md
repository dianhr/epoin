# TODO: Tambahkan Fitur Pemilihan Satgas

## Langkah-langkah:
- [x] 1. Alter table tb_pemilihan: Tambahkan kolom satgas VARCHAR(100) DEFAULT NULL
- [x] 2. Edit dashboard_siswa.php: Tambahkan query untuk cek status pemilihan satgas, dan tambahkan tombol pemilihan Satgas dengan styling serupa OSIS/MPK
- [x] 3. Edit pemilihan.php: Tambahkan fetch kandidat Satgas dari tb_kandidat WHERE kategori='SATGAS', tambahkan section pemilihan Satgas dengan form dan submit handler
- [x] 4. Buat folder kandidat_satgas/ jika belum ada (untuk upload foto kandidat)
- [x] 5. Verifikasi: Jalankan dashboard, cek tombol Satgas; buka pemilihan, cek section Satgas
- [x] 6. Selesai: Konfirmasi dengan pengguna

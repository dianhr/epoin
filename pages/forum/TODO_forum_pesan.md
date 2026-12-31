# TODO - tb_forum_pesan

- [x] Buat SQL file: `pages/forum/create_tb_forum_pesan.sql` untuk membuat tabel `tb_forum_pesan`
  - id_pesan: PRIMARY KEY + AUTO_INCREMENT
  - id_topik: index + FOREIGN KEY ke `tb_forum_topik(id_topik)` ON DELETE CASCADE
  - kolom lain sesuai spesifikasi
- [ ] Eksekusi file SQL di phpMyAdmin / DB
- [ ] Verifikasi struktur dengan `SHOW CREATE TABLE tb_forum_pesan;`
- [ ] (Opsional) Tambahkan index tambahan untuk kebutuhan query (mis. `nama_kelas`, `nis`, dll) bila dibutuhkan


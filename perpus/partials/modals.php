<?php
/**
 * Shared Modals — Perpustakaan Digital SPA
 */
?>
<!-- Modal Tambah / Edit Buku -->
<div class="modal fade" id="modalBuku" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form id="formBuku" class="modal-content border-0 shadow-lg rounded-4" enctype="multipart/form-data">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold" id="modalBukuTitle"><i class="bi bi-journal-plus text-emerald me-2"></i>Tambah Buku</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id_buku" id="buku_id" value="0">
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold">Kode Buku</label>
                        <input type="text" name="kode_buku" id="buku_kode" class="form-control" placeholder="Otomatis jika kosong">
                    </div>
                    <div class="col-12 col-md-8">
                        <label class="form-label small fw-semibold">Judul Buku <span class="text-danger">*</span></label>
                        <input type="text" name="judul" id="buku_judul" class="form-control" required placeholder="Masukkan judul buku">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold">Pengarang</label>
                        <input type="text" name="pengarang" id="buku_pengarang" class="form-control" placeholder="Nama pengarang">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold">Penerbit</label>
                        <input type="text" name="penerbit" id="buku_penerbit" class="form-control" placeholder="Nama penerbit">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Tahun Terbit</label>
                        <input type="number" name="tahun_terbit" id="buku_tahun" class="form-control" min="1900" max="2099" placeholder="<?= date('Y') ?>">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Lokasi Rak</label>
                        <input type="text" name="lokasi_rak" id="buku_rak" class="form-control" placeholder="Mis. A-01">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Total Stok</label>
                        <input type="number" name="stok" id="buku_stok" class="form-control" min="0" value="1" required>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Tersedia</label>
                        <input type="number" name="tersedia" id="buku_tersedia" class="form-control" min="0" value="1">
                    </div>
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" id="buku_status" class="form-select">
                            <option value="tersedia">Tersedia</option>
                            <option value="dipinjam">Dipinjam / Habis</option>
                            <option value="rusak">Rusak</option>
                            <option value="hilang">Hilang</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-7">
                        <label class="form-label small fw-semibold">Cover Buku (Opsional, JPG/PNG/WebP)</label>
                        <input type="file" name="cover" id="buku_cover" class="form-control" accept="image/jpeg,image/png,image/webp">
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-emerald rounded-pill px-4 fw-semibold" id="btnSaveBuku">
                    <i class="bi bi-save me-1"></i>Simpan Buku
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Catat Peminjaman Baru -->
<div class="modal fade" id="modalPinjam" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formPinjam" class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-bag-plus text-emerald me-2"></i>Catat Peminjaman Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 position-relative">
                    <label class="form-label small fw-semibold">Cari Siswa Peminjam <span class="text-danger">*</span></label>
                    <input type="hidden" name="id_siswa" id="pinjam_id_siswa" value="">
                    <input type="text" id="pinjam_search_siswa" class="form-control" autocomplete="off" placeholder="Ketik minimal 2 huruf nama / NIS / kelas...">
                    <div id="pinjamSiswaSelected" class="small text-emerald fw-semibold mt-1 d-none"></div>
                    <div id="pinjamSiswaResults" class="prp-autocomplete-menu d-none"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Pilih Buku Tersedia <span class="text-danger">*</span></label>
                    <select name="id_buku" id="pinjam_id_buku" class="form-select" required>
                        <option value="">-- Pilih Buku --</option>
                        <?php foreach ($prp_buku_tersedia_opts as $bo): ?>
                            <option value="<?= (int)$bo['id_buku'] ?>">
                                [<?= prp_h($bo['kode_buku']) ?>] <?= prp_h($bo['judul']) ?> (Sisa <?= (int)$bo['tersedia'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Tanggal Pinjam</label>
                        <input type="date" name="tanggal_pinjam" id="pinjam_tgl" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Batas Kembali</label>
                        <input type="date" name="tanggal_kembali" id="pinjam_batas" class="form-control" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-emerald rounded-pill px-4 fw-semibold" id="btnSavePinjam">
                    <i class="bi bi-check2-circle me-1"></i>Simpan Pinjaman
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($prp_is_admin): ?>
<!-- Modal Tambah / Edit Pustakawan -->
<div class="modal fade" id="modalPustakawan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formPustakawan" class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold" id="modalPustakawanTitle"><i class="bi bi-person-plus-fill text-indigo me-2"></i>Tambah Petugas</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id_pustakawan" id="pst_id" value="0">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nama Lengkap <span class="text-danger">*</span></label>
                    <input type="text" name="nama" id="pst_nama" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Username <span class="text-danger">*</span></label>
                    <input type="text" name="username" id="pst_username" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Password <small class="text-muted" id="pst_pw_hint">(minimal 4 karakter)</small></label>
                    <input type="password" name="password" id="pst_password" class="form-control" autocomplete="new-password">
                </div>
                <div>
                    <label class="form-label small fw-semibold">Role / Level</label>
                    <select name="level" id="pst_level" class="form-select">
                        <option value="pustakawan">Pustakawan</option>
                        <option value="admin_perpus">Admin Perpus</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-emerald rounded-pill px-4 fw-semibold" id="btnSavePst">
                    <i class="bi bi-save me-1"></i>Simpan Petugas
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- MODAL EDIT EKSTRAKURIKULER -->
<div class="modal fade" id="modalEditEkstra" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="simpan_ekstra">
                <input type="hidden" name="id_ekstra" id="edit_ek_id" value="0">
                <div class="modal-header text-white" style="background:linear-gradient(110deg,#064e3b,#0f766e);">
                    <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i>Edit Ekstrakurikuler</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body d-grid gap-3">
                    <div>
                        <label class="form-label fw-semibold small">Nama Ekstrakurikuler</label>
                        <input type="text" name="nama_ekstra" id="edit_ek_nama" class="form-control" required>
                    </div>
                    <div>
                        <label class="form-label fw-semibold small">Pembimbing / Pembina</label>
                        <input type="text" name="pembina" id="edit_ek_pembina" list="datalistGuruPembina" class="form-control">
                    </div>
                    <div>
                        <label class="form-label fw-semibold small">Jadwal Latihan</label>
                        <input type="text" name="jadwal" id="edit_ek_jadwal" class="form-control">
                    </div>
                    <div>
                        <label class="form-label fw-semibold small">Deskripsi</label>
                        <textarea name="deskripsi" id="edit_ek_desk" rows="2" class="form-control"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-save me-1"></i>Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL EDIT JENIS & BOBOT PELANGGARAN -->
<div class="modal fade" id="modalEditJp" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="simpan_jenis_pelanggaran">
                <input type="hidden" name="id_jenis" id="edit_jp_id" value="0">
                <div class="modal-header text-white" style="background:linear-gradient(110deg,#064e3b,#0f766e);">
                    <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i>Edit Jenis &amp; Bobot Pelanggaran</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body d-grid gap-3">
                    <div>
                        <label class="form-label fw-semibold small">Kategori</label>
                        <select name="kategori_pelanggaran" id="edit_jp_kat" class="form-select">
                            <option>Kedisiplinan</option>
                            <option>Kerapian &amp; Atribut</option>
                            <option>Kehadiran</option>
                            <option>Sikap &amp; Perilaku</option>
                            <option>Keamanan Lingkungan</option>
                            <option>Lainnya</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label fw-semibold small">Kode (Opsional)</label>
                        <input type="text" name="kode" id="edit_jp_kode" class="form-control">
                    </div>
                    <div>
                        <label class="form-label fw-semibold small">Jenis / Nama Pelanggaran</label>
                        <textarea name="nama_pelanggaran" id="edit_jp_nama" rows="2" class="form-control" required></textarea>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label fw-semibold small">Bobot Poin</label>
                            <input type="number" name="bobot" id="edit_jp_bobot" class="form-control fw-bold" min="0" max="500" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small">Status</label>
                            <select name="status_pelanggaran" id="edit_jp_status" class="form-select">
                                <option value="aktif">Aktif</option>
                                <option value="nonaktif">Nonaktif</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-save me-1"></i>Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL TAMBAH / EDIT KEGIATAN KESISWAAN -->
<div class="modal fade" id="modalKegiatanKs" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="simpan_kegiatan">
                <input type="hidden" name="id_kegiatan" id="keg_id" value="0">
                <div class="modal-header text-white" style="background:linear-gradient(110deg,#064e3b,#0f766e);">
                    <h5 class="modal-title" id="modalKegTitle"><i class="bi bi-calendar-plus-fill me-2"></i>Tambah Kegiatan Kesiswaan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body row g-3">
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Nama Kegiatan <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="nama_kegiatan" id="keg_nama" required placeholder="Contoh: LDKS Pengurus OSIS &amp; MPK 2026">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Kategori</label>
                        <select class="form-select" name="kategori" id="keg_kat">
                            <option>OSIS</option>
                            <option>MPK</option>
                            <option>Satgas</option>
                            <option>Ekstrakurikuler</option>
                            <option>Upacara &amp; Karakter</option>
                            <option>Lomba &amp; Prestasi</option>
                            <option>Umum</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Tanggal Mulai</label>
                        <input type="date" class="form-control" name="tanggal_mulai" id="keg_mulai" value="<?= htmlspecialchars($today) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Tanggal Selesai</label>
                        <input type="date" class="form-control" name="tanggal_selesai" id="keg_selesai" value="<?= htmlspecialchars($today) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Status</label>
                        <select class="form-select" name="status" id="keg_status">
                            <option value="direncanakan">Direncanakan</option>
                            <option value="berlangsung">Berlangsung</option>
                            <option value="selesai">Selesai</option>
                            <option value="dibatalkan">Dibatalkan</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Lokasi</label>
                        <input type="text" class="form-control" name="lokasi" id="keg_lokasi" placeholder="Lapangan / Aula / Luar Sekolah">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Penanggung Jawab</label>
                        <input type="text" class="form-control" name="penanggung_jawab" id="keg_pj" placeholder="Nama pembina / ketua pelaksana">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Target Peserta</label>
                        <input type="text" class="form-control" name="target_peserta" id="keg_target" placeholder="Seluruh siswa / Kelas X / Pengurus">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Deskripsi / Catatan Kegiatan</label>
                        <textarea class="form-control" name="deskripsi" id="keg_desk" rows="3" placeholder="Rincian singkat tujuan, rangkaian acara, atau catatan pelaksanaan..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-save me-1"></i>Simpan Kegiatan</button>
                </div>
            </form>
        </div>
    </div>
</div>

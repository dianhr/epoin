<?php
// Modul 4: Laporan Kerusakan & Tiket Perawatan (termasuk laporan dari akun Guru)
$rows = [];
if ($r = @$conn->query("
    SELECT k.*, r.nama_ruang, i.nama_barang, i.kode_barang
    FROM sarpras_kerusakan k
    LEFT JOIN sarpras_ruangan r ON r.id = k.id_ruangan
    LEFT JOIN sarpras_inventaris i ON i.id = k.id_inventaris
    ORDER BY FIELD(k.status, 'dilaporkan', 'dicek', 'perbaikan', 'selesai'), k.id DESC
")) {
    while ($w = $r->fetch_assoc()) $rows[] = $w;
}
?>
<div class="sp-card">
    <div class="p-3 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="fw-bold text-dark"><i class="bi bi-tools text-danger me-1"></i>Laporan Kerusakan &amp; Perawatan (<?= count($rows) ?>)</div>
            <div class="small text-muted">Menampung laporan kerusakan fasilitas dari Guru maupun temuan internal Sarpras.</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <input type="search" id="spCariRusak" class="form-control form-control-sm rounded-pill px-3" style="width:200px;" placeholder="Cari tiket / lokasi / pelapor..." oninput="sarprasFilterList('spCariRusak','spTblRusak','spMobRusak')">
            <button type="button" class="btn btn-sm btn-danger rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#spModalRusakBaru">
                <i class="bi bi-plus-circle me-1"></i>Buat Tiket
            </button>
        </div>
    </div>

    <?php if (empty($rows)): ?>
        <div class="p-5 text-center text-muted small">Belum ada tiket kerusakan fasilitas.</div>
    <?php else: ?>
        <div class="table-responsive d-none d-md-block">
            <table class="table table-hover align-middle mb-0 small" id="spTblRusak">
                <thead class="table-light text-uppercase text-muted">
                    <tr>
                        <th>Tiket &amp; Tanggal</th>
                        <th>Lokasi &amp; Fasilitas</th>
                        <th>Deskripsi &amp; Pelapor</th>
                        <th class="text-center">Prioritas</th>
                        <th class="text-center">Status &amp; Biaya</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $tk):
                        $stC = $tk['status'] === 'selesai' ? 'success' : ($tk['status'] === 'perbaikan' ? 'primary' : ($tk['status'] === 'dicek' ? 'info' : 'danger'));
                        $prC = $tk['prioritas'] === 'Darurat' ? 'danger' : ($tk['prioritas'] === 'Tinggi' ? 'warning' : 'secondary');
                        $tkJson = htmlspecialchars(json_encode($tk, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr>
                        <td class="text-nowrap">
                            <div class="fw-bold"><code><?= htmlspecialchars($tk['kode_tiket']) ?></code></div>
                            <div class="text-muted"><?= htmlspecialchars(date('d M Y', strtotime($tk['tanggal_lapor']))) ?></div>
                        </td>
                        <td>
                            <div class="fw-bold text-dark"><?= htmlspecialchars($tk['nama_barang'] ?: ($tk['nama_barang_manual'] ?: '-')) ?></div>
                            <span class="badge bg-primary-subtle text-primary"><?= htmlspecialchars($tk['nama_ruang'] ?: ($tk['nama_lokasi'] ?: '-')) ?></span>
                        </td>
                        <td style="max-width:280px;">
                            <div><?= htmlspecialchars($tk['deskripsi']) ?></div>
                            <div class="text-muted">Pelapor: <strong><?= htmlspecialchars($tk['pelapor_nama']) ?></strong> (<?= htmlspecialchars($tk['pelapor_role']) ?>)</div>
                            <?php if (!empty($tk['foto_bukti'])): ?>
                                <a href="../../uploads/sarpras_kerusakan/<?= rawurlencode(basename($tk['foto_bukti'])) ?>" target="_blank" class="badge bg-light text-primary border text-decoration-none mt-1"><i class="bi bi-image me-1"></i>Lihat Foto</a>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><span class="badge text-bg-<?= $prC ?>"><?= htmlspecialchars($tk['prioritas']) ?></span></td>
                        <td class="text-center">
                            <span class="badge rounded-pill text-bg-<?= $stC ?>"><?= ucfirst($tk['status']) ?></span>
                            <?php if ((int)$tk['biaya_perbaikan'] > 0): ?><div class="text-muted mt-1"><?= sarpras_fmt_rp($tk['biaya_perbaikan']) ?></div><?php endif; ?>
                        </td>
                        <td class="text-center text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2" data-item="<?= $tkJson ?>" onclick="openUpdateTiket(this)"><i class="bi bi-wrench me-1"></i>Proses</button>
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2" onclick="sarprasPostAction({action:'delete_kerusakan',id:<?= (int)$tk['id'] ?>},'Hapus tiket ini?')"><i class="bi bi-trash"></i></button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="d-md-none p-3" id="spMobRusak">
            <div class="d-flex flex-column gap-3">
                <?php foreach ($rows as $tk):
                    $stC = $tk['status'] === 'selesai' ? 'success' : ($tk['status'] === 'perbaikan' ? 'primary' : ($tk['status'] === 'dicek' ? 'info' : 'danger'));
                    $tkJson = htmlspecialchars(json_encode($tk, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                ?>
                <div class="sp-mobile-card">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <div>
                            <code class="small"><?= htmlspecialchars($tk['kode_tiket']) ?></code>
                            <div class="fw-bold text-dark"><?= htmlspecialchars($tk['nama_barang'] ?: ($tk['nama_barang_manual'] ?: 'Fasilitas')) ?></div>
                            <div class="small text-muted"><?= htmlspecialchars($tk['nama_ruang'] ?: ($tk['nama_lokasi'] ?: '-')) ?> &bull; <?= htmlspecialchars(date('d M Y', strtotime($tk['tanggal_lapor']))) ?></div>
                        </div>
                        <span class="badge rounded-pill text-bg-<?= $stC ?>"><?= ucfirst($tk['status']) ?></span>
                    </div>
                    <div class="small bg-light rounded-3 p-2 my-2"><?= htmlspecialchars($tk['deskripsi']) ?></div>
                    <div class="small text-muted mb-2">Pelapor: <strong><?= htmlspecialchars($tk['pelapor_nama']) ?></strong></div>
                    <div class="d-flex gap-2">
                        <?php if (!empty($tk['foto_bukti'])): ?>
                            <a href="../../uploads/sarpras_kerusakan/<?= rawurlencode(basename($tk['foto_bukti'])) ?>" target="_blank" class="btn btn-sm btn-outline-secondary rounded-pill"><i class="bi bi-image"></i></a>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm btn-primary rounded-pill flex-fill" data-item="<?= $tkJson ?>" onclick="openUpdateTiket(this)"><i class="bi bi-wrench me-1"></i>Update Status</button>
                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" onclick="sarprasPostAction({action:'delete_kerusakan',id:<?= (int)$tk['id'] ?>},'Hapus tiket ini?')"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Buat Tiket Baru -->
<div class="modal fade" id="spModalRusakBaru" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form onsubmit="return sarprasSubmitForm(this, event)" enctype="multipart/form-data">
                <input type="hidden" name="action" value="save_kerusakan">
                <div class="modal-header bg-danger text-white">
                    <h6 class="modal-title fw-bold">Buat Tiket Kerusakan Fasilitas</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-6"><label class="form-label small fw-bold">Ruangan (Terdaftar)</label><select name="id_ruangan" class="form-select form-select-sm"><option value="0">-- Manual --</option><?php foreach ($sp_ruangan_opts as $ro): ?><option value="<?= (int)$ro['id'] ?>"><?= htmlspecialchars($ro['nama_ruang']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-6"><label class="form-label small fw-bold">Lokasi Manual</label><input type="text" name="nama_lokasi" class="form-control form-control-sm" placeholder="Contoh: R. XII-TKJ1"></div>
                        <div class="col-8"><label class="form-label small fw-bold">Nama Fasilitas / Alat</label><input type="text" name="nama_barang_manual" class="form-control form-control-sm" placeholder="Contoh: Proyektor / AC / Kursi" required></div>
                        <div class="col-4"><label class="form-label small fw-bold">Prioritas</label><select name="prioritas" class="form-select form-select-sm"><option>Rendah</option><option selected>Sedang</option><option>Tinggi</option><option>Darurat</option></select></div>
                        <div class="col-12"><label class="form-label small fw-bold">Deskripsi Kerusakan <span class="text-danger">*</span></label><textarea name="deskripsi" class="form-control form-control-sm" rows="3" required></textarea></div>
                        <div class="col-12"><label class="form-label small fw-bold">Foto Bukti (Otomatis Dikompres)</label><input type="file" name="foto_bukti" class="form-control form-control-sm" accept="image/*"></div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-danger rounded-pill px-4 fw-semibold">Simpan Tiket</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Update Status Tiket -->
<div class="modal fade" id="spModalUpdateTiket" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form onsubmit="return sarprasSubmitForm(this, event)">
                <input type="hidden" name="action" value="update_kerusakan_status">
                <input type="hidden" name="id" id="ut_id" value="0">
                <div class="modal-header bg-primary text-white">
                    <h6 class="modal-title fw-bold">Tindak Lanjut Tiket <span id="ut_kode"></span></h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-6"><label class="form-label small fw-bold">Status Tiket</label><select name="status" id="ut_status" class="form-select form-select-sm"><option value="dilaporkan">Dilaporkan</option><option value="dicek">Dicek</option><option value="perbaikan">Dalam Perbaikan</option><option value="selesai">Selesai</option></select></div>
                        <div class="col-6"><label class="form-label small fw-bold">Biaya Perbaikan (Rp)</label><input type="number" name="biaya_perbaikan" id="ut_biaya" class="form-control form-control-sm" value="0" min="0"></div>
                        <div class="col-12"><label class="form-label small fw-bold">Teknisi / Penanggung Jawab</label><input type="text" name="teknisi" id="ut_teknisi" class="form-control form-control-sm"></div>
                        <div class="col-12"><label class="form-label small fw-bold">Catatan Tindak Lanjut Sarpras</label><textarea name="catatan_sarpras" id="ut_catatan" class="form-control form-control-sm" rows="3"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-primary rounded-pill px-4 fw-semibold">Simpan Status</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
window.openUpdateTiket = function(btn) {
    var d = JSON.parse(btn.getAttribute('data-item'));
    document.getElementById('ut_id').value = d.id;
    document.getElementById('ut_kode').textContent = d.kode_tiket || '';
    document.getElementById('ut_status').value = d.status || 'dicek';
    document.getElementById('ut_biaya').value = d.biaya_perbaikan || 0;
    document.getElementById('ut_teknisi').value = d.teknisi || '';
    document.getElementById('ut_catatan').value = d.catatan_sarpras || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('spModalUpdateTiket')).show();
};
</script>

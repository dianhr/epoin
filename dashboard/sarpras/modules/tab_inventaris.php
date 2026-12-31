<?php
// Modul 2: Inventaris Aset & Barang (+ Cetak Label QR Code)
$rows = [];
if ($r = @$conn->query("
    SELECT i.*, r.nama_ruang, r.kode_ruang
    FROM sarpras_inventaris i
    LEFT JOIN sarpras_ruangan r ON r.id = i.id_ruangan
    WHERE i.status_aset = 'Aktif'
    ORDER BY i.id DESC
")) {
    while ($w = $r->fetch_assoc()) $rows[] = $w;
}
?>
<div class="sp-card">
    <div class="p-3 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="fw-bold text-dark"><i class="bi bi-box-seam-fill text-primary me-1"></i>Inventaris Aset &amp; Barang (<?= count($rows) ?>)</div>
            <div class="small text-muted">Pencatatan kode barang, kondisi, sumber dana, lokasi ruangan, dan cetak label QR Code.</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <input type="search" id="spCariInv" class="form-control form-control-sm rounded-pill px-3" style="width:200px;" placeholder="Cari kode / nama / ruang..." oninput="sarprasFilterList('spCariInv','spTblInv','spMobInv')">
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" onclick="openFormInv()">
                <i class="bi bi-plus-circle me-1"></i>Tambah Aset
            </button>
        </div>
    </div>

    <?php if (empty($rows)): ?>
        <div class="p-5 text-center text-muted small">Belum ada data aset inventaris. Klik <strong>Tambah Aset</strong> untuk mulai mencatat.</div>
    <?php else: ?>
        <!-- PC Table -->
        <div class="table-responsive d-none d-md-block">
            <table class="table table-hover align-middle mb-0 small" id="spTblInv">
                <thead class="table-light text-uppercase text-muted">
                    <tr>
                        <th>Kode &amp; Nama Barang</th>
                        <th>Lokasi Ruang</th>
                        <th class="text-center">Jumlah</th>
                        <th class="text-center">Kondisi</th>
                        <th>Sumber &amp; Nilai</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $it):
                        $kCls = $it['kondisi'] === 'Baik' ? 'success' : ($it['kondisi'] === 'Rusak Ringan' ? 'warning' : 'danger');
                        $itJson = htmlspecialchars(json_encode($it, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr>
                        <td>
                            <div class="fw-bold text-dark"><?= htmlspecialchars($it['nama_barang']) ?></div>
                            <div class="text-muted"><code><?= htmlspecialchars($it['kode_barang']) ?></code> &bull; <?= htmlspecialchars($it['kategori']) ?><?= !empty($it['merk_spesifikasi']) ? ' &bull; ' . htmlspecialchars($it['merk_spesifikasi']) : '' ?></div>
                        </td>
                        <td><?= !empty($it['nama_ruang']) ? '<span class="badge bg-primary-subtle text-primary">' . htmlspecialchars($it['nama_ruang']) . '</span>' : '<span class="text-muted">-</span>' ?></td>
                        <td class="text-center fw-bold"><?= (int)$it['jumlah'] ?> <?= htmlspecialchars($it['satuan']) ?></td>
                        <td class="text-center"><span class="badge rounded-pill text-bg-<?= $kCls ?>"><?= htmlspecialchars($it['kondisi']) ?></span></td>
                        <td>
                            <div><?= htmlspecialchars($it['sumber_dana']) ?> (<?= (int)$it['tahun_perolehan'] ?>)</div>
                            <div class="text-muted"><?= sarpras_fmt_rp((int)$it['jumlah'] * (int)$it['harga_satuan']) ?></div>
                        </td>
                        <td class="text-center text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-2" title="Label QR Code"
                                    onclick="openQrInventaris(<?= htmlspecialchars(json_encode($it['kode_barang']), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($it['nama_barang']), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($it['nama_ruang'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>)">
                                <i class="bi bi-qr-code"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2" data-item="<?= $itJson ?>" onclick="openFormInv(this)" title="Edit"><i class="bi bi-pencil"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2" onclick="sarprasPostAction({action:'delete_inventaris',id:<?= (int)$it['id'] ?>},'Hapus data aset ini?')" title="Hapus"><i class="bi bi-trash"></i></button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Mobile Cards -->
        <div class="d-md-none p-3" id="spMobInv">
            <div class="d-flex flex-column gap-3">
                <?php foreach ($rows as $it):
                    $kCls = $it['kondisi'] === 'Baik' ? 'success' : ($it['kondisi'] === 'Rusak Ringan' ? 'warning' : 'danger');
                    $itJson = htmlspecialchars(json_encode($it, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                ?>
                <div class="sp-mobile-card">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <div>
                            <div class="fw-bold text-dark"><?= htmlspecialchars($it['nama_barang']) ?></div>
                            <div class="small text-muted"><code><?= htmlspecialchars($it['kode_barang']) ?></code> &bull; <?= htmlspecialchars($it['kategori']) ?></div>
                        </div>
                        <span class="badge rounded-pill text-bg-<?= $kCls ?>"><?= htmlspecialchars($it['kondisi']) ?></span>
                    </div>
                    <div class="small text-muted mb-2">
                        Ruang: <strong class="text-dark"><?= htmlspecialchars($it['nama_ruang'] ?: '-') ?></strong> &bull;
                        Jml: <strong class="text-dark"><?= (int)$it['jumlah'] ?> <?= htmlspecialchars($it['satuan']) ?></strong> &bull;
                        <?= htmlspecialchars($it['sumber_dana']) ?> (<?= (int)$it['tahun_perolehan'] ?>)
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-dark rounded-pill flex-fill"
                                onclick="openQrInventaris(<?= htmlspecialchars(json_encode($it['kode_barang']), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($it['nama_barang']), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($it['nama_ruang'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>)">
                            <i class="bi bi-qr-code me-1"></i>QR
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill flex-fill" data-item="<?= $itJson ?>" onclick="openFormInv(this)"><i class="bi bi-pencil me-1"></i>Edit</button>
                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" onclick="sarprasPostAction({action:'delete_inventaris',id:<?= (int)$it['id'] ?>},'Hapus aset ini?')"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Tambah/Edit Aset -->
<div class="modal fade" id="spModalInv" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow rounded-4">
            <form onsubmit="return sarprasSubmitForm(this, event)">
                <input type="hidden" name="action" value="save_inventaris">
                <input type="hidden" name="id" id="inv_id" value="0">
                <div class="modal-header bg-primary text-white">
                    <h6 class="modal-title fw-bold" id="inv_title">Tambah Aset Inventaris</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4"><label class="form-label small fw-bold">Kode Barang</label><input type="text" name="kode_barang" id="inv_kode" class="form-control form-control-sm" placeholder="Otomatis jika kosong"></div>
                        <div class="col-md-8"><label class="form-label small fw-bold">Nama Barang <span class="text-danger">*</span></label><input type="text" name="nama_barang" id="inv_nama" class="form-control form-control-sm" required></div>
                        <div class="col-md-4"><label class="form-label small fw-bold">Kategori</label><select name="kategori" id="inv_kat" class="form-select form-select-sm"><option>Peralatan Praktik</option><option>Elektronik / IT</option><option>Mebel / Furnitur</option><option>Mesin Bengkel</option><option>Alat Ukur</option><option>Lainnya</option></select></div>
                        <div class="col-md-4"><label class="form-label small fw-bold">Lokasi Ruangan</label><select name="id_ruangan" id="inv_ruang" class="form-select form-select-sm"><option value="0">-- Pilih Ruangan --</option><?php foreach ($sp_ruangan_opts as $ro): ?><option value="<?= (int)$ro['id'] ?>"><?= htmlspecialchars($ro['nama_ruang'] . ' (' . $ro['kategori'] . ')') ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-4"><label class="form-label small fw-bold">Kondisi</label><select name="kondisi" id="inv_kondisi" class="form-select form-select-sm"><option value="Baik">Baik</option><option value="Rusak Ringan">Rusak Ringan</option><option value="Rusak Berat">Rusak Berat</option></select></div>
                        <div class="col-6 col-md-3"><label class="form-label small fw-bold">Jumlah</label><input type="number" name="jumlah" id="inv_jml" class="form-control form-control-sm" value="1" min="1"></div>
                        <div class="col-6 col-md-3"><label class="form-label small fw-bold">Satuan</label><input type="text" name="satuan" id="inv_sat" class="form-control form-control-sm" value="Unit"></div>
                        <div class="col-6 col-md-3"><label class="form-label small fw-bold">Tahun</label><input type="number" name="tahun_perolehan" id="inv_thn" class="form-control form-control-sm" value="<?= date('Y') ?>"></div>
                        <div class="col-6 col-md-3"><label class="form-label small fw-bold">Sumber Dana</label><select name="sumber_dana" id="inv_dana" class="form-select form-select-sm"><option>BOS</option><option>BOPD</option><option>APBD / APBN</option><option>Komite</option><option>Hibah / Industri</option><option>Lainnya</option></select></div>
                        <div class="col-md-6"><label class="form-label small fw-bold">Harga Satuan (Rp)</label><input type="number" name="harga_satuan" id="inv_harga" class="form-control form-control-sm" value="0" min="0"></div>
                        <div class="col-md-6"><label class="form-label small fw-bold">Merk / Spesifikasi</label><input type="text" name="merk_spesifikasi" id="inv_merk" class="form-control form-control-sm"></div>
                        <div class="col-12"><label class="form-label small fw-bold">Keterangan</label><textarea name="keterangan" id="inv_ket" class="form-control form-control-sm" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-primary rounded-pill px-4 fw-semibold">Simpan Aset</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
window.openFormInv = function(btn) {
    var d = null;
    if (btn) { try { d = JSON.parse(btn.getAttribute('data-item')); } catch (e) {} }
    document.getElementById('inv_title').textContent = d ? 'Edit Aset Inventaris' : 'Tambah Aset Inventaris';
    document.getElementById('inv_id').value = d ? d.id : 0;
    document.getElementById('inv_kode').value = d ? d.kode_barang : '';
    document.getElementById('inv_nama').value = d ? d.nama_barang : '';
    document.getElementById('inv_kat').value = d ? d.kategori : 'Peralatan Praktik';
    document.getElementById('inv_ruang').value = d ? (d.id_ruangan || 0) : 0;
    document.getElementById('inv_kondisi').value = d ? d.kondisi : 'Baik';
    document.getElementById('inv_jml').value = d ? d.jumlah : 1;
    document.getElementById('inv_sat').value = d ? d.satuan : 'Unit';
    document.getElementById('inv_thn').value = d ? (d.tahun_perolehan || '<?= date('Y') ?>') : '<?= date('Y') ?>';
    document.getElementById('inv_dana').value = d ? d.sumber_dana : 'BOS';
    document.getElementById('inv_harga').value = d ? d.harga_satuan : 0;
    document.getElementById('inv_merk').value = d ? (d.merk_spesifikasi || '') : '';
    document.getElementById('inv_ket').value = d ? (d.keterangan || '') : '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('spModalInv')).show();
};
</script>

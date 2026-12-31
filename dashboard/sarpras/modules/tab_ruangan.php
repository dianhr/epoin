<?php
// Modul 3: Data Ruangan, Bengkel & Laboratorium (KIR)
$rows = [];
if ($r = @$conn->query("
    SELECT r.*,
           (SELECT COALESCE(SUM(i.jumlah),0) FROM sarpras_inventaris i WHERE i.id_ruangan = r.id AND i.status_aset = 'Aktif') AS total_aset
    FROM sarpras_ruangan r
    ORDER BY r.kategori ASC, r.nama_ruang ASC
")) {
    while ($w = $r->fetch_assoc()) $rows[] = $w;
}
?>
<div class="sp-card">
    <div class="p-3 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="fw-bold text-dark"><i class="bi bi-door-open-fill text-success me-1"></i>Ruangan, Bengkel &amp; Laboratorium (<?= count($rows) ?>)</div>
            <div class="small text-muted">Pemetaan ruang kelas, bengkel praktik jurusan, lab, dan jumlah aset terpasang.</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <input type="search" id="spCariRuang" class="form-control form-control-sm rounded-pill px-3" style="width:200px;" placeholder="Cari ruangan / jurusan..." oninput="sarprasFilterList('spCariRuang','spTblRuang','spMobRuang')">
            <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold" onclick="openFormRuang()">
                <i class="bi bi-plus-circle me-1"></i>Tambah Ruangan
            </button>
        </div>
    </div>

    <?php if (empty($rows)): ?>
        <div class="p-5 text-center text-muted small">Belum ada data ruangan/bengkel. Klik <strong>Tambah Ruangan</strong> untuk menambahkan.</div>
    <?php else: ?>
        <div class="table-responsive d-none d-md-block">
            <table class="table table-hover align-middle mb-0 small" id="spTblRuang">
                <thead class="table-light text-uppercase text-muted">
                    <tr>
                        <th>Kode &amp; Nama Ruangan</th>
                        <th>Kategori &amp; Jurusan</th>
                        <th>Penanggung Jawab</th>
                        <th class="text-center">Kapasitas</th>
                        <th class="text-center">Total Aset</th>
                        <th class="text-center">Kondisi</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $rm):
                        $kCls = $rm['kondisi'] === 'Baik' ? 'success' : ($rm['kondisi'] === 'Rusak Ringan' ? 'warning' : 'danger');
                        $rmJson = htmlspecialchars(json_encode($rm, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr>
                        <td><div class="fw-bold text-dark"><?= htmlspecialchars($rm['nama_ruang']) ?></div><code><?= htmlspecialchars($rm['kode_ruang']) ?></code></td>
                        <td><span class="badge bg-info-subtle text-info-emphasis"><?= htmlspecialchars($rm['kategori']) ?></span> <?= htmlspecialchars($rm['jurusan'] ?: '') ?></td>
                        <td><?= htmlspecialchars($rm['penanggung_jawab'] ?: '-') ?></td>
                        <td class="text-center"><?= (int)$rm['kapasitas'] ?> org</td>
                        <td class="text-center"><span class="badge bg-primary-subtle text-primary rounded-pill"><?= (int)$rm['total_aset'] ?> unit</span></td>
                        <td class="text-center"><span class="badge rounded-pill text-bg-<?= $kCls ?>"><?= htmlspecialchars($rm['kondisi']) ?></span></td>
                        <td class="text-center text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2" data-item="<?= $rmJson ?>" onclick="openFormRuang(this)"><i class="bi bi-pencil"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2" onclick="sarprasPostAction({action:'delete_ruangan',id:<?= (int)$rm['id'] ?>},'Hapus data ruangan ini?')"><i class="bi bi-trash"></i></button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="d-md-none p-3" id="spMobRuang">
            <div class="d-flex flex-column gap-3">
                <?php foreach ($rows as $rm):
                    $kCls = $rm['kondisi'] === 'Baik' ? 'success' : ($rm['kondisi'] === 'Rusak Ringan' ? 'warning' : 'danger');
                    $rmJson = htmlspecialchars(json_encode($rm, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                ?>
                <div class="sp-mobile-card">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <div>
                            <div class="fw-bold text-dark"><?= htmlspecialchars($rm['nama_ruang']) ?></div>
                            <div class="small text-muted"><code><?= htmlspecialchars($rm['kode_ruang']) ?></code> &bull; <?= htmlspecialchars($rm['kategori']) ?><?= !empty($rm['jurusan']) ? ' • ' . htmlspecialchars($rm['jurusan']) : '' ?></div>
                        </div>
                        <span class="badge rounded-pill text-bg-<?= $kCls ?>"><?= htmlspecialchars($rm['kondisi']) ?></span>
                    </div>
                    <div class="small text-muted mb-2">
                        PJ: <strong class="text-dark"><?= htmlspecialchars($rm['penanggung_jawab'] ?: '-') ?></strong> &bull;
                        Aset: <strong class="text-primary"><?= (int)$rm['total_aset'] ?> unit</strong> &bull;
                        Kapasitas: <?= (int)$rm['kapasitas'] ?>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill flex-fill" data-item="<?= $rmJson ?>" onclick="openFormRuang(this)"><i class="bi bi-pencil me-1"></i>Edit</button>
                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" onclick="sarprasPostAction({action:'delete_ruangan',id:<?= (int)$rm['id'] ?>},'Hapus ruangan ini?')"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="spModalRuang" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form onsubmit="return sarprasSubmitForm(this, event)">
                <input type="hidden" name="action" value="save_ruangan">
                <input type="hidden" name="id" id="rg_id" value="0">
                <div class="modal-header bg-success text-white">
                    <h6 class="modal-title fw-bold" id="rg_title">Tambah Ruangan / Bengkel</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-4"><label class="form-label small fw-bold">Kode <span class="text-danger">*</span></label><input type="text" name="kode_ruang" id="rg_kode" class="form-control form-control-sm" placeholder="R-01 / BG-TKJ" required></div>
                        <div class="col-8"><label class="form-label small fw-bold">Nama Ruangan <span class="text-danger">*</span></label><input type="text" name="nama_ruang" id="rg_nama" class="form-control form-control-sm" required></div>
                        <div class="col-6"><label class="form-label small fw-bold">Kategori</label><select name="kategori" id="rg_kat" class="form-select form-select-sm"><option>Kelas</option><option>Bengkel</option><option>Laboratorium</option><option>Kantor</option><option>Umum</option></select></div>
                        <div class="col-6"><label class="form-label small fw-bold">Jurusan / Unit</label><input type="text" name="jurusan" id="rg_jur" class="form-control form-control-sm" placeholder="TKJ / TPM / Umum"></div>
                        <div class="col-6"><label class="form-label small fw-bold">Kapasitas</label><input type="number" name="kapasitas" id="rg_kap" class="form-control form-control-sm" value="36"></div>
                        <div class="col-6"><label class="form-label small fw-bold">Kondisi</label><select name="kondisi" id="rg_kond" class="form-select form-select-sm"><option>Baik</option><option>Rusak Ringan</option><option>Rusak Berat</option></select></div>
                        <div class="col-12"><label class="form-label small fw-bold">Penanggung Jawab (Kabeng / Walas)</label><input type="text" name="penanggung_jawab" id="rg_pj" class="form-control form-control-sm"></div>
                        <div class="col-12"><label class="form-label small fw-bold">Keterangan</label><textarea name="keterangan" id="rg_ket" class="form-control form-control-sm" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-success rounded-pill px-4 fw-semibold">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
window.openFormRuang = function(btn) {
    var d = null;
    if (btn) { try { d = JSON.parse(btn.getAttribute('data-item')); } catch (e) {} }
    document.getElementById('rg_title').textContent = d ? 'Edit Ruangan / Bengkel' : 'Tambah Ruangan / Bengkel';
    document.getElementById('rg_id').value = d ? d.id : 0;
    document.getElementById('rg_kode').value = d ? d.kode_ruang : '';
    document.getElementById('rg_nama').value = d ? d.nama_ruang : '';
    document.getElementById('rg_kat').value = d ? d.kategori : 'Kelas';
    document.getElementById('rg_jur').value = d ? (d.jurusan || '') : '';
    document.getElementById('rg_kap').value = d ? (d.kapasitas || 36) : 36;
    document.getElementById('rg_kond').value = d ? d.kondisi : 'Baik';
    document.getElementById('rg_pj').value = d ? (d.penanggung_jawab || '') : '';
    document.getElementById('rg_ket').value = d ? (d.keterangan || '') : '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('spModalRuang')).show();
};
</script>

<?php
// Modul 6: Stok Bahan Habis Pakai (BHP) & Usulan Pengadaan (RKAS)
$bhp_rows = [];
if ($r = @$conn->query("SELECT * FROM sarpras_bhp ORDER BY (stok <= stok_minimum) DESC, nama_bahan ASC")) {
    while ($w = $r->fetch_assoc()) $bhp_rows[] = $w;
}
$peng_rows = [];
if ($r = @$conn->query("SELECT * FROM sarpras_pengadaan ORDER BY FIELD(status,'diajukan','disetujui','terealisasi','ditolak'), id DESC")) {
    while ($w = $r->fetch_assoc()) $peng_rows[] = $w;
}
?>
<div class="d-flex flex-column gap-4">
    <!-- BAGIAN 1: STOK BAHAN HABIS PAKAI (BHP) -->
    <div class="sp-card">
        <div class="p-3 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div class="fw-bold text-dark"><i class="bi bi-boxes text-success me-1"></i>Stok Bahan Habis Pakai (BHP) Praktik &amp; ATK (<?= count($bhp_rows) ?>)</div>
                <div class="small text-muted">Pantau keluar-masuk bahan praktik bengkel/lab dengan peringatan otomatis saat stok menipis.</div>
            </div>
            <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#spModalBhp">
                <i class="bi bi-plus-circle me-1"></i>Tambah BHP
            </button>
        </div>
        <?php if (empty($bhp_rows)): ?>
            <div class="p-4 text-center text-muted small">Belum ada data stok Bahan Habis Pakai.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light text-uppercase text-muted">
                        <tr><th>Kode &amp; Bahan</th><th>Kategori &amp; Lokasi</th><th class="text-center">Stok</th><th class="text-center">Aksi Cepat</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bhp_rows as $b):
                            $tipis = ((int)$b['stok'] <= (int)$b['stok_minimum']);
                        ?>
                        <tr class="<?= $tipis ? 'table-warning' : '' ?>">
                            <td><div class="fw-bold text-dark"><?= htmlspecialchars($b['nama_bahan']) ?></div><code><?= htmlspecialchars($b['kode_bhp']) ?></code></td>
                            <td><?= htmlspecialchars($b['kategori']) ?><?= !empty($b['lokasi_simpan']) ? ' &bull; ' . htmlspecialchars($b['lokasi_simpan']) : '' ?></td>
                            <td class="text-center">
                                <span class="badge rounded-pill <?= $tipis ? 'text-bg-danger' : 'text-bg-success' ?> fs-6"><?= (int)$b['stok'] ?> <?= htmlspecialchars($b['satuan']) ?></span>
                                <?php if ($tipis): ?><div class="small text-danger fw-bold">Stok Menipis (Min: <?= (int)$b['stok_minimum'] ?>)</div><?php endif; ?>
                            </td>
                            <td class="text-center text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2" onclick="sarprasPostAction({action:'adjust_bhp_stok',id:<?= (int)$b['id'] ?>,delta:-1})">-1</button>
                                <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-2" onclick="sarprasPostAction({action:'adjust_bhp_stok',id:<?= (int)$b['id'] ?>,delta:1})">+1</button>
                                <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-2" onclick="sarprasPostAction({action:'adjust_bhp_stok',id:<?= (int)$b['id'] ?>,delta:10})">+10</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" onclick="sarprasPostAction({action:'delete_bhp',id:<?= (int)$b['id'] ?>},'Hapus data BHP ini?')"><i class="bi bi-trash"></i></button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- BAGIAN 2: USULAN PENGADAAN -->
    <div class="sp-card">
        <div class="p-3 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div class="fw-bold text-dark"><i class="bi bi-cart-check-fill text-primary me-1"></i>Usulan Pengadaan Alat &amp; Bahan (RKAS) (<?= count($peng_rows) ?>)</div>
                <div class="small text-muted">Pengajuan pengadaan dari jurusan/bengkel/unit sekolah beserta status persetujuan.</div>
            </div>
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#spModalPengadaan">
                <i class="bi bi-plus-circle me-1"></i>Tambah Usulan
            </button>
        </div>
        <?php if (empty($peng_rows)): ?>
            <div class="p-4 text-center text-muted small">Belum ada usulan pengadaan.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light text-uppercase text-muted">
                        <tr><th>Usulan &amp; Pengaju</th><th>Qty &amp; Estimasi</th><th class="text-center">Urgensi</th><th class="text-center">Status</th><th class="text-center">Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($peng_rows as $pg):
                            $stC = $pg['status'] === 'terealisasi' ? 'success' : ($pg['status'] === 'disetujui' ? 'primary' : ($pg['status'] === 'ditolak' ? 'danger' : 'warning'));
                        ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($pg['judul_usulan']) ?></div>
                                <div class="text-muted"><?= htmlspecialchars($pg['kategori']) ?> &bull; Pengaju: <strong><?= htmlspecialchars($pg['unit_pengaju'] ?: '-') ?></strong> &bull; <?= htmlspecialchars(date('d M Y', strtotime($pg['tanggal_usulan']))) ?></div>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= (int)$pg['jumlah'] ?> <?= htmlspecialchars($pg['satuan']) ?></div>
                                <div class="text-muted"><?= sarpras_fmt_rp($pg['estimasi_biaya']) ?> (<?= htmlspecialchars($pg['sumber_dana_rencana']) ?>)</div>
                            </td>
                            <td class="text-center"><span class="badge bg-light text-dark border"><?= htmlspecialchars($pg['urgensi']) ?></span></td>
                            <td class="text-center"><span class="badge rounded-pill text-bg-<?= $stC ?>"><?= ucfirst($pg['status']) ?></span></td>
                            <td class="text-center text-nowrap">
                                <select class="form-select form-select-sm d-inline-block" style="width:auto;" onchange="sarprasPostAction({action:'update_pengadaan_status',id:<?= (int)$pg['id'] ?>,status:this.value})">
                                    <option value="diajukan" <?= $pg['status']==='diajukan'?'selected':'' ?>>Diajukan</option>
                                    <option value="disetujui" <?= $pg['status']==='disetujui'?'selected':'' ?>>Disetujui</option>
                                    <option value="terealisasi" <?= $pg['status']==='terealisasi'?'selected':'' ?>>Terealisasi</option>
                                    <option value="ditolak" <?= $pg['status']==='ditolak'?'selected':'' ?>>Ditolak</option>
                                </select>
                                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2 ms-1" onclick="sarprasPostAction({action:'delete_pengadaan',id:<?= (int)$pg['id'] ?>},'Hapus usulan ini?')"><i class="bi bi-trash"></i></button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Tambah BHP -->
<div class="modal fade" id="spModalBhp" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form onsubmit="return sarprasSubmitForm(this, event)">
                <input type="hidden" name="action" value="save_bhp">
                <div class="modal-header bg-success text-white"><h6 class="modal-title fw-bold">Tambah Bahan Habis Pakai</h6><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-4"><label class="form-label small fw-bold">Kode</label><input type="text" name="kode_bhp" class="form-control form-control-sm" placeholder="Otomatis"></div>
                        <div class="col-8"><label class="form-label small fw-bold">Nama Bahan <span class="text-danger">*</span></label><input type="text" name="nama_bahan" class="form-control form-control-sm" required></div>
                        <div class="col-6"><label class="form-label small fw-bold">Kategori</label><input type="text" name="kategori" class="form-control form-control-sm" value="Bahan Praktik"></div>
                        <div class="col-6"><label class="form-label small fw-bold">Lokasi Simpan</label><input type="text" name="lokasi_simpan" class="form-control form-control-sm" placeholder="Gudang / Lab TKJ"></div>
                        <div class="col-4"><label class="form-label small fw-bold">Stok Awal</label><input type="number" name="stok" class="form-control form-control-sm" value="10" min="0"></div>
                        <div class="col-4"><label class="form-label small fw-bold">Stok Minimum</label><input type="number" name="stok_minimum" class="form-control form-control-sm" value="5" min="0"></div>
                        <div class="col-4"><label class="form-label small fw-bold">Satuan</label><input type="text" name="satuan" class="form-control form-control-sm" value="Pcs"></div>
                    </div>
                </div>
                <div class="modal-footer bg-light"><button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-sm btn-success rounded-pill px-4 fw-semibold">Simpan</button></div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Tambah Usulan Pengadaan -->
<div class="modal fade" id="spModalPengadaan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form onsubmit="return sarprasSubmitForm(this, event)">
                <input type="hidden" name="action" value="save_pengadaan">
                <div class="modal-header bg-primary text-white"><h6 class="modal-title fw-bold">Tambah Usulan Pengadaan</h6><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-12"><label class="form-label small fw-bold">Judul Usulan <span class="text-danger">*</span></label><input type="text" name="judul_usulan" class="form-control form-control-sm" required></div>
                        <div class="col-6"><label class="form-label small fw-bold">Kategori</label><select name="kategori" class="form-select form-select-sm"><option>Aset</option><option>BHP</option><option>Perbaikan</option></select></div>
                        <div class="col-6"><label class="form-label small fw-bold">Unit / Jurusan Pengaju</label><input type="text" name="unit_pengaju" class="form-control form-control-sm" placeholder="Kajur TKJ / Lab / Umum"></div>
                        <div class="col-4"><label class="form-label small fw-bold">Jumlah</label><input type="number" name="jumlah" class="form-control form-control-sm" value="1" min="1"></div>
                        <div class="col-4"><label class="form-label small fw-bold">Satuan</label><input type="text" name="satuan" class="form-control form-control-sm" value="Unit"></div>
                        <div class="col-4"><label class="form-label small fw-bold">Urgensi</label><select name="urgensi" class="form-select form-select-sm"><option>Normal</option><option>Penting</option><option>Mendesak</option></select></div>
                        <div class="col-6"><label class="form-label small fw-bold">Estimasi Biaya (Rp)</label><input type="number" name="estimasi_biaya" class="form-control form-control-sm" value="0" min="0"></div>
                        <div class="col-6"><label class="form-label small fw-bold">Rencana Sumber Dana</label><select name="sumber_dana_rencana" class="form-select form-select-sm"><option>BOS</option><option>BOPD</option><option>APBD</option><option>Komite</option></select></div>
                        <div class="col-12"><label class="form-label small fw-bold">Alasan / Justifikasi</label><textarea name="alasan" class="form-control form-control-sm" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer bg-light"><button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-sm btn-primary rounded-pill px-4 fw-semibold">Simpan Usulan</button></div>
            </form>
        </div>
    </div>
</div>

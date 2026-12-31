<?php
// Modul 7: Mutasi & Penghapusan Aset
$rows = [];
if ($r = @$conn->query("
    SELECT m.*, i.kode_barang, i.nama_barang, ra.nama_ruang AS ruang_asal, rt.nama_ruang AS ruang_tujuan
    FROM sarpras_mutasi m
    LEFT JOIN sarpras_inventaris i ON i.id = m.id_inventaris
    LEFT JOIN sarpras_ruangan ra ON ra.id = m.id_ruang_asal
    LEFT JOIN sarpras_ruangan rt ON rt.id = m.id_ruang_tujuan
    ORDER BY m.id DESC
")) {
    while ($w = $r->fetch_assoc()) $rows[] = $w;
}
?>
<div class="sp-card">
    <div class="p-3 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="fw-bold text-dark"><i class="bi bi-arrow-left-right text-primary me-1"></i>Mutasi &amp; Penghapusan Aset (<?= count($rows) ?>)</div>
            <div class="small text-muted">Riwayat perpindahan lokasi aset antar ruangan dan berita acara penghapusan barang rusak berat.</div>
        </div>
        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#spModalMutasi">
            <i class="bi bi-plus-circle me-1"></i>Catat Mutasi / Penghapusan
        </button>
    </div>

    <?php if (empty($rows)): ?>
        <div class="p-5 text-center text-muted small">Belum ada riwayat mutasi atau penghapusan aset.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light text-uppercase text-muted">
                    <tr><th>Tanggal &amp; No. BA</th><th>Jenis</th><th>Aset</th><th>Perpindahan / Alasan</th><th>Petugas</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $mt): ?>
                    <tr>
                        <td class="text-nowrap">
                            <div class="fw-bold"><?= htmlspecialchars(date('d M Y', strtotime($mt['tanggal']))) ?></div>
                            <div class="text-muted"><?= htmlspecialchars($mt['nomor_ba'] ?: '-') ?></div>
                        </td>
                        <td><span class="badge rounded-pill <?= $mt['jenis']==='penghapusan'?'text-bg-danger':'text-bg-info' ?>"><?= ucfirst($mt['jenis']) ?></span></td>
                        <td><div class="fw-bold"><?= htmlspecialchars($mt['nama_barang'] ?: '-') ?></div><code><?= htmlspecialchars($mt['kode_barang'] ?: '-') ?></code> (<?= (int)$mt['jumlah'] ?>)</td>
                        <td>
                            <?php if ($mt['jenis'] === 'mutasi'): ?>
                                <div><strong><?= htmlspecialchars($mt['ruang_asal'] ?: '-') ?></strong> &rarr; <strong class="text-primary"><?= htmlspecialchars($mt['ruang_tujuan'] ?: '-') ?></strong></div>
                            <?php endif; ?>
                            <div class="text-muted"><?= htmlspecialchars($mt['alasan'] ?: '-') ?></div>
                        </td>
                        <td><?= htmlspecialchars($mt['petugas'] ?: '-') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="spModalMutasi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form onsubmit="return sarprasSubmitForm(this, event)">
                <input type="hidden" name="action" value="save_mutasi">
                <div class="modal-header bg-primary text-white"><h6 class="modal-title fw-bold">Catat Mutasi / Penghapusan Aset</h6><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-6"><label class="form-label small fw-bold">Jenis Tindakan</label><select name="jenis" id="mt_jenis" class="form-select form-select-sm" onchange="document.getElementById('mt_ruang_wrap').classList.toggle('d-none', this.value==='penghapusan')"><option value="mutasi">Mutasi Pindah Ruangan</option><option value="penghapusan">Penghapusan Aset</option></select></div>
                        <div class="col-6"><label class="form-label small fw-bold">Tanggal</label><input type="date" name="tanggal" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required></div>
                        <div class="col-12"><label class="form-label small fw-bold">Pilih Aset Aktif <span class="text-danger">*</span></label><select name="id_inventaris" class="form-select form-select-sm" required><option value="">-- Pilih Aset --</option><?php foreach ($sp_inv_opts as $io): ?><option value="<?= (int)$io['id'] ?>"><?= htmlspecialchars($io['kode_barang'] . ' — ' . $io['nama_barang'] . ' (' . ($io['nama_ruang'] ?: 'Tanpa Ruang') . ')') ?></option><?php endforeach; ?></select></div>
                        <div class="col-12" id="mt_ruang_wrap"><label class="form-label small fw-bold">Ruangan Tujuan</label><select name="id_ruang_tujuan" class="form-select form-select-sm"><option value="0">-- Pilih Ruangan Tujuan --</option><?php foreach ($sp_ruangan_opts as $ro): ?><option value="<?= (int)$ro['id'] ?>"><?= htmlspecialchars($ro['nama_ruang']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-4"><label class="form-label small fw-bold">Jumlah</label><input type="number" name="jumlah" class="form-control form-control-sm" value="1" min="1"></div>
                        <div class="col-8"><label class="form-label small fw-bold">Nomor Berita Acara (Opsional)</label><input type="text" name="nomor_ba" class="form-control form-control-sm" placeholder="BA/SARPRAS/2026/001"></div>
                        <div class="col-12"><label class="form-label small fw-bold">Alasan / Keterangan</label><textarea name="alasan" class="form-control form-control-sm" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer bg-light"><button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-sm btn-primary rounded-pill px-4 fw-semibold">Simpan</button></div>
            </form>
        </div>
    </div>
</div>

<?php
// Modul 5: Peminjaman & Pengembalian Alat / Ruangan
$rows = [];
if ($r = @$conn->query("SELECT * FROM sarpras_peminjaman ORDER BY FIELD(status,'dipinjam','dikembalikan'), batas_kembali ASC, id DESC")) {
    while ($w = $r->fetch_assoc()) $rows[] = $w;
}
$today = date('Y-m-d');
?>
<div class="sp-card">
    <div class="p-3 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="fw-bold text-dark"><i class="bi bi-clipboard2-check-fill text-info me-1"></i>Peminjaman &amp; Pengembalian Alat / Ruangan (<?= count($rows) ?>)</div>
            <div class="small text-muted">Pantau peminjaman proyektor, peralatan bengkel, dan ruang aula/lab beserta status keterlambatan.</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <input type="search" id="spCariPinjam" class="form-control form-control-sm rounded-pill px-3" style="width:200px;" placeholder="Cari peminjam / barang..." oninput="sarprasFilterList('spCariPinjam','spTblPinjam','spMobPinjam')">
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#spModalPinjam">
                <i class="bi bi-plus-circle me-1"></i>Catat Peminjaman
            </button>
        </div>
    </div>

    <?php if (empty($rows)): ?>
        <div class="p-5 text-center text-muted small">Belum ada catatan peminjaman alat/ruangan.</div>
    <?php else: ?>
        <div class="table-responsive d-none d-md-block">
            <table class="table table-hover align-middle mb-0 small" id="spTblPinjam">
                <thead class="table-light text-uppercase text-muted">
                    <tr>
                        <th>Barang / Ruangan</th>
                        <th>Peminjam &amp; Unit</th>
                        <th>Tgl Pinjam &amp; Batas</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $pm):
                        $isTelat = ($pm['status'] === 'dipinjam' && $pm['batas_kembali'] < $today);
                    ?>
                    <tr>
                        <td>
                            <div class="fw-bold text-dark"><?= htmlspecialchars($pm['nama_item']) ?></div>
                            <div class="text-muted">Jumlah: <?= (int)$pm['jumlah'] ?><?= !empty($pm['keterangan']) ? ' &bull; ' . htmlspecialchars($pm['keterangan']) : '' ?></div>
                        </td>
                        <td><div class="fw-semibold"><?= htmlspecialchars($pm['peminjam_nama']) ?></div><div class="text-muted"><?= htmlspecialchars($pm['peminjam_unit'] ?: '-') ?></div></td>
                        <td class="text-nowrap">
                            <div>Pinjam: <?= htmlspecialchars(date('d M Y', strtotime($pm['tanggal_pinjam']))) ?></div>
                            <div class="<?= $isTelat ? 'text-danger fw-bold' : 'text-muted' ?>">Batas: <?= htmlspecialchars(date('d M Y', strtotime($pm['batas_kembali']))) ?><?= $isTelat ? ' (Terlambat!)' : '' ?></div>
                        </td>
                        <td class="text-center">
                            <?php if ($pm['status'] === 'dikembalikan'): ?>
                                <span class="badge rounded-pill text-bg-success">Dikembalikan</span>
                                <?php if (!empty($pm['tanggal_kembali'])): ?><div class="text-muted small"><?= htmlspecialchars(date('d M Y', strtotime($pm['tanggal_kembali']))) ?></div><?php endif; ?>
                            <?php else: ?>
                                <span class="badge rounded-pill <?= $isTelat ? 'text-bg-danger' : 'text-bg-warning' ?>"><?= $isTelat ? 'Terlambat' : 'Dipinjam' ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center text-nowrap">
                            <?php if ($pm['status'] === 'dipinjam'): ?>
                                <button type="button" class="btn btn-sm btn-success rounded-pill px-2" onclick="sarprasPostAction({action:'kembalikan_peminjaman',id:<?= (int)$pm['id'] ?>},'Tandai barang sudah dikembalikan?')"><i class="bi bi-check-lg me-1"></i>Kembali</button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2" onclick="sarprasPostAction({action:'delete_peminjaman',id:<?= (int)$pm['id'] ?>},'Hapus riwayat peminjaman ini?')"><i class="bi bi-trash"></i></button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="d-md-none p-3" id="spMobPinjam">
            <div class="d-flex flex-column gap-3">
                <?php foreach ($rows as $pm):
                    $isTelat = ($pm['status'] === 'dipinjam' && $pm['batas_kembali'] < $today);
                ?>
                <div class="sp-mobile-card">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <div>
                            <div class="fw-bold text-dark"><?= htmlspecialchars($pm['nama_item']) ?> (<?= (int)$pm['jumlah'] ?>)</div>
                            <div class="small text-muted"><?= htmlspecialchars($pm['peminjam_nama']) ?><?= !empty($pm['peminjam_unit']) ? ' • ' . htmlspecialchars($pm['peminjam_unit']) : '' ?></div>
                        </div>
                        <span class="badge rounded-pill <?= $pm['status'] === 'dikembalikan' ? 'text-bg-success' : ($isTelat ? 'text-bg-danger' : 'text-bg-warning') ?>">
                            <?= $pm['status'] === 'dikembalikan' ? 'Kembali' : ($isTelat ? 'Terlambat' : 'Dipinjam') ?>
                        </span>
                    </div>
                    <div class="small text-muted mb-2">
                        Pinjam: <?= htmlspecialchars(date('d M Y', strtotime($pm['tanggal_pinjam']))) ?> &bull;
                        Batas: <strong class="<?= $isTelat ? 'text-danger' : 'text-dark' ?>"><?= htmlspecialchars(date('d M Y', strtotime($pm['batas_kembali']))) ?></strong>
                    </div>
                    <div class="d-flex gap-2">
                        <?php if ($pm['status'] === 'dipinjam'): ?>
                            <button type="button" class="btn btn-sm btn-success rounded-pill flex-fill" onclick="sarprasPostAction({action:'kembalikan_peminjaman',id:<?= (int)$pm['id'] ?>},'Tandai sudah dikembalikan?')"><i class="bi bi-check-lg me-1"></i>Tandai Kembali</button>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" onclick="sarprasPostAction({action:'delete_peminjaman',id:<?= (int)$pm['id'] ?>},'Hapus data ini?')"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="spModalPinjam" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form onsubmit="return sarprasSubmitForm(this, event)">
                <input type="hidden" name="action" value="save_peminjaman">
                <div class="modal-header bg-primary text-white">
                    <h6 class="modal-title fw-bold">Catat Peminjaman Alat / Ruangan</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-12"><label class="form-label small fw-bold">Pilih dari Inventaris (Opsional)</label><select name="id_inventaris" class="form-select form-select-sm"><option value="0">-- Ketik manual di bawah --</option><?php foreach ($sp_inv_opts as $io): ?><option value="<?= (int)$io['id'] ?>"><?= htmlspecialchars($io['nama_barang'] . ' (' . $io['kode_barang'] . ')') ?></option><?php endforeach; ?></select></div>
                        <div class="col-9"><label class="form-label small fw-bold">Nama Barang / Ruangan <span class="text-danger">*</span></label><input type="text" name="nama_item" class="form-control form-control-sm" placeholder="Contoh: Proyektor Epson #2 / Aula" required></div>
                        <div class="col-3"><label class="form-label small fw-bold">Jumlah</label><input type="number" name="jumlah" class="form-control form-control-sm" value="1" min="1"></div>
                        <div class="col-6"><label class="form-label small fw-bold">Nama Peminjam <span class="text-danger">*</span></label><input type="text" name="peminjam_nama" class="form-control form-control-sm" required></div>
                        <div class="col-6"><label class="form-label small fw-bold">Kelas / Unit</label><input type="text" name="peminjam_unit" class="form-control form-control-sm" placeholder="Guru / XII-TKJ1 / OSIS"></div>
                        <div class="col-6"><label class="form-label small fw-bold">Tgl Pinjam</label><input type="date" name="tanggal_pinjam" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required></div>
                        <div class="col-6"><label class="form-label small fw-bold">Batas Kembali</label><input type="date" name="batas_kembali" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" required></div>
                        <div class="col-12"><label class="form-label small fw-bold">Keterangan / Keperluan</label><textarea name="keterangan" class="form-control form-control-sm" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-primary rounded-pill px-4 fw-semibold">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

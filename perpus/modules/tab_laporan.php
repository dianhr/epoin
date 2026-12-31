<?php
/**
 * Modul Tab: Laporan Sirkulasi — Perpustakaan Digital SPA
 */
$lapTotal = count($prp_lap_rows);
$lapAktif = 0;
$lapKemb  = 0;
foreach ($prp_lap_rows as $r) {
    if (($r['status'] ?? '') === 'dipinjam') $lapAktif++;
    else $lapKemb++;
}
?>
<div class="prp-tab-view" data-tab="laporan">
    <div class="prp-card">
        <div class="prp-card-header d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-2">
            <div>
                <h5 class="mb-0 fw-bold"><i class="bi bi-file-earmark-bar-graph text-sky me-2"></i>Laporan Sirkulasi</h5>
                <small class="text-muted">Periode <?= prp_h($prp_lap_dari) ?> s/d <?= prp_h($prp_lap_sampai) ?></small>
            </div>
            <form id="prpFormLaporan" class="d-flex flex-wrap align-items-center gap-2 prp-no-print">
                <input type="date" name="dari" class="form-control form-control-sm" style="width:auto;" value="<?= prp_h($prp_lap_dari) ?>">
                <span class="small text-muted">s/d</span>
                <input type="date" name="sampai" class="form-control form-control-sm" style="width:auto;" value="<?= prp_h($prp_lap_sampai) ?>">
                <select name="status" class="form-select form-select-sm" style="width:auto;">
                    <option value="semua" <?= $prp_lap_status === 'semua' ? 'selected' : '' ?>>Semua Status</option>
                    <option value="dipinjam" <?= $prp_lap_status === 'dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
                    <option value="dikembalikan" <?= $prp_lap_status === 'dikembalikan' ? 'selected' : '' ?>>Dikembalikan</option>
                </select>
                <button type="submit" class="btn btn-sm btn-emerald rounded-pill px-3"><i class="bi bi-funnel me-1"></i>Filter</button>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
            </form>
        </div>

        <div class="prp-card-body">
            <!-- Summary Pills -->
            <div class="d-flex flex-wrap gap-2 mb-3">
                <span class="badge rounded-pill bg-light text-dark border px-3 py-2">Total: <strong><?= $lapTotal ?></strong></span>
                <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis px-3 py-2">Dipinjam: <strong><?= $lapAktif ?></strong></span>
                <span class="badge rounded-pill bg-success-subtle text-success px-3 py-2">Dikembalikan: <strong><?= $lapKemb ?></strong></span>
            </div>

            <?php if (empty($prp_lap_rows)): ?>
                <div class="prp-empty">
                    <i class="bi bi-calendar-x"></i>
                    <p class="mb-0">Tidak ada data transaksi pada periode ini.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive d-none d-md-block prp-print-table">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width:45px;">No</th>
                                <th>Siswa</th>
                                <th>Kelas</th>
                                <th>Kode & Judul Buku</th>
                                <th>Tgl Pinjam</th>
                                <th>Tgl Kembali</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($prp_lap_rows as $i => $r): ?>
                            <tr>
                                <td class="text-center"><?= $i + 1 ?></td>
                                <td><?= prp_h($r['nama_siswa'] ?: '-') ?></td>
                                <td><?= prp_h($r['nama_kelas']) ?></td>
                                <td><strong><?= prp_h($r['kode_buku'] ?: '-') ?></strong> — <?= prp_h($r['judul_buku'] ?: '-') ?></td>
                                <td><?= prp_h($r['tanggal_pinjam']) ?></td>
                                <td><?= prp_h($r['tanggal_kembali'] ?: '-') ?></td>
                                <td class="text-center">
                                    <?php if (($r['status'] ?? '') === 'dipinjam'): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis">Dipinjam</span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success">Dikembalikan</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Cards -->
                <div class="d-md-none d-flex flex-column gap-2 prp-no-print">
                    <?php foreach ($prp_lap_rows as $r): ?>
                    <div class="prp-m-card">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div class="min-w-0 flex-grow-1">
                                <div class="fw-bold text-dark text-truncate"><?= prp_h($r['nama_siswa'] ?: '-') ?></div>
                                <div class="small text-muted"><?= prp_h($r['nama_kelas']) ?></div>
                            </div>
                            <span class="badge rounded-pill <?= ($r['status'] ?? '') === 'dipinjam' ? 'bg-warning-subtle text-warning-emphasis' : 'bg-success-subtle text-success' ?> flex-shrink-0">
                                <?= ucfirst(prp_h($r['status'] ?? '')) ?>
                            </span>
                        </div>
                        <div class="small mt-2 text-dark fw-medium text-truncate"><?= prp_h($r['judul_buku'] ?: '-') ?></div>
                        <div class="small text-muted mt-1"><?= prp_h($r['tanggal_pinjam']) ?> &rarr; <?= prp_h($r['tanggal_kembali'] ?: '-') ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

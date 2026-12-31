<?php
/**
 * Modul Tab: Pengembalian Cepat (1-Klik) — Perpustakaan Digital SPA
 */
$todayStr = date('Y-m-d');
?>
<div class="prp-tab-view" data-tab="pengembalian" data-aktif="<?= (int)$prp_stat['sedang_dipinjam'] ?>" data-telat="<?= (int)$prp_stat['terlambat'] ?>">
    <div class="prp-card">
        <div class="prp-card-header d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
            <div>
                <h5 class="mb-0 fw-bold"><i class="bi bi-arrow-return-left text-amber me-2"></i>Pengembalian Cepat</h5>
                <small class="text-muted">Daftar buku yang sedang dipinjam (<?= count($prp_aktif_pinjam) ?> aktif<?= (int)$prp_stat['terlambat'] > 0 ? ', ' . (int)$prp_stat['terlambat'] . ' terlambat' : '' ?>)</small>
            </div>
            <div class="input-group input-group-sm prp-search-group">
                <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                <input type="text" id="prpSearchKembali" class="form-control border-start-0" placeholder="Cari peminjam atau kode buku...">
            </div>
        </div>

        <div class="prp-card-body">
            <?php if (empty($prp_aktif_pinjam)): ?>
                <div class="prp-empty">
                    <i class="bi bi-check-circle text-emerald"></i>
                    <p class="mb-0 fw-semibold text-dark">Semua buku sudah dikembalikan!</p>
                    <small class="text-muted">Tidak ada peminjaman aktif saat ini.</small>
                </div>
            <?php else: ?>
                <!-- Desktop Table -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover align-middle prp-table mb-0">
                        <thead>
                            <tr>
                                <th>Peminjam</th>
                                <th>Buku & Rak</th>
                                <th>Tgl Pinjam</th>
                                <th>Batas Kembali</th>
                                <th class="text-end" style="width:180px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($prp_aktif_pinjam as $p):
                                $isTelat = !empty($p['tanggal_kembali']) && $p['tanggal_kembali'] < $todayStr;
                                $hariTelat = $isTelat ? (int)floor((strtotime($todayStr) - strtotime($p['tanggal_kembali'])) / 86400) : 0;
                                $sKey = strtolower(($p['nama_siswa'] ?? '') . ' ' . ($p['nis'] ?? '') . ' ' . ($p['nama_kelas'] ?? '') . ' ' . ($p['judul_buku'] ?? '') . ' ' . ($p['kode_buku'] ?? ''));
                            ?>
                            <tr class="prp-kembali-item <?= $isTelat ? 'table-danger' : '' ?>" data-search="<?= prp_h($sKey) ?>">
                                <td>
                                    <div class="fw-semibold text-dark"><?= prp_h($p['nama_siswa'] ?: 'Siswa') ?></div>
                                    <div class="small text-muted"><?= prp_h($p['nama_kelas']) ?> <?= !empty($p['nis']) ? '&bull; ' . prp_h($p['nis']) : '' ?></div>
                                </td>
                                <td>
                                    <div class="fw-medium text-dark"><?= prp_h($p['judul_buku'] ?: '-') ?></div>
                                    <div class="small text-muted"><?= prp_h($p['kode_buku'] ?: '-') ?> &bull; Rak <?= prp_h($p['lokasi_rak'] ?: '-') ?></div>
                                </td>
                                <td class="small"><?= prp_h($p['tanggal_pinjam']) ?></td>
                                <td>
                                    <div class="small <?= $isTelat ? 'text-danger fw-bold' : '' ?>"><?= prp_h($p['tanggal_kembali'] ?: '-') ?></div>
                                    <?php if ($isTelat): ?>
                                        <span class="badge bg-danger text-white rounded-pill">Telat <?= $hariTelat ?> hari</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-emerald rounded-pill px-3 fw-semibold" onclick="prpApp.kembalikanBuku(<?= (int)$p['id_pinjam'] ?>, <?= htmlspecialchars(json_encode((string)($p['judul_buku'] ?? 'Buku')), ENT_QUOTES, 'UTF-8') ?>)">
                                        <i class="bi bi-check2-circle me-1"></i>Kembalikan
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Cards -->
                <div class="d-md-none d-flex flex-column gap-2">
                    <?php foreach ($prp_aktif_pinjam as $p):
                        $isTelat = !empty($p['tanggal_kembali']) && $p['tanggal_kembali'] < $todayStr;
                        $hariTelat = $isTelat ? (int)floor((strtotime($todayStr) - strtotime($p['tanggal_kembali'])) / 86400) : 0;
                        $sKey = strtolower(($p['nama_siswa'] ?? '') . ' ' . ($p['nis'] ?? '') . ' ' . ($p['nama_kelas'] ?? '') . ' ' . ($p['judul_buku'] ?? '') . ' ' . ($p['kode_buku'] ?? ''));
                    ?>
                    <div class="prp-m-card prp-kembali-item <?= $isTelat ? 'border-danger' : '' ?>" data-search="<?= prp_h($sKey) ?>">
                        <div class="d-flex align-items-start justify-content-between gap-2">
                            <div class="min-w-0 flex-grow-1">
                                <div class="fw-bold text-dark text-truncate"><?= prp_h($p['nama_siswa'] ?: 'Siswa') ?></div>
                                <div class="small text-muted text-truncate"><?= prp_h($p['nama_kelas']) ?></div>
                            </div>
                            <?php if ($isTelat): ?>
                                <span class="badge rounded-pill bg-danger text-white flex-shrink-0">Telat <?= $hariTelat ?> hr</span>
                            <?php else: ?>
                                <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis flex-shrink-0">Dipinjam</span>
                            <?php endif; ?>
                        </div>
                        <div class="mt-2 p-2 rounded-3 bg-light small">
                            <div class="fw-semibold text-dark text-truncate"><?= prp_h($p['judul_buku'] ?: '-') ?></div>
                            <div class="text-muted mt-1">Rak <?= prp_h($p['lokasi_rak'] ?: '-') ?> &bull; Batas: <strong class="<?= $isTelat ? 'text-danger' : '' ?>"><?= prp_h($p['tanggal_kembali'] ?: '-') ?></strong></div>
                        </div>
                        <button type="button" class="btn btn-sm btn-emerald w-100 rounded-pill fw-semibold mt-2" onclick="prpApp.kembalikanBuku(<?= (int)$p['id_pinjam'] ?>, <?= htmlspecialchars(json_encode((string)($p['judul_buku'] ?? 'Buku')), ENT_QUOTES, 'UTF-8') ?>)">
                            <i class="bi bi-check2-circle me-1"></i>Konfirmasi Pengembalian
                        </button>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

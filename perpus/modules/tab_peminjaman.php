<?php
/**
 * Modul Tab: Peminjaman Buku — Perpustakaan Digital SPA
 */
$todayStr = date('Y-m-d');
?>
<div class="prp-tab-view" data-tab="peminjaman" data-aktif="<?= (int)$prp_stat['sedang_dipinjam'] ?>" data-telat="<?= (int)$prp_stat['terlambat'] ?>">
    <div class="prp-card">
        <div class="prp-card-header d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
            <div>
                <h5 class="mb-0 fw-bold"><i class="bi bi-arrow-left-right text-indigo me-2"></i>Data Peminjaman</h5>
                <small class="text-muted">Menampilkan <?= count($prp_pinjam_list) ?> transaksi terakhir &bull; <?= (int)$prp_stat['sedang_dipinjam'] ?> sedang aktif dipinjam</small>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <div class="input-group input-group-sm prp-search-group">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="prpSearchPinjam" class="form-control border-start-0" placeholder="Cari siswa, kelas, judul buku...">
                </div>
                <select id="prpFilterPinjamStatus" class="form-select form-select-sm" style="width:auto;min-width:130px;">
                    <option value="">Semua Status</option>
                    <option value="dipinjam">Dipinjam</option>
                    <option value="terlambat">Terlambat</option>
                    <option value="dikembalikan">Dikembalikan</option>
                </select>
                <button type="button" class="btn btn-emerald btn-sm rounded-pill px-3 fw-semibold" onclick="prpApp.openModalPinjam()">
                    <i class="bi bi-plus-lg me-1"></i>Pinjam Baru
                </button>
            </div>
        </div>

        <div class="prp-card-body">
            <?php if (empty($prp_pinjam_list)): ?>
                <div class="prp-empty">
                    <i class="bi bi-clipboard-check"></i>
                    <p class="mb-2">Belum ada transaksi peminjaman tercatat.</p>
                    <button type="button" class="btn btn-emerald btn-sm rounded-pill px-3" onclick="prpApp.openModalPinjam()">+ Catat Peminjaman</button>
                </div>
            <?php else: ?>
                <!-- Desktop Table -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover align-middle prp-table mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Peminjam</th>
                                <th>Buku</th>
                                <th>Tgl Pinjam</th>
                                <th>Batas / Kembali</th>
                                <th class="text-center">Status</th>
                                <th class="text-end" style="width:170px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($prp_pinjam_list as $p):
                                $isAktif = ($p['status'] ?? '') === 'dipinjam';
                                $isTelat = $isAktif && !empty($p['tanggal_kembali']) && $p['tanggal_kembali'] < $todayStr;
                                $stFilter = $isTelat ? 'terlambat' : ($isAktif ? 'dipinjam' : 'dikembalikan');
                                $sKey = strtolower(($p['nama_siswa'] ?? '') . ' ' . ($p['nis'] ?? '') . ' ' . ($p['nama_kelas'] ?? '') . ' ' . ($p['judul_buku'] ?? '') . ' ' . ($p['kode_buku'] ?? ''));
                            ?>
                            <tr class="prp-pinjam-item" data-search="<?= prp_h($sKey) ?>" data-status="<?= prp_h($stFilter) ?>">
                                <td class="text-muted small fw-semibold">#<?= (int)$p['id_pinjam'] ?></td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= prp_h($p['nama_siswa'] ?: 'Siswa Dihapus') ?></div>
                                    <div class="small text-muted"><?= prp_h($p['nama_kelas']) ?> <?= !empty($p['nis']) ? '&bull; ' . prp_h($p['nis']) : '' ?></div>
                                </td>
                                <td>
                                    <div class="fw-medium text-dark"><?= prp_h($p['judul_buku'] ?: 'Buku Dihapus') ?></div>
                                    <div class="small text-muted"><?= prp_h($p['kode_buku'] ?: '-') ?></div>
                                </td>
                                <td class="small"><?= prp_h($p['tanggal_pinjam']) ?></td>
                                <td class="small <?= $isTelat ? 'text-danger fw-semibold' : '' ?>"><?= prp_h($p['tanggal_kembali'] ?: '-') ?></td>
                                <td class="text-center">
                                    <?php if ($isTelat): ?>
                                        <span class="badge rounded-pill bg-danger-subtle text-danger">Terlambat</span>
                                    <?php elseif ($isAktif): ?>
                                        <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis">Dipinjam</span>
                                    <?php else: ?>
                                        <span class="badge rounded-pill bg-success-subtle text-success">Dikembalikan</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="print_bukti.php?id=<?= (int)$p['id_pinjam'] ?>" target="_blank" class="btn btn-sm btn-light border me-1" title="Cetak Bukti">
                                        <i class="bi bi-printer text-secondary"></i>
                                    </a>
                                    <?php if ($isAktif): ?>
                                        <button type="button" class="btn btn-sm btn-emerald me-1" title="Kembalikan Buku" onclick="prpApp.kembalikanBuku(<?= (int)$p['id_pinjam'] ?>, <?= htmlspecialchars(json_encode((string)($p['judul_buku'] ?? 'Buku')), ENT_QUOTES, 'UTF-8') ?>)">
                                            <i class="bi bi-check2-circle"></i>
                                        </button>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-sm btn-light border" title="Hapus" onclick="prpApp.deletePinjam(<?= (int)$p['id_pinjam'] ?>)">
                                        <i class="bi bi-trash3 text-danger"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Modern Cards -->
                <div class="d-md-none d-flex flex-column gap-2">
                    <?php foreach ($prp_pinjam_list as $p):
                        $isAktif = ($p['status'] ?? '') === 'dipinjam';
                        $isTelat = $isAktif && !empty($p['tanggal_kembali']) && $p['tanggal_kembali'] < $todayStr;
                        $stFilter = $isTelat ? 'terlambat' : ($isAktif ? 'dipinjam' : 'dikembalikan');
                        $sKey = strtolower(($p['nama_siswa'] ?? '') . ' ' . ($p['nis'] ?? '') . ' ' . ($p['nama_kelas'] ?? '') . ' ' . ($p['judul_buku'] ?? '') . ' ' . ($p['kode_buku'] ?? ''));
                    ?>
                    <div class="prp-m-card prp-pinjam-item" data-search="<?= prp_h($sKey) ?>" data-status="<?= prp_h($stFilter) ?>">
                        <div class="d-flex align-items-start justify-content-between gap-2">
                            <div class="min-w-0 flex-grow-1">
                                <div class="fw-bold text-dark text-truncate"><?= prp_h($p['nama_siswa'] ?: 'Siswa') ?></div>
                                <div class="small text-muted text-truncate"><?= prp_h($p['nama_kelas']) ?> &bull; #<?= (int)$p['id_pinjam'] ?></div>
                            </div>
                            <div class="flex-shrink-0">
                                <?php if ($isTelat): ?>
                                    <span class="badge rounded-pill bg-danger-subtle text-danger">Terlambat</span>
                                <?php elseif ($isAktif): ?>
                                    <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis">Dipinjam</span>
                                <?php else: ?>
                                    <span class="badge rounded-pill bg-success-subtle text-success">Kembali</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="mt-2 p-2 rounded-3 bg-light small">
                            <div class="fw-semibold text-dark text-truncate"><i class="bi bi-book me-1 text-emerald"></i><?= prp_h($p['judul_buku'] ?: '-') ?></div>
                            <div class="text-muted mt-1">
                                Pinjam: <strong><?= prp_h($p['tanggal_pinjam']) ?></strong> &bull;
                                Batas: <strong class="<?= $isTelat ? 'text-danger' : '' ?>"><?= prp_h($p['tanggal_kembali'] ?: '-') ?></strong>
                            </div>
                        </div>
                        <div class="d-flex gap-2 mt-2 pt-2 border-top">
                            <a href="print_bukti.php?id=<?= (int)$p['id_pinjam'] ?>" target="_blank" class="btn btn-sm btn-light border">
                                <i class="bi bi-printer me-1"></i>Bukti
                            </a>
                            <?php if ($isAktif): ?>
                                <button type="button" class="btn btn-sm btn-emerald flex-grow-1" onclick="prpApp.kembalikanBuku(<?= (int)$p['id_pinjam'] ?>, <?= htmlspecialchars(json_encode((string)($p['judul_buku'] ?? 'Buku')), ENT_QUOTES, 'UTF-8') ?>)">
                                    <i class="bi bi-check2-circle me-1"></i>Kembalikan
                                </button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-sm btn-light border text-danger ms-auto" onclick="prpApp.deletePinjam(<?= (int)$p['id_pinjam'] ?>)">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

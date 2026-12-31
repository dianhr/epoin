<?php
/**
 * Modul Tab: Beranda — Perpustakaan Digital SPA
 */
$todayStr = date('Y-m-d');
?>
<div class="prp-tab-view" data-tab="beranda" data-aktif="<?= (int)$prp_stat['sedang_dipinjam'] ?>" data-telat="<?= (int)$prp_stat['terlambat'] ?>">
    <!-- Hero Banner -->
    <div class="prp-hero mb-4">
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div class="min-w-0">
                <span class="prp-hero-pill"><i class="bi bi-stars me-1"></i>Perpustakaan Digital SPA</span>
                <h2 class="prp-hero-title mt-2 mb-1">Selamat Datang, <?= prp_h($prp_nama_user) ?></h2>
                <p class="prp-hero-sub mb-0">Kelola katalog buku, sirkulasi peminjaman, pengembalian cepat, dan laporan perpustakaan dalam satu tampilan modern.</p>
            </div>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <button type="button" class="btn btn-light btn-sm fw-semibold rounded-pill px-3" onclick="prpApp.openModalPinjam()">
                    <i class="bi bi-plus-circle-fill text-emerald me-1"></i>Pinjam Buku
                </button>
                <button type="button" class="btn btn-outline-light btn-sm fw-semibold rounded-pill px-3" onclick="prpApp.openModalBuku()">
                    <i class="bi bi-book-half me-1"></i>Tambah Buku
                </button>
            </div>
        </div>
    </div>

    <!-- 4 KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="prp-kpi-card" onclick="prpApp.switchTab('buku')" role="button">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="prp-kpi-icon bg-emerald-soft text-emerald"><i class="bi bi-journal-bookmark-fill"></i></span>
                    <span class="badge rounded-pill bg-light text-secondary border"><?= (int)$prp_stat['total_eksemplar'] ?> eks</span>
                </div>
                <div class="prp-kpi-val"><?= number_format((int)$prp_stat['total_judul']) ?></div>
                <div class="prp-kpi-label">Total Judul Buku</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="prp-kpi-card" onclick="prpApp.switchTab('buku')" role="button">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="prp-kpi-icon bg-sky-soft text-sky"><i class="bi bi-check2-circle"></i></span>
                    <span class="badge rounded-pill bg-success-subtle text-success">Siap Pinjam</span>
                </div>
                <div class="prp-kpi-val"><?= number_format((int)$prp_stat['buku_tersedia']) ?></div>
                <div class="prp-kpi-label">Eksemplar Tersedia</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="prp-kpi-card" onclick="prpApp.switchTab('pengembalian')" role="button">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="prp-kpi-icon bg-amber-soft text-amber"><i class="bi bi-arrow-left-right"></i></span>
                    <?php if ((int)$prp_stat['terlambat'] > 0): ?>
                        <span class="badge rounded-pill bg-danger-subtle text-danger"><?= (int)$prp_stat['terlambat'] ?> terlambat</span>
                    <?php else: ?>
                        <span class="badge rounded-pill bg-light text-muted border">Aktif</span>
                    <?php endif; ?>
                </div>
                <div class="prp-kpi-val"><?= number_format((int)$prp_stat['sedang_dipinjam']) ?></div>
                <div class="prp-kpi-label">Sedang Dipinjam</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="prp-kpi-card" onclick="prpApp.switchTab('laporan')" role="button">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="prp-kpi-icon bg-indigo-soft text-indigo"><i class="bi bi-bar-chart-line-fill"></i></span>
                    <span class="badge rounded-pill bg-light text-secondary border">Riwayat</span>
                </div>
                <div class="prp-kpi-val"><?= number_format((int)$prp_stat['total_transaksi']) ?></div>
                <div class="prp-kpi-label">Total Transaksi</div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="row g-2 mb-4">
        <div class="col-6 col-md-3">
            <button type="button" class="prp-quick-btn w-100" onclick="prpApp.openModalBuku()">
                <i class="bi bi-journal-plus text-emerald"></i>
                <span>Tambah Buku</span>
            </button>
        </div>
        <div class="col-6 col-md-3">
            <button type="button" class="prp-quick-btn w-100" onclick="prpApp.openModalPinjam()">
                <i class="bi bi-bag-plus text-indigo"></i>
                <span>Catat Pinjam</span>
            </button>
        </div>
        <div class="col-6 col-md-3">
            <button type="button" class="prp-quick-btn w-100" onclick="prpApp.switchTab('pengembalian')">
                <i class="bi bi-arrow-return-left text-amber"></i>
                <span>Pengembalian</span>
            </button>
        </div>
        <div class="col-6 col-md-3">
            <button type="button" class="prp-quick-btn w-100" onclick="prpApp.switchTab('laporan')">
                <i class="bi bi-file-earmark-bar-graph text-sky"></i>
                <span>Laporan Sirkulasi</span>
            </button>
        </div>
    </div>

    <!-- Content Split: Recent Loans + Popular Books -->
    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="prp-card h-100">
                <div class="prp-card-header d-flex align-items-center justify-content-between gap-2">
                    <div class="min-w-0">
                        <h6 class="mb-0 fw-bold text-truncate"><i class="bi bi-clock-history text-emerald me-2"></i>Transaksi Terbaru</h6>
                    </div>
                    <button type="button" class="btn btn-sm btn-light rounded-pill px-3 flex-shrink-0" onclick="prpApp.switchTab('peminjaman')">Lihat Semua</button>
                </div>
                <div class="prp-card-body">
                    <?php if (empty($prp_recent_pinjam)): ?>
                        <div class="prp-empty">
                            <i class="bi bi-inbox"></i>
                            <p class="mb-0">Belum ada transaksi peminjaman.</p>
                        </div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($prp_recent_pinjam as $row):
                                $isAktif = ($row['status'] ?? '') === 'dipinjam';
                                $isTelat = $isAktif && !empty($row['tanggal_kembali']) && $row['tanggal_kembali'] < $todayStr;
                            ?>
                            <div class="prp-mini-row">
                                <div class="min-w-0 flex-grow-1">
                                    <div class="fw-semibold text-dark text-truncate"><?= prp_h($row['judul_buku'] ?: 'Buku Dihapus') ?></div>
                                    <div class="small text-muted text-truncate">
                                        <i class="bi bi-person me-1"></i><?= prp_h($row['nama_siswa'] ?: 'Siswa') ?>
                                        <span class="mx-1">&bull;</span><?= prp_h($row['nama_kelas']) ?>
                                        <span class="mx-1">&bull;</span><?= prp_h($row['tanggal_pinjam']) ?>
                                    </div>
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
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="prp-card h-100">
                <div class="prp-card-header d-flex align-items-center justify-content-between gap-2">
                    <h6 class="mb-0 fw-bold text-truncate"><i class="bi bi-trophy-fill text-warning me-2"></i>Buku Terpopuler</h6>
                    <button type="button" class="btn btn-sm btn-light rounded-pill px-3 flex-shrink-0" onclick="prpApp.switchTab('buku')">Katalog</button>
                </div>
                <div class="prp-card-body">
                    <?php if (empty($prp_top_buku)): ?>
                        <div class="prp-empty">
                            <i class="bi bi-book"></i>
                            <p class="mb-0">Belum ada buku di katalog.</p>
                        </div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($prp_top_buku as $idx => $bk): ?>
                            <div class="prp-mini-row">
                                <span class="prp-rank-badge"><?= $idx + 1 ?></span>
                                <div class="min-w-0 flex-grow-1">
                                    <div class="fw-semibold text-dark text-truncate"><?= prp_h($bk['judul']) ?></div>
                                    <div class="small text-muted text-truncate">
                                        <?= prp_h($bk['pengarang'] ?: 'Tanpa Pengarang') ?> &bull; Sisa <?= (int)$bk['tersedia'] ?>/<?= (int)$bk['stok'] ?>
                                    </div>
                                </div>
                                <span class="badge rounded-pill bg-indigo-soft text-indigo flex-shrink-0"><?= (int)$bk['jml_pinjam'] ?>x</span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

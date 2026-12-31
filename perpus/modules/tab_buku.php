<?php
/**
 * Modul Tab: Katalog Buku — Perpustakaan Digital SPA
 */
?>
<div class="prp-tab-view" data-tab="buku" data-aktif="<?= (int)$prp_stat['sedang_dipinjam'] ?>" data-telat="<?= (int)$prp_stat['terlambat'] ?>">
    <div class="prp-card">
        <div class="prp-card-header d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
            <div>
                <h5 class="mb-0 fw-bold"><i class="bi bi-journal-bookmark-fill text-emerald me-2"></i>Katalog Buku</h5>
                <small class="text-muted"><?= count($prp_buku_list) ?> judul terdaftar &bull; <?= (int)$prp_stat['buku_tersedia'] ?> dari <?= (int)$prp_stat['total_eksemplar'] ?> eksemplar tersedia</small>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <div class="input-group input-group-sm prp-search-group">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="prpSearchBuku" class="form-control border-start-0" placeholder="Cari judul, kode, pengarang, rak...">
                </div>
                <select id="prpFilterBukuStatus" class="form-select form-select-sm" style="width:auto;min-width:130px;">
                    <option value="">Semua Status</option>
                    <option value="tersedia">Tersedia</option>
                    <option value="dipinjam">Habis / Dipinjam</option>
                    <option value="rusak">Rusak</option>
                    <option value="hilang">Hilang</option>
                </select>
                <button type="button" class="btn btn-emerald btn-sm rounded-pill px-3 fw-semibold" onclick="prpApp.openModalBuku()">
                    <i class="bi bi-plus-lg me-1"></i>Tambah Buku
                </button>
            </div>
        </div>

        <div class="prp-card-body">
            <?php if (empty($prp_buku_list)): ?>
                <div class="prp-empty">
                    <i class="bi bi-book"></i>
                    <p class="mb-2">Katalog buku masih kosong.</p>
                    <button type="button" class="btn btn-emerald btn-sm rounded-pill px-3" onclick="prpApp.openModalBuku()">+ Tambah Buku Pertama</button>
                </div>
            <?php else: ?>
                <!-- Desktop Table -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover align-middle prp-table mb-0">
                        <thead>
                            <tr>
                                <th style="width:56px;">Cover</th>
                                <th>Kode & Judul Buku</th>
                                <th>Pengarang / Penerbit</th>
                                <th>Rak</th>
                                <th class="text-center">Stok</th>
                                <th class="text-center">Status</th>
                                <th class="text-end" style="width:120px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="prpBukuTableBody">
                            <?php foreach ($prp_buku_list as $b):
                                $coverFile = trim((string)($b['cover'] ?? ''));
                                $coverUrl  = ($coverFile !== '' && is_file(__DIR__ . '/../uploads/buku/' . basename($coverFile)))
                                    ? 'uploads/buku/' . rawurlencode(basename($coverFile))
                                    : '';
                                $st = strtolower((string)($b['status'] ?? 'tersedia'));
                                $badgeCls = $st === 'tersedia' ? 'bg-success-subtle text-success'
                                    : ($st === 'dipinjam' ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger');
                                $searchKey = strtolower(($b['kode_buku'] ?? '') . ' ' . ($b['judul'] ?? '') . ' ' . ($b['pengarang'] ?? '') . ' ' . ($b['penerbit'] ?? '') . ' ' . ($b['lokasi_rak'] ?? ''));
                                $jsonBuku = htmlspecialchars(json_encode($b, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                            ?>
                            <tr class="prp-buku-item" data-search="<?= prp_h($searchKey) ?>" data-status="<?= prp_h($st) ?>">
                                <td>
                                    <?php if ($coverUrl !== ''): ?>
                                        <img src="<?= prp_h($coverUrl) ?>" alt="Cover" class="prp-cover-thumb">
                                    <?php else: ?>
                                        <div class="prp-cover-placeholder"><i class="bi bi-book"></i></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= prp_h($b['judul']) ?></div>
                                    <div class="small text-muted">
                                        <span class="badge bg-light text-dark border me-1"><?= prp_h($b['kode_buku']) ?></span>
                                        <?= !empty($b['tahun_terbit']) ? 'Tahun ' . prp_h($b['tahun_terbit']) : '' ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="small fw-medium text-dark"><?= prp_h($b['pengarang'] ?: '-') ?></div>
                                    <div class="small text-muted"><?= prp_h($b['penerbit'] ?: '-') ?></div>
                                </td>
                                <td><span class="badge bg-light text-secondary border"><?= prp_h($b['lokasi_rak'] ?: '-') ?></span></td>
                                <td class="text-center">
                                    <span class="fw-bold <?= (int)$b['tersedia'] > 0 ? 'text-emerald' : 'text-danger' ?>"><?= (int)$b['tersedia'] ?></span>
                                    <span class="text-muted small">/ <?= (int)$b['stok'] ?></span>
                                </td>
                                <td class="text-center"><span class="badge rounded-pill <?= $badgeCls ?>"><?= ucfirst(prp_h($st)) ?></span></td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-light border me-1" title="Edit" onclick='prpApp.openModalBuku(<?= $jsonBuku ?>)'>
                                        <i class="bi bi-pencil-square text-primary"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light border" title="Hapus" onclick="prpApp.deleteBuku(<?= (int)$b['id_buku'] ?>, <?= htmlspecialchars(json_encode((string)$b['judul']), ENT_QUOTES, 'UTF-8') ?>)">
                                        <i class="bi bi-trash3 text-danger"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Modern Book Cards -->
                <div class="d-md-none d-flex flex-column gap-2" id="prpBukuCardList">
                    <?php foreach ($prp_buku_list as $b):
                        $coverFile = trim((string)($b['cover'] ?? ''));
                        $coverUrl  = ($coverFile !== '' && is_file(__DIR__ . '/../uploads/buku/' . basename($coverFile)))
                            ? 'uploads/buku/' . rawurlencode(basename($coverFile))
                            : '';
                        $st = strtolower((string)($b['status'] ?? 'tersedia'));
                        $badgeCls = $st === 'tersedia' ? 'bg-success-subtle text-success'
                            : ($st === 'dipinjam' ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger');
                        $searchKey = strtolower(($b['kode_buku'] ?? '') . ' ' . ($b['judul'] ?? '') . ' ' . ($b['pengarang'] ?? '') . ' ' . ($b['penerbit'] ?? '') . ' ' . ($b['lokasi_rak'] ?? ''));
                        $jsonBuku = htmlspecialchars(json_encode($b, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="prp-m-card prp-buku-item" data-search="<?= prp_h($searchKey) ?>" data-status="<?= prp_h($st) ?>">
                        <div class="d-flex gap-3">
                            <div class="flex-shrink-0">
                                <?php if ($coverUrl !== ''): ?>
                                    <img src="<?= prp_h($coverUrl) ?>" alt="Cover" class="prp-cover-thumb-lg">
                                <?php else: ?>
                                    <div class="prp-cover-placeholder-lg"><i class="bi bi-book"></i></div>
                                <?php endif; ?>
                            </div>
                            <div class="min-w-0 flex-grow-1">
                                <div class="d-flex align-items-start justify-content-between gap-2">
                                    <div class="fw-bold text-dark text-truncate"><?= prp_h($b['judul']) ?></div>
                                    <span class="badge rounded-pill <?= $badgeCls ?> flex-shrink-0"><?= ucfirst(prp_h($st)) ?></span>
                                </div>
                                <div class="small text-muted text-truncate mt-1"><?= prp_h($b['pengarang'] ?: 'Tanpa Pengarang') ?></div>
                                <div class="d-flex flex-wrap gap-1 mt-2">
                                    <span class="badge bg-light text-dark border"><?= prp_h($b['kode_buku']) ?></span>
                                    <span class="badge bg-light text-secondary border"><i class="bi bi-geo-alt me-1"></i><?= prp_h($b['lokasi_rak'] ?: '-') ?></span>
                                    <span class="badge bg-emerald-soft text-emerald">Sisa <?= (int)$b['tersedia'] ?>/<?= (int)$b['stok'] ?></span>
                                </div>
                                <div class="d-flex gap-2 mt-2 pt-2 border-top">
                                    <button type="button" class="btn btn-sm btn-light border flex-grow-1" onclick='prpApp.openModalBuku(<?= $jsonBuku ?>)'>
                                        <i class="bi bi-pencil-square text-primary me-1"></i>Edit
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light border text-danger" onclick="prpApp.deleteBuku(<?= (int)$b['id_buku'] ?>, <?= htmlspecialchars(json_encode((string)$b['judul']), ENT_QUOTES, 'UTF-8') ?>)">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

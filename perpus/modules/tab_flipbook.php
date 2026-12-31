<?php
/**
 * Modul Tab: e-Book / Flipbook Digital & Moderasi Kiriman Guru — Perpustakaan SPA
 */
?>
<div class="prp-tab-view" data-tab="flipbook" data-aktif="<?= (int)$prp_stat['sedang_dipinjam'] ?>" data-flip-pending="<?= (int)$prp_stat['flipbook_pending'] ?>">
    <div class="prp-card">
        <div class="prp-card-header d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-2">
            <div>
                <h5 class="mb-0 fw-bold"><i class="bi bi-book-half text-emerald me-2"></i>e-Book &amp; Flipbook Digital</h5>
                <small class="text-muted">
                    <?= count($prp_flipbook_list) ?> total flipbook &bull;
                    <strong class="<?= (int)$prp_stat['flipbook_pending'] > 0 ? 'text-danger' : 'text-success' ?>"><?= (int)$prp_stat['flipbook_pending'] ?> menunggu persetujuan</strong>
                </small>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <div class="input-group input-group-sm prp-search-group">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="prpSearchFlip" class="form-control border-start-0" placeholder="Cari judul, kategori, guru...">
                </div>
                <select id="prpFilterFlipStatus" class="form-select form-select-sm" style="width:auto;min-width:140px;">
                    <option value="">Semua Status</option>
                    <option value="pending">Pending (Approve)</option>
                    <option value="approved">Disetujui (Tayang)</option>
                    <option value="rejected">Ditolak</option>
                </select>
                <button type="button" class="btn btn-emerald btn-sm rounded-pill px-3 fw-semibold" onclick="prpApp.openModalFlipbook()">
                    <i class="bi bi-cloud-upload-fill me-1"></i>Upload Flipbook
                </button>
            </div>
        </div>

        <div class="prp-card-body">
            <?php if (empty($prp_flipbook_list)): ?>
                <div class="prp-empty">
                    <i class="bi bi-journal-richtext"></i>
                    <p class="mb-2">Belum ada Flipbook Digital. Guru atau Pustakawan dapat mengunggah PDF untuk dijadikan Flipbook 3D.</p>
                    <button type="button" class="btn btn-emerald btn-sm rounded-pill px-3" onclick="prpApp.openModalFlipbook()">+ Upload Flipbook Pertama</button>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($prp_flipbook_list as $fb):
                        $st = (string)($fb['status'] ?? 'pending');
                        $covFile = trim((string)($fb['cover'] ?? ''));
                        $covUrl  = ($covFile !== '' && is_file(__DIR__ . '/../uploads/flipbook_covers/' . basename($covFile)))
                            ? 'uploads/flipbook_covers/' . rawurlencode(basename($covFile))
                            : '';
                        $sKey = strtolower(($fb['judul'] ?? '') . ' ' . ($fb['kategori'] ?? '') . ' ' . ($fb['pengarang'] ?? '') . ' ' . ($fb['created_by_name'] ?? ''));
                        $badgeHtml = $st === 'approved'
                            ? '<span class="badge rounded-pill bg-success-subtle text-success"><i class="bi bi-check-circle-fill me-1"></i>Disetujui</span>'
                            : ($st === 'rejected'
                                ? '<span class="badge rounded-pill bg-danger-subtle text-danger"><i class="bi bi-x-circle-fill me-1"></i>Ditolak</span>'
                                : '<span class="badge rounded-pill bg-warning text-dark"><i class="bi bi-hourglass-split me-1"></i>Menunggu Approve</span>');
                    ?>
                    <div class="col-12 col-md-6 col-xl-4 prp-flip-item" data-search="<?= prp_h($sKey) ?>" data-status="<?= prp_h($st) ?>">
                        <div class="prp-m-card h-100 d-flex flex-column justify-content-between <?= $st === 'pending' ? 'border-warning' : '' ?>">
                            <div class="d-flex gap-3">
                                <div class="flex-shrink-0">
                                    <?php if ($covUrl !== ''): ?>
                                        <img src="<?= prp_h($covUrl) ?>" alt="Cover" class="prp-cover-thumb-lg">
                                    <?php else: ?>
                                        <div class="prp-cover-placeholder-lg"><i class="bi bi-file-earmark-pdf-fill"></i></div>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0 flex-grow-1">
                                    <div class="mb-1"><?= $badgeHtml ?></div>
                                    <div class="fw-bold text-dark text-truncate" title="<?= prp_h($fb['judul']) ?>"><?= prp_h($fb['judul']) ?></div>
                                    <div class="small text-muted text-truncate">
                                        <i class="bi bi-person-badge me-1"></i><?= prp_h($fb['created_by_name']) ?>
                                        <span class="badge bg-light text-secondary border ms-1"><?= ucfirst(prp_h($fb['created_by_role'])) ?></span>
                                    </div>
                                    <div class="d-flex flex-wrap gap-1 mt-2">
                                        <span class="badge bg-emerald-soft text-emerald"><?= prp_h($fb['kategori']) ?></span>
                                        <?php if ((int)$fb['jumlah_halaman'] > 0): ?>
                                            <span class="badge bg-light text-dark border"><?= (int)$fb['jumlah_halaman'] ?> hal</span>
                                        <?php endif; ?>
                                        <span class="badge bg-light text-secondary border"><i class="bi bi-eye me-1"></i><?= (int)$fb['views'] ?></span>
                                    </div>
                                    <?php if ($st === 'rejected' && !empty($fb['catatan_moderasi'])): ?>
                                        <div class="small text-danger mt-2 p-2 rounded-2 bg-danger-subtle">
                                            <strong>Catatan:</strong> <?= prp_h($fb['catatan_moderasi']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-2 mt-3 pt-2 border-top">
                                <a href="baca.php?id=<?= (int)$fb['id'] ?>" target="_blank" class="btn btn-sm btn-light border fw-semibold">
                                    <i class="bi bi-book-half text-emerald me-1"></i>Preview 3D
                                </a>
                                <?php if ($st !== 'approved'): ?>
                                    <button type="button" class="btn btn-sm btn-emerald fw-semibold flex-grow-1" onclick="prpApp.approveFlipbook(<?= (int)$fb['id'] ?>, <?= htmlspecialchars(json_encode((string)$fb['judul']), ENT_QUOTES, 'UTF-8') ?>)">
                                        <i class="bi bi-check2-circle me-1"></i>Approve
                                    </button>
                                <?php endif; ?>
                                <?php if ($st === 'pending'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="prpApp.rejectFlipbook(<?= (int)$fb['id'] ?>, <?= htmlspecialchars(json_encode((string)$fb['judul']), ENT_QUOTES, 'UTF-8') ?>)" title="Tolak">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                <?php endif; ?>
                                <button type="button" class="btn btn-sm btn-light border text-danger ms-auto" onclick="prpApp.deleteFlipbook(<?= (int)$fb['id'] ?>, <?= htmlspecialchars(json_encode((string)$fb['judul']), ENT_QUOTES, 'UTF-8') ?>)" title="Hapus">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

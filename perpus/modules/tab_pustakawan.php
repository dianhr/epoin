<?php
/**
 * Modul Tab: Kelola Petugas / Pustakawan (Khusus Admin Perpus) — Perpustakaan Digital SPA
 */
if (!$prp_is_admin) {
    echo '<div class="alert alert-warning rounded-4">Halaman ini khusus untuk Admin Perpustakaan.</div>';
    return;
}
?>
<div class="prp-tab-view" data-tab="pustakawan">
    <div class="prp-card">
        <div class="prp-card-header d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
            <div>
                <h5 class="mb-0 fw-bold"><i class="bi bi-people-fill text-indigo me-2"></i>Petugas Pustakawan</h5>
                <small class="text-muted"><?= count($prp_pustakawan_list) ?> akun petugas terdaftar</small>
            </div>
            <button type="button" class="btn btn-emerald btn-sm rounded-pill px-3 fw-semibold" onclick="prpApp.openModalPustakawan()">
                <i class="bi bi-person-plus-fill me-1"></i>Tambah Petugas
            </button>
        </div>

        <div class="prp-card-body">
            <?php if (empty($prp_pustakawan_list)): ?>
                <div class="prp-empty">
                    <i class="bi bi-people"></i>
                    <p class="mb-0">Belum ada petugas pustakawan.</p>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($prp_pustakawan_list as $pt):
                        $isMe = ((int)$pt['id_pustakawan'] === $prp_id_pustakawan);
                        $jsonPt = htmlspecialchars(json_encode($pt, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="prp-m-card h-100 d-flex flex-column justify-content-between">
                            <div class="d-flex align-items-center gap-3">
                                <div class="prp-avatar-circle flex-shrink-0">
                                    <?= prp_h(strtoupper(substr((string)$pt['nama'], 0, 1))) ?>
                                </div>
                                <div class="min-w-0 flex-grow-1">
                                    <div class="fw-bold text-dark text-truncate"><?= prp_h($pt['nama']) ?></div>
                                    <div class="small text-muted text-truncate">@<?= prp_h($pt['username']) ?></div>
                                    <span class="badge rounded-pill mt-1 <?= $pt['level'] === 'admin_perpus' ? 'bg-indigo-soft text-indigo' : 'bg-emerald-soft text-emerald' ?>">
                                        <?= $pt['level'] === 'admin_perpus' ? 'Admin Perpus' : 'Pustakawan' ?>
                                    </span>
                                </div>
                            </div>
                            <div class="d-flex gap-2 mt-3 pt-2 border-top">
                                <button type="button" class="btn btn-sm btn-light border flex-grow-1" onclick='prpApp.openModalPustakawan(<?= $jsonPt ?>)'>
                                    <i class="bi bi-pencil-square text-primary me-1"></i>Edit
                                </button>
                                <?php if (!$isMe): ?>
                                    <button type="button" class="btn btn-sm btn-light border text-danger" onclick="prpApp.deletePustakawan(<?= (int)$pt['id_pustakawan'] ?>, <?= htmlspecialchars(json_encode((string)$pt['nama']), ENT_QUOTES, 'UTF-8') ?>)">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

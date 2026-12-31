<?php
/**
 * Modul Tab: Riwayat Pencatatan Pelanggaran — Satgas Kedisiplinan SPA
 * Dilengkapi tabel desktop + card modern khusus HP
 */
?>
<div class="sg-tab-view" data-tab="riwayat"
     data-hari-ini="<?= (int)$kpi_hari_ini ?>"
     data-total="<?= (int)$kpi_total ?>"
     data-menunggu="<?= (int)$kpi_menunggu ?>"
     data-anggota="<?= (int)$kpi_anggota_aktif ?>">

    <div class="sg-card">
        <div class="sg-card-header d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
            <div>
                <h5 class="mb-0 fw-bold fs-6"><i class="bi bi-clipboard2-check text-success me-2"></i>Riwayat Pelanggaran Satgas</h5>
                <small class="text-muted"><?= count($riwayat_logs) ?> laporan terbaru<?= $kpi_menunggu > 0 ? ' • ' . $kpi_menunggu . ' menunggu verifikasi' : '' ?></small>
            </div>
            <div class="sg-filter-bar">
                <input type="date" id="filterLogTgl" class="form-control form-control-sm sg-filter-date">
                <select id="filterLogStatus" class="form-select form-select-sm sg-filter-select">
                    <option value="">Semua Status</option>
                    <option value="tercatat">Tercatat (Menunggu)</option>
                    <option value="terverifikasi">Terverifikasi</option>
                    <option value="dibatalkan">Dibatalkan</option>
                </select>
                <input type="search" id="filterLogCari" class="form-control form-control-sm sg-filter-search" placeholder="Cari siswa / pelanggaran...">
            </div>
        </div>

        <div class="sg-card-body">
            <?php if (empty($riwayat_logs)): ?>
                <div class="sg-empty">
                    <i class="bi bi-clipboard-check"></i>
                    <p class="mb-0">Belum ada pencatatan pelanggaran oleh Satgas.</p>
                </div>
            <?php else: ?>
                <!-- Desktop Table -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover align-middle sg-table mb-0">
                        <thead>
                            <tr>
                                <th>Tanggal &amp; Jam</th>
                                <th>Siswa Pelanggar</th>
                                <th>Pelanggaran &amp; Poin</th>
                                <th>Lokasi &amp; Kronologi</th>
                                <th>Bukti</th>
                                <th>Pencatat</th>
                                <th>Status</th>
                                <?php if ($is_manager): ?><th class="text-center">Aksi</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($riwayat_logs as $lg):
                                $st = (string)$lg['status_verifikasi'];
                                $stCls = $st === 'terverifikasi' ? 'bg-success-subtle text-success'
                                    : ($st === 'dibatalkan' ? 'bg-secondary-subtle text-secondary' : 'bg-warning-subtle text-warning-emphasis');
                                $sKey = strtolower(($lg['nama_pelanggar'] ?? '') . ' ' . ($lg['kelas_pelanggar'] ?? '') . ' ' . ($lg['keterangan'] ?? '') . ' ' . ($lg['lokasi'] ?? '') . ' ' . ($lg['nama_pencatat'] ?? ''));
                            ?>
                            <tr class="sg-log-item" data-tgl="<?= sg_h($lg['tanggal']) ?>" data-status="<?= sg_h($st) ?>" data-search="<?= sg_h($sKey) ?>">
                                <td class="text-nowrap small">
                                    <strong><?= date('d M Y', strtotime($lg['tanggal'])) ?></strong><br>
                                    <span class="text-muted"><?= !empty($lg['waktu']) ? substr($lg['waktu'], 0, 5) . ' WIB' : '-' ?></span>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= sg_h($lg['nama_pelanggar'] ?? '-') ?></div>
                                    <div class="small text-muted"><?= sg_h($lg['kelas_pelanggar'] ?? '-') ?></div>
                                </td>
                                <td>
                                    <div class="fw-medium text-dark"><?= sg_h($lg['keterangan']) ?></div>
                                    <span class="badge bg-danger rounded-pill">+<?= (int)$lg['poin'] ?> Poin</span>
                                </td>
                                <td class="small" style="max-width:220px;">
                                    <?php if (!empty($lg['lokasi'])): ?>
                                        <div><i class="bi bi-geo-alt text-danger me-1"></i><?= sg_h($lg['lokasi']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($lg['catatan_kejadian'])): ?>
                                        <div class="text-muted"><?= sg_h($lg['catatan_kejadian']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($lg['foto_bukti'])): ?>
                                        <img src="../../<?= sg_h($lg['foto_bukti']) ?>" class="sg-thumb" alt="Bukti"
                                             onclick="sgApp.previewBukti('../../<?= sg_h($lg['foto_bukti']) ?>', <?= htmlspecialchars(json_encode(($lg['nama_pelanggar'] ?? '') . ' — ' . $lg['keterangan']), ENT_QUOTES, 'UTF-8') ?>)">
                                    <?php else: ?>
                                        <span class="text-muted small">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?= sg_h($lg['nama_pencatat'] ?? '-') ?></td>
                                <td>
                                    <span class="badge rounded-pill <?= $stCls ?>"><?= ucfirst(sg_h($st)) ?></span>
                                    <?php if (!empty($lg['verifikasi_oleh'])): ?>
                                        <div class="text-muted" style="font-size:0.7rem;">oleh <?= sg_h($lg['verifikasi_oleh']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <?php if ($is_manager): ?>
                                <td class="text-center text-nowrap">
                                    <?php if ($st === 'dibatalkan'): ?>
                                        <span class="text-muted small">-</span>
                                    <?php else: ?>
                                        <?php if ($st !== 'terverifikasi'): ?>
                                            <button type="button" class="btn btn-sm btn-outline-success me-1" onclick="sgApp.verifikasiLog(<?= (int)$lg['id_log'] ?>, 'terverifikasi')" title="Verifikasi">
                                                <i class="bi bi-check-lg"></i>
                                            </button>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="sgApp.verifikasiLog(<?= (int)$lg['id_log'] ?>, 'dibatalkan')" title="Batalkan & Kembalikan Poin">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Modern Cards -->
                <div class="d-md-none d-flex flex-column gap-2">
                    <?php foreach ($riwayat_logs as $lg):
                        $st = (string)$lg['status_verifikasi'];
                        $stCls = $st === 'terverifikasi' ? 'bg-success-subtle text-success'
                            : ($st === 'dibatalkan' ? 'bg-secondary-subtle text-secondary' : 'bg-warning-subtle text-warning-emphasis');
                        $sKey = strtolower(($lg['nama_pelanggar'] ?? '') . ' ' . ($lg['kelas_pelanggar'] ?? '') . ' ' . ($lg['keterangan'] ?? '') . ' ' . ($lg['lokasi'] ?? '') . ' ' . ($lg['nama_pencatat'] ?? ''));
                    ?>
                    <div class="sg-m-card sg-log-item" data-tgl="<?= sg_h($lg['tanggal']) ?>" data-status="<?= sg_h($st) ?>" data-search="<?= sg_h($sKey) ?>">
                        <div class="d-flex align-items-start justify-content-between gap-2">
                            <div class="min-w-0 flex-grow-1">
                                <div class="fw-bold text-dark text-truncate"><?= sg_h($lg['nama_pelanggar'] ?? '-') ?></div>
                                <div class="small text-muted text-truncate">
                                    <?= sg_h($lg['kelas_pelanggar'] ?? '-') ?> &bull; <?= date('d M Y', strtotime($lg['tanggal'])) ?>
                                    <?= !empty($lg['waktu']) ? substr($lg['waktu'], 0, 5) : '' ?>
                                </div>
                            </div>
                            <span class="badge rounded-pill <?= $stCls ?> flex-shrink-0"><?= ucfirst(sg_h($st)) ?></span>
                        </div>

                        <div class="d-flex gap-2 mt-2 p-2 rounded-3 bg-light align-items-center">
                            <?php if (!empty($lg['foto_bukti'])): ?>
                                <img src="../../<?= sg_h($lg['foto_bukti']) ?>" class="sg-thumb flex-shrink-0" alt="Bukti"
                                     onclick="sgApp.previewBukti('../../<?= sg_h($lg['foto_bukti']) ?>', <?= htmlspecialchars(json_encode(($lg['nama_pelanggar'] ?? '') . ' — ' . $lg['keterangan']), ENT_QUOTES, 'UTF-8') ?>)">
                            <?php endif; ?>
                            <div class="min-w-0 flex-grow-1 small">
                                <div class="fw-semibold text-dark"><?= sg_h($lg['keterangan']) ?></div>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    <span class="badge bg-danger rounded-pill">+<?= (int)$lg['poin'] ?> Poin</span>
                                    <?php if (!empty($lg['lokasi'])): ?>
                                        <span class="badge bg-white text-secondary border"><i class="bi bi-geo-alt text-danger me-1"></i><?= sg_h($lg['lokasi']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="small text-muted mt-2">
                            <i class="bi bi-person-badge me-1"></i>Pencatat: <?= sg_h($lg['nama_pencatat'] ?? '-') ?>
                        </div>

                        <?php if ($is_manager && $st !== 'dibatalkan'): ?>
                        <div class="d-flex gap-2 mt-2 pt-2 border-top">
                            <?php if ($st !== 'terverifikasi'): ?>
                                <button type="button" class="btn btn-sm btn-emerald flex-grow-1 rounded-pill fw-semibold" onclick="sgApp.verifikasiLog(<?= (int)$lg['id_log'] ?>, 'terverifikasi')">
                                    <i class="bi bi-check2-circle me-1"></i>Verifikasi
                                </button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3" onclick="sgApp.verifikasiLog(<?= (int)$lg['id_log'] ?>, 'dibatalkan')">
                                <i class="bi bi-x-circle me-1"></i>Batalkan
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

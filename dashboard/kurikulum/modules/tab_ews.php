<?php
/**
 * Modul Tab SPA: Deteksi Dini Presensi & Potensi Siswa Bermasalah (EWS / ML)
 * Untuk Dashboard Bidang Kurikulum — menggunakan engine includes/bk_ews_ml_helper.php.
 * Kompatibel PHP 7.4 & PHP 8.1+.
 */
$ews_sum    = $ews_result['summary'] ?? [];
$ews_items  = $ews_result['items'] ?? [];
$ews_kelas  = $daftar_kelas_ews ?? [];
$ews_model  = $ews_sum['model_info'] ?? [];
$is_trained = (($ews_model['mode'] ?? '') === 'trained');
?>
<div class="d-flex flex-column gap-3" id="krEwsWrap">
    <!-- Header Info EWS -->
    <div class="card border-0 shadow-sm rounded-4" style="background: linear-gradient(135deg, #f0fdf9 0%, #ffffff 55%, #fffbeb 100%); border: 1px solid #bbf7d0 !important;">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="d-flex align-items-center gap-2">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-3 text-white" style="width:36px;height:36px;background:linear-gradient(135deg,#064e3b,#0f766e);">
                        <i class="bi bi-cpu-fill"></i>
                    </span>
                    <div>
                        <h5 class="mb-0 fw-bold text-dark">Deteksi Dini Presensi &amp; Potensi Siswa (ML / EWS)</h5>
                        <div class="small text-muted">Hybrid Logistic Risk Scoring + Statistical Anomaly Detection (Z-Score &amp; Time-Series Trend)</div>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <span class="badge <?= $is_trained ? 'bg-success text-white' : 'bg-warning-subtle text-warning-emphasis border' ?> rounded-pill px-3 py-2 small">
                        <i class="bi <?= $is_trained ? 'bi-patch-check-fill' : 'bi-sliders' ?> me-1"></i><?= htmlspecialchars((string)($ews_model['label'] ?? 'Mode Baseline')) ?>
                    </span>
                    <button type="button" class="btn btn-sm btn-success rounded-pill px-3" onclick="if(typeof window.loadKrTab==='function') window.loadKrTab('ews', true); else window.location.reload();">
                        <i class="bi bi-arrow-clockwise me-1"></i>Analisis Ulang
                    </button>
                </div>
            </div>

            <!-- 4 KPI EWS (sesuai key aktual bk_ews_analyze) -->
            <div class="row g-2">
                <div class="col-6 col-md-3">
                    <div class="bg-white border border-danger-subtle rounded-3 p-3 h-100">
                        <div class="small text-danger fw-bold text-uppercase" style="font-size:0.7rem;">Risiko Tinggi (Kritis)</div>
                        <div class="fs-4 fw-bold text-danger mt-1"><?= number_format((int)($ews_sum['risiko_tinggi'] ?? 0)) ?></div>
                        <div class="small text-muted">Skor ML &ge; 70%</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="bg-white border border-warning-subtle rounded-3 p-3 h-100">
                        <div class="small text-warning-emphasis fw-bold text-uppercase" style="font-size:0.7rem;">Waspada (EWS)</div>
                        <div class="fs-4 fw-bold text-warning mt-1"><?= number_format((int)($ews_sum['risiko_sedang'] ?? 0)) ?></div>
                        <div class="small text-muted">Skor ML 40% &ndash; 69%</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="bg-white border border-primary-subtle rounded-3 p-3 h-100">
                        <div class="small text-primary fw-bold text-uppercase" style="font-size:0.7rem;">Anomali Statistik</div>
                        <div class="fs-4 fw-bold text-primary mt-1"><?= number_format((int)($ews_sum['anomali_count'] ?? 0)) ?></div>
                        <div class="small text-muted">Z-Score &ge; +1.5&sigma;</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="bg-white border rounded-3 p-3 h-100">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Total Dianalisis</div>
                        <div class="fs-4 fw-bold text-success mt-1"><?= number_format((int)($ews_sum['total_dianalisis'] ?? 0)) ?></div>
                        <div class="small text-muted"><?= count($ews_items) ?> siswa masuk radar EWS</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabel Siswa Terdeteksi EWS -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-header bg-light py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="fw-bold text-dark">
                <i class="bi bi-exclamation-diamond-fill text-danger me-1"></i> Daftar Siswa Terdeteksi Risiko Kehadiran / Pelanggaran (<?= count($ews_items) ?>)
            </div>
            <div class="d-flex flex-wrap gap-2">
                <select id="krEwsLevel" class="form-select form-select-sm" style="width:auto;" onchange="krFilterEws()">
                    <option value="">Semua Tingkat Risiko</option>
                    <option value="tinggi">Risiko Tinggi (&ge;70%)</option>
                    <option value="sedang">Waspada / EWS (40&ndash;69%)</option>
                    <option value="rendah">Pantau Ringan (20&ndash;39%)</option>
                </select>
                <select id="krEwsKelas" class="form-select form-select-sm" style="width:auto;" onchange="krFilterEws()">
                    <option value="">Semua Kelas</option>
                    <?php foreach ($ews_kelas as $kl): ?>
                        <option value="<?= htmlspecialchars((string)$kl['nama_kelas']) ?>"><?= htmlspecialchars((string)$kl['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="search" id="krEwsCari" class="form-control form-control-sm" style="width:210px;" placeholder="Cari nama / NIS / alasan..." oninput="krFilterEws()">
            </div>
        </div>

        <?php if (empty($ews_items)): ?>
            <div class="p-5 text-center text-muted">
                <i class="bi bi-shield-check text-success fs-1 d-block mb-2"></i>
                Tidak ada siswa terdeteksi pada ambang risiko EWS saat ini.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="krEwsTable">
                    <thead class="table-light small text-uppercase text-muted">
                        <tr>
                            <th style="width:140px;">Skor Risiko ML</th>
                            <th>Siswa, Kelas &amp; Walas</th>
                            <th>Indikator Alfa &amp; Poin</th>
                            <th>Faktor Penyebab (Explainable ML)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ews_items as $it):
                            $lvl = (string)($it['level'] ?? 'rendah');
                            $barCls = ($lvl === 'tinggi') ? 'bg-danger' : (($lvl === 'sedang') ? 'bg-warning' : 'bg-info');
                            $badgeCls = ($lvl === 'tinggi') ? 'bg-danger text-white' : (($lvl === 'sedang') ? 'bg-warning text-dark' : 'bg-info-subtle text-info-emphasis');
                            $reasons = isset($it['reasons']) && is_array($it['reasons']) ? $it['reasons'] : [];
                        ?>
                        <tr data-level="<?= htmlspecialchars($lvl) ?>" data-kelas="<?= htmlspecialchars((string)($it['nama_kelas'] ?? '')) ?>">
                            <td>
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <span class="fw-bold fs-6 text-dark"><?= (int)($it['risk_score'] ?? 0) ?>%</span>
                                    <span class="badge rounded-pill <?= $badgeCls ?>" style="font-size:0.68rem;"><?= htmlspecialchars((string)($it['level_label'] ?? ucfirst($lvl))) ?></span>
                                </div>
                                <div class="progress rounded-pill mb-1" style="height:6px;background:#e2e8f0;">
                                    <div class="progress-bar <?= $barCls ?> rounded-pill" style="width:<?= (int)($it['risk_score'] ?? 0) ?>%;"></div>
                                </div>
                                <?php if (!empty($it['is_anomaly'])): ?>
                                    <span class="badge bg-dark-subtle text-dark" style="font-size:0.65rem;">
                                        <i class="bi bi-activity text-danger me-1"></i>Z = +<?= number_format((float)($it['max_z'] ?? 0), 1) ?>&sigma;
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-bold small text-dark"><?= htmlspecialchars((string)($it['nama_siswa'] ?? '-')) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;">
                                    <?= htmlspecialchars((string)($it['nama_kelas'] ?? '-')) ?>
                                    <?php if (!empty($it['nis']) && $it['nis'] !== '-'): ?> &bull; NIS: <?= htmlspecialchars((string)$it['nis']) ?><?php endif; ?>
                                </div>
                                <?php if (!empty($it['nama_walas'])): ?>
                                    <div class="text-muted" style="font-size:0.73rem;">Walas: <strong><?= htmlspecialchars((string)$it['nama_walas']) ?></strong></div>
                                <?php endif; ?>
                            </td>
                            <td class="small text-nowrap">
                                <div>
                                    <span class="text-muted">Alfa 14h / Total:</span>
                                    <strong class="<?= (int)($it['alfa_14d'] ?? 0) >= 2 ? 'text-danger' : 'text-dark' ?>"><?= (int)($it['alfa_14d'] ?? 0) ?></strong> / <?= (int)($it['alfa_total'] ?? 0) ?>
                                    <?php if ((int)($it['max_alfa_streak'] ?? 0) >= 2): ?>
                                        <span class="badge bg-danger-subtle text-danger ms-1">Streak <?= (int)$it['max_alfa_streak'] ?>h</span>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <span class="text-muted">Poin 30h / Total:</span>
                                    <strong class="<?= (int)($it['poin_total'] ?? 0) >= 20 ? 'text-danger' : 'text-dark' ?>">+<?= (int)($it['poin_30d'] ?? 0) ?></strong> / <?= (int)($it['poin_total'] ?? 0) ?>
                                </div>
                                <?php if ((int)($it['kasus_aktif'] ?? 0) > 0): ?>
                                    <div class="text-warning-emphasis fw-semibold" style="font-size:0.74rem;"><i class="bi bi-folder-symlink me-1"></i><?= (int)$it['kasus_aktif'] ?> kasus BK aktif</div>
                                <?php endif; ?>
                            </td>
                            <td class="small" style="max-width:360px;">
                                <?php if (!empty($reasons)): ?>
                                    <ul class="mb-1 ps-3 text-secondary">
                                        <?php foreach (array_slice($reasons, 0, 3) as $rs): ?>
                                            <li><?= htmlspecialchars((string)$rs) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                                <?php if (!empty($it['rekomendasi'])): ?>
                                    <div class="text-success fw-semibold" style="font-size:0.76rem;"><i class="bi bi-lightbulb-fill text-warning me-1"></i><?= htmlspecialchars((string)$it['rekomendasi']) ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

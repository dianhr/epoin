<?php
/**
 * Modul Tab SPA: Deteksi Dini Potensi Siswa Bermasalah (Early Warning System / ML)
 * Menggunakan Hybrid Logistic Risk Scoring + Statistical Anomaly Detection (Z-Score & Time-Series Trend)
 */
$ews_sum   = $ews_result['summary'] ?? [];
$ews_items = $ews_result['items'] ?? [];
$ews_kelas = $daftar_kelas_ews ?? [];
$ews_model = $ews_sum['model_info'] ?? [];
$is_trained = (($ews_model['mode'] ?? '') === 'trained');
$ews_met   = $ews_model['metrics'] ?? [];
?>
<div class="d-flex flex-column gap-3">
    <!-- PANEL DESKRIPSI POLA & METODE SISTEM EWS -->
    <div class="bk-panel border-success-subtle" style="background: linear-gradient(135deg, #f0fdf9 0%, #ffffff 55%, #fffbeb 100%);">
        <div class="bk-panel-head" style="background: transparent;">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="d-inline-flex align-items-center justify-content-center rounded-3 text-white" style="width:34px;height:34px;background:linear-gradient(135deg,#065f46,#0f766e);">
                    <i class="bi bi-cpu-fill"></i>
                </span>
                <div>
                    <h5 class="mb-0">Sistem Deteksi Dini (Early Warning System &mdash; ML)</h5>
                    <div class="small text-muted">
                        Metode: <strong>Hybrid Logistic Risk Scoring + Statistical Anomaly Detection (Z-Score &amp; Time-Series Trend)</strong>
                    </div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge <?= $is_trained ? 'bg-success text-white' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' ?> rounded-pill px-3 py-2 small">
                    <i class="bi <?= $is_trained ? 'bi-patch-check-fill' : 'bi-sliders' ?> me-1"></i><?= htmlspecialchars((string)($ews_model['label'] ?? 'Mode Baseline')) ?>
                </span>
                <button type="button" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3" onclick="trainBkEwsModel(this)" title="Latih bobot Logistic Regression dari data historis sekolah">
                    <i class="bi bi-lightning-charge-fill me-1"></i>Latih Ulang Model
                </button>
                <button type="button" class="btn btn-sm btn-success rounded-pill px-3" onclick="loadBkTab('ews', true)">
                    <i class="bi bi-arrow-clockwise me-1"></i>Analisis Ulang
                </button>
            </div>
        </div>
        <div class="px-4 pb-4 pt-1">
            <p class="small text-secondary mb-3">
                Sistem EWS ini memprediksi <strong>potensi siswa yang mengarah bermasalah pada poin maupun kehadiran sebelum terlambat</strong> dengan menggabungkan tiga lapisan analisis otomatis secara real-time dari data <code>absensi</code>, <code>poin</code>, dan <code>konseling</code>:
            </p>
            <div class="row g-2 mb-3">
                <div class="col-md-4">
                    <div class="bg-white border rounded-3 p-3 h-100">
                        <div class="fw-bold small text-success mb-1"><i class="bi bi-graph-up-arrow me-1"></i>1. Time-Series Trend &amp; Streak</div>
                        <div class="text-muted" style="font-size:0.78rem;">
                            Membandingkan laju Alfa <strong>14 hari terakhir vs 30 hari sebelumnya</strong> (slope) serta mendeteksi pola <strong>Alfa beruntun (&ge;2 hari)</strong> dan kecepatan pertambahan poin 30 hari terakhir.
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="bg-white border rounded-3 p-3 h-100">
                        <div class="fw-bold small text-primary mb-1"><i class="bi bi-activity me-1"></i>2. Statistical Anomaly (Z-Score)</div>
                        <div class="text-muted" style="font-size:0.78rem;">
                            Mengukur penyimpangan poin &amp; ketidakhadiran siswa terhadap rata-rata populasi sekolah (&mu; &amp; &sigma;). Siswa dengan <strong>Z-Score &ge; +1.5&sigma;</strong> ditandai otomatis sebagai <em>anomali perilaku</em>.
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="bg-white border rounded-3 p-3 h-100">
                        <div class="fw-bold small text-warning-emphasis mb-1"><i class="bi bi-sliders2-vertical me-1"></i>3. Hybrid Logistic Risk Scoring</div>
                        <div class="text-muted" style="font-size:0.78rem;">
                            Menggabungkan seluruh fitur berbobot ke dalam fungsi probabilitas <strong>Sigmoid (0&ndash;100%)</strong> untuk mengelompokkan prioritas:
                            <span class="badge bg-danger-subtle text-danger">Tinggi &ge;70%</span>
                            <span class="badge bg-warning-subtle text-warning-emphasis">Waspada 40&ndash;69%</span>
                            <span class="badge bg-info-subtle text-info-emphasis">Pantau 20&ndash;39%</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3 small text-muted bg-white border rounded-3 px-3 py-2">
                <span><i class="bi bi-bar-chart-steps text-success me-1"></i>Baseline Populasi:</span>
                <span>Rata-rata Alfa: <strong><?= number_format((float)($ews_sum['mean_alfa'] ?? 0), 2) ?></strong> (&sigma; = <?= number_format((float)($ews_sum['std_alfa'] ?? 0), 2) ?>)</span>
                <span>&bull;</span>
                <span>Rata-rata Poin: <strong><?= number_format((float)($ews_sum['mean_poin'] ?? 0), 2) ?></strong> (&sigma; = <?= number_format((float)($ews_sum['std_poin'] ?? 0), 2) ?>)</span>
                <span>&bull;</span>
                <span>Status Aman (&lt;20%): <strong class="text-success"><?= number_format((int)($ews_sum['aman'] ?? 0)) ?> siswa</strong></span>
            </div>
            <?php if ($is_trained): ?>
            <div class="d-flex flex-wrap align-items-center gap-3 small bg-success-subtle text-success-emphasis border border-success-subtle rounded-3 px-3 py-2 mt-2">
                <span><i class="bi bi-cpu-fill me-1"></i><strong>Model Terlatih Aktif:</strong></span>
                <span>Akurasi: <strong><?= number_format((float)($ews_met['accuracy'] ?? 0), 1) ?>%</strong></span>
                <span>&bull; Precision: <strong><?= number_format((float)($ews_met['precision'] ?? 0), 1) ?>%</strong></span>
                <span>&bull; Recall: <strong><?= number_format((float)($ews_met['recall'] ?? 0), 1) ?>%</strong></span>
                <span>&bull; F1-Score: <strong><?= number_format((float)($ews_met['f1_score'] ?? 0), 1) ?>%</strong></span>
                <span>&bull; Data Latih: <strong><?= number_format((int)($ews_model['sample_total'] ?? 0)) ?> siswa</strong> (<?= (int)($ews_model['sample_pos'] ?? 0) ?> kasus)</span>
                <span>&bull; Dilatih: <strong><?= htmlspecialchars((string)($ews_model['trained_at'] ?? '-')) ?></strong></span>
                <span>&bull; Auto-Update: <strong>Setiap Minggu</strong> (berikutnya <?= htmlspecialchars((string)($ews_model['next_auto_train'] ?? '-')) ?>)</span>
            </div>
            <?php else: ?>
            <div class="small text-warning-emphasis bg-warning-subtle border border-warning-subtle rounded-3 px-3 py-2 mt-2">
                <i class="bi bi-info-circle-fill me-1"></i>Saat ini EWS berjalan dengan <strong>bobot baseline</strong>. Klik <strong>Latih Ulang Model</strong> di kanan atas agar sistem mempelajari bobot otomatis dari data historis sekolah.
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 4 KPI RINGKASAN EWS -->
    <div class="row g-3">
        <div class="col-6 col-lg-3">
            <div class="bk-kpi kpi-danger d-flex align-items-center justify-content-between gap-2">
                <div>
                    <div class="bk-kpi-label">Risiko Tinggi (Kritis)</div>
                    <div class="bk-kpi-val text-danger"><?= number_format((int)($ews_sum['risiko_tinggi'] ?? 0)) ?></div>
                    <div class="bk-kpi-sub">Skor ML &ge; 70%</div>
                </div>
                <div class="bk-kpi-icon" style="background:#fee2e2;color:#b91c1c;"><i class="bi bi-exclamation-triangle-fill"></i></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="bk-kpi kpi-gold d-flex align-items-center justify-content-between gap-2">
                <div>
                    <div class="bk-kpi-label">Waspada (EWS)</div>
                    <div class="bk-kpi-val text-warning"><?= number_format((int)($ews_sum['risiko_sedang'] ?? 0)) ?></div>
                    <div class="bk-kpi-sub">Skor ML 40% &ndash; 69%</div>
                </div>
                <div class="bk-kpi-icon" style="background:#fef3c7;color:#d97706;"><i class="bi bi-shield-exclamation"></i></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="bk-kpi kpi-teal d-flex align-items-center justify-content-between gap-2">
                <div>
                    <div class="bk-kpi-label">Anomali Statistik</div>
                    <div class="bk-kpi-val text-info"><?= number_format((int)($ews_sum['anomali_count'] ?? 0)) ?></div>
                    <div class="bk-kpi-sub">Z-Score &ge; +1.5&sigma;</div>
                </div>
                <div class="bk-kpi-icon" style="background:#e0f2fe;color:#0284c7;"><i class="bi bi-activity"></i></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="bk-kpi d-flex align-items-center justify-content-between gap-2">
                <div>
                    <div class="bk-kpi-label">Total Dianalisis</div>
                    <div class="bk-kpi-val text-dark"><?= number_format((int)($ews_sum['total_dianalisis'] ?? 0)) ?></div>
                    <div class="bk-kpi-sub"><?= count($ews_items) ?> siswa masuk radar EWS</div>
                </div>
                <div class="bk-kpi-icon" style="background:#e6f6f0;color:#065f46;"><i class="bi bi-people-fill"></i></div>
            </div>
        </div>
    </div>

    <!-- GRAFIK RESUME MINGGUAN EWS (8 MINGGU TERAKHIR) -->
    <?php
    $ews_weekly = isset($ews_weekly_history) && is_array($ews_weekly_history) ? $ews_weekly_history : [];
    $latestWeek = !empty($ews_weekly) ? $ews_weekly[count($ews_weekly) - 1] : null;
    $fmtWow = static function ($d): string {
        if ($d === null) return 'Minggu pertama';
        if ($d > 0) return '+' . $d . ' vs minggu lalu';
        if ($d < 0) return $d . ' vs minggu lalu';
        return 'Tetap vs minggu lalu';
    };
    $wowCls = static function ($d): string {
        if ($d === null || $d === 0) return 'bg-secondary-subtle text-secondary';
        return $d > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success';
    };
    ?>
    <div class="bk-panel">
        <div class="bk-panel-head">
            <div>
                <h5 class="mb-0"><i class="bi bi-graph-up-arrow text-success me-1"></i>Grafik Resume Mingguan EWS (8 Minggu Terakhir)</h5>
                <small class="text-muted">Perkembangan mingguan jumlah siswa <strong>Risiko Tinggi (&ge;70%)</strong>, <strong>Waspada (40&ndash;69%)</strong>, dan <strong>Anomali Statistik (Z &ge; +1.5&sigma;)</strong>.</small>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($latestWeek): ?>
                    <span class="badge rounded-pill <?= $wowCls($latestWeek['delta_tinggi']) ?>">
                        Kritis: <?= htmlspecialchars($fmtWow($latestWeek['delta_tinggi'])) ?>
                    </span>
                    <span class="badge rounded-pill <?= $wowCls($latestWeek['delta_sedang']) ?>">
                        Waspada: <?= htmlspecialchars($fmtWow($latestWeek['delta_sedang'])) ?>
                    </span>
                    <span class="badge rounded-pill <?= $wowCls($latestWeek['delta_anomali']) ?>">
                        Anomali: <?= htmlspecialchars($fmtWow($latestWeek['delta_anomali'])) ?>
                    </span>
                <?php endif; ?>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#bkEwsWeeklyTableWrap" aria-expanded="false">
                    <i class="bi bi-table me-1"></i>Rincian Tabel
                </button>
            </div>
        </div>
        <div class="p-3 p-md-4">
            <div style="position:relative; height:290px; width:100%;">
                <canvas id="bkEwsWeeklyChart"></canvas>
            </div>
            <div class="collapse mt-3" id="bkEwsWeeklyTableWrap">
                <div class="table-responsive">
                    <table class="table table-sm table-bordered table-hover align-middle mb-0 text-center small">
                        <thead class="table-light">
                            <tr>
                                <th class="text-start">Minggu (Rentang Tanggal)</th>
                                <th class="text-danger">Risiko Tinggi (&ge;70%)</th>
                                <th class="text-warning-emphasis">Waspada (40&ndash;69%)</th>
                                <th class="text-primary">Anomali Statistik</th>
                                <th>Total Dianalisis</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ews_weekly as $wk): ?>
                            <tr class="<?= !empty($wk['is_current']) ? 'table-success fw-semibold' : '' ?>">
                                <td class="text-start">
                                    <?= htmlspecialchars((string)$wk['label']) ?>
                                    <?php if (!empty($wk['is_current'])): ?>
                                        <span class="badge bg-success ms-1" style="font-size:0.65rem;">Minggu Ini</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-danger fw-bold"><?= number_format((int)$wk['risiko_tinggi']) ?></td>
                                <td class="text-warning-emphasis fw-bold"><?= number_format((int)$wk['risiko_sedang']) ?></td>
                                <td class="text-primary fw-bold"><?= number_format((int)$wk['anomali_count']) ?></td>
                                <td><?= number_format((int)$wk['total_dianalisis']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <script type="application/json" id="bkEwsWeeklyPayload"><?= json_encode($ews_weekly, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
        </div>
    </div>

    <!-- FILTER & TABEL HASIL DETEKSI DINI ML -->
    <div class="bk-panel">
        <div class="bk-panel-head">
            <div>
                <h5 class="mb-0"><i class="bi bi-radar text-danger me-1"></i>Daftar Siswa Terdeteksi Berpotensi Bermasalah</h5>
                <small class="text-muted">Diurutkan dari probabilitas risiko ML tertinggi beserta alasan deteksi (Explainable AI).</small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <select id="ewsPerPage" class="form-select form-select-sm rounded-pill px-3" style="width:auto;" title="Jumlah baris per halaman">
                    <option value="10" selected>10 / hal</option>
                    <option value="20">20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="0">Semua</option>
                </select>
                <span class="badge bg-light text-dark border rounded-pill px-3 py-2" id="ewsVisibleCount"><?= count($ews_items) ?> siswa ditampilkan</span>
            </div>
        </div>

        <div class="p-3 border-bottom bg-light">
            <div class="row g-2">
                <div class="col-md-3">
                    <select id="ewsFilterLevel" class="form-select form-select-sm rounded-3">
                        <option value="">Semua Tingkat Risiko</option>
                        <option value="tinggi">Risiko Tinggi (&ge;70%)</option>
                        <option value="sedang">Waspada / EWS (40&ndash;69%)</option>
                        <option value="rendah">Pantau Ringan (20&ndash;39%)</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <select id="ewsFilterFokus" class="form-select form-select-sm rounded-3">
                        <option value="">Semua Fokus Masalah</option>
                        <option value="kehadiran">Fokus Kehadiran</option>
                        <option value="poin">Fokus Poin Pelanggaran</option>
                        <option value="kombinasi">Kombinasi Poin &amp; Kehadiran</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <select id="ewsFilterKelas" class="form-select form-select-sm rounded-3">
                        <option value="">Semua Kelas</option>
                        <?php foreach ($ews_kelas as $kl): ?>
                            <option value="<?= (int)$kl['id_kelas'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <input type="search" id="ewsSearchInput" class="form-control form-control-sm rounded-pill px-3" placeholder="Cari nama / NIS / alasan...">
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table bk-table mb-0" id="tabelBkEws">
                <thead>
                    <tr>
                        <th style="width:130px;">Skor Risiko ML</th>
                        <th>Siswa &amp; Kelas</th>
                        <th>Indikator Poin &amp; Hadir</th>
                        <th>Faktor Penyebab (Explainable ML) &amp; Rekomendasi</th>
                        <th class="text-center">Aksi Cepat BK</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($ews_items)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-5">
                                <i class="bi bi-shield-check fs-2 text-success d-block mb-2"></i>
                                Tidak ada siswa yang masuk kategori peringatan dini saat ini.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($ews_items as $it):
                            $lvl = $it['level'];
                            $barCls = ($lvl === 'tinggi') ? 'bg-danger' : (($lvl === 'sedang') ? 'bg-warning' : 'bg-info');
                            $badgeCls = ($lvl === 'tinggi') ? 'bg-danger text-white' : (($lvl === 'sedang') ? 'bg-warning text-dark' : 'bg-info-subtle text-info-emphasis');
                            $fokusBadge = ($it['fokus'] === 'kombinasi')
                                ? 'bg-danger-subtle text-danger'
                                : (($it['fokus'] === 'kehadiran') ? 'bg-primary-subtle text-primary' : 'bg-warning-subtle text-warning-emphasis');
                        ?>
                        <tr data-level="<?= htmlspecialchars($lvl) ?>"
                            data-fokus="<?= htmlspecialchars($it['fokus']) ?>"
                            data-kelas="<?= (int)$it['id_kelas'] ?>">
                            <td>
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <span class="fw-bold fs-6 text-dark"><?= (int)$it['risk_score'] ?>%</span>
                                    <span class="badge rounded-pill <?= $badgeCls ?>" style="font-size:0.68rem;"><?= htmlspecialchars($it['level_label']) ?></span>
                                </div>
                                <div class="progress rounded-pill mb-1" style="height:7px;background:#e2e8f0;">
                                    <div class="progress-bar <?= $barCls ?> rounded-pill" style="width:<?= (int)$it['risk_score'] ?>%;"></div>
                                </div>
                                <?php if (!empty($it['is_anomaly'])): ?>
                                    <span class="badge bg-dark-subtle text-dark" style="font-size:0.65rem;" title="Anomali Statistik Z-Score">
                                        <i class="bi bi-activity text-danger me-1"></i>Z = +<?= number_format((float)$it['max_z'], 1) ?>&sigma;
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($it['nama_siswa']) ?></div>
                                <div class="small text-muted">
                                    <?= htmlspecialchars($it['nama_kelas']) ?>
                                    <?php if ($it['nis'] !== '-'): ?> &bull; NIS <?= htmlspecialchars($it['nis']) ?><?php endif; ?>
                                </div>
                                <div class="mt-1">
                                    <span class="badge <?= $fokusBadge ?> rounded-pill" style="font-size:0.68rem;"><?= htmlspecialchars($it['fokus_label']) ?></span>
                                </div>
                            </td>
                            <td class="small text-nowrap">
                                <div>
                                    <span class="text-muted">Alfa 14h / Total:</span>
                                    <strong class="<?= $it['alfa_14d'] >= 2 ? 'text-danger' : 'text-dark' ?>"><?= (int)$it['alfa_14d'] ?></strong> / <?= (int)$it['alfa_total'] ?>
                                    <?php if ((int)$it['max_alfa_streak'] >= 2): ?>
                                        <span class="badge bg-danger-subtle text-danger ms-1">Streak <?= (int)$it['max_alfa_streak'] ?>h</span>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <span class="text-muted">Poin 30h / Total:</span>
                                    <strong class="<?= $it['poin_total'] >= 20 ? 'text-danger' : 'text-dark' ?>">+<?= (int)$it['poin_30d'] ?></strong> / <?= (int)$it['poin_total'] ?>
                                </div>
                                <?php if ((int)$it['kasus_aktif'] > 0): ?>
                                    <div class="text-warning-emphasis fw-semibold"><i class="bi bi-folder-symlink me-1"></i><?= (int)$it['kasus_aktif'] ?> kasus aktif</div>
                                <?php endif; ?>
                            </td>
                            <td style="min-width:260px;">
                                <div class="d-flex flex-wrap gap-1 mb-1">
                                    <?php foreach ($it['reasons'] as $rsn): ?>
                                        <span class="badge bg-light text-dark border fw-normal" style="font-size:0.72rem;">
                                            <i class="bi bi-dot text-danger"></i><?= htmlspecialchars($rsn) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                                <div class="small text-success fw-semibold">
                                    <i class="bi bi-lightbulb-fill text-warning me-1"></i><?= htmlspecialchars($it['rekomendasi']) ?>
                                </div>
                            </td>
                            <td class="text-center text-nowrap">
                                <div class="d-flex flex-column gap-1 align-items-center">
                                    <a href="biodata_siswa.php?id_siswa=<?= (int)$it['id_siswa'] ?>" class="btn btn-sm btn-outline-success rounded-pill px-3 w-100" title="Buka Detail Biodata Siswa">
                                        <i class="bi bi-person-vcard me-1"></i>Detail Siswa
                                    </a>
                                    <div class="d-flex gap-1 w-100">
                                        <a href="input_catatan.php" class="btn btn-sm btn-outline-primary rounded-pill flex-fill px-2" title="Catat Konseling">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        <a href="home_visit.php" class="btn btn-sm btn-outline-warning rounded-pill flex-fill px-2" title="Jadwalkan Home Visit">
                                            <i class="bi bi-house-heart"></i>
                                        </a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="px-3 py-2 border-top bg-light d-flex flex-wrap justify-content-between align-items-center gap-2" id="ewsPaginationBar">
            <div class="small text-muted" id="ewsPageInfo"></div>
            <div class="d-flex align-items-center gap-1 flex-wrap" id="ewsPageBtns"></div>
        </div>
    </div>
</div>

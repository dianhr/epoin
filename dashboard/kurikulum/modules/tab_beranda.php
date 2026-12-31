            <!-- BAR AKSI CETAK RESUME 3 GRAFIK BERANDA -->
            <?php
            $krBulanIndo = [
                1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
            ];
            $krPrintMetaPayload = [
                'ta_guru'       => (string)($kr_guru_monthly['selected_ta'] ?? $tahun_aktif ?? ''),
                'avg_agregat'   => (float)($kr_guru_monthly['avg_agregat'] ?? 0),
                'trend_label'   => (string)($kr_guru_monthly['trend_label'] ?? '-'),
                'abs_label'     => (string)($br_abs_label ?? ''),
                'top5_kelas'    => array_map(function ($k) {
                    return [
                        'nama_kelas' => (string)($k['nama_kelas'] ?? '-'),
                        'nama_walas' => (string)($k['nama_walas'] ?? '-'),
                        'jml_hari'   => (int)($k['jml_hari'] ?? 0),
                    ];
                }, $br_abs_top5 ?? []),
                'tanggal_cetak' => date('j') . ' ' . ($krBulanIndo[(int)date('n')] ?? date('F')) . ' ' . date('Y'),
                'signatories'   => $kr_print_signatories ?? [],
            ];
            ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 bg-white border rounded-4 px-3 py-2 mb-3 shadow-sm">
                <div class="small text-muted">
                    <i class="bi bi-printer-fill text-success me-1"></i>
                    <strong>Cetak Laporan Beranda Kurikulum:</strong> Grafik Analisa Absensi Murid Mingguan, Analisa Kinerja Guru, &amp; Kelas Paling Rajin Kirim Absen.
                </div>
                <button type="button" class="btn btn-warning btn-sm fw-bold text-dark rounded-pill px-3" onclick="if(typeof window.printKrBerandaCharts==='function') window.printKrBerandaCharts();">
                    <i class="bi bi-printer-fill me-1"></i>Cetak Resume Grafik (F4)
                </button>
                <script type="application/json" id="krBerandaPrintMeta"><?= json_encode($krPrintMetaPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
            </div>

            <!-- GRAFIK RESUME MINGGUAN EWS (8 MINGGU TERAKHIR) -->
            <?php
            $kr_ews_weekly = isset($ews_weekly_history) && is_array($ews_weekly_history) ? $ews_weekly_history : [];
            $krLatestWeek = !empty($kr_ews_weekly) ? $kr_ews_weekly[count($kr_ews_weekly) - 1] : null;
            $krFmtWow = static function ($d): string {
                if ($d === null) return 'Minggu pertama';
                if ($d > 0) return '+' . $d . ' vs minggu lalu';
                if ($d < 0) return $d . ' vs minggu lalu';
                return 'Tetap vs minggu lalu';
            };
            $krWowCls = static function ($d): string {
                if ($d === null || $d === 0) return 'bg-secondary-subtle text-secondary';
                return $d > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success';
            };
            ?>
            <div class="kr-panel mb-4" style="border-top: 3px solid #065f46;">
                <div class="kr-panel-head">
                    <div class="min-w-0">
                        <h5 class="mb-0"><i class="bi bi-graph-up-arrow text-success me-2"></i>Grafik Analisa Absensi Murid Mingguan</h5>
                        <small class="text-muted d-block mt-1">Perkembangan mingguan jumlah siswa <strong>Risiko Tinggi (&ge;70%)</strong>, <strong>Waspada (40&ndash;69%)</strong>, dan <strong>Anomali Statistik (Z &ge; +1.5&sigma;)</strong>.</small>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <?php if ($krLatestWeek): ?>
                            <span class="badge rounded-pill <?= $krWowCls($krLatestWeek['delta_tinggi']) ?>">
                                Kritis (<?= number_format((int)$krLatestWeek['risiko_tinggi']) ?>): <?= htmlspecialchars($krFmtWow($krLatestWeek['delta_tinggi'])) ?>
                            </span>
                            <span class="badge rounded-pill <?= $krWowCls($krLatestWeek['delta_sedang']) ?>">
                                Waspada (<?= number_format((int)$krLatestWeek['risiko_sedang']) ?>): <?= htmlspecialchars($krFmtWow($krLatestWeek['delta_sedang'])) ?>
                            </span>
                            <span class="badge rounded-pill <?= $krWowCls($krLatestWeek['delta_anomali']) ?>">
                                Anomali (<?= number_format((int)$krLatestWeek['anomali_count']) ?>): <?= htmlspecialchars($krFmtWow($krLatestWeek['delta_anomali'])) ?>
                            </span>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#krBerandaEwsTableWrap" aria-expanded="false">
                            <i class="bi bi-table me-1"></i>Rincian Tabel
                        </button>
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3" onclick="var b=document.querySelector('[data-tab=\'ews\']'); if(b){b.click();} else if(typeof window.loadKrTab==='function'){window.loadKrTab('ews',false);}">
                            <i class="bi bi-cpu-fill me-1"></i>Detail EWS
                        </button>
                    </div>
                </div>
                <div class="p-3 p-md-4">
                    <div style="position:relative; height:290px; width:100%;">
                        <canvas id="krBerandaEwsChart"></canvas>
                    </div>
                    <div class="collapse mt-3" id="krBerandaEwsTableWrap">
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
                                    <?php foreach ($kr_ews_weekly as $wk): ?>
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
                    <script type="application/json" id="krBerandaEwsPayload"><?= json_encode($kr_ews_weekly, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
                </div>
            </div>

            <!-- GRAFIK RESUME ANALISA ML KINERJA GURU PER BULAN (TAHUN AJARAN) -->
            <?php
            $krGm = isset($kr_guru_monthly) && is_array($kr_guru_monthly) ? $kr_guru_monthly : [];
            $krGmTa = (string)($krGm['selected_ta'] ?? '');
            $krGmOpts = isset($krGm['ta_options']) && is_array($krGm['ta_options']) ? $krGm['ta_options'] : [];
            $krGmRows = isset($krGm['rows']) && is_array($krGm['rows']) ? $krGm['rows'] : [];
            ?>
            <div class="kr-panel mb-4" style="border-top: 3px solid #0284c7;">
                <div class="kr-panel-head">
                    <div class="min-w-0">
                        <h5 class="mb-0"><i class="bi bi-cpu-fill text-primary me-2"></i>Grafik Resume Analisa Kinerja Guru &mdash; TA <?= htmlspecialchars($krGmTa) ?></h5>
                        <small class="text-muted d-block mt-1">
                            Perkembangan <strong>% Kehadiran &amp; Realisasi Kelas per Bulan</strong> serta <strong>Klaster Kinerja Guru per Bulan</strong> (Juli &ndash; Juni).
                        </small>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge rounded-pill px-3 py-2" style="background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0;">
                            Agregat TA: <strong><?= number_format((float)($krGm['avg_agregat'] ?? 0), 1) ?>%</strong>
                        </span>
                        <span class="badge rounded-pill bg-light border px-3 py-2" style="color:<?= htmlspecialchars((string)($krGm['trend_color'] ?? '#64748b')) ?>;">
                            Tren: <strong><?= htmlspecialchars((string)($krGm['trend_label'] ?? '-')) ?></strong>
                        </span>
                        <form method="GET" class="d-inline-flex align-items-center gap-1">
                            <input type="hidden" name="tab" value="beranda">
                            <select name="kr_ta_guru" class="form-select form-select-sm fw-semibold" style="width:auto;" onchange="this.form.submit()" title="Pilih Tahun Ajaran">
                                <?php foreach ($krGmOpts as $taOpt): ?>
                                    <option value="<?= htmlspecialchars($taOpt) ?>" <?= $taOpt === $krGmTa ? 'selected' : '' ?>>TA <?= htmlspecialchars($taOpt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                </div>
                <div class="p-3 p-md-4">
                    <div class="row g-3">
                        <div class="col-12 col-xl-7">
                            <div class="bg-white border rounded-4 p-3 h-100">
                                <div class="fw-bold small text-dark mb-1">
                                    <i class="bi bi-graph-up-arrow text-success me-1"></i>1. Perkembangan % Kehadiran &amp; Realisasi Kelas per Bulan
                                </div>
                                <div class="text-muted mb-2" style="font-size:0.75rem;">
                                    Garis: % Kehadiran Agregat &amp; Rata-Rata Guru Aktif &bull; Batang: Total Realisasi Kelas
                                </div>
                                <div style="position:relative; height:295px; width:100%;">
                                    <canvas id="krBerandaGuruTrenChart"></canvas>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-xl-5">
                            <div class="bg-white border rounded-4 p-3 h-100">
                                <div class="fw-bold small text-dark mb-1">
                                    <i class="bi bi-bar-chart-steps text-primary me-1"></i>2. Perkembangan Klaster Kinerja Guru per Bulan
                                </div>
                                <div class="text-muted mb-2" style="font-size:0.75rem;">
                                    Distribusi guru: Teladan (&ge;85%), Monitoring (65&ndash;84%), Risiko (45&ndash;64%), Prioritas (&lt;45%)
                                </div>
                                <div style="position:relative; height:295px; width:100%;">
                                    <canvas id="krBerandaGuruKlasterChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                    <script type="application/json" id="krBerandaGuruMonthlyPayload"><?= json_encode($krGmRows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
                </div>
            </div>

            <!-- PANEL PERINGKAT SISWA TERBAIK (PER SEKOLAH, PER ANGKATAN, PER JURUSAN & PER KELAS) -->
            <div class="kr-panel mb-4" style="border-top: 3px solid #d97706;">
                <div class="kr-panel-head">
                    <div class="min-w-0">
                        <h5><i class="bi bi-trophy-fill text-warning me-2"></i>Siswa Terbaik &amp; Rata-Rata Nilai (Per Sekolah, Jurusan &amp; Kelas)</h5>
                        <small class="text-muted d-block mt-1">
                            Rekap capaian akademik dari <code>tb_leger_nilai</code> &bull;
                            <strong><?= htmlspecialchars($br_tp_label) ?></strong> &bull;
                            <strong><?= htmlspecialchars($br_sem_label) ?></strong>
                        </small>
                    </div>
                    <form method="GET" class="kr-beranda-head-form">
                        <input type="hidden" name="tab" value="beranda">
                        <select name="br_tp" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()" title="Pilih Tahun Pelajaran">
                            <option value="all" <?= $br_tp_req === 'all' ? 'selected' : '' ?>>Semua Tahun</option>
                            <?php foreach ($mon_tahun_options as $tpOpt): ?>
                                <option value="<?= htmlspecialchars($tpOpt) ?>" <?= $br_tp_req === $tpOpt ? 'selected' : '' ?>>TP <?= htmlspecialchars($tpOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="br_sem" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()" title="Pilih Semester">
                            <option value="all" <?= $br_sem_req === 'all' ? 'selected' : '' ?>>Semua Semester</option>
                            <?php for ($sm = 1; $sm <= 6; $sm++): ?>
                                <option value="<?= $sm ?>" <?= $br_sem_req === (string)$sm ? 'selected' : '' ?>>Semester <?= $sm ?></option>
                            <?php endfor; ?>
                        </select>
                        <span class="badge rounded-pill px-3 py-2 kr-stat-pill" style="background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0;">
                            Rata-rata Sekolah: <strong><?= number_format($br_avg_sekolah, 2) ?></strong>
                        </span>
                        <span class="badge bg-light text-muted border rounded-pill px-3 py-2 kr-stat-pill">
                            <?= number_format(count($br_siswa_avg), 0, ',', '.') ?> siswa ternilai
                        </span>
                    </form>
                </div>

                <div class="p-3 p-md-4">
                    <?php if (empty($br_siswa_avg)): ?>
                        <div class="text-center text-muted py-4">
                            <i class="bi bi-journal-x fs-2 d-block mb-2 opacity-50"></i>
                            Belum ada data nilai leger (<code>tb_leger_nilai</code>) untuk periode yang dipilih.
                        </div>
                    <?php else: ?>
                        <!-- BARIS 1: TERBAIK PER SEKOLAH (TOP 5) + TERBAIK PER ANGKATAN (X, XI, XII) -->
                        <div class="row g-3 mb-4">
                            <!-- Terbaik Per Sekolah -->
                            <div class="col-12 col-lg-5 min-w-0">
                                <div class="h-100 kr-beranda-box gold-tint">
                                    <div class="kr-box-header">
                                        <div class="kr-box-title">
                                            <i class="bi bi-award-fill text-warning me-1"></i> Siswa Terbaik Per Sekolah (Top 5)
                                        </div>
                                        <span class="badge bg-warning text-dark rounded-pill flex-shrink-0">Rata2: <?= number_format($br_avg_sekolah, 2) ?></span>
                                    </div>
                                    <div class="d-flex flex-column gap-2">
                                        <?php
                                        $brMedals = [
                                            0 => ['label' => '#1', 'bg' => '#f59e0b', 'txt' => '#fff'],
                                            1 => ['label' => '#2', 'bg' => '#94a3b8', 'txt' => '#fff'],
                                            2 => ['label' => '#3', 'bg' => '#b45309', 'txt' => '#fff'],
                                            3 => ['label' => '#4', 'bg' => '#0f766e', 'txt' => '#fff'],
                                            4 => ['label' => '#5', 'bg' => '#047857', 'txt' => '#fff'],
                                        ];
                                        foreach ($br_best_sekolah as $rkIdx => $top):
                                            $md = $brMedals[$rkIdx] ?? ['label' => '#' . ($rkIdx + 1), 'bg' => '#065f46', 'txt' => '#fff'];
                                        ?>
                                        <div class="kr-rank-item <?= $rkIdx === 0 ? 'is-top1' : '' ?>">
                                            <div class="kr-rank-left">
                                                <span class="kr-rank-medal" style="background:<?= $md['bg'] ?>;color:<?= $md['txt'] ?>;"><?= $md['label'] ?></span>
                                                <div class="kr-rank-info">
                                                    <div class="kr-rank-name" title="<?= htmlspecialchars($top['nama_siswa']) ?>"><?= htmlspecialchars($top['nama_siswa']) ?></div>
                                                    <div class="kr-rank-meta">
                                                        <strong><?= htmlspecialchars($top['nama_kelas']) ?></strong> &bull; <?= htmlspecialchars($top['nama_jurusan']) ?> &bull; <?= (int)$top['jml_nilai'] ?> nilai
                                                    </div>
                                                </div>
                                            </div>
                                            <span class="kr-score-pill primary">
                                                <?= number_format((float)$top['rata_nilai'], 2) ?>
                                            </span>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Terbaik Per Angkatan (Kelas X, XI, XII) -->
                            <div class="col-12 col-lg-7 min-w-0">
                                <div class="h-100 kr-beranda-box d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="kr-box-header">
                                            <div class="kr-box-title">
                                                <i class="bi bi-layers-fill text-success me-1"></i> Siswa Terbaik Per Angkatan (Kelas X, XI &amp; XII)
                                            </div>
                                        </div>
                                        <div class="row g-2">
                                            <?php
                                            $brAngkStyles = [
                                                'X'   => ['title' => 'Angkatan Kelas X',   'accent' => '#059669', 'bg' => '#ecfdf5'],
                                                'XI'  => ['title' => 'Angkatan Kelas XI',  'accent' => '#0284c7', 'bg' => '#f0f9ff'],
                                                'XII' => ['title' => 'Angkatan Kelas XII', 'accent' => '#d97706', 'bg' => '#fffbeb'],
                                            ];
                                            foreach ($br_best_angkatan as $ak => $ad):
                                                $stA = $brAngkStyles[$ak];
                                            ?>
                                            <div class="col-12 col-md-4 min-w-0">
                                                <div class="kr-angk-card" style="background:<?= $stA['bg'] ?>; border-top: 3px solid <?= $stA['accent'] ?>;">
                                                    <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                                        <span class="fw-bold small min-w-0" style="color:<?= $stA['accent'] ?>;"><?= $stA['title'] ?></span>
                                                        <span class="badge bg-white text-dark border rounded-pill flex-shrink-0" style="font-size:11px;"><?= (int)$ad['cnt'] ?> siswa</span>
                                                    </div>
                                                    <?php if ($ad['best']): ?>
                                                        <div class="d-flex d-md-block align-items-baseline justify-content-between gap-2 mb-2">
                                                            <div class="small text-muted">Rata-rata Angkatan</div>
                                                            <div class="fs-4 fw-bold text-dark lh-1"><?= number_format($ad['avg'], 2) ?></div>
                                                        </div>
                                                        <div class="kr-angk-best mt-auto">
                                                            <div style="font-size:10.5px;" class="text-uppercase fw-bold text-warning-emphasis mb-1">
                                                                <i class="bi bi-star-fill text-warning me-1"></i>Terbaik Angkatan
                                                            </div>
                                                            <div class="kr-rank-name" title="<?= htmlspecialchars($ad['best']['nama_siswa']) ?>">
                                                                <?= htmlspecialchars($ad['best']['nama_siswa']) ?>
                                                            </div>
                                                            <div class="kr-rank-meta"><?= htmlspecialchars($ad['best']['nama_jurusan']) ?></div>
                                                            <div class="d-flex justify-content-between align-items-center gap-2 mt-2 pt-2 border-top">
                                                                <span class="badge bg-light text-dark border text-truncate" style="font-size:11px; max-width:65%;"><?= htmlspecialchars($ad['best']['nama_kelas']) ?></span>
                                                                <span class="kr-score-pill primary" style="padding:3px 9px; font-size:0.78rem;"><?= number_format((float)$ad['best']['rata_nilai'], 2) ?></span>
                                                            </div>
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="small text-muted py-3 text-center">Belum ada nilai</div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <div class="small text-muted mt-3 pt-2 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <span><i class="bi bi-info-circle me-1"></i>Peringkat dihitung dari rata-rata seluruh nilai leger siswa pada periode terpilih.</span>
                                        <button type="button" class="btn btn-link btn-sm p-0 text-success fw-semibold text-decoration-none" onclick="switchKrTab('tab-eval_leger-btn')">
                                            Lihat Leger Nilai <i class="bi bi-arrow-right"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- BARIS 2: SISWA TERBAIK PER JURUSAN -->
                        <div class="mb-4">
                            <div class="kr-box-header mb-2">
                                <div class="kr-box-title">
                                    <i class="bi bi-diagram-3-fill text-success me-1"></i> Siswa Terbaik Per Jurusan (<?= count($br_best_jurusan) ?> Jurusan)
                                </div>
                            </div>
                            <div class="row g-3">
                                <?php foreach ($br_best_jurusan as $bj): ?>
                                <div class="col-12 col-md-6 col-xl-4 min-w-0">
                                    <div class="kr-jurusan-card">
                                        <div class="kr-jurusan-head">
                                            <div class="kr-jurusan-title"><?= htmlspecialchars($bj['nama_jurusan']) ?></div>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill flex-shrink-0">
                                                Rata2: <?= number_format($bj['avg'], 2) ?>
                                            </span>
                                        </div>
                                        <div class="d-flex flex-column gap-2 flex-grow-1">
                                            <?php foreach ($bj['top3'] as $jIdx => $jSw):
                                                $jm = $brMedals[$jIdx] ?? ['label' => '#' . ($jIdx + 1), 'bg' => '#065f46', 'txt' => '#fff'];
                                            ?>
                                            <div class="kr-jurusan-row <?= $jIdx === 0 ? 'is-top1' : '' ?>">
                                                <div class="kr-rank-left">
                                                    <span class="kr-rank-medal sm" style="background:<?= $jm['bg'] ?>;color:<?= $jm['txt'] ?>;"><?= $jm['label'] ?></span>
                                                    <div class="kr-rank-info">
                                                        <div class="kr-rank-name" title="<?= htmlspecialchars($jSw['nama_siswa']) ?>"><?= htmlspecialchars($jSw['nama_siswa']) ?></div>
                                                        <div class="kr-rank-meta"><?= htmlspecialchars($jSw['nama_kelas']) ?> &bull; <?= (int)$jSw['jml_nilai'] ?> nilai</div>
                                                    </div>
                                                </div>
                                                <span class="kr-score-pill <?= $jIdx === 0 ? 'primary' : 'subtle' ?>">
                                                    <?= number_format((float)$jSw['rata_nilai'], 2) ?>
                                                </span>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="small text-muted mt-2 pt-2 border-top d-flex justify-content-between">
                                            <span>Total ternilai</span>
                                            <strong><?= (int)$bj['cnt'] ?> siswa</strong>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- BARIS 3: SISWA TERBAIK PER KELAS -->
                        <div id="sectionBerandaTerbaikKelas">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div class="kr-box-title">
                                    <i class="bi bi-mortarboard-fill text-success me-1"></i> Siswa Terbaik Per Kelas (<?= count($br_best_kelas) ?> Kelas)
                                </div>
                                <div class="d-flex flex-wrap gap-2 kr-kelas-filters">
                                    <select id="brFilterTingkat" class="form-select form-select-sm" style="width:auto;">
                                        <option value="">-- Pilih Tingkat --</option>
                                        <option value="X">Kelas X</option>
                                        <option value="XI">Kelas XI</option>
                                        <option value="XII">Kelas XII</option>
                                    </select>
                                    <select id="brFilterJurusan" class="form-select form-select-sm" style="width:auto;">
                                        <option value="">-- Pilih Jurusan --</option>
                                        <?php foreach ($br_best_jurusan as $bjOpt): ?>
                                            <option value="<?= (int)$bjOpt['id_jurusan'] ?>"><?= htmlspecialchars($bjOpt['nama_jurusan']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <select id="brFilterKelas" class="form-select form-select-sm" style="width:auto;">
                                        <option value="">-- Pilih Kelas --</option>
                                        <?php foreach ($br_best_kelas as $bkOpt): ?>
                                            <option value="<?= (int)$bkOpt['id_kelas'] ?>"
                                                    data-tingkat="<?= htmlspecialchars($bkOpt['tingkat']) ?>"
                                                    data-jurusan="<?= (int)$bkOpt['id_jurusan'] ?>">
                                                <?= htmlspecialchars($bkOpt['nama_kelas']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="search" id="brSearchKelas" class="form-control form-control-sm" style="width:190px;" placeholder="Cari kelas / siswa / walas...">
                                    <button type="button" id="brResetFilterKelas" class="btn btn-outline-secondary btn-sm d-none" title="Sembunyikan / Reset Filter">
                                        <i class="bi bi-arrow-counterclockwise"></i> Reset
                                    </button>
                                </div>
                            </div>
                            <div class="table-responsive rounded-3 border">
                                <table class="table table-hover table-striped align-middle mb-0 small" id="tabelBerandaTerbaikKelas">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-center" style="width:50px;">No</th>
                                            <th>Kelas</th>
                                            <th>Jurusan</th>
                                            <th>Wali Kelas</th>
                                            <th class="text-center">Siswa</th>
                                            <th class="text-center">Rata-Rata</th>
                                            <th>Siswa Terbaik (Peringkat 1)</th>
                                            <th class="text-center">Nilai Terbaik</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr id="brKelasPromptRow">
                                            <td colspan="8" class="text-center text-muted py-4">
                                                <i class="bi bi-funnel-fill text-success fs-5 d-block mb-1"></i>
                                                Silakan pilih <strong>Jurusan</strong>, <strong>Kelas</strong>, atau <strong>Tingkat</strong> (atau ketik pencarian) untuk menampilkan siswa terbaik per kelas.
                                            </td>
                                        </tr>
                                        <tr id="brKelasNoMatchRow" class="d-none">
                                            <td colspan="8" class="text-center text-muted py-4">
                                                <i class="bi bi-inbox fs-5 d-block mb-1"></i>
                                                Tidak ada kelas yang sesuai dengan filter yang dipilih.
                                            </td>
                                        </tr>
                                        <?php $noBk = 1; foreach ($br_best_kelas as $bk):
                                            $bSw = $bk['best'];
                                        ?>
                                        <tr class="br-kelas-row d-none"
                                            data-tingkat="<?= htmlspecialchars($bk['tingkat']) ?>"
                                            data-jurusan="<?= (int)$bk['id_jurusan'] ?>"
                                            data-kelas="<?= (int)$bk['id_kelas'] ?>">
                                            <td class="text-center text-muted br-kelas-no"><?= $noBk++ ?></td>
                                            <td><span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2"><?= htmlspecialchars($bk['nama_kelas']) ?></span></td>
                                            <td class="text-muted"><?= htmlspecialchars($bk['nama_jurusan']) ?></td>
                                            <td class="text-muted"><?= $bk['nama_walas'] !== '' ? htmlspecialchars($bk['nama_walas']) : '<span class="fst-italic">-</span>' ?></td>
                                            <td class="text-center text-muted"><?= (int)$bk['cnt'] ?></td>
                                            <td class="text-center fw-bold text-primary"><?= number_format($bk['avg'], 2) ?></td>
                                            <td>
                                                <div class="fw-bold text-dark">
                                                    <i class="bi bi-trophy-fill text-warning me-1"></i><?= htmlspecialchars($bSw['nama_siswa']) ?>
                                                </div>
                                                <div class="text-muted" style="font-size:0.74rem;">NIS: <?= htmlspecialchars($bSw['nis'] ?: '-') ?> &bull; <?= (int)$bSw['jml_nilai'] ?> nilai</div>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-success rounded-pill px-3 py-2">
                                                    <?= number_format((float)$bSw['rata_nilai'], 2) ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- PANEL GRAFIK KELAS PALING RAJIN KIRIM ABSEN -->
            <div class="kr-panel mb-4" style="border-top: 3px solid #059669;">
                <div class="kr-panel-head">
                    <div>
                        <h5><i class="bi bi-bar-chart-fill text-success me-2"></i>Grafik Kelas Paling Rajin Kirim Absen</h5>
                        <small class="text-muted">
                            Jumlah hari aktif pengiriman absensi kelas dari <code>absensi</code> &bull;
                            <strong><?= htmlspecialchars($br_abs_label) ?></strong>
                        </small>
                    </div>
                    <form method="GET" class="kr-beranda-head-form">
                        <input type="hidden" name="tab" value="beranda">
                        <input type="hidden" name="br_tp" value="<?= htmlspecialchars($br_tp_req) ?>">
                        <input type="hidden" name="br_sem" value="<?= htmlspecialchars($br_sem_req) ?>">
                        <select name="br_abs" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()" title="Pilih Periode Absensi">
                            <option value="7" <?= $br_abs_range === '7' ? 'selected' : '' ?>>7 Hari Terakhir</option>
                            <option value="30" <?= $br_abs_range === '30' ? 'selected' : '' ?>>30 Hari Terakhir</option>
                            <option value="90" <?= $br_abs_range === '90' ? 'selected' : '' ?>>90 Hari Terakhir</option>
                            <option value="all" <?= $br_abs_range === 'all' ? 'selected' : '' ?>>Semua Waktu</option>
                        </select>
                        <span class="badge rounded-pill px-3 py-2 kr-stat-pill" style="background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0;">
                            <?= $br_abs_total_kls ?> / <?= count($daftar_kelas) ?> kelas aktif
                        </span>
                    </form>
                </div>
                <div class="p-3 p-md-4">
                    <?php if (empty($br_abs_rows)): ?>
                        <div class="text-center text-muted py-4">
                            <i class="bi bi-calendar-x fs-2 d-block mb-2 opacity-50"></i>
                            Belum ada data kelas yang terdaftar.
                        </div>
                    <?php else: ?>
                        <div class="border rounded-4 p-3 bg-white mb-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <span class="fw-bold small text-success">
                                    <i class="bi bi-graph-up-arrow me-1"></i>Seluruh Kelas (<?= count($br_abs_top_chart) ?> Kelas) — Jumlah Hari Kirim Absen
                                </span>
                                <span class="small text-muted">Tertinggi: <strong><?= $br_abs_max_hari ?> hari</strong> &bull; Geser ke kanan jika kelas banyak</span>
                            </div>
                            <div style="overflow-x:auto; padding-bottom:6px;">
                                <div style="position:relative; height:360px; min-width:<?= max(720, count($br_abs_top_chart) * 38) ?>px;">
                                    <canvas id="krChartAbsenRajin"></canvas>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($br_abs_top5)): ?>
                        <div class="kr-beranda-box mint-tint">
                            <div class="kr-box-header">
                                <div class="kr-box-title">
                                    <i class="bi bi-patch-check-fill text-success me-1"></i>Top 5 Kelas Terajin Kirim Absen (<?= htmlspecialchars($br_abs_label) ?>)
                                </div>
                            </div>
                            <div class="row g-2">
                                <?php foreach ($br_abs_top5 as $aIdx => $ar):
                                    $am = $brMedals[$aIdx] ?? ['label' => '#' . ($aIdx + 1), 'bg' => '#065f46', 'txt' => '#fff'];
                                    $tglLast = !empty($ar['terakhir_kirim']) ? date('d/m/Y', strtotime($ar['terakhir_kirim'])) : '-';
                                ?>
                                <div class="col-12 col-sm-6 col-xl min-w-0">
                                    <div class="kr-rank-item h-100 <?= $aIdx === 0 ? 'is-top1' : '' ?>">
                                        <div class="kr-rank-left">
                                            <span class="kr-rank-medal sm" style="background:<?= $am['bg'] ?>;color:<?= $am['txt'] ?>;"><?= $am['label'] ?></span>
                                            <div class="kr-rank-info">
                                                <div class="kr-rank-name"><?= htmlspecialchars($ar['nama_kelas']) ?></div>
                                                <div class="kr-rank-meta" title="<?= htmlspecialchars($ar['nama_walas'] ?: $ar['nama_jurusan']) ?>">
                                                    <?= $ar['nama_walas'] !== '' ? htmlspecialchars($ar['nama_walas']) : htmlspecialchars($ar['nama_jurusan']) ?> &bull; <?= $tglLast ?>
                                                </div>
                                            </div>
                                        </div>
                                        <span class="kr-score-pill primary" style="padding:4px 10px; font-size:0.78rem;">
                                            <?= (int)$ar['jml_hari'] ?> hr
                                        </span>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

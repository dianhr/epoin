            <!-- GRAFIK RESUME MINGGUAN EWS (8 MINGGU TERAKHIR) -->
            <?php
            $bk_ews_weekly = isset($ews_weekly_history) && is_array($ews_weekly_history) ? $ews_weekly_history : [];
            $bkLatestWeek = !empty($bk_ews_weekly) ? $bk_ews_weekly[count($bk_ews_weekly) - 1] : null;
            $bkFmtWow = static function ($d): string {
                if ($d === null) return 'Minggu pertama';
                if ($d > 0) return '+' . $d . ' vs minggu lalu';
                if ($d < 0) return $d . ' vs minggu lalu';
                return 'Tetap vs minggu lalu';
            };
            $bkWowCls = static function ($d): string {
                if ($d === null || $d === 0) return 'bg-secondary-subtle text-secondary';
                return $d > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success';
            };
            ?>
            <div class="bk-panel mb-4">
                <div class="bk-panel-head">
                    <div>
                        <h5 class="mb-0"><i class="bi bi-graph-up-arrow text-success me-1"></i>Grafik Resume Mingguan EWS (8 Minggu Terakhir)</h5>
                        <small class="text-muted">Perkembangan mingguan jumlah siswa <strong>Risiko Tinggi (&ge;70%)</strong>, <strong>Waspada (40&ndash;69%)</strong>, dan <strong>Anomali Statistik (Z &ge; +1.5&sigma;)</strong>.</small>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <?php if ($bkLatestWeek): ?>
                            <span class="badge rounded-pill <?= $bkWowCls($bkLatestWeek['delta_tinggi']) ?>">
                                Kritis (<?= number_format((int)$bkLatestWeek['risiko_tinggi']) ?>): <?= htmlspecialchars($bkFmtWow($bkLatestWeek['delta_tinggi'])) ?>
                            </span>
                            <span class="badge rounded-pill <?= $bkWowCls($bkLatestWeek['delta_sedang']) ?>">
                                Waspada (<?= number_format((int)$bkLatestWeek['risiko_sedang']) ?>): <?= htmlspecialchars($bkFmtWow($bkLatestWeek['delta_sedang'])) ?>
                            </span>
                            <span class="badge rounded-pill <?= $bkWowCls($bkLatestWeek['delta_anomali']) ?>">
                                Anomali (<?= number_format((int)$bkLatestWeek['anomali_count']) ?>): <?= htmlspecialchars($bkFmtWow($bkLatestWeek['delta_anomali'])) ?>
                            </span>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#bkRingkasanEwsTableWrap" aria-expanded="false">
                            <i class="bi bi-table me-1"></i>Rincian Tabel
                        </button>
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3" onclick="activateBkTab('tab-ews-btn')">
                            <i class="bi bi-cpu-fill me-1"></i>Detail EWS
                        </button>
                    </div>
                </div>
                <div class="p-3 p-md-4">
                    <div style="position:relative; height:290px; width:100%;">
                        <canvas id="bkRingkasanEwsChart"></canvas>
                    </div>
                    <div class="collapse mt-3" id="bkRingkasanEwsTableWrap">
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
                                    <?php foreach ($bk_ews_weekly as $wk): ?>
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
                    <script type="application/json" id="bkRingkasanEwsPayload"><?= json_encode($bk_ews_weekly, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-lg-6">
                    <div class="bk-panel h-100">
                        <div class="bk-panel-head">
                            <h5><i class="bi bi-bar-chart-line-fill text-success"></i> Tren Kategori Masalah (30 Hari)</h5>
                            <span class="badge bg-light text-dark border"><?= $total_masalah ?> Kasus</span>
                        </div>
                        <div class="p-4">
                            <?php foreach ($tren_masalah as $tren): ?>
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between small fw-semibold mb-1">
                                        <span><?= htmlspecialchars($tren['kategori']) ?></span>
                                        <span><?= $tren['jumlah'] ?> kasus (<?= $tren['persentase'] ?>%)</span>
                                    </div>
                                    <div class="progress rounded-pill" style="height: 12px; background:#edf3f1;">
                                        <div class="progress-bar bg-<?= $tren['color'] ?> rounded-pill" style="width: <?= $tren['persentase'] ?>%;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="bk-panel h-100">
                        <div class="bk-panel-head">
                            <h5><i class="bi bi-diagram-3-fill text-success"></i> Peta Poin Pelanggaran &amp; Absen per Jurusan</h5>
                            <span class="badge bg-light text-dark border"><?= count($data_pelanggaran_jurusan) ?> Jurusan</span>
                        </div>
                        <div class="p-4">
                            <?php if (empty($data_pelanggaran_jurusan)): ?>
                                <div class="text-center text-muted py-4">Belum ada data jurusan.</div>
                            <?php else: ?>
                                <?php foreach ($data_pelanggaran_jurusan as $pelanggaran):
                                    $tot_pj = (int)$pelanggaran['total_poin'];
                                    $jml_sb = (int)($pelanggaran['jml_siswa_berpoin'] ?? 0);
                                    $percentage = ($max_poin_jurusan > 0) ? round(($tot_pj / $max_poin_jurusan) * 100) : 0;
                                ?>
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between small fw-semibold mb-1">
                                        <span><?= htmlspecialchars($pelanggaran['nama_jurusan']) ?></span>
                                        <span class="text-success fw-bold">
                                            <?= number_format($tot_pj) ?> Poin
                                            <span class="text-muted fw-normal">(<?= $jml_sb ?> siswa)</span>
                                        </span>
                                    </div>
                                    <div class="progress rounded-pill" style="height: 12px; background:#edf3f1;">
                                        <div class="progress-bar rounded-pill" style="width: <?= $percentage ?>%; background:#0f766e;"></div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-lg-8">
                    <div class="bk-panel h-100">
                        <div class="bk-panel-head">
                            <h5><i class="bi bi-clipboard-data-fill text-success"></i> Aktivitas &amp; Penanganan Konseling Terbaru</h5>
                            <a href="input_catatan.php" class="btn btn-sm btn-outline-success rounded-pill">Kelola Konseling</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table bk-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Siswa</th>
                                        <th>Permasalahan</th>
                                        <th>Wali Kelas</th>
                                        <th class="text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($data_aktivitas_terbaru)): ?>
                                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada aktivitas konseling terbaru.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($data_aktivitas_terbaru as $ak):
                                            $st_cls = 'status-proses';
                                            if ($ak['status'] === 'Selesai') $st_cls = 'status-selesai';
                                            elseif ($ak['status'] === 'Panggil') $st_cls = 'status-panggil';
                                        ?>
                                        <tr>
                                            <td class="text-nowrap"><?= date('d/m/Y', strtotime($ak['tanggal'])) ?></td>
                                            <td>
                                                <a href="javascript:void(0)" class="fw-semibold text-decoration-none text-dark" onclick="openDetailSiswaBk(<?= (int)$ak['id_siswa'] ?>)">
                                                    <?= htmlspecialchars($ak['nama_siswa']) ?>
                                                </a>
                                                <div class="small text-muted"><?= htmlspecialchars($ak['nama_kelas']) ?></div>
                                            </td>
                                            <td class="small"><?= htmlspecialchars(mb_strimwidth((string)$ak['permasalahan'], 0, 75, '...')) ?></td>
                                            <td class="small"><?= htmlspecialchars($ak['nama_walas'] ?? '-') ?></td>
                                            <td class="text-center"><span class="status-chip <?= $st_cls ?>"><?= htmlspecialchars(strtoupper($ak['status'])) ?></span></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="bk-panel h-100">
                        <div class="bk-panel-head">
                            <h5><i class="bi bi-calendar-heart-fill text-success"></i> Agenda Home Visit</h5>
                            <a href="home_visit.php" class="btn btn-sm btn-outline-success rounded-pill">Semua</a>
                        </div>
                        <div class="p-3">
                            <?php if (empty($agenda)): ?>
                                <div class="text-center text-muted py-4">Tidak ada jadwal home visit mendatang.</div>
                            <?php else: ?>
                                <?php foreach ($agenda as $item): ?>
                                    <div class="agenda-pill d-flex justify-content-between align-items-start gap-2">
                                        <div>
                                            <div class="small fw-bold text-success"><?= htmlspecialchars($item['tanggal']) ?></div>
                                            <div class="fw-semibold"><?= htmlspecialchars($item['nama_siswa']) ?> <span class="text-muted small">(<?= htmlspecialchars($item['nama_kelas']) ?>)</span></div>
                                            <?php if ($item['keterangan'] !== ''): ?>
                                                <div class="small text-muted"><?= htmlspecialchars($item['keterangan']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-outline-success" onclick="openDetailSiswaBk(<?= (int)$item['id_siswa'] ?>)" title="Lihat Alamat &amp; Presensi">
                                            <i class="bi bi-geo-alt"></i>
                                        </button>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TABEL SISWA POIN TERTINGGI -->
            <div class="bk-panel">
                <div class="bk-panel-head">
                    <h5><i class="bi bi-graph-up-arrow text-danger"></i> Siswa dengan Poin Tertinggi</h5>
                    <small class="text-muted">Klik tombol <strong>Detail</strong> untuk melihat alamat lengkap &amp; riwayat presensi siswa.</small>
                </div>
                <div class="table-responsive">
                    <table class="table bk-table mb-0">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Siswa</th>
                                <th>Kelas / Jurusan</th>
                                <th>Wali Kelas</th>
                                <th>Presensi (H/I/S/A)</th>
                                <th class="text-center">Total Poin</th>
                                <th>Catatan Walas</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($data_siswa_poin_tertinggi)): ?>
                                <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada data siswa dengan poin.</td></tr>
                            <?php else: ?>
                                <?php $no = $offset_poin + 1; foreach ($data_siswa_poin_tertinggi as $siswa): ?>
                                <tr>
                                    <td><?= $no++ ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($siswa['nama_siswa']) ?></strong>
                                        <?php if (!empty($siswa['nis'])): ?>
                                            <div class="small text-muted">NIS: <?= htmlspecialchars($siswa['nis']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div><?= htmlspecialchars($siswa['nama_kelas'] ?? '-') ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($siswa['nama_jurusan'] ?? '-') ?></small>
                                    </td>
                                    <td class="small"><?= htmlspecialchars($siswa['nama_walas'] ?? '-') ?></td>
                                    <td class="text-nowrap small">
                                        <span class="badge bg-success-subtle text-success">H:<?= (int)$siswa['jml_hadir'] ?></span>
                                        <span class="badge bg-info-subtle text-info">I:<?= (int)$siswa['jml_izin'] ?></span>
                                        <span class="badge bg-warning-subtle text-warning">S:<?= (int)$siswa['jml_sakit'] ?></span>
                                        <span class="badge bg-danger-subtle text-danger">A:<?= (int)$siswa['jml_alfa'] ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-danger rounded-pill px-3"><?= (int)$siswa['total_poin_gabungan'] ?></span>
                                    </td>
                                    <td class="small text-truncate" style="max-width:180px;">
                                        <?= !empty($siswa['catatan_walas']) ? htmlspecialchars($siswa['catatan_walas']) : '<span class="text-muted fst-italic">Belum ada</span>' ?>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill" onclick="openDetailSiswaBk(<?= (int)$siswa['id_siswa'] ?>)">
                                            <i class="bi bi-geo-alt-fill me-1"></i>Detail
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($total_poin_pages > 1): ?>
                <nav class="p-3 border-top">
                    <ul class="pagination pagination-sm justify-content-center mb-0">
                        <li class="page-item <?= ($page_poin <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page_poin=<?= $page_poin - 1 ?>">Sebelumnya</a>
                        </li>
                        <?php for ($i = 1; $i <= $total_poin_pages; $i++): ?>
                            <li class="page-item <?= ($i === $page_poin) ? 'active' : '' ?>">
                                <a class="page-link" href="?page_poin=<?= $i ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= ($page_poin >= $total_poin_pages) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page_poin=<?= $page_poin + 1 ?>">Berikutnya</a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            </div>

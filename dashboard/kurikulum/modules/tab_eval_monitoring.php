            <!-- 4 KPI Ringkasan -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="kr-kpi">
                        <div class="small text-muted fw-semibold">Total Mapping Pengampu</div>
                        <div class="fs-3 fw-bold text-primary"><?= $mon_stat['total'] ?></div>
                        <div class="small text-muted"><?= $mon_ta === 'all' ? 'All Tahun' : ('TA ' . htmlspecialchars($mon_ta)) ?> &bull; <?= htmlspecialchars($mon_sem_label_aktif) ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="kr-kpi">
                        <div class="small text-muted fw-semibold">Sudah Kirim (Lengkap)</div>
                        <div class="fs-3 fw-bold text-success"><?= $mon_stat['lengkap'] ?></div>
                        <div class="small text-muted">100% siswa bernilai</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="kr-kpi gold">
                        <div class="small text-muted fw-semibold">Baru Sebagian</div>
                        <div class="fs-3 fw-bold text-warning"><?= $mon_stat['sebagian'] ?></div>
                        <div class="small text-muted">Belum seluruh siswa</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="kr-kpi" style="border-top-color:#dc2626;">
                        <div class="small text-muted fw-semibold">Belum Kirim Nilai</div>
                        <div class="fs-3 fw-bold text-danger"><?= $mon_stat['belum'] ?></div>
                        <div class="small text-muted">Perlu tindak lanjut guru</div>
                    </div>
                </div>
            </div>

            <div class="kr-panel">
                <div class="kr-panel-head">
                    <div>
                        <h5><i class="bi bi-clipboard2-data-fill text-success me-2"></i>Monitoring Mapping Guru &amp; Keterisian Nilai Per Kelas</h5>
                        <div class="small text-muted">Pantau guru pengampu pada setiap kelas yang sudah maupun belum mengirim nilai ke <code>tb_leger_nilai</code>.</div>
                    </div>
                    <form method="GET" class="d-flex flex-wrap gap-2 align-items-center no-print">
                        <input type="hidden" name="tab" value="eval_monitoring">
                        <select name="mon_kelas" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                            <option value="0" <?= $mon_kelas === 0 ? 'selected' : '' ?>>Semua Kelas (<?= count($daftar_kelas) ?>)</option>
                            <?php foreach ($daftar_kelas as $kl_m): ?>
                                <option value="<?= (int)$kl_m['id_kelas'] ?>" <?= $mon_kelas === (int)$kl_m['id_kelas'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($kl_m['nama_kelas']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <select name="mon_ta" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                            <option value="all" <?= $mon_ta === 'all' ? 'selected' : '' ?>>All Tahun</option>
                            <?php foreach ($mon_tahun_options as $th_m): ?>
                                <option value="<?= htmlspecialchars($th_m) ?>" <?= $th_m === $mon_ta ? 'selected' : '' ?>>TA <?= htmlspecialchars($th_m) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="mon_sem" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                            <?php foreach ($mon_sem_labels as $sk_m => $sl_m): ?>
                                <option value="<?= htmlspecialchars($sk_m) ?>" <?= $sk_m === $mon_sem ? 'selected' : '' ?>><?= htmlspecialchars($sl_m) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>

                <!-- Bar Filter Status & Pencarian -->
                <div class="p-3 border-bottom bg-light d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
                    <div class="btn-group btn-group-sm" role="group" id="monNilaiStatusGroup">
                        <button type="button" class="btn btn-outline-secondary active" onclick="setMonNilaiFilter('all', this)">Semua (<?= $mon_stat['total'] ?>)</button>
                        <button type="button" class="btn btn-outline-success" onclick="setMonNilaiFilter('lengkap', this)">Lengkap (<?= $mon_stat['lengkap'] ?>)</button>
                        <button type="button" class="btn btn-outline-warning" onclick="setMonNilaiFilter('sebagian', this)">Sebagian (<?= $mon_stat['sebagian'] ?>)</button>
                        <button type="button" class="btn btn-outline-danger" onclick="setMonNilaiFilter('belum', this)">Belum Kirim (<?= $mon_stat['belum'] ?>)</button>
                    </div>
                    <input type="search" id="cariMonNilaiKr" class="form-control form-control-sm" style="max-width:260px;" placeholder="Cari kelas / mapel / nama guru..." oninput="filterMonNilaiKr()">
                </div>

                <div class="table-responsive" style="max-height:560px;">
                    <table class="table table-hover align-middle mb-0" id="tabelMonNilaiKr">
                        <thead class="table-light small text-uppercase sticky-top">
                            <tr>
                                <th class="text-center" style="width:52px;">No</th>
                                <th style="width:13%;">Kelas</th>
                                <th style="width:27%;">Mata Pelajaran</th>
                                <th style="width:24%;">Guru Pengampu</th>
                                <th style="width:20%;">Progres Keterisian</th>
                                <th class="text-center" style="width:16%;">Status Kirim</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($mon_rows)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-5">
                                        Belum ada data mapping pengampu guru untuk filter kelas ini. Silakan atur terlebih dahulu di menu <strong>Manajemen Pelajaran &rarr; Mapping Pengampu</strong>.
                                    </td>
                                </tr>
                            <?php else: $no_mn = 1; foreach ($mon_rows as $mr):
                                $terisi_m = (int)$mr['jml_terisi'];
                                $tot_m = (int)$mr['jml_siswa'];
                                $pct_m = $tot_m > 0 ? min(100, (int)round(($terisi_m / $tot_m) * 100)) : ($terisi_m > 0 ? 100 : 0);
                                $st_m = $mr['status_kirim'];
                                $bar_m = $st_m === 'lengkap' ? 'bg-success' : ($st_m === 'sebagian' ? 'bg-warning' : 'bg-danger');
                            ?>
                                <tr data-mon-status="<?= htmlspecialchars($st_m) ?>">
                                    <td class="text-center small fw-semibold"><?= $no_mn++ ?></td>
                                    <td><span class="badge bg-success-subtle text-success rounded-pill px-3"><?= htmlspecialchars($mr['nama_kelas']) ?></span></td>
                                    <td class="fw-semibold small text-dark"><?= htmlspecialchars($mr['nama_mapel']) ?></td>
                                    <td class="small">
                                        <span class="badge bg-primary-subtle text-primary px-2 py-1">
                                            <i class="bi bi-person-badge me-1"></i><?= htmlspecialchars($mr['nama_guru']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="d-flex justify-content-between small mb-1">
                                            <span class="fw-semibold"><?= $terisi_m ?> / <?= $tot_m ?> siswa</span>
                                            <span class="text-muted"><?= $pct_m ?>%</span>
                                        </div>
                                        <div class="progress rounded-pill" style="height:6px;">
                                            <div class="progress-bar <?= $bar_m ?>" style="width:<?= $pct_m ?>%;"></div>
                                        </div>
                                        <?php if ($mr['rata_nilai'] !== null || !empty($mr['sem_terisi'])): ?>
                                            <div class="small text-muted mt-1" style="font-size:0.72rem;">
                                                <?php if (!empty($mr['sem_terisi'])): ?>
                                                    <span class="badge bg-light text-dark border me-1">Smt <?= htmlspecialchars($mr['sem_terisi']) ?></span>
                                                <?php endif; ?>
                                                <?php if ($mr['rata_nilai'] !== null): ?>
                                                    Rata-rata: <strong><?= htmlspecialchars((string)$mr['rata_nilai']) ?></strong>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <?php if ($st_m === 'lengkap'): ?>
                                            <span class="badge bg-success rounded-pill px-3"><i class="bi bi-check-circle-fill me-1"></i>Sudah Kirim</span>
                                        <?php elseif ($st_m === 'sebagian'): ?>
                                            <span class="badge bg-warning text-dark rounded-pill px-3"><i class="bi bi-clock-fill me-1"></i>Sebagian</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger rounded-pill px-3"><i class="bi bi-x-circle-fill me-1"></i>Belum Kirim</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

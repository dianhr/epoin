        <!-- PANEL LEGER & DETAIL PERINGKAT 1 SEMESTER AKTIF -->
        <div class="rapor-card" id="panelLegerPeringkatWalas">
            <div class="rapor-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="fw-bold mb-0">
                        <i class="bi bi-trophy-fill text-warning me-2"></i>Leger &amp; Detail Peringkat Kelas <?= htmlspecialchars($nama_kelas_terpilih) ?>
                    </h5>
                    <div class="small text-muted">
                        Rekap nilai 1 semester aktif &bull; <strong>TP <?= htmlspecialchars($selected_tahun) ?></strong> &bull; <strong>Semester <?= (int)$leger_sem_pilihan ?></strong>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 no-print">
                    <form method="GET" class="d-flex align-items-center gap-2">
                        <input type="hidden" name="tahun_pelajaran" value="<?= htmlspecialchars($selected_tahun) ?>">
                        <input type="hidden" name="semester" value="<?= (int)$selected_semester ?>">
                        <input type="hidden" name="kelas" value="<?= (int)$selected_kelas ?>">
                        <input type="hidden" name="tampil" value="1">
                        <input type="hidden" name="view" value="peringkat">
                        <label for="selLegerSemWalas" class="small fw-bold text-secondary mb-0 text-nowrap">Pilih Semester:</label>
                        <select name="leger_sem" id="selLegerSemWalas" class="form-select form-select-sm rounded-3" style="width:auto;" onchange="this.form.submit()">
                            <?php for ($smOpt = 1; $smOpt <= 6; $smOpt++): ?>
                                <option value="<?= $smOpt ?>" <?= $leger_sem_pilihan === $smOpt ? 'selected' : '' ?>>
                                    Semester <?= $smOpt ?><?= ($smOpt === (int)$semester_aktual) ? ' (Aktif)' : '' ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </form>
                    <a href="index.php?<?= htmlspecialchars(http_build_query([
                        'tahun_pelajaran'       => $selected_tahun,
                        'semester'              => $selected_semester,
                        'kelas'                 => $selected_kelas,
                        'tampil'                => 1,
                        'view'                  => 'peringkat',
                        'leger_sem'             => $leger_sem_pilihan,
                        'export_peringkat_excel'=> 1,
                    ])) ?>" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold">
                        <i class="bi bi-file-earmark-excel-fill me-1"></i>Export Excel
                    </a>
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-semibold" onclick="window.print()">
                        <i class="bi bi-printer-fill me-1"></i>Cetak
                    </button>
                </div>
            </div>

            <div class="p-3 p-md-4">
                <!-- Ringkasan Peringkat Kelas -->
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <div class="border rounded-3 p-3 h-100" style="background:linear-gradient(135deg,#fffbeb,#fef3c7); border-color:#fde68a !important;">
                            <div class="small fw-bold text-warning-emphasis text-uppercase" style="font-size:0.7rem;">
                                <i class="bi bi-award-fill me-1"></i>Peringkat #1 Kelas
                            </div>
                            <?php if ($pr_top1): ?>
                                <div class="fw-bold text-dark text-truncate mt-1" title="<?= htmlspecialchars($pr_top1['nama_siswa']) ?>"><?= htmlspecialchars($pr_top1['nama_siswa']) ?></div>
                                <div class="small text-muted">Rata-rata: <strong class="text-success"><?= number_format($pr_top1['rata_rata'], 2) ?></strong> (Jumlah: <?= number_format($pr_top1['jml_nilai'], 0) ?>)</div>
                            <?php else: ?>
                                <div class="small text-muted mt-1">Belum ada nilai pada semester ini</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-6 col-md-2">
                        <div class="border rounded-3 p-3 h-100 bg-light">
                            <div class="small text-muted fw-semibold" style="font-size:0.7rem;">RATA-RATA KELAS</div>
                            <div class="fs-4 fw-bold text-success mt-1"><?= number_format($pr_avg_kelas, 2) ?></div>
                            <div class="small text-muted">Sem <?= (int)$leger_sem_pilihan ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="border rounded-3 p-3 h-100 bg-light">
                            <div class="small text-muted fw-semibold" style="font-size:0.7rem;">TERTINGGI / TERENDAH</div>
                            <div class="fs-5 fw-bold text-dark mt-1">
                                <span class="text-success"><?= number_format($pr_max_avg, 2) ?></span>
                                <span class="text-muted mx-1">/</span>
                                <span class="text-danger"><?= number_format($pr_min_avg, 2) ?></span>
                            </div>
                            <div class="small text-muted">Rata-rata siswa</div>
                        </div>
                    </div>
                    <div class="col-12 col-md-3">
                        <div class="border rounded-3 p-3 h-100 bg-light">
                            <div class="small text-muted fw-semibold" style="font-size:0.7rem;">CAKUPAN DATA</div>
                            <div class="fs-5 fw-bold text-primary mt-1"><?= $pr_siswa_ternilai ?> / <?= count($peringkat_rows) ?> siswa</div>
                            <div class="small text-muted"><?= count($peringkat_mapel_cols) ?> mata pelajaran</div>
                        </div>
                    </div>
                </div>

                <!-- Cari Siswa di Leger Peringkat -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
                    <div class="small text-muted">
                        <i class="bi bi-info-circle text-primary me-1"></i>Diurutkan otomatis berdasarkan <strong>Rata-Rata Tertinggi</strong> &rarr; <strong>Jumlah Nilai</strong>.
                    </div>
                    <div class="input-group input-group-sm" style="max-width:250px;">
                        <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                        <input type="search" id="cariSiswaPeringkat" class="form-control border-start-0" placeholder="Cari nama / NIS siswa...">
                    </div>
                </div>

                <div class="table-responsive border rounded-3" style="max-height:620px;">
                    <table class="table table-bordered table-hover table-sm align-middle mb-0 small" id="tabelLegerPeringkatWalas">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th class="text-center" style="width:66px; position:sticky; left:0; z-index:4; background:#f8fafc;">Rank</th>
                                <th style="min-width:95px; position:sticky; left:66px; z-index:4; background:#f8fafc;">NIS</th>
                                <th style="min-width:200px; position:sticky; left:161px; z-index:4; background:#f8fafc; box-shadow:2px 0 4px rgba(0,0,0,0.06);">Nama Siswa</th>
                                <?php foreach ($peringkat_mapel_cols as $mc):
                                    $nmShort = mb_strlen($mc['nama_mapel']) > 16 ? (mb_substr($mc['nama_mapel'], 0, 15) . '…') : $mc['nama_mapel'];
                                ?>
                                    <th class="text-center" style="min-width:74px; font-size:0.72rem;" title="<?= htmlspecialchars($mc['nama_mapel']) ?>">
                                        <?= htmlspecialchars($nmShort) ?>
                                    </th>
                                <?php endforeach; ?>
                                <th class="text-center bg-success-subtle text-success" style="min-width:76px;">Jumlah</th>
                                <th class="text-center bg-primary-subtle text-primary" style="min-width:82px;">Rata-Rata</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($peringkat_rows)): ?>
                                <tr>
                                    <td colspan="<?= 5 + count($peringkat_mapel_cols) ?>" class="text-center text-muted py-4">Belum ada data siswa pada kelas ini.</td>
                                </tr>
                            <?php else: foreach ($peringkat_rows as $pr):
                                $rk = (int)$pr['peringkat'];
                                $rkBadge = '<span class="text-muted">-</span>';
                                if ($rk === 1) {
                                    $rkBadge = '<span class="badge rounded-pill px-2 py-1 fw-bold" style="background:#f59e0b;color:#fff;"><i class="bi bi-trophy-fill me-1"></i>#1</span>';
                                } elseif ($rk === 2) {
                                    $rkBadge = '<span class="badge rounded-pill px-2 py-1 fw-bold" style="background:#94a3b8;color:#fff;">#2</span>';
                                } elseif ($rk === 3) {
                                    $rkBadge = '<span class="badge rounded-pill px-2 py-1 fw-bold" style="background:#b45309;color:#fff;">#3</span>';
                                } elseif ($rk > 0) {
                                    $rkBadge = '<span class="badge bg-light text-dark border rounded-pill px-2">#' . $rk . '</span>';
                                }
                            ?>
                            <tr class="row-peringkat-walas <?= ($rk >= 1 && $rk <= 3) ? 'table-warning bg-opacity-25' : '' ?>">
                                <td class="text-center" style="position:sticky; left:0; z-index:2; background:#fff;"><?= $rkBadge ?></td>
                                <td class="text-muted" style="position:sticky; left:66px; z-index:2; background:#fff;"><code><?= htmlspecialchars($pr['nis'] ?: '-') ?></code></td>
                                <td class="fw-semibold text-dark" style="position:sticky; left:161px; z-index:2; background:#fff; box-shadow:2px 0 4px rgba(0,0,0,0.05);"><?= htmlspecialchars($pr['nama_siswa']) ?></td>
                                <?php foreach ($peringkat_mapel_cols as $mc):
                                    $sc = $pr['scores'][$mc['id_mapel']] ?? null;
                                ?>
                                    <td class="text-center <?= $sc !== null && $sc < 75 ? 'text-danger fw-semibold' : '' ?>">
                                        <?= $sc !== null ? (fmod($sc, 1.0) == 0.0 ? (int)$sc : number_format($sc, 1)) : '<span class="text-muted">-</span>' ?>
                                    </td>
                                <?php endforeach; ?>
                                <td class="text-center fw-bold text-success bg-success-subtle bg-opacity-25">
                                    <?= $pr['jml_mapel'] > 0 ? (fmod($pr['jml_nilai'], 1.0) == 0.0 ? (int)$pr['jml_nilai'] : number_format($pr['jml_nilai'], 1)) : '-' ?>
                                </td>
                                <td class="text-center fw-bold text-primary bg-primary-subtle bg-opacity-25">
                                    <?= $pr['jml_mapel'] > 0 ? number_format($pr['rata_rata'], 2) : '-' ?>
                                </td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

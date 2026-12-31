            <!-- Panel Upload / Import File Rapor Pendidikan -->
            <div class="kr-panel mb-4">
                <div class="kr-panel-head">
                    <div>
                        <h5><i class="bi bi-cloud-upload-fill text-success me-2"></i>Import File Unduhan Rapor Pendidikan (Kemendikdasmen)</h5>
                        <small class="text-muted">Unggah langsung file resmi <code>.xlsx</code>, <code>.xls</code>, atau <code>.csv</code> dari platform Rapor Pendidikan — otomatis membaca Laporan Indikator &amp; Rekomendasi Prioritas PBD.</small>
                    </div>
                </div>
                <div class="p-4">
                    <form id="formImportRapor" enctype="multipart/form-data" class="row g-3 align-items-end">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small">Pilih File Rapor Pendidikan (.xlsx / .xls / .csv) <span class="text-danger">*</span></label>
                            <input type="file" name="file_rapor" id="fileRaporInput" class="form-control form-control-sm" accept=".xlsx,.xls,.csv" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold small">Tahun Rapor (Opsional / Auto)</label>
                            <input type="text" name="tahun_rapor" id="inputTahunRapor" class="form-control form-control-sm" placeholder="Otomatis dari file (mis. 2025)" maxlength="4">
                        </div>
                        <div class="col-md-3">
                            <button type="submit" id="btnImportRapor" class="btn btn-success btn-sm w-100 rounded-pill py-2 fw-bold">
                                <i class="bi bi-file-earmark-arrow-up-fill me-1"></i>Import Rapor Pendidikan
                            </button>
                        </div>
                    </form>
                    <div id="raporImportAlert" class="alert d-none mt-3 mb-0 small"></div>
                </div>
            </div>

            <!-- Ringkasan & Filter Rapor Pendidikan -->
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3">
                    <div class="bg-white border rounded-4 p-3 shadow-sm">
                        <div class="small text-muted fw-bold">Capaian Baik</div>
                        <div class="fs-4 fw-bold text-success"><?= $rp_stat['baik'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="bg-white border rounded-4 p-3 shadow-sm">
                        <div class="small text-muted fw-bold">Capaian Sedang</div>
                        <div class="fs-4 fw-bold text-warning"><?= $rp_stat['sedang'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="bg-white border rounded-4 p-3 shadow-sm">
                        <div class="small text-muted fw-bold">Capaian Kurang</div>
                        <div class="fs-4 fw-bold text-danger"><?= $rp_stat['kurang'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="bg-white border rounded-4 p-3 shadow-sm">
                        <div class="small text-muted fw-bold">Indikator Skor Turun</div>
                        <div class="fs-4 fw-bold text-danger"><?= $rp_stat['turun'] ?></div>
                    </div>
                </div>
            </div>

            <div class="kr-panel">
                <div class="kr-panel-head">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h5 class="me-2"><i class="bi bi-bar-chart-fill text-success me-1"></i>Data Rapor Pendidikan Tahun <?= htmlspecialchars($selected_rp_year) ?></h5>
                        <?php if (!empty($rp_years)): ?>
                        <form method="GET" class="d-inline">
                            <input type="hidden" name="tab" value="rapor">
                            <select name="rp_tahun" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                                <?php foreach ($rp_years as $yr): ?>
                                    <option value="<?= htmlspecialchars($yr) ?>" <?= $yr === $selected_rp_year ? 'selected' : '' ?>>Tahun <?= htmlspecialchars($yr) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <?php if (!empty($daftar_rapor_rek)): ?>
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-bold" onclick="syncPrioritasKeSpmi('<?= htmlspecialchars($selected_rp_year, ENT_QUOTES) ?>')">
                            <i class="bi bi-arrow-repeat me-1"></i>Sinkronkan Prioritas ke SPMI
                        </button>
                        <?php endif; ?>
                        <?php if ($rp_stat['total'] > 0 || !empty($daftar_rapor_rek)): ?>
                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3" onclick="hapusRaporTahun('<?= htmlspecialchars($selected_rp_year, ENT_QUOTES) ?>')">
                            <i class="bi bi-trash me-1"></i>Hapus Tahun <?= htmlspecialchars($selected_rp_year) ?>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="p-3 border-bottom bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <ul class="nav nav-pills nav-sm gap-1" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link active py-1 px-3 small fw-bold" data-bs-toggle="pill" data-bs-target="#sub-rp-laporan" type="button">
                                Laporan Indikator (<?= count($daftar_rapor_indikator) ?>)
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link py-1 px-3 small fw-bold" data-bs-toggle="pill" data-bs-target="#sub-rp-rek" type="button">
                                Rekomendasi Prioritas PBD (<?= count($daftar_rapor_rek) ?>)
                            </button>
                        </li>
                    </ul>
                    <div class="d-flex flex-wrap gap-2">
                        <select id="filterRpKat" class="form-select form-select-sm" style="width:auto;">
                            <option value="">Semua Capaian</option>
                            <option value="Kurang">Kurang</option>
                            <option value="Sedang">Sedang</option>
                            <option value="Baik">Baik</option>
                        </select>
                        <select id="filterRpArah" class="form-select form-select-sm" style="width:auto;">
                            <option value="">Semua Perubahan</option>
                            <option value="Turun">Skor Turun</option>
                            <option value="Naik">Skor Naik</option>
                            <option value="Tetap">Tidak Berubah</option>
                        </select>
                        <input type="search" id="cariRpInput" class="form-control form-control-sm" style="width:200px;" placeholder="Cari kode / indikator...">
                    </div>
                </div>

                <div class="tab-content">
                    <!-- Sub-Tab A: Laporan Indikator -->
                    <div class="tab-pane fade show active" id="sub-rp-laporan">
                        <div class="table-responsive" style="max-height:560px;">
                            <table class="table table-hover align-middle mb-0" id="tabelRaporIndikator">
                                <thead class="table-light small text-uppercase">
                                    <tr>
                                        <th>Kode</th>
                                        <th>Indikator Rapor Pendidikan</th>
                                        <th>Capaian</th>
                                        <th class="text-center">Skor</th>
                                        <th>Perubahan</th>
                                        <th>Peringkat (Prov / Nas)</th>
                                        <th class="text-center">SPMI</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($daftar_rapor_indikator)): ?>
                                        <tr><td colspan="7" class="text-center text-muted py-5">Belum ada data Rapor Pendidikan yang diimpor. Unggah file <code>.xlsx</code> atau <code>.csv</code> Rapor Pendidikan di atas.</td></tr>
                                    <?php else: foreach ($daftar_rapor_indikator as $rp):
                                        $k_cls = $rp['kategori_capaian'] === 'Baik' ? 'success' : ($rp['kategori_capaian'] === 'Sedang' ? 'warning' : ($rp['kategori_capaian'] === 'Kurang' ? 'danger' : 'secondary'));
                                        $a_cls = $rp['arah_perubahan'] === 'Naik' ? 'success' : ($rp['arah_perubahan'] === 'Turun' ? 'danger' : 'secondary');
                                    ?>
                                        <tr data-kat="<?= htmlspecialchars($rp['kategori_capaian']) ?>" data-arah="<?= htmlspecialchars($rp['arah_perubahan']) ?>">
                                            <td class="fw-bold text-success text-nowrap small"><?= htmlspecialchars($rp['kode_indikator']) ?></td>
                                            <td style="max-width:320px;">
                                                <div class="fw-semibold small"><?= htmlspecialchars($rp['nama_indikator']) ?></div>
                                                <?php if (!empty($rp['sumber_data'])): ?>
                                                    <div class="text-muted" style="font-size:0.72rem;"><?= htmlspecialchars($rp['sumber_data']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="badge text-bg-<?= $k_cls ?>"><?= htmlspecialchars($rp['kategori_capaian']) ?></span></td>
                                            <td class="text-center text-nowrap">
                                                <div class="fw-bold"><?= htmlspecialchars($rp['skor_sekarang'] ?: '-') ?></div>
                                                <?php if (!empty($rp['skor_lalu']) && stripos($rp['skor_lalu'], 'tidak tersedia') === false): ?>
                                                    <div class="text-muted" style="font-size:0.72rem;">Lalu: <?= htmlspecialchars($rp['skor_lalu']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="small">
                                                <span class="badge bg-<?= $a_cls ?>-subtle text-<?= $a_cls ?>"><?= htmlspecialchars($rp['perubahan_skor'] ?: '-') ?></span>
                                            </td>
                                            <td class="small text-muted" style="max-width:190px;">
                                                <div>Prov: <?= htmlspecialchars($rp['peringkat_provinsi'] ?: '-') ?></div>
                                                <div>Nas: <?= htmlspecialchars($rp['peringkat_nasional'] ?: '-') ?></div>
                                            </td>
                                            <td class="text-center text-nowrap">
                                                <button type="button" class="btn btn-sm btn-outline-success rounded-pill" onclick="syncSatuKeSpmi(<?= (int)$rp['id_rapor'] ?>)" title="Tambahkan ke Tab SPMI">
                                                    <i class="bi bi-plus-circle me-1"></i>SPMI
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Sub-Tab B: Rekomendasi Prioritas PBD -->
                    <div class="tab-pane fade" id="sub-rp-rek">
                        <div class="table-responsive" style="max-height:560px;">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-uppercase">
                                    <tr>
                                        <th>No</th>
                                        <th>Identifikasi &amp; Skor</th>
                                        <th>Akar Masalah (Level 1 &amp; 2)</th>
                                        <th>Kegiatan Benahi &amp; ARKAS</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($daftar_rapor_rek)): ?>
                                        <tr>
                                            <td colspan="4" class="text-center text-muted py-5">
                                                <div class="mb-2">Belum ada data Rekomendasi Prioritas PBD untuk Tahun <?= htmlspecialchars($selected_rp_year) ?>.</div>
                                                <?php if (!empty($daftar_rapor_indikator)): ?>
                                                    <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-bold" onclick="generateRekomendasiPbd('<?= htmlspecialchars($selected_rp_year, ENT_QUOTES) ?>')">
                                                        <i class="bi bi-magic me-1"></i>Susun Otomatis dari Data Rapor Pendidikan <?= htmlspecialchars($selected_rp_year) ?>
                                                    </button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php else: foreach ($daftar_rapor_rek as $rk): ?>
                                        <tr>
                                            <td class="fw-bold small"><?= (int)$rk['no_urut'] ?></td>
                                            <td style="min-width:190px;">
                                                <div class="fw-bold small text-success"><?= htmlspecialchars($rk['identifikasi']) ?></div>
                                                <span class="badge bg-light text-dark border mt-1"><?= htmlspecialchars($rk['capaian'] ?: '-') ?> &bull; <?= htmlspecialchars($rk['skor'] ?: '-') ?></span>
                                            </td>
                                            <td class="small" style="min-width:210px;">
                                                <div><strong>L1:</strong> <?= htmlspecialchars($rk['akar_level1'] ?: '-') ?></div>
                                                <div class="text-danger"><strong>L2:</strong> <?= htmlspecialchars($rk['akar_level2'] ?: '-') ?></div>
                                            </td>
                                            <td class="small" style="max-width:440px;">
                                                <div class="mb-1"><?= htmlspecialchars($rk['kegiatan_benahi'] ?: '-') ?></div>
                                                <?php if (!empty($rk['kegiatan_arkas'])): ?>
                                                    <div class="p-2 rounded bg-light border text-muted mt-1" style="white-space:pre-line; font-size:0.76rem;"><?= htmlspecialchars(mb_strimwidth($rk['kegiatan_arkas'], 0, 260, '...')) ?></div>
                                                <?php endif; ?>
                                                <?php if (!empty($rk['tautan_referensi'])): ?>
                                                    <a href="<?= htmlspecialchars($rk['tautan_referensi']) ?>" target="_blank" rel="noopener" class="small text-success fw-semibold d-inline-block mt-1">
                                                        <i class="bi bi-box-arrow-up-right me-1"></i>Referensi Rumah Pendidikan
                                                    </a>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

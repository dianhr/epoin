            <!-- KPI Ringkasan RKAS -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="kr-kpi">
                        <div class="small text-muted fw-semibold">Program / Kegiatan RKAS</div>
                        <div class="fs-3 fw-bold text-success"><?= $rkas_stat['total_item'] ?></div>
                        <div class="small text-muted">Berbasis Rapor Tahun <?= htmlspecialchars($selected_rp_year) ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="kr-kpi gold">
                        <div class="small text-muted fw-semibold">Total Estimasi Anggaran</div>
                        <div class="fs-4 fw-bold text-warning">Rp <?= number_format($rkas_stat['total_anggaran'], 0, ',', '.') ?></div>
                        <div class="small text-muted">Seluruh sumber dana</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="kr-kpi blue">
                        <div class="small text-muted fw-semibold">Alokasi BOS Reguler</div>
                        <div class="fs-4 fw-bold text-primary">Rp <?= number_format($rkas_stat['bos_reguler'], 0, ',', '.') ?></div>
                        <div class="small text-muted">Dana BOS Reguler</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="kr-kpi purple">
                        <div class="small text-muted fw-semibold">Disetujui / Terealisasi</div>
                        <div class="fs-3 fw-bold" style="color:#7c3aed;"><?= $rkas_stat['disetujui'] ?> <span class="fs-6 text-muted fw-normal">/ <?= $rkas_stat['total_item'] ?></span></div>
                        <div class="small text-muted">Status persetujuan RKAS</div>
                    </div>
                </div>
            </div>

            <div class="kr-panel">
                <div class="kr-panel-head">
                    <div>
                        <h5><i class="bi bi-cash-coin text-success me-2"></i>Lembar Kerja Rencana RKAS Berbasis Rapor Pendidikan (Tahun <?= htmlspecialchars($selected_rp_year) ?>)</h5>
                        <div class="small text-muted">Turunan langsung dari Identifikasi, Akar Masalah, Kegiatan Benahi &amp; Padanan ARKAS Rapor Pendidikan.</div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 no-print">
                        <form method="POST" class="d-inline" onsubmit="return confirm('Susun otomatis Rencana RKAS untuk SEMUA indikator Rapor Pendidikan Tahun <?= htmlspecialchars($selected_rp_year, ENT_QUOTES) ?> (Merah/Kurang, Kuning/Sedang, Hijau/Baik, dan Lainnya)?');">
                            <input type="hidden" name="action" value="generate_rkas_rapor">
                            <input type="hidden" name="tahun_rapor" value="<?= htmlspecialchars($selected_rp_year) ?>">
                            <input type="hidden" name="tahun_anggaran" value="<?= (int)$selected_rp_year + 1 ?>">
                            <button type="submit" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3">
                                <i class="bi bi-magic me-1"></i>Generate Semua Indikator (<?= $rp_stat['total'] ?>)
                            </button>
                        </form>
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-bold" onclick="openModalRkas()">
                            <i class="bi bi-plus-lg me-1"></i>Tambah Kegiatan RKAS
                        </button>
                        <a href="?export_rkas=1&rp_tahun=<?= urlencode($selected_rp_year) ?>" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold">
                            <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV / Excel
                        </a>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="window.print()">
                            <i class="bi bi-printer me-1"></i>Cetak
                        </button>
                    </div>
                </div>

                <!-- Filter Bar -->
                <div class="p-3 border-bottom bg-light d-flex flex-wrap gap-2 align-items-center no-print">
                    <select id="filterRkasKat" class="form-select form-select-sm" style="width:170px;">
                        <option value="">Semua Capaian Rapor</option>
                        <option value="Kurang">Kurang (Merah)</option>
                        <option value="Sedang">Sedang (Kuning)</option>
                        <option value="Baik">Baik (Hijau)</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                    <select id="filterRkasSumber" class="form-select form-select-sm" style="width:160px;">
                        <option value="">Semua Sumber Dana</option>
                        <option value="BOS Reguler">BOS Reguler</option>
                        <option value="BOPD / BOSDA">BOPD / BOSDA</option>
                        <option value="BOS Kinerja">BOS Kinerja</option>
                        <option value="Komite / Lainnya">Komite / Lainnya</option>
                    </select>
                    <select id="filterRkasTw" class="form-select form-select-sm" style="width:140px;">
                        <option value="">Semua Triwulan</option>
                        <option value="TW 1">TW 1</option>
                        <option value="TW 2">TW 2</option>
                        <option value="TW 3">TW 3</option>
                        <option value="TW 4">TW 4</option>
                        <option value="TW 1-4">TW 1-4</option>
                    </select>
                    <select id="filterRkasStatus" class="form-select form-select-sm" style="width:155px;">
                        <option value="">Semua Status</option>
                        <option value="draft">Draft</option>
                        <option value="diajukan">Diajukan</option>
                        <option value="disetujui">Disetujui</option>
                        <option value="terealisasi">Terealisasi</option>
                    </select>
                    <input type="search" id="cariRkasInput" class="form-control form-control-sm ms-auto" style="max-width:240px;" placeholder="Cari masalah / kegiatan ARKAS...">
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tabelRkasKr">
                        <thead class="table-light small text-uppercase">
                            <tr>
                                <th>No</th>
                                <th>Masalah &amp; SNP</th>
                                <th>Kegiatan Benahi &amp; Padanan ARKAS</th>
                                <th>Sumber &amp; Jadwal</th>
                                <th class="text-end">Vol &amp; Anggaran</th>
                                <th class="text-center">Status</th>
                                <th class="text-center no-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftar_rkas)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-5">
                                        <i class="bi bi-cash-coin fs-2 d-block mb-2 text-success opacity-50"></i>
                                        Belum ada Rencana RKAS untuk Rapor Pendidikan Tahun <strong><?= htmlspecialchars($selected_rp_year) ?></strong>.<br>
                                        Klik tombol <strong>Generate dari Rapor <?= htmlspecialchars($selected_rp_year) ?></strong> di atas untuk menyusun lembar kerja RKAS secara otomatis dari hasil PBD.
                                    </td>
                                </tr>
                            <?php else: $no_rk = 1; foreach ($daftar_rkas as $rkas):
                                $rkas_json = htmlspecialchars(json_encode($rkas), ENT_QUOTES, 'UTF-8');
                                $st_badge_rkas = [
                                    'draft' => 'bg-secondary-subtle text-secondary',
                                    'diajukan' => 'bg-warning-subtle text-warning-emphasis',
                                    'disetujui' => 'bg-primary-subtle text-primary',
                                    'terealisasi' => 'bg-success-subtle text-success',
                                ][$rkas['status']] ?? 'bg-secondary-subtle text-secondary';
                                $kd_rk_u = strtoupper(trim((string)$rkas['kode_indikator']));
                                if ($kd_rk_u === '' && preg_match('/^([A-E]\.\d+(?:\.\d+)?)/i', (string)$rkas['masalah_prioritas'], $m_rk)) {
                                    $kd_rk_u = strtoupper($m_rk[1]);
                                }
                                $kat_rk = $rapor_kat_by_kode[$kd_rk_u]['kategori'] ?? 'Lainnya';
                                $kat_rk_cls = $kat_rk === 'Kurang' ? 'bg-danger text-white' : ($kat_rk === 'Sedang' ? 'bg-warning text-dark' : ($kat_rk === 'Baik' ? 'bg-success text-white' : 'bg-secondary text-white'));
                            ?>
                                <tr data-kat="<?= htmlspecialchars($kat_rk) ?>" data-sumber="<?= htmlspecialchars($rkas['sumber_dana']) ?>" data-tw="<?= htmlspecialchars($rkas['triwulan']) ?>" data-status="<?= htmlspecialchars($rkas['status']) ?>">
                                    <td class="small fw-bold"><?= $no_rk++ ?></td>
                                    <td style="min-width:210px;">
                                        <div class="d-flex flex-wrap gap-1 mb-1">
                                            <span class="badge <?= $kat_rk_cls ?>" style="font-size:0.68rem;"><?= htmlspecialchars($kat_rk) ?></span>
                                            <span class="badge bg-success-subtle text-success" style="font-size:0.68rem;"><?= htmlspecialchars($rkas['standar_snp'] ?: 'SNP') ?></span>
                                        </div>
                                        <div class="fw-bold small text-dark"><?= htmlspecialchars($rkas['masalah_prioritas']) ?></div>
                                        <?php if (!empty($rkas['akar_masalah'])): ?>
                                            <div class="small text-muted" style="font-size:0.74rem;"><?= htmlspecialchars($rkas['akar_masalah']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="min-width:250px;">
                                        <div class="fw-semibold small text-primary"><?= htmlspecialchars($rkas['kegiatan_arkas']) ?></div>
                                        <div class="small text-dark" style="font-size:0.76rem;"><strong>Benahi:</strong> <?= htmlspecialchars($rkas['kegiatan_benahi']) ?></div>
                                        <?php if (!empty($rkas['uraian_belanja'])): ?>
                                            <div class="small text-muted mt-1" style="font-size:0.73rem;"><?= htmlspecialchars($rkas['uraian_belanja']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small text-nowrap">
                                        <span class="badge bg-info-subtle text-info-emphasis"><?= htmlspecialchars($rkas['sumber_dana']) ?></span>
                                        <div class="mt-1 fw-semibold text-dark"><?= htmlspecialchars($rkas['triwulan']) ?> &bull; TA <?= htmlspecialchars($rkas['tahun_anggaran']) ?></div>
                                        <?php if (!empty($rkas['penanggung_jawab'])): ?>
                                            <div class="text-muted" style="font-size:0.73rem;">PJ: <?= htmlspecialchars($rkas['penanggung_jawab']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <div class="fw-bold text-success">Rp <?= number_format((int)$rkas['total_anggaran'], 0, ',', '.') ?></div>
                                        <div class="small text-muted" style="font-size:0.74rem;"><?= (int)$rkas['volume'] ?> <?= htmlspecialchars($rkas['satuan']) ?> &times; Rp <?= number_format((int)$rkas['harga_satuan'], 0, ',', '.') ?></div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?= $st_badge_rkas ?> rounded-pill px-3 text-capitalize"><?= htmlspecialchars($rkas['status']) ?></span>
                                    </td>
                                    <td class="text-center text-nowrap no-print">
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-rkas="<?= $rkas_json ?>" onclick="editRkas(this)" title="Edit Anggaran / Kegiatan">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus item Rencana RKAS ini?');">
                                            <input type="hidden" name="action" value="hapus_rkas">
                                            <input type="hidden" name="id_rkas" value="<?= (int)$rkas['id_rkas'] ?>">
                                            <button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                        <?php if (!empty($daftar_rkas)): ?>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="4" class="text-end">TOTAL ESTIMASI RENCANA RKAS (TAHUN RAPOR <?= htmlspecialchars($selected_rp_year) ?>)</td>
                                <td class="text-end text-success fs-6">Rp <?= number_format($rkas_stat['total_anggaran'], 0, ',', '.') ?></td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

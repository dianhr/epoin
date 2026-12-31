            <div class="row g-2 mb-3">
                <?php foreach ($siklus_ppepp_list as $idx_s => $sk): ?>
                <div class="col-6 col-md">
                    <div class="bg-white border rounded-4 p-3 text-center h-100 shadow-sm">
                        <div class="badge bg-success-subtle text-success rounded-pill mb-1">Tahap <?= $idx_s + 1 ?></div>
                        <div class="fw-bold small"><?= htmlspecialchars($sk) ?></div>
                        <div class="fs-5 fw-bold text-success"><?= (int)$spmi_siklus_count[$sk] ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- MAPPING SPMI (8 SNP) BERDASARKAN INDIKATOR RAPOR PENDIDIKAN TAB 1 -->
            <div class="kr-panel mb-4">
                <div class="kr-panel-head">
                    <div>
                        <h5><i class="bi bi-diagram-2-fill text-success me-2"></i>Mapping SPMI (8 SNP) Berdasarkan Indikator Rapor Pendidikan Tahun <?= htmlspecialchars($selected_rp_year) ?></h5>
                        <small class="text-muted">Pemetaan otomatis indikator dari Tab 1 (Rapor Pendidikan) ke 8 Standar Nasional Pendidikan sebagai dasar penetapan &amp; pembenahan SPMI.</small>
                    </div>
                    <?php if (!empty($daftar_rapor_indikator)): ?>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3" onclick="syncMappingSpmi('<?= htmlspecialchars($selected_rp_year, ENT_QUOTES) ?>', '', 'kurang_sedang')">
                            <i class="bi bi-magic me-1"></i>Petakan Semua Kurang &amp; Sedang
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-success fw-bold rounded-pill px-3" onclick="syncMappingSpmi('<?= htmlspecialchars($selected_rp_year, ENT_QUOTES) ?>', '', 'semua')">
                            <i class="bi bi-arrow-repeat me-1"></i>Petakan Semua Indikator
                        </button>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if (empty($daftar_rapor_indikator)): ?>
                    <div class="p-4 text-center text-muted small">
                        Belum ada data Rapor Pendidikan di Tab 1. Silakan impor file Rapor Pendidikan pada <strong>Tab 1 (Rapor Pendidikan)</strong> agar matriks mapping 8 SNP otomatis terisi.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small text-uppercase">
                                <tr>
                                    <th style="min-width:210px;">Standar Nasional Pendidikan</th>
                                    <th class="text-center" style="width:120px;">Rerata Skor</th>
                                    <th>Indikator Rapor Pendidikan Terpetakan</th>
                                    <th class="text-center" style="width:120px;">Di SPMI</th>
                                    <th class="text-center" style="width:130px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($snp_rapor_map as $snp_name => $info):
                                    $cnt_it = count($info['items']);
                                    $avg_s = $info['cnt_skor'] > 0 ? round($info['sum_skor'] / $info['cnt_skor'], 1) : 0;
                                    $avg_cls = $avg_s >= 70 ? 'success' : ($avg_s >= 50 ? 'warning' : ($cnt_it > 0 ? 'danger' : 'secondary'));
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold small text-dark"><?= htmlspecialchars($snp_name) ?></div>
                                        <div class="mt-1 d-flex flex-wrap gap-1" style="font-size:0.7rem;">
                                            <span class="badge bg-success-subtle text-success">Baik: <?= $info['baik'] ?></span>
                                            <span class="badge bg-warning-subtle text-warning">Sedang: <?= $info['sedang'] ?></span>
                                            <span class="badge bg-danger-subtle text-danger">Kurang: <?= $info['kurang'] ?></span>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($info['cnt_skor'] > 0): ?>
                                            <div class="fw-bold text-<?= $avg_cls ?>"><?= $avg_s ?></div>
                                            <div class="progress rounded-pill mt-1" style="height:6px;">
                                                <div class="progress-bar bg-<?= $avg_cls ?>" style="width:<?= min(100, $avg_s) ?>%;"></div>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($cnt_it === 0): ?>
                                            <span class="text-muted small fst-italic">Belum ada indikator Rapor terpetakan pada standar ini.</span>
                                        <?php else: ?>
                                            <div class="d-flex flex-wrap gap-1">
                                                <?php foreach ($info['items'] as $it):
                                                    $b_cls = $it['kategori_capaian'] === 'Baik' ? 'success' : ($it['kategori_capaian'] === 'Sedang' ? 'warning' : ($it['kategori_capaian'] === 'Kurang' ? 'danger' : 'secondary'));
                                                    $in_spmi = isset($spmi_existing_codes[$it['kode_indikator']]);
                                                ?>
                                                    <span class="badge bg-<?= $b_cls ?>-subtle text-<?= $b_cls ?> border border-<?= $b_cls ?>-subtle"
                                                          style="font-size:0.72rem; font-weight:600; cursor:pointer;"
                                                          title="<?= htmlspecialchars($it['nama_indikator'] . ' | Skor: ' . ($it['skor_sekarang'] ?: '-') . ' | ' . ($it['perubahan_skor'] ?: '-')) ?>"
                                                          onclick="syncSatuKeSpmi(<?= (int)$it['id_rapor'] ?>)">
                                                        <?= $in_spmi ? '<i class="bi bi-check-circle-fill me-1"></i>' : '' ?>
                                                        <?= htmlspecialchars($it['kode_indikator']) ?>
                                                        <?= $it['skor_sekarang'] !== '' && stripos($it['skor_sekarang'], 'tidak') === false ? '(' . htmlspecialchars($it['skor_sekarang']) . ')' : '' ?>
                                                        <?= $it['arah_perubahan'] === 'Turun' ? '▼' : '' ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center small fw-bold">
                                        <span class="badge <?= $info['mapped_spmi'] > 0 ? 'bg-success' : 'bg-secondary' ?> rounded-pill px-3">
                                            <?= $info['mapped_spmi'] ?> / <?= $cnt_it ?>
                                        </span>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <?php if ($cnt_it > 0): ?>
                                            <button type="button" class="btn btn-sm btn-outline-success rounded-pill"
                                                    onclick="syncMappingSpmi('<?= htmlspecialchars($selected_rp_year, ENT_QUOTES) ?>', '<?= htmlspecialchars($snp_name, ENT_QUOTES) ?>', 'semua')">
                                                <i class="bi bi-plus-circle me-1"></i>Petakan
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="kr-panel">
                <div class="kr-panel-head">
                    <div>
                        <h5><i class="bi bi-patch-check-fill text-success me-2"></i>Sistem Penjaminan Mutu Internal (SPMI)</h5>
                        <small class="text-muted">Pemantauan 8 Standar Nasional Pendidikan berbasis siklus PPEPP.</small>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <select id="filterSpmiSiklus" class="form-select form-select-sm" style="width:auto;">
                            <option value="">Semua Siklus PPEPP</option>
                            <?php foreach ($siklus_ppepp_list as $sk): ?><option><?= htmlspecialchars($sk) ?></option><?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-bold" onclick="openModalSpmi()">
                            <i class="bi bi-plus-lg me-1"></i>Tambah Indikator SPMI
                        </button>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tabelSpmi">
                        <thead class="table-light small text-uppercase">
                            <tr>
                                <th>Standar SNP &amp; Siklus</th>
                                <th>Indikator &amp; Target Mutu</th>
                                <th style="min-width:140px;">Capaian</th>
                                <th>PJ &amp; Bukti</th>
                                <th>Status</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftar_spmi)): ?>
                                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada indikator SPMI. Klik "Tambah Indikator SPMI" untuk mulai menyusun siklus PPEPP.</td></tr>
                            <?php else: foreach ($daftar_spmi as $sp):
                                $sp_st = $sp['status'];
                                $sp_cls = $sp_st === 'tercapai' ? 'success' : ($sp_st === 'tindak_lanjut' ? 'danger' : ($sp_st === 'proses' ? 'warning' : 'secondary'));
                                $sp_json = htmlspecialchars(json_encode($sp), ENT_QUOTES, 'UTF-8');
                            ?>
                                <tr data-siklus="<?= htmlspecialchars($sp['siklus_ppepp']) ?>">
                                    <td class="small">
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($sp['standar_snp']) ?></div>
                                        <span class="badge bg-success-subtle text-success mt-1"><?= htmlspecialchars($sp['siklus_ppepp']) ?></span>
                                    </td>
                                    <td style="max-width:320px;">
                                        <div class="fw-semibold small"><?= htmlspecialchars($sp['indikator']) ?></div>
                                        <?php if (!empty($sp['target_mutu'])): ?>
                                            <div class="small text-muted">Target: <?= htmlspecialchars($sp['target_mutu']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="d-flex justify-content-between small fw-bold mb-1">
                                            <span><?= (int)$sp['capaian_persen'] ?>%</span>
                                        </div>
                                        <div class="progress rounded-pill" style="height:8px;">
                                            <div class="progress-bar bg-<?= (int)$sp['capaian_persen'] >= 80 ? 'success' : ((int)$sp['capaian_persen'] >= 50 ? 'warning' : 'danger') ?>" style="width:<?= (int)$sp['capaian_persen'] ?>%;"></div>
                                        </div>
                                    </td>
                                    <td class="small">
                                        <div><i class="bi bi-person me-1"></i><?= htmlspecialchars($sp['penanggung_jawab'] ?: '-') ?></div>
                                        <?php if (!empty($sp['bukti_dokumen'])): ?>
                                            <div class="text-muted text-truncate" style="max-width:180px;"><i class="bi bi-file-earmark-check me-1"></i><?= htmlspecialchars($sp['bukti_dokumen']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge text-bg-<?= $sp_cls ?>"><?= ucfirst(str_replace('_', ' ', $sp_st)) ?></span></td>
                                    <td class="text-center text-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-spmi="<?= $sp_json ?>" onclick="editSpmi(this)"><i class="bi bi-pencil"></i></button>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus indikator SPMI ini?');">
                                            <input type="hidden" name="action" value="hapus_spmi">
                                            <input type="hidden" name="id_spmi" value="<?= (int)$sp['id_spmi'] ?>">
                                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

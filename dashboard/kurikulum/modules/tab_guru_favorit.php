            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-body p-3 p-md-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                        <div>
                            <h5 class="fw-bold mb-1 text-dark">
                                <i class="bi bi-star-fill text-warning me-2"></i>Rekap Guru Favorit Bulan Ini
                            </h5>
                            <div class="small text-muted">
                                Rekap pilihan siswa dari menu <strong>Kotak Saran</strong> pada periode <strong><?= htmlspecialchars($gf_periode_label) ?></strong>.
                            </div>
                        </div>
                        <form method="GET" action="index.php" class="d-flex align-items-center gap-2 flex-wrap">
                            <input type="hidden" name="tab" value="guru_favorit">
                            <label for="gf_bulan" class="small fw-semibold text-muted mb-0">Periode:</label>
                            <select name="gf_bulan" id="gf_bulan" class="form-select form-select-sm" style="min-width: 190px;" onchange="this.form.submit()">
                                <?php foreach ($gf_bulan_opts as $optYm): ?>
                                    <option value="<?= htmlspecialchars($optYm) ?>" <?= $gf_bulan === $optYm ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($gf_fmt_bulan($optYm)) ?><?= $optYm === $gf_bulan_aktif ? ' (Bulan Ini)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                                <option value="all" <?= $gf_bulan === 'all' ? 'selected' : '' ?>>Semua Bulan</option>
                            </select>
                        </form>
                    </div>

                    <!-- KPI Ringkas -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <div class="p-3 rounded-3 border bg-light h-100">
                                <div class="small text-muted fw-semibold text-uppercase" style="font-size:0.72rem;">Total Suara Masuk</div>
                                <div class="fs-3 fw-bold text-primary mt-1"><?= number_format($gf_total_suara) ?></div>
                                <div class="small text-muted">Dari <?= number_format($gf_total_siswa_unik) ?> siswa unik</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 rounded-3 border bg-light h-100">
                                <div class="small text-muted fw-semibold text-uppercase" style="font-size:0.72rem;">Guru Terpilih</div>
                                <div class="fs-3 fw-bold text-success mt-1"><?= number_format(count($gf_rekap_rows)) ?></div>
                                <div class="small text-muted">Guru mendapat apresiasi siswa</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 rounded-3 border h-100" style="background:linear-gradient(135deg,#fefce8,#fef3c7); border-color:#fde68a !important;">
                                <div class="small fw-semibold text-uppercase" style="font-size:0.72rem; color:#92400e;">Peringkat #1 (Terfavorit)</div>
                                <?php if (!empty($gf_rekap_rows)): ?>
                                    <div class="fs-5 fw-bold text-dark mt-1 text-truncate" title="<?= htmlspecialchars($gf_rekap_rows[0]['nama_guru']) ?>">
                                        <i class="bi bi-trophy-fill text-warning me-1"></i><?= htmlspecialchars($gf_rekap_rows[0]['nama_guru']) ?>
                                    </div>
                                    <div class="small" style="color:#92400e;">
                                        <?= number_format((int)$gf_rekap_rows[0]['total_suara']) ?> suara (<?= $gf_total_suara > 0 ? number_format(((int)$gf_rekap_rows[0]['total_suara'] / $gf_total_suara) * 100, 1) : '0.0' ?>%)
                                    </div>
                                <?php else: ?>
                                    <div class="fs-6 fw-semibold text-muted mt-2">Belum ada suara</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($gf_rekap_rows)): ?>
                        <!-- Top 3 Podium -->
                        <div class="row g-3 mb-4">
                            <?php
                            $gf_podium_styles = [
                                0 => ['bg' => '#fef9c3', 'bd' => '#facc15', 'fg' => '#854d0e', 'lbl' => 'Juara 1'],
                                1 => ['bg' => '#f1f5f9', 'bd' => '#94a3b8', 'fg' => '#334155', 'lbl' => 'Juara 2'],
                                2 => ['bg' => '#ffedd5', 'bd' => '#fb923c', 'fg' => '#9a3412', 'lbl' => 'Juara 3'],
                            ];
                            foreach (array_slice($gf_rekap_rows, 0, 3) as $pIdx => $pRow):
                                $ps = $gf_podium_styles[$pIdx];
                                $pPct = $gf_total_suara > 0 ? round(((int)$pRow['total_suara'] / $gf_total_suara) * 100, 1) : 0;
                            ?>
                            <div class="col-md-4">
                                <div class="p-3 rounded-3 h-100" style="background:<?= $ps['bg'] ?>; border:1.5px solid <?= $ps['bd'] ?>;">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="badge rounded-pill" style="background:<?= $ps['bd'] ?>; color:#fff;"><?= $ps['lbl'] ?></span>
                                        <span class="fw-bold small" style="color:<?= $ps['fg'] ?>;"><?= number_format((int)$pRow['total_suara']) ?> suara (<?= $pPct ?>%)</span>
                                    </div>
                                    <div class="fw-bold text-dark fs-6 mt-2"><?= htmlspecialchars($pRow['nama_guru']) ?></div>
                                    <div class="small text-muted mt-1">
                                        <?= (int)$pRow['siswa_unik'] ?> siswa unik &bull; <?= (int)$pRow['jml_kelas'] ?> kelas &bull; Kenyamanan: <strong><?= number_format((float)$pRow['avg_kenyamanan'], 2) ?>/5</strong>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Tabel Peringkat Lengkap -->
                        <div class="table-responsive mb-4">
                            <table class="table table-hover align-middle small mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-center" style="width:65px;">Peringkat</th>
                                        <th>Nama Guru</th>
                                        <th style="width:240px;">Perolehan Suara</th>
                                        <th class="text-center">Siswa Unik</th>
                                        <th class="text-center">Lintas Kelas</th>
                                        <th class="text-center">Rata-rata Kenyamanan</th>
                                        <th class="text-nowrap">Terakhir Dipilih</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $gf_max_suara = max(1, (int)$gf_rekap_rows[0]['total_suara']);
                                    foreach ($gf_rekap_rows as $idx => $gr):
                                        $suara = (int)$gr['total_suara'];
                                        $pctTot = $gf_total_suara > 0 ? round(($suara / $gf_total_suara) * 100, 1) : 0;
                                        $pctBar = round(($suara / $gf_max_suara) * 100);
                                        $rankBadge = $idx === 0 ? 'bg-warning text-dark' : ($idx === 1 ? 'bg-secondary' : ($idx === 2 ? 'bg-danger-subtle text-danger-emphasis' : 'bg-light text-dark border'));
                                    ?>
                                    <tr>
                                        <td class="text-center">
                                            <span class="badge rounded-pill <?= $rankBadge ?>">#<?= $idx + 1 ?></span>
                                        </td>
                                        <td class="fw-semibold text-dark"><?= htmlspecialchars($gr['nama_guru']) ?></td>
                                        <td>
                                            <div class="d-flex justify-content-between small mb-1">
                                                <strong><?= number_format($suara) ?> suara</strong>
                                                <span class="text-muted"><?= $pctTot ?>%</span>
                                            </div>
                                            <div class="progress rounded-pill" style="height:7px; background:#e2e8f0;">
                                                <div class="progress-bar rounded-pill" style="width:<?= $pctBar ?>%; background:linear-gradient(90deg,#f59e0b,#10b981);"></div>
                                            </div>
                                        </td>
                                        <td class="text-center"><?= number_format((int)$gr['siswa_unik']) ?></td>
                                        <td class="text-center"><?= number_format((int)$gr['jml_kelas']) ?> kelas</td>
                                        <td class="text-center">
                                            <span class="badge bg-success-subtle text-success rounded-pill">
                                                <?= number_format((float)$gr['avg_kenyamanan'], 2) ?> / 5
                                            </span>
                                        </td>
                                        <td class="text-nowrap text-muted">
                                            <?= !empty($gr['terakhir_dipilih']) ? date('d M Y H:i', strtotime($gr['terakhir_dipilih'])) : '-' ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-light border text-center py-4 text-muted mb-4">
                            <i class="bi bi-star fs-3 d-block mb-2 text-warning"></i>
                            Belum ada data pilihan <strong>Guru Favorit Bulan Ini</strong> untuk periode <strong><?= htmlspecialchars($gf_periode_label) ?></strong>.
                        </div>
                    <?php endif; ?>

                    <!-- Masukan & Apresiasi Terbaru -->
                    <?php if (!empty($gf_recent_votes)): ?>
                        <div class="border-top pt-3">
                            <h6 class="fw-bold text-dark mb-3">
                                <i class="bi bi-chat-quote-fill text-success me-2"></i>Apresiasi &amp; Masukan Siswa Terbaru (25 Terakhir)
                            </h6>
                            <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                                <table class="table table-sm table-hover align-middle small mb-0">
                                    <thead class="table-light" style="position: sticky; top: 0; z-index: 2;">
                                        <tr>
                                            <th class="text-nowrap">Waktu</th>
                                            <th>Siswa / Kelas</th>
                                            <th>Guru Favorit</th>
                                            <th>Mapel / Situasi</th>
                                            <th>Masukan untuk Guru</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($gf_recent_votes as $rv): ?>
                                        <tr>
                                            <td class="text-nowrap text-muted"><?= date('d M Y H:i', strtotime($rv['created_at'])) ?></td>
                                            <td>
                                                <?php if (!empty($rv['is_anonim'])): ?>
                                                    <span class="badge bg-secondary-subtle text-secondary">Anonim</span>
                                                <?php else: ?>
                                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($rv['nama_siswa'] ?: '-') ?></div>
                                                <?php endif; ?>
                                                <div class="text-muted" style="font-size:0.74rem;"><?= htmlspecialchars($rv['nama_kelas'] ?: '-') ?></div>
                                            </td>
                                            <td>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                    <i class="bi bi-star-fill me-1"></i><?= htmlspecialchars($rv['nama_guru']) ?>
                                                </span>
                                            </td>
                                            <td class="text-muted"><?= htmlspecialchars($rv['mapel_terkait'] ?: '-') ?></td>
                                            <td><?= !empty($rv['saran_masukan']) ? nl2br(htmlspecialchars($rv['saran_masukan'])) : '<span class="text-muted fst-italic">-</span>' ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="kr-panel">
                <div class="kr-panel-head">
                    <div>
                        <h5><i class="bi bi-table text-success me-2"></i>Leger Nilai Siswa</h5>
                        <small class="text-muted">Peringkat &amp; rata-rata nilai siswa per kelas dan semester dari <code>tb_leger_nilai</code>.</small>
                    </div>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <form method="GET" class="d-flex flex-wrap gap-2">
                            <input type="hidden" name="tab" value="eval_leger">
                            <select name="leger_kelas" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                                <?php foreach ($daftar_kelas as $kl): ?>
                                    <option value="<?= (int)$kl['id_kelas'] ?>" <?= $eval_leger_kelas === (int)$kl['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="leger_sem" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                                <?php for ($sm = 1; $sm <= 6; $sm++): ?>
                                    <option value="<?= $sm ?>" <?= $eval_leger_sem === $sm ? 'selected' : '' ?>>Semester <?= $sm ?></option>
                                <?php endfor; ?>
                            </select>
                        </form>
                        <a href="../../pages/leger/index.php<?= $eval_leger_kelas > 0 ? '?filter_kelas=' . (int)$eval_leger_kelas . '&from=kurikulum' : '?from=kurikulum' ?>" class="btn btn-sm btn-success rounded-pill px-3 fw-bold"><i class="bi bi-box-arrow-up-right me-1"></i>Leger Lengkap</a>
                    </div>
                </div>
                <div class="table-responsive" style="max-height:520px;">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-uppercase">
                            <tr>
                                <th class="text-center" style="width:50px;">No</th>
                                <th>Nama Siswa</th>
                                <th>NIS</th>
                                <th class="text-center">Mapel Terisi</th>
                                <?php if ($eval_leger_sem === $eval_pkl_sem_target): ?>
                                    <th class="text-center">Nilai PKL</th>
                                <?php endif; ?>
                                <th class="text-center">Total Nilai</th>
                                <th class="text-center">Rata-rata</th>
                                <th class="text-center">Rank</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($eval_leger_rows)): ?>
                                <tr><td colspan="<?= $eval_leger_sem === $eval_pkl_sem_target ? 8 : 7 ?>" class="text-center text-muted py-4">Belum ada data leger pada kelas/semester ini.</td></tr>
                            <?php else: $no_lg = 1; foreach ($eval_leger_rows as $lr): ?>
                                <tr>
                                    <td class="text-center text-muted"><?= $no_lg++ ?></td>
                                    <td class="fw-semibold"><?= htmlspecialchars($lr['nama_siswa']) ?></td>
                                    <td class="small text-muted"><?= htmlspecialchars($lr['nis'] ?: '-') ?></td>
                                    <td class="text-center"><?= (int)$lr['jml_mapel'] ?></td>
                                    <?php if ($eval_leger_sem === $eval_pkl_sem_target): ?>
                                        <td class="text-center">
                                            <?php if ($lr['nilai_pkl'] !== null && (float)$lr['nilai_pkl'] > 0): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2"><?= number_format((float)$lr['nilai_pkl'], 0) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                    <td class="text-center"><?= $lr['total_nilai'] !== null ? number_format((float)$lr['total_nilai'], 1) : '-' ?></td>
                                    <td class="text-center fw-bold text-success"><?= $lr['rata_rata'] !== null ? number_format((float)$lr['rata_rata'], 2) : '-' ?></td>
                                    <td class="text-center fw-bold">
                                        <?php if ($lr['rank'] !== null): ?>
                                            <span class="badge rounded-pill <?= $lr['rank'] <= 3 ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>">#<?= (int)$lr['rank'] ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

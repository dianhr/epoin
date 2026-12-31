            <!-- Panel Generator -->
            <div class="kr-panel mb-4 no-print">
                <div class="kr-panel-head">
                    <div>
                        <h5><i class="bi bi-cpu-fill text-success me-2"></i>Aplikasi Generate Jadwal Pelajaran Otomatis (Bebas Bentrok)</h5>
                        <small class="text-muted">Menyusun jadwal secara otomatis berdasarkan Mapping Pengampu &amp; JP/Minggu dengan jaminan 0 bentrok guru dan kelas.</small>
                    </div>
                </div>
                <div class="p-4">
                    <form id="formGenerateJadwal" class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label fw-bold small">Tahun Ajaran</label>
                            <input type="text" name="tahun_ajaran" id="gen_ta" class="form-control form-control-sm" value="<?= htmlspecialchars($jadwal_ta) ?>" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-bold small">Semester</label>
                            <select name="semester" id="gen_sem" class="form-select form-select-sm">
                                <option value="1" <?= $jadwal_sem === 1 ? 'selected' : '' ?>>Ganjil (1)</option>
                                <option value="2" <?= $jadwal_sem === 2 ? 'selected' : '' ?>>Genap (2)</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-bold small">Jam / Hari</label>
                            <input type="number" name="jam_per_hari" class="form-control form-control-sm" min="4" max="14" value="10">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-bold small">Jam Khusus Jumat</label>
                            <input type="number" name="jam_jumat" class="form-control form-control-sm" min="2" max="12" value="6">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold small">Target Kelas</label>
                            <select name="target_kelas" id="gen_target_kelas" class="form-select form-select-sm">
                                <option value="0">Semua Kelas (<?= count($daftar_kelas) ?>)</option>
                                <?php foreach ($daftar_kelas as $kl): ?>
                                    <option value="<?= (int)$kl['id_kelas'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small d-block">Hari Aktif Belajar</label>
                            <div class="d-flex flex-wrap gap-3 small">
                                <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] as $hr): ?>
                                    <label class="d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                                        <input type="checkbox" name="hari_aktif[]" value="<?= $hr ?>" <?= $hr !== 'Sabtu' ? 'checked' : '' ?>>
                                        <span><?= $hr ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="col-md-6 d-flex flex-wrap gap-2 justify-content-md-end">
                            <button type="submit" id="btnRunGenerate" class="btn btn-success rounded-pill px-4 fw-bold">
                                <i class="bi bi-magic me-1"></i>Generate Jadwal Otomatis
                            </button>
                            <button type="button" class="btn btn-outline-danger rounded-pill px-3" onclick="resetJadwal()">
                                <i class="bi bi-trash me-1"></i>Reset
                            </button>
                            <button type="button" class="btn btn-outline-dark rounded-pill px-3" onclick="window.print()">
                                <i class="bi bi-printer me-1"></i>Cetak
                            </button>
                        </div>
                    </form>
                    <div id="genResultAlert" class="alert d-none mt-3 mb-0 small"></div>
                </div>
            </div>

            <!-- Matriks Hasil Jadwal -->
            <div class="kr-panel">
                <div class="kr-panel-head">
                    <div>
                        <h5><i class="bi bi-table text-success me-2"></i>Matriks Jadwal Pelajaran — TA <?= htmlspecialchars($jadwal_ta) ?> (Semester <?= $jadwal_sem ?>)</h5>
                    </div>
                    <form method="GET" class="d-flex flex-wrap gap-2 align-items-center no-print">
                        <input type="hidden" name="tab" value="jadwal">
                        <input type="hidden" name="j_ta" value="<?= htmlspecialchars($jadwal_ta) ?>">
                        <input type="hidden" name="j_sem" value="<?= $jadwal_sem ?>">
                        <select name="j_mode" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                            <option value="kelas" <?= $jadwal_mode === 'kelas' ? 'selected' : '' ?>>Lihat Per Kelas</option>
                            <option value="guru" <?= $jadwal_mode === 'guru' ? 'selected' : '' ?>>Lihat Per Guru</option>
                        </select>
                        <?php if ($jadwal_mode === 'kelas'): ?>
                            <select name="j_kelas" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                                <?php foreach ($daftar_kelas as $kl): ?>
                                    <option value="<?= (int)$kl['id_kelas'] ?>" <?= $jadwal_kelas_id === (int)$kl['id_kelas'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($kl['nama_kelas']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <select name="j_guru" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                                <?php foreach ($daftar_guru as $gr): ?>
                                    <option value="<?= (int)$gr['id_guru'] ?>" <?= $jadwal_guru_id === (int)$gr['id_guru'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($gr['nama_guru']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </form>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-light text-center small text-uppercase">
                            <tr>
                                <th style="width:76px;">Jam Ke</th>
                                <?php foreach ($jadwal_days_used as $hd): ?>
                                    <th><?= htmlspecialchars($hd) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php for ($jam = 1; $jam <= $jadwal_max_jam; $jam++): ?>
                            <tr>
                                <td class="text-center fw-bold bg-light small">JP <?= $jam ?></td>
                                <?php foreach ($jadwal_days_used as $hd):
                                    $cell = $jadwal_matrix[$hd][$jam] ?? null;
                                ?>
                                <td style="min-width:145px;">
                                    <?php if ($cell): ?>
                                        <div class="jadwal-cell">
                                            <strong><?= htmlspecialchars($cell['nama_mapel'] ?? '-') ?></strong>
                                            <span><?= htmlspecialchars($cell['sub_label'] ?? '-') ?></span>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-center text-muted small opacity-25">&mdash;</div>
                                    <?php endif; ?>
                                </td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>
                </div>
            </div>

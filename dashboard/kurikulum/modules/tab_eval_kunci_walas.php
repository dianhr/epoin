            <div class="kr-panel">
                <div class="kr-panel-head flex-wrap gap-2">
                    <div>
                        <h5><i class="bi bi-lock-fill text-danger me-2"></i>Kunci Pengiriman Nilai Wali Kelas</h5>
                        <small class="text-muted">Atur akses input &amp; pengiriman nilai pada <code>guru/input_nilai_walas.php</code> dengan 3 opsi kebijakan.</small>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <?php if ($kunci_walas_mode === 'dikunci_semua'): ?>
                            <span class="badge rounded-pill bg-danger px-3 py-2 fw-semibold">
                                <i class="bi bi-lock-fill me-1"></i>Status Aktif: Walas Dikunci (Semua)
                            </span>
                        <?php elseif ($kunci_walas_mode === 'tertentu'): ?>
                            <span class="badge rounded-pill bg-warning text-dark px-3 py-2 fw-semibold">
                                <i class="bi bi-person-check-fill me-1"></i>Status Aktif: Dibuka untuk <?= count($kunci_walas_allowed_ids) ?> Walas Tertentu
                            </span>
                        <?php else: ?>
                            <span class="badge rounded-pill bg-success px-3 py-2 fw-semibold">
                                <i class="bi bi-unlock-fill me-1"></i>Status Aktif: Walas Semua Dibuka
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="p-3 p-md-4">
                    <form method="POST" id="formKunciWalasMode">
                        <input type="hidden" name="action" value="kunci_walas_simpan_mode">

                        <!-- 3 OPSI KEBIJAKAN KUNCI NILAI WALAS -->
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="d-block border rounded-4 p-3 h-100 cursor-pointer kr-kunci-opt <?= $kunci_walas_mode === 'dikunci_semua' ? 'border-danger bg-danger-subtle' : 'bg-light' ?>" style="cursor:pointer;">
                                    <div class="d-flex align-items-start gap-2">
                                        <input type="radio" name="kunci_mode" value="dikunci_semua" class="form-check-input mt-1" <?= $kunci_walas_mode === 'dikunci_semua' ? 'checked' : '' ?>>
                                        <div>
                                            <div class="fw-bold text-danger"><i class="bi bi-lock-fill me-1"></i>1. Walas Dikunci</div>
                                            <div class="small text-muted mt-1">Seluruh wali kelas dikunci dan tidak dapat mengirim atau mengubah nilai rapor.</div>
                                        </div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="d-block border rounded-4 p-3 h-100 cursor-pointer kr-kunci-opt <?= $kunci_walas_mode === 'tertentu' ? 'border-warning bg-warning-subtle' : 'bg-light' ?>" style="cursor:pointer;">
                                    <div class="d-flex align-items-start gap-2">
                                        <input type="radio" name="kunci_mode" value="tertentu" class="form-check-input mt-1" <?= $kunci_walas_mode === 'tertentu' ? 'checked' : '' ?>>
                                        <div>
                                            <div class="fw-bold text-warning-emphasis"><i class="bi bi-person-check-fill me-1"></i>2. Dibuka untuk Walas Tertentu</div>
                                            <div class="small text-muted mt-1">Semua walas dikunci, kecuali kelas/walas tertentu yang dicentang pada daftar di bawah.</div>
                                        </div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="d-block border rounded-4 p-3 h-100 cursor-pointer kr-kunci-opt <?= $kunci_walas_mode === 'semua_dibuka' ? 'border-success bg-success-subtle' : 'bg-light' ?>" style="cursor:pointer;">
                                    <div class="d-flex align-items-start gap-2">
                                        <input type="radio" name="kunci_mode" value="semua_dibuka" class="form-check-input mt-1" <?= $kunci_walas_mode === 'semua_dibuka' ? 'checked' : '' ?>>
                                        <div>
                                            <div class="fw-bold text-success"><i class="bi bi-unlock-fill me-1"></i>3. Walas Semua Dibuka</div>
                                            <div class="small text-muted mt-1">Seluruh wali kelas diizinkan mengakses, mengirim, dan memperbarui nilai rapor.</div>
                                        </div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- CATATAN & TOMBOL SIMPAN -->
                        <div class="rounded-4 border bg-light p-3 mb-3">
                            <div class="row g-2 align-items-end">
                                <div class="col-md-8">
                                    <label for="krKunciAlasanGlobal" class="form-label small fw-semibold mb-1">Catatan / Pesan untuk Wali Kelas yang Terkunci (Opsional)</label>
                                    <input type="text" name="alasan" id="krKunciAlasanGlobal" class="form-control form-control-sm"
                                           value="<?= htmlspecialchars($kunci_walas_cfg['alasan']) ?>"
                                           placeholder="Contoh: Batas waktu pengiriman nilai rapor telah ditutup oleh Bidang Kurikulum">
                                </div>
                                <div class="col-md-4 text-md-end">
                                    <button type="submit" class="btn btn-success btn-sm rounded-pill px-4 fw-bold w-100 w-md-auto">
                                        <i class="bi bi-save-fill me-1"></i>Simpan Pengaturan Kunci
                                    </button>
                                </div>
                            </div>
                            <?php if ($kunci_walas_cfg['updated_at'] !== ''): ?>
                                <div class="small text-muted mt-2">
                                    <i class="bi bi-clock-history me-1"></i>Terakhir diperbarui oleh <strong><?= htmlspecialchars($kunci_walas_cfg['updated_by'] ?: 'Kurikulum') ?></strong> pada <?= date('d/m/Y H:i', strtotime($kunci_walas_cfg['updated_at'])) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- DAFTAR PILIH WALAS TERTENTU (TAMPIL SAAT OPSI 2 DIPILIH) -->
                        <div id="krKunciTertentuWrap" class="<?= $kunci_walas_mode === 'tertentu' ? '' : 'd-none' ?>">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div class="fw-bold small text-dark">
                                    <i class="bi bi-check2-square text-success me-1"></i>Pilih Kelas / Wali Kelas yang Dibuka Aksesnya
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill ms-1" id="krKunciSelectedCount"><?= count($kunci_walas_allowed_ids) ?> dipilih</span>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <input type="search" id="krKunciSearch" class="form-control form-control-sm" style="width:210px;" placeholder="Cari kelas / jurusan / walas...">
                                    <select id="krKunciJurusan" class="form-select form-select-sm" style="width:auto;">
                                        <option value="">Semua Jurusan</option>
                                        <?php foreach ($daftar_jurusan as $jr): ?>
                                            <option value="<?= (int)$jr['id_jurusan'] ?>"><?= htmlspecialchars($jr['nama_jurusan']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" class="btn btn-outline-success btn-sm" id="krKunciCheckAll">Pilih Tampak</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" id="krKunciUncheckAll">Kosongkan</button>
                                </div>
                            </div>

                            <div class="table-responsive border rounded-3" style="max-height:460px;">
                                <table class="table table-hover table-striped align-middle mb-0 small" id="tabelKunciWalasKr">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-center" style="width:55px;">Buka</th>
                                            <th>Kelas</th>
                                            <th>Jurusan</th>
                                            <th>Wali Kelas</th>
                                            <th class="text-center" style="width:130px;">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($daftar_kelas as $kl):
                                            $kid = (int)$kl['id_kelas'];
                                            $isAllowed = in_array($kid, $kunci_walas_allowed_ids, true);
                                        ?>
                                        <tr data-jurusan="<?= (int)($kl['id_jurusan'] ?? 0) ?>">
                                            <td class="text-center">
                                                <input type="checkbox" name="allowed_kelas[]" value="<?= $kid ?>"
                                                       class="form-check-input kr-kunci-cb" <?= $isAllowed ? 'checked' : '' ?>>
                                            </td>
                                            <td class="fw-bold text-dark"><?= htmlspecialchars($kl['nama_kelas']) ?></td>
                                            <td class="text-muted"><?= htmlspecialchars($kl['nama_jurusan'] ?? '-') ?></td>
                                            <td><?= !empty($kl['nama_walas']) ? htmlspecialchars($kl['nama_walas']) : '<span class="text-muted fst-italic">Belum ada walas</span>' ?></td>
                                            <td class="text-center kr-kunci-row-status">
                                                <?php if ($isAllowed): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2"><i class="bi bi-unlock-fill me-1"></i>Dibuka</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2"><i class="bi bi-lock-fill me-1"></i>Dikunci</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="kr-panel">
                <div class="kr-panel-head flex-wrap gap-2">
                    <div>
                        <h5><i class="bi bi-shield-lock-fill text-danger me-2"></i>Kunci Pengiriman Nilai Guru Mata Pelajaran</h5>
                        <small class="text-muted">Atur akses input &amp; pengiriman nilai pada <code>guru/input_nilai_mapel.php</code> dengan 3 opsi kebijakan.</small>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <?php if ($kunci_guru_mode === 'dikunci_semua'): ?>
                            <span class="badge rounded-pill bg-danger px-3 py-2 fw-semibold">
                                <i class="bi bi-lock-fill me-1"></i>Status Aktif: Semua Guru Dikunci
                            </span>
                        <?php elseif ($kunci_guru_mode === 'tertentu'): ?>
                            <span class="badge rounded-pill bg-warning text-dark px-3 py-2 fw-semibold">
                                <i class="bi bi-person-check-fill me-1"></i>Status Aktif: Dibuka untuk <?= count($kunci_guru_allowed_ids) ?> Guru Tertentu
                            </span>
                        <?php else: ?>
                            <span class="badge rounded-pill bg-success px-3 py-2 fw-semibold">
                                <i class="bi bi-unlock-fill me-1"></i>Status Aktif: Semua Guru Dibuka
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="p-3 p-md-4">
                    <form method="POST" id="formKunciGuruMode">
                        <input type="hidden" name="action" value="kunci_guru_simpan_mode">

                        <!-- 3 OPSI KEBIJAKAN KUNCI NILAI GURU -->
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="d-block border rounded-4 p-3 h-100 kr-kunci-guru-opt <?= $kunci_guru_mode === 'dikunci_semua' ? 'border-danger bg-danger-subtle' : 'bg-light' ?>" style="cursor:pointer;">
                                    <div class="d-flex align-items-start gap-2">
                                        <input type="radio" name="kunci_mode_guru" value="dikunci_semua" class="form-check-input mt-1" <?= $kunci_guru_mode === 'dikunci_semua' ? 'checked' : '' ?>>
                                        <div>
                                            <div class="fw-bold text-danger"><i class="bi bi-lock-fill me-1"></i>1. Semua Guru Dikunci</div>
                                            <div class="small text-muted mt-1">Seluruh guru mata pelajaran dikunci dan tidak dapat mengirim atau mengubah nilai.</div>
                                        </div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="d-block border rounded-4 p-3 h-100 kr-kunci-guru-opt <?= $kunci_guru_mode === 'tertentu' ? 'border-warning bg-warning-subtle' : 'bg-light' ?>" style="cursor:pointer;">
                                    <div class="d-flex align-items-start gap-2">
                                        <input type="radio" name="kunci_mode_guru" value="tertentu" class="form-check-input mt-1" <?= $kunci_guru_mode === 'tertentu' ? 'checked' : '' ?>>
                                        <div>
                                            <div class="fw-bold text-warning-emphasis"><i class="bi bi-person-check-fill me-1"></i>2. Dibuka untuk Guru Tertentu</div>
                                            <div class="small text-muted mt-1">Semua guru dikunci, kecuali guru tertentu yang dicentang pada daftar di bawah.</div>
                                        </div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="d-block border rounded-4 p-3 h-100 kr-kunci-guru-opt <?= $kunci_guru_mode === 'semua_dibuka' ? 'border-success bg-success-subtle' : 'bg-light' ?>" style="cursor:pointer;">
                                    <div class="d-flex align-items-start gap-2">
                                        <input type="radio" name="kunci_mode_guru" value="semua_dibuka" class="form-check-input mt-1" <?= $kunci_guru_mode === 'semua_dibuka' ? 'checked' : '' ?>>
                                        <div>
                                            <div class="fw-bold text-success"><i class="bi bi-unlock-fill me-1"></i>3. Semua Guru Dibuka</div>
                                            <div class="small text-muted mt-1">Seluruh guru mata pelajaran diizinkan mengisi dan mengirim nilai ke leger.</div>
                                        </div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- CATATAN & TOMBOL SIMPAN -->
                        <div class="rounded-4 border bg-light p-3 mb-3">
                            <div class="row g-2 align-items-end">
                                <div class="col-md-8">
                                    <label for="krKunciAlasanGuru" class="form-label small fw-semibold mb-1">Catatan / Pesan untuk Guru yang Terkunci (Opsional)</label>
                                    <input type="text" name="alasan_guru" id="krKunciAlasanGuru" class="form-control form-control-sm"
                                           value="<?= htmlspecialchars($kunci_guru_cfg['alasan']) ?>"
                                           placeholder="Contoh: Batas waktu pengiriman nilai mata pelajaran telah ditutup oleh Bidang Kurikulum">
                                </div>
                                <div class="col-md-4 text-md-end">
                                    <button type="submit" class="btn btn-success btn-sm rounded-pill px-4 fw-bold w-100 w-md-auto">
                                        <i class="bi bi-save-fill me-1"></i>Simpan Pengaturan Kunci
                                    </button>
                                </div>
                            </div>
                            <?php if ($kunci_guru_cfg['updated_at'] !== ''): ?>
                                <div class="small text-muted mt-2">
                                    <i class="bi bi-clock-history me-1"></i>Terakhir diperbarui oleh <strong><?= htmlspecialchars($kunci_guru_cfg['updated_by'] ?: 'Kurikulum') ?></strong> pada <?= date('d/m/Y H:i', strtotime($kunci_guru_cfg['updated_at'])) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- DAFTAR PILIH GURU TERTENTU (TAMPIL SAAT OPSI 2 DIPILIH) -->
                        <div id="krKunciGuruTertentuWrap" class="<?= $kunci_guru_mode === 'tertentu' ? '' : 'd-none' ?>">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div class="fw-bold small text-dark">
                                    <i class="bi bi-check2-square text-success me-1"></i>Pilih Guru yang Dibuka Aksesnya
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill ms-1" id="krKunciGuruSelectedCount"><?= count($kunci_guru_allowed_ids) ?> dipilih</span>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <input type="search" id="krKunciGuruSearch" class="form-control form-control-sm" style="width:230px;" placeholder="Cari nama guru atau NIP...">
                                    <button type="button" class="btn btn-outline-success btn-sm" id="krKunciGuruCheckAll">Pilih Tampak</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" id="krKunciGuruUncheckAll">Kosongkan</button>
                                </div>
                            </div>

                            <div class="table-responsive border rounded-3" style="max-height:460px;">
                                <table class="table table-hover table-striped align-middle mb-0 small" id="tabelKunciGuruKr">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-center" style="width:55px;">Buka</th>
                                            <th>Nama Guru</th>
                                            <th style="width:180px;">NIP</th>
                                            <th class="text-center" style="width:130px;">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($daftar_guru as $gr):
                                            $gid = (int)$gr['id_guru'];
                                            $isAllowedG = in_array($gid, $kunci_guru_allowed_ids, true);
                                        ?>
                                        <tr>
                                            <td class="text-center">
                                                <input type="checkbox" name="allowed_guru[]" value="<?= $gid ?>"
                                                       class="form-check-input kr-kunci-guru-cb" <?= $isAllowedG ? 'checked' : '' ?>>
                                            </td>
                                            <td class="fw-bold text-dark"><?= htmlspecialchars($gr['nama_guru']) ?></td>
                                            <td class="text-muted"><code><?= htmlspecialchars($gr['nip'] ?: '-') ?></code></td>
                                            <td class="text-center kr-kunci-guru-row-status">
                                                <?php if ($isAllowedG): ?>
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

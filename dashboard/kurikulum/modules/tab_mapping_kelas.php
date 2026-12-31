            <div class="row g-4">
                <!-- Mapping Wali Kelas -->
                <div class="col-lg-5">
                    <div class="kr-panel h-100">
                        <div class="kr-panel-head"><h5><i class="bi bi-person-badge-fill text-success me-2"></i>Mapping Wali Kelas</h5></div>
                        <div class="table-responsive" style="max-height:560px;">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead class="table-light small text-uppercase"><tr><th>Kelas</th><th>Wali Kelas</th><th></th></tr></thead>
                                <tbody>
                                    <?php foreach ($daftar_kelas as $kl): ?>
                                    <tr>
                                        <td class="fw-bold small text-nowrap"><?= htmlspecialchars($kl['nama_kelas']) ?></td>
                                        <td>
                                            <form method="POST" class="d-flex gap-1">
                                                <input type="hidden" name="action" value="simpan_walas">
                                                <input type="hidden" name="id_kelas" value="<?= (int)$kl['id_kelas'] ?>">
                                                <select name="id_guru" class="form-select form-select-sm">
                                                    <option value="0">-- Belum Ada --</option>
                                                    <?php foreach ($daftar_guru as $gr): ?>
                                                        <option value="<?= (int)$gr['id_guru'] ?>" <?= (int)$kl['id_walas'] === (int)$gr['id_guru'] ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($gr['nama_guru']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button class="btn btn-sm btn-success" title="Simpan Walas"><i class="bi bi-check-lg"></i></button>
                                            </form>
                                        </td>
                                        <td></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Mapping Penempatan / Pindah Kelas Siswa -->
                <div class="col-lg-7">
                    <div class="kr-panel h-100">
                        <div class="kr-panel-head">
                            <h5><i class="bi bi-arrow-left-right text-primary me-2"></i>Mapping / Pindah Kelas Siswa</h5>
                            <form method="GET" class="d-flex gap-2">
                                <input type="hidden" name="tab" value="mapping_kelas">
                                <select name="kelas_asal" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="-1" <?= $filter_kelas_asal === -1 ? 'selected' : '' ?>>Tampilkan 60 Siswa Pertama</option>
                                    <option value="0" <?= $filter_kelas_asal === 0 ? 'selected' : '' ?>>Belum Punya Kelas</option>
                                    <?php foreach ($daftar_kelas as $kl): ?>
                                        <option value="<?= (int)$kl['id_kelas'] ?>" <?= $filter_kelas_asal === (int)$kl['id_kelas'] ? 'selected' : '' ?>>
                                            Kelas: <?= htmlspecialchars($kl['nama_kelas']) ?> (<?= (int)$kl['jml_siswa'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                        <form method="POST" class="p-3">
                            <input type="hidden" name="action" value="pindah_kelas_siswa">
                            <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
                                <select name="kelas_tujuan" class="form-select form-select-sm" style="max-width:260px;" required>
                                    <option value="">-- Pilih Kelas Tujuan --</option>
                                    <?php foreach ($daftar_kelas as $kl): ?>
                                        <option value="<?= (int)$kl['id_kelas'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold">
                                    <i class="bi bi-check2-all me-1"></i>Pindahkan Siswa Terpilih
                                </button>
                            </div>
                            <div class="table-responsive" style="max-height:430px;">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light small">
                                        <tr>
                                            <th style="width:36px;"><input type="checkbox" onclick="document.querySelectorAll('.chk-sw-map').forEach(c=>c.checked=this.checked)"></th>
                                            <th>Nama Siswa</th>
                                            <th>NIS</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($daftar_siswa_mapping)): ?>
                                            <tr><td colspan="3" class="text-center text-muted py-4">Tidak ada siswa pada filter kelas ini.</td></tr>
                                        <?php else: foreach ($daftar_siswa_mapping as $sw): ?>
                                            <tr>
                                                <td><input type="checkbox" class="chk-sw-map" name="siswa_ids[]" value="<?= (int)$sw['id_siswa'] ?>"></td>
                                                <td class="small fw-semibold"><?= htmlspecialchars($sw['nama_siswa']) ?></td>
                                                <td class="small text-muted"><?= htmlspecialchars($sw['nis'] ?: '-') ?></td>
                                            </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

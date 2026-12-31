            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="kr-panel h-100">
                        <div class="kr-panel-head"><h5><i class="bi bi-plus-circle-fill text-success me-2"></i>Tambah Kelas Baru</h5></div>
                        <div class="p-4">
                            <form method="POST" class="d-grid gap-3">
                                <input type="hidden" name="action" value="simpan_kelas">
                                <input type="hidden" name="id_kelas" value="0">
                                <div>
                                    <label class="form-label fw-bold small">Nama Kelas <span class="text-danger">*</span></label>
                                    <input type="text" name="nama_kelas" class="form-control form-control-sm" required placeholder="Contoh: X TKJ 1 / XI AKL 2">
                                </div>
                                <div>
                                    <label class="form-label fw-bold small">Jurusan / Konsentrasi Keahlian <span class="text-danger">*</span></label>
                                    <select name="id_jurusan" class="form-select form-select-sm" required>
                                        <option value="">-- Pilih Jurusan --</option>
                                        <?php foreach ($daftar_jurusan as $jr): ?>
                                            <option value="<?= (int)$jr['id_jurusan'] ?>"><?= htmlspecialchars($jr['nama_jurusan']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill py-2"><i class="bi bi-save me-1"></i>Simpan Kelas</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="kr-panel h-100">
                        <div class="kr-panel-head">
                            <h5><i class="bi bi-door-open-fill text-warning me-2"></i>Daftar Kelas (<?= count($daftar_kelas) ?>)</h5>
                            <input type="search" id="cariKelasTbl" class="form-control form-control-sm" style="width:220px;" placeholder="Cari kelas / jurusan...">
                        </div>
                        <div class="table-responsive" style="max-height:520px;">
                            <table class="table table-hover align-middle mb-0" id="tabelKelasKr">
                                <thead class="table-light small text-uppercase">
                                    <tr><th>Kelas</th><th>Jurusan</th><th>Wali Kelas</th><th class="text-center">Siswa</th><th class="text-center">Aksi</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($daftar_kelas as $kl):
                                        $kl_json = htmlspecialchars(json_encode($kl), ENT_QUOTES, 'UTF-8');
                                    ?>
                                    <tr>
                                        <td class="fw-bold"><?= htmlspecialchars($kl['nama_kelas']) ?></td>
                                        <td class="small text-muted"><?= htmlspecialchars($kl['nama_jurusan'] ?? '-') ?></td>
                                        <td class="small"><?= htmlspecialchars($kl['nama_walas'] ?: 'Belum ditetapkan') ?></td>
                                        <td class="text-center"><span class="badge bg-success-subtle text-success rounded-pill px-3"><?= (int)$kl['jml_siswa'] ?></span></td>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-kl="<?= $kl_json ?>" onclick="editKelas(this)"><i class="bi bi-pencil"></i></button>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Hapus kelas ini?');">
                                                <input type="hidden" name="action" value="hapus_kelas">
                                                <input type="hidden" name="id_kelas" value="<?= (int)$kl['id_kelas'] ?>">
                                                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

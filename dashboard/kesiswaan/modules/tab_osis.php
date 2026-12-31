<div class="row g-4">
    <div class="col-lg-4">
        <div class="ks-panel h-100">
            <div class="ks-panel-head"><h5><i class="bi bi-person-plus-fill text-success me-2"></i>Tambah Pengurus OSIS</h5></div>
            <div class="p-4">
                <form method="POST" class="d-grid gap-3">
                    <input type="hidden" name="action" value="simpan_pengurus">
                    <input type="hidden" name="organisasi" value="osis">
                    <input type="hidden" name="id_siswa" id="id_siswa_osis" required>
                    <div>
                        <label class="form-label fw-bold small">Cari Siswa</label>
                        <div class="input-group input-group-sm mb-2">
                            <input type="search" id="cari_osis" class="form-control" placeholder="Nama / NIS siswa...">
                            <button type="button" class="btn btn-success" onclick="cariSiswaKs('osis')"><i class="bi bi-search"></i></button>
                        </div>
                        <div id="badge_osis" class="alert alert-success py-1 px-2 small d-none mb-2"></div>
                        <div id="hasil_osis" class="siswa-result-box d-none"></div>
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Jabatan OSIS</label>
                        <select name="jabatan" class="form-select form-select-sm">
                            <option>Ketua OSIS</option>
                            <option>Wakil Ketua OSIS</option>
                            <option>Sekretaris</option>
                            <option>Bendahara</option>
                            <option>Koordinator Sekbid</option>
                            <option selected>Anggota OSIS</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Bidang / Sekbid</label>
                        <input type="text" name="bidang_sekbid" class="form-control form-control-sm" placeholder="Contoh: Sekbid Keagamaan / Bela Negara">
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Periode</label>
                        <input type="text" name="periode" class="form-control form-control-sm" value="<?= date('Y') . '/' . (date('Y') + 1) ?>">
                    </div>
                    <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill py-2"><i class="bi bi-save me-1"></i>Simpan Pengurus OSIS</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="ks-panel h-100">
            <div class="ks-panel-head">
                <h5><i class="bi bi-award-fill text-warning me-2"></i>Daftar Pengurus OSIS (<?= count($pengurus_osis) ?>)</h5>
                <a href="../../pages/osis/admin_dashboard.php" class="btn btn-sm btn-outline-success rounded-pill">Kelola Pemilihan OSIS</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr><th>Siswa</th><th>Jabatan &amp; Sekbid</th><th>Periode</th><th>Status</th><th class="text-center">Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pengurus_osis)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data pengurus OSIS.</td></tr>
                        <?php else: foreach ($pengurus_osis as $po): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($po['nama_siswa'] ?? '-') ?></strong><div class="small text-muted"><?= htmlspecialchars($po['nama_kelas'] ?? '-') ?></div></td>
                                <td class="small"><strong><?= htmlspecialchars($po['jabatan']) ?></strong><?php if (!empty($po['bidang_sekbid'])): ?><div class="text-muted"><?= htmlspecialchars($po['bidang_sekbid']) ?></div><?php endif; ?></td>
                                <td class="small"><?= htmlspecialchars($po['periode'] ?? '-') ?></td>
                                <td><span class="badge text-bg-<?= $po['status'] === 'aktif' ? 'success' : 'secondary' ?>"><?= ucfirst($po['status']) ?></span></td>
                                <td class="text-center text-nowrap">
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="toggle_pengurus">
                                        <input type="hidden" name="organisasi" value="osis">
                                        <input type="hidden" name="id_pengurus" value="<?= (int)$po['id_pengurus'] ?>">
                                        <input type="hidden" name="new_status" value="<?= $po['status'] === 'aktif' ? 'nonaktif' : 'aktif' ?>">
                                        <button class="btn btn-sm btn-outline-warning" title="Aktif/Nonaktif"><i class="bi bi-power"></i></button>
                                    </form>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus pengurus OSIS ini?');">
                                        <input type="hidden" name="action" value="hapus_pengurus">
                                        <input type="hidden" name="organisasi" value="osis">
                                        <input type="hidden" name="id_pengurus" value="<?= (int)$po['id_pengurus'] ?>">
                                        <button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

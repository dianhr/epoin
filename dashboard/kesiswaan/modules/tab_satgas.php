<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="ks-panel h-100">
            <div class="ks-panel-head"><h5><i class="bi bi-shield-fill-plus text-success me-2"></i>Tunjuk Anggota Satgas</h5></div>
            <div class="p-4">
                <form method="POST" class="d-grid gap-3" onsubmit="if(!document.getElementById('id_siswa_satgas').value){alert('Silakan cari dan klik nama siswa terlebih dahulu.');return false;}">
                    <input type="hidden" name="action" value="simpan_satgas">
                    <input type="hidden" name="id_siswa" id="id_siswa_satgas">
                    <div>
                        <label class="form-label fw-bold small">Cari Siswa</label>
                        <div class="input-group input-group-sm mb-2">
                            <input type="search" id="cari_satgas" class="form-control" placeholder="Nama / NIS siswa...">
                            <button type="button" class="btn btn-success" onclick="cariSiswaKs('satgas')"><i class="bi bi-search"></i></button>
                        </div>
                        <div id="badge_satgas" class="alert alert-success py-1 px-2 small d-none mb-2"></div>
                        <div id="hasil_satgas" class="siswa-result-box d-none"></div>
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Jabatan Satgas</label>
                        <select name="jabatan" class="form-select form-select-sm">
                            <option>Anggota Satgas</option>
                            <option>Ketua Satgas</option>
                            <option>Wakil Ketua Satgas</option>
                            <option>Koordinator Lapangan</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Regu / Seksi</label>
                        <input type="text" name="regu" class="form-control form-control-sm" placeholder="Contoh: Piket Gerbang / Patroli">
                    </div>
                    <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill py-2"><i class="bi bi-shield-check me-1"></i>Aktifkan Tugas Satgas</button>
                    <div class="small text-muted" style="line-height:1.4;">
                        <i class="bi bi-info-circle text-success me-1"></i>Siswa berstatus <strong>Aktif</strong> otomatis mendapatkan menu &amp; tombol khusus <strong>Tugas Satgas</strong> di akun siswanya (<code>pages/osis/dashboard.php</code>) yang mengarah ke <code>dashboard/satgas/index.php</code>.
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="ks-panel h-100">
            <div class="ks-panel-head">
                <h5><i class="bi bi-shield-fill-check text-danger me-2"></i>Anggota Satgas Kedisiplinan (<?= count($anggota_satgas) ?>)</h5>
                <a href="../satgas/index.php" class="btn btn-sm btn-success rounded-pill"><i class="bi bi-box-arrow-up-right me-1"></i>Buka Portal Satgas Lengkap</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr><th>Siswa</th><th>Jabatan &amp; Regu</th><th class="text-center">Laporan</th><th>Status</th><th class="text-center">Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($anggota_satgas)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada anggota Satgas.</td></tr>
                        <?php else: foreach ($anggota_satgas as $as): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($as['nama_siswa'] ?? '-') ?></strong><div class="small text-muted"><?= htmlspecialchars($as['nama_kelas'] ?? '-') ?></div></td>
                                <td class="small"><strong><?= htmlspecialchars($as['jabatan']) ?></strong><?php if (!empty($as['regu'])): ?><div class="text-muted"><?= htmlspecialchars($as['regu']) ?></div><?php endif; ?></td>
                                <td class="text-center fw-bold text-success"><?= (int)$as['total_catat'] ?></td>
                                <td>
                                    <span class="badge text-bg-<?= $as['status'] === 'aktif' ? 'success' : 'secondary' ?>"><?= ucfirst($as['status']) ?></span>
                                    <div class="text-muted" style="font-size:0.7rem;">
                                        <?= $as['status'] === 'aktif' ? 'Link Satgas tampil di akun siswa' : 'Link Satgas disembunyikan' ?>
                                    </div>
                                </td>
                                <td class="text-center text-nowrap">
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="toggle_satgas">
                                        <input type="hidden" name="id_satgas" value="<?= (int)$as['id_satgas'] ?>">
                                        <input type="hidden" name="new_status" value="<?= $as['status'] === 'aktif' ? 'nonaktif' : 'aktif' ?>">
                                        <button class="btn btn-sm btn-outline-warning"><i class="bi bi-power"></i></button>
                                    </form>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus anggota Satgas ini?');">
                                        <input type="hidden" name="action" value="hapus_satgas">
                                        <input type="hidden" name="id_satgas" value="<?= (int)$as['id_satgas'] ?>">
                                        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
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

<!-- Laporan Pelanggaran Terbaru dari Satgas -->
<div class="ks-panel">
    <div class="ks-panel-head">
        <h5><i class="bi bi-clipboard2-pulse text-danger me-2"></i>15 Laporan Pelanggaran Terbaru dari Satgas</h5>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light small text-uppercase">
                <tr><th>Tanggal</th><th>Siswa Pelanggar</th><th>Pelanggaran &amp; Poin</th><th>Lokasi</th><th>Pencatat</th><th>Status</th></tr>
            </thead>
            <tbody>
                <?php if (empty($log_satgas_terbaru)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada laporan pelanggaran dari Satgas.</td></tr>
                <?php else: foreach ($log_satgas_terbaru as $ls): ?>
                    <tr>
                        <td class="small text-nowrap"><?= date('d M Y', strtotime($ls['tanggal'])) ?></td>
                        <td><strong><?= htmlspecialchars($ls['nama_pelanggar'] ?? '-') ?></strong> <span class="small text-muted">(<?= htmlspecialchars($ls['kelas_pelanggar'] ?? '-') ?>)</span></td>
                        <td class="small"><?= htmlspecialchars($ls['keterangan']) ?> <span class="badge bg-danger rounded-pill">+<?= (int)$ls['poin'] ?></span></td>
                        <td class="small text-muted"><?= htmlspecialchars($ls['lokasi'] ?: '-') ?></td>
                        <td class="small"><?= htmlspecialchars($ls['nama_pencatat'] ?? '-') ?></td>
                        <td><span class="badge text-bg-<?= $ls['status_verifikasi'] === 'terverifikasi' ? 'success' : ($ls['status_verifikasi'] === 'dibatalkan' ? 'secondary' : 'warning') ?>"><?= ucfirst($ls['status_verifikasi']) ?></span></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

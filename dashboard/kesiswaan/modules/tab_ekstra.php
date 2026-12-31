<datalist id="datalistGuruPembina">
    <?php foreach ($daftar_guru_pembina as $ngp): ?>
        <option value="<?= htmlspecialchars($ngp) ?>"></option>
    <?php endforeach; ?>
</datalist>

<div class="row g-4 mb-4">
    <!-- Form Tambah Ekstrakurikuler -->
    <div class="col-lg-4">
        <div class="ks-panel h-100">
            <div class="ks-panel-head">
                <h5><i class="bi bi-plus-circle-fill text-success me-2"></i>Tambah Ekstrakurikuler</h5>
            </div>
            <div class="p-4">
                <form method="POST" class="d-grid gap-3">
                    <input type="hidden" name="action" value="simpan_ekstra">
                    <input type="hidden" name="id_ekstra" value="0">
                    <div>
                        <label class="form-label fw-bold small">Nama Ekstrakurikuler <span class="text-danger">*</span></label>
                        <input type="text" name="nama_ekstra" class="form-control form-control-sm" required placeholder="Contoh: Pramuka / Paskibra / PMR / Futsal">
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Pembimbing / Pembina</label>
                        <input type="text" name="pembina" list="datalistGuruPembina" class="form-control form-control-sm" placeholder="Ketik atau pilih nama guru pembimbing...">
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Jadwal Latihan (Opsional)</label>
                        <input type="text" name="jadwal" class="form-control form-control-sm" placeholder="Contoh: Jumat, 15.00 - 17.00 WIB">
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Deskripsi Singkat (Opsional)</label>
                        <textarea name="deskripsi" rows="2" class="form-control form-control-sm" placeholder="Tujuan atau ruang lingkup ekstrakurikuler..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill py-2">
                        <i class="bi bi-save me-1"></i>Simpan Ekstrakurikuler
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Tabel Daftar Ekstrakurikuler -->
    <div class="col-lg-8">
        <div class="ks-panel h-100">
            <div class="ks-panel-head">
                <div>
                    <h5><i class="bi bi-dribbble text-success me-2"></i>Daftar Ekstrakurikuler Sekolah (<?= count($daftar_ekstra) ?>)</h5>
                    <small class="text-muted">Sinkron langsung dengan tabel <code>tb_ekstrakurikuler</code>.</small>
                </div>
            </div>
            <div class="table-responsive" style="max-height:420px;">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr>
                            <th>Nama Ekstra</th>
                            <th>Pembimbing / Pembina</th>
                            <th>Jadwal</th>
                            <th class="text-center">Anggota</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($daftar_ekstra)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data ekstrakurikuler.</td></tr>
                        <?php else: foreach ($daftar_ekstra as $ek):
                            $ek_json = htmlspecialchars(json_encode($ek), ENT_QUOTES, 'UTF-8');
                        ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($ek['nama_ekstra']) ?></strong>
                                    <?php if (!empty($ek['deskripsi'])): ?>
                                        <div class="small text-muted"><?= htmlspecialchars(mb_strimwidth($ek['deskripsi'], 0, 70, '...')) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?= htmlspecialchars($ek['pembina'] ?: '-') ?></td>
                                <td class="small text-muted"><?= htmlspecialchars($ek['jadwal'] ?: '-') ?></td>
                                <td class="text-center">
                                    <a href="javascript:void(0)" onclick="activateKsTab('ekstra', {id_ekstra: <?= (int)$ek['id'] ?>}, true)" class="badge bg-success-subtle text-success text-decoration-none px-3 py-2 rounded-pill">
                                        <?= (int)$ek['jml_anggota'] ?> Siswa
                                    </a>
                                </td>
                                <td class="text-center text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-ek="<?= $ek_json ?>" onclick="openEditEkstra(this)" title="Edit Ekstra">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus ekstrakurikuler ini beserta seluruh anggotanya?');">
                                        <input type="hidden" name="action" value="hapus_ekstra">
                                        <input type="hidden" name="id_ekstra" value="<?= (int)$ek['id'] ?>">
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

<!-- Kelola Anggota Ekstrakurikuler -->
<div class="row g-4" id="panel-anggota-ekstra">
    <div class="col-lg-4">
        <div class="ks-panel h-100">
            <div class="ks-panel-head">
                <h5><i class="bi bi-person-plus-fill text-success me-2"></i>Tambah Anggota Ekstra</h5>
            </div>
            <div class="p-4">
                <form method="POST" class="d-grid gap-3" onsubmit="if(!document.getElementById('id_siswa_ekstra').value){alert('Silakan cari dan klik nama siswa terlebih dahulu.');return false;}">
                    <input type="hidden" name="action" value="simpan_anggota_ekstra">
                    <input type="hidden" name="id_siswa" id="id_siswa_ekstra">
                    <div>
                        <label class="form-label fw-bold small">Pilih Ekstrakurikuler <span class="text-danger">*</span></label>
                        <select name="id_ekstra" class="form-select form-select-sm" required>
                            <option value="">-- Pilih Ekstrakurikuler --</option>
                            <?php foreach ($daftar_ekstra as $ek): ?>
                                <option value="<?= (int)$ek['id'] ?>" <?= $selected_ekstra_id === (int)$ek['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($ek['nama_ekstra']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Cari Siswa <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm mb-2">
                            <input type="search" id="cari_ekstra" class="form-control" placeholder="Nama / NIS siswa...">
                            <button type="button" class="btn btn-success" onclick="cariSiswaKs('ekstra')"><i class="bi bi-search"></i></button>
                        </div>
                        <div id="badge_ekstra" class="alert alert-success py-1 px-2 small d-none mb-2"></div>
                        <div id="hasil_ekstra" class="siswa-result-box d-none"></div>
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Jabatan di Ekstrakurikuler</label>
                        <select name="jabatan_ekstra" class="form-select form-select-sm">
                            <option selected>Anggota</option>
                            <option>Ketua</option>
                            <option>Wakil Ketua</option>
                            <option>Sekretaris</option>
                            <option>Bendahara</option>
                            <option>Koordinator</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill py-2">
                        <i class="bi bi-person-check-fill me-1"></i>Tambahkan Anggota
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="ks-panel h-100">
            <div class="ks-panel-head">
                <h5><i class="bi bi-people-fill text-success me-2"></i>Daftar Anggota Ekstrakurikuler (<?= count($daftar_anggota_ekstra) ?>)</h5>
                <form method="GET" class="d-flex gap-2 align-items-center" onsubmit="event.preventDefault(); activateKsTab('ekstra', {id_ekstra: this.id_ekstra.value}, true);">
                    <input type="hidden" name="tab" value="ekstra">
                    <select name="id_ekstra" class="form-select form-select-sm" style="width:auto;" onchange="activateKsTab('ekstra', {id_ekstra: this.value}, true)">
                        <option value="0">Semua Ekstrakurikuler</option>
                        <?php foreach ($daftar_ekstra as $ek): ?>
                            <option value="<?= (int)$ek['id'] ?>" <?= $selected_ekstra_id === (int)$ek['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($ek['nama_ekstra']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            <div class="table-responsive" style="max-height:460px;">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr>
                            <th>Ekstrakurikuler</th>
                            <th>Nama Siswa</th>
                            <th>Jabatan</th>
                            <th>Status</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($daftar_anggota_ekstra)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada anggota ekstrakurikuler terdaftar.</td></tr>
                        <?php else: foreach ($daftar_anggota_ekstra as $ae): ?>
                            <tr>
                                <td><span class="badge bg-success-subtle text-success"><?= htmlspecialchars($ae['nama_ekstra']) ?></span></td>
                                <td>
                                    <strong><?= htmlspecialchars($ae['nama_siswa'] ?? '-') ?></strong>
                                    <div class="small text-muted"><?= htmlspecialchars($ae['nama_kelas'] ?? '-') ?> &bull; NIS <?= htmlspecialchars($ae['nis'] ?: '-') ?></div>
                                </td>
                                <td class="small fw-semibold"><?= htmlspecialchars($ae['jabatan']) ?></td>
                                <td><span class="badge text-bg-<?= $ae['status'] === 'aktif' ? 'success' : 'secondary' ?>"><?= ucfirst($ae['status']) ?></span></td>
                                <td class="text-center text-nowrap">
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="toggle_anggota_ekstra">
                                        <input type="hidden" name="id_anggota" value="<?= (int)$ae['id_anggota'] ?>">
                                        <input type="hidden" name="id_ekstra" value="<?= (int)$selected_ekstra_id ?>">
                                        <input type="hidden" name="new_status" value="<?= $ae['status'] === 'aktif' ? 'nonaktif' : 'aktif' ?>">
                                        <button class="btn btn-sm btn-outline-warning" title="Aktif/Nonaktif"><i class="bi bi-power"></i></button>
                                    </form>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus siswa ini dari anggota ekstrakurikuler?');">
                                        <input type="hidden" name="action" value="hapus_anggota_ekstra">
                                        <input type="hidden" name="id_anggota" value="<?= (int)$ae['id_anggota'] ?>">
                                        <input type="hidden" name="id_ekstra" value="<?= (int)$selected_ekstra_id ?>">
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

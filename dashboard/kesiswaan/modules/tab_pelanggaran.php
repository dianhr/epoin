<div class="row g-4">
    <div class="col-lg-4">
        <div class="ks-panel h-100">
            <div class="ks-panel-head">
                <h5><i class="bi bi-plus-circle-fill text-success me-2"></i>Tambah Jenis &amp; Bobot Pelanggaran</h5>
            </div>
            <div class="p-4">
                <form method="POST" class="d-grid gap-3">
                    <input type="hidden" name="action" value="simpan_jenis_pelanggaran">
                    <input type="hidden" name="id_jenis" value="0">
                    <input type="hidden" name="status_pelanggaran" value="aktif">
                    <div>
                        <label class="form-label fw-bold small">Kategori Pelanggaran</label>
                        <select name="kategori_pelanggaran" class="form-select form-select-sm">
                            <option>Kedisiplinan</option>
                            <option>Kerapian &amp; Atribut</option>
                            <option>Kehadiran</option>
                            <option>Sikap &amp; Perilaku</option>
                            <option>Keamanan Lingkungan</option>
                            <option>Lainnya</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Kode (Opsional)</label>
                        <input type="text" name="kode" class="form-control form-control-sm" placeholder="Contoh: P-01 / KDP-02">
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Jenis / Nama Pelanggaran <span class="text-danger">*</span></label>
                        <textarea name="nama_pelanggaran" rows="2" class="form-control form-control-sm" required placeholder="Contoh: Tidak memakai dasi / atribut lengkap"></textarea>
                    </div>
                    <div>
                        <label class="form-label fw-bold small">Bobot Poin <span class="text-danger">*</span></label>
                        <input type="number" name="bobot" class="form-control form-control-sm fw-bold" min="0" max="500" value="5" required>
                    </div>
                    <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill py-2">
                        <i class="bi bi-save me-1"></i>Simpan Pedoman Pelanggaran
                    </button>
                    <div class="small text-muted" style="line-height:1.4;">
                        <i class="bi bi-info-circle text-success me-1"></i>Seluruh jenis &amp; bobot berstatus <strong>Aktif</strong> otomatis menjadi pedoman baku di halaman Satgas Siswa.
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="ks-panel h-100">
            <div class="ks-panel-head">
                <div>
                    <h5><i class="bi bi-list-check text-success me-2"></i>Daftar Jenis &amp; Bobot Pelanggaran (<?= count($daftar_jenis_pelanggaran) ?>)</h5>
                    <small class="text-muted">Aktif: <strong><?= $jumlah_jp_aktif ?></strong> item pedoman Satgas</small>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <select id="filterJpKat" class="form-select form-select-sm" style="width:auto;">
                        <option value="">Semua Kategori</option>
                        <option>Kedisiplinan</option>
                        <option>Kerapian &amp; Atribut</option>
                        <option>Kehadiran</option>
                        <option>Sikap &amp; Perilaku</option>
                        <option>Keamanan Lingkungan</option>
                        <option>Lainnya</option>
                    </select>
                    <input type="search" id="cariJpInput" class="form-control form-control-sm" style="width:190px;" placeholder="Cari jenis pelanggaran...">
                </div>
            </div>
            <div class="table-responsive" style="max-height:540px;">
                <table class="table table-hover align-middle mb-0" id="tabelJenisPelanggaran">
                    <thead class="table-light small text-uppercase">
                        <tr>
                            <th>Kategori</th>
                            <th>Jenis Pelanggaran</th>
                            <th class="text-center">Bobot</th>
                            <th>Status</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($daftar_jenis_pelanggaran)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data jenis pelanggaran.</td></tr>
                        <?php else: foreach ($daftar_jenis_pelanggaran as $jp):
                            $jp_json = htmlspecialchars(json_encode($jp), ENT_QUOTES, 'UTF-8');
                        ?>
                            <tr data-kat="<?= htmlspecialchars($jp['kategori']) ?>">
                                <td class="small">
                                    <span class="badge bg-success-subtle text-success"><?= htmlspecialchars($jp['kategori']) ?></span>
                                    <?php if (!empty($jp['kode'])): ?><div class="text-muted mt-1" style="font-size:0.72rem;"><?= htmlspecialchars($jp['kode']) ?></div><?php endif; ?>
                                </td>
                                <td class="small fw-semibold"><?= htmlspecialchars($jp['nama_pelanggaran']) ?></td>
                                <td class="text-center"><span class="badge bg-danger rounded-pill px-3"><?= (int)$jp['bobot'] ?> Poin</span></td>
                                <td><span class="badge text-bg-<?= $jp['status'] === 'aktif' ? 'success' : 'secondary' ?>"><?= ucfirst($jp['status']) ?></span></td>
                                <td class="text-center text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-jp="<?= $jp_json ?>" onclick="openEditJp(this)" title="Edit">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="toggle_jenis_pelanggaran">
                                        <input type="hidden" name="id_jenis" value="<?= (int)$jp['id_jenis'] ?>">
                                        <input type="hidden" name="new_status" value="<?= $jp['status'] === 'aktif' ? 'nonaktif' : 'aktif' ?>">
                                        <button class="btn btn-sm btn-outline-warning" title="Aktif/Nonaktif"><i class="bi bi-power"></i></button>
                                    </form>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus jenis pelanggaran ini?');">
                                        <input type="hidden" name="action" value="hapus_jenis_pelanggaran">
                                        <input type="hidden" name="id_jenis" value="<?= (int)$jp['id_jenis'] ?>">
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

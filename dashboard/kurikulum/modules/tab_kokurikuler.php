            <div class="row g-3">
                <div class="col-lg-5">
                    <div class="kr-panel h-100">
                        <div class="kr-panel-head">
                            <div>
                                <h5 id="kokuFormTitle"><i class="bi bi-award-fill text-success me-2"></i>Tambah Jenis Kokurikuler</h5>
                                <small class="text-muted">Jenis &amp; deskripsi default ini akan dipilih Wali Kelas dan dicetak pada tabel Kokurikuler di e-Rapor.</small>
                            </div>
                        </div>
                        <div class="p-3">
                            <form method="POST" id="formKokurikuler">
                                <input type="hidden" name="action" value="simpan_kokurikuler">
                                <input type="hidden" name="id_kokurikuler" id="koku_id" value="0">
                                <div class="mb-3">
                                    <label class="form-label small fw-bold">Nama Kegiatan Kokurikuler <span class="text-danger">*</span></label>
                                    <input type="text" name="nama_kegiatan" id="koku_nama" class="form-control" required placeholder="Contoh: Gaya Hidup Berkelanjutan / Kebekerjaan / Kewirausahaan">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-bold">Deskripsi / Keterangan Default</label>
                                    <textarea name="deskripsi_default" id="koku_deskripsi" rows="4" class="form-control" placeholder="Deskripsi capaian default yang otomatis muncul saat Wali Kelas memilih kegiatan ini (tetap bisa disesuaikan per siswa)."></textarea>
                                </div>
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" role="switch" id="koku_active" name="is_active" value="1" checked>
                                    <label class="form-check-label small fw-semibold" for="koku_active">Aktif (tampil di pilihan Wali Kelas)</label>
                                </div>
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-success btn-sm rounded-pill px-4 fw-bold">
                                        <i class="bi bi-save me-1"></i>Simpan Kokurikuler
                                    </button>
                                    <button type="button" id="btnResetKokuForm" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-none" onclick="resetFormKokurikuler()">
                                        Batal Edit
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-7">
                    <div class="kr-panel h-100">
                        <div class="kr-panel-head">
                            <div>
                                <h5><i class="bi bi-list-check text-success me-2"></i>Daftar Jenis Kokurikuler</h5>
                                <small class="text-muted">Total <?= count($daftar_kokurikuler) ?> jenis kegiatan kokurikuler terdaftar.</small>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 small">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width:45px;" class="text-center">No</th>
                                        <th>Nama Kegiatan &amp; Deskripsi Default</th>
                                        <th style="width:95px;" class="text-center">Dipakai</th>
                                        <th style="width:95px;" class="text-center">Status</th>
                                        <th style="width:145px;" class="text-center text-nowrap">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($daftar_kokurikuler)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-4">
                                                <i class="bi bi-inbox fs-4 d-block mb-1"></i>
                                                Belum ada jenis kokurikuler. Tambahkan melalui form di sebelah kiri.
                                            </td>
                                        </tr>
                                    <?php else: foreach ($daftar_kokurikuler as $ki => $kk): ?>
                                        <tr>
                                            <td class="text-center text-muted fw-semibold"><?= $ki + 1 ?></td>
                                            <td>
                                                <div class="fw-bold text-dark"><?= htmlspecialchars($kk['nama_kegiatan']) ?></div>
                                                <div class="text-muted" style="font-size:0.78rem;"><?= nl2br(htmlspecialchars($kk['deskripsi_default'] ?: '-')) ?></div>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge rounded-pill text-bg-light border text-dark"><?= (int)$kk['jml_terpakai'] ?> siswa</span>
                                            </td>
                                            <td class="text-center">
                                                <?php if ((int)$kk['is_active'] === 1): ?>
                                                    <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">Aktif</span>
                                                <?php else: ?>
                                                    <span class="badge rounded-pill bg-secondary-subtle text-secondary border">Nonaktif</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center text-nowrap">
                                                <div class="d-inline-flex gap-1">
                                                    <button type="button" class="btn btn-sm btn-outline-primary" title="Edit"
                                                        data-id="<?= (int)$kk['id'] ?>"
                                                        data-nama="<?= htmlspecialchars($kk['nama_kegiatan'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-desk="<?= htmlspecialchars($kk['deskripsi_default'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                        data-active="<?= (int)$kk['is_active'] ?>"
                                                        onclick="editFormKokurikuler(this)">
                                                        <i class="bi bi-pencil-square"></i>
                                                    </button>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="action" value="toggle_kokurikuler">
                                                        <input type="hidden" name="id_kokurikuler" value="<?= (int)$kk['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-warning text-dark" title="<?= (int)$kk['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                                            <i class="bi <?= (int)$kk['is_active'] === 1 ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                                        </button>
                                                    </form>
                                                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus jenis kokurikuler ini? Data isian siswa yang memakai kegiatan ini juga akan ikut terhapus.')">
                                                        <input type="hidden" name="action" value="hapus_kokurikuler">
                                                        <input type="hidden" name="id_kokurikuler" value="<?= (int)$kk['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <script>
            function editFormKokurikuler(btn) {
                document.getElementById('koku_id').value = btn.dataset.id || '0';
                document.getElementById('koku_nama').value = btn.dataset.nama || '';
                document.getElementById('koku_deskripsi').value = btn.dataset.desk || '';
                document.getElementById('koku_active').checked = (btn.dataset.active === '1');
                document.getElementById('kokuFormTitle').innerHTML = '<i class="bi bi-pencil-square text-primary me-2"></i>Edit Jenis Kokurikuler';
                document.getElementById('btnResetKokuForm').classList.remove('d-none');
                document.getElementById('koku_nama').focus();
            }
            function resetFormKokurikuler() {
                document.getElementById('koku_id').value = '0';
                document.getElementById('koku_nama').value = '';
                document.getElementById('koku_deskripsi').value = '';
                document.getElementById('koku_active').checked = true;
                document.getElementById('kokuFormTitle').innerHTML = '<i class="bi bi-award-fill text-success me-2"></i>Tambah Jenis Kokurikuler';
                document.getElementById('btnResetKokuForm').classList.add('d-none');
            }
            </script>

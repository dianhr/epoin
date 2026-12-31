            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="kr-panel h-100">
                        <div class="kr-panel-head"><h5><i class="bi bi-plus-circle-fill text-success me-2"></i>Tambah Mata Pelajaran</h5></div>
                        <div class="p-4">
                            <form method="POST" class="d-grid gap-3">
                                <input type="hidden" name="action" value="simpan_mapel">
                                <input type="hidden" name="id_mapel" value="0">
                                <div>
                                    <label class="form-label fw-bold small">Nama Mata Pelajaran <span class="text-danger">*</span></label>
                                    <input type="text" name="nama_mapel" class="form-control form-control-sm" required placeholder="Contoh: Matematika / Produktif TKJ">
                                </div>
                                <div>
                                    <label class="form-label fw-bold small">Jumlah JP / Minggu (Untuk Generate Jadwal)</label>
                                    <input type="number" name="jp_per_minggu" class="form-control form-control-sm fw-bold" min="1" max="12" value="2" required>
                                    <div class="form-text">Digunakan otomatis oleh Aplikasi Generate Jadwal Pelajaran.</div>
                                </div>
                                <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill py-2"><i class="bi bi-save me-1"></i>Simpan Mapel</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="kr-panel h-100">
                        <div class="kr-panel-head">
                            <h5><i class="bi bi-book-half text-primary me-2"></i>Daftar Mata Pelajaran (<?= count($daftar_mapel) ?>)</h5>
                            <input type="search" id="cariMapelTbl" class="form-control form-control-sm" style="width:220px;" placeholder="Cari nama mapel...">
                        </div>
                        <div class="table-responsive" style="max-height:520px;">
                            <table class="table table-hover align-middle mb-0" id="tabelMapelKr">
                                <thead class="table-light small text-uppercase">
                                    <tr><th>No</th><th>Nama Mata Pelajaran</th><th class="text-center">JP / Minggu</th><th class="text-center">Pengampu</th><th class="text-center">Aksi</th></tr>
                                </thead>
                                <tbody>
                                    <?php $nm_no = 1; foreach ($daftar_mapel as $mp):
                                        $mp_json = htmlspecialchars(json_encode($mp), ENT_QUOTES, 'UTF-8');
                                    ?>
                                    <tr>
                                        <td class="small"><?= $nm_no++ ?></td>
                                        <td class="fw-semibold"><?= htmlspecialchars($mp['nama_mapel']) ?></td>
                                        <td class="text-center"><span class="badge bg-primary-subtle text-primary rounded-pill px-3"><?= (int)$mp['jp_per_minggu'] ?> JP</span></td>
                                        <td class="text-center small text-muted"><?= (int)$mp['jml_pengampu'] ?> kelas</td>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-mp="<?= $mp_json ?>" onclick="editMapel(this)"><i class="bi bi-pencil"></i></button>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Hapus mata pelajaran ini?');">
                                                <input type="hidden" name="action" value="hapus_mapel">
                                                <input type="hidden" name="id_mapel" value="<?= (int)$mp['id_mapel'] ?>">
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

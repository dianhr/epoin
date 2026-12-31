            <!-- Banner Integrasi Data Mapping dari pages/data_pelajaran.php -->
            <div class="kr-panel mb-4">
                <div class="p-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-3 d-flex align-items-center justify-content-center" style="width:42px;height:42px;background:#ecfdf5;color:#059669;flex-shrink:0;">
                            <i class="bi bi-diagram-3-fill fs-5"></i>
                        </div>
                        <div>
                            <div class="fw-bold small text-dark">
                                Terintegrasi dengan Mapping Data Pelajaran
                                <span class="badge bg-success-subtle text-success border border-success-subtle ms-1">Real-time</span>
                            </div>
                            <div class="text-muted" style="font-size:12px;">
                                Data <strong>Mapping Guru–Kelas–Mapel</strong> (<code><?= count($daftar_pengampu) ?></code> baris) diambil langsung dari sumber yang sama dengan <code>pages/data_pelajaran.php</code>.
                                <?php if ($mtj_available && $mtj_total_slot > 0): ?>
                                    Mapping <strong>Mapel per Tingkat Kelas</strong>: <strong class="text-success"><?= $mtj_sudah_diampu ?></strong>/<strong><?= $mtj_total_slot ?></strong> slot sudah ada pengampu
                                    <?php if (count($mtj_belum_diampu) > 0): ?>
                                        (<strong class="text-warning-emphasis"><?= count($mtj_belum_diampu) ?></strong> belum ditugaskan).
                                    <?php else: ?>
                                        (<strong class="text-success">lengkap 100%</strong>).
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="action" value="sinkron_pengampu_datapelajaran">
                            <button type="submit" class="btn btn-outline-success btn-sm fw-semibold rounded-pill px-3" title="Sinkronkan seluruh mapping dari Data Pelajaran ke tabel akun guru (guru_mapel)">
                                <i class="bi bi-arrow-repeat me-1"></i>Sinkronkan dari Data Pelajaran
                            </button>
                        </form>
                        <?php if ($is_admin): ?>
                            <a href="../../pages/data_pelajaran.php#mapping" target="_blank" class="btn btn-light border btn-sm fw-semibold rounded-pill px-3">
                                <i class="bi bi-box-arrow-up-right me-1"></i>Buka Data Pelajaran
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="kr-panel h-100" id="panelFormPengampu">
                        <div class="kr-panel-head"><h5><i class="bi bi-person-plus-fill text-success me-2"></i>Tambah Mapping Pengampu</h5></div>
                        <div class="p-4">
                            <form method="POST" class="d-grid gap-3" id="formTambahPengampu">
                                <input type="hidden" name="action" value="simpan_pengampu">
                                <div>
                                    <label class="form-label fw-bold small">Guru Pengampu <span class="text-danger">*</span></label>
                                    <select name="id_guru" id="pengampuSelectGuru" class="form-select form-select-sm" required>
                                        <option value="">-- Pilih Guru --</option>
                                        <?php foreach ($daftar_guru as $gr): ?>
                                            <option value="<?= (int)$gr['id_guru'] ?>">
                                                <?= htmlspecialchars($gr['nama_guru']) ?> (<?= (int)($beban_guru_jp[(int)$gr['id_guru']] ?? 0) ?> JP)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label fw-bold small">Mata Pelajaran <span class="text-danger">*</span></label>
                                    <select name="id_mapel" id="pengampuSelectMapel" class="form-select form-select-sm" required>
                                        <option value="">-- Pilih Mata Pelajaran --</option>
                                        <?php foreach ($daftar_mapel as $mp): ?>
                                            <?php $jmlKelasMap = isset($mtj_mapel_to_kelas[(int)$mp['id_mapel']]) ? count($mtj_mapel_to_kelas[(int)$mp['id_mapel']]) : 0; ?>
                                            <option value="<?= (int)$mp['id_mapel'] ?>">
                                                <?= htmlspecialchars($mp['nama_mapel']) ?> (<?= (int)$mp['jp_per_minggu'] ?> JP<?= $jmlKelasMap > 0 ? ' • ' . $jmlKelasMap . ' kls' : '' ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div id="pengampuMtjHint" class="form-text text-success d-none" style="font-size:11.5px;"></div>
                                </div>
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-1 gap-1 flex-wrap">
                                        <label class="form-label fw-bold small mb-0">Pilih Kelas yang Diampu <span class="text-danger">*</span></label>
                                        <div class="d-flex gap-1">
                                            <button type="button" id="btnPilihKelasMapping" class="btn btn-outline-success py-0 px-2 d-none" style="font-size:11px;" title="Centang otomatis kelas yang dipetakan untuk mapel ini di Data Pelajaran">
                                                <i class="bi bi-check2-all me-1"></i>Sesuai Mapping
                                            </button>
                                            <button type="button" id="btnResetKelasMapping" class="btn btn-outline-secondary py-0 px-2" style="font-size:11px;">
                                                Reset
                                            </button>
                                        </div>
                                    </div>
                                    <div class="border rounded-3 p-2 bg-light" id="pengampuKelasList" style="max-height:240px; overflow-y:auto;">
                                        <?php foreach ($daftar_kelas as $kl): ?>
                                            <label class="d-flex align-items-center justify-content-between gap-2 small py-1 px-2 rounded pengampu-kelas-item" data-kelas-id="<?= (int)$kl['id_kelas'] ?>" style="cursor:pointer;">
                                                <span class="d-flex align-items-center gap-2">
                                                    <input type="checkbox" name="kelas_ids[]" value="<?= (int)$kl['id_kelas'] ?>">
                                                    <span><?= htmlspecialchars($kl['nama_kelas']) ?></span>
                                                </span>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle d-none pengampu-mtj-badge" style="font-size:10px;">Mapping</span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill py-2"><i class="bi bi-save me-1"></i>Simpan Mapping Pengampu</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="kr-panel h-100">
                        <div class="kr-panel-head flex-wrap gap-2">
                            <h5><i class="bi bi-person-lines-fill text-success me-2"></i>Daftar Mapping Pengampu (<span id="countPengampuVisible"><?= count($daftar_pengampu) ?></span>)</h5>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <select id="filterKelasPengampu" class="form-select form-select-sm" style="width:155px;">
                                    <option value="">-- Semua Kelas --</option>
                                    <?php foreach ($daftar_kelas as $kl): ?>
                                        <option value="<?= (int)$kl['id_kelas'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="search" id="cariPengampuTbl" class="form-control form-control-sm" style="width:205px;" placeholder="Cari guru / mapel / kelas...">
                            </div>
                        </div>
                        <div class="table-responsive" style="max-height:540px;">
                            <table class="table table-sm table-hover align-middle mb-0" id="tabelPengampuKr">
                                <thead class="table-light small text-uppercase">
                                    <tr><th>Guru Pengampu</th><th>Mata Pelajaran</th><th>Kelas</th><th class="text-center">JP</th><th class="text-center">Aksi</th></tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($daftar_pengampu)): ?>
                                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada mapping pengampu guru-mapel-kelas.</td></tr>
                                    <?php else: foreach ($daftar_pengampu as $pg): ?>
                                        <tr data-kelas-id="<?= (int)$pg['id_kelas'] ?>">
                                            <td class="small fw-semibold"><?= htmlspecialchars($pg['nama_guru']) ?></td>
                                            <td class="small"><?= htmlspecialchars($pg['nama_mapel']) ?></td>
                                            <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($pg['nama_kelas']) ?></span></td>
                                            <td class="text-center small fw-bold text-success"><?= (int)$pg['jp_per_minggu'] ?></td>
                                            <td class="text-center">
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Hapus mapping pengampu ini?');">
                                                    <input type="hidden" name="action" value="hapus_pengampu">
                                                    <input type="hidden" name="id_gmk" value="<?= (int)$pg['id'] ?>">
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

            <?php if ($mtj_available && !empty($mtj_belum_diampu)): ?>
            <!-- Panel Slot Mapping Mapel-Kelas dari pages/data_pelajaran.php yang Belum Ada Guru Pengampu -->
            <div class="kr-panel mt-4">
                <div class="kr-panel-head flex-wrap gap-2">
                    <h5 class="mb-0">
                        <i class="bi bi-exclamation-circle-fill text-warning me-2"></i>
                        Mapping dari Data Pelajaran yang Belum Ada Guru Pengampu (<?= count($mtj_belum_diampu) ?>)
                    </h5>
                    <div class="d-flex align-items-center gap-2">
                        <input type="search" id="cariBelumDiampuTbl" class="form-control form-control-sm" style="width:220px;" placeholder="Cari kelas / mapel...">
                        <button class="btn btn-sm btn-outline-secondary rounded-pill px-3" type="button" data-bs-toggle="collapse" data-bs-target="#collapseBelumDiampu" aria-expanded="false">
                            <i class="bi bi-chevron-down me-1"></i>Tampilkan / Sembunyikan
                        </button>
                    </div>
                </div>
                <div class="collapse" id="collapseBelumDiampu">
                    <div class="table-responsive" style="max-height:380px;">
                        <table class="table table-sm table-hover align-middle mb-0" id="tabelBelumDiampu">
                            <thead class="table-light small text-uppercase">
                                <tr>
                                    <th>Kelas</th>
                                    <th>Grup Tingkat</th>
                                    <th>Mata Pelajaran (dari Data Pelajaran)</th>
                                    <th class="text-center">JP</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($mtj_belum_diampu as $slot): ?>
                                <tr>
                                    <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($slot['nama_kelas']) ?></span></td>
                                    <td class="small text-muted"><?= htmlspecialchars($slot['group_key']) ?></td>
                                    <td class="small fw-semibold"><?= htmlspecialchars($slot['nama_mapel']) ?></td>
                                    <td class="text-center small fw-bold text-success"><?= (int)$slot['jp_per_minggu'] ?></td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 btn-tugaskan-slot"
                                                data-id-mapel="<?= (int)$slot['id_mapel'] ?>"
                                                data-id-kelas="<?= (int)$slot['id_kelas'] ?>">
                                            <i class="bi bi-person-plus me-1"></i>Tugaskan Guru
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="kr-panel">
                <div class="kr-panel-head flex-wrap gap-2">
                    <div class="min-w-0">
                        <h5><i class="bi bi-people-fill text-success me-2"></i>Data Siswa, Kelas &amp; Wali Kelas</h5>
                        <small class="text-muted d-block mt-1">Daftar seluruh siswa beserta NIS, NISN, kelas, dan wali kelas masing-masing.</small>
                    </div>
                    <div class="kr-ds-head-actions">
                        <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-2 fw-semibold kr-stat-pill" id="krDsTotalBadge">
                            Total: <?= number_format($kr_total_siswa, 0, ',', '.') ?> siswa
                        </span>
                        <a href="index.php?ajax_data_siswa=1&export_excel=1" id="krDsExportBtn" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold">
                            <i class="bi bi-file-earmark-excel-fill me-1"></i>Export Excel
                        </a>
                    </div>
                </div>
                <div class="p-3 p-md-4">
                    <div class="row g-2 align-items-end mb-3">
                        <div class="col-12 col-md-4 col-lg-3">
                            <label for="krDsSearch" class="form-label small fw-semibold mb-1">Cari Nama / NIS / NISN / Walas</label>
                            <input type="search" id="krDsSearch" class="form-control form-control-sm" placeholder="Ketik nama, NIS, NISN, atau walas...">
                        </div>
                        <div class="col-6 col-md-2">
                            <label for="krDsTingkat" class="form-label small fw-semibold mb-1">Tingkat</label>
                            <select id="krDsTingkat" class="form-select form-select-sm">
                                <option value="">Semua Tingkat</option>
                                <option value="X">Kelas X</option>
                                <option value="XI">Kelas XI</option>
                                <option value="XII">Kelas XII</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3 col-lg-2">
                            <label for="krDsJurusan" class="form-label small fw-semibold mb-1">Jurusan</label>
                            <select id="krDsJurusan" class="form-select form-select-sm">
                                <option value="0">Semua Jurusan</option>
                                <?php foreach ($daftar_jurusan as $jr): ?>
                                    <option value="<?= (int)$jr['id_jurusan'] ?>"><?= htmlspecialchars($jr['nama_jurusan']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-3 col-lg-2">
                            <label for="krDsKelas" class="form-label small fw-semibold mb-1">Kelas</label>
                            <select id="krDsKelas" class="form-select form-select-sm">
                                <option value="0">Semua Kelas</option>
                                <?php foreach ($daftar_kelas as $kl): ?>
                                    <option value="<?= (int)$kl['id_kelas'] ?>"
                                            data-jurusan="<?= (int)($kl['id_jurusan'] ?? 0) ?>"
                                            data-nama="<?= htmlspecialchars($kl['nama_kelas']) ?>">
                                        <?= htmlspecialchars($kl['nama_kelas']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-7 col-md-2 col-lg-2">
                            <label for="krDsLimit" class="form-label small fw-semibold mb-1">Tampilkan</label>
                            <select id="krDsLimit" class="form-select form-select-sm">
                                <option value="25">25 / hal</option>
                                <option value="50" selected>50 / hal</option>
                                <option value="100">100 / hal</option>
                                <option value="250">250 / hal</option>
                                <option value="0">Semua</option>
                            </select>
                        </div>
                        <div class="col-5 col-md-auto">
                            <button type="button" id="krDsResetBtn" class="btn btn-outline-secondary btn-sm w-100" title="Reset Filter">
                                <i class="bi bi-arrow-counterclockwise"></i> Reset
                            </button>
                        </div>
                    </div>

                    <!-- Tampilan Tabel (Desktop & Tablet) -->
                    <div class="table-responsive border rounded-3 d-none d-md-block">
                        <table class="table table-hover table-striped align-middle mb-0 small" id="tabelDataSiswaKr">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center" style="width:55px;">No</th>
                                    <th>Nama Siswa</th>
                                    <th style="width:130px;">NIS</th>
                                    <th style="width:145px;">NISN</th>
                                    <th style="width:150px;">Kelas</th>
                                    <th>Wali Kelas</th>
                                </tr>
                            </thead>
                            <tbody id="krDsTbody">
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        <span class="spinner-border spinner-border-sm text-success me-2"></span>Memuat data siswa...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Tampilan Card Modern (Khusus HP) -->
                    <div class="d-md-none kr-ds-card-list" id="krDsCardList">
                        <div class="kr-ds-empty">
                            <span class="spinner-border spinner-border-sm text-success me-2"></span>Memuat data siswa...
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-center justify-content-md-between align-items-center gap-2 mt-3">
                        <div class="small text-muted text-center text-md-start" id="krDsRangeInfo">Menampilkan 0 data</div>
                        <nav aria-label="Pagination Data Siswa">
                            <ul class="pagination pagination-sm mb-0 flex-wrap justify-content-center" id="krDsPagination"></ul>
                        </nav>
                    </div>
                </div>
            </div>

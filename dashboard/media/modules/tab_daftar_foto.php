            <div class="pw-panel" id="daftar-foto-siswa">
                <div class="pw-panel-head">
                    <h5 class="pw-panel-title"><i class="bi bi-images text-warning"></i>Daftar Foto Siswa Tersimpan</h5>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <div class="form-check form-switch mb-0 small me-1">
                            <input class="form-check-input" type="checkbox" id="mdToggleThumbPhotos" checked>
                            <label class="form-check-label fw-semibold text-muted" for="mdToggleThumbPhotos">
                                <i class="bi bi-image me-1"></i>Tampilkan Foto
                            </label>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill fw-semibold px-3" onclick="window.loadMediaTab('optimasi')">
                            <i class="bi bi-aspect-ratio me-1"></i>Optimasi / Resize Foto Lama
                        </button>
                        <span class="pw-panel-badge" style="background: rgba(245, 158, 11, 0.14); color: #92400e;">
                            <i class="bi bi-collection me-1"></i><?= number_format(count($all_siswa_foto)) ?> Foto Tersimpan
                        </span>
                    </div>
                </div>
                <div class="p-3 p-md-4">
                    <!-- Filter dan Search -->
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-3">
                            <select id="filter_jurusan_tabel" class="form-select form-select-sm" onchange="filterKelasByJurusan('tabel')">
                                <option value="">Semua Jurusan</option>
                                <?php foreach ($daftar_jurusan as $j): ?>
                                <option value="<?= htmlspecialchars($j['kode']) ?>" <?= $selected_filter_jurusan === $j['kode'] ? 'selected' : '' ?>><?= htmlspecialchars($j['label']) ?> (<?= $j['jumlah_kelas'] ?> kelas)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <select id="filter_kelas_tabel" class="form-select form-select-sm">
                                <option value="">Semua Kelas</option>
                                <?php foreach ($semua_kelas as $kelas): ?>
                                <option value="<?= htmlspecialchars($kelas['nama_kelas']) ?>" data-jurusan="<?= htmlspecialchars($kelas['jurusan_kode']) ?>" <?= $selected_filter_kelas === $kelas['nama_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($kelas['nama_kelas']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-7 col-md-3">
                            <input type="search" id="search_nama" class="form-control form-control-sm" placeholder="Cari nama / NIS...">
                        </div>
                        <div class="col-5 col-md-3">
                            <select id="limit_perhalaman" class="form-select form-select-sm">
                                <option value="10">10 / hal</option>
                                <option value="50">50 / hal</option>
                                <option value="100">100 / hal</option>
                                <option value="semua">Semua</option>
                            </select>
                        </div>
                    </div>

                    <!-- Tampilan Tabel (Desktop & Tablet) -->
                    <div class="table-responsive d-none d-md-block">
                        <table class="table pw-table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>NIS</th>
                                    <th>NISN</th>
                                    <th>Nama</th>
                                    <th>Kelas</th>
                                    <th class="text-center">Foto</th>
                                    <th class="text-center text-nowrap" style="min-width: 160px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="tabel_siswa_body"></tbody>
                        </table>
                    </div>

                    <!-- Tampilan Card Modern (Khusus HP) -->
                    <div class="d-md-none md-foto-card-list" id="mdFotoCardList"></div>

                    <!-- Pagination -->
                    <nav aria-label="Page navigation" id="pagination_nav" class="mt-3 pt-2 border-top d-flex flex-column flex-md-row justify-content-between align-items-center gap-2 d-none">
                        <div class="small text-muted">
                            <span id="pagination_range_info">Menampilkan 0</span>
                            dari <strong id="total_data_terfilter"><?= count($all_siswa_foto) ?></strong> data
                            <span id="pagination_page_info" class="ms-1 text-secondary"></span>
                        </div>
                        <ul class="pagination pagination-sm mb-0 flex-wrap justify-content-center">
                            <li class="page-item disabled" id="prev_page"><a class="page-link" href="#" aria-label="Sebelumnya"><i class="bi bi-chevron-left"></i> Prev</a></li>
                            <li class="page-item" id="next_page"><a class="page-link" href="#" aria-label="Berikutnya">Next <i class="bi bi-chevron-right"></i></a></li>
                        </ul>
                    </nav>
                </div>
            </div>

            <!-- Payload JSON untuk renderer client-side modul Daftar Foto -->
            <script type="application/json" id="mdDaftarFotoData"><?= json_encode([
                'rows'                => $all_siswa_foto,
                'focusStudentId'      => $focus_student_id,
                'selectedFilterKelas' => $selected_filter_kelas,
            ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

        <!-- Modal Hasil Cek Plagiarisme Laporan PKL -->
        <div class="modal fade" id="plagiarismeModal" tabindex="-1" aria-labelledby="plagiarismeModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header text-dark" style="background: linear-gradient(135deg, #fef3c7, #fde68a);">
                        <div>
                            <h5 class="modal-title fw-bold mb-0" id="plagiarismeModalLabel">
                                <i class="fas fa-magnifying-glass-chart me-2 text-warning-emphasis"></i>Hasil Cek Plagiarisme Laporan PKL
                            </h5>
                            <div class="small text-muted" id="plagiarismeModalSub">-</div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="plagiarismeModalBody"></div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Detail PKL (Modern) -->
        <div class="modal fade pkl-detail-modal" id="detailPklModal" tabindex="-1" aria-labelledby="detailPklModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header pkl-detail-header">
                        <div class="d-flex align-items-center gap-2">
                            <i class="fas fa-id-card-clip fs-5"></i>
                            <div>
                                <h5 class="modal-title mb-0 fw-bold" id="detailPklModalLabel">Detail Bimbingan PKL</h5>
                                <small class="opacity-75">Informasi lengkap penempatan &amp; monitoring siswa</small>
                            </div>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <!-- Hero Profil Siswa -->
                        <div class="pkl-detail-hero">
                            <div class="pkl-detail-avatar" id="detail_avatar_wrap">
                                <i class="fas fa-user-graduate"></i>
                            </div>
                            <div class="min-w-0 flex-grow-1">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <h5 class="mb-0 fw-bold text-dark" id="detail_nama_siswa">-</h5>
                                    <span class="badge rounded-pill text-bg-primary" id="detail_status_badge">-</span>
                                </div>
                                <div class="small text-muted mb-2" id="detail_identitas_siswa">-</div>
                                <div class="d-flex flex-wrap gap-2">
                                    <span class="badge bg-white text-success border border-success-subtle px-2 py-1">
                                        <i class="fas fa-camera me-1"></i>Hadir: <strong id="detail_tot_hadir">0</strong>
                                    </span>
                                    <span class="badge bg-white text-primary border border-primary-subtle px-2 py-1">
                                        <i class="fas fa-book-open me-1"></i>Jurnal: <strong id="detail_tot_jurnal">0</strong>
                                    </span>
                                </div>
                            </div>
                            <div class="pkl-detail-score-box">
                                <div class="score-label">Nilai PKL</div>
                                <div class="score-num" id="detail_nilai_pkl">-</div>
                            </div>
                        </div>

                        <!-- Grid Detail Perusahaan & Periode -->
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <div class="pkl-detail-card">
                                    <div class="pkl-detail-card-title"><i class="fas fa-building"></i> Tempat PKL / DUDI</div>
                                    <div class="pkl-detail-kv">
                                        <div class="kv-label">Nama Perusahaan / Instansi</div>
                                        <div class="kv-val" id="detail_nama_perusahaan">-</div>
                                    </div>
                                    <div class="pkl-detail-kv">
                                        <div class="kv-label">Alamat Lokasi</div>
                                        <div class="kv-val fw-normal text-muted small" id="detail_alamat_perusahaan">-</div>
                                    </div>
                                    <div class="pkl-detail-kv">
                                        <div class="kv-label">Pembimbing Industri</div>
                                        <div class="kv-val"><i class="fas fa-user-tie text-muted me-1"></i><span id="detail_pembimbing_industri">-</span></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="pkl-detail-card d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="pkl-detail-card-title"><i class="fas fa-calendar-check"></i> Jadwal &amp; Dokumentasi</div>
                                        <div class="pkl-detail-kv">
                                            <div class="kv-label">Periode Pelaksanaan PKL</div>
                                            <div class="kv-val" id="detail_periode">-</div>
                                        </div>
                                    </div>
                                    <div id="detail_selfie_section" class="d-none mt-2">
                                        <div class="kv-label mb-1">Selfie Kehadiran Terbaru</div>
                                        <div class="pkl-detail-selfie-card">
                                            <img id="detail_selfie_img" src="" alt="Selfie Terbaru" class="pkl-detail-selfie-img">
                                            <div class="min-w-0">
                                                <div class="small fw-bold text-dark">Absen Selfie PKL</div>
                                                <div class="small text-muted" id="detail_selfie_info">-</div>
                                                <small class="text-success fw-semibold"><i class="fas fa-search-plus me-1"></i>Klik foto untuk perbesar</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Rincian Nilai Capaian Kompetensi (jika sudah diisi) -->
                        <div id="detail_capaian_section" class="d-none mb-3">
                            <div class="pkl-detail-card">
                                <div class="pkl-detail-card-title"><i class="fas fa-list-check"></i> Rincian Nilai Capaian Kompetensi</div>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered align-middle mb-0">
                                        <thead class="table-light small">
                                            <tr>
                                                <th>Deskripsi Capaian Kompetensi</th>
                                                <th class="text-center" style="width:95px;">Nilai</th>
                                            </tr>
                                        </thead>
                                        <tbody id="detail_capaian_tbody"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Catatan Pembimbing -->
                        <div>
                            <div class="pkl-detail-card-title mb-2"><i class="fas fa-sticky-note"></i> Catatan Pembimbing</div>
                            <div id="detail_catatan_pkl" class="pkl-detail-note-box">-</div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light border-top d-flex justify-content-between">
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3" id="detail_btn_monitoring" data-bs-dismiss="modal">
                            <i class="fas fa-camera me-1"></i>Buka Riwayat Selfie &amp; Jurnal
                        </button>
                        <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Edit PKL (Modern & Luas) -->
        <div class="modal fade pkl-detail-modal" id="editPklModal" tabindex="-1" aria-labelledby="editPklModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <form id="formEditPkl">
                        <div class="modal-header pkl-detail-header">
                            <div class="d-flex align-items-center gap-2">
                                <i class="fas fa-pen-to-square fs-5"></i>
                                <div>
                                    <h5 class="modal-title mb-0 fw-bold" id="editPklModalLabel">Edit Bimbingan PKL</h5>
                                    <small class="opacity-75">Perbarui penempatan DUDI, periode, nilai per capaian kompetensi, dan catatan pembimbing</small>
                                </div>
                            </div>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-4">
                            <input type="hidden" name="id_pkl" id="edit_id_pkl">
                            <input type="hidden" name="id_perusahaan_lama" id="edit_id_perusahaan_lama">

                            <!-- Hero Profil Siswa pada Modal Edit -->
                            <div class="pkl-detail-hero">
                                <div class="pkl-detail-avatar" id="edit_avatar_wrap">
                                    <i class="fas fa-user-graduate"></i>
                                </div>
                                <div class="min-w-0 flex-grow-1">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <h5 class="mb-0 fw-bold text-dark" id="edit_nama_siswa">-</h5>
                                        <span class="badge rounded-pill text-bg-primary" id="edit_status_badge">-</span>
                                    </div>
                                    <div class="small text-muted mb-2" id="edit_identitas_siswa">-</div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <span class="badge bg-white text-success border border-success-subtle px-2 py-1">
                                            <i class="fas fa-camera me-1"></i>Hadir: <strong id="edit_tot_hadir">0</strong>
                                        </span>
                                        <span class="badge bg-white text-primary border border-primary-subtle px-2 py-1">
                                            <i class="fas fa-book-open me-1"></i>Jurnal: <strong id="edit_tot_jurnal">0</strong>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Layout 2 Kolom Luas: Kiri (DUDI & Catatan) | Kanan (Tabel 2 Kolom Deskripsi & Nilai) -->
                            <div class="row g-3 align-items-stretch">
                                <div class="col-lg-5 d-flex flex-column gap-3">
                                    <div class="pkl-detail-card">
                                        <div class="pkl-detail-card-title"><i class="fas fa-building"></i> Penempatan DUDI &amp; Periode</div>
                                        <div class="row g-3">
                                            <div class="col-12">
                                                <label for="edit_id_perusahaan" class="form-label small fw-semibold mb-1">Perusahaan / Instansi DUDI</label>
                                                <select class="form-select form-select-sm" id="edit_id_perusahaan" name="id_perusahaan" required>
                                                    <option value="" disabled>Memuat...</option>
                                                    <?php
                                                    $stmt_perusahaan = $conn->query("SELECT id_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan");
                                                    while ($row = $stmt_perusahaan->fetch_assoc()) {
                                                        echo '<option value="' . $row['id_perusahaan'] . '">' . htmlspecialchars($row['nama_perusahaan']) . '</option>';
                                                    }
                                                    ?>
                                                </select>
                                            </div>
                                            <div class="col-sm-6">
                                                <label for="edit_mulai" class="form-label small fw-semibold mb-1">Tanggal Mulai <span class="text-muted fw-normal">(DD:MM:YYYY)</span></label>
                                                <input type="text" class="form-control form-control-sm" id="edit_mulai" name="mulai" required placeholder="DD:MM:YYYY">
                                            </div>
                                            <div class="col-sm-6">
                                                <label for="edit_akhir" class="form-label small fw-semibold mb-1">Tanggal Akhir <span class="text-muted fw-normal">(DD:MM:YYYY)</span></label>
                                                <input type="text" class="form-control form-control-sm" id="edit_akhir" name="akhir" required placeholder="DD:MM:YYYY">
                                            </div>
                                            <div class="col-sm-7">
                                                <label for="edit_pembimbing_industri" class="form-label small fw-semibold mb-1">Pembimbing Industri</label>
                                                <input type="text" class="form-control form-control-sm" id="edit_pembimbing_industri" name="pembimbing_industri" placeholder="Nama pembimbing di perusahaan">
                                            </div>
                                            <div class="col-sm-5">
                                                <label for="edit_nilai_pkl" class="form-label small fw-semibold mb-1">Nilai Akhir PKL</label>
                                                <input type="number" class="form-control form-control-sm fw-bold text-success" id="edit_nilai_pkl" name="nilai_pkl" min="0" max="100" placeholder="Otomatis / Manual">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="pkl-detail-card flex-grow-1">
                                        <div class="pkl-detail-card-title"><i class="fas fa-sticky-note"></i> Catatan Pembimbing</div>
                                        <textarea class="form-control form-control-sm" id="edit_catatan_pkl" name="catatan_pkl" rows="5" placeholder="Tuliskan perkembangan, evaluasi, atau catatan bimbingan siswa..."></textarea>
                                    </div>
                                </div>

                                <div class="col-lg-7">
                                    <!-- Penilaian Per Deskripsi Capaian Kompetensi (2 Kolom: Deskripsi & Nilai) -->
                                    <div class="pkl-detail-card h-100 d-flex flex-column">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                            <div class="pkl-detail-card-title mb-0"><i class="fas fa-award"></i> Penilaian Capaian Kompetensi (Deskripsi &amp; Nilai)</div>
                                            <div class="d-flex flex-wrap gap-1 align-items-center">
                                                <select id="edit_capaian_mapel_filter" class="form-select form-select-sm" style="width:auto; max-width:240px;" onchange="renderEditCapaianTable()">
                                                    <?php if (empty($capaian_mapel_options)): ?>
                                                        <option value="0">Belum ada data capaian</option>
                                                    <?php else: foreach ($capaian_mapel_options as $opt): ?>
                                                        <option value="<?= (int)$opt['id_mapel'] ?>" <?= (int)$opt['id_mapel'] === $default_capaian_mapel_id ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($opt['nama_mapel']) ?>
                                                        </option>
                                                    <?php endforeach; endif; ?>
                                                </select>
                                                <select id="edit_capaian_tingkat_filter" class="form-select form-select-sm" style="width:auto;" onchange="renderEditCapaianTable()">
                                                    <option value="">Semua Tingkat</option>
                                                    <option value="XII" selected>Kelas XII</option>
                                                    <option value="XI">Kelas XI</option>
                                                    <option value="X">Kelas X</option>
                                                </select>
                                                <?php if ($default_capaian_mapel_id > 0): ?>
                                                    <a href="../pages/capaian_kompetensi.php?id=<?= $default_capaian_mapel_id ?>&tingkat=XII" id="linkKelolaCapaianPkl" target="_blank" class="btn btn-sm btn-outline-success" title="Kelola Deskripsi di Capaian Kompetensi">
                                                        <i class="fas fa-external-link-alt"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="table-responsive flex-grow-1" style="max-height:440px;">
                                            <table class="table table-sm table-bordered table-hover align-middle mb-0">
                                                <thead class="table-light small text-uppercase sticky-top">
                                                    <tr>
                                                        <th>Deskripsi Capaian Kompetensi</th>
                                                        <th class="text-center" style="width:130px;">Nilai (0–100)</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="edit_capaian_tbody">
                                                    <tr><td colspan="2" class="text-center text-muted small py-3">Memuat daftar capaian kompetensi...</td></tr>
                                                </tbody>
                                            </table>
                                        </div>
                                        <div class="d-flex flex-wrap justify-content-between align-items-center mt-2 small text-muted">
                                            <span>Diambil dari master <strong>Capaian Kompetensi</strong>. Setiap deskripsi memiliki nilai tersendiri.</span>
                                            <span id="edit_capaian_avg_info" class="fw-bold text-success"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer bg-light border-top">
                            <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-sm btn-success rounded-pill px-4 fw-bold"><i class="fas fa-save me-1"></i>Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Modal Khusus Isi Nilai per Capaian Kompetensi PKL -->
        <div class="modal fade pkl-detail-modal" id="nilaiCapaianPklModal" tabindex="-1" aria-labelledby="nilaiCapaianPklLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <form id="formNilaiCapaianPkl">
                        <input type="hidden" name="action" value="simpan_nilai_capaian">
                        <input type="hidden" name="id_pkl" id="nc_id_pkl">
                        <div class="modal-header pkl-detail-header">
                            <div class="d-flex align-items-center gap-2">
                                <i class="fas fa-award fs-5 text-warning"></i>
                                <div>
                                    <h5 class="modal-title mb-0 fw-bold" id="nilaiCapaianPklLabel">Isi Nilai per Capaian Kompetensi PKL</h5>
                                    <small class="opacity-75">Masukkan nilai (0–100) untuk setiap deskripsi capaian kompetensi PKL</small>
                                </div>
                            </div>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-4">
                            <!-- Hero Profil Ringkas Siswa -->
                            <div class="pkl-detail-hero">
                                <div class="pkl-detail-avatar" id="nc_avatar_wrap">
                                    <i class="fas fa-user-graduate"></i>
                                </div>
                                <div class="min-w-0 flex-grow-1">
                                    <h5 class="mb-1 fw-bold text-dark" id="nc_nama_siswa">-</h5>
                                    <div class="small text-muted mb-1" id="nc_identitas_siswa">-</div>
                                    <div class="small fw-semibold text-success" id="nc_perusahaan_siswa">-</div>
                                </div>
                                <div class="pkl-detail-score-box">
                                    <div class="score-label">Rata-Rata</div>
                                    <div class="score-num" id="nc_nilai_avg_view">-</div>
                                    <input type="hidden" name="nilai_pkl" id="nc_nilai_pkl_hidden">
                                </div>
                            </div>

                            <!-- Tabel 2 Kolom Khusus Isi Nilai Capaian Kompetensi -->
                            <div class="pkl-detail-card">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                    <div class="pkl-detail-card-title mb-0"><i class="fas fa-list-check"></i> Daftar Capaian Kompetensi PKL</div>
                                    <div class="d-flex flex-wrap gap-1 align-items-center">
                                        <select id="nc_mapel_filter" class="form-select form-select-sm" style="width:auto; max-width:250px;" onchange="renderNcCapaianTable()">
                                            <?php if (empty($capaian_mapel_options)): ?>
                                                <option value="0">Belum ada mapel PKL</option>
                                            <?php else: foreach ($capaian_mapel_options as $opt): ?>
                                                <option value="<?= (int)$opt['id_mapel'] ?>" <?= (int)$opt['id_mapel'] === $default_capaian_mapel_id ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($opt['nama_mapel']) ?>
                                                </option>
                                            <?php endforeach; endif; ?>
                                        </select>
                                        <select id="nc_tingkat_filter" class="form-select form-select-sm" style="width:auto;" onchange="renderNcCapaianTable()">
                                            <option value="">Semua Tingkat</option>
                                            <option value="XII" selected>Kelas XII</option>
                                            <option value="XI">Kelas XI</option>
                                            <option value="X">Kelas X</option>
                                        </select>
                                        <?php if ($default_capaian_mapel_id > 0): ?>
                                            <a href="../pages/capaian_kompetensi.php?id=<?= $default_capaian_mapel_id ?>&tingkat=XII" id="nc_link_kelola" target="_blank" class="btn btn-sm btn-outline-success" title="Kelola Deskripsi Capaian Kompetensi">
                                                <i class="fas fa-external-link-alt"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="table-responsive" style="max-height:430px;">
                                    <table class="table table-sm table-bordered table-hover align-middle mb-0">
                                        <thead class="table-light small text-uppercase sticky-top">
                                            <tr>
                                                <th class="text-center" style="width:46px;">No</th>
                                                <th>Deskripsi Capaian Kompetensi</th>
                                                <th class="text-center" style="width:135px;">Nilai (0–100)</th>
                                            </tr>
                                        </thead>
                                        <tbody id="nc_capaian_tbody">
                                            <tr><td colspan="3" class="text-center text-muted small py-3">Memuat daftar capaian kompetensi...</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="d-flex flex-wrap justify-content-between align-items-center mt-2 small text-muted">
                                    <span>90–100: <strong>Sangat Kompeten</strong> &bull; 75–89: <strong>Kompeten</strong> &bull; 60–74: <strong>Cukup Kompeten</strong> &bull; &lt;60: <strong>Belum Kompeten</strong></span>
                                    <span id="nc_avg_info" class="fw-bold text-success"></span>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer bg-light border-top">
                            <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-sm btn-success rounded-pill px-4 fw-bold"><i class="fas fa-save me-1"></i>Simpan Nilai Capaian</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Modal Monitoring Per Siswa -->
        <div class="modal fade" id="monitoringSiswaModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <div>
                            <h5 class="modal-title mb-0" id="monSiswaTitle"><i class="fas fa-camera me-2"></i>Monitoring PKL Siswa</h5>
                            <small id="monSiswaSub" class="opacity-75"></small>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="monSiswaBody">
                        <div class="text-center py-5 text-muted"><i class="fas fa-spinner fa-spin fa-2x mb-2"></i><div>Memuat data kehadiran &amp; jurnal...</div></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Validasi Pembimbing -->
        <div class="modal fade" id="validasiPklModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form id="formValidasiPkl">
                        <div class="modal-header">
                            <h5 class="modal-title" id="validasiModalTitle">Validasi Monitoring PKL</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" id="val_tipe" name="tipe">
                            <input type="hidden" id="val_id" name="id">
                            <p class="mb-2 small text-muted">Siswa: <strong id="val_nama_siswa" class="text-dark"></strong></p>
                            <div class="mb-3">
                                <label for="val_status" class="form-label fw-semibold">Status Validasi</label>
                                <select class="form-select" id="val_status" name="status_validasi" required></select>
                            </div>
                            <div class="mb-2">
                                <label for="val_catatan" class="form-label fw-semibold">Catatan Pembimbing (Opsional)</label>
                                <textarea class="form-control" id="val_catatan" name="catatan_pembimbing" rows="3" placeholder="Tulis umpan balik atau arahan untuk siswa..."></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-success"><i class="fas fa-save me-1"></i>Simpan Validasi</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Modal Preview Foto -->
        <div class="modal fade" id="fotoPklModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content bg-dark text-white border-0">
                    <div class="modal-header border-0 pb-0">
                        <h6 class="modal-title" id="fotoPklCaption">Preview Foto</h6>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body text-center">
                        <img id="fotoPklImg" src="" alt="Preview Foto PKL" class="img-fluid rounded" style="max-height:75vh;">
                    </div>
                </div>
            </div>
        </div>

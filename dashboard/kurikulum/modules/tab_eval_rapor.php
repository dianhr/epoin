            <div class="kr-panel">
                <div class="kr-panel-head">
                    <div>
                        <h5><i class="bi bi-file-earmark-richtext-fill text-success me-2"></i>Manajemen &amp; Pencetakan e-Rapor</h5>
                        <small class="text-muted">Akses cepat pengelolaan e-Rapor, catatan wali kelas, dan pencetakan rapor per kelas.</small>
                    </div>
                </div>
                <div class="p-4">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="border rounded-4 p-4 h-100 bg-light">
                                <h6 class="fw-bold text-success mb-2"><i class="bi bi-file-earmark-bar-graph-fill me-2"></i>Dashboard e-Rapor</h6>
                                <p class="small text-muted mb-3">Kelola capaian kompetensi, ekstrakurikuler rapor, kehadiran, dan cetak rapor siswa.</p>
                                <a href="../rapor/index.php" class="btn btn-success btn-sm rounded-pill px-4 fw-bold">Buka e-Rapor</a>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="border rounded-4 p-4 h-100 bg-light">
                                <h6 class="fw-bold text-primary mb-2"><i class="bi bi-printer-fill me-2"></i>Cetak Semua Rapor</h6>
                                <p class="small text-muted mb-3">Cetak massal rapor, cover, biodata, dan lampiran PKL per kelas secara sekaligus.</p>
                                <a href="../rapor/cetak_semua_rapor.php" class="btn btn-primary btn-sm rounded-pill px-4 fw-bold">Cetak Massal</a>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="border rounded-4 p-4 h-100 bg-light">
                                <h6 class="fw-bold text-warning mb-2"><i class="bi bi-chat-square-text-fill me-2"></i>Catatan Wali Kelas</h6>
                                <p class="small text-muted mb-3">Pantau dan lengkapi catatan perkembangan siswa dari wali kelas sebelum cetak rapor.</p>
                                <a href="../rapor/input_catatan_walas.php" class="btn btn-warning text-dark btn-sm rounded-pill px-4 fw-bold">Catatan Walas</a>
                            </div>
                        </div>
                    </div>

                    <!-- Pengaturan Semester Tujuan Nilai PKL di Leger -->
                    <div class="mt-4 p-4 rounded-4 border bg-white" style="border-left: 5px solid #0d9488 !important;">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                            <div>
                                <h6 class="fw-bold mb-1 text-dark">
                                    <i class="bi bi-briefcase-fill text-success me-2"></i>Pengaturan Semester Tujuan Nilai PKL di Leger
                                </h6>
                                <p class="small text-muted mb-0">
                                    Menentukan ke semester berapa nilai rata-rata PKL (dari 4 komponen rapor PKL) otomatis dimasukkan ke tabel <code>tb_leger_nilai</code> saat pembimbing menginput nilai atau saat rapor PKL dicetak.
                                </p>
                            </div>
                            <span class="badge rounded-pill <?= $pkl_leger_semester_cfg === 'auto' ? 'bg-secondary' : 'bg-success' ?> px-3 py-2">
                                Aktif: <?= $pkl_leger_semester_cfg === 'auto' ? 'Otomatis' : ('Semester ' . htmlspecialchars($pkl_leger_semester_cfg)) ?>
                            </span>
                        </div>
                        <div class="row g-3 align-items-end">
                            <div class="col-md-7">
                                <form method="POST" class="d-flex flex-wrap align-items-end gap-2">
                                    <input type="hidden" name="action" value="simpan_semester_pkl_leger">
                                    <div class="flex-grow-1" style="min-width:220px;">
                                        <label class="form-label small fw-semibold mb-1">Pilih Semester Tujuan Leger PKL</label>
                                        <select name="pkl_leger_semester" class="form-select form-select-sm">
                                            <option value="auto" <?= $pkl_leger_semester_cfg === 'auto' ? 'selected' : '' ?>>Otomatis (Sesuai Tingkat Kelas &amp; Bulan Berjalan)</option>
                                            <option value="1" <?= $pkl_leger_semester_cfg === '1' ? 'selected' : '' ?>>Kunci ke Semester 1 (Kelas X Ganjil)</option>
                                            <option value="2" <?= $pkl_leger_semester_cfg === '2' ? 'selected' : '' ?>>Kunci ke Semester 2 (Kelas X Genap)</option>
                                            <option value="3" <?= $pkl_leger_semester_cfg === '3' ? 'selected' : '' ?>>Kunci ke Semester 3 (Kelas XI Ganjil)</option>
                                            <option value="4" <?= $pkl_leger_semester_cfg === '4' ? 'selected' : '' ?>>Kunci ke Semester 4 (Kelas XI Genap)</option>
                                            <option value="5" <?= $pkl_leger_semester_cfg === '5' ? 'selected' : '' ?>>Kunci ke Semester 5 (Kelas XII Ganjil — Disarankan)</option>
                                            <option value="6" <?= $pkl_leger_semester_cfg === '6' ? 'selected' : '' ?>>Kunci ke Semester 6 (Kelas XII Genap)</option>
                                        </select>
                                    </div>
                                    <button type="submit" class="btn btn-success btn-sm rounded-pill px-4 fw-bold">
                                        <i class="bi bi-save me-1"></i>Simpan Pengaturan
                                    </button>
                                </form>
                            </div>
                            <div class="col-md-5 text-md-end">
                                <form method="POST" class="d-inline" onsubmit="return confirm('Sinkronkan seluruh nilai rata-rata PKL siswa yang sudah ada ke leger sesuai semester terpilih sekarang?')">
                                    <input type="hidden" name="action" value="sinkron_semua_pkl_leger">
                                    <button type="submit" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-semibold">
                                        <i class="bi bi-arrow-repeat me-1"></i>Sinkronkan Semua Nilai PKL ke Leger
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

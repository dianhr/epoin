<?php
/**
 * Modul Tab: Catat Pelanggaran Siswa — Satgas Kedisiplinan SPA
 */
?>
<div class="sg-tab-view" data-tab="catat"
     data-hari-ini="<?= (int)$kpi_hari_ini ?>"
     data-total="<?= (int)$kpi_total ?>"
     data-menunggu="<?= (int)$kpi_menunggu ?>"
     data-anggota="<?= (int)$kpi_anggota_aktif ?>">

    <?php if ($is_manager): ?>
    <!-- 4 KPI Ringkas -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="sg-kpi-card" style="border-top-color:#dc2626;" onclick="sgApp.switchTab('riwayat')" role="button">
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Hari Ini</div>
                <div class="fs-3 fw-bold text-danger mt-1"><?= number_format($kpi_hari_ini) ?></div>
                <div class="small text-muted"><?= date('d M Y') ?></div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="sg-kpi-card" style="border-top-color:#065f46;" onclick="sgApp.switchTab('riwayat')" role="button">
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Total Laporan</div>
                <div class="fs-3 fw-bold text-success mt-1"><?= number_format($kpi_total) ?></div>
                <div class="small text-muted">Masuk sistem poin</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="sg-kpi-card" style="border-top-color:#f59e0b;" onclick="sgApp.switchTab('riwayat')" role="button">
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Menunggu Review</div>
                <div class="fs-3 fw-bold text-warning mt-1"><?= number_format($kpi_menunggu) ?></div>
                <div class="small text-muted">Verifikasi Admin/BK</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="sg-kpi-card" style="border-top-color:#0284c7;" onclick="sgApp.switchTab('anggota')" role="button">
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Anggota Aktif</div>
                <div class="fs-3 fw-bold text-primary mt-1"><?= number_format($kpi_anggota_aktif) ?></div>
                <div class="small text-muted">Siswa bertugas</div>
            </div>
        </div>
    </div>
    <?php elseif ($satgas_member): ?>
    <div class="sg-card p-3 mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2" style="background:linear-gradient(125deg,#043326,#065f46);color:#fff;border-bottom:3px solid #f59e0b;">
        <div>
            <span class="badge rounded-pill bg-warning text-dark mb-1">TUGAS TAMBAHAN AKTIF</span>
            <div class="fw-bold"><?= sg_h($satgas_member['jabatan']) ?></div>
            <?php if (!empty($satgas_member['regu'])): ?>
                <div class="small opacity-75">Regu / Seksi: <?= sg_h($satgas_member['regu']) ?></div>
            <?php endif; ?>
        </div>
        <button type="button" class="btn btn-sm btn-outline-light rounded-pill px-3" onclick="sgApp.switchTab('riwayat')">
            <i class="bi bi-clock-history me-1"></i>Riwayat Saya
        </button>
    </div>
    <?php endif; ?>

    <!-- Form Pencatatan Pelanggaran -->
    <div class="sg-card">
        <div class="sg-card-header">
            <h5 class="mb-0 fw-bold fs-6"><i class="bi bi-shield-exclamation text-danger me-2"></i>Form Pencatatan Pelanggaran Tata Tertib</h5>
            <small class="text-muted">Otomatis masuk ke poin siswa dan dapat diverifikasi oleh Admin / BK / Kesiswaan.</small>
        </div>
        <div class="sg-card-body">
            <!-- Langkah 1: Cari & Pilih Siswa Pelanggar -->
            <div class="mb-3">
                <label class="form-label small fw-bold">Cari &amp; Pilih Siswa yang Melanggar <span class="text-danger">*</span></label>
                <div class="row g-2 mb-2">
                    <div class="col-12 col-md-4">
                        <select id="filterKelasPelanggar" class="form-select form-select-sm">
                            <option value="0">Semua Kelas</option>
                            <?php foreach ($daftar_kelas as $k): ?>
                                <option value="<?= (int)$k['id_kelas'] ?>"><?= sg_h($k['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-8">
                        <div class="input-group input-group-sm">
                            <input type="search" id="cariPelanggarInput" class="form-control" placeholder="Ketik nama siswa atau NIS lalu pilih dari daftar...">
                            <button type="button" class="btn btn-emerald px-3" onclick="sgApp.cariSiswa('pelanggar')"><i class="bi bi-search me-1"></i>Cari</button>
                        </div>
                    </div>
                </div>
                <div id="hasilPelanggarBox" class="sg-result-box d-none"></div>
            </div>

            <!-- Form Detail Pelanggaran (muncul setelah siswa dipilih) -->
            <form id="formCatatPelanggaran" class="d-none sg-report-card">
                <input type="hidden" name="action" value="catat_pelanggaran">
                <input type="hidden" name="csrf_token" value="<?= sg_h($sg_csrf_token) ?>">
                <input type="hidden" name="id_siswa_pelanggar" id="id_siswa_pelanggar">
                <input type="hidden" name="foto_bukti_base64" id="foto_bukti_base64">

                <!-- 1. Identitas Siswa -->
                <div class="sg-student-strip">
                    <div id="portalFotoSiswaWrap" class="mb-1"></div>
                    <span class="badge bg-danger-subtle text-danger rounded-pill px-3 py-1" style="font-size:0.7rem;">SISWA PELANGGAR</span>
                    <h6 class="fw-bold mt-1 mb-0" id="portalNamaSiswa">-</h6>
                    <div class="small text-muted" id="portalMetaSiswa">-</div>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 mt-2" onclick="sgApp.resetPelanggar()">
                        <i class="bi bi-arrow-repeat me-1"></i>Ganti Siswa
                    </button>
                </div>

                <!-- 2. Tanggal, Waktu & Lokasi -->
                <div class="sg-section-box">
                    <div class="row g-2">
                        <div class="col-6 col-md-4">
                            <label class="form-label small fw-bold mb-1" for="inputTanggal">Tanggal <span class="text-danger">*</span></label>
                            <input type="date" class="form-control form-control-sm" id="inputTanggal" name="tanggal" value="<?= sg_h($today) ?>" max="<?= sg_h($today) ?>" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-bold mb-1" for="inputWaktu">Waktu</label>
                            <input type="time" class="form-control form-control-sm" id="inputWaktu" name="waktu" value="<?= date('H:i') ?>">
                        </div>
                        <div class="col-12 col-md-5">
                            <label class="form-label small fw-bold mb-1" for="inputLokasi">Tempat / Lokasi <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="inputLokasi" name="lokasi" required placeholder="Gerbang Utama / Kantin / Koridor">
                        </div>
                    </div>
                </div>

                <!-- 3. Jenis Pelanggaran Multi-Item -->
                <div class="sg-section-box">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <label class="form-label small fw-bold mb-0 text-success">Jenis Pelanggaran &amp; Bobot <span class="text-danger">*</span></label>
                        <span class="badge bg-danger rounded-pill px-3 py-1" id="portalTotalBobot">Total Bobot: 0 Poin</span>
                    </div>
                    <div id="portalItemsContainer" class="d-grid gap-2 mb-2"></div>
                    <button type="button" class="btn btn-sm btn-outline-success rounded-pill w-100 fw-bold" onclick="sgApp.tambahItem()">
                        <i class="bi bi-plus-circle-fill me-1"></i>Tambah Item Pelanggaran
                    </button>
                </div>

                <!-- 4. Foto Bukti Kamera HP (Smart Resize, Enhance, Deteksi Wajah & Cahaya) -->
                <div class="sg-cam-box">
                    <div class="small fw-bold text-success mb-2">
                        <i class="bi bi-camera-fill me-1"></i>Foto Bukti
                        <?= $is_manager ? '<span class="text-muted fw-normal">(Opsional untuk Admin/BK)</span>' : '<span class="text-danger">* (Wajib Kamera HP)</span>' ?>
                    </div>
                    <div class="d-flex justify-content-center flex-wrap gap-2 mb-2">
                        <button type="button" class="btn btn-sm btn-emerald rounded-pill px-3 fw-semibold" id="pBtnOpenCam" onclick="sgApp.toggleCam()">
                            <i class="bi bi-camera-video me-1"></i>Buka Kamera HP
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 d-none" id="pBtnSwitchCam" onclick="sgApp.switchCam()">
                            <i class="bi bi-arrow-left-right me-1"></i>Ganti
                        </button>
                        <button type="button" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3 d-none" id="pBtnSnapCam" onclick="sgApp.snapCam()">
                            <i class="bi bi-camera-fill me-1"></i>Jepret Foto
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 d-none" id="pBtnRetakeCam" onclick="sgApp.retakeCam()">
                            <i class="bi bi-arrow-repeat me-1"></i>Ulangi
                        </button>
                    </div>

                    <!-- Indikator Live: Deteksi Cahaya, Ketajaman & Wajah -->
                    <div id="pCamStatusBar" class="sg-cam-status d-none mb-2">
                        <span id="pBadgeLight" class="badge rounded-pill text-bg-secondary"><i class="bi bi-brightness-high me-1"></i>Cahaya: Cek...</span>
                        <span id="pBadgeSharp" class="badge rounded-pill text-bg-secondary"><i class="bi bi-stars me-1"></i>Fokus: Cek...</span>
                        <span id="pBadgeFace" class="badge rounded-pill text-bg-secondary"><i class="bi bi-person-bounding-box me-1"></i>Wajah: Memuat...</span>
                    </div>

                    <!-- Viewport Kamera + Overlay Kotak Wajah -->
                    <div id="pCamStage" class="sg-cam-stage d-none mx-auto my-2">
                        <video id="pCamVideo" autoplay playsinline muted class="sg-cam-video"></video>
                        <canvas id="pCamOverlay" class="sg-cam-overlay"></canvas>
                        <div id="pCamGuide" class="sg-cam-guide">Arahkan kamera ke subjek pelanggaran</div>
                    </div>

                    <canvas id="pCamCanvas" class="d-none"></canvas>
                    <img id="pCamPreview" class="d-none rounded-3 border border-success mx-auto mt-2 shadow-sm" style="max-height:260px; max-width:100%; object-fit:contain;" alt="Preview Bukti">

                    <!-- Panel Enhance Foto (muncul setelah jepret) -->
                    <div id="pEnhancePanel" class="sg-enhance-panel d-none mt-2 text-start">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="pChkEnhance" checked onchange="sgApp.reprocessPhoto()">
                                <label class="form-check-label small fw-bold text-success" for="pChkEnhance">
                                    <i class="bi bi-magic me-1"></i>Auto-Enhance Foto
                                </label>
                            </div>
                            <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0 small" onclick="sgApp.resetEnhance()" style="font-size:0.72rem;">
                                Reset
                            </button>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label mb-0 d-flex justify-content-between" style="font-size:0.72rem;">
                                    <span>Kecerahan</span><span id="pValBright" class="fw-bold text-success">0</span>
                                </label>
                                <input type="range" class="form-range" id="pRangeBright" min="-20" max="30" step="2" value="0" oninput="sgApp.reprocessPhoto()">
                            </div>
                            <div class="col-6">
                                <label class="form-label mb-0 d-flex justify-content-between" style="font-size:0.72rem;">
                                    <span>Ketajaman</span><span id="pValSharp" class="fw-bold text-success">45%</span>
                                </label>
                                <input type="range" class="form-range" id="pRangeSharp" min="0" max="100" step="5" value="45" oninput="sgApp.reprocessPhoto()">
                            </div>
                        </div>
                    </div>

                    <div id="pCamHint" class="text-muted mt-2" style="font-size:0.75rem;">
                        Kamera langsung saja (tanpa galeri). Auto-resize &le; 800 px, kompres hemat (&le; 90 KB) tetap tajam.
                    </div>
                </div>

                <!-- 5. Catatan -->
                <div class="mb-3">
                    <label class="form-label small fw-bold mb-1" for="inputCatatan">Catatan Kronologi (Opsional)</label>
                    <textarea class="form-control form-control-sm" id="inputCatatan" name="catatan_kejadian" rows="2" placeholder="Catatan singkat kejadian di lapangan..."></textarea>
                </div>

                <button type="submit" id="btnSubmitCatat" class="btn btn-emerald py-2 px-4 rounded-pill fw-bold w-100 shadow-sm">
                    <i class="bi bi-send-check-fill me-2"></i>Simpan Laporan Pelanggaran
                </button>
            </form>
        </div>
    </div>

    <script type="application/json" id="sgMasterPoinData"><?= json_encode($master_poin, JSON_UNESCAPED_UNICODE) ?></script>
</div>

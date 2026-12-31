<?php
/**
 * Mapping Perusahaan & Guru Pembimbing (Hubin) — SPA Modular
 * Alur 3 Tahap:
 *   1. Update Data Perusahaan (perusahaan.php)
 *   2. Mapping Siswa ke Perusahaan (checklist cepat urut absensi terbaik, tanpa input guru pembimbing)
 *   3. Mapping Guru Pembimbing (checklist cepat khusus siswa yang SUDAH memiliki perusahaan PKL)
 */
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/_layout.php';

hubin_require_auth();

$mpCssVer = @filemtime(__DIR__ . '/../assets/css/hubin-mapping-perusahaan.css') ?: time();
$mpJsVer  = @filemtime(__DIR__ . '/../assets/js/hubin-mapping-perusahaan.js') ?: time();

$extraHead = '<link href="../assets/css/hubin-mapping-perusahaan.css?v=' . $mpCssVer . '" rel="stylesheet">';
hubin_render_layout_start('Mapping Perusahaan', 'mapping_perusahaan.php', $extraHead);
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-0"><i class="bi bi-building-add text-success me-2"></i>Mapping Perusahaan &amp; Pembimbing PKL</h4>
        <div class="small text-muted">Alur kerja berurutan: <strong>1. Update Perusahaan</strong> &rarr; <strong>2. Mapping Siswa ke Perusahaan</strong> &rarr; <strong>3. Mapping Guru Pembimbing</strong>.</div>
    </div>
    <a href="prosesPKL.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3 fw-semibold">
        <i class="bi bi-kanban me-1"></i>Lihat Semua Data PKL
    </a>
</div>

<!-- STEPPER ALUR 3 TAHAP (SPA SWITCHER) -->
<div class="hubin-card p-2 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="perusahaan.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-semibold">
            <span class="badge bg-secondary rounded-pill me-1">1</span>Update Data Perusahaan
            <i class="bi bi-box-arrow-up-right ms-1" style="font-size:0.72rem;"></i>
        </a>
        <i class="bi bi-chevron-right text-muted d-none d-md-inline"></i>
        <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-bold" id="mpTabBtnCompany" onclick="mpSwitchStage('company')">
            <span class="badge bg-light text-success rounded-pill me-1">2</span>Mapping Siswa ke Perusahaan
        </button>
        <i class="bi bi-chevron-right text-muted d-none d-md-inline"></i>
        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold" id="mpTabBtnGuru" onclick="mpSwitchStage('guru')">
            <span class="badge bg-primary text-white rounded-pill me-1">3</span>Mapping Guru Pembimbing
        </button>
    </div>
</div>

<!-- =====================================================================
     TAHAP 2: MAPPING SISWA KE PERUSAHAAN (URUT ABSENSI TERBAIK, TANPA GURU)
     ===================================================================== -->
<div id="mpStageCompany">
    <div class="mp-split-grid">
        <!-- PANEL KIRI: DAFTAR PERUSAHAAN / DUDI -->
        <div class="hubin-card mp-company-panel">
            <div class="hubin-card-head py-2 px-3">
                <div class="fw-bold small text-dark"><i class="bi bi-buildings text-success me-1"></i>Daftar Perusahaan</div>
                <span class="badge bg-success-subtle text-success rounded-pill" id="mpCompanyCount">...</span>
            </div>
            <div class="p-2 border-bottom bg-light">
                <input type="search" id="mpSearchCompany" class="form-control form-control-sm rounded-pill px-3" placeholder="Cari nama / alamat perusahaan...">
            </div>
            <div class="mp-company-list" id="mpCompanyList">
                <div class="text-center text-muted small py-4">
                    <div class="spinner-border spinner-border-sm text-success me-1"></div>Memuat perusahaan...
                </div>
            </div>
        </div>

        <!-- PANEL KANAN: CHECKLIST SISWA KE PERUSAHAAN -->
        <div class="hubin-card">
            <div id="mpEmptyStage" class="mp-empty-stage">
                <div class="mp-empty-ico"><i class="bi bi-building-check"></i></div>
                <h5 class="fw-bold text-dark mb-1">Tahap 2: Pilih Perusahaan di Sebelah Kiri</h5>
                <p class="small mb-0 mx-auto" style="max-width:460px;">
                    Klik 1 perusahaan mitra untuk langsung mencentang siswa yang akan PKL di perusahaan tersebut (diurutkan dari <strong>absensi terbaik</strong>). Penentuan guru pembimbing dilakukan terpisah di <strong>Tahap 3</strong>.
                </p>
            </div>

            <div id="mpWorkspace" class="d-none">
                <form id="mpSaveForm">
                    <div class="hubin-card-head">
                        <div class="min-w-0">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <h5 class="fw-bold mb-0 text-dark" id="mpActiveCompanyName">-</h5>
                                <span class="badge bg-success rounded-pill px-3" id="mpSelectedBadge">0 siswa dipilih</span>
                            </div>
                            <div class="small text-muted text-truncate" id="mpActiveCompanyAddr">-</div>
                        </div>
                    </div>

                    <div class="p-3">
                        <div id="mpAlertHost"></div>

                        <!-- Periode PKL & Pembimbing Industri (Tanpa Guru Pembimbing) -->
                        <div class="bg-light border rounded-3 p-3 mb-3">
                            <div class="small fw-bold text-success mb-2"><i class="bi bi-calendar-range me-1"></i>Periode PKL di Perusahaan Ini</div>
                            <div class="row g-2">
                                <div class="col-6 col-md-3">
                                    <label class="form-label small fw-semibold mb-1" for="mpTglMulai">Mulai PKL <span class="text-danger">*</span></label>
                                    <input type="date" id="mpTglMulai" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label small fw-semibold mb-1" for="mpTglAkhir">Akhir PKL <span class="text-danger">*</span></label>
                                    <input type="date" id="mpTglAkhir" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold mb-1" for="mpPembIndustri">Pembimbing Industri / Mentor DUDI <span class="text-muted fw-normal">(Opsional)</span></label>
                                    <input type="text" id="mpPembIndustri" class="form-control form-control-sm" placeholder="Nama pembimbing di perusahaan (boleh dikosongkan)...">
                                </div>
                            </div>
                        </div>

                        <!-- Filter Siswa & Periode Absensi -->
                        <div class="row g-2 align-items-end mb-2">
                            <div class="col-6 col-md-2">
                                <label class="form-label small text-muted mb-1" for="mpFilterTingkat">Tingkat</label>
                                <select id="mpFilterTingkat" class="form-select form-select-sm">
                                    <option value="XII" selected>Kelas XII</option>
                                    <option value="XI">Kelas XI</option>
                                    <option value="X">Kelas X</option>
                                    <option value="ALL">Semua Tingkat</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small text-muted mb-1" for="mpFilterJurusan">Jurusan</label>
                                <select id="mpFilterJurusan" class="form-select form-select-sm"></select>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small text-muted mb-1" for="mpFilterKelas">Kelas</label>
                                <select id="mpFilterKelas" class="form-select form-select-sm"></select>
                            </div>
                            <div class="col-6 col-md-5">
                                <label class="form-label small text-muted mb-1">Periode Penilaian Absensi</label>
                                <div class="input-group input-group-sm">
                                    <input type="date" id="mpAbsMulai" class="form-control" title="Tanggal mulai absensi">
                                    <span class="input-group-text">s/d</span>
                                    <input type="date" id="mpAbsSelesai" class="form-control" title="Tanggal selesai absensi">
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <input type="search" id="mpSearchStudent" class="form-control form-control-sm rounded-pill px-3" style="width: 210px;" placeholder="Cari nama / NIS / kelas...">
                                <div class="form-check form-switch mb-0 small">
                                    <input class="form-check-input" type="checkbox" id="mpFilterHanyaBelum" checked>
                                    <label class="form-check-label text-muted" for="mpFilterHanyaBelum">Sembunyikan siswa PT lain</label>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-1">
                                <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-2 py-0" style="font-size:0.75rem;" onclick="mpSelectTopN(5)">+ Top 5 Terbaik</button>
                                <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-2 py-0" style="font-size:0.75rem;" onclick="mpSelectTopN(10)">+ Top 10 Terbaik</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-2 py-0" style="font-size:0.75rem;" onclick="mpClearSelection()">Bersihkan</button>
                            </div>
                        </div>

                        <div class="small text-muted mb-2" id="mpStudentCountInfo">-</div>

                        <div class="table-responsive border rounded-3" style="max-height: 520px; overflow-y: auto;">
                            <table class="table hubin-table table-hover mb-0 small align-middle">
                                <thead style="position: sticky; top: 0; z-index: 2;">
                                    <tr>
                                        <th class="text-center" style="width:44px;"><i class="bi bi-check2-square"></i></th>
                                        <th class="text-center" style="width:48px;">Rank</th>
                                        <th>Siswa &amp; Kelas</th>
                                        <th class="text-center">Absensi</th>
                                        <th class="text-center">H / S / I / A</th>
                                        <th class="text-end">Status PKL</th>
                                    </tr>
                                </thead>
                                <tbody id="mpStudentTbody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="mp-sticky-bar">
                        <div class="small text-dark" id="mpStickySummary">0 siswa dipilih</div>
                        <button type="submit" id="mpBtnSave" class="btn btn-success rounded-pill px-4 fw-bold">
                            <i class="bi bi-save-fill me-1"></i>Simpan Mapping Perusahaan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- =====================================================================
     TAHAP 3: MAPPING GURU PEMBIMBING (CHECKLIST SISWA BERPERUSAHAAN)
     ===================================================================== -->
<div id="mpStageGuru" class="d-none">
    <div class="mp-split-grid">
        <!-- PANEL KIRI: DAFTAR GURU PEMBIMBING -->
        <div class="hubin-card mp-company-panel">
            <div class="hubin-card-head py-2 px-3">
                <div class="fw-bold small text-dark"><i class="bi bi-person-workspace text-primary me-1"></i>Daftar Guru</div>
                <span class="badge bg-primary-subtle text-primary rounded-pill" id="mpGuruCount">...</span>
            </div>
            <div class="p-2 border-bottom bg-light">
                <input type="search" id="mpSearchGuru" class="form-control form-control-sm rounded-pill px-3" placeholder="Cari nama / NIP guru...">
            </div>
            <div class="mp-company-list" id="mpGuruList">
                <div class="text-center text-muted small py-4">
                    <div class="spinner-border spinner-border-sm text-primary me-1"></div>Memuat daftar guru...
                </div>
            </div>
        </div>

        <!-- PANEL KANAN: CHECKLIST SISWA YANG SUDAH PUNYA PERUSAHAAN -->
        <div class="hubin-card">
            <div id="mpGuruEmptyStage" class="mp-empty-stage">
                <div class="mp-empty-ico" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-person-check-fill"></i></div>
                <h5 class="fw-bold text-dark mb-1">Tahap 3: Pilih Guru Pembimbing di Sebelah Kiri</h5>
                <p class="small mb-0 mx-auto" style="max-width:460px;">
                    Hanya siswa yang <strong>sudah dimapping ke perusahaan PKL</strong> yang tampil di sini. Cukup centang siswa yang dibimbing oleh guru terpilih lalu klik <strong>Simpan</strong>.
                </p>
            </div>

            <div id="mpGuruWorkspace" class="d-none">
                <form id="mpGuruSaveForm">
                    <div class="hubin-card-head">
                        <div class="min-w-0">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <h5 class="fw-bold mb-0 text-dark" id="mpActiveGuruName">-</h5>
                                <span class="badge bg-primary rounded-pill px-3" id="mpGuruSelectedBadge">0 siswa bimbingan</span>
                            </div>
                            <div class="small text-muted" id="mpActiveGuruNip">-</div>
                        </div>
                    </div>

                    <div class="p-3">
                        <div id="mpGuruAlertHost"></div>

                        <!-- Filter Siswa Berperusahaan -->
                        <div class="row g-2 align-items-end mb-2">
                            <div class="col-12 col-md-5">
                                <label class="form-label small text-muted mb-1" for="mpGuruFilterCompany">Filter Perusahaan PKL</label>
                                <select id="mpGuruFilterCompany" class="form-select form-select-sm"></select>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small text-muted mb-1" for="mpGuruFilterKelas">Filter Kelas</label>
                                <select id="mpGuruFilterKelas" class="form-select form-select-sm"></select>
                            </div>
                            <div class="col-6 col-md-4">
                                <label class="form-label small text-muted mb-1" for="mpGuruSearchStudent">Cari Siswa / Perusahaan</label>
                                <input type="search" id="mpGuruSearchStudent" class="form-control form-control-sm" placeholder="Ketik nama / PT...">
                            </div>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div class="form-check form-switch mb-0 small">
                                <input class="form-check-input" type="checkbox" id="mpGuruFilterHanyaBelum" checked>
                                <label class="form-check-label text-muted" for="mpGuruFilterHanyaBelum">Sembunyikan siswa yg sudah dibimbing guru lain</label>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-1">
                                <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-2 py-0" style="font-size:0.75rem;" onclick="mpGuruCheckAllVisible()">Centang Semua Tampil</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-2 py-0" style="font-size:0.75rem;" onclick="mpGuruClearSelection()">Bersihkan</button>
                            </div>
                        </div>

                        <div class="small text-muted mb-2" id="mpGuruStudentCountInfo">-</div>

                        <div class="table-responsive border rounded-3" style="max-height: 520px; overflow-y: auto;">
                            <table class="table hubin-table table-hover mb-0 small align-middle">
                                <thead style="position: sticky; top: 0; z-index: 2;">
                                    <tr>
                                        <th class="text-center" style="width:44px;"><i class="bi bi-check2-square"></i></th>
                                        <th>Siswa &amp; Kelas</th>
                                        <th>Perusahaan PKL</th>
                                        <th class="text-nowrap">Periode</th>
                                        <th class="text-end">Status Pembimbing</th>
                                    </tr>
                                </thead>
                                <tbody id="mpGuruStudentTbody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="mp-sticky-bar">
                        <div class="small text-dark" id="mpGuruStickySummary">0 siswa dipilih</div>
                        <button type="submit" id="mpGuruBtnSave" class="btn btn-primary rounded-pill px-4 fw-bold">
                            <i class="bi bi-save-fill me-1"></i>Simpan Mapping Guru Pembimbing
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script src="../assets/js/hubin-mapping-perusahaan.js?v=' . $mpJsVer . '"></script>';
hubin_render_layout_end($extraScripts);

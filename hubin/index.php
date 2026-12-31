<?php
/**
 * Dashboard Hubungan Industri (Hubin) — SPA Hydrated Modular Shell
 * Seluruh KPI, Serapan Mitra Industri (DUDI), dan Penempatan PKL Terbaru dimuat asinkron via api/beranda_data.php.
 */
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/_layout.php';

hubin_require_auth();

$hubinCssVer = @filemtime(__DIR__ . '/../assets/css/hubin-beranda.css') ?: time();
$hubinJsVer  = @filemtime(__DIR__ . '/../assets/js/hubin-beranda.js') ?: time();

$extraHead = '<link href="../assets/css/hubin-beranda.css?v=' . $hubinCssVer . '" rel="stylesheet">';
hubin_render_layout_start('Dashboard Hubungan Industri', 'index.php', $extraHead);
require_once __DIR__ . '/../includes/pengumuman_kegiatan_db.php';
echo pengumuman_kegiatan_render_banner($conn, 'hubin', '../dashboard/pengumuman_kegiatan.php');
?>
<!-- HERO GAPURA PANCAWALUYA x INDUSTRI 5.0 -->
<section class="hubin-hero">
    <div class="hubin-hero-inner d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div style="max-width: 720px;">
            <div class="pw-eyebrow">
                <i class="bi bi-stars"></i> Gapura Pancawaluya Jawa Barat &times; Era Industri 5.0
            </div>
            <h2 class="fw-bold mb-1" style="letter-spacing:-0.02em;">Sinergi Vokasi &amp; Mitra Industri 5.0</h2>
            <p class="mb-0 small opacity-75">
                Pengelolaan Praktik Kerja Lapangan (PKL) dan kemitraan DUDI berbasis karakter <strong>Pancawaluya</strong> yang kolaboratif, human-centric, dan adaptif terhadap transformasi industri.
            </p>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <span class="pillar-chip"><i class="bi bi-circle-fill text-warning" style="font-size:0.45rem;"></i> Cageur</span>
                <span class="pillar-chip"><i class="bi bi-circle-fill text-warning" style="font-size:0.45rem;"></i> Bageur</span>
                <span class="pillar-chip"><i class="bi bi-circle-fill text-warning" style="font-size:0.45rem;"></i> Bener</span>
                <span class="pillar-chip"><i class="bi bi-circle-fill text-warning" style="font-size:0.45rem;"></i> Pinter</span>
                <span class="pillar-chip"><i class="bi bi-circle-fill text-warning" style="font-size:0.45rem;"></i> Singer</span>
                <span class="pillar-chip i5"><i class="bi bi-cpu"></i> Human-Centric 5.0</span>
                <span class="pillar-chip i5"><i class="bi bi-globe2"></i> Link &amp; Match DUDI</span>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <a href="tambahPKL.php" class="btn btn-pw-gold btn-sm rounded-3 px-3 py-2 fw-bold">
                <i class="bi bi-plus-circle-fill me-1"></i> Tambah Data PKL
            </a>
            <a href="mapingsiswa.php" class="btn btn-light text-success btn-sm rounded-3 px-3 py-2 fw-bold">
                <i class="bi bi-people-fill me-1"></i> Distribusi Siswa PKL
            </a>
            <a href="export_excel.php" class="btn btn-outline-light btn-sm rounded-3 px-3 py-2 fw-semibold">
                <i class="bi bi-file-earmark-excel me-1"></i> Export Excel
            </a>
            <button type="button" id="btnRefreshHubin" onclick="loadHubinBeranda()" class="btn btn-outline-light btn-sm rounded-3 px-3 py-2 fw-semibold" title="Muat ulang data dashboard tanpa reload">
                <i class="bi bi-arrow-clockwise me-1"></i> Refresh
            </button>
        </div>
    </div>
</section>

<!-- 4 KPI CARDS (SPA Hydrated) -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <a href="mapingsiswa.php" class="hubin-kpi">
            <div>
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Total Peserta PKL</div>
                <div class="fs-3 fw-bold text-dark lh-sm my-1" id="kpiTotalPesertaPkl"><span class="hubin-skel" style="width:64px;height:28px;"></span></div>
                <div class="small text-muted" id="kpiPklSelesaiSub">Memuat...</div>
            </div>
            <div class="hubin-kpi-ico" style="background:#ecfdf5; color:#065f46;"><i class="bi bi-briefcase-fill"></i></div>
        </a>
    </div>
    <div class="col-6 col-xl-3">
        <a href="prosesPKL.php" class="hubin-kpi kpi-cyan">
            <div>
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Sedang Berlangsung</div>
                <div class="fs-3 fw-bold lh-sm my-1" style="color:#0284c7;" id="kpiPklBerlangsung"><span class="hubin-skel" style="width:56px;height:28px;"></span></div>
                <div class="small text-muted">Aktif di DUDI hari ini</div>
            </div>
            <div class="hubin-kpi-ico" style="background:#e0f2fe; color:#0284c7;"><i class="bi bi-activity"></i></div>
        </a>
    </div>
    <div class="col-6 col-xl-3">
        <a href="perusahaan.php" class="hubin-kpi kpi-gold">
            <div>
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Perusahaan / DUDI</div>
                <div class="fs-3 fw-bold text-warning lh-sm my-1" id="kpiTotalPerusahaan"><span class="hubin-skel" style="width:56px;height:28px;"></span></div>
                <div class="small text-muted">Mitra dunia industri</div>
            </div>
            <div class="hubin-kpi-ico" style="background:#fef3c7; color:#d97706;"><i class="bi bi-building-fill-check"></i></div>
        </a>
    </div>
    <div class="col-6 col-xl-3">
        <a href="bimbingan_guru.php" class="hubin-kpi kpi-teal">
            <div>
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Guru Pembimbing</div>
                <div class="fs-3 fw-bold lh-sm my-1" style="color:#0f766e;" id="kpiTotalPembimbing"><span class="hubin-skel" style="width:52px;height:28px;"></span></div>
                <div class="small text-muted">Aktif membimbing PKL</div>
            </div>
            <div class="hubin-kpi-ico" style="background:#ccfbf1; color:#0f766e;"><i class="bi bi-person-workspace"></i></div>
        </a>
    </div>
</div>

<!-- 2 KOLOM KONTEN UTAMA (SPA Hydrated) -->
<div class="row g-4">
    <div class="col-lg-5">
        <div class="hubin-card h-100 d-flex flex-column">
            <div class="hubin-card-head flex-wrap gap-2">
                <div>
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="bi bi-building-check text-success me-2"></i>Serapan Mitra Industri (DUDI)
                    </h6>
                    <div class="small text-muted" id="subSerapanDudi">Memuat data mitra industri...</div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <input type="search" id="cariSerapanDudi" class="form-control form-control-sm rounded-pill" style="max-width: 165px;" placeholder="Cari DUDI...">
                    <a href="perusahaan.php" class="btn btn-outline-success btn-sm rounded-pill px-3 text-nowrap fw-semibold">Kelola DUDI</a>
                </div>
            </div>
            <div class="table-responsive flex-grow-1" style="max-height: 960px; overflow-y: auto;">
                <table class="table hubin-table table-hover mb-0 small" id="tabelSerapanDudi">
                    <thead style="position: sticky; top: 0; z-index: 2; background: #f8fafc;">
                        <tr>
                            <th class="text-center" style="width: 42px;">No</th>
                            <th>Mitra Industri (DUDI)</th>
                            <th class="text-end text-nowrap" style="width: 96px;">Serapan</th>
                        </tr>
                    </thead>
                    <tbody id="tbodySerapanDudi">
                        <tr><td colspan="3" class="py-3"><span class="hubin-skel w-100" style="height:28px;"></span></td></tr>
                        <tr><td colspan="3" class="py-3"><span class="hubin-skel w-100" style="height:28px;"></span></td></tr>
                        <tr><td colspan="3" class="py-3"><span class="hubin-skel w-100" style="height:28px;"></span></td></tr>
                        <tr><td colspan="3" class="py-3"><span class="hubin-skel w-100" style="height:28px;"></span></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="hubin-card h-100">
            <div class="hubin-card-head">
                <div>
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="bi bi-clock-history text-primary me-2"></i>Penempatan PKL Terbaru
                    </h6>
                    <div class="small text-muted">15 data penempatan terakhir &bull; <span id="hubinUpdatedAt">Memuat...</span></div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <input type="search" id="cariRecentPkl" class="form-control form-control-sm rounded-pill" style="max-width: 190px;" placeholder="Cari siswa / DUDI...">
                    <a href="mapingsiswa.php" class="btn btn-outline-primary btn-sm rounded-pill px-3 text-nowrap fw-semibold">Semua</a>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table hubin-table table-hover mb-0 small" id="tabelRecentPkl">
                    <thead>
                        <tr>
                            <th>Siswa &amp; Kelas</th>
                            <th>DUDI &amp; Pembimbing</th>
                            <th>Periode</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyRecentPkl">
                        <tr><td colspan="5" class="py-3"><span class="hubin-skel w-100" style="height:30px;"></span></td></tr>
                        <tr><td colspan="5" class="py-3"><span class="hubin-skel w-100" style="height:30px;"></span></td></tr>
                        <tr><td colspan="5" class="py-3"><span class="hubin-skel w-100" style="height:30px;"></span></td></tr>
                        <tr><td colspan="5" class="py-3"><span class="hubin-skel w-100" style="height:30px;"></span></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php
$extraScripts = '<script src="../assets/js/hubin-beranda.js?v=' . $hubinJsVer . '"></script>';
hubin_render_layout_end($extraScripts);

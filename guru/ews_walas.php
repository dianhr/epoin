<?php
/**
 * Deteksi Presensi & Poin Siswa (Early Warning System / ML) — Khusus Wali Kelas
 * SPA Modular: hanya menganalisis siswa dari kelas perwalian masing-masing.
 */
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true)) {
    header("Location: ../login.php");
    exit;
}

$currentPage = basename($_SERVER['SCRIPT_NAME']);
$id_guru = (int)($_SESSION['id_guru'] ?? 0);

$guru = null;
if ($stmt = $conn->prepare("
    SELECT g.nama_guru, g.nip, g.id_kelas, k.nama_kelas
    FROM guru g
    LEFT JOIN tb_kelas k ON k.id_kelas = g.id_kelas
    WHERE g.id_guru = ?
    LIMIT 1
")) {
    $stmt->bind_param('i', $id_guru);
    $stmt->execute();
    $guru = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$id_kelas_walas = (int)($guru['id_kelas'] ?? 0);
$nama_kelas_walas = (string)($guru['nama_kelas'] ?? '');

if ($id_kelas_walas <= 0 && ($chk = @$conn->query("SHOW TABLES LIKE 'tb_walas'")) && $chk->num_rows > 0) {
    if ($stW = @$conn->prepare("SELECT w.id_kelas, k.nama_kelas FROM tb_walas w LEFT JOIN tb_kelas k ON k.id_kelas = w.id_kelas WHERE w.id_guru = ? LIMIT 1")) {
        $stW->bind_param('i', $id_guru);
        if ($stW->execute() && ($rw = $stW->get_result()->fetch_assoc())) {
            $id_kelas_walas = (int)($rw['id_kelas'] ?? 0);
            $nama_kelas_walas = (string)($rw['nama_kelas'] ?? '');
        }
        $stW->close();
    }
}

if ($id_kelas_walas <= 0) {
    header("Location: index.php");
    exit;
}

$_SESSION['level'] = 'walas';
$role_string = 'Walas (' . ($nama_kelas_walas ?: 'Kelas Perwalian') . ')';
$ewsJsVer = @filemtime(__DIR__ . '/../assets/js/walas-ews.js') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deteksi Presensi Siswa (EWS) — <?= htmlspecialchars($nama_kelas_walas) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style-guru.css') ?: time() ?>" rel="stylesheet">
    <link href="../assets/css/guru-beranda.css?v=<?= @filemtime(__DIR__ . '/../assets/css/guru-beranda.css') ?: time() ?>" rel="stylesheet">
    <style>
        /* Mobile Card View untuk Deteksi Presensi Siswa (EWS) */
        .ews-mobile-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 14px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
        }
        .ews-mc-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid #f1f5f9;
        }
        .ews-mc-name {
            font-weight: 750;
            font-size: 0.95rem;
            color: #0f172a;
            line-height: 1.25;
        }
        .ews-mc-sub {
            font-size: 0.78rem;
            color: #64748b;
            margin-top: 2px;
        }
        .ews-mc-score-box {
            text-align: right;
            flex-shrink: 0;
        }
        .ews-mc-score-num {
            font-size: 1.2rem;
            font-weight: 800;
            line-height: 1.1;
            color: #0f172a;
        }
        .ews-mc-metrics {
            background: #f8fafc;
            border: 1px solid #e6ecf5;
            border-radius: 12px;
            padding: 10px;
            margin: 10px 0;
        }
        .ews-mc-stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 8px;
        }
        .ews-mc-stat-box {
            background: #fff;
            border: 1px solid #e6ecf5;
            border-radius: 10px;
            padding: 7px 8px;
            text-align: center;
        }
        .ews-mc-stat-box .lbl {
            display: block;
            font-size: 0.68rem;
            color: #64748b;
            font-weight: 600;
        }
        .ews-mc-stat-box .val {
            display: block;
            font-size: 0.95rem;
            font-weight: 800;
            line-height: 1.25;
            margin-top: 2px;
        }
        .ews-mc-rek {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-left: 3px solid #16a34a;
            border-radius: 10px;
            padding: 8px 10px;
            font-size: 0.8rem;
            color: #166534;
            font-weight: 600;
            margin-bottom: 10px;
        }
    </style>
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb pw-navbar d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text d-flex align-items-center flex-wrap gap-2">
                <i class="fas fa-microchip text-success"></i>
                <span class="fw-bold"><?= htmlspecialchars($guru['nama_guru'] ?? 'Wali Kelas') ?></span>
                <span class="welcome-role badge rounded-pill" style="background:#065f46; color:#fef3c7; font-size:11.5px;"><?= htmlspecialchars($role_string) ?></span>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="index.php" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold">
                <i class="fas fa-home me-1"></i>Beranda
            </a>
            <a href="../logout.php" class="nav-logout-btn" title="Keluar" onclick="return confirm('Yakin ingin keluar dari E-Poin?')">
                <span class="nav-logout-icon"><i class="fas fa-sign-out-alt"></i></span>
                <span class="nav-logout-text">Keluar</span>
            </a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column gap-3" style="min-width:0;">
            <!-- PANEL DESKRIPSI POLA & METODE SISTEM EWS -->
            <div class="pw-card" style="background: linear-gradient(135deg, #f0fdf9 0%, #ffffff 55%, #fffbeb 100%); border-top: 3px solid #065f46;">
                <div class="pw-card-head" style="background: transparent;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-3 text-white" style="width:36px;height:36px;background:linear-gradient(135deg,#064e3b,#0f766e);">
                            <i class="bi bi-cpu-fill"></i>
                        </span>
                        <div>
                            <h5 class="pw-card-title mb-0">Deteksi Presensi &amp; Poin Siswa (EWS) &mdash; Kelas <?= htmlspecialchars($nama_kelas_walas) ?></h5>
                            <div class="small text-muted">
                                Metode: <strong>Hybrid Logistic Risk Scoring + Statistical Anomaly Detection (Z-Score &amp; Time-Series Trend)</strong>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="badge bg-white text-dark border rounded-pill px-3 py-2 small" id="walasEwsUpdated">
                            <i class="bi bi-clock-history text-success me-1"></i>Memuat...
                        </span>
                        <button type="button" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3" onclick="trainWalasEwsModel(this)" title="Latih bobot Logistic Regression dari data historis sekolah">
                            <i class="bi bi-lightning-charge-fill me-1"></i>Latih Ulang Model
                        </button>
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold" onclick="loadWalasEws()">
                            <i class="bi bi-arrow-clockwise me-1"></i>Analisis Ulang ML
                        </button>
                    </div>
                </div>
                <div class="px-3 pb-3 pt-1">
                    <p class="small text-secondary mb-3">
                        Sistem EWS ini memantau khusus siswa kelas perwalian Anda (<strong><?= htmlspecialchars($nama_kelas_walas) ?></strong>) untuk mendeteksi <strong>potensi masalah kehadiran maupun poin pelanggaran sejak dini</strong> melalui tiga lapisan analisis otomatis:
                    </p>
                    <div class="row g-2 mb-3">
                        <div class="col-md-4">
                            <div class="bg-white border rounded-3 p-3 h-100">
                                <div class="fw-bold small text-success mb-1"><i class="bi bi-graph-up-arrow me-1"></i>1. Time-Series Trend &amp; Streak</div>
                                <div class="text-muted" style="font-size:0.78rem;">
                                    Membandingkan laju Alfa <strong>14 hari terakhir vs 30 hari sebelumnya</strong> (slope) serta mendeteksi pola <strong>Alfa beruntun (&ge;2 hari)</strong> dan kecepatan pertambahan poin 30 hari terakhir.
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="bg-white border rounded-3 p-3 h-100">
                                <div class="fw-bold small text-primary mb-1"><i class="bi bi-activity me-1"></i>2. Statistical Anomaly (Z-Score)</div>
                                <div class="text-muted" style="font-size:0.78rem;">
                                    Mengukur penyimpangan poin &amp; ketidakhadiran siswa terhadap rata-rata kelas (&mu; &amp; &sigma;). Siswa dengan <strong>Z-Score &ge; +1.5&sigma;</strong> ditandai otomatis sebagai <em>anomali perilaku</em>.
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="bg-white border rounded-3 p-3 h-100">
                                <div class="fw-bold small text-warning-emphasis mb-1"><i class="bi bi-sliders2-vertical me-1"></i>3. Hybrid Logistic Risk Scoring</div>
                                <div class="text-muted" style="font-size:0.78rem;">
                                    Menggabungkan seluruh fitur berbobot ke fungsi probabilitas <strong>Sigmoid (0&ndash;100%)</strong>:
                                    <span class="badge bg-danger-subtle text-danger">Tinggi &ge;70%</span>
                                    <span class="badge bg-warning-subtle text-warning-emphasis">Waspada 40&ndash;69%</span>
                                    <span class="badge bg-info-subtle text-info-emphasis">Pantau 20&ndash;39%</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-3 small text-muted bg-white border rounded-3 px-3 py-2" id="walasEwsBaseline">
                        <span><i class="bi bi-bar-chart-steps text-success me-1"></i>Menghitung baseline kelas...</span>
                    </div>
                </div>
            </div>

            <!-- 4 KPI CARDS -->
            <div class="row g-3">
                <div class="col-6 col-xl-3">
                    <div class="pw-kpi" style="border-top: 3px solid #dc2626;">
                        <div class="small text-muted fw-semibold">Risiko Tinggi (Kritis)</div>
                        <div class="fs-3 fw-bold text-danger" id="wEwsTinggi">-</div>
                        <div class="small text-muted">Skor ML &ge; 70%</div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="pw-kpi" style="border-top: 3px solid #d97706;">
                        <div class="small text-muted fw-semibold">Waspada (EWS)</div>
                        <div class="fs-3 fw-bold text-warning" id="wEwsSedang">-</div>
                        <div class="small text-muted">Skor ML 40% &ndash; 69%</div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="pw-kpi" style="border-top: 3px solid #0284c7;">
                        <div class="small text-muted fw-semibold">Anomali Statistik</div>
                        <div class="fs-3 fw-bold text-primary" id="wEwsAnomali">-</div>
                        <div class="small text-muted">Z-Score &ge; +1.5&sigma;</div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="pw-kpi" style="border-top: 3px solid #059669;">
                        <div class="small text-muted fw-semibold">Total Siswa Kelas</div>
                        <div class="fs-3 fw-bold text-success" id="wEwsTotal">-</div>
                        <div class="small text-muted" id="wEwsRadarSub">Memuat...</div>
                    </div>
                </div>
            </div>

            <!-- TABEL DAFTAR SISWA BERPOTENSI BERMASALAH + PAGINATION DINAMIS -->
            <div class="pw-card">
                <div class="pw-card-head">
                    <div>
                        <h5 class="pw-card-title mb-0"><i class="bi bi-radar text-danger me-1"></i>Daftar Siswa Terdeteksi Berpotensi Bermasalah</h5>
                        <div class="small text-muted">Diurutkan dari probabilitas risiko ML tertinggi beserta alasan deteksi (Explainable AI).</div>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <select id="wEwsPerPage" class="form-select form-select-sm rounded-pill px-3" style="width:auto;" title="Jumlah baris per halaman">
                            <option value="0" selected>Semua</option>
                            <option value="10">10 / hal</option>
                            <option value="20">20 / hal</option>
                            <option value="50">50 / hal</option>
                        </select>
                        <span class="badge bg-light text-dark border rounded-pill px-3 py-2" id="wEwsVisibleCount">0 siswa</span>
                    </div>
                </div>

                <div class="p-3 border-bottom bg-light">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <select id="wEwsFilterLevel" class="form-select form-select-sm rounded-3">
                                <option value="">Semua Tingkat Risiko</option>
                                <option value="tinggi">Risiko Tinggi (&ge;70%)</option>
                                <option value="sedang">Waspada / EWS (40&ndash;69%)</option>
                                <option value="rendah">Pantau Ringan (20&ndash;39%)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <select id="wEwsFilterFokus" class="form-select form-select-sm rounded-3">
                                <option value="">Semua Fokus Masalah</option>
                                <option value="kehadiran">Fokus Kehadiran</option>
                                <option value="poin">Fokus Poin Pelanggaran</option>
                                <option value="kombinasi">Kombinasi Poin &amp; Kehadiran</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <input type="search" id="wEwsSearch" class="form-control form-control-sm rounded-pill px-3" placeholder="Cari nama / NIS / alasan...">
                        </div>
                    </div>
                </div>

                <!-- Tampilan PC / Desktop: Tabel -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-uppercase">
                            <tr>
                                <th style="width:140px;">Skor Risiko ML</th>
                                <th>Siswa</th>
                                <th>Indikator Poin &amp; Hadir</th>
                                <th>Faktor Penyebab (Explainable ML) &amp; Rekomendasi</th>
                                <th class="text-center">Aksi Walas</th>
                            </tr>
                        </thead>
                        <tbody id="wEwsTbody">
                            <tr><td colspan="5" class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm text-success me-2"></div>Menjalankan analisis EWS kelas <?= htmlspecialchars($nama_kelas_walas) ?>...</td></tr>
                        </tbody>
                    </table>
                </div>

                <!-- Tampilan HP / Mobile: Card per Siswa -->
                <div class="d-md-none p-3" id="wEwsMobileCards">
                    <div class="text-center text-muted py-4 small">
                        <div class="spinner-border spinner-border-sm text-success me-2"></div>Menjalankan analisis EWS kelas <?= htmlspecialchars($nama_kelas_walas) ?>...
                    </div>
                </div>

                <div class="px-3 py-2 border-top bg-light d-flex flex-wrap justify-content-between align-items-center gap-2 d-none" id="wEwsPaginationBar">
                    <div class="small text-muted" id="wEwsPageInfo"></div>
                    <div class="d-flex align-items-center gap-1 flex-wrap" id="wEwsPageBtns"></div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/walas-ews.js?v=<?= $ewsJsVer ?>"></script>
</body>
</html>

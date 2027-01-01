<?php
/**
 * Dashboard Bidang Kurikulum — SPA Modular Shell
 * - Hanya memuat query untuk shell + 1 tab aktif pada initial load.
 * - 21 tab lainnya dimuat secara lazy-load via ajax_kurikulum.php tanpa reload halaman.
 * - Seluruh 24 aksi POST CRUD, 4 modal, dan export Excel/CSV dipertahankan 100%.
 */
require_once __DIR__ . '/api/bootstrap.php';

// Endpoint AJAX ringan: counter user online
if (isset($_GET['ajax_online']) && $_GET['ajax_online'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    $ol = epoin_get_online_summary($conn, 5);
    echo json_encode(['ok' => true, 'total' => (int)$ol['total'], 'checked' => $ol['checked']]);
    exit;
}

// Endpoint AJAX & Export Excel Data Siswa
if (isset($_GET['ajax_data_siswa']) && $_GET['ajax_data_siswa'] === '1') {
    require __DIR__ . '/api/data_siswa.php';
    exit;
}

// Endpoint Export CSV Rencana RKAS
if (isset($_GET['export_rkas']) && $_GET['export_rkas'] === '1') {
    require __DIR__ . '/api/export_rkas.php';
    exit;
}

// Proses 24 Aksi POST CRUD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/api/actions.php';
}

// Muat data hanya untuk shell + tab aktif saat ini
$kr_load_tabs = ['shell', $active_tab];
require __DIR__ . '/api/data_loader.php';

$cssVer = @filemtime(__DIR__ . '/../../assets/css/kurikulum-dashboard.css') ?: time();
$jsVer  = @filemtime(__DIR__ . '/../../assets/js/kurikulum-dashboard.js') ?: time();

$br_abs_chart_payload = array_map(function ($r) {
    return [
        'kelas'    => (string)$r['nama_kelas'],
        'hari'     => (int)$r['jml_hari'],
        'walas'    => (string)($r['nama_walas'] ?: '-'),
        'jurusan'  => (string)($r['nama_jurusan'] ?: '-'),
        'terakhir' => !empty($r['terakhir_kirim']) ? date('d/m/Y', strtotime($r['terakhir_kirim'])) : '-',
    ];
}, $br_abs_top_chart ?? []);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Kurikulum &bull; Gapura Pancawaluya &mdash; SMKN 1 Cikampek</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../../assets/css/kurikulum-dashboard.css?v=<?= $cssVer ?>">
</head>
<body>
<div class="pw-ribbon no-print"></div>
<div class="kr-sb-overlay no-print" id="krSbOverlay" onclick="toggleKrSidebar(false)"></div>

<div class="kr-layout">
    <!-- SIDEBAR KURIKULUM (DINAMIS) -->
    <?php
    $grp_rapor_open    = in_array($active_tab, ['rapor', 'spmi', 'rkas'], true);
    $grp_mapel_open    = in_array($active_tab, ['mapel', 'mapel_tingkat', 'kategori_mapel', 'kelas', 'mapping_kelas', 'pengampu', 'jadwal'], true);
    $grp_eval_open     = in_array($active_tab, ['eval_monitoring', 'eval_semester', 'eval_us', 'eval_praktek', 'eval_leger', 'eval_kunci_walas', 'eval_kunci_guru', 'eval_rapor'], true);
    $grp_analisis_open = in_array($active_tab, ['ews'], true);
    ?>
    <aside class="kr-sidebar no-print" id="krSidebar">
        <div class="kr-sb-brand">
            <div class="kr-sb-brand-left">
                <span class="kr-sb-logos">
                    <img src="../../assets/jabar.png" alt="Jabar" onerror="this.style.display='none'">
                    <img src="../../assets/logo.png" alt="SMK" onerror="this.style.display='none'">
                </span>
                <div class="lh-sm kr-sb-brand-text">
                    <div class="fw-bold text-white" style="font-size:0.95rem;">Kurikulum</div>
                    <small style="font-size:0.65rem; color:#fde68a; letter-spacing:0.06em; font-weight:700;">GAPURA PANCAWALUYA</small>
                </div>
            </div>
            <button type="button" class="kr-sb-collapse-btn d-none d-lg-inline-flex" onclick="toggleKrDesktopSidebar()" title="Kecilkan Sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
        </div>

        <div class="kr-sb-body" role="tablist">
            <!-- 0. BERANDA -->
            <div class="mb-2">
                <button type="button" class="kr-sb-link <?= $active_tab === 'beranda' ? 'active' : '' ?>" id="tab-beranda-btn" data-tab="beranda" data-group="beranda" data-bs-toggle="tab" data-bs-target="#tab-beranda" data-title="Beranda — Dashboard Kurikulum" title="Beranda" onclick="onPickKrMenu(this)" style="font-weight:700;">
                    <i class="bi bi-house-door-fill"></i> <span>Beranda</span>
                </button>
            </div>

            <!-- 1. RAPOR PENDIDIKAN -->
            <div class="kr-sb-group <?= $grp_rapor_open ? 'open has-active' : '' ?>" data-group="rapor">
                <button type="button" class="kr-sb-group-toggle" onclick="toggleKrGroup('rapor')" title="Rapor Pendidikan">
                    <i class="bi bi-1-circle-fill"></i>
                    <span class="kr-sb-group-label">Rapor Pendidikan</span>
                    <i class="bi bi-chevron-down sb-chevron"></i>
                </button>
                <div class="kr-sb-sub">
                    <button type="button" class="kr-sb-link <?= $active_tab === 'rapor' ? 'active' : '' ?>" id="tab-rapor-btn" data-tab="rapor" data-group="rapor" data-bs-toggle="tab" data-bs-target="#tab-rapor" data-title="Rapor Pendidikan — Input &amp; PBD" title="Input Rapor" onclick="onPickKrMenu(this)">
                        <i class="bi bi-file-earmark-bar-graph-fill"></i> <span>Input Rapor</span>
                        <span class="sb-badge"><?= $rp_stat['total'] ?></span>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'spmi' ? 'active' : '' ?>" id="tab-spmi-btn" data-tab="spmi" data-group="rapor" data-bs-toggle="tab" data-bs-target="#tab-spmi" data-title="Rapor Pendidikan — Analisis SPMI (PPEPP)" title="Analisis SPMI" onclick="onPickKrMenu(this)">
                        <i class="bi bi-patch-check-fill"></i> <span>Analisis SPMI</span>
                        <span class="sb-badge"><?= count($daftar_spmi) ?></span>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'rkas' ? 'active' : '' ?>" id="tab-rkas-btn" data-tab="rkas" data-group="rapor" data-bs-toggle="tab" data-bs-target="#tab-rkas" data-title="Rapor Pendidikan — Rencana RKAS (PBD &amp; ARKAS)" title="Rencana RKAS" onclick="onPickKrMenu(this)">
                        <i class="bi bi-cash-coin"></i> <span>Rencana RKAS</span>
                        <span class="sb-badge"><?= $rkas_stat['total_item'] ?></span>
                    </button>
                </div>
            </div>

            <!-- 2. MANAJEMEN PELAJARAN -->
            <div class="kr-sb-group <?= $grp_mapel_open ? 'open has-active' : '' ?>" data-group="mapel">
                <button type="button" class="kr-sb-group-toggle" onclick="toggleKrGroup('mapel')" title="Manajemen Pelajaran">
                    <i class="bi bi-2-circle-fill"></i>
                    <span class="kr-sb-group-label">Manajemen Pelajaran</span>
                    <i class="bi bi-chevron-down sb-chevron"></i>
                </button>
                <div class="kr-sb-sub">
                    <button type="button" class="kr-sb-link <?= $active_tab === 'mapel' ? 'active' : '' ?>" id="tab-mapel-btn" data-tab="mapel" data-group="mapel" data-bs-toggle="tab" data-bs-target="#tab-mapel" data-title="Manajemen Pelajaran — Mata Pelajaran" title="Pelajaran" onclick="onPickKrMenu(this)">
                        <i class="bi bi-book-half"></i> <span>Pelajaran</span>
                        <span class="sb-badge"><?= count($daftar_mapel) ?></span>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'mapel_tingkat' ? 'active' : '' ?>" id="tab-mapel_tingkat-btn" data-tab="mapel_tingkat" data-group="mapel" data-bs-toggle="tab" data-bs-target="#tab-mapel_tingkat" data-title="Manajemen Pelajaran — Mapel per Tingkat Kelas" title="Mapel per Tingkat" onclick="onPickKrMenu(this)">
                        <i class="bi bi-collection-fill"></i> <span>Mapel per Tingkat</span>
                        <span class="sb-badge"><?= count($tingkat_jurusan_groups) ?></span>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'kategori_mapel' ? 'active' : '' ?>" id="tab-kategori_mapel-btn" data-tab="kategori_mapel" data-group="mapel" data-bs-toggle="tab" data-bs-target="#tab-kategori_mapel" data-title="Manajemen Pelajaran — Kategori Pelajaran" title="Kategori Pelajaran" onclick="onPickKrMenu(this)">
                        <i class="bi bi-tags-fill"></i> <span>Kategori Pelajaran</span>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'kelas' ? 'active' : '' ?>" id="tab-kelas-btn" data-tab="kelas" data-group="mapel" data-bs-toggle="tab" data-bs-target="#tab-kelas" data-title="Manajemen Pelajaran — Data Kelas" title="Kelas" onclick="onPickKrMenu(this)">
                        <i class="bi bi-door-open-fill"></i> <span>Kelas</span>
                        <span class="sb-badge"><?= count($daftar_kelas) ?></span>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'mapping_kelas' ? 'active' : '' ?>" id="tab-mapping_kelas-btn" data-tab="mapping_kelas" data-group="mapel" data-bs-toggle="tab" data-bs-target="#tab-mapping_kelas" data-title="Manajemen Pelajaran — Mapping Kelas &amp; Walas" title="Mapping Kelas" onclick="onPickKrMenu(this)">
                        <i class="bi bi-diagram-3-fill"></i> <span>Mapping Kelas</span>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'pengampu' ? 'active' : '' ?>" id="tab-pengampu-btn" data-tab="pengampu" data-group="mapel" data-bs-toggle="tab" data-bs-target="#tab-pengampu" data-title="Manajemen Pelajaran — Mapping Pengampu" title="Mapping Pengampu" onclick="onPickKrMenu(this)">
                        <i class="bi bi-person-lines-fill"></i> <span>Mapping Pengampu</span>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'jadwal' ? 'active' : '' ?>" id="tab-jadwal-btn" data-tab="jadwal" data-group="mapel" data-bs-toggle="tab" data-bs-target="#tab-jadwal" data-title="Manajemen Pelajaran — Generate Jadwal" title="Generate Jadwal" onclick="onPickKrMenu(this)">
                        <i class="bi bi-calendar3-week-fill"></i> <span>Generate Jadwal</span>
                    </button>
                </div>
            </div>

            <!-- 3. EVALUASI -->
            <div class="kr-sb-group <?= $grp_eval_open ? 'open has-active' : '' ?>" data-group="evaluasi">
                <button type="button" class="kr-sb-group-toggle" onclick="toggleKrGroup('evaluasi')" title="Evaluasi">
                    <i class="bi bi-3-circle-fill"></i>
                    <span class="kr-sb-group-label">Evaluasi</span>
                    <i class="bi bi-chevron-down sb-chevron"></i>
                </button>
                <div class="kr-sb-sub">
                    <button type="button" class="kr-sb-link <?= $active_tab === 'eval_monitoring' ? 'active' : '' ?>" id="tab-eval_monitoring-btn" data-tab="eval_monitoring" data-group="evaluasi" data-bs-toggle="tab" data-bs-target="#tab-eval_monitoring" data-title="Evaluasi — Monitoring Mapping Guru &amp; Keterisian Nilai" title="Monitoring Nilai" onclick="onPickKrMenu(this)">
                        <i class="bi bi-clipboard2-data-fill"></i> <span>Monitoring Nilai</span>
                        <?php if ($mon_stat['belum'] > 0): ?>
                            <span class="sb-badge" style="background:rgba(239,68,68,0.85);" title="Belum kirim nilai"><?= $mon_stat['belum'] ?></span>
                        <?php endif; ?>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'eval_semester' ? 'active' : '' ?>" id="tab-eval_semester-btn" data-tab="eval_semester" data-group="evaluasi" data-bs-toggle="tab" data-bs-target="#tab-eval_semester" data-title="Evaluasi — Manajemen Nilai Semester" title="Nilai Semester" onclick="onPickKrMenu(this)">
                        <i class="bi bi-journal-check"></i> <span>Nilai Semester</span>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'eval_us' ? 'active' : '' ?>" id="tab-eval_us-btn" data-tab="eval_us" data-group="evaluasi" data-bs-toggle="tab" data-bs-target="#tab-eval_us" data-title="Evaluasi — Ujian Sekolah (US)" title="Ujian Sekolah (US)" onclick="onPickKrMenu(this)">
                        <i class="bi bi-laptop"></i> <span>Ujian Sekolah (US)</span>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'eval_praktek' ? 'active' : '' ?>" id="tab-eval_praktek-btn" data-tab="eval_praktek" data-group="evaluasi" data-bs-toggle="tab" data-bs-target="#tab-eval_praktek" data-title="Evaluasi — Ujian Praktek" title="Ujian Praktek" onclick="onPickKrMenu(this)">
                        <i class="bi bi-tools"></i> <span>Ujian Praktek</span>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'eval_leger' ? 'active' : '' ?>" id="tab-eval_leger-btn" data-tab="eval_leger" data-group="evaluasi" data-bs-toggle="tab" data-bs-target="#tab-eval_leger" data-title="Evaluasi — Leger Nilai" title="Leger" onclick="onPickKrMenu(this)">
                        <i class="bi bi-table"></i> <span>Leger</span>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'eval_kunci_walas' ? 'active' : '' ?>" id="tab-eval_kunci_walas-btn" data-tab="eval_kunci_walas" data-group="evaluasi" data-bs-toggle="tab" data-bs-target="#tab-eval_kunci_walas" data-title="Evaluasi — Kunci Pengiriman Nilai Walas" title="Kunci Nilai Walas" onclick="onPickKrMenu(this)">
                        <i class="bi bi-lock-fill"></i> <span>Kunci Nilai Walas</span>
                        <?php if ($kunci_walas_locked_count > 0): ?>
                            <span class="sb-badge" style="background:rgba(220,38,38,0.88);" title="Jumlah kelas terkunci"><?= $kunci_walas_locked_count ?></span>
                        <?php endif; ?>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'eval_kunci_guru' ? 'active' : '' ?>" id="tab-eval_kunci_guru-btn" data-tab="eval_kunci_guru" data-group="evaluasi" data-bs-toggle="tab" data-bs-target="#tab-eval_kunci_guru" data-title="Evaluasi — Kunci Pengiriman Nilai Guru" title="Kunci Nilai Guru" onclick="onPickKrMenu(this)">
                        <i class="bi bi-shield-lock-fill"></i> <span>Kunci Nilai Guru</span>
                        <?php if ($kunci_guru_locked_count > 0): ?>
                            <span class="sb-badge" style="background:rgba(220,38,38,0.88);" title="Jumlah guru terkunci"><?= $kunci_guru_locked_count ?></span>
                        <?php endif; ?>
                    </button>
                    <button type="button" class="kr-sb-link <?= $active_tab === 'eval_rapor' ? 'active' : '' ?>" id="tab-eval_rapor-btn" data-tab="eval_rapor" data-group="evaluasi" data-bs-toggle="tab" data-bs-target="#tab-eval_rapor" data-title="Evaluasi — Manajemen Rapor" title="Rapor" onclick="onPickKrMenu(this)">
                        <i class="bi bi-file-earmark-richtext-fill"></i> <span>Rapor</span>
                    </button>
                </div>
            </div>

            <!-- 4. KOKURIKULER (MENU MANDIRI) -->
            <div class="mt-1">
                <button type="button" class="kr-sb-link <?= $active_tab === 'kokurikuler' ? 'active' : '' ?>" id="tab-kokurikuler-btn" data-tab="kokurikuler" data-group="kokurikuler" data-bs-toggle="tab" data-bs-target="#tab-kokurikuler" data-title="Kokurikuler — Manajemen Kegiatan Kokurikuler" title="Kokurikuler" onclick="onPickKrMenu(this)" style="font-weight:700;">
                    <i class="bi bi-award-fill"></i> <span>Kokurikuler</span>
                    <span class="sb-badge"><?= count($daftar_kokurikuler) ?></span>
                </button>
            </div>

            <!-- 5. DATA SISWA (MENU MANDIRI) -->
            <div class="mt-1">
                <button type="button" class="kr-sb-link <?= $active_tab === 'data_siswa' ? 'active' : '' ?>" id="tab-data_siswa-btn" data-tab="data_siswa" data-group="data_siswa" data-bs-toggle="tab" data-bs-target="#tab-data_siswa" data-title="Data Siswa — Daftar Siswa, Kelas &amp; Wali Kelas" title="Data Siswa" onclick="onPickKrMenu(this)" style="font-weight:700;">
                    <i class="bi bi-people-fill"></i> <span>Data Siswa</span>
                    <span class="sb-badge"><?= $kr_total_siswa ?></span>
                </button>
            </div>

            <!-- 6. GURU FAVORIT BULAN INI (MENU MANDIRI) -->
            <div class="mt-1">
                <button type="button" class="kr-sb-link <?= $active_tab === 'guru_favorit' ? 'active' : '' ?>" id="tab-guru_favorit-btn" data-tab="guru_favorit" data-group="guru_favorit" data-bs-toggle="tab" data-bs-target="#tab-guru_favorit" data-title="Guru Favorit Bulan Ini — Rekap Pilihan Siswa" title="Guru Favorit Bulan Ini" onclick="onPickKrMenu(this)" style="font-weight:700;">
                    <i class="bi bi-star-fill text-warning"></i> <span>Guru Favorit</span>
                    <?php if ($gf_total_suara > 0): ?>
                        <span class="sb-badge" style="background:rgba(234,179,8,0.88); color:#1f2937;" title="Total suara periode aktif"><?= $gf_total_suara ?></span>
                    <?php endif; ?>
                </button>
            </div>

            <!-- 6b. KOTAK SARAN SISWA (KURIKULUM) -->
            <div class="mt-1">
                <button type="button" class="kr-sb-link <?= $active_tab === 'kotak_saran' ? 'active' : '' ?>" id="tab-kotak_saran-btn" data-tab="kotak_saran" data-group="kotak_saran" data-bs-toggle="tab" data-bs-target="#tab-kotak_saran" data-title="Kotak Saran Siswa — Bidang Kurikulum" title="Kotak Saran Siswa" onclick="onPickKrMenu(this)" style="font-weight:700;">
                    <i class="bi bi-chat-heart-fill text-info"></i> <span>Kotak Saran</span>
                    <?php if (!empty($kr_saran_baru_count)): ?>
                        <span class="sb-badge" style="background:rgba(220,38,38,0.9); color:#fff;" title="Kotak saran baru belum dibalas"><?= (int)$kr_saran_baru_count ?></span>
                    <?php endif; ?>
                </button>
            </div>

            <!-- 6c. PANTUN SEMANGAT SMK (SHARED KESISWAAN & KURIKULUM) -->
            <div class="mt-1">
                <button type="button" class="kr-sb-link <?= $active_tab === 'pantun' ? 'active' : '' ?>" id="tab-pantun-btn" data-tab="pantun" data-group="pantun" data-bs-toggle="tab" data-bs-target="#tab-pantun" data-title="Manajemen Pantun Penyemangat SMK" title="Pantun Semangat SMK" onclick="onPickKrMenu(this)" style="font-weight:700;">
                    <i class="bi bi-emoji-smile-fill text-warning"></i> <span>Pantun Semangat</span>
                </button>
            </div>

            <!-- 7. RAPOR KOSONG / MANUAL (MENU TERPISAH) -->
            <div class="mt-1">
                <a href="../rapor/rapor_manual.php" class="kr-sb-link" title="Rapor Kosong / Manual" style="font-weight:700;">
                    <i class="bi bi-file-earmark-plus-fill"></i> <span>Rapor Kosong</span>
                </a>
            </div>

            <!-- 8. HASIL PDF TKA (XII) & ABM (XI) -->
            <div class="mt-1">
                <a href="../tka_abm/index.php" class="kr-sb-link" title="Hasil PDF TKA (Kelas XII) &amp; ABM (Kelas XI)" style="font-weight:700;">
                    <i class="bi bi-file-earmark-pdf-fill text-warning"></i> <span>Hasil TKA &amp; ABM</span>
                </a>
            </div>

            <!-- 9. ANALISIS (SUBMENU: DETEKSI PRESENSI EWS & ANALISIS TKA/ABM) -->
            <div class="kr-sb-group <?= $grp_analisis_open ? 'open has-active' : '' ?> mt-1" data-group="analisis">
                <button type="button" class="kr-sb-group-toggle" onclick="toggleKrGroup('analisis')" title="Analisis (ML)">
                    <i class="bi bi-cpu-fill text-info"></i>
                    <span class="kr-sb-group-label">Analisis</span>
                    <i class="bi bi-chevron-down sb-chevron"></i>
                </button>
                <div class="kr-sb-sub">
                    <button type="button" class="kr-sb-link <?= $active_tab === 'ews' ? 'active' : '' ?>" id="tab-ews-btn" data-tab="ews" data-group="analisis" data-bs-toggle="tab" data-bs-target="#tab-ews" data-title="Analisis — Deteksi Presensi Siswa (EWS)" title="Deteksi Presensi (EWS)" onclick="onPickKrMenu(this)">
                        <i class="bi bi-activity text-warning"></i> <span>Deteksi Presensi (EWS)</span>
                        <span class="sb-badge" style="background:rgba(245,158,11,0.9); color:#1f2937;">EWS</span>
                    </button>
                    <a href="../tka_abm/analisis_ml.php" class="kr-sb-link" title="Analisis TKA &amp; ABM (ML)">
                        <i class="bi bi-graph-up-arrow text-info"></i> <span>Analisis TKA / ABM</span>
                        <span class="sb-badge" style="background:rgba(14,165,233,0.9); color:#fff;">ML</span>
                    </a>
                </div>
            </div>
        </div>

        <div class="kr-sb-footer">
            <div class="d-flex align-items-center justify-content-between px-3 py-2 mb-1 rounded-3"
                 id="krOnlineSidebarBox"
                 title="Jumlah pengguna aktif dalam 5 menit terakhir (diperbarui otomatis)"
                 style="background:rgba(16,185,129,0.18); border:1px solid rgba(52,211,153,0.35); color:#ecfdf5; font-size:0.8rem;">
                <span class="d-inline-flex align-items-center gap-2 text-truncate">
                    <span style="width:9px;height:9px;border-radius:50%;background:#34d399;box-shadow:0 0 0 3px rgba(52,211,153,0.28);display:inline-block;flex-shrink:0;"></span>
                    <span class="fw-semibold">User Online</span>
                </span>
                <span class="badge rounded-pill bg-success text-white fw-bold px-2" id="krOnlineCount"><?= $kr_online_total ?></span>
            </div>
            <a href="../pra_arkas/index.php" class="kr-sb-link" style="background:rgba(245,158,11,0.22); color:#fef3c7;" title="Pra-ARKAS (Usulan Anggaran)">
                <i class="bi bi-calculator-fill text-warning"></i> <span>Pra-ARKAS</span>
            </a>
            <a href="../pengumuman_kegiatan.php" class="kr-sb-link" style="background:rgba(255,255,255,0.08);" title="Pengumuman Kegiatan">
                <i class="bi bi-megaphone-fill text-warning"></i> <span>Pengumuman Kegiatan</span>
            </a>
            <a href="../observasipbm/index.php" class="kr-sb-link" style="background:rgba(255,255,255,0.08);" title="Observasi PBM">
                <i class="bi bi-clipboard2-check"></i> <span>Observasi PBM</span>
            </a>
            <?php if ($is_admin): ?>
                <a href="../admin.php" class="kr-sb-link" style="background:rgba(255,255,255,0.08);" title="Dashboard Admin">
                    <i class="bi bi-arrow-left-circle"></i> <span>Dashboard Admin</span>
                </a>
            <?php endif; ?>
            <a href="../../logout.php" class="kr-sb-link" style="background:rgba(220,38,38,0.28); color:#fecaca;" title="Logout">
                <i class="bi bi-box-arrow-right"></i> <span>Logout</span>
            </a>
        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <div class="kr-main">
        <header class="kr-topbar no-print">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button type="button" class="btn btn-sm btn-outline-success" id="btnToggleKrSidebar" onclick="handleKrSidebarToggle()" title="Buka / Tutup Sidebar">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="min-w-0">
                    <div class="fw-bold text-dark text-truncate" id="krActiveTitle" style="font-size:0.98rem;"><?= htmlspecialchars($current_page_title) ?></div>
                    <div class="small text-muted" style="font-size:0.75rem;">SMKN 1 Cikampek &bull; Tahun Ajaran <?= htmlspecialchars($tahun_aktif) ?></div>
                </div>
            </div>
            <?php
                require_once __DIR__ . '/../../includes/pengumuman_kegiatan_db.php';
                echo pengumuman_kegiatan_render_topbar_widget($conn, 'kurikulum', '../pengumuman_kegiatan.php');
            ?>
            <div class="d-flex align-items-center gap-2">
                <button type="button" id="btnKrRefreshTab" class="btn btn-sm btn-outline-secondary rounded-pill px-3" title="Muat ulang data tab aktif">
                    <i class="bi bi-arrow-clockwise me-1"></i><span class="d-none d-md-inline">Refresh</span>
                </button>
                <span class="badge bg-success-subtle text-success rounded-pill px-3 py-2 d-none d-sm-inline-block">
                    <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($nama_user) ?>
                </span>
            </div>
        </header>

        <main class="kr-wrap">
            <section class="kr-hero no-print">
                <div class="kr-hero-inner">
                    <div>
                        <div class="pw-eyebrow"><i class="bi bi-mortarboard-fill"></i> Bidang Kurikulum &bull; TA <?= htmlspecialchars($tahun_aktif) ?></div>
                        <h1 class="h4 fw-bold mb-1">Dashboard Wakil Kepala Sekolah Kurikulum</h1>
                        <p class="mb-0 opacity-75 small" style="max-width:680px;">
                            Terpadu dalam 3 pilar kerja: Rapor Pendidikan &amp; SPMI, Manajemen Pelajaran &amp; Jadwal, serta Evaluasi Pembelajaran.
                        </p>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3" onclick="switchKrTab('tab-jadwal-btn')">
                            <i class="bi bi-calendar3-week-fill me-1"></i> Generate Jadwal
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-light fw-semibold rounded-pill px-3" onclick="switchKrTab('tab-rapor-btn')">
                            <i class="bi bi-cloud-upload me-1"></i> Import Rapor Pendidikan
                        </button>
                    </div>
                </div>
            </section>

            <?php if ($flash_msg !== ''): ?>
                <div class="alert alert-<?= $flash_type === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show rounded-3 shadow-sm no-print">
                    <i class="bi <?= $flash_type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>
                    <?= htmlspecialchars($flash_msg) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (in_array('2022', $rp_years, true)): ?>
                <div class="alert alert-warning border-warning d-flex flex-wrap align-items-center justify-content-between gap-2 rounded-3 shadow-sm no-print">
                    <div class="small">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        <strong>Terdeteksi data Rapor Pendidikan lama berlabel Tahun 2022</strong> (sisa import sebelum perbaikan deteksi tahun).
                        Ubah ke <strong>Tahun 2025</strong> agar Rapor Pendidikan, SPMI, dan RKAS tampil dengan tahun yang benar.
                    </div>
                    <form method="POST" class="d-inline">
                        <input type="hidden" name="action" value="ubah_tahun_rapor">
                        <input type="hidden" name="tahun_lama" value="2022">
                        <input type="hidden" name="tahun_baru" value="2025">
                        <input type="hidden" name="return_tab" value="<?= htmlspecialchars($active_tab) ?>">
                        <button type="submit" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3">
                            <i class="bi bi-arrow-repeat me-1"></i>Ubah Tahun 2022 &rarr; 2025 Sekarang
                        </button>
                    </form>
                </div>
            <?php endif; ?>

            <!-- 6 KPI CARDS -->
            <div class="row g-3 mb-4 no-print">
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="kr-kpi" onclick="switchKrTab('tab-spmi-btn')">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Capaian SPMI</div>
                        <div class="fs-4 fw-bold text-success mt-1"><?= $spmi_avg_capaian ?>%</div>
                        <div class="small text-muted"><?= count($daftar_spmi) ?> indikator</div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="kr-kpi blue" onclick="switchKrTab('tab-mapel-btn')">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Mata Pelajaran</div>
                        <div class="fs-4 fw-bold text-primary mt-1"><?= count($daftar_mapel) ?></div>
                        <div class="small text-muted">Aktif &amp; JP diatur</div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="kr-kpi gold" onclick="switchKrTab('tab-kelas-btn')">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Total Kelas</div>
                        <div class="fs-4 fw-bold text-warning mt-1"><?= count($daftar_kelas) ?></div>
                        <div class="small text-muted"><?= count($daftar_jurusan) ?> jurusan</div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="kr-kpi purple" onclick="switchKrTab('tab-mapping_kelas-btn')">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Wali Kelas</div>
                        <div class="fs-4 fw-bold" style="color:#7c3aed;"><?= count(array_filter($daftar_kelas, function ($k) { return !empty($k['id_walas']); })) ?></div>
                        <div class="small text-muted">dari <?= count($daftar_kelas) ?> kelas</div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="kr-kpi" onclick="switchKrTab('tab-pengampu-btn')">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Mapping Pengampu</div>
                        <div class="fs-4 fw-bold text-success mt-1"><?= count($daftar_pengampu) ?></div>
                        <div class="small text-muted"><?= count($beban_guru_jp) ?> guru aktif</div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="kr-kpi blue" onclick="switchKrTab('tab-jadwal-btn')">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Slot Jadwal</div>
                        <div class="fs-4 fw-bold text-primary mt-1"><?= number_format($total_slot_jadwal) ?></div>
                        <div class="small text-muted">Sem <?= $jadwal_sem ?> &bull; 0 bentrok</div>
                    </div>
                </div>
            </div>

            <!-- CARD DETAIL PEROLEHAN 8 STANDAR NASIONAL PENDIDIKAN (SPMI) -->
            <div class="kr-panel mb-4 no-print <?= $grp_rapor_open ? '' : 'd-none' ?>" id="krCardDetail8Snp">
                <div class="kr-panel-head py-2 px-3">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h5 class="mb-0" style="font-size:0.9rem;">
                            <i class="bi bi-award-fill text-success me-2"></i>Detail Perolehan 8 Standar Nasional Pendidikan (SPMI)
                        </h5>
                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill" style="font-size:0.72rem;">
                            <?= $spmi_snp_terolah_count ?>/8 Standar Terolah &bull; Rerata <?= $spmi_avg_capaian ?>%
                        </span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 py-0" style="font-size:0.76rem; height:28px;" onclick="switchKrTab('tab-spmi-btn')">
                            <i class="bi bi-sliders me-1"></i>Kelola SPMI
                        </button>
                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 py-0" style="font-size:0.76rem; height:28px;" data-bs-toggle="collapse" data-bs-target="#collapseDetail8Snp" aria-expanded="true" title="Tampilkan / Sembunyikan detail 8 SNP">
                            <i class="bi bi-chevron-up"></i>
                        </button>
                    </div>
                </div>
                <div class="collapse show" id="collapseDetail8Snp">
                    <div class="p-3">
                        <div class="row g-2">
                            <?php $snp_no = 1; foreach ($standar_snp_list as $snp_nm):
                                $d_snp = $spmi_per_snp[$snp_nm];
                                $tot_ind = (int)$d_snp['total'];
                                $avg_c   = (float)$d_snp['avg_capaian'];
                                $r_info  = $snp_rapor_map[$snp_nm] ?? null;
                                $avg_rapor = ($r_info && (int)$r_info['cnt_skor'] > 0) ? round($r_info['sum_skor'] / $r_info['cnt_skor'], 1) : null;

                                if ($tot_ind === 0) {
                                    $clr_cls = 'secondary';
                                    $bar_clr = '#cbd5e1';
                                    $status_txt = 'Belum diolah';
                                } elseif ($avg_c >= 80) {
                                    $clr_cls = 'success';
                                    $bar_clr = '#10b981';
                                    $status_txt = 'Sangat Baik';
                                } elseif ($avg_c >= 60) {
                                    $clr_cls = 'warning';
                                    $bar_clr = '#f59e0b';
                                    $status_txt = 'Perlu Penguatan';
                                } else {
                                    $clr_cls = 'danger';
                                    $bar_clr = '#ef4444';
                                    $status_txt = 'Prioritas Benahi';
                                }
                            ?>
                            <div class="col-12 col-sm-6 col-xl-3">
                                <div class="border rounded-3 p-2 h-100 bg-white d-flex flex-column justify-content-between"
                                     style="cursor:pointer; border-left: 3px solid <?= $bar_clr ?> !important; transition: transform 0.14s ease, box-shadow 0.14s ease;"
                                     onclick="switchKrTab('tab-spmi-btn')"
                                     onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 6px 14px rgba(6,78,59,0.08)';"
                                     onmouseout="this.style.transform=''; this.style.boxShadow='';">
                                    <div>
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                            <span class="badge bg-light text-secondary border" style="font-size:0.66rem;">SNP <?= $snp_no ?></span>
                                            <span class="badge bg-<?= $clr_cls ?>-subtle text-<?= $clr_cls ?>" style="font-size:0.66rem;"><?= $status_txt ?></span>
                                        </div>
                                        <div class="fw-bold text-dark lh-sm mb-2" style="font-size:0.79rem; min-height:30px;">
                                            <?= htmlspecialchars($snp_nm) ?>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="d-flex justify-content-between align-items-baseline mb-1">
                                            <span class="fw-bold text-<?= $clr_cls ?>" style="font-size:1.15rem; line-height:1;">
                                                <?= $tot_ind > 0 ? ($avg_c . '%') : '-' ?>
                                            </span>
                                            <span class="text-muted" style="font-size:0.7rem;">
                                                <?= $tot_ind ?> indikator<?= $avg_rapor !== null ? (' &bull; Rapor ' . $avg_rapor) : '' ?>
                                            </span>
                                        </div>
                                        <div class="progress rounded-pill mb-2" style="height:6px; background:#eef2f1;">
                                            <div class="progress-bar bg-<?= $clr_cls ?>" style="width:<?= $tot_ind > 0 ? min(100, $avg_c) : 0 ?>%;"></div>
                                        </div>
                                        <div class="d-flex flex-wrap gap-1" style="font-size:0.67rem;">
                                            <?php if ($tot_ind > 0): ?>
                                                <span class="badge bg-success-subtle text-success">Tercapai: <?= (int)$d_snp['tercapai'] ?></span>
                                                <span class="badge bg-primary-subtle text-primary">Proses: <?= (int)$d_snp['proses'] ?></span>
                                                <?php $perlu_tl = (int)$d_snp['tindak_lanjut'] + (int)$d_snp['belum']; ?>
                                                <?php if ($perlu_tl > 0): ?>
                                                    <span class="badge bg-warning-subtle text-warning-emphasis">TL/Belum: <?= $perlu_tl ?></span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted fst-italic">Klik untuk tambah / petakan indikator</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php $snp_no++; endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

    <div class="tab-content">
    <div class="tab-content" id="krSpaTabContent">
        <?php foreach ($allowed_tabs as $t_key):
            $is_act_pane = ($active_tab === $t_key);
        ?>
        <div class="tab-pane fade <?= $is_act_pane ? 'show active' : '' ?>" id="tab-<?= htmlspecialchars($t_key) ?>" data-loaded="<?= $is_act_pane ? '1' : '0' ?>">
            <?php
            if ($is_act_pane) {
                $mod_path = __DIR__ . '/modules/tab_' . $t_key . '.php';
                if (is_file($mod_path)) {
                    include $mod_path;
                }
            }
            ?>
        </div>
        <?php endforeach; ?>
    </div>
</main>
<footer class="bg-white border-top text-center text-muted small py-3 no-print">
    &copy; <?= date('Y') ?> Bidang Kurikulum SMKN 1 Cikampek &bull; Gapura Pancawaluya Jawa Barat
</footer>
    </div><!-- /.kr-main -->
</div><!-- /.kr-layout -->

<?php include __DIR__ . '/partials/modals.php'; ?>

<script>
window.KR_SPA_CONFIG = <?= json_encode([
    'tahunAktif'      => (string)$tahun_aktif,
    'selectedRpYear'  => (string)($selected_rp_year ?? date('Y')),
    'mtjMapelToKelas' => $mtj_mapel_to_kelas ?? [],
    'brAbsTopChart'   => $br_abs_chart_payload,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
window.krFilterEws = function () {
    var lv  = (document.getElementById('krEwsLevel') ? document.getElementById('krEwsLevel').value : '').trim();
    var kl  = (document.getElementById('krEwsKelas') ? document.getElementById('krEwsKelas').value : '').trim();
    var q   = (document.getElementById('krEwsCari') ? document.getElementById('krEwsCari').value : '').trim().toLowerCase();
    var tbl = document.getElementById('krEwsTable');
    if (!tbl) return;
    tbl.querySelectorAll('tbody tr').forEach(function (tr) {
        var okL = !lv || tr.dataset.level === lv;
        var okK = !kl || tr.dataset.kelas === kl;
        var okQ = !q  || tr.textContent.toLowerCase().indexOf(q) !== -1;
        tr.classList.toggle('d-none', !(okL && okK && okQ));
    });
};
window.trainKrEwsModel = function (btn) {
    if (!confirm('Latih ulang model Machine Learning EWS dari data historis sekolah sekarang?')) return;
    var origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Melatih Model...';
    }
    fetch('ajax_kurikulum.php?action=train_ews_model', { method: 'POST', credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            alert((res && res.message) ? res.message : 'Proses pelatihan selesai.');
            if (res && res.status === 'success') {
                if (typeof window.loadKrTab === 'function') window.loadKrTab('ews', true);
                else window.location.reload();
            } else if (btn) {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        })
        .catch(function () {
            alert('Terjadi kesalahan jaringan saat melatih model EWS.');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        });
};
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="../../assets/js/kurikulum-dashboard.js?v=<?= $jsVer ?>"></script>
<script src="../../assets/js/kotak-saran-unit.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/kotak-saran-unit.js') ?: time() ?>"></script>
</body>
</html>
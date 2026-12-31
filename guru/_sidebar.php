<?php
// File: _sidebar.php
// Pastikan variabel $currentPage sudah didefinisikan di halaman yang meng-include file ini.
$is_pjok_guru = false;
$is_kajur_aktif = false;
$jumlah_bimbingan_pkl = 0;
$mapel_guru_list = [];
$total_mapping_ampu = 0;
$guruBase = $guruBase ?? '';
$rootBase = $rootBase ?? '../';
$active_capaian_id = ($currentPage === 'capaian_kompetensi.php') ? (int)($_GET['id'] ?? 0) : 0;
if (!empty($_SESSION['id_guru'] ?? null) && isset($conn)) {
    if (in_array($_SESSION['level'] ?? '', ['guru', 'walas'], true)) {
        $pkl_check = $conn->prepare("SELECT COUNT(*) AS total FROM data_pkl WHERE id_guru = ?");
        if ($pkl_check) {
            $pkl_check->bind_param('i', $_SESSION['id_guru']);
            if ($pkl_check->execute()) {
                $pkl_result = $pkl_check->get_result();
                if ($pkl_row = $pkl_result->fetch_assoc()) {
                    $jumlah_bimbingan_pkl = (int) $pkl_row['total'];
                }
            } else {
                error_log("Gagal memeriksa bimbingan PKL guru: " . $pkl_check->error);
            }
            $pkl_check->close();
        } else {
            error_log("Gagal menyiapkan pemeriksaan bimbingan PKL: " . $conn->error);
        }
    }

    // Ambil semua mapel yang diampu oleh guru ini (gabungan guru_mapel & guru_mapel_kelas agar selalu sinkron dengan Kurikulum)
    $mapel_stmt = $conn->prepare("
        SELECT DISTINCT m.id_mapel, m.nama_mapel
        FROM mapel m
        WHERE m.id_mapel IN (
            SELECT id_mapel FROM guru_mapel WHERE id_guru = ?
            UNION
            SELECT id_mapel FROM guru_mapel_kelas WHERE id_guru = ?
        )
        ORDER BY m.nama_mapel
    ");
    if ($mapel_stmt) {
        $mapel_stmt->bind_param('ii', $_SESSION['id_guru'], $_SESSION['id_guru']);
        $mapel_stmt->execute();
        $result = $mapel_stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $mapel_guru_list[] = $row;
        }
        $mapel_stmt->close();
    }
    
    // Cek apakah guru ini mengampu PJOK
    $pjok_check = $conn->prepare("SELECT 1 FROM guru_mapel gm JOIN mapel m ON gm.id_mapel = m.id_mapel WHERE gm.id_guru = ? AND (
        LOWER(m.nama_mapel) LIKE '%pjok%' OR
        LOWER(m.nama_mapel) LIKE '%jasmani%' OR
        LOWER(m.nama_mapel) LIKE '%olahraga%'
    ) LIMIT 1");
    if ($pjok_check) {
        $pjok_check->bind_param('i', $_SESSION['id_guru']);
        $pjok_check->execute();
        $pjok_check->store_result();
        $is_pjok_guru = $pjok_check->num_rows > 0;
        $pjok_check->close();
    }
    
    // Cek apakah guru ini adalah Kajur aktif (dari tabel tb_kajur)
    $kajur_check = $conn->prepare("SELECT 1 FROM tb_kajur WHERE id_guru = ? AND status = 'aktif' LIMIT 1");
    if ($kajur_check) {
        $kajur_check->bind_param('i', $_SESSION['id_guru']);
        $kajur_check->execute();
        $kajur_check->store_result();
        $is_kajur_aktif = $kajur_check->num_rows > 0;
        $kajur_check->close();
    }

    // Hitung jumlah mapping Mapel & Kelas yang diampu dari tabel guru_mapel_kelas (pages/data_pelajaran.php)
    $ampu_stmt = @$conn->prepare("SELECT COUNT(*) AS total FROM guru_mapel_kelas WHERE id_guru = ?");
    if ($ampu_stmt) {
        $ampu_stmt->bind_param('i', $_SESSION['id_guru']);
        if ($ampu_stmt->execute()) {
            $ampu_row = $ampu_stmt->get_result()->fetch_assoc();
            $total_mapping_ampu = (int)($ampu_row['total'] ?? 0);
        }
        $ampu_stmt->close();
    }
}
?>
<div class="sidebar-vokasi-header">
    <div class="sidebar-vokasi-brand">
        <div class="sidebar-vokasi-emblem">
            <i class="fas fa-industry"></i>
        </div>
        <div class="sidebar-vokasi-text">
            <div class="sidebar-vokasi-title">E-POIN <span class="vokasi-accent">VOKASI</span></div>
            <div class="sidebar-vokasi-sub">SMKN 1 Cikampek &bull; Portal Guru</div>
        </div>
    </div>
    <button class="sidebar-close d-md-none" onclick="closeSidebar()" aria-label="Tutup menu">&times;</button>
</div>
<div class="sidebar-menu">
<div class="sidebar-section-label">Menu Utama</div>
<a href="<?= $guruBase ?>index.php" class="menu-item <?= ($currentPage == 'index.php') ? 'active' : '' ?>"><i class="fas fa-home"></i> <span>Beranda</span></a>
<a href="<?= $guruBase ?>mapel_kelas_diampu.php" class="menu-item <?= ($currentPage == 'mapel_kelas_diampu.php') ? 'active' : '' ?>">
    <i class="fas fa-chalkboard-teacher"></i> <span>Mapel &amp; Kelas Diampu</span>
    <?php if ($total_mapping_ampu > 0): ?>
    <span class="sidebar-pill sidebar-pill-amber ms-auto"><?= $total_mapping_ampu ?></span>
    <?php endif; ?>
</a>
<?php if ($jumlah_bimbingan_pkl > 0): ?>
<a href="<?= $guruBase ?>bimbingan_pkl.php" class="menu-item <?= ($currentPage == 'bimbingan_pkl.php') ? 'active' : '' ?>">
    <i class="fas fa-hard-hat"></i> <span>Bimbingan PKL</span>
    <span class="sidebar-pill sidebar-pill-blue ms-auto"><?= $jumlah_bimbingan_pkl ?></span>
</a>
<?php endif; ?>

<div class="sidebar-section-label">Akademik &amp; Kompetensi</div>
<!-- Menu Akademik (Collapsible) -->
<?php
$capaianActive = ($currentPage === 'capaian_kompetensi.php');
$akademikActive = in_array($currentPage, ['input_nilai_mapel.php', 'input_nilai_us.php', 'input_ujian_praktek.php', 'cek_fisik_siswa.php', 'capaian_kompetensi.php'], true);
?>
<a class="menu-item" data-bs-toggle="collapse" href="#akademikCollapse" role="button" aria-expanded="<?= $akademikActive ? 'true' : 'false' ?>" aria-controls="akademikCollapse">
    <i class="fas fa-book-open"></i> <span>Akademik</span> <i class="fas fa-chevron-down menu-chevron ms-auto"></i>
</a>
<div class="collapse sidebar-submenu <?= $akademikActive ? 'show' : '' ?>" id="akademikCollapse">
    <a href="<?= $guruBase ?>input_nilai_mapel.php" class="menu-item submenu-item <?= ($currentPage == 'input_nilai_mapel.php') ? 'active' : '' ?>"><i class="fas fa-calculator"></i> <span>Nilai Mapel</span></a>
    <a href="<?= $guruBase ?>input_nilai_us.php" class="menu-item submenu-item <?= ($currentPage == 'input_nilai_us.php') ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> <span>Kirim Nilai US (ASAJ)</span></a>
    <a href="<?= $guruBase ?>input_ujian_praktek.php" class="menu-item submenu-item <?= ($currentPage == 'input_ujian_praktek.php') ? 'active' : '' ?>"><i class="fas fa-tools"></i> <span>Ujian Praktek</span></a>
    <?php if ($is_pjok_guru): ?>
    <a href="<?= $guruBase ?>cek_fisik_siswa.php" class="menu-item submenu-item <?= ($currentPage == 'cek_fisik_siswa.php') ? 'active' : '' ?>"><i class="fas fa-running"></i> <span>Cek Fisik Siswa (PJOK)</span></a>
    <?php endif; ?>
    <?php if (!empty($mapel_guru_list)): ?>
    <a class="menu-item submenu-item" data-bs-toggle="collapse" href="#capaianCollapse" role="button" aria-expanded="<?= $capaianActive ? 'true' : 'false' ?>" aria-controls="capaianCollapse">
        <i class="fas fa-graduation-cap"></i> <span>Capaian Kompetensi</span> <i class="fas fa-chevron-down menu-chevron ms-auto"></i>
    </a>
    <div class="collapse sidebar-submenu sidebar-submenu-nested <?= $capaianActive ? 'show' : '' ?>" id="capaianCollapse">
    <?php foreach ($mapel_guru_list as $mapel): ?>
    <a href="<?= $rootBase ?>pages/capaian_kompetensi.php?id=<?= $mapel['id_mapel'] ?>" class="menu-item submenu-item <?= ($capaianActive && $active_capaian_id === (int)$mapel['id_mapel']) ? 'active' : '' ?>"><i class="fas fa-check-circle"></i> <span><?= htmlspecialchars($mapel['nama_mapel']) ?></span></a>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<a href="<?= $guruBase ?>banksoal/index.php" class="menu-item <?= ($currentPage === 'banksoal' || strpos($_SERVER['SCRIPT_NAME'], '/banksoal/') !== false) ? 'active' : '' ?>"><i class="fas fa-layer-group"></i> <span>Bank Soal</span></a>
<a href="<?= $guruBase ?>evaluasi/index.php" class="menu-item <?= ($currentPage === 'evaluasi' || strpos($_SERVER['SCRIPT_NAME'], '/evaluasi/') !== false) ? 'active' : '' ?>"><i class="fas fa-clipboard-check"></i> <span>Evaluasi (Quiz)</span></a>
<a href="<?= $guruBase ?>lms/index.php" class="menu-item <?= ($currentPage === 'lms' || strpos($_SERVER['SCRIPT_NAME'], '/lms/') !== false) ? 'active' : '' ?>"><i class="fas fa-laptop-house"></i> <span>LMS (Materi Daring)</span></a>
<a href="<?= $guruBase ?>flipbook.php" class="menu-item <?= ($currentPage === 'flipbook.php') ? 'active' : '' ?>"><i class="fas fa-book-reader text-warning"></i> <span>Flipbook ePerpus</span></a>
<a href="<?= $rootBase ?>dashboard/pjj/manajemen.php" class="menu-item <?= ($currentPage === 'pjj_manajemen') ? 'active' : '' ?>"><i class="fas fa-chalkboard"></i> <span>KBM Daring</span></a>

<!-- Menu Walas (Hanya jika walas) -->
<?php if ($_SESSION['level'] == 'walas'): ?>
<?php $walasRaporActive = in_array($currentPage, ['rapor_index', 'input_nilai_walas.php', 'leger_nilai_walas.php', 'input_kokurikuler.php', 'input_ekstrakurikuler.php', 'input_catatan_walas.php', 'cetak_semua_rapor.php', 'mapping_pengampu.php'], true); ?>
<div class="sidebar-section-label">Wali Kelas &amp; Rapor</div>
<a href="<?= $guruBase ?>ews_walas.php" class="menu-item <?= ($currentPage === 'ews_walas.php') ? 'active' : '' ?>">
    <i class="fas fa-microchip text-warning"></i> <span>Deteksi Presensi Siswa</span>
    <span class="sidebar-pill sidebar-pill-amber ms-auto">EWS</span>
</a>
<a href="<?= $rootBase ?>dashboard/tka_abm/index.php" class="menu-item">
    <i class="fas fa-file-pdf text-danger"></i> <span>Hasil TKA &amp; ABM</span>
</a>
<a class="menu-item" data-bs-toggle="collapse" href="#walasCollapse" role="button" aria-expanded="<?= $walasRaporActive ? 'true' : 'false' ?>" aria-controls="walasCollapse">
    <i class="fas fa-award"></i> <span>Manajemen Rapor</span> <i class="fas fa-chevron-down menu-chevron ms-auto"></i>
</a>
<div class="collapse sidebar-submenu <?= $walasRaporActive ? 'show' : '' ?>" id="walasCollapse">
    <a href="<?= $rootBase ?>dashboard/rapor/index.php" class="menu-item submenu-item <?= ($currentPage === 'rapor_index') ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> <span>Dashboard E-Rapor</span></a>
    <a href="<?= $guruBase ?>mapping_pengampu.php" class="menu-item submenu-item <?= ($currentPage == 'mapping_pengampu.php') ? 'active' : '' ?>"><i class="fas fa-users"></i> <span>Monitoring Nilai</span></a>
    <a href="<?= $guruBase ?>input_nilai_walas.php" class="menu-item submenu-item <?= ($currentPage == 'input_nilai_walas.php') ? 'active' : '' ?>"><i class="fas fa-edit"></i> <span>Input Nilai (Mapel / Siswa)</span></a>
    <a href="<?= $guruBase ?>leger_nilai_walas.php" class="menu-item submenu-item <?= ($currentPage == 'leger_nilai_walas.php') ? 'active' : '' ?>"><i class="fas fa-table"></i> <span>Leger Nilai Kelas</span></a>
    <a href="<?= $guruBase ?>input_kokurikuler.php" class="menu-item submenu-item <?= ($currentPage == 'input_kokurikuler.php') ? 'active' : '' ?>"><i class="fas fa-project-diagram"></i> <span>Input Kokurikuler</span></a>
    <a href="<?= $guruBase ?>input_ekstrakurikuler.php" class="menu-item submenu-item <?= ($currentPage == 'input_ekstrakurikuler.php') ? 'active' : '' ?>"><i class="fas fa-running"></i> <span>Input Ekstrakurikuler</span></a>
    <a href="<?= $rootBase ?>dashboard/rapor/input_catatan_walas.php" class="menu-item submenu-item <?= ($currentPage === 'input_catatan_walas.php') ? 'active' : '' ?>"><i class="fas fa-sticky-note"></i> <span>Input Catatan Walas</span></a>
    <a href="<?= $rootBase ?>dashboard/rapor/cetak_semua_rapor.php" class="menu-item submenu-item <?= ($currentPage === 'cetak_semua_rapor.php') ? 'active' : '' ?>"><i class="fas fa-print"></i> <span>Cetak Semua Rapor</span></a>
</div>
<?php
// Menu sementara Rapor Manual: HANYA muncul bila Kurikulum sedang mengirim rapor manual aktif ke Walas ini
$_rm_walas_cnt = 0;
if (isset($conn) && $conn instanceof mysqli && !empty($_SESSION['id_guru'])) {
    require_once __DIR__ . '/../includes/rapor_manual_db.php';
    $_rm_walas_cnt = rapor_manual_count_for_walas($conn, (int)$_SESSION['id_guru']);
}
if ($_rm_walas_cnt > 0 || $currentPage === 'rapor_manual_walas.php'):
?>
<a href="<?= $guruBase ?>rapor_manual_walas.php" class="menu-item <?= ($currentPage === 'rapor_manual_walas.php') ? 'active' : '' ?>">
    <i class="fas fa-file-signature text-warning"></i>
    <span>Rapor Manual</span>
    <?php if ($_rm_walas_cnt > 0): ?>
        <span class="badge bg-warning text-dark ms-auto rounded-pill"><?= $_rm_walas_cnt ?></span>
    <?php endif; ?>
</a>
<?php endif; ?>
<?php endif; ?>

<!-- Menu Kajur (Hanya jika kajur aktif) -->
<?php if ($is_kajur_aktif): ?>
<a class="menu-item" data-bs-toggle="collapse" href="#kajurCollapse" role="button" aria-expanded="false" aria-controls="kajurCollapse">
    <i class="fas fa-university"></i> <span>Menu Kajur</span> <i class="fas fa-chevron-down menu-chevron ms-auto"></i>
</a>
<div class="collapse sidebar-submenu" id="kajurCollapse">
    <a href="<?= $rootBase ?>dashboard/kajur/index.php" class="menu-item submenu-item"><i class="fas fa-tachometer-alt"></i> <span>Dashboard Kajur</span></a>
</div>
<?php endif; ?>

<div class="sidebar-section-label">Pembinaan &amp; Administrasi</div>
<a href="<?= $guruBase ?>catatan_guru.php" class="menu-item <?= in_array($currentPage, ['catatan_guru.php', 'rekap_poin.php']) ? 'active' : '' ?>"><i class="fas fa-sticky-note"></i> <span>Catatan Sikap Siswa</span></a>
<a href="<?= $guruBase ?>lapor_kerusakan.php" class="menu-item <?= ($currentPage === 'lapor_kerusakan.php') ? 'active' : '' ?>"><i class="fas fa-tools text-danger"></i> <span>Lapor Kerusakan Sarpras</span></a>

<!-- Administrasi Kelas (Collapsible) -->
<?php $administrasiActive = in_array($currentPage, ['absen_harian_guru.php', 'laporan_kehadiran.php', 'input_nilai_harian.php', 'catatan_materi.php'], true); ?>
<a class="menu-item" data-bs-toggle="collapse" href="#adminCollapse" role="button" aria-expanded="<?= $administrasiActive ? 'true' : 'false' ?>" aria-controls="adminCollapse">
    <i class="fas fa-cogs"></i> <span>Administrasi Kelas</span> <i class="fas fa-chevron-down menu-chevron ms-auto"></i>
</a>
<div class="collapse sidebar-submenu <?= $administrasiActive ? 'show' : '' ?>" id="adminCollapse">
    <a href="<?= $guruBase ?>absen_harian_guru.php" class="menu-item submenu-item <?= ($currentPage == 'absen_harian_guru.php') ? 'active' : '' ?>"><i class="fas fa-user-check"></i> <span>Absen Harian Guru</span></a>
    <a href="<?= $guruBase ?>laporan_kehadiran.php" class="menu-item submenu-item <?= ($currentPage == 'laporan_kehadiran.php') ? 'active' : '' ?>"><i class="fas fa-clipboard-list"></i> <span>Laporan Kehadiran</span></a>
    <a href="<?= $guruBase ?>input_nilai_harian.php" class="menu-item submenu-item <?= ($currentPage == 'input_nilai_harian.php') ? 'active' : '' ?>"><i class="fas fa-pencil-alt"></i> <span>Input Nilai Harian</span></a>
    <a href="<?= $guruBase ?>catatan_materi.php" class="menu-item submenu-item <?= ($currentPage == 'catatan_materi.php') ? 'active' : '' ?>"><i class="fas fa-book-reader"></i> <span>Jurnal Materi</span></a>
</div>
<div class="sidebar-vokasi-footer">
    <i class="fas fa-bolt text-warning me-1"></i> SMK Bisa &bull; Vokasi Kuat
</div>
</div>
<script src="<?= $rootBase ?>assets/js/guru-sidebar.js?v=<?= filemtime(__DIR__ . '/../assets/js/guru-sidebar.js') ?>"></script>
<?php
/**
 * Shared Dynamic Sidebar & Topbar Layout untuk seluruh halaman di dashboard/bp/
 * Tema: Gapura Pancawaluya (konsisten dengan dashboard/bp/index.php)
 */

if (!function_exists('bk_render_shell_start')) {
    function bk_render_shell_start(string $activeFile = 'index.php', string $pageTitle = 'Dashboard BK', array $opts = []): void
    {
        $nama_user = (string)($_SESSION['nama_user'] ?? 'Guru BK');
        $session_level = strtolower(trim((string)($_SESSION['level'] ?? '')));
        $session_roles = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
            ? array_map(function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
            : [];
        $has_multi_roles = count($session_roles) > 1;
        $is_admin = ($session_level === 'admin') || in_array('admin', $session_roles, true);

        // Hitung badge kotak saran baru (ringan, bila belum dikirim dari caller)
        $saran_baru = isset($opts['saran_baru']) ? (int)$opts['saran_baru'] : null;
        if ($saran_baru === null && isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
            try {
                if ($rSb = @$GLOBALS['conn']->query("SELECT COUNT(*) AS c FROM bk_kotak_saran WHERE COALESCE(NULLIF(tujuan_unit, ''), 'bk') = 'bk' AND status_tindak_lanjut = 'baru'")) {
                    $saran_baru = (int)($rSb->fetch_assoc()['c'] ?? 0);
                }
            } catch (Throwable $e) {
                $saran_baru = 0;
            }
        }
        $saran_baru = (int)($saran_baru ?? 0);
        $isIndex = ($activeFile === 'index.php');
        ?>
<div class="pw-ribbon no-print"></div>
<div class="bk-sb-overlay no-print" id="bkSbOverlay" onclick="toggleBkSidebar(false)"></div>

<div class="bk-layout">
    <aside class="bk-sidebar no-print" id="bkSidebar">
        <div class="bk-sb-brand">
            <a href="index.php" class="bk-sb-brand-left text-decoration-none">
                <span class="bk-sb-logos">
                    <img src="../../assets/jabar.png" alt="Jabar" onerror="this.style.display='none'">
                    <img src="../../assets/logo.png" alt="SMK" onerror="this.style.display='none'">
                </span>
                <div class="lh-sm min-w-0 bk-sb-brand-text">
                    <div class="fw-bold text-white text-truncate" style="font-size:0.94rem;">Bimbingan Konseling</div>
                    <small style="font-size:0.64rem; color:#fde68a; letter-spacing:0.06em; font-weight:700;">GAPURA PANCAWALUYA</small>
                </div>
            </a>
            <button type="button" class="bk-sb-collapse-btn d-none d-lg-inline-flex" onclick="toggleBkDesktopSidebar()" title="Kecilkan / Perbesar Sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
        </div>

        <nav class="bk-sb-body" aria-label="Navigasi Bimbingan Konseling">
            <div class="bk-sb-section-label">Utama</div>
            <a href="index.php" class="bk-sb-link <?= $activeFile === 'index.php' ? 'active' : '' ?>" title="Dashboard BK">
                <i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span>
            </a>
            <a href="biodata_siswa.php" class="bk-sb-link <?= $activeFile === 'biodata_siswa.php' ? 'active' : '' ?>" title="Detail Biodata Siswa (Read-Only)">
                <i class="bi bi-person-vcard-fill"></i><span>Detail Siswa</span>
            </a>

            <!-- Menu Analisis (Submenu: Deteksi Presensi EWS & Analisis TKA/ABM) -->
            <button type="button" class="bk-sb-link justify-content-between" data-bs-toggle="collapse" data-bs-target="#bkAnalisisSub" aria-expanded="false" aria-controls="bkAnalisisSub" title="Menu Analisis (ML)">
                <span class="d-inline-flex align-items-center gap-2"><i class="bi bi-cpu-fill text-info"></i><span>Analisis</span></span>
                <i class="bi bi-chevron-down small"></i>
            </button>
            <div class="collapse ps-3" id="bkAnalisisSub">
                <?php if ($isIndex): ?>
                <button type="button" class="bk-sb-link" onclick="activateBkTab('tab-ews-btn'); toggleBkSidebar(false);" title="Deteksi Presensi (EWS)">
                    <i class="bi bi-activity text-warning"></i><span>Deteksi Presensi (EWS)</span>
                    <span class="bk-sb-badge bk-sb-badge-warn">EWS</span>
                </button>
                <?php else: ?>
                <a href="index.php#ews" class="bk-sb-link" title="Deteksi Presensi (EWS)">
                    <i class="bi bi-activity text-warning"></i><span>Deteksi Presensi (EWS)</span>
                    <span class="bk-sb-badge bk-sb-badge-warn">EWS</span>
                </a>
                <?php endif; ?>
                <a href="../tka_abm/analisis_ml.php" class="bk-sb-link" title="Analisis TKA &amp; ABM (ML)">
                    <i class="bi bi-graph-up-arrow text-info"></i><span>Analisis TKA / ABM</span>
                    <span class="bk-sb-badge">ML</span>
                </a>
            </div>
            <?php if ($isIndex): ?>
            <button type="button" class="bk-sb-link" onclick="activateBkTab('tab-saran-btn'); toggleBkSidebar(false);" title="Kotak Saran &amp; Survei">
                <i class="bi bi-chat-heart-fill"></i><span>Kotak Saran</span>
                <?php if ($saran_baru > 0): ?>
                    <span class="bk-sb-badge bk-sb-badge-warn"><?= $saran_baru ?></span>
                <?php endif; ?>
            </button>
            <?php else: ?>
            <a href="index.php#saran" class="bk-sb-link" title="Kotak Saran &amp; Survei">
                <i class="bi bi-chat-heart-fill"></i><span>Kotak Saran</span>
                <?php if ($saran_baru > 0): ?>
                    <span class="bk-sb-badge bk-sb-badge-warn"><?= $saran_baru ?></span>
                <?php endif; ?>
            </a>
            <?php endif; ?>

            <div class="bk-sb-section-label">Layanan BK</div>
            <a href="input_catatan.php" class="bk-sb-link <?= $activeFile === 'input_catatan.php' ? 'active' : '' ?>" title="Catatan Konseling">
                <i class="bi bi-pencil-square"></i><span>Konseling</span>
            </a>
            <a href="surat_panggilan.php" class="bk-sb-link <?= $activeFile === 'surat_panggilan.php' ? 'active' : '' ?>" title="Surat Panggilan">
                <i class="bi bi-envelope-paper"></i><span>Surat Panggilan</span>
            </a>
            <a href="home_visit.php" class="bk-sb-link <?= $activeFile === 'home_visit.php' ? 'active' : '' ?>" title="Home Visit">
                <i class="bi bi-house-door-fill"></i><span>Home Visit</span>
            </a>
            <a href="asesmen.php" class="bk-sb-link <?= $activeFile === 'asesmen.php' ? 'active' : '' ?>" title="Asesmen Siswa">
                <i class="bi bi-clipboard-check-fill"></i><span>Asesmen</span>
            </a>
            <a href="../tka_abm/index.php" class="bk-sb-link" title="Hasil PDF TKA (Kelas XII) &amp; ABM (Kelas XI)">
                <i class="bi bi-file-earmark-pdf-fill text-warning"></i><span>Hasil TKA &amp; ABM</span>
            </a>
            <a href="laporan.php" class="bk-sb-link <?= $activeFile === 'laporan.php' ? 'active' : '' ?>" title="Laporan BK">
                <i class="bi bi-file-earmark-bar-graph-fill"></i><span>Laporan</span>
            </a>

            <div class="bk-sb-section-label">Kolaborasi &amp; Akses</div>
            <a href="../satgas/index.php" class="bk-sb-link" title="Satgas Sekolah">
                <i class="bi bi-shield-fill-check"></i><span>Satgas</span>
            </a>
            <?php if ($has_multi_roles): ?>
            <a href="../../pilih_role.php" class="bk-sb-link" title="Ganti Role Aktif" style="color:#fde68a;">
                <i class="bi bi-arrow-left-right"></i><span>Ganti Role Aktif</span>
            </a>
            <?php endif; ?>
            <?php if ($is_admin): ?>
            <a href="../admin.php" class="bk-sb-link" title="Dashboard Admin">
                <i class="bi bi-arrow-left-circle"></i><span>Dashboard Admin</span>
            </a>
            <?php endif; ?>
        </nav>

        <div class="bk-sb-footer">
            <div class="bk-sb-user-box">
                <i class="bi bi-person-circle fs-5 text-warning flex-shrink-0"></i>
                <div class="min-w-0 bk-sb-user-text">
                    <div class="small fw-bold text-white text-truncate"><?= htmlspecialchars($nama_user) ?></div>
                    <div style="font-size:0.68rem; color:rgba(209,250,229,0.75);">Guru BK / Konselor</div>
                </div>
            </div>
            <a href="../../logout.php" class="bk-sb-link" style="background:rgba(220,38,38,0.28); color:#fecaca;" onclick="return confirm('Yakin ingin keluar?')" title="Logout">
                <i class="bi bi-box-arrow-right"></i><span>Logout</span>
            </a>
        </div>
    </aside>

    <div class="bk-main">
        <header class="bk-topbar no-print">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button type="button" class="btn btn-sm btn-outline-success" id="btnToggleBkSidebar" onclick="handleBkSidebarToggle()" title="Buka / Tutup Sidebar">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="min-w-0">
                    <div class="fw-bold text-dark text-truncate" style="font-size:0.96rem;"><?= htmlspecialchars($pageTitle) ?></div>
                    <div class="small text-muted text-truncate" style="font-size:0.74rem;">SMKN 1 Cikampek &bull; Bimbingan &amp; Konseling</div>
                </div>
            </div>
            <?php
                global $conn;
                if (isset($conn) && $conn) {
                    require_once __DIR__ . '/../../includes/pengumuman_kegiatan_db.php';
                    echo pengumuman_kegiatan_render_topbar_widget($conn, 'bk', '../pengumuman_kegiatan.php');
                }
            ?>
            <div class="d-flex align-items-center gap-2">
                <?php if ($isIndex): ?>
                <button type="button" id="btnRefreshBkTab" class="btn btn-sm btn-outline-secondary rounded-pill px-3" title="Muat ulang tab aktif">
                    <i class="bi bi-arrow-clockwise me-1"></i><span class="d-none d-md-inline">Refresh</span>
                </button>
                <button type="button" class="btn btn-sm btn-success fw-bold rounded-pill px-3 d-none d-sm-inline-flex align-items-center" onclick="activateBkTab('tab-saran-btn')">
                    <i class="bi bi-chat-heart-fill me-1"></i> Kotak Saran
                    <?php if ($saran_baru > 0): ?>
                        <span class="badge bg-warning text-dark rounded-pill ms-1"><?= $saran_baru ?></span>
                    <?php endif; ?>
                </button>
                <?php endif; ?>
                <span class="badge bg-success-subtle text-success rounded-pill px-3 py-2 d-none d-md-inline-block">
                    <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($nama_user) ?>
                </span>
            </div>
        </header>

        <main class="bk-wrap">
        <?php
    }
}

if (!function_exists('bk_render_shell_end')) {
    function bk_render_shell_end(): void
    {
        ?>
        </main>
    </div><!-- /.bk-main -->
</div><!-- /.bk-layout -->
<script>
function toggleBkSidebar(force) {
    const sb = document.getElementById('bkSidebar');
    const ov = document.getElementById('bkSbOverlay');
    if (!sb) return;
    const willOpen = typeof force === 'boolean' ? force : !sb.classList.contains('open');
    sb.classList.toggle('open', willOpen);
    if (ov) ov.classList.toggle('show', willOpen);
}
function toggleBkDesktopSidebar(forceCollapsed) {
    const willCollapse = typeof forceCollapsed === 'boolean'
        ? forceCollapsed
        : !document.body.classList.contains('bk-sb-collapsed');
    document.body.classList.toggle('bk-sb-collapsed', willCollapse);
    try { localStorage.setItem('bk_sb_collapsed', willCollapse ? '1' : '0'); } catch (e) {}
}
function handleBkSidebarToggle() {
    if (window.innerWidth >= 992) {
        toggleBkDesktopSidebar();
    } else {
        toggleBkSidebar();
    }
}
(function initBkSidebarState() {
    try {
        if (window.innerWidth >= 992 && localStorage.getItem('bk_sb_collapsed') === '1') {
            document.body.classList.add('bk-sb-collapsed');
        }
    } catch (e) {}
})();
</script>
        <?php
    }
}

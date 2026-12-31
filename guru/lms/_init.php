<?php
/**
 * Inisialisasi tabel LMS (Materi Daring), helper upload & YouTube embed,
 * pemilihan kelas target, dan layout sidebar guru yang konsisten.
 */

function lms_ensure_tables(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS lms_materi (
            id_materi INT AUTO_INCREMENT PRIMARY KEY,
            id_guru INT NOT NULL,
            id_mapel INT NOT NULL DEFAULT 0,
            judul VARCHAR(220) NOT NULL,
            deskripsi TEXT NULL,
            tipe_materi ENUM('pdf','ppt','youtube') NOT NULL DEFAULT 'pdf',
            file_path VARCHAR(255) NULL,
            file_nama_asli VARCHAR(255) NULL,
            file_ukuran INT NOT NULL DEFAULT 0,
            youtube_url VARCHAR(500) NULL,
            youtube_id VARCHAR(32) NULL,
            embed_url VARCHAR(500) NULL,
            status ENUM('draft','aktif') NOT NULL DEFAULT 'aktif',
            share_token VARCHAR(40) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_lms_token (share_token),
            KEY idx_lms_guru (id_guru),
            KEY idx_lms_mapel (id_mapel),
            KEY idx_lms_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS lms_materi_kelas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_materi INT NOT NULL,
            id_kelas INT NOT NULL,
            UNIQUE KEY uq_lms_materi_kelas (id_materi, id_kelas),
            KEY idx_lms_kelas (id_kelas)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS lms_materi_akses (
            id_akses INT AUTO_INCREMENT PRIMARY KEY,
            id_materi INT NOT NULL,
            id_siswa INT NOT NULL,
            id_kelas INT NOT NULL DEFAULT 0,
            nama_siswa VARCHAR(150) NOT NULL DEFAULT '',
            nis VARCHAR(50) NULL,
            jumlah_buka INT NOT NULL DEFAULT 1,
            terakhir_buka DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_lms_akses_siswa (id_materi, id_siswa),
            KEY idx_lms_akses_materi (id_materi)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS lms_video_pertanyaan (
            id_pertanyaan INT AUTO_INCREMENT PRIMARY KEY,
            id_materi INT NOT NULL,
            waktu_detik INT NOT NULL DEFAULT 0,
            pertanyaan TEXT NOT NULL,
            opsi_a VARCHAR(255) NOT NULL DEFAULT '',
            opsi_b VARCHAR(255) NOT NULL DEFAULT '',
            opsi_c VARCHAR(255) NULL,
            opsi_d VARCHAR(255) NULL,
            jawaban_benar ENUM('A','B','C','D') NOT NULL DEFAULT 'A',
            pembahasan TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_lms_vp_materi (id_materi, waktu_detik)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS lms_video_jawaban (
            id_jawaban INT AUTO_INCREMENT PRIMARY KEY,
            id_materi INT NOT NULL,
            id_pertanyaan INT NOT NULL,
            id_siswa INT NOT NULL,
            jawaban VARCHAR(5) NOT NULL,
            is_benar TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_lms_vid_ans (id_pertanyaan, id_siswa),
            KEY idx_lms_vj_materi_siswa (id_materi, id_siswa)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Migrasi aman kolom aturan wajib tuntas & tracking progres (jika tabel sudah terlanjur dibuat)
    $materiCols = [];
    if ($rc = @$conn->query("SHOW COLUMNS FROM lms_materi")) {
        while ($c = $rc->fetch_assoc()) $materiCols[$c['Field']] = true;
    }
    if (!isset($materiCols['wajib_tuntas'])) {
        @$conn->query("ALTER TABLE lms_materi ADD COLUMN wajib_tuntas TINYINT(1) NOT NULL DEFAULT 1 AFTER status");
    }
    if (!isset($materiCols['cegah_skip'])) {
        @$conn->query("ALTER TABLE lms_materi ADD COLUMN cegah_skip TINYINT(1) NOT NULL DEFAULT 1 AFTER wajib_tuntas");
    }
    if (!isset($materiCols['minimal_menit_baca'])) {
        @$conn->query("ALTER TABLE lms_materi ADD COLUMN minimal_menit_baca INT NOT NULL DEFAULT 3 AFTER cegah_skip");
    }
    if (!isset($materiCols['minimal_persen_tonton'])) {
        @$conn->query("ALTER TABLE lms_materi ADD COLUMN minimal_persen_tonton TINYINT NOT NULL DEFAULT 80 AFTER minimal_menit_baca");
    }

    $aksesCols = [];
    if ($rc2 = @$conn->query("SHOW COLUMNS FROM lms_materi_akses")) {
        while ($c2 = $rc2->fetch_assoc()) $aksesCols[$c2['Field']] = true;
    }
    if (!isset($aksesCols['durasi_detik'])) {
        @$conn->query("ALTER TABLE lms_materi_akses ADD COLUMN durasi_detik INT NOT NULL DEFAULT 0 AFTER jumlah_buka");
    }
    if (!isset($aksesCols['detik_terjauh'])) {
        @$conn->query("ALTER TABLE lms_materi_akses ADD COLUMN detik_terjauh INT NOT NULL DEFAULT 0 AFTER durasi_detik");
    }
    if (!isset($aksesCols['persen_progres'])) {
        @$conn->query("ALTER TABLE lms_materi_akses ADD COLUMN persen_progres TINYINT NOT NULL DEFAULT 0 AFTER detik_terjauh");
    }
    if (!isset($aksesCols['status_tuntas'])) {
        @$conn->query("ALTER TABLE lms_materi_akses ADD COLUMN status_tuntas ENUM('belum','proses','tuntas') NOT NULL DEFAULT 'proses' AFTER persen_progres");
    }
    if (!isset($aksesCols['tuntas_at'])) {
        @$conn->query("ALTER TABLE lms_materi_akses ADD COLUMN tuntas_at DATETIME NULL AFTER status_tuntas");
    }
}

/**
 * Konversi string waktu "MM:SS" atau detik integer menjadi total detik (>= 0).
 */
function lms_parse_time_to_seconds(string $raw): int
{
    $s = trim($raw);
    if ($s === '') return 0;
    if (preg_match('/^(\d+):(\d{1,2}):(\d{1,2})$/', $s, $m)) {
        return ((int)$m[1] * 3600) + ((int)$m[2] * 60) + (int)$m[3];
    }
    if (preg_match('/^(\d+):(\d{1,2})$/', $s, $m)) {
        return ((int)$m[1] * 60) + (int)$m[2];
    }
    return max(0, (int)$s);
}

/**
 * Format total detik menjadi "MM:SS".
 */
function lms_format_seconds_mmss(int $sec): string
{
    $sec = max(0, $sec);
    $m = (int)floor($sec / 60);
    $s = $sec % 60;
    return sprintf('%02d:%02d', $m, $s);
}

function lms_generate_token(): string
{
    try {
        return bin2hex(random_bytes(8));
    } catch (Throwable $e) {
        return substr(md5(uniqid((string)mt_rand(), true)), 0, 16);
    }
}

/**
 * Ekstrak YouTube Video ID (11 karakter) dari berbagai format URL atau kode iframe embed.
 */
function lms_extract_youtube_id(string $input): string
{
    $raw = trim($input);
    if ($raw === '') {
        return '';
    }
    // Jika user menempelkan tag <iframe ... src="...">
    if (preg_match('/src=["\']([^"\']+)["\']/i', $raw, $mSrc)) {
        $raw = trim($mSrc[1]);
    }
    // ID langsung 11 karakter
    if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $raw)) {
        return $raw;
    }
    $patterns = [
        '~youtu\.be/([a-zA-Z0-9_-]{11})~i',
        '~youtube(?:-nocookie)?\.com/embed/([a-zA-Z0-9_-]{11})~i',
        '~youtube\.com/shorts/([a-zA-Z0-9_-]{11})~i',
        '~youtube\.com/live/([a-zA-Z0-9_-]{11})~i',
        '~[?&]v=([a-zA-Z0-9_-]{11})~i',
    ];
    foreach ($patterns as $pat) {
        if (preg_match($pat, $raw, $m)) {
            return $m[1];
        }
    }
    return '';
}

function lms_get_mapel_options(mysqli $conn, int $id_guru): array
{
    $ids = [];
    foreach (['guru_mapel', 'guru_mapel_kelas'] as $tbl) {
        $st = @$conn->prepare("SELECT DISTINCT id_mapel FROM `$tbl` WHERE id_guru = ?");
        if ($st) {
            $st->bind_param('i', $id_guru);
            if ($st->execute()) {
                $r = $st->get_result();
                while ($row = $r->fetch_assoc()) {
                    $mid = (int)($row['id_mapel'] ?? 0);
                    if ($mid > 0) $ids[$mid] = $mid;
                }
            }
            $st->close();
        }
    }

    $diampu = [];
    $lainnya = [];
    $res = @$conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $mid = (int)$row['id_mapel'];
            if (isset($ids[$mid])) {
                $diampu[] = $row;
            } else {
                $lainnya[] = $row;
            }
        }
    }

    return ['diampu' => $diampu, 'lainnya' => $lainnya];
}

function lms_get_kelas_options(mysqli $conn, int $id_guru): array
{
    $diampu_ids = [];
    $stmtAmpu = @$conn->prepare("SELECT DISTINCT id_kelas FROM guru_mapel_kelas WHERE id_guru = ?");
    if ($stmtAmpu) {
        $stmtAmpu->bind_param('i', $id_guru);
        if ($stmtAmpu->execute()) {
            $r = $stmtAmpu->get_result();
            while ($row = $r->fetch_assoc()) {
                $diampu_ids[(int)$row['id_kelas']] = true;
            }
        }
        $stmtAmpu->close();
    }

    $diampu = [];
    $lainnya = [];
    $res = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $idk = (int)$row['id_kelas'];
            if (isset($diampu_ids[$idk])) {
                $diampu[] = $row;
            } else {
                $lainnya[] = $row;
            }
        }
    }

    return ['diampu' => $diampu, 'lainnya' => $lainnya];
}

function lms_build_share_url(string $token): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $base = preg_replace('#/guru/lms/.*$#', '', $script);
    return $scheme . '://' . $host . $base . '/materi.php?token=' . urlencode($token);
}

function lms_format_bytes(int $bytes): string
{
    if ($bytes <= 0) return '-';
    if ($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024) return round($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
}

function lms_render_layout_start(mysqli $conn, string $title = 'LMS — Materi Daring', string $extraHead = ''): void
{
    $currentPage = 'lms';
    $guruBase = '../';
    $rootBase = '../../';

    $nama_guru_nav = $_SESSION['nama_user'] ?? 'Guru';
    if (!empty($_SESSION['id_guru'])) {
        $stmtNav = @$conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1");
        if ($stmtNav) {
            $id_g = (int)$_SESSION['id_guru'];
            $stmtNav->bind_param('i', $id_g);
            if ($stmtNav->execute()) {
                $rNav = $stmtNav->get_result()->fetch_assoc();
                if (!empty($rNav['nama_guru'])) {
                    $nama_guru_nav = $rNav['nama_guru'];
                }
            }
            $stmtNav->close();
        }
    }

    $cssV = file_exists(__DIR__ . '/../../assets/css/style-guru.css')
        ? filemtime(__DIR__ . '/../../assets/css/style-guru.css')
        : time();
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> - E-Poin SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/style-guru.css?v=<?= $cssV ?>" rel="stylesheet">
    <style>
        .lms-stat {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 16px 18px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
            height: 100%;
        }
        .lms-badge-pdf { background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }
        .lms-badge-ppt { background: #ffedd5; color: #c2410c; border: 1px solid #fed7aa; }
        .lms-badge-youtube { background: #dbeafe; color: #1d4ed8; border: 1px solid #bfdbfe; }
        @media print {
            .navbar-fb, .sidebar, .sidebar-overlay, .no-print { display: none !important; }
            .container-fb { display: block !important; padding: 0 !important; }
        }
    </style>
    <?= $extraHead ?>
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text d-flex align-items-center flex-wrap gap-2">
                <i class="fas fa-laptop-house text-success"></i>
                <span class="fw-bold"><?= htmlspecialchars($nama_guru_nav, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="badge rounded-pill" style="background:#065f46;color:#fef3c7;font-size:11.5px;">LMS &bull; Materi Daring</span>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="../../logout.php" class="nav-logout-btn" title="Keluar dari akun" onclick="return confirm('Yakin ingin keluar dari E-Poin?')">
                <span class="nav-logout-icon"><i class="fas fa-sign-out-alt"></i></span>
                <span class="nav-logout-text">Keluar</span>
            </a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include __DIR__ . '/../_sidebar.php'; ?>
        </div>
        <div class="flex-grow-1 d-flex flex-column" style="min-width:0;">
            <div class="container-fluid px-0">
    <?php
}

function lms_render_layout_end(): void
{
    ?>
            </div>
            <footer class="text-center mt-4 py-3 text-muted small no-print">
                <i class="fas fa-school me-1"></i>E-Poin SMKN 1 Cikampek &bull; LMS Materi Daring &copy; <?= date('Y') ?>
            </footer>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            var sb = document.getElementById('sidebar');
            var ov = document.getElementById('sidebarOverlay');
            var btn = document.getElementById('sidebarToggleButton');
            if (sb) sb.classList.toggle('active');
            if (ov) ov.classList.toggle('active');
            if (btn && sb) btn.setAttribute('aria-expanded', sb.classList.contains('active') ? 'true' : 'false');
        }
        function closeSidebar() {
            var sb = document.getElementById('sidebar');
            var ov = document.getElementById('sidebarOverlay');
            var btn = document.getElementById('sidebarToggleButton');
            if (sb) sb.classList.remove('active');
            if (ov) ov.classList.remove('active');
            if (btn) btn.setAttribute('aria-expanded', 'false');
        }
    </script>
</body>
</html>
    <?php
}

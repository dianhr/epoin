<?php
/**
 * Inisialisasi tabel Evaluasi (Quiz), helper akses Bank Soal grup mapel,
 * dan layout sidebar guru yang konsisten.
 */

require_once __DIR__ . '/../banksoal/_akses.php';

function evaluasi_ensure_tables(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS evaluasi_quiz (
            id_quiz INT AUTO_INCREMENT PRIMARY KEY,
            id_guru INT NOT NULL,
            id_paket INT NOT NULL,
            judul_quiz VARCHAR(200) NOT NULL,
            deskripsi TEXT NULL,
            durasi_menit INT NOT NULL DEFAULT 30,
            waktu_mulai DATETIME NULL,
            waktu_selesai DATETIME NULL,
            acak_soal TINYINT(1) NOT NULL DEFAULT 0,
            tampilkan_nilai TINYINT(1) NOT NULL DEFAULT 1,
            status ENUM('draft','aktif','selesai') NOT NULL DEFAULT 'aktif',
            share_token VARCHAR(40) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_share_token (share_token),
            KEY idx_id_guru (id_guru),
            KEY idx_id_paket (id_paket)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS evaluasi_quiz_kelas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_quiz INT NOT NULL,
            id_kelas INT NOT NULL,
            UNIQUE KEY uq_quiz_kelas (id_quiz, id_kelas),
            KEY idx_id_kelas (id_kelas)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS evaluasi_hasil (
            id_hasil INT AUTO_INCREMENT PRIMARY KEY,
            id_quiz INT NOT NULL,
            id_siswa INT NOT NULL,
            id_kelas INT NOT NULL,
            nama_siswa VARCHAR(150) NOT NULL,
            nis VARCHAR(50) NULL,
            jumlah_benar INT NOT NULL DEFAULT 0,
            jumlah_salah INT NOT NULL DEFAULT 0,
            total_soal INT NOT NULL DEFAULT 0,
            skor_total DECIMAL(8,2) NOT NULL DEFAULT 0,
            skor_maks DECIMAL(8,2) NOT NULL DEFAULT 0,
            nilai DECIMAL(6,2) NOT NULL DEFAULT 0,
            jawaban_json LONGTEXT NULL,
            mulai_at DATETIME NULL,
            selesai_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_quiz_siswa (id_quiz, id_siswa),
            KEY idx_hasil_kelas (id_quiz, id_kelas)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS evaluasi_sesi_aktif (
            id_sesi INT AUTO_INCREMENT PRIMARY KEY,
            id_quiz INT NOT NULL,
            id_siswa INT NOT NULL,
            id_kelas INT NOT NULL,
            nama_siswa VARCHAR(150) NOT NULL,
            nis VARCHAR(50) NULL,
            total_soal INT NOT NULL DEFAULT 0,
            soal_dijawab INT NOT NULL DEFAULT 0,
            pelanggaran INT NOT NULL DEFAULT 0,
            mulai_at DATETIME NOT NULL,
            deadline_at DATETIME NOT NULL,
            last_ping DATETIME NOT NULL,
            UNIQUE KEY uq_sesi_quiz_siswa (id_quiz, id_siswa),
            KEY idx_last_ping (last_ping),
            KEY idx_sesi_quiz (id_quiz)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS evaluasi_quiz_soal (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_quiz INT NOT NULL,
            id_soal INT NOT NULL,
            id_paket INT NOT NULL DEFAULT 0,
            urutan INT NOT NULL DEFAULT 0,
            UNIQUE KEY uq_quiz_soal (id_quiz, id_soal),
            KEY idx_qs_quiz (id_quiz, urutan)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function evaluasi_get_quiz_soal_ids(mysqli $conn, int $id_quiz, int $id_paket): array
{
    $ids = [];
    if ($id_quiz > 0) {
        $st = @$conn->prepare("
            SELECT qs.id_soal
            FROM evaluasi_quiz_soal qs
            INNER JOIN soal s ON s.id_soal = qs.id_soal
            WHERE qs.id_quiz = ?
            ORDER BY qs.urutan ASC, qs.id ASC
        ");
        if ($st) {
            $st->bind_param('i', $id_quiz);
            if ($st->execute()) {
                $res = $st->get_result();
                while ($r = $res->fetch_assoc()) {
                    $ids[] = (int)$r['id_soal'];
                }
            }
            $st->close();
        }
    }
    if (!empty($ids)) {
        return $ids;
    }
    if ($id_paket > 0) {
        $st2 = $conn->prepare("SELECT id_soal FROM soal WHERE id_paket = ? ORDER BY nomor ASC, id_soal ASC");
        if ($st2) {
            $st2->bind_param('i', $id_paket);
            if ($st2->execute()) {
                $res2 = $st2->get_result();
                while ($r = $res2->fetch_assoc()) {
                    $ids[] = (int)$r['id_soal'];
                }
            }
            $st2->close();
        }
    }
    return $ids;
}

function evaluasi_get_quiz_soal_rows(mysqli $conn, int $id_quiz, int $id_paket): array
{
    $rows = [];
    if ($id_quiz > 0) {
        $st = @$conn->prepare("
            SELECT s.*
            FROM evaluasi_quiz_soal qs
            INNER JOIN soal s ON s.id_soal = qs.id_soal
            WHERE qs.id_quiz = ?
            ORDER BY qs.urutan ASC, qs.id ASC
        ");
        if ($st) {
            $st->bind_param('i', $id_quiz);
            if ($st->execute()) {
                $res = $st->get_result();
                while ($r = $res->fetch_assoc()) {
                    $rows[(int)$r['id_soal']] = $r;
                }
            }
            $st->close();
        }
    }
    if (!empty($rows)) {
        return $rows;
    }
    if ($id_paket > 0) {
        $st2 = $conn->prepare("SELECT * FROM soal WHERE id_paket = ? ORDER BY nomor ASC, id_soal ASC");
        if ($st2) {
            $st2->bind_param('i', $id_paket);
            if ($st2->execute()) {
                $res2 = $st2->get_result();
                while ($r = $res2->fetch_assoc()) {
                    $rows[(int)$r['id_soal']] = $r;
                }
            }
            $st2->close();
        }
    }
    return $rows;
}

function evaluasi_generate_token(): string
{
    try {
        return bin2hex(random_bytes(8));
    } catch (Throwable $e) {
        return substr(md5(uniqid((string)mt_rand(), true)), 0, 16);
    }
}

function evaluasi_get_accessible_paket(mysqli $conn, int $id_guru): array
{
    $mapel_ids = banksoal_guru_mapel_ids($conn, $id_guru);
    $where = "p.id_guru = ?";
    if (!empty($mapel_ids)) {
        $in = implode(',', array_map('intval', $mapel_ids));
        $where = "(p.id_guru = ? OR p.id_mapel IN ($in))";
    }

    $sql = "
        SELECT
            p.id_paket,
            p.id_guru,
            p.id_mapel,
            p.nama_paket,
            p.semester,
            p.status,
            g.nama_guru AS pembuat_nama,
            m.nama_mapel,
            j.nama_jurusan,
            (SELECT COUNT(*) FROM soal s WHERE s.id_paket = p.id_paket) AS jumlah_soal
        FROM paket_soal p
        LEFT JOIN guru g ON p.id_guru = g.id_guru
        LEFT JOIN mapel m ON p.id_mapel = m.id_mapel
        LEFT JOIN jurusan j ON m.id_jurusan = j.id_jurusan
        WHERE $where
        ORDER BY (p.id_guru = ?) DESC, m.nama_mapel ASC, g.nama_guru ASC, p.created_at DESC
    ";

    $list = [];
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('ii', $id_guru, $id_guru);
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $list[] = $row;
            }
        }
        $stmt->close();
    }
    return $list;
}

function evaluasi_get_kelas_options(mysqli $conn, int $id_guru): array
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
    $res = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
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

function evaluasi_build_share_url(string $token, ?mysqli $conn = null, int $id_quiz = 0): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $base = preg_replace('#/guru/evaluasi/.*$#', '', $script);
    $localUrl = $scheme . '://' . $host . $base . '/quiz.php?token=' . urlencode($token);

    if ($conn instanceof mysqli && is_file(__DIR__ . '/../../exam_node/client.php')) {
        require_once __DIR__ . '/../../exam_node/client.php';
        if (function_exists('exam_node_resolve_quiz_url')) {
            return exam_node_resolve_quiz_url($conn, $token, $id_quiz, $localUrl);
        }
    }
    return $localUrl;
}

function evaluasi_render_layout_start(mysqli $conn, string $title = 'Evaluasi (Quiz)', string $extraHead = ''): void
{
    $currentPage = 'evaluasi';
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

    $styleVer = @filemtime(__DIR__ . '/../../assets/css/style-guru.css') ?: time();
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/style-guru.css?v=<?= $styleVer ?>" rel="stylesheet">
    <style>
        .eval-hero {
            background: linear-gradient(120deg, #0b1528 0%, #1d4ed8 65%, #2563eb 100%);
            color: #fff;
            border-radius: 16px;
            padding: 20px 24px;
            margin-bottom: 18px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, .14);
        }
        .eval-stat {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 16px 18px;
        }
        @media print {
            .navbar-fb, .sidebar, .sidebar-overlay, .no-print { display: none !important; }
            .container-fb { display: block !important; margin: 0 !important; padding: 0 !important; }
            body.guru-dashboard-page { background: #fff !important; }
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
            <div class="welcome-text">
                <i class="fas fa-clipboard-check me-2 text-primary"></i>
                <?= htmlspecialchars($nama_guru_nav, ENT_QUOTES, 'UTF-8') ?>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="../../logout.php" class="nav-logout-btn" title="Keluar dari akun" aria-label="Keluar" onclick="return confirm('Yakin ingin keluar dari E-Poin?')">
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

        <div class="flex-grow-1" style="min-width: 0;">
    <?php
}

function evaluasi_render_layout_end(string $extraScripts = ''): void
{
    ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <?= $extraScripts ?>
</body>
</html>
    <?php
}

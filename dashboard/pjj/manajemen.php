<?php
session_start();
// Cek apakah user adalah admin, guru, walas, atau kajur
$allowed_levels = ['admin', 'guru', 'walas', 'kajur'];
if(!isset($_SESSION['username']) || !in_array($_SESSION['level'], $allowed_levels)) {
    header("Location: ../../login.php");
    exit();
}
include '../../config/koneksi.php';

// Khusus Guru / Wali Kelas: tampilkan halaman KBM Daring (kirim tugas pengganti tatap muka untuk kelas & mapel diampu saja)
if (in_array($_SESSION['level'] ?? '', ['guru', 'walas'], true)) {
    include __DIR__ . '/_guru_kbm_daring.php';
    exit();
}

// Endpoint AJAX untuk scan & batch resize foto PJJ di uploads/pjj/ tanpa mengubah nama file/database
if (isset($_GET['ajax_resize_pjj'])) {
    header('Content-Type: application/json; charset=utf-8');
    $pjj_dir = realpath(__DIR__ . '/../../uploads/pjj');
    if (!$pjj_dir || !is_dir($pjj_dir)) {
        echo json_encode(['ok' => false, 'error' => 'Folder uploads/pjj tidak ditemukan.']);
        exit;
    }
    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg') || !function_exists('imagepng')) {
        echo json_encode(['ok' => false, 'error' => 'Ekstensi PHP GD belum aktif di server.']);
        exit;
    }

    $action = $_REQUEST['action'] ?? '';
    $maxDim = 1280; // Maks 1280px agar tulisan di foto tugas tetap jelas terbaca
    $sizeThreshold = 300 * 1024; // 300 KB
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];

    if ($action === 'scan') {
        $filesToResize = [];
        $totalImages = 0;
        $needResize = 0;
        $totalBytes = 0;
        $entries = @scandir($pjj_dir);
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') continue;
                $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                if (!in_array($ext, $allowedExts, true)) continue;
                $fullPath = $pjj_dir . DIRECTORY_SEPARATOR . $entry;
                if (!is_file($fullPath)) continue;

                $totalImages++;
                $fsize = (int)@filesize($fullPath);
                $totalBytes += $fsize;
                $info = @getimagesize($fullPath);
                $w = $info ? (int)$info[0] : 0;
                $h = $info ? (int)$info[1] : 0;
                if ($w > $maxDim || $h > $maxDim || $fsize > $sizeThreshold) {
                    $needResize++;
                    $filesToResize[] = $entry;
                }
            }
        }
        echo json_encode([
            'ok'          => true,
            'total_files' => $totalImages,
            'need_resize' => $needResize,
            'total_bytes' => $totalBytes,
            'files'       => $filesToResize,
        ]);
        exit;
    }

    if ($action === 'batch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        @set_time_limit(120);
        $payload = json_decode(file_get_contents('php://input'), true);
        $files = isset($payload['files']) && is_array($payload['files']) ? array_slice($payload['files'], 0, 20) : [];

        $processed = 0;
        $resized = 0;
        $skipped = 0;
        $failed = 0;
        $bytesBefore = 0;
        $bytesAfter = 0;

        foreach ($files as $fname) {
            $fname = (string)$fname;
            if ($fname === '' || basename($fname) !== $fname) {
                $failed++;
                continue;
            }
            $ext = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExts, true)) {
                $skipped++;
                continue;
            }
            $fullPath = $pjj_dir . DIRECTORY_SEPARATOR . $fname;
            if (!is_file($fullPath) || !is_writable($fullPath)) {
                $failed++;
                continue;
            }

            $processed++;
            $before = (int)@filesize($fullPath);
            $bytesBefore += $before;
            $info = @getimagesize($fullPath);
            if (!$info) {
                $bytesAfter += $before;
                $failed++;
                continue;
            }
            $srcW = (int)$info[0];
            $srcH = (int)$info[1];

            if ($srcW <= $maxDim && $srcH <= $maxDim && $before <= $sizeThreshold) {
                $bytesAfter += $before;
                $skipped++;
                continue;
            }

            $rawImg = @file_get_contents($fullPath);
            $srcImg = $rawImg !== false ? @imagecreatefromstring($rawImg) : false;
            if ($srcImg === false) {
                $bytesAfter += $before;
                $failed++;
                continue;
            }

            // Perbaiki orientasi EXIF untuk foto kamera HP (JPEG)
            if (in_array($ext, ['jpg', 'jpeg'], true) && function_exists('exif_read_data')) {
                $exif = @exif_read_data($fullPath);
                $orient = isset($exif['Orientation']) ? (int)$exif['Orientation'] : 1;
                if ($orient === 3) {
                    $srcImg = imagerotate($srcImg, 180, 0);
                } elseif ($orient === 6) {
                    $srcImg = imagerotate($srcImg, -90, 0);
                } elseif ($orient === 8) {
                    $srcImg = imagerotate($srcImg, 90, 0);
                }
                $srcW = imagesx($srcImg);
                $srcH = imagesy($srcImg);
            }

            $scale = min(1.0, $maxDim / max(1, $srcW), $maxDim / max(1, $srcH));
            $dstW = max(1, (int)round($srcW * $scale));
            $dstH = max(1, (int)round($srcH * $scale));
            $dimShrank = ($dstW < $srcW || $dstH < $srcH);

            $dstImg = imagecreatetruecolor($dstW, $dstH);
            if ($ext === 'png' || $ext === 'webp') {
                imagealphablending($dstImg, false);
                imagesavealpha($dstImg, true);
                $transparent = imagecolorallocatealpha($dstImg, 255, 255, 255, 127);
                imagefilledrectangle($dstImg, 0, 0, $dstW, $dstH, $transparent);
            } else {
                $white = imagecolorallocate($dstImg, 255, 255, 255);
                imagefill($dstImg, 0, 0, $white);
            }
            imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

            $tmpPath = $fullPath . '.resize_tmp';
            if ($ext === 'png') {
                $savedOk = @imagepng($dstImg, $tmpPath, 9);
            } elseif ($ext === 'webp' && function_exists('imagewebp')) {
                $savedOk = @imagewebp($dstImg, $tmpPath, 80);
            } else {
                $savedOk = @imagejpeg($dstImg, $tmpPath, 80);
            }

            imagedestroy($dstImg);
            imagedestroy($srcImg);

            if ($savedOk && is_file($tmpPath)) {
                $after = (int)@filesize($tmpPath);
                if ($after > 0 && ($after < $before || $dimShrank)) {
                    if (@rename($tmpPath, $fullPath)) {
                        $bytesAfter += $after;
                        $resized++;
                    } else {
                        @unlink($tmpPath);
                        $bytesAfter += $before;
                        $failed++;
                    }
                } else {
                    @unlink($tmpPath);
                    $bytesAfter += $before;
                    $skipped++;
                }
            } else {
                if (is_file($tmpPath)) @unlink($tmpPath);
                $bytesAfter += $before;
                $failed++;
            }
        }

        echo json_encode([
            'ok'           => true,
            'processed'    => $processed,
            'resized'      => $resized,
            'skipped'      => $skipped,
            'failed'       => $failed,
            'bytes_before' => $bytesBefore,
            'bytes_after'  => $bytesAfter,
        ]);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'Aksi tidak dikenali.']);
    exit;
}

// Proses hapus data jika ada permintaan
if(isset($_POST['delete_id'])) {
    $delete_id = $_POST['delete_id'];
    // Hapus record dari database
    $delete_sql = "DELETE FROM pjj_tugas WHERE id = ?";
    $stmt = $conn->prepare($delete_sql);
    $stmt->bind_param("i", $delete_id);
    if($stmt->execute()) {
        // Hapus file foto jika ada
        $select_file = "SELECT foto_mengerjakan, file_tugas FROM pjj_tugas WHERE id = ?";
        $stmt_file = $conn->prepare($select_file);
        $stmt_file->bind_param("i", $delete_id);
        $stmt_file->execute();
        $result = $stmt_file->get_result();
        $row = $result->fetch_assoc();
        if(!empty($row['foto_mengerjakan']) && file_exists("../../uploads/pjj/".$row['foto_mengerjakan'])) {
            unlink("../../uploads/pjj/".$row['foto_mengerjakan']);
        }
        if(!empty($row['file_tugas']) && file_exists("../../uploads/pjj/".$row['file_tugas'])) {
            unlink("../../uploads/pjj/".$row['file_tugas']);
        }
        header("Location: manajemen.php?success=1");
        exit();
    }
}

// Cek apakah tabel pjj_tugas ada
function tableExists($conn, $table) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    return $result->num_rows > 0;
}
$table_exists = tableExists($conn, 'pjj_tugas');
$total_pjj = 0;
$total_laporan = 0;
$total_siswa_pjj = 0;
$total_mapel_pjj = 0;
$total_pages = 0;
$total_data = 0;
$page = 1;
$start = 0;
$limit = 10;
$filter_nama = '';
$filter_mapel = '';
$filter_kelas = '';
$filter_guru = '';
$mapel_options = [];
$kelas_options = [];
$guru_options = [];
$pjj_query = false;

if($table_exists) {
    $stats_result = $conn->query("
        SELECT
            COUNT(*) AS total_laporan,
            COUNT(DISTINCT id_siswa) AS total_siswa,
            COUNT(DISTINCT id_mapel) AS total_mapel
        FROM pjj_tugas
    ");
    $stats = $stats_result->fetch_assoc();
    $total_laporan = (int)$stats['total_laporan'];
    $total_siswa_pjj = (int)$stats['total_siswa'];
    $total_mapel_pjj = (int)$stats['total_mapel'];

    // Ambil semua data tugas PJJ dari database - cek struktur tabel yang ada
    // Cek nama tabel yang sebenarnya ada di database
    $tables = $conn->query("SHOW TABLES");
    $all_tables = [];
    while($t = $tables->fetch_array()) $all_tables[] = $t[0];
    
    // Build query berdasarkan tabel yang ada
    $select_fields = "p.*";
    $joins = "";
    
    // Cek apakah tabel siswa/kelas/jurusan/mapel ada
    $has_siswa = in_array('tb_siswa', $all_tables);
    $has_kelas = $has_siswa && in_array('tb_kelas', $all_tables);
    $mapel_table = in_array('mapel', $all_tables) ? 'mapel' : (in_array('tb_mapel', $all_tables) ? 'tb_mapel' : '');
    if(in_array('tb_siswa', $all_tables)) {
        $select_fields .= ", s.nama_siswa";
        $joins .= " LEFT JOIN tb_siswa s ON p.id_siswa = s.id_siswa";
        
        if(in_array('tb_kelas', $all_tables)) {
            $select_fields .= ", k.nama_kelas";
            $joins .= " LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas";
            
            if(in_array('jurusan', $all_tables)) {
                $select_fields .= ", j.nama_jurusan";
                $joins .= " LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan";
            }
        }
    }
    
    if($mapel_table !== '') {
        $select_fields .= ", m.nama_mapel";
        $joins .= " LEFT JOIN $mapel_table m ON p.id_mapel = m.id_mapel";
    }
    
    // Cek apakah tabel guru ada
    $guru_table = in_array('guru', $all_tables) ? 'guru' : (in_array('tb_guru', $all_tables) ? 'tb_guru' : '');
    if($guru_table !== '') {
        $select_fields .= ", g.nama_guru";
        $joins .= " LEFT JOIN $guru_table g ON p.id_guru = g.id_guru";
    }

    if($has_kelas) {
        $kelas_result = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
        if($kelas_result) {
            while($kelas = $kelas_result->fetch_assoc()) $kelas_options[] = $kelas;
        }
    }
    if($mapel_table !== '') {
        $mapel_result = $conn->query("SELECT id_mapel, nama_mapel FROM $mapel_table ORDER BY nama_mapel ASC");
        if($mapel_result) {
            while($mapel = $mapel_result->fetch_assoc()) $mapel_options[] = $mapel;
        }
    }
    if($guru_table !== '') {
        $guru_result = $conn->query("SELECT id_guru, nama_guru FROM $guru_table ORDER BY nama_guru ASC");
        if($guru_result) {
            while($guru = $guru_result->fetch_assoc()) $guru_options[] = $guru;
        }
    }
    
    // Pagination setup
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $start = ($page - 1) * $limit;
    
    // Filter setup
    $filter_nama = isset($_GET['filter_nama']) ? trim($_GET['filter_nama']) : '';
    $filter_mapel = isset($_GET['filter_mapel']) ? trim($_GET['filter_mapel']) : '';
    $filter_kelas = isset($_GET['filter_kelas']) ? trim($_GET['filter_kelas']) : '';
    $filter_guru = isset($_GET['filter_guru']) ? trim($_GET['filter_guru']) : '';
    $where_conditions = [];
    
    if(!empty($filter_nama)) {
        $escaped_nama = $conn->real_escape_string($filter_nama);
        $nama_condition = "p.id_siswa LIKE '%$escaped_nama%'";
        if($has_siswa) $nama_condition .= " OR s.nama_siswa LIKE '%$escaped_nama%'";
        $where_conditions[] = "($nama_condition)";
    }
    if($filter_mapel !== '' && $mapel_table !== '') {
        $escaped_mapel = $conn->real_escape_string($filter_mapel);
        $mapel_condition = "p.id_mapel = '$escaped_mapel'";
        foreach($mapel_options as $mapel) {
            if((string)$mapel['id_mapel'] === $filter_mapel) {
                $escaped_mapel_name = $conn->real_escape_string($mapel['nama_mapel']);
                $mapel_condition .= " OR p.id_mapel = '$escaped_mapel_name'";
                break;
            }
        }
        $where_conditions[] = "($mapel_condition)";
    }
    if($filter_kelas !== '' && $has_kelas) {
        $where_conditions[] = "s.id_kelas = '" . $conn->real_escape_string($filter_kelas) . "'";
    }
    if($filter_guru !== '' && $guru_table !== '') {
        $where_conditions[] = "p.id_guru = '" . $conn->real_escape_string($filter_guru) . "'";
    }
    
    $where_sql = '';
    if(!empty($where_conditions)) {
        $where_sql = " WHERE " . implode(" AND ", $where_conditions);
    }
    
    // Hitung total data untuk pagination
    $count_sql = "SELECT COUNT(*) as total FROM pjj_tugas p $joins $where_sql";
    $count_result = $conn->query($count_sql);
    $total_data = $count_result->fetch_assoc()['total'];
    $total_pages = ceil($total_data / $limit);
    $pagination_params = http_build_query(array_filter([
        'filter_nama' => $filter_nama,
        'filter_mapel' => $filter_mapel,
        'filter_kelas' => $filter_kelas,
        'filter_guru' => $filter_guru
    ], function($value) {
        return $value !== '';
    }));
    
    // Jalankan query dengan limit dan offset
    $sql = "SELECT $select_fields FROM pjj_tugas p $joins $where_sql ORDER BY p.created_at DESC LIMIT $start, $limit";
    $pjj_query = $conn->query($sql);
    if($pjj_query) {
        $total_pjj = $pjj_query->num_rows;
    }
} // Tutup if($table_exists)

$is_guru_view  = in_array($_SESSION['level'] ?? '', ['guru', 'walas'], true);
$currentPage   = 'pjj_manajemen';
$guruBase      = '../../guru/';
$rootBase      = '../../';
$nama_nav_user = $_SESSION['nama_user'] ?? 'Guru';
if ($is_guru_view && !empty($_SESSION['id_guru'])) {
    $stGN = $conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1");
    if ($stGN) {
        $stGN->bind_param("i", $_SESSION['id_guru']);
        $stGN->execute();
        if ($rGN = $stGN->get_result()->fetch_assoc()) $nama_nav_user = $rGN['nama_guru'];
        $stGN->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Tugas PJJ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <?php if ($is_guru_view): ?>
    <link href="../../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../../assets/css/style-guru.css') ?>" rel="stylesheet">
    <?php endif; ?>
    <style>
        body {
            background-color: #f5f5f5;
            font-family: 'Roboto', sans-serif;
        }
        .app-bar {
            background: linear-gradient(135deg, #6200EE 0%, #7C4DFF 100%);
            color: white;
            padding: 15px 20px;
            display: flex;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        .back-btn {
            color: white;
            font-size: 20px;
            margin-right: 15px;
            text-decoration: none;
        }
        .app-bar h1 {
            font-size: 20px;
            margin: 0;
            font-weight: 500;
        }
        .stats-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            text-align: center;
        }
        .stats-icon {
            display: inline-flex;
            width: 56px;
            height: 56px;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
            border-radius: 50%;
            font-size: 26px;
        }
        .stats-icon-primary {
            color: #6200EE;
            background: rgba(98, 0, 238, 0.1);
        }
        .stats-icon-success {
            color: #198754;
            background: rgba(25, 135, 84, 0.1);
        }
        .stats-icon-info {
            color: #0dcaf0;
            background: rgba(13, 202, 240, 0.12);
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin: 20px;
        }
        .data-card {
            background: white;
            margin: 0 20px 20px 20px;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .foto-preview {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
            cursor: pointer;
            transition: transform 0.2s;
        }
        .foto-preview:hover {
            transform: scale(1.1);
        }
        .badge-mapel {
            background-color: #6200EE;
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
        }
        .btn-delete {
            background-color: #dc3545;
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 14px;
            cursor: pointer;
        }
        .btn-delete:hover {
            background-color: #c82333;
        }
        .filter-section {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
        }
        .pagination .page-item.active .page-link {
            background-color: #6200EE;
            border-color: #6200EE;
        }
        .pagination .page-link {
            color: #6200EE;
        }
        .modal-content {
            border-radius: 12px;
        }
        .modal-header {
            background: linear-gradient(135deg, #6200EE 0%, #7C4DFF 100%);
            color: white;
            border-radius: 12px 12px 0 0;
        }
        .modal-fullsize {
            max-width: 90%;
            max-height: 90%;
        }
        .modal-fullsize img {
            width: 100%;
            border-radius: 8px;
        }
    </style>
</head>
<body class="<?= $is_guru_view ? 'guru-dashboard-page' : '' ?>">
<?php if ($is_guru_view): ?>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-laptop-house me-2"></i>
                <?= htmlspecialchars($nama_nav_user) ?>
                <span class="welcome-role ms-2 badge bg-primary">Manajemen PJJ</span>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../../logout.php" class="nav-icon" title="Logout" aria-label="Keluar"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include __DIR__ . '/../../guru/_sidebar.php'; ?>
        </div>
        <div class="flex-grow-1" style="min-width: 0;">
            <div class="group-card">
                <h4 class="fw-bold mb-3"><i class="fas fa-laptop-house text-primary me-2"></i>Manajemen Tugas PJJ</h4>
<?php else: ?>
    <!-- App Bar (Admin) -->
    <div class="app-bar">
        <a href="../admin.php" class="back-btn">
            <i class="bi bi-arrow-left"></i>
        </a>
        <h1>Manajemen Tugas PJJ</h1>
    </div>
<?php endif; ?>

    <!-- Stats Grid -->
    <div class="stats-grid">
        <div class="stats-card">
            <div class="stats-icon stats-icon-primary"><i class="bi bi-bar-chart-line-fill" aria-hidden="true"></i></div>
            <h3 class="mb-2">Total Laporan PJJ:</h3>
            <div class="text-primary fs-2 fw-bold"><?= $total_laporan ?></div>
        </div>
        <div class="stats-card">
            <div class="stats-icon stats-icon-success"><i class="bi bi-people-fill" aria-hidden="true"></i></div>
            <h3 class="mb-2">Siswa Mengirim Laporan:</h3>
            <div class="text-success fs-2 fw-bold"><?= $total_siswa_pjj ?></div>
        </div>
        <div class="stats-card">
            <div class="stats-icon stats-icon-info"><i class="bi bi-book-half" aria-hidden="true"></i></div>
            <h3 class="mb-2">Pelajaran Menerima Laporan:</h3>
            <div class="text-info fs-2 fw-bold"><?= $total_mapel_pjj ?></div>
        </div>
    </div>

    <!-- Data Table Card -->
    <div class="data-card">
        <?php if(!$table_exists): ?>
        <div class="text-center py-5">
            <i class="bi bi-database-exclamation fs-1 text-warning"></i>
            <h5 class="mt-3">Database belum terinstal</h5>
            <p class="text-muted">Silakan instal aplikasi PJJ terlebih dahulu sebelum menggunakan manajemen ini.</p>
            <a href="index.php" class="btn btn-primary mt-2">
                <i class="bi bi-tools"></i> Instal Sekarang
            </a>
        </div>
        <?php else: ?>
        <!-- Header Aksi Optimasi Foto -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h5 class="mb-0 fw-bold"><i class="bi bi-table me-2 text-primary"></i>Daftar Laporan Tugas PJJ</h5>
            <button type="button" class="btn btn-sm btn-outline-success rounded-pill fw-semibold px-3" id="btnOpenResizePjj" data-bs-toggle="modal" data-bs-target="#resizePjjModal">
                <i class="bi bi-aspect-ratio me-1"></i>Optimasi / Resize Foto PJJ
            </button>
        </div>

        <!-- Filter Form -->
        <div class="filter-section mb-4">
            <form method="GET" class="row g-3">
                <div class="<?= ($mapel_table !== '' && $has_kelas && !empty($guru_options)) ? 'col-md-3' : (($mapel_table !== '' || $has_kelas || !empty($guru_options)) ? 'col-md-4' : 'col-md-8') ?>">
                    <label for="filter_nama" class="form-label">Filter Nama Siswa</label>
                    <input type="text" class="form-control" id="filter_nama" name="filter_nama" value="<?= htmlspecialchars($filter_nama) ?>" placeholder="Cari nama siswa...">
                </div>
                <?php if($mapel_table !== ''): ?>
                <div class="<?= ($has_kelas && !empty($guru_options)) ? 'col-md-2' : (($has_kelas || !empty($guru_options)) ? 'col-md-3' : 'col-md-4') ?>">
                    <label for="filter_mapel" class="form-label">Filter Mapel</label>
                    <select class="form-select" id="filter_mapel" name="filter_mapel">
                        <option value="">Semua Mapel</option>
                        <?php foreach($mapel_options as $mapel): ?>
                        <option value="<?= htmlspecialchars($mapel['id_mapel']) ?>" <?= $filter_mapel === (string)$mapel['id_mapel'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($mapel['nama_mapel']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php if($has_kelas): ?>
                <div class="<?= ($mapel_table !== '' && !empty($guru_options)) ? 'col-md-2' : (($mapel_table !== '' || !empty($guru_options)) ? 'col-md-3' : 'col-md-4') ?>">
                    <label for="filter_kelas" class="form-label">Filter Kelas</label>
                    <select class="form-select" id="filter_kelas" name="filter_kelas">
                        <option value="">Semua Kelas</option>
                        <?php foreach($kelas_options as $kelas): ?>
                        <option value="<?= htmlspecialchars($kelas['id_kelas']) ?>" <?= $filter_kelas === (string)$kelas['id_kelas'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($kelas['nama_kelas']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php if(!empty($guru_options)): ?>
                <div class="<?= ($mapel_table !== '' && $has_kelas) ? 'col-md-2' : 'col-md-3' ?>">
                    <label for="filter_guru" class="form-label">Filter Guru</label>
                    <select class="form-select" id="filter_guru" name="filter_guru">
                        <option value="">Semua Guru</option>
                        <?php foreach($guru_options as $guru): ?>
                        <option value="<?= htmlspecialchars($guru['id_guru']) ?>" <?= $filter_guru === (string)$guru['id_guru'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($guru['nama_guru']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="<?= ($mapel_table !== '' || $has_kelas || !empty($guru_options)) ? 'col-md-2' : 'col-md-4' ?> d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-50 me-2">
                        <i class="bi bi-search"></i> Cari
                    </button>
                    <a href="manajemen.php" class="btn btn-secondary w-50">
                        <i class="bi bi-arrow-clockwise"></i> Reset
                    </a>
                </div>
            </form>
        </div>
        
        <?php if($total_pjj > 0): ?>
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Siswa</th>
                        <th>Mata Pelajaran</th>
                        <th>Guru</th>
                        <th>Foto Mengerjakan</th>
                        <th>Foto Tugas</th>
                        <th>Tanggal Kirim</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1; while($tugas = $pjj_query->fetch_assoc()): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td>
                            <?= !empty($tugas['nama_siswa']) ? $tugas['nama_siswa'] : $tugas['id_siswa'] ?>
                        </td>
                        <td>
                            <span class="badge-mapel"><?= !empty($tugas['nama_mapel']) ? $tugas['nama_mapel'] : $tugas['id_mapel'] ?></span>
                        </td>
                        <td>
                            <?= !empty($tugas['nama_guru']) ? $tugas['nama_guru'] : $tugas['id_guru'] ?>
                        </td>
                        <td>
                            <?php if(!empty($tugas['foto_mengerjakan'])): ?>
                            <img src="../../uploads/pjj/<?= $tugas['foto_mengerjakan'] ?>" class="foto-preview" data-bs-toggle="modal" data-bs-target="#fotoModal" data-src="../../uploads/pjj/<?= $tugas['foto_mengerjakan'] ?>" alt="Foto Mengerjakan">
                            <?php else: ?>
                            <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if(!empty($tugas['file_tugas'])): ?>
                            <img src="../../uploads/pjj/<?= $tugas['file_tugas'] ?>" class="foto-preview" data-bs-toggle="modal" data-bs-target="#fotoModal" data-src="../../uploads/pjj/<?= $tugas['file_tugas'] ?>" alt="Foto Tugas">
                            <?php else: ?>
                            <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td><?= date('d/m/Y H:i', strtotime($tugas['created_at'])) ?></td>
                        <td>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Yakin ingin menghapus data ini?')">
                                <input type="hidden" name="delete_id" value="<?= $tugas['id'] ?>">
                                <button type="submit" class="btn-delete">
                                    <i class="bi bi-trash"></i> Hapus
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if($total_pages > 1): ?>
        <?php
        $pagination_start = max(1, min($page - 2, $total_pages - 4));
        $pagination_end = min($total_pages, $pagination_start + 4);
        ?>
        <nav aria-label="Page navigation" class="mt-4">
            <ul class="pagination justify-content-center">
                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $page-1 ?><?= $pagination_params !== '' ? '&' . htmlspecialchars($pagination_params, ENT_QUOTES, 'UTF-8') : '' ?>" aria-label="Previous">
                        <span aria-hidden="true">&laquo;</span>
                    </a>
                </li>
                <?php for($i = $pagination_start; $i <= $pagination_end; $i++): ?>
                <li class="page-item <?= ($page == $i) ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?><?= $pagination_params !== '' ? '&' . htmlspecialchars($pagination_params, ENT_QUOTES, 'UTF-8') : '' ?>"><?= $i ?></a>
                </li>
                <?php endfor; ?>
                <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $page+1 ?><?= $pagination_params !== '' ? '&' . htmlspecialchars($pagination_params, ENT_QUOTES, 'UTF-8') : '' ?>" aria-label="Next">
                        <span aria-hidden="true">&raquo;</span>
                    </a>
                </li>
            </ul>
            <div class="text-center text-muted">
                Menampilkan <?= $start+1 ?>-<?= min($start+$limit, $total_data) ?> dari <?= $total_data ?> data
            </div>
        </nav>
        <?php endif; ?>
        <?php else: ?>
        <div class="text-center py-5">
            <i class="bi bi-inbox fs-1 text-muted"></i>
            <p class="mt-3 text-muted">Belum ada tugas yang dikirimkan</p>
        </div>
        <?php endif; // Tutup if($total_pjj > 0) ?>
        <?php endif; // Tutup if(!$table_exists) else ?>
    </div>

    <!-- Modal Optimasi / Resize Foto PJJ -->
    <div class="modal fade" id="resizePjjModal" tabindex="-1" aria-labelledby="resizePjjModalLabel" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="resizePjjModalLabel">
                        <i class="bi bi-aspect-ratio me-2"></i>Optimasi &amp; Resize Foto PJJ
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" id="btnCloseResizePjj" aria-label="Tutup"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="small text-muted mb-3">
                        Memperkecil foto di <code>uploads/pjj/</code> menjadi maksimal <strong>1280 &times; 1280 px</strong> (agar tulisan tugas tetap terbaca jelas) dan mengompresi ukurannya <strong>tanpa mengubah nama file maupun database</strong>.
                    </p>

                    <div id="pjjScanLoading" class="text-center py-3">
                        <div class="spinner-border text-primary spinner-border-sm me-2" role="status"></div>
                        <span class="text-muted">Memindai folder foto PJJ...</span>
                    </div>

                    <div id="pjjScanSummary" class="d-none">
                        <div class="row g-2 text-center mb-3">
                            <div class="col-4">
                                <div class="p-2 rounded-3 bg-light border">
                                    <div class="small text-muted">Total Foto</div>
                                    <div class="fw-bold fs-5" id="pjjTotalFiles">0</div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="p-2 rounded-3 bg-warning bg-opacity-10 border border-warning-subtle">
                                    <div class="small text-muted">Perlu Resize</div>
                                    <div class="fw-bold fs-5 text-warning-emphasis" id="pjjNeedResize">0</div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="p-2 rounded-3 bg-info bg-opacity-10 border border-info-subtle">
                                    <div class="small text-muted">Ukuran Awal</div>
                                    <div class="fw-bold fs-6 text-info-emphasis" id="pjjTotalSize">0 MB</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="pjjProgressWrap" class="d-none mt-3">
                        <div class="d-flex justify-content-between small fw-semibold mb-1">
                            <span id="pjjProgressLabel">Memproses...</span>
                            <span id="pjjProgressPct">0%</span>
                        </div>
                        <div class="progress rounded-pill" style="height: 12px;">
                            <div id="pjjProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width: 0%"></div>
                        </div>
                        <div class="small text-muted mt-2 d-flex flex-wrap gap-3">
                            <span>Di-resize: <strong class="text-success" id="pjjCountResized">0</strong></span>
                            <span>Dilewati: <strong id="pjjCountSkipped">0</strong></span>
                            <span>Gagal: <strong class="text-danger" id="pjjCountFailed">0</strong></span>
                            <span>Hemat: <strong class="text-primary" id="pjjSavedMb">0 MB</strong></span>
                        </div>
                    </div>

                    <div id="pjjResultAlert" class="alert d-none mt-3 mb-0 rounded-3 small"></div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal" id="btnCancelResizePjj">Tutup</button>
                    <button type="button" class="btn btn-success rounded-pill px-4 fw-semibold d-none" id="btnStartResizePjj">
                        <i class="bi bi-play-fill me-1"></i>Mulai Resize Massal
                    </button>
                    <button type="button" class="btn btn-primary rounded-pill px-4 fw-semibold d-none" id="btnReloadResizePjj" onclick="window.location.reload()">
                        <i class="bi bi-arrow-clockwise me-1"></i>Muat Ulang Halaman
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal untuk melihat foto full size -->
    <div class="modal fade" id="fotoModal" tabindex="-1" aria-labelledby="fotoModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-fullsize">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="fotoModalLabel">Lihat Foto</h5>
                    <button type="button" class="btn-close bg-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center">
                    <img src="" id="modalImage" alt="Foto Full Size" style="max-width:100%;height:auto;">
                </div>
            </div>
        </div>
    </div>

    <?php if ($is_guru_view): ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <?php if (isset($conn) && $conn instanceof mysqli) { $conn->close(); } ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Script untuk menampilkan foto di modal
        const fotoModal = document.getElementById('fotoModal');
        fotoModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const src = button.getAttribute('data-src');
            const modalImage = document.getElementById('modalImage');
            modalImage.src = src;
        });

        // Batch Resize Foto PJJ (uploads/pjj/) tanpa mengubah nama file
        (function initPjjBatchResize() {
            const modalEl = document.getElementById('resizePjjModal');
            if (!modalEl) return;

            const scanLoading = document.getElementById('pjjScanLoading');
            const scanSummary = document.getElementById('pjjScanSummary');
            const progressWrap = document.getElementById('pjjProgressWrap');
            const resultAlert = document.getElementById('pjjResultAlert');
            const btnStart = document.getElementById('btnStartResizePjj');
            const btnReload = document.getElementById('btnReloadResizePjj');
            const btnCancel = document.getElementById('btnCancelResizePjj');
            const btnClose = document.getElementById('btnCloseResizePjj');

            let filesToResize = [];
            let isRunning = false;
            const fmtMb = (bytes) => (bytes / (1024 * 1024)).toFixed(2) + ' MB';

            modalEl.addEventListener('show.bs.modal', async () => {
                if (isRunning) return;
                filesToResize = [];
                scanLoading.classList.remove('d-none');
                scanSummary.classList.add('d-none');
                progressWrap.classList.add('d-none');
                resultAlert.className = 'alert d-none mt-3 mb-0 rounded-3 small';
                btnStart.classList.add('d-none');
                btnReload.classList.add('d-none');

                try {
                    const resp = await fetch('manajemen.php?ajax_resize_pjj=1&action=scan');
                    const data = await resp.json();
                    scanLoading.classList.add('d-none');
                    if (!data.ok) {
                        resultAlert.className = 'alert alert-danger mt-2 mb-0 rounded-3 small';
                        resultAlert.textContent = data.error || 'Gagal memindai folder foto PJJ.';
                        return;
                    }
                    filesToResize = Array.isArray(data.files) ? data.files : [];
                    document.getElementById('pjjTotalFiles').textContent = data.total_files ?? 0;
                    document.getElementById('pjjNeedResize').textContent = data.need_resize ?? 0;
                    document.getElementById('pjjTotalSize').textContent = fmtMb(data.total_bytes || 0);
                    scanSummary.classList.remove('d-none');

                    if (filesToResize.length > 0) {
                        btnStart.classList.remove('d-none');
                    } else {
                        resultAlert.className = 'alert alert-success mt-2 mb-0 rounded-3 small';
                        resultAlert.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>Semua foto PJJ sudah optimal (&le; 1280&times;1280 px dan &le; 300 KB).';
                    }
                } catch (err) {
                    scanLoading.classList.add('d-none');
                    resultAlert.className = 'alert alert-danger mt-2 mb-0 rounded-3 small';
                    resultAlert.textContent = 'Terjadi kesalahan jaringan saat memindai folder foto PJJ.';
                }
            });

            btnStart.addEventListener('click', async () => {
                if (isRunning || filesToResize.length === 0) return;
                isRunning = true;
                btnStart.classList.add('d-none');
                btnCancel.disabled = true;
                btnClose.disabled = true;
                progressWrap.classList.remove('d-none');
                resultAlert.className = 'alert d-none mt-3 mb-0 rounded-3 small';

                const total = filesToResize.length;
                const batchSize = 10;
                let done = 0;
                let sumResized = 0;
                let sumSkipped = 0;
                let sumFailed = 0;
                let sumBytesBefore = 0;
                let sumBytesAfter = 0;

                const bar = document.getElementById('pjjProgressBar');
                const pctEl = document.getElementById('pjjProgressPct');
                const lblEl = document.getElementById('pjjProgressLabel');

                try {
                    for (let i = 0; i < total; i += batchSize) {
                        const chunk = filesToResize.slice(i, i + batchSize);
                        lblEl.textContent = `Memproses ${Math.min(i + chunk.length, total)} dari ${total} foto...`;

                        const resp = await fetch('manajemen.php?ajax_resize_pjj=1&action=batch', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ files: chunk })
                        });
                        const res = await resp.json();
                        if (!res.ok) {
                            throw new Error(res.error || 'Gagal memproses batch.');
                        }

                        done += chunk.length;
                        sumResized += res.resized || 0;
                        sumSkipped += res.skipped || 0;
                        sumFailed += res.failed || 0;
                        sumBytesBefore += res.bytes_before || 0;
                        sumBytesAfter += res.bytes_after || 0;

                        const pct = Math.min(100, Math.round((done / total) * 100));
                        bar.style.width = pct + '%';
                        pctEl.textContent = pct + '%';
                        document.getElementById('pjjCountResized').textContent = sumResized;
                        document.getElementById('pjjCountSkipped').textContent = sumSkipped;
                        document.getElementById('pjjCountFailed').textContent = sumFailed;
                        document.getElementById('pjjSavedMb').textContent = fmtMb(Math.max(0, sumBytesBefore - sumBytesAfter));
                    }

                    bar.classList.remove('progress-bar-animated');
                    lblEl.textContent = 'Selesai!';
                    const savedMb = fmtMb(Math.max(0, sumBytesBefore - sumBytesAfter));
                    resultAlert.className = 'alert alert-success mt-3 mb-0 rounded-3 small';
                    resultAlert.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i><strong>Optimasi selesai!</strong> ${sumResized} foto PJJ berhasil di-resize tanpa mengubah nama file (hemat <strong>${savedMb}</strong>).`;
                    btnReload.classList.remove('d-none');
                } catch (err) {
                    bar.classList.remove('progress-bar-animated');
                    bar.classList.add('bg-danger');
                    resultAlert.className = 'alert alert-danger mt-3 mb-0 rounded-3 small';
                    resultAlert.textContent = 'Proses terhenti: ' + err.message;
                } finally {
                    isRunning = false;
                    btnCancel.disabled = false;
                    btnClose.disabled = false;
                }
            });
        })();
    </script>
</body>
</html>
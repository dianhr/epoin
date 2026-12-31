<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'])) {
    header("Location: ../login.php");
    exit;
}

$id_guru = $_SESSION['id_guru'];
$currentPage = basename($_SERVER['SCRIPT_NAME']);

// Periksa apakah guru mengajar PJOK
$is_pjok_guru = false;
$pjok_check = $conn->prepare("SELECT 1 FROM guru_mapel gm 
    JOIN mapel m ON gm.id_mapel = m.id_mapel 
    WHERE gm.id_guru = ? AND (
        LOWER(m.nama_mapel) LIKE '%pjok%' OR
        LOWER(m.nama_mapel) LIKE '%jasmani%' OR
        LOWER(m.nama_mapel) LIKE '%olahraga%'
    ) LIMIT 1");

if ($pjok_check) {
    $pjok_check->bind_param('i', $id_guru);
    $pjok_check->execute();
    $pjok_check->store_result();
    $is_pjok_guru = $pjok_check->num_rows > 0;
    $pjok_check->close();
}

if (!$is_pjok_guru) {
    header("Location: index.php");
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'search_siswa') {
    header('Content-Type: application/json; charset=utf-8');
    $keyword = trim($_GET['q'] ?? '');
    if (mb_strlen($keyword) < 2) {
        echo json_encode([]);
        exit;
    }

    $gender_column_check = $conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'jenis_kelamin'");
    $gender_select = ($gender_column_check && $gender_column_check->num_rows > 0) ? 's.jenis_kelamin' : "'' AS jenis_kelamin";
    $stmt_search = $conn->prepare("SELECT s.id_siswa, s.nama_siswa, {$gender_select}, k.nama_kelas
        FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE s.nama_siswa LIKE ? ORDER BY s.nama_siswa LIMIT 15");
    if (!$stmt_search) {
        echo json_encode(['error' => 'Query pencarian gagal']);
        exit;
    }
    $search_value = '%' . $keyword . '%';
    $stmt_search->bind_param('s', $search_value);
    $stmt_search->execute();
    $search_result = $stmt_search->get_result();
    $search_rows = [];
    while ($row = $search_result->fetch_assoc()) {
        $search_rows[] = $row;
    }
    $stmt_search->close();
    echo json_encode($search_rows, JSON_UNESCAPED_UNICODE);
    exit;
}

include __DIR__ . '/setup_fisik_siswa_table.php';
require_once __DIR__ . '/../includes/fisik_riwayat_helper.php';
fisik_riwayat_ensure_table($conn);

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_fisik'])) {
    $id_siswa = (int)($_POST['id_siswa'] ?? 0);
    $tempat_lahir = trim($_POST['tempat_lahir'] ?? '');
    $tanggal_lahir = $_POST['tanggal_lahir'] ?? '';
    $umur = (int)($_POST['umur'] ?? 0);
    $tinggi_badan = (float)($_POST['tinggi_badan'] ?? 0);
    $berat_badan = (float)($_POST['berat_badan'] ?? 0);
    $keterangan = trim($_POST['keterangan'] ?? '');

    if ($id_siswa > 0 && $tinggi_badan > 0 && $berat_badan > 0) {
        $imt = round($berat_badan / (($tinggi_badan / 100) ** 2), 2);
        if ($imt < 18.5) {
            $kategori_imt = 'Berat badan kurang';
        } elseif ($imt < 25) {
            $kategori_imt = 'Normal';
        } elseif ($imt < 30) {
            $kategori_imt = 'Berat badan berlebih';
        } else {
            $kategori_imt = 'Obesitas';
        }

        $tanggal_lahir = $tanggal_lahir !== '' ? $tanggal_lahir : null;
        $stmt_fisik = $conn->prepare("INSERT INTO fisik_siswa
            (id_siswa, id_guru, tempat_lahir, tanggal_lahir, umur, tinggi_badan, berat_badan, imt, kategori_imt, keterangan)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
            id_guru = VALUES(id_guru), tempat_lahir = VALUES(tempat_lahir),
            tanggal_lahir = VALUES(tanggal_lahir), umur = VALUES(umur),
            tinggi_badan = VALUES(tinggi_badan), berat_badan = VALUES(berat_badan),
            imt = VALUES(imt), kategori_imt = VALUES(kategori_imt), keterangan = VALUES(keterangan)");

        if ($stmt_fisik) {
            $stmt_fisik->bind_param('iissidddss', $id_siswa, $id_guru, $tempat_lahir, $tanggal_lahir, $umur, $tinggi_badan, $berat_badan, $imt, $kategori_imt, $keterangan);
            $exec_ok = $stmt_fisik->execute();
            $message = $exec_ok ? 'Data fisik siswa berhasil disimpan.' : 'Data fisik gagal disimpan: ' . $stmt_fisik->error;
            $message_type = $exec_ok ? 'success' : 'danger';
            $stmt_fisik->close();
            if ($exec_ok) {
                fisik_riwayat_save_snapshot($conn, $id_siswa, $tinggi_badan, $berat_badan, $imt, $kategori_imt, $keterangan, $id_guru);
            }
        } else {
            $message = 'Query data fisik gagal diproses: ' . $conn->error;
            $message_type = 'danger';
        }
    } else {
        $message = 'Pilih siswa serta isi tinggi dan berat badan dengan benar.';
        $message_type = 'warning';
    }
}

$siswa_list = [];
$gender_column_exists = false;
$gender_column_check = $conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'jenis_kelamin'");
if ($gender_column_check) {
    $gender_column_exists = $gender_column_check->num_rows > 0;
}
$gender_select = $gender_column_exists ? 's.jenis_kelamin' : "'' AS jenis_kelamin";
$siswa_query = $conn->query("SELECT s.id_siswa, s.nama_siswa, {$gender_select}, k.nama_kelas
    FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas ORDER BY s.nama_siswa");
if ($siswa_query) {
    while ($row = $siswa_query->fetch_assoc()) {
        $siswa_list[] = $row;
    }
} else {
    error_log('Gagal mengambil daftar siswa untuk keterangan fisik: ' . $conn->error);
}

$fisik_list = [];
$fisik_limit_options = [10, 50, 100];
$fisik_limit = (int)($_GET['fisik_limit'] ?? 10);
if (!in_array($fisik_limit, $fisik_limit_options, true)) {
    $fisik_limit = 10;
}
$fisik_page = max(1, (int)($_GET['fisik_page'] ?? 1));
$fisik_kelas = (int)($_GET['fisik_kelas'] ?? 0);
$fisik_kelas_list = [];
$kelas_filter_query = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas");
if ($kelas_filter_query) {
    while ($kelas_row = $kelas_filter_query->fetch_assoc()) {
        $fisik_kelas_list[] = $kelas_row;
    }
}
$fisik_total = 0;
$kelas_where = $fisik_kelas > 0 ? " WHERE s.id_kelas = {$fisik_kelas}" : '';
$fisik_count_query = $conn->query("SELECT COUNT(*) AS total FROM tb_siswa s{$kelas_where}");
if ($fisik_count_query && $count_row = $fisik_count_query->fetch_assoc()) {
    $fisik_total = (int)$count_row['total'];
}
$fisik_total_pages = max(1, (int)ceil($fisik_total / $fisik_limit));
$fisik_page = min($fisik_page, $fisik_total_pages);
$fisik_offset = ($fisik_page - 1) * $fisik_limit;
$fisik_page_numbers = [1];
if ($fisik_total_pages > 2) {
    $middle_start = max(2, min($fisik_page - 1, $fisik_total_pages - 3));
    $middle_end = min($fisik_total_pages - 1, $middle_start + 2);
    for ($page_number = $middle_start; $page_number <= $middle_end; $page_number++) {
        $fisik_page_numbers[] = $page_number;
    }
}
if ($fisik_total_pages > 1) {
    $fisik_page_numbers[] = $fisik_total_pages;
}
$fisik_page_numbers = array_values(array_unique($fisik_page_numbers));
sort($fisik_page_numbers);

function hitungNilaiKebugaran(string $kategori, array $data, string $jenis_kelamin): ?int
{
    if ($kategori === 'lari_sprint') {
        $nilai = $data['lari_sprint_detik'];
        if ($nilai === null) {
            return null;
        }
        $nilai = (float)$nilai;
        if ($jenis_kelamin === 'L') {
            return $nilai <= 7.2 ? 5 : ($nilai <= 8.3 ? 4 : ($nilai <= 9.6 ? 3 : ($nilai <= 11 ? 2 : 1)));
        }
        if ($jenis_kelamin === 'P') {
            return $nilai <= 8.4 ? 5 : ($nilai <= 9.8 ? 4 : ($nilai <= 11.4 ? 3 : ($nilai <= 13.4 ? 2 : 1)));
        }
    }

    if ($kategori === 'pull_up') {
        $field = $jenis_kelamin === 'L' ? 'pull_up_putra_kali' : 'gantung_siku_putri_kali';
        if (!isset($data[$field]) || $data[$field] === null) {
            return null;
        }
        $nilai = (int)$data[$field];
        if ($jenis_kelamin === 'L') {
            return $nilai > 19 ? 5 : ($nilai >= 14 ? 4 : ($nilai >= 9 ? 3 : ($nilai >= 5 ? 2 : 1)));
        }
        if ($jenis_kelamin === 'P') {
            return $nilai > 41 ? 5 : ($nilai >= 22 ? 4 : ($nilai >= 10 ? 3 : ($nilai >= 3 ? 2 : 1)));
        }
    }

    $field_by_category = [
        'situp' => 'situp_kali',
        'vertical_jump' => 'vertical_jump_cm'
    ];
    if (isset($field_by_category[$kategori])) {
        $field = $field_by_category[$kategori];
        if (!isset($data[$field]) || $data[$field] === null) {
            return null;
        }
        $nilai = (int)$data[$field];
        if ($kategori === 'situp' && $jenis_kelamin === 'L') {
            return $nilai > 41 ? 5 : ($nilai >= 30 ? 4 : ($nilai >= 21 ? 3 : ($nilai >= 10 ? 2 : 1)));
        }
        if ($kategori === 'situp' && $jenis_kelamin === 'P') {
            return $nilai > 28 ? 5 : ($nilai >= 20 ? 4 : ($nilai >= 10 ? 3 : ($nilai >= 3 ? 2 : 1)));
        }
        if ($kategori === 'vertical_jump' && $jenis_kelamin === 'L') {
            return $nilai > 73 ? 5 : ($nilai >= 60 ? 4 : ($nilai >= 50 ? 3 : ($nilai >= 39 ? 2 : 1)));
        }
        if ($kategori === 'vertical_jump' && $jenis_kelamin === 'P') {
            return $nilai > 50 ? 5 : ($nilai >= 39 ? 4 : ($nilai >= 31 ? 3 : ($nilai >= 23 ? 2 : 1)));
        }
    }

    if ($kategori === 'lari_jarak') {
        $field = $jenis_kelamin === 'L' ? 'lari_1200m_detik' : 'lari_1000m_detik';
        if (!isset($data[$field]) || $data[$field] === null) {
            return null;
        }
        $nilai = (float)$data[$field];
        if ($jenis_kelamin === 'L') {
            return $nilai <= 3.14 ? 5 : ($nilai <= 3.25 ? 4 : ($nilai <= 5.12 ? 3 : ($nilai <= 6.33 ? 2 : 1)));
        }
        if ($jenis_kelamin === 'P') {
            return $nilai <= 3.52 ? 5 : ($nilai <= 4.56 ? 4 : ($nilai <= 5.58 ? 3 : ($nilai <= 7.23 ? 2 : 1)));
        }
    }

    return null;
}

$kebugaran_by_siswa = [];
$kebugaran_query = $conn->query("SELECT id_siswa, kategori_cek, jenis_kelamin,
    lari_sprint_detik, pull_up_putra_kali, gantung_siku_putri_kali, situp_kali,
    vertical_jump_cm, lari_1200m_detik, lari_1000m_detik
    FROM cek_fisik_siswa");
if ($kebugaran_query) {
    while ($kebugaran = $kebugaran_query->fetch_assoc()) {
        $jenis_kelamin_kebugaran = $kebugaran['jenis_kelamin'] ?? '';
        $nilai_item = hitungNilaiKebugaran($kebugaran['kategori_cek'], $kebugaran, $jenis_kelamin_kebugaran);
        if ($nilai_item !== null) {
            $kebugaran_by_siswa[$kebugaran['id_siswa']][] = $nilai_item;
        }
    }
}
$kebugaran_stats = [
    'Sangat baik' => 0,
    'Baik' => 0,
    'Sedang' => 0,
    'Kurang' => 0,
    'Kurang sekali' => 0
];
foreach ($kebugaran_by_siswa as $nilai_item_kebugaran) {
    if (count($nilai_item_kebugaran) !== 5) {
        continue;
    }
    $total_kebugaran_siswa = array_sum($nilai_item_kebugaran);
    if ($total_kebugaran_siswa >= 22) {
        $kebugaran_stats['Sangat baik']++;
    } elseif ($total_kebugaran_siswa >= 18) {
        $kebugaran_stats['Baik']++;
    } elseif ($total_kebugaran_siswa >= 14) {
        $kebugaran_stats['Sedang']++;
    } elseif ($total_kebugaran_siswa >= 10) {
        $kebugaran_stats['Kurang']++;
    } else {
        $kebugaran_stats['Kurang sekali']++;
    }
}
$kebugaran_lengkap = array_sum($kebugaran_stats);
$fisik_query = $conn->query("SELECT 
    f.id_fisik, s.id_siswa, s.nama_siswa, {$gender_select}, k.nama_kelas,
    f.tempat_lahir, f.tanggal_lahir, f.umur, f.tinggi_badan, f.berat_badan,
    f.imt, f.kategori_imt, f.keterangan, f.tanggal_input,
    MAX(CASE WHEN cf.kategori_cek = 'lari_sprint' THEN cf.lari_sprint_detik END) as lari_sprint_detik,
    MAX(CASE WHEN cf.kategori_cek = 'pull_up' THEN cf.pull_up_putra_kali END) as pull_up_putra_kali,
    MAX(CASE WHEN cf.kategori_cek = 'pull_up' THEN cf.gantung_siku_putri_kali END) as gantung_siku_putri_kali,
    MAX(CASE WHEN cf.kategori_cek = 'situp' THEN cf.situp_kali END) as situp_kali,
    MAX(CASE WHEN cf.kategori_cek = 'vertical_jump' THEN cf.vertical_jump_cm END) as vertical_jump_cm,
    MAX(CASE WHEN cf.kategori_cek = 'lari_jarak' THEN cf.lari_1200m_detik END) as lari_1200m_detik,
    MAX(CASE WHEN cf.kategori_cek = 'lari_jarak' THEN cf.lari_1000m_detik END) as lari_1000m_detik
    FROM tb_siswa s
    LEFT JOIN fisik_siswa f ON f.id_siswa = s.id_siswa
    LEFT JOIN cek_fisik_siswa cf ON cf.id_siswa = s.id_siswa
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    {$kelas_where}
    GROUP BY s.id_siswa, s.nama_siswa, k.nama_kelas, f.id_fisik, f.tempat_lahir, f.tanggal_lahir, f.umur, f.tinggi_badan, f.berat_badan, f.imt, f.kategori_imt, f.keterangan, f.tanggal_input
    ORDER BY k.nama_kelas, s.nama_siswa
    LIMIT {$fisik_limit} OFFSET {$fisik_offset}");
if ($fisik_query) {
    while ($row = $fisik_query->fetch_assoc()) {
        $fisik_list[] = $row;
    }
} else {
    error_log('Gagal mengambil rekap fisik siswa: ' . $conn->error);
}

// Ambil data guru
$query_guru = "SELECT nama_guru FROM guru WHERE id_guru = ?";
$stmt_guru = $conn->prepare($query_guru);
$stmt_guru->bind_param("i", $id_guru);
$stmt_guru->execute();
$result_guru = $stmt_guru->get_result();
$guru_data = $result_guru->fetch_assoc();
$stmt_guru->close();

// Statistik cek fisik
$stats = ['total_siswa' => 0, 'sudah_cek' => 0, 'belum_cek' => 0];

// Total siswa
$total_res = $conn->query("SELECT COUNT(*) as total FROM tb_siswa");
if ($total_res && $row = $total_res->fetch_assoc()) {
    $stats['total_siswa'] = (int)$row['total'];
}

// Hitung siswa yang sudah isi data fisik (baik oleh guru maupun siswa sendiri) atau sudah cek kebugaran
$sudah_cek_res = $conn->query("SELECT COUNT(DISTINCT id_siswa) as total FROM (
    SELECT id_siswa FROM fisik_siswa UNION SELECT id_siswa FROM cek_fisik_siswa
) AS all_checked");
if ($sudah_cek_res && $row = $sudah_cek_res->fetch_assoc()) {
    $stats['sudah_cek'] = (int)$row['total'];
}
$stats['belum_cek'] = $stats['total_siswa'] - $stats['sudah_cek'];

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cek Fisik Siswa - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        .stats-shell {
            max-width: 1100px;
            margin: 0 auto 1.5rem auto;
        }
        .stat-card {
            border: 0;
            border-radius: 18px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
            border: 1px solid rgba(148, 163, 184, 0.18);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            min-height: 170px;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 28px rgba(15, 23, 42, 0.12);
        }
        .stat-card .card-body {
            padding: 1.2rem 1.1rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            height: 100%;
        }
        .stat-card .card-title {
            font-size: 0.9rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            margin-bottom: 0.5rem;
        }
        .stat-card h2 {
            font-size: clamp(1.8rem, 2.2vw, 2.4rem);
            font-weight: 800;
            margin: 0.2rem 0;
            line-height: 1.1;
        }
        .stat-card .small-label {
            font-size: 0.82rem;
            opacity: 0.9;
        }
        .stat-card .icon-box {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255,255,255,0.12);
            font-size: 1.2rem;
        }
        .cek-fisik-menu {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }
        .cek-fisik-item {
            padding: 1.5rem;
            border-radius: 16px;
            border: 2px solid rgba(148, 163, 184, 0.2);
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            color: inherit;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 0.8rem;
        }
        .cek-fisik-item:hover {
            border-color: #0d6efd;
            background: rgba(13, 110, 253, 0.05);
            transform: translateY(-2px);
            text-decoration: none;
        }
        .cek-fisik-item i {
            font-size: 2.5rem;
            color: #0d6efd;
        }
        .cek-fisik-item .title {
            font-weight: 700;
            font-size: 1rem;
        }
        .cek-fisik-item .desc {
            font-size: 0.85rem;
            color: #64748b;
        }
        .student-search-results {
            position: absolute;
            z-index: 10;
            width: 100%;
            max-height: 220px;
            overflow-y: auto;
            background: #fff;
            border: 1px solid #ced4da;
            border-radius: 0 0 .375rem .375rem;
            box-shadow: 0 .25rem .75rem rgba(0, 0, 0, .12);
        }
        .student-search-item {
            display: block;
            width: 100%;
            padding: .6rem .75rem;
            border: 0;
            background: #fff;
            text-align: left;
        }
        .student-search-item:hover,
        .student-search-item:focus {
            background: #f0f6ff;
            outline: 0;
        }
        .imt-badge {
            min-width: 115px;
            display: inline-block;
            text-align: center;
        }
        .fitness-stat-card {
            border: 0;
            border-left: 5px solid;
            min-height: 132px;
        }
        .fitness-stat-card .stat-number {
            font-size: 1.8rem;
            font-weight: 800;
            line-height: 1;
        }
        .fitness-stat-card .progress {
            height: 7px;
        }
        .progress-bar.bg-orange {
            background-color: #fd7e14;
        }
        .container-fb > .flex-grow-1 {
            min-width: 0;
        }
        .card-header {
            gap: .5rem;
            flex-wrap: wrap;
        }
        @media (max-width: 576px) {
            .container-fb {
                margin-top: 8px;
                padding: 0 8px;
            }
            .container-fb > .flex-grow-1 > .p-3 {
                padding: .75rem !important;
            }
            .welcome-text {
                font-size: 14px;
            }
            .card-body {
                padding: .85rem;
            }
            .stats-shell {
                margin-bottom: 1rem;
            }
            .fitness-stat-card {
                min-height: 110px;
            }
            .table-responsive {
                font-size: .8rem;
            }
            .table-responsive th,
            .table-responsive td {
                white-space: nowrap;
            }
            .pagination {
                flex-wrap: wrap;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-running me-2"></i>
                Cek Fisik Siswa - PJOK
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column">
            <div class="p-3">
                <h3 class="mb-4"><i class="fas fa-running me-2"></i>Cek Fisik Siswa</h3>

                <!-- Stats Grid -->
                <div class="row g-3 mb-4 stats-shell">
                    <div class="col-md-4 d-flex">
                        <div class="card stat-card text-white bg-info flex-fill">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <h5 class="card-title"><i class="fas fa-users me-2"></i>Total Siswa</h5>
                                        <h2><?= $stats['total_siswa'] ?></h2>
                                    </div>
                                    <div class="icon-box">
                                        <i class="fas fa-people-group"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 d-flex">
                        <div class="card stat-card text-white bg-success flex-fill">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <h5 class="card-title"><i class="fas fa-check-circle me-2"></i>Sudah Cek</h5>
                                        <h2><?= $stats['sudah_cek'] ?></h2>
                                    </div>
                                    <div class="icon-box">
                                        <i class="fas fa-check"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 d-flex">
                        <div class="card stat-card text-white bg-warning flex-fill">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <h5 class="card-title"><i class="fas fa-hourglass-end me-2"></i>Belum Cek</h5>
                                        <h2><?= $stats['belum_cek'] ?></h2>
                                    </div>
                                    <div class="icon-box">
                                        <i class="fas fa-clock"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header bg-light d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-chart-column me-2"></i>Grafik Kategori Hasil Kebugaran</h5>
                        <small class="text-muted"><?= $kebugaran_lengkap ?> siswa lengkap</small>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <?php
                            $kebugaran_styles = [
                                'Sangat baik' => ['border' => '#198754', 'bar' => 'bg-success'],
                                'Baik' => ['border' => '#0d6efd', 'bar' => 'bg-primary'],
                                'Sedang' => ['border' => '#ffc107', 'bar' => 'bg-warning'],
                                'Kurang' => ['border' => '#fd7e14', 'bar' => 'bg-orange'],
                                'Kurang sekali' => ['border' => '#dc3545', 'bar' => 'bg-danger']
                            ];
                            foreach ($kebugaran_stats as $kategori_stat => $jumlah_stat):
                                $persentase_stat = $kebugaran_lengkap > 0 ? round(($jumlah_stat / $kebugaran_lengkap) * 100) : 0;
                            ?>
                            <div class="col-sm-6 col-lg">
                                <div class="card fitness-stat-card h-100" style="border-left-color: <?= $kebugaran_styles[$kategori_stat]['border'] ?>">
                                    <div class="card-body">
                                        <div class="small text-muted mb-1"><?= htmlspecialchars($kategori_stat) ?></div>
                                        <div class="stat-number mb-2"><?= $jumlah_stat ?></div>
                                        <div class="progress" role="progressbar" aria-label="<?= htmlspecialchars($kategori_stat) ?>" aria-valuenow="<?= $persentase_stat ?>" aria-valuemin="0" aria-valuemax="100">
                                            <div class="progress-bar <?= $kebugaran_styles[$kategori_stat]['bar'] ?>" style="width: <?= $persentase_stat ?>%"></div>
                                        </div>
                                        <small class="text-muted"><?= $persentase_stat ?>%</small>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header bg-light">
                        <h5 class="mb-0"><i class="fas fa-notes-medical me-2"></i>Keterangan Fisik Siswa</h5>
                    </div>
                    <div class="card-body">
                        <?php if ($message !== ''): ?>
                        <div class="alert alert-<?= $message_type ?> py-2"><?= htmlspecialchars($message) ?></div>
                        <?php endif; ?>
                        <form method="POST" id="formFisikSiswa">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="nama_fisik" class="form-label">Nama Siswa <span class="text-danger">*</span></label>
                                    <div class="position-relative">
                                        <input type="search" id="nama_fisik" class="form-control" placeholder="Ketik nama siswa..." autocomplete="off" required>
                                        <input type="hidden" name="id_siswa" id="id_siswa_fisik">
                                        <div id="hasilSiswaFisik" class="student-search-results d-none" role="listbox"></div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <label for="kelas_fisik" class="form-label">Kelas</label>
                                    <input type="text" id="kelas_fisik" class="form-control" readonly placeholder="Otomatis terisi">
                                </div>
                                <div class="col-md-3">
                                    <label for="gender_fisik" class="form-label">Jenis Kelamin</label>
                                    <input type="text" id="gender_fisik" class="form-control" readonly placeholder="Otomatis terisi">
                                    <input type="hidden" name="jenis_kelamin" id="jenis_kelamin_fisik">
                                </div>
                                <div class="col-md-4">
                                    <label for="tempat_lahir" class="form-label">Tempat Lahir</label>
                                    <input type="text" name="tempat_lahir" id="tempat_lahir" class="form-control" maxlength="100">
                                </div>
                                <div class="col-md-4">
                                    <label for="tanggal_lahir" class="form-label">Tanggal Lahir</label>
                                    <input type="date" name="tanggal_lahir" id="tanggal_lahir" class="form-control">
                                </div>
                                <div class="col-md-4">
                                    <label for="umur" class="form-label">Umur (tahun)</label>
                                    <input type="number" name="umur" id="umur" class="form-control" min="1" max="120" inputmode="numeric">
                                </div>
                                <div class="col-md-4">
                                    <label for="tinggi_badan" class="form-label">Tinggi Badan (cm) <span class="text-danger">*</span></label>
                                    <input type="number" name="tinggi_badan" id="tinggi_badan" class="form-control" min="50" max="250" step="0.01" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="berat_badan" class="form-label">Berat Badan (kg) <span class="text-danger">*</span></label>
                                    <input type="number" name="berat_badan" id="berat_badan" class="form-control" min="1" max="300" step="0.01" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Hasil IMT</label>
                                    <div class="pt-2"><span id="imtBadge" class="badge text-bg-secondary imt-badge">Belum dihitung</span></div>
                                    <input type="hidden" name="imt" id="imt">
                                    <input type="hidden" name="kategori_imt" id="kategori_imt">
                                </div>
                                <div class="col-12">
                                    <label for="keterangan_fisik" class="form-label">Keterangan</label>
                                    <textarea name="keterangan" id="keterangan_fisik" class="form-control" rows="2" placeholder="Catatan tambahan (opsional)"></textarea>
                                </div>
                                <div class="col-12">
                                    <button type="submit" name="simpan_fisik" class="btn btn-primary"><i class="fas fa-save me-1"></i>Simpan Keterangan Fisik</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header bg-light d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-table me-2"></i>Semua Nilai Fisik Siswa</h5>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="badge text-bg-primary"><?= $fisik_total ?> siswa</span>
                            <a href="cetak_fisik_pdf.php?fisik_kelas=<?= $fisik_kelas ?>" target="_blank" class="btn btn-danger btn-sm" title="Cetak PDF">
                                <i class="fas fa-file-pdf me-1"></i>Cetak PDF
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="row g-2 align-items-end mb-3">
                            <div class="col-sm-5 col-md-4 col-lg-3">
                                <label for="fisik_kelas" class="form-label mb-1">Filter Kelas</label>
                                <select name="fisik_kelas" id="fisik_kelas" class="form-select form-select-sm">
                                    <option value="0">Semua Kelas</option>
                                    <?php foreach ($fisik_kelas_list as $kelas_option): ?>
                                    <option value="<?= (int)$kelas_option['id_kelas'] ?>" <?= $fisik_kelas === (int)$kelas_option['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($kelas_option['nama_kelas']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-auto">
                                <input type="hidden" name="fisik_limit" value="<?= $fisik_limit ?>">
                                <input type="hidden" name="fisik_page" value="1">
                                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i>Filter</button>
                            </div>
                            <?php if ($fisik_kelas > 0): ?>
                            <div class="col-auto">
                                <a href="cek_fisik_siswa.php?fisik_limit=<?= $fisik_limit ?>&fisik_page=1" class="btn btn-outline-secondary btn-sm">Reset</a>
                            </div>
                            <?php endif; ?>
                        </form>
                        <?php if (empty($fisik_list)): ?>
                        <div class="alert alert-info mb-0">
                            <i class="fas fa-info-circle me-2"></i>Belum ada data siswa.
                        </div>
                        <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>No</th>
                                        <th>Nama Siswa</th>
                                        <th class="d-none d-md-table-cell">Kelas</th>
                                        <th>Jenis Kelamin</th>
                                        <th class="d-none d-md-table-cell">Tempat, Tanggal Lahir</th>
                                        <th class="d-none d-md-table-cell">Umur</th>
                                        <th class="d-none d-md-table-cell">Tinggi (cm)</th>
                                        <th>Berat (kg)</th>
                                        <th>IMT</th>
                                        <th>Nilai Kebugaran</th>
                                        <th class="d-none d-md-table-cell">Keterangan</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($fisik_list as $index => $fisik): ?>
                                    <?php
                                    $imt_class = 'text-bg-secondary';
                                    if (in_array($fisik['kategori_imt'], ['Normal', 'Berat badan normal'], true)) {
                                        $imt_class = 'text-bg-success';
                                    } elseif (in_array($fisik['kategori_imt'], ['Berat badan kurang', 'Berat badan berlebih'], true)) {
                                        $imt_class = 'text-bg-warning';
                                    } elseif ($fisik['kategori_imt'] === 'Obesitas') {
                                        $imt_class = 'text-bg-danger';
                                    }
                                    $nilai_item_kebugaran = $kebugaran_by_siswa[$fisik['id_siswa']] ?? [];
                                    $total_kebugaran = array_sum($nilai_item_kebugaran);
                                    $jumlah_item_kebugaran = count($nilai_item_kebugaran);
                                    $kategori_kebugaran = 'Belum lengkap';
                                    $kebugaran_class = 'text-bg-secondary';
                                    if ($jumlah_item_kebugaran === 5) {
                                        if ($total_kebugaran >= 22) {
                                            $kategori_kebugaran = 'Sangat baik';
                                            $kebugaran_class = 'text-bg-success';
                                        } elseif ($total_kebugaran >= 18) {
                                            $kategori_kebugaran = 'Baik';
                                            $kebugaran_class = 'text-bg-primary';
                                        } elseif ($total_kebugaran >= 14) {
                                            $kategori_kebugaran = 'Sedang';
                                            $kebugaran_class = 'text-bg-warning';
                                        } elseif ($total_kebugaran >= 10) {
                                            $kategori_kebugaran = 'Kurang';
                                            $kebugaran_class = 'text-bg-warning';
                                        } else {
                                            $kategori_kebugaran = 'Kurang sekali';
                                            $kebugaran_class = 'text-bg-danger';
                                        }
                                    }
                                    $tanggal_lahir_display = $fisik['tanggal_lahir'] ? date('d-m-Y', strtotime($fisik['tanggal_lahir'])) : '-';
                                    ?>
                                    <tr>
                                        <td><?= $fisik_offset + $index + 1 ?></td>
                                        <td><strong><?= htmlspecialchars($fisik['nama_siswa']) ?></strong><br><small class="d-md-none text-muted">Kelas: <?= htmlspecialchars($fisik['nama_kelas'] ?? 'Belum diatur') ?> | Umur: <?= $fisik['umur'] ? (int)$fisik['umur'] . ' th' : '-' ?> | Tinggi: <?= $fisik['tinggi_badan'] !== null ? htmlspecialchars($fisik['tinggi_badan']) : '-' ?>cm</small></td>
                                        <td class="d-none d-md-table-cell"><?= htmlspecialchars($fisik['nama_kelas'] ?? 'Belum diatur') ?></td>
                                        <td><?= $fisik['jenis_kelamin'] === 'L' ? 'Laki-laki' : ($fisik['jenis_kelamin'] === 'P' ? 'Perempuan' : '-') ?></td>
                                        <td class="d-none d-md-table-cell"><?= htmlspecialchars(trim(($fisik['tempat_lahir'] ?? '') . ($fisik['tempat_lahir'] && $fisik['tanggal_lahir'] ? ', ' : '') . $tanggal_lahir_display)) ?: '-' ?></td>
                                        <td class="d-none d-md-table-cell"><?= $fisik['umur'] ? (int)$fisik['umur'] . ' th' : '-' ?></td>
                                        <td class="d-none d-md-table-cell"><?= $fisik['tinggi_badan'] !== null ? htmlspecialchars($fisik['tinggi_badan']) : '-' ?></td>
                                        <td><?= $fisik['berat_badan'] !== null ? htmlspecialchars($fisik['berat_badan']) : '-' ?></td>
                                        <td><span class="badge <?= $imt_class ?>"><?= $fisik['imt'] !== null ? htmlspecialchars($fisik['imt']) : '-' ?></span><br><small><?= htmlspecialchars($fisik['kategori_imt'] ?? '') ?></small></td>
                                        <td><span class="badge <?= $kebugaran_class ?>"><?= $jumlah_item_kebugaran > 0 ? $total_kebugaran . '/25' : '-' ?></span><br><small><?= htmlspecialchars($kategori_kebugaran) ?></small></td>
                                        <td class="d-none d-md-table-cell"><?= nl2br(htmlspecialchars($fisik['keterangan'] ?? '-')) ?></td>
                                        <td>
                                            <div class="dropdown">
                                                <button class="btn btn-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                                    <i class="fas fa-cog"></i> Aksi
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li>
                                                        <a class="dropdown-item" href="input_cek_fisik.php?kategori=lari_sprint&id_siswa=<?= (int)$fisik['id_siswa'] ?>">
                                                            <i class="fas fa-dash text-primary"></i> Lari Sprint
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item" href="input_cek_fisik.php?kategori=pull_up&id_siswa=<?= (int)$fisik['id_siswa'] ?>">
                                                            <i class="fas fa-arrow-up text-success"></i> Pull Up/Gantung Siku
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item" href="input_cek_fisik.php?kategori=situp&id_siswa=<?= (int)$fisik['id_siswa'] ?>">
                                                            <i class="fas fa-person text-warning"></i> Sit Up
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item" href="input_cek_fisik.php?kategori=vertical_jump&id_siswa=<?= (int)$fisik['id_siswa'] ?>">
                                                            <i class="fas fa-arrow-circle-up text-info"></i> Vertical Jump
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item" href="input_cek_fisik.php?kategori=lari_jarak&id_siswa=<?= (int)$fisik['id_siswa'] ?>">
                                                            <i class="fas fa-route text-secondary"></i> Lari Jarak Jauh
                                                        </a>
                                                    </li>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li>
                                                        <a class="dropdown-item" href="rekap_cek_fisik.php?id_siswa=<?= (int)$fisik['id_siswa'] ?>">
                                                            <i class="fas fa-chart-bar text-dark"></i> Rekapitulasi
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item" href="cetak_fisik_siswa.php?id_siswa=<?= (int)$fisik['id_siswa'] ?>" target="_blank">
                                                            <i class="fas fa-file-pdf text-danger"></i> Cetak PDF
                                                        </a>
                                                    </li>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                            <form method="GET" class="d-flex align-items-center gap-2">
                                <input type="hidden" name="fisik_page" value="1">
                                <input type="hidden" name="fisik_kelas" value="<?= $fisik_kelas ?>">
                                <label for="fisik_limit" class="mb-0">Tampilkan</label>
                                <select name="fisik_limit" id="fisik_limit" class="form-select form-select-sm" style="width: 90px" onchange="this.form.submit()">
                                    <?php foreach ($fisik_limit_options as $limit_option): ?>
                                    <option value="<?= $limit_option ?>" <?= $fisik_limit === $limit_option ? 'selected' : '' ?>><?= $limit_option ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="text-muted">data per halaman</span>
                            </form>
                            <small class="text-muted">
                                Menampilkan <?= $fisik_total > 0 ? $fisik_offset + 1 : 0 ?>-<?= min($fisik_offset + $fisik_limit, $fisik_total) ?> dari <?= $fisik_total ?> siswa
                            </small>
                            <?php if ($fisik_total_pages > 1): ?>
                            <nav aria-label="Pagination nilai fisik siswa">
                                <ul class="pagination pagination-sm mb-0">
                                    <li class="page-item <?= $fisik_page <= 1 ? 'disabled' : '' ?>">
                                        <a class="page-link" href="?fisik_limit=<?= $fisik_limit ?>&fisik_kelas=<?= $fisik_kelas ?>&fisik_page=<?= max(1, $fisik_page - 1) ?>" aria-label="Sebelumnya">&laquo;</a>
                                    </li>
                                    <?php $previous_page_number = 0; ?>
                                    <?php foreach ($fisik_page_numbers as $page_number): ?>
                                    <?php if ($previous_page_number > 0 && $page_number - $previous_page_number > 1): ?>
                                    <li class="page-item disabled"><span class="page-link">...</span></li>
                                    <?php endif; ?>
                                    <li class="page-item <?= $page_number === $fisik_page ? 'active' : '' ?>">
                                        <a class="page-link" href="?fisik_limit=<?= $fisik_limit ?>&fisik_kelas=<?= $fisik_kelas ?>&fisik_page=<?= $page_number ?>"><?= $page_number ?></a>
                                    </li>
                                    <?php $previous_page_number = $page_number; ?>
                                    <?php endforeach; ?>
                                    <li class="page-item <?= $fisik_page >= $fisik_total_pages ? 'disabled' : '' ?>">
                                        <a class="page-link" href="?fisik_limit=<?= $fisik_limit ?>&fisik_kelas=<?= $fisik_kelas ?>&fisik_page=<?= min($fisik_total_pages, $fisik_page + 1) ?>" aria-label="Berikutnya">&raquo;</a>
                                    </li>
                                </ul>
                            </nav>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Menu Cek Fisik -->
                <div class="card">
                    <div class="card-header bg-light">
                        <h5 class="mb-0"><i class="fas fa-dumbbell me-2"></i>Pilih Kategori Cek Fisik</h5>
                    </div>
                    <div class="card-body">
                        <div class="cek-fisik-menu">
                            <a href="input_cek_fisik.php?kategori=lari_sprint" class="cek-fisik-item">
                                <i class="fas fa-dash"></i>
                                <div class="title">Lari Sprint</div>
                                <div class="desc">Lari Sprint 60 Meter</div>
                            </a>
                            <a href="input_cek_fisik.php?kategori=pull_up" class="cek-fisik-item">
                                <i class="fas fa-arrow-up"></i>
                                <div class="title">Pull Up / Gantung Siku</div>
                                <div class="desc">Putra & Putri</div>
                            </a>
                            <a href="input_cek_fisik.php?kategori=situp" class="cek-fisik-item">
                                <i class="fas fa-person"></i>
                                <div class="title">Sit Up</div>
                                <div class="desc">Sit Up 60 Detik</div>
                            </a>
                            <a href="input_cek_fisik.php?kategori=vertical_jump" class="cek-fisik-item">
                                <i class="fas fa-arrow-circle-up"></i>
                                <div class="title">Vertical Jump</div>
                                <div class="desc">Lompat Vertikal</div>
                            </a>
                            <a href="input_cek_fisik.php?kategori=lari_jarak" class="cek-fisik-item">
                                <i class="fas fa-route"></i>
                                <div class="title">Lari Jarak Jauh</div>
                                <div class="desc">1200m (Putra) / 1000m (Putri)</div>
                            </a>
                            <a href="rekap_cek_fisik.php" class="cek-fisik-item">
                                <i class="fas fa-chart-bar"></i>
                                <div class="title">Rekapitulasi</div>
                                <div class="desc">Lihat Hasil Cek Fisik</div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <footer class="text-center mt-3 py-3">
                <i class="fas fa-school me-2"></i>
                E-Poin - Sistem Informasi Akademik &copy; <?php echo date('Y'); ?>
            </footer>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('active');
            document.getElementById('sidebarOverlay').classList.toggle('active');
        }
        
        function closeSidebar() {
            document.getElementById('sidebar').classList.remove('active');
            document.getElementById('sidebarOverlay').classList.remove('active');
        }

        const studentNameInput = document.getElementById('nama_fisik');
        const studentIdInput = document.getElementById('id_siswa_fisik');
        const classInput = document.getElementById('kelas_fisik');
        const genderInput = document.getElementById('gender_fisik');
        const genderValueInput = document.getElementById('jenis_kelamin_fisik');
        const resultsBox = document.getElementById('hasilSiswaFisik');
        const physicalForm = document.getElementById('formFisikSiswa');
        const heightInput = document.getElementById('tinggi_badan');
        const weightInput = document.getElementById('berat_badan');
        const birthDateInput = document.getElementById('tanggal_lahir');
        const ageInput = document.getElementById('umur');
        const imtInput = document.getElementById('imt');
        const categoryInput = document.getElementById('kategori_imt');
        const imtBadge = document.getElementById('imtBadge');
        let searchRequestNumber = 0;

        function hideStudentResults() {
            resultsBox.classList.add('d-none');
            resultsBox.innerHTML = '';
        }

        async function renderStudentResults() {
            const keyword = studentNameInput.value.trim().toLowerCase();
            if (keyword.length < 2) {
                hideStudentResults();
                return;
            }

            const requestNumber = ++searchRequestNumber;
            try {
                const response = await fetch(`cek_fisik_siswa.php?action=search_siswa&q=${encodeURIComponent(keyword)}`, {
                    headers: { 'Accept': 'application/json' }
                });
                const matches = await response.json();
                if (requestNumber !== searchRequestNumber || studentNameInput.value.trim().toLowerCase() !== keyword) {
                    return;
                }
            resultsBox.innerHTML = '';
                matches.forEach((student) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'student-search-item';
                    const name = document.createElement('span');
                    name.textContent = student.nama_siswa;
                    const details = document.createElement('small');
                    details.className = 'text-muted';
                    details.textContent = ` (${student.nama_kelas || 'Kelas belum diatur'} | ${student.jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan'})`;
                    button.append(name, details);
                button.addEventListener('click', () => {
                    studentNameInput.value = student.nama_siswa;
                    studentIdInput.value = student.id_siswa;
                    classInput.value = student.nama_kelas || 'Belum diatur';
                    genderInput.value = student.jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan';
                    genderValueInput.value = student.jenis_kelamin || '';
                    hideStudentResults();
                });
                resultsBox.appendChild(button);
                });
                resultsBox.classList.toggle('d-none', matches.length === 0);
            } catch (error) {
                hideStudentResults();
            }
        }

        function updateImt() {
            const height = parseFloat(heightInput.value);
            const weight = parseFloat(weightInput.value);
            if (!height || !weight || height <= 0 || weight <= 0) {
                imtBadge.className = 'badge text-bg-secondary imt-badge';
                imtBadge.textContent = 'Belum dihitung';
                imtInput.value = '';
                categoryInput.value = '';
                return;
            }

            const imt = weight / ((height / 100) ** 2);
            let category = 'Obesitas';
            let badgeClass = 'text-bg-danger';
            if (imt < 18.5) {
                category = 'Berat badan kurang';
                badgeClass = 'text-bg-warning';
            } else if (imt < 25) {
                category = 'Normal';
                badgeClass = 'text-bg-success';
            } else if (imt < 30) {
                category = 'Berat badan berlebih';
                badgeClass = 'text-bg-warning';
            }
            imtInput.value = imt.toFixed(2);
            categoryInput.value = category;
            imtBadge.className = `badge ${badgeClass} imt-badge`;
            imtBadge.textContent = `${imt.toFixed(2)} - ${category}`;
        }

        function updateAge() {
            if (!birthDateInput.value) {
                ageInput.value = '';
                birthDateInput.setCustomValidity('');
                return;
            }

            const birthDate = new Date(`${birthDateInput.value}T00:00:00`);
            const today = new Date();
            if (birthDate > today) {
                ageInput.value = '';
                birthDateInput.setCustomValidity('Tanggal lahir tidak boleh melebihi hari ini.');
                return;
            }

            let age = today.getFullYear() - birthDate.getFullYear();
            const birthdayThisYear = new Date(today.getFullYear(), birthDate.getMonth(), birthDate.getDate());
            if (today < birthdayThisYear) {
                age--;
            }
            ageInput.value = Math.max(0, age);
            birthDateInput.setCustomValidity('');
        }

        studentNameInput.addEventListener('input', () => {
            studentIdInput.value = '';
            classInput.value = '';
            genderInput.value = '';
            genderValueInput.value = '';
            renderStudentResults();
        });
        studentNameInput.addEventListener('focus', renderStudentResults);
        birthDateInput.addEventListener('change', updateAge);
        heightInput.addEventListener('input', updateImt);
        weightInput.addEventListener('input', updateImt);
        document.addEventListener('click', (event) => {
            if (!event.target.closest('#nama_fisik') && !event.target.closest('#hasilSiswaFisik')) {
                hideStudentResults();
            }
        });
        physicalForm.addEventListener('submit', (event) => {
            if (!studentIdInput.value) {
                event.preventDefault();
                studentNameInput.setCustomValidity('Pilih siswa dari daftar autocomplete.');
                studentNameInput.reportValidity();
            } else {
                studentNameInput.setCustomValidity('');
            }
        });
    </script>
</body>
</html>
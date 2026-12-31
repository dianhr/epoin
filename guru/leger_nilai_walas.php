<?php
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/../includes/nilai_policy_helper.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'walas') {
    header("Location: ../login.php");
    exit;
}

$currentPage = basename($_SERVER['SCRIPT_NAME']);
$id_guru = $_SESSION['id_guru'];

$tahun_aktif = $conn->query("SELECT tahun_ajaran AS tahun_pelajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
$tahun_aktif_data = $tahun_aktif ? $tahun_aktif->fetch_assoc() : null;
$tahun_pelajaran = (is_array($tahun_aktif_data) && isset($tahun_aktif_data['tahun_pelajaran'])) ? $tahun_aktif_data['tahun_pelajaran'] : (date('Y') . '/' . (date('Y') + 1));
$active_tahun_pelajaran = $tahun_pelajaran;

// Ambil seluruh daftar tahun ajaran dari tb_tahun_ajaran + rentang default
$tahun_options_map = [];
$res_ta_all = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
if ($res_ta_all) {
    while ($rta = $res_ta_all->fetch_assoc()) {
        $tv = trim((string)($rta['tahun_ajaran'] ?? ''));
        if ($tv !== '') $tahun_options_map[$tv] = true;
    }
}
$tahun_sekarang = (int)date('Y');
for ($i = $tahun_sekarang + 1; $i >= $tahun_sekarang - 3; $i--) {
    $tahun_options_map[$i . '/' . ($i + 1)] = true;
}
$tahun_options_map[$active_tahun_pelajaran] = true;
$tahun_options = array_keys($tahun_options_map);
rsort($tahun_options);

$query = "SELECT g.nama_guru, g.id_kelas, k.nama_kelas 
          FROM guru g
          LEFT JOIN tb_kelas k ON k.id_kelas = g.id_kelas
          WHERE g.id_guru = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $id_guru);
$stmt->execute();
$result = $stmt->get_result();
$guru = $result->fetch_assoc();
$stmt->close();

$id_kelas = $guru['id_kelas'] ?? 0;
$nama_kelas = $guru['nama_kelas'] ?? '';

if (!$id_kelas) {
    die("<div class='alert alert-warning text-center'>Data kelas tidak ditemukan untuk akun walas ini.</div>");
}
$walas_can_edit_nilai = nilai_policy_walas_can_edit($conn, (int)$id_kelas);

$mapel_list = [];
$group_key = '';
if (preg_match('/^(XII|XI|X)[^A-Za-z]*([A-Za-z]+)/i', trim($nama_kelas), $matches)) {
    $group_key = strtoupper($matches[1]) . '-' . strtoupper($matches[2]);
}
if ($group_key !== '') {
    $stmt_mapel = $conn->prepare("
        SELECT m.id_mapel, m.nama_mapel
        FROM mapel_tingkat_jurusan mtj
        INNER JOIN mapel m ON m.id_mapel = mtj.id_mapel
        WHERE mtj.group_key = ?
        ORDER BY mtj.urutan ASC, m.nama_mapel ASC
    ");
    if ($stmt_mapel) {
        $stmt_mapel->bind_param("s", $group_key);
        if ($stmt_mapel->execute()) {
            $res_mapel = $stmt_mapel->get_result();
            while ($row = $res_mapel->fetch_assoc()) {
                $mapel_list[] = $row;
            }
        }
        $stmt_mapel->close();
    }
}

$siswa_list = [];
$res_siswa = $conn->query("SELECT id_siswa, nis, nama_siswa FROM tb_siswa WHERE id_kelas = $id_kelas ORDER BY nama_siswa");
while ($row = $res_siswa->fetch_assoc()) {
    $siswa_list[] = $row;
}

$semester_list = ['1', '2', '3', '4', '5', '6'];

// Endpoint AJAX simpan / edit / hapus nilai langsung dari sel tabel leger (khusus walas kelas ini)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_save_nilai']) && $_POST['ajax_save_nilai'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$walas_can_edit_nilai) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Akses edit nilai oleh Wali Kelas sedang dikunci oleh Kurikulum. Perubahan nilai hanya dapat dilakukan oleh Guru Pengampu atau Wakasek Kurikulum.']);
        exit;
    }
    $req_siswa = (int)($_POST['id_siswa'] ?? 0);
    $req_mapel = (int)($_POST['id_mapel'] ?? 0);
    $req_sem   = (int)($_POST['semester'] ?? 0);
    $req_tahun = trim((string)($_POST['tahun_pelajaran'] ?? ''));
    $req_raw   = isset($_POST['nilai']) && is_scalar($_POST['nilai']) ? trim((string)$_POST['nilai']) : '';

    // Validasi kepemilikan siswa di kelas walas
    $valid_siswa_ids = array_map('intval', array_column($siswa_list, 'id_siswa'));
    $valid_mapel_ids = array_map('intval', array_column($mapel_list, 'id_mapel'));

    if (!in_array($req_siswa, $valid_siswa_ids, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Siswa tidak berada di kelas perwalian Anda.']);
        exit;
    }
    if (!in_array($req_mapel, $valid_mapel_ids, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Mata pelajaran tidak valid untuk kelas ini.']);
        exit;
    }
    if ($req_sem < 1 || $req_sem > 6) {
        echo json_encode(['status' => 'error', 'message' => 'Semester harus antara 1 sampai 6.']);
        exit;
    }
    if (!in_array($req_tahun, $tahun_options, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Tahun pelajaran tidak valid.']);
        exit;
    }

    if ($req_raw === '' || $req_raw === '-') {
        $oldValLog = nilai_policy_get_current_nilai($conn, $req_siswa, $req_mapel, $req_sem, $req_tahun);
        $stDel = $conn->prepare("DELETE FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
        if (!$stDel) {
            echo json_encode(['status' => 'error', 'message' => 'Gagal menyiapkan penghapusan: ' . $conn->error]);
            exit;
        }
        $stDel->bind_param('iiis', $req_siswa, $req_mapel, $req_sem, $req_tahun);
        if (!$stDel->execute()) {
            $err = $stDel->error;
            $stDel->close();
            echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus nilai: ' . $err]);
            exit;
        }
        $stDel->close();
        nilai_policy_log_change($conn, $req_siswa, $req_mapel, $req_sem, $req_tahun, $oldValLog, null, 'guru/leger_nilai_walas.php');
        echo json_encode(['status' => 'success', 'nilai' => '', 'display' => '-', 'deleted' => true]);
        exit;
    }

    $norm = str_replace(',', '.', $req_raw);
    if (!is_numeric($norm)) {
        echo json_encode(['status' => 'error', 'message' => 'Nilai harus berupa angka 0 sampai 100.']);
        exit;
    }
    $val = round((float)$norm, 2);
    if ($val < 0 || $val > 100) {
        echo json_encode(['status' => 'error', 'message' => 'Nilai harus berada di antara 0 sampai 100.']);
        exit;
    }

    $oldValLog = nilai_policy_get_current_nilai($conn, $req_siswa, $req_mapel, $req_sem, $req_tahun);
    $stUp = $conn->prepare("
        INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)
    ");
    if (!$stUp) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyiapkan penyimpanan: ' . $conn->error]);
        exit;
    }
    $stUp->bind_param('iiisd', $req_siswa, $req_mapel, $req_sem, $req_tahun, $val);
    if (!$stUp->execute()) {
        $err = $stUp->error;
        $stUp->close();
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan nilai: ' . $err]);
        exit;
    }
    $stUp->close();
    nilai_policy_log_change($conn, $req_siswa, $req_mapel, $req_sem, $req_tahun, $oldValLog, $val, 'guru/leger_nilai_walas.php');

    $disp = (abs($val - round($val)) < 0.00001)
        ? (string)(int)round($val)
        : rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');

    echo json_encode([
        'status'  => 'success',
        'nilai'   => $val,
        'display' => $disp,
        'deleted' => false,
    ]);
    exit;
}

$tahun_filter = $_GET['tahun_pelajaran'] ?? $active_tahun_pelajaran;
$tahun_pelajaran = is_scalar($tahun_filter) ? (string)$tahun_filter : $active_tahun_pelajaran;
if (!in_array($tahun_pelajaran, $tahun_options, true)) {
    $tahun_pelajaran = $active_tahun_pelajaran;
}

$semester_filter_raw = $_GET['semester'] ?? 'all';
$semester_filter = is_scalar($semester_filter_raw) ? trim((string)$semester_filter_raw) : 'all';
if ($semester_filter !== 'all' && !in_array($semester_filter, $semester_list, true)) {
    $semester_filter = 'all';
}
$is_single_semester = ($semester_filter !== 'all');
$display_semesters  = $is_single_semester ? [$semester_filter] : $semester_list;
$semester_label     = $is_single_semester ? ('Semester ' . $semester_filter) : 'Semua Semester (S1–S6)';

$leger_data = [];
foreach ($siswa_list as $siswa) {
    $leger_data[$siswa['id_siswa']] = [
        'nis' => $siswa['nis'],
        'nama_siswa' => $siswa['nama_siswa'],
        'nilai' => []
    ];
}

if (!empty($siswa_list) && !empty($mapel_list)) {
    $id_siswa_list = array_column($siswa_list, 'id_siswa');
    $id_mapel_list = array_column($mapel_list, 'id_mapel');
    
    if (!empty($id_siswa_list) && !empty($id_mapel_list)) {
        $id_siswa_str = implode(',', array_map('intval', $id_siswa_list));
        $id_mapel_str = implode(',', array_map('intval', $id_mapel_list));
        
        $query_leger = "SELECT ln.id_siswa, ln.id_pelajaran, ln.semester, ln.nilai 
                        FROM tb_leger_nilai ln 
                        WHERE ln.id_siswa IN ($id_siswa_str) 
                        AND ln.id_pelajaran IN ($id_mapel_str) 
                        AND ln.tahun_pelajaran = ?";
        $stmt_leger = $conn->prepare($query_leger);
        $stmt_leger->bind_param("s", $tahun_pelajaran);
        $stmt_leger->execute();
        $result_leger = $stmt_leger->get_result();
        
        while ($row = $result_leger->fetch_assoc()) {
            $leger_data[$row['id_siswa']]['nilai'][$row['id_pelajaran']][$row['semester']] = $row['nilai'];
        }
        $stmt_leger->close();
    }
}

function getBadgeClass($nilai) {
    if ($nilai === '-' || $nilai === null) return '';
    $nilai_num = floatval($nilai);
    if ($nilai_num == 0) return 'bg-warning text-dark';
    if ($nilai_num < 60) return 'bg-danger';
    if ($nilai_num >= 60 && $nilai_num < 70) return 'bg-warning text-dark';
    return 'bg-success';
}

$siswa_ranking = [];
foreach ($leger_data as $id_siswa => $data) {
    $total_nilai = 0;
    $jumlah_nilai = 0;
    foreach ($mapel_list as $mapel) {
        foreach ($display_semesters as $sem) {
            $nilai = $data['nilai'][$mapel['id_mapel']][$sem] ?? null;
            if ($nilai !== null && is_numeric($nilai) && floatval($nilai) > 0) {
                $total_nilai += floatval($nilai);
                $jumlah_nilai++;
            }
        }
    }
    if ($jumlah_nilai > 0) {
        $rata_rata = $total_nilai / $jumlah_nilai;
        $siswa_ranking[] = [
            'id_siswa' => $id_siswa,
            'nama_siswa' => $data['nama_siswa'],
            'nis' => $data['nis'],
            'total_nilai' => $total_nilai,
            'rata_rata' => $rata_rata
        ];
    }
}

usort($siswa_ranking, function($a, $b) {
    $cmp = $b['rata_rata'] <=> $a['rata_rata'];
    if ($cmp !== 0) return $cmp;
    return $b['total_nilai'] <=> $a['total_nilai'];
});

$top_3_siswa = array_slice($siswa_ranking, 0, 3);

$peringkat_map = [];
$current_rank = 1;
foreach ($siswa_ranking as $rank_data) {
    $peringkat_map[$rank_data['id_siswa']] = $current_rank;
    $current_rank++;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Leger Nilai Kelas - Walas</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
<link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
<style>
.table-responsive { overflow-x: auto; }
th, td { white-space: nowrap; }
.badge { font-size: 0.85em; padding: 0.35em 0.65em; min-width: 40px; display: inline-block; }
.rank-badge { width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; font-weight: bold; }
.rank-1 { background: linear-gradient(135deg, #ffd700, #ffed4e); color: #8b6914; }
.rank-2 { background: linear-gradient(135deg, #c0c0c0, #e8e8e8); color: #5a5a5a; }
.rank-3 { background: linear-gradient(135deg, #cd7f32, #e4a862); color: #5c3a17; }
.nilai-nol { background-color: #fff3cd !important; border: 1px solid #ffc107 !important; }
.nilai-nol .badge { background-color: #ffc107 !important; color: #856404 !important; }
.leger-editable-cell {
    cursor: pointer;
    position: relative;
    transition: background-color 0.15s ease, box-shadow 0.15s ease;
    min-width: 58px;
}
.leger-editable-cell:hover {
    background-color: #ecfdf5 !important;
    box-shadow: inset 0 0 0 1.5px #10b981;
}
.leger-editable-cell.is-saving {
    background-color: #fef9c3 !important;
}
.leger-editable-cell.is-saved {
    background-color: #dcfce7 !important;
}
.leger-editable-cell.is-error {
    background-color: #fee2e2 !important;
    box-shadow: inset 0 0 0 1.5px #ef4444;
}
.leger-inline-input {
    width: 56px;
    padding: 2px 4px;
    font-size: 0.85rem;
    text-align: center;
    border: 1.5px solid #0d6efd;
    border-radius: 4px;
    outline: none;
    background: #fff;
    font-weight: 600;
}
.leger-save-toast {
    position: fixed;
    bottom: 20px;
    right: 20px;
    z-index: 1080;
    padding: 10px 16px;
    border-radius: 10px;
    font-size: 0.86rem;
    font-weight: 600;
    box-shadow: 0 8px 24px rgba(15, 23, 42, 0.18);
    display: none;
}
@media print {
    .sidebar, .navbar-fb, .card-header form, .btn, .sidebar-overlay { display: none !important; }
    .container-fb { margin-left: 0 !important; width: 100% !important; }
    main { padding: 0 !important; }
    #legerTable { font-size: 9px; }
    #legerTable th, #legerTable td { padding: 3px !important; }
    .badge { border: 1px solid #000 !important; color: #000 !important; background: transparent !important; }
    .nilai-nol { background-color: transparent !important; border: none !important; }
    .nilai-nol .badge { background-color: transparent !important; color: #000 !important; border: 1px solid #000 !important; }
}
</style>
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-table me-2"></i>
                Leger Nilai Kelas
                <span class="welcome-subject" style="color:#606770;font-weight:normal;font-size:14px;"> (<?= htmlspecialchars($nama_kelas) ?>)</span>
            </div>
        </div>
        <a href="../logout.php" class="nav-icon" title="Logout" aria-label="Keluar"><i class="fas fa-sign-out-alt"></i></a>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>
        <main class="flex-grow-1 d-flex flex-column">
        <div class="container-fluid">
        <h4 class="mb-4"><i class="fas fa-table me-2"></i>Leger Nilai Kelas <?= htmlspecialchars($nama_kelas) ?> &mdash; <?= htmlspecialchars($semester_label) ?> (TP <?= htmlspecialchars($tahun_pelajaran) ?>)</h4>
        
        <div class="card mb-4">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-start gap-4">
                    <form method="GET" class="d-flex flex-wrap align-items-end gap-3">
                        <div>
                            <label class="form-label small fw-semibold mb-1">Tahun Pelajaran</label>
                            <select name="tahun_pelajaran" class="form-select" onchange="this.form.submit()" style="min-width: 155px;">
                                <?php foreach ($tahun_options as $tahun_opt): ?>
                                    <option value="<?= htmlspecialchars($tahun_opt) ?>" <?= $tahun_pelajaran == $tahun_opt ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($tahun_opt) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label small fw-semibold mb-1">Filter Semester</label>
                            <select name="semester" class="form-select" onchange="this.form.submit()" style="min-width: 185px;">
                                <option value="all" <?= $semester_filter === 'all' ? 'selected' : '' ?>>Semua Semester (All)</option>
                                <?php foreach ($semester_list as $sem_opt): ?>
                                    <option value="<?= $sem_opt ?>" <?= $semester_filter === $sem_opt ? 'selected' : '' ?>>
                                        Semester <?= $sem_opt ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </form>
                    <div>
                        <label class="form-label small fw-semibold mb-1">Top 3 Siswa Terbaik &mdash; <?= htmlspecialchars($semester_label) ?></label>
                        <div style="line-height: 1.3; font-size: 0.9em;">
                            <?php foreach ($top_3_siswa as $index => $siswa): ?>
                                <div class="d-flex align-items-center mb-1">
                                    <span class="rank-badge rank-<?= $index + 1 ?>" style="width: 22px; height: 22px; font-size: 11px; flex-shrink: 0;"><?= $index + 1 ?></span>
                                    <span class="ms-2">
                                        <strong><?= htmlspecialchars($siswa['nama_siswa']) ?></strong>
                                        <small class="text-muted ms-1">(<?= htmlspecialchars($siswa['nis']) ?>)</small>
                                    </span>
                                    <span class="badge bg-primary ms-1" style="font-size: 0.7em; padding: 0.15em 0.4em; flex-shrink: 0;"><?= number_format($siswa['rata_rata'], 2) ?></span>
                                </div>
                            <?php endforeach; ?>
                            <?php if (empty($top_3_siswa)): ?>
                                <div class="text-muted text-center py-1">Belum ada data nilai</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="ms-auto d-flex align-items-end">
                        <a href="export_leger_excel.php?tahun_pelajaran=<?= urlencode($tahun_pelajaran) ?>" class="btn btn-success me-2">
                            <i class="fas fa-file-excel me-2"></i>Export Excel
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <?php 
        $ada_nilai_nol = false;
        foreach ($leger_data as $data) {
            foreach ($mapel_list as $mapel) {
                foreach ($display_semesters as $sem) {
                    $nilai = $data['nilai'][$mapel['id_mapel']][$sem] ?? null;
                    if ($nilai !== null && is_numeric($nilai) && floatval($nilai) == 0) {
                        $ada_nilai_nol = true;
                        break 3;
                    }
                }
            }
        }
        ?>
        <?php if ($ada_nilai_nol): ?>
        <div class="alert alert-warning alert-dismissible fade show mb-4" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <strong>Perhatian!</strong> Terdapat nilai 0 pada beberapa siswa. Nilai 0 <strong>tidak dihitung</strong> dalam perhitungan rata-rata.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="small text-muted">
                    <i class="fas fa-edit text-success me-1"></i>
                    <strong>Edit Langsung Aktif:</strong> Klik pada sel nilai <strong>S1–S6</strong> untuk mengisi atau memperbaiki nilai (0–100). Tekan <kbd>Enter</kbd> / <kbd>Tab</kbd> untuk menyimpan otomatis, atau kosongkan untuk menghapus.
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span id="legerEditStatus" class="badge bg-success-subtle text-success border border-success-subtle d-none">Tersimpan</span>
                    <button type="button" id="btnRefreshRank" class="btn btn-outline-primary btn-sm" onclick="window.location.reload()" title="Muat ulang untuk memperbarui peringkat & Top 3">
                        <i class="fas fa-sync-alt me-1"></i>Perbarui Peringkat
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-sm" id="legerTable">
                        <thead class="table-dark">
                            <tr>
                                <th rowspan="2" class="text-center" style="width: 50px;">No</th>
                                <th rowspan="2" class="text-center" style="width: 100px;">NIS</th>
                                <th rowspan="2" style="min-width: 200px;">Nama Siswa</th>
                                <?php foreach ($mapel_list as $mapel): ?>
                                    <th colspan="<?= $is_single_semester ? 1 : 7 ?>" class="text-center"><?= htmlspecialchars($mapel['nama_mapel']) ?></th>
                                <?php endforeach; ?>
                                <?php if ($is_single_semester): ?>
                                    <th rowspan="2" class="text-center" style="width: 80px;">Jumlah</th>
                                <?php endif; ?>
                                <th rowspan="2" class="text-center" style="width: 85px;">Rata-rata</th>
                                <th rowspan="2" class="text-center" style="width: 85px;">Ranking<?= $is_single_semester ? (' S' . htmlspecialchars($semester_filter)) : '' ?></th>
                            </tr>
                            <tr>
                                <?php foreach ($mapel_list as $mapel): ?>
                                    <?php foreach ($display_semesters as $sem): ?>
                                        <th class="text-center" style="width: 60px;">S<?= $sem ?></th>
                                    <?php endforeach; ?>
                                    <?php if (!$is_single_semester): ?>
                                        <th class="text-center" style="width: 60px;">R</th>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($leger_data as $id_siswa => $data): ?>
                                <?php 
                                $total_semua_nilai = 0;
                                $jumlah_semua_nilai = 0;
                                $rata_per_mapel = [];
                                foreach ($mapel_list as $mapel) {
                                    $mapel_total = 0;
                                    $mapel_count = 0;
                                    foreach ($display_semesters as $sem) {
                                        $nilai = $data['nilai'][$mapel['id_mapel']][$sem] ?? null;
                                        if ($nilai !== null && is_numeric($nilai) && floatval($nilai) > 0) {
                                            $mapel_total += floatval($nilai);
                                            $mapel_count++;
                                        }
                                    }
                                    $rata_per_mapel[$mapel['id_mapel']] = $mapel_count > 0 ? round($mapel_total / $mapel_count, 2) : null;
                                    if ($mapel_count > 0) {
                                        $total_semua_nilai += $mapel_total;
                                        $jumlah_semua_nilai += $mapel_count;
                                    }
                                }
                                $rata_keseluruhan = $jumlah_semua_nilai > 0 ? round($total_semua_nilai / $jumlah_semua_nilai, 2) : '-';
                                ?>
                                <tr data-siswa-id="<?= (int)$id_siswa ?>">
                                    <td class="text-center"><?= $no++ ?></td>
                                    <td class="text-center"><?= htmlspecialchars($data['nis']) ?></td>
                                    <td><?= htmlspecialchars($data['nama_siswa']) ?></td>
                                    <?php foreach ($mapel_list as $mapel): ?>
                                        <?php foreach ($display_semesters as $sem): ?>
                                            <?php 
                                            $nilai = $data['nilai'][$mapel['id_mapel']][$sem] ?? '-';
                                            $is_nol = ($nilai !== '-' && is_numeric($nilai) && floatval($nilai) == 0);
                                            $badge_class = getBadgeClass($nilai);
                                            $td_class = $is_nol ? 'nilai-nol' : '';
                                            $val_attr = '';
                                            $val_disp = '-';
                                            if ($nilai !== '-' && is_numeric($nilai)) {
                                                $fv = (float)$nilai;
                                                $val_disp = (abs($fv - round($fv)) < 0.00001)
                                                    ? (string)(int)round($fv)
                                                    : rtrim(rtrim(number_format($fv, 2, '.', ''), '0'), '.');
                                                $val_attr = $val_disp;
                                            }
                                            ?>
                                            <td class="text-center leger-editable-cell <?= $td_class ?>"
                                                data-siswa="<?= (int)$id_siswa ?>"
                                                data-mapel="<?= (int)$mapel['id_mapel'] ?>"
                                                data-sem="<?= (int)$sem ?>"
                                                data-val="<?= htmlspecialchars($val_attr, ENT_QUOTES, 'UTF-8') ?>"
                                                title="Klik untuk isi / edit nilai <?= htmlspecialchars($mapel['nama_mapel'], ENT_QUOTES, 'UTF-8') ?> S<?= (int)$sem ?>">
                                                <?php if ($val_attr !== ''): ?>
                                                    <span class="badge <?= $badge_class ?>"><?= htmlspecialchars($val_disp) ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                        <?php if (!$is_single_semester):
                                        $rata = $rata_per_mapel[$mapel['id_mapel']];
                                        $rata_badge_class = $rata !== null ? getBadgeClass($rata) : '';
                                        ?>
                                        <td class="text-center fw-bold leger-rata-mapel" data-siswa="<?= (int)$id_siswa ?>" data-mapel="<?= (int)$mapel['id_mapel'] ?>">
                                            <?php if ($rata !== null): ?>
                                                <span class="badge <?= $rata_badge_class ?>"><?= number_format($rata, 2) ?></span>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                    <?php if ($is_single_semester): ?>
                                    <td class="text-center fw-semibold">
                                        <?= $jumlah_semua_nilai > 0 ? number_format($total_semua_nilai, 0) : '-' ?>
                                    </td>
                                    <?php endif; ?>
                                    <?php 
                                    $overall_badge_class = $rata_keseluruhan !== '-' ? getBadgeClass($rata_keseluruhan) : '';
                                    ?>
                                    <td class="text-center fw-bold leger-rata-total" data-siswa="<?= (int)$id_siswa ?>">
                                        <?php if ($rata_keseluruhan !== '-'): ?>
                                            <span class="badge <?= $overall_badge_class ?>"><?= number_format($rata_keseluruhan, 2) ?></span>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center fw-bold">
                                        <?php if (isset($peringkat_map[$id_siswa])):
                                            $rk = (int)$peringkat_map[$id_siswa];
                                            if ($rk <= 3): ?>
                                                <span class="rank-badge rank-<?= $rk ?>" title="Ranking <?= $rk ?>"><?= $rk ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-info"><?= $rk ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php if (!empty($siswa_list)): ?>
                        <tfoot class="table-info">
                            <tr>
                                <th colspan="3" class="text-end">Rata-rata Kelas</th>
                                <?php 
                                $overall_class_avg = 0;
                                $overall_count_avg = 0;
                                foreach ($mapel_list as $mapel): 
                                    foreach ($display_semesters as $sem): 
                                        $sem_total = 0;
                                        $sem_count = 0;
                                        foreach ($leger_data as $siswa_data) {
                                            $n = $siswa_data['nilai'][$mapel['id_mapel']][$sem] ?? null;
                                            if ($n !== null && is_numeric($n) && floatval($n) > 0) {
                                                $sem_total += floatval($n);
                                                $sem_count++;
                                            }
                                        }
                                        $overall_class_avg += $sem_total;
                                        $overall_count_avg += $sem_count;
                                        $sem_avg = $sem_count > 0 ? round($sem_total / $sem_count, 2) : null;
                                        $sem_badge_class = $sem_avg !== null ? getBadgeClass($sem_avg) : '';
                                    ?>
                                    <th class="text-center leger-kelas-sem" data-mapel="<?= (int)$mapel['id_mapel'] ?>" data-sem="<?= (int)$sem ?>">
                                        <?php if ($sem_avg !== null): ?>
                                            <span class="badge <?= $sem_badge_class ?>"><?= number_format($sem_avg, 2) ?></span>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </th>
                                    <?php endforeach; ?>
                                    <?php if (!$is_single_semester):
                                    $rata_mapel_footer = null;
                                    $mapel_total_footer = 0;
                                    $mapel_count_footer = 0;
                                    foreach ($display_semesters as $sem): 
                                        foreach ($leger_data as $siswa_data) {
                                            $n = $siswa_data['nilai'][$mapel['id_mapel']][$sem] ?? null;
                                            if ($n !== null && is_numeric($n) && floatval($n) > 0) {
                                                $mapel_total_footer += floatval($n);
                                                $mapel_count_footer++;
                                            }
                                        }
                                    endforeach;
                                    if ($mapel_count_footer > 0) {
                                        $rata_mapel_footer = round($mapel_total_footer / $mapel_count_footer, 2);
                                    }
                                    $rata_badge_footer = $rata_mapel_footer !== null ? getBadgeClass($rata_mapel_footer) : '';
                                    ?>
                                    <th class="text-center fw-bold leger-kelas-mapel" data-mapel="<?= (int)$mapel['id_mapel'] ?>">
                                        <?php if ($rata_mapel_footer !== null): ?>
                                            <span class="badge <?= $rata_badge_footer ?>"><?= number_format($rata_mapel_footer, 2) ?></span>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </th>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <?php if ($is_single_semester): ?>
                                <th class="text-center fw-bold">-</th>
                                <?php endif; ?>
                                <?php 
                                $rata_kelas_keseluruhan = $overall_count_avg > 0 ? round($overall_class_avg / $overall_count_avg, 2) : null;
                                $rata_kelas_badge = $rata_kelas_keseluruhan !== null ? getBadgeClass($rata_kelas_keseluruhan) : '';
                                ?>
                                <th class="text-center fw-bold leger-kelas-total">
                                    <?php if ($rata_kelas_keseluruhan !== null): ?>
                                        <span class="badge <?= $rata_kelas_badge ?>"><?= number_format($rata_kelas_keseluruhan, 2) ?></span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </th>
                                <th class="text-center fw-bold">-</th>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>
        </div>
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    sidebar.classList.toggle('show');
    overlay.classList.toggle('show');
}

function closeSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    sidebar.classList.remove('show');
    overlay.classList.remove('show');
}

// Inline Edit Nilai Leger Walas (Click-to-Edit + Auto-Save AJAX)
(function initLegerInlineEdit() {
    const canEdit = <?= $walas_can_edit_nilai ? 'true' : 'false' ?>;
    if (!canEdit) {
        document.querySelectorAll('.editable-nilai-cell').forEach(td => {
            td.style.cursor = 'default';
            td.title = 'Mode Lihat Saja — edit nilai pelajaran hanya oleh Guru Pengampu / Kurikulum';
        });
        return;
    }
    const tahunPelajaran = <?= json_encode($tahun_pelajaran, JSON_UNESCAPED_UNICODE) ?>;
    const table = document.getElementById('legerTable');
    if (!table) return;

    const toastEl = document.createElement('div');
    toastEl.className = 'leger-save-toast';
    document.body.appendChild(toastEl);
    let toastTimer = null;

    function showToast(msg, isError) {
        toastEl.textContent = msg;
        toastEl.style.background = isError ? '#dc2626' : '#059669';
        toastEl.style.color = '#fff';
        toastEl.style.display = 'block';
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { toastEl.style.display = 'none'; }, 2400);
    }

    function badgeClassFor(num) {
        if (num === null || num === '' || isNaN(num)) return '';
        const v = parseFloat(num);
        if (v === 0) return 'bg-warning text-dark';
        if (v < 60) return 'bg-danger';
        if (v < 70) return 'bg-warning text-dark';
        return 'bg-success';
    }

    function renderCellDisplay(td, valStr) {
        td.dataset.val = valStr;
        td.classList.remove('nilai-nol', 'is-saving', 'is-error');
        if (valStr === '' || valStr === '-') {
            td.innerHTML = '<span class="text-muted">-</span>';
            return;
        }
        const v = parseFloat(valStr);
        if (v === 0) td.classList.add('nilai-nol');
        const cls = badgeClassFor(v);
        td.innerHTML = '<span class="badge ' + cls + '">' + valStr + '</span>';
    }

    function recalcRowAverages(tr, mapelId) {
        // Hitung ulang rata-rata mapel pada baris ini
        const mapelCells = tr.querySelectorAll('td.leger-editable-cell[data-mapel="' + mapelId + '"]');
        let mSum = 0, mCnt = 0;
        mapelCells.forEach(c => {
            const v = parseFloat(c.dataset.val);
            if (!isNaN(v) && v > 0) { mSum += v; mCnt++; }
        });
        const rataMapelTd = tr.querySelector('td.leger-rata-mapel[data-mapel="' + mapelId + '"]');
        if (rataMapelTd) {
            if (mCnt > 0) {
                const avg = (mSum / mCnt).toFixed(2);
                rataMapelTd.innerHTML = '<span class="badge ' + badgeClassFor(avg) + '">' + avg + '</span>';
            } else {
                rataMapelTd.textContent = '-';
            }
        }

        // Hitung ulang rata-rata keseluruhan siswa pada baris ini
        const allCells = tr.querySelectorAll('td.leger-editable-cell');
        let tSum = 0, tCnt = 0;
        allCells.forEach(c => {
            const v = parseFloat(c.dataset.val);
            if (!isNaN(v) && v > 0) { tSum += v; tCnt++; }
        });
        const rataTotalTd = tr.querySelector('td.leger-rata-total');
        if (rataTotalTd) {
            if (tCnt > 0) {
                const tAvg = (tSum / tCnt).toFixed(2);
                rataTotalTd.innerHTML = '<span class="badge ' + badgeClassFor(tAvg) + '">' + tAvg + '</span>';
            } else {
                rataTotalTd.textContent = '-';
            }
        }
    }

    function recalcClassAverages(mapelId, sem) {
        // 1. Rata-rata kelas untuk kolom (mapel, sem) yang diubah
        const semCells = table.querySelectorAll('tbody td.leger-editable-cell[data-mapel="' + mapelId + '"][data-sem="' + sem + '"]');
        let sSum = 0, sCnt = 0;
        semCells.forEach(c => {
            const v = parseFloat(c.dataset.val);
            if (!isNaN(v) && v > 0) { sSum += v; sCnt++; }
        });
        const semFoot = table.querySelector('tfoot th.leger-kelas-sem[data-mapel="' + mapelId + '"][data-sem="' + sem + '"]');
        if (semFoot) {
            if (sCnt > 0) {
                const avg = (sSum / sCnt).toFixed(2);
                semFoot.innerHTML = '<span class="badge ' + badgeClassFor(avg) + '">' + avg + '</span>';
            } else {
                semFoot.textContent = '-';
            }
        }

        // 2. Rata-rata kelas untuk mapel (kolom R)
        const mapelCells = table.querySelectorAll('tbody td.leger-editable-cell[data-mapel="' + mapelId + '"]');
        let mSum = 0, mCnt = 0;
        mapelCells.forEach(c => {
            const v = parseFloat(c.dataset.val);
            if (!isNaN(v) && v > 0) { mSum += v; mCnt++; }
        });
        const mapelFoot = table.querySelector('tfoot th.leger-kelas-mapel[data-mapel="' + mapelId + '"]');
        if (mapelFoot) {
            if (mCnt > 0) {
                const avg = (mSum / mCnt).toFixed(2);
                mapelFoot.innerHTML = '<span class="badge ' + badgeClassFor(avg) + '">' + avg + '</span>';
            } else {
                mapelFoot.textContent = '-';
            }
        }

        // 3. Rata-rata kelas keseluruhan
        const allCells = table.querySelectorAll('tbody td.leger-editable-cell');
        let aSum = 0, aCnt = 0;
        allCells.forEach(c => {
            const v = parseFloat(c.dataset.val);
            if (!isNaN(v) && v > 0) { aSum += v; aCnt++; }
        });
        const totalFoot = table.querySelector('tfoot th.leger-kelas-total');
        if (totalFoot) {
            if (aCnt > 0) {
                const avg = (aSum / aCnt).toFixed(2);
                totalFoot.innerHTML = '<span class="badge ' + badgeClassFor(avg) + '">' + avg + '</span>';
            } else {
                totalFoot.textContent = '-';
            }
        }
    }

    function openCellEditor(td) {
        if (td.querySelector('input.leger-inline-input')) return;
        const oldVal = td.dataset.val || '';
        const input = document.createElement('input');
        input.type = 'text';
        input.inputMode = 'decimal';
        input.className = 'leger-inline-input';
        input.value = oldVal;
        input.placeholder = '0-100';

        td.innerHTML = '';
        td.appendChild(input);
        input.focus();
        input.select();

        let committed = false;

        function commit(moveDirection) {
            if (committed) return;
            committed = true;
            const newRaw = input.value.trim();

            if (newRaw === oldVal) {
                renderCellDisplay(td, oldVal);
                if (moveDirection) moveToSiblingCell(td, moveDirection);
                return;
            }

            if (newRaw !== '') {
                const norm = newRaw.replace(',', '.');
                const num = Number(norm);
                if (isNaN(num) || num < 0 || num > 100) {
                    renderCellDisplay(td, oldVal);
                    td.classList.add('is-error');
                    showToast('Nilai harus berupa angka 0 sampai 100.', true);
                    setTimeout(() => td.classList.remove('is-error'), 1800);
                    return;
                }
            }

            td.classList.add('is-saving');
            const fd = new FormData();
            fd.append('ajax_save_nilai', '1');
            fd.append('id_siswa', td.dataset.siswa);
            fd.append('id_mapel', td.dataset.mapel);
            fd.append('semester', td.dataset.sem);
            fd.append('tahun_pelajaran', tahunPelajaran);
            fd.append('nilai', newRaw);

            fetch('leger_nilai_walas.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(r => r.json())
                .then(res => {
                    if (res && res.status === 'success') {
                        const disp = res.deleted ? '' : String(res.display);
                        renderCellDisplay(td, disp);
                        td.classList.add('is-saved');
                        setTimeout(() => td.classList.remove('is-saved'), 1200);
                        const tr = td.closest('tr');
                        if (tr) recalcRowAverages(tr, td.dataset.mapel);
                        recalcClassAverages(td.dataset.mapel, td.dataset.sem);
                        const stBadge = document.getElementById('legerEditStatus');
                        if (stBadge) {
                            stBadge.textContent = res.deleted ? 'Nilai dihapus' : ('Tersimpan: ' + disp);
                            stBadge.classList.remove('d-none');
                        }
                        showToast(res.deleted ? 'Nilai berhasil dikosongkan.' : ('Nilai berhasil disimpan (' + disp + ').'), false);
                    } else {
                        renderCellDisplay(td, oldVal);
                        td.classList.add('is-error');
                        showToast((res && res.message) ? res.message : 'Gagal menyimpan nilai.', true);
                    }
                })
                .catch(() => {
                    renderCellDisplay(td, oldVal);
                    td.classList.add('is-error');
                    showToast('Koneksi gagal saat menyimpan nilai.', true);
                });

            if (moveDirection) moveToSiblingCell(td, moveDirection);
        }

        function moveToSiblingCell(currentTd, dir) {
            const cells = Array.from(table.querySelectorAll('tbody td.leger-editable-cell'));
            const idx = cells.indexOf(currentTd);
            if (idx === -1) return;
            const nextTd = cells[idx + dir];
            if (nextTd) setTimeout(() => openCellEditor(nextTd), 20);
        }

        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                commit(1);
            } else if (e.key === 'Tab') {
                e.preventDefault();
                commit(e.shiftKey ? -1 : 1);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                committed = true;
                renderCellDisplay(td, oldVal);
            }
        });

        input.addEventListener('blur', function () {
            commit(0);
        });
    }

    table.addEventListener('click', function (e) {
        const td = e.target.closest('td.leger-editable-cell');
        if (td) openCellEditor(td);
    });
})();
</script>
</body>
</html>
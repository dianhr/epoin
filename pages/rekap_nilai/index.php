<?php
include '../../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../../login.php");
    exit;
}

// Create table if not exists
$table_check = $conn->query("SHOW TABLES LIKE 'tb_jenis_nilai'");
if ($table_check->num_rows == 0) {
    $create_table = "CREATE TABLE IF NOT EXISTS `tb_jenis_nilai` (
      `id_jenis` INT(11) NOT NULL AUTO_INCREMENT,
      `nama_jenis` VARCHAR(100) NOT NULL COMMENT 'Nama jenis nilai',
      `table_name` VARCHAR(100) NOT NULL COMMENT 'Nama tabel sumber nilai',
      `column_siswa` VARCHAR(50) NOT NULL DEFAULT 'id_siswa' COMMENT 'Nama kolom id_siswa',
      `column_mapel` VARCHAR(50) DEFAULT NULL COMMENT 'Nama kolom id_mapel/id_pelajaran',
      `column_nilai` VARCHAR(50) NOT NULL DEFAULT 'nilai' COMMENT 'Nama kolom nilai',
      `semester_info` VARCHAR(50) DEFAULT NULL COMMENT 'Info semester',
      `keterangan` TEXT DEFAULT NULL COMMENT 'Keterangan tambahan',
      `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Apakah aktif',
      `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id_jenis`),
      UNIQUE KEY `unique_jenis` (`nama_jenis`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
    $conn->query($create_table);
    
    // Insert default values
    $conn->query("INSERT INTO `tb_jenis_nilai` (`nama_jenis`, `table_name`, `column_siswa`, `column_mapel`, `column_nilai`, `semester_info`, `keterangan`, `is_active`) VALUES
    ('Nilai Reguler', 'tb_leger_nilai', 'id_siswa', 'id_pelajaran', 'nilai', '1-6', 'Nilai mata pelajaran per semester', 1),
    ('Nilai US', 'tb_nilai_us', 'id_siswa', 'id_mapel', 'nilai_us', 'US', 'Nilai Ujian Sekolah', 1),
    ('Nilai PKL', 'data_pkl', 'id_siswa', NULL, 'nilai_pkl', 'PKL', 'Nilai Praktik Kerja Lapangan', 1)");
}

// Handle CRUD operations for jenis nilai
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_jenis'])) {
        $nama_jenis = trim($_POST['nama_jenis']);
        $table_name = trim($_POST['table_name']);
        $column_siswa = trim($_POST['column_siswa']);
        $column_mapel = trim($_POST['column_mapel']);
        $column_nilai = trim($_POST['column_nilai']);
        $semester_info = trim($_POST['semester_info']);
        $keterangan = trim($_POST['keterangan']);
        
        $stmt = $conn->prepare("INSERT INTO tb_jenis_nilai (nama_jenis, table_name, column_siswa, column_mapel, column_nilai, semester_info, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssss", $nama_jenis, $table_name, $column_siswa, $column_mapel, $column_nilai, $semester_info, $keterangan);
        
        if ($stmt->execute()) {
            $message = 'Jenis nilai berhasil ditambahkan!';
            $message_type = 'success';
        } else {
            $message = 'Gagal menambahkan: ' . $conn->error;
            $message_type = 'danger';
        }
    }
    
    if (isset($_POST['update_jenis'])) {
        $id_jenis = intval($_POST['id_jenis']);
        $nama_jenis = trim($_POST['nama_jenis']);
        $table_name = trim($_POST['table_name']);
        $column_siswa = trim($_POST['column_siswa']);
        $column_mapel = trim($_POST['column_mapel']);
        $column_nilai = trim($_POST['column_nilai']);
        $semester_info = trim($_POST['semester_info']);
        $keterangan = trim($_POST['keterangan']);
        
        $stmt = $conn->prepare("UPDATE tb_jenis_nilai SET nama_jenis = ?, table_name = ?, column_siswa = ?, column_mapel = ?, column_nilai = ?, semester_info = ?, keterangan = ? WHERE id_jenis = ?");
        $stmt->bind_param("sssssssi", $nama_jenis, $table_name, $column_siswa, $column_mapel, $column_nilai, $semester_info, $keterangan, $id_jenis);
        
        if ($stmt->execute()) {
            $message = 'Jenis nilai berhasil diperbarui!';
            $message_type = 'success';
        } else {
            $message = 'Gagal memperbarui: ' . $conn->error;
            $message_type = 'danger';
        }
    }
    
    if (isset($_POST['delete_jenis'])) {
        $id_jenis = intval($_POST['id_jenis']);
        $stmt = $conn->prepare("DELETE FROM tb_jenis_nilai WHERE id_jenis = ?");
        $stmt->bind_param("i", $id_jenis);
        
        if ($stmt->execute()) {
            $message = 'Jenis nilai berhasil dihapus!';
            $message_type = 'success';
        } else {
            $message = 'Gagal menghapus: ' . $conn->error;
            $message_type = 'danger';
        }
    }
    
    if (isset($_POST['toggle_active'])) {
        $id_jenis = intval($_POST['id_jenis']);
        $is_active = intval($_POST['is_active']);
        $new_status = $is_active ? 0 : 1;
        
        $stmt = $conn->prepare("UPDATE tb_jenis_nilai SET is_active = ? WHERE id_jenis = ?");
        $stmt->bind_param("ii", $new_status, $id_jenis);
        
        if ($stmt->execute()) {
            $message = $new_status ? 'Jenis nilai diaktifkan!' : 'Jenis nilai dinonaktifkan!';
            $message_type = 'success';
        } else {
            $message = 'Gagal mengubah status: ' . $conn->error;
            $message_type = 'danger';
        }
    }
}

// Get filter values for rekap
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '2024/2025';
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_jenis = isset($_GET['filter_jenis']) ? intval($_GET['filter_jenis']) : 0;
$filter_tingkat = isset($_GET['filter_tingkat']) ? $_GET['filter_tingkat'] : '';

// Available options
$tahun_options = ['2023/2024', '2024/2025', '2025/2026'];
$tingkat_options = ['', 'X', 'XI', 'XII'];

// Get all jenis nilai
$jenis_nilai_result = $conn->query("SELECT * FROM tb_jenis_nilai ORDER BY id_jenis");

// Get all kelas
$kelas_result = $conn->query("SELECT * FROM tb_kelas ORDER BY nama_kelas");

// Get all mapel
$mapel_result = $conn->query("SELECT * FROM mapel ORDER BY COALESCE(urutan, 999), id_jurusan, nama_mapel");
$mapel_array = [];
while ($row = $mapel_result->fetch_assoc()) {
    $mapel_array[] = $row;
}

// Build rekap data
$rekap_data = [];
$rekap_tahun_safe = $conn->real_escape_string($filter_tahun);
$selected_jenis = null;

// Variable for kelas_ids_str to be used in JavaScript
$kelas_ids_str_js = '';

if ($filter_jenis > 0) {
    // Get specific jenis nilai
    $jenis_stmt = $conn->prepare("SELECT * FROM tb_jenis_nilai WHERE id_jenis = ?");
    $jenis_stmt->bind_param("i", $filter_jenis);
    $jenis_stmt->execute();
    $jenis_result = $jenis_stmt->get_result();
    $selected_jenis = $jenis_result->fetch_assoc();
    
    if ($selected_jenis) {
        $table_name = $selected_jenis['table_name'];
        $column_siswa = $selected_jenis['column_siswa'];
        $column_mapel = $selected_jenis['column_mapel'];
        $column_nilai = $selected_jenis['column_nilai'];
        
        // Get kelas filter
        $kelas_ids = [];
        if ($filter_kelas > 0) {
            $kelas_ids[] = $filter_kelas;
        } elseif (!empty($filter_tingkat)) {
            $filter_tingkat_safe = $conn->real_escape_string($filter_tingkat);
            $kelas_by_tingkat = $conn->query("SELECT id_kelas FROM tb_kelas WHERE nama_kelas LIKE '$filter_tingkat_safe%'");
            while ($k = $kelas_by_tingkat->fetch_assoc()) {
                $kelas_ids[] = $k['id_kelas'];
            }
        } else {
            $kelas_all = $conn->query("SELECT id_kelas FROM tb_kelas");
            while ($k = $kelas_all->fetch_assoc()) {
                $kelas_ids[] = $k['id_kelas'];
            }
        }
        
        if (!empty($kelas_ids)) {
            $kelas_ids_str = implode(',', $kelas_ids);
            $kelas_ids_str_js = $kelas_ids_str;
            
            // Get students in selected kelas
            $siswa_in_kelas = [];
            $siswa_query = $conn->query("SELECT id_siswa, id_kelas FROM tb_siswa WHERE id_kelas IN ($kelas_ids_str)");
            while ($s = $siswa_query->fetch_assoc()) {
                $siswa_in_kelas[$s['id_siswa']] = $s['id_kelas'];
            }
            
            $siswa_ids = array_keys($siswa_in_kelas);
            $total_siswa = count($siswa_ids);
            
            if ($total_siswa > 0) {
                $ids_str = implode(',', $siswa_ids);
                
                if ($table_name == 'tb_leger_nilai') {
                    // Regular nilai - has semester
                    $rekap_query = $conn->query("
                        SELECT $column_mapel as id_mapel, COUNT(DISTINCT $column_siswa) as jumlah_nilai
                        FROM $table_name
                        WHERE $column_nilai IS NOT NULL AND $column_nilai != ''
                        AND $column_siswa IN ($ids_str)
                        AND tahun_pelajaran = '$rekap_tahun_safe'
                        GROUP BY $column_mapel
                    ");
                } elseif ($table_name == 'tb_nilai_us') {
                    // US nilai
                    $rekap_query = $conn->query("
                        SELECT $column_mapel as id_mapel, COUNT(DISTINCT $column_siswa) as jumlah_nilai
                        FROM $table_name
                        WHERE $column_nilai IS NOT NULL
                        AND $column_siswa IN ($ids_str)
                        AND tahun_pelajaran = '$rekap_tahun_safe'
                        GROUP BY $column_mapel
                    ");
                } elseif ($table_name == 'data_pkl') {
                    // PKL nilai - special case (no mapel column)
                    $rekap_query = $conn->query("
                        SELECT COUNT(DISTINCT $column_siswa) as jumlah_nilai
                        FROM $table_name
                        WHERE $column_nilai IS NOT NULL AND $column_nilai != ''
                        AND $column_siswa IN ($ids_str)
                    ");
                    // Set special data for PKL
                    if ($rekap_query) {
                        $row = $rekap_query->fetch_assoc();
                        $rekap_data[0] = [
                            'jumlah_nilai' => intval($row['jumlah_nilai']),
                            'total_siswa' => $total_siswa,
                            'is_pkl' => true
                        ];
                    }
                    $rekap_query = null; // Skip normal processing
                } else {
                    // Other tables
                    $rekap_query = $conn->query("
                        SELECT $column_mapel as id_mapel, COUNT(DISTINCT $column_siswa) as jumlah_nilai
                        FROM $table_name
                        WHERE $column_nilai IS NOT NULL AND $column_nilai != ''
                        AND $column_siswa IN ($ids_str)
                        GROUP BY $column_mapel
                    ");
                }
                
                if ($rekap_query && $column_mapel) {
                    while ($row = $rekap_query->fetch_assoc()) {
                        $id_mapel = $row['id_mapel'] ?? 0;
                        $rekap_data[$id_mapel] = [
                            'jumlah_nilai' => intval($row['jumlah_nilai']),
                            'total_siswa' => $total_siswa
                        ];
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Nilai - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .table-container { overflow-x: auto; }
        .subject-header {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            height: 120px;
            white-space: nowrap;
            font-size: 11px;
            font-weight: bold;
        }
        .nav-tabs .nav-link.active {
            font-weight: bold;
            background-color: #0d6efd;
            color: white !important;
        }
        .clickable-badge {
            cursor: pointer;
            transition: transform 0.2s;
        }
        .clickable-badge:hover {
            transform: scale(1.1);
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-clipboard-data"></i> Rekap Nilai</h2>
            <a href="../../dashboard/admin.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Kembali
            </a>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Tab Navigation -->
        <ul class="nav nav-tabs mb-3">
            <li class="nav-item">
                <a class="nav-link <?= !isset($_GET['tab']) || $_GET['tab'] !== 'rekap' ? 'active' : '' ?>" 
                   href="?tab=manajemen">
                    <i class="bi bi-gear"></i> Manajemen Jenis Nilai
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= isset($_GET['tab']) && $_GET['tab'] === 'rekap' ? 'active' : '' ?>" 
                   href="?tab=rekap">
                    <i class="bi bi-bar-chart"></i> Rekap Mata Pelajaran
                </a>
            </li>
        </ul>

        <?php if (!isset($_GET['tab']) || $_GET['tab'] !== 'rekap'): ?>
        
        <!-- Manajemen Jenis Nilai -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-gear"></i> Manajemen Jenis Nilai</h5>
            </div>
            <div class="card-body">
                <!-- Add New Form -->
                <div class="mb-4">
                    <h6>Tambah Jenis Nilai Baru</h6>
                    <form method="POST" class="row g-3">
                        <input type="hidden" name="add_jenis" value="1">
                        <div class="col-md-2">
                            <label class="form-label">Nama Jenis</label>
                            <input type="text" name="nama_jenis" class="form-control" required placeholder="Contoh: Nilai Raport">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Nama Tabel</label>
                            <input type="text" name="table_name" class="form-control" required placeholder="Contoh: tb_nilai_raport">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Kolom Siswa</label>
                            <input type="text" name="column_siswa" class="form-control" required value="id_siswa">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Kolom Mapel</label>
                            <input type="text" name="column_mapel" class="form-control" placeholder="Contoh: id_mapel (nullable)">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Kolom Nilai</label>
                            <input type="text" name="column_nilai" class="form-control" required value="nilai">
                        </div>
                        <div class="col-md-1">
                            <label class="form-label">Semester</label>
                            <input type="text" name="semester_info" class="form-control" placeholder="1-6">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Keterangan</label>
                            <input type="text" name="keterangan" class="form-control" placeholder="Keterangan">
                        </div>
                        <div class="col-md-1">
                            <label class="form-label">&nbsp;</label>
                            <button type="submit" class="btn btn-success w-100"><i class="bi bi-plus"></i></button>
                        </div>
                    </form>
                </div>

                <!-- Table of Jenis Nilai -->
                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-center">ID</th>
                                <th>Nama Jenis</th>
                                <th>Tabel</th>
                                <th>Kolom Mapel</th>
                                <th>Semester</th>
                                <th>Keterangan</th>
                                <th>Status</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $jenis_nilai_result = $conn->query("SELECT * FROM tb_jenis_nilai ORDER BY id_jenis");
                            while ($jenis = $jenis_nilai_result->fetch_assoc()): 
                            ?>
                            <tr>
                                <td class="text-center"><?= $jenis['id_jenis'] ?></td>
                                <td><?= htmlspecialchars($jenis['nama_jenis']) ?></td>
                                <td><small><code><?= htmlspecialchars($jenis['table_name']) ?></code></small></td>
                                <td><small><?= htmlspecialchars($jenis['column_mapel'] ?? '-') ?></small></td>
                                <td><?= htmlspecialchars($jenis['semester_info'] ?? '-') ?></td>
                                <td><small><?= htmlspecialchars($jenis['keterangan'] ?? '-') ?></small></td>
                                <td class="text-center">
                                    <?php if ($jenis['is_active']): ?>
                                    <span class="badge bg-success">Aktif</span>
                                    <?php else: ?>
                                    <span class="badge bg-secondary">Nonaktif</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#editModal<?= $jenis['id_jenis'] ?>">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="toggle_active" value="1">
                                            <input type="hidden" name="id_jenis" value="<?= $jenis['id_jenis'] ?>">
                                            <input type="hidden" name="is_active" value="<?= $jenis['is_active'] ?>">
                                            <button type="submit" class="btn btn-sm <?= $jenis['is_active'] ? 'btn-secondary' : 'btn-success' ?>" title="<?= $jenis['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                                <i class="bi bi-toggle-<?= $jenis['is_active'] ? 'on' : 'off' ?>"></i>
                                            </button>
                                        </form>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Yakin hapus?')">
                                            <input type="hidden" name="delete_jenis" value="1">
                                            <input type="hidden" name="id_jenis" value="<?= $jenis['id_jenis'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                    
                                    <!-- Edit Modal -->
                                    <div class="modal fade" id="editModal<?= $jenis['id_jenis'] ?>" tabindex="-1">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Edit Jenis Nilai</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <form method="POST">
                                                    <div class="modal-body">
                                                        <input type="hidden" name="update_jenis" value="1">
                                                        <input type="hidden" name="id_jenis" value="<?= $jenis['id_jenis'] ?>">
                                                        <div class="mb-2">
                                                            <label class="form-label">Nama Jenis</label>
                                                            <input type="text" name="nama_jenis" class="form-control" value="<?= htmlspecialchars($jenis['nama_jenis']) ?>" required>
                                                        </div>
                                                        <div class="mb-2">
                                                            <label class="form-label">Nama Tabel</label>
                                                            <input type="text" name="table_name" class="form-control" value="<?= htmlspecialchars($jenis['table_name']) ?>" required>
                                                        </div>
                                                        <div class="mb-2">
                                                            <label class="form-label">Kolom Siswa</label>
                                                            <input type="text" name="column_siswa" class="form-control" value="<?= htmlspecialchars($jenis['column_siswa']) ?>" required>
                                                        </div>
                                                        <div class="mb-2">
                                                            <label class="form-label">Kolom Mapel</label>
                                                            <input type="text" name="column_mapel" class="form-control" value="<?= htmlspecialchars($jenis['column_mapel'] ?? '') ?>">
                                                        </div>
                                                        <div class="mb-2">
                                                            <label class="form-label">Kolom Nilai</label>
                                                            <input type="text" name="column_nilai" class="form-control" value="<?= htmlspecialchars($jenis['column_nilai']) ?>" required>
                                                        </div>
                                                        <div class="mb-2">
                                                            <label class="form-label">Semester</label>
                                                            <input type="text" name="semester_info" class="form-control" value="<?= htmlspecialchars($jenis['semester_info'] ?? '') ?>">
                                                        </div>
                                                        <div class="mb-2">
                                                            <label class="form-label">Keterangan</label>
                                                            <input type="text" name="keterangan" class="form-control" value="<?= htmlspecialchars($jenis['keterangan'] ?? '') ?>">
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                        <button type="submit" class="btn btn-primary">Simpan</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                            
                            <?php if ($jenis_nilai_result->num_rows == 0): ?>
                            <tr>
                                <td colspan="8" class="text-center py-3">Belum ada data</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php else: ?>
        
        <!-- Rekap Mata Pelajaran -->
        <div class="card mb-4">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0"><i class="bi bi-bar-chart"></i> Rekap Mata Pelajaran</h5>
            </div>
            <div class="card-body">
                <!-- Filters -->
                <form method="GET" class="row g-3 mb-4">
                    <input type="hidden" name="tab" value="rekap">
                    <div class="col-md-2">
                        <label class="form-label">Jenis Nilai</label>
                        <select name="filter_jenis" class="form-select" onchange="this.form.submit()">
                            <option value="0">-- Semua Jenis --</option>
                            <?php 
                            $jenis_options = $conn->query("SELECT * FROM tb_jenis_nilai WHERE is_active = 1 ORDER BY id_jenis");
                            while ($j = $jenis_options->fetch_assoc()): 
                            ?>
                            <option value="<?= $j['id_jenis'] ?>" <?= $filter_jenis == $j['id_jenis'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($j['nama_jenis']) ?> (<?= $j['semester_info'] ?>)
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Tingkat</label>
                        <select name="filter_tingkat" class="form-select" onchange="this.form.submit()">
                            <option value="">-- Semua Tingkat --</option>
                            <?php foreach ($tingkat_options as $tingkat): ?>
                            <?php if (!empty($tingkat)): ?>
                            <option value="<?= $tingkat ?>" <?= $filter_tingkat == $tingkat ? 'selected' : '' ?>>
                                <?= $tingkat ?>
                            </option>
                            <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Tahun Pelajaran</label>
                        <select name="filter_tahun" class="form-select" onchange="this.form.submit()">
                            <?php foreach ($tahun_options as $tahun): ?>
                            <option value="<?= $tahun ?>" <?= $filter_tahun == $tahun ? 'selected' : '' ?>>
                                <?= $tahun ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Kelas</label>
                        <select name="filter_kelas" class="form-select" onchange="this.form.submit()">
                            <option value="0">-- Semua Kelas --</option>
                            <?php 
                            $kelas_where = "";
                            if (!empty($filter_tingkat)) {
                                $kelas_where = " WHERE nama_kelas LIKE '" . $conn->real_escape_string($filter_tingkat) . "%'";
                            }
                            $kelas_filter = $conn->query("SELECT * FROM tb_kelas" . $kelas_where . " ORDER BY nama_kelas");
                            while ($k = $kelas_filter->fetch_assoc()): 
                            ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['nama_kelas']) ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </form>

                <!-- Rekap Table -->
                <?php if ($filter_jenis > 0 && $selected_jenis): ?>
                
                <?php if (isset($rekap_data[0]['is_pkl'])): ?>
                <!-- Special display for PKL (no mapel) -->
                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-center" style="width: 50px;">No</th>
                                <th>Jenis Nilai</th>
                                <th class="text-center">Sudah Ada Nilai</th>
                                <th class="text-center">Total Siswa</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $data = $rekap_data[0];
                            $jumlah = $data['jumlah_nilai'];
                            $total = $data['total_siswa'];
                            
                            if ($jumlah == 0) {
                                $status_class = 'bg-danger';
                                $status_text = 'Belum Ada';
                            } elseif ($jumlah < $total) {
                                $status_class = 'bg-warning';
                                $status_text = $jumlah . ' / ' . $total;
                            } else {
                                $status_class = 'bg-success';
                                $status_text = 'Lengkap';
                            }
                            ?>
                            <tr>
                                <td class="text-center">1</td>
                                <td><?= htmlspecialchars($selected_jenis['nama_jenis']) ?></td>
                                <td class="text-center"><?= $jumlah ?></td>
                                <td class="text-center"><?= $total ?></td>
                                <td class="text-center">
                                    <span class="badge <?= $status_class ?>"><?= $status_text ?></span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                
                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-center" style="width: 50px;">No</th>
                                <th>Mata Pelajaran</th>
                                <th>Jenis Nilai</th>
                                <th class="text-center">Sudah Ada Nilai</th>
                                <th class="text-center">Belum Ada Nilai</th>
                                <th class="text-center">Total Siswa</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1;
                            $total_sudah = 0;
                            $total_belum = 0;
                            
                            foreach ($mapel_array as $mapel): 
                                $data = $rekap_data[$mapel['id_mapel']] ?? null;
                                $jumlah = $data ? $data['jumlah_nilai'] : 0;
                                $total = $data ? $data['total_siswa'] : 0;
                                $belum = $total - $jumlah;
                                
                                if ($jumlah > 0) {
                                    $total_sudah++;
                                } else {
                                    $total_belum++;
                                }
                                
                                // Determine status
                                if ($jumlah == 0) {
                                    $status_class = 'bg-danger';
                                    $status_text = 'Belum Ada';
                                } elseif ($jumlah < $total) {
                                    $status_class = 'bg-warning';
                                    $status_text = $jumlah . ' / ' . $total;
                                } else {
                                    $status_class = 'bg-success';
                                    $status_text = 'Lengkap';
                                }
                            ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td>
                                    <?= htmlspecialchars($mapel['nama_mapel']) ?>
                                    <?php if ($mapel['id_jurusan']): ?>
                                    <span class="badge bg-warning text-dark">Jurusan</span>
                                    <?php else: ?>
                                    <span class="badge bg-info">Umum</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($selected_jenis['nama_jenis']) ?></td>
                                <td class="text-center"><?= $jumlah ?></td>
                                <td class="text-center">
                                    <?php if ($belum > 0): ?>
                                    <a href="javascript:void(0)" 
                                       class="text-decoration-none badge bg-danger text-white clickable-badge" 
                                       data-bs-toggle="modal" 
                                       data-bs-target="#siswaBelumNilaiModal"
                                       data-id-mapel="<?= $mapel['id_mapel'] ?>"
                                       data-nama-mapel="<?= htmlspecialchars($mapel['nama_mapel']) ?>"
                                       data-id-jenis="<?= $filter_jenis ?>"
                                       data-kelas-ids="<?= $kelas_ids_str_js ?>"
                                       data-tahun="<?= $filter_tahun ?>"
                                       title="Klik untuk lihat siswa yang belum ada nilai">
                                        <?= $belum ?>
                                    </a>
                                    <?php else: ?>
                                    -
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?= $total ?></td>
                                <td class="text-center">
                                    <span class="badge <?= $status_class ?>"><?= $status_text ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            
                            <?php if (count($mapel_array) == 0): ?>
                            <tr>
                                <td colspan="7" class="text-center py-3">Belum ada mata pelajaran</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="table-secondary">
                            <tr>
                                <th colspan="2" class="text-end">Total:</th>
                                <th class="text-center"><?= count($mapel_array) ?> Mapel</th>
                                <th class="text-center"><?= $total_sudah ?></th>
                                <th class="text-center"><?= $total_belum ?></th>
                                <th></th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Legend -->
                <div class="mt-3">
                    <small>
                        <span class="badge bg-success">Lengkap</span> Semua siswa sudah dinilai &nbsp;
                        <span class="badge bg-warning">x/y</span> Sebagian sudah dinilai &nbsp;
                        <span class="badge bg-danger">Belum Ada</span> Belum ada nilai (klik untuk lihat siswa)
                    </small>
                </div>
                <?php endif; ?>
                
                <?php else: ?>
                <div class="alert alert-info">
                    <i class="bi bi-info-circle"></i> Silakan pilih Jenis Nilai untuk melihat rekap mata pelajaran.
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php endif; ?>
    </div>

    <!-- Modal Siswa Belum Nilai -->
    <div class="modal fade" id="siswaBelumNilaiModal" tabindex="-1" aria-labelledby="siswaBelumNilaiModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title" id="siswaBelumNilaiModalLabel">
                        <i class="bi bi-exclamation-triangle"></i> Siswa Belum Ada Nilai
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3 p-3 bg-light rounded">
                        <strong><i class="bi bi-book"></i> Mata Pelajaran: </strong> 
                        <span id="modalMapelName" class="fw-bold text-primary"></span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover table-bordered" id="tableSiswaBelumNilai">
                            <thead class="table-dark">
                                <tr>
                                    <th class="text-center" style="width: 50px;">No</th>
                                    <th>Nama Siswa</th>
                                    <th>Kelas</th>
                                </tr>
                            </thead>
                            <tbody id="tableSiswaBelumNilaiBody">
                                <tr>
                                    <td colspan="3" class="text-center py-4">
                                        <div class="spinner-border text-primary" role="status">
                                            <span class="visually-hidden">Loading...</span>
                                        </div>
                                        <p class="mt-2">Memuat data...</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="bi bi-x-circle"></i> Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Handle modal show event
        document.getElementById('siswaBelumNilaiModal').addEventListener('show.bs.modal', function(event) {
            const button = event.relatedTarget;
            
            const idMapel = button.getAttribute('data-id-mapel');
            const namaMapel = button.getAttribute('data-nama-mapel');
            const idJenis = button.getAttribute('data-id-jenis');
            const kelasIds = button.getAttribute('data-kelas-ids');
            const tahun = button.getAttribute('data-tahun');
            
            // Set modal title
            document.getElementById('modalMapelName').textContent = namaMapel;
            
            // Show loading
            const tbody = document.getElementById('tableSiswaBelumNilaiBody');
            tbody.innerHTML = '<tr><td colspan="3" class="text-center py-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div><p class="mt-2">Memuat data...</p></td></tr>';
            
            // Fetch data
            const url = `get_siswa_belum_nilai.php?id_mapel=${idMapel}&id_jenis=${idJenis}&kelas_ids=${kelasIds}&tahun=${tahun}`;
            
            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        tbody.innerHTML = `<tr><td colspan="3" class="text-center text-danger py-3">${data.error}</td></tr>`;
                        return;
                    }
                    
                    if (data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="3" class="text-center py-3">Tidak ada siswa tanpa nilai</td></tr>';
                        return;
                    }
                    
                    let html = '';
                    data.forEach((siswa, index) => {
                        html += `<tr>
                            <td class="text-center">${index + 1}</td>
                            <td>${siswa.nama_siswa}</td>
                            <td>${siswa.kelas}</td>
                        </tr>`;
                    });
                    tbody.innerHTML = html;
                })
                .catch(error => {
                    console.error('Error:', error);
                    tbody.innerHTML = '<tr><td colspan="3" class="text-center text-danger py-3">Terjadi kesalahan saat memuat data</td></tr>';
                });
        });
    </script>
</body>
</html>


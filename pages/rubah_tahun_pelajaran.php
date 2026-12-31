<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../login.php');
    exit;
}

include_once '../config/koneksi.php';

$message = '';
$message_type = '';

// Get current tahun pelajaran values from tb_nilai_us
$tahun_result = $conn->query("SELECT DISTINCT tahun_pelajaran, COUNT(*) as total FROM tb_nilai_us GROUP BY tahun_pelajaran ORDER BY tahun_pelajaran DESC");
$tahun_list = [];
if ($tahun_result) {
    while ($row = $tahun_result->fetch_assoc()) {
        $tahun_list[] = $row;
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'update') {
        $tahun_lama = $_POST['tahun_lama'] ?? '';
        $tahun_baru = $_POST['tahun_baru'] ?? '';
        
        if (empty($tahun_lama) || empty($tahun_baru)) {
            $message = 'Tahun pelajaran lama dan baru wajib diisi!';
            $message_type = 'danger';
        } elseif ($tahun_lama === $tahun_baru) {
            $message = 'Tahun pelajaran lama dan baru tidak boleh sama!';
            $message_type = 'warning';
        } else {
            // Count records to be updated
            $count_result = $conn->query("SELECT COUNT(*) as total FROM tb_nilai_us WHERE tahun_pelajaran = '" . $conn->real_escape_string($tahun_lama) . "'");
            $count_row = $count_result->fetch_assoc();
            $records_to_update = $count_row['total'];
            
            // Get all (id_siswa, id_mapel) pairs from tahun_lama
            $pairs_to_update = [];
            $pairs_result = $conn->query("SELECT DISTINCT id_siswa, id_mapel FROM tb_nilai_us WHERE tahun_pelajaran = '" . $conn->real_escape_string($tahun_lama) . "'");
            if ($pairs_result) {
                while ($row = $pairs_result->fetch_assoc()) {
                    $pairs_to_update[] = $row;
                }
            }
            
            $deleted_conflicts = 0;
            
            // Delete records that would cause duplicate key conflict
            // (same id_siswa, id_mapel that already exist with tahun_baru)
            if (!empty($pairs_to_update)) {
                foreach ($pairs_to_update as $pair) {
                    $delete_sql = "DELETE FROM tb_nilai_us WHERE id_siswa = " . intval($pair['id_siswa']) . " 
                                  AND id_mapel = " . intval($pair['id_mapel']) . " 
                                  AND tahun_pelajaran = '" . $conn->real_escape_string($tahun_baru) . "'";
                    $conn->query($delete_sql);
                    $deleted_conflicts += $conn->affected_rows;
                }
            }
            
            // Now update the remaining records
            $stmt = $conn->prepare("UPDATE tb_nilai_us SET tahun_pelajaran = ? WHERE tahun_pelajaran = ?");
            $stmt->bind_param("ss", $tahun_baru, $tahun_lama);
            
            if ($stmt->execute()) {
                $updated_count = $stmt->affected_rows;
                $message = "Berhasil mengubah $updated_count record dari '$tahun_lama' menjadi '$tahun_baru'!";
                if ($deleted_conflicts > 0) {
                    $message .= " ($deleted_conflicts data duplikat dihapus)";
                }
                $message_type = 'success';
                
                // Refresh the tahun list
                $tahun_result = $conn->query("SELECT DISTINCT tahun_pelajaran, COUNT(*) as total FROM tb_nilai_us GROUP BY tahun_pelajaran ORDER BY tahun_pelajaran DESC");
                $tahun_list = [];
                if ($tahun_result) {
                    while ($row = $tahun_result->fetch_assoc()) {
                        $tahun_list[] = $row;
                    }
                }
            } else {
                $message = 'Gagal mengubah tahun pelajaran: ' . $conn->error;
                $message_type = 'danger';
            }
            $stmt->close();
        }
    }
    
    if ($_POST['action'] === 'update_all') {
        $tahun_baru = $_POST['tahun_baru_all'] ?? '';
        
        if (empty($tahun_baru)) {
            $message = 'Tahun pelajaran baru wajib diisi!';
            $message_type = 'danger';
        } else {
            // Get all distinct (id_siswa, id_mapel) pairs that already exist with tahun_baru
            $existing_pairs = [];
            $existing_result = $conn->query("SELECT DISTINCT id_siswa, id_mapel FROM tb_nilai_us WHERE tahun_pelajaran = '" . $conn->real_escape_string($tahun_baru) . "'");
            if ($existing_result) {
                while ($row = $existing_result->fetch_assoc()) {
                    $existing_pairs[] = $row;
                }
            }
            
            $deleted_conflicts = 0;
            
            // If there are existing pairs with tahun_baru, delete duplicates from other tahun
            if (!empty($existing_pairs)) {
                foreach ($existing_pairs as $pair) {
                    $delete_sql = "DELETE FROM tb_nilai_us WHERE id_siswa = " . intval($pair['id_siswa']) . " 
                                  AND id_mapel = " . intval($pair['id_mapel']) . " 
                                  AND tahun_pelajaran != '" . $conn->real_escape_string($tahun_baru) . "'";
                    $conn->query($delete_sql);
                    $deleted_conflicts += $conn->affected_rows;
                }
            }
            
            // Now update all records
            $stmt = $conn->prepare("UPDATE tb_nilai_us SET tahun_pelajaran = ?");
            $stmt->bind_param("s", $tahun_baru);
            
            if ($stmt->execute()) {
                $updated_count = $stmt->affected_rows;
                $message = "Berhasil mengubah $updated_count record menjadi '$tahun_baru'!";
                if ($deleted_conflicts > 0) {
                    $message .= " ($deleted_conflicts data duplikat dihapus)";
                }
                $message_type = 'success';
                
                // Refresh the tahun list
                $tahun_result = $conn->query("SELECT DISTINCT tahun_pelajaran, COUNT(*) as total FROM tb_nilai_us GROUP BY tahun_pelajaran ORDER BY tahun_pelajaran DESC");
                $tahun_list = [];
                if ($tahun_result) {
                    while ($row = $tahun_result->fetch_assoc()) {
                        $tahun_list[] = $row;
                    }
                }
            } else {
                $message = 'Gagal mengubah tahun pelajaran: ' . $conn->error;
                $message_type = 'danger';
            }
            $stmt->close();
        }
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rubah Tahun Pelajaran - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px 0;
        }
        .card {
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            border: none;
        }
        .card-header-custom {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 16px 16px 0 0 !important;
            padding: 20px 30px;
        }
        .tahun-card {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 15px 20px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-left: 4px solid #667eea;
        }
        .tahun-card .tahun-name {
            font-weight: 600;
            font-size: 18px;
        }
        .tahun-card .tahun-count {
            background: #667eea;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-weight: 500;
        }
        .btn-lg {
            padding: 12px 30px;
            font-size: 16px;
        }
        .alert {
            border-radius: 12px;
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <div class="card">
            <div class="card-header-custom d-flex justify-content-between align-items-center">
                <div>
                    <a href="../dashboard/admin.php" class="btn btn-light btn-sm">
                        <i class="bi bi-arrow-left"></i> Kembali
                    </a>
                </div>
                <h3 class="mb-0"><i class="bi bi-calendar-range"></i> Rubah Tahun Pelajaran</h3>
                <div style="width: 100px;"></div>
            </div>
            
            <div class="card-body p-4">
                <?php if ($message): ?>
                <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                    <i class="bi bi-<?= $message_type === 'success' ? 'check-circle' : ($message_type === 'danger' ? 'exclamation-circle' : 'info-circle') ?>"></i>
                    <?= $message ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <!-- Current Tahun Pelajaran -->
                <div class="mb-4">
                    <h4><i class="bi bi-list-ol"></i> Tahun Pelajaran Saat Ini di tb_nilai_us</h4>
                    <p class="text-muted">Berikut adalah tahun pelajaran yang ada di tabel nilai US:</p>
                    
                    <?php if (empty($tahun_list)): ?>
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i> Tidak ada data di tabel tb_nilai_us
                        </div>
                    <?php else: ?>
                        <?php foreach ($tahun_list as $tahun): ?>
                        <div class="tahun-card">
                            <span class="tahun-name"><?= htmlspecialchars($tahun['tahun_pelajaran']) ?></span>
                            <span class="tahun-count"><?= $tahun['total'] ?> data</span>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <hr class="my-4">
                
                <!-- Update Specific Tahun -->
                <div class="mb-4">
                    <h4><i class="bi bi-pencil-square"></i> Rubah Tahun Pelajaran Tertentu</h4>
                    <p class="text-muted">Pilih tahun pelajaran lama dan ganti menjadi tahun pelajaran baru:</p>
                    
                    <form method="POST" class="card p-4">
                        <input type="hidden" name="action" value="update">
                        
                        <div class="row">
                            <div class="col-md-5 mb-3">
                                <label for="tahun_lama" class="form-label fs-5">Pilih Tahun Pelajaran Lama</label>
                                <select class="form-select form-select-lg" id="tahun_lama" name="tahun_lama" required>
                                    <option value="">-- Pilih Tahun Pelajaran --</option>
                                    <?php foreach ($tahun_list as $tahun): ?>
                                    <option value="<?= htmlspecialchars($tahun['tahun_pelajaran']) ?>">
                                        <?= htmlspecialchars($tahun['tahun_pelajaran']) ?> (<?= $tahun['total'] ?> data)
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 d-flex align-items-center justify-content-center">
                                <i class="bi bi-arrow-right fs-3 text-muted"></i>
                            </div>
                            <div class="col-md-5 mb-3">
                                <label for="tahun_baru" class="form-label fs-5">Tahun Pelajaran Baru</label>
                                <input type="text" class="form-control form-control-lg" id="tahun_baru" name="tahun_baru" 
                                       placeholder="Contoh: 2025/2026" required pattern="^\d{4}/\d{4}$"
                                       title="Format: TAHUN/TAHUN (Contoh: 2025/2026)">
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary btn-lg" onclick="return confirm('Apakah Anda yakin ingin mengubah tahun pelajaran?')">
                            <i class="bi bi-check-circle"></i> Rubah Tahun Pelajaran
                        </button>
                    </form>
                </div>
                
                <hr class="my-4">
                
                <!-- Update All Records -->
                <div class="mb-4">
                    <h4><i class="bi bi-arrow-repeat"></i> Rubah Semua Tahun Pelajaran</h4>
                    <p class="text-muted">Mengubah semua data tahun pelajaran menjadi satu nilai yang sama:</p>
                    
                    <form method="POST" class="card p-4">
                        <input type="hidden" name="action" value="update_all">
                        
                        <div class="mb-3">
                            <label for="tahun_baru_all" class="form-label fs-5">Tahun Pelajaran Baru</label>
                            <input type="text" class="form-control form-control-lg" id="tahun_baru_all" name="tahun_baru_all" 
                                   placeholder="Contoh: 2025/2026" required pattern="^\d{4}/\d{4}$"
                                   title="Format: TAHUN/TAHUN (Contoh: 2025/2026)">
                        </div>
                        
                        <button type="submit" class="btn btn-warning btn-lg" onclick="return confirm('Apakah Anda yakin ingin mengubah SEMUA tahun pelajaran? Tindakan ini tidak dapat dibatalkan!')">
                            <i class="bi bi-exclamation-triangle"></i> Rubah Semua Data
                        </button>
                    </form>
                </div>
                
                <div class="mt-4">
                    <a href="../dashboard/admin.php" class="btn btn-secondary btn-lg">
                        <i class="bi bi-arrow-left"></i> Kembali ke Dashboard
                    </a>
                </div>
            </div>
        </div>
        
        <div class="text-center mt-3 text-white">
            <small>Database: epoin2025 | Tabel: tb_nilai_us</small>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

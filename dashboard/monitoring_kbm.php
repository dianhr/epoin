<?php
session_start();
include '../config/koneksi.php';

// Proteksi role: hanya admin
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// Handle success message from URL parameter
if (isset($_GET['success'])) {
    $success = urldecode($_GET['success']);
}

// Ambil data guru
$guru = [];
$resultGuru = $conn->query("SELECT id_guru, nama_guru FROM guru ORDER BY nama_guru");
while ($row = $resultGuru->fetch_assoc()) {
    $guru[] = $row;
}

// Ambil data pelajaran
$pelajaran = [];
$resultPelajaran = $conn->query("SELECT id_mapel as id_pelajaran, nama_mapel as nama_pelajaran FROM mapel ORDER BY nama_mapel");
while ($row = $resultPelajaran->fetch_assoc()) {
    $pelajaran[] = $row;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_new_pelajaran'])) {
        // Handle add new pelajaran
        $nama_pelajaran = trim($_POST['nama_pelajaran_baru']);
        if (!empty($nama_pelajaran)) {
            // Check if pelajaran already exists
            $checkStmt = $conn->prepare("SELECT id_mapel FROM mapel WHERE nama_mapel = ?");
            $checkStmt->bind_param("s", $nama_pelajaran);
            $checkStmt->execute();
            if ($checkStmt->get_result()->num_rows == 0) {
                // Insert new pelajaran
                $insertStmt = $conn->prepare("INSERT INTO mapel (nama_mapel) VALUES (?)");
                $insertStmt->bind_param("s", $nama_pelajaran);
                if ($insertStmt->execute()) {
                    $new_id = $conn->insert_id;
                    $success = "Pelajaran baru berhasil ditambahkan.";
                    // Return JSON response for AJAX
                    if (isset($_POST['ajax'])) {
                        header('Content-Type: application/json');
                        echo json_encode(['success' => true, 'id' => $new_id, 'name' => $nama_pelajaran]);
                        exit;
                    }
                } else {
                    $error = "Gagal menambahkan pelajaran baru: " . $insertStmt->error;
                }
                $insertStmt->close();
            } else {
                $error = "Pelajaran sudah ada dalam database.";
            }
            $checkStmt->close();
        } else {
            $error = "Nama pelajaran tidak boleh kosong.";
        }
    } elseif (isset($_POST['delete_id'])) {
        // Handle delete action
        $delete_id = $_POST['delete_id'];
        $stmt = $conn->prepare("DELETE FROM monitoring_kbm WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $delete_id);
            if ($stmt->execute()) {
                $success = "Data monitoring KBM berhasil dihapus.";
            } else {
                $error = "Gagal menghapus data: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $error = "Gagal mempersiapkan query: " . $conn->error;
        }
    } elseif (isset($_POST['edit_id'])) {
        // Handle edit action - populate form with existing data
        $edit_id = $_POST['edit_id'];
        $stmt = $conn->prepare("SELECT m.*, g.nama_guru, p.nama_mapel FROM monitoring_kbm m JOIN guru g ON m.id_guru = g.id_guru JOIN mapel p ON m.id_pelajaran = p.id_mapel WHERE m.id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $edit_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $edit_data = $result->fetch_assoc();
                // Data will be used to populate form
            }
            $stmt->close();
        } else {
            $error = "Gagal mempersiapkan query edit: " . $conn->error;
        }
    } else {
        // Handle add/update action
        $id_guru = $_POST['id_guru'];
        $ruangan = $_POST['ruangan'];
        $id_pelajaran = $_POST['id_pelajaran'];
        $status = $_POST['status'];
        $nama_tugas = isset($_POST['nama_tugas']) ? $_POST['nama_tugas'] : null;
        $tanggal = date('Y-m-d H:i:s');
        $edit_id = isset($_POST['edit_id']) ? $_POST['edit_id'] : null;

        // Validasi input
        if (empty($id_guru) || !is_numeric($id_guru)) {
            $error = "Guru harus dipilih dari daftar autocomplete.";
        } elseif (empty($id_pelajaran) || !is_numeric($id_pelajaran)) {
            $error = "Pelajaran harus dipilih dari daftar autocomplete.";
        } elseif (empty($ruangan)) {
            $error = "Ruangan tidak boleh kosong.";
        } elseif (!in_array($status, ['Hadir', 'Tidak Hadir', 'Tugas', 'Terlambat'])) {
            $error = "Status tidak valid.";
        } else {
            // Cek apakah id_guru ada di tabel guru
            $checkGuru = $conn->prepare("SELECT id_guru FROM guru WHERE id_guru = ?");
            $checkGuru->bind_param("i", $id_guru);
            $checkGuru->execute();
            if ($checkGuru->get_result()->num_rows == 0) {
                $error = "Guru yang dipilih tidak ditemukan.";
            } else {
                // Cek apakah id_pelajaran ada di tabel mapel
                $checkPelajaran = $conn->prepare("SELECT id_mapel FROM mapel WHERE id_mapel = ?");
                $checkPelajaran->bind_param("i", $id_pelajaran);
                $checkPelajaran->execute();
                if ($checkPelajaran->get_result()->num_rows == 0) {
                    $error = "Pelajaran yang dipilih tidak ditemukan.";
                } else {
                    if ($edit_id) {
                        // Update existing record
                        $stmt = $conn->prepare("UPDATE monitoring_kbm SET id_guru = ?, ruangan = ?, id_pelajaran = ?, status = ?, nama_tugas = ? WHERE id = ?");
                        if ($stmt) {
                            $stmt->bind_param("isisii", $id_guru, $ruangan, $id_pelajaran, $status, $nama_tugas, $edit_id);
                            $message = "Data monitoring KBM berhasil diperbarui.";
                        } else {
                            $error = "Gagal mempersiapkan query update: " . $conn->error;
                        }
                    } else {
                        // Insert new record
                        $stmt = $conn->prepare("INSERT INTO monitoring_kbm (id_guru, ruangan, id_pelajaran, status, nama_tugas, tanggal) VALUES (?, ?, ?, ?, ?, ?)");
                        if ($stmt) {
                            $stmt->bind_param("isisss", $id_guru, $ruangan, $id_pelajaran, $status, $nama_tugas, $tanggal);
                            $message = "Data monitoring KBM berhasil disimpan.";
                        } else {
                            $error = "Gagal mempersiapkan query insert: " . $conn->error;
                        }
                    }

                    if ($stmt->execute()) {
                        // Redirect to prevent form resubmission on refresh
                        header("Location: monitoring_kbm.php?success=" . urlencode($message));
                        exit;
                    } else {
                        $error_msg = $stmt->error;
                        // Jika ada foreign key constraint error, coba recreate table
                        if (strpos($error_msg, 'foreign key constraint') !== false || strpos($error_msg, 'REFERENCES `tb_pelajaran`') !== false) {
                            $dropTable = "DROP TABLE IF EXISTS monitoring_kbm;";
                            $conn->query($dropTable);

                            $createTable = "CREATE TABLE monitoring_kbm (
                                id INT(11) NOT NULL AUTO_INCREMENT,
                                id_guru INT(11) NOT NULL,
                                ruangan VARCHAR(255) NOT NULL,
                                id_pelajaran INT(11) NOT NULL,
                                status ENUM('Hadir','Tidak Hadir','Tugas','Terlambat') NOT NULL,
                                nama_tugas VARCHAR(255) DEFAULT NULL,
                                tanggal DATE NOT NULL,
                                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                                PRIMARY KEY (id),
                                FOREIGN KEY (id_guru) REFERENCES guru(id_guru),
                                FOREIGN KEY (id_pelajaran) REFERENCES mapel(id_mapel)
                            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

                            if ($conn->query($createTable) === TRUE) {
                                // Retry the insert after recreating table
                                if ($stmt->execute()) {
                                    header("Location: monitoring_kbm.php?success=" . urlencode($message));
                                    exit;
                                } else {
                                    $error = "Gagal menyimpan data setelah recreate table: " . $stmt->error;
                                }
                            } else {
                                $error = "Gagal recreate tabel: " . $conn->error;
                            }
                        } else {
                            $error = "Gagal menyimpan data: " . $error_msg;
                        }
                    }
                    $stmt->close();
                }
                $checkPelajaran->close();
            }
            $checkGuru->close();
        }
    }
}

// Ambil data monitoring KBM untuk ditampilkan
$monitoring = [];
$resultMonitoring = $conn->query("SELECT m.*, g.nama_guru, p.nama_mapel as nama_pelajaran FROM monitoring_kbm m JOIN guru g ON m.id_guru = g.id_guru JOIN mapel p ON m.id_pelajaran = p.id_mapel ORDER BY m.tanggal DESC");
if ($resultMonitoring) {
    while ($row = $resultMonitoring->fetch_assoc()) {
        $monitoring[] = $row;
    }
} else {
    // Jika tabel belum ada atau ada error, buat tabel dengan foreign key yang benar
    $dropTable = "DROP TABLE IF EXISTS monitoring_kbm;";
    $conn->query($dropTable);

    $createTable = "CREATE TABLE monitoring_kbm (
        id INT(11) NOT NULL AUTO_INCREMENT,
        id_guru INT(11) NOT NULL,
        ruangan VARCHAR(255) NOT NULL,
        id_pelajaran INT(11) NOT NULL,
        status ENUM('Hadir','Tidak Hadir','Tugas','Terlambat') NOT NULL,
        nama_tugas VARCHAR(255) DEFAULT NULL,
        tanggal DATE NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        FOREIGN KEY (id_guru) REFERENCES guru(id_guru),
        FOREIGN KEY (id_pelajaran) REFERENCES mapel(id_mapel)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
    if ($conn->query($createTable) === TRUE) {
        $success = "Tabel monitoring_kbm berhasil dibuat.";
    } else {
        $error = "Gagal membuat tabel: " . $conn->error;
    }
}

// Pastikan kolom created_at ada di tabel
$alterTable = "ALTER TABLE monitoring_kbm ADD COLUMN IF NOT EXISTS created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;";
$conn->query($alterTable);

// Base URL untuk AJAX
$baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring KBM</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
        }

        .container-fluid {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        .page-header {
            background: linear-gradient(135deg, #007bff, #0056b3);
            color: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 30px;
            text-align: center;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }

        .page-header h1 {
            margin: 0;
            font-weight: 600;
            font-size: 2.2rem;
        }

        .back-btn {
            margin-bottom: 20px;
        }

        .card {
            background: white;
            border: 1px solid #e9ecef;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            margin-bottom: 25px;
            overflow: hidden;
        }

        .card-header {
            background: #f8f9fa;
            border-bottom: 1px solid #e9ecef;
            padding: 20px;
            font-weight: 600;
            color: #495057;
            font-size: 1.1rem;
        }

        .form-label {
            font-weight: 500;
            color: #495057;
            margin-bottom: 8px;
        }

        .form-control, .form-select {
            border: 1px solid #ced4da;
            border-radius: 8px;
            padding: 12px 16px;
            font-size: 1rem;
            transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
        }

        .form-control:focus, .form-select:focus {
            border-color: #007bff;
            box-shadow: 0 0 0 0.2rem rgba(0,123,255,0.25);
        }

        .btn-primary {
            background-color: #007bff;
            border-color: #007bff;
            border-radius: 8px;
            padding: 12px 24px;
            font-weight: 500;
            transition: all 0.15s ease-in-out;
        }

        .btn-primary:hover {
            background-color: #0056b3;
            border-color: #0056b3;
            transform: translateY(-1px);
        }

        .btn-secondary {
            background-color: #6c757d;
            border-color: #6c757d;
            border-radius: 8px;
            padding: 10px 20px;
            font-weight: 500;
        }

        .table {
            margin-bottom: 0;
        }

        .table thead th {
            background-color: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
            font-weight: 600;
            color: #495057;
            padding: 15px;
            font-size: 0.9rem;
        }

        .table tbody td {
            padding: 12px 15px;
            border-top: 1px solid #dee2e6;
            vertical-align: middle;
        }

        .table tbody tr:hover {
            background-color: #f8f9fa;
        }

        .alert {
            border-radius: 8px;
            border: none;
            font-weight: 500;
        }

        .autocomplete-suggestions {
            position: absolute;
            z-index: 1000;
            width: 100%;
            max-height: 200px;
            overflow-y: auto;
            border: 1px solid #ced4da;
            border-radius: 8px;
            background: white;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }

        .autocomplete-suggestions .list-group-item {
            border: none;
            padding: 10px 15px;
            cursor: pointer;
            transition: background-color 0.15s ease-in-out;
        }

        .autocomplete-suggestions .list-group-item:hover {
            background-color: #f8f9fa;
        }

        .status-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .status-hadir {
            background-color: #d4edda;
            color: #155724;
        }

        .status-tidak-hadir {
            background-color: #f8d7da;
            color: #721c24;
        }

        .status-terlambat {
            background-color: #fff3cd;
            color: #856404;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.5;
        }

        @media (max-width: 768px) {
            .container-fluid {
                padding: 15px;
            }

            .page-header {
                padding: 20px;
                margin-bottom: 20px;
            }

            .page-header h1 {
                font-size: 1.8rem;
            }

            .card-header {
                padding: 15px;
                font-size: 1rem;
            }

            .form-control, .form-select {
                padding: 10px 12px;
                font-size: 0.95rem;
            }

            .btn {
                width: 100%;
                margin-bottom: 10px;
            }

            .table-responsive {
                font-size: 0.85rem;
            }

            .table th, .table td {
                padding: 8px 10px;
            }
        }

        @media (max-width: 576px) {
            .container-fluid {
                padding: 10px;
            }

            .page-header {
                padding: 15px;
                margin-bottom: 15px;
            }

            .page-header h1 {
                font-size: 1.5rem;
            }

            .card {
                margin-bottom: 20px;
            }

            .card-header {
                padding: 12px 15px;
                font-size: 0.95rem;
            }

            .form-control, .form-select {
                padding: 8px 10px;
                font-size: 0.9rem;
            }

            .table th, .table td {
                padding: 6px 8px;
                font-size: 0.8rem;
            }
        }
    </style>
</head>
<body>
    <div class="container-fluid main-container">
        <div class="page-header">
            <h1><i class="bi bi-clipboard-check me-3"></i>Monitoring KBM</h1>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap">
            <div></div>
            <a href="admin.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left me-2"></i>Kembali ke Dashboard
            </a>
        </div>

        <?php if (isset($success)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i><?= $success ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i><?= $error ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="card mb-4">
            <div class="card-header">
                <i class="bi bi-plus-circle me-2"></i>Tambah Data Monitoring KBM
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label for="ruangan" class="form-label">
                            <i class="bi bi-building me-1"></i>Ruangan
                        </label>
                        <input type="text" name="ruangan" id="ruangan" class="form-control" placeholder="Masukkan ruangan" required>
                    </div>
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="id_guru" class="form-label">
                                <i class="bi bi-person-fill me-1"></i>Guru
                            </label>
                            <select name="id_guru" id="id_guru" class="form-select" required>
                                <option value="">Pilih Guru</option>
                                <?php foreach ($guru as $g): ?>
                                    <option value="<?= $g['id_guru'] ?>"><?= htmlspecialchars($g['nama_guru']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="pelajaran_search" class="form-label">
                                <i class="bi bi-book me-1"></i>Pelajaran
                            </label>
                            <input type="text" name="pelajaran_search" id="pelajaran_search" class="form-control" placeholder="Ketik nama pelajaran..." required autocomplete="off">
                            <input type="hidden" name="id_pelajaran" id="id_pelajaran">
                            <div id="pelajaran_suggestions" class="autocomplete-suggestions" style="display: none;"></div>
                        </div>
                    </div>
                    <div class="row g-3 mt-2">
                        <div class="col-12 col-md-6">
                            <label for="status" class="form-label">
                                <i class="bi bi-check-circle me-1"></i>Status
                            </label>
                            <select name="status" id="status" class="form-select" required>
                                <option value="">Pilih Status</option>
                                <option value="Hadir">✅ Hadir</option>
                                <option value="Tidak Hadir">❌ Tidak Hadir</option>
                                <option value="Tugas">📚 Tugas</option>
                                <option value="Terlambat">⏰ Terlambat</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="nama_tugas" class="form-label">
                                <i class="bi bi-pencil me-1"></i>Nama Tugas (Opsional)
                            </label>
                            <input type="text" name="nama_tugas" id="nama_tugas" class="form-control" placeholder="Masukkan nama tugas jika ada">
                        </div>
                    </div>

                    <div class="d-grid gap-2 d-md-flex justify-content-md-end mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-2"></i>Simpan Data
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <i class="bi bi-table me-2"></i>Data Monitoring KBM
            </div>
            <div class="card-body p-0">
                <div class="table-responsive" style="overflow-x: auto;">
                    <table class="table table-hover mb-0" style="min-width: 800px;">
                        <thead>
                            <tr>
                                <th class="text-center">#</th>
                                <th><i class="bi bi-person d-md-none me-1"></i>Guru : Pelajaran : Ruang</th>
                                <th><i class="bi bi-calendar d-md-none me-1"></i>Tanggal : Status</th>
                                <th class="text-center"><i class="bi bi-gear me-1"></i>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($monitoring)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-5">
                                    <i class="bi bi-info-circle text-muted" style="font-size: 3rem;"></i>
                                    <p class="text-muted mt-3">Belum ada data monitoring KBM</p>
                                </td>
                            </tr>
                            <?php else: ?>
                                <?php $no=1; foreach ($monitoring as $m): ?>
                                <tr>
                                    <td class="text-center fw-bold"><?= $no++; ?></td>
                                    <td>
                                        <i class="bi bi-person-fill text-primary me-2 d-none d-md-inline"></i>
                                        <div class="fw-bold"><?= htmlspecialchars($m['nama_guru']) ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($m['nama_pelajaran']) ?> - <?= htmlspecialchars($m['ruangan']) ?></small>
                                    </td>
                                    <td>
                                        <small class="text-muted">
                                            <i class="bi bi-calendar-event-fill text-primary me-1 d-none d-md-inline"></i>
                                            <?= date('d/m/Y H:i', strtotime($m['created_at'] ?? $m['tanggal'])) ?>
                                        </small>
                                        <span class="text-muted ms-2">:</span>
                                        <?php
                                        $statusClass = '';
                                        $statusIcon = '';
                                        switch($m['status']) {
                                            case 'Hadir':
                                                $statusClass = 'text-success';
                                                $statusIcon = 'bi-check-circle-fill';
                                                break;
                                            case 'Tidak Hadir':
                                                $statusClass = 'text-danger';
                                                $statusIcon = 'bi-x-circle-fill';
                                                break;
                                            case 'Tugas':
                                                $statusClass = 'text-primary';
                                                $statusIcon = 'bi-book-fill';
                                                break;
                                            case 'Terlambat':
                                                $statusClass = 'text-warning';
                                                $statusIcon = 'bi-clock-fill';
                                                break;
                                        }
                                        ?>
                                        <span class="<?= $statusClass ?> ms-2">
                                            <i class="bi <?= $statusIcon ?> me-1"></i>
                                            <?= htmlspecialchars($m['status']) ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group" role="group">
                                            <button type="button" class="btn btn-sm btn-warning edit-btn" data-id="<?= $m['id'] ?>" title="Edit">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-danger delete-btn" data-id="<?= $m['id'] ?>" data-nama="<?= htmlspecialchars($m['nama_guru']) ?>" title="Hapus">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(document).ready(function() {
    $('#pelajaran_search').on('input', function() {
        var query = $(this).val();
        if (query.length >= 2) {
            $.ajax({
                url: '../autocomplete/mapel_search.php',
                method: 'GET',
                data: { term: query },
                success: function(data) {
                    var suggestions = JSON.parse(data);
                    var suggestionsHtml = '';
                    if (suggestions.length > 0) {
                        suggestions.forEach(function(pelajaran) {
                            suggestionsHtml += '<a href="#" class="list-group-item list-group-item-action pelajaran-suggestion" data-id="' + pelajaran.value + '" data-name="' + pelajaran.label + '">' + pelajaran.label + '</a>';
                        });
                    } else {
                        suggestionsHtml = '<a href="#" class="list-group-item list-group-item-action add-new-pelajaran" data-name="' + query + '"><i class="bi bi-plus-circle me-2"></i>Tambah pelajaran baru: "' + query + '"</a>';
                    }
                    $('#pelajaran_suggestions').html(suggestionsHtml).show();
                },
                error: function(xhr, status, error) {
                    console.log('AJAX Error:', error);
                }
            });
        } else {
            $('#pelajaran_suggestions').hide();
        }
    });

    $(document).on('click', '.pelajaran-suggestion', function(e) {
        e.preventDefault();
        var id = $(this).data('id');
        var name = $(this).data('name');
        $('#pelajaran_search').val(name);
        $('#id_pelajaran').val(id);
        $('#pelajaran_suggestions').hide();
    });

    $(document).on('click', '.add-new-pelajaran', function(e) {
        e.preventDefault();
        var name = $(this).data('name');
        if (confirm('Apakah Anda yakin ingin menambahkan pelajaran baru: "' + name + '"?')) {
            $.ajax({
                url: 'monitoring_kbm.php',
                method: 'POST',
                data: {
                    add_new_pelajaran: true,
                    nama_pelajaran_baru: name,
                    ajax: true
                },
                success: function(data) {
                    var response = JSON.parse(data);
                    if (response.success) {
                        $('#pelajaran_search').val(response.name);
                        $('#id_pelajaran').val(response.id);
                        $('#pelajaran_suggestions').hide();
                        alert('Pelajaran baru berhasil ditambahkan!');
                    } else {
                        alert('Gagal menambahkan pelajaran baru.');
                    }
                },
                error: function(xhr, status, error) {
                    console.log('AJAX Error:', error);
                    alert('Terjadi kesalahan saat menambahkan pelajaran baru.');
                }
            });
        }
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('#pelajaran_search, #pelajaran_suggestions').length) {
            $('#pelajaran_suggestions').hide();
        }
    });

    // Handle delete button click
    $(document).on('click', '.delete-btn', function() {
        var id = $(this).data('id');
        var nama = $(this).data('nama');

        if (confirm('Apakah Anda yakin ingin menghapus data monitoring KBM untuk guru ' + nama + '?')) {
            // Create a form to submit delete request
            var form = $('<form method="POST">');
            form.append('<input type="hidden" name="delete_id" value="' + id + '">');
            $('body').append(form);
            form.submit();
        }
    });
});
</script>
</body>
</html>

<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Handle form submissions
$message = '';
$error = '';

// Tambah mapel baru
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['tambah_mapel'])) {
    $nama_mapel = trim($_POST['nama_mapel']);
    $id_juran = !empty($_POST['id_jusan']) ? intval($_POST['id_jusan']) : NULL;
    
    if (empty($nama_mapel)) {
        $error = "Nama mata pelajaran tidak boleh kosong!";
    } else {
        // Get max urutan + 1
        $maxUrutan = $conn->query("SELECT MAX(urutan) as max_urutan FROM mapel")->fetch_assoc();
        $urutan = ($maxUrutan['max_urutan'] ?? 0) + 1;
        
        $stmt = $conn->prepare("INSERT INTO mapel (nama_mapel, id_juran, urutan) VALUES (?, ?, ?)");
        if ($id_juran) {
            $stmt->bind_param("sii", $nama_mapel, $id_juran, $urutan);
        } else {
            $null = NULL;
            $stmt->bind_param("sii", $nama_mapel, $null, $urutan);
        }
        
        if ($stmt->execute()) {
            $message = "Mata pelajaran berhasil ditambahkan!";
        } else {
            $error = "Gagal menambahkan mata pelajaran: " . $conn->error;
        }
    }
}

// Update mapping mapel
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_mapping'])) {
    $id_mapel = intval($_POST['id_mapel']);
    $id_juran = !empty($_POST['id_jusan']) ? intval($_POST['id_jusan']) : NULL;
    
    $stmt = $conn->prepare("UPDATE mapel SET id_juran = ? WHERE id_mapel = ?");
    if ($id_juran) {
        $stmt->bind_param("ii", $id_juran, $id_mapel);
    } else {
        $null = NULL;
        $stmt->bind_param("ii", $null, $id_mapel);
    }
    
    if ($stmt->execute()) {
        $message = "Mapping mata pelajaran berhasil diupdate!";
    } else {
        $error = "Gagal mengupdate mapping: " . $conn->error;
    }
}

// Update urutan mapel
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_urutan'])) {
    $id_mapel = intval($_POST['id_mapel']);
    $urutan = intval($_POST['urutan']);
    
    $stmt = $conn->prepare("UPDATE mapel SET urutan = ? WHERE id_mapel = ?");
    $stmt->bind_param("ii", $urutan, $id_mapel);
    
    if ($stmt->execute()) {
        $message = "Urutan mata pelajaran berhasil diupdate!";
    } else {
        $error = "Gagal mengupdate urutan: " . $conn->error;
    }
}

// Hapus mapel
if (isset($_GET['hapus']) && intval($_GET['hapus']) > 0) {
    $id_mapel = intval($_GET['hapus']);
    $stmt = $conn->prepare("DELETE FROM mapel WHERE id_mapel = ?");
    $stmt->bind_param("i", $id_mapel);
    
    if ($stmt->execute()) {
        $message = "Mata pelajaran berhasil dihapus!";
    } else {
        $error = "Gagal menghapus mata pelajaran: " . $conn->error;
    }
}

// Initialize variables
$jurusan_list = [];
$mapel_by_juran = [];
$mapel_umum = [];
$total_umum = 0;
$total_juran = 0;
$counts = [];

// Get all Jurusan - gunakan tabel 'jurusan' yang BENAR (bukan 'jurisdiction')
$j_result = false;
try {
    $j_result = $conn->query("SELECT * FROM jurisdiction ORDER BY nama_juran");
    if ($j_result && $j_result !== false) {
        while ($row = $j_result->fetch_assoc()) {
            $jurusan_list[$row['id_juran']] = $row['nama_juran'];
        }
    }
} catch (Exception $e) {
    $error = "Tabel Jurisdiction tidak ditemukan: " . $e->getMessage();
}

// Get all mapel with their jurisdiction - ORDER BY urutan
// Gunakan tabel 'jurusan' yang BENAR (bukan 'jurisdiction')
$mapel_result = false;
try {
    $mapel_result = $conn->query("SELECT m.*, j.nama_juran 
        FROM mapel m 
        LEFT JOIN jurisdiction j ON m.id_juran = j.id_juran 
        ORDER BY m.urutan ASC, m.id_juran DESC, m.nama_mapel");
    
    if ($mapel_result && $mapel_result !== false) {
        while ($row = $mapel_result->fetch_assoc()) {
            if (empty($row['id_juran'])) {
                $mapel_umum[] = $row;
                $total_umum++;
            } else {
                $mapel_by_juran[$row['id_juran']][] = $row;
                $total_juran++;
                $jurusan = $row['nama_juran'] ?? 'Unknown';
                if (!isset($counts[$jurusan])) $counts[$jurusan] = 0;
                $counts[$jurusan]++;
            }
        }
    }
} catch (Exception $e) {
    $error = "Tabel mapel tidak ditemukan: " . $e->getMessage();
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mapping Mata Pelajaran per Jurusan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .jurusan-badge {
            font-size: 0.85rem;
            padding: 0.35rem 0.65rem;
        }
        .mapel-umum {
            background-color: #e7f1ff;
        }
        .mapel-juran {
            background-color: #fff3cd;
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-book"></i> Mapping Mata Pelajaran per Jurusan</h2>
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>

        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Form Tambah Mapel -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-plus"></i> Tambah Mata Pelajaran Baru</h5>
            </div>
            <div class="card-body">
                <form method="POST" class="row g-3">
                    <input type="hidden" name="tambah_mapel" value="1">
                    <div class="col-md-6">
                        <label class="form-label">Nama Mata Pelajaran</label>
                        <input type="text" name="nama_mapel" class="form-control" placeholder="Contoh: Teknik Pemesinan" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Jurusan (Kosongkan untuk Umum)</label>
                        <select name="id_jusan" class="form-select">
                            <option value="">-- Umum (Semua Jurusan) --</option>
                            <?php if (!empty($jurusan_list)): ?>
                            <?php foreach ($jurusan_list as $id => $nama): ?>
                            <option value="<?= $id ?>"><?= htmlspecialchars($nama) ?></option>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-plus"></i> Tambah
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Daftar Jurusan dengan Mapel -->
        <div class="row">
            <!-- Mapel Umum -->
            <div class="col-md-6 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-secondary text-white">
                        <h5 class="mb-0"><i class="fas fa-globe"></i> Mata Pelajaran Umum</h5>
                        <small>(Berlaku untuk semua jurisdiction)</small>
                    </div>
                    <div class="card-body">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th style="width: 80px;">Urutan</th>
                                    <th>Nama Mata Pelajaran</th>
                                    <th style="width: 180px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($mapel_umum)): ?>
                                <tr><td colspan="3" class="text-center text-muted">Belum ada mapel umum</td></tr>
                                <?php else: ?>
                                <?php foreach ($mapel_umum as $mapel): ?>
                                <tr>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="update_urutan" value="1">
                                            <input type="hidden" name="id_mapel" value="<?= $mapel['id_mapel'] ?>">
                                            <input type="number" name="urutan" value="<?= $mapel['urutan'] ?>" class="form-control form-control-sm" style="width: 60px;" onchange="this.form.submit()">
                                        </form>
                                    </td>
                                    <td><?= htmlspecialchars($mapel['nama_mapel']) ?></td>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="update_mapping" value="1">
                                            <input type="hidden" name="id_mapel" value="<?= $mapel['id_mapel'] ?>">
                                            <select name="id_jusan" class="form-select form-select-sm" onchange="this.form.submit()">
                                                <option value="">Umum</option>
                                                <?php if (!empty($jurusan_list)): ?>
                                                <?php foreach ($jurusan_list as $id => $nama): ?>
                                                <option value="<?= $id ?>"><?= htmlspecialchars($nama) ?></option>
                                                <?php endforeach; ?>
                                                <?php endif; ?>
                                            </select>
                                        </form>
                                        <a href="?hapus=<?= $mapel['id_mapel'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin hapus?')"><i class="fas fa-trash"></i></a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Mapel per Jurusan -->
            <?php if (!empty($jurusan_list)): ?>
            <?php foreach ($jurusan_list as $id_juran => $nama_juran): ?>
            <div class="col-md-6 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-warning">
                        <h5 class="mb-0"><i class="fas fa-school"></i> <?= htmlspecialchars($nama_juran) ?></h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th style="width: 80px;">Urutan</th>
                                    <th>Nama Mata Pelajaran</th>
                                    <th style="width: 180px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($mapel_by_juran[$id_juran])): ?>
                                <tr><td colspan="3" class="text-center text-muted">Belum ada mapel khusus</td></tr>
                                <?php else: ?>
                                <?php foreach ($mapel_by_juran[$id_juran] as $mapel): ?>
                                <tr>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="update_urutan" value="1">
                                            <input type="hidden" name="id_mapel" value="<?= $mapel['id_mapel'] ?>">
                                            <input type="number" name="urutan" value="<?= $mapel['urutan'] ?>" class="form-control form-control-sm" style="width: 60px;" onchange="this.form.submit()">
                                        </form>
                                    </td>
                                    <td><?= htmlspecialchars($mapel['nama_mapel']) ?></td>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="update_mapping" value="1">
                                            <input type="hidden" name="id_mapel" value="<?= $mapel['id_mapel'] ?>">
                                            <select name="id_jusan" class="form-select form-select-sm" onchange="this.form.submit()">
                                                <option value="">Umum</option>
                                                <?php foreach ($jurusan_list as $id => $nama): ?>
                                                <option value="<?= $id ?>" <?= $id == $id_juran ? 'selected' : '' ?>><?= htmlspecialchars($nama) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </form>
                                        <a href="?hapus=<?= $mapel['id_mapel'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin hapus?')"><i class="fas fa-trash"></i></a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Summary -->
        <div class="card mt-4">
            <div class="card-body">
                <h6>Summary:</h6>
                <ul>
                    <li><strong>Mata Pelajaran Umum:</strong> <?= $total_umum ?></li>
                    <li><strong>Mata Pelajaran Jurusan:</strong> <?= $total_juran ?></li>
                    <?php foreach ($counts as $jurusan => $count): ?>
                    <li><strong><?= htmlspecialchars($jurusan) ?>:</strong> <?= $count ?> mapel</li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

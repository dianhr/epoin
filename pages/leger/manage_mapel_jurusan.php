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

// Hapus mapel
if (isset($_GET['hapus'])) {
    $id_mapel = intval($_GET['hapus']);
    $stmt = $conn->prepare("DELETE FROM mapel WHERE id_mapel = ?");
    $stmt->bind_param("i", $id_mapel);
    if ($stmt->execute()) {
        $message = "Mata pelajaran berhasil dihapus!";
    } else {
        $error = "Gagal menghapus mata pelajaran: " . $conn->error;
    }
}

// Tambah mapel baru
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['tambah_mapel'])) {
    $nama_mapel = trim($_POST['nama_mapel']);
    $id_jurusan = !empty($_POST['id_jurusan']) ? intval($_POST['id_jurusan']) : NULL;
    
    if (empty($nama_mapel)) {
        $error = "Nama mata pelajaran tidak boleh kosong!";
    } else {
        // Get max urutan + 1
        $maxUrutan = $conn->query("SELECT MAX(urutan) as max_urutan FROM mapel")->fetch_assoc();
        $urutan = ($maxUrutan['max_urutan'] ?? 0) + 1;
        
        $stmt = $conn->prepare("INSERT INTO mapel (nama_mapel, id_jurusan, urutan) VALUES (?, ?, ?)");
        if ($id_jurusan) {
            $stmt->bind_param("sii", $nama_mapel, $id_jurusan, $urutan);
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
    $id_jurusan = !empty($_POST['id_jurusan']) ? intval($_POST['id_jurusan']) : NULL;
    
    $stmt = $conn->prepare("UPDATE mapel SET id_jurusan = ? WHERE id_mapel = ?");
    if ($id_jurusan) {
        $stmt->bind_param("ii", $id_jurusan, $id_mapel);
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

// Get all Jurusan - FIXED: use "jurusan" table (NOT "jurusan")
$jurusan_result = $conn->query("SELECT * FROM jurusan ORDER BY nama_jurusan");
$jurusan_list = [];
if ($jurusan_result) {
    while ($row = $jurusan_result->fetch_assoc()) {
        $jurusan_list[$row['id_jurusan']] = $row['nama_jurusan'];
    }
}

// Get all mapel with their jurusan - FIXED: use "jurusan" table (NOT "jurusan")
$mapel_result = $conn->query("
    SELECT m.*, j.nama_jurusan 
    FROM mapel m 
    LEFT JOIN jurusan j ON m.id_jurusan = j.id_jurusan 
    ORDER BY m.urutan, m.nama_mapel
");
$mapel_list = [];
if ($mapel_result) {
    while ($row = $mapel_result->fetch_assoc()) {
        $mapel_list[] = $row;
    }
}

// Group mapel by jurusan
$mapel_by_jurusan = [];
$total_umum = 0;
$total_jurusan = 0;
$counts = [];

foreach ($mapel_list as $mapel) {
    $id_jurusan = $mapel['id_jurusan'];
    if (empty($id_jurusan)) {
        $mapel_by_jurusan['Umum'][] = $mapel;
        $total_umum++;
    } else {
        $nama_jurusan = $mapel['nama_jurusan'] ?? 'Jurusan ' . $id_jurusan;
        $mapel_by_jurusan[$nama_jurusan][] = $mapel;
        $total_jurusan++;
        $counts[$nama_jurusan] = ($counts[$nama_jurusan] ?? 0) + 1;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Mata Pelajaran - Jurusan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="container mt-4">
        <a href="index.php" class="btn btn-secondary mb-3"><i class="fas fa-arrow-left"></i> Kembali</a>
        <h2>Kelola Mata Pelajaran per Jurusan</h2>

        
        <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <!-- Tambah Mata Pelajaran Baru -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">Tambah Mata Pelajaran Baru</h5>
            </div>
            <div class="card-body">
                <form method="POST" class="row g-3">
                    <input type="hidden" name="tambah_mapel" value="1">
                    <div class="col-md-6">
                        <label class="form-label">Nama Mata Pelajaran</label>
                        <input type="text" name="nama_mapel" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Jurusan (Opsional)</label>
                        <select name="id_jurusan" class="form-select">
                            <option value="">Umum (Semua Jurusan)</option>
                            <?php foreach ($jurusan_list as $id => $nama): ?>
                            <option value="<?= $id ?>"><?= htmlspecialchars($nama) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-success w-100">
                            <i class="fas fa-plus"></i> Tambah
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- List Mata Pelajaran -->
        <div class="card">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0">Daftar Mata Pelajaran</h5>
            </div>
            <div class="card-body">
                <?php if (empty($mapel_by_jurusan)): ?>
                <p class="text-muted">Belum ada mata pelajaran. Silakan tambah mata pelajaran terlebih dahulu.</p>
                <?php else: ?>
                <?php foreach ($mapel_by_jurusan as $jurusan => $mapel_items): ?>
                <div class="mb-4">
                    <h6 class="bg-light p-2 rounded"><?= htmlspecialchars($jurusan) ?> (<?= count($mapel_items) ?> mapel)</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered">
                            <thead>
                                <tr>
                                    <th style="width: 80px;">Urutan</th>
                                    <th>Nama Mata Pelajaran</th>
                                    <th style="width: 250px;">Jurusan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($mapel_items as $mapel): ?>
                                <?php $id_jurusan = $mapel['id_jurusan']; ?>
                                <tr>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="update_urutan" value="1">
                                            <input type="hidden" name="id_mapel" value="<?= $mapel['id_mapel'] ?>">
                                            <input type="number" name="urutan" value="<?= $mapel['urutan'] ?? 0 ?>" 
                                                   class="form-control form-control-sm" style="width: 60px;"
                                                   onchange="this.form.submit()">
                                        </form>
                                    </td>
                                    <td><?= htmlspecialchars($mapel['nama_mapel']) ?></td>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="update_mapping" value="1">
                                            <input type="hidden" name="id_mapel" value="<?= $mapel['id_mapel'] ?>">
                                            <select name="id_jurusan" class="form-select form-select-sm" onchange="this.form.submit()">
                                                <option value="">Umum</option>
                                                <?php foreach ($jurusan_list as $id => $nama): ?>
                                                <option value="<?= $id ?>" <?= $id == $id_jurusan ? 'selected' : '' ?>><?= htmlspecialchars($nama) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </form>
                                        <a href="?hapus=<?= $mapel['id_mapel'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin hapus?')"><i class="fas fa-trash"></i></a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Summary -->
        <div class="card mt-4">
            <div class="card-body">
                <h6>Summary:</h6>
                <ul>
                    <li><strong>Mata Pelajaran Umum:</strong> <?= $total_umum ?></li>
                    <li><strong>Mata Pelajaran Jurusan:</strong> <?= $total_jurusan ?></li>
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

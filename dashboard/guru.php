<?php
session_start();
require '../config/koneksi.php';

// Validasi session guru
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'guru') {
    header('Location: ../login.php');
    exit;
}

$id_guru = $_SESSION['id_guru'];
$nama_guru = $_SESSION['nama_guru'];
$alert = '';

// Proses tambah tugas
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_tugas'])) {
    $id_kelas = (int)$_POST['id_kelas'];
    $id_mapel = (int)$_POST['id_mapel'];
    $tanggal = $conn->real_escape_string($_POST['tanggal']);
    $status_tugas = $conn->real_escape_string($_POST['status_tugas']);
    $keterangan = $conn->real_escape_string($_POST['keterangan']);
    $ruangan = $conn->real_escape_string($_POST['ruangan']);
    
    // Validasi input
    if (empty($tanggal) || empty($id_kelas) || empty($id_mapel)) {
        $alert = "<div class='alert alert-danger'>Harap lengkapi semua field!</div>";
    } else {
        // Ambil data mapel
        $stmtMapel = $conn->prepare("SELECT nama_mapel FROM tb_mapel WHERE id_mapel = ?");
        $stmtMapel->bind_param("i", $id_mapel);
        $stmtMapel->execute();
        $mapel = $stmtMapel->get_result()->fetch_assoc();
        $stmtMapel->close();
        
        if (!$mapel) {
            $alert = "<div class='alert alert-danger'>Mata pelajaran tidak valid!</div>";
        } else {
            // Insert tugas untuk semua siswa di kelas
            $stmtSiswa = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE id_kelas = ?");
            $stmtSiswa->bind_param("i", $id_kelas);
            $stmtSiswa->execute();
            $siswa = $stmtSiswa->get_result();
            
            $conn->begin_transaction();
            try {
                while ($row = $siswa->fetch_assoc()) {
                    $id_siswa = $row['id_siswa'];
                    
                    $stmt = $conn->prepare("INSERT INTO tugas_guru (
                        id_siswa, tanggal, id_guru, nama_guru, nip_guru, 
                        id_mapel, nama_mapel, id_kelas, ruangan, 
                        status_tugas, keterangan
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    
                    $stmt->bind_param(
                        'isisssiisss',
                        $id_siswa,
                        $tanggal,
                        $id_guru,
                        $nama_guru,
                        $_SESSION['nip'],
                        $id_mapel,
                        $mapel['nama_mapel'],
                        $id_kelas,
                        $ruangan,
                        $status_tugas,
                        $keterangan
                    );
                    
                    $stmt->execute();
                }
                
                $conn->commit();
                $alert = "<div class='alert alert-success'>Tugas berhasil disimpan untuk seluruh siswa!</div>";
            } catch (Exception $e) {
                $conn->rollback();
                $alert = "<div class='alert alert-danger'>Gagal menyimpan tugas: " . $e->getMessage() . "</div>";
            }
        }
    }
}

// Proses hapus tugas
if (isset($_GET['hapus'])) {
    $id_tugas = (int)$_GET['hapus'];
    
    $conn->begin_transaction();
    try {
        $stmtDel = $conn->prepare("DELETE FROM tugas_guru WHERE id_tugas = ? AND id_guru = ?");
        $stmtDel->bind_param("ii", $id_tugas, $id_guru);
        $stmtDel->execute();
        $aff = $stmtDel->affected_rows;
        $stmtDel->close();
        
        if ($aff > 0) {
            $alert = "<div class='alert alert-success'>Tugas berhasil dihapus!</div>";
        } else {
            $alert = "<div class='alert alert-danger'>Tugas tidak ditemukan atau tidak boleh dihapus!</div>";
        }
        
        $conn->commit();
    } catch (Exception $e) {
        $conn->rollback();
        $alert = "<div class='alert alert-danger'>Gagal menghapus tugas: " . $e->getMessage() . "</div>";
    }
}

// Ambil data untuk dropdown
$kelas = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas");
$mapel = $conn->query("SELECT id_mapel, nama_mapel FROM tb_mapel ORDER BY nama_mapel");

// Ambil daftar tugas
$tugas = $conn->query("
    SELECT t.*, k.nama_kelas 
    FROM tugas_guru t
    JOIN tb_kelas k ON t.id_kelas = k.id_kelas
    WHERE t.id_guru = '$id_guru'
    GROUP BY t.tanggal, t.id_kelas, t.id_mapel
    ORDER BY t.tanggal DESC, k.nama_kelas
");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistem Tugas Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .card {
            margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        .status-diberikan {
            background-color: #d4edda;
            color: #155724;
        }
        .status-tidak-ada {
            background-color: #fff3cd;
            color: #856404;
        }
        .status-dibatalkan {
            background-color: #f8d7da;
            color: #721c24;
        }
        .table-responsive {
            overflow-x: auto;
        }
        .action-buttons a {
            margin-right: 5px;
        }
    </style>
</head>
<body>
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-md-12">
                <h2 class="mb-4">Sistem Manajemen Tugas Guru</h2>
                <p class="text-muted">Selamat datang, <?= htmlspecialchars($nama_guru) ?></p>
                
                <?= $alert ?>
                
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="card-title mb-0">Tambah Tugas Baru</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label for="tanggal" class="form-label">Tanggal</label>
                                    <input type="date" class="form-control" name="tanggal" value="<?= date('Y-m-d') ?>" required>
                                </div>
                                
                                <div class="col-md-3">
                                    <label for="id_kelas" class="form-label">Kelas</label>
                                    <select class="form-select" name="id_kelas" required>
                                        <option value="">Pilih Kelas</option>
                                        <?php while ($row = $kelas->fetch_assoc()): ?>
                                            <option value="<?= $row['id_kelas'] ?>"><?= htmlspecialchars($row['nama_kelas']) ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-3">
                                    <label for="id_mapel" class="form-label">Mata Pelajaran</label>
                                    <select class="form-select" name="id_mapel" required>
                                        <option value="">Pilih Mapel</option>
                                        <?php while ($row = $mapel->fetch_assoc()): ?>
                                            <option value="<?= $row['id_mapel'] ?>"><?= htmlspecialchars($row['nama_mapel']) ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-3">
                                    <label for="ruangan" class="form-label">Ruangan</label>
                                    <input type="text" class="form-control" name="ruangan" placeholder="LAB-1, R.201, dll">
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="status_tugas" class="form-label">Status Tugas</label>
                                    <select class="form-select" name="status_tugas" required>
                                        <option value="Diberikan">Diberikan</option>
                                        <option value="Tidak Ada">Tidak Ada</option>
                                        <option value="Dibatalkan">Dibatalkan</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-8">
                                    <label for="keterangan" class="form-label">Keterangan Tugas</label>
                                    <textarea class="form-control" name="keterangan" rows="2" placeholder="Deskripsi tugas..."></textarea>
                                </div>
                                
                                <div class="col-12">
                                    <button type="submit" name="submit_tugas" class="btn btn-primary">Simpan Tugas</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="card-title mb-0">Daftar Tugas yang Dibuat</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Kelas</th>
                                        <th>Mapel</th>
                                        <th>Ruangan</th>
                                        <th>Status</th>
                                        <th>Keterangan</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($tugas->num_rows > 0): ?>
                                        <?php while ($row = $tugas->fetch_assoc()): ?>
                                            <tr>
                                                <td><?= date('d/m/Y', strtotime($row['tanggal'])) ?></td>
                                                <td><?= htmlspecialchars($row['nama_kelas']) ?></td>
                                                <td><?= htmlspecialchars($row['nama_mapel']) ?></td>
                                                <td><?= htmlspecialchars($row['ruangan']) ?></td>
                                                <td>
                                                    <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $row['status_tugas'])) ?>">
                                                        <?= htmlspecialchars($row['status_tugas']) ?>
                                                    </span>
                                                </td>
                                                <td><?= nl2br(htmlspecialchars($row['keterangan'])) ?></td>
                                                <td>
                                                    <a href="detail_tugas.php?tanggal=<?= $row['tanggal'] ?>&kelas=<?= $row['id_kelas'] ?>&mapel=<?= $row['id_mapel'] ?>" class="btn btn-sm btn-info">
                                                        <i class="bi bi-eye"></i> Detail
                                                    </a>
                                                    <a href="edit_tugas.php?id=<?= $row['id_tugas'] ?>" class="btn btn-sm btn-warning">
                                                        <i class="bi bi-pencil"></i> Edit
                                                    </a>
                                                    <a href="?hapus=<?= $row['id_tugas'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin ingin menghapus tugas ini?')">
                                                        <i class="bi bi-trash"></i> Hapus
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="text-center">Belum ada tugas yang dibuat</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css"></script>
</body>
</html>
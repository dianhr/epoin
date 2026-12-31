<?php
session_start();
include '../config/koneksi.php';

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$message_type = 'info';

// Check for session messages from piket_action.php
if (isset($_SESSION['piket_message'])) {
    $message = $_SESSION['piket_message'];
    $message_type = $_SESSION['piket_message_type'];
    unset($_SESSION['piket_message'], $_SESSION['piket_message_type']);
}

// Handle POST request for resetting data
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
        $message = 'Token keamanan (CSRF) tidak valid. Muat ulang halaman dan coba lagi.';
        $message_type = 'danger';
    } else {
    $action = $_POST['action'];
    $tingkat = $_POST['tingkat'] ?? 'semua';
    $likeTingkat = $tingkat . '%';

    $tablesToReset = [];
    $success_message = '';

    if ($action === 'reset_pelanggaran') {
        $tablesToReset[] = 'poin';
        $success_message = 'Data poin pelanggaran berhasil direset.';
    } elseif ($action === 'reset_absensi') {
        $tablesToReset[] = 'absensi';
        $success_message = 'Data absensi berhasil direset.';
    } elseif ($action === 'reset_keduanya') {
        $tablesToReset[] = 'poin';
        $tablesToReset[] = 'absensi';
        $success_message = 'Data poin pelanggaran dan absensi berhasil direset.';
    }

    if (!empty($tablesToReset)) {
        $conn->begin_transaction();
        try {
            foreach ($tablesToReset as $table) {
                if ($tingkat === 'semua') {
                    $conn->query("TRUNCATE TABLE `$table`");
                } else {
                    $alias = substr($table, 0, 1);
                    $sql = "DELETE $alias FROM `$table` $alias 
                            JOIN tb_siswa s ON $alias.id_siswa = s.id_siswa 
                            JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
                            WHERE k.nama_kelas LIKE ?";
                    $stmt = $conn->prepare($sql);
                    if (!$stmt) throw new Exception("Prepare failed for table $table: " . $conn->error);
                    $stmt->bind_param("s", $likeTingkat);
                    $stmt->execute();
                    $stmt->close();
                }
            }
            $conn->commit();
            $message = $success_message;
            $message_type = 'success';
        } catch (Exception $e) {
            $conn->rollback();
            $message = "Gagal mereset data: " . $e->getMessage();
            $message_type = 'danger';
        }
    }
    }
}

// ===================== TOP SISWA (GABUNG PELANGGARAN + ABSEN) =====================
$rekapTopGabungan = [];
$sqlTop = "
    SELECT
        s.id_siswa,
        s.nama_siswa,
        k.nama_kelas,
        (COALESCE(p.total_poin, 0) + COALESCE(a.poin_absen, 0)) AS total_poin
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN (
        SELECT id_siswa, SUM(poin) AS total_poin
        FROM poin
        GROUP BY id_siswa
    ) p ON s.id_siswa = p.id_siswa
    LEFT JOIN (
        SELECT id_siswa,
               SUM(CASE
                   WHEN status='Alfa' THEN 2
                   WHEN status='Izin' THEN 1
                   WHEN status='PKL' THEN 0
                   ELSE 0 END) AS poin_absen
        FROM absensi
        GROUP BY id_siswa
    ) a ON s.id_siswa = a.id_siswa
    LEFT JOIN piket_hidden_siswa phs ON s.id_siswa = phs.id_siswa
    WHERE (COALESCE(p.total_poin, 0) + COALESCE(a.poin_absen, 0)) > 0
      AND phs.id_siswa IS NULL
    ORDER BY total_poin DESC
    LIMIT 10
";
$resultTop = $conn->query($sqlTop);
if ($resultTop) {
    while ($r = $resultTop->fetch_assoc()) {
        $rekapTopGabungan[] = $r;
    }
}

// ===================== SISWA YANG DISEMBUNYIKAN =====================
$hiddenSiswa = [];
$sqlHidden = "SELECT s.id_siswa, s.nama_siswa, k.nama_kelas FROM piket_hidden_siswa phs JOIN tb_siswa s ON phs.id_siswa = s.id_siswa LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas ORDER BY s.nama_siswa ASC";
$resultHidden = $conn->query($sqlHidden);
if ($resultHidden) {
    while ($r = $resultHidden->fetch_assoc()) {
        $hiddenSiswa[] = $r;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Manajemen Dashboard Piket</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
    body {
        background-color: #f0f2f5;
    }
    .action-card {
        transition: transform 0.2s;
    }
    .action-card:hover {
        transform: translateY(-5px);
    }
</style>
</head>
<body>
<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="mb-0">Manajemen Dashboard Piket</h2>
                <a href="admin.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
            </div>

            <?php if ($message): ?>
            <div class="alert alert-<?= htmlspecialchars($message_type) ?> alert-dismissible fade show" role="alert">
                <?= $message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php endif; ?>

            <div class="card shadow-sm">
                <div class="card-header">
                    <h5 class="mb-0">Reset Data</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted">Tindakan ini akan menghapus semua data dari tabel yang dipilih dan akan mereset tampilan pada tabel "Top Siswa" di Dashboard Piket. Tindakan ini tidak dapat diurungkan.</p>
                    
                    <div class="row g-3">
                        <!-- Reset Poin Pelanggaran -->
                        <div class="col-md-4">
                            <div class="card text-center h-100 action-card">
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <div>
                                        <i class="bi bi-journal-x fs-1 text-warning"></i>
                                        <h5 class="card-title mt-2">Reset Poin Pelanggaran</h5>
                                        <p class="card-text small">Menghapus semua data dari tabel <code>poin</code>.</p>
                                    </div>
                                    <form method="POST" onsubmit="return confirmReset(this, 'Anda yakin ingin mereset data poin pelanggaran untuk {tingkat}?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="reset_pelanggaran">
                                        <div class="mb-3">
                                            <select name="tingkat" class="form-select form-select-sm">
                                                <option value="semua">Semua Tingkat</option>
                                                <option value="X">Tingkat X</option>
                                                <option value="XI">Tingkat XI</option>
                                                <option value="XII">Tingkat XII</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-warning w-100">Reset Pelanggaran</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Reset Data Absensi -->
                        <div class="col-md-4">
                            <div class="card text-center h-100 action-card">
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <div>
                                        <i class="bi bi-calendar-x fs-1 text-info"></i>
                                        <h5 class="card-title mt-2">Reset Data Absensi</h5>
                                        <p class="card-text small">Menghapus semua data dari tabel <code>absensi</code>.</p>
                                    </div>
                                    <form method="POST" onsubmit="return confirmReset(this, 'Anda yakin ingin mereset data absensi untuk {tingkat}?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="reset_absensi">
                                        <div class="mb-3">
                                            <select name="tingkat" class="form-select form-select-sm">
                                                <option value="semua">Semua Tingkat</option>
                                                <option value="X">Tingkat X</option>
                                                <option value="XI">Tingkat XI</option>
                                                <option value="XII">Tingkat XII</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-info w-100">Reset Absensi</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Reset Top 10 Siswa (Poin & Absensi) -->
                        <div class="col-md-4">
                            <div class="card text-center h-100 action-card border-danger">
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <div>
                                        <i class="bi bi-award-fill fs-1 text-danger"></i>
                                        <h5 class="card-title mt-2">Reset Top 10 Siswa</h5>
                                        <p class="card-text small">Mereset data <code>poin</code> & <code>absensi</code> untuk memulai ulang peringkat.</p>
                                    </div>
                                    <form method="POST" onsubmit="return confirmReset(this, 'PERINGATAN! Ini akan mereset data pelanggaran DAN absensi untuk {tingkat}. Anda yakin?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="reset_keduanya">
                                        <div class="mb-3">
                                            <select name="tingkat" class="form-select form-select-sm">
                                                <option value="semua">Semua Tingkat</option>
                                                <option value="X">Tingkat X</option>
                                                <option value="XI">Tingkat XI</option>
                                                <option value="XII">Tingkat XII</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-danger w-100">Reset Peringkat</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mt-4">
                <div class="card-header">
                    <h5 class="mb-0">Manajemen Manual Top 10 Siswa</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted">Sembunyikan siswa dari daftar "Top 10 Siswa" di Dashboard Piket secara manual. Siswa yang disembunyikan tidak akan muncul meskipun poinnya tinggi.</p>
                    
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>No</th>
                                    <th>Nama Siswa</th>
                                    <th>Kelas</th>
                                    <th class="text-center">Total Poin</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($rekapTopGabungan)): ?>
                                    <tr><td colspan="5" class="text-center text-muted">Tidak ada siswa dengan poin di atas 0 saat ini.</td></tr>
                                <?php else: ?>
                                    <?php $no = 1; foreach ($rekapTopGabungan as $siswa): ?>
                                    <tr>
                                        <td><?= $no++ ?></td>
                                        <td><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                                        <td><?= htmlspecialchars($siswa['nama_kelas']) ?></td>
                                        <td class="text-center fw-bold"><?= $siswa['total_poin'] ?></td>
                                        <td class="text-center">
                                            <a href="piket_action.php?action=hide&id_siswa=<?= $siswa['id_siswa'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Anda yakin ingin menyembunyikan siswa ini dari daftar Top 10?')">
                                                <i class="bi bi-eye-slash-fill"></i> Sembunyikan
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mt-4">
                <div class="card-header">
                    <h5 class="mb-0">Daftar Siswa yang Disembunyikan</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted">Siswa di bawah ini tidak akan tampil di tabel "Top 10 Siswa". Klik "Tampilkan" untuk mengembalikan mereka ke daftar.</p>
                    
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>No</th>
                                    <th>Nama Siswa</th>
                                    <th>Kelas</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($hiddenSiswa)): ?>
                                    <tr><td colspan="4" class="text-center text-muted">Tidak ada siswa yang disembunyikan.</td></tr>
                                <?php else: ?>
                                    <?php $no = 1; foreach ($hiddenSiswa as $siswa): ?>
                                    <tr>
                                        <td><?= $no++ ?></td>
                                        <td><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                                        <td><?= htmlspecialchars($siswa['nama_kelas']) ?></td>
                                        <td class="text-center">
                                            <a href="piket_action.php?action=show&id_siswa=<?= $siswa['id_siswa'] ?>" class="btn btn-sm btn-outline-success">
                                                <i class="bi bi-eye-fill"></i> Tampilkan
                                            </a>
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
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function confirmReset(form, message) {
    const select = form.querySelector('select[name="tingkat"]');
    const tingkatText = select.options[select.selectedIndex].text;
    const fullMessage = message.replace('{tingkat}', tingkatText);
    return confirm(fullMessage);
}
</script>
</body>
</html>
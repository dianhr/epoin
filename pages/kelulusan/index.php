<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../../login.php');
    exit;
}

include '../../config/koneksi.php';

/* =============================
   AMBIL TAHUN AJARAN TERBARU ATAU DARI SELECTION
============================= */

// Default tahun dari tb_leger_nilai
$default_tahun = '';
$qTahun = $conn->query("SELECT DISTINCT tahun_pelajaran FROM tb_leger_nilai ORDER BY tahun_pelajaran DESC LIMIT 1");
if($qTahun && $qTahun->num_rows > 0){
    $rowTahun = $qTahun->fetch_assoc();
    $default_tahun = $rowTahun['tahun_pelajaran'];
}

// Jika ada pilihan dari form atau URL, gunakan itu; jika tidak, gunakan default
if(isset($_REQUEST['tahun_ajaran']) && !empty($_REQUEST['tahun_ajaran'])){
    $tahun = $_REQUEST['tahun_ajaran'];
} else {
    $tahun = $default_tahun;
}

/* =============================
   AMBIL KELAS XII UNTUK FILTER
============================= */
$kelasXII = [];
$qKelas = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas WHERE nama_kelas LIKE 'XII%' ORDER BY nama_kelas");
if($qKelas){
    while($rowKelas = $qKelas->fetch_assoc()){
        $kelasXII[] = $rowKelas;
    }
}

// Filter kelas
$kelas_filter = isset($_POST['kelas_filter']) ? $_POST['kelas_filter'] : '';

/* =============================
   PAGINATION
============================= */
$limit = 50;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

// Hitung total data dengan filter kelas
$totalData = 0;
$totalPages = 0;

if(!empty($kelas_filter)){
    $countQuery = $conn->prepare("
        SELECT COUNT(*) as total
        FROM kelulusan kel
        JOIN tb_siswa s ON kel.nis = s.nis
        WHERE kel.tahun_ajaran = ? AND s.id_kelas = ?
    ");
    if($countQuery){
        $countQuery->bind_param("si", $tahun, $kelas_filter);
        $countQuery->execute();
        $countResult = $countQuery->get_result();
        if($countResult && $countResult->num_rows > 0){
            $totalData = $countResult->fetch_assoc()['total'];
        }
    }
} else {
    $countQuery = $conn->prepare("
        SELECT COUNT(*) as total
        FROM kelulusan kel
        WHERE kel.tahun_ajaran = ?
    ");
    if($countQuery){
        $countQuery->bind_param("s", $tahun);
        $countQuery->execute();
        $countResult = $countQuery->get_result();
        if($countResult && $countResult->num_rows > 0){
            $totalData = $countResult->fetch_assoc()['total'];
        }
    }
}
$totalPages = ceil($totalData / $limit);

/* =============================
   HANDLE GENERATE
============================= */

if(isset($_POST['generate'])){

    $sql = "
    SELECT s.nis
    FROM tb_siswa s
    JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    WHERE k.nama_kelas LIKE 'XII%'
    ";

    $result = $conn->query($sql);

    if($result){
        while($row = $result->fetch_assoc()){
            $stmt = $conn->prepare("
                INSERT IGNORE INTO kelulusan (nis, tahun_ajaran, status)
                VALUES (?, ?, 'LULUS')
            ");
            if($stmt){
                $stmt->bind_param("ss", $row['nis'], $tahun);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    echo "<script>alert('Generate berhasil!'); window.location='index.php';</script>";
}

/* =============================
   HANDLE UPDATE MASSAL
============================= */

if(isset($_POST['update_massal'])){

    if(isset($_POST['nis'])){
        $status = $_POST['status_massal'];

        foreach($_POST['nis'] as $nis){
            $stmt = $conn->prepare("
                UPDATE kelulusan 
                SET status = ?
                WHERE nis = ? AND tahun_ajaran = ?
            ");
            if($stmt){
                $stmt->bind_param("sss", $status, $nis, $tahun);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    echo "<script>alert('Update berhasil!'); window.location='index.php';</script>";
}

/* =============================
   HANDLE SETTING KEPSEK
============================= */

if(isset($_POST['simpan_setting'])){
    $tahun_baru = $_POST['tahun_ajaran_setting'];
    $nama = $_POST['nama_kepsek'];
    $nip = $_POST['nip_kepsek'];
    $tgl = $_POST['tanggal_pengumuman'];
    $tahun_lama = $_POST['tahun_lama'] ?? '';

    // Jika edit dan tahun ajaran berubah, hapus record lama dulu
    if(!empty($tahun_lama) && $tahun_lama != $tahun_baru){
        $stmtDel = $conn->prepare("DELETE FROM setting_kelulusan WHERE tahun_ajaran = ?");
        if($stmtDel){
            $stmtDel->bind_param("s", $tahun_lama);
            $stmtDel->execute();
            $stmtDel->close();
        }
    }

    $stmt = $conn->prepare("
        INSERT INTO setting_kelulusan (tahun_ajaran, nama_kepsek, nip_kepsek, tanggal_pengumuman)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        nama_kepsek=VALUES(nama_kepsek),
        nip_kepsek=VALUES(nip_kepsek),
        tanggal_pengumuman=VALUES(tanggal_pengumuman)
    ");
    if($stmt){
        $stmt->bind_param("ssss", $tahun_baru, $nama, $nip, $tgl);
        $stmt->execute();
        $stmt->close();
    }

    echo "<script>alert('Setting berhasil disimpan!'); window.location='index.php?tahun_ajaran=" . urlencode($tahun_baru) . "';</script>";
    exit;
}

/* =============================
   HANDLE PUBLISH/UNPUBLISH
============================= */

if(isset($_POST['toggle_publish'])){
    $currentStatus = $_POST['current_status'];
    $newStatus = ($currentStatus == '1') ? '0' : '1';
    
    $stmt = $conn->prepare("
        INSERT INTO setting_kelulusan (tahun_ajaran, status_publish)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE
        status_publish=VALUES(status_publish)
    ");
    if($stmt){
        $stmt->bind_param("si", $tahun, $newStatus);
        $stmt->execute();
        $stmt->close();
    }

    echo "<script>alert('Status publish berhasil diupdate!'); window.location='index.php';</script>";
}

/* =============================
   HANDLE HAPUS SETTING
============================= */

if(isset($_POST['hapus_setting'])){
    $tahun_hapus = $_POST['tahun_hapus'];
    
    $stmt = $conn->prepare("DELETE FROM setting_kelulusan WHERE tahun_ajaran = ?");
    if($stmt){
        $stmt->bind_param("s", $tahun_hapus);
        $stmt->execute();
        $stmt->close();
    }

    echo "<script>alert('Setting berhasil dihapus!'); window.location='index.php';</script>";
}

/* =============================
   AMBIL SETTING SAAT INI
============================= */
$currentSetting = null;
$qSetting = $conn->prepare("
    SELECT nama_kepsek, nip_kepsek, tanggal_pengumuman, status_publish
    FROM setting_kelulusan
    WHERE tahun_ajaran = ?
");
if($qSetting){
    $qSetting->bind_param("s", $tahun);
    $qSetting->execute();
    $resultSetting = $qSetting->get_result();
    if($resultSetting && $resultSetting->num_rows > 0){
        $currentSetting = $resultSetting->fetch_assoc();
    }
}

/* =============================
   AMBIL SEMUA SETTING KELULUSAN
============================= */
$allSettings = [];
$qAll = $conn->query("SELECT tahun_ajaran, nama_kepsek, nip_kepsek, tanggal_pengumuman, status_publish FROM setting_kelulusan ORDER BY tahun_ajaran DESC");
if($qAll){
    while($row = $qAll->fetch_assoc()){
        $allSettings[] = $row;
    }
}

// Cek mode edit
$editSetting = null;
if(isset($_GET['edit_tahun']) && !empty($_GET['edit_tahun'])){
    $editTahun = $_GET['edit_tahun'];
    $qEdit = $conn->prepare("SELECT tahun_ajaran, nama_kepsek, nip_kepsek, tanggal_pengumuman, status_publish FROM setting_kelulusan WHERE tahun_ajaran = ?");
    if($qEdit){
        $qEdit->bind_param("s", $editTahun);
        $qEdit->execute();
        $resultEdit = $qEdit->get_result();
        if($resultEdit && $resultEdit->num_rows > 0){
            $editSetting = $resultEdit->fetch_assoc();
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Manajemen Kelulusan</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
</head>
<body>
<div class="container mt-4">

<h3>Manajemen Kelulusan - Tahun <?= $tahun ?></h3>

<hr>

<!-- Form Pemilihan Tahun Kelulusan dan Filter Kelas -->
<form method="post" class="row g-2 mb-3">
    <div class="col-md-2">
        <a href="../../dashboard/admin.php" class="btn btn-secondary w-100">&larr; Dashboard</a>
    </div>
    <div class="col-md-3">
        <select name="tahun_ajaran" class="form-select" onchange="this.form.submit()">
            <option value="">-- Pilih Tahun Kelulusan --</option>
            <option value="2023/2024" <?= ($tahun == '2023/2024') ? 'selected' : '' ?>>2023/2024</option>
            <option value="2024/2025" <?= ($tahun == '2024/2025') ? 'selected' : '' ?>>2024/2025</option>
            <option value="2025/2026" <?= ($tahun == '2025/2026') ? 'selected' : '' ?>>2025/2026</option>
            <option value="2026/2027" <?= ($tahun == '2026/2027') ? 'selected' : '' ?>>2026/2027</option>
        </select>
    </div>
                    <div class="col-md-3">
                        <select name="kelas_filter" class="form-select" onchange="this.form.submit()">
                            <option value="">-- Semua Kelas XII --</option>
                            <?php foreach($kelasXII as $k): ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= ($kelas_filter == $k['id_kelas']) ? 'selected' : '' ?>><?= $k['nama_kelas'] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
</form>

<hr>

<form method="post" class="row g-2 mb-3">
    <div class="col-md-3">
        <button name="generate" class="btn btn-success w-100">Generate Siswa Kelas XII</button>
    </div>
    <div class="col-md-3">
        <a href="generate_transkrip.php?tahun=<?= urlencode($tahun) ?>" class="btn btn-info w-100">Generate Transkrip Nilai</a>
    </div>
    <div class="col-md-3">
        <a href="bulk_cetak_skl.php?tahun=<?= urlencode($tahun) ?>" class="btn btn-warning w-100">Bulk Cetak SKL</a>
    </div>
    <div class="col-md-3">
        <a href="publish.php" class="btn btn-primary w-100">Publish Kelulusan</a>
    </div>
</form>

<hr>

<h5><?= $editSetting ? 'Edit Setting Kepala Sekolah' : 'Setting Kepala Sekolah' ?></h5>
<form method="post" class="row g-2">
    <input type="hidden" name="tahun_lama" value="<?= htmlspecialchars($editSetting['tahun_ajaran'] ?? '') ?>">
    <div class="col-md-2">
        <select name="tahun_ajaran_setting" class="form-select" required>
            <option value="">-- Pilih Tahun --</option>
            <option value="2023/2024" <?= (($editSetting['tahun_ajaran'] ?? $tahun) == '2023/2024') ? 'selected' : '' ?>>2023/2024</option>
            <option value="2024/2025" <?= (($editSetting['tahun_ajaran'] ?? $tahun) == '2024/2025') ? 'selected' : '' ?>>2024/2025</option>
            <option value="2025/2026" <?= (($editSetting['tahun_ajaran'] ?? $tahun) == '2025/2026') ? 'selected' : '' ?>>2025/2026</option>
            <option value="2026/2027" <?= (($editSetting['tahun_ajaran'] ?? $tahun) == '2026/2027') ? 'selected' : '' ?>>2026/2027</option>
        </select>
    </div>
    <div class="col-md-3">
        <input type="text" name="nama_kepsek" class="form-control" placeholder="Nama Kepala Sekolah" value="<?= htmlspecialchars($editSetting['nama_kepsek'] ?? $currentSetting['nama_kepsek'] ?? '') ?>" required>
    </div>
    <div class="col-md-3">
        <input type="text" name="nip_kepsek" class="form-control" placeholder="NIP Kepala Sekolah" value="<?= htmlspecialchars($editSetting['nip_kepsek'] ?? $currentSetting['nip_kepsek'] ?? '') ?>" required>
    </div>
    <div class="col-md-3">
        <input type="datetime-local" name="tanggal_pengumuman" class="form-control" value="<?= htmlspecialchars($editSetting['tanggal_pengumuman'] ?? $currentSetting['tanggal_pengumuman'] ?? '') ?>" required>
    </div>
    <div class="col-md-1">
        <button name="simpan_setting" class="btn btn-primary w-100"><?= $editSetting ? 'Update' : 'Simpan' ?></button>
    </div>
</form>

<?php if($editSetting): ?>
<div class="mt-2">
    <a href="index.php" class="btn btn-sm btn-outline-secondary">Batal Edit</a>
</div>
<?php endif; ?>

<hr>

<h5>Status Publish Pengumuman</h5>
<form method="post" class="row g-2 mb-3">
    <input type="hidden" name="tahun_ajaran" value="<?= htmlspecialchars($tahun) ?>">
    <input type="hidden" name="current_status" value="<?= htmlspecialchars($currentSetting['status_publish'] ?? '0') ?>">
    <div class="col-md-6">
        <p class="mb-0">
            Status saat ini:
            <span class="badge bg-<?= ($currentSetting['status_publish'] ?? '0') == '1' ? 'success' : 'secondary' ?>">
                <?= ($currentSetting['status_publish'] ?? '0') == '1' ? 'PUBLISH' : 'UNPUBLISH' ?>
            </span>
        </p>
    </div>
    <div class="col-md-6 text-end">
        <button name="toggle_publish" class="btn btn-<?= ($currentSetting['status_publish'] ?? '0') == '1' ? 'danger' : 'success' ?>">
            <?= ($currentSetting['status_publish'] ?? '0') == '1' ? 'Unpublish Sekarang' : 'Publish Sekarang' ?>
        </button>
    </div>
</form>

<hr>

<h5>Daftar Setting Kelulusan</h5>
<div class="table-responsive mb-3">
    <table class="table table-bordered table-sm">
        <thead class="table-light">
            <tr>
                <th>Tahun Ajaran</th>
                <th>Nama Kepsek</th>
                <th>NIP Kepsek</th>
                <th>Waktu Pembukaan</th>
                <th>Status Publish</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if(count($allSettings) > 0): ?>
                <?php foreach($allSettings as $s): ?>
                <tr class="<?= ($s['status_publish'] == 1) ? 'table-success' : '' ?>">
                    <td><?= htmlspecialchars($s['tahun_ajaran']) ?></td>
                    <td><?= htmlspecialchars($s['nama_kepsek']) ?></td>
                    <td><?= htmlspecialchars($s['nip_kepsek']) ?></td>
                    <td><?= htmlspecialchars(date('d F Y H:i', strtotime($s['tanggal_pengumuman']))) ?></td>
                    <td>
                        <?php if($s['status_publish'] == 1): ?>
                            <span class="badge bg-success">PUBLISH</span>
                        <?php else: ?>
                            <span class="badge bg-secondary">UNPUBLISH</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="?edit_tahun=<?= urlencode($s['tahun_ajaran']) ?>" class="btn btn-sm btn-warning">
                            <i class="bi bi-pencil-square"></i> Edit
                        </a>
                        <form method="post" class="d-inline" onsubmit="return confirm('Yakin ingin menghapus setting tahun ajaran <?= htmlspecialchars($s['tahun_ajaran']) ?>?');">
                            <input type="hidden" name="tahun_hapus" value="<?= htmlspecialchars($s['tahun_ajaran']) ?>">
                            <button type="submit" name="hapus_setting" class="btn btn-sm btn-danger">
                                <i class="bi bi-trash"></i> Hapus
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" class="text-center text-muted">Belum ada data setting</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<hr>

<h5>Data Kelulusan</h5>

<form method="post">

<div class="mb-2 d-flex gap-2">
    <select name="status_massal" class="form-select w-auto">
        <option value="LULUS">LULUS</option>
        <option value="TIDAK LULUS">TIDAK LULUS</option>
    </select>
    <button name="update_massal" class="btn btn-warning">Update Terpilih</button>
</div>

<table class="table table-bordered table-striped">
<thead>
<tr>
<th>#</th>
<th>Pilih</th>
<th>NIS</th>
<th>Nama</th>
<th>Kelas</th>
<th>Status</th>
<th>Cetak</th>
</tr>
</thead>
<tbody>

<?php
// Query dengan filter kelas
$q = null;
if(!empty($kelas_filter)){
    $q = $conn->prepare("
        SELECT s.nis, s.nama_siswa, k.nama_kelas, kel.status
        FROM kelulusan kel
        JOIN tb_siswa s ON kel.nis = s.nis
        JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE kel.tahun_ajaran = ? AND s.id_kelas = ?
        LIMIT ? OFFSET ?
    ");
    if($q){
        $q->bind_param("siii", $tahun, $kelas_filter, $limit, $offset);
        $q->execute();
        $result = $q->get_result();
    }
} else {
    $q = $conn->prepare("
        SELECT s.nis, s.nama_siswa, k.nama_kelas, kel.status
        FROM kelulusan kel
        JOIN tb_siswa s ON kel.nis = s.nis
        JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE kel.tahun_ajaran = ?
        LIMIT ? OFFSET ?
    ");
    if($q){
        $q->bind_param("sii", $tahun, $limit, $offset);
        $q->execute();
        $result = $q->get_result();
    }
}

$no = $offset + 1;
if($result){
    while($row = $result->fetch_assoc()){
?>

<tr>
<td><?= $no++ ?></td>
<td><input type="checkbox" name="nis[]" value="<?= $row['nis'] ?>"></td>
<td><?= $row['nis'] ?></td>
<td><?= $row['nama_siswa'] ?></td>
<td><?= $row['nama_kelas'] ?></td>
<td><?= $row['status'] ?></td>
<td>
<a href="cetak_skl.php?nis=<?= $row['nis'] ?>" class="btn btn-sm btn-info">Cetak</a>
</td>
</tr>

<?php 
    }
}
?>

</tbody>
</table>

<!-- Pagination -->
<?php if($totalPages > 1): ?>
<nav>
    <ul class="pagination justify-content-center">
        <?php if($page > 1): ?>
        <li class="page-item">
            <a class="page-link" href="?page=<?= $page - 1 ?>">Sebelumnya</a>
        </li>
        <?php endif; ?>
        
        <?php for($i = 1; $i <= $totalPages; $i++): ?>
        <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
            <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
        </li>
        <?php endfor; ?>
        
        <?php if($page < $totalPages): ?>
        <li class="page-item">
            <a class="page-link" href="?page=<?= $page + 1 ?>">Selanjutnya</a>
        </li>
        <?php endif; ?>
    </ul>
</nav>
<?php endif; ?>

<p class="text-center text-muted">Menampilkan <?= $offset + 1 ?> - <?= min($offset + $limit, $totalData) ?> dari <?= $totalData ?> data</p>

</form>

</div>
</body>
</html>

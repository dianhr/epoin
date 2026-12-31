<?php
session_start();
include '../config/koneksi.php';

// Proteksi role walas atau guru
if (!isset($_SESSION['level']) || ($_SESSION['level'] != 'walas' && $_SESSION['level'] != 'guru')) {
    header("Location: ../login.php");
    exit;
}

// Ambil data user walas/guru
$id_user = $_SESSION['id_user'] ?? 0;
$stmtUser = $conn->prepare("
    SELECT u.nama_user, u.username, w.id_walas, w.id_kelas, g.nama_guru, g.nip
    FROM tb_user u
    LEFT JOIN tb_walas w ON u.id_guru = w.id_guru
    LEFT JOIN guru g ON u.id_guru = g.id_guru
    WHERE u.id_user = ?
");
$stmtUser->bind_param("i", $id_user);
$stmtUser->execute();
$user = $stmtUser->get_result()->fetch_assoc();
$stmtUser->close();

// Pastikan walas punya kelas jika role walas
$id_kelas = $user['id_kelas'] ?? 0;
$nama_kelas = '';
if ($id_kelas) {
    $stmtKelas = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
    $stmtKelas->bind_param("i", $id_kelas);
    $stmtKelas->execute();
    $nama_kelas = $stmtKelas->get_result()->fetch_assoc()['nama_kelas'] ?? '';
    $stmtKelas->close();
}

// Ambil rekap absen per status kelas hari ini jika walas
$kehadiran = ['Hadir'=>0,'Izin'=>0,'Sakit'=>0,'Alfa'=>0];
$totalSiswa = 0;
if ($id_kelas) {
    $stmtAbsen = $conn->prepare("
        SELECT status, COUNT(*) as jumlah
        FROM absensi a
        JOIN tb_siswa s ON a.id_siswa = s.id_siswa
        WHERE s.id_kelas = ? AND a.tanggal = CURDATE()
        GROUP BY status
    ");
    $stmtAbsen->bind_param("i", $id_kelas);
    $stmtAbsen->execute();
    $resultAbsen = $stmtAbsen->get_result();
    while($row = $resultAbsen->fetch_assoc()){
        $status = $row['status'];
        if(isset($kehadiran[$status])){
            $kehadiran[$status] = (int)$row['jumlah'];
            $totalSiswa += (int)$row['jumlah'];
        }
    }
    $stmtAbsen->close();
}

// Ambil daftar siswa beserta catatan walas, absen hari ini dan rekap akumulasi jika walas
$daftarSiswa = [];
if ($id_kelas) {
    $sqlSiswa = "
        SELECT s.id_siswa, s.nama_siswa, s.catatan_walas,
            COALESCE(a.status,'Belum Absen') as absen_hari_ini,
            COALESCE(ak.Hadir,0) as hadir_total,
            COALESCE(ak.Izin,0) as izin_total,
            COALESCE(ak.Sakit,0) as sakit_total,
            COALESCE(ak.Alfa,0) as alfa_total
        FROM tb_siswa s
        LEFT JOIN absensi a ON s.id_siswa = a.id_siswa AND a.tanggal = CURDATE()
        LEFT JOIN (
            SELECT id_siswa,
                SUM(CASE WHEN status='Hadir' THEN 1 ELSE 0 END) as Hadir,
                SUM(CASE WHEN status='Izin' THEN 1 ELSE 0 END) as Izin,
                SUM(CASE WHEN status='Sakit' THEN 1 ELSE 0 END) as Sakit,
                SUM(CASE WHEN status='Alfa' THEN 1 ELSE 0 END) as Alfa
            FROM absensi
            GROUP BY id_siswa
        ) ak ON s.id_siswa = ak.id_siswa
        WHERE s.id_kelas = ?
        ORDER BY s.nama_siswa ASC
    ";
    $stmtSiswa = $conn->prepare($sqlSiswa);
    $stmtSiswa->bind_param("i", $id_kelas);
    $stmtSiswa->execute();
    $resultSiswa = $stmtSiswa->get_result();
    while($row = $resultSiswa->fetch_assoc()) {
        $daftarSiswa[] = $row;
    }
    $stmtSiswa->close();
}

// Proses simpan catatan walas jika walas
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['catatan']) && $id_kelas) {
    foreach($_POST['catatan'] as $id_siswa => $cat){
        $stmtUpdate = $conn->prepare("UPDATE tb_siswa SET catatan_walas=? WHERE id_siswa=?");
        $stmtUpdate->bind_param("si", $cat, $id_siswa);
        $stmtUpdate->execute();
        $stmtUpdate->close();
    }
    echo "<div class='alert alert-success text-center'>Catatan walas berhasil disimpan.</div>";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard Walas & Guru</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
/* Tombol status */
.status-btn { width: 48%; margin: 1%; font-size: 1.1rem; transition: transform 0.2s; }
.status-btn:hover { transform: scale(1.05); }

/* Table */
.table-hover tbody tr:hover { background-color: #f1f1f1; }
textarea.form-control { resize: none; }

/* Badge status */
.badge-status { font-size: 0.9rem; padding: 0.4em 0.6em; }
</style>
</head>
<body>
<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="#">
            <i class="fas fa-school me-2"></i>E-POIN Dashboard
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link active" href="walasguru.php">
                        <i class="fas fa-home me-1"></i>Dashboard
                    </a>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="pklDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-file-alt me-1"></i>PKL
                    </a>
                    <ul class="dropdown-menu" aria-labelledby="pklDropdown">
                        <li><a class="dropdown-item" href="../guru/create_rapot_pkl.php">Buat Rapot PKL</a></li>
                        <li><a class="dropdown-item" href="../guru/tambah_pkl.php">Tambah PKL</a></li>
                        <li><a class="dropdown-item" href="../guru/edit_pkl.php">Edit PKL</a></li>
                    </ul>
                </li>
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-user me-1"></i><?= htmlspecialchars($user['nama_user']) ?> (<?= $_SESSION['level'] == 'walas' ? 'Walas' : 'Guru' ?>)
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                        <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-1"></i>Logout</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container-fluid py-4">

<?php if ($id_kelas): ?>
<h5 class="mb-3 text-center">Rekap Kehadiran Kelas <?= htmlspecialchars($nama_kelas) ?> (Hari Ini)</h5>

<!-- Card Rekap Kehadiran -->
<div class="row mb-4">
    <?php
    $statusColors = ['Hadir'=>'success','Izin'=>'warning','Sakit'=>'primary','Alfa'=>'danger'];
    foreach($kehadiran as $status=>$jumlah):
    ?>
    <div class="col-6 col-md-3 mb-2">
        <div class="card text-center shadow-sm border-0">
            <div class="card-body">
                <h6 class="card-title"><?= $status ?></h6>
                <span class="badge bg-<?= $statusColors[$status] ?> badge-status"><?= $jumlah ?></span>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Grafik Batang -->
<div class="mb-5">
<canvas id="barKehadiran" style="max-width: 600px; margin: auto; display:block;"></canvas>
</div>
<script>
const data = {
    labels: ['Hadir', 'Izin', 'Sakit', 'Alfa'],
    datasets: [{
        label: 'Jumlah Siswa',
        data: [<?= $kehadiran['Hadir'] ?>, <?= $kehadiran['Izin'] ?>, <?= $kehadiran['Sakit'] ?>, <?= $kehadiran['Alfa'] ?>],
        backgroundColor: [
            'rgba(40, 167, 69, 0.7)',
            'rgba(255, 193, 7, 0.7)',
            'rgba(0, 123, 255, 0.7)',
            'rgba(220, 53, 69, 0.7)'
        ],
        borderColor: [
            'rgba(40, 167, 69, 1)',
            'rgba(255, 193, 7, 1)',
            'rgba(0, 123, 255, 1)',
            'rgba(220, 53, 69, 1)'
        ],
        borderWidth: 1
    }]
};
new Chart(document.getElementById('barKehadiran'), { type: 'bar', data: data, options: { responsive: true, scales: { y: { beginAtZero: true } } } });
</script>
<?php endif; ?>

<!-- Buat Rapot PKL -->
<div class="card mb-4">
    <div class="card-header bg-primary text-white">
        <h5 class="mb-0">Buat Rapot PKL</h5>
    </div>
    <div class="card-body">
        <p>Klik tombol di bawah untuk membuat rapot PKL siswa.</p>
        <a href="../guru/create_rapot_pkl.php" class="btn btn-primary">Buat Rapot PKL</a>
    </div>
</div>

<?php if ($id_kelas): ?>
<h5 class="mt-5 mb-3">Catatan Wali Kelas & Rekap Absen Siswa</h5>
<form method="post">
<div class="table-responsive">
<table class="table table-bordered table-hover table-striped align-middle">
<thead class="table-dark text-center">
<tr>
<th>No</th>
<th>Nama Siswa</th>
<th>Absen Hari Ini</th>
<th>Rekap Akumulasi</th>
<th>Catatan Walas</th>
</tr>
</thead>
<tbody>
<?php foreach($daftarSiswa as $i=>$s): 
    $rowClass = '';
    $statusBadge = 'secondary';
    if($s['absen_hari_ini']=='Hadir') $statusBadge='success';
    elseif($s['absen_hari_ini']=='Izin') $statusBadge='warning';
    elseif($s['absen_hari_ini']=='Sakit') $statusBadge='primary';
    elseif($s['absen_hari_ini']=='Alfa') $statusBadge='danger';
?>
<tr class="<?= $rowClass ?>">
<td class="text-center"><?= $i+1 ?></td>
<td><?= htmlspecialchars($s['nama_siswa']) ?></td>
<td class="text-center"><span class="badge bg-<?= $statusBadge ?>"><?= htmlspecialchars($s['absen_hari_ini']) ?></span></td>
<td>
Hadir: <span class="text-success"><?= $s['hadir_total'] ?></span> |
Izin: <span class="text-warning"><?= $s['izin_total'] ?></span> |
Sakit: <span class="text-primary"><?= $s['sakit_total'] ?></span> |
Alfa: <span class="text-danger"><?= $s['alfa_total'] ?></span>
</td>
<td><textarea name="catatan[<?= $s['id_siswa'] ?>]" class="form-control" rows="2"><?= htmlspecialchars($s['catatan_walas']) ?></textarea></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<button type="submit" class="btn btn-primary mt-2">Simpan Catatan</button>
</form>
<?php endif; ?>

</body>
</html>

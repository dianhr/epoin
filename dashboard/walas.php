<?php
session_start();
include '../config/koneksi.php';

// Proteksi role walas
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'walas') {
    header("Location: ../login.php");
    exit;
}

// Ambil data user walas
$id_user = $_SESSION['id_user'] ?? 0;
$stmtUser = $conn->prepare("
    SELECT u.nama_user, u.username, w.id_walas, w.id_kelas 
    FROM tb_user u
    LEFT JOIN tb_walas w ON u.id_guru = w.id_guru
    WHERE u.id_user = ?
");
$stmtUser->bind_param("i", $id_user);
$stmtUser->execute();
$user = $stmtUser->get_result()->fetch_assoc();
$stmtUser->close();

// Pastikan walas punya kelas
$id_kelas = $user['id_kelas'] ?? 0;
if (!$id_kelas) {
    die("<div class='alert alert-warning text-center'>Data kelas tidak ditemukan untuk akun walas ini.</div>");
}

// Ambil nama kelas walas
$stmtKelas = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
$stmtKelas->bind_param("i", $id_kelas);
$stmtKelas->execute();
$nama_kelas = $stmtKelas->get_result()->fetch_assoc()['nama_kelas'] ?? '';
$stmtKelas->close();

// Ambil rekap absen per status kelas hari ini
$kehadiran = ['Hadir'=>0,'Izin'=>0,'Sakit'=>0,'Alfa'=>0];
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
$totalSiswa = 0;
while($row = $resultAbsen->fetch_assoc()){
    $status = $row['status'];
    if(isset($kehadiran[$status])){
        $kehadiran[$status] = (int)$row['jumlah'];
        $totalSiswa += (int)$row['jumlah'];
    }
}
$stmtAbsen->close();

// Ambil daftar siswa beserta catatan walas, absen hari ini dan rekap akumulasi
$daftarSiswa = [];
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

// Jalankan EWS ML khusus kelas perwalian
require_once __DIR__ . '/../includes/bk_ews_ml_helper.php';
$ews_train_notice = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'train_ews_model') {
    $trainedBy = trim((string)($user['nama_user'] ?? ($_SESSION['username'] ?? 'Wali Kelas')));
    $ews_train_notice = bk_ews_train_model($conn, $trainedBy);
}
$ews_walas = bk_ews_analyze($conn, ['id_kelas' => (int)$id_kelas]);
$ews_sum   = $ews_walas['summary'] ?? [];
$ews_items = $ews_walas['items'] ?? [];
$ews_model = $ews_sum['model_info'] ?? [];

// Proses simpan catatan walas
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['catatan'])) {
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
<title>Dashboard Wali Kelas</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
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
<body class="container py-4">

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap">
    <h4>Selamat datang, <?= htmlspecialchars($user['nama_user']) ?></h4>
    <a href="../logout.php" class="btn btn-danger btn-sm">Logout</a>
</div>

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

<!-- Grafik Donut -->
<div class="mb-5">
<canvas id="donutKehadiran" style="max-width: 400px; margin: auto; display:block;"></canvas>
</div>
<script>
const data = {
    labels: ['Hadir', 'Izin', 'Sakit', 'Alfa'],
    datasets: [{
        label: 'Kehadiran',
        data: [<?= $kehadiran['Hadir'] ?>, <?= $kehadiran['Izin'] ?>, <?= $kehadiran['Sakit'] ?>, <?= $kehadiran['Alfa'] ?>],
        backgroundColor: [
            'rgba(40, 167, 69, 0.7)',
            'rgba(255, 193, 7, 0.7)',
            'rgba(0, 123, 255, 0.7)',
            'rgba(220, 53, 69, 0.7)'
        ]
    }]
};
new Chart(document.getElementById('donutKehadiran'), { type: 'doughnut', data: data, options: { responsive: true, plugins:{legend:{position:'bottom'}} } });
</script>

<!-- DETEKSI PRESENSI & POIN SISWA (EWS / ML) -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="mb-0 fw-bold text-danger">Deteksi Presensi &amp; Poin Siswa (EWS / ML) &mdash; <?= htmlspecialchars($nama_kelas) ?></h5>
            <small class="text-muted">
                Metode: <strong>Hybrid Logistic Risk Scoring + Statistical Anomaly Detection</strong>
                &bull; Auto-Retrain: <strong>Setiap Minggu</strong> (<?= htmlspecialchars((string)($ews_model['next_auto_train'] ?? 'Minggu')) ?>)
            </small>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <form method="POST" class="d-inline" onsubmit="return confirm('Latih ulang model Machine Learning EWS dari data historis sekolah sekarang?');">
                <input type="hidden" name="action" value="train_ews_model">
                <button type="submit" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3">
                    Latih Ulang Model
                </button>
            </form>
            <span class="badge bg-danger-subtle text-danger rounded-pill px-3 py-2"><?= count($ews_items) ?> siswa masuk radar EWS</span>
        </div>
    </div>
    <div class="card-body">
        <?php if ($ews_train_notice): ?>
            <div class="alert alert-<?= ($ews_train_notice['status'] ?? '') === 'success' ? 'success' : 'warning' ?> py-2 small">
                <?= htmlspecialchars((string)($ews_train_notice['message'] ?? 'Proses pelatihan selesai.')) ?>
            </div>
        <?php endif; ?>
        <div class="row g-2 mb-3 text-center">
            <div class="col-6 col-md-3"><div class="p-2 rounded bg-danger-subtle text-danger"><div class="small">Risiko Tinggi (&ge;70%)</div><div class="fs-5 fw-bold"><?= (int)($ews_sum['risiko_tinggi'] ?? 0) ?></div></div></div>
            <div class="col-6 col-md-3"><div class="p-2 rounded bg-warning-subtle text-warning-emphasis"><div class="small">Waspada (40&ndash;69%)</div><div class="fs-5 fw-bold"><?= (int)($ews_sum['risiko_sedang'] ?? 0) ?></div></div></div>
            <div class="col-6 col-md-3"><div class="p-2 rounded bg-info-subtle text-info-emphasis"><div class="small">Anomali (Z &ge; +1.5&sigma;)</div><div class="fs-5 fw-bold"><?= (int)($ews_sum['anomali_count'] ?? 0) ?></div></div></div>
            <div class="col-6 col-md-3"><div class="p-2 rounded bg-success-subtle text-success"><div class="small">Status Aman</div><div class="fs-5 fw-bold"><?= (int)($ews_sum['aman'] ?? 0) ?></div></div></div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Skor ML</th><th>Siswa</th><th>Alfa 14h / Total</th><th>Poin 30h / Total</th><th>Alasan Deteksi &amp; Rekomendasi</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($ews_items)): ?>
                        <tr><td colspan="5" class="text-center text-success py-3">Semua siswa kelas <?= htmlspecialchars($nama_kelas) ?> saat ini dalam status aman.</td></tr>
                    <?php else: foreach ($ews_items as $ei): ?>
                        <tr>
                            <td class="text-nowrap">
                                <span class="badge bg-<?= $ei['level'] === 'tinggi' ? 'danger' : ($ei['level'] === 'sedang' ? 'warning text-dark' : 'info text-dark') ?>">
                                    <?= (int)$ei['risk_score'] ?>% &bull; <?= htmlspecialchars($ei['level_label']) ?>
                                </span>
                            </td>
                            <td><strong><?= htmlspecialchars($ei['nama_siswa']) ?></strong><div class="small text-muted">NIS <?= htmlspecialchars($ei['nis']) ?></div></td>
                            <td class="small"><?= (int)$ei['alfa_14d'] ?> / <?= (int)$ei['alfa_total'] ?></td>
                            <td class="small">+<?= (int)$ei['poin_30d'] ?> / <?= (int)$ei['poin_total'] ?></td>
                            <td class="small">
                                <?= htmlspecialchars(implode(' · ', $ei['reasons'])) ?>
                                <div class="text-success fw-semibold"><?= htmlspecialchars($ei['rekomendasi']) ?></div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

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

</body>
</html>

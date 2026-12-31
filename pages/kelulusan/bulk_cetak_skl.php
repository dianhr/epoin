<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../../login.php');
    exit;
}

include '../../config/koneksi.php';

// Ambil tahun dari parameter
$tahun = isset($_GET['tahun']) ? $_GET['tahun'] : '';

// Ambil daftar tahun dari kelulusan
$listTahun = [];
$qTahunList = $conn->query("SELECT DISTINCT tahun_ajaran FROM kelulusan ORDER BY tahun_ajaran DESC");
while($rowTahun = $qTahunList->fetch_assoc()){
    $listTahun[] = $rowTahun['tahun_ajaran'];
}

// Jika tidak ada parameter tahun dan tidak ada di list, tambahkan manual
if(empty($tahun) && count($listTahun) == 0){
    $listTahun = ['2023/2024','2024/2025', '2025/2026', '2026/2027'];
}

// Jika kosong, ambil default dari list atau leger
if(empty($tahun) && count($listTahun) > 0){
    $tahun = $listTahun[0];
} elseif(empty($tahun)){
    $qTahun = $conn->query("SELECT DISTINCT tahun_pelajaran FROM tb_leger_nilai ORDER BY tahun_pelajaran DESC LIMIT 1");
    if($qTahun && $qTahun->num_rows > 0){
        $rowTahun = $qTahun->fetch_assoc();
        $tahun = $rowTahun['tahun_pelajaran'];
    }
}

// Ambil daftar kelas XII
$kelasXII = [];
$qKelas = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas WHERE nama_kelas LIKE 'XII%' ORDER BY nama_kelas");
while($rowKelas = $qKelas->fetch_assoc()){
    $kelasXII[] = $rowKelas;
}

// Filter kelas
$kelas_filter = isset($_POST['kelas_filter']) ? $_POST['kelas_filter'] : '';
?>

<!DOCTYPE html>
<html>
<head>
<title>Bulk Cetak SKL per Kelas</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-4">

<!-- Tombol Kembali -->
<div class="mb-3">
    <a href="index.php" class="btn btn-secondary">&larr; Kembali</a>
</div>

<h3>Bulk Cetak SKL - Tahun <?= $tahun ?></h3>

<hr>

<!-- Form Filter Tahun dan Kelas -->
<form method="post" class="row g-2 mb-3">
    <div class="col-md-3">
        <label class="form-label">Tahun Ajaran</label>
        <select name="tahun_filter" class="form-select" onchange="window.location.href='bulk_cetak_skl.php?tahun='+this.value">
            <option value="">-- Pilih Tahun --</option>
            <?php 
            // Gabungkan tahun dari database dengan manual, tanpa duplikasi
            $allTahun = array_merge($listTahun, ['2023/2024','2024/2025', '2025/2026', '2026/2027']);
            $allTahun = array_unique($allTahun);
            // Urutkan descending
            rsort($allTahun);
            foreach($allTahun as $thn): 
            ?>
            <option value="<?= $thn ?>" <?= ($tahun == $thn) ? 'selected' : '' ?>><?= $thn ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label">Kelas</label>
        <select name="kelas_filter" class="form-select" onchange="this.form.submit()">
            <option value="">-- Pilih Kelas --</option>
            <?php foreach($kelasXII as $k): ?>
            <option value="<?= $k['id_kelas'] ?>" <?= ($kelas_filter == $k['id_kelas']) ? 'selected' : '' ?>><?= $k['nama_kelas'] ?></option>
            <?php endforeach; ?>
        </select>
    </div>
</form>

<?php if(!empty($kelas_filter)): ?>
<hr>

<!-- Info Kelas -->
<?php
$kelasInfo = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = '$kelas_filter'")->fetch_assoc();
?>

<div class="alert alert-info">
    <strong>Kelas:</strong> <?= $kelasInfo['nama_kelas'] ?>
    <br><strong>Tahun Ajaran:</strong> <?= $tahun ?>
</div>

<!-- Tombol Cetak Semua -->
<div class="mb-3">
    <a href="cetak_semua_skl.php?tahun=<?= urlencode($tahun) ?>&kelas=<?= $kelas_filter ?>" class="btn btn-primary" target="_blank">Cetak Semua SKL</a>
    <button onclick="cetakTerpilih()" class="btn btn-success">Cetak Terpilih</button>
</div>

<!-- Form Cetak -->
<form id="formCetak" method="post" target="_blank">

<table class="table table-bordered table-striped">
<thead>
<tr>
<th width="50"><input type="checkbox" id="selectAll" onchange="toggleAll()"></th>
<th>#</th>
<th>NIS</th>
<th>Nama</th>
<th>Kelas</th>
<th>Status</th>
<th>Aksi</th>
</tr>
</thead>
<tbody>

<?php
$q = $conn->prepare("
    SELECT s.nis, s.nama_siswa, k.nama_kelas, kel.status
    FROM kelulusan kel
    JOIN tb_siswa s ON kel.nis = s.nis
    JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    WHERE kel.tahun_ajaran = ? AND s.id_kelas = ?
");
$q->bind_param("si", $tahun, $kelas_filter);
$q->execute();
$result = $q->get_result();

$no = 1;
while($row = $result->fetch_assoc()){
?>

<tr>
<td><input type="checkbox" name="nis[]" value="<?= $row['nis'] ?>" class="nis-checkbox"></td>
<td><?= $no++ ?></td>
<td><?= $row['nis'] ?></td>
<td><?= $row['nama_siswa'] ?></td>
<td><?= $row['nama_kelas'] ?></td>
<td><?= $row['status'] ?></td>
<td>
<a href="cetak_skl.php?nis=<?= $row['nis'] ?>" class="btn btn-sm btn-info" target="_blank">Cetak</a>
</td>
</tr>

<?php } ?>

</tbody>
</table>

</form>

<script>
function toggleAll() {
    const selectAll = document.getElementById('selectAll');
    const checkboxes = document.querySelectorAll('.nis-checkbox');
    checkboxes.forEach(cb => cb.checked = selectAll.checked);
}

function cetakTerpilih() {
    const checkboxes = document.querySelectorAll('.nis-checkbox:checked');
    if(checkboxes.length === 0) {
        alert('Pilih至少一个学生进行打印！');
        return;
    }
    
    const nisArray = Array.from(checkboxes).map(cb => cb.value);
    // Open each in new window
    nisArray.forEach(nis => {
        window.open('cetak_skl.php?nis=' + nis, '_blank');
    });
}

function cetakSemua() {
    const checkboxes = document.querySelectorAll('.nis-checkbox');
    if(checkboxes.length === 0) {
        alert('没有学生可打印！');
        return;
    }
    
    const nisArray = Array.from(checkboxes).map(cb => cb.value);
    // Open each in new window
    nisArray.forEach(nis => {
        window.open('cetak_skl.php?nis=' + nis, '_blank');
    });
}
</script>

<?php endif; ?>

</div>
</body>
</html>

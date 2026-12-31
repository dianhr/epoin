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

// Filter kelas XII
$kelasXII = [];
$qKelas = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas WHERE nama_kelas LIKE 'XII%' ORDER BY nama_kelas");
while($rowKelas = $qKelas->fetch_assoc()){
    $kelasXII[] = $rowKelas;
}

$kelas_filter = isset($_POST['kelas_filter']) ? $_POST['kelas_filter'] : '';

// Pagination
$limit = 50;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

// Hitung total data
if(!empty($kelas_filter)){
    $countQuery = $conn->prepare("
        SELECT COUNT(*) as total
        FROM kelulusan kel
        JOIN tb_siswa s ON kel.nis = s.nis
        WHERE kel.tahun_ajaran = ? AND s.id_kelas = ?
    ");
    $countQuery->bind_param("si", $tahun, $kelas_filter);
} else {
    $countQuery = $conn->prepare("
        SELECT COUNT(*) as total
        FROM kelulusan kel
        WHERE kel.tahun_ajaran = ?
    ");
    $countQuery->bind_param("s", $tahun);
}
$countQuery->execute();
$countResult = $countQuery->get_result();
$totalData = $countResult->fetch_assoc()['total'];
$totalPages = ceil($totalData / $limit);

// Hitung total mapel untuk persentase
$qTotalMapel = $conn->query("SELECT COUNT(*) as total FROM mapel");
$totalMapel = $qTotalMapel->fetch_assoc()['total'];
$totalSemester = 6;
$maxNilai = $totalMapel * $totalSemester;
?>

<!DOCTYPE html>
<html>
<head>
<title>Generate Transkrip Nilai</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-4">

<!-- Tombol Kembali -->
<div class="mb-3">
    <a href="index.php" class="btn btn-secondary">&larr; Kembali</a>
</div>

<h3>Generate Transkrip Nilai - Tahun <?= $tahun ?></h3>

<hr>

<!-- Form Filter Tahun dan Kelas -->
<form method="post" class="row g-2 mb-3">
    <div class="col-md-3">
        <label class="form-label">Tahun Ajaran</label>
        <select name="tahun_filter" class="form-select" onchange="window.location.href='generate_transkrip.php?tahun='+this.value">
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
        <select name="kelas_filter" class="form-select">
            <option value="">-- Semua Kelas XII --</option>
            <?php foreach($kelasXII as $k): ?>
            <option value="<?= $k['id_kelas'] ?>" <?= ($kelas_filter == $k['id_kelas']) ? 'selected' : '' ?>><?= $k['nama_kelas'] ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2">
        <label class="form-label">&nbsp;</label>
        <button type="submit" class="btn btn-primary w-100">Filter</button>
    </div>
</form>

<hr>

<!-- Info -->
<div class="alert alert-info">
    <strong>Informasi:</strong> Halaman ini digunakan untuk menghasilkan transkrip nilai siswa kelulusan. 
    Transkrip berisi nilai dari semua mata pelajaran sesuai tahun ajaran yang dipilih.
    <br><small>Total Mapel: <?= $totalMapel ?> | Semester: <?= $totalSemester ?> | Max Nilai: <?= $maxNilai ?></small>
</div>

<!-- Tombol Bulk Cetak -->
<div class="mb-3">
    <a href="cetak_semua_transkrip.php?tahun=<?= urlencode($tahun) ?>&kelas=<?= $kelas_filter ?>" class="btn btn-primary" target="_blank">Cetak Semua Transkrip</a>
    <button onclick="cetakTerpilih()" class="btn btn-success">Cetak Terpilih</button>
</div>

<!-- Tabel Siswa -->
<table class="table table-bordered table-striped">
<thead>
<tr>
<th width="50"><input type="checkbox" id="selectAll" onchange="toggleAll()"></th>
<th>#</th>
<th>NIS</th>
<th>Nama</th>
<th>Kelas</th>
<th>Persentase</th>
<th>Aksi</th>
</tr>
</thead>
<tbody>

<?php
// Query data siswa
if(!empty($kelas_filter)){
    $q = $conn->prepare("
        SELECT s.nis, s.nama_siswa, s.id_siswa, k.nama_kelas
        FROM kelulusan kel
        JOIN tb_siswa s ON kel.nis = s.nis
        JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE kel.tahun_ajaran = ? AND s.id_kelas = ?
        LIMIT ? OFFSET ?
    ");
    $q->bind_param("siii", $tahun, $kelas_filter, $limit, $offset);
} else {
    $q = $conn->prepare("
        SELECT s.nis, s.nama_siswa, s.id_siswa, k.nama_kelas
        FROM kelulusan kel
        JOIN tb_siswa s ON kel.nis = s.nis
        JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE kel.tahun_ajaran = ?
        LIMIT ? OFFSET ?
    ");
    $q->bind_param("sii", $tahun, $limit, $offset);
}
$q->execute();
$result = $q->get_result();

$no = $offset + 1;
while($row = $result->fetch_assoc()){
    // Hitung persentase keterisian nilai per siswa
    $id_siswa = $row['id_siswa'];
    
    // Dapatkan id_jurusan dari kelas siswa
    $qJurusan = $conn->query("SELECT k.id_jurusan FROM tb_kelas k JOIN tb_siswa s ON s.id_kelas = k.id_kelas WHERE s.id_siswa = $id_siswa");
    $id_jurusan_siswa = null;
    if ($rowJurusan = $qJurusan->fetch_assoc()) {
        $id_jurusan_siswa = $rowJurusan['id_jurusan'];
    }
    
    // Hitung total mapel untuk siswa ini (umum + mapel jurusannya saja)
    // Pakai UNION untuk menghindari duplikasi
    $qMapelSiswa = $conn->query("
        SELECT COUNT(*) as total FROM (
            SELECT id_mapel FROM mapel WHERE id_jurusan IS NULL
            UNION
            SELECT id_mapel FROM mapel WHERE id_jurusan = " . intval($id_jurusan_siswa) . "
        ) as mapel_siswa
    ");
    $totalMapelSiswa = $qMapelSiswa->fetch_assoc()['total'];

    
    // Maksimum nilai untuk siswa ini (mapel × 6 semester)
    $maxNilaiSiswa = $totalMapelSiswa * 6;
    
    // Hitung nilai yang ada untuk siswa ini
    $qNilaiAda = $conn->query("SELECT COUNT(*) as ada FROM tb_leger_nilai WHERE id_siswa = $id_siswa");
    $nilaiAda = $qNilaiAda->fetch_assoc()['ada'];
    
    // Hitung persentase
    $persentase = $maxNilaiSiswa > 0 ? round(($nilaiAda / $maxNilaiSiswa) * 100) : 0;
    
    // Tampilkan dengan warna
    $warna = 'success';
    if ($persentase < 50) $warna = 'danger';
    elseif ($persentase < 80) $warna = 'warning';
?>

<tr>
<td><input type="checkbox" name="nis[]" value="<?= $row['nis'] ?>" class="nis-checkbox"></td>
<td><?= $no++ ?></td>
<td><?= $row['nis'] ?></td>
<td><?= $row['nama_siswa'] ?></td>
<td><?= $row['nama_kelas'] ?></td>
<td><span class="badge bg-<?= $warna ?>"><?= $persentase ?>%</span> <small class="text-muted">(<?= $nilaiAda ?>/<?= $maxNilaiSiswa ?>)</small></td>

<td>
<a href="cetak_transkrip.php?nis=<?= $row['nis'] ?>&tahun=<?= urlencode($tahun) ?>" class="btn btn-sm btn-primary" target="_blank">Cetak Transkrip</a>
</td>
</tr>

<?php } ?>

</tbody>
</table>

<script>
function toggleAll() {
    const selectAll = document.getElementById('selectAll');
    const checkboxes = document.querySelectorAll('.nis-checkbox');
    checkboxes.forEach(cb => cb.checked = selectAll.checked);
}

function cetakTerpilih() {
    const checkboxes = document.querySelectorAll('.nis-checkbox:checked');
    if(checkboxes.length === 0) {
        alert('Pilih setidaknya satu siswa untuk dicetak!');
        return;
    }
    
    const nisArray = Array.from(checkboxes).map(cb => cb.value);
nisArray.forEach(nis => {
        window.open('../leger/cetak_transkrip.php?nis=' + nis + '&tahun=<?= urlencode($tahun) ?>', '_blank');
    });
}
</script>

<!-- Pagination -->
<?php if($totalPages > 1): ?>
<nav>
    <ul class="pagination justify-content-center">
        <?php if($page > 1): ?>
        <li class="page-item">
            <a class="page-link" href="?page=<?= $page - 1 ?>&tahun=<?= urlencode($tahun) ?>">Sebelumnya</a>
        </li>
        <?php endif; ?>
        
        <?php for($i = 1; $i <= $totalPages; $i++): ?>
        <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
            <a class="page-link" href="?page=<?= $i ?>&tahun=<?= urlencode($tahun) ?>"><?= $i ?></a>
        </li>
        <?php endfor; ?>
        
        <?php if($page < $totalPages): ?>
        <li class="page-item">
            <a class="page-link" href="?page=<?= $page + 1 ?>&tahun=<?= urlencode($tahun) ?>">Selanjutnya</a>
        </li>
        <?php endif; ?>
    </ul>
</nav>
<?php endif; ?>

<p class="text-center text-muted">Menampilkan <?= $offset + 1 ?> - <?= min($offset + $limit, $totalData) ?> dari <?= $totalData ?> data</p>

</div>
</body>
</html>

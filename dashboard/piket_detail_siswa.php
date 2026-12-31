<?php
// piket_detail_siswa.php
include '../config/koneksi.php';

if(!isset($_GET['id'])) {
    echo "<p class='text-danger'>ID Siswa tidak ditemukan.</p>";
    exit;
}

$id_siswa = (int)$_GET['id'];

// Ambil data siswa
$res = $conn->query("SELECT s.nama_siswa, k.nama_kelas FROM tb_siswa s 
    LEFT JOIN tb_kelas k ON s.id_kelas=k.id_kelas
    WHERE s.id_siswa=$id_siswa");
if(!$res || $res->num_rows==0){
    echo "<p class='text-danger'>Data siswa tidak ditemukan.</p>";
    exit;
}
$siswa = $res->fetch_assoc();

// Ambil detail poin per kategori
$sqlPoin = "SELECT kategori AS poin_kategori, SUM(poin) AS total_poin 
    FROM poin WHERE id_siswa=$id_siswa GROUP BY kategori";
$res = $conn->query($sqlPoin);
$poinDetail = [];
if($res) while($r = $res->fetch_assoc()){
    $poinDetail[$r['poin_kategori']] = $r['total_poin'];
}

// Ambil total poin absensi (Izin, Sakit, Alfa)
$resAbs = $conn->query("SELECT COUNT(*) AS total_absen FROM absensi WHERE id_siswa=$id_siswa AND status IN ('Izin','Sakit','Alfa')");
$totalAbs = ($resAbs && $resAbs->num_rows>0) ? $resAbs->fetch_assoc()['total_absen'] : 0;
?>
<div>
    <h5><?= htmlspecialchars($siswa['nama_siswa']) ?> (<?= htmlspecialchars($siswa['nama_kelas']) ?>)</h5>
    <table class="table table-bordered mt-2">
        <thead><tr><th>Kategori Poin</th><th>Total Poin</th></tr></thead>
        <tbody>
        <?php foreach($poinDetail as $kat=>$poin): ?>
            <tr>
                <td><?= htmlspecialchars($kat) ?></td>
                <td><?= $poin ?></td>
            </tr>
        <?php endforeach; ?>
            <tr>
                <td><strong>Absensi (Izin/Sakit/Alfa)</strong></td>
                <td><?= $totalAbs ?></td>
            </tr>
        </tbody>
    </table>
</div>

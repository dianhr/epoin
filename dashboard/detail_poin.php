<?php
include '../config/koneksi.php';

if(!isset($_GET['id']) || !is_numeric($_GET['id'])){
    echo "<div class='alert alert-danger'>ID siswa tidak valid.</div>";
    exit;
}

$id_siswa = (int)$_GET['id'];

// Ambil data siswa
$resS = $conn->query("SELECT s.nama_siswa, k.nama_kelas FROM tb_siswa s 
                      LEFT JOIN tb_kelas k ON s.id_kelas=k.id_kelas 
                      WHERE s.id_siswa=$id_siswa LIMIT 1");
if(!$resS || $resS->num_rows==0){
    echo "<div class='alert alert-danger'>Data siswa tidak ditemukan.</div>";
    exit;
}
$siswa = $resS->fetch_assoc();

// Ambil detail poin
$resP = $conn->query("SELECT poin_kategori, poin, keterangan, tanggal 
                      FROM poin 
                      WHERE id_siswa=$id_siswa 
                      ORDER BY tanggal DESC");
?>
<h5><?= htmlspecialchars($siswa['nama_siswa']) ?> (<?= htmlspecialchars($siswa['nama_kelas']) ?>)</h5>
<?php if($resP && $resP->num_rows>0): ?>
<table class="table table-bordered table-sm mt-2">
<thead>
<tr>
<th>Tanggal</th>
<th>Kategori</th>
<th>Poin</th>
<th>Keterangan</th>
</tr>
</thead>
<tbody>
<?php while($row = $resP->fetch_assoc()): ?>
<tr>
<td><?= htmlspecialchars($row['tanggal']) ?></td>
<td><?= htmlspecialchars($row['poin_kategori']) ?></td>
<td><?= $row['poin'] ?></td>
<td><?= htmlspecialchars($row['keterangan']) ?></td>
</tr>
<?php endwhile; ?>
</tbody>
</table>
<?php else: ?>
<div class="alert alert-info">Belum ada poin untuk siswa ini.</div>
<?php endif; ?>

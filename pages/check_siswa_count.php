<?php
include '../../config/koneksi.php';
$result = $conn->query("SELECT COUNT(*) as total FROM tb_siswa");
echo "Total siswa: " . $result->fetch_assoc()['total'];
?>

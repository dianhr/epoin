<?php
include '../config/koneksi.php';
$tanggal = date('Y-m-d');
$status  = $_GET['status'] ?? '';
$kid     = isset($_GET['kid']) ? (int)$_GET['kid'] : 0;

if(!$status) exit('Tidak ada status.');

$sql = "SELECT s.nama_siswa, k.nama_kelas FROM absensi a
        JOIN tb_siswa s ON a.id_siswa=s.id_siswa
        JOIN tb_kelas k ON s.id_kelas=k.id_kelas
        WHERE a.tanggal='$tanggal' AND a.status=?";

$params = [$status];
$types = "s";

if($kid>0){
    $sql .= " AND s.id_kelas=?";
    $types .= "i";
    $params[] = $kid;
}

$stmt = $conn->prepare($sql);
$stmt->bind_param($types,...$params);
$stmt->execute();
$res = $stmt->get_result();

$html = '';
while($r = $res->fetch_assoc()){
    $html .= '<li>'.$r['nama_siswa'].' ('.$r['nama_kelas'].')</li>';
}
echo $html;

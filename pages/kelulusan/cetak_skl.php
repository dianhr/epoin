<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../../login.php');
    exit;
}

require '../../vendor/autoload.php';
include '../../config/koneksi.php';

use Dompdf\Dompdf;
use Dompdf\Options;

$nis = $_GET['nis'] ?? '';

if(!$nis){
    die("NIS tidak ditemukan.");
}

/* =============================
   AMBIL TAHUN AJARAN TERBARU
============================= */

$qTahun = $conn->query("SELECT DISTINCT tahun_pelajaran FROM tb_leger_nilai ORDER BY tahun_pelajaran DESC LIMIT 1");
$rowTahun = $qTahun->fetch_assoc();
$tahun = $rowTahun['tahun_pelajaran'] ?? '2024/2025';

/* =============================
   AMBIL DATA SISWA
============================= */

$stmt = $conn->prepare("
SELECT s.nama_siswa, s.nis, k.nama_kelas, kel.status
FROM kelulusan kel
JOIN tb_siswa s ON kel.nis = s.nis
JOIN tb_kelas k ON s.id_kelas = k.id_kelas
WHERE kel.nis = ? AND kel.tahun_ajaran = ?
");

$stmt->bind_param("ss", $nis, $tahun);
$stmt->execute();
$result = $stmt->get_result();

if($result->num_rows == 0){
    die("
    <h2>Data Siswa Tidak Ditemukan</h2>
    <p>NIS: <strong>$nis</strong></p>
    <p>Tahun Ajaran: <strong>$tahun</strong></p>
    <p><a href='javascript:history.back()'>Kembali</a></p>
    ");
}

$data = $result->fetch_assoc();

/* =============================
   CEK STATUS
============================= */

if($data['status'] != 'LULUS'){
    die("Siswa tidak dinyatakan LULUS.");
}

/* =============================
   AMBIL SETTING KEPSEK
============================= */

$stmt2 = $conn->prepare("
SELECT nama_kepsek, nip_kepsek, tanggal_pengumuman
FROM setting_kelulusan
WHERE tahun_ajaran = ?
");
$stmt2->bind_param("s", $tahun);
$stmt2->execute();
$setting = $stmt2->get_result()->fetch_assoc();

if(!$setting){
    die("
    <h2>Setting Kepala Sekolah Belum Diisi</h2>
    <p>Tahun Ajaran: <strong>$tahun</strong></p>
    <p>Silakan isi setting di <a href='../kelulusan/'>halaman kelulusan</a></p>
    ");
}

/* =============================
   FORMAT TANGGAL
============================= */

$tanggal = date('d F Y', strtotime($setting['tanggal_pengumuman']));

/* =============================
   TEMPLATE HTML SKL
============================= */

$html = "
<html>
<head>
<style>
body {
    font-family: Arial, sans-serif;
    text-align: center;
}
.kop {
    font-size: 20px;
    font-weight: bold;
}
.judul {
    margin-top: 30px;
    font-size: 22px;
    font-weight: bold;
    text-decoration: underline;
}
.isi {
    margin-top: 30px;
    font-size: 16px;
    text-align: justify;
}
.ttd {
    margin-top: 60px;
    text-align: right;
}
</style>
</head>
<body>

<div class='kop'>
SMKN 1 CIKAMPEK
</div>

<div class='judul'>
SURAT KETERANGAN LULUS
</div>

<div class='isi'>
Yang bertanda tangan di bawah ini, Kepala SMKN 1 Cikampek menerangkan bahwa:

<br><br>

Nama : <b>{$data['nama_siswa']}</b><br>
NIS  : <b>{$data['nis']}</b><br>
Kelas: <b>{$data['nama_kelas']}</b><br><br>

Telah dinyatakan <b>LULUS</b> pada Tahun Pelajaran <b>{$tahun}</b>.

</div>

<div class='ttd'>
Cikampek, {$tanggal}<br><br><br>

<b>{$setting['nama_kepsek']}</b><br>
NIP. {$setting['nip_kepsek']}
</div>

</body>
</html>
";

/* =============================
   GENERATE PDF
============================= */

$options = new Options();
$options->set('isRemoteEnabled', true);

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$dompdf->stream("SKL_{$data['nis']}.pdf", array("Attachment" => false));
exit;
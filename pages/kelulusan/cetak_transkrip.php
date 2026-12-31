<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../../login.php');
    exit;
}

include '../../config/koneksi.php';

// Ambil parameter dari URL
$nis = isset($_GET['nis']) ? $_GET['nis'] : '';
$tahun = isset($_GET['tahun']) ? $_GET['tahun'] : '';

// Validasi nis
if(empty($nis)){
    die("NIS tidak ditemukan!");
}

// Ambil data siswa
$qSiswa = $conn->prepare("
    SELECT s.id_siswa, s.nis, s.nama_siswa, s.id_kelas, k.nama_kelas, k.id_jurusan
    FROM tb_siswa s
    JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    WHERE s.nis = ?
");

if (!$qSiswa) {
    die("Error prepare: " . $conn->error);
}

$qSiswa->bind_param("s", $nis);
$qSiswa->execute();
$resultSiswa = $qSiswa->get_result();

if(!$resultSiswa || $resultSiswa->num_rows == 0){
    die("Siswa tidak ditemukan!");
}

$siswa = $resultSiswa->fetch_assoc();
$id_siswa = $siswa['id_siswa'];
$id_jurusdomain_siswa = $siswa['id_jurusan'];

// Ambil nama_jurusan dari tabel jurusan
$nama_jurusan = ucwords(strtolower('-'));
if($id_jurusdomain_siswa){
    $qJurusan = $conn->query("SELECT nama_jurusan FROM jurusan WHERE id_jurusan = " . intval($id_jurusdomain_siswa));
    if($qJurusan && $qJurusan->num_rows > 0){
        $rowJurusan = $qJurusan->fetch_assoc();
        $nama_jurusan = ucwords(strtolower($rowJurusan['nama_jurusan']));
    }
}

// Ambil tahun default jika kosong
if(empty($tahun)){
    $qTahun = $conn->query("SELECT DISTINCT tahun_pelajaran FROM tb_leger_nilai ORDER BY tahun_pelajaran DESC LIMIT 1");
    if($qTahun && $qTahun->num_rows > 0){
        $rowTahun = $qTahun->fetch_assoc();
        $tahun = $rowTahun['tahun_pelajaran'];
    } else {
        $tahun = '2024/2025';
    }
}

// Ambil mapel untuk siswa ini (mapel umum + mapel jurusdomain)
$mapelResult = $conn->query("
    SELECT * FROM mapel 
    WHERE id_jurusan IS NULL OR id_jurusan = " . intval($id_jurusdomain_siswa) . "
    ORDER BY COALESCE(urutan, 999), id_jurusan, nama_mapel
");

$mapelArray = [];
while ($rowMapel = $mapelResult->fetch_assoc()) {
    $mapelArray[] = $rowMapel;
}

// Ambil nilai untuk siswa ini
$nilaiResult = $conn->query("SELECT * FROM tb_leger_nilai WHERE id_siswa = $id_siswa");
$nilaiByMapelSemester = [];
while ($rowNilai = $nilaiResult->fetch_assoc()) {
    $nilaiByMapelSemester[$rowNilai['id_pelajaran']][$rowNilai['semester']] = $rowNilai['nilai'];
}

// Ambil setting kepala sekolah
$setting = $conn->query("SELECT * FROM setting_kelulusan WHERE tahun_ajaran = '$tahun'")->fetch_assoc();
$nama_kepsek = isset($setting['nama_kepsek']) ? $setting['nama_kepsek'] : '-';
$nip_kepsek = isset($setting['nip_kepsek']) ? $setting['nip_kepsek'] : '-';
$tanggal_pengumuman = isset($setting['tanggal_pengumuman']) ? date('d F Y', strtotime($setting['tanggal_pengumuman'])) : date('d F Y');

// Ambil data PKL siswa (lokasi perusahaan)
$pklQuery = $conn->query("
    SELECT p.nama_perusahaan 
    FROM data_pkl dp 
    JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan 
    WHERE dp.id_siswa = $id_siswa 
    ORDER BY dp.id_pkl DESC LIMIT 1
");
$pklData = $pklQuery ? $pklQuery->fetch_assoc() : null;
$lokasi_pkl = $pklData ? $pklData['nama_perusahaan'] : '-';

?>

<!DOCTYPE html>
<html>
<head>
<title>Transkrip Nilai - <?= htmlspecialchars(ucwords(strtolower($siswa['nama_siswa']))) ?></title>
<style>
body {
    font-family: Arial, sans-serif;
    font-size: 12px;
}

body::before {
    content: "";
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-image: url('../../assets/logo.png');
    background-repeat: no-repeat;
    background-position: center center;
    background-size: 350px 350px;
    opacity: 0.15;
    z-index: -1;
    pointer-events: none;
}

.kop {
    text-align: center;
    line-height: 1.4;
}

.kop h3, .kop h4 {
    margin: 2px 0;
}

.judul {
    text-align: center;
    margin-top: 20px;
    font-weight: bold;
    font-size: 16px;
}

.identitas {
    margin-top: 20px;
    width: 100%;
}

.identitas td {
    padding: 3px;
    text-align: left;
}

table.nilai {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
    font-size: 11px;
}

.nilai th, .nilai td {
    border: 1px solid #000;
    padding: 5px;
    text-align: center;
}

.nilai td.text-left {
    text-align: left;
}

.nilai th {
    font-weight: bold;
}

.text-left {
    text-align: left;
}

.print-btn {
    margin-top: 20px;
    text-align: left;
}

@media print {
    body::before {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .print-btn { display:none; }
}
</style>
</head>
<body>

<div class="kop">
    <h4>PEMERINTAH DAERAH PROVINSI JAWA BARAT</h4>
    <h4>DINAS PENDIDIKAN</h4>
    <h4>SEKOLAH MENENGAH KEJURUAN NEGERI 1 CIKAMPEK</h4>
    <div>Jalan Sukamanah Timur Cikampek</div>

<div class="judul">TRANSKRIP NILAI</div>

<table class="identitas">
<tr>
    <td width="200">Nama</td>
    <td>: <?= ucwords(strtolower($siswa['nama_siswa'])) ?></td>
</tr>
<tr>
    <td>NIS</td>
    <td>: <?= $siswa['nis'] ?></td>
</tr>
<tr>
    <td>Program Keahlian</td>
    <td>: <?= $nama_jurusan ?></td>
</tr>
<tr>
    <td>Kelas</td>
    <td>: <?= strtoupper($siswa['nama_kelas']) ?></td>
</tr>
<tr>
    <td>Tahun Ajaran</td>
    <td>: <?= $tahun ?></td>
</tr>
</table>

<table class="nilai">
<thead>
<tr>
    <th rowspan="2" style="width: 40px;">NO</th>
    <th rowspan="2" class="text-left">MATA PELAJARAN</th>
    <th colspan="6">NILAI SEMESTER</th>
    <th rowspan="2">NILAI AKHIR</th>
</tr>
<tr>
    <th>1</th>
    <th>2</th>
    <th>3</th>
    <th>4</th>
    <th>5</th>
    <th>6</th>
</tr>
</thead>
<tbody>

<?php 
$no = 1;
foreach($mapelArray as $mapel):

$total = 0;
$count = 0;

for($s = 1; $s <= 6; $s++){
    if(isset($nilaiByMapelSemester[$mapel['id_mapel']][$s])){
        $total += $nilaiByMapelSemester[$mapel['id_mapel']][$s];
        $count++;
    }
}

$rata = $count > 0 ? intval(round($total/$count)) : '-';
?>

<tr>
<td><?= $no++ ?></td>
<td class="text-left"><?= htmlspecialchars($mapel['nama_mapel']) ?></td>

<?php for($s = 1; $s <= 6; $s++): ?>
<td><?= isset($nilaiByMapelSemester[$mapel['id_mapel']][$s]) ? intval($nilaiByMapelSemester[$mapel['id_mapel']][$s]) : '-' ?></td>
<?php endfor; ?>

<td><?= $rata ?></td>

</tr>

<?php endforeach; ?>

</tbody>
</table>

<p style="margin-top: 15px; text-align: left;"><strong>Lokasi Praktek Kerja Industri :</strong> <?= htmlspecialchars($lokasi_pkl) ?></p>

<div class="print-btn">
    <button onclick="window.print()">Cetak</button>
    <button onclick="window.close()">Tutup</button>
</div>

<div style="margin-top: 30px; text-align: center;">
    <p>Cikampek, <?= htmlspecialchars($tanggal_pengumuman) ?></p>
    <p>Mengetahui,<br>Kepala Sekolah</p>
    <br><br><br>
    <p><strong><?= htmlspecialchars($nama_kepsek) ?></strong></p>
    <p>NIP. <?= htmlspecialchars($nip_kepsek) ?></p>
</div>

</body>
</html>


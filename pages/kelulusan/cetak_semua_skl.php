<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../../login.php');
    exit;
}

include '../../config/koneksi.php';

// Ambil parameter
$tahun = isset($_GET['tahun']) ? $_GET['tahun'] : '';
$kelas = isset($_GET['kelas']) ? $_GET['kelas'] : '';

// Jika kosong, ambil default
if(empty($tahun)){
    $qTahun = $conn->query("SELECT DISTINCT tahun_pelajaran FROM tb_leger_nilai ORDER BY tahun_pelajaran DESC LIMIT 1");
    if($qTahun && $qTahun->num_rows > 0){
        $rowTahun = $qTahun->fetch_assoc();
        $tahun = $rowTahun['tahun_pelajaran'];
    }
}

// Query data siswa
if(!empty($kelas)){
    $q = $conn->prepare("
        SELECT s.nis, s.nama_siswa, k.nama_kelas
        FROM kelulusan kel
        JOIN tb_siswa s ON kel.nis = s.nis
        JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE kel.tahun_ajaran = ? AND s.id_kelas = ?
    ");
    $q->bind_param("si", $tahun, $kelas);
} else {
    $q = $conn->prepare("
        SELECT s.nis, s.nama_siswa, k.nama_kelas
        FROM kelulusan kel
        JOIN tb_siswa s ON kel.nis = s.nis
        JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE kel.tahun_ajaran = ?
    ");
    $q->bind_param("s", $tahun);
}
$q->execute();
$result = $q->get_result();

// Ambil setting kelulusan
$setting = $conn->query("SELECT * FROM setting_kelulusan WHERE tahun_ajaran = '$tahun'")->fetch_assoc();
?>

<!DOCTYPE html>
<html>
<head>
<title>Cetak Semua SKL - <?= $tahun ?></title>
<style>
    body { font-family: Arial, sans-serif; padding: 20px; }
    .info { margin-bottom: 20px; }
    table { width: 100%; border-collapse: collapse; margin-top: 20px; }
    th, td { border: 1px solid #000; padding: 8px; text-align: left; }
    th { background-color: #f0f0f0; }
    .btn-cetak { margin-top: 20px; padding: 10px 20px; background: #007bff; color: white; border: none; cursor: pointer; }
    @media print { .no-print { display: none; } .skl-page { page-break-after: always; } }
</style>
</head>
<body>

<div class="no-print">
    <h2>Cetak Semua SKL - Tahun <?= $tahun ?></h2>
    <?php 
    // Ambil nama kelas jika ada filter kelas
    $namaKelas = 'Semua Kelas';
    if(!empty($kelas)){
        $kelasInfo = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = '$kelas'")->fetch_assoc();
        $namaKelas = isset($kelasInfo['nama_kelas']) ? $kelasInfo['nama_kelas'] : 'Kelas ' . $kelas;
    }
    ?>
    <p>Kelas: <?= $namaKelas ?></p>
    <p>Total Siswa: <?= $result->num_rows ?></p>
    <button onclick="window.print()" class="btn-cetak">Cetak Semua</button>
    <button onclick="window.close()" class="btn-cetak" style="background: #6c757d;">Tutup</button>
    <hr>
</div>

<?php
$no = 1;
while($row = $result->fetch_assoc()){
?>

<div class="skl-page" style="page-break-after: always; padding: 20px;">
    <div style="text-align: center; margin-bottom: 20px;">
        <h2>SURAT KETERANGAN LULUSAN</h2>
    </div>
    
    <table style="width: 100%; border: none;">
        <tr>
            <td style="border: none; width: 150px;"><strong>Nama:</strong></td>
            <td style="border: none;"><?= $row['nama_siswa'] ?></td>
        </tr>
        <tr>
            <td style="border: none; width: 150px;"><strong>NIS:</strong></td>
            <td style="border: none;"><?= $row['nis'] ?></td>
        </tr>
        <tr>
            <td style="border: none; width: 150px;"><strong>Kelas:</strong></td>
            <td style="border: none;"><?= $row['nama_kelas'] ?></td>
        </tr>
        <tr>
            <td style="border: none; width: 150px;"><strong>Tahun Ajaran:</strong></td>
            <td style="border: none;"><?= $tahun ?></td>
        </tr>
    </table>
    
    <div style="margin-top: 30px;">
        <p>Dengan ini menyatakan bahwa siswa tersebut di atas telah dinyatakan <strong>LULUS</strong> dari sekolah.</p>
        <p>Tanggal Pengumuman: <?= isset($setting['tanggal_pengumuman']) ? date('d-m-Y', strtotime($setting['tanggal_pengumuman'])) : '-' ?></p>
    </div>
    
    <div style="margin-top: 50px; text-align: right;">
        <p>Mengetahui,<br>Kepala Sekolah</p>
        <br><br><br>
        <p><?= isset($setting['nama_kepsek']) ? $setting['nama_kepsek'] : '_________________________' ?></p>
        <p>NIP: <?= isset($setting['nip_kepsek']) ? $setting['nip_kepsek'] : '-' ?></p>
    </div>
</div>

<?php } ?>

</body>
</html>

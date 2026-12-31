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

// Ambil setting kepala sekolah
$setting = $conn->query("SELECT * FROM setting_kelulusan WHERE tahun_ajaran = '$tahun'")->fetch_assoc();
$nama_kepsek = isset($setting['nama_kepsek']) ? $setting['nama_kepsek'] : '-';
$nip_kepsek = isset($setting['nip_kepsek']) ? $setting['nip_kepsek'] : '-';
$tanggal_pengumuman = isset($setting['tanggal_pengumuman']) ? date('d F Y', strtotime($setting['tanggal_pengumuman'])) : date('d F Y');

// Query data siswa dengan id_siswa dan id_jurusdomain
if(!empty($kelas)){
    $q = $conn->prepare("
        SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas, k.id_jurusan
        FROM kelulusan kel
        JOIN tb_siswa s ON kel.nis = s.nis
        JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE kel.tahun_ajaran = ? AND s.id_kelas = ?
    ");
    $q->bind_param("si", $tahun, $kelas);
} else {
    $q = $conn->prepare("
        SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas, k.id_jurusan
        FROM kelulusan kel
        JOIN tb_siswa s ON kel.nis = s.nis
        JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE kel.tahun_ajaran = ?
    ");
    $q->bind_param("s", $tahun);
}
$q->execute();
$result = $q->get_result();

?>

<!DOCTYPE html>
<html>
<head>
<title>Cetak Semua Transkrip - <?= $tahun ?></title>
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

    .info { margin-bottom: 20px; }
    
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

    .btn-cetak { margin-top: 20px; padding: 10px 20px; background: #007bff; color: white; border: none; cursor: pointer; }
    .print-area { display: none; }
    
    @media print {
        body::before {
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .no-print { display: none; }
    }
</style>
</head>
<body>

<div class="no-print">
    <h2>Cetak Semua Transkrip - Tahun <?= $tahun ?></h2>
    <p>Kelas: <?= !empty($kelas) ? $kelas : 'Semua Kelas' ?></p>
    <p>Total Siswa: <?= $result->num_rows ?></p>
    <button onclick="window.print()" class="btn-cetak">Cetak Semua</button>
    <button onclick="window.close()" class="btn-cetak" style="background: #6c757d;">Tutup</button>
    <hr>
</div>

<?php
$no = 1;
while($row = $result->fetch_assoc()){
    
    $id_siswa = $row['id_siswa'];
    $id_jurusdomain_siswa = $row['id_jurusan'];
    
    // Ambil nama_jurusan
    $nama_jurusan = ucwords(strtolower('-'));
    if($id_jurusdomain_siswa){
        $qJurusan = $conn->query("SELECT nama_jurusan FROM jurusan WHERE id_jurusan = " . intval($id_jurusdomain_siswa));
        if($qJurusan && $qJurusan->num_rows > 0){
            $rowJurusan = $qJurusan->fetch_assoc();
            $nama_jurusan = ucwords(strtolower($rowJurusan['nama_jurusan']));
        }
    }
    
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

<div style="page-break-after: always; padding: 20px;">
    <div style="text-align: center; margin-bottom: 20px;">
        <h4>PEMERINTAH DAERAH PROVINSI JAWA BARAT</h4>
        <h4>DINAS PENDIDIKAN</h4>
        <h4>SEKOLAH MENENGAH KEJURUAN NEGERI 1 CIKAMPEK</h4>
        <div>Jalan Sukamanah Timur Cikampek</div>
        <h2 style="margin-top: 20px;">TRANSKRIP NILAI</h2>
    </div>
    
    <table class="identitas">
        <tr>
            <td width="200">Nama</td>
            <td>: <?= ucwords(strtolower($row['nama_siswa'])) ?></td>
        </tr>
        <tr>
            <td>NIS</td>
            <td>: <?= $row['nis'] ?></td>
        </tr>
        <tr>
            <td>Program Keahlian</td>
            <td>: <?= $nama_jurusan ?></td>
        </tr>
        <tr>
            <td>Kelas</td>
            <td>: <?= strtoupper($row['nama_kelas']) ?></td>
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
            // Ambil mapel untuk siswa ini
            $mapelResult = $conn->query("
                SELECT * FROM mapel 
                WHERE id_jurusan IS NULL OR id_jurusan = " . intval($id_jurusdomain_siswa) . "
                ORDER BY COALESCE(urutan, 999), id_jurusan, nama_mapel
            ");

            
            $mapelArray = [];
            while ($rowMapel = $mapelResult->fetch_assoc()) {
                $mapelArray[] = $rowMapel;
            }
            
            // Ambil nilai
            $nilaiResult = $conn->query("SELECT * FROM tb_leger_nilai WHERE id_siswa = $id_siswa");
            $nilaiByMapelSemester = [];
            while ($rowNilai = $nilaiResult->fetch_assoc()) {
                $nilaiByMapelSemester[$rowNilai['id_pelajaran']][$rowNilai['semester']] = $rowNilai['nilai'];
            }
            
            $no2 = 1;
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
                <td><?= $no2++ ?></td>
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
    
    <div style="margin-top: 30px; text-align: center;">
        <p>Cikampek, <?= htmlspecialchars($tanggal_pengumuman) ?></p>
        <p>Mengetahui,<br>Kepala Sekolah</p>
        <br><br><br>
        <p><strong><?= htmlspecialchars($nama_kepsek) ?></strong></p>
        <p>NIP. <?= htmlspecialchars($nip_kepsek) ?></p>
    </div>
</div>

<?php } ?>

</body>
</html>

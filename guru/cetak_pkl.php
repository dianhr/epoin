<?php
session_start();
include '../config/koneksi.php';

// ==========================
// CEK LOGIN SEBAGAI GURU
// ==========================
if (!isset($_SESSION['level']) || ($_SESSION['level'] !== 'guru' && $_SESSION['level'] !== 'walas')) {
  header("Location: ../login.php");
  exit;
}
$id_guru = $_SESSION['id_guru'] ?? 0;

// ==========================
// VALIDASI PARAMETER ID_PKL
// ==========================
if (!isset($_GET['id_pkl'])) {
    header("Location: rapot_pkl.php");
    exit;
}

$id_pkl = intval($_GET['id_pkl']);

// ==========================
// AMBIL DATA PKL
// ==========================
$query = "SELECT dp.*, s.nama_siswa, s.nis, k.nama_kelas,
                 p.nama_perusahaan, g.nama_guru AS guru_pembimbing, g.nip AS nip_pembimbing,
                 j.nama_jurusan, gw.nama_guru AS nama_walas, gw.nip AS nip_walas
          FROM data_pkl dp
          JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
          LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
          LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan
          JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
          JOIN guru g ON dp.id_guru = g.id_guru
          LEFT JOIN tb_walas w ON s.id_kelas = w.id_kelas
          LEFT JOIN guru gw ON w.id_guru = gw.id_guru
          WHERE dp.id_pkl = ? AND dp.id_guru = ?";

$stmt = $conn->prepare($query);
if (!$stmt) {
    die("Query gagal: " . $conn->error);
}
$stmt->bind_param("ii", $id_pkl, $id_guru);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: rapot_pkl.php");
    exit;
}

$pkl = $result->fetch_assoc();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <title></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <style>
        body {
            background: #fff;
            color: #000;
            font-family: "Times New Roman", serif;
            font-size: 14px;
            margin: 0;
        }

        @media print {
            @page {
                size: A4;
                margin: 1cm;
            }

            body {
                margin: 0;
            }
        }

        .kop { text-align: center; margin-bottom: 6px; }
        .kop h4, .kop h5 { margin: 0; line-height: 1.3; }
        hr { height: 4px; background-color: #000; margin: 4px 0 8px; border: none; }

        .identitas-table th, .identitas-table td {
            padding: 2px 4px !important;
            line-height: 1.1;
            border: none !important;
        }

        .table-pkl { width: 100%; margin-top: 4px; border: 1px solid #000; }
        .table-pkl th, .table-pkl td { border: 1px solid #000 !important; }
        .table th, .table td { vertical-align: middle !important; }
        .nilai-box {
            font-weight: bold;
            font-size: 24px;
            text-align: center;
            vertical-align: middle;
        }
        .deskripsi-cell {
            text-align: justify;
            vertical-align: middle;
        }

        h6 { margin-top: 8px; margin-bottom: 3px; font-size: 14px; }

        .signature p { margin-bottom: 2px; line-height: 1.2; }
        .signature { margin-top: 25px; }

        .kepsek { margin-top: 120px; } /* posisi kepala sekolah turun */
        .table-kehadiran {
            width: 45%;
            margin-bottom: 4px;
            border: 1px solid #000;
        }
        .table-kehadiran th, .table-kehadiran td {
            padding: 2px;
            font-size: 13px;
            border: 1px solid #000 !important;
        }
        .catatan-box {
            min-height: 40px;
            padding: 6px;
        }

        .nama-pembimbing {
            white-space: nowrap;
            font-size: 13px;
            padding: 3px 4px;
            line-height: 1.3;
            margin-bottom: 2px;
            overflow: visible;
        }

        /* --- PERBESAR NAMA & NIP KEPALA SEKOLAH --- */
        .nama-kepsek {
            font-size: 15px;
            font-weight: bold;
            line-height: 1.3;
            margin-bottom: 0;
        }
        .nip {
            font-size: 13px;
            margin-top: 2px;
        }

        @media print {
            .no-print { display: none; }
            body { margin: 0; }
        }
    </style>
</head>
<body>
<div class="container-fluid p-4">

    <!-- HEADER -->
    <div class="kop">
        <h4><strong>SMK NEGERI 1 CIKAMPEK</strong></h4>
        <h5><strong>RAPORT PRAKTIK KERJA LAPANGAN (PKL)</strong></h5>
        <h5>Tahun Pelajaran 2025 / 2026</h5>
        <hr>
    </div>

    <!-- IDENTITAS SISWA -->
    <table class="table identitas-table mb-2" style="width: 95%; margin-left:auto; margin-right:auto;">
        <tr><th width="32%">Nama Peserta Didik</th><td>: <?= htmlspecialchars($pkl['nama_siswa']) ?></td></tr>
        <tr><th>NIS</th><td>: <?= htmlspecialchars($pkl['nis'] ?? '-') ?></td></tr>
        <tr><th>Kelas</th><td>: <?= htmlspecialchars($pkl['nama_kelas'] ?? '-') ?></td></tr>
        <tr><th>Program Keahlian</th><td>: <?= htmlspecialchars($pkl['nama_jurusan'] ?? '-') ?></td></tr>
        <tr><th>Tempat PKL</th><td>: <?= htmlspecialchars($pkl['nama_perusahaan']) ?></td></tr>
        <tr><th>Tanggal PKL</th><td>: <?= htmlspecialchars(date('d-m-Y', strtotime($pkl['mulai']))) ?> s/d <?= htmlspecialchars(date('d-m-Y', strtotime($pkl['akhir']))) ?></td></tr>
        <tr><th>Nama Pembimbing</th><td>: <?= htmlspecialchars($pkl['guru_pembimbing']) ?></td></tr>
    </table>

    <!-- TABEL TUJUAN PEMBELAJARAN -->
    <table class="table table-bordered table-pkl">
        <thead class="text-center align-middle">
            <tr>
                <th width="38%">TUJUAN PEMBELAJARAN</th>
                <th width="8%">NILAI</th>
                <th width="54%">DESKRIPSI</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Menerapkan soft skills yang dibutuhkan dalam dunia kerja</td>
                <td class="nilai-box" rowspan="4"><?= htmlspecialchars($pkl['nilai_pkl'] ?? '-') ?></td>
                <td class="deskripsi-cell" rowspan="4">
                    Peserta didik mengikuti dan melaksanakan kegiatan Praktik Kerja Lapangan dengan baik, 
                    tertib, mampu melakukan analisis usaha secara mandiri, mampu menerapkan kompetensi teknis 
                    baru atau yang belum tuntas dipelajari sesuai konsentrasi keahlian, dan mampu menerapkan etika 
                    berkomunikasi, integritas (jujur, disiplin, komitmen, tanggung jawab), etos kerja, serta 
                    ketaatan terhadap norma, K3LH, dan POS yang berlaku di dunia kerja.
                </td>
            </tr>
            <tr><td>Menerapkan norma, POS, dan K3LH yang ada pada dunia kerja</td></tr>
            <tr><td>Menerapkan kompetensi teknis yang sudah dipelajari di sekolah dan/atau baru dipelajari pada dunia kerja</td></tr>
            <tr><td>Memahami alur bisnis dunia kerja</td></tr>
        </tbody>
    </table>

    <!-- KEHADIRAN -->
    <h6 class="mt-2 mb-1">Kehadiran</h6>
    <table class="table table-bordered table-kehadiran">
        <tr class="text-center">
            <th width="33%">Sakit</th>
            <th width="33%">Izin</th>
            <th width="34%">Alpa</th>
        </tr>
        <tr class="text-center">
            <td>-</td>
            <td>-</td>
            <td>-</td>
        </tr>
    </table>

    <!-- CATATAN -->
    <h6>Catatan:</h6>
    <p class="border catatan-box">-</p>

    <!-- TANDA TANGAN -->
    <div class="row signature">
        <div class="col-4 text-center">
            <p>Mengetahui,</p>
            <p><strong>Wali Kelas</strong></p>
            <br><br><br>
            <p class="nama-pembimbing"><u><?= htmlspecialchars($pkl['nama_walas'] ?? '-') ?></u></p>
            <p class="nip">NIP. <?= htmlspecialchars($pkl['nip_walas'] ?? '-') ?></p>
        </div>

        <div class="col-4 text-center kepsek">
            <p><strong>Kepala SMKN 1 Cikampek</strong></p>
            <br><br><br>
            <p class="nama-kepsek"><u>Jaka Slamet Riyadi, S.Pd, M.Pd</u></p>
            <p class="nip">NIP. 196701191990031005</p>
        </div>

        <div class="col-4 text-center">
            <p>Karawang, 22 Desember 2025</p>
            <p><strong>Guru Pembimbing</strong></p>
            <br><br><br>
            <p class="nama-pembimbing"><u><?= htmlspecialchars($pkl['guru_pembimbing']) ?></u></p>
            <p class="nip">NIP. <?= htmlspecialchars($pkl['nip_pembimbing'] ?? '-') ?></p>
        </div>
    </div>

    <!-- TOMBOL -->
    <div class="text-center mt-3 no-print">
        <button class="btn btn-primary" onclick="window.print()">🖨️ Cetak Rapot</button>
        <a href="create_rapot_pkl.php" class="btn btn-secondary">⬅️ Kembali</a>
    </div>
</div>
</body>
</html>

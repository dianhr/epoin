<?php
session_start();
include '../../config/koneksi.php';

// Cek login dan role (hanya walas dan admin yang bisa cetak - konsisten dengan cetak.php)
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['walas', 'admin'])) {
    header('Location: ../../login.php');
    exit;
}

// Ambil parameter dari URL
$id_siswa = isset($_GET['id_siswa']) ? intval($_GET['id_siswa']) : 0;
$tahun_pelajaran = isset($_GET['tahun_pelajaran']) ? $_GET['tahun_pelajaran'] : '';
$semester = isset($_GET['semester']) ? intval($_GET['semester']) : 0;
$kelas = isset($_GET['kelas']) ? intval($_GET['kelas']) : 0;

// Validasi parameter
if ($id_siswa <= 0 || empty($tahun_pelajaran) || $semester <= 0 || $kelas <= 0) {
    echo "Parameter tidak lengkap!";
    exit();
}

// Ambil nama kelas saja (karena di tb_kelas tidak ada kolom walas_id)
$stmt_kelas = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
if (!$stmt_kelas) {
    die("Prepare statement kelas gagal: " . $conn->error);
}
$stmt_kelas->bind_param("i", $kelas);
$stmt_kelas->execute();
$res_kelas = $stmt_kelas->get_result();
$row_kelas = $res_kelas->fetch_assoc();
$nama_kelas = $row_kelas['nama_kelas'] ?? 'Kelas Tidak Diketahui';
$wali_kelas_nama = 'Belum diatur'; // Karena belum ada sistem walas_id di tabel
$stmt_kelas->close();

// Ambil data siswa dari tb_siswa terlebih dahulu (termasuk s.nis sebagai fallback NIPD)
$has_nisn_col = false;
if ($chkN = @$conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'nisn'")) {
    $has_nisn_col = ($chkN->num_rows > 0);
}
$sel_nisn_tb = $has_nisn_col ? 's.nisn AS nisn_tb' : "'' AS nisn_tb";
$stmt = $conn->prepare("
    SELECT s.id_siswa, s.nis AS nis_tb, s.nama_siswa, $sel_nisn_tb, s.foto_siswa
    FROM tb_siswa s
    WHERE s.id_siswa = ?
    LIMIT 1
");
if (!$stmt) {
    die("Prepare statement gagal: " . $conn->error);
}
$stmt->bind_param("i", $id_siswa);
if (!$stmt->execute()) {
    die("Execute gagal: " . $stmt->error);
}
$tb_siswa = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$tb_siswa) {
    echo "Data siswa tidak ditemukan: id_siswa=$id_siswa";
    exit;
}

// Cocokkan ke dapodik_siswa dengan prioritas: NISN -> NIPD/NIS -> Nama Persis -> Nama Dinormalisasi (abaikan `/', spasi ganda)
$dp_row = null;
$dp_order = 'ORDER BY id_dapodik DESC';
if ($chkUpd = @$conn->query("SHOW COLUMNS FROM dapodik_siswa LIKE 'updated_at'")) {
    if ($chkUpd->num_rows > 0) $dp_order = 'ORDER BY updated_at DESC, id_dapodik DESC';
}

$tb_nisn = trim((string)($tb_siswa['nisn_tb'] ?? ''));
$tb_nis  = trim((string)($tb_siswa['nis_tb'] ?? ''));
$tb_nama = trim((string)($tb_siswa['nama_siswa'] ?? ''));

if ($tb_nisn !== '') {
    $stDp = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE TRIM(nisn) = ? $dp_order LIMIT 1");
    if ($stDp) {
        $stDp->bind_param('s', $tb_nisn);
        if ($stDp->execute()) $dp_row = $stDp->get_result()->fetch_assoc();
        $stDp->close();
    }
}
if (!$dp_row && $tb_nis !== '') {
    $stDp = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE TRIM(nipd) = ? $dp_order LIMIT 1");
    if ($stDp) {
        $stDp->bind_param('s', $tb_nis);
        if ($stDp->execute()) $dp_row = $stDp->get_result()->fetch_assoc();
        $stDp->close();
    }
}
if (!$dp_row && $tb_nama !== '') {
    $norm_nama = strtolower(preg_replace('/[`\'’‘\s]+/u', '', $tb_nama));
    $stDp = @$conn->prepare("
        SELECT * FROM dapodik_siswa
        WHERE LOWER(TRIM(nama)) = LOWER(?)
           OR REPLACE(REPLACE(REPLACE(REPLACE(LOWER(TRIM(nama)), '`', ''), '''', ''), '’', ''), ' ', '') = ?
        $dp_order
        LIMIT 1
    ");
    if ($stDp) {
        $stDp->bind_param('ss', $tb_nama, $norm_nama);
        if ($stDp->execute()) $dp_row = $stDp->get_result()->fetch_assoc();
        $stDp->close();
    }
}

$siswa = array_merge($dp_row ?: [], $tb_siswa);

// Ambil data sekolah dari tb_sekolah (sama persis seperti yang digunakan di cetak.php)
$sekolah_result = $conn->query("SELECT * FROM tb_sekolah LIMIT 1");
$sekolah = $sekolah_result ? $sekolah_result->fetch_assoc() : null;

// --- Identitas sekolah (fallback sama seperti cetak.php) ---
$nama_sekolah   = ($sekolah && !empty($sekolah['nama_sekolah'])) ? $sekolah['nama_sekolah'] : 'SMKN 1 CIKAMPEK';
$alamat_sekolah = ($sekolah && !empty($sekolah['alamat'])) ? $sekolah['alamat'] : 'Jalan Sukamanah Timur, Cikampek, Kabupaten Karawang';
$kode_pos      = ($sekolah && !empty($sekolah['kode_pos'])) ? $sekolah['kode_pos'] : '41373';
$telp_sekolah  = ($sekolah && !empty($sekolah['telp'])) ? $sekolah['telp'] : '(0264) 301849';
$website_sekolah = ($sekolah && !empty($sekolah['website'])) ? $sekolah['website'] : 'www.smkn1cikampek.sch.id';

// Tentukan nama lengkap, NISN, dan NIPD dengan fallback aman ke tb_siswa
$pick_val = function (...$vals) {
    foreach ($vals as $v) {
        $t = trim((string)($v ?? ''));
        if ($t !== '' && $t !== '-') return $t;
    }
    return '-';
};
$nama_lengkap = $pick_val($siswa['nama'] ?? '', $siswa['nama_siswa'] ?? '', 'Nama Siswa');
$nisn = $pick_val($siswa['nisn'] ?? '', $siswa['nisn_tb'] ?? '');
$nipd = $pick_val($siswa['nipd'] ?? '', $siswa['nis_tb'] ?? '');

// Resolusi path foto siswa (mendukung bare filename di uploads/siswa/, uploads/foto_siswa/, atau path langsung)
$foto_cover_src = '';
$raw_foto = trim((string)($siswa['foto_siswa'] ?? ''));
if ($raw_foto !== '') {
    $root_dir = dirname(__DIR__, 2);
    $clean_f = ltrim(str_replace('\\', '/', $raw_foto), '/');
    $cands = [
        $clean_f,
        'uploads/siswa/' . basename($clean_f),
        'uploads/foto_siswa/' . basename($clean_f),
        'assets/foto_siswa/' . basename($clean_f),
    ];
    foreach ($cands as $c) {
        if (is_file($root_dir . '/' . $c)) {
            $foto_cover_src = '../../' . $c;
            break;
        }
    }
}
?><!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Cover Rapor - <?= htmlspecialchars($nama_lengkap) ?></title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            background-color: #f4f4f4;
            color: #000;
        }
        .page {
            background-color: #fff;
            width: 210mm;
            min-height: 297mm;
            padding: 20mm;
            margin: 10px auto;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            box-sizing: border-box;
            position: relative;
        }
        .header-page1 {
            text-align: center;
            margin-top: 40px;
        }


        .school-title {
            font-size: 16px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        .school-name {
            font-size: 20px;
            font-weight: bold;
            margin-bottom: 40px;
        }
        .student-box {
            border: 2px solid #000;
            padding: 15px;
            display: inline-block;
            margin-bottom: 40px;
            width: 60%;
        }
        .foto-frame-cover {
            width: 120px;
            height: 150px;
            margin: 0 auto;
            border: 1.5px solid #000;
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            box-sizing: border-box;
        }
        .foto-frame-cover img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center top;
            display: block;
        }
        .foto-frame-empty {
            color: #9ca3af;
            font-size: 12px;
            line-height: 1.4;
            text-align: center;
            letter-spacing: 0.4px;
            user-select: none;
        }
        .footer-page1 {
            margin-top: 50px;
            font-size: 14px;
            font-weight: bold;
        }
        
        /* Halaman 2 Styling */
        .page2-header {
            text-align: center;
            font-weight: bold;
            font-size: 14px;
            margin-bottom: 10px;
        }
        .info-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }
        .info-table td {
            padding: 8px 4px;
            vertical-align: top;
        }
        .info-table td.label {
            width: 35%;
            font-weight: bold;
        }
        .info-table td.separator {
            width: 2%;
        }
        .info-table td.value {
            width: 63%;
        }
        @media print {
            body {
                background-color: #fff;
                padding: 0;
            }
            .page {
                box-shadow: none;
                margin: 0;
                width: 100%;
                page-break-after: always;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body class="bg-light p-4">
    <!-- Tombol untuk print (hanya tampil di layar, tidak saat cetak) -->
    <div class="no-print mb-4 text-center">
        <button onclick="window.print()" class="btn btn-primary">
            <i class="fas fa-print me-2"></i>Cetak Cover Rapor
        </button>
        <a href="index.php?tahun_pelajaran=<?= urlencode($tahun_pelajaran) ?>&semester=<?= $semester ?>&kelas=<?= $kelas ?>&tampil=1" class="btn btn-secondary ms-2">
            <i class="fas fa-arrow-left me-2"></i>Kembali
        </a>
    </div>

    <!-- HALAMAN 1: COVER UTAMA RAPOR -->
    <div class="page">
        <div class="header-page1">
            <!-- 1. Logo Jawa Barat (paling atas) -->
            <div style="text-align: center; margin-bottom: 20px;">
                <img src="../../assets/jabar.png" alt="Logo Jawa Barat" style="width: 100px; height: 100px; object-fit: contain;">
            </div>
            
            <!-- 2. Tulisan SEKOLAH MENENGAH KEJURUAN (SMK) -->
            <div class="school-title" style="text-align: center; margin-bottom: 30px;">
                SEKOLAH MENENGAH KEJURUAN<br>
                (SMK)
            </div>
            
            <!-- 3. Logo Sekolah -->
            <div style="text-align: center; margin-bottom: 24px;">
                <img src="../../assets/logo.png" alt="Logo Sekolah" style="width: 165px; height: 165px; object-fit: contain;">
            </div>
            
            <!-- Nama Sekolah -->
            <div class="school-name" style="text-align: center; margin-bottom: 28px;"><?= htmlspecialchars($nama_sekolah) ?></div>
            
            <!-- 4 & 5. Nama Murid dan NISN/NIPD -->
            <div class="student-box" style="margin: 0 auto 30px auto;">
                <div style="font-size: 14px; margin-bottom: 5px;">Nama Murid</div>
                <div style="font-size: 18px; font-weight: bold; margin-bottom: 15px;"><?= htmlspecialchars($nama_lengkap) ?></div>
                <div style="font-size: 14px; margin-bottom: 5px;">NISN / NIPD</div>
                <div style="font-size: 16px; font-weight: bold;"><?= htmlspecialchars($nisn) ?> / <?= htmlspecialchars($nipd) ?></div>
            </div>
            
            <!-- Foto Siswa -->
            <div style="text-align: center; margin-bottom: 36px;">
                <div class="foto-frame-cover">
                    <?php if ($foto_cover_src !== ''): ?>
                        <img src="<?= htmlspecialchars($foto_cover_src) ?>" alt="Foto <?= htmlspecialchars($nama_lengkap) ?>">
                    <?php else: ?>
                        <div class="foto-frame-empty">Pas Foto<br>3 &times; 4</div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- 6 & 7. KEMENTERIAN PENDIDIKAN DASAR DAN MENENGAH - REPUBLIK INDONESIA (paling bawah) -->
            <div class="footer-page1" style="text-align: center; margin-top: 40px;">
                KEMENTERIAN PENDIDIKAN DASAR DAN MENENGAH<br>
                REPUBLIK INDONESIA
            </div>
        </div>
    </div>

    <!-- HALAMAN 2: IDENTITAS SEKOLAH -->
    <div class="page">
        <div class="page2-header">
            SEKOLAH MENENGAH KEJURUAN<br>(SMK)
        </div>
        
        <table class="info-table">
            <tr>
                <td class="label">Nama Sekolah</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($nama_sekolah) ?></td>
            </tr>
            <tr>
                <td class="label">NPSN</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($sekolah['npsn'] ?? '20217803') ?></td>
            </tr>
            <tr>
                <td class="label">NIS/NSS/NDS</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($sekolah['nis_nss'] ?? '311022109138') ?></td>
            </tr>
            <tr>
                <td class="label">Alamat Sekolah</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($alamat_sekolah) ?></td>
            </tr>
            <tr>
                <td class="label">Kelurahan / Desa</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($sekolah['kelurahan'] ?? 'Cikampek Barat') ?></td>
            </tr>
            <tr>
                <td class="label">Kecamatan</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($sekolah['kecamatan'] ?? 'Kec. Cikampek') ?></td>
            </tr>
            <tr>
                <td class="label">Kota/Kabupaten</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($sekolah['kabupaten'] ?? 'Kab. Karawang') ?></td>
            </tr>
            <tr>
                <td class="label">Provinsi</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($sekolah['provinsi'] ?? 'Prov. Jawa Barat') ?></td>
            </tr>
            <tr>
                <td class="label">Website</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($website_sekolah) ?></td>
            </tr>
            <tr>
                <td class="label">E-mail</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($sekolah['email'] ?? 'smknckmpk@gmail.com') ?></td>
            </tr>
        </table>
    </div>

</body>
</html>
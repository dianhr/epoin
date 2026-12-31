<?php
date_default_timezone_set('Asia/Jakarta');
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

tu_require_auth();
tu_ensure_tables($conn);

$id_siswa = (int)($_GET['id'] ?? 0);
if ($id_siswa <= 0) {
    header('Location: data_induk.php');
    exit;
}

// Helper embed gambar lokal menjadi base64 data URI agar aman di Dompdf
function tu_img_data_uri(string $absPath): string
{
    if (!is_file($absPath)) return '';
    $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
    $mimeMap = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
    ];
    $mime = $mimeMap[$ext] ?? 'image/jpeg';
    $raw = @file_get_contents($absPath);
    if ($raw === false) return '';
    return 'data:' . $mime . ';base64,' . base64_encode($raw);
}

// Ambil data utama siswa + kelas + jurusan
$stmt = $conn->prepare("
    SELECT s.*, k.nama_kelas, j.nama_jurusan
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
    WHERE s.id_siswa = ?
    LIMIT 1
");
$stmt->bind_param('i', $id_siswa);
$stmt->execute();
$siswa = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$siswa) {
    header('Location: data_induk.php');
    exit;
}

// Ambil data lengkap dari dapodik_siswa (prioritas: NISN -> NIPD/NIS -> Nama, ambil data terbaru)
$dapodik = [];
$nisVal  = trim((string)($siswa['nis'] ?? ''));
$nisnVal = trim((string)($siswa['nisn'] ?? ''));
$namaVal = trim((string)($siswa['nama_siswa'] ?? ''));

if ($nisnVal !== '') {
    $stD = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE TRIM(nisn) = ? ORDER BY updated_at DESC, id_dapodik DESC LIMIT 1");
    if ($stD) {
        $stD->bind_param('s', $nisnVal);
        if ($stD->execute() && ($rD = $stD->get_result()->fetch_assoc())) $dapodik = $rD;
        $stD->close();
    }
}
if (empty($dapodik) && $nisVal !== '') {
    $stD = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE TRIM(nipd) = ? ORDER BY updated_at DESC, id_dapodik DESC LIMIT 1");
    if ($stD) {
        $stD->bind_param('s', $nisVal);
        if ($stD->execute() && ($rD = $stD->get_result()->fetch_assoc())) $dapodik = $rD;
        $stD->close();
    }
}
if (empty($dapodik) && $namaVal !== '') {
    $stD = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE LOWER(TRIM(nama)) = LOWER(?) ORDER BY updated_at DESC, id_dapodik DESC LIMIT 1");
    if ($stD) {
        $stD->bind_param('s', $namaVal);
        if ($stD->execute() && ($rD = $stD->get_result()->fetch_assoc())) $dapodik = $rD;
        $stD->close();
    }
}

$tu_val = function ($v, $default = '-') {
    $s = trim((string)($v ?? ''));
    return ($s === '' || $s === '-') ? $default : $s;
};

// Susun alamat lengkap tanpa duplikasi prefix
$alamatParts = [];
$jalan = trim((string)($dapodik['alamat_jalan'] ?? ''));
if ($jalan !== '' && $jalan !== '-') {
    $alamatParts[] = $jalan;
} elseif (!empty($siswa['alamat']) && trim((string)$siswa['alamat']) !== '-') {
    $alamatParts[] = trim((string)$siswa['alamat']);
}
$rtVal = trim((string)($dapodik['rt'] ?? ''));
$rwVal = trim((string)($dapodik['rw'] ?? ''));
$rtRw = [];
if ($rtVal !== '' && $rtVal !== '0' && $rtVal !== '-') $rtRw[] = 'RT ' . $rtVal;
if ($rwVal !== '' && $rwVal !== '0' && $rwVal !== '-') $rtRw[] = 'RW ' . $rwVal;
if (!empty($rtRw)) $alamatParts[] = implode('/', $rtRw);

$dusunVal = trim((string)($dapodik['dusun'] ?? ''));
if ($dusunVal !== '' && $dusunVal !== '-') {
    $alamatParts[] = preg_match('/^(dusun|dsn\.?)\b/i', $dusunVal) ? $dusunVal : ('Dusun ' . $dusunVal);
}
$kelVal = trim((string)($dapodik['kelurahan'] ?? ''));
if ($kelVal !== '' && $kelVal !== '-') {
    $alamatParts[] = preg_match('/^(desa|kel\.?|desa\/kel\.?)\b/i', $kelVal) ? $kelVal : ('Desa/Kel. ' . $kelVal);
}
$kecVal = trim((string)($dapodik['kecamatan'] ?? ''));
if ($kecVal !== '' && $kecVal !== '-') {
    $alamatParts[] = preg_match('/^kec\.?\b/i', $kecVal) ? $kecVal : ('Kec. ' . $kecVal);
}
$kodePosVal = trim((string)($dapodik['kode_pos'] ?? ''));
if ($kodePosVal !== '' && $kodePosVal !== '-' && $kodePosVal !== '0') {
    $alamatParts[] = 'Kode Pos ' . $kodePosVal;
}
$alamat_lengkap = !empty($alamatParts) ? implode(', ', $alamatParts) : '-';

// Ambil nilai semua semester (1 s/d 6) dari tb_leger_nilai
$nilai_mapel = [];
$sem_totals = [
    1 => ['sum' => 0, 'cnt' => 0],
    2 => ['sum' => 0, 'cnt' => 0],
    3 => ['sum' => 0, 'cnt' => 0],
    4 => ['sum' => 0, 'cnt' => 0],
    5 => ['sum' => 0, 'cnt' => 0],
    6 => ['sum' => 0, 'cnt' => 0],
];
$stN = @$conn->prepare("
    SELECT ln.id_pelajaran, m.nama_mapel, ln.semester, ln.nilai
    FROM tb_leger_nilai ln
    JOIN mapel m ON m.id_mapel = ln.id_pelajaran
    WHERE ln.id_siswa = ?
    ORDER BY m.nama_mapel ASC, ln.semester ASC, ln.id_leger DESC
");
if ($stN) {
    $stN->bind_param('i', $id_siswa);
    if ($stN->execute()) {
        $resN = $stN->get_result();
        while ($rn = $resN->fetch_assoc()) {
            $mid = (int)$rn['id_pelajaran'];
            $sem = (int)$rn['semester'];
            if ($sem < 1 || $sem > 6) continue;
            if (!isset($nilai_mapel[$mid])) {
                $nilai_mapel[$mid] = [
                    'nama_mapel' => $rn['nama_mapel'],
                    'sem'        => [1 => null, 2 => null, 3 => null, 4 => null, 5 => null, 6 => null],
                ];
            }
            if ($nilai_mapel[$mid]['sem'][$sem] === null && $rn['nilai'] !== null && $rn['nilai'] !== '') {
                $val = (float)$rn['nilai'];
                $nilai_mapel[$mid]['sem'][$sem] = $val;
                $sem_totals[$sem]['sum'] += $val;
                $sem_totals[$sem]['cnt']++;
            }
        }
    }
    $stN->close();
}

// Ambil riwayat PKL siswa jika ada
$pkl_rows = [];
$stPkl = @$conn->prepare("
    SELECT dp.mulai, dp.akhir, dp.nilai_pkl, dp.catatan_pkl, p.nama_perusahaan, g.nama_guru
    FROM data_pkl dp
    LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan
    LEFT JOIN guru g ON g.id_guru = dp.id_guru
    WHERE dp.id_siswa = ?
    ORDER BY dp.mulai DESC
");
if ($stPkl) {
    $stPkl->bind_param('i', $id_siswa);
    if ($stPkl->execute()) {
        $resPkl = $stPkl->get_result();
        while ($rp = $resPkl->fetch_assoc()) $pkl_rows[] = $rp;
    }
    $stPkl->close();
}

$jk_raw   = strtoupper(trim((string)($dapodik['jenis_kelamin'] ?? $siswa['jenis_kelamin'] ?? '')));
$jk_label = ($jk_raw === 'L' || $jk_raw === 'LAKI-LAKI') ? 'Laki-laki' : (($jk_raw === 'P' || $jk_raw === 'PEREMPUAN') ? 'Perempuan' : ($jk_raw ?: '-'));
$tempat_lahir = $tu_val($dapodik['tempat_lahir'] ?? ($siswa['tempat_lahir'] ?? ''));
$tgl_lahir    = !empty($dapodik['tanggal_lahir']) ? tu_tgl_indo($dapodik['tanggal_lahir']) : (!empty($siswa['tanggal_lahir']) ? tu_tgl_indo($siswa['tanggal_lahir']) : '-');

$dp_nipd          = $tu_val($dapodik['nipd'] ?? ($siswa['nis'] ?? ''));
$dp_nisn          = $tu_val($dapodik['nisn'] ?? ($siswa['nisn'] ?? ''));
$dp_nik           = $tu_val($dapodik['nik'] ?? '');
$dp_agama         = $tu_val($dapodik['agama'] ?? ($siswa['agama'] ?? ''));
$dp_rombel        = $tu_val($dapodik['kelas_rombel'] ?? ($dapodik['rombel'] ?? ''));
$dp_tahun_ajaran  = $tu_val($dapodik['tahun_ajaran'] ?? '');
$dp_sekolah_asal  = $tu_val($dapodik['sekolah_asal'] ?? '');
$dp_anak_ke       = (isset($dapodik['anak_ke']) && $dapodik['anak_ke'] !== null && $dapodik['anak_ke'] !== '') ? (string)(int)$dapodik['anak_ke'] : '-';
$dp_berat_badan   = (isset($dapodik['berat_badan']) && is_numeric($dapodik['berat_badan']) && (float)$dapodik['berat_badan'] > 0) ? rtrim(rtrim(number_format((float)$dapodik['berat_badan'], 2, '.', ''), '0'), '.') . ' kg' : '-';
$dp_tinggi_badan  = (isset($dapodik['tinggi_badan']) && is_numeric($dapodik['tinggi_badan']) && (float)$dapodik['tinggi_badan'] > 0) ? rtrim(rtrim(number_format((float)$dapodik['tinggi_badan'], 2, '.', ''), '0'), '.') . ' cm' : '-';
$dp_lintang       = (isset($dapodik['lintang']) && is_numeric($dapodik['lintang'])) ? (float)$dapodik['lintang'] : 0.0;
$dp_bujur         = (isset($dapodik['bujur']) && is_numeric($dapodik['bujur'])) ? (float)$dapodik['bujur'] : 0.0;
$dp_coord_str     = ($dp_lintang != 0.0 && $dp_bujur != 0.0) ? ($dp_lintang . ', ' . $dp_bujur) : '-';
$dp_penerima_kip  = (!empty($dapodik['penerima_kip']) && (int)$dapodik['penerima_kip'] === 1) ? 'Ya' : 'Tidak';
$dp_layak_pip     = (!empty($dapodik['layak_pip']) && (int)$dapodik['layak_pip'] === 1) ? 'Ya' : 'Tidak';
$dp_no_kks        = $tu_val($dapodik['no_kks'] ?? '');
if ($dp_no_kks === '0') $dp_no_kks = '-';
$dp_no_rekening   = $tu_val($dapodik['no_rekening_bank'] ?? '');
$dp_rek_atas_nama = $tu_val($dapodik['rekening_atas_nama'] ?? '');
$has_ortu_data    = !empty($dapodik['nama_ayah']) || !empty($dapodik['nama_ibu']) || !empty($dapodik['pekerjaan_ayah']) || !empty($dapodik['pekerjaan_ibu']);

$logo_jabar = tu_img_data_uri(__DIR__ . '/../../assets/jabar.png');
$logo_smk   = tu_img_data_uri(__DIR__ . '/../../assets/logo.png');
$foto_uri   = !empty($siswa['foto_siswa']) ? tu_img_data_uri(__DIR__ . '/../../' . $siswa['foto_siswa']) : '';

$petugas_nama = $_SESSION['nama'] ?? $_SESSION['username'] ?? 'Petugas Tata Usaha';
$tgl_cetak    = tu_tgl_indo(date('Y-m-d'));

ob_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Buku Induk Siswa - <?= tu_h($siswa['nama_siswa']) ?></title>
<style>
    @page {
        margin: 14mm 14mm 16mm 14mm;
    }
    body {
        font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
        font-size: 9.5pt;
        color: #1e293b;
        line-height: 1.38;
    }
    .kop-table {
        width: 100%;
        border-collapse: collapse;
        border-bottom: 3px double #0f172a;
        padding-bottom: 6px;
        margin-bottom: 12px;
    }
    .kop-table td {
        vertical-align: middle;
    }
    .kop-logo {
        width: 58px;
        height: auto;
    }
    .kop-text {
        text-align: center;
    }
    .kop-text .l1 { font-size: 10pt; font-weight: bold; }
    .kop-text .l2 { font-size: 10.5pt; font-weight: bold; }
    .kop-text .l3 { font-size: 13.5pt; font-weight: bold; letter-spacing: 0.4px; }
    .kop-text .l4 { font-size: 8.2pt; color: #334155; margin-top: 2px; }

    .doc-title {
        text-align: center;
        font-size: 11.5pt;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin: 8px 0 12px 0;
        text-decoration: underline;
    }

    .sec-title {
        background-color: #e2e8f0;
        color: #0f172a;
        font-weight: bold;
        font-size: 9.5pt;
        padding: 4px 8px;
        margin: 10px 0 6px 0;
        border-left: 3.5px solid #1d4ed8;
    }

    table.info {
        width: 100%;
        border-collapse: collapse;
    }
    table.info td {
        padding: 2.5px 4px;
        vertical-align: top;
    }
    table.info td.lbl {
        width: 28%;
        color: #475569;
    }
    table.info td.sep {
        width: 2%;
    }
    table.info td.val {
        width: 70%;
    }

    .photo-box {
        width: 86px;
        height: 112px;
        border: 1px solid #94a3b8;
        text-align: center;
        vertical-align: middle;
        background: #f8fafc;
        color: #64748b;
        font-size: 8pt;
    }
    .photo-box img {
        width: 86px;
        height: 112px;
        object-fit: cover;
        display: block;
    }

    table.grid {
        width: 100%;
        border-collapse: collapse;
        margin-top: 4px;
        font-size: 8.8pt;
    }
    table.grid th, table.grid td {
        border: 1px solid #94a3b8;
        padding: 4px 5px;
    }
    table.grid th {
        background-color: #f1f5f9;
        font-weight: bold;
        text-align: center;
        color: #0f172a;
    }
    table.grid td.num {
        text-align: center;
    }
    table.grid td.low {
        color: #b91c1c;
        font-weight: bold;
    }
    table.grid tfoot td {
        background-color: #f8fafc;
        font-weight: bold;
    }

    .ortu-wrap {
        width: 100%;
        border-collapse: collapse;
    }
    .ortu-wrap > tbody > tr > td {
        width: 50%;
        vertical-align: top;
        padding-right: 8px;
    }
    .ortu-sub {
        font-weight: bold;
        color: #1d4ed8;
        font-size: 9pt;
        margin-bottom: 3px;
    }

    .ttd-wrap {
        width: 100%;
        margin-top: 18px;
        page-break-inside: avoid;
    }
    .ttd-box {
        width: 42%;
        margin-left: auto;
        text-align: center;
        font-size: 9.2pt;
    }
    .ttd-space {
        height: 54px;
    }
    .ttd-name {
        font-weight: bold;
        text-decoration: underline;
    }
    .footer-note {
        margin-top: 14px;
        font-size: 7.8pt;
        color: #64748b;
        border-top: 1px solid #cbd5e1;
        padding-top: 4px;
    }
</style>
</head>
<body>

<table class="kop-table">
    <tr>
        <td style="width: 14%; text-align: center;">
            <?php if ($logo_jabar !== ''): ?>
                <img src="<?= $logo_jabar ?>" class="kop-logo" alt="Logo Jabar">
            <?php endif; ?>
        </td>
        <td class="kop-text" style="width: 72%;">
            <div class="l1">PEMERINTAH DAERAH PROVINSI JAWA BARAT</div>
            <div class="l2">DINAS PENDIDIKAN</div>
            <div class="l3">SMK NEGERI 1 CIKAMPEK</div>
            <div class="l4">Jalan Sukamanah Timur, Cikampek, Kabupaten Karawang &bull; Telp. (0264) 301849</div>
        </td>
        <td style="width: 14%; text-align: center;">
            <?php if ($logo_smk !== ''): ?>
                <img src="<?= $logo_smk ?>" class="kop-logo" alt="Logo SMK">
            <?php endif; ?>
        </td>
    </tr>
</table>

<div class="doc-title">Lembar Buku Induk Siswa</div>

<div class="sec-title">A. DATA DIRI &amp; ALAMAT SISWA</div>
<table style="width:100%; border-collapse:collapse;">
    <tr>
        <td style="vertical-align:top; padding-right:10px;">
            <table class="info">
                <tr><td class="lbl">Nama Lengkap</td><td class="sep">:</td><td class="val"><strong><?= tu_h($siswa['nama_siswa']) ?></strong></td></tr>
                <tr><td class="lbl">NIPD / NISN</td><td class="sep">:</td><td class="val"><?= tu_h($dp_nipd) ?> / <?= tu_h($dp_nisn) ?></td></tr>
                <tr><td class="lbl">NIK</td><td class="sep">:</td><td class="val"><?= tu_h($dp_nik) ?></td></tr>
                <tr><td class="lbl">Kelas / Jurusan</td><td class="sep">:</td><td class="val"><?= tu_h($siswa['nama_kelas'] ?? '-') ?> &mdash; <?= tu_h($siswa['nama_jurusan'] ?? '-') ?><?= $dp_rombel !== '-' ? ' (Dapodik: ' . tu_h($dp_rombel) . ($dp_tahun_ajaran !== '-' ? ', ' . tu_h($dp_tahun_ajaran) : '') . ')' : '' ?></td></tr>
                <tr><td class="lbl">Jenis Kelamin</td><td class="sep">:</td><td class="val"><?= tu_h($jk_label) ?></td></tr>
                <tr><td class="lbl">Tempat, Tgl Lahir</td><td class="sep">:</td><td class="val"><?= tu_h($tempat_lahir) ?>, <?= tu_h($tgl_lahir) ?></td></tr>
                <tr><td class="lbl">Agama / Anak Ke-</td><td class="sep">:</td><td class="val"><?= tu_h($dp_agama !== '-' ? ucfirst($dp_agama) : '-') ?> / Anak ke-<?= tu_h($dp_anak_ke) ?></td></tr>
                <tr><td class="lbl">Sekolah Asal</td><td class="sep">:</td><td class="val"><?= tu_h($dp_sekolah_asal) ?></td></tr>
                <tr><td class="lbl">Tinggi / Berat Badan</td><td class="sep">:</td><td class="val"><?= tu_h($dp_tinggi_badan) ?> / <?= tu_h($dp_berat_badan) ?></td></tr>
                <tr><td class="lbl">No. HP / Telepon</td><td class="sep">:</td><td class="val"><?= tu_h($tu_val($dapodik['hp'] ?? ($dapodik['telepon'] ?? ($siswa['no_hp'] ?? '')))) ?></td></tr>
                <tr><td class="lbl">Alamat Lengkap</td><td class="sep">:</td><td class="val"><?= tu_h($alamat_lengkap) ?></td></tr>
                <tr><td class="lbl">Koordinat Rumah</td><td class="sep">:</td><td class="val"><?= tu_h($dp_coord_str) ?></td></tr>
            </table>
        </td>
        <td style="width:92px; vertical-align:top; text-align:right;">
            <table style="border-collapse:collapse; margin-left:auto;">
                <tr>
                    <td class="photo-box">
                        <?php if ($foto_uri !== ''): ?>
                            <img src="<?= $foto_uri ?>" alt="Foto Siswa">
                        <?php else: ?>
                            Foto 3x4
                        <?php endif; ?>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<div class="sec-title">B. PROGRAM BANTUAN (KIP / PIP / KKS) &amp; DATA ORANG TUA</div>
<table class="ortu-wrap" style="margin-bottom:6px;">
    <tbody>
        <tr>
            <td>
                <div class="ortu-sub">1. Status Bantuan Sosial</div>
                <table class="info">
                    <tr><td class="lbl" style="width:42%;">Penerima KIP</td><td class="sep">:</td><td class="val"><strong><?= tu_h($dp_penerima_kip) ?></strong></td></tr>
                    <tr><td class="lbl">Layak PIP</td><td class="sep">:</td><td class="val"><strong><?= tu_h($dp_layak_pip) ?></strong></td></tr>
                    <tr><td class="lbl">No. KKS</td><td class="sep">:</td><td class="val"><?= tu_h($dp_no_kks) ?></td></tr>
                </table>
            </td>
            <td>
                <div class="ortu-sub">2. Rekening Bank (PIP/KIP)</div>
                <table class="info">
                    <tr><td class="lbl" style="width:42%;">No. Rekening</td><td class="sep">:</td><td class="val"><?= tu_h($dp_no_rekening) ?></td></tr>
                    <tr><td class="lbl">Atas Nama</td><td class="sep">:</td><td class="val"><?= tu_h($dp_rek_atas_nama) ?></td></tr>
                </table>
            </td>
        </tr>
    </tbody>
</table>
<?php if ($has_ortu_data): ?>
<table class="ortu-wrap">
    <tbody>
        <tr>
            <td>
                <div class="ortu-sub">3. Data Ayah</div>
                <table class="info">
                    <tr><td class="lbl" style="width:38%;">Nama Ayah</td><td class="sep">:</td><td class="val"><strong><?= tu_h($tu_val($dapodik['nama_ayah'] ?? '')) ?></strong></td></tr>
                    <tr><td class="lbl">NIK</td><td class="sep">:</td><td class="val"><?= tu_h($tu_val($dapodik['nik_ayah'] ?? '')) ?></td></tr>
                    <tr><td class="lbl">Tahun Lahir</td><td class="sep">:</td><td class="val"><?= tu_h($tu_val($dapodik['tahun_lahir_ayah'] ?? '')) ?></td></tr>
                    <tr><td class="lbl">Pendidikan</td><td class="sep">:</td><td class="val"><?= tu_h($tu_val($dapodik['pendidikan_ayah'] ?? '')) ?></td></tr>
                    <tr><td class="lbl">Pekerjaan</td><td class="sep">:</td><td class="val"><?= tu_h($tu_val($dapodik['pekerjaan_ayah'] ?? '')) ?></td></tr>
                    <tr><td class="lbl">Penghasilan</td><td class="sep">:</td><td class="val"><?= tu_h($tu_val($dapodik['penghasilan_ayah'] ?? '')) ?></td></tr>
                </table>
            </td>
            <td>
                <div class="ortu-sub">4. Data Ibu</div>
                <table class="info">
                    <tr><td class="lbl" style="width:38%;">Nama Ibu</td><td class="sep">:</td><td class="val"><strong><?= tu_h($tu_val($dapodik['nama_ibu'] ?? '')) ?></strong></td></tr>
                    <tr><td class="lbl">NIK</td><td class="sep">:</td><td class="val"><?= tu_h($tu_val($dapodik['nik_ibu'] ?? '')) ?></td></tr>
                    <tr><td class="lbl">Tahun Lahir</td><td class="sep">:</td><td class="val"><?= tu_h($tu_val($dapodik['tahun_lahir_ibu'] ?? '')) ?></td></tr>
                    <tr><td class="lbl">Pendidikan</td><td class="sep">:</td><td class="val"><?= tu_h($tu_val($dapodik['pendidikan_ibu'] ?? '')) ?></td></tr>
                    <tr><td class="lbl">Pekerjaan</td><td class="sep">:</td><td class="val"><?= tu_h($tu_val($dapodik['pekerjaan_ibu'] ?? '')) ?></td></tr>
                    <tr><td class="lbl">Penghasilan</td><td class="sep">:</td><td class="val"><?= tu_h($tu_val($dapodik['penghasilan_ibu'] ?? '')) ?></td></tr>
                </table>
            </td>
        </tr>
    </tbody>
</table>
<?php endif; ?>

<div class="sec-title">C. REKAP NILAI SEMUA SEMESTER (SEMESTER 1 &ndash; 6)</div>
<table class="grid">
    <thead>
        <tr>
            <th style="width:28px;">No</th>
            <th style="text-align:left;">Mata Pelajaran</th>
            <th style="width:44px;">Sem 1</th>
            <th style="width:44px;">Sem 2</th>
            <th style="width:44px;">Sem 3</th>
            <th style="width:44px;">Sem 4</th>
            <th style="width:44px;">Sem 5</th>
            <th style="width:44px;">Sem 6</th>
            <th style="width:52px;">Rata2</th>
        </tr>
    </thead>
    <tbody>
    <?php if (empty($nilai_mapel)): ?>
        <tr><td colspan="9" class="num" style="padding:10px; color:#64748b;">Belum ada data nilai rapor yang tercatat untuk siswa ini.</td></tr>
    <?php else: ?>
        <?php $no = 1; foreach ($nilai_mapel as $nm):
            $rowSum = 0; $rowCnt = 0;
            foreach ($nm['sem'] as $v) {
                if ($v !== null) { $rowSum += $v; $rowCnt++; }
            }
            $rowAvg = $rowCnt > 0 ? round($rowSum / $rowCnt, 1) : null;
        ?>
        <tr>
            <td class="num"><?= $no++ ?></td>
            <td><?= tu_h($nm['nama_mapel']) ?></td>
            <?php for ($s = 1; $s <= 6; $s++): $v = $nm['sem'][$s]; ?>
                <td class="num <?= ($v !== null && $v < 75) ? 'low' : '' ?>">
                    <?= $v !== null ? number_format($v, 1) : '-' ?>
                </td>
            <?php endfor; ?>
            <td class="num"><strong><?= $rowAvg !== null ? number_format($rowAvg, 1) : '-' ?></strong></td>
        </tr>
        <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
    <?php if (!empty($nilai_mapel)): ?>
    <tfoot>
        <tr>
            <td colspan="2" style="text-align:right;">Rata-rata Semester</td>
            <?php
            $grandSum = 0; $grandCnt = 0;
            for ($s = 1; $s <= 6; $s++):
                $avgS = $sem_totals[$s]['cnt'] > 0 ? round($sem_totals[$s]['sum'] / $sem_totals[$s]['cnt'], 1) : null;
                if ($avgS !== null) { $grandSum += $avgS; $grandCnt++; }
            ?>
                <td class="num"><?= $avgS !== null ? number_format($avgS, 1) : '-' ?></td>
            <?php endfor; ?>
            <td class="num"><?= $grandCnt > 0 ? number_format($grandSum / $grandCnt, 1) : '-' ?></td>
        </tr>
    </tfoot>
    <?php endif; ?>
</table>

<?php if (!empty($pkl_rows)): ?>
<div class="sec-title">D. RIWAYAT PRAKTIK KERJA LAPANGAN (PKL)</div>
<table class="grid">
    <thead>
        <tr>
            <th style="width:28px;">No</th>
            <th style="text-align:left;">Perusahaan Mitra (DUDI)</th>
            <th style="width:130px;">Periode</th>
            <th style="text-align:left;">Pembimbing</th>
            <th style="width:52px;">Nilai</th>
            <th style="text-align:left;">Catatan</th>
        </tr>
    </thead>
    <tbody>
        <?php $np = 1; foreach ($pkl_rows as $pr): ?>
        <tr>
            <td class="num"><?= $np++ ?></td>
            <td><?= tu_h($pr['nama_perusahaan'] ?? '-') ?></td>
            <td class="num"><?= tu_tgl_indo($pr['mulai'] ?? null) ?> s/d <?= tu_tgl_indo($pr['akhir'] ?? null) ?></td>
            <td><?= tu_h($pr['nama_guru'] ?? '-') ?></td>
            <td class="num"><strong><?= ($pr['nilai_pkl'] !== null && $pr['nilai_pkl'] !== '') ? number_format((float)$pr['nilai_pkl'], 1) : '-' ?></strong></td>
            <td><?= tu_h($pr['catatan_pkl'] ?: '-') ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<div class="ttd-wrap">
    <div class="ttd-box">
        <div>Cikampek, <?= tu_h($tgl_cetak) ?></div>
        <div>Petugas Tata Usaha,</div>
        <div class="ttd-space"></div>
        <div class="ttd-name"><?= tu_h($petugas_nama) ?></div>
    </div>
</div>

<div class="footer-note">
    Dicetak melalui Sistem Informasi Tata Usaha SMKN 1 Cikampek pada <?= date('d/m/Y H:i') ?> WIB.
</div>

</body>
</html>
<?php
$html = ob_get_clean();

$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$safeName = preg_replace('/[^A-Za-z0-9_-]+/', '_', ($siswa['nis'] ?: 'siswa') . '_' . $siswa['nama_siswa']);
$filename = 'Buku_Induk_' . trim($safeName, '_') . '.pdf';
$download = isset($_GET['download']) && $_GET['download'] == '1';

$dompdf->stream($filename, ['Attachment' => $download]);
exit;

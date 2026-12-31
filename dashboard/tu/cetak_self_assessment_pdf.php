<?php
date_default_timezone_set('Asia/Jakarta');
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

tu_require_auth();
tu_ensure_tables($conn);

$id_assessment = (int)($_GET['id'] ?? 0);
$id_user       = (int)($_SESSION['id_user'] ?? 0);
$is_admin      = (strtolower((string)($_SESSION['level'] ?? '')) === 'admin');

if ($id_assessment <= 0) {
    header('Location: self_assessment.php');
    exit;
}

if ($is_admin) {
    $st = $conn->prepare("SELECT * FROM tu_self_assessment WHERE id_assessment = ? LIMIT 1");
    $st->bind_param('i', $id_assessment);
} else {
    $st = $conn->prepare("SELECT * FROM tu_self_assessment WHERE id_assessment = ? AND id_user = ? LIMIT 1");
    $st->bind_param('ii', $id_assessment, $id_user);
}
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();

if (!$row) {
    header('Location: self_assessment.php');
    exit;
}

function tu_sa_img_uri(string $absPath): string
{
    if (!is_file($absPath)) return '';
    $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
    $map = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];
    $raw = @file_get_contents($absPath);
    if ($raw === false) return '';
    return 'data:' . ($map[$ext] ?? 'image/png') . ';base64,' . base64_encode($raw);
}

$indicators = tu_sa_indicators();
$detail = json_decode((string)$row['detail_json'], true);
if (!is_array($detail)) $detail = [];

$skalaText = [
    1 => 'Sangat Kurang',
    2 => 'Kurang',
    3 => 'Cukup',
    4 => 'Baik',
    5 => 'Sangat Baik',
];

$logo_jabar = tu_sa_img_uri(__DIR__ . '/../../assets/jabar.png');
$logo_smk   = tu_sa_img_uri(__DIR__ . '/../../assets/logo.png');
$tgl_cetak  = tu_tgl_indo(date('Y-m-d'));

ob_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Self-Assessment Kinerja - <?= tu_h($row['nama_pegawai']) ?></title>
<style>
    @page { margin: 13mm 14mm 15mm 14mm; }
    body {
        font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
        font-size: 9pt;
        color: #1e293b;
        line-height: 1.35;
    }
    .kop {
        width: 100%;
        border-collapse: collapse;
        border-bottom: 3px double #0f172a;
        padding-bottom: 5px;
        margin-bottom: 10px;
    }
    .kop td { vertical-align: middle; }
    .kop-logo { width: 54px; height: auto; }
    .kop-text { text-align: center; }
    .kop-text .l1 { font-size: 9.5pt; font-weight: bold; }
    .kop-text .l2 { font-size: 10pt; font-weight: bold; }
    .kop-text .l3 { font-size: 13pt; font-weight: bold; }
    .kop-text .l4 { font-size: 8pt; color: #334155; }

    .title {
        text-align: center;
        font-size: 11pt;
        font-weight: bold;
        text-transform: uppercase;
        margin: 6px 0 2px 0;
    }
    .subtitle {
        text-align: center;
        font-size: 8.5pt;
        color: #475569;
        margin-bottom: 10px;
    }
    table.meta {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
    }
    table.meta td { padding: 4px 7px; font-size: 8.8pt; }
    table.summary {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
    }
    table.summary th, table.summary td {
        border: 1px solid #94a3b8;
        padding: 5px 6px;
        text-align: center;
        font-size: 8.8pt;
    }
    table.summary th { background: #e2e8f0; color: #0f172a; }
    .pred-box {
        font-size: 10.5pt;
        font-weight: bold;
        color: #0369a1;
    }
    .sec-head {
        background: #e2e8f0;
        border-left: 3.5px solid #0284c7;
        padding: 4px 8px;
        font-weight: bold;
        font-size: 9pt;
        margin: 8px 0 4px 0;
    }
    table.grid {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 6px;
        font-size: 8.4pt;
    }
    table.grid th, table.grid td {
        border: 1px solid #94a3b8;
        padding: 4px 5px;
        vertical-align: top;
    }
    table.grid th { background: #f1f5f9; text-align: center; }
    .c { text-align: center; }
    .note-box {
        border: 1px solid #cbd5e1;
        padding: 6px 8px;
        background: #fcfcfd;
        margin-bottom: 6px;
        font-size: 8.5pt;
    }
    table.ttd {
        width: 100%;
        margin-top: 14px;
        page-break-inside: avoid;
        border-collapse: collapse;
    }
    table.ttd td {
        width: 50%;
        text-align: center;
        vertical-align: top;
        font-size: 8.8pt;
    }
    .ttd-space { height: 50px; }
    .ttd-name { font-weight: bold; text-decoration: underline; }
    .foot {
        margin-top: 10px;
        font-size: 7.5pt;
        color: #64748b;
        border-top: 1px solid #cbd5e1;
        padding-top: 4px;
    }
</style>
</head>
<body>

<table class="kop">
    <tr>
        <td style="width:14%; text-align:center;">
            <?php if ($logo_jabar !== ''): ?><img src="<?= $logo_jabar ?>" class="kop-logo" alt="Logo Jabar"><?php endif; ?>
        </td>
        <td class="kop-text" style="width:72%;">
            <div class="l1">PEMERINTAH DAERAH PROVINSI JAWA BARAT</div>
            <div class="l2">DINAS PENDIDIKAN</div>
            <div class="l3">SMK NEGERI 1 CIKAMPEK</div>
            <div class="l4">Jalan Sukamanah Timur, Cikampek, Kabupaten Karawang &bull; Telp. (0264) 301849</div>
        </td>
        <td style="width:14%; text-align:center;">
            <?php if ($logo_smk !== ''): ?><img src="<?= $logo_smk ?>" class="kop-logo" alt="Logo SMK"><?php endif; ?>
        </td>
    </tr>
</table>

<div class="title">Laporan Self-Assessment Kinerja Pegawai Tata Usaha</div>
<div class="subtitle">Mengacu pada Tolok Ukur Kinerja Kepegawaian Provinsi Jawa Barat (SKP, ASN BerAKHLAK &amp; TRK Jabar)</div>

<table class="meta">
    <tr>
        <td style="width:18%;">Nama Pegawai</td>
        <td style="width:34%;">: <strong><?= tu_h($row['nama_pegawai']) ?></strong></td>
        <td style="width:18%;">Periode Penilaian</td>
        <td style="width:30%;">: <strong><?= tu_h(tu_bulan_indo($row['periode_bulan'])) ?></strong></td>
    </tr>
    <tr>
        <td>NIP / ID Pegawai</td>
        <td>: <?= tu_h($row['nip_pegawai'] ?: '-') ?></td>
        <td>Jabatan / Tugas</td>
        <td>: <?= tu_h($row['jabatan']) ?></td>
    </tr>
</table>

<table class="summary">
    <thead>
        <tr>
            <th>A. Hasil Kerja / SKP (50%)</th>
            <th>B. Perilaku BerAKHLAK (35%)</th>
            <th>C. Disiplin &amp; TRK (15%)</th>
            <th>Nilai Akhir Terbobot</th>
            <th>Predikat Kinerja</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><strong><?= number_format((float)$row['skor_skp'], 1) ?></strong><br><span style="font-size:7.6pt; color:#475569;"><?= tu_h($row['ekspektasi_hasil']) ?></span></td>
            <td><strong><?= number_format((float)$row['skor_berakhlak'], 1) ?></strong><br><span style="font-size:7.6pt; color:#475569;"><?= tu_h($row['ekspektasi_perilaku']) ?></span></td>
            <td><strong><?= number_format((float)$row['skor_disiplin'], 1) ?></strong></td>
            <td class="pred-box"><?= number_format((float)$row['nilai_akhir'], 1) ?></td>
            <td class="pred-box"><?= tu_h($row['predikat']) ?></td>
        </tr>
    </tbody>
</table>

<?php foreach ($indicators as $gKey => $grp): ?>
<div class="sec-head"><?= tu_h($grp['label']) ?> &mdash; Bobot <?= (int)$grp['bobot'] ?>%</div>
<table class="grid">
    <thead>
        <tr>
            <th style="width:24px;">No</th>
            <th style="width:32%; text-align:left;">Indikator Penilaian</th>
            <th style="width:42px;">Skor</th>
            <th style="width:82px;">Kategori</th>
            <th style="text-align:left;">Bukti Dukung / Catatan</th>
        </tr>
    </thead>
    <tbody>
        <?php $n = 1; foreach ($grp['items'] as $iKey => $item):
            $sc = (int)($detail[$iKey]['skor'] ?? 0);
            $nt = trim((string)($detail[$iKey]['catatan'] ?? ''));
        ?>
        <tr>
            <td class="c"><?= $n++ ?></td>
            <td><strong><?= tu_h($item['label']) ?></strong></td>
            <td class="c"><strong><?= $sc > 0 ? $sc . '/5' : '-' ?></strong></td>
            <td class="c"><?= tu_h($skalaText[$sc] ?? '-') ?></td>
            <td><?= $nt !== '' ? tu_h($nt) : '<span style="color:#94a3b8;">-</span>' ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endforeach; ?>

<div class="sec-head">D. REFLEKSI CAPAIAN, KENDALA &amp; RENCANA PERBAIKAN</div>
<div class="note-box">
    <strong>Capaian Utama Bulan Ini:</strong><br>
    <?= nl2br(tu_h($row['capaian_utama'] ?: '-')) ?>
</div>
<div class="note-box">
    <strong>Kendala / Hambatan Kerja:</strong><br>
    <?= nl2br(tu_h($row['kendala'] ?: '-')) ?>
</div>
<div class="note-box">
    <strong>Rencana Perbaikan Bulan Berikutnya:</strong><br>
    <?= nl2br(tu_h($row['rencana_perbaikan'] ?: '-')) ?>
</div>

<table class="ttd">
    <tr>
        <td>
            <div>Mengetahui,</div>
            <div>Kepala Sub Bagian Tata Usaha / Atasan Langsung</div>
            <div class="ttd-space"></div>
            <div class="ttd-name">( ______________________________ )</div>
            <div>NIP. .............................................</div>
        </td>
        <td>
            <div>Cikampek, <?= tu_h($tgl_cetak) ?></div>
            <div>Pegawai Yang Dinilai,</div>
            <div class="ttd-space"></div>
            <div class="ttd-name"><?= tu_h($row['nama_pegawai']) ?></div>
            <div>NIP/ID. <?= tu_h($row['nip_pegawai'] ?: '-') ?></div>
        </td>
    </tr>
</table>

<div class="foot">
    Dicetak melalui Portal Tata Usaha SMKN 1 Cikampek pada <?= date('d/m/Y H:i') ?> WIB.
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

$safeName = preg_replace('/[^A-Za-z0-9_-]+/', '_', $row['nama_pegawai'] . '_' . $row['periode_bulan']);
$filename = 'Self_Assessment_TU_' . trim($safeName, '_') . '.pdf';
$dompdf->stream($filename, ['Attachment' => false]);
exit;

<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'], true)) {
    header('Location: ../login.php');
    exit;
}

$id_guru         = (int)($_SESSION['id_guru'] ?? 0);
$id_siswa        = (int)($_GET['id_siswa'] ?? 0);
$id_mapel        = (int)($_GET['id_mapel'] ?? 0);
$semester        = (int)($_GET['semester'] ?? 1);
$tahun_pelajaran = trim((string)($_GET['tahun_pelajaran'] ?? ''));

if ($id_siswa <= 0 || $id_mapel <= 0) {
    die('Parameter siswa atau mata pelajaran tidak valid.');
}

// Data sekolah
$sekolah = [
    'nama_sekolah' => 'SMK NEGERI 1 CIKAMPEK',
    'alamat'       => 'Jalan Sukamanah Timur, Cikampek, Kabupaten Karawang',
    'telp'         => '(0264) 301849',
    'website'      => 'www.smkn1cikampek.sch.id',
];
$resSek = @$conn->query("SELECT * FROM tb_sekolah LIMIT 1");
if ($resSek && ($rSek = $resSek->fetch_assoc())) {
    if (!empty($rSek['nama_sekolah'])) $sekolah['nama_sekolah'] = $rSek['nama_sekolah'];
    if (!empty($rSek['alamat']))       $sekolah['alamat']       = $rSek['alamat'];
    if (!empty($rSek['telp']))         $sekolah['telp']         = $rSek['telp'];
    if (!empty($rSek['website']))      $sekolah['website']      = $rSek['website'];
}

// Data Kepala Sekolah dari tb_setting_rapor
$kepsek_nama = '';
$kepsek_nip  = '';
$resKep = @$conn->query("SELECT kepala_sekolah, nip_kepala FROM tb_setting_rapor LIMIT 1");
if ($resKep && ($rKep = $resKep->fetch_assoc())) {
    $kepsek_nama = trim((string)($rKep['kepala_sekolah'] ?? ''));
    $kepsek_nip  = trim((string)($rKep['nip_kepala'] ?? ''));
}

// Data Guru PJOK
$guru = ['nama_guru' => $_SESSION['nama_user'] ?? '-', 'nip' => ''];
if ($id_guru > 0) {
    $stmtG = $conn->prepare("SELECT nama_guru, nip FROM guru WHERE id_guru = ? LIMIT 1");
    $stmtG->bind_param('i', $id_guru);
    $stmtG->execute();
    if ($rG = $stmtG->get_result()->fetch_assoc()) $guru = $rG;
    $stmtG->close();
}

// Data Siswa
$stmtS = $conn->prepare("
    SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, k.nama_kelas
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    WHERE s.id_siswa = ?
    LIMIT 1
");
$stmtS->bind_param('i', $id_siswa);
$stmtS->execute();
$siswa = $stmtS->get_result()->fetch_assoc();
$stmtS->close();
if (!$siswa) {
    die('Data siswa tidak ditemukan.');
}

// Data Mapel
$mapel_nama = 'Pendidikan Jasmani, Olahraga, dan Kesehatan';
$stmtM = $conn->prepare("SELECT nama_mapel FROM mapel WHERE id_mapel = ? LIMIT 1");
$stmtM->bind_param('i', $id_mapel);
$stmtM->execute();
if ($rM = $stmtM->get_result()->fetch_assoc()) {
    $mapel_nama = $rM['nama_mapel'];
}
$stmtM->close();

// Nama item dinamis (default 5 item PJOK bila belum diatur di mapel_items)
$dynamic_items = ['Vertical Jump', 'SitUp', 'Pull Up / Gantung Siku', 'Lari', 'Sprint'];
$stmtItems = @$conn->prepare("SELECT items_json FROM mapel_items WHERE id_mapel = ? LIMIT 1");
if ($stmtItems) {
    $stmtItems->bind_param('i', $id_mapel);
    $stmtItems->execute();
    if ($rIt = $stmtItems->get_result()->fetch_assoc()) {
        $decoded = json_decode($rIt['items_json'], true);
        if (is_array($decoded) && !empty($decoded)) {
            $dynamic_items = $decoded;
        }
    }
    $stmtItems->close();
}

// Nilai Ujian Praktek siswa
$uprak = null;
$stmtU = $conn->prepare("
    SELECT * FROM tb_ujian_praktek
    WHERE id_siswa = ? AND id_mapel = ? AND semester = ? AND tahun_pelajaran = ?
    LIMIT 1
");
$stmtU->bind_param('iiis', $id_siswa, $id_mapel, $semester, $tahun_pelajaran);
$stmtU->execute();
$uprak = $stmtU->get_result()->fetch_assoc();
$stmtU->close();

// Data Fisik & Status IMT dari fisik_siswa
$fisik = null;
$stmtF = @$conn->prepare("SELECT tempat_lahir, tanggal_lahir, umur, tinggi_badan, berat_badan, imt, kategori_imt, keterangan FROM fisik_siswa WHERE id_siswa = ? LIMIT 1");
if ($stmtF) {
    $stmtF->bind_param('i', $id_siswa);
    $stmtF->execute();
    $fisik = $stmtF->get_result()->fetch_assoc();
    $stmtF->close();
}

$bulan_id = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$tgl_cetak = date('j') . ' ' . $bulan_id[(int)date('n')] . ' ' . date('Y');

$nilai_items = [];
$sum = 0;
$cnt = 0;
foreach ($dynamic_items as $i => $label) {
    $col = 'item' . ($i + 1) . '_score';
    $val = ($uprak && isset($uprak[$col]) && $uprak[$col] !== '' && $uprak[$col] !== null) ? (float)$uprak[$col] : null;
    if ($val !== null && $val > 0) {
        $sum += $val;
        $cnt++;
    }
    $nilai_items[] = ['label' => $label, 'nilai' => $val];
}
$rata_rata = ($uprak && isset($uprak['total_nilai']) && (float)$uprak['total_nilai'] > 0)
    ? (float)$uprak['total_nilai']
    : ($cnt > 0 ? ($sum / $cnt) : 0);

$status_imt_text = ($fisik && !empty($fisik['kategori_imt']) && $fisik['imt'] !== null)
    ? $fisik['kategori_imt'] . ' (' . number_format((float)$fisik['imt'], 2) . ')'
    : 'Belum tersedia';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Surat Keterangan Hasil Ujian Praktek PJOK - <?= htmlspecialchars($siswa['nama_siswa']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f3f6fb; font-family: "Times New Roman", serif; color: #000; }
        .sheet {
            max-width: 210mm;
            min-height: 280mm;
            margin: 18px auto;
            background: #fff;
            padding: 18mm 20mm;
            box-shadow: 0 4px 18px rgba(0,0,0,.08);
        }
        .kop {
            border-bottom: 3px double #000;
            padding-bottom: 10px;
            margin-bottom: 18px;
            text-align: center;
        }
        .kop h4 { margin: 0; font-weight: 700; text-transform: uppercase; font-size: 16pt; }
        .kop p { margin: 2px 0 0; font-size: 10pt; }
        .judul-surat { text-align: center; margin-bottom: 16px; }
        .judul-surat h5 { margin: 0; font-weight: 700; text-decoration: underline; text-transform: uppercase; font-size: 13pt; }
        .judul-surat small { font-size: 10.5pt; }
        table.identitas { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 11.5pt; }
        table.identitas td { padding: 3px 4px; vertical-align: top; }
        table.identitas td.lbl { width: 28%; }
        table.identitas td.sep { width: 3%; text-align: center; }
        table.nilai { width: 100%; border-collapse: collapse; margin: 12px 0 14px; font-size: 11pt; }
        table.nilai th, table.nilai td { border: 1px solid #000; padding: 6px 8px; }
        table.nilai th { background: #f1f5f9; text-align: center; }
        .imt-box {
            border: 1px solid #000;
            padding: 10px 14px;
            margin-bottom: 16px;
            font-size: 11pt;
            background: #fafafa;
        }
        .ttd-wrap { margin-top: 28px; width: 100%; font-size: 11pt; }
        .ttd-wrap td { width: 50%; vertical-align: top; text-align: center; padding: 0 10px; }
        .ttd-space { height: 70px; }
        @media print {
            @page { size: A4 portrait; margin: 12mm 16mm; }
            body { background: #fff; }
            .no-print { display: none !important; }
            .sheet { max-width: 100%; min-height: auto; margin: 0; padding: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="no-print bg-dark text-white py-2 px-3 sticky-top">
        <div class="container d-flex justify-content-between align-items-center">
            <span class="small">Surat Keterangan Hasil Ujian Praktek PJOK — <?= htmlspecialchars($siswa['nama_siswa']) ?></span>
            <div class="d-flex gap-2">
                <button onclick="window.print()" class="btn btn-primary btn-sm">Cetak / Simpan PDF</button>
                <button onclick="window.close()" class="btn btn-outline-light btn-sm">Tutup</button>
            </div>
        </div>
    </div>

    <div class="sheet">
        <div class="kop">
            <h4><?= htmlspecialchars($sekolah['nama_sekolah']) ?></h4>
            <p><?= htmlspecialchars($sekolah['alamat']) ?></p>
            <p>Telp. <?= htmlspecialchars($sekolah['telp']) ?> | Website: <?= htmlspecialchars($sekolah['website']) ?></p>
        </div>

        <div class="judul-surat">
            <h5>SURAT KETERANGAN HASIL UJIAN PRAKTEK PJOK</h5>
            <small>Tahun Pelajaran <?= htmlspecialchars($tahun_pelajaran ?: '-') ?> &bull; Semester <?= $semester === 2 ? 'Genap' : 'Ganjil' ?></small>
        </div>

        <p style="font-size:11.5pt; text-align:justify; margin-bottom:12px;">
            Yang bertanda tangan di bawah ini, Guru Mata Pelajaran <?= htmlspecialchars($mapel_nama) ?> <?= htmlspecialchars($sekolah['nama_sekolah']) ?>, menerangkan bahwa peserta didik berikut:
        </p>

        <table class="identitas">
            <tr>
                <td class="lbl">Nama Peserta Didik</td><td class="sep">:</td>
                <td><strong><?= htmlspecialchars($siswa['nama_siswa']) ?></strong></td>
            </tr>
            <tr>
                <td class="lbl">NIS / NISN</td><td class="sep">:</td>
                <td><?= htmlspecialchars($siswa['nis'] ?: '-') ?> / <?= htmlspecialchars($siswa['nisn'] ?: '-') ?></td>
            </tr>
            <tr>
                <td class="lbl">Kelas</td><td class="sep">:</td>
                <td><?= htmlspecialchars($siswa['nama_kelas'] ?: '-') ?></td>
            </tr>
            <tr>
                <td class="lbl">Mata Pelajaran</td><td class="sep">:</td>
                <td><?= htmlspecialchars($mapel_nama) ?></td>
            </tr>
        </table>

        <p style="font-size:11.5pt; margin-bottom:6px;">
            Telah mengikuti Ujian Praktek Kebugaran Jasmani dengan perolehan hasil sebagai berikut:
        </p>

        <table class="nilai">
            <thead>
                <tr>
                    <th style="width:45px;">No</th>
                    <th>Komponen / Aspek Ujian Praktek</th>
                    <th style="width:120px;">Nilai</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($nilai_items as $idx => $it): ?>
                <tr>
                    <td style="text-align:center;"><?= $idx + 1 ?></td>
                    <td><?= htmlspecialchars($it['label']) ?></td>
                    <td style="text-align:center; font-weight:bold;"><?= $it['nilai'] !== null ? number_format($it['nilai'], 1) : '-' ?></td>
                </tr>
                <?php endforeach; ?>
                <tr>
                    <td colspan="2" style="text-align:right; font-weight:bold;">Nilai Rata-Rata</td>
                    <td style="text-align:center; font-weight:bold;"><?= number_format($rata_rata, 1) ?></td>
                </tr>
            </tbody>
        </table>

        <div class="imt-box">
            <div><strong>Status IMT:</strong> <?= htmlspecialchars($status_imt_text) ?></div>
            <?php if ($fisik): ?>
            <div style="margin-top:4px; font-size:10.5pt;">
                Tinggi Badan: <strong><?= $fisik['tinggi_badan'] ? htmlspecialchars((string)$fisik['tinggi_badan']) . ' cm' : '-' ?></strong> &nbsp;|&nbsp;
                Berat Badan: <strong><?= $fisik['berat_badan'] ? htmlspecialchars((string)$fisik['berat_badan']) . ' kg' : '-' ?></strong>
                <?php if (!empty($fisik['keterangan'])): ?>
                    <br>Keterangan Fisik: <?= htmlspecialchars($fisik['keterangan']) ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if (!empty($uprak['catatan'])): ?>
            <div style="margin-top:4px; font-size:10.5pt;">
                Catatan Ujian Praktek: <?= htmlspecialchars($uprak['catatan']) ?>
            </div>
            <?php endif; ?>
        </div>

        <p style="font-size:11.5pt; text-align:justify;">
            Demikian surat keterangan hasil ujian praktek ini dibuat dengan sebenar-benarnya untuk dapat dipergunakan sebagaimana mestinya.
        </p>

        <table class="ttd-wrap">
            <tr>
                <td>
                    Mengetahui,<br>
                    Kepala Satuan Pendidikan
                    <div class="ttd-space"></div>
                    <strong><u><?= htmlspecialchars($kepsek_nama ?: '........................................') ?></u></strong><br>
                    <?= $kepsek_nip !== '' ? 'NIP. ' . htmlspecialchars($kepsek_nip) : '' ?>
                </td>
                <td>
                    Cikampek, <?= htmlspecialchars($tgl_cetak) ?><br>
                    Guru Mata Pelajaran PJOK,
                    <div class="ttd-space"></div>
                    <strong><u><?= htmlspecialchars($guru['nama_guru'] ?: '-') ?></u></strong><br>
                    <?= !empty($guru['nip']) ? 'NIP. ' . htmlspecialchars($guru['nip']) : '' ?>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>

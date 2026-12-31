<?php
session_start();
include '../../config/koneksi.php';
include '../../includes/pkl_monitoring_db.php';

// Cek login dan role (hanya walas dan admin yang bisa cetak)
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['walas', 'admin'])) {
    header('Location: ../../login.php');
    exit;
}

pkl_monitoring_ensure_tables($conn);

// Ambil tanggal rapor semester (dan data kepala sekolah) dari tb_setting_rapor (fallback: settings -> hari ini)
$tanggal_rapor_db = null;
$kepsek_nama_db   = 'Jaka Slamet Riyadi, S.Pd, M.Pd';
$kepsek_nip_db    = '196701191990031005';
try {
    $chkSet = @$conn->query("SHOW TABLES LIKE 'tb_setting_rapor'");
    if ($chkSet && $chkSet->num_rows > 0) {
        $resSet = @$conn->query("SELECT tanggal_rapor, kepala_sekolah, nip_kepala FROM tb_setting_rapor LIMIT 1");
        if ($resSet && ($rowSet = $resSet->fetch_assoc())) {
            if (!empty($rowSet['tanggal_rapor'])) $tanggal_rapor_db = (string)$rowSet['tanggal_rapor'];
            if (!empty(trim((string)($rowSet['kepala_sekolah'] ?? '')))) $kepsek_nama_db = trim((string)$rowSet['kepala_sekolah']);
            if (!empty(trim((string)($rowSet['nip_kepala'] ?? '')))) $kepsek_nip_db = trim((string)$rowSet['nip_kepala']);
        }
    }
    if ($tanggal_rapor_db === null) {
        $chkSet2 = @$conn->query("SHOW TABLES LIKE 'settings'");
        if ($chkSet2 && $chkSet2->num_rows > 0) {
            $resSet2 = @$conn->query("SELECT setting_value FROM settings WHERE setting_key = 'tanggal_rapor' LIMIT 1");
            if ($resSet2 && ($r2 = $resSet2->fetch_assoc()) && !empty($r2['setting_value'])) {
                $tanggal_rapor_db = (string)$r2['setting_value'];
            }
        }
    }
} catch (Throwable $e) {
    // Fallback aman ke tanggal hari ini jika tabel belum tersedia
}

function tanggal_id_pkl($tgl_db = null): string
{
    static $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    if ($tgl_db && ($ts = strtotime((string)$tgl_db))) {
        return (int)date('j', $ts) . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
    }
    return (int)date('j') . ' ' . $bulan[(int)date('n')] . ' ' . date('Y');
}

// Ambil parameter
$selected_id_siswa = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;
$selected_kelas = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;
$selected_tahun = isset($_GET['tahun_pelajaran']) ? $_GET['tahun_pelajaran'] : '';

// Cari data PKL siswa (menggunakan struktur tabel data_pkl yang sama seperti di file guru)
$query = "SELECT dp.*, s.nama_siswa, s.nis, k.nama_kelas,
                 p.nama_perusahaan, g.nama_guru AS guru_pembimbing, g.nip AS nip_pembimbing,
                 j.nama_jurusan, gw.nama_guru AS nama_walas, gw.nip AS nip_walas
          FROM data_pkl dp
          JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
          LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
          LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan
          LEFT JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
          LEFT JOIN guru g ON dp.id_guru = g.id_guru
          LEFT JOIN tb_walas w ON s.id_kelas = w.id_kelas
          LEFT JOIN guru gw ON w.id_guru = gw.id_guru
          WHERE dp.id_siswa = ? LIMIT 1";

$stmt = $conn->prepare($query);
if (!$stmt) {
    // Jika query gagal, redirect ke index dengan pesan error
    header("Location: index.php?msg=" . urlencode("Query error: " . $conn->error) . "&msg_type=danger");
    exit;
}
$stmt->bind_param("i", $selected_id_siswa);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    // Jika tidak ada data PKL, tampilkan pesan
    header("Location: index.php?msg=" . urlencode("Data PKL untuk siswa ini belum tersedia.") . "&msg_type=danger");
    exit;
}

$pkl = $result->fetch_assoc();
$stmt->close();

// Ambil nilai per deskripsi capaian kompetensi yang diinput di Edit Bimbingan PKL
$id_pkl_row = (int)($pkl['id_pkl'] ?? 0);
$saved_nilai_by_cap = [];
$saved_rows_all = [];
if ($id_pkl_row > 0) {
    $stPnc = @$conn->prepare("SELECT id_capaian, deskripsi, nilai FROM pkl_nilai_capaian WHERE id_pkl = ? ORDER BY id ASC");
    if ($stPnc) {
        $stPnc->bind_param('i', $id_pkl_row);
        if ($stPnc->execute()) {
            $resPnc = $stPnc->get_result();
            while ($rP = $resPnc->fetch_assoc()) {
                $cid = (int)$rP['id_capaian'];
                $saved_nilai_by_cap[$cid] = $rP;
                $saved_rows_all[] = $rP;
            }
        }
        $stPnc->close();
    }
}

// Ambil daftar "Mencapai Kompetensi" dari tabel mapel_capaian_kompetensi (pages/capaian_kompetensi.php) khusus mapel PKL
$capaian_cetak_rows = [];
$pkl_mapel_where = "(
    LOWER(m.nama_mapel) LIKE '%pkl%'
    OR LOWER(m.nama_mapel) LIKE '%praktik kerja%'
    OR LOWER(m.nama_mapel) LIKE '%praktek kerja%'
    OR LOWER(m.nama_mapel) LIKE '%prakerin%'
)";

// Coba tingkat XII terlebih dahulu (kelas PKL), lalu fallback ke semua tingkat mapel PKL jika XII kosong
$resCap = @$conn->query("
    SELECT c.id, c.keterangan, c.tingkat_kelas, c.semester_aktual
    FROM mapel_capaian_kompetensi c
    INNER JOIN mapel m ON m.id_mapel = c.id_mapel
    WHERE $pkl_mapel_where
      AND c.kategori = 'mencapai'
      AND c.tingkat_kelas = 'XII'
    ORDER BY c.semester_aktual ASC, c.urutan ASC, c.id ASC
");
if ($resCap && $resCap->num_rows === 0) {
    $resCap = @$conn->query("
        SELECT c.id, c.keterangan, c.tingkat_kelas, c.semester_aktual
        FROM mapel_capaian_kompetensi c
        INNER JOIN mapel m ON m.id_mapel = c.id_mapel
        WHERE $pkl_mapel_where
          AND c.kategori = 'mencapai'
        ORDER BY c.tingkat_kelas DESC, c.semester_aktual ASC, c.urutan ASC, c.id ASC
    ");
}

$used_cap_ids = [];
if ($resCap) {
    while ($rc = $resCap->fetch_assoc()) {
        $cid = (int)$rc['id'];
        $used_cap_ids[$cid] = true;
        $nilai_item = isset($saved_nilai_by_cap[$cid]) && $saved_nilai_by_cap[$cid]['nilai'] !== null
            ? $saved_nilai_by_cap[$cid]['nilai']
            : null;
        $capaian_cetak_rows[] = [
            'deskripsi' => (string)$rc['keterangan'],
            'nilai' => $nilai_item,
        ];
    }
}

// Sertakan juga jika ada nilai capaian yang tersimpan di pkl_nilai_capaian namun belum termasuk di query di atas
foreach ($saved_rows_all as $sr) {
    $cid = (int)$sr['id_capaian'];
    if (!isset($used_cap_ids[$cid]) && trim((string)$sr['deskripsi']) !== '') {
        $capaian_cetak_rows[] = [
            'deskripsi' => (string)$sr['deskripsi'],
            'nilai' => $sr['nilai'],
        ];
    }
}

// Hitung rata-rata nilai dari capaian yang terisi (atau fallback ke nilai_pkl utama)
$sum_nilai_cap = 0.0;
$cnt_nilai_cap = 0;
foreach ($capaian_cetak_rows as $ccr) {
    if ($ccr['nilai'] !== null && $ccr['nilai'] !== '' && is_numeric($ccr['nilai'])) {
        $sum_nilai_cap += (float)$ccr['nilai'];
        $cnt_nilai_cap++;
    }
}
$nilai_rata_pkl = $cnt_nilai_cap > 0
    ? round($sum_nilai_cap / $cnt_nilai_cap)
    : (($pkl['nilai_pkl'] !== null && $pkl['nilai_pkl'] !== '') ? $pkl['nilai_pkl'] : '-');

// Sinkronisasi otomatis nilai rata-rata 4 komponen PKL ke tb_leger_nilai (agar masuk leger)
$selected_semester_pkl = isset($_GET['semester']) ? (int)$_GET['semester'] : 0;
if ($selected_id_siswa > 0 && is_numeric($nilai_rata_pkl)) {
    pkl_sync_nilai_to_leger($conn, $selected_id_siswa, (float)$nilai_rata_pkl, (string)$selected_tahun, $selected_semester_pkl, 'dashboard/rapor/cetak_pkl.php');
}

function format_nilai_pkl_cetak($val)
{
    if ($val === null || $val === '') return '-';
    if (!is_numeric($val)) return (string)$val;
    $f = (float)$val;
    return (floor($f) == $f) ? (string)(int)$f : number_format($f, 1, ',', '.');
}

function format_predikat_pkl_cetak($val)
{
    if ($val === null || $val === '' || !is_numeric($val)) return '';
    $n = (float)$val;
    if ($n >= 90) return 'Murid sangat kompeten';
    if ($n >= 75) return 'Murid kompeten';
    if ($n >= 60) return 'Murid cukup kompeten';
    return 'Murid belum kompeten';
}

function format_deskripsi_dengan_predikat_pkl($deskripsi, $nilai)
{
    $clean = trim(preg_replace('/^(?:Murid\s+)?(?:sangat kompeten|cukup kompeten|belum kompeten|kompeten)(?:\s*[—:\-]\s*|\s+)/iu', '', (string)$deskripsi));
    $pred = format_predikat_pkl_cetak($nilai);
    if ($pred !== '') {
        if (preg_match('/^[A-Z][a-z]/u', $clean)) {
            $clean = mb_strtolower(mb_substr($clean, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($clean, 1, null, 'UTF-8');
        }
        return htmlspecialchars($pred . ' ' . $clean);
    }
    return htmlspecialchars($clean);
}

function format_nama_title_pkl($raw)
{
    $raw = trim((string)$raw);
    if ($raw === '' || $raw === '-') return '-';

    // Pisahkan nama utama dan gelar setelah koma pertama agar gelar tetap rapi (mis. S.Pd, M.Pd, S.Kom)
    $parts = explode(',', $raw, 2);
    $nama_utama = preg_replace('/\s+/', ' ', trim($parts[0]));
    $nama_utama = mb_convert_case(mb_strtolower($nama_utama, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');

    if (isset($parts[1]) && trim($parts[1]) !== '') {
        $gelar = trim($parts[1]);
        // Rapikan gelar umum jika sebelumnya huruf kapital semua
        $gelar = preg_replace_callback('/\b([A-Za-z]+)\b/', function ($m) {
            $w = $m[1];
            $low = strtolower($w);
            $map = [
                'pd' => 'Pd', 'kom' => 'Kom', 'si' => 'Si', 'sos' => 'Sos',
                'ag' => 'Ag', 'ak' => 'Ak', 'hum' => 'Hum', 'psi' => 'Psi',
                'kes' => 'Kes', 'kep' => 'Kep', 'tr' => 'Tr', 'gr' => 'Gr',
                'mt' => 'MT', 'mm' => 'MM', 'se' => 'SE', 'st' => 'ST', 'sh' => 'SH',
                'dr' => 'Dr', 'drs' => 'Drs', 'dra' => 'Dra', 'ir' => 'Ir',
            ];
            if (isset($map[$low])) return $map[$low];
            if (strlen($w) === 1) return strtoupper($w);
            return ucfirst($low);
        }, $gelar);
        return $nama_utama . ', ' . $gelar;
    }

    return $nama_utama;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <title>Rapor PKL - <?= htmlspecialchars($pkl['nama_siswa'] ?? 'Siswa') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <style>
        * { box-sizing: border-box; }
        body {
            background: #e9ecef;
            color: #000;
            font-family: "Times New Roman", serif;
            font-size: 12.5px;
            line-height: 1.25;
            margin: 0;
            padding: 16px 0;
        }

        .sheet-f4 {
            position: relative;
            width: 215mm;
            min-height: 330mm;
            margin: 0 auto;
            padding: 10mm 12mm;
            background: #fff;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.12);
        }
        .watermark-rapor {
            position: absolute;
            top: 52%;
            left: 50%;
            width: 115mm;
            height: auto;
            transform: translate(-50%, -50%);
            opacity: 0.14;
            mix-blend-mode: multiply;
            pointer-events: none;
            z-index: 3;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        @page {
            size: 215mm 330mm;
            margin: 10mm 12mm;
        }

        .kop { text-align: center; margin-bottom: 4px; }
        .kop-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .kop-spacer {
            width: 82px;
            flex-shrink: 0;
        }
        .kop-logo {
            width: 82px;
            height: 82px;
            object-fit: contain;
            flex-shrink: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .kop-text { flex: 1; text-align: center; }
        .kop h4 { margin: 0; font-size: 16pt; line-height: 1.25; }
        .kop h5 { margin: 0; font-size: 16pt; line-height: 1.25; }
        .kop hr {
            border: 0;
            border-top: 3px solid #000;
            border-bottom: 1px solid #000;
            height: 2px;
            background: transparent;
            margin: 6px 0 8px;
            opacity: 1;
        }

        .identitas-table { margin-bottom: 8px !important; }
        .identitas-table th, .identitas-table td {
            padding: 2px 4px !important;
            line-height: 1.3;
            font-size: 12pt;
            border: none !important;
        }

        .table-pkl { width: 100%; margin-top: 2px; margin-bottom: 6px !important; border: 1px solid #000; }
        .table-pkl th, .table-pkl td {
            border: 1px solid #000 !important;
            padding: 5px 8px !important;
            font-size: 12pt;
            line-height: 1.3;
            vertical-align: middle !important;
        }
        .table-pkl thead th { font-size: 12pt; background: #f8f9fa; }
        .nilai-box {
            font-weight: bold;
            font-size: 12pt;
            text-align: center;
            vertical-align: middle;
        }
        .deskripsi-cell {
            text-align: justify;
            vertical-align: middle;
            font-size: 12pt;
            line-height: 1.3;
        }

        h6 { margin-top: 6px; margin-bottom: 2px; font-size: 12.5px; font-weight: bold; }

        .table-kehadiran {
            width: 45%;
            margin-bottom: 6px !important;
            border: 1px solid #000;
        }
        .table-kehadiran th, .table-kehadiran td {
            padding: 2px 4px !important;
            font-size: 12px;
            border: 1px solid #000 !important;
        }
        .catatan-box {
            min-height: 28px;
            padding: 4px 7px;
            margin-bottom: 6px;
            font-size: 12px;
            border: 1px solid #000 !important;
        }

        .signature {
            margin-top: 14px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .signature p { margin-bottom: 2px; line-height: 1.25; font-size: 12pt; }
        .ttd-space { height: 105px; }

        .kepsek-row {
            margin-top: 26px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .kepsek-row p { margin-bottom: 2px; line-height: 1.25; font-size: 12pt; }
        .nama-pembimbing {
            white-space: nowrap;
            font-size: 12pt;
            padding: 2px 2px;
            line-height: 1.25;
            margin-bottom: 1px;
            overflow: visible;
        }
        .nama-kepsek {
            font-size: 12pt;
            font-weight: bold;
            line-height: 1.25;
            margin-bottom: 0;
            white-space: nowrap;
        }
        .nip {
            font-size: 12pt;
            margin-top: 1px;
        }

        @media print {
            html, body {
                width: 215mm;
                height: 330mm;
                background: #fff !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: hidden;
            }
            .sheet-f4 {
                width: 100% !important;
                min-height: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
            }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
<div class="sheet-f4" id="sheetF4">
    <img class="watermark-rapor" src="../../assets/logosmknrapor.jpg" alt="" aria-hidden="true">

    <!-- HEADER -->
    <div class="kop">
        <div class="kop-inner">
            <div class="kop-spacer" aria-hidden="true"></div>
            <div class="kop-text">
                <h4><strong>SMK NEGERI 1 CIKAMPEK</strong></h4>
                <h5><strong>RAPOR PRAKTIK KERJA LAPANGAN</strong></h5>
                <h5>Tahun Pelajaran <?= htmlspecialchars($selected_tahun ?? '2025/2026') ?></h5>
            </div>
            <img class="kop-logo" src="../../assets/logo.png" alt="Logo SMKN 1 Cikampek" onerror="this.style.display='none'">
        </div>
        <hr>
    </div>

    <!-- IDENTITAS SISWA -->
    <table class="table identitas-table mb-2" style="width: 95%; margin-left:auto; margin-right:auto;">
        <tr><th width="32%">Nama Peserta Didik</th><td>: <?= htmlspecialchars(format_nama_title_pkl($pkl['nama_siswa'] ?? '')) ?></td></tr>
        <tr><th>NIS</th><td>: <?= htmlspecialchars($pkl['nis'] ?? '-') ?></td></tr>
        <tr><th>Kelas</th><td>: <?= htmlspecialchars($pkl['nama_kelas'] ?? '-') ?></td></tr>
        <tr><th>Program Keahlian</th><td>: <?= htmlspecialchars($pkl['nama_jurusan'] ?? '-') ?></td></tr>
        <tr><th>Tempat PKL</th><td>: <?= htmlspecialchars($pkl['nama_perusahaan']) ?></td></tr>
        <tr><th>Tanggal PKL</th><td>: <?= htmlspecialchars(date('d-m-Y', strtotime($pkl['mulai']))) ?> s/d <?= htmlspecialchars(date('d-m-Y', strtotime($pkl['akhir']))) ?></td></tr>
    </table>

    <!-- TABEL MENCAPAI KOMPETENSI & NILAI -->
    <table class="table table-bordered table-pkl">
        <thead class="text-center align-middle">
            <tr>
                <th width="6%">No.</th>
                <th width="78%">MENCAPAI KOMPETENSI</th>
                <th width="16%">NILAI</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($capaian_cetak_rows)): ?>
                <?php $no_cap = 1; foreach ($capaian_cetak_rows as $row_cap): ?>
                    <tr>
                        <td class="text-center"><?= $no_cap++ ?></td>
                        <td class="deskripsi-cell"><?= format_deskripsi_dengan_predikat_pkl($row_cap['deskripsi'], $row_cap['nilai']) ?></td>
                        <td class="nilai-box"><?= htmlspecialchars(format_nilai_pkl_cetak($row_cap['nilai'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <td colspan="2" class="text-end fw-bold">Nilai Akhir / Rata-Rata PKL</td>
                    <td class="nilai-box"><?= htmlspecialchars(format_nilai_pkl_cetak($nilai_rata_pkl)) ?></td>
                </tr>
            <?php else: ?>
                <tr>
                    <td colspan="2" class="text-center fst-italic">Belum ada data Mencapai Kompetensi untuk mata pelajaran PKL.</td>
                    <td class="nilai-box"><?= htmlspecialchars(format_nilai_pkl_cetak($pkl['nilai_pkl'] ?? null)) ?></td>
                </tr>
            <?php endif; ?>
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
    <p class="border catatan-box"><?= !empty($pkl['catatan_pkl']) ? nl2br(htmlspecialchars($pkl['catatan_pkl'])) : '-' ?></p>

    <!-- TANDA TANGAN -->
    <div class="row signature">
        <div class="col-6 text-center">
            <p>Mengetahui,</p>
            <p><strong>Wali Kelas</strong></p>
            <div class="ttd-space"></div>
            <p class="nama-pembimbing"><u><?= htmlspecialchars(format_nama_title_pkl($pkl['nama_walas'] ?? '')) ?></u></p>
            <p class="nip">NIP. <?= htmlspecialchars($pkl['nip_walas'] ?? '-') ?></p>
        </div>

        <div class="col-6 text-center">
            <p>Karawang, <?= htmlspecialchars(tanggal_id_pkl($tanggal_rapor_db)) ?></p>
            <p><strong>Guru Pembimbing</strong></p>
            <div class="ttd-space"></div>
            <p class="nama-pembimbing"><u><?= htmlspecialchars(format_nama_title_pkl($pkl['guru_pembimbing'] ?? '')) ?></u></p>
            <p class="nip">NIP. <?= htmlspecialchars($pkl['nip_pembimbing'] ?? '-') ?></p>
        </div>
    </div>

    <div class="row kepsek-row">
        <div class="col-12 text-center">
            <p>Mengetahui,</p>
            <p><strong>Kepala SMKN 1 Cikampek</strong></p>
            <div class="ttd-space"></div>
            <p class="nama-kepsek"><u><?= htmlspecialchars($kepsek_nama_db) ?></u></p>
            <p class="nip">NIP. <?= htmlspecialchars($kepsek_nip_db) ?></p>
        </div>
    </div>

    <!-- TOMBOL -->
    <div class="text-center mt-3 no-print">
        <button class="btn btn-primary btn-sm px-3" onclick="cetakF4SatuHalaman()">🖨️ Cetak Rapot (F4 1 Halaman)</button>
        <a href="index.php" class="btn btn-secondary btn-sm px-3">⬅️ Kembali</a>
    </div>
</div>
<script>
function fitSheetToF4() {
    const sheet = document.getElementById('sheetF4');
    if (!sheet) return;
    sheet.style.zoom = '1';
    // Tinggi area cetak F4 (330mm - 20mm margin atas/bawah = 310mm ≈ 1171px pada 96dpi)
    const maxPrintPx = 1150;
    const contentHeight = sheet.scrollHeight;
    if (contentHeight > maxPrintPx) {
        const scale = Math.max(0.68, Math.min(1, maxPrintPx / contentHeight));
        sheet.style.zoom = scale.toFixed(3);
    }
}
function cetakF4SatuHalaman() {
    fitSheetToF4();
    window.print();
}
window.addEventListener('load', fitSheetToF4);
window.addEventListener('beforeprint', fitSheetToF4);
</script>
</body>
</html>
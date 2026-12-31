<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';

$id_guru_login = (int)($_SESSION['id_guru'] ?? 0);
$user_level = $_SESSION['level'] ?? '';
$is_admin = ($user_level === 'admin');
$is_authorized = $is_admin;

if (!$is_authorized && $id_guru_login > 0) {
    $chk = $conn->prepare("SELECT 1 FROM tb_kajur WHERE id_guru = ? AND status = 'aktif' LIMIT 1");
    if ($chk) {
        $chk->bind_param('i', $id_guru_login);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows > 0) {
            $is_authorized = true;
        }
        $chk->close();
    }
}

if (!$is_authorized || !isset($_SESSION['username'])) {
    header('Location: ../../login.php');
    exit;
}

// Tentukan jurusan yang diizinkan untuk Kajur
$allowed_jurusan_ids = [];
if (!$is_admin) {
    $chkCol = @$conn->query("SHOW COLUMNS FROM tb_kajur LIKE 'id_jurusan'");
    if ($chkCol && $chkCol->num_rows > 0) {
        $st = $conn->prepare("SELECT DISTINCT id_jurusan FROM tb_kajur WHERE id_guru = ? AND status = 'aktif' AND id_jurusan IS NOT NULL AND id_jurusan > 0");
        if ($st) {
            $st->bind_param('i', $id_guru_login);
            $st->execute();
            $r = $st->get_result();
            while ($row = $r->fetch_assoc()) $allowed_jurusan_ids[(int)$row['id_jurusan']] = true;
            $st->close();
        }
    }
    if (empty($allowed_jurusan_ids)) {
        $queries = [
            "SELECT DISTINCT m.id_jurusan FROM guru_mapel gm JOIN mapel m ON gm.id_mapel = m.id_mapel WHERE gm.id_guru = ? AND m.id_jurusan IS NOT NULL AND m.id_jurusan > 0",
            "SELECT DISTINCT k.id_jurusan FROM guru_mapel_kelas gmk JOIN tb_kelas k ON gmk.id_kelas = k.id_kelas WHERE gmk.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
            "SELECT DISTINCT k.id_jurusan FROM tb_walas w JOIN tb_kelas k ON w.id_kelas = k.id_kelas WHERE w.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
            "SELECT DISTINCT k.id_jurusan FROM guru g JOIN tb_kelas k ON g.id_kelas = k.id_kelas WHERE g.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0"
        ];
        foreach ($queries as $q) {
            $st = @$conn->prepare($q);
            if ($st) {
                $st->bind_param('i', $id_guru_login);
                if ($st->execute()) {
                    $r = $st->get_result();
                    while ($row = $r->fetch_assoc()) $allowed_jurusan_ids[(int)$row['id_jurusan']] = true;
                }
                $st->close();
            }
            if (!empty($allowed_jurusan_ids)) break;
        }
    }
}

$id_pkl = (int)($_GET['id_pkl'] ?? 0);
$id_jurusan = (int)($_GET['id_jurusan'] ?? 0);
$filter_kelas = trim($_GET['kelas'] ?? '');

if (!$is_admin && empty($allowed_jurusan_ids)) {
    die('Jurusan untuk akun Kajur Anda belum diatur.');
}

// Ambil identitas kepala sekolah & tahun ajaran aktif
$kepsek_nama = 'Kepala SMK Negeri 1 Cikampek';
$kepsek_nip  = '-';
if ($rSet = @$conn->query("SELECT kepala_sekolah, nip_kepala FROM tb_setting_rapor LIMIT 1")) {
    if ($sRow = $rSet->fetch_assoc()) {
        if (!empty($sRow['kepala_sekolah'])) $kepsek_nama = $sRow['kepala_sekolah'];
        if (!empty($sRow['nip_kepala'])) $kepsek_nip = $sRow['nip_kepala'];
    }
}

$tahun_ajaran = date('Y') . '/' . (date('Y') + 1);
if ($rTa = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1")) {
    if ($taRow = $rTa->fetch_assoc()) {
        $tahun_ajaran = $taRow['tahun_ajaran'];
    }
}

$kajur_nama = $_SESSION['nama_user'] ?? 'Kepala Program Keahlian';
$kajur_nip  = '-';
if ($id_guru_login > 0) {
    $stG = @$conn->prepare("SELECT nama_guru, nip FROM guru WHERE id_guru = ? LIMIT 1");
    if ($stG) {
        $stG->bind_param('i', $id_guru_login);
        $stG->execute();
        if ($gRow = $stG->get_result()->fetch_assoc()) {
            $kajur_nama = $gRow['nama_guru'] ?: $kajur_nama;
            $kajur_nip  = $gRow['nip'] ?: '-';
        }
        $stG->close();
    }
}

// Query data PKL untuk dicetak
$records = [];
$where = [];
$params = [];
$types = '';

if ($id_pkl > 0) {
    $where[] = "dp.id_pkl = ?";
    $params[] = $id_pkl;
    $types .= 'i';
} elseif ($id_jurusan > 0) {
    $where[] = "k.id_jurusan = ?";
    $params[] = $id_jurusan;
    $types .= 'i';
}

if ($filter_kelas !== '') {
    $where[] = "k.nama_kelas = ?";
    $params[] = $filter_kelas;
    $types .= 's';
}

if (!$is_admin) {
    $inJur = implode(',', array_map('intval', array_keys($allowed_jurusan_ids)));
    $where[] = "k.id_jurusan IN ($inJur)";
}

$whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$sql = "
    SELECT dp.id_pkl, dp.mulai, dp.akhir, dp.nilai_pkl, dp.catatan_pkl,
           s.nis, s.nama_siswa, k.nama_kelas, j.nama_jurusan,
           p.nama_perusahaan,
           g.nama_guru AS nama_pembimbing, g.nip AS nip_pembimbing
    FROM data_pkl dp
    JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
    JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan
    JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
    LEFT JOIN guru g ON dp.id_guru = g.id_guru
    $whereSql
    ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
";

$stmt = $conn->prepare($sql);
if ($stmt) {
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $records[] = $row;
    }
    $stmt->close();
}

function predikat_pkl($nilai): string
{
    if ($nilai === null || $nilai === '') return '-';
    $n = (float)$nilai;
    if ($n >= 90) return 'Sangat Baik (A)';
    if ($n >= 75) return 'Baik (B)';
    if ($n >= 60) return 'Cukup (C)';
    return 'Kurang (D)';
}

function tgl_indo_pkl(?string $tgl): string
{
    if (empty($tgl)) return '-';
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $ts = strtotime($tgl);
    if (!$ts) return $tgl;
    return date('d', $ts) . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Rapor PKL - SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            background: #e2e8f0;
            font-family: 'Times New Roman', Times, serif;
            color: #000;
        }
        .toolbar-print {
            font-family: system-ui, -apple-system, sans-serif;
            background: #0b1528;
            color: #fff;
            padding: 12px 20px;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .rapor-sheet {
            background: #fff;
            width: 210mm;
            min-height: 297mm;
            margin: 18px auto;
            padding: 18mm 20mm;
            box-shadow: 0 8px 28px rgba(15, 23, 42, .16);
        }
        .kop-header {
            display: flex;
            align-items: center;
            gap: 16px;
            border-bottom: 3px double #000;
            padding-bottom: 10px;
            margin-bottom: 18px;
        }
        .kop-logo {
            width: 72px;
            height: 72px;
            object-fit: contain;
        }
        .kop-text {
            flex: 1;
            text-align: center;
            line-height: 1.25;
        }
        .kop-text .inst { font-size: 13pt; font-weight: bold; }
        .kop-text .school { font-size: 16pt; font-weight: bold; }
        .kop-text .addr { font-size: 9.5pt; }
        .doc-title {
            text-align: center;
            font-size: 13.5pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 12px 0 18px;
            text-decoration: underline;
        }
        .info-table { width: 100%; margin-bottom: 16px; font-size: 11.5pt; }
        .info-table td { padding: 3px 4px; vertical-align: top; }
        .nilai-table { width: 100%; border-collapse: collapse; margin-bottom: 18px; font-size: 11.5pt; }
        .nilai-table th, .nilai-table td { border: 1px solid #000; padding: 8px 10px; }
        .nilai-table th { background: #f1f5f9; text-align: center; }
        .ttd-grid {
            width: 100%;
            margin-top: 28px;
            font-size: 11pt;
        }
        .ttd-grid td { vertical-align: top; text-align: center; width: 50%; padding: 6px; }
        .ttd-space { height: 64px; }
        @media print {
            body { background: #fff; margin: 0; }
            .no-print { display: none !important; }
            .rapor-sheet {
                margin: 0;
                width: auto;
                min-height: auto;
                box-shadow: none;
                padding: 12mm 14mm;
                page-break-after: always;
            }
            .rapor-sheet:last-child { page-break-after: auto; }
        }
    </style>
</head>
<body>
    <div class="toolbar-print no-print d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <strong><i class="bi bi-printer me-2 text-warning"></i>Cetak Rapor PKL</strong>
            <span class="ms-2 badge bg-primary"><?= count($records) ?> Lembar</span>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php" class="btn btn-outline-light btn-sm rounded-pill px-3"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
            <button type="button" class="btn btn-warning btn-sm rounded-pill px-3 fw-bold text-dark" onclick="window.print()">
                <i class="bi bi-printer-fill me-1"></i>Cetak / Simpan PDF
            </button>
        </div>
    </div>

    <?php if (empty($records)): ?>
        <div class="container py-5 text-center" style="font-family: system-ui, sans-serif;">
            <div class="alert alert-warning d-inline-block px-4 py-3 rounded-4 shadow-sm">
                <i class="bi bi-exclamation-triangle me-2"></i>Data PKL tidak ditemukan untuk dicetak.
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($records as $r): ?>
        <div class="rapor-sheet">
            <div class="kop-header">
                <img src="../../assets/logo.png" alt="Logo" class="kop-logo">
                <div class="kop-text">
                    <div class="inst">PEMERINTAH DAERAH PROVINSI JAWA BARAT</div>
                    <div class="inst">DINAS PENDIDIKAN</div>
                    <div class="school">SMK NEGERI 1 CIKAMPEK</div>
                    <div class="addr">Jalan Sukamanah Timur, Cikampek, Kabupaten Karawang &bull; Telp. (0264) 301849</div>
                </div>
            </div>

            <div class="doc-title">LAPORAN HASIL PRAKTIK KERJA LAPANGAN (PKL)</div>

            <table class="info-table">
                <tr>
                    <td style="width: 28%;">Nama Peserta Didik</td>
                    <td style="width: 3%;">:</td>
                    <td><strong><?= htmlspecialchars($r['nama_siswa']) ?></strong></td>
                </tr>
                <tr>
                    <td>NIS</td>
                    <td>:</td>
                    <td><?= htmlspecialchars($r['nis'] ?? '-') ?></td>
                </tr>
                <tr>
                    <td>Kelas / Program Keahlian</td>
                    <td>:</td>
                    <td><?= htmlspecialchars($r['nama_kelas'] ?? '-') ?> / <?= htmlspecialchars($r['nama_jurusan'] ?? '-') ?></td>
                </tr>
                <tr>
                    <td>Tahun Pelajaran</td>
                    <td>:</td>
                    <td><?= htmlspecialchars($tahun_ajaran) ?></td>
                </tr>
                <tr>
                    <td>Mitra DU/DI (Perusahaan)</td>
                    <td>:</td>
                    <td><strong><?= htmlspecialchars($r['nama_perusahaan'] ?? '-') ?></strong></td>
                </tr>
                <tr>
                    <td>Periode Pelaksanaan</td>
                    <td>:</td>
                    <td><?= tgl_indo_pkl($r['mulai'] ?? null) ?> s.d. <?= tgl_indo_pkl($r['akhir'] ?? null) ?></td>
                </tr>
            </table>

            <table class="nilai-table">
                <thead>
                    <tr>
                        <th style="width: 8%;">No</th>
                        <th style="width: 34%;">Komponen Penilaian</th>
                        <th style="width: 14%;">Nilai</th>
                        <th style="width: 20%;">Predikat</th>
                        <th style="width: 24%;">Keterangan / Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="text-center">1</td>
                        <td>Praktik Kerja Lapangan (PKL) di <?= htmlspecialchars($r['nama_perusahaan'] ?? '-') ?></td>
                        <td class="text-center"><strong><?= ($r['nilai_pkl'] !== null && $r['nilai_pkl'] !== '') ? number_format((float)$r['nilai_pkl'], 2) : '-' ?></strong></td>
                        <td class="text-center"><?= predikat_pkl($r['nilai_pkl'] ?? null) ?></td>
                        <td><?= nl2br(htmlspecialchars($r['catatan_pkl'] ?: 'Telah melaksanakan Praktik Kerja Lapangan dengan baik.')) ?></td>
                    </tr>
                </tbody>
            </table>

            <table class="ttd-grid">
                <tr>
                    <td>
                        Pembimbing Sekolah,<br>
                        <div class="ttd-space"></div>
                        <strong><u><?= htmlspecialchars($r['nama_pembimbing'] ?? '....................................') ?></u></strong><br>
                        NIP. <?= htmlspecialchars($r['nip_pembimbing'] ?: '-') ?>
                    </td>
                    <td>
                        Cikampek, <?= tgl_indo_pkl(date('Y-m-d')) ?><br>
                        Kepala Program Keahlian,<br>
                        <div class="ttd-space"></div>
                        <strong><u><?= htmlspecialchars($kajur_nama) ?></u></strong><br>
                        NIP. <?= htmlspecialchars($kajur_nip) ?>
                    </td>
                </tr>
                <tr>
                    <td colspan="2" style="padding-top: 22px;">
                        Mengetahui,<br>
                        Kepala SMK Negeri 1 Cikampek
                        <div class="ttd-space"></div>
                        <strong><u><?= htmlspecialchars($kepsek_nama) ?></u></strong><br>
                        NIP. <?= htmlspecialchars($kepsek_nip) ?>
                    </td>
                </tr>
            </table>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>

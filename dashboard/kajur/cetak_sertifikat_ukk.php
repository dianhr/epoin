<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';

$id_guru_login = (int)($_SESSION['id_guru'] ?? 0);
$user_level    = (string)($_SESSION['level'] ?? '');
$is_admin      = ($user_level === 'admin');
$is_authorized = $is_admin;

if (!$is_authorized && $id_guru_login > 0) {
    $chk = $conn->prepare("SELECT 1 FROM tb_kajur WHERE id_guru = ? AND status = 'aktif' LIMIT 1");
    if ($chk) {
        $chk->bind_param('i', $id_guru_login);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows > 0) $is_authorized = true;
        $chk->close();
    }
}

if (!$is_authorized || !isset($_SESSION['username'])) {
    header('Location: ../../login.php');
    exit;
}

function cert_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function cert_tgl_indo(?string $tgl): string
{
    if (empty($tgl) || $tgl === '0000-00-00') return date('d') . ' ' . cert_bulan_indo((int)date('n')) . ' ' . date('Y');
    $ts = strtotime($tgl);
    if (!$ts) return (string)$tgl;
    return date('d', $ts) . ' ' . cert_bulan_indo((int)date('n', $ts)) . ' ' . date('Y', $ts);
}

function cert_bulan_indo(int $m): string
{
    $b = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    return $b[$m] ?? '';
}

// Tentukan jurusan yang diizinkan untuk Kajur
$allowed_jurusan_ids = [];
if (!$is_admin) {
    $chkCol = @$conn->query("SHOW COLUMNS FROM tb_kajur LIKE 'id_jurusan'");
    if ($chkCol && $chkCol->num_rows > 0) {
        if ($st = $conn->prepare("SELECT DISTINCT id_jurusan FROM tb_kajur WHERE id_guru = ? AND status = 'aktif' AND id_jurusan IS NOT NULL AND id_jurusan > 0")) {
            $st->bind_param('i', $id_guru_login);
            $st->execute();
            $r = $st->get_result();
            while ($row = $r->fetch_assoc()) $allowed_jurusan_ids[(int)$row['id_jurusan']] = true;
            $st->close();
        }
    }
    if (empty($allowed_jurusan_ids)) {
        foreach ([
            "SELECT DISTINCT m.id_jurusan FROM guru_mapel gm JOIN mapel m ON gm.id_mapel = m.id_mapel WHERE gm.id_guru = ? AND m.id_jurusan IS NOT NULL AND m.id_jurusan > 0",
            "SELECT DISTINCT k.id_jurusan FROM guru_mapel_kelas gmk JOIN tb_kelas k ON gmk.id_kelas = k.id_kelas WHERE gmk.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
            "SELECT DISTINCT k.id_jurusan FROM tb_walas w JOIN tb_kelas k ON w.id_kelas = k.id_kelas WHERE w.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
            "SELECT DISTINCT k.id_jurusan FROM guru g JOIN tb_kelas k ON g.id_kelas = k.id_kelas WHERE g.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
        ] as $q) {
            if ($st = @$conn->prepare($q)) {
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

$id_skema = (int)($_GET['id_skema'] ?? 0);
$id_siswa = (int)($_GET['id_siswa'] ?? 0);
$id_kelas = (int)($_GET['id_kelas'] ?? 0);

if ($id_skema <= 0) {
    die('Parameter skema LSP tidak valid.');
}

// Ambil data skema + nama jurusan
$stSk = $conn->prepare("
    SELECT s.*, j.nama_jurusan
    FROM lsp_skema s
    LEFT JOIN jurusan j ON j.id_jurusan = s.id_jurusan
    WHERE s.id_skema = ?
    LIMIT 1
");
$stSk->bind_param('i', $id_skema);
$stSk->execute();
$skema = $stSk->get_result()->fetch_assoc();
$stSk->close();

if (!$skema) {
    die('Skema sertifikasi LSP tidak ditemukan.');
}

$id_jurusan = (int)$skema['id_jurusan'];
if (!$is_admin && !isset($allowed_jurusan_ids[$id_jurusan])) {
    http_response_code(403);
    die('Anda tidak memiliki akses untuk mencetak sertifikat pada jurusan ini.');
}

// Ambil daftar unit kompetensi pada skema
$unit_list = [];
if ($resU = $conn->query("SELECT * FROM lsp_unit_kompetensi WHERE id_skema = $id_skema ORDER BY urutan ASC, id_unit ASC")) {
    while ($ru = $resU->fetch_assoc()) $unit_list[] = $ru;
}
$total_unit = count($unit_list);

// Ambil identitas kepala sekolah & kota dari tb_setting_rapor
$kepsek_nama = 'Kepala SMK Negeri 1 Cikampek';
$kepsek_nip  = '-';
$kota_terbit = 'Cikampek';
if ($rSet = @$conn->query("SELECT * FROM tb_setting_rapor LIMIT 1")) {
    if ($sRow = $rSet->fetch_assoc()) {
        if (!empty($sRow['kepala_sekolah'])) $kepsek_nama = (string)$sRow['kepala_sekolah'];
        if (!empty($sRow['nip_kepala']))     $kepsek_nip  = (string)$sRow['nip_kepala'];
        if (!empty($sRow['tempat']))         $kota_terbit = (string)$sRow['tempat'];
    }
}

// Ambil nama Kajur (jika ada)
$kajur_nama = (string)($_SESSION['nama_user'] ?? 'Ketua Program Keahlian');

// Ambil daftar siswa target (single siswa atau satu kelas)
$raw_siswa = [];
if ($id_siswa > 0) {
    $stS = $conn->prepare("
        SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, k.nama_kelas
        FROM tb_siswa s
        JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        WHERE s.id_siswa = ? AND k.id_jurusan = ?
        LIMIT 1
    ");
    if ($stS) {
        $stS->bind_param('ii', $id_siswa, $id_jurusan);
        $stS->execute();
        if ($r = $stS->get_result()->fetch_assoc()) $raw_siswa[] = $r;
        $stS->close();
    }
} elseif ($id_kelas > 0) {
    $stS = $conn->prepare("
        SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, k.nama_kelas
        FROM tb_siswa s
        JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        WHERE s.id_kelas = ? AND k.id_jurusan = ?
        ORDER BY s.nama_siswa ASC
    ");
    if ($stS) {
        $stS->bind_param('ii', $id_kelas, $id_jurusan);
        $stS->execute();
        $resS = $stS->get_result();
        while ($r = $resS->fetch_assoc()) $raw_siswa[] = $r;
        $stS->close();
    }
} else {
    die('Pilih siswa atau kelas untuk mencetak sertifikat UKK.');
}

// Filter hanya siswa yang KOMPETEN (seluruh unit bernilai K)
$asesmen_map = [];
if (!empty($raw_siswa)) {
    $inSw = implode(',', array_map(static fn($s) => (int)$s['id_siswa'], $raw_siswa));
    if ($resA = $conn->query("SELECT id_siswa, id_unit, status FROM lsp_asesmen_detail WHERE id_skema = $id_skema AND id_siswa IN ($inSw)")) {
        while ($ra = $resA->fetch_assoc()) {
            $asesmen_map[(int)$ra['id_siswa']][(int)$ra['id_unit']] = (string)$ra['status'];
        }
    }
}

$peserta_kompeten = [];
foreach ($raw_siswa as $sw) {
    $sid = (int)$sw['id_siswa'];
    $cntK = 0;
    $cntBK = 0;
    foreach ($unit_list as $u) {
        $stU = $asesmen_map[$sid][(int)$u['id_unit']] ?? '';
        if ($stU === 'K') $cntK++;
        elseif ($stU === 'BK') $cntBK++;
    }
    if ($total_unit > 0 && $cntK === $total_unit && $cntBK === 0) {
        $peserta_kompeten[] = $sw;
    }
}

$tgl_sertifikat = cert_tgl_indo($skema['tanggal_uji'] ?? null);
$tahun_sertifikat = !empty($skema['tanggal_uji']) ? date('Y', strtotime($skema['tanggal_uji'])) : date('Y');
$back_lsp_url = 'uji_kompetensi.php?pilih_jurusan=' . $id_jurusan . '&id_skema=' . $id_skema . ($id_kelas > 0 ? '&id_kelas=' . $id_kelas : '');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sertifikat UKK (LSP) - <?= cert_h($skema['kode_skema']) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <style>
        @page {
            size: A4 landscape;
            margin: 8mm;
        }
        body {
            background: #e2e8f0;
            font-family: 'Georgia', 'Times New Roman', serif;
            color: #0f172a;
            margin: 0;
            padding: 0;
        }
        .print-toolbar {
            font-family: system-ui, -apple-system, sans-serif;
            position: sticky;
            top: 0;
            z-index: 100;
            background: #04332a;
            color: #fff;
            padding: 10px 20px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            box-shadow: 0 4px 14px rgba(0,0,0,0.2);
        }
        .cert-sheet {
            width: 281mm;
            min-height: 194mm;
            margin: 14px auto;
            background: #ffffff;
            position: relative;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.16);
            box-sizing: border-box;
            padding: 10mm;
            page-break-after: always;
            overflow: hidden;
        }
        .cert-sheet:last-of-type {
            page-break-after: auto;
        }
        .cert-frame-outer {
            border: 4px double #065f46;
            padding: 5px;
            height: 100%;
            min-height: 174mm;
            box-sizing: border-box;
        }
        .cert-frame-inner {
            border: 2px solid #d97706;
            padding: 10mm 14mm;
            min-height: 168mm;
            position: relative;
            box-sizing: border-box;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .cert-watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 240px;
            opacity: 0.06;
            pointer-events: none;
            z-index: 0;
        }
        .cert-content { position: relative; z-index: 2; }
        .cert-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 2px solid #065f46;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .cert-header img {
            height: 58px;
            width: auto;
            object-fit: contain;
        }
        .cert-school-title {
            text-align: center;
            flex: 1;
            padding: 0 12px;
            font-family: system-ui, -apple-system, sans-serif;
        }
        .cert-title-main {
            text-align: center;
            margin: 6px 0 2px;
            font-size: 24px;
            font-weight: 800;
            letter-spacing: 0.1em;
            color: #065f46;
            text-transform: uppercase;
        }
        .cert-no {
            text-align: center;
            font-family: system-ui, -apple-system, sans-serif;
            font-size: 12.5px;
            color: #475569;
            margin-bottom: 12px;
        }
        .cert-student-name {
            text-align: center;
            font-size: 26px;
            font-weight: 700;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 1.5px solid #d97706;
            display: inline-block;
            padding: 2px 26px 4px;
            margin: 4px 0 8px;
        }
        .cert-meta-grid {
            font-family: system-ui, -apple-system, sans-serif;
            font-size: 13px;
            margin: 4px auto 10px;
            width: 72%;
            border-collapse: collapse;
        }
        .cert-meta-grid td { padding: 2px 6px; }
        .cert-kompeten-badge {
            display: inline-block;
            background: #ecfdf5;
            color: #065f46;
            border: 1.5px solid #059669;
            border-radius: 6px;
            padding: 3px 16px;
            font-family: system-ui, -apple-system, sans-serif;
            font-size: 15px;
            font-weight: 800;
            letter-spacing: 0.08em;
        }
        .cert-sign-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-top: 14px;
            font-family: system-ui, -apple-system, sans-serif;
            font-size: 12.5px;
        }
        .cert-sign-box { width: 34%; text-align: center; }
        .cert-photo-box {
            width: 26mm;
            height: 34mm;
            border: 1px dashed #94a3b8;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            color: #94a3b8;
            font-family: system-ui, sans-serif;
        }
        .cert-unit-table {
            width: 100%;
            border-collapse: collapse;
            font-family: system-ui, -apple-system, sans-serif;
            font-size: 12px;
        }
        .cert-unit-table th, .cert-unit-table td {
            border: 1px solid #334155;
            padding: 6px 8px;
        }
        .cert-unit-table th {
            background: #ecfdf5;
            color: #065f46;
            text-transform: uppercase;
            font-size: 11px;
        }
        body.hide-back-page .cert-back-page {
            display: none !important;
        }
        @media print {
            body { background: #fff !important; }
            .print-toolbar { display: none !important; }
            .cert-sheet {
                margin: 0 !important;
                box-shadow: none !important;
                width: 100% !important;
                min-height: 190mm !important;
                padding: 4mm !important;
            }
        }
    </style>
</head>
<body>
<div class="print-toolbar">
    <div class="d-flex align-items-center gap-2">
        <a href="<?= cert_h($back_lsp_url) ?>" class="btn btn-sm btn-outline-light rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Manajemen LSP
        </a>
        <span class="small">
            Siap cetak: <strong><?= count($peserta_kompeten) ?> Sertifikat UKK (Kompeten)</strong> &bull;
            Skema: <strong><?= cert_h($skema['kode_skema']) ?></strong>
        </span>
    </div>
    <div class="d-flex align-items-center gap-3">
        <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" id="chkBackPage" checked onchange="document.body.classList.toggle('hide-back-page', !this.checked)">
            <label class="form-check-label small" for="chkBackPage">Sertakan Halaman Belakang (Daftar Unit)</label>
        </div>
        <button type="button" class="btn btn-warning text-dark btn-sm fw-bold rounded-pill px-4" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i>Cetak / Simpan PDF
        </button>
    </div>
</div>

<?php if (empty($peserta_kompeten)): ?>
    <div class="container py-5" style="font-family: system-ui, sans-serif;">
        <div class="alert alert-warning rounded-4 shadow-sm p-4 text-center">
            <h5 class="fw-bold mb-2"><i class="bi bi-exclamation-triangle-fill me-2"></i>Belum Ada Peserta Berstatus KOMPETEN (K)</h5>
            <p class="mb-3 small">Sertifikat UKK hanya dapat dicetak untuk asesi yang seluruh Unit Kompetensinya telah dinilai <strong>K (Kompeten)</strong> pada skema ini.</p>
            <a href="<?= cert_h($back_lsp_url) ?>" class="btn btn-success rounded-pill px-4">Kembali ke Penilaian LSP</a>
        </div>
    </div>
<?php else: ?>
    <?php foreach ($peserta_kompeten as $idx => $sw):
        $no_sertifikat = sprintf(
            'UKK/%s/%s/%s/%03d',
            preg_replace('/[^A-Za-z0-9-]+/', '', (string)$skema['kode_skema']),
            preg_replace('/[^A-Za-z0-9]+/', '', (string)($sw['nis'] ?: $sw['id_siswa'])),
            $tahun_sertifikat,
            $idx + 1
        );
    ?>
    <!-- HALAMAN DEPAN SERTIFIKAT UKK -->
    <div class="cert-sheet cert-front-page">
        <div class="cert-frame-outer">
            <div class="cert-frame-inner">
                <?php if (file_exists(__DIR__ . '/../../assets/logo.png')): ?>
                    <img src="../../assets/logo.png" alt="" class="cert-watermark">
                <?php endif; ?>

                <div class="cert-content">
                    <div class="cert-header">
                        <div>
                            <?php if (file_exists(__DIR__ . '/../../assets/jabar.png')): ?>
                                <img src="../../assets/jabar.png" alt="Jawa Barat">
                            <?php endif; ?>
                        </div>
                        <div class="cert-school-title">
                            <div style="font-size:11.5px; font-weight:700; letter-spacing:0.06em; color:#475569;">PEMERINTAH DAERAH PROVINSI JAWA BARAT &bull; DINAS PENDIDIKAN</div>
                            <div style="font-size:16px; font-weight:800; color:#065f46;">SMK NEGERI 1 CIKAMPEK &mdash; LSP-P1</div>
                            <div style="font-size:11px; color:#64748b;">Program Keahlian: <strong><?= cert_h($skema['nama_jurusan'] ?: '-') ?></strong> &bull; Tahun Pelajaran <?= cert_h($skema['tahun_pelajaran'] ?: '-') ?></div>
                        </div>
                        <div>
                            <?php if (file_exists(__DIR__ . '/../../assets/logo.png')): ?>
                                <img src="../../assets/logo.png" alt="SMKN 1 Cikampek">
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="cert-title-main">Sertifikat Uji Kompetensi Keahlian</div>
                    <div class="cert-no">Nomor: <strong><?= cert_h($no_sertifikat) ?></strong></div>

                    <div class="text-center" style="font-size:14px;">Dengan ini menyatakan bahwa:</div>
                    <div class="text-center">
                        <div class="cert-student-name"><?= cert_h($sw['nama_siswa']) ?></div>
                    </div>

                    <table class="cert-meta-grid">
                        <tr>
                            <td style="width:24%; color:#475569;">NIS / NISN</td>
                            <td style="width:2%;">:</td>
                            <td style="width:28%;"><strong><?= cert_h($sw['nis'] ?: '-') ?></strong><?= !empty($sw['nisn']) ? ' / ' . cert_h($sw['nisn']) : '' ?></td>
                            <td style="width:18%; color:#475569;">Kelas</td>
                            <td style="width:2%;">:</td>
                            <td><strong><?= cert_h($sw['nama_kelas']) ?></strong></td>
                        </tr>
                        <tr>
                            <td style="color:#475569;">Program Keahlian</td>
                            <td>:</td>
                            <td><strong><?= cert_h($skema['nama_jurusan'] ?: '-') ?></strong></td>
                            <td style="color:#475569;">TUK</td>
                            <td>:</td>
                            <td><?= cert_h($skema['tuk'] ?: 'TUK SMKN 1 Cikampek') ?></td>
                        </tr>
                    </table>

                    <div class="text-center" style="font-size:13.5px; line-height:1.55; max-width:90%; margin: 6px auto 0;">
                        Telah mengikuti Uji Kompetensi Keahlian (UKK) format LSP-P1 / BNSP dan dinyatakan:
                        <div class="my-2"><span class="cert-kompeten-badge">KOMPETEN</span></div>
                        pada Skema / Klaster Sertifikasi:
                        <div style="font-family:system-ui,sans-serif; font-size:15px; font-weight:800; color:#0f172a; margin-top:2px;">
                            <?= cert_h($skema['nama_skema']) ?>
                        </div>
                        <div style="font-family:system-ui,sans-serif; font-size:11.5px; color:#64748b;">
                            Kode Skema: <?= cert_h($skema['kode_skema']) ?> &bull; Rincian <?= $total_unit ?> Unit Kompetensi terlampir di halaman belakang.
                        </div>
                    </div>
                </div>

                <div class="cert-content cert-sign-row">
                    <div class="cert-sign-box">
                        <div>Mengetahui,</div>
                        <div class="fw-bold">Kepala SMK Negeri 1 Cikampek</div>
                        <div style="height:46px;"></div>
                        <div class="fw-bold text-decoration-underline"><?= cert_h($kepsek_nama) ?></div>
                        <div class="small text-muted">NIP. <?= cert_h($kepsek_nip) ?></div>
                    </div>

                    <div class="cert-photo-box">Pas Foto<br>3 x 4</div>

                    <div class="cert-sign-box">
                        <div><?= cert_h($kota_terbit) ?>, <?= cert_h($tgl_sertifikat) ?></div>
                        <div class="fw-bold">Asesor Penguji Kompetensi</div>
                        <div style="height:46px;"></div>
                        <div class="fw-bold text-decoration-underline"><?= cert_h($skema['asesor_nama'] ?: $kajur_nama) ?></div>
                        <div class="small text-muted"><?= !empty($skema['asesor_met']) ? 'No. Reg. ' . cert_h($skema['asesor_met']) : 'Asesor LSP-P1' ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- HALAMAN BELAKANG: DAFTAR UNIT KOMPETENSI (SKKNI) -->
    <div class="cert-sheet cert-back-page">
        <div class="cert-frame-outer">
            <div class="cert-frame-inner" style="justify-content: flex-start;">
                <div class="cert-content">
                    <div style="text-align:center; border-bottom:2px solid #065f46; padding-bottom:8px; margin-bottom:12px; font-family:system-ui,sans-serif;">
                        <div style="font-size:15px; font-weight:800; color:#065f46; letter-spacing:0.06em;">DAFTAR UNIT KOMPETENSI YANG DICAPAI</div>
                        <div style="font-size:12px; color:#475569;">
                            Nomor Sertifikat: <strong><?= cert_h($no_sertifikat) ?></strong> &bull;
                            Asesi: <strong><?= cert_h($sw['nama_siswa']) ?></strong> (NIS: <?= cert_h($sw['nis'] ?: '-') ?>)
                        </div>
                        <div style="font-size:11.5px; color:#64748b;">
                            Skema: [<?= cert_h($skema['kode_skema']) ?>] <?= cert_h($skema['nama_skema']) ?>
                        </div>
                    </div>

                    <table class="cert-unit-table mb-3">
                        <thead>
                            <tr>
                                <th style="width:48px; text-align:center;">No</th>
                                <th style="width:185px;">Kode Unit</th>
                                <th>Judul Unit Kompetensi (SKKNI)</th>
                                <th style="width:130px; text-align:center;">Hasil Asesmen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($unit_list as $idxU => $u): ?>
                            <tr>
                                <td style="text-align:center;"><?= $idxU + 1 ?></td>
                                <td style="font-family:monospace; font-weight:700;"><?= cert_h($u['kode_unit']) ?></td>
                                <td><?= cert_h($u['judul_unit']) ?></td>
                                <td style="text-align:center; font-weight:700; color:#065f46;">KOMPETEN (K)</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cert-content cert-sign-row" style="margin-top:auto;">
                    <div class="cert-sign-box">
                        <div>Ketua Program Keahlian</div>
                        <div class="fw-bold"><?= cert_h($skema['nama_jurusan'] ?: '-') ?></div>
                        <div style="height:44px;"></div>
                        <div class="fw-bold text-decoration-underline"><?= cert_h($kajur_nama) ?></div>
                    </div>
                    <div class="cert-sign-box">
                        <div><?= cert_h($kota_terbit) ?>, <?= cert_h($tgl_sertifikat) ?></div>
                        <div class="fw-bold">Asesor Penguji Kompetensi</div>
                        <div style="height:44px;"></div>
                        <div class="fw-bold text-decoration-underline"><?= cert_h($skema['asesor_nama'] ?: $kajur_nama) ?></div>
                        <div class="small text-muted"><?= !empty($skema['asesor_met']) ? 'No. Reg. ' . cert_h($skema['asesor_met']) : 'Asesor LSP-P1' ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>

<?php
session_start();
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/rapor_manual_db.php';

$level = strtolower(trim((string)($_SESSION['level'] ?? '')));
$roles = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
    ? array_map(function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
    : [];
if ($level !== 'walas' && !in_array('walas', $roles, true)) {
    header('Location: ../login.php');
    exit;
}

$id_guru = isset($_SESSION['id_guru']) ? (int)$_SESSION['id_guru'] : 0;
if ($id_guru <= 0) {
    header('Location: index.php');
    exit;
}

if (file_exists(__DIR__ . '/../config/app_config.php')) {
    include __DIR__ . '/../config/app_config.php';
}

rapor_manual_ensure_table($conn);

$currentPage = 'rapor_manual_walas.php';
$guruBase = '';
$rootBase = '../';

// Ambil nama guru walas
$nama_walas_nav = $_SESSION['nama_user'] ?? 'Wali Kelas';
if ($stG = $conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1")) {
    $stG->bind_param('i', $id_guru);
    if ($stG->execute() && ($rg = $stG->get_result()->fetch_assoc())) {
        $nama_walas_nav = $rg['nama_guru'];
    }
    $stG->close();
}

// Ambil seluruh rapor manual aktif yang dikirim Kurikulum untuk Walas ini
$kiriman_list = [];
$stList = $conn->prepare("
    SELECT id, id_kelas, nama_kelas, nama_siswa, nis_nisn, jenis_rapor, payload_json, sent_by, created_at
    FROM tb_rapor_manual_walas
    WHERE id_guru_walas = ? AND is_active = 1
    ORDER BY created_at DESC
");
if ($stList) {
    $stList->bind_param('i', $id_guru);
    if ($stList->execute()) {
        $resL = $stList->get_result();
        while ($r = $resL->fetch_assoc()) $kiriman_list[] = $r;
    }
    $stList->close();
}

$selected_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$active_item = null;
if (!empty($kiriman_list)) {
    if ($selected_id > 0) {
        foreach ($kiriman_list as $it) {
            if ((int)$it['id'] === $selected_id) {
                $active_item = $it;
                break;
            }
        }
    }
    if (!$active_item) {
        $active_item = $kiriman_list[0];
        $selected_id = (int)$active_item['id'];
    }
}
$active_payload = $active_item ? json_decode($active_item['payload_json'], true) : null;

// Ambil daftar siswa pada kelas rapor manual aktif agar Walas bisa langsung klik nama siswa
$siswa_kelas_list = [];
$fase_kelas_aktif = 'E';
if ($active_item && (int)$active_item['id_kelas'] > 0) {
    $id_kls_aktif = (int)$active_item['id_kelas'];
    $nkUp = strtoupper(trim((string)($active_item['nama_kelas'] ?? '')));
    if (strpos($nkUp, 'XI') === 0 || strpos($nkUp, '11') === 0 || strpos($nkUp, '12') === 0) {
        $fase_kelas_aktif = 'F';
    }
    $has_nisn_col = false;
    if ($chkN = @$conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'nisn'")) {
        $has_nisn_col = ($chkN->num_rows > 0);
    }
    $sel_nisn = $has_nisn_col ? 's.nisn' : "'' AS nisn";
    $stSw = $conn->prepare("
        SELECT s.id_siswa, s.nis, $sel_nisn, s.nama_siswa,
               (SELECT d.nisn FROM dapodik_siswa d
                WHERE (s.nis IS NOT NULL AND s.nis != '' AND d.nipd = s.nis)
                   OR LOWER(TRIM(d.nama)) = LOWER(TRIM(s.nama_siswa))
                LIMIT 1) AS dapodik_nisn
        FROM tb_siswa s
        WHERE s.id_kelas = ?
        ORDER BY s.nama_siswa ASC
    ");
    if ($stSw) {
        $stSw->bind_param('i', $id_kls_aktif);
        if ($stSw->execute()) {
            $resSw = $stSw->get_result();
            while ($rsw = $resSw->fetch_assoc()) {
                $nisn_final = trim((string)($rsw['dapodik_nisn'] ?? ''));
                if ($nisn_final === '') $nisn_final = trim((string)($rsw['nisn'] ?? ''));
                $rsw['nisn_final'] = $nisn_final;
                $siswa_kelas_list[] = $rsw;
            }
        }
        $stSw->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rapor Manual dari Kurikulum — E-Poin SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        .rmw-hero {
            border-radius: 16px;
            padding: 18px 22px;
            color: #fff;
            background: linear-gradient(125deg, #043326 0%, #065f46 55%, #0d7a6c 100%);
            box-shadow: 0 10px 24px rgba(4, 51, 38, 0.16);
            margin-bottom: 16px;
        }
        .rm-sheet-wrap {
            max-width: 215mm;
            margin: 12px auto 30px auto;
            background: #ffffff;
            padding: 16mm 14mm;
            box-shadow: 0 8px 26px rgba(15, 23, 42, 0.10);
            border-radius: 8px;
            position: relative;
        }
        [contenteditable="true"] {
            outline: none;
            border-radius: 3px;
            transition: background-color 0.15s;
        }
        [contenteditable="true"]:hover { background-color: rgba(16, 185, 129, 0.08); }
        [contenteditable="true"]:focus { background-color: rgba(16, 185, 129, 0.14); box-shadow: inset 0 0 0 1px #10b981; }

        /* Gaya Resmi Cetak Rapor (identik dengan dashboard/rapor/cetak.php) */
        .rapor-sheet { font-family: 'Times New Roman', Times, serif; color: #000; position: relative; }
        .watermark-rapor { display: none; }
        .kop-rapor {
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            padding-bottom: 6px; margin-bottom: 10px; border-bottom: 3px solid #000; position: relative;
        }
        .kop-rapor::after { content: ''; position: absolute; left: 0; right: 0; bottom: -5px; border-bottom: 1px solid #000; }
        .kop-rapor-spacer { width: 82px; flex-shrink: 0; }
        .kop-rapor-logo { width: 82px; height: 82px; object-fit: contain; flex-shrink: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .kop-rapor-text { flex: 1; text-align: center; line-height: 1.25; }
        .kop-rapor-sekolah { font-size: 16pt; font-weight: bold; letter-spacing: 0.4px; text-transform: uppercase; }
        .kop-rapor-judul { font-size: 16pt; font-weight: bold; letter-spacing: 0.8px; margin-top: 1px; }
        .kop-rapor-ta { font-size: 13pt; margin-top: 1px; }

        table.info { width: 100%; border-collapse: collapse; margin: 0 auto 8px auto; font-size: 13px; }
        table.info td { padding: 2px 4px; vertical-align: top; }
        table.info td.kiri { width: 92px; }
        table.info td.kolom { width: 12px; text-align: center; }
        table.info td.kanan { width: 102px; }
        table.info td.isi { width: 34%; }

        table.rapor-table { width: 100%; border-collapse: collapse; font-size: 11.5px; }
        table.rapor-table th, table.rapor-table td { border: 1px solid #000; padding: 4px 6px; vertical-align: top; }
        table.rapor-table th { font-weight: bold; text-align: center; }
        table.rapor-table td.no { width: 4%; text-align: center; }
        table.rapor-table td.mapelcol { width: 22%; text-align: left; }
        table.rapor-table td.nilai { width: 8%; text-align: center; }
        table.rapor-table td.capaian { width: 66%; text-align: justify; }
        .group-baris td { font-weight: bold; padding: 3px 7px; font-size: 12px; background: #f8f9fa; }

        .seksi-h2 { font-size: 14px; font-weight: bold; text-align: center; margin: 14px 0 6px 0; }
        table.ekskul { width: 100%; border-collapse: collapse; font-size: 11.5px; }
        table.ekskul th, table.ekskul td { border: 1px solid #000; padding: 4px 6px; vertical-align: top; text-align: left; }
        table.ekskul td.no { width: 4%; text-align: center; }

        .catatan { margin-top: 16px; font-size: 13px; width: 100%; border-collapse: collapse; }
        .catatan td { padding: 2px 4px; vertical-align: top; }
        .label-catatan { font-weight: bold; border-bottom: 1px solid #000; padding-bottom: 1px; }
        .kotak-catatan { border: 1px solid #000; min-height: 68px; padding: 6px 8px; }

        .ttd { margin-top: 26px; font-size: 13px; page-break-inside: avoid; break-inside: avoid; }
        .ttd .kolom { display: table; width: 100%; table-layout: fixed; }
        .ttd .kolom .isi-ttd { display: table-cell; width: 50%; text-align: center; vertical-align: top; padding: 0 12px; }
        .ttd .kolom .isi-ttd .atas { text-align: center; margin-bottom: 4px; }
        .ttd .kolom .isi-ttd .jabatan { text-align: center; font-weight: bold; }
        .ttd .kolom .isi-ttd .nama { margin-top: 72px; font-weight: bold; text-decoration: underline; white-space: nowrap; }
        .ttd .kolom .isi-ttd .nip { margin-top: 2px; white-space: nowrap; }
        .ttd .ttd-kepsek-row { margin-top: 24px; text-align: center; page-break-inside: avoid; break-inside: avoid; }
        .ttd .ttd-kepsek-row .atas { margin-bottom: 4px; }
        .ttd .ttd-kepsek-row .jabatan { font-weight: bold; }
        .ttd .ttd-kepsek-row .nama { margin-top: 72px; font-weight: bold; text-decoration: underline; white-space: nowrap; }
        .ttd .ttd-kepsek-row .nip { margin-top: 2px; white-space: nowrap; }

        @page { size: A4 portrait; margin: 12mm 12mm 14mm 12mm; }
        @media print {
            body { background: #fff !important; }
            .no-print, .navbar-fb, .sidebar, .sidebar-overlay { display: none !important; }
            .container-fb { display: block !important; padding: 0 !important; margin: 0 !important; }
            .rm-sheet-wrap { max-width: none; margin: 0; padding: 0; box-shadow: none; border-radius: 0; }
            [contenteditable="true"] { background: transparent !important; box-shadow: none !important; }
            .group-baris td { background: transparent !important; }
            .page-break-print { page-break-before: always; break-before: page; }
            .watermark-rapor {
                display: block; position: fixed; top: 50%; left: 50%;
                transform: translate(-50%, -50%); width: 115mm; opacity: 0.08; z-index: 0; pointer-events: none;
            }
            .rapor-sheet > * { position: relative; z-index: 1; }
        }
    </style>
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb d-flex align-items-center justify-content-between no-print">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-file-signature me-2"></i>
                <?= htmlspecialchars($nama_walas_nav) ?>
                <span class="badge bg-warning text-dark ms-2">Rapor Manual</span>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <div class="sidebar-overlay no-print" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar no-print" id="sidebar">
            <?php include __DIR__ . '/_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1" style="min-width: 0;">
            <div class="rmw-hero d-flex flex-wrap justify-content-between align-items-center gap-3 no-print">
                <div>
                    <div class="small text-white-50 fw-semibold mb-1">
                        <i class="fas fa-clock text-warning me-1"></i>MENU SEMENTARA DARI KURIKULUM
                    </div>
                    <h4 class="fw-bold mb-1">Rapor Manual / Perbaikan Cetak</h4>
                    <p class="mb-0 small text-white-50">
                        Rapor manual ini dikirim oleh Bidang Kurikulum untuk keperluan perbaikan cetakan. Anda dapat menyesuaikan teks langsung di layar lalu klik <strong>Cetak / PDF</strong>.
                    </p>
                </div>
                <?php if ($active_item): ?>
                    <button type="button" class="btn btn-warning text-dark fw-bold rounded-pill px-4" onclick="window.print()">
                        <i class="fas fa-print me-1"></i>Cetak / Simpan PDF
                    </button>
                <?php endif; ?>
            </div>

            <?php if (empty($kiriman_list)): ?>
                <div class="card border-0 shadow-sm rounded-4 p-5 text-center no-print">
                    <i class="fas fa-inbox fa-3x text-muted mb-3 opacity-50"></i>
                    <h5 class="fw-bold text-dark">Tidak Ada Rapor Manual Aktif</h5>
                    <p class="text-muted small mb-0">Belum ada rapor manual yang dikirim Kurikulum atau seluruh kiriman sementara sudah direset.</p>
                </div>
            <?php else: ?>
                <?php if (count($kiriman_list) > 1): ?>
                <div class="card border-0 shadow-sm rounded-4 p-3 mb-3 no-print">
                    <div class="small fw-bold text-muted mb-2">Pilih Rapor Manual yang Dikirim Kurikulum (<?= count($kiriman_list) ?>):</div>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($kiriman_list as $it): ?>
                            <a href="?id=<?= (int)$it['id'] ?>" class="btn btn-sm rounded-pill <?= ((int)$it['id'] === $selected_id) ? 'btn-success fw-bold' : 'btn-outline-success' ?>">
                                <i class="fas fa-file-alt me-1"></i><?= htmlspecialchars($it['nama_siswa']) ?>
                                <span class="opacity-75 small ms-1">(<?= date('d/m H:i', strtotime($it['created_at'])) ?>)</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (!empty($siswa_kelas_list)): ?>
                <div class="card border-0 shadow-sm rounded-4 p-3 mb-3 no-print">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="small fw-bold text-success">
                            <i class="fas fa-user-graduate me-1"></i>Klik Nama Siswa Kelas <?= htmlspecialchars($active_item['nama_kelas']) ?> (<?= count($siswa_kelas_list) ?> siswa) untuk Mengisi Identitas Otomatis:
                        </div>
                        <input type="text" id="rmwCariSiswa" class="form-control form-control-sm" style="max-width:220px;" placeholder="Cari nama siswa...">
                    </div>
                    <div class="d-flex flex-wrap gap-1" id="rmwDaftarSiswaChips" style="max-height:155px;overflow-y:auto;">
                        <?php foreach ($siswa_kelas_list as $swi => $sw): ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 rmw-siswa-chip"
                                data-nama="<?= htmlspecialchars($sw['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>"
                                data-nis="<?= htmlspecialchars($sw['nis'] ?: '-', ENT_QUOTES, 'UTF-8') ?>"
                                data-nisn="<?= htmlspecialchars($sw['nisn_final'] ?: '-', ENT_QUOTES, 'UTF-8') ?>"
                                data-kelas="<?= htmlspecialchars($active_item['nama_kelas'], ENT_QUOTES, 'UTF-8') ?>"
                                data-fase="<?= htmlspecialchars($fase_kelas_aktif, ENT_QUOTES, 'UTF-8') ?>"
                                onclick="pilihSiswaRaporManual(this)">
                                <?= ($swi + 1) ?>. <?= htmlspecialchars($sw['nama_siswa']) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php
                $f = is_array($active_payload['fields'] ?? null) ? $active_payload['fields'] : [];
                $is_tengah = (($active_payload['jenis'] ?? 'akhir') === 'tengah');
                $umum_rows = is_array($active_payload['umum'] ?? null) ? $active_payload['umum'] : [];
                $jur_rows  = is_array($active_payload['jurusan'] ?? null) ? $active_payload['jurusan'] : [];
                $pil_rows  = is_array($active_payload['pilihan'] ?? null) ? $active_payload['pilihan'] : [];
                $koku_rows = is_array($active_payload['koku'] ?? null) ? $active_payload['koku'] : [];
                $eks_rows  = is_array($active_payload['ekskul'] ?? null) ? $active_payload['ekskul'] : [];
                ?>
                <div class="rm-sheet-wrap">
                    <img class="watermark-rapor" src="../assets/logosmknrapor.jpg" alt="" aria-hidden="true">
                    <div class="rapor-sheet">
                        <div class="kop-rapor">
                            <div class="kop-rapor-spacer" aria-hidden="true"></div>
                            <div class="kop-rapor-text">
                                <div class="kop-rapor-sekolah" contenteditable="true"><?= htmlspecialchars($f['kop_sekolah'] ?? 'SMK NEGERI 1 CIKAMPEK') ?></div>
                                <div class="kop-rapor-judul" contenteditable="true"><?= htmlspecialchars($f['kop_judul'] ?? ($is_tengah ? 'RAPOR TENGAH SEMESTER' : 'LAPORAN HASIL BELAJAR')) ?></div>
                                <div class="kop-rapor-ta">Tahun Pelajaran <span contenteditable="true"><?= htmlspecialchars($f['kop_tahun'] ?? '') ?></span></div>
                            </div>
                            <img class="kop-rapor-logo" src="../assets/logo.png" alt="Logo SMKN 1 Cikampek" onerror="this.style.display='none'">
                        </div>

                        <table class="info">
                            <tr>
                                <td class="kiri">Nama Murid</td><td class="kolom">:</td>
                                <td class="isi"><div contenteditable="true" id="rmwNamaSiswa"><?= htmlspecialchars($f['nama_siswa'] ?? '') ?></div></td>
                                <td class="kanan">Sekolah</td><td class="kolom">:</td>
                                <td class="isi"><div contenteditable="true"><?= htmlspecialchars($f['nama_sekolah'] ?? 'SMK NEGERI 1 CIKAMPEK') ?></div></td>
                            </tr>
                            <tr>
                                <td class="kiri">NIS/NISN</td><td class="kolom">:</td>
                                <td class="isi"><div contenteditable="true" id="rmwNisNisn"><?= htmlspecialchars($f['nis_nisn'] ?? '') ?></div></td>
                                <td class="kanan">Semester</td><td class="kolom">:</td>
                                <td class="isi"><div contenteditable="true"><?= htmlspecialchars($f['semester'] ?? '') ?></div></td>
                            </tr>
                            <tr>
                                <td class="kiri">Kelas</td><td class="kolom">:</td>
                                <td class="isi"><div contenteditable="true" id="rmwKelas"><?= htmlspecialchars($f['kelas'] ?? $active_item['nama_kelas']) ?></div></td>
                                <td class="kanan">Tahun Ajaran</td><td class="kolom">:</td>
                                <td class="isi"><div contenteditable="true"><?= htmlspecialchars($f['tahun_ajaran'] ?? '') ?></div></td>
                            </tr>
                            <tr>
                                <td class="kiri">Fase</td><td class="kolom">:</td>
                                <td class="isi"><div contenteditable="true" id="rmwFase"><?= htmlspecialchars($f['fase'] ?? $fase_kelas_aktif) ?></div></td>
                                <td class="kanan">Alamat</td><td class="kolom">:</td>
                                <td class="isi"><div contenteditable="true"><?= htmlspecialchars($f['alamat_sekolah'] ?? '') ?></div></td>
                            </tr>
                        </table>

                        <table class="rapor-table">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Mata Pelajaran</th>
                                    <th>Nilai Akhir</th>
                                    <th>Capaian Kompetensi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $no_m = 1;
                                $groups = [
                                    'Mata Pelajaran Umum' => $umum_rows,
                                    'Mata Pelajaran Jurusan' => $jur_rows,
                                    'Mata Pelajaran Pilihan' => $pil_rows,
                                ];
                                foreach ($groups as $gLabel => $gRows):
                                    if (empty($gRows)) continue;
                                ?>
                                <tr class="group-baris"><td colspan="4"><?= htmlspecialchars($gLabel) ?></td></tr>
                                <?php foreach ($gRows as $mr): ?>
                                <tr>
                                    <td class="no"><?= $no_m++ ?></td>
                                    <td class="mapelcol" contenteditable="true"><?= htmlspecialchars($mr['n'] ?? '') ?></td>
                                    <td class="nilai" contenteditable="true"><?= htmlspecialchars($mr['v'] ?? '') ?></td>
                                    <td class="capaian" contenteditable="true"><?= nl2br(htmlspecialchars($mr['c'] ?? '')) ?></td>
                                </tr>
                                <?php endforeach; endforeach; ?>
                            </tbody>
                        </table>

                        <div class="seksi-h2">Kokurikuler</div>
                        <table class="ekskul">
                            <thead>
                                <tr>
                                    <th style="width:4%; text-align:center;">No</th>
                                    <th style="width:27%; text-align:left;">Nama Kegiatan</th>
                                    <th style="width:69%; text-align:left;">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($koku_rows)): foreach ($koku_rows as $ki => $kr): ?>
                                <tr>
                                    <td class="no"><?= $ki + 1 ?></td>
                                    <td contenteditable="true"><?= htmlspecialchars($kr['k'] ?? '') ?></td>
                                    <td contenteditable="true"><?= nl2br(htmlspecialchars($kr['d'] ?? '')) ?></td>
                                </tr>
                                <?php endforeach; else: ?>
                                <tr><td class="no">1</td><td contenteditable="true">&nbsp;</td><td contenteditable="true">&nbsp;</td></tr>
                                <tr><td class="no">2</td><td contenteditable="true">&nbsp;</td><td contenteditable="true">&nbsp;</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>

                        <div class="seksi-h2">Keorganisasian dan Ekstrakurikuler</div>
                        <table class="ekskul">
                            <thead>
                                <tr>
                                    <th style="width:4%; text-align:center;">No</th>
                                    <th style="width:27%; text-align:left;">Keorganisasian / Ekstrakurikuler</th>
                                    <th style="width:15%; text-align:center;">Nilai</th>
                                    <th style="width:54%; text-align:left;">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($eks_rows)): foreach ($eks_rows as $ei => $er): ?>
                                <tr>
                                    <td class="no"><?= $ei + 1 ?></td>
                                    <td contenteditable="true"><?= htmlspecialchars($er['n'] ?? '') ?></td>
                                    <td style="text-align:center;" contenteditable="true"><?= htmlspecialchars($er['v'] ?? '') ?></td>
                                    <td contenteditable="true"><?= nl2br(htmlspecialchars($er['d'] ?? '')) ?></td>
                                </tr>
                                <?php endforeach; else: ?>
                                <tr><td class="no">1</td><td contenteditable="true">&nbsp;</td><td contenteditable="true">&nbsp;</td><td contenteditable="true">&nbsp;</td></tr>
                                <tr><td class="no">2</td><td contenteditable="true">&nbsp;</td><td contenteditable="true">&nbsp;</td><td contenteditable="true">&nbsp;</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>

                        <div class="page-break-print"></div>

                        <table class="catatan">
                            <tr>
                                <td style="width:100%;">
                                    <div class="label-catatan">Ketidakhadiran</div>
                                    <table style="margin-top:6px;">
                                        <tr><td style="width:130px">&nbsp;&nbsp;Sakit</td><td style="width:16px;text-align:center">:</td><td>&nbsp;&nbsp;<span contenteditable="true"><?= htmlspecialchars($f['absen_sakit'] ?? '0') ?></span> &nbsp; hari</td></tr>
                                        <tr><td>&nbsp;&nbsp;Izin</td><td style="text-align:center">:</td><td>&nbsp;&nbsp;<span contenteditable="true"><?= htmlspecialchars($f['absen_izin'] ?? '0') ?></span> &nbsp; hari</td></tr>
                                        <tr><td>&nbsp;&nbsp;Tanpa Keterangan</td><td style="text-align:center">:</td><td>&nbsp;&nbsp;<span contenteditable="true"><?= htmlspecialchars($f['absen_alfa'] ?? '0') ?></span> &nbsp; hari</td></tr>
                                    </table>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding-top:16px;width:100%;">
                                    <div class="label-catatan">Catatan Wali Kelas</div>
                                    <div class="kotak-catatan" contenteditable="true" style="margin-top:6px;min-height:80px;"><?= nl2br(htmlspecialchars($f['catatan_walas'] ?? '')) ?></div>
                                </td>
                            </tr>
                            <tr>
                                <td style="width:100%;padding-top:16px;">
                                    <div class="label-catatan">Keterangan Kenaikan Kelas</div>
                                    <div class="kotak-catatan" contenteditable="true" style="margin-top:6px;min-height:60px;"><?= nl2br(htmlspecialchars($f['keterangan_naik'] ?? '')) ?></div>
                                </td>
                            </tr>
                            <tr>
                                <td style="width:100%;padding-top:16px;">
                                    <div class="label-catatan">Tanggapan Orang Tua/Wali Murid</div>
                                    <div class="kotak-catatan" contenteditable="true" style="margin-top:6px;min-height:76px;"><?= nl2br(htmlspecialchars($f['tanggapan_ortu'] ?? '')) ?></div>
                                </td>
                            </tr>
                        </table>

                        <div class="ttd">
                            <div class="kolom">
                                <?php if (!$is_tengah): ?>
                                <div class="isi-ttd">
                                    <div class="atas">Mengetahui,</div>
                                    <div class="jabatan">Orang Tua Murid</div>
                                    <div class="nama" contenteditable="true"><?= htmlspecialchars($f['ttd_ortu'] ?? '                        ') ?></div>
                                </div>
                                <?php endif; ?>
                                <div class="isi-ttd" <?= $is_tengah ? 'style="width:100%;"' : '' ?>>
                                    <div class="atas" contenteditable="true"><?= htmlspecialchars($f['ttd_tanggal'] ?? '') ?></div>
                                    <div class="jabatan">Wali Kelas</div>
                                    <div class="nama" contenteditable="true"><?= htmlspecialchars($f['walas_nama'] ?? $nama_walas_nav) ?></div>
                                    <div class="nip" contenteditable="true"><?= htmlspecialchars($f['walas_nip'] ?? '') ?></div>
                                </div>
                            </div>
                            <?php if (!$is_tengah): ?>
                            <div class="ttd-kepsek-row">
                                <div class="atas">Mengetahui,</div>
                                <div class="jabatan" contenteditable="true"><?= htmlspecialchars($f['jabatan_kepala'] ?? 'Kepala SMK Negeri 1 Cikampek') ?></div>
                                <div class="nama" contenteditable="true"><?= htmlspecialchars($f['nama_kepala'] ?? '') ?></div>
                                <div class="nip" contenteditable="true"><?= htmlspecialchars($f['nip_kepala'] ?? '') ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function pilihSiswaRaporManual(btn) {
            const namaEl  = document.getElementById('rmwNamaSiswa');
            const nisEl   = document.getElementById('rmwNisNisn');
            const kelasEl = document.getElementById('rmwKelas');
            const faseEl  = document.getElementById('rmwFase');

            if (namaEl)  namaEl.textContent  = btn.dataset.nama || '';
            if (nisEl)   nisEl.textContent   = (btn.dataset.nis || '-') + ' / ' + (btn.dataset.nisn || '-');
            if (kelasEl) kelasEl.textContent = btn.dataset.kelas || '';
            if (faseEl)  faseEl.textContent  = btn.dataset.fase || '';

            document.querySelectorAll('.rmw-siswa-chip').forEach(el => {
                el.classList.remove('btn-success', 'text-white', 'fw-bold');
                el.classList.add('btn-outline-secondary');
            });
            btn.classList.remove('btn-outline-secondary');
            btn.classList.add('btn-success', 'text-white', 'fw-bold');
        }

        const cariSwInput = document.getElementById('rmwCariSiswa');
        if (cariSwInput) {
            cariSwInput.addEventListener('input', function () {
                const q = this.value.toLowerCase().trim();
                document.querySelectorAll('.rmw-siswa-chip').forEach(btn => {
                    btn.style.display = (!q || btn.textContent.toLowerCase().includes(q)) ? '' : 'none';
                });
            });
        }
    </script>
</body>
</html>

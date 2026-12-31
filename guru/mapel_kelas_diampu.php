<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true)) {
    header('Location: ../login.php');
    exit;
}

$id_guru = isset($_SESSION['id_guru']) ? (int)$_SESSION['id_guru'] : 0;
if ($id_guru <= 0) {
    header('Location: index.php');
    exit;
}

if (file_exists('../config/app_config.php')) {
    include '../config/app_config.php';
}

$currentPage = basename($_SERVER['SCRIPT_NAME']);

// Ambil identitas guru
$guru = ['nama_guru' => $_SESSION['nama_user'] ?? 'Guru', 'nip' => ''];
$stmtGuru = $conn->prepare("SELECT nama_guru, nip FROM guru WHERE id_guru = ? LIMIT 1");
if ($stmtGuru) {
    $stmtGuru->bind_param('i', $id_guru);
    if ($stmtGuru->execute()) {
        if ($r = $stmtGuru->get_result()->fetch_assoc()) {
            $guru = $r;
        }
    }
    $stmtGuru->close();
}

// Ambil daftar mapping Guru - Kelas - Mapel dari tabel guru_mapel_kelas (pages/data_pelajaran.php)
$mapping_list = [];
$mapel_unik   = [];
$kelas_unik   = [];
$query_error  = '';

$stmt = @$conn->prepare("
    SELECT gm.id, gm.id_mapel, m.nama_mapel, gm.id_kelas, k.nama_kelas,
           (SELECT COUNT(*) FROM tb_siswa s WHERE s.id_kelas = gm.id_kelas) AS jumlah_siswa
    FROM guru_mapel_kelas gm
    JOIN mapel m ON gm.id_mapel = m.id_mapel
    JOIN tb_kelas k ON gm.id_kelas = k.id_kelas
    WHERE gm.id_guru = ?
    ORDER BY m.nama_mapel ASC, k.nama_kelas ASC
");

if (!$stmt) {
    $query_error = 'Tabel mapping mapel dan kelas belum tersedia atau gagal dimuat.';
    error_log('Prepare mapel_kelas_diampu gagal: ' . $conn->error);
} else {
    $stmt->bind_param('i', $id_guru);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $mapping_list[] = $row;
            $mapel_unik[(int)$row['id_mapel']] = $row['nama_mapel'];
            $kelas_unik[(int)$row['id_kelas']] = $row['nama_kelas'];
        }
    } else {
        $query_error = 'Gagal memuat data mapping mapel dan kelas.';
        error_log('Execute mapel_kelas_diampu gagal: ' . $stmt->error);
    }
    $stmt->close();
}

// Cek status pengiriman nilai (per mapel & kelas, beserta semester yang sudah terisi)
$status_kirim_map = [];
$sudah_kirim_count = 0;
$belum_kirim_count = 0;

if (!empty($mapping_list)) {
    $mapel_ids_in = implode(',', array_map('intval', array_keys($mapel_unik)));
    $kelas_ids_in = implode(',', array_map('intval', array_keys($kelas_unik)));

    // 1. Cek nilai spesifik milik guru ini di tb_nilai_guru_mapel (jika tabel tersedia)
    $has_ngm_table = false;
    if ($chkNgm = @$conn->query("SHOW TABLES LIKE 'tb_nilai_guru_mapel'")) {
        $has_ngm_table = ($chkNgm->num_rows > 0);
    }
    if ($has_ngm_table && $mapel_ids_in !== '' && $kelas_ids_in !== '') {
        $stNgm = @$conn->prepare("
            SELECT ngm.id_pelajaran AS id_mapel, s.id_kelas, ngm.semester,
                   COUNT(DISTINCT ngm.id_siswa) AS jml_terisi
            FROM tb_nilai_guru_mapel ngm
            INNER JOIN tb_siswa s ON s.id_siswa = ngm.id_siswa
            WHERE ngm.id_guru = ? AND ngm.nilai > 0
              AND ngm.id_pelajaran IN ($mapel_ids_in)
              AND s.id_kelas IN ($kelas_ids_in)
            GROUP BY ngm.id_pelajaran, s.id_kelas, ngm.semester
            ORDER BY ngm.semester ASC
        ");
        if ($stNgm) {
            $stNgm->bind_param('i', $id_guru);
            if ($stNgm->execute()) {
                $resNgm = $stNgm->get_result();
                while ($r = $resNgm->fetch_assoc()) {
                    $key = (int)$r['id_mapel'] . '_' . (int)$r['id_kelas'];
                    $sem = (int)$r['semester'];
                    if ($sem > 0) {
                        $status_kirim_map[$key][$sem] = [
                            'terisi' => (int)$r['jml_terisi'],
                            'sumber' => 'guru',
                        ];
                    }
                }
            }
            $stNgm->close();
        }
    }

    // 2. Fallback / gabungkan data dari tb_leger_nilai (untuk nilai yang sudah masuk leger)
    $leger_mapel_col = '';
    if ($chkLn = @$conn->query("SHOW COLUMNS FROM tb_leger_nilai")) {
        $lnCols = [];
        while ($c = $chkLn->fetch_assoc()) $lnCols[$c['Field']] = true;
        if (isset($lnCols['id_pelajaran'])) {
            $leger_mapel_col = 'id_pelajaran';
        } elseif (isset($lnCols['id_mapel'])) {
            $leger_mapel_col = 'id_mapel';
        }
    }
    if ($leger_mapel_col !== '' && $mapel_ids_in !== '' && $kelas_ids_in !== '') {
        $sqlLn = "
            SELECT ln.$leger_mapel_col AS id_mapel, s.id_kelas, ln.semester,
                   COUNT(DISTINCT ln.id_siswa) AS jml_terisi
            FROM tb_leger_nilai ln
            INNER JOIN tb_siswa s ON s.id_siswa = ln.id_siswa
            WHERE ln.nilai > 0
              AND ln.$leger_mapel_col IN ($mapel_ids_in)
              AND s.id_kelas IN ($kelas_ids_in)
            GROUP BY ln.$leger_mapel_col, s.id_kelas, ln.semester
            ORDER BY ln.semester ASC
        ";
        if ($resLn = @$conn->query($sqlLn)) {
            while ($r = $resLn->fetch_assoc()) {
                $key = (int)$r['id_mapel'] . '_' . (int)$r['id_kelas'];
                $sem = (int)$r['semester'];
                if ($sem > 0 && !isset($status_kirim_map[$key][$sem])) {
                    $status_kirim_map[$key][$sem] = [
                        'terisi' => (int)$r['jml_terisi'],
                        'sumber' => 'leger',
                    ];
                }
            }
        }
    }

    // Hitung ringkasan sudah kirim vs belum kirim
    foreach ($mapping_list as $item) {
        $key = (int)$item['id_mapel'] . '_' . (int)$item['id_kelas'];
        if (!empty($status_kirim_map[$key])) {
            ksort($status_kirim_map[$key]);
            $sudah_kirim_count++;
        } else {
            $belum_kirim_count++;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mapel &amp; Kelas Diampu - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        body { background: #f3f6fb; color: #172033; }
        .ampu-hero {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 22px 24px;
            margin-bottom: 18px;
            border-radius: 16px;
            background: linear-gradient(115deg, #123f91, #165dff 70%, #4785ff);
            color: #fff;
            box-shadow: 0 10px 24px rgba(22, 93, 255, .16);
        }
        .ampu-hero h1 { margin: 0 0 4px; font-size: clamp(1.25rem, 2vw, 1.6rem); font-weight: 700; }
        .ampu-hero p { margin: 0; color: rgba(255,255,255,.85); font-size: 0.9rem; }
        .ampu-stat {
            padding: 16px 20px;
            border: 1px solid #e6ecf5;
            border-radius: 14px;
            background: #fff;
        }
        /* Mobile Card View untuk Daftar Mapel & Kelas Diampu */
        .ampu-mobile-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 14px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
        }
        .ampu-mc-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid #f1f5f9;
        }
        .ampu-mc-title {
            font-weight: 750;
            font-size: 0.96rem;
            color: #0f172a;
            line-height: 1.3;
        }
        .ampu-mc-progress {
            background: #f8fafc;
            border: 1px solid #e6ecf5;
            border-radius: 12px;
            padding: 10px 12px;
            margin: 10px 0 12px;
        }
        @media (max-width: 767.98px) {
            .ampu-hero { padding: 18px; }
            #cariAmpu { max-width: 100% !important; width: 100%; }
        }
    </style>
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-chalkboard-teacher me-2"></i>
                <?= htmlspecialchars($guru['nama_guru'] ?? 'Guru') ?>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../logout.php" class="nav-icon" title="Logout" aria-label="Keluar"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1" style="min-width: 0;">
            <div class="ampu-hero">
                <div>
                    <h1><i class="fas fa-chalkboard-teacher me-2"></i>Mapel &amp; Kelas Diampu</h1>
                    <p>Daftar mata pelajaran dan kelas yang Anda ampu berdasarkan mapping pengampu (<?= htmlspecialchars($guru['nama_guru'] ?? '-') ?>)</p>
                </div>
                <div class="d-none d-sm-flex align-items-center justify-content-center rounded-4" style="width:52px;height:52px;background:rgba(255,255,255,.16);font-size:1.4rem;">
                    <i class="fas fa-table"></i>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-6 col-lg-3">
                    <div class="ampu-stat">
                        <div class="text-muted small">Jumlah Mata Pelajaran</div>
                        <div class="fs-3 fw-bold text-primary"><?= count($mapel_unik) ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="ampu-stat">
                        <div class="text-muted small">Jumlah Kelas Diampu</div>
                        <div class="fs-3 fw-bold text-dark"><?= count($kelas_unik) ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="ampu-stat">
                        <div class="text-muted small">Sudah Kirim Nilai</div>
                        <div class="fs-3 fw-bold text-success"><?= $sudah_kirim_count ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="ampu-stat">
                        <div class="text-muted small">Belum Kirim Nilai</div>
                        <div class="fs-3 fw-bold text-warning"><?= $belum_kirim_count ?></div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2 rounded-top-4">
                    <h5 class="mb-0 fw-semibold">
                        <i class="fas fa-list-ul text-primary me-2"></i>Daftar Mata Pelajaran &amp; Kelas
                    </h5>
                    <input type="text" id="cariAmpu" class="form-control form-control-sm" style="max-width: 260px;" placeholder="Cari mapel atau kelas...">
                </div>
                <div class="card-body p-0">
                    <?php if ($query_error !== ''): ?>
                        <div class="alert alert-warning m-3 mb-3"><?= htmlspecialchars($query_error) ?></div>
                    <?php elseif (empty($mapping_list)): ?>
                        <div class="text-center text-muted py-5">
                            <i class="fas fa-inbox fa-2x mb-2 opacity-50"></i>
                            <p class="mb-0">Belum ada data mapping mata pelajaran dan kelas untuk akun Anda.</p>
                            <small>Silakan hubungi admin kurikulum untuk pengaturan mapping di menu Data Pelajaran.</small>
                        </div>
                    <?php else: ?>
                        <!-- Tampilan PC / Desktop: Tabel -->
                        <div class="table-responsive d-none d-md-block">
                            <table class="table table-hover align-middle mb-0" id="tabelAmpu">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 60px;" class="text-center">No</th>
                                        <th>Mata Pelajaran</th>
                                        <th>Kelas</th>
                                        <th style="width: 120px;" class="text-center">Jumlah Siswa</th>
                                        <th style="min-width: 240px;">Status Pengiriman Nilai</th>
                                        <th style="min-width: 145px;" class="text-center text-nowrap">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($mapping_list as $idx => $item):
                                        $k_status = (int)$item['id_mapel'] . '_' . (int)$item['id_kelas'];
                                        $sem_terkirim = $status_kirim_map[$k_status] ?? [];
                                        $jml_siswa_kls = (int)$item['jumlah_siswa'];
                                    ?>
                                    <tr>
                                        <td class="text-center text-muted"><?= $idx + 1 ?></td>
                                        <td class="fw-semibold"><?= htmlspecialchars($item['nama_mapel']) ?></td>
                                        <td>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
                                                <?= htmlspecialchars($item['nama_kelas']) ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-light text-dark border"><?= $jml_siswa_kls ?> siswa</span>
                                        </td>
                                        <td>
                                            <?php if (!empty($sem_terkirim)): ?>
                                                <div class="d-flex flex-column gap-2 py-1" style="min-width: 210px;">
                                                    <?php foreach ($sem_terkirim as $sem_num => $st_info):
                                                        $terisi = (int)$st_info['terisi'];
                                                        $pct = ($jml_siswa_kls > 0) ? min(100, (int)round(($terisi / $jml_siswa_kls) * 100)) : 0;
                                                        if ($pct >= 100) {
                                                            $bar_cls = 'bg-success';
                                                            $txt_cls = 'text-success';
                                                        } elseif ($pct >= 50) {
                                                            $bar_cls = 'bg-primary';
                                                            $txt_cls = 'text-primary';
                                                        } else {
                                                            $bar_cls = 'bg-warning';
                                                            $txt_cls = 'text-warning-emphasis';
                                                        }
                                                    ?>
                                                    <div>
                                                        <div class="d-flex justify-content-between align-items-center small mb-1">
                                                            <span class="fw-semibold text-dark">
                                                                <i class="fas fa-check-circle <?= $txt_cls ?> me-1"></i>Semester <?= $sem_num ?>
                                                            </span>
                                                            <span class="fw-bold <?= $txt_cls ?> text-nowrap">
                                                                <?= $pct ?>% <span class="text-muted fw-normal">(<?= $terisi ?>/<?= $jml_siswa_kls ?>)</span>
                                                            </span>
                                                        </div>
                                                        <div class="progress rounded-pill" style="height: 7px; background-color: #e9eef5;">
                                                            <div class="progress-bar <?= $bar_cls ?> rounded-pill" role="progressbar" style="width: <?= $pct ?>%;" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                                        </div>
                                                    </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <div class="py-1" style="min-width: 210px;">
                                                    <div class="d-flex justify-content-between align-items-center small mb-1">
                                                        <span class="text-warning-emphasis fw-semibold">
                                                            <i class="fas fa-clock me-1"></i>Belum Kirim
                                                        </span>
                                                        <span class="fw-bold text-muted text-nowrap">0% <span class="fw-normal">(0/<?= $jml_siswa_kls ?>)</span></span>
                                                    </div>
                                                    <div class="progress rounded-pill" style="height: 7px; background-color: #e9eef5;">
                                                        <div class="progress-bar bg-secondary rounded-pill" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <a href="input_nilai_mapel.php?kelas=<?= (int)$item['id_kelas'] ?>&amp;mapel=<?= (int)$item['id_mapel'] ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 text-nowrap d-inline-flex align-items-center gap-1">
                                                <i class="fas fa-pen"></i><span>Input Nilai</span>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Tampilan HP / Mobile: Card per Mapel & Kelas -->
                        <div class="d-md-none p-3" id="ampuMobileCards">
                            <div class="d-flex flex-column gap-3">
                                <?php foreach ($mapping_list as $idx => $item):
                                    $k_status = (int)$item['id_mapel'] . '_' . (int)$item['id_kelas'];
                                    $sem_terkirim = $status_kirim_map[$k_status] ?? [];
                                    $jml_siswa_kls = (int)$item['jumlah_siswa'];
                                    $has_kirim = !empty($sem_terkirim);
                                ?>
                                <div class="ampu-mobile-card" style="border-top: 3px solid <?= $has_kirim ? '#16a34a' : '#f59e0b' ?>;">
                                    <div class="ampu-mc-header">
                                        <div class="flex-grow-1 min-w-0">
                                            <div class="ampu-mc-title"><?= htmlspecialchars($item['nama_mapel']) ?></div>
                                            <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                    <i class="fas fa-door-open me-1"></i><?= htmlspecialchars($item['nama_kelas']) ?>
                                                </span>
                                                <span class="badge bg-light text-dark border">
                                                    <i class="fas fa-users me-1 text-muted"></i><?= $jml_siswa_kls ?> siswa
                                                </span>
                                            </div>
                                        </div>
                                        <?php if ($has_kirim): ?>
                                            <span class="badge rounded-pill text-bg-success flex-shrink-0"><i class="fas fa-check me-1"></i>Terkirim</span>
                                        <?php else: ?>
                                            <span class="badge rounded-pill text-bg-warning text-dark flex-shrink-0"><i class="fas fa-clock me-1"></i>Belum</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="ampu-mc-progress">
                                        <?php if ($has_kirim): ?>
                                            <div class="d-flex flex-column gap-2">
                                                <?php foreach ($sem_terkirim as $sem_num => $st_info):
                                                    $terisi = (int)$st_info['terisi'];
                                                    $pct = ($jml_siswa_kls > 0) ? min(100, (int)round(($terisi / $jml_siswa_kls) * 100)) : 0;
                                                    if ($pct >= 100) {
                                                        $bar_cls = 'bg-success';
                                                        $txt_cls = 'text-success';
                                                    } elseif ($pct >= 50) {
                                                        $bar_cls = 'bg-primary';
                                                        $txt_cls = 'text-primary';
                                                    } else {
                                                        $bar_cls = 'bg-warning';
                                                        $txt_cls = 'text-warning-emphasis';
                                                    }
                                                ?>
                                                <div>
                                                    <div class="d-flex justify-content-between align-items-center small mb-1">
                                                        <span class="fw-semibold text-dark">
                                                            <i class="fas fa-check-circle <?= $txt_cls ?> me-1"></i>Semester <?= $sem_num ?>
                                                        </span>
                                                        <span class="fw-bold <?= $txt_cls ?> text-nowrap">
                                                            <?= $pct ?>% <span class="text-muted fw-normal">(<?= $terisi ?>/<?= $jml_siswa_kls ?>)</span>
                                                        </span>
                                                    </div>
                                                    <div class="progress rounded-pill" style="height: 7px; background-color: #e2e8f0;">
                                                        <div class="progress-bar <?= $bar_cls ?> rounded-pill" role="progressbar" style="width: <?= $pct ?>%;" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                                    </div>
                                                </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="d-flex justify-content-between align-items-center small mb-1">
                                                <span class="text-warning-emphasis fw-semibold">
                                                    <i class="fas fa-clock me-1"></i>Belum Kirim Nilai
                                                </span>
                                                <span class="fw-bold text-muted">0% <span class="fw-normal">(0/<?= $jml_siswa_kls ?>)</span></span>
                                            </div>
                                            <div class="progress rounded-pill" style="height: 7px; background-color: #e2e8f0;">
                                                <div class="progress-bar bg-secondary rounded-pill" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <a href="input_nilai_mapel.php?kelas=<?= (int)$item['id_kelas'] ?>&amp;mapel=<?= (int)$item['id_mapel'] ?>" class="btn btn-sm btn-primary w-100 rounded-pill fw-semibold">
                                        <i class="fas fa-pen me-1"></i>Input Nilai
                                    </a>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div id="ampuFilterKosong" class="d-none p-4 text-center text-muted small">
                            Tidak ada mata pelajaran atau kelas yang cocok dengan pencarian.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        window.toggleSidebar = function () {
            const sb = document.getElementById('sidebar');
            const ov = document.getElementById('sidebarOverlay');
            if (sb) sb.classList.toggle('active');
            if (ov) ov.classList.toggle('active');
        };
        window.closeSidebar = function () {
            const sb = document.getElementById('sidebar');
            const ov = document.getElementById('sidebarOverlay');
            if (sb) sb.classList.remove('active');
            if (ov) ov.classList.remove('active');
        };

        const cariInput = document.getElementById('cariAmpu');
        if (cariInput) {
            cariInput.addEventListener('input', function () {
                const q = this.value.toLowerCase().trim();
                let visibleCount = 0;
                const rows = document.querySelectorAll('#tabelAmpu tbody tr');
                const cards = document.querySelectorAll('#ampuMobileCards .ampu-mobile-card');
                rows.forEach(function (tr) {
                    const ok = !q || tr.textContent.toLowerCase().includes(q);
                    tr.style.display = ok ? '' : 'none';
                    if (ok) visibleCount++;
                });
                cards.forEach(function (card) {
                    const ok = !q || card.textContent.toLowerCase().includes(q);
                    card.style.display = ok ? '' : 'none';
                });
                const emptyEl = document.getElementById('ampuFilterKosong');
                if (emptyEl) emptyEl.classList.toggle('d-none', visibleCount > 0);
            });
        }
    </script>
</body>
</html>

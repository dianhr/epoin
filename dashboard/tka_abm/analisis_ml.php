<?php
/**
 * Dashboard Analisis Machine Learning (K-Means Clustering & Pemetaan Perkembangan Siswa)
 * untuk Hasil TKA (Kelas XII) & ABM (Kelas XI).
 * Tersedia untuk: BP/BK, Kurikulum, Kesiswaan, & Admin.
 * Kompatibel penuh dengan PHP 7.4 & PHP 8.1+.
 */
session_start();
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/tka_abm_db.php';
require_once __DIR__ . '/../../includes/tka_abm_ml_helper.php';

tka_abm_ensure_tables($conn);

$access = tka_abm_get_user_access($conn);
if (!$access['can_analytics']) {
    header('Location: ../../login.php');
    exit;
}

$namaUser = trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? $access['role_label']));
$tab = isset($_GET['tab']) ? strtolower(trim((string)$_GET['tab'])) : 'tka';
if (!in_array($tab, ['tka', 'abm'], true)) $tab = 'tka';

$filterKelas   = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;
$filterJurusan = trim((string)($_GET['jurusan'] ?? ''));

// Ambil daftar jurusan & kelas untuk filter
$daftarJurusan = [];
if ($rj = @$conn->query("SELECT nama_jurusan FROM jurusan ORDER BY nama_jurusan ASC")) {
    while ($row = $rj->fetch_assoc()) {
        if (!empty($row['nama_jurusan'])) $daftarJurusan[] = (string)$row['nama_jurusan'];
    }
}
$daftarKelas = [];
if ($rk = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
    while ($row = $rk->fetch_assoc()) {
        $tk = tka_abm_detect_tingkat((string)$row['nama_kelas']);
        if (($tab === 'tka' && $tk === 'XII') || ($tab === 'abm' && $tk === 'XI')) {
            $daftarKelas[] = $row;
        }
    }
}

// Jalankan mesin ML
$tkaMl = ($tab === 'tka') ? tka_ml_analyze($conn, $filterKelas, $filterJurusan) : ['total' => 0];
$abmMl = ($tab === 'abm') ? abm_ml_analyze($conn, $filterKelas, $filterJurusan) : ['total' => 0];

// Hitung ringkasan jumlah data tersimpan di kedua tabel untuk badge tab
$cntTkaDb = 0;
if ($r1 = @$conn->query("SELECT COUNT(*) AS c FROM tb_nilai_tka")) {
    $cntTkaDb = (int)($r1->fetch_assoc()['c'] ?? 0);
}
$cntAbmDb = 0;
if ($r2 = @$conn->query("SELECT COUNT(*) AS c FROM tb_nilai_abm")) {
    $cntAbmDb = (int)($r2->fetch_assoc()['c'] ?? 0);
}

// Tentukan perspektif rekomendasi default sesuai role aktif
$roleFocus = 'kurikulum';
if ($access['role_label'] === 'BP / BK') $roleFocus = 'bk';
elseif ($access['role_label'] === 'Kesiswaan') $roleFocus = 'kesiswaan';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analisis ML TKA &amp; ABM — SMKN 1 Cikampek</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, sans-serif;
            background: #f3f6f4;
            color: #0f172a;
        }
        .pw-ribbon {
            height: 4px;
            background: linear-gradient(90deg, #065f46 0%, #10b981 35%, #f59e0b 70%, #0284c7 100%);
        }
        .ml-hero {
            background: linear-gradient(125deg, #042f2e 0%, #065f46 50%, #1e3a8a 100%);
            color: #fff;
            border-radius: 18px;
            padding: 22px 26px;
            box-shadow: 0 12px 28px rgba(6, 78, 59, 0.18);
        }
        .ml-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
            overflow: hidden;
        }
        .cluster-tile {
            border-radius: 14px;
            padding: 15px 16px;
            height: 100%;
            border: 1px solid #e2e8f0;
            background: #fff;
        }
        .nav-pills .nav-link.active { background: #065f46; color: #fff; font-weight: 700; }
        .nav-pills .nav-link { color: #334155; font-weight: 600; border-radius: 999px; padding: 8px 18px; }
    </style>
</head>
<body>
<div class="pw-ribbon"></div>

<div class="container-fluid py-4 px-3 px-md-4" style="max-width: 1440px;">
    <!-- Hero -->
    <div class="ml-hero mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="small fw-bold text-warning text-uppercase mb-1" style="letter-spacing:0.06em;">
                    <i class="bi bi-cpu-fill me-1"></i> Machine Learning Analytics &bull; K-Means++ Clustering &amp; Korelasi
                </div>
                <h1 class="h4 fw-bold mb-1">Analisis &amp; Pemetaan Perkembangan Siswa (TKA &amp; ABM)</h1>
                <p class="mb-0 small opacity-75">
                    Bahan masukan, pemetaan kecenderungan bakat-akademik, dan evaluasi terintegrasi untuk <strong>BP/BK</strong>, <strong>Kurikulum</strong>, dan <strong>Kesiswaan</strong>.
                </p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($access['can_manage']): ?>
                <a href="index.php?tab=<?= htmlspecialchars($tab) ?>" class="btn btn-sm btn-outline-light rounded-pill px-3">
                    <i class="bi bi-cloud-upload-fill me-1"></i>Kelola Data TKA/ABM
                </a>
                <?php endif; ?>
                <a href="<?= htmlspecialchars($access['back_url']) ?>" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3">
                    <i class="bi bi-arrow-left-circle-fill me-1"></i>Kembali ke Dashboard <?= htmlspecialchars($access['role_label']) ?>
                </a>
            </div>
        </div>
    </div>

    <!-- Tab + Filter -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <ul class="nav nav-pills gap-2">
            <li class="nav-item">
                <a class="nav-link <?= $tab === 'tka' ? 'active' : '' ?>" href="?tab=tka">
                    <i class="bi bi-mortarboard-fill me-1"></i>Analisis ML TKA (Kelas XII)
                    <span class="badge bg-light text-dark ms-1"><?= $cntTkaDb ?></span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $tab === 'abm' ? 'active' : '' ?>" href="?tab=abm">
                    <i class="bi bi-compass-fill me-1"></i>Analisis ML ABM (Kelas XI)
                    <span class="badge bg-light text-dark ms-1"><?= $cntAbmDb ?></span>
                </a>
            </li>
        </ul>

        <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
            <select name="jurusan" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                <option value="">Semua Jurusan</option>
                <?php foreach ($daftarJurusan as $j): ?>
                    <option value="<?= htmlspecialchars($j) ?>" <?= $filterJurusan === $j ? 'selected' : '' ?>><?= htmlspecialchars($j) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="kelas" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                <option value="0">Semua Kelas <?= $tab === 'tka' ? 'XII' : 'XI' ?></option>
                <?php foreach ($daftarKelas as $kl): ?>
                    <option value="<?= (int)$kl['id_kelas'] ?>" <?= $filterKelas === (int)$kl['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($filterKelas > 0 || $filterJurusan !== ''): ?>
                <a href="?tab=<?= htmlspecialchars($tab) ?>" class="btn btn-sm btn-outline-secondary rounded-pill">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($tab === 'tka'): ?>
        <?php if ($tkaMl['total'] === 0): ?>
            <div class="ml-card p-5 text-center text-muted">
                <i class="bi bi-cpu fs-1 d-block mb-2 opacity-50"></i>
                <h5 class="fw-bold text-dark">Belum Ada Data Nilai TKA untuk Dianalisis</h5>
                <p class="small mb-3">Silakan impor file PDF DKHTKA kolektif terlebih dahulu melalui menu Kelola Data TKA/ABM.</p>
                <?php if ($access['can_manage']): ?>
                    <a href="index.php?tab=tka" class="btn btn-success rounded-pill px-4"><i class="bi bi-upload me-1"></i>Impor PDF DKHTKA</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <!-- 4 Klaster K-Means TKA -->
            <div class="row g-3 mb-4">
                <?php foreach ($tkaMl['clusters'] as $cl): ?>
                <div class="col-md-6 col-xl-3">
                    <div class="cluster-tile" style="border-top: 4px solid <?= $cl['color'] ?>;">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="badge rounded-pill" style="background:<?= $cl['bg'] ?>; color:<?= $cl['color'] ?>;"><?= htmlspecialchars($cl['short']) ?></span>
                            <span class="small fw-bold text-muted"><?= $cl['pct'] ?>%</span>
                        </div>
                        <div class="fw-bold text-dark small mb-1"><?= htmlspecialchars($cl['name']) ?></div>
                        <div class="fs-3 fw-bold" style="color:<?= $cl['color'] ?>;"><?= $cl['count'] ?> <span class="fs-6 text-muted fw-normal">siswa</span></div>
                        <div class="small text-muted mt-1" style="font-size:0.75rem;">
                            Centroid: BI <?= round($cl['centroid'][0]) ?> &bull; ING <?= round($cl['centroid'][1]) ?> &bull; MAT <?= round($cl['centroid'][2]) ?> &bull; P1 <?= round($cl['centroid'][3]) ?> &bull; P2 <?= round($cl['centroid'][4]) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Rekomendasi Evaluasi untuk BP/BK, Kurikulum, Kesiswaan -->
            <div class="row g-3 mb-4">
                <?php
                $roleCards = [
                    'bk'        => ['title' => 'Evaluasi & Rekomendasi BP / BK',   'icon' => 'bi-heart-pulse-fill', 'color' => '#0b6e63'],
                    'kurikulum' => ['title' => 'Evaluasi & Rekomendasi Kurikulum', 'icon' => 'bi-book-half',        'color' => '#7c3aed'],
                    'kesiswaan' => ['title' => 'Evaluasi & Rekomendasi Kesiswaan', 'icon' => 'bi-people-fill',      'color' => '#2563eb'],
                ];
                foreach ($roleCards as $rk => $rc):
                    $isHighlight = ($roleFocus === $rk);
                ?>
                <div class="col-lg-4">
                    <div class="ml-card h-100 p-3 p-md-4" style="<?= $isHighlight ? ('border:2px solid ' . $rc['color'] . ';') : '' ?>">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h6 class="fw-bold mb-0 d-flex align-items-center gap-2" style="color:<?= $rc['color'] ?>;">
                                <i class="bi <?= $rc['icon'] ?>"></i> <?= $rc['title'] ?>
                            </h6>
                            <?php if ($isHighlight): ?>
                                <span class="badge bg-success-subtle text-success rounded-pill" style="font-size:0.68rem;">Bidang Anda</span>
                            <?php endif; ?>
                        </div>
                        <ul class="small text-secondary mb-0 ps-3" style="line-height:1.55;">
                            <?php foreach (($tkaMl['insights'][$rk] ?? []) as $ins): ?>
                                <li class="mb-1"><?= $ins ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Charts Row -->
            <div class="row g-3 mb-4">
                <div class="col-lg-4">
                    <div class="ml-card p-3 h-100">
                        <h6 class="fw-bold mb-2"><i class="bi bi-pie-chart-fill text-success me-1"></i>Distribusi Klaster ML (K-Means)</h6>
                        <div style="height:260px;"><canvas id="chartTkaCluster"></canvas></div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="ml-card p-3 h-100">
                        <h6 class="fw-bold mb-2"><i class="bi bi-radar text-primary me-1"></i>Profil Rata-Rata 5 Mapel TKA</h6>
                        <div style="height:260px;"><canvas id="chartTkaRadar"></canvas></div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="ml-card p-3 h-100">
                        <h6 class="fw-bold mb-2"><i class="bi bi-bar-chart-fill text-warning me-1"></i>Rata-Rata TKA per Jurusan</h6>
                        <div style="height:260px;"><canvas id="chartTkaJurusan"></canvas></div>
                    </div>
                </div>
            </div>

            <!-- Tabel Pemetaan Siswa TKA -->
            <div class="ml-card">
                <div class="p-3 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="fw-bold text-dark"><i class="bi bi-table text-success me-1"></i> Pemetaan Klaster ML &amp; Rekomendasi per Siswa (<?= $tkaMl['total'] ?> Siswa)</div>
                    <div class="d-flex flex-wrap gap-2">
                        <select id="mlFilterCluster" class="form-select form-select-sm" style="width:auto;" onchange="filterMlTable()">
                            <option value="">Semua Klaster</option>
                            <?php foreach ($tkaMl['clusters'] as $cl): ?>
                                <option value="<?= (int)$cl['rank'] ?>"><?= htmlspecialchars($cl['short']) ?> (<?= $cl['count'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <input type="search" id="mlFilterSearch" class="form-control form-control-sm" style="width:220px;" placeholder="Cari nama / kelas / mapel..." oninput="filterMlTable()">
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tabelMl">
                        <thead class="table-light small text-uppercase text-muted">
                            <tr>
                                <th>Siswa &amp; Kelas</th>
                                <th class="text-center">Rata-Rata</th>
                                <th>Klaster ML</th>
                                <th>Kekuatan Utama</th>
                                <th>Area Penguatan</th>
                                <th>Rekomendasi Tindak Lanjut</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tkaMl['items'] as $it): ?>
                            <tr data-cluster="<?= (int)$it['cluster_rank'] ?>">
                                <td>
                                    <div class="fw-bold small text-dark"><?= htmlspecialchars($it['nama']) ?></div>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= htmlspecialchars($it['kelas']) ?> &bull; <?= htmlspecialchars($it['jurusan']) ?></div>
                                </td>
                                <td class="text-center fw-bold"><?= number_format($it['avg'], 1) ?></td>
                                <td><span class="badge text-bg-<?= htmlspecialchars($it['cluster_badge']) ?> rounded-pill"><?= htmlspecialchars($it['cluster_short']) ?></span></td>
                                <td class="small text-success fw-semibold"><?= htmlspecialchars($it['strongest']) ?></td>
                                <td class="small text-danger fw-semibold"><?= htmlspecialchars($it['weakest']) ?></td>
                                <td class="small text-secondary" style="max-width:300px;"><?= htmlspecialchars($it['rec_bk']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <!-- TAB ABM (KELAS XI) -->
        <!-- Panel Ekstraksi Skor 7 Dimensi ABM (jika belum lengkap) -->
        <div class="ml-card p-3 p-md-4 mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h6 class="fw-bold mb-1"><i class="bi bi-magic text-primary me-1"></i>Ekstrak Skor 7 Dimensi ABM untuk Analisis ML</h6>
                    <p class="small text-muted mb-0">
                        Tersimpan <strong><?= $cntAbmDb ?></strong> profil skor ABM. Untuk data PDF ABM yang diunggah sebelumnya, pilih <strong>file .ZIP asli ABM kelas XI</strong> di bawah agar browser membaca 7 skor dimensinya secara instan (tanpa mengunggah ulang file PDF).
                    </p>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <input type="file" id="abmMlZipInput" class="form-control form-control-sm" style="width:260px;" accept=".zip,.pdf" multiple>
                    <button type="button" id="btnExtractAbmMl" class="btn btn-sm btn-primary fw-bold rounded-pill px-3" onclick="extractAbmScoresForMl()">
                        <i class="bi bi-cpu-fill me-1"></i>Ekstrak Skor ABM
                    </button>
                </div>
            </div>
            <div id="abmMlExtractStatus" class="d-none mt-2"></div>
        </div>

        <?php if ($abmMl['total'] === 0): ?>
            <div class="ml-card p-5 text-center text-muted">
                <i class="bi bi-compass fs-1 d-block mb-2 opacity-50"></i>
                <h5 class="fw-bold text-dark">Belum Ada Skor 7 Dimensi ABM untuk Dianalisis</h5>
                <p class="small mb-0">Pilih file <strong>.ZIP asli ABM</strong> pada panel di atas lalu klik <strong>Ekstrak Skor ABM</strong> (proses cepat di browser, otomatis mengisi data ML Kelas XI).</p>
            </div>
        <?php else: ?>
            <!-- 4 Klaster K-Means ABM -->
            <div class="row g-3 mb-4">
                <?php foreach ($abmMl['clusters'] as $cl): ?>
                <div class="col-md-6 col-xl-3">
                    <div class="cluster-tile" style="border-top: 4px solid <?= $cl['color'] ?>;">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="badge rounded-pill" style="background:<?= $cl['bg'] ?>; color:<?= $cl['color'] ?>;"><?= htmlspecialchars($cl['short']) ?></span>
                            <span class="small fw-bold text-muted"><?= $cl['pct'] ?>%</span>
                        </div>
                        <div class="fw-bold text-dark small mb-1"><?= htmlspecialchars($cl['name']) ?></div>
                        <div class="fs-3 fw-bold" style="color:<?= $cl['color'] ?>;"><?= $cl['count'] ?> <span class="fs-6 text-muted fw-normal">siswa</span></div>
                        <div class="small text-muted mt-1" style="font-size:0.74rem;">Rata-rata 7 Dimensi: <strong><?= $cl['mean'] ?></strong></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Rekomendasi Evaluasi ABM untuk BP/BK, Kurikulum, Kesiswaan -->
            <div class="row g-3 mb-4">
                <?php
                $roleCards = [
                    'bk'        => ['title' => 'Masukan & Konseling BP / BK',   'icon' => 'bi-heart-pulse-fill', 'color' => '#0b6e63'],
                    'kurikulum' => ['title' => 'Evaluasi PBM Kurikulum',        'icon' => 'bi-book-half',        'color' => '#7c3aed'],
                    'kesiswaan' => ['title' => 'Pemetaan Bakat & Ekskul',       'icon' => 'bi-people-fill',      'color' => '#2563eb'],
                ];
                foreach ($roleCards as $rk => $rc):
                    $isHighlight = ($roleFocus === $rk);
                ?>
                <div class="col-lg-4">
                    <div class="ml-card h-100 p-3 p-md-4" style="<?= $isHighlight ? ('border:2px solid ' . $rc['color'] . ';') : '' ?>">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h6 class="fw-bold mb-0 d-flex align-items-center gap-2" style="color:<?= $rc['color'] ?>;">
                                <i class="bi <?= $rc['icon'] ?>"></i> <?= $rc['title'] ?>
                            </h6>
                            <?php if ($isHighlight): ?>
                                <span class="badge bg-success-subtle text-success rounded-pill" style="font-size:0.68rem;">Bidang Anda</span>
                            <?php endif; ?>
                        </div>
                        <ul class="small text-secondary mb-0 ps-3" style="line-height:1.55;">
                            <?php foreach (($abmMl['insights'][$rk] ?? []) as $ins): ?>
                                <li class="mb-1"><?= $ins ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Charts Row ABM -->
            <div class="row g-3 mb-4">
                <div class="col-lg-4">
                    <div class="ml-card p-3 h-100">
                        <h6 class="fw-bold mb-2"><i class="bi bi-pie-chart-fill text-primary me-1"></i>Klaster Profil Bakat (K-Means)</h6>
                        <div style="height:260px;"><canvas id="chartAbmCluster"></canvas></div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="ml-card p-3 h-100">
                        <h6 class="fw-bold mb-2"><i class="bi bi-radar text-success me-1"></i>Profil Rata-Rata 7 Dimensi ABM</h6>
                        <div style="height:260px;"><canvas id="chartAbmRadar"></canvas></div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="ml-card p-3 h-100">
                        <h6 class="fw-bold mb-2"><i class="bi bi-bar-chart-fill text-warning me-1"></i>Sebaran Bakat Dominan Siswa</h6>
                        <div style="height:260px;"><canvas id="chartAbmTopBakat"></canvas></div>
                    </div>
                </div>
            </div>

            <!-- Tabel Pemetaan Siswa ABM -->
            <div class="ml-card">
                <div class="p-3 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="fw-bold text-dark"><i class="bi bi-table text-primary me-1"></i> Pemetaan Bakat ML &amp; Rekomendasi per Siswa (<?= $abmMl['total'] ?> Siswa)</div>
                    <div class="d-flex flex-wrap gap-2">
                        <select id="mlFilterCluster" class="form-select form-select-sm" style="width:auto;" onchange="filterMlTable()">
                            <option value="">Semua Klaster</option>
                            <?php foreach ($abmMl['clusters'] as $cl): ?>
                                <option value="<?= (int)$cl['rank'] ?>"><?= htmlspecialchars($cl['short']) ?> (<?= $cl['count'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <input type="search" id="mlFilterSearch" class="form-control form-control-sm" style="width:220px;" placeholder="Cari nama / kelas / bakat..." oninput="filterMlTable()">
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tabelMl">
                        <thead class="table-light small text-uppercase text-muted">
                            <tr>
                                <th>Siswa &amp; Kelas</th>
                                <th class="text-center">Rata-Rata</th>
                                <th>Klaster Bakat ML</th>
                                <th>2 Bakat Terkuat</th>
                                <th>Selaras Jurusan</th>
                                <th>Rekomendasi Pengembangan / Ekskul</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($abmMl['items'] as $it): ?>
                            <tr data-cluster="<?= (int)$it['cluster_rank'] ?>">
                                <td>
                                    <div class="fw-bold small text-dark"><?= htmlspecialchars($it['nama']) ?></div>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= htmlspecialchars($it['kelas']) ?> &bull; <?= htmlspecialchars($it['jurusan']) ?></div>
                                </td>
                                <td class="text-center fw-bold"><?= number_format($it['avg'], 1) ?></td>
                                <td><span class="badge text-bg-<?= htmlspecialchars($it['cluster_badge']) ?> rounded-pill"><?= htmlspecialchars($it['cluster_short']) ?></span></td>
                                <td class="small fw-semibold text-primary"><?= htmlspecialchars($it['top_bakat']) ?></td>
                                <td>
                                    <span class="badge <?= $it['fit_jurusan'] === 'Selaras' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?> rounded-pill">
                                        <?= htmlspecialchars($it['fit_jurusan']) ?>
                                    </span>
                                </td>
                                <td class="small text-secondary"><?= htmlspecialchars($it['ekskul_rec']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<?php if ($tab === 'abm'): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
if (window.pdfjsLib) {
    window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
}
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="../../assets/js/abm-zip-uploader.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/abm-zip-uploader.js') ?: time() ?>"></script>
<?php endif; ?>
<script>
function filterMlTable() {
    var cl = (document.getElementById('mlFilterCluster') ? document.getElementById('mlFilterCluster').value : '').trim();
    var q  = (document.getElementById('mlFilterSearch') ? document.getElementById('mlFilterSearch').value : '').trim().toLowerCase();
    var tbl = document.getElementById('tabelMl');
    if (!tbl) return;
    tbl.querySelectorAll('tbody tr').forEach(function (tr) {
        var okC = !cl || tr.dataset.cluster === cl;
        var okQ = !q || tr.textContent.toLowerCase().indexOf(q) !== -1;
        tr.classList.toggle('d-none', !(okC && okQ));
    });
}

<?php if ($tab === 'tka' && $tkaMl['total'] > 0): ?>
(function () {
    var clusters = <?= json_encode(array_values($tkaMl['clusters'])) ?>;
    var mapelAvg = <?= json_encode($tkaMl['mapel_avg']) ?>;
    var jurAvg   = <?= json_encode($tkaMl['jurusan_avg']) ?>;

    new Chart(document.getElementById('chartTkaCluster'), {
        type: 'doughnut',
        data: {
            labels: clusters.map(function (c) { return c.short + ' (' + c.count + ')'; }),
            datasets: [{ data: clusters.map(function (c) { return c.count; }), backgroundColor: clusters.map(function (c) { return c.color; }) }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });

    new Chart(document.getElementById('chartTkaRadar'), {
        type: 'radar',
        data: {
            labels: mapelAvg.map(function (m) { return m.label; }),
            datasets: [{
                label: 'Rata-Rata Skor TKA',
                data: mapelAvg.map(function (m) { return m.avg; }),
                backgroundColor: 'rgba(15, 118, 110, 0.2)',
                borderColor: '#0f766e',
                pointBackgroundColor: '#0f766e'
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, scales: { r: { beginAtZero: true, max: 800 } }, plugins: { legend: { display: false } } }
    });

    new Chart(document.getElementById('chartTkaJurusan'), {
        type: 'bar',
        data: {
            labels: jurAvg.map(function (j) { return j.jurusan; }),
            datasets: [{ label: 'Rata-Rata TKA', data: jurAvg.map(function (j) { return j.avg; }), backgroundColor: '#059669', borderRadius: 6 }]
        },
        options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
    });
})();
<?php elseif ($tab === 'abm' && $abmMl['total'] > 0): ?>
(function () {
    var clusters = <?= json_encode(array_values($abmMl['clusters'])) ?>;
    var dimAvg   = <?= json_encode($abmMl['dim_avg']) ?>;
    var topBakat = <?= json_encode($abmMl['top_bakat']) ?>;

    new Chart(document.getElementById('chartAbmCluster'), {
        type: 'doughnut',
        data: {
            labels: clusters.map(function (c) { return c.short + ' (' + c.count + ')'; }),
            datasets: [{ data: clusters.map(function (c) { return c.count; }), backgroundColor: clusters.map(function (c) { return c.color; }) }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });

    new Chart(document.getElementById('chartAbmRadar'), {
        type: 'radar',
        data: {
            labels: dimAvg.map(function (d) { return d.label; }),
            datasets: [{
                label: 'Rata-Rata 7 Dimensi ABM',
                data: dimAvg.map(function (d) { return d.avg; }),
                backgroundColor: 'rgba(37, 99, 235, 0.18)',
                borderColor: '#2563eb',
                pointBackgroundColor: '#2563eb'
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, scales: { r: { beginAtZero: true, max: 100 } }, plugins: { legend: { display: false } } }
    });

    new Chart(document.getElementById('chartAbmTopBakat'), {
        type: 'bar',
        data: {
            labels: Object.keys(topBakat),
            datasets: [{ label: 'Jumlah Siswa', data: Object.values(topBakat), backgroundColor: '#f59e0b', borderRadius: 6 }]
        },
        options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
    });
})();
<?php endif; ?>

<?php if ($tab === 'abm'): ?>
async function extractAbmScoresForMl() {
    var input = document.getElementById('abmMlZipInput');
    var btn   = document.getElementById('btnExtractAbmMl');
    var box   = document.getElementById('abmMlExtractStatus');
    if (!input || !input.files || !input.files.length) {
        alert('Pilih 1 atau beberapa file .ZIP asli ABM (atau file .PDF ABM) terlebih dahulu.');
        return;
    }
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Membaca...';
    box.className = 'alert alert-info small py-2 mb-0 mt-2';
    box.textContent = 'Menyiapkan ekstraksi 7 dimensi ABM...';

    try {
        var queue = [];
        var files = Array.from(input.files);
        for (var i = 0; i < files.length; i++) {
            var f = files[i];
            if (/\.pdf$/i.test(f.name)) {
                queue.push({ name: f.name, getBuf: (function (fl) { return function () { return fl.arrayBuffer(); }; })(f) });
            } else if (/\.zip$/i.test(f.name)) {
                var zip = await window.JSZip.loadAsync(f);
                zip.forEach(function (relPath, entry) {
                    if (entry.dir || relPath.indexOf('__MACOSX/') !== -1) return;
                    var base = relPath.split('/').pop() || '';
                    if (!base || base.charAt(0) === '.' || !/\.pdf$/i.test(base)) return;
                    queue.push({ name: base, getBuf: (function (en) { return function () { return en.async('arraybuffer'); }; })(entry) });
                });
            }
        }

        var extracted = [];
        for (var q = 0; q < queue.length; q++) {
            box.textContent = 'Membaca skor ABM (' + (q + 1) + '/' + queue.length + '): ' + queue[q].name;
            try {
                var buf = await queue[q].getBuf();
                var pdf = await window.pdfjsLib.getDocument({ data: buf }).promise;
                var p1 = await pdf.getPage(1);
                var tc = await p1.getTextContent();
                var txt = tc.items.map(function (it) { return it.str; }).join(' ');
                var sc = window.extractAbmScoresFromText ? window.extractAbmScoresFromText(txt) : null;
                if (sc) {
                    sc.orig_name = queue[q].name;
                    extracted.push(sc);
                }
            } catch (eOne) {}
        }

        if (!extracted.length) {
            box.className = 'alert alert-warning small py-2 mb-0 mt-2';
            box.textContent = 'Tidak ditemukan teks skor 7 dimensi ABM di file yang dipilih. Pastikan menggunakan file ZIP/PDF asli dari BP3 (bukan hasil scan gambar).';
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-cpu-fill me-1"></i>Ekstrak Skor ABM';
            return;
        }

        var saved = 0;
        for (var off = 0; off < extracted.length; off += 80) {
            var chunk = extracted.slice(off, off + 80);
            var resp = await fetch('../../ajax/abm_scores_import.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ rows: chunk })
            });
            var res = await resp.json();
            if (res && res.ok) saved += Number(res.saved || 0);
        }

        box.className = 'alert alert-success small py-2 mb-0 mt-2';
        box.innerHTML = '<strong>Selesai!</strong> Berhasil mengekstrak &amp; menyimpan <strong>' + saved + '</strong> profil skor 7 dimensi ABM. Memuat ulang analisis ML...';
        setTimeout(function () { window.location.reload(); }, 1000);
    } catch (err) {
        box.className = 'alert alert-danger small py-2 mb-0 mt-2';
        box.textContent = 'Error: ' + (err && err.message ? err.message : String(err));
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-cpu-fill me-1"></i>Ekstrak Skor ABM';
    }
}
<?php endif; ?>
</script>
</body>
</html>

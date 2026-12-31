<?php
session_start();
include '../config/koneksi.php';

// Include app config if it exists
if (file_exists('../config/app_config.php')) { include '../config/app_config.php'; }
// Izinkan akses jika level adalah 'guru' atau 'walas' (sesuai dengan pola di index.php)
if (!isset($_SESSION['level']) || ($_SESSION['level'] != 'guru' && $_SESSION['level'] != 'walas')) {
    header("Location: ../login.php");
    exit;
}

$currentPage = basename($_SERVER['SCRIPT_NAME']);
$id_guru = $_SESSION['id_guru'];

// Query untuk mengambil data guru dan verifikasi apakah dia walas (sesuai dengan index.php)
$query = "SELECT g.nama_guru, g.id_kelas, k.nama_kelas
          FROM guru g
          LEFT JOIN tb_kelas k ON k.id_kelas = g.id_kelas
          WHERE g.id_guru = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $id_guru);
$stmt->execute();
$result = $stmt->get_result();
$guru = $result->fetch_assoc();
$stmt->close();

// Verifikasi apakah guru ini benar-benar walas (memiliki id_kelas)
if (!$guru || empty($guru['id_kelas'])) {
    // Jika bukan walas, redirect ke index.php
    header("Location: index.php");
    exit;
} else {
    // Pastikan session level adalah walas
    $_SESSION['level'] = 'walas';
    $walas_data = $guru;
}

// Ambil tahun pelajaran aktif
$tahun_aktif_q = @$conn->query("SELECT tahun_ajaran AS tahun_pelajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
$tahun_aktif_row = ($tahun_aktif_q instanceof mysqli_result) ? $tahun_aktif_q->fetch_assoc() : null;
$active_tahun_pelajaran = !empty($tahun_aktif_row['tahun_pelajaran'])
    ? (string)$tahun_aktif_row['tahun_pelajaran']
    : (date('Y') . '/' . (date('Y') + 1));

$tahun_sekarang = (int)date('Y');
$tahun_options = [];
for ($i = $tahun_sekarang - 2; $i <= $tahun_sekarang + 1; $i++) {
    $tahun_options[] = $i . '/' . ($i + 1);
}
if (!in_array($active_tahun_pelajaran, $tahun_options, true)) {
    $tahun_options[] = $active_tahun_pelajaran;
}

// Default semester cerdas sesuai tingkat kelas walas (X=1/2, XI=3/4, XII=5/6)
$nama_kelas_u = strtoupper(trim((string)($walas_data['nama_kelas'] ?? '')));
$bulan_now = (int)date('n');
$is_genap_now = ($bulan_now >= 1 && $bulan_now <= 6);
$default_sem = $is_genap_now ? 2 : 1;
if (preg_match('/^(XII|12)\b/', $nama_kelas_u)) {
    $default_sem = $is_genap_now ? 6 : 5;
} elseif (preg_match('/^(XI|11)\b/', $nama_kelas_u)) {
    $default_sem = $is_genap_now ? 4 : 3;
}

$selected_tahun = isset($_GET['tahun_pelajaran']) && in_array($_GET['tahun_pelajaran'], $tahun_options, true)
    ? (string)$_GET['tahun_pelajaran']
    : $active_tahun_pelajaran;
$selected_semester = isset($_GET['semester']) && in_array((int)$_GET['semester'], [1, 2, 3, 4, 5, 6], true)
    ? (int)$_GET['semester']
    : $default_sem;

// Total siswa di kelas walas
$total_siswa_kelas = 0;
$stTotS = $conn->prepare("SELECT COUNT(*) AS total FROM tb_siswa WHERE id_kelas = ?");
if ($stTotS) {
    $stTotS->bind_param("i", $walas_data['id_kelas']);
    $stTotS->execute();
    $total_siswa_kelas = (int)($stTotS->get_result()->fetch_assoc()['total'] ?? 0);
    $stTotS->close();
}

// Cek progres pengiriman nilai per mata pelajaran di kelas ini dari tb_leger_nilai
$nilai_mapel_stats = [];
$stNil = @$conn->prepare("
    SELECT ln.id_pelajaran,
           COUNT(DISTINCT ln.id_siswa) AS jml_terisi,
           ROUND(AVG(ln.nilai), 1) AS rata_nilai
    FROM tb_leger_nilai ln
    INNER JOIN tb_siswa s ON s.id_siswa = ln.id_siswa
    WHERE s.id_kelas = ?
      AND ln.tahun_pelajaran = ?
      AND ln.semester = ?
      AND ln.nilai IS NOT NULL
      AND ln.nilai > 0
    GROUP BY ln.id_pelajaran
");
if ($stNil) {
    $stNil->bind_param("isi", $walas_data['id_kelas'], $selected_tahun, $selected_semester);
    if ($stNil->execute()) {
        $resNil = $stNil->get_result();
        while ($rn = $resNil->fetch_assoc()) {
            $nilai_mapel_stats[(int)$rn['id_pelajaran']] = [
                'jml_terisi' => (int)$rn['jml_terisi'],
                'rata_nilai' => $rn['rata_nilai'] !== null ? (float)$rn['rata_nilai'] : null,
            ];
        }
    }
    $stNil->close();
}

// Ambil semua mapping pengampu untuk kelas walas
$mapping_data = [];
$stat_kirim = ['total' => 0, 'lengkap' => 0, 'sebagian' => 0, 'belum' => 0];
$guru_belum_kirim = [];
if ($walas_data && isset($walas_data['id_kelas'])) {
    $stmt_mapping = $conn->prepare("SELECT gm.*, g.nama_guru, k.nama_kelas, m.nama_mapel 
                                   FROM guru_mapel_kelas gm
                                   JOIN guru g ON gm.id_guru = g.id_guru
                                   JOIN tb_kelas k ON gm.id_kelas = k.id_kelas
                                   JOIN mapel m ON gm.id_mapel = m.id_mapel
                                   WHERE gm.id_kelas = ?
                                   ORDER BY m.nama_mapel, g.nama_guru");
    if ($stmt_mapping) {
        $stmt_mapping->bind_param("i", $walas_data['id_kelas']);
        $stmt_mapping->execute();
        $result_mapping = $stmt_mapping->get_result();
        while ($row = $result_mapping->fetch_assoc()) {
            $mid = (int)$row['id_mapel'];
            $st_m = $nilai_mapel_stats[$mid] ?? ['jml_terisi' => 0, 'rata_nilai' => null];
            $row['jml_terisi'] = $st_m['jml_terisi'];
            $row['rata_nilai'] = $st_m['rata_nilai'];
            if ($st_m['jml_terisi'] <= 0) {
                $row['status_kirim'] = 'belum';
                $stat_kirim['belum']++;
                $guru_belum_kirim[] = $row['nama_guru'] . ' (' . $row['nama_mapel'] . ')';
            } elseif ($total_siswa_kelas > 0 && $st_m['jml_terisi'] >= $total_siswa_kelas) {
                $row['status_kirim'] = 'lengkap';
                $stat_kirim['lengkap']++;
            } else {
                $row['status_kirim'] = 'sebagian';
                $stat_kirim['sebagian']++;
            }
            $stat_kirim['total']++;
            $mapping_data[] = $row;
        }
        $stmt_mapping->close();
    } else {
        // Jika query mapping gagal, tampilkan error
        die("Error saat menyiapkan query mapping: " . $conn->error);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mapping Pengampu | E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        .mp-main {
            min-width: 0;
            width: 100%;
        }
        .mp-card {
            border: 1px solid #e6ecf5;
            border-radius: 14px;
            box-shadow: 0 6px 20px rgba(25, 45, 80, 0.05);
            overflow: hidden;
            margin-bottom: 20px;
        }
        .mp-card .card-header {
            background: #fff;
            border-bottom: 1px solid #edf1f7;
            padding: 16px 20px;
        }
        .mp-card .card-header h5 {
            margin: 0;
            font-weight: 700;
            color: #1d2b45;
        }
        .mp-table th {
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #5b6982;
            background: #f5f8fc;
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
                <i class="fas fa-graduation-cap me-2"></i>
                <?php echo htmlspecialchars($guru['nama_guru'] ?? 'Pengguna'); ?>
                <span class="welcome-role ms-2 badge bg-primary"><?= htmlspecialchars($walas_data['nama_kelas'] ?? 'Guru') ?></span>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../logout.php" class="nav-icon" title="Logout" aria-label="Keluar"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <main class="flex-grow-1 d-flex flex-column mp-main">
            <div class="d-flex justify-content-between flex-wrap align-items-center gap-2 pt-2 pb-2 mb-3 border-bottom">
                <div>
                    <h1 class="h3 mb-0 fw-bold">Mapping Pengampu &amp; Status Kirim Nilai</h1>
                    <small class="text-muted">Pantau guru pengampu yang sudah maupun belum mengirim nilai rapor untuk kelas <?= htmlspecialchars($walas_data['nama_kelas'] ?? '-') ?> (<?= $total_siswa_kelas ?> siswa).</small>
                </div>
                <form method="GET" class="d-flex flex-wrap align-items-center gap-2">
                    <select name="tahun_pelajaran" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                        <?php foreach ($tahun_options as $th): ?>
                            <option value="<?= htmlspecialchars($th) ?>" <?= $th === $selected_tahun ? 'selected' : '' ?>>TA <?= htmlspecialchars($th) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="semester" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                        <?php for ($s = 1; $s <= 6; $s++): ?>
                            <option value="<?= $s ?>" <?= $s === $selected_semester ? 'selected' : '' ?>>Semester <?= $s ?></option>
                        <?php endfor; ?>
                    </select>
                </form>
            </div>

            <!-- Ringkasan KPI Status Pengiriman Nilai -->
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3">
                    <div class="card mp-card mb-0 p-3 border-start border-4 border-primary">
                        <div class="small text-muted fw-semibold">Total Mapel Diampu</div>
                        <div class="fs-4 fw-bold text-primary"><?= $stat_kirim['total'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card mp-card mb-0 p-3 border-start border-4 border-success">
                        <div class="small text-muted fw-semibold">Sudah Kirim (Lengkap)</div>
                        <div class="fs-4 fw-bold text-success"><?= $stat_kirim['lengkap'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card mp-card mb-0 p-3 border-start border-4 border-warning">
                        <div class="small text-muted fw-semibold">Baru Sebagian</div>
                        <div class="fs-4 fw-bold text-warning"><?= $stat_kirim['sebagian'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card mp-card mb-0 p-3 border-start border-4 border-danger">
                        <div class="small text-muted fw-semibold">Belum Kirim Nilai</div>
                        <div class="fs-4 fw-bold text-danger"><?= $stat_kirim['belum'] ?></div>
                    </div>
                </div>
            </div>

            <?php if (!empty($guru_belum_kirim)): ?>
                <div class="alert alert-warning border-warning small py-2 px-3 mb-3">
                    <i class="fas fa-exclamation-triangle me-1"></i>
                    <strong>Belum kirim nilai (TA <?= htmlspecialchars($selected_tahun) ?>, Semester <?= $selected_semester ?>):</strong>
                    <?= htmlspecialchars(implode(', ', $guru_belum_kirim)) ?>
                </div>
            <?php elseif ($stat_kirim['total'] > 0): ?>
                <div class="alert alert-success border-success small py-2 px-3 mb-3">
                    <i class="fas fa-check-circle me-1"></i>
                    <strong>Seluruh guru pengampu di kelas <?= htmlspecialchars($walas_data['nama_kelas']) ?> sudah mengirimkan nilai</strong> untuk TA <?= htmlspecialchars($selected_tahun) ?> Semester <?= $selected_semester ?>.
                </div>
            <?php endif; ?>

            <div class="card mp-card">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h5><i class="fas fa-users me-2 text-primary"></i>Daftar Guru Pengampu Mata Pelajaran</h5>
                        <?php if ($walas_data && isset($walas_data['nama_kelas'])): ?>
                        <span class="badge bg-primary">Kelas: <?= htmlspecialchars($walas_data['nama_kelas']) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Filter status kirim nilai">
                        <button type="button" class="btn btn-outline-secondary active" onclick="filterStatusNilai('all', this)">Semua (<?= $stat_kirim['total'] ?>)</button>
                        <button type="button" class="btn btn-outline-success" onclick="filterStatusNilai('sudah', this)">Sudah Kirim (<?= $stat_kirim['lengkap'] + $stat_kirim['sebagian'] ?>)</button>
                        <button type="button" class="btn btn-outline-danger" onclick="filterStatusNilai('belum', this)">Belum Kirim (<?= $stat_kirim['belum'] ?>)</button>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (!$walas_data || !isset($walas_data['id_kelas'])): ?>
                        <div class="alert alert-danger mb-0" role="alert">
                            <i class="fas fa-exclamation-circle me-1"></i> Anda tidak terdaftar sebagai walas dari kelas manapun. Silakan hubungi admin untuk mendaftarkan Anda sebagai walas.
                        </div>
                    <?php elseif (empty($mapping_data)): ?>
                        <div class="alert alert-info mb-0" role="alert">
                            <i class="fas fa-info-circle me-1"></i> Belum ada data mapping pengampu untuk kelas ini. Silakan hubungi admin untuk menambahkan data.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped table-hover align-middle mb-0 mp-table" id="tabelMappingPengampu">
                                <thead>
                                    <tr>
                                        <th class="text-center" style="width:58px;">No</th>
                                        <th style="width:34%;">Mata Pelajaran</th>
                                        <th style="width:28%;">Guru Pengampu</th>
                                        <th style="width:20%;">Progres Nilai</th>
                                        <th class="text-center" style="width:18%;">Status Kirim</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $no = 1; foreach ($mapping_data as $map):
                                        $terisi = (int)$map['jml_terisi'];
                                        $pct = $total_siswa_kelas > 0 ? min(100, (int)round(($terisi / $total_siswa_kelas) * 100)) : ($terisi > 0 ? 100 : 0);
                                        $st_k = $map['status_kirim'];
                                        $bar_cls = $st_k === 'lengkap' ? 'bg-success' : ($st_k === 'sebagian' ? 'bg-warning' : 'bg-danger');
                                        $data_filter = ($st_k === 'belum') ? 'belum' : 'sudah';
                                    ?>
                                    <tr data-status-kirim="<?= $data_filter ?>">
                                        <td class="text-center fw-semibold"><?= $no++ ?></td>
                                        <td class="fw-semibold text-dark"><?= htmlspecialchars($map['nama_mapel']) ?></td>
                                        <td>
                                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle px-2 py-1 fw-semibold">
                                                <i class="fas fa-user-tie me-1"></i><?= htmlspecialchars($map['nama_guru']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex justify-content-between small mb-1">
                                                <span class="fw-semibold"><?= $terisi ?> / <?= $total_siswa_kelas ?> siswa</span>
                                                <span class="text-muted"><?= $pct ?>%</span>
                                            </div>
                                            <div class="progress" style="height:6px;">
                                                <div class="progress-bar <?= $bar_cls ?>" style="width:<?= $pct ?>%;"></div>
                                            </div>
                                            <?php if ($map['rata_nilai'] !== null): ?>
                                                <div class="small text-muted mt-1" style="font-size:0.75rem;">Rata-rata: <strong><?= htmlspecialchars((string)$map['rata_nilai']) ?></strong></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($st_k === 'lengkap'): ?>
                                                <span class="badge bg-success px-3 py-2"><i class="fas fa-check-circle me-1"></i>Sudah Kirim</span>
                                            <?php elseif ($st_k === 'sebagian'): ?>
                                                <span class="badge bg-warning text-dark px-3 py-2"><i class="fas fa-clock me-1"></i>Sebagian</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger px-3 py-2"><i class="fas fa-times-circle me-1"></i>Belum Kirim</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Sidebar toggle functions same as index.php
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            sidebar.classList.toggle('active');
            overlay.classList.toggle('active');
        }
        
        function closeSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
        }

        function filterStatusNilai(mode, btn) {
            if (btn && btn.parentElement) {
                btn.parentElement.querySelectorAll('button').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
            }
            document.querySelectorAll('#tabelMappingPengampu tbody tr[data-status-kirim]').forEach(tr => {
                const show = (mode === 'all') || (tr.dataset.statusKirim === mode);
                tr.classList.toggle('d-none', !show);
            });
        }
    </script>
</body>
</html>
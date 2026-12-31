<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'])) {
    header("Location: ../login.php");
    exit;
}

$id_guru = $_SESSION['id_guru'];
$currentPage = 'rekap_cek_fisik.php';

// Periksa apakah guru mengajar PJOK
$is_pjok_guru = false;
$pjok_check = $conn->prepare("SELECT 1 FROM guru_mapel gm 
    JOIN mapel m ON gm.id_mapel = m.id_mapel 
    WHERE gm.id_guru = ? AND (
        LOWER(m.nama_mapel) LIKE '%pjok%' OR
        LOWER(m.nama_mapel) LIKE '%jasmani%' OR
        LOWER(m.nama_mapel) LIKE '%olahraga%'
    ) LIMIT 1");

if ($pjok_check) {
    $pjok_check->bind_param('i', $id_guru);
    $pjok_check->execute();
    $pjok_check->store_result();
    $is_pjok_guru = $pjok_check->num_rows > 0;
    $pjok_check->close();
}

if (!$is_pjok_guru) {
    header("Location: index.php");
    exit;
}

// Check table existence
$check_table = $conn->query("SHOW TABLES LIKE 'cek_fisik_siswa'");
$table_exists = $check_table && $check_table->num_rows > 0;

$id_siswa_filter = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;
$cek_fisik_data = [];
if ($table_exists) {
    $where_clause = $id_siswa_filter > 0 ? " WHERE s.id_siswa = {$id_siswa_filter}" : '';
    $query = "SELECT 
        s.id_siswa,
        s.nama_siswa, 
        s.jenis_kelamin,
        cfs.kategori_cek,
        cfs.lari_sprint_detik,
        cfs.pull_up_putra_kali,
        cfs.gantung_siku_putri_kali,
        cfs.situp_kali,
        cfs.vertical_jump_cm,
        cfs.lari_1200m_detik,
        cfs.lari_1000m_detik,
        cfs.keterangan,
        cfs.tanggal_input
    FROM tb_siswa s
    LEFT JOIN cek_fisik_siswa cfs ON s.id_siswa = cfs.id_siswa
    {$where_clause}
    ORDER BY s.nama_siswa, cfs.kategori_cek";
    
    $result = $conn->query($query);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $cek_fisik_data[] = $row;
        }
    }
}

// Kategori info
$kategori_info = [
    'lari_sprint' => ['name' => 'Lari Sprint 60m', 'field' => 'lari_sprint_detik', 'unit' => 'detik'],
    'pull_up' => ['name' => 'Pull Up/Gantung Siku', 'field' => 'pull_up_putra_kali', 'unit' => 'kali'],
    'situp' => ['name' => 'Sit Up 60 detik', 'field' => 'situp_kali', 'unit' => 'kali'],
    'vertical_jump' => ['name' => 'Vertical Jump', 'field' => 'vertical_jump_cm', 'unit' => 'cm'],
    'lari_jarak' => ['name' => 'Lari Jarak Jauh', 'field' => 'lari_1200m_detik', 'unit' => 'detik']
];

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekapitulasi Cek Fisik - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
</head>
<body>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-chart-bar me-2"></i>
                Rekapitulasi Cek Fisik
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column">
            <div class="p-4">
                <div class="mb-4">
                    <a href="cek_fisik_siswa.php" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-arrow-left me-1"></i> Kembali
                    </a>
                </div>

                <h3 class="mb-4"><i class="fas fa-chart-bar me-2"></i>Rekapitulasi Data Cek Fisik Siswa</h3>

                <?php if (!$table_exists || empty($cek_fisik_data)): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    Belum ada data cek fisik yang diinput.
                </div>
                <?php else: ?>

                <!-- Tabel Rekapitulasi -->
                <div class="card">
                    <div class="card-header bg-light">
                        <h5 class="mb-0">Hasil Cek Fisik Semua Siswa</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-dark">
                                    <tr>
                                        <th>Nama Siswa</th>
                                        <th>Lari Sprint 60m (detik)</th>
                                        <th>Pull Up/Gantung (kali)</th>
                                        <th>Sit Up (kali)</th>
                                        <th>Vertical Jump (cm)</th>
                                        <th>Lari Jarak (detik)</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $siswa_summary = [];
                                    foreach ($cek_fisik_data as $data) {
                                        $nama = $data['nama_siswa'];
                                        if (!isset($siswa_summary[$nama])) {
                                            $siswa_summary[$nama] = [
                                                'jenis_kelamin' => $data['jenis_kelamin'],
                                                'lari_sprint' => '-',
                                                'pull_up' => '-',
                                                'situp' => '-',
                                                'vertical_jump' => '-',
                                                'lari_jarak' => '-'
                                            ];
                                        }
                                        
                                        if ($data['kategori_cek'] === 'lari_sprint') {
                                            $siswa_summary[$nama]['lari_sprint'] = $data['lari_sprint_detik'] ?? '-';
                                        } elseif ($data['kategori_cek'] === 'pull_up') {
                                            $val = $data['jenis_kelamin'] === 'L' ? $data['pull_up_putra_kali'] : $data['gantung_siku_putri_kali'];
                                            $siswa_summary[$nama]['pull_up'] = $val ?? '-';
                                        } elseif ($data['kategori_cek'] === 'situp') {
                                            $siswa_summary[$nama]['situp'] = $data['situp_kali'] ?? '-';
                                        } elseif ($data['kategori_cek'] === 'vertical_jump') {
                                            $siswa_summary[$nama]['vertical_jump'] = $data['vertical_jump_cm'] ?? '-';
                                        } elseif ($data['kategori_cek'] === 'lari_jarak') {
                                            $val = $data['jenis_kelamin'] === 'L' ? $data['lari_1200m_detik'] : $data['lari_1000m_detik'];
                                            $siswa_summary[$nama]['lari_jarak'] = $val ?? '-';
                                        }
                                    }

                                    foreach ($siswa_summary as $nama => $summary):
                                    ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($nama) ?></strong></td>
                                        <td><?= $summary['lari_sprint'] ?></td>
                                        <td><?= $summary['pull_up'] ?></td>
                                        <td><?= $summary['situp'] ?></td>
                                        <td><?= $summary['vertical_jump'] ?></td>
                                        <td><?= $summary['lari_jarak'] ?></td>
                                        <td>
                                            <a href="edit_cek_fisik.php?nama=<?= urlencode($nama) ?>" class="btn btn-sm btn-warning" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <?php endif; ?>
            </div>

            <footer class="text-center mt-3 py-3">
                <i class="fas fa-school me-2"></i>
                E-Poin - Sistem Informasi Akademik &copy; <?php echo date('Y'); ?>
            </footer>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('active');
            document.getElementById('sidebarOverlay').classList.toggle('active');
        }
        
        function closeSidebar() {
            document.getElementById('sidebar').classList.remove('active');
            document.getElementById('sidebarOverlay').classList.remove('active');
        }
    </script>
</body>
</html>
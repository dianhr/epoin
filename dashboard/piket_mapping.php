<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include '../config/koneksi.php';

// Cek autentikasi piket atau admin
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['piket', 'admin'])) {
    header("Location: ../login.php");
    exit;
}


// Check database connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// --- PERUBAHAN: Logika Filter Pencarian ---
// Ambil nilai filter dari GET request, dengan nilai default
$filter_tanggal = $_GET['tanggal'] ?? date('Y-m-d');
$filter_guru = $_GET['nama_guru'] ?? '';
$filter_ruangan = $_GET['ruangan'] ?? '';

// Bangun query secara dinamis dan aman
$sql = "SELECT tg.ruangan, tg.nama_guru, tg.nama_mapel, tg.status_tugas, tg.dibuat_pada, k.nama_kelas 
        FROM tugas_guru tg
        LEFT JOIN tb_kelas k ON tg.id_kelas = k.id_kelas
        WHERE tg.ruangan IS NOT NULL AND tg.ruangan != ''";
$conditions = [];
$params = [];
$types = '';

// Selalu filter berdasarkan tanggal
$conditions[] = "DATE(tg.dibuat_pada) = ?";
$params[] = $filter_tanggal;
$types .= 's';

// Tambahkan filter nama guru jika ada
if (!empty($filter_guru)) {
    $conditions[] = "tg.nama_guru LIKE ?";
    $params[] = "%" . $filter_guru . "%";
    $types .= 's';
}

// Tambahkan filter ruangan jika ada
if (!empty($filter_ruangan)) {
    $conditions[] = "tg.ruangan LIKE ?";
    $params[] = "%" . $filter_ruangan . "%";
    $types .= 's';
}

$sql .= " AND " . implode(" AND ", $conditions) . " GROUP BY tg.ruangan, tg.nama_guru, tg.nama_mapel, tg.status_tugas, tg.dibuat_pada, k.nama_kelas ORDER BY LENGTH(tg.ruangan), tg.ruangan, tg.dibuat_pada ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

if (!$result) {
    die("Query failed: " . $conn->error);
}

// Initialize array for room mappings
$roomMappings = [];
while ($row = $result->fetch_assoc()) {
    $roomKey = $row['ruangan'];
    if (!isset($roomMappings[$roomKey])) {
        $roomMappings[$roomKey] = [];
    }
    $roomMappings[$roomKey][] = [
        'nama_guru' => $row['nama_guru'],
        'nama_mapel' => $row['nama_mapel'],
        'status_tugas' => $row['status_tugas'],
        'nama_kelas' => $row['nama_kelas'],
        'jam_pelajaran' => date('H:i', strtotime($row['dibuat_pada']))
    ];
}

// --- FITUR BARU: Logika Rekapitulasi Bulanan ---
$rekap_bulanan = [];
// Ambil filter rentang tanggal, jika tidak ada, gunakan awal dan akhir bulan dari tanggal harian
$filter_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-01', strtotime($filter_tanggal));
$filter_akhir = $_GET['tanggal_akhir'] ?? date('Y-m-t', strtotime($filter_tanggal));

// Query untuk rekap bulanan
$sql_rekap = "SELECT
                nama_guru,
                GROUP_CONCAT(DISTINCT ruangan ORDER BY ruangan SEPARATOR ', ') as daftar_ruangan
              FROM
                tugas_guru
              WHERE
                DATE(dibuat_pada) BETWEEN ? AND ?
                AND nama_guru IS NOT NULL AND nama_guru != ''
                AND ruangan IS NOT NULL AND ruangan != ''
              GROUP BY
                nama_guru
              ORDER BY
                nama_guru ASC";

$stmt_rekap = $conn->prepare($sql_rekap);
$stmt_rekap->bind_param('ss', $filter_mulai, $filter_akhir);
$stmt_rekap->execute();
$result_rekap = $stmt_rekap->get_result();

if ($result_rekap) {
    while ($row_rekap = $result_rekap->fetch_assoc()) {
        $rekap_bulanan[] = $row_rekap;
    }
}
$stmt_rekap->close();

// --- PERUBAHAN: Logika untuk Tab Aktif ---
$active_tab = $_GET['tab'] ?? 'harian';

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Guru</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .table th, .table td {
            text-align: center;
            vertical-align: middle;
        }
        .room-table {
            margin-bottom: 3rem;
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <h3 class="mb-4">Laporan Guru</h3>

        <!-- Navigasi Tab -->
        <ul class="nav nav-tabs" id="myTab" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $active_tab === 'harian' ? 'active' : '' ?>" id="harian-tab" data-bs-toggle="tab" data-bs-target="#harian-tab-pane" type="button" role="tab" aria-controls="harian-tab-pane" aria-selected="<?= $active_tab === 'harian' ? 'true' : 'false' ?>">Laporan Harian</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $active_tab === 'rekap' ? 'active' : '' ?>" id="rekap-tab" data-bs-toggle="tab" data-bs-target="#rekap-tab-pane" type="button" role="tab" aria-controls="rekap-tab-pane" aria-selected="<?= $active_tab === 'rekap' ? 'true' : 'false' ?>">Rekapitulasi Rentang Tanggal</button>
            </li>
        </ul>

        <!-- Konten Tab -->
        <div class="tab-content" id="myTabContent">
            <!-- Tab Laporan Harian -->
            <div class="tab-pane fade <?= $active_tab === 'harian' ? 'show active' : '' ?>" id="harian-tab-pane" role="tabpanel" aria-labelledby="harian-tab" tabindex="0">
                <div class="p-3 border border-top-0 rounded-bottom bg-white">
                    <h4 class="mb-4 mt-3">📍 Laporan Guru Berdasarkan Ruangan Kelas (<?= date('d F Y', strtotime($filter_tanggal)) ?>)</h4>
                    <!-- Search Form -->
                    <div class="card mb-4 shadow-sm">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-search me-2"></i>Pencarian</h5>
                        </div>
                        <div class="card-body">
                            <form method="GET" action="guru.php">
                                <input type="hidden" name="tab" value="harian">
                                <div class="row g-2 align-items-end">
                                    <div class="col-md">
                                        <label for="tanggal" class="form-label">Tanggal</label>
                                        <input type="date" class="form-control" id="tanggal" name="tanggal" value="<?= htmlspecialchars($filter_tanggal) ?>">
                                    </div>
                                    <div class="col-md">
                                        <label for="nama_guru" class="form-label">Nama Guru</label>
                                        <input type="text" class="form-control" id="nama_guru" name="nama_guru" placeholder="Cari nama guru..." value="<?= htmlspecialchars($filter_guru) ?>">
                                    </div>
                                    <div class="col-md">
                                        <label for="ruangan" class="form-label">Nomor Ruangan</label>
                                        <input type="text" class="form-control" id="ruangan" name="ruangan" placeholder="Cari nomor ruangan..." value="<?= htmlspecialchars($filter_ruangan) ?>">
                                    </div>
                                    <div class="col-md-auto">
                                        <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search"></i> Cari</button>
                                    </div>
                                    <div class="col-md-auto">
                                        <a href="guru.php" class="btn btn-secondary w-100"><i class="fas fa-sync-alt"></i> Reset</a>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Table for Rooms -->
                    <div class="room-table">
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped">
                                <thead class="table-dark">
                                    <tr>
                                        <th>No Ruangan</th>
                                        <th>Nama Guru</th>
                                        <th>Mata Pelajaran</th>
                                        <th>Status Tugas</th>
                                        <th>Kelas</th>
                                        <th>Jam Pelajaran</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($roomMappings)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center">Tidak ada data laporan guru yang cocok dengan filter.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($roomMappings as $room => $teachers): ?>
                                            <?php foreach ($teachers as $index => $teacherData): ?>
                                                <tr>
                                                    <?php if ($index === 0): ?>
                                                        <td rowspan="<?= count($teachers) ?>"><?php echo htmlspecialchars($room); ?></td>
                                                    <?php endif; ?>
                                                    <td><?php echo htmlspecialchars($teacherData['nama_guru']); ?></td>
                                                    <td><?php echo htmlspecialchars($teacherData['nama_mapel']); ?></td>
                                                    <td><?php echo htmlspecialchars($teacherData['status_tugas']); ?></td>
                                                    <td><?php echo htmlspecialchars($teacherData['nama_kelas'] ?? '-'); ?></td>
                                                    <td><?php echo htmlspecialchars($teacherData['jam_pelajaran']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab Rekapitulasi -->
            <div class="tab-pane fade <?= $active_tab === 'rekap' ? 'show active' : '' ?>" id="rekap-tab-pane" role="tabpanel" aria-labelledby="rekap-tab" tabindex="0">
                <div class="p-3 border border-top-0 rounded-bottom bg-white">
                    <h4 class="mb-4 mt-3">🗓️ Rekapitulasi Mapping Guru</h4>
                    <!-- Search Form (Date Range) -->
                    <div class="card mb-4 shadow-sm">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-calendar-alt me-2"></i>Pilih Rentang Tanggal</h5>
                        </div>
                        <div class="card-body">
                            <form method="GET" action="guru.php">
                                <input type="hidden" name="tab" value="rekap">
                                <div class="row g-2 align-items-end">
                                    <div class="col-md">
                                        <label for="tanggal_mulai" class="form-label">Tanggal Mulai</label>
                                        <input type="date" class="form-control" id="tanggal_mulai" name="tanggal_mulai" value="<?= htmlspecialchars($filter_mulai) ?>">
                                    </div>
                                    <div class="col-md">
                                        <label for="tanggal_akhir" class="form-label">Tanggal Akhir</label>
                                        <input type="date" class="form-control" id="tanggal_akhir" name="tanggal_akhir" value="<?= htmlspecialchars($filter_akhir) ?>">
                                    </div>
                                    <div class="col-md-auto">
                                        <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search"></i> Tampilkan Rekap</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Table for Monthly Recap -->
                    <div class="room-table">
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped">
                                <thead class="table-dark">
                                    <tr>
                                        <th>Nama Guru</th>
                                        <th>Daftar Ruangan yang Pernah Ditempati (<?= date('d M Y', strtotime($filter_mulai)) ?> - <?= date('d M Y', strtotime($filter_akhir)) ?>)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($rekap_bulanan)): ?>
                                        <tr>
                                            <td colspan="2" class="text-center">Tidak ada data rekapitulasi untuk rentang tanggal yang dipilih.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($rekap_bulanan as $rekap): ?>
                                            <tr>
                                                <td style="width: 30%; text-align: left;"><?= htmlspecialchars($rekap['nama_guru']); ?></td>
                                                <td style="text-align: left;"><?= htmlspecialchars($rekap['daftar_ruangan']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>


        <div class="mt-4">
            <a href="../dashboard/admin.php" class="btn btn-secondary">Kembali ke Dashboard</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
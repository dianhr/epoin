<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include '../config/koneksi.php';

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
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
$sql = "SELECT ruangan, nama_guru, nama_mapel, status_tugas, dibuat_pada FROM tugas_guru WHERE ruangan IS NOT NULL AND ruangan != ''";
$conditions = [];
$params = [];
$types = '';

// Selalu filter berdasarkan tanggal
$conditions[] = "DATE(dibuat_pada) = ?";
$params[] = $filter_tanggal;
$types .= 's';

// Tambahkan filter nama guru jika ada
if (!empty($filter_guru)) {
    $conditions[] = "nama_guru LIKE ?";
    $params[] = "%" . $filter_guru . "%";
    $types .= 's';
}

// Tambahkan filter ruangan jika ada
if (!empty($filter_ruangan)) {
    $conditions[] = "ruangan LIKE ?";
    $params[] = "%" . $filter_ruangan . "%";
    $types .= 's';
}

$sql .= " AND " . implode(" AND ", $conditions) . " ORDER BY LENGTH(ruangan), ruangan, dibuat_pada DESC";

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
    // --- PERBAIKAN: Menggunakan nama ruangan asli sebagai key dan hanya mengambil data terbaru ---
    $roomKey = $row['ruangan'];
    if (!isset($roomMappings[$roomKey])) {
        $roomMappings[$roomKey] = [
            'nama_guru' => $row['nama_guru'],
            'nama_mapel' => $row['nama_mapel'],
            'status_tugas' => $row['status_tugas'],
            'jam_pelajaran' => date('H:i', strtotime($row['dibuat_pada']))
        ];
    }
}


?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Mapping Guru</title>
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
    <div class="container mt-4">
        <h3 class="mb-4">📍 Mapping Guru Berdasarkan Ruangan Kelas (<?= date('d F Y', strtotime($filter_tanggal)) ?>)</h3>

        <!-- Search Form -->
        <div class="card mb-4 shadow-sm">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-search me-2"></i>Pencarian</h5>
            </div>
            <div class="card-body">
                <form method="GET" action="mapingguru.php">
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
                            <a href="mapingguru.php" class="btn btn-secondary w-100"><i class="fas fa-sync-alt"></i> Reset</a>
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
                            <th>Jam Pelajaran</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        foreach ($roomMappings as $room => $data): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($room); ?></td>
                                <td><?php echo htmlspecialchars($data['nama_guru']); ?></td>
                                <td><?php echo htmlspecialchars($data['nama_mapel']); ?></td>
                                <td><?php echo htmlspecialchars($data['status_tugas']); ?></td>
                                <td><?php echo htmlspecialchars($data['jam_pelajaran']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($roomMappings)): ?>
                            <tr>
                                <td colspan="5" class="text-center">Tidak ada data mapping guru yang cocok dengan filter.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>



        <div class="mt-4">
            <a href="../dashboard/admin.php" class="btn btn-secondary">Kembali ke Dashboard</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

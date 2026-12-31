<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'])) {
    header('Location: ../login.php');
    exit;
}

$tanggal = $_GET['tanggal'] ?? date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Kehadiran - E-Poin Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="index.php">← Dashboard</a>
        </div>
    </nav>
    <div class="container mt-4">
        <h2>Rekap Kehadiran - <?= $tanggal ?></h2>
        <form method="GET" class="mb-4">
            <div class="input-group">
                <input type="date" name="tanggal" class="form-control" value="<?= htmlspecialchars($tanggal) ?>">
                <button class="btn btn-primary">Tampilkan</button>
            </div>
        </form>
        
        <?php
        $sql = "SELECT 
                    status, 
                    COUNT(*) as jumlah,
                    ROUND((COUNT(*)/ (SELECT COUNT(*) FROM tb_siswa)) * 100, 1) as persen
                FROM absensi a 
                JOIN tb_siswa s ON a.id_siswa = s.id_siswa 
                WHERE tanggal = '$tanggal'
                GROUP BY status 
                ORDER BY jumlah DESC";
        $result = $conn->query($sql);
        if ($result && $result->num_rows > 0) {
            echo '<table class="table table-striped"><thead><tr><th>Status</th><th>Jumlah</th><th>%</th></tr></thead><tbody>';
            while ($row = $result->fetch_assoc()) {
                echo '<tr><td>' . htmlspecialchars($row['status']) . '</td><td>' . $row['jumlah'] . '</td><td>' . $row['persen'] . '%</td></tr>';
            }
            echo '</tbody></table>';
        } else {
            echo '<div class="alert alert-info">Belum ada data absensi untuk tanggal ini.</div>';
        }
        ?>
    </div>
</body>
</html>


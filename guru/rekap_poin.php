<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'])) {
    header('Location: ../login.php');
    exit;
}

$periode = $_GET['periode'] ?? '7';
$days = $periode == '30' ? 30 : 7;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Poin - E-Poin Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="index.php">← Dashboard</a>
        </div>
    </nav>
    <div class="container mt-4">
        <h2>Rekap Poin - <?= $periode ?> Hari Terakhir</h2>
        <form method="GET" class="mb-4">
            <div class="input-group w-25">
                <select name="periode" class="form-select" onchange="this.form.submit()">
                    <option value="7" <?= $periode=='7' ? 'selected' : '' ?>>7 Hari</option>
                    <option value="30" <?= $periode=='30' ? 'selected' : '' ?>>30 Hari</option>
                </select>
            </div>
        </form>
        
        <?php
        $sql = "SELECT 
                    poin_kategori, 
                    SUM(poin) as total,
                    COUNT(*) as jumlah
                FROM poin 
                WHERE tanggal >= DATE_SUB(NOW(), INTERVAL $days DAY)
                GROUP BY poin_kategori 
                ORDER BY total DESC";
        $result = $conn->query($sql);
        if ($result && $result->num_rows > 0) {
            echo '<table class="table table-striped"><thead><tr><th>Kategori</th><th>Total Poin</th><th>Jumlah Entri</th></tr></thead><tbody>';
            while ($row = $result->fetch_assoc()) {
                echo '<tr><td>' . htmlspecialchars($row['poin_kategori']) . '</td><td><strong>' . number_format($row['total']) . '</strong></td><td>' . $row['jumlah'] . '</td></tr>';
            }
            echo '</tbody></table>';
        } else {
            echo '<div class="alert alert-info">Belum ada data poin untuk periode ini.</div>';
        }
        ?>
    </div>
</body>
</html>


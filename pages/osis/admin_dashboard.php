<?php
session_start();
include '../../config/koneksi.php';

// Cek apakah user sudah login ke halaman admin OSIS (termasuk dari Dashboard Kesiswaan / Admin utama)
if (!isset($_SESSION['id_user']) || !isset($_SESSION['user_level'])) {
    $lvl_cek = strtolower(trim((string)($_SESSION['level'] ?? '')));
    $allowed_bridge = ['admin', 'admin_osis', 'kesiswaan', 'wakasek_kesiswaan', 'wakasek kesiswaan', 'waka_kesiswaan'];
    if (in_array($lvl_cek, $allowed_bridge, true)) {
        $_SESSION['id_user'] = $_SESSION['id_user'] ?? 1;
        $_SESSION['user_level'] = 'admin';
    } else {
        header("Location: login_osis.php");
        exit;
    }
}

// Semua level (admin & operator) bisa mengakses dashboard, hanya fitur tertentu yang dibatasi

// Function untuk menghitung suara per kategori
function getVoteCount($conn, $category) {
    $query = "SELECT COUNT(*) as total FROM tb_pemilihan WHERE {$category} IS NOT NULL AND {$category} != ''";
    $result = $conn->query($query);
    if ($result) {
        $row = $result->fetch_assoc();
        return $row['total'];
    }
    return 0;
}

// Function untuk mendapatkan hasil pemilihan detail
function getVoteResults($conn, $category) {
    $column_map = [
        'osis' => 'osis',
        'mpk' => 'mpk',
        'satgas' => 'satgas'
    ];
    
    $col = $column_map[$category] ?? null;
    if (!$col) return [];
    
    // Query yang benar: cocokkan nama_kandidat karena tb_pemilihan menyimpan nama, bukan ID
    $query = "
        SELECT 
            k.nama_kandidat,
            k.foto,
            COUNT(p.$col) as suara
        FROM tb_kandidat k
        LEFT JOIN tb_pemilihan p ON k.nama_kandidat = p.$col
        WHERE k.kategori = ?
        GROUP BY k.id_kandidat, k.nama_kandidat, k.foto
        ORDER BY suara DESC
    ";
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        error_log("Prepare failed for query: $query. Error: " . $conn->error);
        return [];
    }
    
    $stmt->bind_param("s", $category);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $data;
}

$total_osis = getVoteCount($conn, 'osis');
$total_mpk = getVoteCount($conn, 'mpk');
$total_satgas = getVoteCount($conn, 'satgas');
$hasil_osis = getVoteResults($conn, 'osis');
$hasil_mpk = getVoteResults($conn, 'mpk');
$hasil_satgas = getVoteResults($conn, 'satgas');
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard OSIS</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.min.css">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
body { background: #eafaf7; min-height: 100vh; display: flex; }
.sidebar {
    width: 260px; background: linear-gradient(180deg, #0b6e63 0%, #0a4d46 100%);
    color: #fff; padding: 24px 18px; display: flex; flex-direction: column; gap: 20px; height: 100vh; overflow-y: auto;
}
.brand { font-size: 1.4rem; font-weight: 700; margin-bottom: 12px; }
.nav-group { display: flex; flex-direction: column; gap: 10px; }
.nav-item {
    display: block; padding: 12px 14px; border-radius: 10px; text-decoration: none; color: #fff;
    background: rgba(255,255,255,0.08); font-weight: 600; transition: 0.2s ease;
}
.nav-item:hover, .nav-item.active { background: rgba(255,255,255,0.18); }
.nav-item.logout { background: #d95b5b; margin-top: auto; }
.main { flex: 1; padding: 30px; overflow-y: auto; }
.topbar {
    background: #fff; border-radius: 16px; padding: 22px 28px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08);
    margin-bottom: 24px;
}
.topbar h1 { margin: 0; color: #0d544d; font-size: 2rem; }
.topbar p { margin: 8px 0 0; color: #5b6b6a; }
.stat-card {
    background: #fff; border-radius: 16px; padding: 24px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08);
    margin-bottom: 20px;
}
.stat-number { font-size: 2.5rem; font-weight: 700; color: #0d544d; }
.stat-label { color: #5b6b6a; font-size: 0.95rem; margin-top: 8px; }
.result-table { background: #fff; border-radius: 16px; padding: 24px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08); margin-bottom: 20px; }
.result-table h3 { color: #0d544d; margin-bottom: 16px; border-bottom: 2px solid #0d544d; padding-bottom: 10px; }

            /* CSS Khusus untuk Print / Export PDF */
            @media print {
                .sidebar, button {
                    display: none !important;
                }
                .main {
                    margin-left: 0 !important;
                    padding: 20px !important;
                }
                .container {
                    width: 100% !important;
                    max-width: 100% !important;
                }
                .stat-card {
                    page-break-inside: avoid;
                }
                .result-table {
                    page-break-inside: avoid;
                    margin-bottom: 30px;
                }
                table {
                    width: 100% !important;
                    border-collapse: collapse !important;
                }
                th, td {
                    border: 1px solid #333 !important;
                    padding: 8px !important;
                }
                h1 {
                    font-size: 24px !important;
                    text-align: center !important;
                }
                h3 {
                    font-size: 18px !important;
                }
            }
table { width: 100%; border-collapse: collapse; }
th { background: #f5f5f5; color: #0d544d; font-weight: 600; padding: 12px; text-align: left; }
td { padding: 12px; border-bottom: 1px solid #eee; }
tr:hover { background: #f9f9f9; }
@media (max-width: 768px) {
    body { flex-direction: column; }
    .sidebar { width: 100%; height: auto; }
    .main { padding: 18px; }
}
</style>
</head>
<body>
    <aside class="sidebar">
        <div class="brand">OSIS Admin</div>
        <nav class="nav-group">
            <a href="admin_dashboard.php" class="nav-item active">Dashboard</a>
            <a href="manajemen_kandidat.php" class="nav-item">Manajemen Kandidat</a>
            <a href="manajemen_user.php" class="nav-item">Manajemen User</a>
            <a href="rekap_pemilihan.php" class="nav-item">Rekap Pemilihan</a>
        </nav>
        <a href="../../logout.php" class="nav-item logout">Logout</a>
    </aside>

    <main class="main">
        <div class="container">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <div>
                    <h1>📊 Dashboard Admin OSIS</h1>
                    <p>Pantau hasil pemilihan Ketua OSIS, MPK, dan SATGAS secara real-time</p>
                </div>
                <button onclick="window.print()" style="padding: 10px 20px; background: #28a745; color: white; border: none; border-radius: 5px; cursor: pointer; font-weight: 600;">🖨️ Export PDF</button>
            </div>
          </div>

        <div class="stat-grid" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 25px; margin-bottom: 35px;">
            <div class="stat-card">
                <div class="stat-number"><?= $total_osis ?></div>
                <div class="stat-label">Total Suara Pemilihan OSIS</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $total_mpk ?></div>
                <div class="stat-label">Total Suara Pemilihan MPK</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $total_satgas ?></div>
                <div class="stat-label">Total Suara Pemilihan SATGAS</div>
            </div>
        </div>

        <!-- Hasil Pemilihan OSIS -->
        <div class="result-table">
            <h3>📋 Hasil Pemilihan Ketua OSIS</h3>
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Kandidat</th>
                        <th>Suara</th>
                        <th>Persentase</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($hasil_osis) > 0): ?>
                        <?php $no = 1; foreach ($hasil_osis as $row): ?>
                            <?php $persen = $total_osis > 0 ? round(($row['suara'] / $total_osis) * 100, 2) : 0; ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><strong><?= htmlspecialchars($row['nama_kandidat']) ?></strong></td>
                                <td><?= $row['suara'] ?></td>
                                <td><?= $persen ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="4" class="text-center text-muted">Belum ada data pemilihan</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Hasil Pemilihan MPK -->
        <div class="result-table">
            <h3>📋 Hasil Pemilihan MPK</h3>
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Kandidat</th>
                        <th>Suara</th>
                        <th>Persentase</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($hasil_mpk) > 0): ?>
                        <?php $no = 1; foreach ($hasil_mpk as $row): ?>
                            <?php $persen = $total_mpk > 0 ? round(($row['suara'] / $total_mpk) * 100, 2) : 0; ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><strong><?= htmlspecialchars($row['nama_kandidat']) ?></strong></td>
                                <td><?= $row['suara'] ?></td>
                                <td><?= $persen ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="4" class="text-center text-muted">Belum ada data pemilihan</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Hasil Pemilihan SATGAS -->
        <div class="result-table">
            <h3>📋 Hasil Pemilihan SATGAS</h3>
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Kandidat</th>
                        <th>Suara</th>
                        <th>Persentase</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($hasil_satgas) > 0): ?>
                        <?php $no = 1; foreach ($hasil_satgas as $row): ?>
                            <?php $persen = $total_satgas > 0 ? round(($row['suara'] / $total_satgas) * 100, 2) : 0; ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><strong><?= htmlspecialchars($row['nama_kandidat']) ?></strong></td>
                                <td><?= $row['suara'] ?></td>
                                <td><?= $persen ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="4" class="text-center text-muted">Belum ada data pemilihan</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
<?php
session_start();
include '../../config/koneksi.php';

// Samakan session dengan login_osis.php, admin_dashboard.php, dan Dashboard Kesiswaan.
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

// Parameter filter yang digunakan oleh tabel dan ekspor.
$search = trim($_GET['search'] ?? '');
$kelas_id = isset($_GET['kelas_id']) ? (int) $_GET['kelas_id'] : 0;

// Handle Export Excel
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    // Set header untuk download file Excel
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment;filename="rekap_pemilihan_osis_' . date('Y-m-d') . '.xls"');
    header('Cache-Control: max-age=0');
    
    // Ambil semua data (tanpa limit) - JOIN ke tb_kelas untuk mendapatkan nama kelas
    $sql_all = "SELECT s.nama_siswa, s.nis, k.nama_kelas, p.osis, p.mpk, p.satgas 
                FROM tb_siswa s 
                LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
                LEFT JOIN tb_pemilihan p ON s.id_siswa = p.id_siswa 
                WHERE 1=1";
    if ($kelas_id > 0) {
        $sql_all .= " AND s.id_kelas = $kelas_id";
    }
    if ($search !== '') {
        $search_escaped = $conn->real_escape_string($search);
        $sql_all .= " AND (s.nama_siswa LIKE '%$search_escaped%' OR s.nis LIKE '%$search_escaped%')";
    }
    $sql_all .= " ORDER BY s.nama_siswa ASC";
    $result_all = $conn->query($sql_all);
    
    // Buat output Excel
    echo "<html xmlns:o=\"urn:schemas-microsoft-com:office:office\" xmlns:x=\"urn:schemas-microsoft-com:office:excel\" xmlns=\"http://www.w3.org/TR/REC-html40\">
    <head>
        <meta charset=\"utf-8\">
        <style>
            table { border-collapse: collapse; }
            th, td { border: 1px solid #333; padding: 8px; }
            th { background-color: #007BFF; color: white; }
        </style>
    </head>
    <body>
        <h2>Rekapitulasi Pemilihan OSIS, MPK & Satgas - " . date('d-m-Y') . "</h2>
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Siswa</th>
                    <th>NIS</th>
                    <th>Kelas</th>
                    <th>Pilihan OSIS</th>
                    <th>Pilihan MPK</th>
                    <th>Pilihan Satgas</th>
                </tr>
            </thead>
            <tbody>";
    
    $no = 1;
    while($row = $result_all->fetch_assoc()) {
        echo "<tr>
            <td>{$no}</td>
            <td>" . htmlspecialchars($row['nama_siswa']) . "</td>
            <td>" . htmlspecialchars($row['nis']) . "</td>
            <td>" . htmlspecialchars($row['nama_kelas'] ?? '-') . "</td>
            <td>" . htmlspecialchars($row['osis'] ?? '-') . "</td>
            <td>" . htmlspecialchars($row['mpk'] ?? '-') . "</td>
            <td>" . htmlspecialchars($row['satgas'] ?? '-') . "</td>
        </tr>";
        $no++;
    }
    
    // Tambahkan ringkasan suara di akhir file
    echo "</tbody></table><br><h3>Ringkasan Suara</h3>";
    
    // Ringkasan OSIS
    $votes_osis = get_vote_counts($conn, 'OSIS');
    echo "<h4>Jumlah Suara OSIS</h4><table><thead><tr><th>Kandidat</th><th>Jumlah Suara</th></tr></thead><tbody>";
    foreach($votes_osis as $k => $v) {
        echo "<tr><td>" . htmlspecialchars($k) . "</td><td>{$v}</td></tr>";
    }
    echo "</tbody></table>";
    
    // Ringkasan MPK
    $votes_mpk = get_vote_counts($conn, 'MPK');
    echo "<br><h4>Jumlah Suara MPK</h4><table><thead><tr><th>Kandidat</th><th>Jumlah Suara</th></tr></thead><tbody>";
    foreach($votes_mpk as $k => $v) {
        echo "<tr><td>" . htmlspecialchars($k) . "</td><td>{$v}</td></tr>";
    }
    echo "</tbody></table>";
    
    // Ringkasan SATGAS
    $votes_satgas = get_vote_counts($conn, 'SATGAS');
    echo "<br><h4>Jumlah Suara Satgas</h4><table><thead><tr><th>Kandidat</th><th>Jumlah Suara</th></tr></thead><tbody>";
    foreach($votes_satgas as $k => $v) {
        echo "<tr><td>" . htmlspecialchars($k) . "</td><td>{$v}</td></tr>";
    }
    echo "</tbody></table></body></html>";
    exit;
}

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";

// Pastikan hanya admin yang bisa mengakses.
if ($_SESSION['user_level'] !== 'admin') {
    header("Location: login_osis.php");
    exit;
}

// Reset Vote Handler
// Handle reset vote untuk satu siswa
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'reset' && isset($_POST['id_siswa'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "❌ Token keamanan tidak valid.";
    } else {
        $id_siswa = intval($_POST['id_siswa']);
        $stmt = $conn->prepare("UPDATE tb_pemilihan SET osis = NULL, mpk = NULL, satgas = NULL WHERE id_siswa = ?");
        $stmt->bind_param("i", $id_siswa);
        if ($stmt->execute()) {
            $message = "✅ Berhasil mereset vote untuk siswa tersebut.";
            // Regenerate CSRF token
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        } else {
            $message = "❌ Gagal mereset vote: " . $conn->error;
        }
        $stmt->close();
    }
}

// Handle bulk reset (semua suara)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'bulk_reset') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "❌ Token keamanan tidak valid.";
    } else {
        $stmt = $conn->prepare("UPDATE tb_pemilihan SET osis = NULL, mpk = NULL, satgas = NULL");
        if ($stmt->execute()) {
            $affected_rows = $stmt->affected_rows;
            $message = "✅ Berhasil mereset SEMUA suara! Total " . $affected_rows . " data pemilihan direset.";
            // Regenerate CSRF token
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        } else {
            $message = "❌ Gagal mereset semua suara: " . $conn->error;
        }
        $stmt->close();
    }
}

// Pagination setup
$limit = 50;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Base query with search filter (join ke tb_kelas untuk nama kelas)
$base_sql = "FROM tb_siswa s 
             LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
             LEFT JOIN tb_pemilihan p ON s.id_siswa = p.id_siswa 
             WHERE 1=1";
if (!empty($search)) {
    $search_escaped = $conn->real_escape_string($search);
    $base_sql .= " AND (s.nama_siswa LIKE '%$search_escaped%' OR s.nis LIKE '%$search_escaped%')";
}
if ($kelas_id > 0) {
    $base_sql .= " AND s.id_kelas = $kelas_id";
}

// Data kelas untuk pilihan filter.
$kelas_result = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");

// Count total records for pagination
$count_sql = "SELECT COUNT(*) as total " . $base_sql;
$count_result = $conn->query($count_sql);
$total_records = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_records / $limit);

// Main query with limit
$sql = "SELECT s.id_siswa, s.nama_siswa, s.nis, k.nama_kelas, p.osis, p.mpk, p.satgas " . $base_sql . " ORDER BY s.nama_siswa ASC LIMIT $limit OFFSET $offset";
$result = $conn->query($sql);

/**
 * Fungsi untuk menghitung jumlah suara per kandidat untuk kategori tertentu.
 * Menggunakan satu query efisien dengan LEFT JOIN dan GROUP BY.
 * @param mysqli $conn Koneksi database
 * @param string $category Kategori pemilihan (e.g., 'OSIS', 'MPK')
 * @return array Associative array [nama_kandidat => jumlah_suara]
 */
function get_vote_counts($conn, $category) {
    $votes = [];
    $allowed_categories = ['OSIS', 'MPK', 'SATGAS'];
    if (!in_array($category, $allowed_categories)) {
        return ['error' => "Kategori tidak valid: $category"];
    }
    $column_name = strtolower($category);

    $sql = "SELECT
                k.nama_kandidat,
                COALESCE(v.vote_count, 0) AS jumlah_suara
            FROM
                tb_kandidat k
            LEFT JOIN (
                SELECT
                    `$column_name` as kandidat,
                    COUNT(*) AS vote_count
                FROM
                    tb_pemilihan
                WHERE
                    `$column_name` IS NOT NULL AND `$column_name` != ''
                GROUP BY
                    `$column_name`
            ) v ON k.nama_kandidat = v.kandidat
            WHERE
                k.kategori = ?
            ORDER BY
                k.nama_kandidat ASC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("s", $category);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $votes[$row['nama_kandidat']] = $row['jumlah_suara'];
        }
        $stmt->close();
    } else {
        return ['error' => 'Gagal mempersiapkan query: ' . $conn->error];
    }
    return $votes;
}

// Hitung jumlah suara untuk setiap kategori
$votes_osis = get_vote_counts($conn, 'OSIS');
$votes_mpk = get_vote_counts($conn, 'MPK');
$votes_satgas = get_vote_counts($conn, 'SATGAS');

// Statistik Pemilihan
$total_siswa_result = $conn->query("SELECT COUNT(id_siswa) as total FROM tb_siswa");
$total_siswa = ($total_siswa_result && $total_siswa_result->num_rows > 0) ? (int)$total_siswa_result->fetch_assoc()['total'] : 0;

$sudah_memilih_result = $conn->query("SELECT COUNT(DISTINCT id_siswa) as total FROM tb_pemilihan WHERE osis IS NOT NULL OR mpk IS NOT NULL OR satgas IS NOT NULL");
$sudah_memilih = ($sudah_memilih_result && $sudah_memilih_result->num_rows > 0) ? (int)$sudah_memilih_result->fetch_assoc()['total'] : 0;

$belum_memilih = $total_siswa - $sudah_memilih;
$persentase = ($total_siswa > 0) ? ($sudah_memilih / $total_siswa) * 100 : 0;

// Statistik Partisipasi per Jurusan
$partisipasi_jurusan = [];
$sql_jurusan = "SELECT 
                    j.nama_jurusan, 
                    COUNT(s.id_siswa) AS total_siswa,
                    COUNT(p.id_siswa) AS sudah_memilih
                FROM tb_jurusan j
                LEFT JOIN tb_kelas k ON j.id_jurusan = k.id_jurusan
                LEFT JOIN tb_siswa s ON k.id_kelas = s.id_kelas
                LEFT JOIN (
                    SELECT DISTINCT id_siswa FROM tb_pemilihan WHERE osis IS NOT NULL OR mpk IS NOT NULL OR satgas IS NOT NULL
                ) p ON s.id_siswa = p.id_siswa
                WHERE j.nama_jurusan IS NOT NULL
                GROUP BY j.id_jurusan, j.nama_jurusan
                ORDER BY j.nama_jurusan ASC";

$result_jurusan = $conn->query($sql_jurusan);
if ($result_jurusan) {
    while ($row = $result_jurusan->fetch_assoc()) {
        $row['persentase'] = ($row['total_siswa'] > 0) ? ($row['sudah_memilih'] / $row['total_siswa']) * 100 : 0;
        $partisipasi_jurusan[] = $row;
    }
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Rekap Pemilihan OSIS, MPK & Satgas</title>
<style>
* { box-sizing: border-box; margin:0; padding:0; font-family: Arial, sans-serif; }
body { background: #f0f4f8; padding: 20px; }
.container { max-width: 100%; margin: auto; background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
h2 { text-align: center; margin-bottom: 20px; color: #333; }
.table-responsive { width: 100%; overflow-x: auto; margin-bottom: 20px; -webkit-overflow-scrolling: touch; }
table { width: 100%; min-width: 800px; border-collapse: collapse; }
th, td { padding: 12px 10px; border: 1px solid #ddd; text-align: left; font-size: 14px; white-space: nowrap; }
th { background: #007BFF; color: #fff; }
tr:nth-child(even) { background: #f9f9f9; }
.section-title { font-weight: bold; margin-top: 30px; margin-bottom: 15px; font-size: 18px; color: #333; }
</style>
</head>
<body>
<div class="container">
    <h2>Rekap Pemilihan OSIS, MPK & Satgas</h2>

    <!-- Statistik Pemilihan -->
    <div class="stat-container" style="display: flex; flex-wrap: wrap; gap: 20px; justify-content: center; margin-bottom: 25px; text-align: center;">
        <div class="stat-card" style="background: #e7f3ff; border-left: 5px solid #007BFF; padding: 15px 20px; flex-grow: 1; border-radius: 8px; min-width: 150px;">
            <div style="font-size: 14px; color: #555;">Total Siswa</div>
            <div style="font-size: 28px; font-weight: 700; color: #007BFF;"><?= $total_siswa ?></div>
        </div>
        <div class="stat-card" style="background: #d4edda; border-left: 5px solid #28a745; padding: 15px 20px; flex-grow: 1; border-radius: 8px; min-width: 150px;">
            <div style="font-size: 14px; color: #555;">Sudah Memilih</div>
            <div style="font-size: 28px; font-weight: 700; color: #155724;"><?= $sudah_memilih ?></div>
        </div>
        <div class="stat-card" style="background: #f8d7da; border-left: 5px solid #dc3545; padding: 15px 20px; flex-grow: 1; border-radius: 8px; min-width: 150px;">
            <div style="font-size: 14px; color: #555;">Belum Memilih</div>
            <div style="font-size: 28px; font-weight: 700; color: #721c24;"><?= $belum_memilih ?></div>
        </div>
    </div>
    <div class="progress-bar-container" style="margin-bottom: 30px;">
        <div style="font-size: 14px; color: #333; margin-bottom: 8px; text-align: center;">Tingkat Partisipasi: <strong><?= number_format($persentase, 2) ?>%</strong></div>
        <div style="background: #e9ecef; border-radius: 10px; height: 20px; overflow: hidden; box-shadow: inset 0 1px 3px rgba(0,0,0,0.1);">
            <div style="width: <?= $persentase ?>%; background: linear-gradient(45deg, #007BFF, #0056b3); height: 100%; border-radius: 10px; transition: width 0.5s ease-in-out;"></div>
        </div>
    </div>

    <!-- Grafik Partisipasi per Jurusan -->
    <div class="jurusan-stats" style="margin-bottom: 30px;">
        <h3 style="text-align: center; margin-bottom: 20px; font-size: 18px; color: #333;">Partisipasi per Jurusan</h3>
        <div class="jurusan-chart" style="display: grid; gap: 15px;">
            <?php if (!empty($partisipasi_jurusan)): ?>
                <?php foreach ($partisipasi_jurusan as $jurusan): ?>
                    <div class="jurusan-bar-item">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px; font-size: 14px;">
                            <span style="font-weight: 600; color: #444;"><?= htmlspecialchars($jurusan['nama_jurusan']) ?></span>
                            <span style="color: #666;"><?= $jurusan['sudah_memilih'] ?> / <?= $jurusan['total_siswa'] ?> siswa</span>
                        </div>
                        <div style="background: #e9ecef; border-radius: 8px; height: 22px; overflow: hidden;">
                            <div style="width: <?= $jurusan['persentase'] ?>%; background: linear-gradient(45deg, #17a2b8, #138496); height: 100%; border-radius: 8px; display: flex; align-items: center; justify-content: flex-end; padding-right: 8px; color: white; font-size: 12px; font-weight: bold;">
                                <?= number_format($jurusan['persentase'], 1) ?>%
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="text-align: center; color: #666;">Data partisipasi per jurusan tidak tersedia.</p>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($message): ?>
        <div style="text-align: center; margin-bottom: 20px; padding: 10px; border-radius: 5px; <?= strpos($message, '✅') !== false ? 'background: #d4edda; color: #155724; border: 1px solid #c3e6cb;' : 'background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb;' ?>"><?= $message ?></div>
    <?php endif; ?>

    <!-- Filter + Bulk Reset + Export Excel -->
    <div style="margin-bottom: 20px; text-align: center; display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; align-items: center;">
        <form method="GET" style="display: flex; gap: 10px; flex-wrap: wrap; justify-content: center;">
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari nama atau NIS siswa..." style="padding: 8px; width: 300px; border: 1px solid #ddd; border-radius: 5px;">
            <select name="kelas_id" style="padding: 8px; min-width: 180px; border: 1px solid #ddd; border-radius: 5px;">
                <option value="0">Semua Kelas</option>
                <?php if ($kelas_result): ?>
                    <?php while ($kelas = $kelas_result->fetch_assoc()): ?>
                        <option value="<?= (int) $kelas['id_kelas'] ?>" <?= $kelas_id === (int) $kelas['id_kelas'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($kelas['nama_kelas']) ?>
                        </option>
                    <?php endwhile; ?>
                <?php endif; ?>
            </select>
            <button type="submit" style="padding: 8px 15px; background: #007BFF; color: white; border: none; border-radius: 5px; cursor: pointer;">Terapkan Filter</button>
            <a href="rekap_pemilihan.php" style="padding: 8px 15px; background: #6c757d; color: white; text-decoration: none; border-radius: 5px;">Reset Filter</a>
        </form>
        <form method="GET">
            <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
            <input type="hidden" name="kelas_id" value="<?= $kelas_id ?>">
            <button type="submit" name="export" value="excel" style="padding: 8px 15px; background: #28a745; color: white; border: none; border-radius: 5px; cursor: pointer; font-weight: 600;">📊 Export Excel</button>
        </form>
        <form method="POST" onsubmit="return confirm('⚠️ PERINGATAN: Ini akan menghapus SEMUA suara pemilihan untuk semua siswa! Anda yakin ingin melanjutkan? Tindakan ini tidak bisa dibatalkan.');">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="bulk_reset">
            <button type="submit" style="padding: 8px 15px; background: #dc3545; color: white; border: none; border-radius: 5px; cursor: pointer; font-weight: 600;">🗑️ Reset Semua Suara</button>
        </form>
    </div>

    <!-- Sidebar -->
    <div style="position: fixed; left: 0; top: 0; width: 260px; height: 100vh; background: linear-gradient(180deg, #0b6e63 0%, #0a4d46 100%); color: #fff; padding: 24px 18px; display: flex; flex-direction: column; gap: 20px;">
        <div class="brand" style="font-size: 1.4rem; font-weight: 700; margin-bottom: 12px;">OSIS Admin</div>
        <nav style="display: flex; flex-direction: column; gap: 10px;">
            <a href="admin_dashboard.php" style="display: block; padding: 12px 14px; border-radius: 10px; text-decoration: none; color: #fff; background: rgba(255,255,255,0.08); font-weight: 600; transition: 0.2s ease;">Dashboard</a>
            <a href="rekap_pemilihan.php" style="display: block; padding: 12px 14px; border-radius: 10px; text-decoration: none; color: #fff; background: rgba(255,255,255,0.18); font-weight: 600; transition: 0.2s ease;">Rekap Pemilihan</a>
            <a href="manajemen_kandidat.php" style="display: block; padding: 12px 14px; border-radius: 10px; text-decoration: none; color: #fff; background: rgba(255,255,255,0.08); font-weight: 600; transition: 0.2s ease;">Manajemen Kandidat</a>
            <a href="manajemen_user.php" style="display: block; padding: 12px 14px; border-radius: 10px; text-decoration: none; color: #fff; background: rgba(255,255,255,0.08); font-weight: 600; transition: 0.2s ease;">Manajemen User</a>
        </nav>
        <a href="../../logout.php" style="display: block; padding: 12px 14px; border-radius: 10px; text-decoration: none; color: #fff; background: #d95b5b; font-weight: 600; margin-top: auto;">Logout</a>
    </div>

    <!-- Main Content Margin -->
    <div style="margin-left: 280px;">

    <!-- Back Button -->
    <div style="text-align: center; margin-bottom: 20px; display: none;">
        <a href="kesiswaan.php" style="display: inline-block; padding: 10px 20px; background: #007BFF; color: white; text-decoration: none; border-radius: 5px;">Kembali ke Kesiswaan</a>
    </div>

    <div class="section-title">Daftar Siswa & Pilihan</div>
    <div class="table-responsive">
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Siswa</th>
                <th>NIS</th>
                <th>Kelas ID</th>
                <th>Pilihan OSIS</th>
                <th>Pilihan MPK</th>
                <th>Pilihan Satgas</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $no = 1;
            $found = false;
            if ($result && $result->num_rows > 0) {
                $result->data_seek(0);
                while($row = $result->fetch_assoc()): 
                    $found = true;
                    $has_vote = !empty($row['osis']) || !empty($row['mpk']) || !empty($row['satgas']);
                ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                        <td><?= htmlspecialchars($row['nis']) ?></td>
                        <td><?= htmlspecialchars($row['nama_kelas'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($row['osis'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($row['mpk'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($row['satgas'] ?? '-') ?></td>
                        <td>
                            <?php if ($has_vote): ?>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Yakin reset vote untuk <?= htmlspecialchars($row['nama_siswa']) ?>?');">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                    <input type="hidden" name="action" value="reset">
                                    <input type="hidden" name="id_siswa" value="<?= $row['id_siswa'] ?>">
                                    <button type="submit" class="btn-danger">Reset</button>
                                </form>
                            <?php else: ?>
                                <span style="color: #6c757d; font-size: 12px;">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; 
            } elseif (!$result) {
                // Tampilkan error jika query gagal
                echo '<tr><td colspan="8" style="text-align: center; color: #dc3545;">Error: Gagal mengambil data siswa - ' . $conn->error . '</td></tr>';
            }
            ?>
        </tbody>
    </table>
    </div>
    <?php if (!$found && $result): ?>
        <p style="text-align: center; color: #666; margin-top: 20px;">Tidak ada siswa ditemukan.</p>
    <?php endif; ?>

</div>
</div> <!-- Close main content margin -->

<style>
.btn-danger {
    background: #dc3545;
    color: white;
    border: none;
    padding: 5px 10px;
    border-radius: 3px;
    cursor: pointer;
    font-size: 12px;
}
.btn-danger:hover {
    background: #c82333;
}
</style>

</body>
</html>
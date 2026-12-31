<?php
session_start();
include '../../config/koneksi.php';
require_once '../../includes/fisik_riwayat_helper.php';

if (!isset($_SESSION['login_siswa'])) {
    header("Location: ../../login_siswa.php");
    exit;
}

$id_siswa = $_SESSION['siswa_id'];
$nama_siswa = $_SESSION['nama_siswa'];

// Ambil data fisik yang sudah ada jika ada
$stmt = $conn->prepare("SELECT * FROM fisik_siswa WHERE id_siswa = ?");
$stmt->bind_param("i", $id_siswa);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();

// Beberapa instalasi masih menggunakan tabel fisik_siswa versi lama.
// Deteksi kolom yang tersedia agar penyimpanan tetap berjalan tanpa error.
$fisik_columns = [];
$columns_result = $conn->query("SHOW COLUMNS FROM fisik_siswa");
while ($columns_result && $column = $columns_result->fetch_assoc()) {
    $fisik_columns[$column['Field']] = true;
}
$has_detail_fisik = isset(
    $fisik_columns['id_guru'],
    $fisik_columns['tanggal_lahir'],
    $fisik_columns['umur'],
    $fisik_columns['imt'],
    $fisik_columns['kategori_imt']
);

$success = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tanggal_lahir = $_POST['tanggal_lahir'];
    $tinggi_badan = $_POST['tinggi_badan'];
    $berat_badan = $_POST['berat_badan'];
    
    // Hitung IMT (MIT)
    $tinggi_m = $tinggi_badan / 100;
    $imt = $berat_badan / ($tinggi_m * $tinggi_m);
    
    // Tentukan kategori IMT
    if ($imt < 18.5) {
        $kategori_imt = "Berat badan kurang";
    } elseif ($imt < 25) {
        $kategori_imt = "Berat badan normal";
    } elseif ($imt < 30) {
        $kategori_imt = "Berat badan berlebih";
    } else {
        $kategori_imt = "Obesitas";
    }
    
    // Hitung umur dari tanggal lahir
    $tgl_lahir = new DateTime($tanggal_lahir);
    $sekarang = new DateTime();
    $umur = $sekarang->diff($tgl_lahir)->y;
    
    if ($has_detail_fisik) {
        // Ambil id_guru pertama yang ada (agar memenuhi constraint foreign key).
        $guru_result = $conn->query("SELECT id_guru FROM guru LIMIT 1");
        $default_id_guru = 1;
        if ($guru_result && $guru_row = $guru_result->fetch_assoc()) {
            $default_id_guru = $guru_row['id_guru'];
        }

        if ($result->num_rows > 0) {
            $update_stmt = $conn->prepare("UPDATE fisik_siswa SET tanggal_lahir = ?, umur = ?, tinggi_badan = ?, berat_badan = ?, imt = ?, kategori_imt = ? WHERE id_siswa = ?");
            $update_stmt->bind_param("sddddsi", $tanggal_lahir, $umur, $tinggi_badan, $berat_badan, $imt, $kategori_imt, $id_siswa);
        } else {
            $update_stmt = $conn->prepare("INSERT INTO fisik_siswa (id_siswa, id_guru, tanggal_lahir, umur, tinggi_badan, berat_badan, imt, kategori_imt) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $update_stmt->bind_param("iisiddds", $id_siswa, $default_id_guru, $tanggal_lahir, $umur, $tinggi_badan, $berat_badan, $imt, $kategori_imt);
        }
    } else {
        // Skema lama hanya menyimpan tinggi dan berat badan.
        if ($result->num_rows > 0) {
            $update_stmt = $conn->prepare("UPDATE fisik_siswa SET tinggi_badan = ?, berat_badan = ? WHERE id_siswa = ?");
            $update_stmt->bind_param("ddi", $tinggi_badan, $berat_badan, $id_siswa);
        } else {
            $update_stmt = $conn->prepare("INSERT INTO fisik_siswa (id_siswa, tinggi_badan, berat_badan) VALUES (?, ?, ?)");
            $update_stmt->bind_param("idd", $id_siswa, $tinggi_badan, $berat_badan);
        }
    }

    if (!$update_stmt || !$update_stmt->execute()) {
        $success = "Gagal menyimpan data fisik: " . htmlspecialchars($conn->error);
    } else {
        $success = "Data fisik berhasil disimpan!";
        fisik_riwayat_save_snapshot($conn, $id_siswa, $tinggi_badan, $berat_badan, $imt, $kategori_imt, '');
    }
    // Refresh data
    $stmt = $conn->prepare("SELECT * FROM fisik_siswa WHERE id_siswa = ?");
    $stmt->bind_param("i", $id_siswa);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cek Kondisi Fisik</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
body { background: #eafaf7; min-height: 100vh; display: flex; }
.sidebar {
    width: 260px; background: linear-gradient(180deg, #0b6e63 0%, #0a4d46 100%);
    color: #fff; padding: 24px 18px; display: flex; flex-direction: column; gap: 20px;
}
.brand { font-size: 1.4rem; font-weight: 700; margin-bottom: 12px; }
.nav-group { display: flex; flex-direction: column; gap: 10px; }
.nav-item {
    display: block; padding: 12px 14px; border-radius: 10px; text-decoration: none; color: #fff;
    background: rgba(255,255,255,0.08); font-weight: 600; transition: 0.2s ease;
}
.nav-item:hover, .nav-item.active { background: rgba(255,255,255,0.18); }
.nav-item.logout { background: #d95b5b; margin-top: 12px; }
.main {
    flex: 1; padding: 30px;
}
.topbar {
    background: #fff; border-radius: 16px; padding: 22px 28px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08);
    margin-bottom: 24px;
}
.topbar h1 { margin: 0; color: #0d544d; font-size: 2rem; }
.topbar p { margin: 8px 0 0; color: #5b6b6a; }
.form-container {
    background: #fff; border-radius: 16px; padding: 30px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08);
    max-width: 600px; margin: 0 auto;
}
.success { background: #d4edda; color: #155724; padding: 15px; border-radius: 8px; margin-bottom: 20px; text-align: center; }
.form-group { margin-bottom: 20px; }
.form-group label { display: block; margin-bottom: 8px; color: #333; font-weight: 600; }
.form-group input { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 16px; }
.btn-submit {
    width: 100%; padding: 14px; background: #0b6e63; color: #fff; border: none; border-radius: 10px;
    font-size: 16px; font-weight: 600; cursor: pointer; transition: background 0.2s;
}
.btn-submit:hover { background: #0a4d46; }
.result-imt { margin-top: 30px; padding: 20px; background: #f8f9fa; border-radius: 10px; }
.result-imt h3 { color: #0d544d; margin-bottom: 15px; }
@media (max-width: 768px) {
    body { flex-direction: column; }
    .sidebar { width: 100%; }
    .main { padding: 18px; }
    .topbar h1 { font-size: 1.6rem; }
}
</style>
</head>
<body>
    <aside class="sidebar">
        <div class="brand">OSIS Dashboard</div>
        <nav class="nav-group">
            <a href="dashboard.php" class="nav-item">Dashboard</a>
            <a href="pemilihan.php?kategori=osis" class="nav-item">Pemilihan Ketua OSIS</a>
            <a href="pemilihan.php?kategori=mpk" class="nav-item">Pemilihan MPK</a>
            <a href="pemilihan.php?kategori=satgas" class="nav-item">Pemilihan Satgas</a>
            <a href="cek_fisik.php" class="nav-item active">Cek Kondisi Fisik</a>
            <a href="../../logout_siswa.php" class="nav-item logout">Logout</a>
        </nav>
    </aside>

    <main class="main">
        <div class="topbar">
            <h1>Cek Kondisi Fisik, <?= htmlspecialchars($nama_siswa) ?>!</h1>
            <p>Isi data kondisi fisikmu untuk melihat hasil kalkulasi IMT (Indeks Massa Tubuh)</p>
        </div>

        <div class="form-container">
            <?php if ($success): ?>
                <div class="success"><?= $success ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="tanggal_lahir">Tanggal Lahir</label>
                    <input type="date" id="tanggal_lahir" name="tanggal_lahir" value="<?= $row['tanggal_lahir'] ?? '' ?>" required>
                </div>

                <div class="form-group">
                    <label for="tinggi_badan">Tinggi Badan (cm)</label>
                    <input type="number" step="0.1" id="tinggi_badan" name="tinggi_badan" value="<?= $row['tinggi_badan'] ?? '' ?>" placeholder="Contoh: 170.5" required>
                </div>

                <div class="form-group">
                    <label for="berat_badan">Berat Badan (kg)</label>
                    <input type="number" step="0.1" id="berat_badan" name="berat_badan" value="<?= $row['berat_badan'] ?? '' ?>" placeholder="Contoh: 65.5" required>
                </div>

                <button type="submit" class="btn-submit">Simpan & Hitung IMT</button>
            </form>

            <?php if (!empty($row['imt']) || ($success && isset($imt))): ?>
                <div class="result-imt">
                    <h3>Hasil Perhitungan IMT</h3>
                    <p><strong>Umur:</strong> <?= $row['umur'] ?? $umur ?> tahun</p>
                    <p><strong>Tinggi Badan:</strong> <?= $row['tinggi_badan'] ?> cm</p>
                    <p><strong>Berat Badan:</strong> <?= $row['berat_badan'] ?> kg</p>
                    <p><strong>Skor IMT:</strong> <?= number_format($row['imt'] ?? $imt, 2) ?></p>
                    <p><strong>Kategori:</strong> <?= $row['kategori_imt'] ?? $kategori_imt ?></p>
                </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
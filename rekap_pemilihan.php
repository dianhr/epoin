<?php
session_start();
include 'config/koneksi.php';

// Search parameter
$search = trim($_GET['search'] ?? '');

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";

// pastikan hanya admin yang bisa mengakses
//if (!isset($_SESSION['login_admin'])) {
//    header("Location: login.php");
//    exit;
//}

// Reset Vote Handler
if (isset($_POST['action']) && $_POST['action'] == 'reset') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "❌ Token CSRF tidak valid.";
    } else {
        $id_siswa = intval($_POST['id_siswa']);

        $stmt = $conn->prepare("DELETE FROM tb_pemilihan WHERE id_siswa = ?");
        $stmt->bind_param("i", $id_siswa);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $message = "✅ Vote siswa berhasil direset!";
            // Regenerate CSRF token
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        } else {
            $message = "❌ Tidak ada vote untuk direset atau gagal: " . $stmt->error;
        }
    }
}

// ambil daftar siswa dan pilihan OSIS, MPK & SATGAS
if (!empty($search)) {
    $stmt = $conn->prepare("SELECT s.id_siswa, s.nama_siswa, s.nis, s.id_kelas, 
                                   p.osis, p.mpk, p.satgas
                            FROM tb_siswa s
                            LEFT JOIN tb_pemilihan p ON s.id_siswa = p.id_siswa
                            WHERE s.nama_siswa LIKE ? OR s.nis LIKE ?
                            ORDER BY s.nama_siswa ASC");
    $search_param = "%$search%";
    $stmt->bind_param("ss", $search_param, $search_param);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $query = "SELECT s.id_siswa, s.nama_siswa, s.nis, s.id_kelas, 
                     p.osis, p.mpk, p.satgas
              FROM tb_siswa s
              LEFT JOIN tb_pemilihan p ON s.id_siswa = p.id_siswa
              ORDER BY s.nama_siswa ASC";
    $result = $conn->query($query);
}

// Hitung jumlah suara tiap kandidat OSIS, MPK & SATGAS (sinkron dengan tb_kandidat)
$message = "";

// OSIS
$osis_candidates = $conn->query("SELECT nama_kandidat FROM tb_kandidat WHERE kategori='OSIS' ORDER BY nama_kandidat");
if (!$osis_candidates) {
    $message = "❌ Error mengambil kandidat OSIS: " . $conn->error;
} else {
    $votes_osis = [];
    while($cand = $osis_candidates->fetch_assoc()) {
        $votes_osis[$cand['nama_kandidat']] = 0;
    }
    // Hitung suara
    $query_votes_osis = "SELECT osis FROM tb_pemilihan WHERE osis IS NOT NULL AND osis != ''";
    $res_votes_osis = $conn->query($query_votes_osis);
    if ($res_votes_osis) {
        while($row = $res_votes_osis->fetch_assoc()) {
            if (isset($votes_osis[$row['osis']])) {
                $votes_osis[$row['osis']]++;
            }
        }
    }
}

// MPK
$mpk_candidates = $conn->query("SELECT nama_kandidat FROM tb_kandidat WHERE kategori='MPK' ORDER BY nama_kandidat");
if (!$mpk_candidates) {
    $message = "❌ Error mengambil kandidat MPK: " . $conn->error;
} else {
    $votes_mpk = [];
    while($cand = $mpk_candidates->fetch_assoc()) {
        $votes_mpk[$cand['nama_kandidat']] = 0;
    }
    // Hitung suara
    $query_votes_mpk = "SELECT mpk FROM tb_pemilihan WHERE mpk IS NOT NULL AND mpk != ''";
    $res_votes_mpk = $conn->query($query_votes_mpk);
    if ($res_votes_mpk) {
        while($row = $res_votes_mpk->fetch_assoc()) {
            if (isset($votes_mpk[$row['mpk']])) {
                $votes_mpk[$row['mpk']]++;
            }
        }
    }
}

// SATGAS
$satgas_candidates = $conn->query("SELECT nama_kandidat FROM tb_kandidat WHERE kategori='SATGAS' ORDER BY nama_kandidat");
if (!$satgas_candidates) {
    $message = "❌ Error mengambil kandidat SATGAS: " . $conn->error;
} else {
    $votes_satgas = [];
    while($cand = $satgas_candidates->fetch_assoc()) {
        $votes_satgas[$cand['nama_kandidat']] = 0;
    }
    // Hitung suara
    $query_votes_satgas = "SELECT satgas FROM tb_pemilihan WHERE satgas IS NOT NULL AND satgas != ''";
    $res_votes_satgas = $conn->query($query_votes_satgas);
    if ($res_votes_satgas) {
        while($row = $res_votes_satgas->fetch_assoc()) {
            if (isset($votes_satgas[$row['satgas']])) {
                $votes_satgas[$row['satgas']]++;
            }
        }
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
.container { max-width: 1000px; margin: auto; background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
h2 { text-align: center; margin-bottom: 20px; color: #333; }
table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
th, td { padding: 10px; border: 1px solid #ddd; text-align: left; font-size: 14px; }
th { background: #007BFF; color: #fff; }
tr:nth-child(even) { background: #f9f9f9; }
.section-title { font-weight: bold; margin-top: 20px; margin-bottom: 10px; font-size: 16px; }
</style>
</head>
<body>
<div class="container">
    <h2>Rekap Pemilihan OSIS, MPK & Satgas</h2>

    <?php if ($message): ?>
        <div style="text-align: center; margin-bottom: 20px; padding: 10px; border-radius: 5px; <?= strpos($message, '✅') !== false ? 'background: #d4edda; color: #155724; border: 1px solid #c3e6cb;' : 'background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb;' ?>"><?= $message ?></div>
    <?php endif; ?>

    <!-- Search Form -->
    <form method="GET" style="margin-bottom: 20px; text-align: center;">
        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari nama atau NIS siswa..." style="padding: 8px; width: 300px; border: 1px solid #ddd; border-radius: 5px;">
        <button type="submit" style="padding: 8px 15px; background: #007BFF; color: white; border: none; border-radius: 5px; margin-left: 10px; cursor: pointer;">Cari</button>
        <a href="rekap_pemilihan.php" style="margin-left: 10px; padding: 8px 15px; background: #6c757d; color: white; text-decoration: none; border-radius: 5px;">Reset</a>
    </form>

    <!-- Back Button -->
    <div style="text-align: center; margin-bottom: 20px;">
        <a href="kesiswaan.php" style="display: inline-block; padding: 10px 20px; background: #007BFF; color: white; text-decoration: none; border-radius: 5px;">Kembali ke Kesiswaan</a>
    </div>

    <div class="section-title">Daftar Siswa & Pilihan</div>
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
            $result->data_seek(0);
            $no = 1;
            $found = false;
            while($row = $result->fetch_assoc()): 
                $found = true;
                $has_vote = !empty($row['osis']) || !empty($row['mpk']) || !empty($row['satgas']);
            ?>
                <tr>
                    <td><?= $no++ ?></td>
                    <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                    <td><?= htmlspecialchars($row['nis']) ?></td>
                    <td><?= htmlspecialchars($row['id_kelas']) ?></td>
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
            <?php endwhile; ?>
        </tbody>
    </table>
    <?php if (!$found): ?>
        <p style="text-align: center; color: #666; margin-top: 20px;">Tidak ada siswa ditemukan.</p>
    <?php endif; ?>

    <?php if (isset($error_osis)): ?>
        <div style="color: red; text-align: center; margin-bottom: 20px;"><?= $error_osis ?></div>
    <?php endif; ?>

    <div class="section-title">Jumlah Suara OSIS</div>
    <?php if (!empty($votes_osis)): ?>
    <table>
        <thead>
            <tr>
                <th>Kandidat OSIS</th>
                <th>Jumlah Suara</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($votes_osis as $kandidat => $jumlah): ?>
            <tr>
                <td><?= htmlspecialchars($kandidat) ?></td>
                <td><?= $jumlah ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
        <p style="text-align:center; color:#666;">Belum ada kandidat untuk OSIS.</p>
    <?php endif; ?>

    <?php if (isset($error_mpk)): ?>
        <div style="color: red; text-align: center; margin-bottom: 20px;"><?= $error_mpk ?></div>
    <?php endif; ?>

    <div class="section-title">Jumlah Suara MPK</div>
    <?php if (!empty($votes_mpk)): ?>
    <table>
        <thead>
            <tr>
                <th>Kandidat MPK</th>
                <th>Jumlah Suara</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($votes_mpk as $kandidat => $jumlah): ?>
            <tr>
                <td><?= htmlspecialchars($kandidat) ?></td>
                <td><?= $jumlah ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
        <p style="text-align:center; color:#666;">Belum ada kandidat untuk MPK.</p>
    <?php endif; ?>

    <?php if (isset($error_satgas)): ?>
        <div style="color: red; text-align: center; margin-bottom: 20px;"><?= $error_satgas ?></div>
    <?php endif; ?>

    <div class="section-title">Jumlah Suara Satgas</div>
    <?php if (!empty($votes_satgas)): ?>
    <table>
        <thead>
            <tr>
                <th>Kandidat Satgas</th>
                <th>Jumlah Suara</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($votes_satgas as $kandidat => $jumlah): ?>
            <tr>
                <td><?= htmlspecialchars($kandidat) ?></td>
                <td><?= $jumlah ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
        <p style="text-align:center; color:#666;">Belum ada kandidat untuk Satgas.</p>
    <?php endif; ?>

</div>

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

<?php
session_start();
include 'config/koneksi.php';



$message = "";

// Hitung total pemilih
$total_pemilih_osis_query = $conn->query("SELECT COUNT(DISTINCT id_siswa) as total FROM tb_pemilihan WHERE osis IS NOT NULL AND osis != ''");
if (!$total_pemilih_osis_query) {
    $message .= "❌ Error total pemilih OSIS: " . $conn->error . "<br>";
}
$total_pemilih_osis = $total_pemilih_osis_query ? $total_pemilih_osis_query->fetch_assoc()['total'] ?? 0 : 0;

$total_pemilih_mpk_query = $conn->query("SELECT COUNT(DISTINCT id_siswa) as total FROM tb_pemilihan WHERE mpk IS NOT NULL AND mpk != ''");
if (!$total_pemilih_mpk_query) {
    $message .= "❌ Error total pemilih MPK: " . $conn->error . "<br>";
}
$total_pemilih_mpk = $total_pemilih_mpk_query ? $total_pemilih_mpk_query->fetch_assoc()['total'] ?? 0 : 0;

// Rekap suara OSIS dengan semua kandidat (bahkan 0 suara)
$votes_osis = [];
$stmt = $conn->prepare("SELECT k.nama_kandidat, k.foto, COALESCE(COUNT(p.osis), 0) as jumlah FROM tb_kandidat k LEFT JOIN tb_pemilihan p ON k.nama_kandidat = p.osis WHERE k.kategori = 'OSIS' GROUP BY k.nama_kandidat, k.foto ORDER BY jumlah DESC");
if (!$stmt->execute()) {
    $message .= "❌ Error query OSIS: " . $stmt->error . "<br>";
} else {
    $result = $stmt->get_result();
    while($row = $result->fetch_assoc()){
        $votes_osis[$row['nama_kandidat']] = [
            'jumlah' => $row['jumlah'],
            'persentase' => $total_pemilih_osis > 0 ? round(($row['jumlah'] / $total_pemilih_osis) * 100, 1) : 0,
            'foto' => $row['foto'] ? $row['foto'] : ''
        ];
    }
}

// Rekap suara MPK dengan semua kandidat (bahkan 0 suara)
$votes_mpk = [];
$stmt = $conn->prepare("SELECT k.nama_kandidat, k.foto, COALESCE(COUNT(p.mpk), 0) as jumlah FROM tb_kandidat k LEFT JOIN tb_pemilihan p ON k.nama_kandidat = p.mpk WHERE k.kategori = 'MPK' GROUP BY k.nama_kandidat, k.foto ORDER BY jumlah DESC");
if (!$stmt->execute()) {
    $message .= "❌ Error query MPK: " . $stmt->error . "<br>";
} else {
    $result = $stmt->get_result();
    while($row = $result->fetch_assoc()){
        $votes_mpk[$row['nama_kandidat']] = [
            'jumlah' => $row['jumlah'],
            'persentase' => $total_pemilih_mpk > 0 ? round(($row['jumlah'] / $total_pemilih_mpk) * 100, 1) : 0,
            'foto' => $row['foto'] ? $row['foto'] : ''
        ];
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Rekap Suara OSIS & MPK</title>
<style>
body { font-family: Arial, sans-serif; background: #f0f4f8; padding: 20px; }
.container { max-width: 600px; margin: auto; background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
h2 { text-align: center; margin-bottom: 20px; color: #333; }
table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
th, td { padding: 10px; border: 1px solid #ddd; text-align: left; }
th { background: #007BFF; color: #fff; }
tr:nth-child(even) { background: #f9f9f9; }
.section-title { font-weight: bold; margin-top: 20px; margin-bottom: 10px; font-size: 16px; }
</style>
</head>
<body>
<div class="container">
    <h2>Rekapitulasi Suara Pemilihan</h2>
    <a href="kesiswaan.php" style="display: inline-block; margin-bottom: 20px; padding: 8px 16px; background: #6c757d; color: #fff; text-decoration: none; border-radius: 5px;">Kembali ke Admin Panel</a>

    <?php if ($message): ?>
        <div style="color: red; text-align: center; margin-bottom: 20px;"><?= $message ?></div>
    <?php endif; ?>

    <div class="section-title">Jumlah Suara OSIS (Total Pemilih: <?= $total_pemilih_osis ?>)</div>
    <?php if (!empty($votes_osis)): ?>
    <table>
        <thead>
            <tr>
                <th>Foto</th>
                <th>Kandidat</th>
                <th>Jumlah Suara</th>
                <th>Persentase</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($votes_osis as $kandidat => $data): ?>
            <tr>
                <td><?php if ($data['foto']): ?><img src="<?= htmlspecialchars($data['foto']) ?>" alt="Foto <?= htmlspecialchars($kandidat) ?>" width="50" height="50" style="border-radius: 50%; object-fit: cover;"><?php else: ?>—<?php endif; ?></td>
                <td><?= htmlspecialchars($kandidat) ?></td>
                <td><?= $data['jumlah'] ?></td>
                <td><?= $data['persentase'] ?>%</td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
        <p style="text-align:center; color:#666;">Belum ada kandidat untuk OSIS.</p>
    <?php endif; ?>

    <div class="section-title">Jumlah Suara MPK (Total Pemilih: <?= $total_pemilih_mpk ?>)</div>
    <?php if (!empty($votes_mpk)): ?>
    <table>
        <thead>
            <tr>
                <th>Foto</th>
                <th>Kandidat</th>
                <th>Jumlah Suara</th>
                <th>Persentase</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($votes_mpk as $kandidat => $data): ?>
            <tr>
                <td><?php if ($data['foto']): ?><img src="<?= htmlspecialchars($data['foto']) ?>" alt="Foto <?= htmlspecialchars($kandidat) ?>" width="50" height="50" style="border-radius: 50%; object-fit: cover;"><?php else: ?>—<?php endif; ?></td>
                <td><?= htmlspecialchars($kandidat) ?></td>
                <td><?= $data['jumlah'] ?></td>
                <td><?= $data['persentase'] ?>%</td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
        <p style="text-align:center; color:#666;">Belum ada kandidat untuk MPK.</p>
    <?php endif; ?>

    <?php
    // Hitung total pemilih SATGAS
    $total_pemilih_satgas_query = $conn->query("SELECT COUNT(DISTINCT id_siswa) as total FROM tb_pemilihan WHERE satgas IS NOT NULL AND satgas != ''");
    if (!$total_pemilih_satgas_query) {
        $message .= "❌ Error total pemilih SATGAS: " . $conn->error . "<br>";
    }
    $total_pemilih_satgas = $total_pemilih_satgas_query ? $total_pemilih_satgas_query->fetch_assoc()['total'] ?? 0 : 0;

    // Rekap suara SATGAS dengan semua kandidat (bahkan 0 suara)
    $votes_satgas = [];
    $stmt = $conn->prepare("SELECT k.nama_kandidat, k.foto, COALESCE(COUNT(p.satgas), 0) as jumlah FROM tb_kandidat k LEFT JOIN tb_pemilihan p ON k.nama_kandidat = p.satgas WHERE k.kategori = 'SATGAS' GROUP BY k.nama_kandidat, k.foto ORDER BY jumlah DESC");
    if (!$stmt->execute()) {
        $message .= "❌ Error query SATGAS: " . $stmt->error . "<br>";
    } else {
        $result = $stmt->get_result();
        while($row = $result->fetch_assoc()){
            $votes_satgas[$row['nama_kandidat']] = [
                'jumlah' => $row['jumlah'],
                'persentase' => $total_pemilih_satgas > 0 ? round(($row['jumlah'] / $total_pemilih_satgas) * 100, 1) : 0,
                'foto' => $row['foto'] ? $row['foto'] : ''
            ];
        }
    }
    ?>

    <div class="section-title">Jumlah Suara Satgas (Total Pemilih: <?= $total_pemilih_satgas ?>)</div>
    <?php if (!empty($votes_satgas)): ?>
    <table>
        <thead>
            <tr>
                <th>Foto</th>
                <th>Kandidat</th>
                <th>Jumlah Suara</th>
                <th>Persentase</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($votes_satgas as $kandidat => $data): ?>
            <tr>
                <td><?php if ($data['foto']): ?><img src="<?= htmlspecialchars($data['foto']) ?>" alt="Foto <?= htmlspecialchars($kandidat) ?>" width="50" height="50" style="border-radius: 50%; object-fit: cover;"><?php else: ?>—<?php endif; ?></td>
                <td><?= htmlspecialchars($kandidat) ?></td>
                <td><?= $data['jumlah'] ?></td>
                <td><?= $data['persentase'] ?>%</td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
        <p style="text-align:center; color:#666;">Belum ada kandidat untuk Satgas.</p>
    <?php endif; ?>

</div>
</body>
</html>

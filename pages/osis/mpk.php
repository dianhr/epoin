<?php
session_start();
include 'config/koneksi.php';

if (
    empty($_SESSION['login_siswa']) ||
    empty($_SESSION['student_login_verified']) ||
    !in_array($_SESSION['level'] ?? '', ['siswa', 'km'], true) ||
    empty($_SESSION['siswa_id'])
) {
    header("Location: login_siswa.php");
    exit;
}

$id_siswa = $_SESSION['siswa_id'];
$success = "";
$already_voted = false;

// daftar kandidat MPK
$kandidat_mpk = [
    ['nama' => 'siswa4', 'foto' => 'kandidat_mpk/siswa4.jpg'],
    ['nama' => 'siswa5', 'foto' => 'kandidat_mpk/siswa5.jpg'],
    ['nama' => 'siswa6', 'foto' => 'kandidat_mpk/siswa6.jpg']
];

// cek apakah siswa sudah memilih MPK
$stmt = $conn->prepare("SELECT mpk FROM tb_pemilihan WHERE id_siswa = ?");
$stmt->bind_param("i", $id_siswa);
$stmt->execute();
$result = $stmt->get_result();
$pemilihan_mpk = $result->fetch_assoc()['mpk'] ?? '';

if($pemilihan_mpk){
    $already_voted = true; // sudah memilih
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$already_voted) {
    $pilihan_mpk = $_POST['mpk'];

    if ($pemilihan_mpk) {
        $stmt = $conn->prepare("UPDATE tb_pemilihan SET mpk = ? WHERE id_siswa = ?");
        $stmt->bind_param("si", $pilihan_mpk, $id_siswa);
        $stmt->execute();
    } else {
        $stmt = $conn->prepare("INSERT INTO tb_pemilihan (id_siswa, mpk) VALUES (?, ?)");
        $stmt->bind_param("is", $id_siswa, $pilihan_mpk);
        $stmt->execute();
    }

    $success = "Pilihan MPK berhasil disimpan!";
    $already_voted = true;
    $pemilihan_mpk = $pilihan_mpk;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pemilihan MPK</title>
<style>
* { box-sizing: border-box; margin:0; padding:0; font-family: Arial, sans-serif; }
body { background: #f0f4f8; padding: 20px 0; display: flex; justify-content: center; }
.container { width: 95%; max-width: 600px; background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
h2 { text-align: center; margin-bottom: 20px; color: #333; }
.success { color: green; text-align: center; margin-bottom: 15px; }
.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 15px; }
.kandidat { background: #f9f9f9; border-radius: 12px; padding: 10px; text-align: center; transition: transform 0.2s; }
.kandidat:hover { transform: scale(1.05); }
.kandidat img { width: 80px; height: 80px; border-radius: 50%; object-fit: cover; margin-bottom: 8px; }
.kandidat label { font-size: 14px; display: block; cursor: pointer; }
button { width: 100%; padding: 12px; background: #007BFF; color: #fff; border: none; border-radius: 8px; font-size: 16px; margin-top: 15px; cursor: pointer; }
button:hover { background: #0056b3; }
.disabled { opacity: 0.6; cursor: not-allowed; }
</style>
</head>
<body>
<div class="container">
    <h2>Pemilihan MPK</h2>
    <?php if ($success) echo "<p class='success'>$success</p>"; ?>
    <?php if ($error_msg) echo "<p style='text-align:center; color:red;'>$error_msg</p>"; ?>
    <?php if ($already_voted && !$success) echo "<p style='text-align:center; color:red;'>Anda sudah melakukan voting MPK, tidak bisa memilih lagi.</p>"; ?>
    <form method="POST">
        <div class="grid">
        <?php if ($kandidat_mpk_result && $kandidat_mpk_result->num_rows > 0): ?>
            <?php while($k = $kandidat_mpk_result->fetch_assoc()): ?>
            <div class="kandidat">
                    <img src="<?= htmlspecialchars($k['foto']) ?>" alt="<?= htmlspecialchars($k['nama_kandidat']) ?>">
                <label>
                        <input type="radio" name="mpk" value="<?= htmlspecialchars($k['nama_kandidat']) ?>" 
                        <?= ($pemilihan_mpk == $k['nama_kandidat']) ? 'checked' : '' ?> 
                        <?= $already_voted ? 'disabled' : 'required' ?>>
                        <?= htmlspecialchars($k['nama_kandidat']) ?>
                </label>
            </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p style="text-align:center; color:#666;">Belum ada kandidat untuk MPK.</p>
        <?php endif; ?>
        </div>
        <button type="submit" <?= $already_voted ? 'disabled class="disabled"' : '' ?>>Simpan Pilihan</button>
    </form>
    <p style="text-align:center; margin-top:15px;"><a href="../../dashboard_siswa.php">Kembali ke Dashboard</a></p>
</div>
</body>
</html>

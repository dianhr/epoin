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

// daftar kandidat OSIS
$kandidat_osis = [
    ['nama' => 'siswa1', 'foto' => 'kandidat_osis/siswa1.jpg'],
    ['nama' => 'siswa2', 'foto' => 'kandidat_osis/siswa2.jpg'],
    ['nama' => 'siswa3', 'foto' => 'kandidat_osis/siswa3.jpg']
];

// cek apakah siswa sudah memilih OSIS
$stmt = $conn->prepare("SELECT osis FROM tb_pemilihan WHERE id_siswa = ?");
$stmt->bind_param("i", $id_siswa);
$stmt->execute();
$result = $stmt->get_result();
$pemilihan_osis = $result->fetch_assoc()['osis'] ?? '';

if($pemilihan_osis){
    $already_voted = true; // siswa sudah memilih
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$already_voted) {
    $pilihan_osis = $_POST['osis'];

    if ($pemilihan_osis) {
        $stmt = $conn->prepare("UPDATE tb_pemilihan SET osis = ? WHERE id_siswa = ?");
        $stmt->bind_param("si", $pilihan_osis, $id_siswa);
        $stmt->execute();
    } else {
        $stmt = $conn->prepare("INSERT INTO tb_pemilihan (id_siswa, osis) VALUES (?, ?)");
        $stmt->bind_param("is", $id_siswa, $pilihan_osis);
        $stmt->execute();
    }

    $success = "Pilihan OSIS berhasil disimpan!";
    $already_voted = true;
    $pemilihan_osis = $pilihan_osis;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pemilihan OSIS</title>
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
    <h2>Pemilihan OSIS</h2>
    <?php if($success) echo "<p class='success'>$success</p>"; ?>
    <?php if($already_voted) echo "<p style='text-align:center; color:red;'>Anda sudah melakukan voting OSIS, tidak bisa memilih lagi.</p>"; ?>
    <form method="POST">
        <div class="grid">
        <?php foreach($kandidat_osis as $k): ?>
            <div class="kandidat">
                <img src="<?php echo $k['foto']; ?>" alt="<?php echo $k['nama']; ?>">
                <label>
                    <input type="radio" name="osis" value="<?php echo $k['nama']; ?>" 
                    <?php echo ($pemilihan_osis == $k['nama']) ? 'checked' : ''; ?> <?php echo $already_voted ? 'disabled' : 'required'; ?>>
                    <?php echo $k['nama']; ?>
                </label>
            </div>
        <?php endforeach; ?>
        </div>
        <button type="submit" <?php echo $already_voted ? 'disabled class="disabled"' : ''; ?>>Simpan Pilihan</button>
    </form>
    <p style="text-align:center; margin-top:15px;"><a href="../../dashboard_siswa.php">Kembali ke Dashboard</a></p>
</div>
</body>
</html>

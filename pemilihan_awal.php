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

// Kandidat OSIS & MPK
$kandidat_osis = [
    ['nama' => 'siswa1', 'foto' => 'kandidat_osis/siswa1.jpg'],
    ['nama' => 'siswa2', 'foto' => 'kandidat_osis/siswa2.jpg'],
    ['nama' => 'siswa3', 'foto' => 'kandidat_osis/siswa3.jpg']
];
$kandidat_mpk = [
    ['nama' => 'siswa4', 'foto' => 'kandidat_mpk/siswa4.jpg'],
    ['nama' => 'siswa5', 'foto' => 'kandidat_mpk/siswa5.jpg'],
    ['nama' => 'siswa6', 'foto' => 'kandidat_mpk/siswa6.jpg']
];

// Ambil pilihan sebelumnya
$stmt = $conn->prepare("SELECT osis, mpk FROM tb_pemilihan WHERE id_siswa = ?");
$stmt->bind_param("i", $id_siswa);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$pemilihan_osis = $row['osis'] ?? '';
$pemilihan_mpk = $row['mpk'] ?? '';

$already_voted_osis = !empty($pemilihan_osis);
$already_voted_mpk  = !empty($pemilihan_mpk);

// Proses submit OSIS
if (isset($_POST['submit_osis']) && !$already_voted_osis) {
    $pilihan_osis = $_POST['osis'] ?? null;
    if ($row) {
        $stmt = $conn->prepare("UPDATE tb_pemilihan SET osis = ? WHERE id_siswa = ?");
        $stmt->bind_param("si", $pilihan_osis, $id_siswa);
        $stmt->execute();
    } else {
        $stmt = $conn->prepare("INSERT INTO tb_pemilihan (id_siswa, osis) VALUES (?, ?)");
        $stmt->bind_param("is", $id_siswa, $pilihan_osis);
        $stmt->execute();
    }
    $pemilihan_osis = $pilihan_osis;
    $already_voted_osis = true;
    $success = "Pilihan OSIS berhasil disimpan!";
}

// Proses submit MPK
if (isset($_POST['submit_mpk']) && !$already_voted_mpk) {
    $pilihan_mpk = $_POST['mpk'] ?? null;
    if ($row) {
        $stmt = $conn->prepare("UPDATE tb_pemilihan SET mpk = ? WHERE id_siswa = ?");
        $stmt->bind_param("si", $pilihan_mpk, $id_siswa);
        $stmt->execute();
    } else {
        $stmt = $conn->prepare("INSERT INTO tb_pemilihan (id_siswa, mpk) VALUES (?, ?)");
        $stmt->bind_param("is", $id_siswa, $pilihan_mpk);
        $stmt->execute();
    }
    $pemilihan_mpk = $pilihan_mpk;
    $already_voted_mpk = true;
    $success = "Pilihan MPK berhasil disimpan!";
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pemilihan OSIS & MPK</title>
<style>
* { box-sizing: border-box; margin:0; padding:0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
body { background: #e0f2f1; padding: 20px 0; display: flex; justify-content: center; }
.container { width: 95%; max-width: 850px; background: #fff; border-radius: 16px; padding: 25px; box-shadow: 0 6px 20px rgba(0,0,0,0.15); }
h2 { text-align: center; margin-bottom: 25px; color: #00796b; }
.success { color: green; text-align: center; margin-bottom: 20px; font-weight: bold; }

/* Grid kandidat */
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 25px; justify-items: center; }
.kandidat { background: #f1f8e9; border-radius: 16px; padding: 15px; text-align: center; transition: transform 0.3s, box-shadow 0.3s; width: 150px; }
.kandidat:hover { transform: translateY(-5px); box-shadow: 0 8px 20px rgba(0,0,0,0.2); }
.kandidat img { width: 120px; height: 120px; border-radius: 50%; object-fit: cover; margin-bottom: 12px; display: block; margin-left:auto; margin-right:auto; }
.kandidat label { font-size: 16px; font-weight: 600; display: block; cursor: pointer; text-align: center; color: #004d40; }
.kandidat input[type="radio"] { margin-top: 8px; transform: scale(1.2); cursor: pointer; }

/* Tombol submit */
button { width: 100%; padding: 14px; background: #00796b; color: #fff; border: none; border-radius: 12px; font-size: 17px; margin-top: 20px; cursor: pointer; transition: background 0.3s; }
button:hover { background: #004d40; }
button:disabled { opacity: 0.6; cursor: not-allowed; }

/* Mobile */
@media (max-width: 480px) {
    .kandidat { width: 120px; }
    .kandidat img { width: 100px; height: 100px; }
}
</style>
</head>
<body>
<div class="container">
    <h2>Pemilihan OSIS & MPK</h2>
    <?php if($success) echo "<p class='success'>$success</p>"; ?>

    <!-- OSIS -->
    <div class="section">
        <h3 style="text-align:center; margin-bottom:20px;">Pemilihan OSIS</h3>
        <form method="POST">
            <div class="grid">
                <?php foreach($kandidat_osis as $k): ?>
                    <div class="kandidat">
                        <img src="<?php echo $k['foto']; ?>" alt="<?php echo $k['nama']; ?>">
                        <label>
                            <?php echo $k['nama']; ?>
                            <input type="radio" name="osis" value="<?php echo $k['nama']; ?>"
                            <?php echo ($pemilihan_osis == $k['nama']) ? 'checked' : ''; ?>
                            <?php echo $already_voted_osis ? 'disabled' : 'required'; ?>>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="submit" name="submit_osis" <?php echo $already_voted_osis ? 'disabled' : ''; ?>>Simpan OSIS</button>
        </form>
    </div>

    <!-- MPK -->
    <div class="section" style="margin-top:40px;">
        <h3 style="text-align:center; margin-bottom:20px;">Pemilihan MPK</h3>
        <form method="POST">
            <div class="grid">
                <?php foreach($kandidat_mpk as $k): ?>
                    <div class="kandidat">
                        <img src="<?php echo $k['foto']; ?>" alt="<?php echo $k['nama']; ?>">
                        <label>
                            <?php echo $k['nama']; ?>
                            <input type="radio" name="mpk" value="<?php echo $k['nama']; ?>"
                            <?php echo ($pemilihan_mpk == $k['nama']) ? 'checked' : ''; ?>
                            <?php echo $already_voted_mpk ? 'disabled' : 'required'; ?>>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="submit" name="submit_mpk" <?php echo $already_voted_mpk ? 'disabled' : ''; ?>>Simpan MPK</button>
        </form>
    </div>

    <p style="text-align:center; margin-top:25px;"><a href="pages/osis/dashboard.php">Kembali ke Dashboard</a></p>
</div>
</body>
</html>
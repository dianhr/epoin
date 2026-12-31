<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

$id_walas = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$stmt = $conn->prepare("SELECT * FROM tb_walas WHERE id_walas = ?");
$stmt->bind_param("i", $id_walas);
$stmt->execute();
$result = $stmt->get_result();
$walas = $result->fetch_assoc();

if (!$walas) {
    echo "<script>alert('Data tidak ditemukan');window.location='data_walas.php';</script>";
    exit;
}

$kelas = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
$guru = $conn->query("SELECT id_guru, nama_guru FROM guru ORDER BY nama_guru ASC");

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id_kelas = $_POST['id_kelas'];
    $id_guru = $_POST['id_guru'];

    $update = $conn->prepare("UPDATE tb_walas SET id_kelas = ?, id_guru = ?, updated_at = NOW() WHERE id_walas = ?");
    $update->bind_param("iii", $id_kelas, $id_guru, $id_walas);

    if ($update->execute()) {
        echo "<script>alert('Data berhasil diperbarui');window.location='data_walas.php';</script>";
        exit;
    } else {
        $error = "Gagal memperbarui data: " . $conn->error;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Edit Wali Kelas</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-4 mb-5">
    <h3 class="mb-4">✏ Edit Wali Kelas</h3>

    <?php if(!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" class="row g-3">
        <div class="col-12 col-md-6">
            <label for="id_kelas" class="form-label">Nama Kelas</label>
            <select name="id_kelas" id="id_kelas" class="form-select" required>
                <option value="">-- Pilih Kelas --</option>
                <?php while($k=$kelas->fetch_assoc()): ?>
                    <option value="<?= $k['id_kelas'] ?>" <?= ($walas['id_kelas']==$k['id_kelas'])?'selected':'' ?>>
                        <?= htmlspecialchars($k['nama_kelas']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>

        <div class="col-12 col-md-6">
            <label for="id_guru" class="form-label">Nama Guru</label>
            <select name="id_guru" id="id_guru" class="form-select" required>
                <option value="">-- Pilih Guru --</option>
                <?php while($g=$guru->fetch_assoc()): ?>
                    <option value="<?= $g['id_guru'] ?>" <?= ($walas['id_guru']==$g['id_guru'])?'selected':'' ?>>
                        <?= htmlspecialchars($g['nama_guru']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>

        <div class="col-12 d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-success">💾 Simpan Perubahan</button>
            <a href="data_walas.php" class="btn btn-secondary">⬅ Batal</a>
        </div>
    </form>
</div>
</body>
</html>

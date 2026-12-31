<?php
// dashboard/perusahaan/edit.php
include '../../config/koneksi.php';

$id = intval($_GET['id']);
$data = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM perusahaan WHERE id_perusahaan=$id"));

if (isset($_POST['update'])) {
    $nama   = mysqli_real_escape_string($conn, $_POST['nama_perusahaan']);
    $alamat = mysqli_real_escape_string($conn, $_POST['alamat']);
    $pembimbing = mysqli_real_escape_string($conn, $_POST['pembimbing_industri']);

    $query = mysqli_query($conn, "
        UPDATE perusahaan 
        SET nama_perusahaan='$nama', alamat='$alamat', pembimbing_industri='$pembimbing'
        WHERE id_perusahaan=$id
    ");

    if ($query) {
        header("Location: index.php?msg=updated");
        exit;
    } else {
        echo "Error: " . mysqli_error($conn);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Edit Perusahaan</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container mt-4">
  <h2>✏️ Edit Perusahaan</h2>
  <form method="post">
      <div class="mb-3">
          <label>Nama Perusahaan</label>
          <input type="text" name="nama_perusahaan" class="form-control" value="<?= htmlspecialchars($data['nama_perusahaan']) ?>" required>
      </div>
      <div class="mb-3">
          <label>Alamat</label>
          <textarea name="alamat" class="form-control" required><?= htmlspecialchars($data['alamat']) ?></textarea>
      </div>
      <div class="mb-3">
          <label>Pembimbing Industri</label>
          <input type="text" name="pembimbing_industri" class="form-control" value="<?= htmlspecialchars($data['pembimbing_industri']) ?>" required>
      </div>
      <button type="submit" name="update" class="btn btn-warning">Update</button>
      <a href="index.php" class="btn btn-secondary">Kembali</a>
  </form>
</div>
</body>
</html>

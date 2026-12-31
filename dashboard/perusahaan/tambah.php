<?php
// dashboard/perusahaan/tambah.php
include '../../config/koneksi.php';

if (isset($_POST['simpan'])) {
    $nama   = mysqli_real_escape_string($conn, $_POST['nama_perusahaan']);
    $alamat = mysqli_real_escape_string($conn, $_POST['alamat']);
    $pembimbing = mysqli_real_escape_string($conn, $_POST['pembimbing_industri']);

    $query = mysqli_query($conn, "
        INSERT INTO perusahaan (nama_perusahaan, alamat, pembimbing_industri)
        VALUES ('$nama', '$alamat', '$pembimbing')
    ");

    if ($query) {
        header("Location: index.php?msg=success");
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
  <title>Tambah Perusahaan</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container mt-4">
  <h2>➕ Tambah Perusahaan</h2>
  <form method="post">
      <div class="mb-3">
          <label>Nama Perusahaan</label>
          <input type="text" name="nama_perusahaan" class="form-control" required>
      </div>
      <div class="mb-3">
          <label>Alamat</label>
          <textarea name="alamat" class="form-control" required></textarea>
      </div>
      <div class="mb-3">
          <label>Pembimbing Industri</label>
          <input type="text" name="pembimbing_industri" class="form-control" required>
      </div>
      <button type="submit" name="simpan" class="btn btn-success">Simpan</button>
      <a href="index.php" class="btn btn-secondary">Kembali</a>
  </form>
</div>
</body>
</html>

<?php
include '../../../config/koneksi.php';

// Proses simpan data
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id_siswa      = mysqli_real_escape_string($conn, $_POST['id_siswa']);
    $id_perusahaan = mysqli_real_escape_string($conn, $_POST['id_perusahaan']);
    $id_guru       = mysqli_real_escape_string($conn, $_POST['id_guru']);
    $pembimbing_industri = mysqli_real_escape_string($conn, $_POST['pembimbing_industri']);
    $mulai         = mysqli_real_escape_string($conn, $_POST['mulai']);
    $akhir         = mysqli_real_escape_string($conn, $_POST['akhir']);

    $sql = "INSERT INTO data_pkl (id_siswa, id_perusahaan, id_guru, mulai, akhir)
            VALUES ('$id_siswa', '$id_perusahaan', '$id_guru', '$mulai', '$akhir')";

    if (mysqli_query($conn, $sql)) {
        // update nama pembimbing industri di tabel perusahaan
        mysqli_query($conn, "UPDATE perusahaan SET pembimbing_industri='$pembimbing_industri' WHERE id_perusahaan='$id_perusahaan'");

        echo "<script>alert('Data PKL berhasil ditambahkan!'); window.location='index.php';</script>";
    } else {
        echo "<div class='alert alert-danger'>Gagal simpan: " . mysqli_error($conn) . "</div>";
    }
}

// ambil jurusan
$qJurusan = mysqli_query($conn, "SELECT * FROM jurusan ORDER BY nama_jurusan ASC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Tambah Data PKL</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://code.jquery.com/ui/1.13.2/jquery-ui.js"></script>
  <link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="../../pkl.php">Dashboard PKL</a>
    <div class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a class="nav-link" href="index.php">Data Siswa PKL</a>
        </li>
        <li class="nav-item">
          <a class="nav-link active" href="tambah.php">Tambah Data PKL</a>
        </li>
      </ul>
    </div>
  </div>
</nav>

<div class="container mt-4">
  <h2>➕ Tambah Data PKL Siswa</h2>

  <form method="POST" class="card p-4 shadow-sm bg-white">
      <!-- Filter Jurusan -->
      <div class="mb-3">
        <label class="form-label">Jurusan</label>
        <select id="jurusan" class="form-select" required>
          <option value="">-- Pilih Jurusan --</option>
          <?php while ($j = mysqli_fetch_assoc($qJurusan)): ?>
            <option value="<?= $j['id_jurusan'] ?>"><?= $j['nama_jurusan'] ?></option>
          <?php endwhile; ?>
        </select>
      </div>

      <!-- Filter Kelas -->
      <div class="mb-3">
        <label class="form-label">Kelas</label>
        <select id="kelas" class="form-select" required>
          <option value="">-- Pilih Kelas --</option>
          <?php while ($j = mysqli_fetch_assoc($qkelas)): ?>
            <option value="<?= $j['id_kelas'] ?>"><?= $j['nama_kelas'] ?></option>
          <?php endwhile; ?>
        </select>
      </div>

      <!-- Nama Siswa Auto-complete -->
      <div class="mb-3">
        <label class="form-label">Nama Siswa</label>
        <input type="text" id="siswa_autocomplete" class="form-control" placeholder="Ketik nama siswa..." required>
        <input type="hidden" name="id_siswa" id="id_siswa">
      </div>

      <!-- Nama Perusahaan Auto-complete -->
      <div class="mb-3">
        <label class="form-label">Perusahaan</label>
        <input type="text" id="perusahaan_autocomplete" class="form-control" placeholder="Ketik nama perusahaan..." required>
        <input type="hidden" name="id_perusahaan" id="id_perusahaan">
      </div>

      <!-- Guru Pembimbing Auto-complete -->
      <div class="mb-3">
        <label class="form-label">Guru Pembimbing</label>
        <input type="text" id="guru_autocomplete" class="form-control" placeholder="Ketik nama guru..." required>
        <input type="hidden" name="id_guru" id="id_guru">
      </div>

      <!-- Pembimbing Industri Auto-complete -->
      <div class="mb-3">
        <label class="form-label">Pembimbing Industri</label>
        <input type="text" id="pembimbing_autocomplete" class="form-control" placeholder="Ketik nama pembimbing industri..." required>
        <input type="hidden" name="pembimbing_industri" id="pembimbing_industri">
      </div>

      <!-- Tanggal PKL -->
      <div class="row">
        <div class="col-md-6 mb-3">
          <label class="form-label">Mulai PKL</label>
          <input type="date" name="mulai" class="form-control" required>
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">Akhir PKL</label>
          <input type="date" name="akhir" class="form-control" required>
        </div>
      </div>

      <button type="submit" class="btn btn-success">Simpan</button>
      <a href="index.php" class="btn btn-secondary">Kembali</a>
  </form>
</div>

<script>
$(function() {
    // Load kelas berdasarkan jurusan
    $("#jurusan").change(function() {
        var id_jurusan = $(this).val();
        $("#kelas").html('<option value="">Loading...</option>');
        if(id_jurusan != '') {
            $.get("get_kelas.php", { jurusan: id_jurusan }, function(data){
                $("#kelas").html('<option value="">-- Pilih Kelas --</option>' + data);
            });
        } else {
            $("#kelas").html('<option value="">-- Pilih Kelas --</option>');
        }
    });

    // Auto-complete siswa
    $("#siswa_autocomplete").autocomplete({
        source: function(request, response) {
            var kelas = $("#kelas").val();
            $.ajax({
                url: "get_siswa.php",
                dataType: "json",
                data: {
                    term: request.term,
                    kelas: kelas
                },
                success: function(data) {
                    response(data);
                }
            });
        },
        minLength: 2,
        select: function(event, ui) {
            $("#siswa_autocomplete").val(ui.item.label);
            $("#id_siswa").val(ui.item.value);
            return false;
        }
    });

    // Auto-complete perusahaan
    $("#perusahaan_autocomplete").autocomplete({
        source: "search_perusahaan.php",
        minLength: 2,
        select: function(event, ui) {
            $("#perusahaan_autocomplete").val(ui.item.label);
            $("#id_perusahaan").val(ui.item.value);
            return false;
        }
    });

    // Auto-complete guru
    $("#guru_autocomplete").autocomplete({
        source: "search_guru.php",
        minLength: 2,
        select: function(event, ui) {
            $("#guru_autocomplete").val(ui.item.label);
            $("#id_guru").val(ui.item.value);
            return false;
        }
    });

    // Auto-complete pembimbing industri
    $("#pembimbing_autocomplete").autocomplete({
        source: "search_pembimbing.php",
        minLength: 2,
        select: function(event, ui) {
            $("#pembimbing_autocomplete").val(ui.item.label);
            $("#pembimbing_industri").val(ui.item.label);
            return false;
        }
    });
});
</script>

</body>
</html>

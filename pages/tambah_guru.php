<?php
include '../config/koneksi.php';
session_start();

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// Ambil data mapel
$mapel_result = $conn->query("SELECT * FROM mapel ORDER BY nama_mapel");
$kelas_result = $conn->query("SELECT * FROM tb_kelas ORDER BY nama_kelas");

$error = "";
$success = "";

if (isset($_POST['submit'])) {
    $nama_guru = trim($_POST['nama_guru']);
    $nip = trim($_POST['nip']);
    $id_mapel_list = isset($_POST['id_mapel']) ? $_POST['id_mapel'] : [];
    $id_kelas = $_POST['id_kelas'];

    if (empty($nama_guru) || empty($id_mapel_list)) {
        $error = "Nama guru dan minimal 1 mata pelajaran wajib diisi.";
    } else {
        // Jika NIP kosong, set NULL
        if ($nip === "") {
            $nip = null;
        }

        // Cek duplikat NIP jika NIP diisi
        if ($nip !== null) {
            $cek_nip_stmt = $conn->prepare("SELECT id_guru FROM guru WHERE nip = ?");
            $cek_nip_stmt->bind_param("s", $nip);
            $cek_nip_stmt->execute();
            if ($cek_nip_stmt->get_result()->num_rows > 0) {
                $error = "Gagal: NIP '" . htmlspecialchars($nip) . "' sudah terdaftar untuk guru lain.";
            }
            $cek_nip_stmt->close();
        }

        if (empty($error)) { // Lanjutkan hanya jika tidak ada error
        // Ambil nama mapel pertama untuk disimpan di tabel guru (kompatibilitas)
        $first_mapel_id = $id_mapel_list[0];
        $mapel_stmt = $conn->prepare("SELECT nama_mapel FROM mapel WHERE id_mapel = ?");
        $mapel_stmt->bind_param("i", $first_mapel_id);
        $mapel_stmt->execute();
        $mapel_result_single = $mapel_stmt->get_result();
        $mapel_row = $mapel_result_single->fetch_assoc();
        $mapel_stmt->close();

        if (!$mapel_row) {
            $error = "Mapel tidak ditemukan.";
        } else {
            $nama_mapel = $mapel_row['nama_mapel'];

            // Jika id_kelas kosong, set NULL
        if (empty($id_kelas)) {
            $id_kelas = null;
        }
        
        // Insert ke tabel guru
        $stmt = $conn->prepare("INSERT INTO guru (nama_guru, nip, mapel, id_mapel, id_kelas) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssii", $nama_guru, $nip, $nama_mapel, $first_mapel_id, $id_kelas);

            if ($stmt->execute()) {
                $id_guru = $conn->insert_id;
                $stmt->close();

                // Insert ke tabel guru_mapel untuk setiap mapel yang dipilih
                $insert_mapel = $conn->prepare("INSERT INTO guru_mapel (id_guru, id_mapel) VALUES (?, ?)");
                
                $all_success = true;
                foreach ($id_mapel_list as $id_mapel) {
                    $insert_mapel->bind_param("ii", $id_guru, $id_mapel);
                    if (!$insert_mapel->execute()) {
                        $all_success = false;
                        $error = "Gagal menyimpan mapping mapel: " . $insert_mapel->error;
                        break;
                    }
                }
                $insert_mapel->close();

                if ($all_success) {
                    header("Location: data_guru.php?message=Guru '" . urlencode($nama_guru) . "' berhasil ditambahkan.");
                    exit;
                }
            } else {
                $error = "Gagal menyimpan data: " . $stmt->error;
                $stmt->close();
            }
        }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tambah Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        .select2-container--default .select2-selection--multiple {
            min-height: 45px;
            border: 1px solid #ced4da;
        }
        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background-color: #0d6efd;
            border-color: #0d6efd;
            color: white;
        }
    </style>
</head>
<body>
<div class="container-fluid mt-4">
    <h3>Tambah Guru</h3>
    <a href="data_guru.php" class="btn btn-secondary mb-3">← Kembali</a>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="mb-3">
            <label for="nama_guru" class="form-label">Nama Guru <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="nama_guru" name="nama_guru" required value="<?= isset($_POST['nama_guru']) ? htmlspecialchars($_POST['nama_guru']) : '' ?>">
        </div>

        <div class="mb-3">
            <label for="nip" class="form-label">NIP / Email</label>
            <input type="text" class="form-control" id="nip" name="nip" value="<?= isset($_POST['nip']) ? htmlspecialchars($_POST['nip']) : '' ?>">
        </div>

        <div class="mb-3">
            <label for="id_mapel" class="form-label">Mata Pelajaran <span class="text-danger">*</span> (Bisa pilih lebih dari satu)</label>
            <select class="form-select select2" id="id_mapel" name="id_mapel[]" multiple="multiple" required>
                <?php 
                // Reset pointer for mapel_result
                $mapel_result->data_seek(0);
                while ($row = $mapel_result->fetch_assoc()): ?>
                    <option value="<?= $row['id_mapel'] ?>" <?= isset($_POST['id_mapel']) && in_array($row['id_mapel'], $_POST['id_mapel']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($row['nama_mapel']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
            <small class="text-muted">Pilih satu atau lebih mata pelajaran yang diajar oleh guru ini</small>
        </div>

        <div class="mb-3">
            <label for="id_kelas" class="form-label">Kelas (Wali Kelas)</label>
            <select class="form-select" id="id_kelas" name="id_kelas">
                <option value="">-- Tidak Menjadi Wali Kelas --</option>
                <?php while ($row = $kelas_result->fetch_assoc()): ?>
                    <option value="<?= $row['id_kelas'] ?>" <?= isset($_POST['id_kelas']) && $_POST['id_kelas'] == $row['id_kelas'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($row['nama_kelas']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
            <small class="text-muted">Kelas yang menjadi tanggung jawab sebagai wali kelas (opsional)</small>
        </div>

        <button type="submit" name="submit" class="btn btn-primary">Simpan</button>
    </form>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function() {
    $('.select2').select2({
        placeholder: "-- Pilih Mata Pelajaran --",
        allowClear: true,
        maximumSelectionLength: 10
    });
});
</script>
</body>
</html>
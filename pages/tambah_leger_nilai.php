<?php
include '../config/koneksi.php';
session_start();

// Cek autentikasi admin atau kurikulum
require_once __DIR__ . '/../dashboard/kurikulum/_init.php';
if (!kurikulum_is_authorized()) {
    header("Location: ../login.php");
    exit;
}

$message = '';
$message_type = '';

// Proses tambah leger nilai
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nis = trim($_POST['nis'] ?? '');
    $nama_siswa = trim($_POST['nama_siswa'] ?? '');
    $nama_pelajaran = trim($_POST['nama_pelajaran'] ?? '');
    $nilai = trim($_POST['nilai'] ?? '');

    if ((empty($nis) && empty($nama_siswa)) || empty($nama_pelajaran) || empty($nilai)) {
        $message = "NIS atau Nama Siswa, serta Nama Pelajaran dan Nilai harus diisi!";
        $message_type = 'danger';
    } else {
        // Validasi nilai (misalnya A, B, C, D, atau angka)
        if (!preg_match('/^[A-Ea-e0-9\s\-]+$/', $nilai)) {
            $message = "Format nilai tidak valid! Gunakan huruf A-E atau angka.";
            $message_type = 'danger';
        } else {
            $id_siswa = null;

            // Prioritas cari berdasarkan NIS jika diisi
            if (!empty($nis)) {
                $siswa_query = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE nis = ?");
                $siswa_query->bind_param("s", $nis);
                $siswa_query->execute();
                $siswa_result = $siswa_query->get_result();

                if ($siswa_result->num_rows == 0) {
                    $message = "Siswa dengan NIS '$nis' tidak ditemukan!";
                    $message_type = 'danger';
                } else {
                    $id_siswa = $siswa_result->fetch_assoc()['id_siswa'];
                }
            } elseif (!empty($nama_siswa)) {
                // Cari berdasarkan nama_siswa jika NIS kosong
                $siswa_query = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE nama_siswa = ?");
                $siswa_query->bind_param("s", $nama_siswa);
                $siswa_query->execute();
                $siswa_result = $siswa_query->get_result();

                if ($siswa_result->num_rows == 0) {
                    $message = "Siswa dengan nama '$nama_siswa' tidak ditemukan!";
                    $message_type = 'danger';
                } elseif ($siswa_result->num_rows > 1) {
                    $message = "Ditemukan lebih dari satu siswa dengan nama '$nama_siswa'. Gunakan NIS untuk lebih spesifik.";
                    $message_type = 'danger';
                } else {
                    $id_siswa = $siswa_result->fetch_assoc()['id_siswa'];
                }
            }

            if ($id_siswa !== null) {
                // Cari id_pelajaran berdasarkan nama_pelajaran
                $pelajaran_query = $conn->prepare("SELECT id_pelajaran FROM tb_pelajaran WHERE nama_pelajaran = ?");
                $pelajaran_query->bind_param("s", $nama_pelajaran);
                $pelajaran_query->execute();
                $pelajaran_result = $pelajaran_query->get_result();

                if ($pelajaran_result->num_rows == 0) {
                    $message = "Pelajaran '$nama_pelajaran' tidak ditemukan!";
                    $message_type = 'danger';
                } else {
                    $id_pelajaran = $pelajaran_result->fetch_assoc()['id_pelajaran'];

                    $semester = isset($_POST['semester']) ? intval($_POST['semester']) : 1;
                    if ($semester < 1 || $semester > 6) {
                        $semester = 1;
                    }
                    $tahun_pelajaran = trim((string)($_POST['tahun_pelajaran'] ?? ''));
                    if ($tahun_pelajaran === '') {
                        $tp_res = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
                        $tp_row = ($tp_res instanceof mysqli_result) ? $tp_res->fetch_assoc() : null;
                        $tahun_pelajaran = !empty($tp_row['tahun_ajaran']) ? (string)$tp_row['tahun_ajaran'] : (date('Y') . '/' . (date('Y') + 1));
                    }

                    // Simpan atomik berdasarkan (id_siswa, id_pelajaran, semester, tahun_pelajaran)
                    $upsert_query = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)");
                    $nilai_num = floatval($nilai);
                    $upsert_query->bind_param("iiisd", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran, $nilai_num);
                    if ($upsert_query->execute()) {
                        $message = "Nilai berhasil disimpan (Semester $semester, TP $tahun_pelajaran)!";
                        $message_type = 'success';
                    } else {
                        $message = "Gagal menyimpan nilai: " . $conn->error;
                        $message_type = 'danger';
                    }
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Leger Nilai</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

</head>
<body>
<div class="container-fluid mt-4">
    <h2 class="mb-4">Tambah Leger Nilai</h2>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
            <?= $message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body">
            <form method="POST">
                <div class="mb-3">
                    <label for="nis" class="form-label">NIS Siswa</label>
                    <input type="text" class="form-control" id="nis" name="nis"
                           placeholder="Masukkan NIS siswa">
                    <div class="form-text">
                        Masukkan NIS siswa untuk pencarian yang lebih akurat. Atau isi Nama Siswa di bawah.
                    </div>
                </div>

                <div class="mb-3">
                    <label for="nama_siswa" class="form-label">Nama Siswa</label>
                    <input type="text" class="form-control" id="nama_siswa" name="nama_siswa"
                           placeholder="Masukkan nama siswa">
                    <div class="form-text">
                        Masukkan nama siswa lengkap. Jika ada nama yang sama, gunakan NIS di atas.
                    </div>
                </div>

                <div class="mb-3">
                    <label for="nama_pelajaran" class="form-label">Nama Pelajaran</label>
                    <input type="text" class="form-control" id="nama_pelajaran" name="nama_pelajaran"
                           placeholder="Masukkan nama pelajaran" required>
                    <div class="form-text">
                        Masukkan nama pelajaran sesuai dengan yang ada di sistem.
                    </div>
                </div>

                <div class="mb-3">
                    <label for="nilai" class="form-label">Nilai</label>
                    <input type="text" class="form-control" id="nilai" name="nilai"
                           placeholder="Masukkan nilai (A, B, C, D, E, atau angka)" required>
                    <div class="form-text">
                        Format: A, B, C, D, E, atau angka (misalnya 85)
                    </div>
                </div>

                <div class="d-flex justify-content-between mt-4">
                    <a href="data_leger_nilai.php" class="btn btn-secondary">Kembali</a>
                    <button type="submit" class="btn btn-primary">Simpan Nilai</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

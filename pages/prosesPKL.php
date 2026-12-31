<?php
session_start();
require '../../vendor/autoload.php';
include '../../config/koneksi.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

// Cek autentikasi (misal: level hubin atau admin)
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'hubin'])) {
    header("Location: ../../login.php");
    exit;
}

$message = '';
$message_type = 'info';
$error_list = [];

// Proses Import Excel
if (isset($_POST['import_pkl']) && isset($_FILES['excel_file'])) {
    if ($_FILES['excel_file']['error'] === UPLOAD_ERR_OK) {
        $file_extension = pathinfo($_FILES['excel_file']['name'], PATHINFO_EXTENSION);
        $allowed_extensions = ['xlsx', 'xls', 'csv'];

        if (in_array(strtolower($file_extension), $allowed_extensions)) {
            try {
                $spreadsheet = IOFactory::load($_FILES['excel_file']['tmp_name']);
                $worksheet = $spreadsheet->getActiveSheet();
                $rows = $worksheet->toArray();

                $conn->begin_transaction();

                // Prepared statements
                $stmt_get_siswa = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE nis = ?");
                // Asumsi tabel data_pkl memiliki UNIQUE key pada id_siswa untuk ON DUPLICATE KEY UPDATE
                $stmt_upsert_pkl = $conn->prepare(
                    "INSERT INTO data_pkl (id_siswa, tanggal_berangkat, tanggal_pulang) 
                     VALUES (?, ?, ?) 
                     ON DUPLICATE KEY UPDATE tanggal_berangkat = VALUES(tanggal_berangkat), tanggal_pulang = VALUES(tanggal_pulang)"
                );

                if (!$stmt_get_siswa || !$stmt_upsert_pkl) {
                    throw new Exception("Gagal mempersiapkan query: " . $conn->error);
                }

                $success_count = 0;
                $skipped_count = 0;

                // Mulai dari baris ke-2 (indeks 1)
                for ($i = 1; $i < count($rows); $i++) {
                    $row_data = $rows[$i];
                    $nis = trim($row_data[0] ?? '');
                    $tgl_berangkat_raw = $row_data[1] ?? '';
                    $tgl_pulang_raw = $row_data[2] ?? '';

                    if (empty($nis)) {
                        continue; // Lewati baris jika NIS kosong
                    }

                    // Cari siswa berdasarkan NIS
                    $stmt_get_siswa->bind_param("s", $nis);
                    $stmt_get_siswa->execute();
                    $result_siswa = $stmt_get_siswa->get_result();

                    if ($result_siswa->num_rows > 0) {
                        $id_siswa = $result_siswa->fetch_assoc()['id_siswa'];

                        // Konversi tanggal dari format Excel
                        $tgl_berangkat = null;
                        if (!empty($tgl_berangkat_raw)) {
                            try {
                                $tgl_berangkat = is_numeric($tgl_berangkat_raw) ? Date::excelToDateTimeObject($tgl_berangkat_raw)->format('Y-m-d') : date('Y-m-d', strtotime($tgl_berangkat_raw));
                            } catch (Exception $e) {
                                $tgl_berangkat = null; // Gagal konversi
                            }
                        }

                        $tgl_pulang = null;
                        if (!empty($tgl_pulang_raw)) {
                            try {
                                $tgl_pulang = is_numeric($tgl_pulang_raw) ? Date::excelToDateTimeObject($tgl_pulang_raw)->format('Y-m-d') : date('Y-m-d', strtotime($tgl_pulang_raw));
                            } catch (Exception $e) {
                                $tgl_pulang = null; // Gagal konversi
                            }
                        }

                        // Insert atau Update data PKL
                        $stmt_upsert_pkl->bind_param("iss", $id_siswa, $tgl_berangkat, $tgl_pulang);
                        if ($stmt_upsert_pkl->execute()) {
                            $success_count++;
                        } else {
                            $skipped_count++;
                            $error_list[] = "Baris " . ($i + 1) . " (NIS: $nis): Gagal menyimpan ke database.";
                        }
                    } else {
                        $skipped_count++;
                        $error_list[] = "Baris " . ($i + 1) . ": Siswa dengan NIS '$nis' tidak ditemukan.";
                    }
                }

                $conn->commit();
                $stmt_get_siswa->close();
                $stmt_upsert_pkl->close();

                $message = "✅ Import selesai! {$success_count} data berhasil diproses.";
                if ($skipped_count > 0) {
                    $message .= " ⚠️ {$skipped_count} data dilewati.";
                    $message_type = "warning";
                } else {
                    $message_type = "success";
                }

            } catch (Exception $e) {
                $conn->rollback();
                $message = "❌ Terjadi kesalahan: " . $e->getMessage();
                $message_type = "danger";
            }
        } else {
            $message = "❌ Format file tidak valid. Gunakan .xlsx, .xls, atau .csv.";
            $message_type = "danger";
        }
    } else {
        $message = "❌ Gagal mengunggah file. Error code: " . $_FILES['excel_file']['error'];
        $message_type = "danger";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Import Data PKL</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow-lg">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Import Data Keberangkatan & Kepulangan PKL</h5>
                </div>
                <div class="card-body">

                    <?php if (!empty($message)): ?>
                        <div class="alert alert-<?= htmlspecialchars($message_type) ?> alert-dismissible fade show" role="alert">
                            <?= $message ?>
                            <?php if (!empty($error_list)): ?>
                                <hr>
                                <p class="mb-0">Detail data yang dilewati:</p>
                                <ul class="mb-0" style="font-size: 0.9em;">
                                    <?php foreach (array_slice($error_list, 0, 5) as $error): ?>
                                        <li><?= htmlspecialchars($error) ?></li>
                                    <?php endforeach; ?>
                                    <?php if (count($error_list) > 5): ?>
                                        <li>... dan <?= count($error_list) - 5 ?> lainnya.</li>
                                    <?php endif; ?>
                                </ul>
                            <?php endif; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <form action="" method="post" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label for="excel_file" class="form-label">Pilih File Excel (XLS, XLSX)</label>
                            <input type="file" class="form-control" id="excel_file" name="excel_file" accept=".xls,.xlsx,.csv" required>
                        </div>
                        <button type="submit" name="import_pkl" class="btn btn-success">Upload & Import</button>
                        <a href="../../dashboard/admin.php" class="btn btn-secondary">Kembali</a>
                    </form>

                    <hr>
                    <p>📥 Jika belum punya format, silakan unduh template berikut:</p>
                    <a href="contoh_import_pkl.php" class="btn btn-outline-primary btn-sm">
                        Download Template Excel
                    </a>

                    <h6 class="mt-3">📌 Contoh Format Excel:</h6>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <thead class="table-light">
                                <tr>
                                    <th>NIS</th>
                                    <th>Tanggal Berangkat</th>
                                    <th>Tanggal Pulang</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>123456789</td>
                                    <td>2024-07-01</td>
                                    <td>2024-12-31</td>
                                </tr>
                                <tr>
                                    <td>987654321</td>
                                    <td>2024-08-01</td>
                                    <td>2025-01-31</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="form-text mt-2">
                        <strong>Catatan:</strong> Agar data dapat diupdate, tabel <code>data_pkl</code> di database harus memiliki <i>UNIQUE index</i> pada kolom <code>id_siswa</code>.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
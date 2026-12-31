<?php
session_start();
require '../vendor/autoload.php';
include '../config/koneksi.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$message = "";

// Proses Import
if (isset($_POST['upload'])) {
    $allowed_extensions = ['xls', 'xlsx', 'csv'];

    $arr_file  = explode('.', $_FILES['file']['name']);
    $extension = strtolower(end($arr_file));

    if (isset($_FILES['file']['name']) && in_array($extension, $allowed_extensions)) {
        try {
            $reader = ($extension === 'csv')
                ? IOFactory::createReader('Csv')
                : IOFactory::createReader('Xlsx');

            $spreadsheet = $reader->load($_FILES['file']['tmp_name']);
            $sheetData   = $spreadsheet->getActiveSheet()->toArray();

            $rowCount     = 0;
            $duplikatList = [];

            for ($i = 1; $i < count($sheetData); $i++) {
                $nama_guru = trim($sheetData[$i][0] ?? '');
                $nip       = trim($sheetData[$i][1] ?? '');
                $mapel     = trim($sheetData[$i][2] ?? '');

                if ($nama_guru === '') continue;

                if ($nip !== '') {
                    $cek = $conn->prepare("SELECT id_guru FROM guru WHERE nip = ?");
                    $cek->bind_param("s", $nip);
                    $cek->execute();
                    $result = $cek->get_result();

                    if ($result->num_rows == 0) {
                        $stmt = $conn->prepare("INSERT INTO guru (nama_guru, nip, mapel) VALUES (?, ?, ?)");
                        $stmt->bind_param("sss", $nama_guru, $nip, $mapel);
                        $stmt->execute();
                        $rowCount++;
                    } else {
                        $duplikatList[] = $nama_guru . " (NIP: $nip)";
                    }
                } else {
                    $stmt = $conn->prepare("INSERT INTO guru (nama_guru, nip, mapel) VALUES (?, ?, ?)");
                    $stmt->bind_param("sss", $nama_guru, $nip, $mapel);
                    $stmt->execute();
                    $rowCount++;
                }
            }

            $message = "✅ Import selesai! {$rowCount} data berhasil ditambahkan.";
            if (!empty($duplikatList)) {
                $message .= " ⚠️ " . count($duplikatList) . " data dilewati karena duplikat: " . implode(", ", $duplikatList);
            }

        } catch (Exception $e) {
            $message = "❌ Gagal membaca file: " . $e->getMessage();
        }
    } else {
        $message = "❌ Format file tidak valid. Gunakan XLS, XLSX, atau CSV.";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Import Data Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container-fluid mt-5">
    <div class="row justify-content-center">
        <div class="col-md-8">

            <div class="card shadow-lg">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Import Data Guru</h5>
                </div>
                <div class="card-body">

                    <!-- Pesan Hasil Import -->
                    <?php if (!empty($message)): ?>
                        <div class="alert alert-info alert-dismissible fade show" role="alert">
                            <?= htmlspecialchars($message) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <!-- Form Upload -->
                    <form action="" method="post" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label for="file" class="form-label">Pilih File Excel (XLS, XLSX, atau CSV)</label>
                            <input type="file" class="form-control" id="file" name="file" required>
                        </div>
                        <button type="submit" name="upload" class="btn btn-success">Upload & Import</button>
                        <a href="data_guru.php" class="btn btn-secondary">Kembali</a>
                    </form>

                    <!-- Contoh Format -->
                    <hr>
                    <!-- Link Download Template -->
<hr>
<p>📥 Jika belum punya format, silakan download template berikut:</p>
<a href="import_guru.xlsx" class="btn btn-outline-primary btn-sm">
    Download Template Excel
</a>

                    <h6 class="mt-3">📌 Contoh Format Excel:</h6>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <thead class="table-light">
                                <tr>
                                    <th>Nama Guru</th>
                                    <th>NIP</th>
                                    <th>Mapel</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Ahmad Fauzi</td>
                                    <td>1987654321</td>
                                    <td>Matematika</td>
                                </tr>
                                <tr>
                                    <td>Siti Aminah</td>
                                    <td>1976543210</td>
                                    <td>Bahasa Inggris</td>
                                </tr>
                                <tr>
                                    <td>Budi Santoso</td>
                                    <td></td>
                                    <td>Fisika</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                </div>
            </div>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

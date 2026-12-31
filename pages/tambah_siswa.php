<?php
require '../vendor/autoload.php';
include '../config/koneksi.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// Cek kolom aktual pada tb_siswa (agar aman untuk nisn & agama)
$siswaCols = [];
if ($rc = @$conn->query("SHOW COLUMNS FROM tb_siswa")) {
    while ($c = $rc->fetch_assoc()) {
        $siswaCols[$c['Field']] = true;
    }
}
$hasNisnCol  = isset($siswaCols['nisn']);
$hasAgamaCol = isset($siswaCols['agama']);

$normalizeAgama = function ($raw) {
    $v = strtolower(trim((string)$raw));
    if ($v === '') return 'islam';
    if (strpos($v, 'kristen') !== false || strpos($v, 'protestan') !== false) return 'kristen';
    if (strpos($v, 'katolik') !== false || strpos($v, 'katholik') !== false) return 'katolik';
    if (strpos($v, 'hindu') !== false) return 'hindu';
    if (strpos($v, 'budha') !== false || strpos($v, 'buddha') !== false) return 'budha';
    if (strpos($v, 'kong') !== false || strpos($v, 'khong') !== false) return 'konghucu';
    return 'islam';
};

// ============================================================
// 1. Tambah Manual
// ============================================================
if (isset($_POST['submit'])) {
    $nis      = trim((string)($_POST['nis'] ?? ''));
    $nisn     = trim((string)($_POST['nisn'] ?? ''));
    $nama     = trim((string)($_POST['nama'] ?? ''));
    $id_kelas = (int)($_POST['id_kelas'] ?? 0);
    $agama    = $normalizeAgama($_POST['agama'] ?? 'islam');

    if ($nis === '' || $nama === '' || $id_kelas <= 0) {
        $_SESSION['error_message'] = "Gagal: NIS, Nama Siswa, dan Kelas wajib diisi.";
        header("Location: tambah_siswa.php");
        exit;
    }

    // Cek duplikat NIS
    $stmt_check = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE nis = ? LIMIT 1");
    if (!$stmt_check) {
        $_SESSION['error_message'] = "Gagal mempersiapkan pengecekan NIS: " . $conn->error;
        header("Location: tambah_siswa.php");
        exit;
    }
    $stmt_check->bind_param("s", $nis);
    $stmt_check->execute();
    $nis_exists = $stmt_check->get_result()->num_rows > 0;
    $stmt_check->close();

    if ($nis_exists) {
        $_SESSION['error_message'] = "Gagal: NIS '" . htmlspecialchars($nis) . "' sudah terdaftar.";
        header("Location: tambah_siswa.php");
        exit;
    }

    // Cek duplikat NISN (jika diisi dan kolom tersedia)
    if ($hasNisnCol && $nisn !== '') {
        $stmt_nisn = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE nisn = ? LIMIT 1");
        if ($stmt_nisn) {
            $stmt_nisn->bind_param("s", $nisn);
            $stmt_nisn->execute();
            $nisn_exists = $stmt_nisn->get_result()->num_rows > 0;
            $stmt_nisn->close();
            if ($nisn_exists) {
                $_SESSION['error_message'] = "Gagal: NISN '" . htmlspecialchars($nisn) . "' sudah terdaftar.";
                header("Location: tambah_siswa.php");
                exit;
            }
        }
    }

    // Susun INSERT dinamis sesuai kolom yang ada
    $cols  = ['nis', 'nama_siswa', 'id_kelas'];
    $types = 'ssi';
    $vals  = [$nis, $nama, $id_kelas];
    if ($hasNisnCol) {
        $cols[]  = 'nisn';
        $types  .= 's';
        $vals[]  = $nisn;
    }
    if ($hasAgamaCol) {
        $cols[]  = 'agama';
        $types  .= 's';
        $vals[]  = $agama;
    }
    $placeholders = implode(', ', array_fill(0, count($cols), '?'));
    $stmt_insert = $conn->prepare("INSERT INTO tb_siswa (" . implode(', ', $cols) . ") VALUES ($placeholders)");
    if (!$stmt_insert) {
        $_SESSION['error_message'] = "Gagal mempersiapkan simpan data: " . $conn->error;
    } else {
        $stmt_insert->bind_param($types, ...$vals);
        if ($stmt_insert->execute()) {
            $_SESSION['success_message'] = "Siswa '" . htmlspecialchars($nama) . "' berhasil ditambahkan.";
        } else {
            $_SESSION['error_message'] = "Gagal menambahkan siswa: " . $stmt_insert->error;
        }
        $stmt_insert->close();
    }

    header("Location: tambah_siswa.php");
    exit;
}

// ============================================================
// 2. Import Excel (.xlsx / .xls / .csv) langsung dari tmp_name
// ============================================================
if (isset($_POST['import_excel']) && isset($_FILES['excel_file'])) {
    if ($_FILES['excel_file']['error'] === UPLOAD_ERR_OK) {
        $origName = $_FILES['excel_file']['name'] ?? '';
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['xlsx', 'xls', 'csv'];

        if (!in_array($ext, $allowedExt, true)) {
            $_SESSION['error_message'] = "Format file tidak didukung. Gunakan file .xlsx, .xls, atau .csv.";
            header("Location: tambah_siswa.php");
            exit;
        }

        try {
            $tmpPath = $_FILES['excel_file']['tmp_name'];
            if (!is_uploaded_file($tmpPath)) {
                throw new Exception("File upload tidak valid.");
            }

            if ($ext === 'csv') {
                $reader = IOFactory::createReader('Csv');
            } elseif ($ext === 'xls') {
                $reader = IOFactory::createReader('Xls');
            } else {
                $reader = IOFactory::createReaderForFile($tmpPath);
            }
            if (method_exists($reader, 'setReadDataOnly')) {
                $reader->setReadDataOnly(true);
            }

            $spreadsheet = $reader->load($tmpPath);
            $worksheet   = $spreadsheet->getActiveSheet();

            // Baca header baris ke-1 untuk pemetaan kolom yang fleksibel
            $headerMap = [];
            $firstRowIter = $worksheet->getRowIterator(1, 1);
            foreach ($firstRowIter as $hRow) {
                $cIdx = 0;
                $cellIt = $hRow->getCellIterator();
                $cellIt->setIterateOnlyExistingCells(false);
                foreach ($cellIt as $cell) {
                    $key = strtolower(preg_replace('/[^a-z0-9]+/', '_', trim((string)$cell->getFormattedValue())));
                    $key = trim($key, '_');
                    if ($key !== '' && !isset($headerMap[$key])) {
                        $headerMap[$key] = $cIdx;
                    }
                    $cIdx++;
                    if ($cIdx >= 15) break;
                }
            }

            // Tentukan indeks kolom (dukung format baru 5 kolom & format lama 3 kolom)
            $idxNis   = $headerMap['nis'] ?? ($headerMap['nipd'] ?? 0);
            $idxNisn  = $headerMap['nisn'] ?? null;
            $idxNama  = $headerMap['nama_siswa'] ?? ($headerMap['nama'] ?? ($headerMap['nama_lengkap'] ?? ($idxNisn !== null ? 2 : 1)));
            $idxKelas = $headerMap['nama_kelas'] ?? ($headerMap['kelas'] ?? ($headerMap['rombel'] ?? ($idxNisn !== null ? 3 : 2)));
            $idxAgama = $headerMap['agama'] ?? ($idxNisn !== null ? 4 : 3);

            // Cache peta kelas (LOWER(TRIM(nama_kelas)) => id_kelas)
            $kelasMap = [];
            if ($rk = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas")) {
                while ($rowK = $rk->fetch_assoc()) {
                    $kNorm = strtolower(trim((string)$rowK['nama_kelas']));
                    $kelasMap[$kNorm] = (int)$rowK['id_kelas'];
                    // Juga simpan versi tanpa spasi/strip untuk toleransi format
                    $kCompact = preg_replace('/[\s\-]+/', '', $kNorm);
                    if (!isset($kelasMap[$kCompact])) {
                        $kelasMap[$kCompact] = (int)$rowK['id_kelas'];
                    }
                }
            }

            $stmt_nis_check = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE nis = ? LIMIT 1");

            $insCols  = ['nis', 'nama_siswa', 'id_kelas'];
            $insTypes = 'ssi';
            if ($hasNisnCol) {
                $insCols[]  = 'nisn';
                $insTypes  .= 's';
            }
            if ($hasAgamaCol) {
                $insCols[]  = 'agama';
                $insTypes  .= 's';
            }
            $insPlaceholders = implode(', ', array_fill(0, count($insCols), '?'));
            $stmt_insert = $conn->prepare("INSERT INTO tb_siswa (" . implode(', ', $insCols) . ") VALUES ($insPlaceholders)");

            if (!$stmt_nis_check || !$stmt_insert) {
                throw new Exception("Gagal mempersiapkan query database: " . $conn->error);
            }

            $success_count           = 0;
            $skipped_nis_exist       = 0;
            $skipped_class_not_found = 0;
            $missing_classes         = [];

            foreach ($worksheet->getRowIterator(2) as $row) {
                $cellIterator = $row->getCellIterator();
                $cellIterator->setIterateOnlyExistingCells(false);
                $data = [];
                $colCount = 0;
                foreach ($cellIterator as $cell) {
                    $data[] = trim((string)$cell->getFormattedValue());
                    $colCount++;
                    if ($colCount >= 15) break;
                }

                $nis        = $data[$idxNis] ?? '';
                $nisn       = ($idxNisn !== null) ? ($data[$idxNisn] ?? '') : '';
                $nama_siswa = $data[$idxNama] ?? '';
                $nama_kelas = trim((string)($data[$idxKelas] ?? ''));
                $agama_val  = $normalizeAgama($data[$idxAgama] ?? 'islam');

                if ($nis === '' || $nama_siswa === '' || $nama_kelas === '') {
                    continue;
                }

                // Cek duplikat NIS
                $stmt_nis_check->bind_param("s", $nis);
                $stmt_nis_check->execute();
                if ($stmt_nis_check->get_result()->num_rows > 0) {
                    $skipped_nis_exist++;
                    continue;
                }

                // Cocokkan kelas (eksak lalu versi compact)
                $kLower   = strtolower($nama_kelas);
                $kCompact = preg_replace('/[\s\-]+/', '', $kLower);
                $id_kelas = $kelasMap[$kLower] ?? ($kelasMap[$kCompact] ?? 0);

                if ($id_kelas > 0) {
                    $insVals = [$nis, $nama_siswa, $id_kelas];
                    if ($hasNisnCol) $insVals[] = $nisn;
                    if ($hasAgamaCol) $insVals[] = $agama_val;
                    $stmt_insert->bind_param($insTypes, ...$insVals);
                    if ($stmt_insert->execute()) {
                        $success_count++;
                    }
                } else {
                    $skipped_class_not_found++;
                    if (count($missing_classes) < 5 && !in_array($nama_kelas, $missing_classes, true)) {
                        $missing_classes[] = $nama_kelas;
                    }
                }
            }

            $stmt_nis_check->close();
            $stmt_insert->close();

            $message = "$success_count siswa berhasil diimpor.";
            if ($skipped_nis_exist > 0) $message .= " $skipped_nis_exist siswa dilewati (NIS duplikat).";
            if ($skipped_class_not_found > 0) {
                $message .= " $skipped_class_not_found siswa dilewati (kelas tidak ditemukan: " . htmlspecialchars(implode(', ', $missing_classes)) . ").";
            }
            $_SESSION['success_message'] = $message;
        } catch (Exception $e) {
            $_SESSION['error_message'] = "Terjadi kesalahan: " . htmlspecialchars($e->getMessage());
        }
    } else {
        $_SESSION['error_message'] = "Gagal mengunggah file. Kode Error: " . (int)$_FILES['excel_file']['error'];
    }

    header("Location: tambah_siswa.php");
    exit;
}

// Ambil data kelas terurut rapi
$kelas = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Siswa - Epoin 2025</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            background-color: #f1f5f9;
            color: #0f172a;
        }
        .page-hero {
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 60%, #2563eb 100%);
            color: #fff;
            border-radius: 16px;
            padding: 1.25rem 1.5rem;
            box-shadow: 0 10px 25px -10px rgba(30, 58, 138, 0.45);
        }
        .clean-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 4px 16px -6px rgba(15, 23, 42, 0.06);
            overflow: hidden;
        }
        .clean-card-header {
            padding: 1rem 1.25rem;
            border-bottom: 1px solid #e2e8f0;
            background: #fff;
            font-weight: 700;
        }
        .form-label-sm {
            font-size: 0.78rem;
            font-weight: 700;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            margin-bottom: 0.35rem;
        }
    </style>
</head>
<body>
<div class="container py-4" style="max-width: 1120px;">
    <!-- Header -->
    <div class="page-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-white-50 text-uppercase fw-semibold" style="letter-spacing:0.05em;">
                <i class="bi bi-people-fill me-1"></i>Manajemen Data Siswa
            </div>
            <h3 class="fw-bold mb-1">Tambah &amp; Import Data Siswa</h3>
            <div class="small text-white-50">Tambahkan siswa satu per satu atau impor massal langsung dari file Excel tanpa menyimpan file ke server.</div>
        </div>
        <div class="d-flex gap-2">
            <a href="data_siswa.php" class="btn btn-light text-primary fw-semibold btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke Data Siswa
            </a>
        </div>
    </div>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3 border-0 shadow-sm mb-3" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3 border-0 shadow-sm mb-3" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- Form Tambah Manual -->
        <div class="col-lg-6">
            <div class="clean-card h-100">
                <div class="clean-card-header text-primary">
                    <i class="bi bi-person-plus-fill me-2"></i>Tambah Siswa Manual
                </div>
                <div class="p-4">
                    <form method="POST">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label-sm d-block">NIS / NIPD <span class="text-danger">*</span></label>
                                <input type="text" name="nis" class="form-control rounded-3" placeholder="Contoh: 120260001" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-sm d-block">NISN <span class="text-muted fw-normal">(Opsional)</span></label>
                                <input type="text" name="nisn" class="form-control rounded-3" maxlength="10" placeholder="10 digit NISN">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label-sm d-block">Nama Lengkap Siswa <span class="text-danger">*</span></label>
                            <input type="text" name="nama" class="form-control rounded-3" placeholder="Masukkan nama lengkap siswa" required>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label-sm d-block">Kelas <span class="text-danger">*</span></label>
                                <select name="id_kelas" class="form-select rounded-3" required>
                                    <option value="">-- Pilih Kelas --</option>
                                    <?php if ($kelas): while ($row = $kelas->fetch_assoc()): ?>
                                        <option value="<?= (int)$row['id_kelas'] ?>"><?= htmlspecialchars($row['nama_kelas']) ?></option>
                                    <?php endwhile; endif; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-sm d-block">Agama <span class="text-danger">*</span></label>
                                <select name="agama" class="form-select rounded-3" required>
                                    <option value="islam">Islam</option>
                                    <option value="kristen">Kristen</option>
                                    <option value="katolik">Katolik</option>
                                    <option value="hindu">Hindu</option>
                                    <option value="budha">Budha</option>
                                    <option value="konghucu">Konghucu</option>
                                </select>
                            </div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" name="submit" class="btn btn-primary rounded-pill px-4 fw-semibold">
                                <i class="bi bi-save me-1"></i>Simpan Siswa
                            </button>
                            <a href="data_siswa.php" class="btn btn-outline-secondary rounded-pill px-3">Batal</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Form Import Excel -->
        <div class="col-lg-6">
            <div class="clean-card h-100">
                <div class="clean-card-header text-success">
                    <i class="bi bi-file-earmark-excel-fill me-2"></i>Import Siswa via Excel
                </div>
                <div class="p-4">
                    <form method="POST" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label class="form-label-sm d-block">Pilih File Excel (.xlsx / .xls / .csv) <span class="text-danger">*</span></label>
                            <input type="file" name="excel_file" accept=".xlsx,.xls,.csv" class="form-control rounded-3" required>
                        </div>

                        <div class="p-3 bg-light rounded-3 border mb-3 small">
                            <div class="fw-bold text-dark mb-1"><i class="bi bi-info-circle text-primary me-1"></i>Format Kolom yang Didukung:</div>
                            <div class="mb-2">
                                <code>nis</code> | <code>nisn</code> | <code>nama_siswa</code> | <code>nama_kelas</code> | <code>agama</code>
                            </div>
                            <div class="text-muted" style="font-size:0.78rem;">
                                &bull; Format lama 3 kolom (<code>nis | nama_siswa | nama_kelas</code>) tetap didukung otomatis.<br>
                                &bull; Baris ke-1 dianggap header, data dimulai dari baris ke-2.<br>
                                &bull; NIS yang sudah terdaftar akan dilewati secara otomatis.
                            </div>
                            <a href="contoh_import_siswa.php" class="btn btn-sm btn-outline-success rounded-pill px-3 mt-2 fw-semibold">
                                <i class="bi bi-download me-1"></i>Download Template Excel
                            </a>
                        </div>

                        <button type="submit" name="import_excel" class="btn btn-success rounded-pill px-4 fw-semibold">
                            <i class="bi bi-upload me-1"></i>Import Sekarang
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

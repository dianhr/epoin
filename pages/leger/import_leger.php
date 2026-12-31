<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$message = '';
$message_type = '';

// Ambil tahun pelajaran dari tabel tb_tahun_ajaran (dinamis)
$tahun_pelajaran_options = [];
$tahun_query = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
while ($row = $tahun_query->fetch_assoc()) {
    $tahun_pelajaran_options[] = $row['tahun_ajaran'];
}
// Jika tabel kosong, set default
if (empty($tahun_pelajaran_options)) {
    $tahun_pelajaran_options = ['2023/2024', '2024/2025', '2025/2026'];
}

// Get all filters from GET (persistent)
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
// Default tahun: ambil tahun pertama dari array dinamis (tahun terbaru)
$default_tahun = !empty($tahun_pelajaran_options) ? $tahun_pelajaran_options[0] : '2024/2025';
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : $default_tahun;
$filter_jurusan = isset($_GET['id_jurusan']) ? intval($_GET['id_jurusan']) : 0;
$filter_kelas = isset($_GET['id_kelas']) ? intval($_GET['id_kelas']) : 0;

// Build filter summary for preview
$filter_preview = "Semua";
if ($filter_semester) $filter_preview = "Semester $filter_semester";
if ($filter_tahun) $filter_preview .= ", $filter_tahun";
if ($filter_jurusan) {
    $jurusan_name = $conn->query("SELECT nama_jurusan FROM jurusan WHERE id_jurusan = $filter_jurusan")->fetch_assoc()['nama_jurusan'] ?? '';
    $filter_preview .= ", Jurusan: $jurusan_name";
}
if ($filter_kelas) {
    $kelas_name = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = $filter_kelas")->fetch_assoc()['nama_kelas'] ?? '';
    $filter_preview .= ", Kelas: $kelas_name";
}

// Queries for dropdowns
$jurusan_result = $conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan");
$jurusan_list = [];
while ($row = $jurusan_result->fetch_assoc()) $jurusan_list[] = $row;

// Aplikasi hanya untuk kelas XII, jadi selalu tampilkan hanya kelas XII
$kelas_query = "SELECT id_kelas, nama_kelas, id_jurusan FROM tb_kelas WHERE nama_kelas LIKE 'XII%'";
if ($filter_jurusan) $kelas_query .= " AND id_jurusan = " . $filter_jurusan;
$kelas_query .= " ORDER BY nama_kelas";
$kelas_result = $conn->query($kelas_query);
$kelas_list = [];
while ($row = $kelas_result->fetch_assoc()) $kelas_list[] = $row;

// Mapel lists use the selected jurusan, or the selected class's jurusan.
$mapel_umum = $mapel_jurusan = [];
$mapel_filter_jurusan = $filter_jurusan;
if (!$mapel_filter_jurusan && $filter_kelas) {
    $class_jurusan_result = $conn->query("SELECT id_jurusan FROM tb_kelas WHERE id_kelas = " . $filter_kelas);
    $mapel_filter_jurusan = (int) ($class_jurusan_result->fetch_assoc()['id_jurusan'] ?? 0);
}
$mapel_umum_result = $conn->query("SELECT id_mapel, nama_mapel FROM mapel WHERE id_jurusan IS NULL ORDER BY nama_mapel");
while ($row = $mapel_umum_result->fetch_assoc()) $mapel_umum[] = $row;

if ($mapel_filter_jurusan) {
    $mapel_jurusan_result = $conn->query("
        SELECT m.id_mapel, m.nama_mapel, j.nama_jurusan
        FROM mapel m
        INNER JOIN jurusan j ON m.id_jurusan = j.id_jurusan
        WHERE m.id_jurusan = " . $mapel_filter_jurusan . "
        ORDER BY m.nama_mapel
    ");
} else {
    $mapel_jurusan_result = $conn->query("
        SELECT m.id_mapel, m.nama_mapel, j.nama_jurusan
        FROM mapel m
        INNER JOIN jurusan j ON m.id_jurusan = j.id_jurusan
        ORDER BY m.nama_mapel, j.nama_jurusan
    ");
}
while ($row = $mapel_jurusan_result->fetch_assoc()) {
    $mapel_jurusan[] = $row;
}

// Import processing (identical to original, but use $filter_semester/$filter_tahun as defaults)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['excel_file'])) {
    $file = $_FILES['excel_file'];
    if ($file['error'] == 0) {
        $allowed_types = ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        if (in_array($file['type'], $allowed_types)) {
            try {
                $debug_log = fopen('../../import_debug.log', 'a');
                fwrite($debug_log, "\n=== NEW IMPORT " . date('Y-m-d H:i:s') . " ===\n");
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file['tmp_name']);
                
                $sheetNames = $spreadsheet->getSheetNames();
                $worksheet = null;
                
                foreach ($sheetNames as $index => $name) {
                    if (stripos($name, 'Format Import') !== false || stripos($name, 'Leger') !== false) {
                        $worksheet = $spreadsheet->getSheetByName($name);
                        break;
                    }
                }
                
                if ($worksheet === null) {
                    foreach ($sheetNames as $index => $name) {
                        if (stripos($name, 'Daftar') === false) {
                            $worksheet = $spreadsheet->getSheetByName($name);
                            break;
                        }
                    }
                }
                
                if ($worksheet === null) {
                    $worksheet = $spreadsheet->getSheet(0);
                }
                
                $rows = $worksheet->toArray();

                $success_count = 0;
                $error_count = 0;
                $errors = [];
                $imported_classes = [];
                $replace_count = 0;
                $insert_count = 0;
                $semester = isset($_POST['semester']) ? intval($_POST['semester']) : $filter_semester;
                $tahun_pelajaran = isset($_POST['tahun_pelajaran']) ? $_POST['tahun_pelajaran'] : $filter_tahun;

                $mapel_lookup = [];
                foreach ($mapel_umum as $m) {
                    $key = strtolower(trim($m['nama_mapel']));
                    $mapel_lookup[$key] = ['id' => $m['id_mapel'], 'type' => 'umum'];
                }
                foreach ($mapel_jurusan as $m) {
                    $jurusan_name = isset($m['nama_jurusan']) ? $m['nama_jurusan'] : '';
                    $key = strtolower(trim($m['nama_mapel'] . ($jurusan_name ? ' (' . $jurusan_name . ')' : '')));
                    $mapel_lookup[$key] = ['id' => $m['id_mapel'], 'type' => 'jurusan'];
                }

                $normalize_header = static function ($value) {
                    return strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', trim((string) $value)));
                };
                $nis_headers = ['nis', 'nissiswa', 'noinduk', 'nomorinduk', 'noinduksiswa', 'nomorinduksiswa'];
                $header_row = null;
                $nis_column = null;
                $student_id_column = null;
                $mapel_columns = [];

                for ($row_index = 0; $row_index < min(10, count($rows)); $row_index++) {
                    $candidate_nis_column = null;
                    $candidate_student_id_column = null;
                    $candidate_mapel_columns = [];
                    foreach ($rows[$row_index] as $col_idx => $header_value) {
                        $header_key = $normalize_header($header_value);
                        if (in_array($header_key, $nis_headers, true)) {
                            $candidate_nis_column = $col_idx;
                        } elseif ($header_key === 'idsiswa') {
                            $candidate_student_id_column = $col_idx;
                        }

                        $mapel_key = strtolower(trim((string) $header_value));
                        if ($mapel_key !== '' && isset($mapel_lookup[$mapel_key])) {
                            $id_pelajaran = (int) $mapel_lookup[$mapel_key]['id'];
                            if (in_array($id_pelajaran, $candidate_mapel_columns, true)) {
                                throw new Exception("Header mata pelajaran duplikat: " . trim((string) $header_value));
                            }
                            $candidate_mapel_columns[$col_idx] = $id_pelajaran;
                        }
                    }

                    if (!empty($candidate_mapel_columns) && ($candidate_nis_column !== null || $candidate_student_id_column !== null)) {
                        $header_row = $row_index;
                        $nis_column = $candidate_nis_column;
                        $student_id_column = $candidate_student_id_column;
                        $mapel_columns = $candidate_mapel_columns;
                        break;
                    }
                }

                if ($header_row === null) {
                    throw new Exception("Header tidak ditemukan. Pastikan file memiliki kolom NIS (atau ID Siswa pada file lama) dan minimal satu kolom mata pelajaran.");
                }

                $use_nis = $nis_column !== null;
                $scope_jurusan = isset($_POST['id_jurusan']) ? (int) $_POST['id_jurusan'] : $filter_jurusan;
                $scope_kelas = isset($_POST['id_kelas']) ? (int) $_POST['id_kelas'] : $filter_kelas;
                $student_sql = "
                    SELECT s.id_siswa, s.nis, k.id_jurusan, k.id_kelas, k.nama_kelas
                    FROM tb_siswa s
                    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
                    WHERE 1 = 1
                ";
                if ($scope_kelas > 0) {
                    $student_sql .= " AND s.id_kelas = ?";
                }
                if ($scope_jurusan > 0) {
                    $student_sql .= " AND k.id_jurusan = ?";
                }
                $student_stmt = $conn->prepare($student_sql);
                if ($scope_kelas > 0 && $scope_jurusan > 0) {
                    $student_stmt->bind_param("ii", $scope_kelas, $scope_jurusan);
                } elseif ($scope_kelas > 0) {
                    $student_stmt->bind_param("i", $scope_kelas);
                } elseif ($scope_jurusan > 0) {
                    $student_stmt->bind_param("i", $scope_jurusan);
                }
                $student_stmt->execute();
                $student_result = $student_stmt->get_result();
                $class_student_ids = [];
                $class_student_nis = [];
                $student_classes = [];
                while ($student = $student_result->fetch_assoc()) {
                    $student_id = (int) $student['id_siswa'];
                    $class_student_ids[$student_id] = true;
                    $student_classes[$student_id] = $student['nama_kelas'] ?? '';
                    $student_nis = trim((string) $student['nis']);
                    if ($student_nis !== '') {
                        $class_student_nis[$student_nis][] = $student_id;
                    }
                }
                $student_stmt->close();

                $seen_ids = [];
                for ($i = $header_row + 1; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    $identity_column = $use_nis ? $nis_column : $student_id_column;
                    $identity_raw = trim((string) ($row[$identity_column] ?? ''));
                    $row_has_values = false;
                    foreach ($mapel_columns as $col_idx => $id_pelajaran) {
                        if (trim((string) ($row[$col_idx] ?? '')) !== '') {
                            $row_has_values = true;
                            break;
                        }
                    }
                    if ($identity_raw === '' && !$row_has_values) {
                        continue;
                    }

                    if ($use_nis) {
                        if (!isset($class_student_nis[$identity_raw])) {
                            $error_count++;
                            $errors[] = "Baris Excel " . ($i + 1) . ": NIS tidak ditemukan pada kelas/jurusan yang dipilih.";
                            continue;
                        }
                        if (count($class_student_nis[$identity_raw]) !== 1) {
                            $error_count++;
                            $errors[] = "Baris Excel " . ($i + 1) . ": NIS terdaftar lebih dari satu kali pada kelas/jurusan yang dipilih.";
                            continue;
                        }
                        $id_siswa = $class_student_nis[$identity_raw][0];
                    } else {
                        if (!is_numeric($identity_raw) || (float) $identity_raw < 1 || floor((float) $identity_raw) != (float) $identity_raw) {
                            $error_count++;
                            $errors[] = "Baris Excel " . ($i + 1) . ": ID siswa tidak valid.";
                            continue;
                        }
                        $id_siswa = (int) $identity_raw;
                        if (!isset($class_student_ids[$id_siswa])) {
                            $error_count++;
                            $errors[] = "Baris Excel " . ($i + 1) . ": Siswa bukan anggota kelas/jurusan yang dipilih.";
                            continue;
                        }
                    }

                    if (isset($seen_ids[$id_siswa])) {
                        $error_count++;
                        $errors[] = "Baris Excel " . ($i + 1) . ": NIS/ID siswa duplikat dalam file.";
                        continue;
                    }

                    $row_success = 0;
                    $row_errors = 0;
                    $row_values = [];

                    foreach ($mapel_columns as $col_idx => $id_pelajaran) {
                        $nilai_raw = trim((string) ($row[$col_idx] ?? ''));
                        if ($nilai_raw === '') {
                            continue;
                        }
                        if (!is_numeric($nilai_raw) || (float) $nilai_raw < 0 || (float) $nilai_raw > 100) {
                            $error_count++;
                            $row_errors++;
                            $errors[] = "Baris Excel " . ($i + 1) . ": Nilai pada kolom " . trim((string) $rows[$header_row][$col_idx]) . " harus berupa angka 0-100.";
                            continue;
                        }
                        $row_values[$id_pelajaran] = (float) $nilai_raw;
                    }

                    foreach ($row_values as $id_pelajaran => $nilai_float) {
                        $check = $conn->prepare("SELECT id_leger FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                        $check->bind_param("iiis", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                        $check->execute();
                        $check_result = $check->get_result();

                        if ($check_result->num_rows > 0) {
                            $update = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                            if ($update) {
                                $update->bind_param("diiis", $nilai_float, $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                                if ($update->execute()) {
                                    $row_success++;
                                    $replace_count++;
                                }
                            }
                        } else {
                            $insert = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?)");
                            if ($insert) {
                                $insert->bind_param("iiisd", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran, $nilai_float);
                                if ($insert->execute()) {
                                    $row_success++;
                                    $insert_count++;
                                }
                            }
                        }
                    }

                    if ($row_success > 0) {
                        $seen_ids[$id_siswa] = true;
                        $success_count++;
                        if (!empty($student_classes[$id_siswa]) && !in_array($student_classes[$id_siswa], $imported_classes, true)) {
                            $imported_classes[] = $student_classes[$id_siswa];
                        }
                    } elseif ($row_errors === 0 && $row_has_values) {
                        $error_count++;
                        $errors[] = "Baris Excel " . ($i + 1) . ": Tidak ada nilai yang berhasil disimpan.";
                    }

                }

                // Build detailed success message
                $class_display = !empty($imported_classes)
                    ? htmlspecialchars(implode(", ", $imported_classes), ENT_QUOTES, 'UTF-8')
                    : "Data tidak tersedia";
                $message = $success_count > 0
                    ? "<strong>✓ Import Berhasil!</strong><br>"
                    : "<strong>Tidak ada nilai yang berhasil diimpor.</strong><br>";
                $message .= "Siswa: <strong>$success_count</strong> | ";
                $message .= "Baru: <strong>$insert_count</strong> | ";
                $message .= "Replace: <strong>$replace_count</strong><br>";
                $message .= "Semester: <strong>$semester</strong> | ";
                $message .= "Tahun: <strong>" . htmlspecialchars((string) $tahun_pelajaran, ENT_QUOTES, 'UTF-8') . "</strong><br>";
                $message .= "<small class='text-muted'>Kelas: $class_display</small>";
                $message_type = $error_count > 0 && $success_count === 0 ? 'warning' : 'success';
                
                if (!empty($errors)) {
                    $message .= "<br><br><strong class='text-warning'>Periksa baris yang dilewati:</strong><br><small>" . implode("<br>", array_map(
                        static function ($error) {
                            return htmlspecialchars($error, ENT_QUOTES, 'UTF-8');
                        },
                        array_slice($errors, 0, 20)
                    ));
                    if (count($errors) > 20) {
                        $message .= "... dan " . (count($errors) - 20) . " lainnya";
                    }
                    $message .= "</small>";
                }

                fwrite($debug_log, "Imported: $success_count | Errors: " . count($errors) . "\n");
                fclose($debug_log);
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'danger';
                if (isset($debug_log)) fclose($debug_log);
            }
        } else {
            $message = "Tipe file tidak valid";
            $message_type = 'danger';
        }
    } else {
        $message = "Error saat upload file";
        $message_type = 'danger';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import Leger Nilai</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --page-bg: #f4f7fb;
            --ink: #172b4d;
            --muted: #64748b;
            --line: #e5eaf2;
            --brand: #3157d5;
        }
        body {
            background: var(--page-bg);
            color: var(--ink);
            font-family: system-ui, -apple-system, "Segoe UI", sans-serif;
        }
        .page-shell {
            max-width: 1120px;
            margin: 0 auto;
            padding: clamp(1rem, 3vw, 2rem) 0;
        }
        .page-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1.25rem;
        }
        .page-heading h1 {
            margin: 0;
            font-size: clamp(1.45rem, 2.5vw, 1.9rem);
            font-weight: 750;
            letter-spacing: -0.03em;
        }
        .page-heading p {
            margin: 0.35rem 0 0;
            color: var(--muted);
        }
        .surface-card {
            overflow: hidden;
            border: 1px solid var(--line);
            border-radius: 1rem;
            background: #fff;
            box-shadow: 0 8px 26px rgba(24, 45, 80, 0.055);
        }
        .filter-card {
            margin-bottom: 1rem;
            padding: clamp(1rem, 2vw, 1.4rem);
        }
        .section-title {
            margin: 0;
            font-size: 1.05rem;
            font-weight: 700;
        }
        .section-description {
            margin: 0.3rem 0 1rem;
            color: var(--muted);
            font-size: 0.92rem;
        }
        .form-label {
            color: #344563;
            font-size: 0.88rem;
            font-weight: 650;
        }
        .form-select,
        .form-control {
            min-height: 44px;
            border-color: #d7dfeb;
            border-radius: 0.65rem;
        }
        .form-select:focus,
        .form-control:focus,
        .btn:focus-visible,
        a:focus-visible {
            border-color: var(--brand);
            box-shadow: 0 0 0 0.22rem rgba(49, 87, 213, 0.18);
        }
        .btn {
            min-height: 42px;
            border-radius: 0.65rem;
            font-weight: 600;
        }
        .workflow-card {
            padding: clamp(1rem, 2vw, 1.4rem);
        }
        .workflow-option {
            height: 100%;
            padding: 1.15rem;
            border: 1px solid var(--line);
            border-radius: 0.85rem;
            background: #fff;
        }
        .workflow-option h3 {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            margin: 0;
            font-size: 1rem;
            font-weight: 700;
        }
        .workflow-option p {
            margin: 0.55rem 0 1rem;
            color: var(--muted);
            font-size: 0.9rem;
        }
        .workflow-icon {
            display: inline-grid;
            width: 2rem;
            height: 2rem;
            place-items: center;
            border-radius: 0.65rem;
            background: #edf2ff;
            color: var(--brand);
        }
        .alert {
            border: 0;
            border-radius: 0.8rem;
        }
        @media (max-width: 575.98px) {
            .page-shell {
                padding-inline: 0.75rem;
            }
            .page-heading {
                align-items: flex-start;
            }
            .page-heading .btn {
                flex-shrink: 0;
                font-size: 0.85rem;
            }
        }
    </style>
</head>
<body class="bg-light">
    <main class="container page-shell">
        <div class="page-heading">
            <div>
                <h1><i class="fas fa-file-import text-primary me-2" aria-hidden="true"></i>Import Leger Nilai</h1>
                <p>Unduh format, isi nilai, lalu unggah file untuk diproses.</p>
            </div>
            <a href="../leger/index.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i>Kembali</a>
        </div>

                <?php if ($message): ?>
                <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                    <?= htmlspecialchars($message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
                <?php endif; ?>

                <section class="surface-card filter-card" aria-labelledby="filterTitle">
                    <h2 class="section-title" id="filterTitle">1. Pilih data tujuan</h2>
                    <p class="section-description">Tentukan periode dan kelas yang akan diisi nilainya.</p>
                    <form method="GET">
                        <div class="row g-3 align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label" for="filterSemester">Semester</label>
                                    <select name="filter_semester" id="filterSemester" class="form-select">
                                        <?php for($s=1;$s<=6;$s++): ?>
                                            <option value="<?= $s ?>" <?= $filter_semester == $s ? 'selected' : '' ?>>Smt <?= $s ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="filterTahun">Tahun Pelajaran</label>
                                    <select name="filter_tahun" id="filterTahun" class="form-select">
                                        <?php foreach($tahun_pelajaran_options as $th): ?>
                                            <option value="<?= $th ?>" <?= $filter_tahun == $th ? 'selected' : '' ?>><?= $th ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="filterJurusan">Jurusan</label>
                                    <select name="id_jurusan" id="filterJurusan" class="form-select">
                                        <option value="">Semua Jurusan</option>
                                        <?php foreach($jurusan_list as $j): ?>
                                            <option value="<?= $j['id_jurusan'] ?>" <?= $filter_jurusan == $j['id_jurusan'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($j['nama_jurusan']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="filterKelas">Kelas</label>
                                    <select name="id_kelas" id="filterKelas" class="form-select">
                                        <option value="">Semua Kelas</option>
                                        <?php foreach($kelas_list as $k): ?>
                                            <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($k['nama_kelas']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 d-flex flex-wrap align-items-center gap-2">
                                    <button type="submit" class="btn btn-primary"><i class="fas fa-filter me-1" aria-hidden="true"></i>Terapkan Pilihan</button>
                                    <?php if ($filter_jurusan || $filter_kelas): ?>
                                    <a href="import_leger.php" class="btn btn-outline-secondary"><i class="fas fa-rotate-left me-1" aria-hidden="true"></i>Reset Filter</a>
                                    <?php endif; ?>
                                    <span class="small text-muted ms-md-auto">Pilihan aktif: <?= htmlspecialchars($filter_preview) ?></span>
                                </div>
                            </div>
                    </form>
                </section>

                <section class="surface-card workflow-card" aria-label="Unduh format dan impor nilai">
                    <div class="row g-3">
                    <div class="col-lg-6">
                        <div class="workflow-option">
                            <h3><span class="workflow-icon"><i class="fas fa-download" aria-hidden="true"></i></span>2. Unduh format Excel</h3>
                            <p>Format sudah disesuaikan dengan pilihan periode dan kelas di atas.</p>
                                <?php 
                                $download_url = "download_format_leger.php?semester={$filter_semester}&tahun={$filter_tahun}";
                                if($filter_jurusan) $download_url .= "&id_jurusan={$filter_jurusan}";
                                if($filter_kelas) $download_url .= "&id_kelas={$filter_kelas}";
                                ?>
                                <a href="<?= htmlspecialchars($download_url, ENT_QUOTES) ?>" class="btn btn-outline-success w-100">
                                    <i class="fas fa-file-download me-1" aria-hidden="true"></i>Download Format Excel
                                </a>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="workflow-option">
                            <h3><span class="workflow-icon"><i class="fas fa-upload" aria-hidden="true"></i></span>3. Unggah nilai</h3>
                            <p>Pilih file Excel yang sudah diisi. Siswa dicocokkan berdasarkan NIS, jadi urutan baris bebas; format lama dengan ID Siswa tetap didukung. Kolom mapel dikenali dari nama mapel, dan nilai harus berupa angka 0–100.</p>
                                <form method="POST" enctype="multipart/form-data">
                                    <input type="hidden" name="semester" value="<?= $filter_semester ?>">
                                    <input type="hidden" name="tahun_pelajaran" value="<?= $filter_tahun ?>">
                                    <input type="hidden" name="id_jurusan" value="<?= $filter_jurusan ?>">
                                    <input type="hidden" name="id_kelas" value="<?= $filter_kelas ?>">

                                    <div class="mb-3">
                                        <label class="form-label" for="excelFile"><i class="fas fa-file-excel me-1" aria-hidden="true"></i>Pilih file Excel</label>
                                        <input type="file" id="excelFile" name="excel_file" class="form-control" accept=".xls,.xlsx" aria-describedby="excelFileHelp" required>
                                        <div id="excelFileHelp" class="form-text">File .xls atau .xlsx.</div>
                                    </div>
                                    <button type="submit" name="import_nilai" class="btn btn-primary w-100">
                                        <i class="fas fa-upload me-1" aria-hidden="true"></i>Import Nilai
                                    </button>
                                </form>
                        </div>
                    </div>
                    </div>
                </section>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
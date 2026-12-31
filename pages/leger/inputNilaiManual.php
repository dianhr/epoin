<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
use PhpOffice\PhpSpreadsheet\IOFactory;
session_start();

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$message = '';
$success_message = '';

if (isset($_GET['export_excel'])) {
    $tahun_pelajaran = $_GET['tahun'] ?? '';
    $semester = intval($_GET['semester'] ?? 0);
    $id_kelas = intval($_GET['kelas'] ?? 0);
    $id_pelajaran = intval($_GET['mapel'] ?? 0);

    if ($tahun_pelajaran === '' || $semester < 1 || $semester > 6 || $id_kelas < 1 || $id_pelajaran < 1) {
        http_response_code(400);
        exit('Filter tahun, semester, kelas, dan mata pelajaran harus dipilih.');
    }

    $context_stmt = $conn->prepare("
        SELECT k.nama_kelas, m.nama_mapel
        FROM tb_kelas k
        JOIN mapel m ON m.id_mapel = ?
        WHERE k.id_kelas = ?
          AND (COALESCE(m.id_jurusan, 0) = 0 OR m.id_jurusan = k.id_jurusan)
    ");
    $context_stmt->bind_param("ii", $id_pelajaran, $id_kelas);
    $context_stmt->execute();
    $context = $context_stmt->get_result()->fetch_assoc();
    $context_stmt->close();
    if (!$context) {
        http_response_code(400);
        exit('Kelas atau mata pelajaran tidak valid.');
    }

    $stmt = $conn->prepare("
        SELECT s.nis, s.nama_siswa, ln.nilai AS nilai_current
        FROM tb_siswa s
        LEFT JOIN tb_leger_nilai ln
            ON ln.id_siswa = s.id_siswa
            AND ln.id_pelajaran = ?
            AND ln.semester = ?
            AND ln.tahun_pelajaran = ?
        WHERE s.id_kelas = ?
        ORDER BY s.nama_siswa
    ");
    $stmt->bind_param("iisi", $id_pelajaran, $semester, $tahun_pelajaran, $id_kelas);
    $stmt->execute();
    $siswa_result = $stmt->get_result();

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setCellValue('A1', 'nis');
    $sheet->setCellValue('B1', 'nama_siswa');
    $sheet->setCellValue('C1', 'nilai');

    $row = 2;
    while ($siswa = $siswa_result->fetch_assoc()) {
        $sheet->setCellValueExplicit(
            'A' . $row,
            (string) $siswa['nis'],
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
        );
        $sheet->setCellValue('B' . $row, $siswa['nama_siswa']);
        if ($siswa['nilai_current'] !== null) {
            $sheet->setCellValue('C' . $row, $siswa['nilai_current']);
        }
        $row++;
    }
    $stmt->close();

    $sheet->getStyle('A1:C1')->getFont()->setBold(true);
    $sheet->getColumnDimension('A')->setWidth(18);
    $sheet->getColumnDimension('B')->setWidth(30);
    $sheet->getColumnDimension('C')->setWidth(12);

    $filter_sheet = $spreadsheet->createSheet();
    $filter_sheet->setTitle('Filter Aktif');
    $filter_sheet->fromArray([
        ['Filter', 'Nilai'],
        ['Tahun Pelajaran', $tahun_pelajaran],
        ['Semester', $semester],
        ['ID Kelas', $id_kelas],
        ['ID Mata Pelajaran', $id_pelajaran],
        ['Kelas', $context['nama_kelas']],
        ['Mata Pelajaran', $context['nama_mapel']]
    ]);
    $filter_sheet->getStyle('A1:B1')->getFont()->setBold(true);
    $filter_sheet->getColumnDimension('A')->setWidth(24);
    $filter_sheet->getColumnDimension('B')->setWidth(32);
    $spreadsheet->setActiveSheetIndex(0);

    $safe_class = preg_replace('/[^a-zA-Z0-9_-]/', '_', $context['nama_kelas']);
    $safe_mapel = preg_replace('/[^a-zA-Z0-9_-]/', '_', $context['nama_mapel']);
    $filename = sprintf(
        'template_nilai_%s_%s_semester_%d_%s.xlsx',
        $safe_class,
        $safe_mapel,
        $semester,
        str_replace('/', '-', $tahun_pelajaran)
    );
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx')->save('php://output');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['save_single'])) {
        $id_siswa = intval($_POST['id_siswa']);
        $id_pelajaran = intval($_POST['id_pelajaran']);
        $semester = intval($_POST['semester']);
        $tahun_pelajaran = $_POST['tahun_pelajaran'];
        $nilai = floatval($_POST['nilai']);
        
        // Log untuk debugging
        error_log("DEBUG save_single: id_siswa=$id_siswa, id_pelajaran=$id_pelajaran, semester=$semester, tahun=$tahun_pelajaran, nilai=$nilai");
        
        if ($nilai >= 0 && $nilai <= 100) {
            $check = $conn->prepare("SELECT id_leger FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
            $check->bind_param("iiis", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
            $check->execute();
            
            if ($check->get_result()->num_rows > 0) {
                $update = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                $update->bind_param("diiis", $nilai, $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
            } else {
                $update = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?)");
                $update->bind_param("iiisd", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran, $nilai);
            }
            
            if ($update->execute()) {
                // Kirim response sukses sebagai JSON
                echo json_encode(['success' => true, 'message' => 'Nilai berhasil disimpan']);
                exit;
            } else {
                echo json_encode(['success' => false, 'error' => $conn->error]);
                exit;
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Nilai harus 0-100']);
            exit;
        }
    }
    
    // Import nilai untuk filter kelas, mapel, semester, dan tahun yang dipilih.
    if (isset($_POST['import_excel']) && isset($_FILES['excel_file'])) {
        $tahun_pelajaran = trim($_POST['tahun_pelajaran'] ?? '');
        $semester = intval($_POST['semester'] ?? 0);
        $id_kelas = intval($_POST['id_kelas'] ?? 0);
        $id_pelajaran = intval($_POST['id_mapel'] ?? 0);
        $upload = $_FILES['excel_file'];
        $extension = strtolower(pathinfo($upload['name'] ?? '', PATHINFO_EXTENSION));
        $target_file = '';

        if ($tahun_pelajaran === '' || $semester < 1 || $semester > 6 || $id_kelas < 1 || $id_pelajaran < 1) {
            $message = 'Filter tahun, semester, kelas, dan mata pelajaran tidak valid.';
        } elseif (!in_array($extension, ['xls', 'xlsx'], true)) {
            $message = 'Hanya file Excel .xls atau .xlsx yang diperbolehkan.';
        } elseif (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $message = 'Upload file gagal. Silakan pilih file Excel yang valid.';
        } elseif ($upload['size'] > 5000000) {
            $message = 'File terlalu besar. Maksimal 5MB.';
        } else {
            $context_stmt = $conn->prepare("
                SELECT k.nama_kelas, m.nama_mapel
                FROM tb_kelas k
                JOIN mapel m ON m.id_mapel = ?
                WHERE k.id_kelas = ?
                  AND (COALESCE(m.id_jurusan, 0) = 0 OR m.id_jurusan = k.id_jurusan)
            ");
            $context_stmt->bind_param("ii", $id_pelajaran, $id_kelas);
            $context_stmt->execute();
            $context = $context_stmt->get_result()->fetch_assoc();
            $context_stmt->close();

            if (!$context) {
                $message = 'Kelas atau mata pelajaran tidak sesuai.';
            } else {
                $student_stmt = $conn->prepare("SELECT id_siswa, nis FROM tb_siswa WHERE id_kelas = ?");
                $student_stmt->bind_param("i", $id_kelas);
                $student_stmt->execute();
                $student_result = $student_stmt->get_result();
                $class_student_ids = [];
                $class_student_nis = [];
                while ($student = $student_result->fetch_assoc()) {
                    $class_student_ids[(int) $student['id_siswa']] = true;
                    $nis = trim((string) $student['nis']);
                    if ($nis !== '') {
                        $class_student_nis[$nis][] = (int) $student['id_siswa'];
                    }
                }
                $student_stmt->close();

                $target_dir = "../../uploads/";
                if (!is_dir($target_dir) && !mkdir($target_dir, 0777, true) && !is_dir($target_dir)) {
                    $message = 'Folder upload tidak dapat dibuat.';
                } else {
                    $target_file = $target_dir . bin2hex(random_bytes(16)) . '.' . $extension;
                    if (!move_uploaded_file($upload['tmp_name'], $target_file)) {
                        $message = 'Terjadi error saat mengupload file.';
                    } else {
                        try {
                            $spreadsheet = IOFactory::load($target_file);
                            $filter_sheet = $spreadsheet->getSheetByName('Filter Aktif');
                            if ($filter_sheet) {
                                $template_matches_filter =
                                    (string) $filter_sheet->getCell('B2')->getValue() === $tahun_pelajaran
                                    && (int) $filter_sheet->getCell('B3')->getValue() === $semester
                                    && (int) $filter_sheet->getCell('B4')->getValue() === $id_kelas
                                    && (int) $filter_sheet->getCell('B5')->getValue() === $id_pelajaran;
                                if (!$template_matches_filter) {
                                    throw new RuntimeException('Filter pada file Excel tidak sesuai dengan tahun, semester, kelas, dan mata pelajaran yang sedang dipilih.');
                                }
                            }
                            $worksheet = $spreadsheet->getSheet(0);
                            $rows = $worksheet->toArray(null, true, true, false);
                            $normalize_header = static function ($value) {
                                return strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', trim((string) $value)));
                            };
                            $header_row = null;
                            $nis_column = null;
                            $student_id_column = null;
                            $score_column = null;
                            for ($row_index = 0; $row_index < min(10, count($rows)); $row_index++) {
                                foreach ($rows[$row_index] as $column_index => $header_value) {
                                    $header = $normalize_header($header_value);
                                    if (in_array($header, ['nis', 'nissiswa', 'noinduk', 'nomorinduk', 'noinduksiswa', 'nomorinduksiswa'], true)) {
                                        $nis_column = $column_index;
                                    } elseif ($header === 'idsiswa') {
                                        $student_id_column = $column_index;
                                    } elseif (substr($header, 0, 5) === 'nilai' || in_array($header, ['score', 'mark', 'grade'], true)) {
                                        if ($score_column !== null) {
                                            throw new RuntimeException('File harus memiliki satu kolom nilai.');
                                        }
                                        $score_column = $column_index;
                                    }
                                }
                                if ($score_column !== null && ($nis_column !== null || $student_id_column !== null)) {
                                    $header_row = $row_index;
                                    break;
                                }
                                $nis_column = null;
                                $student_id_column = null;
                                $score_column = null;
                            }
                            if ($header_row === null) {
                                throw new RuntimeException('Header tidak ditemukan. Gunakan kolom NIS dan Nilai; template lama dengan ID Siswa dan Nilai juga didukung.');
                            }
                            $use_nis = $nis_column !== null;
                            $check = $conn->prepare("SELECT id_leger FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                            $update = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                            $insert = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?)");
                            $imported = 0;
                            $errors = [];
                            $seen_ids = [];

                            for ($i = $header_row + 1; $i < count($rows); $i++) {
                                $identity_column = $use_nis ? $nis_column : $student_id_column;
                                $identity_raw = trim((string) ($rows[$i][$identity_column] ?? ''));
                                $nilai_raw = trim((string) ($rows[$i][$score_column] ?? ''));
                                if ($identity_raw === '' && $nilai_raw === '') {
                                    continue;
                                }
                                if ($use_nis) {
                                    if (!isset($class_student_nis[$identity_raw])) {
                                        $errors[] = 'Baris ' . ($i + 1) . ': NIS tidak ditemukan pada kelas yang dipilih.';
                                        continue;
                                    }
                                    if (count($class_student_nis[$identity_raw]) !== 1) {
                                        $errors[] = 'Baris ' . ($i + 1) . ': NIS terdaftar lebih dari satu kali pada kelas yang dipilih.';
                                        continue;
                                    }
                                    $id_siswa = $class_student_nis[$identity_raw][0];
                                } else {
                                    if (!is_numeric($identity_raw) || (float) $identity_raw < 1 || floor((float) $identity_raw) != (float) $identity_raw) {
                                        $errors[] = 'Baris ' . ($i + 1) . ': ID siswa tidak valid.';
                                        continue;
                                    }
                                    $id_siswa = (int) $identity_raw;
                                    if (!isset($class_student_ids[$id_siswa])) {
                                        $errors[] = 'Baris ' . ($i + 1) . ': Siswa bukan anggota kelas yang dipilih.';
                                        continue;
                                    }
                                }
                                if ($nilai_raw === '') {
                                    continue;
                                }
                                if (!is_numeric($nilai_raw) || (float) $nilai_raw < 0 || (float) $nilai_raw > 100) {
                                    $errors[] = 'Baris ' . ($i + 1) . ': Nilai harus berupa angka 0-100.';
                                    continue;
                                }
                                if (isset($seen_ids[$id_siswa])) {
                                    $errors[] = 'Baris ' . ($i + 1) . ': NIS/ID siswa duplikat.';
                                    continue;
                                }
                                $seen_ids[$id_siswa] = true;

                                $nilai = (float) $nilai_raw;
                                $check->bind_param("iiis", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                                $check->execute();
                                if ($check->get_result()->num_rows > 0) {
                                    $update->bind_param("diiis", $nilai, $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                                    $saved = $update->execute();
                                } else {
                                    $insert->bind_param("iiisd", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran, $nilai);
                                    $saved = $insert->execute();
                                }

                                if ($saved) {
                                    $imported++;
                                } else {
                                    $errors[] = 'Baris ' . ($i + 1) . ': Gagal menyimpan nilai.';
                                }
                            }
                            $check->close();
                            $update->close();
                            $insert->close();

                            if ($imported > 0) {
                                $success_message = "Berhasil mengimport $imported nilai untuk {$context['nama_mapel']}, kelas {$context['nama_kelas']}, semester $semester ($tahun_pelajaran).";
                            }
                            if (!empty($errors)) {
                                $message = 'Ada ' . count($errors) . ' baris yang dilewati: ' . implode(' ', array_slice($errors, 0, 3));
                            } elseif ($imported === 0) {
                                $message = 'Tidak ada nilai yang diimpor. Pastikan kolom nilai telah diisi.';
                            }
                        } catch (Exception $e) {
                            $message = 'Error membaca file: ' . $e->getMessage();
                        } finally {
                            if (is_file($target_file)) {
                                unlink($target_file);
                            }
                        }
                    }
                }
            }
        }
    }
}

// Keep the manual-entry filters aligned with the leger matrix.
$tahun_pelajaran_options = [];
$active_tahun = '';
$tahun_query = $conn->query("SELECT tahun_ajaran, is_active FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
while ($row = $tahun_query->fetch_assoc()) {
    $tahun_pelajaran_options[] = $row['tahun_ajaran'];
    if ($row['is_active'] == 1) {
        $active_tahun = $row['tahun_ajaran'];
    }
}
if (empty($tahun_pelajaran_options)) {
    $tahun_awal_default = intval(date('Y')) - (intval(date('n')) < 7 ? 1 : 0);
    $tahun_pelajaran_options[] = $tahun_awal_default . '/' . ($tahun_awal_default + 1);
}

$default_tahun = $active_tahun ?: $tahun_pelajaran_options[0];
$tahun_pelajaran = $_GET['tahun'] ?? $_GET['filter_tahun'] ?? $_POST['tahun_pelajaran'] ?? $default_tahun;
$semester = intval($_GET['semester'] ?? $_POST['semester'] ?? 1);
$id_kelas = intval($_GET['kelas'] ?? $_GET['filter_kelas'] ?? $_POST['id_kelas'] ?? 0);
$id_mapel = intval($_GET['mapel'] ?? $_GET['filter_mapel'] ?? $_POST['id_mapel'] ?? 0);
if (!in_array($tahun_pelajaran, $tahun_pelajaran_options, true)) {
    $tahun_pelajaran_options[] = $tahun_pelajaran;
}

// Load data
$kelas_list = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas")->fetch_all(MYSQLI_ASSOC);
    $mapel_result = $conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel");
    $mapel_list = [];
    while ($row = $mapel_result->fetch_assoc()) {
        $mapel_list[] = $row;
    }

$siswa_list = [];
if ($id_kelas && $id_mapel) {
    $stmt = $conn->prepare("
        SELECT s.id_siswa, s.nis, s.nama_siswa, 
               COALESCE(ln.nilai, 0) as nilai_current
        FROM tb_siswa s 
        LEFT JOIN tb_leger_nilai ln ON ln.id_siswa = s.id_siswa 
            AND ln.id_pelajaran = ? AND ln.semester = ? AND ln.tahun_pelajaran = ?
        WHERE s.id_kelas = ?
        ORDER BY s.nama_siswa
    ");
    $id_pelajaran = $id_mapel; // Mapel dari form adalah id_pelajaran untuk database
    $stmt->bind_param("iisi", $id_pelajaran, $semester, $tahun_pelajaran, $id_kelas);
    $stmt->execute();
    $siswa_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Input Nilai Manual - Leger</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            color-scheme: light;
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
            max-width: 1500px;
            margin: 0 auto;
            padding: clamp(1rem, 3vw, 2.5rem);
        }
        .page-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        .page-title {
            margin: 0;
            font-size: clamp(1.45rem, 2.5vw, 2rem);
            font-weight: 750;
            letter-spacing: -0.035em;
        }
        .page-subtitle {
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
            margin-bottom: 1.25rem;
            padding: clamp(1rem, 2vw, 1.5rem);
        }
        .section-heading {
            margin-bottom: 1rem;
        }
        .section-heading h2 {
            margin: 0;
            font-size: 1.05rem;
            font-weight: 700;
        }
        .section-heading p {
            margin: 0.25rem 0 0;
            color: var(--muted);
            font-size: 0.9rem;
        }
        .form-label {
            margin-bottom: 0.4rem;
            color: #344563;
            font-size: 0.875rem;
            font-weight: 650;
        }
        .form-select {
            min-height: 44px;
            border-color: #d7dfeb;
            border-radius: 0.65rem;
        }
        .form-select:focus,
        .nilai-input:focus,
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
        .btn-sm {
            min-height: 38px;
            padding: 0.45rem 0.75rem;
        }
        .alert {
            border: 0;
            border-radius: 0.8rem;
        }
        .grade-card {
            margin-bottom: 1.25rem;
        }
        .grade-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
            padding: 1.1rem 1.25rem;
            border-bottom: 1px solid var(--line);
            background: #fff;
        }
        .grade-context {
            color: var(--muted);
            line-height: 1.6;
        }
        .grade-context strong {
            color: var(--ink);
        }
        .grade-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.55rem;
        }
        .table-responsive {
            max-height: min(68vh, 760px);
            border: 0;
        }
        .grade-table {
            min-width: 720px;
            vertical-align: middle;
        }
        .grade-table th {
            position: sticky;
            top: 0;
            z-index: 2;
            padding: 0.9rem 1rem;
            background: #f7f9fc;
            color: #52627a;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.045em;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .grade-table td {
            padding: 0.7rem 1rem;
            border-color: #edf0f5;
        }
        .grade-table tbody tr:hover {
            background: #f8faff;
        }
        .nilai-input {
            width: 108px;
            min-height: 42px;
            border-color: #d7dfeb;
            border-radius: 0.6rem;
            font-weight: 650;
        }
        .current-score {
            color: #344563;
            font-variant-numeric: tabular-nums;
        }
        #importExcelModal .modal-content {
            overflow: hidden;
            border: 0;
            border-radius: 1rem;
            box-shadow: 0 24px 70px rgba(15, 23, 42, 0.24);
        }
        #importExcelModal .modal-header {
            padding: 1.25rem 1.4rem;
            border-bottom: 1px solid var(--line);
        }
        #importExcelModal .modal-body {
            padding: 1.4rem;
        }
        #importExcelModal .modal-footer {
            padding: 1rem 1.4rem;
            border-top: 1px solid var(--line);
        }
        .import-intro {
            margin-bottom: 1.1rem;
            color: var(--muted);
        }
        .import-context {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-bottom: 1.15rem;
        }
        .import-context span {
            padding: 0.35rem 0.65rem;
            border: 1px solid #e1e8f4;
            border-radius: 999px;
            background: #f7f9fc;
            color: #344563;
            font-size: 0.82rem;
            font-weight: 600;
        }
        .import-file-label {
            display: block;
            margin-bottom: 0.45rem;
            color: #344563;
            font-weight: 700;
        }
        .import-file-input {
            padding: 0.8rem;
            border: 1px dashed #aab8cf;
            border-radius: 0.75rem;
            background: #f8faff;
        }
        .import-file-input:focus {
            border-color: var(--brand);
            box-shadow: 0 0 0 0.22rem rgba(49, 87, 213, 0.18);
        }
        .import-file-help,
        .import-file-name {
            color: var(--muted);
            font-size: 0.85rem;
        }
        .import-file-name {
            min-height: 1.3rem;
            margin-top: 0.4rem;
        }
        .import-guide {
            margin: 1rem 0 0;
            padding: 0.9rem 1rem 0.9rem 2.25rem;
            border: 1px solid #dce8ff;
            border-radius: 0.75rem;
            background: #f5f8ff;
            color: #344563;
            font-size: 0.9rem;
        }
        .import-guide li + li {
            margin-top: 0.3rem;
        }
        .empty-state {
            padding: 2.5rem 1rem;
            color: var(--muted);
            text-align: center;
        }
        .empty-state i {
            display: block;
            margin-bottom: 0.8rem;
            color: #94a3b8;
            font-size: 2rem;
        }
        @media (max-width: 640px) {
            .page-heading {
                align-items: flex-start;
            }
            .page-heading .btn {
                flex-shrink: 0;
                padding-inline: 0.65rem;
                font-size: 0.85rem;
            }
            .page-subtitle {
                font-size: 0.9rem;
            }
            .grade-card-header {
                align-items: stretch;
            }
            .grade-actions .btn {
                flex: 1 1 140px;
            }
        }
    </style>
</head>
<body>
    <main class="page-shell">
        <div class="page-heading">
            <div>
                <h1 class="page-title"><i class="fas fa-edit text-primary me-2" aria-hidden="true"></i>Input Nilai Manual</h1>
                <p class="page-subtitle">Kelola nilai siswa berdasarkan tahun pelajaran, semester, kelas, dan mata pelajaran.</p>
            </div>
            <a href="index.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-1"></i>Kembali ke Matrix
            </a>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if ($success_message): ?>
        <div class="alert alert-success" role="status"><?= htmlspecialchars($success_message) ?></div>
        <?php endif; ?>

        <section class="surface-card filter-card" aria-labelledby="filter-heading">
            <div class="section-heading">
                <h2 id="filter-heading">Pilih data nilai</h2>
                <p>Tentukan periode dan kelas untuk melihat daftar siswa.</p>
            </div>
            <div class="row g-3 align-items-end">
                    <div class="col-lg-2 col-md-4 col-sm-6">
                        <label class="form-label" for="tahunPelajaranSelect">Tahun Pelajaran</label>
                        <select class="form-select" id="tahunPelajaranSelect" name="tahun_pelajaran" onchange="updateFilters()">
                            <?php foreach ($tahun_pelajaran_options as $tahun): ?>
                            <option value="<?= htmlspecialchars($tahun) ?>" <?= $tahun_pelajaran === $tahun ? 'selected' : '' ?>><?= htmlspecialchars($tahun) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-1 col-md-2 col-sm-3">
                        <label class="form-label" for="semesterSelect">Semester</label>
                        <select class="form-select" id="semesterSelect" name="semester" onchange="updateFilters()">
                            <?php for($i=1; $i<=6; $i++): ?>
                            <option value="<?= $i ?>" <?= $semester == $i ? 'selected' : '' ?>>S<?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6">
                        <label class="form-label" for="kelasSelect">Kelas</label>
                        <select class="form-select" name="id_kelas" id="kelasSelect" onchange="updateFilters()">
                            <option value="">Pilih Kelas...</option>
                            <?php foreach($kelas_list as $k): ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $id_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['nama_kelas']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-4 col-md-6 col-sm-8">
                        <label class="form-label" for="mapelSelect">Mata Pelajaran</label>
                        <select class="form-select" name="id_mapel" id="mapelSelect" disabled>
                            <option value="">Pilih Mapel...</option>
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-3 col-sm-4 align-self-end">
                        <button type="button" class="btn btn-primary w-100" onclick="loadSiswa()">
                            <i class="fas fa-search me-1"></i> Load Data
                        </button>
                    </div>
            </div>
        </section>

        <?php if (!empty($siswa_list)): ?>
        <section class="surface-card grade-card" aria-label="Daftar nilai siswa">
            <div class="grade-card-header">
                <div class="grade-context">
                    <strong><i class="fas fa-users me-2 text-primary" aria-hidden="true"></i><?= count($siswa_list) ?> Siswa</strong><br>
                    Kelas: <?= $kelas_list[array_search($id_kelas, array_column($kelas_list, 'id_kelas'))]['nama_kelas'] ?? 'Unknown' ?>
                    <span aria-hidden="true">·</span>
                    Mapel: <?= $mapel_list[array_search($id_mapel, array_column($mapel_list, 'id_mapel'))]['nama_mapel'] ?? 'Unknown' ?>
                    <span aria-hidden="true">·</span>
                    S<?= $semester ?> <?= htmlspecialchars($tahun_pelajaran) ?>
                </div>
                <div class="grade-actions">
                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#importExcelModal">
                        <i class="fas fa-upload me-1" aria-hidden="true"></i>Import Excel
                    </button>
                    <button type="button" class="btn btn-outline-success btn-sm" onclick="downloadImportTemplate()">
                        <i class="fas fa-download me-1" aria-hidden="true"></i>Download Template Import Nilai
                    </button>
                    <button type="button" class="btn btn-primary btn-sm" onclick="saveAll()">
                        <i class="fas fa-save me-1" aria-hidden="true"></i>Simpan Semua
                    </button>
                </div>
                <!-- Import Excel Modal -->
                <div class="modal fade" id="importExcelModal" tabindex="-1" aria-labelledby="importExcelTitle" aria-describedby="importExcelDescription">
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header">
                                <div>
                                    <h2 class="modal-title fs-5 fw-bold" id="importExcelTitle">
                                        <i class="fas fa-file-import text-primary me-2" aria-hidden="true"></i>Import Nilai dari Excel
                                    </h2>
                                    <div class="small text-muted mt-1">Unggah nilai untuk kelas dan mata pelajaran terpilih.</div>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                            </div>
                            <form method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="tahun_pelajaran" value="<?= htmlspecialchars($tahun_pelajaran, ENT_QUOTES) ?>">
                                <input type="hidden" name="semester" value="<?= $semester ?>">
                                <input type="hidden" name="id_kelas" value="<?= $id_kelas ?>">
                                <input type="hidden" name="id_mapel" value="<?= $id_mapel ?>">
                                <div class="modal-body">
                                    <p class="import-intro" id="importExcelDescription">Pastikan file sesuai dengan periode berikut agar nilai masuk ke data yang benar.</p>
                                    <div class="import-context" aria-label="Periode impor">
                                        <span><i class="fas fa-calendar-alt me-1 text-primary" aria-hidden="true"></i><?= htmlspecialchars($tahun_pelajaran) ?> · Semester <?= $semester ?></span>
                                        <span><i class="fas fa-chalkboard me-1 text-primary" aria-hidden="true"></i><?= htmlspecialchars($kelas_list[array_search($id_kelas, array_column($kelas_list, 'id_kelas'))]['nama_kelas'] ?? 'Unknown') ?></span>
                                        <span><i class="fas fa-book me-1 text-primary" aria-hidden="true"></i><?= htmlspecialchars($mapel_list[array_search($id_mapel, array_column($mapel_list, 'id_mapel'))]['nama_mapel'] ?? 'Unknown') ?></span>
                                    </div>
                                    <div class="mb-3">
                                        <label for="excel_file" class="import-file-label">Pilih file nilai</label>
                                        <input type="file" class="form-control import-file-input" id="excel_file" name="excel_file" accept=".xls,.xlsx" aria-describedby="excelFileHelp excelFileName" required>
                                        <div class="import-file-help mt-2" id="excelFileHelp">Format yang didukung: Excel .xls atau .xlsx, maksimal 5 MB.</div>
                                        <div class="import-file-name" id="excelFileName" aria-live="polite">Belum ada file dipilih.</div>
                                    </div>
                                    <ol class="import-guide">
                                        <li>Pastikan file memiliki kolom <strong>NIS</strong> dan <strong>Nilai</strong>.</li>
                                        <li>Isi nilai dengan angka dari <strong>0 sampai 100</strong>.</li>
                                        <li>File lama dengan kolom <strong>ID Siswa</strong> tetap didukung.</li>
                                    </ol>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                                    <button type="submit" name="import_excel" class="btn btn-primary">
                                        <i class="fas fa-upload me-1" aria-hidden="true"></i>Import Nilai
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <div class="table-responsive" tabindex="0" aria-label="Tabel nilai siswa; geser horizontal untuk melihat semua kolom">
                <table class="table table-hover mb-0 grade-table">
                    <thead>
                        <tr>
                            <th scope="col">NIS</th>
                            <th scope="col">Nama Siswa</th>
                            <th scope="col">Nilai Saat Ini</th>
                            <th scope="col">Input Baru (0-100)</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($siswa_list as $siswa): ?>
                        <tr>
                            <td><?= htmlspecialchars($siswa['nis']) ?></td>
                            <td><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                            <td class="text-center fw-bold current-score"><?= $siswa['nilai_current'] ?></td>
                            <td>
                                <input type="number" class="form-control form-control-sm nilai-input text-center" 
                                       min="0" max="100" value="<?= $siswa['nilai_current'] ?>"
                                       data-id-siswa="<?= $siswa['id_siswa'] ?>"
                                       data-id-mapel="<?= $id_mapel ?>"
                                       data-semester="<?= $semester ?>"
                                       data-tahun="<?= htmlspecialchars($tahun_pelajaran, ENT_QUOTES) ?>"
                                       aria-label="Nilai baru untuk <?= htmlspecialchars($siswa['nama_siswa'], ENT_QUOTES) ?>"
                                       inputmode="decimal">
                            </td>
                            <td>
                                <button type="button" class="btn btn-outline-primary btn-sm" onclick="saveSiswa(<?= $siswa['id_siswa'] ?>)" aria-label="Simpan nilai <?= htmlspecialchars($siswa['nama_siswa'], ENT_QUOTES) ?>">
                                    <i class="fas fa-save" aria-hidden="true"></i><span class="d-none d-md-inline ms-1">Simpan</span>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php elseif ($id_kelas && $id_mapel): ?>
        <section class="surface-card empty-state" role="status">
            <i class="fas fa-user-group" aria-hidden="true"></i>
            <strong>Belum ada siswa untuk ditampilkan</strong>
            <div class="mt-1">Periksa kembali siswa yang terdaftar pada kelas ini.</div>
        </section>
        <?php endif; ?>

    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let currentParams = {
            tahun: '<?= $tahun_pelajaran ?>',
            semester: <?= $semester ?>,
            kelas: <?= $id_kelas ? $id_kelas : 0 ?>,
            mapel: <?= $id_mapel ? $id_mapel : 0 ?>
        };

        function updateFilters() {
            const tahun = document.querySelector('[name="tahun_pelajaran"]').value;
            const semester = document.querySelector('[name="semester"]').value;
            const kelasSelect = document.getElementById('kelasSelect');
            const mapelSelect = document.getElementById('mapelSelect');
            const kelas = kelasSelect.value;
            
            // Load mapel berdasarkan kelas jurusan
            if (kelas) {
                // Simpan mapel yang sudah dipilih sebelum reload
                const currentMapel = mapelSelect.value || currentParams.mapel;
                
                mapelSelect.disabled = true;
                mapelSelect.innerHTML = '<option>Loading mapel...</option>';
                fetch(`./index.php?action=mapel&kelas=${kelas}`)
                    .then(r => r.json())
                    .then(data => {
                        mapelSelect.innerHTML = '<option value="">Pilih Mapel...</option>';
                        data.forEach(m => {
                            const opt = new Option(m.nama_mapel, m.id_mapel);
                            mapelSelect.add(opt);
                        });
                        
                        // Restore mapel selection jika masih valid
                        if (currentMapel && document.querySelector(`#mapelSelect option[value="${currentMapel}"]`)) {
                            mapelSelect.value = currentMapel;
                        }
                        
                        mapelSelect.disabled = false;
                    })
                    .catch(err => {
                        console.error('Mapel load error:', err);
                        mapelSelect.innerHTML = '<option>Error: ' + err.message + '</option>';
                        mapelSelect.disabled = false;
                    });
            } else {
                mapelSelect.innerHTML = '<option value="">Pilih Kelas dulu</option>';
                mapelSelect.disabled = true;
            }
            
            // Update URL tanpa reload page
            const params = new URLSearchParams(window.location.search);
            params.set('tahun', tahun);
            params.set('semester', semester);
            params.set('kelas', kelas || 0);
            window.history.replaceState({}, '', '?' + params.toString());
        }

        // Auto load mapel on page load if kelas selected
        document.addEventListener('DOMContentLoaded', function() {
            const kelasSelect = document.getElementById('kelasSelect');
            const excelFileInput = document.getElementById('excel_file');
            if (excelFileInput) {
                excelFileInput.addEventListener('change', function() {
                    const fileName = this.files.length ? this.files[0].name : 'Belum ada file dipilih.';
                    document.getElementById('excelFileName').textContent = fileName;
                });
            }
            if (kelasSelect.value) {
                updateFilters();
            }
        });

        function loadSiswa() {
            const kelasSelect = document.getElementById('kelasSelect');
            const mapelSelect = document.getElementById('mapelSelect');
            const tahunSelect = document.querySelector('[name="tahun_pelajaran"]');
            const semesterSelect = document.querySelector('[name="semester"]');
            
            const kelas = kelasSelect.value;
            const mapel = mapelSelect.value;
            if (!kelas || !mapel) {
                alert('Pilih Kelas dan Mapel terlebih dahulu!');
                return;
            }
            
            // Simpan pilihan sebelum reload
            const selectedMapelId = mapel;
            const selectedMapelText = mapelSelect.options[mapelSelect.selectedIndex].text;
            
            // Update URL dengan semua params
            const params = new URLSearchParams();
            params.set('tahun', tahunSelect.value);
            params.set('semester', semesterSelect.value);
            params.set('kelas', kelas);
            params.set('mapel', mapel);
            
            // Reload dengan params lengkap
            window.location.search = params.toString();
        }

        function downloadImportTemplate() {
            const params = new URLSearchParams();
            params.set('tahun', document.querySelector('[name="tahun_pelajaran"]').value);
            params.set('semester', document.querySelector('[name="semester"]').value);
            params.set('kelas', document.getElementById('kelasSelect').value);
            params.set('mapel', document.getElementById('mapelSelect').value);
            params.set('export_excel', '1');
            window.location.href = '?' + params.toString();
        }

        function saveSiswa(id_siswa) {
            const row = document.querySelector(`input[data-id-siswa="${id_siswa}"]`).closest('tr');
            const input = row.querySelector('.nilai-input');
            const nilai = parseFloat(input.value);
            
            if (isNaN(nilai) || nilai < 0 || nilai > 100) {
                alert('Nilai harus 0-100');
                return;
            }

            const formData = new FormData();
            formData.append('save_single', 1);
            formData.append('id_siswa', id_siswa);
            formData.append('id_pelajaran', currentParams.mapel);
            formData.append('semester', currentParams.semester);
            formData.append('tahun_pelajaran', currentParams.tahun);
            formData.append('nilai', nilai);

            fetch('', {method: 'POST', body: formData})
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        input.classList.add('bg-success');
                        setTimeout(() => input.classList.remove('bg-success'), 1000);
                        location.reload(); // Refresh to show updated current nilai
                    } else {
                        alert('Error: ' + data.error);
                        input.classList.add('bg-warning');
                        setTimeout(() => input.classList.remove('bg-warning'), 2000);
                    }
                })
                .catch(err => {
                    console.error('Fetch error:', err);
                    alert('Save error: ' + err);
                });
        }

        function saveAll() {
            const inputs = document.querySelectorAll('.nilai-input');
            let valid = true;
            const savePromises = [];

            // Validasi dulu semua input sebelum menyimpan
            inputs.forEach(input => {
                const nilai = parseFloat(input.value);
                if (isNaN(nilai) || nilai < 0 || nilai > 100) {
                    valid = false;
                    input.classList.add('bg-danger');
                    setTimeout(() => input.classList.remove('bg-danger'), 2000);
                }
            });

            if (!valid) {
                alert('Ada nilai yang tidak valid! Pastikan semua nilai antara 0-100. (Baris yang merah adalah yang error)');
                return;
            }

            // Jika semua valid, baru simpan satu per satu
            inputs.forEach(input => {
                const nilai = parseFloat(input.value);
                const id_siswa = input.dataset.id_siswa;
                const formData = new FormData();
                formData.append('save_single', 1);
                formData.append('id_siswa', id_siswa);
                formData.append('id_pelajaran', currentParams.mapel);
                formData.append('semester', currentParams.semester);
                formData.append('tahun_pelajaran', currentParams.tahun);
                formData.append('nilai', nilai);

                savePromises.push(
                    fetch('', {method: 'POST', body: formData})
                        .then(response => {
                            if (!response.ok) throw new Error('Network error');
                            input.classList.add('bg-success');
                            setTimeout(() => input.classList.remove('bg-success'), 1000);
                            // JANGAN ubah input.value, biarkan tetap sama!
                            return true;
                        })
                        .catch(err => {
                            console.error('Save error for id_siswa ' + id_siswa + ':', err);
                            input.classList.add('bg-warning');
                            setTimeout(() => input.classList.remove('bg-warning'), 2000);
                            throw err;
                        })
                );
            });

            // Tunggu semua simpan selesai
            Promise.allSettled(savePromises)
                .then(results => {
                    const successful = results.filter(r => r.status === 'fulfilled').length;
                    const failed = results.filter(r => r.status === 'rejected').length;
                    
                    if (failed === 0) {
                        alert('Semua ' + successful + ' nilai berhasil disimpan!');
                        location.reload();
                    } else {
                        alert('Berhasil menyimpan ' + successful + ' nilai, tapi ' + failed + ' gagal. Silakan coba lagi untuk yang gagal.');
                        location.reload();
                    }
                })
                .catch(err => {
                    console.error('Bulk save error:', err);
                    alert('Ada error umum saat menyimpan: ' + err.message);
                });
        }

    </script>
</body>
</html>
<?php
session_start();
include '../config/koneksi.php';

require_once '../vendor/autoload.php';

// Include app config if it exists
if (file_exists('../config/app_config.php')) { include '../config/app_config.php'; }
$currentPage = basename($_SERVER['SCRIPT_NAME']);

// Check if user is logged in as admin, guru, atau walas
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'], true)) {
    header("Location: ../login.php");
    exit;
}

// Endpoint AJAX JSON: Grafik Perkembangan Ujian Praktek & Fisik Siswa Lintas Semester
if (isset($_GET['ajax_grafik_siswa']) && $_GET['ajax_grafik_siswa'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    $gid_siswa = (int)($_GET['id_siswa'] ?? 0);
    $gid_mapel = (int)($_GET['id_mapel'] ?? 0);
    if ($gid_siswa <= 0 || $gid_mapel <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Parameter tidak valid.']);
        exit;
    }

    $items_lbl = ['Teknik Pelaksanaan', 'Keselamatan Kerja', 'Efisiensi Waktu', 'Kreativitas Solusi', 'Kualitas Hasil'];
    try {
        $stIt = $conn->prepare("SELECT items_json FROM mapel_items WHERE id_mapel = ? LIMIT 1");
        if ($stIt) {
            $stIt->bind_param('i', $gid_mapel);
            $stIt->execute();
            if ($rIt = $stIt->get_result()->fetch_assoc()) {
                $dec = json_decode($rIt['items_json'], true);
                if (is_array($dec) && !empty($dec)) $items_lbl = array_slice($dec, 0, 10);
            }
            $stIt->close();
        }
    } catch (Throwable $e) {}

    $history = [];
    try {
        $stH = $conn->prepare("SELECT * FROM tb_ujian_praktek WHERE id_siswa = ? AND id_mapel = ? ORDER BY tahun_pelajaran ASC, semester ASC");
        if ($stH) {
            $stH->bind_param('ii', $gid_siswa, $gid_mapel);
            $stH->execute();
            $resH = $stH->get_result();
            while ($rh = $resH->fetch_assoc()) {
                $scores = [];
                $sum = 0.0; $cnt = 0;
                foreach ($items_lbl as $idx => $lbl) {
                    $col = 'item' . ($idx + 1) . '_score';
                    $v = (isset($rh[$col]) && $rh[$col] !== '' && $rh[$col] !== null) ? (float)$rh[$col] : null;
                    $scores[] = $v;
                    if ($v !== null) { $sum += $v; $cnt++; }
                }
                $avg = (isset($rh['total_nilai']) && (float)$rh['total_nilai'] > 0)
                    ? (float)$rh['total_nilai']
                    : ($cnt > 0 ? round($sum / $cnt, 2) : 0.0);
                $history[] = [
                    'tahun'   => (string)($rh['tahun_pelajaran'] ?? ''),
                    'semester'=> (int)($rh['semester'] ?? 0),
                    'label'   => (string)($rh['tahun_pelajaran'] ?? '') . ' S' . (int)($rh['semester'] ?? 0),
                    'scores'  => $scores,
                    'avg'     => $avg,
                    'catatan' => (string)($rh['catatan'] ?? ''),
                ];
            }
            $stH->close();
        }
    } catch (Throwable $e) {}

    $fisik_hist = [];
    try {
        $stF = $conn->prepare("SELECT tahun_pelajaran, semester, tinggi_badan, berat_badan, imt, kategori_imt FROM fisik_siswa_riwayat WHERE id_siswa = ? ORDER BY tahun_pelajaran ASC, semester ASC");
        if ($stF) {
            $stF->bind_param('i', $gid_siswa);
            $stF->execute();
            $resF = $stF->get_result();
            while ($rf = $resF->fetch_assoc()) {
                $fisik_hist[] = [
                    'label'    => (string)$rf['tahun_pelajaran'] . ' S' . (int)$rf['semester'],
                    'tinggi'   => (float)$rf['tinggi_badan'],
                    'berat'    => (float)$rf['berat_badan'],
                    'imt'      => $rf['imt'] !== null ? (float)$rf['imt'] : null,
                    'kategori' => (string)($rf['kategori_imt'] ?? ''),
                ];
            }
            $stF->close();
        }
    } catch (Throwable $e) {}

    echo json_encode([
        'ok'      => true,
        'items'   => $items_lbl,
        'history' => $history,
        'fisik'   => $fisik_hist,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['uprak_csrf_token']) || !is_string($_SESSION['uprak_csrf_token'])) {
    try {
        $_SESSION['uprak_csrf_token'] = bin2hex(random_bytes(32));
    } catch (Exception $e) {
        $_SESSION['uprak_csrf_token'] = hash('sha256', uniqid('uprak_', true) . mt_rand());
    }
}
$csrf_token = $_SESSION['uprak_csrf_token'];

$is_admin = ($_SESSION['level'] === 'admin');
$id_guru  = (int)($_SESSION['id_guru'] ?? 0);

// Get guru's data
$guru = ['nama_guru' => $_SESSION['nama_user'] ?? 'Admin', 'nip' => '', 'mapel' => ''];
if ($id_guru > 0) {
    $query = "SELECT nama_guru, nip, mapel FROM guru WHERE id_guru = ?";
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("i", $id_guru);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($rG = $result->fetch_assoc()) {
            $guru = $rG;
        }
        $stmt->close();
    }
}

// Ambil daftar tahun pelajaran dari tb_tahun_ajaran dan tentukan tahun ajaran aktif sebagai default
$tahun_pelajaran_options = [];
$active_tahun = '';
$tahun_res = @$conn->query("SELECT tahun_ajaran, is_active FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
if ($tahun_res) {
    while ($tr = $tahun_res->fetch_assoc()) {
        $tahun_pelajaran_options[] = $tr['tahun_ajaran'];
        if ((int)$tr['is_active'] === 1 && $active_tahun === '') {
            $active_tahun = $tr['tahun_ajaran'];
        }
    }
}
if (empty($tahun_pelajaran_options)) {
    $tahun_awal_default = intval(date('Y')) - (intval(date('n')) < 7 ? 1 : 0);
    $tahun_pelajaran_options = [$tahun_awal_default . '/' . ($tahun_awal_default + 1)];
}
$default_tahun = $active_tahun !== '' ? $active_tahun : $tahun_pelajaran_options[0];

// Validasi dan ambil nilai filter di awal sebelum POST / Import
$tingkat_options = ['x', 'xi', 'xii'];
$raw_tingkat     = strtolower(trim((string)($_GET['filter_tingkat'] ?? 'x')));
$filter_tingkat  = in_array($raw_tingkat, $tingkat_options, true) ? $raw_tingkat : 'x';
$filter_kelas    = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel    = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_semester = isset($_GET['filter_semester']) ? max(1, min(6, intval($_GET['filter_semester']))) : 1;
$filter_tahun    = isset($_GET['filter_tahun']) && trim($_GET['filter_tahun']) !== '' ? trim($_GET['filter_tahun']) : $default_tahun;

// Ambil daftar mapel sesuai peran (Admin = semua mapel, Guru/Walas = mapel ampuannya)
$mapel_array = [];
if ($is_admin || $id_guru <= 0) {
    if ($resM = @$conn->query("SELECT * FROM mapel ORDER BY nama_mapel")) {
        while ($row = $resM->fetch_assoc()) {
            $mapel_array[] = $row;
        }
    }
} else {
    $mapel_stmt = $conn->prepare("SELECT m.* FROM guru_mapel gm JOIN mapel m ON gm.id_mapel = m.id_mapel WHERE gm.id_guru = ? ORDER BY m.nama_mapel");
    if ($mapel_stmt) {
        $mapel_stmt->bind_param("i", $id_guru);
        $mapel_stmt->execute();
        $mapel_result = $mapel_stmt->get_result();
        while ($row = $mapel_result->fetch_assoc()) {
            $mapel_array[] = $row;
        }
        $mapel_stmt->close();
    }
    if (empty($mapel_array) && !empty($guru['mapel'])) {
        $mapel_stmt = $conn->prepare("SELECT * FROM mapel WHERE nama_mapel = ? ORDER BY nama_mapel");
        if ($mapel_stmt) {
            $mapel_stmt->bind_param("s", $guru['mapel']);
            $mapel_stmt->execute();
            $mapel_result = $mapel_stmt->get_result();
            while ($row = $mapel_result->fetch_assoc()) {
                $mapel_array[] = $row;
            }
            $mapel_stmt->close();
        }
    }
}

// Auto-select first mapel jika belum dipilih
if ($filter_mapel == 0 && count($mapel_array) > 0) {
    $filter_mapel = (int)$mapel_array[0]['id_mapel'];
}

// Deteksi kolom item*_score dan apakah total_nilai generated pada tb_ujian_praktek
$available_item_cols = [];
$has_total_nilai_col = false;
$total_nilai_is_generated = false;
if ($col_res = @$conn->query("SHOW COLUMNS FROM tb_ujian_praktek")) {
    while ($col = $col_res->fetch_assoc()) {
        $field = (string)$col['Field'];
        if (preg_match('/^item(\d+)_score$/', $field, $cm)) {
            $available_item_cols[(int)$cm[1]] = $field;
        } elseif ($field === 'total_nilai') {
            $has_total_nilai_col = true;
            $total_nilai_is_generated = (stripos((string)($col['Extra'] ?? ''), 'GENERATED') !== false);
        }
    }
}
$max_db_items = !empty($available_item_cols) ? max(array_keys($available_item_cols)) : 10;

// Load dynamic item names from mapel_items table (setelah auto-select $filter_mapel)
$dynamic_items = ['Teknik Pelaksanaan', 'Keselamatan Kerja', 'Efisiensi Waktu', 'Kreativitas Solusi', 'Kualitas Hasil'];
if ($filter_mapel > 0) {
    $stmt_items = $conn->prepare("SELECT items_json FROM mapel_items WHERE id_mapel = ?");
    if ($stmt_items) {
        $stmt_items->bind_param("i", $filter_mapel);
        $stmt_items->execute();
        $result_items = $stmt_items->get_result();
        if ($result_items->num_rows > 0) {
            $row = $result_items->fetch_assoc();
            $decoded_items = json_decode($row['items_json'], true);
            if (is_array($decoded_items) && !empty($decoded_items)) {
                $dynamic_items = $decoded_items;
            }
        }
        $stmt_items->close();
    }
}
$item_names = [];
$item_count = min(count($dynamic_items), $max_db_items, 10);
for ($i = 0; $i < $item_count; $i++) {
    $item_names["item" . ($i + 1)] = $dynamic_items[$i];
}

// Ambil daftar siswa untuk kelas terpilih (dibutuhkan juga saat Preview Import Excel)
$siswa_list = [];
if ($filter_kelas > 0) {
    $stmt_sw = $conn->prepare("
        SELECT s.*, k.nama_kelas
        FROM tb_siswa s
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE s.id_kelas = ?
        ORDER BY s.nama_siswa
    ");
    if ($stmt_sw) {
        $stmt_sw->bind_param("i", $filter_kelas);
        $stmt_sw->execute();
        $siswa_result = $stmt_sw->get_result();
        while ($row = $siswa_result->fetch_assoc()) {
            $siswa_list[] = $row;
        }
        $stmt_sw->close();
    }
}

// Handle regular save & Excel import save
$message = '';
$import_errors = [];
$import_preview = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted_csrf = (string)($_POST['csrf_token'] ?? '');
    if ($posted_csrf === '' || !hash_equals($csrf_token, $posted_csrf)) {
        $import_errors[] = 'Token keamanan tidak valid. Silakan muat ulang halaman lalu coba lagi.';
    } elseif (isset($_POST['simpan_nilai'])) {
        $id_mapel        = intval($_POST['id_mapel'] ?? $filter_mapel);
        $semester        = max(1, min(6, intval($_POST['semester'] ?? $filter_semester)));
        $tahun_pelajaran = trim((string)($_POST['tahun_pelajaran'] ?? $filter_tahun));

        // Kumpulkan data per siswa dari form manual (nilai_{item}_{id_siswa} & catatan_{id_siswa}) atau import_data
        $records_by_siswa = [];

        if (isset($_POST['import_data']) && is_array($_POST['import_data'])) {
            foreach ($_POST['import_data'] as $imp_row) {
                $sid = intval($imp_row['id_siswa'] ?? 0);
                if ($sid <= 0) continue;
                $items_val = [];
                for ($i = 1; $i <= $item_count; $i++) {
                    $raw = isset($imp_row["item$i"]) ? trim((string)$imp_row["item$i"]) : '';
                    $items_val[$i] = ($raw !== '' && is_numeric($raw)) ? floatval($raw) : null;
                }
                $records_by_siswa[$sid] = [
                    'items'   => $items_val,
                    'catatan' => trim((string)($imp_row['catatan'] ?? '')),
                ];
            }
        } else {
            foreach ($_POST as $key => $value) {
                if (preg_match('/^nilai_(\d+)_(\d+)$/', (string)$key, $m)) {
                    $item_idx = (int)$m[1];
                    $sid      = (int)$m[2];
                    if ($item_idx >= 1 && $item_idx <= $item_count && $sid > 0) {
                        if (!isset($records_by_siswa[$sid])) {
                            $records_by_siswa[$sid] = ['items' => [], 'catatan' => ''];
                        }
                        $raw = trim((string)$value);
                        $records_by_siswa[$sid]['items'][$item_idx] = ($raw !== '' && is_numeric($raw)) ? floatval($raw) : null;
                    }
                } elseif (preg_match('/^catatan_(\d+)$/', (string)$key, $m)) {
                    $sid = (int)$m[1];
                    if ($sid > 0) {
                        if (!isset($records_by_siswa[$sid])) {
                            $records_by_siswa[$sid] = ['items' => [], 'catatan' => ''];
                        }
                        $records_by_siswa[$sid]['catatan'] = trim((string)$value);
                    }
                }
            }
        }

        $saved_count   = 0;
        $deleted_count = 0;

        $stmtCheck = $conn->prepare("SELECT id_ujian FROM tb_ujian_praktek WHERE id_siswa = ? AND id_mapel = ? AND semester = ? AND tahun_pelajaran = ? LIMIT 1");
        $stmtDel   = $conn->prepare("DELETE FROM tb_ujian_praktek WHERE id_siswa = ? AND id_mapel = ? AND semester = ? AND tahun_pelajaran = ?");

        // Siapkan daftar kolom skor yang valid
        $score_cols = [];
        for ($i = 1; $i <= $item_count; $i++) {
            $col = "item{$i}_score";
            if (empty($available_item_cols) || isset($available_item_cols[$i])) {
                $score_cols[$i] = $col;
            }
        }
        $write_total = ($has_total_nilai_col && !$total_nilai_is_generated);

        // Siapkan prepared statement UPDATE & INSERT secara dinamis sekali saja
        $upd_sets = [];
        foreach ($score_cols as $col) {
            $upd_sets[] = "`$col` = ?";
        }
        $upd_sets[] = "catatan = ?";
        if ($write_total) {
            $upd_sets[] = "total_nilai = ?";
        }
        $stmtUpd = $conn->prepare("UPDATE tb_ujian_praktek SET " . implode(', ', $upd_sets) . " WHERE id_siswa = ? AND id_mapel = ? AND semester = ? AND tahun_pelajaran = ?");

        $ins_cols = ['id_siswa', 'id_mapel', 'semester', 'tahun_pelajaran', 'input_by'];
        foreach ($score_cols as $col) {
            $ins_cols[] = "`$col`";
        }
        $ins_cols[] = 'catatan';
        if ($write_total) {
            $ins_cols[] = 'total_nilai';
        }
        $ins_placeholders = implode(', ', array_fill(0, count($ins_cols), '?'));
        $stmtIns = $conn->prepare("INSERT INTO tb_ujian_praktek (" . implode(', ', $ins_cols) . ") VALUES ($ins_placeholders)");

        foreach ($records_by_siswa as $sid => $rec) {
            $sum = 0.0;
            $cnt = 0;
            $has_any_score = false;
            $ordered_scores = [];
            foreach ($score_cols as $i => $col) {
                $v = array_key_exists($i, $rec['items']) ? $rec['items'][$i] : null;
                $ordered_scores[] = $v;
                if ($v !== null) {
                    $has_any_score = true;
                    $sum += $v;
                    $cnt++;
                }
            }
            $catatan = $rec['catatan'];
            $avg_val = $cnt > 0 ? round($sum / $cnt, 2) : 0.0;

            $exists = false;
            if ($stmtCheck) {
                $stmtCheck->bind_param("iiis", $sid, $id_mapel, $semester, $tahun_pelajaran);
                $stmtCheck->execute();
                $exists = ($stmtCheck->get_result()->num_rows > 0);
            }

            if (!$has_any_score && $catatan === '') {
                if ($exists && $stmtDel) {
                    $stmtDel->bind_param("iiis", $sid, $id_mapel, $semester, $tahun_pelajaran);
                    if ($stmtDel->execute()) {
                        $deleted_count++;
                    }
                }
                continue;
            }

            if ($exists && $stmtUpd) {
                $types  = str_repeat('d', count($ordered_scores)) . 's' . ($write_total ? 'd' : '') . 'iiis';
                $params = $ordered_scores;
                $params[] = $catatan;
                if ($write_total) $params[] = $avg_val;
                $params[] = $sid;
                $params[] = $id_mapel;
                $params[] = $semester;
                $params[] = $tahun_pelajaran;
                $stmtUpd->bind_param($types, ...$params);
                if ($stmtUpd->execute()) {
                    $saved_count++;
                }
            } elseif (!$exists && $stmtIns) {
                $types  = 'iiisi' . str_repeat('d', count($ordered_scores)) . 's' . ($write_total ? 'd' : '');
                $params = [$sid, $id_mapel, $semester, $tahun_pelajaran, $id_guru];
                foreach ($ordered_scores as $sv) {
                    $params[] = $sv;
                }
                $params[] = $catatan;
                if ($write_total) $params[] = $avg_val;
                $stmtIns->bind_param($types, ...$params);
                if ($stmtIns->execute()) {
                    $saved_count++;
                }
            }
        }

        if ($stmtCheck) $stmtCheck->close();
        if ($stmtDel)   $stmtDel->close();
        if ($stmtUpd)   $stmtUpd->close();
        if ($stmtIns)   $stmtIns->close();

        if ($saved_count > 0 || $deleted_count > 0) {
            $parts = [];
            if ($saved_count > 0)   $parts[] = "$saved_count data siswa berhasil disimpan";
            if ($deleted_count > 0) $parts[] = "$deleted_count data kosong dihapus";
            $message = implode(', ', $parts) . '!';
        } else {
            $message = 'Tidak ada perubahan data nilai yang disimpan.';
        }
    } elseif (isset($_POST['preview_import']) && $filter_kelas > 0 && $filter_mapel > 0) {
        if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === UPLOAD_ERR_OK) {
            try {
                $file_tmp  = $_FILES['excel_file']['tmp_name'];
                $orig_name = strtolower((string)($_FILES['excel_file']['name'] ?? ''));
                $ext       = pathinfo($orig_name, PATHINFO_EXTENSION);

                // Baca seluruh baris menjadi array 1-indexed [rowNum => [col0, col1, ...]]
                // Mendukung .xlsx (tanpa ext-zip via simple_xlsx_reader), .xls (BIFF8), dan .csv!
                $all_rows = [];
                if ($ext === 'xlsx' && !class_exists('ZipArchive')) {
                    require_once __DIR__ . '/../includes/simple_xlsx_reader.php';
                    $all_rows = simple_xlsx_read_rows($file_tmp);
                } elseif ($ext === 'xls') {
                    $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xls();
                    $spreadsheet = $reader->load($file_tmp);
                    $sheet = $spreadsheet->getActiveSheet();
                    $maxR = $sheet->getHighestRow();
                    for ($r = 1; $r <= $maxR; $r++) {
                        $all_rows[$r] = $sheet->rangeToArray("{$r}:{$r}")[0] ?? [];
                    }
                } elseif ($ext === 'csv') {
                    $reader = new \PhpOffice\PhpSpreadsheet\Reader\Csv();
                    $spreadsheet = $reader->load($file_tmp);
                    $sheet = $spreadsheet->getActiveSheet();
                    $maxR = $sheet->getHighestRow();
                    for ($r = 1; $r <= $maxR; $r++) {
                        $all_rows[$r] = $sheet->rangeToArray("{$r}:{$r}")[0] ?? [];
                    }
                } else {
                    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file_tmp);
                    $sheet = $spreadsheet->getActiveSheet();
                    $maxR = $sheet->getHighestRow();
                    for ($r = 1; $r <= $maxR; $r++) {
                        $all_rows[$r] = $sheet->rangeToArray("{$r}:{$r}")[0] ?? [];
                    }
                }

                // Cari baris header secara otomatis (baris 1 s.d. 15)
                $header_row_num        = 1;
                $item_header_positions = [];
                $nis_pos               = false;
                $catatan_pos           = false;
                $item_values_list      = array_values($item_names);

                foreach ($all_rows as $r => $row_cells) {
                    if ($r > 15) break;
                    $tmp_nis   = false;
                    $tmp_items = [];
                    $tmp_cat   = false;
                    for ($col = 0; $col < count($row_cells); $col++) {
                        $h = trim((string)($row_cells[$col] ?? ''));
                        if (strtolower($h) === 'nis') {
                            $tmp_nis = $col;
                        } elseif (in_array($h, $item_values_list, true)) {
                            $index = array_search($h, $item_values_list, true) + 1;
                            $tmp_items[$index] = $col;
                        } elseif (strtolower($h) === 'catatan') {
                            $tmp_cat = $col;
                        }
                    }
                    if ($tmp_nis !== false) {
                        $header_row_num        = $r;
                        $nis_pos               = $tmp_nis;
                        $item_header_positions = $tmp_items;
                        $catatan_pos           = $tmp_cat;
                        break;
                    }
                }

                if ($nis_pos === false) {
                    $import_errors[] = 'Header NIS tidak ditemukan pada baris 1–15 file Excel.';
                }
                if (count($item_header_positions) !== $item_count) {
                    $import_errors[] = 'Header item tidak lengkap. Wajib persis: ' . implode(', ', $item_values_list);
                }

                if (empty($import_errors)) {
                    $preview_data = [];
                    $nis_to_id    = [];
                    foreach ($siswa_list as $s) {
                        $nis_key = trim((string)$s['nis']);
                        if ($nis_key !== '') {
                            $nis_to_id[$nis_key] = (int)$s['id_siswa'];
                        }
                    }

                    foreach ($all_rows as $row => $row_cells) {
                        if ($row <= $header_row_num) continue;
                        if (count($preview_data) >= 100) break;

                        $nis = trim((string)($row_cells[$nis_pos] ?? ''));
                        if ($nis === '' || !isset($nis_to_id[$nis])) continue;

                        $data = ['id_siswa' => $nis_to_id[$nis], 'nis' => $nis];
                        foreach ($item_header_positions as $item_idx => $col) {
                            $val = $row_cells[$col] ?? null;
                            if ($val !== null && $val !== '') {
                                $norm = str_replace(',', '.', trim((string)$val));
                                $data["item$item_idx"] = is_numeric($norm) ? floatval($norm) : null;
                            } else {
                                $data["item$item_idx"] = null;
                            }
                        }
                        if ($catatan_pos !== false) {
                            $data['catatan'] = trim((string)($row_cells[$catatan_pos] ?? ''));
                        }
                        $preview_data[] = $data;
                    }

                    if (empty($preview_data)) {
                        $import_errors[] = 'Tidak ada baris dengan NIS yang cocok dengan siswa pada kelas ini.';
                    } else {
                        $import_preview = $preview_data;
                    }
                }
            } catch (Throwable $e) {
                $import_errors[] = 'Gagal membaca file Excel: ' . $e->getMessage();
            }
        } else {
            $import_errors[] = 'File Excel tidak valid atau gagal diunggah.';
        }
    }
}

// Get existing data
$data_by_siswa = [];
if ($filter_mapel > 0 && $filter_kelas > 0) {
    $score_fields = [];
    for ($i = 1; $i <= $item_count; $i++) {
        if (empty($available_item_cols) || isset($available_item_cols[$i])) {
            $score_fields[] = "item{$i}_score";
        }
    }
    $select_cols = array_merge(['id_siswa'], $score_fields, ['catatan']);
    if ($has_total_nilai_col) {
        $select_cols[] = 'total_nilai';
    }
    $stmtNilai = $conn->prepare("
        SELECT " . implode(', ', $select_cols) . "
        FROM tb_ujian_praktek
        WHERE id_mapel = ? AND semester = ? AND tahun_pelajaran = ?
    ");
    if ($stmtNilai) {
        $stmtNilai->bind_param("iis", $filter_mapel, $filter_semester, $filter_tahun);
        $stmtNilai->execute();
        $nilai_query = $stmtNilai->get_result();
        while ($row = $nilai_query->fetch_assoc()) {
            $data_by_siswa[$row['id_siswa']] = $row;
        }
        $stmtNilai->close();
    }
}

// Get mapel name
$mapel_name = '';
foreach ($mapel_array as $m) {
    if ((int)$m['id_mapel'] === (int)$filter_mapel) {
        $mapel_name = $m['nama_mapel'];
        break;
    }
}
?>

    

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ujian Praktek - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        .nilai-input { width: 70px; text-align: center; }
        .student-row:hover { background-color: #f8f9fa; }
        .item-header { background-color: #e9ecef; font-weight: bold; }
        .total-col { background-color: #d4edda; font-weight: bold; }
        .uprak-filter-card {
            border: 1px solid #dfe7e1;
            border-radius: 16px;
            background: #ffffff;
            box-shadow: 0 6px 20px rgba(5, 61, 46, 0.05);
            overflow: hidden;
        }
        .uprak-filter-head {
            padding: 12px 18px;
            background: linear-gradient(125deg, #f0fdf4 0%, #ffffff 100%);
            border-bottom: 1px solid #e2ebe5;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .uprak-filter-label {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #475569;
            margin-bottom: 5px;
            display: block;
        }
        .uprak-filter-card .form-select {
            border-radius: 10px;
            border-color: #cbd5e1;
            font-size: 0.88rem;
            font-weight: 500;
            padding: 0.48rem 2rem 0.48rem 0.75rem;
        }
        .uprak-filter-card .form-select:focus {
            border-color: #065f46;
            box-shadow: 0 0 0 0.2rem rgba(6, 95, 70, 0.14);
        }
        .uprak-summary-bar {
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            padding: 10px 18px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            font-size: 0.82rem;
        }
        .uprak-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 999px;
            background: #ffffff;
            border: 1px solid #dbe4de;
            color: #1e293b;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-flask me-2"></i>
                Input Ujian Praktek
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column">
            <div class="group-card">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="mb-0"><i class="fas fa-flask"></i> Input Ujian Praktek (<?= $item_count ?> Item Uji)</h2>
                    <div>
                        <a href="manage_items_ujian.php?mapel=<?= $filter_mapel ?>" class="btn btn-info btn-sm me-2"><i class="fas fa-cogs"></i> Kelola Item</a>
                        <a href="index.php" class="btn btn-secondary btn-sm">
                            <i class="fas fa-arrow-left"></i> Kembali
                        </a>
                    </div>
                </div>

    <?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if (!empty($import_errors)): ?>
    <div class="alert alert-danger">
        <ul>
            <?php foreach ($import_errors as $err): ?>
            <li><?= htmlspecialchars($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <!-- Filters (Modern & Rapi) -->
    <div class="uprak-filter-card mb-3">
        <div class="uprak-filter-head">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <span class="fw-bold text-success" style="font-size:0.92rem;">
                    <i class="fas fa-sliders-h me-1"></i>Filter Ujian Praktek
                </span>
                <?php if ($mapel_name !== ''): ?>
                <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-1 fw-semibold">
                    <i class="fas fa-book-open me-1"></i><?= htmlspecialchars($mapel_name) ?>
                </span>
                <?php endif; ?>
            </div>
            <?php if ($filter_kelas > 0 && $filter_mapel > 0): ?>
            <a href="download_template.php?<?= http_build_query($_GET) ?>" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold shadow-sm" target="_blank">
                <i class="fas fa-file-excel me-1"></i>Download Template Excel
            </a>
            <?php endif; ?>
        </div>

        <div class="p-3">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-6 col-md-2">
                    <label class="uprak-filter-label" for="flt_tahun">Tahun Pelajaran</label>
                    <select id="flt_tahun" name="filter_tahun" class="form-select" onchange="this.form.submit()">
                        <?php foreach ($tahun_pelajaran_options as $tahun): ?>
                        <option value="<?= htmlspecialchars($tahun) ?>" <?= $filter_tahun == $tahun ? 'selected' : '' ?>>
                            <?= htmlspecialchars($tahun) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="uprak-filter-label" for="flt_semester">Semester</label>
                    <select id="flt_semester" name="filter_semester" class="form-select" onchange="this.form.submit()">
                        <?php for ($i = 1; $i <= 6; $i++): ?>
                        <option value="<?= $i ?>" <?= $filter_semester == $i ? 'selected' : '' ?>>
                            Semester <?= $i ?>
                        </option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-4 col-md-2">
                    <label class="uprak-filter-label" for="flt_tingkat">Tingkat</label>
                    <select id="flt_tingkat" name="filter_tingkat" class="form-select" onchange="this.form.submit()">
                        <?php foreach ($tingkat_options as $tingkat): ?>
                        <option value="<?= $tingkat ?>" <?= $filter_tingkat == $tingkat ? 'selected' : '' ?>>
                            Kelas <?= strtoupper($tingkat) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-8 col-md-2">
                    <label class="uprak-filter-label" for="flt_kelas">Kelas</label>
                    <select id="flt_kelas" name="filter_kelas" class="form-select" onchange="this.form.submit()">
                        <option value="0">-- Pilih Kelas --</option>
                        <?php
                        $tingkat_upper  = strtoupper($filter_tingkat);
                        $tingkat_regexp = '^' . $tingkat_upper . '([^I]|$)';
                        $stmt_kls = $conn->prepare("SELECT * FROM tb_kelas WHERE UPPER(TRIM(nama_kelas)) REGEXP ? ORDER BY nama_kelas");
                        if ($stmt_kls) {
                            $stmt_kls->bind_param("s", $tingkat_regexp);
                            $stmt_kls->execute();
                            $kelas_result_filter = $stmt_kls->get_result();
                            while ($k = $kelas_result_filter->fetch_assoc()):
                        ?>
                        <option value="<?= (int)$k['id_kelas'] ?>" <?= $filter_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($k['nama_kelas']) ?>
                        </option>
                        <?php
                            endwhile;
                            $stmt_kls->close();
                        }
                        ?>
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <label class="uprak-filter-label" for="flt_mapel">Mata Pelajaran</label>
                    <select id="flt_mapel" name="filter_mapel" class="form-select" onchange="this.form.submit()">
                        <option value="0">-- Pilih Mata Pelajaran --</option>
                        <?php foreach ($mapel_array as $mapel): ?>
                        <option value="<?= (int)$mapel['id_mapel'] ?>" <?= $filter_mapel == $mapel['id_mapel'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($mapel['nama_mapel']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>

        <?php if ($filter_kelas > 0 && $filter_mapel > 0): ?>
        <div class="uprak-summary-bar">
            <span class="uprak-chip"><i class="fas fa-chalkboard text-success"></i><?= htmlspecialchars($siswa_list[0]['nama_kelas'] ?? '-') ?></span>
            <span class="uprak-chip"><i class="fas fa-layer-group text-primary"></i>Tingkat <?= strtoupper($filter_tingkat) ?></span>
            <span class="uprak-chip"><i class="fas fa-calendar-alt text-warning"></i>Sem. <?= $filter_semester ?> &bull; <?= htmlspecialchars($filter_tahun) ?></span>
            <span class="uprak-chip"><i class="fas fa-users text-info"></i><?= count($siswa_list) ?> Siswa</span>
            <span class="uprak-chip"><i class="fas fa-list-check text-secondary"></i><?= $item_count ?> Aspek Uji</span>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($filter_kelas > 0 && $filter_mapel > 0): ?>

    <?php if ($import_preview): ?>
    <div class="card mb-4">
        <div class="card-header bg-primary text-white d-flex justify-content-between">
            <h6><i class="fas fa-table"></i> Preview Data Excel (<?= count($import_preview) ?> baris)</h6>
            <div>
                <form method="POST" class="d-inline">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="id_mapel" value="<?= $filter_mapel ?>">
                    <input type="hidden" name="semester" value="<?= $filter_semester ?>">
                    <input type="hidden" name="tahun_pelajaran" value="<?= htmlspecialchars($filter_tahun) ?>">
                    <input type="hidden" name="simpan_nilai" value="1">
                    <?php foreach ($import_preview as $idx => $row): ?>
                    <input type="hidden" name="import_data[<?= $idx ?>][id_siswa]" value="<?= (int)$row['id_siswa'] ?>">
                    <?php foreach (array_keys($item_names) as $item_key): ?>
                    <input type="hidden" name="import_data[<?= $idx ?>][<?= $item_key ?>]" value="<?= htmlspecialchars((string)($row[$item_key] ?? '')) ?>">
                    <?php endforeach; ?>
                    <input type="hidden" name="import_data[<?= $idx ?>][catatan]" value="<?= htmlspecialchars((string)($row['catatan'] ?? '')) ?>">
                    <?php endforeach; ?>
                    <button type="submit" class="btn btn-success btn-sm" onclick="return confirm('Simpan <?= count($import_preview) ?> data?')">
                        <i class="fas fa-save"></i> Simpan Semua
                    </button>
                </form>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-striped">
                <thead class="table-dark">
                    <tr>
                        <th>NIS</th>
                        <?php foreach ($item_names as $name): ?>
                        <th><?= htmlspecialchars($name) ?></th>
                        <?php endforeach; ?>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($import_preview as $row): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($row['nis']) ?></strong></td>
                        <?php foreach (array_keys($item_names) as $item_key): ?>
                        <td class="text-center"><?= $row[$item_key] ?? '-' ?></td>
                        <?php endforeach; ?>
                        <td><?= htmlspecialchars($row['catatan'] ?? '') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Excel Import Form -->
    <?php if ($filter_kelas > 0 && $filter_mapel > 0 && !$import_preview): ?>
    <div class="card mb-4">
        <div class="card-header bg-success text-white">
            <h6><i class="fas fa-file-excel"></i> 📥 Import Nilai dari Excel</h6>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="preview_import" value="1">
                <div class="row">
                    <div class="col-md-8">
                        <h6>Format Excel (wajib header persis):</h6>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>NIS</th>
                                        <?php foreach ($item_names as $name): ?>
                                        <th><?= htmlspecialchars($name) ?></th>
                                        <?php endforeach; ?>
                                        <th>Catatan</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                        <small class="text-muted">
                            • NIS harus sama dengan siswa kelas ini<br>
                            • Nilai kosong = hapus/hapus data lama<br>
                            • Max 100 baris per import
                        </small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold">Upload Excel (.xlsx / .xls / .csv)</label>
                        <input type="file" name="excel_file" class="form-control" accept=".xlsx,.xls,.csv" required>
                        <button type="submit" class="btn btn-primary mt-2 w-100">
                            <i class="fas fa-eye"></i> Preview & Import
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- Main Data Table -->
    <?php
    $is_pjok_mapel = (bool)preg_match('/pjok|jasmani|olahraga/i', (string)($mapel_name ?? ''));
    $fisik_by_siswa = [];
    if ($is_pjok_mapel && !empty($siswa_list)) {
        $siswa_ids = array_map(function($s) { return (int)$s['id_siswa']; }, $siswa_list);
        $in_ids = implode(',', $siswa_ids);
        try {
            $res_fisik = $conn->query("SELECT id_siswa, tinggi_badan, berat_badan, imt, kategori_imt FROM fisik_siswa WHERE id_siswa IN ($in_ids)");
            if ($res_fisik) {
                while ($rf = $res_fisik->fetch_assoc()) {
                    $fisik_by_siswa[(int)$rf['id_siswa']] = $rf;
                }
            }
        } catch (Throwable $e) {}
    }
    ?>

    <?php if ($is_pjok_mapel && !empty($siswa_list)): ?>
    <!-- Panel Analisis Machine Learning & Standar Kebugaran Nasional (TKJI) -->
    <div class="card mb-4 border-0 shadow-sm rounded-4 overflow-hidden" style="border:1px solid #d1e7dd !important;">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2 py-2 px-3" style="background:linear-gradient(125deg,#043326 0%,#065f46 100%);color:#fff;">
            <div class="d-flex align-items-center gap-2">
                <i class="fas fa-brain text-warning"></i>
                <div>
                    <div class="fw-bold" style="font-size:0.92rem;">Analisis Machine Learning &amp; Standar Kebugaran Nasional (TKJI)</div>
                    <div style="font-size:0.72rem;opacity:0.85;">K-Means Clustering, Deteksi Kelemahan Dominan, Korelasi IMT &amp; Norma TKJI Usia 16–19 Tahun</div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-warning btn-sm rounded-pill px-3 fw-semibold text-dark" data-bs-toggle="modal" data-bs-target="#normaTkjiModal">
                    <i class="fas fa-book-medical me-1"></i>Acuan Norma TKJI
                </button>
                <button type="button" class="btn btn-outline-light btn-sm rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#pjokMlCollapse" aria-expanded="true">
                    <i class="fas fa-chevron-down me-1"></i>Tampil/Sembunyi
                </button>
            </div>
        </div>
        <div id="pjokMlCollapse" class="collapse show">
            <div class="card-body bg-light" id="pjokMlPanelBody">
                <div class="text-center py-3 text-muted small">Memuat Analisis Machine Learning...</div>
            </div>
        </div>
    </div>
    <?php
    $pjok_ml_students = [];
    foreach ($siswa_list as $sw_ml) {
        $sid_ml = (int)$sw_ml['id_siswa'];
        $d_ml   = $data_by_siswa[$sid_ml] ?? [];
        $f_ml   = $fisik_by_siswa[$sid_ml] ?? null;
        $sc_ml  = [];
        foreach (array_keys($item_names) as $ik_ml) {
            $sk_ml = $ik_ml . '_score';
            $sc_ml[] = (isset($d_ml[$sk_ml]) && $d_ml[$sk_ml] !== '' && $d_ml[$sk_ml] !== null) ? (float)$d_ml[$sk_ml] : null;
        }
        $pjok_ml_students[] = [
            'id_siswa'     => $sid_ml,
            'nama_siswa'   => (string)$sw_ml['nama_siswa'],
            'scores'       => $sc_ml,
            'imt'          => ($f_ml && $f_ml['imt'] !== null) ? (float)$f_ml['imt'] : null,
            'kategori_imt' => ($f_ml && !empty($f_ml['kategori_imt'])) ? (string)$f_ml['kategori_imt'] : '',
        ];
    }
    ?>
    <script type="application/json" id="pjokMlData"><?= json_encode(['items' => array_values($item_names), 'students' => $pjok_ml_students], JSON_UNESCAPED_UNICODE) ?></script>
    <?php endif; ?>
    <div class="card">
        <div class="card-body p-0">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="simpan_nilai" value="1">
                <input type="hidden" name="id_mapel" value="<?= $filter_mapel ?>">
                <input type="hidden" name="semester" value="<?= $filter_semester ?>">
                <input type="hidden" name="tahun_pelajaran" value="<?= htmlspecialchars($filter_tahun) ?>">
                
                <div class="table-responsive">
                    <table class="table table-bordered table-striped mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th style="width: 50px;">No</th>
                                <th style="width: 100px;">NIS</th>
                                <th>Nama Siswa</th>
                                <th style="width: 100px;">Kelas</th>
                                <?php foreach ($item_names as $item_key => $item_name): ?>
                                <th class="item-header text-center"><?= htmlspecialchars($item_name) ?></th>
                                <?php endforeach; ?>
                                <th class="total-col text-center">Rata-rata (/100)</th>
                                <th style="width: 150px;">Catatan</th>
                                <?php if ($is_pjok_mapel): ?>
                                <th style="width: 185px;" class="text-center">Status IMT</th>
                                <th style="width: 145px;" class="text-center">Aksi</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($siswa_list as $siswa): 
                                $data = $data_by_siswa[$siswa['id_siswa']] ?? [];
                                $fisik = $fisik_by_siswa[(int)$siswa['id_siswa']] ?? null;
                            ?>
                            <tr class="student-row">
                                <td class="text-center"><?= $no++ ?></td>
                                <td><?= htmlspecialchars($siswa['nis']) ?></td>
                                <td><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                                <td><?= htmlspecialchars($siswa['nama_kelas'] ?? '-') ?></td>
                                <?php foreach ($item_names as $item_key => $item_name): 
                                    $score_key = $item_key . '_score';
                                    $nilai = $data[$score_key] ?? '';
                                ?>
                                <td class="text-center">
                                    <input type="number" class="form-control form-control-sm nilai-input" 
                                        name="nilai_<?= substr($item_key, 4) ?>_<?= $siswa['id_siswa'] ?>"
                                        value="<?= htmlspecialchars($nilai) ?>" step="0.5" placeholder="-">
                                </td>
                                <?php endforeach; ?>
                                <td class="total-col text-center fw-bold" style="color: #155724;">
                                    <?= number_format(($data['total_nilai'] ?? 0), 1) ?>
                                </td>
                                <td>
                                    <input type="text" class="form-control form-control-sm" 
                                        name="catatan_<?= $siswa['id_siswa'] ?>"
                                        value="<?= htmlspecialchars($data['catatan'] ?? '') ?>" placeholder="Catatan...">
                                </td>
                                <?php if ($is_pjok_mapel): ?>
                                <td class="text-center align-middle">
                                    <?php if ($fisik && !empty($fisik['kategori_imt']) && $fisik['imt'] !== null):
                                        $kat = $fisik['kategori_imt'];
                                        $badgeCls = ($kat === 'Normal') ? 'bg-success' : (($kat === 'Obesitas') ? 'bg-danger' : 'bg-warning text-dark');
                                    ?>
                                        <span class="badge <?= $badgeCls ?> text-wrap" style="font-size:11px; line-height:1.3;">
                                            Status IMT: <?= htmlspecialchars($kat) ?> (<?= number_format((float)$fisik['imt'], 2) ?>)
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">Belum diisi</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center align-middle">
                                    <div class="d-inline-flex gap-1 flex-nowrap">
                                        <button type="button"
                                                class="btn btn-outline-success btn-sm text-nowrap"
                                                onclick="bukaGrafikSiswa(<?= (int)$siswa['id_siswa'] ?>, <?= htmlspecialchars(json_encode((string)$siswa['nama_siswa']), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode((string)($siswa['nama_kelas'] ?? '-')), ENT_QUOTES, 'UTF-8') ?>)"
                                                title="Lihat Grafik Perkembangan Siswa Lintas Semester">
                                            <i class="fas fa-chart-bar me-1"></i>Grafik
                                        </button>
                                        <a href="cetak_surat_uprak_pjok.php?id_siswa=<?= (int)$siswa['id_siswa'] ?>&id_mapel=<?= (int)$filter_mapel ?>&semester=<?= (int)$filter_semester ?>&tahun_pelajaran=<?= urlencode($filter_tahun) ?>"
                                           target="_blank"
                                           class="btn btn-outline-primary btn-sm text-nowrap"
                                           title="Cetak Surat Keterangan Hasil Ujian Praktek PJOK">
                                            <i class="fas fa-print me-1"></i>Cetak Surat
                                        </a>
                                    </div>
                                </td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($siswa_list)): ?>
                            <tr>
                                <td colspan="<?= 4 + count($item_names) + 2 + ($is_pjok_mapel ? 2 : 0) ?>" class="text-center py-4 text-muted">
                                    Pilih kelas terlebih dahulu
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if (!empty($siswa_list)): ?>
                <div class="card-footer bg-light text-end">
                    <small class="text-muted d-block mb-2">
                        Petunjuk: Isi nilai per item (0-20). Tombol simpan update semua perubahan.
                    </small>
                    <button type="submit" class="btn btn-success btn-lg">
                        <i class="fas fa-save"></i> Simpan Semua Nilai (<?= count($siswa_list) ?> siswa)
                    </button>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <?php elseif ($filter_kelas > 0): ?>
    <div class="alert alert-warning text-center">
        <i class="fas fa-exclamation-triangle"></i> Pilih Mata Pelajaran terlebih dahulu
    </div>
    <?php else: ?>
    <div class="alert alert-warning text-center">
        <i class="fas fa-exclamation-triangle"></i> Pilih Kelas dan Mata Pelajaran terlebih dahulu
    </div>
    <?php endif; ?>
            </div> <!-- end of group-card -->

            <!-- Footer -->
            <footer class="text-center mt-3 py-3">
                <i class="fas fa-school me-2"></i>
                E-Poin - Sistem Informasi Akademik &copy; <?php echo date('Y'); ?>
            </footer>
        </div> <!-- end of flex-grow-1 -->
    </div> <!-- end of container-fb -->

<!-- Modal Grafik Perkembangan Siswa -->
<div class="modal fade" id="grafikSiswaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-success text-white">
                <div>
                    <h6 class="modal-title mb-0 fw-bold"><i class="fas fa-chart-line me-2"></i>Grafik Perkembangan Ujian Praktek</h6>
                    <small id="grafikSiswaSub" class="opacity-75">-</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="grafikSiswaBody">
                <div class="text-center py-4 text-muted">Memuat grafik...</div>
            </div>
            <div class="modal-footer bg-light">
                <a id="grafikBtnCetak" href="#" target="_blank" class="btn btn-primary btn-sm rounded-pill px-3">
                    <i class="fas fa-print me-1"></i>Cetak Surat &amp; Grafik
                </a>
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const UPRAK_MAPEL_ID = <?= (int)$filter_mapel ?>;
const UPRAK_SEMESTER = <?= (int)$filter_semester ?>;
const UPRAK_TAHUN    = <?= json_encode($filter_tahun) ?>;

function escGrafik(s) {
    return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

function renderBarSvg(items, currRow, prevRow) {
    let maxVal = 20;
    (currRow.scores || []).forEach(v => { if (v !== null && v > maxVal) maxVal = v; });
    if (prevRow) (prevRow.scores || []).forEach(v => { if (v !== null && v > maxVal) maxVal = v; });
    maxVal = maxVal <= 20 ? 20 : (maxVal <= 100 ? 100 : Math.ceil(maxVal / 10) * 10);

    const W = 640, H = 205, pL = 36, pR = 16, pT = 22, pB = 42;
    const pW = W - pL - pR, pH = H - pT - pB;
    const n = Math.max(1, items.length), gW = pW / n;
    const bW = prevRow ? Math.min(26, Math.max(12, gW * 0.34)) : Math.min(38, Math.max(18, gW * 0.44));

    let svg = `<svg viewBox="0 0 ${W} ${H}" width="100%" style="display:block;font-family:system-ui,sans-serif;">`;
    for (let g = 0; g <= 4; g++) {
        const gv = (maxVal / 4) * g;
        const gy = pT + pH - pH * (g / 4);
        svg += `<line x1="${pL}" y1="${gy.toFixed(1)}" x2="${W - pR}" y2="${gy.toFixed(1)}" stroke="#e2e8f0" stroke-width="1"/>`;
        svg += `<text x="${pL - 5}" y="${(gy + 3).toFixed(1)}" text-anchor="end" font-size="9.5" fill="#64748b">${Math.round(gv)}</text>`;
    }
    svg += `<line x1="${pL}" y1="${pT + pH}" x2="${W - pR}" y2="${pT + pH}" stroke="#64748b" stroke-width="1.2"/>`;

    items.forEach((lbl, idx) => {
        const cx = pL + (idx + 0.5) * gW;
        const vCurr = (currRow.scores && currRow.scores[idx] !== null) ? Math.max(0, currRow.scores[idx]) : 0;
        const hCurr = (vCurr / maxVal) * pH;
        const xCurr = prevRow ? (cx + 2) : (cx - bW / 2);
        const yCurr = pT + pH - hCurr;
        const shortLbl = lbl.length > 16 ? lbl.slice(0, 15) + '…' : lbl;

        if (prevRow) {
            const vPrev = (prevRow.scores && prevRow.scores[idx] !== null) ? Math.max(0, prevRow.scores[idx]) : 0;
            const hPrev = (vPrev / maxVal) * pH;
            const xPrev = cx - bW - 2;
            const yPrev = pT + pH - hPrev;
            svg += `<rect x="${xPrev.toFixed(1)}" y="${yPrev.toFixed(1)}" width="${bW.toFixed(1)}" height="${hPrev.toFixed(1)}" rx="3" fill="#94a3b8"/>`;
            if (prevRow.scores && prevRow.scores[idx] !== null) {
                svg += `<text x="${(xPrev + bW / 2).toFixed(1)}" y="${(yPrev - 4).toFixed(1)}" text-anchor="middle" font-size="9" fill="#475569">${vPrev.toFixed(1)}</text>`;
            }
        }
        svg += `<rect x="${xCurr.toFixed(1)}" y="${yCurr.toFixed(1)}" width="${bW.toFixed(1)}" height="${hCurr.toFixed(1)}" rx="3" fill="#065f46"/>`;
        if (currRow.scores && currRow.scores[idx] !== null) {
            svg += `<text x="${(xCurr + bW / 2).toFixed(1)}" y="${(yCurr - 4).toFixed(1)}" text-anchor="middle" font-size="9" font-weight="bold" fill="#065f46">${vCurr.toFixed(1)}</text>`;
        }
        svg += `<text x="${cx.toFixed(1)}" y="${pT + pH + 16}" text-anchor="middle" font-size="9.5" fill="#1e293b">${escGrafik(shortLbl)}</text>`;
    });
    svg += '</svg>';
    return svg;
}

async function bukaGrafikSiswa(idSiswa, namaSiswa, kelasSiswa) {
    const subEl  = document.getElementById('grafikSiswaSub');
    const bodyEl = document.getElementById('grafikSiswaBody');
    const btnCtk = document.getElementById('grafikBtnCetak');
    if (subEl) subEl.textContent = namaSiswa + ' • ' + kelasSiswa;
    if (btnCtk) {
        btnCtk.href = 'cetak_surat_uprak_pjok.php?id_siswa=' + encodeURIComponent(idSiswa)
            + '&id_mapel=' + encodeURIComponent(UPRAK_MAPEL_ID)
            + '&semester=' + encodeURIComponent(UPRAK_SEMESTER)
            + '&tahun_pelajaran=' + encodeURIComponent(UPRAK_TAHUN);
    }
    if (bodyEl) bodyEl.innerHTML = '<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm text-success me-2"></div>Memuat data perkembangan...</div>';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('grafikSiswaModal')).show();

    try {
        const res = await fetch('input_ujian_praktek.php?ajax_grafik_siswa=1&id_siswa=' + encodeURIComponent(idSiswa) + '&id_mapel=' + encodeURIComponent(UPRAK_MAPEL_ID));
        const d = await res.json();
        if (!d || !d.ok) {
            bodyEl.innerHTML = '<div class="alert alert-danger mb-0">Gagal memuat data grafik.</div>';
            return;
        }
        const hist = d.history || [];
        const items = d.items || [];
        if (hist.length === 0) {
            bodyEl.innerHTML = '<div class="alert alert-warning mb-0"><i class="fas fa-info-circle me-2"></i>Siswa ini belum memiliki data nilai ujian praktek yang tersimpan. Simpan nilai terlebih dahulu agar grafik muncul.</div>';
            return;
        }
        const currRow = hist[hist.length - 1];
        const prevRow = hist.length >= 2 ? hist[hist.length - 2] : null;
        let html = '<div class="border rounded-3 p-3 mb-3 bg-white">';
        html += '<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">';
        html += '<strong class="small text-success">' + (prevRow ? ('Perbandingan ' + escGrafik(prevRow.label) + ' vs ' + escGrafik(currRow.label)) : ('Capaian Nilai ' + escGrafik(currRow.label))) + '</strong>';
        html += '<span class="small text-muted">' + (prevRow ? '<span class="badge bg-secondary me-1">Sem. Lalu</span>' : '') + '<span class="badge bg-success">Terbaru</span></span>';
        html += '</div>';
        html += renderBarSvg(items, currRow, prevRow);
        if (!prevRow) {
            html += '<div class="text-muted small text-center fst-italic mt-1">Data pembanding semester lalu belum ada; grafik perbandingan otomatis muncul mulai semester berikutnya.</div>';
        }
        html += '</div>';

        // Tabel ringkas riwayat lintas semester
        html += '<div class="table-responsive"><table class="table table-sm table-bordered mb-0 align-middle"><thead class="table-light"><tr><th>Periode</th>';
        items.forEach(lbl => { html += '<th class="text-center small">' + escGrafik(lbl) + '</th>'; });
        html += '<th class="text-center small table-success">Rata-rata</th></tr></thead><tbody>';
        hist.forEach(h => {
            html += '<tr><td class="fw-semibold small text-nowrap">' + escGrafik(h.label) + '</td>';
            items.forEach((_, i) => {
                const v = (h.scores && h.scores[i] !== null) ? Number(h.scores[i]).toFixed(1) : '-';
                html += '<td class="text-center small">' + v + '</td>';
            });
            html += '<td class="text-center fw-bold small table-success">' + Number(h.avg || 0).toFixed(1) + '</td></tr>';
        });
        html += '</tbody></table></div>';

        if (d.fisik && d.fisik.length > 0) {
            html += '<div class="mt-3 border rounded-3 p-2 px-3 bg-light small"><strong class="d-block mb-1"><i class="fas fa-heartbeat text-danger me-1"></i>Riwayat Fisik &amp; IMT Per Semester:</strong>';
            d.fisik.forEach(f => {
                html += '<div><strong>' + escGrafik(f.label) + ':</strong> TB ' + f.tinggi + ' cm &bull; BB ' + f.berat + ' kg &bull; IMT ' + (f.imt !== null ? f.imt.toFixed(2) : '-') + ' (' + escGrafik(f.kategori) + ')</div>';
            });
            html += '</div>';
        }
        if (window.PjokMLAnalytics && typeof window.PjokMLAnalytics.renderStudentInsight === 'function') {
            html += window.PjokMLAnalytics.renderStudentInsight(d);
        }
        bodyEl.innerHTML = html;
    } catch (_) {
        bodyEl.innerHTML = '<div class="alert alert-danger mb-0">Terjadi kesalahan saat mengambil data grafik.</div>';
    }
}
</script>
<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('active');
    document.getElementById('sidebarOverlay').classList.toggle('active');
}

function closeSidebar() {
    document.getElementById('sidebar').classList.remove('active');
    document.getElementById('sidebarOverlay').classList.remove('active');
}

// Auto-calculate row average (termasuk nilai 0 yang valid)
document.addEventListener('input', function(e) {
    if (e.target.classList.contains('nilai-input')) {
        const row = e.target.closest('tr');
        const inputs = row.querySelectorAll('.nilai-input');
        let total = 0, count = 0;
        inputs.forEach(inp => {
            const raw = inp.value.trim();
            if (raw !== '' && !isNaN(parseFloat(raw))) {
                total += parseFloat(raw);
                count++;
            }
        });
        const avg = count > 0 ? total / count : 0;
        const totalCell = row.querySelector('.total-col');
        if (totalCell) totalCell.textContent = avg.toFixed(1);
    }
});
</script>
<!-- Modal Acuan Standar Nasional TKJI (Usia 16-19 Tahun) -->
<div class="modal fade" id="normaTkjiModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-success text-white">
                <div>
                    <h6 class="modal-title mb-0 fw-bold"><i class="fas fa-book-medical me-2"></i>Acuan Standar Kebugaran Nasional — TKJI Usia 16–19 Tahun (SMA/SMK)</h6>
                    <small class="opacity-75">Sumber: Tes Kebugaran Jasmani Indonesia (Kemenpora / Kemendikbudristek RI)</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small">
                <div class="row g-3">
                    <div class="col-12 col-lg-6">
                        <h6 class="fw-bold text-primary mb-2"><i class="fas fa-mars me-1"></i>Norma TKJI Putra (16–19 Tahun)</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered text-center align-middle mb-0">
                                <thead class="table-primary">
                                    <tr><th>Nilai</th><th>Sprint 60m</th><th>Pull Up 60 dtk</th><th>SitUp 60 dtk</th><th>Vertical Jump</th><th>Lari 1200m</th></tr>
                                </thead>
                                <tbody>
                                    <tr><td><strong>5</strong></td><td>&le; 7,2 dtk</td><td>&ge; 19 kali</td><td>&ge; 41 kali</td><td>&ge; 73 cm</td><td>&le; 3'14"</td></tr>
                                    <tr><td><strong>4</strong></td><td>7,3 – 8,3 dtk</td><td>14 – 18 kali</td><td>30 – 40 kali</td><td>60 – 72 cm</td><td>3'15" – 4'25"</td></tr>
                                    <tr><td><strong>3</strong></td><td>8,4 – 9,6 dtk</td><td>9 – 13 kali</td><td>21 – 29 kali</td><td>50 – 59 cm</td><td>4'26" – 5'12"</td></tr>
                                    <tr><td><strong>2</strong></td><td>9,7 – 11,0 dtk</td><td>5 – 8 kali</td><td>10 – 20 kali</td><td>39 – 49 cm</td><td>5'13" – 6'33"</td></tr>
                                    <tr><td><strong>1</strong></td><td>&ge; 11,1 dtk</td><td>0 – 4 kali</td><td>0 – 9 kali</td><td>&le; 38 cm</td><td>&ge; 6'34"</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="col-12 col-lg-6">
                        <h6 class="fw-bold text-danger mb-2"><i class="fas fa-venus me-1"></i>Norma TKJI Putri (16–19 Tahun)</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered text-center align-middle mb-0">
                                <thead class="table-danger">
                                    <tr><th>Nilai</th><th>Sprint 60m</th><th>Gantung Siku</th><th>SitUp 60 dtk</th><th>Vertical Jump</th><th>Lari 1000m</th></tr>
                                </thead>
                                <tbody>
                                    <tr><td><strong>5</strong></td><td>&le; 8,4 dtk</td><td>&ge; 41 dtk</td><td>&ge; 28 kali</td><td>&ge; 50 cm</td><td>&le; 3'52"</td></tr>
                                    <tr><td><strong>4</strong></td><td>8,5 – 9,8 dtk</td><td>22 – 40 dtk</td><td>20 – 27 kali</td><td>39 – 49 cm</td><td>3'53" – 4'56"</td></tr>
                                    <tr><td><strong>3</strong></td><td>9,9 – 11,4 dtk</td><td>10 – 21 dtk</td><td>10 – 19 kali</td><td>31 – 38 cm</td><td>4'57" – 5'58"</td></tr>
                                    <tr><td><strong>2</strong></td><td>11,5 – 13,4 dtk</td><td>3 – 9 dtk</td><td>3 – 9 kali</td><td>23 – 30 cm</td><td>5'59" – 7'23"</td></tr>
                                    <tr><td><strong>1</strong></td><td>&ge; 13,5 dtk</td><td>0 – 2 dtk</td><td>0 – 2 kali</td><td>&le; 22 cm</td><td>&ge; 7'24"</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="mt-3 p-2 px-3 rounded-3 bg-light border">
                    <strong>Klasifikasi Kategori TKJI (Total 5 Aspek / Indeks Kebugaran 0–100):</strong>
                    <div class="d-flex flex-wrap gap-2 mt-1">
                        <span class="badge bg-success">Baik Sekali (22–25 / &ge;88%)</span>
                        <span class="badge bg-primary">Baik (18–21 / 72–87%)</span>
                        <span class="badge bg-warning text-dark">Sedang (14–17 / 56–71%)</span>
                        <span class="badge bg-danger">Kurang (10–13 / 40–55%)</span>
                        <span class="badge bg-dark">Kurang Sekali (5–9 / &lt;40%)</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php if ($is_pjok_mapel): ?>
<script src="../assets/js/pjok-ml-analytics.js?v=<?= @filemtime(__DIR__ . '/../assets/js/pjok-ml-analytics.js') ?: time() ?>"></script>
<?php endif; ?>
<script src="../assets/js/guru-sidebar.js?v=<?= filemtime(__DIR__ . '/../assets/js/guru-sidebar.js') ?>"></script>
</body>
</html>
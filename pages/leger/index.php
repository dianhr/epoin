<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

// Ambil tahun pelajaran dari tabel tb_tahun_ajaran (dinamis)
$tahun_pelajaran_options = [];
$active_tahun = '';
$tahun_query = $conn->query("SELECT tahun_ajaran, is_active FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
while ($row = $tahun_query->fetch_assoc()) {
    $tahun_pelajaran_options[] = $row['tahun_ajaran'];
    if ($row['is_active'] == 1) {
        $active_tahun = $row['tahun_ajaran'];
    }
}
// Jika tabel kosong, set default
if (empty($tahun_pelajaran_options)) {
    $tahun_awal_default = intval(date('Y')) - (intval(date('n')) < 7 ? 1 : 0);
    $tahun_pelajaran_options = [$tahun_awal_default . '/' . ($tahun_awal_default + 1)];
}

// Cek autentikasi admin atau kurikulum (mendukung multi-role)
$session_level_leger = strtolower(trim((string)($_SESSION['level'] ?? '')));
$session_roles_leger = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
    ? array_map(function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
    : [];
$has_leger_access = in_array($session_level_leger, ['admin', 'kurikulum'], true)
    || !empty(array_intersect($session_roles_leger, ['admin', 'kurikulum']));
if (!$has_leger_access) {
    header("Location: ../../login.php");
    exit;
}
$from_kurikulum = (isset($_GET['from']) && $_GET['from'] === 'kurikulum')
    || ($session_level_leger === 'kurikulum');
$can_edit_inline = $has_leger_access;
if (empty($_SESSION['csrf_leger_inline'])) {
    $_SESSION['csrf_leger_inline'] = bin2hex(random_bytes(16));
}
$csrf_leger_inline = $_SESSION['csrf_leger_inline'];

// Handle update nilai
$message = '';
if (isset($_GET['action']) && $_GET['action'] == 'mapel' && isset($_GET['kelas'])) {
    $id_kelas = intval($_GET['kelas']);
    $id_jurusan = 0;
    
    // Get jurusan from kelas
    $kelas_stmt = $conn->prepare("SELECT id_jurusan FROM tb_kelas WHERE id_kelas = ?");
    $kelas_stmt->bind_param("i", $id_kelas);
    $kelas_stmt->execute();
    $kelas_result = $kelas_stmt->get_result();
    if ($kelas_row = $kelas_result->fetch_assoc()) {
        $id_jurusan = intval($kelas_row['id_jurusan']);
    }
    $kelas_stmt->close();
    
    // Get jurusan-aware mapel
    $jurusan_filter_sql = $id_jurusan > 0 ? "(COALESCE(id_jurusan, 0) = 0 OR id_jurusan = $id_jurusan)" : "1=1";
    $mapel_query = "SELECT id_mapel, nama_mapel FROM mapel WHERE $jurusan_filter_sql ORDER BY COALESCE(urutan, 999), nama_mapel";
    $mapel_result = $conn->query($mapel_query);
    $mapel_array = [];
    while ($row = $mapel_result->fetch_assoc()) {
        $mapel_array[] = $row;
    }
    
    header('Content-Type: application/json');
    echo json_encode($mapel_array);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_nilai'])) {
        $is_ajax_save = (isset($_POST['is_ajax']) && $_POST['is_ajax'] === '1');
        $respondInline = function (bool $ok, string $msg, array $extra = []) use ($is_ajax_save, &$message) {
            if ($is_ajax_save) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(array_merge([
                    'status' => $ok ? 'success' : 'error',
                    'message' => $msg,
                ], $extra), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $message = $msg;
        };

        if (!$can_edit_inline) {
            $respondInline(false, 'Anda tidak memiliki hak akses edit inline leger.');
        }
        if ($is_ajax_save) {
            $posted_csrf = (string)($_POST['csrf_token'] ?? '');
            if (!hash_equals($csrf_leger_inline, $posted_csrf)) {
                $respondInline(false, 'Token keamanan tidak valid. Silakan muat ulang halaman.');
            }
        }

        // Extract POST data safely
        $id_siswa = isset($_POST['id_siswa']) ? intval($_POST['id_siswa']) : 0;
        $id_pelajaran = isset($_POST['id_pelajaran']) ? intval($_POST['id_pelajaran']) : 0;
        $semester = isset($_POST['semester']) ? intval($_POST['semester']) : 0;
        $type = strtolower(trim((string)($_POST['type'] ?? '')));
        $tahun_pelajaran = trim((string)($_POST['tahun_pelajaran'] ?? ''));
        $raw_nilai = trim((string)($_POST['nilai'] ?? ''));
        $nilai = ($raw_nilai === '') ? 0.0 : floatval($raw_nilai);

        if ($id_siswa <= 0 || $id_pelajaran <= 0 || empty($tahun_pelajaran)) {
            $respondInline(false, 'Error: Data input tidak lengkap.');
        } elseif ($nilai < 0 || $nilai > 100) {
            $respondInline(false, 'Error: Nilai harus berada pada rentang 0 - 100.');
        } elseif ($type === 'us' || $semester === 7) {
            // Simpan nilai Ujian Sekolah (US) ke tb_nilai_us
            try {
                $cekUs = $conn->prepare("SELECT id_siswa FROM tb_nilai_us WHERE id_siswa = ? AND id_mapel = ? AND tahun_pelajaran = ? LIMIT 1");
                $cekUs->bind_param("iis", $id_siswa, $id_pelajaran, $tahun_pelajaran);
                $cekUs->execute();
                $usExists = $cekUs->get_result()->num_rows > 0;
                $cekUs->close();

                if ($usExists) {
                    $stUs = $conn->prepare("UPDATE tb_nilai_us SET nilai_us = ? WHERE id_siswa = ? AND id_mapel = ? AND tahun_pelajaran = ?");
                    $stUs->bind_param("diis", $nilai, $id_siswa, $id_pelajaran, $tahun_pelajaran);
                } else {
                    $stUs = $conn->prepare("INSERT INTO tb_nilai_us (id_siswa, id_mapel, tahun_pelajaran, nilai_us) VALUES (?, ?, ?, ?)");
                    $stUs->bind_param("iisd", $id_siswa, $id_pelajaran, $tahun_pelajaran, $nilai);
                }
                if ($stUs && $stUs->execute()) {
                    $stUs->close();
                    $respondInline(true, 'Nilai US berhasil disimpan!', ['nilai' => $nilai]);
                } else {
                    $err = $stUs ? $stUs->error : $conn->error;
                    if ($stUs) $stUs->close();
                    $respondInline(false, 'Gagal menyimpan nilai US: ' . $err);
                }
            } catch (Throwable $e) {
                $respondInline(false, 'Gagal menyimpan nilai US: ' . $e->getMessage());
            }
        } elseif ($semester < 1 || $semester > 6) {
            $respondInline(false, 'Error: Semester tidak valid.');
        } else {
            // Get PKL mapel ID first
            $pkl_mapel_id = null;
            $pkl_mapel_query = $conn->query("SELECT id_mapel FROM mapel WHERE nama_mapel LIKE '%Praktek Kerja Lapangan%' OR nama_mapel LIKE '%Praktik Kerja Lapangan%' OR nama_mapel LIKE '%PKL%' LIMIT 1");
            if ($pkl_mapel_query && ($pkl_row = $pkl_mapel_query->fetch_assoc())) {
                $pkl_mapel_id = (int)$pkl_row['id_mapel'];
            }

            // Jika mapel PKL, simpan ke data_pkl sekaligus sinkron ke tb_leger_nilai
            if ($pkl_mapel_id !== null && $id_pelajaran === $pkl_mapel_id) {
                $check = $conn->prepare("SELECT id_pkl FROM data_pkl WHERE id_siswa = ? LIMIT 1");
                $check->bind_param("i", $id_siswa);
                $check->execute();
                $hasPklRow = $check->get_result()->num_rows > 0;
                $check->close();

                $nilaiIntPkl = (int)round($nilai);
                if ($hasPklRow) {
                    $update = $conn->prepare("UPDATE data_pkl SET nilai_pkl = ? WHERE id_siswa = ?");
                    if ($update) $update->bind_param("di", $nilai, $id_siswa);
                } else {
                    $update = $conn->prepare("INSERT INTO data_pkl (id_siswa, nilai_pkl) VALUES (?, ?)");
                    if ($update) $update->bind_param("id", $id_siswa, $nilai);
                }

                if ($update && $update->execute()) {
                    $update->close();
                    // Sinkronkan juga ke tb_leger_nilai agar konsisten
                    $ckL = $conn->prepare("SELECT id_leger FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ? LIMIT 1");
                    if ($ckL) {
                        $ckL->bind_param("iiis", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                        $ckL->execute();
                        $hasL = $ckL->get_result()->num_rows > 0;
                        $ckL->close();
                        if ($hasL) {
                            $upL = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                            if ($upL) { $upL->bind_param("diiis", $nilai, $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran); $upL->execute(); $upL->close(); }
                        } else {
                            $upL = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?)");
                            if ($upL) { $upL->bind_param("iiisd", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran, $nilai); $upL->execute(); $upL->close(); }
                        }
                    }
                    $respondInline(true, 'Nilai PKL berhasil disimpan!', ['nilai' => $nilai]);
                } else {
                    $err = $update ? $update->error : $conn->error;
                    if ($update) $update->close();
                    $respondInline(false, 'Gagal menyimpan nilai PKL: ' . $err);
                }
            } else {
                // Regular mapel - save to tb_leger_nilai
                $check = $conn->prepare("SELECT id_leger FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ? LIMIT 1");
                $check->bind_param("iiis", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                $check->execute();
                $hasRow = $check->get_result()->num_rows > 0;
                $check->close();

                if ($hasRow) {
                    $update = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                    $update->bind_param("diiis", $nilai, $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                } else {
                    $update = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?)");
                    $update->bind_param("iiisd", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran, $nilai);
                }

                if ($update && $update->execute()) {
                    $update->close();
                    $respondInline(true, 'Nilai berhasil disimpan!', ['nilai' => $nilai]);
                } else {
                    $err = $update ? $update->error : $conn->error;
                    if ($update) $update->close();
                    $respondInline(false, 'Gagal menyimpan nilai: ' . $err);
                }
            }
        }
    } elseif (isset($_POST['update_bobot'])) {
        $tahun = $_POST['tahun_pelajaran'];
        $bobot_reguler = floatval($_POST['bobot_reguler']);
        $bobot_us = floatval($_POST['bobot_us']);
        
        $stmt = $conn->prepare("INSERT INTO tb_bobot_nilai (tahun_pelajaran, bobot_reguler, bobot_us) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE bobot_reguler = ?, bobot_us = ?");
        $stmt->bind_param("sdddd", $tahun, $bobot_reguler, $bobot_us, $bobot_reguler, $bobot_us);
        
        if ($stmt->execute()) {
            $message = "Bobot berhasil disimpan!";
        } else {
            $message = "Gagal menyimpan bobot: " . $conn->error;
        }
    } elseif (isset($_POST['bulk_reset_nilai'])) {
        // Bulk reset nilai
        $reset_tahun = isset($_POST['reset_tahun']) ? $_POST['reset_tahun'] : '';
        $reset_kelas = isset($_POST['reset_kelas']) ? intval($_POST['reset_kelas']) : 0;
        $reset_mapel = isset($_POST['reset_mapel']) ? intval($_POST['reset_mapel']) : 0;
        $reset_semester = isset($_POST['reset_semester']) ? intval($_POST['reset_semester']) : 0;
        $reset_jenis = isset($_POST['reset_jenis']) ? $_POST['reset_jenis'] : 'all';
        
        if (empty($reset_tahun)) {
            $message = "Error: Tahun pelajaran harus dipilih";
        } else {
            try {
                $deleted_count = 0;
                $reset_tahun_esc = $conn->real_escape_string($reset_tahun);
                
                // Build WHERE clause based on filters
                $where_parts = ["tahun_pelajaran = '$reset_tahun_esc'"];
                
                if ($reset_kelas > 0) {
                    $where_parts[] = "id_siswa IN (SELECT id_siswa FROM tb_siswa WHERE id_kelas = " . intval($reset_kelas) . ")";
                }
                
                if ($reset_mapel > 0) {
                    $where_parts[] = "id_pelajaran = " . intval($reset_mapel);
                }
                
                if ($reset_semester > 0) {
                    $where_parts[] = "semester = " . intval($reset_semester);
                }
                
                $where_clause = implode(' AND ', $where_parts);
                
                // Delete dari tb_leger_nilai jika jenis adalah 'reguler' atau 'all'
                if ($reset_jenis == 'reguler' || $reset_jenis == 'all') {
                    $delete_query = "DELETE FROM tb_leger_nilai WHERE " . $where_clause;
                    if ($conn->query($delete_query)) {
                        $deleted_count += $conn->affected_rows;
                    } else {
                        throw new Exception("Delete nilai reguler gagal: " . $conn->error);
                    }
                }
                
                // Delete dari tb_nilai_us jika jenis adalah 'us' atau 'all'
                if ($reset_jenis == 'us' || $reset_jenis == 'all') {
                    $us_where_parts = ["tahun_pelajaran = '$reset_tahun_esc'"];
                    
                    if ($reset_kelas > 0) {
                        $us_where_parts[] = "id_siswa IN (SELECT id_siswa FROM tb_siswa WHERE id_kelas = " . intval($reset_kelas) . ")";
                    }
                    
                    if ($reset_mapel > 0) {
                        $us_where_parts[] = "id_mapel = " . intval($reset_mapel);
                    }
                    
                    $us_where_clause = implode(' AND ', $us_where_parts);
                    $delete_us_query = "DELETE FROM tb_nilai_us WHERE " . $us_where_clause;
                    if ($conn->query($delete_us_query)) {
                        $deleted_count += $conn->affected_rows;
                    } else {
                        throw new Exception("Delete nilai US gagal: " . $conn->error);
                    }
                }
                
                $message = "<strong>✓ Reset Berhasil!</strong> Total " . $deleted_count . " nilai telah dihapus.";
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
            }
        }
    }
}

// Get filter values (NO SEMESTER - all shown)

$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
// Default tahun: ambil tahun pertama dari array dinamis (tahun terbaru)
$default_tahun = !empty($active_tahun) ? $active_tahun : (!empty($tahun_pelajaran_options[0]) ? $tahun_pelajaran_options[0] : '2024/2025');
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : $default_tahun;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0; // NEW: Mapel filter
$filter_jenis_nilai = isset($_GET['filter_jenis_nilai']) ? $_GET['filter_jenis_nilai'] : 'all'; // NEW: Jenis Nilai filter ('all', 'reguler', 'us')
$search_query = isset($_GET['search']) ? trim($_GET['search']) : ''; // NEW: Search query for student name


// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
$offset = ($page - 1) * $limit;

// Get the selected class's level/jurisdiction for its saved subject order.
$id_jurusan_kelas = 0; // Default all if no filter
$group_key_kelas = '';
if ($filter_kelas > 0) {
    $kelas_stmt = $conn->prepare("SELECT id_jurusan, nama_kelas FROM tb_kelas WHERE id_kelas = ?");
    if (!$kelas_stmt) {
        error_log("Kelas prepare failed line kelas filter: " . $conn->error);
    } else {
        $kelas_stmt->bind_param("i", $filter_kelas);
        $kelas_stmt->execute();
        $kelas_result = $kelas_stmt->get_result();
        if ($kelas_row = $kelas_result->fetch_assoc()) {
            $id_jurusan_kelas = intval($kelas_row['id_jurusan']);
            if (preg_match('/^(xii|xi|x)-(.+?)\d*$/i', trim($kelas_row['nama_kelas']), $matches)) {
                $group_key_kelas = strtoupper($matches[1]) . '-' . strtoupper($matches[2]);
            }
        }
        $kelas_stmt->close();
    }
}

// Get jurisdiction name for display
$jurusan_name = '';
if ($id_jurusan_kelas && $id_jurusan_kelas > 0) {
    $j_result = $conn->query("SELECT nama_jurusan FROM jurusan WHERE id_jurusan = " . intval($id_jurusan_kelas));
    if ($j_result && $j_row = $j_result->fetch_assoc()) {
        $jurusan_name = $j_row['nama_jurusan'];
    }
}

// Load only subjects configured in data_pelajaran.php, in each group's saved order.
$mapel_options = [];
$mapel_query = "
    SELECT m.*, mtj.urutan AS urutan_tingkat, mtj.group_key AS group_key_tingkat
    FROM mapel_tingkat_jurusan mtj
    JOIN mapel m ON m.id_mapel = mtj.id_mapel
";
if ($group_key_kelas !== '') {
    $mapel_query .= " WHERE mtj.group_key = ? ORDER BY mtj.urutan ASC, m.nama_mapel ASC";
    $mapel_stmt = $conn->prepare($mapel_query);
    if ($mapel_stmt) {
        $mapel_stmt->bind_param("s", $group_key_kelas);
    }
} else {
    $mapel_query .= " ORDER BY FIELD(UPPER(mtj.tingkat), 'X', 'XI', 'XII'), mtj.group_key, mtj.urutan ASC, m.nama_mapel ASC";
    $mapel_stmt = $conn->prepare($mapel_query);
}

if (!$mapel_stmt) {
    error_log("Configured mapel prepare failed: " . $conn->error);
} else {
    $mapel_stmt->execute();
    $mapel_result = $mapel_stmt->get_result();
    $mapel_ids_seen = [];
    while ($row = $mapel_result->fetch_assoc()) {
        if (!isset($mapel_ids_seen[$row['id_mapel']])) {
            $mapel_options[] = $row;
            $mapel_ids_seen[$row['id_mapel']] = true;
        }
    }
    $mapel_stmt->close();
}

if ($filter_mapel > 0 && !in_array($filter_mapel, array_column($mapel_options, 'id_mapel'))) {
    $filter_mapel = 0;
}
$mapel_array = $mapel_options;
if ($filter_mapel > 0) {
    $mapel_array = array_filter($mapel_array, function($m) use ($filter_mapel) {
        return $m['id_mapel'] == $filter_mapel;
    });
    $mapel_array = array_values($mapel_array); // Reindex
}
$num_mapel = count($mapel_array);
echo "<!-- Loaded $num_mapel mapel for jurusan $id_jurusan_kelas". ($filter_mapel > 0 ? " (filtered id=$filter_mapel)" : "") ." -->";

// Leger mencakup kelas X, XI, dan XII (semester 1-6).
$kelas_query = "SELECT * FROM tb_kelas WHERE UPPER(nama_kelas) LIKE 'X%' ORDER BY nama_kelas";
$kelas_result = $conn->query($kelas_query);

// Get semua kelas IDs
$kelas_ids = [];
$kelas_map = [];
while ($k = $kelas_result->fetch_assoc()) {
    $kelas_ids[] = $k['id_kelas'];
    $kelas_map[$k['id_kelas']] = $k['nama_kelas'];
}

// Count total students for pagination - REFACTORED FOR SAFETY AND CONSISTENCY
$sql_count_base = "SELECT COUNT(*) as total FROM tb_siswa s";
$where_count_parts = [];
$params_count = [];
$types_count = '';

if (!empty($search_query)) {
    $where_count_parts[] = "s.nama_siswa LIKE ?";
    $params_count[] = "%" . $search_query . "%";
    $types_count .= 's';
}

if ($filter_kelas > 0) {
    $where_count_parts[] = "s.id_kelas = ?";
    $params_count[] = $filter_kelas;
    $types_count .= 'i';
} elseif (!empty($filter_tingkat) && !empty($kelas_ids)) {
    $placeholders = implode(',', array_fill(0, count($kelas_ids), '?'));
    $where_count_parts[] = "s.id_kelas IN ($placeholders)";
    $params_count = array_merge($params_count, $kelas_ids);
    $types_count .= str_repeat('i', count($kelas_ids));
}

$sql_count = $sql_count_base . (!empty($where_count_parts) ? " WHERE " . implode(' AND ', $where_count_parts) : "");

$stmt_count = $conn->prepare($sql_count);
if (!empty($params_count)) {
    $stmt_count->bind_param($types_count, ...$params_count);
}
$stmt_count->execute();
$count_result = $stmt_count->get_result();
$total_siswa = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_siswa / $limit);
$stmt_count->close();

// Get students with filters and pagination - REFACTORED FOR SAFETY AND CLARITY
$sql_siswa_base = "SELECT s.*, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas";
$where_siswa_parts = [];
$params_siswa = [];
$types_siswa = '';

if (!empty($search_query)) {
    $where_siswa_parts[] = "s.nama_siswa LIKE ?";
    $params_siswa[] = "%" . $search_query . "%";
    $types_siswa .= 's';
}

if ($filter_kelas > 0) {
    $where_siswa_parts[] = "s.id_kelas = ?";
    $params_siswa[] = $filter_kelas;
    $types_siswa .= 'i';
} elseif (!empty($filter_tingkat) && !empty($kelas_ids)) {
    $placeholders = implode(',', array_fill(0, count($kelas_ids), '?'));
    $where_siswa_parts[] = "s.id_kelas IN ($placeholders)";
    $params_siswa = array_merge($params_siswa, $kelas_ids);
    $types_siswa .= str_repeat('i', count($kelas_ids));
}

$sql_siswa = $sql_siswa_base . (!empty($where_siswa_parts) ? " WHERE " . implode(' AND ', $where_siswa_parts) : "") . " ORDER BY k.nama_kelas, s.nama_siswa LIMIT ? OFFSET ?";
$params_siswa[] = $limit;
$params_siswa[] = $offset;
$types_siswa .= 'ii';

$stmt_siswa = $conn->prepare($sql_siswa);
$stmt_siswa->bind_param($types_siswa, ...$params_siswa);
$stmt_siswa->execute();
$siswa_result = $stmt_siswa->get_result();

// Fetch students into an array to allow multiple iterations
$siswa_data = [];
if ($siswa_result) {
    $siswa_data = $siswa_result->fetch_all(MYSQLI_ASSOC);
}

// Get student IDs for the current page to optimize timeline queries
$siswa_ids_on_page = [];
if (!empty($siswa_data)) {
    $siswa_ids_on_page = array_column($siswa_data, 'id_siswa');
}

// Timeline data per siswa/mapel: Sem1-6 array, US, rata_reg (server calc)
$timeline_data = []; // [siswa_id][mapel_id] = ['sem' => [1=>nilai,...], 'us' => val, 'rata_reg' => avg]
$tahun_esc = $conn->real_escape_string($filter_tahun);

// Only run timeline queries if there are students on the page
if (!empty($siswa_ids_on_page)) {
    $siswa_ids_str = implode(',', $siswa_ids_on_page);

    // Ambil data PKL dari tabel data_pkl untuk semua siswa di halaman ini
    $pkl_nilai_by_siswa = [];
    $pkl_mapel_id = null;
    $pkl_mapel_query = $conn->query("SELECT id_mapel FROM mapel WHERE nama_mapel LIKE '%Praktek Kerja Lapangan%' OR nama_mapel LIKE '%PKL%' LIMIT 1");
    if ($pkl_mapel_query && $pkl_row = $pkl_mapel_query->fetch_assoc()) {
        $pkl_mapel_id = $pkl_row['id_mapel'];
        $pkl_query = $conn->query("SELECT id_siswa, nilai_pkl FROM data_pkl WHERE id_siswa IN ($siswa_ids_str) AND nilai_pkl IS NOT NULL AND nilai_pkl != ''");
        if ($pkl_query && $pkl_query instanceof mysqli_result) {
            while ($row = $pkl_query->fetch_assoc()) {
                $pkl_nilai_by_siswa[$row['id_siswa']] = $row['nilai_pkl'];
            }
        }
    }

    // Sem grades - Using MAX with CASE to ensure correct semester positions
    $sem_query = "
        SELECT ln.id_siswa, ln.id_pelajaran, 
               MAX(CASE WHEN ln.semester = 1 THEN ln.nilai ELSE 0 END) as sem1,
               MAX(CASE WHEN ln.semester = 2 THEN ln.nilai ELSE 0 END) as sem2,
               MAX(CASE WHEN ln.semester = 3 THEN ln.nilai ELSE 0 END) as sem3,
               MAX(CASE WHEN ln.semester = 4 THEN ln.nilai ELSE 0 END) as sem4,
               MAX(CASE WHEN ln.semester = 5 THEN ln.nilai ELSE 0 END) as sem5,
               MAX(CASE WHEN ln.semester = 6 THEN ln.nilai ELSE 0 END) as sem6,
               AVG(CASE WHEN ln.nilai > 0 THEN ln.nilai ELSE NULL END) as rata_reguler
        FROM tb_leger_nilai ln 
        WHERE ln.tahun_pelajaran = ? AND ln.id_siswa IN ($siswa_ids_str)
        GROUP BY ln.id_siswa, ln.id_pelajaran
    ";
    $sem_stmt = $conn->prepare($sem_query);
    if (!$sem_stmt) {
        error_log("Sem prepare failed: " . $sem_query . " | Error: " . $conn->error);
    } else {
        $sem_stmt->bind_param("s", $filter_tahun);
        $sem_stmt->execute();
        $sem_result = $sem_stmt->get_result();
        while ($row = $sem_result->fetch_assoc()) {
            $sem_full = [
                floatval($row['sem1']), floatval($row['sem2']), floatval($row['sem3']),
                floatval($row['sem4']), floatval($row['sem5']), floatval($row['sem6'])
            ];
            $nilai_valid = array_filter($sem_full, function($n) { return $n > 0; });
            $rata_reg = !empty($nilai_valid) ? array_sum($nilai_valid) / count($nilai_valid) : 0;
            $timeline_data[$row['id_siswa']][$row['id_pelajaran']] = [
                'sem' => $sem_full,
                'rata_reg' => $rata_reg
            ];
        }
        $sem_stmt->close();
    }

    // US grades
    $us_query = "
        SELECT id_siswa, id_mapel as id_pelajaran, nilai_us 
        FROM tb_nilai_us 
        WHERE tahun_pelajaran = ? AND id_siswa IN ($siswa_ids_str)
    ";
    $us_stmt = $conn->prepare($us_query);
    if (!$us_stmt) {
        error_log("US prepare failed: " . $us_query . " | Error: " . $conn->error);
    } else {
        $us_stmt->bind_param("s", $filter_tahun);
        $us_stmt->execute();
        $us_result = $us_stmt->get_result();
        while ($row = $us_result->fetch_assoc()) {
            $id_s = $row['id_siswa'];
            $id_m = $row['id_pelajaran'];
            if (!isset($timeline_data[$id_s][$id_m])) {
                $timeline_data[$id_s][$id_m] = ['sem' => array_fill(0, 6, 0), 'rata_reg' => 0];
            }
            $timeline_data[$id_s][$id_m]['us'] = floatval($row['nilai_us']);
        }
        $us_stmt->close();
    }

    // Set nilai PKL dari tabel data_pkl ke timeline_data
    if ($pkl_mapel_id !== null && !empty($pkl_nilai_by_siswa)) {
        foreach ($pkl_nilai_by_siswa as $id_siswa => $nilai_pkl) {
            if (!isset($timeline_data[$id_siswa][$pkl_mapel_id])) {
                $timeline_data[$id_siswa][$pkl_mapel_id] = ['sem' => array_fill(0, 6, 0), 'rata_reg' => 0, 'us' => 0];
            }
            // Untuk PKL, gunakan nilai dari data_pkl (simpan di semester 6 sebagai nilai utama PKL)
            $timeline_data[$id_siswa][$pkl_mapel_id]['sem'][5] = floatval($nilai_pkl);
            $timeline_data[$id_siswa][$pkl_mapel_id]['rata_reg'] = floatval($nilai_pkl);
        }
    }
}

// Defaults for students on the current page
foreach ($mapel_array as $mapel) {
    foreach ($siswa_data as $s) {
        $id_s = $s['id_siswa'];
        if (!isset($timeline_data[$id_s][$mapel['id_mapel']])) {
            $timeline_data[$id_s][$mapel['id_mapel']] = ['sem' => array_fill(0, 6, 0), 'rata_reg' => 0, 'us' => 0];
        }
    }
}
error_log("Timeline data loaded for " . count($timeline_data) . " records");

// REMOVED: Report PKL block - $pkl_mapel_id undefined, report unused in this file

// Ringkasan KPI untuk tampilan aktif (lebih informatif)
$selected_kelas_name = ($filter_kelas > 0 && isset($kelas_map[$filter_kelas])) ? $kelas_map[$filter_kelas] : 'Semua Kelas';
$kpi_filled_cells = 0;
$kpi_total_cells = max(0, count($siswa_data) * count($mapel_array));
$kpi_sum_rata = 0;
$kpi_cnt_rata = 0;
$kpi_low_count = 0;
foreach ($siswa_data as $s_kpi) {
    $sid = $s_kpi['id_siswa'];
    $s_sum = 0;
    $s_cnt = 0;
    foreach ($mapel_array as $m_kpi) {
        $mid = $m_kpi['id_mapel'];
        $td = $timeline_data[$sid][$mid] ?? ['sem' => array_fill(0, 6, 0), 'rata_reg' => 0, 'us' => 0];
        if (!empty($td['rata_reg']) && $td['rata_reg'] > 0) {
            $kpi_filled_cells++;
            $s_sum += $td['rata_reg'];
            $s_cnt++;
        }
        foreach ($td['sem'] as $sv) {
            if ($sv > 0 && $sv < 70) $kpi_low_count++;
        }
        if (!empty($td['us']) && $td['us'] > 0 && $td['us'] < 70) $kpi_low_count++;
    }
    if ($s_cnt > 0) {
        $kpi_sum_rata += ($s_sum / $s_cnt);
        $kpi_cnt_rata++;
    }
}
$kpi_pct_filled = $kpi_total_cells > 0 ? round(($kpi_filled_cells / $kpi_total_cells) * 100, 1) : 0;
$kpi_avg_class = $kpi_cnt_rata > 0 ? round($kpi_sum_rata / $kpi_cnt_rata, 1) : 0;
$nama_petugas_leger = $_SESSION['nama_user'] ?? ($_SESSION['nama'] ?? ($_SESSION['username'] ?? 'Admin Kurikulum'));

// Load bobot nilai aktif (dipakai juga di header & ringkasan)
$bobot = ['bobot_reguler' => 0.70, 'bobot_us' => 0.30];
if ($bobot_query_top = @$conn->prepare("SELECT bobot_reguler, bobot_us FROM tb_bobot_nilai WHERE tahun_pelajaran = ?")) {
    $bobot_query_top->bind_param("s", $filter_tahun);
    if ($bobot_query_top->execute()) {
        $bobot_res_top = $bobot_query_top->get_result();
        if ($b_row_top = $bobot_res_top->fetch_assoc()) {
            $bobot = $b_row_top;
        }
    }
    $bobot_query_top->close();
}

// Build pagination URL base
function getPaginationUrl($page) {
    global $filter_tingkat, $filter_kelas, $filter_tahun, $filter_mapel, $filter_jenis_nilai, $limit, $search_query, $from_kurikulum;
    $params = [
        'page' => $page,
        'filter_kelas' => $filter_kelas,
        'filter_tahun' => $filter_tahun,
        'filter_mapel' => $filter_mapel,
        'filter_jenis_nilai' => $filter_jenis_nilai,
        'limit' => $limit
    ];
    if (!empty($filter_tingkat)) {
        $params['filter_tingkat'] = $filter_tingkat;
    }
    if ($search_query) {
        $params['search'] = $search_query;
    }
    if ($from_kurikulum) {
        $params['from'] = 'kurikulum';
    }
    return "?" . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leger Nilai Lengkap — Gapura Pancawaluya SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --pw-forest: #064e3b;
            --pw-emerald: #065f46;
            --pw-jade: #10b981;
            --pw-gold: #f59e0b;
            --pw-cyan: #0284c7;
            --pw-bg: #f3f6f4;
            --pw-ink: #0f172a;
            --pw-muted: #64748b;
        }
        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background-color: var(--pw-bg);
            background-image:
                radial-gradient(at 0% 0%, rgba(16, 185, 129, 0.08) 0px, transparent 50%),
                radial-gradient(at 100% 0%, rgba(2, 132, 199, 0.07) 0px, transparent 45%);
            color: var(--pw-ink);
            min-height: 100vh;
        }
        .pw-ribbon {
            height: 4px;
            background: linear-gradient(90deg, #065f46 0%, #10b981 35%, #f59e0b 70%, #0284c7 100%);
        }
        .pw-topbar {
            background: rgba(255, 255, 255, 0.94);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(15, 23, 42, 0.07);
            position: sticky;
            top: 0;
            z-index: 1030;
        }
        .pw-brand-title {
            font-size: 0.95rem;
            font-weight: 800;
            color: var(--pw-forest);
            line-height: 1.2;
        }
        .pw-brand-sub {
            font-size: 0.72rem;
            color: var(--pw-muted);
            font-weight: 600;
        }
        .pw-pill-btn {
            border-radius: 999px;
            font-weight: 600;
            font-size: 0.82rem;
            padding: 0.42rem 0.92rem;
        }
        .pw-hero {
            position: relative;
            overflow: hidden;
            border-radius: 20px;
            padding: 1.35rem 1.7rem;
            color: #ffffff;
            background: linear-gradient(125deg, #043326 0%, #065f46 52%, #0d7a6c 100%);
            box-shadow: 0 12px 28px rgba(4, 51, 38, 0.15);
        }
        .pw-hero::after {
            content: "";
            position: absolute;
            right: -55px;
            top: -55px;
            width: 220px;
            height: 220px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(245, 158, 11, 0.28) 0%, rgba(245, 158, 11, 0) 70%);
            pointer-events: none;
        }
        .pw-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.24rem 0.72rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.22);
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.03em;
            margin-bottom: 0.5rem;
        }
        .pw-kpi {
            background: #ffffff;
            border: 1px solid rgba(15, 23, 42, 0.07);
            border-radius: 16px;
            padding: 1rem 1.15rem;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.85rem;
            height: 100%;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .pw-kpi-clickable { cursor: pointer; }
        .pw-kpi-clickable:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08);
        }
        .pw-kpi-label {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--pw-muted);
        }
        .pw-kpi-value {
            font-size: 1.45rem;
            font-weight: 800;
            color: var(--pw-ink);
            line-height: 1.15;
        }
        .pw-kpi-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            flex-shrink: 0;
        }
        .pw-panel {
            background: #ffffff;
            border: 1px solid rgba(15, 23, 42, 0.07);
            border-radius: 18px;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.04);
            overflow: hidden;
        }
        .pw-panel-head {
            background: #fafbf9;
            border-bottom: 1px solid rgba(15, 23, 42, 0.07);
            padding: 0.85rem 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            flex-wrap: wrap;
        }
        .pw-panel-title {
            font-size: 0.96rem;
            font-weight: 800;
            color: var(--pw-forest);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .pw-legend-dot {
            display: inline-block;
            width: 11px;
            height: 11px;
            border-radius: 3px;
            margin-right: 4px;
            vertical-align: middle;
        }

        /* --- Sticky Header & Freeze Left Columns --- */
        .table-container {
            overflow: auto;
            max-height: 68vh;
            border-top: 1px solid #e2e8f0;
        }
        #legerTable {
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }
        #legerTable thead th {
            position: -webkit-sticky;
            position: sticky;
            font-size: 0.78rem;
            border-color: rgba(255, 255, 255, 0.16);
        }
        #legerTable thead tr:first-child th {
            top: 0;
            z-index: 12;
            background-color: #064e3b;
            color: #ffffff;
            height: 40px;
            vertical-align: middle;
        }
        #legerTable thead tr:nth-child(2) th {
            top: 40px;
            z-index: 11;
            height: 30px;
            vertical-align: middle;
        }
        #legerTable th.th-mapel-group {
            background: linear-gradient(180deg, #065f46 0%, #044a37 100%) !important;
            color: #ffffff !important;
            white-space: nowrap;
            padding: 0.45rem 0.6rem;
            border-left: 2px solid rgba(255, 255, 255, 0.35) !important;
        }
        #legerTable th.th-sem-sub {
            background-color: #ecfdf5 !important;
            color: #065f46 !important;
            font-weight: 700;
            border-bottom: 2px solid #a7f3d0 !important;
        }
        #legerTable th.th-us-sub {
            background-color: #fef3c7 !important;
            color: #92400e !important;
            font-weight: 800;
            border-bottom: 2px solid #fcd34d !important;
        }
        #legerTable th.th-akhir-sub {
            background-color: #065f46 !important;
            color: #ffffff !important;
            font-weight: 800;
            border-bottom: 2px solid #043326 !important;
        }

        /* Freeze 3 kolom kiri (No, NIS, Nama Siswa) pada layar desktop */
        @media (min-width: 768px) {
            #legerTable .sticky-col-1 { position: sticky; left: 0; z-index: 6; background: #ffffff; min-width: 44px; width: 44px; }
            #legerTable .sticky-col-2 { position: sticky; left: 44px; z-index: 6; background: #ffffff; min-width: 92px; width: 92px; }
            #legerTable .sticky-col-3 { position: sticky; left: 136px; z-index: 6; background: #ffffff; min-width: 210px; width: 210px; box-shadow: 4px 0 8px -4px rgba(15, 23, 42, 0.14); }
            #legerTable thead tr:first-child th.sticky-col-1,
            #legerTable thead tr:first-child th.sticky-col-2,
            #legerTable thead tr:first-child th.sticky-col-3 {
                z-index: 16;
                background: #043326 !important;
            }
            #legerTable tbody tr:hover td.sticky-col-1,
            #legerTable tbody tr:hover td.sticky-col-2,
            #legerTable tbody tr:hover td.sticky-col-3 {
                background-color: #f0fdf4;
            }
        }

        .nilai-input {
            width: 42px;
            text-align: center;
            padding: 2px 3px;
            font-size: 12px;
            font-weight: 600;
            border-radius: 6px;
            margin: 2px auto;
            transition: background 0.2s, border-color 0.2s, box-shadow 0.2s;
        }
        .nilai-input:focus {
            border-color: var(--pw-jade) !important;
            box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.22);
            outline: none;
        }
        .nilai-rendah {
            background-color: #fee2e2 !important;
            color: #b91c1c !important;
            font-weight: 800 !important;
            border: 1.5px solid #ef4444 !important;
            box-shadow: 0 0 0 1px rgba(239, 68, 68, 0.2) !important;
        }
        #lowGradeInfo {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 16px;
        }
        .student-row td {
            vertical-align: middle;
            font-size: 0.83rem;
            border-color: #e6ece9;
        }
        .student-row:hover {
            background-color: #f0fdf4;
        }
        .sem-input {
            background-color: #f8fafc !important;
            border: 1px solid #dbe4e0 !important;
        }
        .sem-input.has-val {
            background-color: #eef6ff !important;
            color: #0f172a;
        }
        .us-input {
            background-color: #fffbeb !important;
            border: 1px solid #fcd34d !important;
        }
        .akhir-cell {
            background-color: #ecfdf5 !important;
            font-weight: 800;
            color: #065f46 !important;
            min-width: 48px;
        }
        .rata-akhir-cell {
            background-color: #065f46 !important;
            color: #ffffff !important;
            font-weight: 800;
            min-width: 64px;
        }
        .dropdown-menu-custom {
            min-width: 240px;
            border-radius: 14px;
            border: 1px solid rgba(15, 23, 42, 0.08);
            box-shadow: 0 10px 26px rgba(15, 23, 42, 0.12);
        }
        .pagination .page-link {
            color: var(--pw-forest);
            border-radius: 10px;
            margin: 0 2px;
            font-weight: 600;
            font-size: 0.84rem;
        }
        .pagination .page-item.active .page-link {
            background-color: var(--pw-emerald);
            border-color: var(--pw-emerald);
            color: #ffffff;
        }
        .pw-footer {
            font-size: 0.78rem;
            color: var(--pw-muted);
            border-top: 1px solid rgba(15, 23, 42, 0.08);
        }
    </style>
    <style>
        .student-search + .select2-container {
            width: 100% !important;
        }
        .student-search + .select2-container .select2-selection--single {
            min-height: 31px;
            border-color: #d6dfe6;
            border-radius: 0.5rem;
            font-size: 0.84rem;
        }
        .student-search + .select2-container .select2-selection__rendered {
            line-height: 29px;
        }
        .student-search + .select2-container .select2-selection__arrow {
            height: 29px;
        }
        .student-search-result small {
            display: block;
            color: #6c757d;
        }
    </style>
</head>
<body>
    <div class="pw-ribbon"></div>
    <header class="pw-topbar py-2 px-3 px-lg-4 mb-3">
        <div class="container-fluid px-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <img src="../../assets/jabar.png" alt="Jawa Barat" style="height:34px;width:auto;">
                <img src="../../assets/logo.png" alt="SMKN 1 Cikampek" style="height:34px;width:auto;">
                <div class="ms-1">
                    <div class="pw-brand-title">Leger Nilai Lengkap Siswa</div>
                    <div class="pw-brand-sub">Gapura Pancawaluya Jawa Barat &bull; SMKN 1 Cikampek</div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge rounded-pill text-bg-light border px-3 py-2 text-dark fw-semibold d-none d-lg-inline-flex align-items-center gap-1">
                    <i class="bi bi-person-circle text-success"></i><?= htmlspecialchars($nama_petugas_leger) ?>
                </span>
                <?php
                $back_url_leger = $from_kurikulum
                    ? '../../dashboard/kurikulum/index.php?tab=eval_leger' . ($filter_kelas > 0 ? '&leger_kelas=' . (int)$filter_kelas : '')
                    : '../../dashboard/admin.php';
                ?>
                <a href="<?= htmlspecialchars($back_url_leger) ?>" class="btn btn-outline-success pw-pill-btn">
                    <i class="bi bi-arrow-left me-1"></i>Kembali<?= $from_kurikulum ? ' ke Kurikulum' : '' ?>
                </a>
                <button class="btn btn-outline-secondary pw-pill-btn" type="button" data-bs-toggle="collapse" data-bs-target="#collapseBobotCard" aria-expanded="false" aria-controls="collapseBobotCard">
                    <i class="bi bi-sliders me-1"></i>Bobot (<?= round($bobot['bobot_reguler'] * 100) ?>/<?= round($bobot['bobot_us'] * 100) ?>%)
                </button>
                <div class="dropdown">
                    <button class="btn btn-success pw-pill-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-gear-fill me-1"></i>Manajemen Nilai
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom p-1">
                        <li><a class="dropdown-item rounded-2 py-2" href="inputNilaiManual.php?tahun=<?= rawurlencode($filter_tahun) ?>&amp;semester=1&amp;kelas=<?= $filter_kelas ?>&amp;mapel=<?= $filter_mapel ?>">
                            <i class="bi bi-pencil-square text-primary me-2"></i>Import / Input per Mapel
                        </a></li>
                        <li><a class="dropdown-item rounded-2 py-2" href="import_leger.php">
                            <i class="bi bi-file-earmark-arrow-up text-success me-2"></i>Import Leger Excel
                        </a></li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li><a class="dropdown-item rounded-2 py-2" href="export_excel.php?filter_kelas=<?= (int)$filter_kelas ?>&amp;filter_tahun=<?= rawurlencode($filter_tahun) ?>">
                            <i class="bi bi-file-earmark-excel text-success me-2"></i>Export Excel Leger
                        </a></li>
                    </ul>
                </div>
            </div>
        </div>
    </header>

    <div class="container-fluid px-3 px-lg-4 pb-4">
        <section class="pw-hero mb-3">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 position-relative">
                <div>
                    <div class="pw-eyebrow">
                        <i class="bi bi-stars text-warning"></i>
                        <span>GAPURA PANCAWALUYA &times; ERA INDUSTRI 5.0</span>
                    </div>
                    <h3 class="fw-bold mb-1">
                        Matriks Leger Nilai — <?= htmlspecialchars($selected_kelas_name) ?>
                        <?php if ($jurusan_name): ?>
                            <span class="badge rounded-pill bg-warning text-dark fs-6 ms-1 align-middle"><?= htmlspecialchars($jurusan_name) ?></span>
                        <?php endif; ?>
                    </h3>
                    <p class="mb-0 text-white-50 small">
                        Tahun Pelajaran <strong class="text-white"><?= htmlspecialchars($filter_tahun) ?></strong> &bull;
                        Menampilkan nilai Semester 1–6, Ujian Sekolah (US), dan Nilai Akhir otomatis (klik langsung sel untuk edit &amp; simpan otomatis).
                    </p>
                </div>
                <div class="text-lg-end">
                    <div class="small text-white-50">Keterisian Nilai Tampilan Ini</div>
                    <div class="fs-4 fw-bold"><?= $kpi_pct_filled ?>%</div>
                    <div class="progress bg-white bg-opacity-25 mt-1" style="height: 6px; width: 170px; margin-left: auto;">
                        <div class="progress-bar bg-warning" role="progressbar" style="width: <?= min(100, max(0, $kpi_pct_filled)) ?>%"></div>
                    </div>
                </div>
            </div>
        </section>

        <!-- 4 KPI Cards Informatif -->
        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3">
                <div class="pw-kpi">
                    <div>
                        <div class="pw-kpi-label">Total Siswa</div>
                        <div class="pw-kpi-value"><?= number_format($total_siswa) ?></div>
                        <div class="small text-muted"><?= htmlspecialchars($selected_kelas_name) ?></div>
                    </div>
                    <div class="pw-kpi-icon" style="background: rgba(2, 132, 199, 0.12); color: #0284c7;">
                        <i class="bi bi-people-fill"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="pw-kpi">
                    <div>
                        <div class="pw-kpi-label">Mata Pelajaran</div>
                        <div class="pw-kpi-value"><?= number_format($num_mapel) ?></div>
                        <div class="small text-muted"><?= $filter_mapel > 0 ? 'Filter 1 mapel aktif' : 'Sesuai mapping tingkat' ?></div>
                    </div>
                    <div class="pw-kpi-icon" style="background: rgba(16, 185, 129, 0.14); color: #065f46;">
                        <i class="bi bi-journal-bookmark-fill"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="pw-kpi">
                    <div>
                        <div class="pw-kpi-label">Rata-rata Kelas</div>
                        <div class="pw-kpi-value text-success"><?= $kpi_avg_class > 0 ? $kpi_avg_class : '-' ?></div>
                        <div class="small text-muted"><?= number_format($kpi_filled_cells) ?>/<?= number_format($kpi_total_cells) ?> mapel terisi</div>
                    </div>
                    <div class="pw-kpi-icon" style="background: rgba(6, 95, 70, 0.12); color: #064e3b;">
                        <i class="bi bi-graph-up-arrow"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="pw-kpi pw-kpi-clickable" onclick="const el=document.getElementById('lowGradeInfo'); if(el && el.style.display!=='none'){ el.scrollIntoView({behavior:'smooth', block:'center'}); }" title="Klik untuk melihat daftar nilai di bawah 70">
                    <div>
                        <div class="pw-kpi-label">Nilai &lt; 70 (KKM)</div>
                        <div class="pw-kpi-value <?= $kpi_low_count > 0 ? 'text-danger' : 'text-success' ?>" id="kpiLowGradeCount"><?= number_format($kpi_low_count) ?></div>
                        <div class="small text-muted"><?= $kpi_low_count > 0 ? 'Klik untuk detail' : 'Semua tuntas' ?></div>
                    </div>
                    <div class="pw-kpi-icon" style="background: <?= $kpi_low_count > 0 ? 'rgba(239, 68, 68, 0.12)' : 'rgba(16, 185, 129, 0.14)' ?>; color: <?= $kpi_low_count > 0 ? '#dc2626' : '#059669' ?>;">
                        <i class="bi <?= $kpi_low_count > 0 ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill' ?>"></i>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success border-0 shadow-sm rounded-4 alert-dismissible fade show mb-3" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Search & Filters -->
        <div class="pw-panel mb-3">
            <div class="pw-panel-head">
                <h6 class="pw-panel-title"><i class="bi bi-funnel-fill text-success"></i>Filter &amp; Pencarian Leger</h6>
                <div class="d-flex align-items-center gap-2 small text-muted flex-wrap">
                    <span><span class="pw-legend-dot" style="background:#eef6ff;border:1px solid #93c5fd;"></span>S1–S6 Reguler</span>
                    <span><span class="pw-legend-dot" style="background:#fffbeb;border:1px solid #fcd34d;"></span>US</span>
                    <span><span class="pw-legend-dot" style="background:#ecfdf5;border:1px solid #10b981;"></span>Nilai Akhir</span>
                    <span><span class="pw-legend-dot" style="background:#fee2e2;border:1px solid #ef4444;"></span>&lt; 70</span>
                </div>
            </div>
            <div class="p-3">
                <form method="GET" class="row g-2 align-items-end">
                    <?php if ($from_kurikulum): ?>
                    <input type="hidden" name="from" value="kurikulum">
                    <?php endif; ?>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="form-label small fw-semibold text-muted mb-1" for="search">Cari Siswa</label>
                        <select class="form-select form-select-sm student-search" id="search" aria-label="Cari siswa berdasarkan tiga huruf awal nama">
                            <option></option>
                            <?php if ($search_query !== ''): ?>
                            <option value="<?= htmlspecialchars($search_query, ENT_QUOTES, 'UTF-8') ?>" selected><?= htmlspecialchars($search_query) ?></option>
                            <?php endif; ?>
                        </select>
                        <input type="hidden" name="search" id="searchValue" value="<?= htmlspecialchars($search_query, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-6 col-sm-3 col-lg-2">
                        <label class="form-label small fw-semibold text-muted mb-1">Tahun Pelajaran</label>
                        <select name="filter_tahun" class="form-select form-select-sm rounded-3" onchange="this.form.submit()">
                            <?php foreach ($tahun_pelajaran_options as $tahun): ?>
                            <option value="<?= $tahun ?>" <?= $filter_tahun == $tahun ? 'selected' : '' ?>><?= $tahun ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-sm-3 col-lg-2">
                        <label class="form-label small fw-semibold text-muted mb-1">Kelas</label>
                        <select name="filter_kelas" class="form-select form-select-sm rounded-3" onchange="this.form.submit()">
                            <option value="0">Semua Kelas</option>
                            <?php 
                            $kelas_result_filter = $conn->query("SELECT * FROM tb_kelas WHERE UPPER(nama_kelas) LIKE 'X%' ORDER BY nama_kelas");
                            while ($k = $kelas_result_filter->fetch_assoc()): 
                            ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas == $k['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($k['nama_kelas']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-2">
                        <label class="form-label small fw-semibold text-muted mb-1">Mata Pelajaran</label>
                        <select name="filter_mapel" class="form-select form-select-sm rounded-3" onchange="this.form.submit()">
                            <option value="0">Semua Mapel</option>
                            <?php foreach ($mapel_options as $mapel): ?>
                            <option value="<?= $mapel['id_mapel'] ?>" <?= $filter_mapel == $mapel['id_mapel'] ? 'selected' : '' ?>><?= htmlspecialchars($mapel['nama_mapel']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-4 col-sm-2 col-lg-1">
                        <label class="form-label small fw-semibold text-muted mb-1">Jenis</label>
                        <select name="filter_jenis_nilai" class="form-select form-select-sm rounded-3" onchange="this.form.submit()">
                            <option value="all" <?= $filter_jenis_nilai == 'all' ? 'selected' : '' ?>>Semua</option>
                            <option value="reguler" <?= $filter_jenis_nilai == 'reguler' ? 'selected' : '' ?>>Reguler</option>
                            <option value="us" <?= $filter_jenis_nilai == 'us' ? 'selected' : '' ?>>US</option>
                        </select>
                    </div>
                    <div class="col-4 col-sm-2 col-lg-1">
                        <label class="form-label small fw-semibold text-muted mb-1">Baris</label>
                        <select name="limit" class="form-select form-select-sm rounded-3" onchange="this.form.submit()">
                            <option value="10" <?= $limit == 10 ? 'selected' : '' ?>>10</option>
                            <option value="20" <?= $limit == 20 ? 'selected' : '' ?>>20</option>
                            <option value="30" <?= $limit == 30 ? 'selected' : '' ?>>30</option>
                            <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50</option>
                        </select>
                    </div>
                    <div class="col-4 col-sm-2 col-lg-1">
                        <a href="index.php<?= $from_kurikulum ? '?from=kurikulum' : '' ?>" class="btn btn-sm btn-outline-secondary rounded-3 w-100">
                            <i class="bi bi-arrow-counterclockwise"></i> Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Collapsible Bobot Settings Card -->
        <?php if (!(isset($_GET['view']) && $_GET['view'] === 'nilai_akhir')): ?>
        <div class="collapse mb-3" id="collapseBobotCard">
            <div class="pw-panel">
                <div class="pw-panel-head">
                    <h6 class="pw-panel-title"><i class="bi bi-sliders text-success"></i>Pengaturan Bobot Nilai (<?= htmlspecialchars($filter_tahun) ?>)</h6>
                    <span class="small text-muted">Total bobot Reguler + US idealnya 1.00 (100%)</span>
                </div>
                <div class="p-3">
                    <form method="POST" id="bobotForm">
                        <input type="hidden" name="update_bobot" value="1">
                        <input type="hidden" name="tahun_pelajaran" value="<?= htmlspecialchars($filter_tahun) ?>">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Bobot Reguler (Sem 1–6)</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" name="bobot_reguler" id="bobot_reguler" 
                                           class="form-control" step="0.01" min="0" max="1" value="<?= $bobot['bobot_reguler'] ?>" required>
                                    <span class="input-group-text">desimal (0–1)</span>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Bobot Ujian Sekolah (US)</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" name="bobot_us" id="bobot_us" 
                                           class="form-control" step="0.01" min="0" max="1" value="<?= $bobot['bobot_us'] ?>" required>
                                    <span class="input-group-text">desimal (0–1)</span>
                                </div>
                            </div>
                            <div class="col-6 col-md-2">
                                <div id="bobotTotal" class="form-control form-control-sm bg-light text-center fw-bold text-success">
                                    <?= round(($bobot['bobot_reguler'] + $bobot['bobot_us']) * 100) ?>%
                                </div>
                            </div>
                            <div class="col-6 col-md-2">
                                <button type="submit" class="btn btn-sm btn-success rounded-pill w-100 fw-semibold">
                                    <i class="bi bi-check-lg me-1"></i>Simpan Bobot
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Matrix Table Panel -->
        <div class="pw-panel">
            <div class="pw-panel-head">
                <h6 class="pw-panel-title">
                    <i class="bi bi-table text-success"></i>Tabel Matriks Leger Nilai
                    <span class="badge rounded-pill text-bg-success ms-1"><?= number_format($total_siswa) ?> Siswa</span>
                    <?php if ($can_edit_inline): ?>
                        <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle ms-1" style="font-size:0.74rem;">
                            <i class="bi bi-pencil-square me-1"></i>Edit Inline Aktif (Admin / Kurikulum)
                        </span>
                    <?php endif; ?>
                </h6>
                <span class="small text-muted">
                    <i class="bi bi-info-circle me-1"></i>Klik langsung sel nilai (Sem 1–6 / US), ketik 0–100 lalu tekan <strong>Enter</strong> untuk menyimpan otomatis
                </span>
            </div>
            <div id="legerInlineToast" style="position:fixed; right:18px; bottom:18px; z-index:1080; display:none; padding:10px 16px; border-radius:12px; font-size:0.84rem; font-weight:600; box-shadow:0 8px 24px rgba(15,23,42,0.18);"></div>
            <div class="table-container">
                <form method="POST" id="nilaiForm">
                    <input type="hidden" name="update_nilai" value="1">
                    <input type="hidden" name="id_siswa" id="input_id_siswa">
                    <input type="hidden" name="id_pelajaran" id="input_id_pelajaran">
                    <input type="hidden" name="semester" id="dynamic_semester">
                    <input type="hidden" name="tahun_pelajaran" value="<?= htmlspecialchars($filter_tahun) ?>">
                    <input type="hidden" name="nilai" id="input_nilai">
                    <input type="hidden" name="type" id="input_type">
                    
                    <table class="table table-bordered table-sm" id="legerTable">
<thead>
<tr>
    <th rowspan="2" class="text-center align-middle sticky-col-1">No</th>
    <th rowspan="2" class="text-center align-middle sticky-col-2">NIS</th>
    <th rowspan="2" class="align-middle sticky-col-3">Nama Siswa</th>
    <th rowspan="2" style="min-width: 90px;" class="text-center align-middle">Kelas</th>

    <?php foreach ($mapel_array as $mapel): ?>
        <th colspan="8" class="text-center th-mapel-group">
            <?= htmlspecialchars($mapel['nama_mapel']) ?>
        </th>
    <?php endforeach; ?>

    <th rowspan="2" class="text-center align-middle" style="background:#043326;color:#fff;min-width:72px;">Rata Akhir</th>
</tr>

<tr>
<?php foreach ($mapel_array as $mapel): ?>
    <th class="text-center th-sem-sub small" style="min-width:44px;">S1</th>
    <th class="text-center th-sem-sub small" style="min-width:44px;">S2</th>
    <th class="text-center th-sem-sub small" style="min-width:44px;">S3</th>
    <th class="text-center th-sem-sub small" style="min-width:44px;">S4</th>
    <th class="text-center th-sem-sub small" style="min-width:44px;">S5</th>
    <th class="text-center th-sem-sub small" style="min-width:44px;">S6</th>
    <th class="text-center th-us-sub small" style="min-width:46px;">US</th>
    <th class="text-center th-akhir-sub small" style="min-width:50px;">Akhir</th>
<?php endforeach; ?>
</tr>
</thead>
                        <tbody>
                            <?php 
                            $no = $offset + 1;
                            foreach ($siswa_data as $siswa): 
                                $total_nilai = 0;
                                $count_nilai = 0;
                            ?>
                            <tr class="student-row">
                                <td class="text-center fw-semibold text-muted sticky-col-1"><?= $no++ ?></td>
                                <td class="text-center text-muted sticky-col-2"><?= htmlspecialchars($siswa['nis']) ?></td>
                                <td class="fw-semibold sticky-col-3"><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                                <td class="text-center"><span class="badge rounded-pill text-bg-light border text-dark"><?= htmlspecialchars($siswa['nama_kelas']) ?></span></td>
                                <?php foreach ($mapel_array as $mapel): 
                                    $data = $timeline_data[$siswa['id_siswa']][$mapel['id_mapel']] ?? ['sem' => array_fill(0,6,0), 'us' => 0, 'rata_reg' => 0];
                                    $rata_reg = $data['rata_reg'];
                                    $us = $data['us'] ?? 0.0;
                                    $bobot_reg = $bobot['bobot_reguler'];
                                    $bobot_us = $bobot['bobot_us'];
                                    $nilai_akhir = ($rata_reg > 0 && $us > 0) ? round($rata_reg * $bobot_reg + $us * $bobot_us) : ($rata_reg > 0 ? round($rata_reg) : '-');
                                    $total_nilai += ($rata_reg > 0 ? $rata_reg : 0);
                                    $count_nilai += ($rata_reg > 0 ? 1 : 0);
                                ?>
                                    <?php for ($s = 1; $s <= 6; $s++): 
                                        $is_pkl = strpos(strtolower($mapel['nama_mapel']), 'pkl') !== false || strpos(strtolower($mapel['nama_mapel']), 'praktek') !== false;
                                        if ($is_pkl && $s != 5) {
                                            echo '<td class="text-center text-muted p-1">-</td>';
                                            continue;
                                        }
                                        $sem_val = $data['sem'][$s-1];
                                        if ($is_pkl && $s == 5 && isset($pkl_nilai_by_siswa[$siswa['id_siswa']])) {
                                            $sem_val = $pkl_nilai_by_siswa[$siswa['id_siswa']];
                                        }
                                        $display_sem = ($sem_val > 0) ? $sem_val : '';
                                    ?>
                                        <td class="text-center p-0">
                                            <input type="text" 
                                                class="nilai-input form-control form-control-sm sem-input <?= $sem_val > 0 ? 'has-val' : '' ?>" 
                                                value="<?= htmlspecialchars((string)$display_sem) ?>"
                                                data-id-siswa="<?= $siswa['id_siswa'] ?>"
                                                data-id-mapel="<?= $mapel['id_mapel'] ?>"
                                                data-semester="<?= $s ?>"
                                                data-nama="<?= htmlspecialchars($siswa['nama_siswa'] . ' - ' . $mapel['nama_mapel']) ?>"
                                                placeholder="-"
                                                onchange="updateTimeline(this)"
                                                onkeydown="if(event.key==='Enter'){ event.preventDefault(); this.blur(); }"
                                                style="<?= $is_pkl ? 'border: 1.5px solid #f59e0b !important;' : '' ?>">
                                        </td>
                                    <?php endfor; ?>
                                    <td class="text-center p-0" style="background:#fffbeb;">
                                        <input type="text" 
                                            class="nilai-input form-control form-control-sm us-input" 
                                            value="<?= ($us > 0) ? htmlspecialchars((string)$us) : '' ?>"
                                            data-id-siswa="<?= $siswa['id_siswa'] ?>"
                                            data-id-mapel="<?= $mapel['id_mapel'] ?>"
                                            data-type="us"
                                            data-nama="<?= htmlspecialchars($siswa['nama_siswa'] . ' - US ' . $mapel['nama_mapel']) ?>"
                                            placeholder="-"
                                            onchange="updateTimeline(this)"
                                            onkeydown="if(event.key==='Enter'){ event.preventDefault(); this.blur(); }">
                                    </td>
                                    <td class="text-center akhir-cell" data-mapel="<?= $mapel['id_mapel'] ?>">
                                        <?= $nilai_akhir ?>
                                    </td>
                                <?php endforeach; ?>
                                <td class="text-center bg-info rata-akhir-cell">
                                    <?= $count_nilai > 0 ? round($total_nilai / $count_nilai) : '-' ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($siswa_data)): ?>
                            <tr>
                                <td colspan="<?= 4 + (count($mapel_array) * 8) + 1 ?>" class="text-center py-5 text-muted">
                                    <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                                    <em>Belum ada data siswa. Silakan pilih kelas atau ubah filter pencarian.</em>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </form>
            </div>
        </div>

        <?php if ($total_pages > 1): ?>
        <nav aria-label="Page navigation" class="mt-3">
            <ul class="pagination justify-content-center">
                <?php
                // Previous button
                $prev_page = $page - 1;
                if ($page > 1): ?>
                    <li class="page-item">
                        <a class="page-link" href="<?= getPaginationUrl($prev_page) ?>">Previous</a>
                    </li>
                <?php endif;

                // Page numbers (show 1,2,3... or around current)
                $start_page = max(1, $page - 2);
                $end_page = min($total_pages, $page + 2);

                if ($start_page > 1): ?>
                    <li class="page-item"><a class="page-link" href="<?= getPaginationUrl(1) ?>">1</a></li>
                    <?php if ($start_page > 2): ?><li class="page-item disabled"><span class="page-link">...</span></li><?php endif; ?>
                <?php endif;

                for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                        <a class="page-link" href="<?= getPaginationUrl($i) ?>"><?= $i ?></a>
                    </li>
                <?php endfor;

                if ($end_page < $total_pages): ?>
                    <?php if ($end_page < $total_pages - 1): ?><li class="page-item disabled"><span class="page-link">...</span></li><?php endif; ?>
                    <li class="page-item"><a class="page-link" href="<?= getPaginationUrl($total_pages) ?>"><?= $total_pages ?></a></li>
                <?php endif;

                // Next button
                if ($page < $total_pages): ?>
                    <li class="page-item">
                        <a class="page-link" href="<?= getPaginationUrl($page + 1) ?>">Next</a>
                    </li>
                <?php endif; ?>
            </ul>
            <div class="pagination-info text-center mt-2">
                Menampilkan <?= $offset + 1 ?> - <?= min($offset + $limit, $total_siswa) ?> dari <?= number_format($total_siswa) ?> siswa
            </div>
        </nav>
        <?php endif; ?>

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
        <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
        <script>
            $(function() {
                const $search = $('#search');
                const $searchValue = $('#searchValue');

                $search.select2({
                    theme: 'bootstrap-5',
                    width: '100%',
                    placeholder: 'Ketik 3 huruf awal nama siswa...',
                    allowClear: true,
                    minimumInputLength: 3,
                    language: {
                        inputTooShort: function() {
                            return 'Ketik minimal 3 huruf awal nama siswa.';
                        },
                        searching: function() {
                            return 'Mencari siswa...';
                        },
                        noResults: function() {
                            return 'Siswa tidak ditemukan.';
                        },
                        errorLoading: function() {
                            return 'Daftar siswa tidak dapat dimuat.';
                        }
                    },
                    ajax: {
                        url: '../../autocomplete/siswa_leger_search.php',
                        dataType: 'json',
                        delay: 300,
                        data: function(params) {
                            return {
                                q: params.term,
                                prefix: 1,
                                tahun: $('select[name="filter_tahun"]').val(),
                                kelas: $('select[name="filter_kelas"]').val()
                            };
                        },
                        processResults: function(data) {
                            return {
                                results: data.map(function(item) {
                                    return {
                                        id: item.id_siswa,
                                        text: item.nama_siswa,
                                        nama: item.nama_siswa,
                                        nis: item.nis,
                                        kelas: item.nama_kelas,
                                        jumlahNilai: item.jumlah_nilai,
                                        rataRata: item.rata_rata_nilai
                                    };
                                })
                            };
                        }
                    },
                    templateResult: function(item) {
                        if (item.loading) return item.text;

                        const $result = $('<span class="student-search-result">');
                        $('<strong>').text(item.nama || item.text).appendTo($result);
                        if (item.nis || item.kelas) {
                            $('<small>').text([item.kelas, item.nis].filter(Boolean).join(' · ')).appendTo($result);
                        }
                        if (item.jumlahNilai > 0) {
                            $('<small>').text(item.jumlahNilai + ' nilai · Rata-rata: ' + item.rataRata).appendTo($result);
                        }
                        return $result;
                    }
                });

                $search.on('select2:select', function(event) {
                    $searchValue.val(event.params.data.nama);
                    this.form.submit();
                });

                $search.on('select2:clear', function() {
                    $searchValue.val('');
                    this.form.submit();
                });

                if ($search.find('option:selected').val()) {
                    $search.val($search.find('option:selected').val()).trigger('change');
                }
            });
        </script>
        <script>
            function highlightLowGrades() {
                const inputs = document.querySelectorAll('.nilai-input');
                let lowCount = 0;
                const lowList = [];
                inputs.forEach(input => {
                    const val = parseInt(input.value) || 0;
                    if (val > 0 && val < 70) {
                        input.classList.add('nilai-rendah');
                        lowCount++;
const fullName = input.dataset.nama || 'Siswa - Mapel';
                        const kelas = input.closest('tr').querySelector('td:nth-child(4)')?.textContent.trim() || 'Unknown Kelas';
lowList.push(`${fullName} (${kelas}): ${val}`);
                    } else {
                        input.classList.remove('nilai-rendah');
                    }
                });

                const infoDiv = document.getElementById('lowGradeInfo');
                const listDiv = document.getElementById('lowGradeList');
                const kpiLowEl = document.getElementById('kpiLowGradeCount');
                if (kpiLowEl) kpiLowEl.textContent = lowCount.toLocaleString('id-ID');
                if (infoDiv && listDiv) {
                    if (lowCount > 0) {
                        listDiv.innerHTML = lowList.slice(0,12).join('<br>') + (lowList.length > 12 ? '<br><em>... dan ' + (lowList.length - 12) + ' nilai lainnya</em>' : '');
                        infoDiv.style.display = 'block';
                    } else {
                        infoDiv.style.display = 'none';
                    }
                }
            }

            let currentBobotReg = <?= json_encode($bobot['bobot_reguler']) ?>;
            let currentBobotUs = <?= json_encode($bobot['bobot_us']) ?>;
            const csrfLegerInline = <?= json_encode($csrf_leger_inline) ?>;
            let legerToastTimer = null;

            function showLegerToast(text, isError) {
                const el = document.getElementById('legerInlineToast');
                if (!el) return;
                el.textContent = text;
                el.style.background = isError ? '#fee2e2' : '#dcfce7';
                el.style.color = isError ? '#991b1b' : '#065f46';
                el.style.border = isError ? '1px solid #fca5a5' : '1px solid #86efac';
                el.style.display = 'block';
                clearTimeout(legerToastTimer);
                legerToastTimer = setTimeout(() => { el.style.display = 'none'; }, 2400);
            }

            function updateTimeline(input) {
                const rawVal = input.value.trim().replace(',', '.');
                const nilai = rawVal === '' ? 0 : parseFloat(rawVal);
                if (isNaN(nilai) || nilai < 0 || nilai > 100) {
                    alert('Nilai harus angka 0 - 100');
                    input.value = '';
                    recalcAkhir(input.closest('tr'));
                    highlightLowGrades();
                    return;
                }

                input.style.backgroundColor = '#fef9c3';

                // AJAX JSON save - cepat tanpa reload halaman!
                const formData = new FormData();
                formData.append('update_nilai', '1');
                formData.append('is_ajax', '1');
                formData.append('csrf_token', csrfLegerInline);
                formData.append('id_siswa', input.dataset.idSiswa);
                formData.append('id_pelajaran', input.dataset.idMapel);
                formData.append('nilai', nilai);
                formData.append('tahun_pelajaran', <?= json_encode($filter_tahun) ?>);

                let labelSlot = 'US';
                if (input.dataset.semester) {
                    formData.append('semester', input.dataset.semester);
                    labelSlot = 'Sem ' + input.dataset.semester;
                } else {
                    formData.append('semester', '7'); // US
                    formData.append('type', 'us');
                }

                fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(res => {
                    if (res && res.status === 'success') {
                        input.value = nilai > 0 ? String(nilai) : '';
                        input.classList.toggle('has-val', nilai > 0);
                        input.style.backgroundColor = '#d4edda';
                        recalcAkhir(input.closest('tr'));
                        highlightLowGrades();
                        showLegerToast('Tersimpan: ' + (input.dataset.nama || 'Nilai') + ' (' + labelSlot + ' = ' + (nilai > 0 ? nilai : '-') + ')', false);
                        setTimeout(() => { input.style.backgroundColor = ''; }, 700);
                    } else {
                        input.style.backgroundColor = '#fee2e2';
                        showLegerToast((res && res.message) ? res.message : 'Gagal menyimpan nilai.', true);
                        setTimeout(() => { input.style.backgroundColor = ''; }, 1500);
                    }
                })
                .catch(err => {
                    input.style.backgroundColor = '#fee2e2';
                    showLegerToast('Gagal menyimpan nilai: ' + err, true);
                    input.focus();
                });
            }

            function recalcAkhir(row) {
                const akhirCells = row.querySelectorAll('.akhir-cell');
                let totalRata = 0;
                let countRata = 0;

                akhirCells.forEach((akhir) => {
                    const mapelId = akhir.getAttribute('data-mapel');
                    const allInputs = row.querySelectorAll('input');
                    
                    const semVals = [];
                    let usVal = 0;
                    
                    allInputs.forEach(input => {
                        if (input.dataset.idMapel === mapelId) {
                            const val = parseFloat(input.value) || 0;
                            if (input.classList.contains('us-input')) {
                                usVal = val;
                            } else if (val > 0) {
                                semVals.push(val);
                            }
                        }
                    });
                    
                    const rataReg = semVals.length > 0 ? semVals.reduce((a,b)=>a+b,0) / semVals.length : 0;
                    const akhirVal = rataReg > 0 && usVal > 0 ? Math.round(rataReg * currentBobotReg + usVal * currentBobotUs) : (rataReg > 0 ? Math.round(rataReg) : '-');
                    akhir.textContent = akhirVal;
                    
                    totalRata += rataReg;
                    if (rataReg > 0) countRata++;
                });

                const totalCell = row.querySelector('.bg-info');
                totalCell.textContent = countRata > 0 ? Math.round(totalRata / countRata) : '-';
            }

            // Bobot change recalc
            document.getElementById('bobotForm').addEventListener('input', (e) => {
                if (e.target.id === 'bobot_reguler') currentBobotReg = parseFloat(e.target.value);
                if (e.target.id === 'bobot_us') currentBobotUs = parseFloat(e.target.value);
                document.getElementById('bobotTotal').textContent = ((currentBobotReg + currentBobotUs) * 100).toFixed(0) + '%';
                
                // Recalc all akhir
                document.querySelectorAll('.student-row').forEach(row => recalcAkhir(row));
            });

            // Init recalc on load
            document.addEventListener('DOMContentLoaded', () => {
                document.querySelectorAll('.student-row').forEach(row => recalcAkhir(row));
                highlightLowGrades(); // Initial highlight
            });

            // Input change
            document.addEventListener('change', highlightLowGrades);

       
        </script>

        <!-- Low Grade Info -->
        <div id="lowGradeInfo" class="card mt-3 p-3" style="display: none;">
            <h6><i class="fas fa-exclamation-triangle text-warning"></i> ⚠️ Nilai Rendah (<70)</h6>
            <div id="lowGradeList"></div>
        </div>

        <!-- Bulk Reset Modal -->
        <div class="modal fade" id="bulkResetModal" tabindex="-1" aria-labelledby="bulkResetLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="bulkResetLabel">
                            <i class="fas fa-broom"></i> Reset Nilai Bulk
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form method="POST" id="bulkResetForm">
                        <div class="modal-body">
                            <div class="alert alert-warning" role="alert">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>Peringatan!</strong> Reset nilai tidak bisa dibatalkan. Pastikan Anda yakin sebelum melanjutkan.
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Tahun Pelajaran <span class="text-danger">*</span></label>
                                <select name="reset_tahun" class="form-select" required>
                                    <option value="">-- Pilih Tahun --</option>
                                    <?php foreach ($tahun_pelajaran_options as $tahun): ?>
                                    <option value="<?= $tahun ?>" <?= $filter_tahun == $tahun ? 'selected' : '' ?>><?= $tahun ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Kelas</label>
                                <select name="reset_kelas" class="form-select">
                                    <option value="0">-- Semua Kelas --</option>
                                    <?php 
                                    $kelas_reset = $conn->query("SELECT * FROM tb_kelas WHERE UPPER(nama_kelas) LIKE 'X%' ORDER BY nama_kelas");
                                    while($k = $kelas_reset->fetch_assoc()): 
                                    ?>
                                    <option value="<?= $k['id_kelas'] ?>"><?= htmlspecialchars($k['nama_kelas']) ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Mata Pelajaran</label>
                                <select name="reset_mapel" class="form-select">
                                    <option value="0">-- Semua Mapel --</option>
                                    <?php 
                                    $mapel_reset = $conn->query("SELECT * FROM mapel ORDER BY nama_mapel");
                                    while($m = $mapel_reset->fetch_assoc()): 
                                    ?>
                                    <option value="<?= $m['id_mapel'] ?>"><?= htmlspecialchars($m['nama_mapel']) ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Semester</label>
                                <select name="reset_semester" class="form-select">
                                    <option value="0">-- Semua Semester --</option>
                                    <?php for($i=1; $i<=6; $i++): ?>
                                    <option value="<?= $i ?>">Semester <?= $i ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Jenis Nilai <span class="text-danger">*</span></label>
                                <select name="reset_jenis" class="form-select" required>
                                    <option value="all">Semua (Reguler + US)</option>
                                    <option value="reguler">Nilai Reguler (Sem 1-6)</option>
                                    <option value="us">Nilai US (Ujian Sekolah)</option>
                                </select>
                            </div>
                            
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="confirmReset" required>
                                <label class="form-check-label" for="confirmReset">
                                    Saya memahami bahwa data nilai akan dihapus secara permanen
                                </label>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                <i class="fas fa-times"></i> Batal
                            </button>
                            <button type="submit" name="bulk_reset_nilai" value="1" class="btn btn-danger" id="confirmResetBtn">
                                <i class="fas fa-broom"></i> Lanjutkan Reset
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </body>
</html>
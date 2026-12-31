<?php
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/../includes/siswa_status_helper.php';

// Tambahkan fitur lihat semua data nilai yang sudah tersimpan
if (isset($_GET['lihat_data'])) {
    // Pastikan hanya guru yang bisa melihat
    if (isset($_SESSION['level']) && in_array($_SESSION['level'], ['guru', 'walas'])) {
        echo "<!DOCTYPE html>
        <html>
        <head>
            <title>Data Nilai Harian Tersimpan</title>
            <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css' rel='stylesheet'>
        </head>
        <body class='container py-4'>
            <h2>📊 Semua Data Nilai Harian yang Sudah Tersimpan</h2>
            <a href='input_nilai_harian.php' class='btn btn-primary mb-3'>Kembali ke Input Nilai</a>";

        // Query untuk mengambil semua data dengan detail siswa dan mapel
        $sql = "SELECT n.*, s.nama_siswa, m.nama_mapel, k.nama_kelas
                FROM nilai_harian n
                LEFT JOIN tb_siswa s ON n.id_siswa = s.id_siswa
                LEFT JOIN tb_mapel m ON n.id_mapel = m.id_mapel
                LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
                ORDER BY n.tanggal DESC, k.nama_kelas, s.nama_siswa";
        
        $result = $conn->query($sql);
        
        if ($result && $result->num_rows > 0) {
            echo "<div class='table-responsive'>
                    <table class='table table-striped table-bordered'>
                        <thead class='table-dark'>
                            <tr>
                                <th>Tanggal</th>
                                <th>Kelas</th>
                                <th>Nama Siswa</th>
                                <th>Mata Pelajaran</th>
                                <th>Jenis Nilai</th>
                                <th>Nilai</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>";
            while($row = $result->fetch_assoc()) {
                $warna_jenis = $row['jenis_nilai'] == 'Ulangan' ? 'bg-warning' : ($row['jenis_nilai'] == 'Tugas' ? 'bg-info' : 'bg-success');
                echo "<tr>
                    <td>".$row['tanggal']."</td>
                    <td>".$row['nama_kelas']."</td>
                    <td>".$row['nama_siswa']."</td>
                    <td>".$row['nama_mapel']."</td>
                    <td><span class='badge ".$warna_jenis."'>".$row['jenis_nilai']."</span></td>
                    <td><strong>".$row['nilai']."</strong></td>
                    <td>".$row['keterangan']."</td>
                </tr>";
            }
            echo "</tbody></table></div>";
            echo "<p class='mt-3 alert alert-info'>Total data tersimpan: <strong>".$result->num_rows."</strong> record</p>";
        } else {
            echo "<div class='alert alert-warning'>
                    <h4>Belum ada data nilai harian yang tersimpan di database!</h4>
                    <p>Anda bisa mulai menginput nilai melalui halaman input_nilai_harian.php</p>
                  </div>";
        }
        echo "</body></html>";
        exit;
    }
}

// Include app config if it exists
if (file_exists('../config/app_config.php')) { include '../config/app_config.php'; }

// Autentikasi (sama persis dengan absen_harian_guru.php)
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'])) {
    header("Location: ../login.php");
    exit;
}

$currentPage = basename($_SERVER['SCRIPT_NAME']);
$id_guru = $_SESSION['id_guru'] ?? null;

// Fallback id_guru (sama persis dengan absen_harian_guru.php)
if (empty($id_guru)) {
    error_log("WARNING: Session id_guru is empty for user: " . htmlspecialchars($_SESSION['username'] ?? 'unknown'));
    
    // Fallback: Try to find id_guru from tb_user by id_user
    if (!empty($_SESSION['id_user'])) {
        $stmt_fallback = $conn->prepare("SELECT id_guru FROM tb_user WHERE id_user = ? LIMIT 1");
        $stmt_fallback->bind_param("i", $_SESSION['id_user']);
        $stmt_fallback->execute();
        $result_fallback = $stmt_fallback->get_result();
        if ($result_fallback && $row_fallback = $result_fallback->fetch_assoc()) {
            $id_guru = $row_fallback['id_guru'];
            error_log("FALLBACK: Found id_guru = " . $id_guru . " for id_user = " . $_SESSION['id_user']);
        }
        $stmt_fallback->close();
    }

    // If still empty, try to find guru by username/NIP
    if (empty($id_guru) && !empty($_SESSION['username'])) {
        $username = $_SESSION['username'];
        $stmt_fallback2 = $conn->prepare("SELECT id_guru FROM guru WHERE nama_guru = ? OR nip = ? LIMIT 1");
        $stmt_fallback2->bind_param("ss", $username, $username);
        $stmt_fallback2->execute();
        $result_fallback2 = $stmt_fallback2->get_result();
        if ($result_fallback2 && $row_fallback2 = $result_fallback2->fetch_assoc()) {
            $id_guru = $row_fallback2['id_guru'];
            error_log("FALLBACK-2: Found id_guru = " . $id_guru . " by matching username/NIP in guru table");
        }
        $stmt_fallback2->close();
    }
}

// Store debug info
$debug_info = [
    'session_id_guru' => $_SESSION['id_guru'] ?? 'NULL',
    'session_id_user' => $_SESSION['id_user'] ?? 'NULL',
    'session_username' => $_SESSION['username'] ?? 'NULL',
    'resolved_id_guru' => $id_guru ?? 'NULL'
];
error_log("DEBUG: " . json_encode($debug_info));

$message = '';
$message_type = 'info';

// DEFINISIKAN SEMUA FILTER DAHULU, SEBELUM LOGIKA POST!
// Ambil data untuk filter (dari POST jika submit, dari GET jika filter)
$filter_kelas = isset($_POST['filter_kelas']) ? intval($_POST['filter_kelas']) : (isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0);
$filter_mapel = isset($_POST['filter_mapel']) ? intval($_POST['filter_mapel']) : (isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0);

// Ambil daftar kelas yang diampu guru dari guru_mapel_kelas (admin melihat semua kelas)
$kelas_list = [];
$allowed_kelas_ids = [];
if (($_SESSION['level'] ?? '') === 'admin') {
    $res_k = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
    if ($res_k) {
        while ($rk = $res_k->fetch_assoc()) {
            $kelas_list[] = $rk;
            $allowed_kelas_ids[(int)$rk['id_kelas']] = true;
        }
    }
} elseif (!empty($id_guru)) {
    $stmt_k = $conn->prepare("
        SELECT DISTINCT k.id_kelas, k.nama_kelas
        FROM guru_mapel_kelas gm
        JOIN tb_kelas k ON gm.id_kelas = k.id_kelas
        WHERE gm.id_guru = ?
        ORDER BY k.nama_kelas ASC
    ");
    if ($stmt_k) {
        $stmt_k->bind_param("i", $id_guru);
        if ($stmt_k->execute()) {
            $res_k = $stmt_k->get_result();
            while ($rk = $res_k->fetch_assoc()) {
                $kelas_list[] = $rk;
                $allowed_kelas_ids[(int)$rk['id_kelas']] = true;
            }
        }
        $stmt_k->close();
    }
}
if ($filter_kelas > 0 && !isset($allowed_kelas_ids[$filter_kelas])) {
    $filter_kelas = 0;
}
$filter_tanggal = isset($_POST['tanggal']) ? $_POST['tanggal'] : (isset($_GET['filter_tanggal']) ? $_GET['filter_tanggal'] : date('Y-m-d'));
$filter_semester = isset($_POST['semester']) ? intval($_POST['semester']) : (isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1);
if (!in_array($filter_semester, [1, 2], true)) {
    $filter_semester = 1;
}

// Generate nilai rapor dari seluruh nilai harian guru pada kelas, mapel, dan semester terpilih.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_nilai_legger'])) {
    $generate_kelas = isset($_POST['filter_kelas']) ? (int) $_POST['filter_kelas'] : 0;
    $generate_mapel = isset($_POST['filter_mapel']) ? (int) $_POST['filter_mapel'] : 0;
    $generate_semester = isset($_POST['semester']) ? (int) $_POST['semester'] : 0;

    if ($id_guru <= 0 || $generate_kelas <= 0 || $generate_mapel <= 0 || !in_array($generate_semester, [1, 2], true)) {
        $message = "Pilih kelas, mata pelajaran, dan semester yang valid sebelum generate nilai.";
        $message_type = 'danger';
    } else {
        $mapel_stmt = $conn->prepare("SELECT 1 FROM guru_mapel WHERE id_guru = ? AND id_mapel = ? LIMIT 1");
        if (!$mapel_stmt) {
            $message = "Gagal memeriksa hak mengajar mata pelajaran: " . $conn->error;
            $message_type = 'danger';
        } else {
            $mapel_stmt->bind_param("ii", $id_guru, $generate_mapel);
            if (!$mapel_stmt->execute()) {
                $message = "Gagal memeriksa hak mengajar mata pelajaran: " . $mapel_stmt->error;
                $message_type = 'danger';
            } else {
                $mapel_stmt->store_result();
                if ($mapel_stmt->num_rows === 0) {
                    $message = "Mata pelajaran tersebut bukan mata pelajaran yang Anda ampu.";
                    $message_type = 'danger';
                }
            }
            $mapel_stmt->close();
        }

        if ($message === '') {
            $kelas_stmt = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ? LIMIT 1");
            if (!$kelas_stmt) {
                $message = "Gagal memeriksa kelas: " . $conn->error;
                $message_type = 'danger';
            } else {
                $kelas_stmt->bind_param("i", $generate_kelas);
                if (!$kelas_stmt->execute()) {
                    $message = "Gagal memeriksa kelas: " . $kelas_stmt->error;
                    $message_type = 'danger';
                } else {
                    $kelas_row = $kelas_stmt->get_result()->fetch_assoc();
                    if (!$kelas_row) {
                        $message = "Kelas yang dipilih tidak ditemukan.";
                        $message_type = 'danger';
                    }
                }
                $kelas_stmt->close();
            }
        }

        if ($message === '') {
            $tahun_result = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
            if (!$tahun_result) {
                $message = "Gagal mengambil tahun pelajaran aktif: " . $conn->error;
                $message_type = 'danger';
            } else {
                $tahun_row = $tahun_result->fetch_assoc();
                $tahun_pelajaran = $tahun_row['tahun_ajaran'] ?? '';
                if ($tahun_pelajaran === '') {
                    $tahun_awal_default = (int) date('Y') - ((int) date('n') < 7 ? 1 : 0);
                    $tahun_pelajaran = $tahun_awal_default . '/' . ($tahun_awal_default + 1);
                }

                if (!preg_match('/^(\d{4})\/\d{4}$/', $tahun_pelajaran, $tahun_parts)) {
                    $message = "Tahun pelajaran aktif tidak valid: " . $tahun_pelajaran;
                    $message_type = 'danger';
                } else {
                    $tahun_awal = (int) $tahun_parts[1];
                    $tanggal_mulai = $generate_semester === 1
                        ? sprintf('%04d-07-01', $tahun_awal)
                        : sprintf('%04d-01-01', $tahun_awal + 1);
                    $tanggal_selesai = $generate_semester === 1
                        ? sprintf('%04d-12-31', $tahun_awal)
                        : sprintf('%04d-06-30', $tahun_awal + 1);

                    if (!preg_match('/^(XII|XI|X)(?:[-\s]|$)/i', $kelas_row['nama_kelas'], $tingkat_match)) {
                        $message = "Tingkat kelas tidak dikenali untuk menentukan semester rapor.";
                        $message_type = 'danger';
                    } else {
                        $tingkat = strtoupper($tingkat_match[1]);
                        $semester_offset = $tingkat === 'XI' ? 2 : ($tingkat === 'XII' ? 4 : 0);
                        $semester_rapor = $generate_semester + $semester_offset;

                        $avg_stmt = null;
                        $upsert_stmt = null;
                        $transaction_started = false;
                        try {
                            $avg_stmt = $conn->prepare("
                                SELECT nilai_per_tanggal.id_siswa,
                                       ROUND(AVG(nilai_per_tanggal.rata_rata_harian), 2) AS nilai_rata_rata
                                FROM (
                                    SELECT nh.id_siswa, nh.tanggal, AVG(nh.nilai) AS rata_rata_harian
                                    FROM nilai_harian nh
                                    JOIN tb_siswa s ON s.id_siswa = nh.id_siswa
                                    WHERE nh.id_guru = ?
                                      AND nh.id_mapel = ?
                                      AND s.id_kelas = ?
                                      AND nh.tanggal BETWEEN ? AND ?
                                      AND nh.nilai IS NOT NULL
                                    GROUP BY nh.id_siswa, nh.tanggal
                                ) AS nilai_per_tanggal
                                GROUP BY nilai_per_tanggal.id_siswa
                            ");
                            if (!$avg_stmt) {
                                throw new Exception("Gagal menyiapkan perhitungan nilai: " . $conn->error);
                            }
                            $avg_stmt->bind_param(
                                "iiiss",
                                $id_guru,
                                $generate_mapel,
                                $generate_kelas,
                                $tanggal_mulai,
                                $tanggal_selesai
                            );
                            if (!$avg_stmt->execute()) {
                                throw new Exception("Gagal menghitung nilai harian: " . $avg_stmt->error);
                            }

                            $avg_result = $avg_stmt->get_result();

                            // Deteksi apakah mapel ini diampu tim (> 1 guru) pada kelas terpilih
                            $team_guru_ids = [];
                            if ($stTmH = @$conn->prepare("SELECT DISTINCT id_guru FROM guru_mapel_kelas WHERE id_kelas = ? AND id_mapel = ?")) {
                                $stTmH->bind_param("ii", $generate_kelas, $generate_mapel);
                                if ($stTmH->execute()) {
                                    $resTmH = $stTmH->get_result();
                                    while ($rTmH = $resTmH->fetch_assoc()) {
                                        $team_guru_ids[] = (int)$rTmH['id_guru'];
                                    }
                                }
                                $stTmH->close();
                            }
                            $is_team_generate = (count($team_guru_ids) > 1);
                            $upsert_team_stmt = null;
                            $avg_team_stmt = null;
                            if ($is_team_generate) {
                                $upsert_team_stmt = $conn->prepare("
                                    INSERT INTO tb_nilai_guru_mapel (id_guru, id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai)
                                    VALUES (?, ?, ?, ?, ?, ?)
                                    ON DUPLICATE KEY UPDATE nilai = VALUES(nilai), updated_at = CURRENT_TIMESTAMP
                                ");
                                $teamInSql = implode(',', $team_guru_ids);
                                $avg_team_stmt = $conn->prepare("
                                    SELECT AVG(nilai) AS avg_nilai
                                    FROM tb_nilai_guru_mapel
                                    WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ? AND id_guru IN ({$teamInSql})
                                ");
                            }

                            $upsert_stmt = $conn->prepare("
                                INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai)
                                VALUES (?, ?, ?, ?, ?)
                                ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)
                            ");
                            if (!$upsert_stmt) {
                                throw new Exception("Gagal menyiapkan penyimpanan leger: " . $conn->error);
                            }

                            $conn->begin_transaction();
                            $transaction_started = true;
                            $sukses = 0;
                            while ($avg_row = $avg_result->fetch_assoc()) {
                                $id_siswa_generate = (int) $avg_row['id_siswa'];
                                $nilai_generate = (float) $avg_row['nilai_rata_rata'];
                                if ($is_team_generate && $upsert_team_stmt && $avg_team_stmt) {
                                    $nilai_guru_int = (int) round($nilai_generate);
                                    $upsert_team_stmt->bind_param("iiiisi", $id_guru, $id_siswa_generate, $generate_mapel, $semester_rapor, $tahun_pelajaran, $nilai_guru_int);
                                    if (!$upsert_team_stmt->execute()) {
                                        throw new Exception("Gagal menyimpan nilai guru tim: " . $upsert_team_stmt->error);
                                    }
                                    $avg_team_stmt->bind_param("iiis", $id_siswa_generate, $generate_mapel, $semester_rapor, $tahun_pelajaran);
                                    if ($avg_team_stmt->execute() && ($rAvgTm = $avg_team_stmt->get_result()->fetch_assoc()) && $rAvgTm['avg_nilai'] !== null) {
                                        $nilai_generate = round((float) $rAvgTm['avg_nilai'], 2);
                                    }
                                }
                                $upsert_stmt->bind_param(
                                    "iiisd",
                                    $id_siswa_generate,
                                    $generate_mapel,
                                    $semester_rapor,
                                    $tahun_pelajaran,
                                    $nilai_generate
                                );
                                if (!$upsert_stmt->execute()) {
                                    throw new Exception("Gagal menyimpan nilai leger: " . $upsert_stmt->error);
                                }
                                $sukses++;
                            }
                            if ($upsert_team_stmt) {
                                $upsert_team_stmt->close();
                            }
                            if ($avg_team_stmt) {
                                $avg_team_stmt->close();
                            }
                            if (!$conn->commit()) {
                                throw new Exception("Gagal menyelesaikan penyimpanan nilai leger: " . $conn->error);
                            }
                            $transaction_started = false;
                            $message = $sukses > 0
                                ? "Berhasil generate nilai rapor $sukses siswa pada semester $semester_rapor tahun pelajaran $tahun_pelajaran."
                                : "Tidak ada nilai harian pada rentang semester yang dipilih untuk kelas dan mata pelajaran ini.";
                            $message_type = $sukses > 0 ? 'success' : 'warning';
                            $upsert_stmt->close();
                            $upsert_stmt = null;
                            $avg_stmt->close();
                            $avg_stmt = null;
                        } catch (Exception $e) {
                            if ($transaction_started) {
                                $conn->rollback();
                            }
                            if ($upsert_stmt) {
                                $upsert_stmt->close();
                            }
                            if ($avg_stmt) {
                                $avg_stmt->close();
                            }
                            $message = $e->getMessage();
                            $message_type = 'danger';
                            error_log("Generate nilai harian ke leger gagal: " . $e->getMessage());
                        }
                    }
                }
            }
        }
    }
}

// Handle POST submission untuk menyimpan nilai
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_nilai'])) {
            // Debug: Tampilkan semua data POST
            $debug_post = "<pre>POST Data: " . print_r($_POST, true) . "</pre>";
            error_log($debug_post);
            
            $id_mapel = $filter_mapel; // Sudah didefinisikan di atas!
            $tanggal = $filter_tanggal;
            // Jenis nilai yang akan disimpan
            $jenis_nilai_list = ['Ulangan' => 'nilai_harian', 'Tugas' => 'nilai_tugas', 'Praktik' => 'nilai_praktek'];
            $keterangan_data = $_POST['keterangan'] ?? [];

            if (empty($filter_kelas) || empty($id_mapel) || empty($tanggal)) {
                $message = "Filter Kelas, Mapel, dan Tanggal harus diisi.";
                $message_type = 'danger';
            } else {
                $conn->begin_transaction();
                try {
                    // Cek eksisting berdasarkan (id_siswa, id_mapel, tanggal, jenis_nilai) agar perubahan keterangan tidak membuat baris duplikat
                    $stmt_find = $conn->prepare("
                        SELECT id_nilai FROM nilai_harian
                        WHERE id_siswa = ? AND id_mapel = ? AND tanggal = ? AND jenis_nilai = ?
                        ORDER BY id_nilai DESC
                        LIMIT 1
                    ");
                    $stmt_upd = $conn->prepare("
                        UPDATE nilai_harian
                        SET keterangan = ?, nilai = ?, id_guru = ?
                        WHERE id_nilai = ?
                    ");
                    $stmt_ins = $conn->prepare("
                        INSERT INTO nilai_harian (id_siswa, id_mapel, id_guru, tanggal, jenis_nilai, keterangan, nilai)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");

                    if ($stmt_find === false || $stmt_upd === false || $stmt_ins === false) {
                        throw new Exception("Prepare statement gagal: " . $conn->error);
                    }

                    $saved_count = 0;
                    // Loop untuk setiap jenis nilai
                    foreach ($jenis_nilai_list as $jenis_nilai => $input_name) {
                        $nilai_data = $_POST[$input_name] ?? [];
                        
                        foreach ($nilai_data as $id_siswa => $nilai) {
                            $id_siswa = intval($id_siswa);
                            $keterangan = trim($keterangan_data[$id_siswa] ?? '');
                            // Hanya simpan jika nilai diisi ("0" valid; string kosong/null tidak disimpan agar tidak membuat baris nilai NULL)
                            $raw_nilai = is_string($nilai) ? trim($nilai) : $nilai;
                            if ($raw_nilai === '' || $raw_nilai === null) {
                                continue;
                            }
                            $norm_nilai = str_replace(',', '.', (string)$raw_nilai);
                            if (!is_numeric($norm_nilai)) {
                                continue;
                            }
                            $nilai_to_save = floatval($norm_nilai);
                            if ($nilai_to_save < 0 || $nilai_to_save > 100) {
                                error_log("Nilai invalid: $nilai_to_save");
                                continue;
                            }

                            $stmt_find->bind_param("iiss", $id_siswa, $id_mapel, $tanggal, $jenis_nilai);
                            if (!$stmt_find->execute()) {
                                throw new Exception("Gagal memeriksa nilai harian: " . $stmt_find->error);
                            }
                            $res_find = $stmt_find->get_result();
                            if ($row_find = $res_find->fetch_assoc()) {
                                $existing_id_nilai = (int)$row_find['id_nilai'];
                                $stmt_upd->bind_param("sdii", $keterangan, $nilai_to_save, $id_guru, $existing_id_nilai);
                                if (!$stmt_upd->execute()) {
                                    throw new Exception("Gagal memperbarui nilai: " . $stmt_upd->error);
                                }
                            } else {
                                $stmt_ins->bind_param("iiisssd", $id_siswa, $id_mapel, $id_guru, $tanggal, $jenis_nilai, $keterangan, $nilai_to_save);
                                if (!$stmt_ins->execute()) {
                                    throw new Exception("Gagal menyimpan nilai: " . $stmt_ins->error);
                                }
                            }
                            $saved_count++;
                        }
                    }
                    $stmt_find->close();
                    $stmt_upd->close();
                    $stmt_ins->close();
                    if ($saved_count === 0) {
                        $conn->rollback();
                        $message = "Tidak ada nilai valid yang berhasil disimpan. Periksa nilai yang diisi (0-100).";
                        $message_type = 'warning';
                    } else {
                        // === SINKRONISASI NILAI HARIAN KE TB_LEGER_NILAI (NILAI SEMENTARA) ===
                        $kelas_stmt = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
                        $kelas_stmt->bind_param("i", $filter_kelas);
                        $kelas_stmt->execute();
                        $kelas_data = $kelas_stmt->get_result()->fetch_assoc();
                        $kelas_stmt->close();

                        if (!$kelas_data || !preg_match('/^(XII|XI|X)(?:[-\s]|$)/i', trim($kelas_data['nama_kelas']), $matches)) {
                            throw new Exception("Tingkat kelas tidak dikenali untuk sinkronisasi nilai leger.");
                        }
                        $tingkat = strtoupper($matches[1]);
                        $semester_aktual = $filter_semester;
                        if ($tingkat === 'XI') {
                            $semester_aktual += 2;
                        } elseif ($tingkat === 'XII') {
                            $semester_aktual += 4;
                        }

                        // Ambil tahun pelajaran yang aktif
                        $tahun_result = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran ORDER BY is_active DESC, tahun_ajaran DESC LIMIT 1");
                        $tahun_data = $tahun_result ? $tahun_result->fetch_assoc() : null;
                        $tahun_pelajaran = $tahun_data['tahun_ajaran'] ?? '';
                        if ($tahun_pelajaran === '') {
                            $tahun_awal_default = intval(date('Y')) - (intval(date('n')) < 7 ? 1 : 0);
                            $tahun_pelajaran = $tahun_awal_default . '/' . ($tahun_awal_default + 1);
                        }
                        if (!preg_match('/^(\d{4})\/(\d{4})$/', $tahun_pelajaran, $tahun_parts)) {
                            throw new Exception("Tahun pelajaran aktif tidak valid untuk sinkronisasi nilai leger.");
                        }
                        $tahun_awal = intval($tahun_parts[1]);
                        $tanggal_mulai = $filter_semester === 1
                            ? sprintf('%04d-07-01', $tahun_awal)
                            : sprintf('%04d-01-01', $tahun_awal + 1);
                        $tanggal_selesai = $filter_semester === 1
                            ? sprintf('%04d-12-31', $tahun_awal)
                            : sprintf('%04d-06-30', $tahun_awal + 1);

                        // Deteksi apakah mapel ini diampu tim (> 1 guru) pada kelas ini
                        $team_guru_ids_sync = [];
                        if ($stTmS = @$conn->prepare("SELECT DISTINCT id_guru FROM guru_mapel_kelas WHERE id_kelas = ? AND id_mapel = ?")) {
                            $stTmS->bind_param("ii", $filter_kelas, $id_mapel);
                            if ($stTmS->execute()) {
                                $resTmS = $stTmS->get_result();
                                while ($rTmS = $resTmS->fetch_assoc()) {
                                    $team_guru_ids_sync[] = (int)$rTmS['id_guru'];
                                }
                            }
                            $stTmS->close();
                        }
                        $is_team_sync = (count($team_guru_ids_sync) > 1);
                        $upsert_team_sync = null;
                        $avg_team_sync = null;
                        if ($is_team_sync) {
                            $upsert_team_sync = $conn->prepare("
                                INSERT INTO tb_nilai_guru_mapel (id_guru, id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai)
                                VALUES (?, ?, ?, ?, ?, ?)
                                ON DUPLICATE KEY UPDATE nilai = VALUES(nilai), updated_at = CURRENT_TIMESTAMP
                            ");
                            $teamInSyncSql = implode(',', $team_guru_ids_sync);
                            $avg_team_sync = $conn->prepare("
                                SELECT AVG(nilai) AS avg_nilai
                                FROM tb_nilai_guru_mapel
                                WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ? AND id_guru IN ({$teamInSyncSql})
                            ");
                        }

                        $upsert_leger = $conn->prepare("
                            INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai)
                            VALUES (?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)
                        ");
                        if (!$upsert_leger) {
                            throw new Exception("Gagal menyiapkan penyimpanan nilai leger: " . $conn->error);
                        }

                        $avg_query = $conn->prepare("
                            SELECT AVG(nilai_per_tanggal.rata_rata) AS rata_rata
                            FROM (
                                SELECT AVG(nilai) AS rata_rata
                                FROM nilai_harian
                                WHERE id_siswa = ? AND id_mapel = ? AND id_guru = ?
                                    AND jenis_nilai IN ('Ulangan', 'Tugas', 'Praktik')
                                    AND tanggal BETWEEN ? AND ?
                                    AND nilai IS NOT NULL
                                GROUP BY tanggal
                            ) AS nilai_per_tanggal
                        ");

                        // Ambil semua siswa di kelas tersebut untuk update nilai rata-rata
                        $siswa_kelas_query = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE id_kelas = ?");
                        $siswa_kelas_query->bind_param("i", $filter_kelas);
                        $siswa_kelas_query->execute();
                        $siswa_kelas_result = $siswa_kelas_query->get_result();
                        
                        while ($siswa = $siswa_kelas_result->fetch_assoc()) {
                            $id_siswa = (int)$siswa['id_siswa'];
                            $avg_query->bind_param("iiiss", $id_siswa, $id_mapel, $id_guru, $tanggal_mulai, $tanggal_selesai);
                            $avg_query->execute();
                            $avg_result = $avg_query->get_result();
                            $avg_data = $avg_result->fetch_assoc();
                            $rata_rata = $avg_data['rata_rata'];

                            if ($rata_rata !== null) {
                                $nilai_leger_final = round((float)$rata_rata, 2);
                                if ($is_team_sync && $upsert_team_sync && $avg_team_sync) {
                                    $nilai_guru_int = (int)round($nilai_leger_final);
                                    $upsert_team_sync->bind_param("iiiisi", $id_guru, $id_siswa, $id_mapel, $semester_aktual, $tahun_pelajaran, $nilai_guru_int);
                                    if (!$upsert_team_sync->execute()) {
                                        throw new Exception("Gagal memperbarui nilai tim pengampu: " . $upsert_team_sync->error);
                                    }
                                    $avg_team_sync->bind_param("iiis", $id_siswa, $id_mapel, $semester_aktual, $tahun_pelajaran);
                                    if ($avg_team_sync->execute() && ($rAvgTmS = $avg_team_sync->get_result()->fetch_assoc()) && $rAvgTmS['avg_nilai'] !== null) {
                                        $nilai_leger_final = round((float)$rAvgTmS['avg_nilai'], 2);
                                    }
                                }
                                $upsert_leger->bind_param("iiisd", $id_siswa, $id_mapel, $semester_aktual, $tahun_pelajaran, $nilai_leger_final);
                                if (!$upsert_leger->execute()) {
                                    throw new Exception("Gagal menyimpan nilai leger: " . $upsert_leger->error);
                                }
                            }
                        }
                        $avg_query->close();
                        $upsert_leger->close();
                        $siswa_kelas_query->close();
                        if ($upsert_team_sync) $upsert_team_sync->close();
                        if ($avg_team_sync) $avg_team_sync->close();

                        $conn->commit();
                        $message = "{$saved_count} data nilai harian berhasil disimpan. Nilai sementara di leger juga terupdate!";
                        $message_type = 'success';
                    }
        } catch (Exception $e) {
            $conn->rollback();
            $message = "Terjadi kesalahan: " . $e->getMessage();
            $message_type = 'danger';
            error_log("ERROR: " . $e->getMessage());
        }
    }
}

// Semua filter sudah didefinisikan di atas!

// Daftar kelas ($kelas_list) sudah diambil di atas berdasarkan mapping guru_mapel_kelas

// Ambil daftar mapel yang diajar guru (sama persis dengan absen_harian_guru.php)
$mapel_list = [];
$mapel_query = $conn->prepare("SELECT m.id_mapel, m.nama_mapel
    FROM guru_mapel gm
    JOIN mapel m ON gm.id_mapel = m.id_mapel
    WHERE gm.id_guru = ?
    ORDER BY m.nama_mapel");
if ($mapel_query === false) {
    die("Prepare failed (mapel_query): " . htmlspecialchars($conn->error));
}

error_log("DEBUG: id_guru = " . ($id_guru ?? 'NULL') . " | username = " . htmlspecialchars($_SESSION['username'] ?? 'unknown'));

$mapel_query->bind_param("i", $id_guru);
$mapel_query->execute();
$mapel_result = $mapel_query->get_result();

$mapel_list_count = $mapel_result->num_rows;
error_log("DEBUG: Found $mapel_list_count mapel for id_guru = " . ($id_guru ?? 'NULL'));

while ($row = $mapel_result->fetch_assoc()) {
    $mapel_list[] = $row;
    error_log("DEBUG: Mapel = " . htmlspecialchars($row['nama_mapel']));
}
$mapel_query->close();

// Ambil daftar siswa dan nilai yang sudah ada jika filter aktif
$siswa_list = [];
$nilai_siswa = [];
if ($filter_kelas > 0 && $filter_mapel > 0 && !empty($filter_tanggal)) {
    // Ambil daftar siswa
    $stmt_siswa = $conn->prepare("SELECT id_siswa, nama_siswa, nis FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa");
    if ($stmt_siswa === false) {
        die("Prepare failed (stmt_siswa): " . htmlspecialchars($conn->error));
    }
    $stmt_siswa->bind_param("i", $filter_kelas);
    $stmt_siswa->execute();
    $result_siswa = $stmt_siswa->get_result();
    while ($row = $result_siswa->fetch_assoc()) $siswa_list[] = $row;
    $stmt_siswa->close();

    // Ambil SEMUA jenis nilai yang sudah ada untuk tanggal dan mapel ini + pastikan siswa berasal dari kelas yang dipilih
    $stmt_nilai = $conn->prepare("SELECT nh.id_siswa, nh.jenis_nilai, nh.nilai, nh.keterangan FROM nilai_harian nh JOIN tb_siswa s ON nh.id_siswa = s.id_siswa WHERE nh.id_mapel = ? AND nh.tanggal = ? AND nh.jenis_nilai IN ('Ulangan', 'Tugas', 'Praktik') AND s.id_kelas = ?");
    if ($stmt_nilai === false) {
        die("Prepare failed (stmt_nilai): " . htmlspecialchars($conn->error));
    }
    $stmt_nilai->bind_param("isi", $filter_mapel, $filter_tanggal, $filter_kelas);
    $stmt_nilai->execute();
    $result_nilai = $stmt_nilai->get_result();
    
    // Debug: Tampilkan berapa banyak nilai yang ditemukan di database untuk filter ini
    error_log("Jumlah nilai ditemukan untuk filter: " . $result_nilai->num_rows);
    
    while ($row = $result_nilai->fetch_assoc()) {
        if (!isset($nilai_siswa[$row['id_siswa']])) $nilai_siswa[$row['id_siswa']] = [];
        // Tetap masukkan nilai meskipun 0, karena 0 adalah nilai yang valid!
        if ($row['jenis_nilai'] == 'Ulangan') {
            $nilai_siswa[$row['id_siswa']]['nilai_harian'] = $row['nilai'];
        } elseif ($row['jenis_nilai'] == 'Tugas') {
            $nilai_siswa[$row['id_siswa']]['nilai_tugas'] = $row['nilai'];
        } elseif ($row['jenis_nilai'] == 'Praktik') {
            $nilai_siswa[$row['id_siswa']]['nilai_praktek'] = $row['nilai'];
        }
        $nilai_siswa[$row['id_siswa']]['keterangan'] = $row['keterangan'];
    }
    $stmt_nilai->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Input Nilai Harian - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        /* ANDROID APP STYLE */
        body {
            background-color: #f5f5f5;
            padding-top: 56px; /* Fixed app bar height */
            font-family: 'Roboto', -apple-system, system-ui, sans-serif;
        }
        
        /* Fixed App Bar (mirip toolbar Android) */
        .app-bar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 56px;
            background: #165DFF;
            color: white;
            display: flex;
            align-items: center;
            padding: 0 16px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.15);
            z-index: 1000;
        }
        
        .app-bar .menu-btn {
            width: 48px;
            height: 48px;
            border: none;
            background: transparent;
            color: white;
            font-size: 20px;
            margin-right: 8px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            -webkit-tap-highlight-color: transparent;
        }
        
        .app-bar .app-title {
            font-size: 18px;
            font-weight: 500;
            flex-grow: 1;
        }
        
        .app-bar .logout-btn {
            width: 48px;
            height: 48px;
            border: none;
            background: transparent;
            color: white;
            font-size: 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            -webkit-tap-highlight-color: transparent;
        }
        
        /* Main Content Container */
        .main-content {
            padding: 16px;
            max-width: 100%;
        }
        
        /* Filter Card */
        .card-filter {
            background: white;
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 16px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        .form-label {
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 6px;
            color: #333;
        }
        
        .form-control, .form-select {
            height: 48px;
            font-size: 16px;
            border-radius: 8px;
            border: 1px solid #ddd;
            padding: 0 12px;
        }
        
        .btn-primary {
            background: #165DFF;
            border: none;
            height: 48px;
            font-size: 16px;
            font-weight: 500;
            border-radius: 8px;
            width: 100%;
            -webkit-tap-highlight-color: transparent;
        }
        
        /* Siswa Card (ganti dari tabel) */
        .siswa-card {
            background: white;
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        .siswa-header {
            display: flex;
            align-items: center;
            margin-bottom: 12px;
        }
        
        .siswa-avatar {
            width: 48px;
            height: 48px;
            background: #e3f2fd;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            color: #1976d2;
            font-weight: bold;
            margin-right: 12px;
        }
        
        .siswa-info h5 {
            margin: 0;
            font-size: 16px;
            font-weight: 500;
            color: #111;
        }
        
        .siswa-info p {
            margin: 2px 0 0;
            font-size: 14px;
            color: #666;
        }
        
        /* LAYOUT RESPONSIF: CARD UNTUK HP, TABEL UNTUK LAPTOP/PC */
        .siswa-list-mobile {
            display: block;
        }
        .siswa-list-desktop {
            display: none;
        }
        
        @media (min-width: 768px) {
            .siswa-list-mobile {
                display: none; /* Sembunyikan card di layar lebar */
            }
            .siswa-list-desktop,
            .siswa-list-desktop.d-none {
                display: block !important; /* Pastikan tabel penilaian tetap terlihat di layar lebar */
            }
            
            /* Desain tabel yang bagus untuk laptop/PC */
            .table-nilai {
                width: 100%;
                border-collapse: separate;
                border-spacing: 0;
                border-radius: 12px;
                overflow: hidden;
                box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            }
            .table-nilai thead {
                background-color: #165DFF;
                color: white;
            }
            .table-nilai th, .table-nilai td {
                padding: 16px;
                text-align: left;
                border-bottom: 1px solid #f0f0f0;
            }
            .table-nilai tbody tr:hover {
                background-color: #f8faff;
            }
            .table-nilai input {
                height: 40px;
                font-size: 14px;
                border-radius: 6px;
                border: 1px solid #e0e0e0;
                padding: 0 10px;
            }
        }
        
        /* Siswa card tetap untuk HP */
        .siswa-card {
            background: white;
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        .siswa-header {
            display: flex;
            align-items: center;
            margin-bottom: 12px;
        }
        
        .siswa-avatar {
            width: 48px;
            height: 48px;
            background: #e3f2fd;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            color: #1976d2;
            font-weight: bold;
            margin-right: 12px;
        }
        
        .siswa-info h5 {
            margin: 0;
            font-size: 16px;
            font-weight: 500;
            color: #111;
        }
        
        .siswa-info p {
            margin: 2px 0 0;
            font-size: 14px;
            color: #666;
        }
        
        .siswa-inputs {
            display: grid;
            grid-template-columns: 1fr;
            gap: 12px;
        }
        
        .input-group label {
            font-size: 13px;
            color: #666;
            margin-bottom: 4px;
            display: block;
        }
        
        .input-group input {
            width: 100%;
            height: 44px;
            font-size: 16px;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
            padding: 0 12px;
        }
        
        .input-group input:focus {
            border-color: #165DFF;
            outline: none;
            box-shadow: 0 0 0 2px rgba(22, 93, 255, 0.1);
        }
        
        /* FAB (Floating Action Button) untuk simpan */
        .fab-simpan {
            position: fixed;
            bottom: 24px;
            right: 24px;
            width: 56px;
            height: 56px;
            background: #165DFF;
            color: white;
            border: none;
            border-radius: 16px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
            font-size: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            -webkit-tap-highlight-color: transparent;
            z-index: 999;
        }
        
        /* Sidebar mobile */
        .sidebar {
            position: fixed;
            top: 0;
            left: -280px;
            width: 280px;
            height: 100%;
            background: white;
            z-index: 1001;
            transition: left 0.3s ease;
            box-shadow: 2px 0 8px rgba(0,0,0,0.15);
        }
        
        .sidebar.active {
            left: 0;
        }
        
        .sidebar-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s ease;
        }
        
        .sidebar-overlay.active {
            opacity: 1;
            visibility: visible;
        }
        
        footer {
             display: none; /* Sembunyikan footer di HP */
         }

         /* LAYOUT RESPONSIF: CARD UNTUK HP, TABEL UNTUK LAPTOP/PC */
         .siswa-list-mobile {
             display: block;
         }
         .siswa-list-desktop {
             display: none;
         }
         
         @media (min-width: 768px) {
             .siswa-list-mobile {
                 display: none; /* Sembunyikan card di layar lebar */
             }
             .siswa-list-desktop,
             .siswa-list-desktop.d-none {
                 display: block !important; /* Pastikan tabel penilaian tetap terlihat di layar lebar */
             }
             
             /* Desain tabel yang bagus untuk laptop/PC */
             .table-nilai {
                 width: 100%;
                 border-collapse: separate;
                 border-spacing: 0;
                 border-radius: 12px;
                 overflow: hidden;
                 box-shadow: 0 1px 3px rgba(0,0,0,0.1);
             }
             .table-nilai thead {
                 background-color: #165DFF;
                 color: white;
             }
             .table-nilai th, .table-nilai td {
                 padding: 16px;
                 text-align: left;
                 border-bottom: 1px solid #f0f0f0;
             }
             .table-nilai tbody tr:hover {
                 background-color: #f8faff;
             }
             .table-nilai input {
                 height: 40px;
                 font-size: 14px;
                 border-radius: 6px;
                 border: 1px solid #e0e0e0;
                 padding: 0 10px;
             }
             
             /* Filter jadi grid di desktop */
              .card-filter .row {
                  display: grid;
                  grid-template-columns: 1fr 1fr 1fr;
                  gap: 16px;
                  align-items: end;
              }
              /* Sembunyikan FAB di desktop, tampilkan tombol simpan biasa */
              .fab-simpan {
                  display: none;
              }
              .btn-simpan-desktop {
                  display: block;
                  width: 100%;
                  margin-top: 20px;
              }
          }
          /* Di HP, sembunyikan tombol simpan desktop dan tampilkan FAB */
          @media (max-width: 767px) {
              .btn-simpan-desktop {
                  display: none;
              }
          }

        body {
            background: #f3f6fb;
            color: #172033;
            font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        .app-bar {
            background: linear-gradient(110deg, #123f91 0%, #165dff 58%, #3478ff 100%);
            box-shadow: 0 4px 18px rgba(20, 67, 151, .2);
        }

        .main-content {
            width: min(100%, 1500px);
            margin: 0 auto;
            padding: 28px clamp(14px, 2.5vw, 36px) 48px;
        }

        .page-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 22px;
        }

        .page-heading h1 {
            margin: 5px 0 4px;
            color: #172033;
            font-size: clamp(1.45rem, 2.4vw, 2rem);
            font-weight: 750;
            letter-spacing: -.04em;
        }

        .page-heading p {
            margin: 0;
            color: #6b7890;
            font-size: .95rem;
        }

        .page-eyebrow {
            color: #165dff;
            font-size: .72rem;
            font-weight: 750;
            letter-spacing: .12em;
            text-transform: uppercase;
        }

        .page-date {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            border: 1px solid #e6ecf5;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 8px 24px rgba(25, 45, 80, .05);
            color: #165dff;
        }

        .page-date > i {
            font-size: 1.25rem;
        }

        .page-date span,
        .page-date small {
            display: block;
        }

        .page-date span {
            color: #172033;
            font-weight: 700;
        }

        .page-date small {
            color: #7a879b;
            font-size: .72rem;
        }

        .card-filter {
            padding: clamp(18px, 2vw, 26px);
            border: 1px solid #e7edf6;
            border-radius: 18px;
            box-shadow: 0 10px 30px rgba(25, 45, 80, .055);
        }

        .card-filter > h5 {
            color: #1d2b45;
            font-size: 1rem;
            font-weight: 700;
        }

        .card-filter .form-label {
            color: #43516a;
            font-size: .82rem;
            font-weight: 650;
        }

        .card-filter .form-control,
        .card-filter .form-select {
            border-color: #dce4ef;
            background-color: #fbfcfe;
            transition: border-color .18s ease, box-shadow .18s ease, background .18s ease;
        }

        .card-filter .form-control:focus,
        .card-filter .form-select:focus,
        .siswa-inputs input:focus,
        .table-nilai input:focus {
            border-color: #7da7ff;
            background-color: #fff;
            box-shadow: 0 0 0 .22rem rgba(22, 93, 255, .12);
            outline: 0;
        }

        .btn-primary {
            background: linear-gradient(110deg, #165dff, #397bff);
            box-shadow: 0 6px 14px rgba(22, 93, 255, .18);
            transition: transform .18s ease, box-shadow .18s ease;
        }

        .btn-primary:hover {
            background: linear-gradient(110deg, #104edb, #2869ed);
            box-shadow: 0 8px 18px rgba(22, 93, 255, .25);
            transform: translateY(-1px);
        }

        .alert.rounded-12 {
            border: 0;
            border-radius: 14px;
            box-shadow: 0 6px 18px rgba(25, 45, 80, .06);
        }

        .card-header {
            padding: 15px 20px;
        }

        .card-header.bg-primary {
            background: linear-gradient(110deg, #165dff, #3478ff) !important;
        }

        #collapseNilai .card-body {
            padding: clamp(14px, 2vw, 24px);
        }

        #tabelSemuaNilai {
            border-color: #e7edf6;
            font-size: .86rem;
            vertical-align: middle;
        }

        #tabelSemuaNilai thead th {
            padding: 12px 10px;
            background: #f4f7fc;
            color: #52617a;
            font-size: .75rem;
            font-weight: 750;
            text-transform: uppercase;
            white-space: nowrap;
        }

        #tabelSemuaNilai tbody td {
            padding: 11px 10px;
        }

        #tabelSemuaNilai tbody tr:hover {
            background: #f7faff;
        }

        .siswa-list-desktop .card-filter {
            overflow: hidden;
        }

        .table-nilai {
            border: 1px solid #e7edf6;
            box-shadow: 0 8px 24px rgba(25, 45, 80, .06);
        }

        .table-nilai thead {
            background: #f4f7fc;
            color: #52617a;
        }

        .table-nilai th {
            font-size: .73rem;
            font-weight: 750;
            letter-spacing: .035em;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .table-nilai th,
        .table-nilai td {
            padding: 13px 12px;
            border-bottom-color: #edf1f7;
        }

        .table-nilai input {
            width: 100%;
            min-width: 82px;
            border-color: #dce4ef;
            background: #fbfcfe;
        }

        .table-nilai td:nth-child(2) strong {
            color: #1d2b45;
        }

        .table-nilai td:nth-child(7) span,
        .siswa-inputs > .input-group:last-child span {
            display: inline-flex;
            min-width: 64px;
            justify-content: center;
            padding: 6px 10px;
            border-radius: 999px;
            background: #eaf1ff;
            color: #165dff;
            font-weight: 750;
        }

        .siswa-card {
            border: 1px solid #e7edf6;
            border-radius: 16px;
            box-shadow: 0 8px 24px rgba(25, 45, 80, .06);
        }

        .siswa-avatar {
            flex: 0 0 48px;
            background: linear-gradient(145deg, #e9f1ff, #dce8ff);
            color: #165dff;
        }

        .siswa-inputs .input-group label {
            color: #52617a;
            font-size: .75rem;
            font-weight: 650;
        }

        .siswa-inputs input {
            border-color: #dce4ef;
            background: #fbfcfe;
        }

        .fab-simpan {
            width: auto;
            min-width: 148px;
            height: 54px;
            gap: 10px;
            padding: 0 20px;
            border-radius: 999px;
            background: linear-gradient(110deg, #165dff, #3478ff);
            box-shadow: 0 10px 24px rgba(22, 93, 255, .32);
            font-size: .95rem;
            font-weight: 700;
        }

        .btn-simpan-desktop {
            margin-top: 20px !important;
            border-radius: 10px;
        }

        @media (min-width: 768px) {
            .app-bar {
                padding: 0 28px;
            }

            .card-filter .row {
                display: flex;
            }
        }

        @media (max-width: 767px) {
            .main-content {
                padding: 20px 14px 100px;
            }

            .page-heading {
                align-items: flex-start;
                margin-bottom: 18px;
            }

            .page-heading p {
                max-width: 260px;
                font-size: .85rem;
                line-height: 1.45;
            }

            .page-date {
                gap: 8px;
                padding: 9px 10px;
                border-radius: 12px;
            }

            .page-date > i {
                font-size: 1rem;
            }

            .page-date span {
                font-size: .78rem;
            }

            .page-date small {
                font-size: .65rem;
            }

            .card-filter {
                margin-bottom: 14px;
            }

            .card-header {
                gap: 10px;
                padding: 13px 15px;
            }

            .card-header h5 {
                font-size: .91rem;
                line-height: 1.35;
            }

            .siswa-list-mobile > .mb-3 {
                padding: 4px 2px 0;
            }

            .siswa-card {
                padding: 15px;
            }

            .fab-simpan {
                right: 16px;
                bottom: max(16px, env(safe-area-inset-bottom));
            }
        }

        @media (max-width: 380px) {
            .page-date {
                gap: 6px;
                padding: 8px;
            }

            .page-heading p {
                max-width: 205px;
            }

            .siswa-card {
                padding: 12px;
            }

            .siswa-inputs .col-4 {
                padding-right: 5px;
                padding-left: 5px;
            }

            .siswa-inputs .row {
                margin-right: -5px;
                margin-left: -5px;
            }
        }
     </style>
</head>
<body>
    <!-- Android-style App Bar -->
    <div class="app-bar">
        <button class="menu-btn" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>
        <div class="app-title">Input Nilai Harian</div>
        <a href="../logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i></a>
    </div>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <!-- Sidebar -->
    <div class="container-fb guru-sidebar-layout">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <!-- Main Content -->
        <main class="main-content">
        <div class="page-heading">
            <div>
                <span class="page-eyebrow"><i class="fas fa-graduation-cap me-1"></i>Penilaian Guru</span>
                <h1>Input Nilai Harian</h1>
                <p>Kelola nilai siswa berdasarkan kelas, mata pelajaran, dan tanggal penilaian.</p>
            </div>
            <div class="page-date">
                <i class="far fa-calendar-alt"></i>
                <div>
                    <span><?= htmlspecialchars(date('d M Y', strtotime($filter_tanggal))) ?></span>
                    <small>Tanggal penilaian</small>
                </div>
            </div>
        </div>

        <?php if ($message): ?><div class="alert alert-<?= $message_type ?> rounded-12 mb-3"><?= htmlspecialchars($message) ?></div><?php endif; ?>

        <!-- Filter Section (Sama persis dengan absen_harian_guru.php) -->
        <div class="card-filter">
            <h5 class="mb-3"><i class="fas fa-filter me-2"></i>Filter Penilaian</h5>
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="filter_kelas" class="form-label"><strong>Kelas</strong> <span class="text-danger">*</span></label>
                    <select name="filter_kelas" id="filter_kelas" class="form-select" onchange="this.form.submit()" required>
                        <option value="">-- Pilih Kelas Terlebih Dahulu --</option>
                        <?php foreach ($kelas_list as $kelas): ?>
                        <option value="<?= $kelas['id_kelas'] ?>" <?= $filter_kelas == $kelas['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($kelas['nama_kelas']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="filter_mapel" class="form-label"><strong>Mata Pelajaran</strong> <span class="text-danger">*</span></label>
                    <select name="filter_mapel" id="filter_mapel" class="form-select" onchange="this.form.submit()" required>
                        <option value="">-- Pilih Mapel --</option>
                        <?php foreach ($mapel_list as $mapel): ?>
                        <option value="<?= $mapel['id_mapel'] ?>" <?= $filter_mapel == $mapel['id_mapel'] ? 'selected' : '' ?>><?= htmlspecialchars($mapel['nama_mapel']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="filter_tanggal" class="form-label">Tanggal</label>
                    <input type="date" name="filter_tanggal" id="filter_tanggal" class="form-control" value="<?= htmlspecialchars($filter_tanggal) ?>" onchange="this.form.submit()">
                </div>
                <div class="col-md-2">
                    <label for="filter_semester" class="form-label">Semester</label>
                    <select name="filter_semester" id="filter_semester" class="form-select" onchange="this.form.submit()">
                        <option value="1" <?= $filter_semester === 1 ? 'selected' : '' ?>>Ganjil</option>
                        <option value="2" <?= $filter_semester === 2 ? 'selected' : '' ?>>Genap</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Terapkan</button>
                </div>
            </form>
        </div>

        <div class="card-filter pkl-generate-card">
            <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                <div>
                    <h5 class="mb-2"><i class="fas fa-calculator me-2 text-primary"></i>Generate Nilai Harian ke Leger Rapor</h5>
                    <p class="mb-0 text-muted">
                        Rata-rata nilai Ulangan, Tugas, dan Praktik per tanggal untuk semester
                        <strong><?= $filter_semester === 1 ? 'Ganjil' : 'Genap' ?></strong>.
                        Nilai akan diperbarui pada leger tahun pelajaran aktif.
                    </p>
                    <?php if ($filter_kelas <= 0 || $filter_mapel <= 0): ?>
                        <small class="d-block mt-2 text-warning"><i class="fas fa-info-circle me-1"></i>Pilih kelas dan mata pelajaran terlebih dahulu.</small>
                    <?php endif; ?>
                </div>
                <form method="POST" class="m-0 flex-shrink-0">
                    <input type="hidden" name="filter_kelas" value="<?= (int) $filter_kelas ?>">
                    <input type="hidden" name="filter_mapel" value="<?= (int) $filter_mapel ?>">
                    <input type="hidden" name="tanggal" value="<?= htmlspecialchars($filter_tanggal) ?>">
                    <input type="hidden" name="semester" value="<?= (int) $filter_semester ?>">
                    <button
                        type="submit"
                        name="generate_nilai_legger"
                        value="1"
                        class="btn btn-primary px-4"
                        <?= $filter_kelas <= 0 || $filter_mapel <= 0 ? 'disabled' : '' ?>
                        onclick="return confirm('Generate nilai rata-rata semua nilai harian pada semester <?= $filter_semester === 1 ? 'Ganjil' : 'Genap' ?> untuk kelas dan mata pelajaran ini? Nilai leger yang sudah ada akan diperbarui.')"
                    >
                        <i class="fas fa-calculator me-2"></i>Generate ke Leger
                    </button>
                </form>
            </div>
        </div>

        <!-- Tabel Semua Nilai (Bisa Diminimalkan) -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-table me-2"></i>Data Semua Nilai yang Sudah Disimpan</h5>
                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseNilai" aria-expanded="false" aria-controls="collapseNilai">
                    <i class="fas fa-chevron-down"></i>
                </button>
            </div>
            <div class="collapse" id="collapseNilai">
                <div class="card-body">
                    <!-- Tabel Nilai (Read Only) -->
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered" id="tabelSemuaNilai">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Nama Siswa</th>
                                    <th>Kelas</th>
                                    <th>Mata Pelajaran</th>
                                    <th>Tanggal</th>
                                    <th>Nilai Harian</th>
                                    <th>Nilai Tugas</th>
                                    <th>Nilai Praktek</th>
                                    <th>Rata-rata</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                // Ambil semua nilai dari database yang dimiliki oleh guru ini
                                $stmt_all_nilai = $conn->prepare("
                                    SELECT 
                                        s.nama_siswa,
                                        k.id_kelas,
                                        k.nama_kelas,
                                        m.nama_mapel,
                                        m.id_mapel,
                                        nh.tanggal,
                                        MAX(CASE WHEN nh.jenis_nilai = 'Ulangan' THEN nh.nilai END) as nilai_harian,
                                        MAX(CASE WHEN nh.jenis_nilai = 'Tugas' THEN nh.nilai END) as nilai_tugas,
                                        MAX(CASE WHEN nh.jenis_nilai = 'Praktik' THEN nh.nilai END) as nilai_praktek
                                    FROM nilai_harian nh
                                    JOIN tb_siswa s ON nh.id_siswa = s.id_siswa
                                    JOIN tb_kelas k ON s.id_kelas = k.id_kelas
                                    JOIN mapel m ON nh.id_mapel = m.id_mapel
                                    WHERE nh.id_guru = ?
                                    GROUP BY s.nama_siswa, k.nama_kelas, k.id_kelas, m.nama_mapel, m.id_mapel, nh.tanggal
                                    ORDER BY s.nama_siswa ASC, nh.tanggal DESC, m.nama_mapel ASC
                                ");
                                $stmt_all_nilai->bind_param("i", $id_guru);
                                $stmt_all_nilai->execute();
                                $result_all_nilai = $stmt_all_nilai->get_result();
                                $no = 1;
                                while ($row = $result_all_nilai->fetch_assoc()):
                                    // Hitung rata-rata
                                    $nilai_harian = floatval($row['nilai_harian'] ?? 0);
                                    $nilai_tugas = floatval($row['nilai_tugas'] ?? 0);
                                    $nilai_praktek = floatval($row['nilai_praktek'] ?? 0);
                                    $count = 0;
                                    $total = 0;
                                    if ($row['nilai_harian'] !== null) { $total += $nilai_harian; $count++; }
                                    if ($row['nilai_tugas'] !== null) { $total += $nilai_tugas; $count++; }
                                    if ($row['nilai_praktek'] !== null) { $total += $nilai_praktek; $count++; }
                                    $rata_rata = $count > 0 ? number_format($total / $count, 2) : '-';
                                ?>
                                <tr data-kelas="<?= $row['id_kelas'] ?>" data-mapel="<?= $row['id_mapel'] ?>" data-tanggal="<?= $row['tanggal'] ?>">
                                    <td><?= $no++ ?></td>
                                    <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                                    <td><?= htmlspecialchars($row['nama_kelas']) ?></td>
                                    <td><?= htmlspecialchars($row['nama_mapel']) ?></td>
                                    <td><?= htmlspecialchars($row['tanggal']) ?></td>
                                    <td><?= $row['nilai_harian'] !== null ? number_format($row['nilai_harian'], 2) : '-' ?></td>
                                    <td><?= $row['nilai_tugas'] !== null ? number_format($row['nilai_tugas'], 2) : '-' ?></td>
                                    <td><?= $row['nilai_praktek'] !== null ? number_format($row['nilai_praktek'], 2) : '-' ?></td>
                                    <td><?= $rata_rata ?></td>
                                </tr>
                                <?php endwhile;
                                $stmt_all_nilai->close();
                                if ($result_all_nilai->num_rows == 0): ?>
                                <tr>
                                    <td colspan="9" class="text-center">Belum ada data nilai yang disimpan.</td>
                                </tr>
                                <?php else: ?>
                                <tr id="filterKosongNilai" class="d-none">
                                    <td colspan="9" class="text-center text-muted">Tidak ada data nilai yang cocok dengan filter utama.</td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <script>
            // Fungsi untuk filter tabel nilai
            function filterTabelNilai() {
                const filterKelas = document.getElementById('filter_kelas').value;
                const filterMapel = document.getElementById('filter_mapel').value;
                const filterTanggal = document.getElementById('filter_tanggal').value;
                const rows = document.querySelectorAll('#tabelSemuaNilai tbody tr[data-mapel]');
                let visibleRows = 0;

                rows.forEach(row => {
                    const kelas = row.dataset.kelas;
                    const mapel = row.dataset.mapel;
                    const tanggal = row.dataset.tanggal;
                    let show = true;

                    if (filterKelas && kelas !== filterKelas) show = false;
                    if (filterMapel && mapel !== filterMapel) show = false;
                    if (filterTanggal && tanggal !== filterTanggal) show = false;

                    row.style.display = show ? '' : 'none';
                    if (show) visibleRows++;
                });

                const emptyRow = document.getElementById('filterKosongNilai');
                if (emptyRow) {
                    emptyRow.classList.toggle('d-none', visibleRows > 0);
                }
            }

            filterTabelNilai();
        </script>

        <?php if (!empty($siswa_list)): ?>
        <form id="form-input-nilai" method="POST" action="?filter_kelas=<?= $filter_kelas ?>&filter_mapel=<?= $filter_mapel ?>&filter_tanggal=<?= urlencode($filter_tanggal) ?>&filter_semester=<?= $filter_semester ?>">
            <input type="hidden" name="simpan_nilai" value="1">
            <input type="hidden" name="filter_kelas" value="<?= $filter_kelas ?>">
            <input type="hidden" name="filter_mapel" value="<?= $filter_mapel ?>">
            <input type="hidden" name="tanggal" value="<?= $filter_tanggal ?>">
            <input type="hidden" name="semester" value="<?= $filter_semester ?>">

            <!-- Keterangan Master -->
            <div class="card-filter">
                <h5 class="mb-3"><i class="fas fa-sticky-note me-2"></i>Keterangan Umum</h5>
                <input type="text" id="keterangan_master" class="form-control" placeholder="Contoh: Ulangan Harian Bab 1">
                <small class="form-text text-muted mt-2">Ketik di sini untuk mengisi keterangan semua siswa secara otomatis.</small>
            </div>

            <!-- TABEL UNTUK LAPTOP/PC (>=768px) -->
            <div class="siswa-list-desktop">
                <div class="card-filter">
                    <h5 class="mb-3"><i class="fas fa-users me-2"></i>Daftar Siswa untuk Penilaian</h5>
                    <table class="table-nilai w-100">
                        <thead>
                            <tr>
                                <th style="width:5%">No</th>
                                <th style="width:25%">Nama Siswa</th>
                                <th style="width:15%">Keterangan</th>
                                <th style="width:10%" class="text-center">Nilai Harian</th>
                                <th style="width:10%" class="text-center">Nilai Tugas</th>
                                <th style="width:10%" class="text-center">Nilai Praktek</th>
                                <th style="width:10%" class="text-center">Rata-rata</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($siswa_list as $siswa):
                                $id_s = $siswa['id_siswa'];
                                $nilai_harian = $nilai_siswa[$id_s]['nilai_harian'] ?? '';
                                $nilai_tugas = $nilai_siswa[$id_s]['nilai_tugas'] ?? '';
                                $nilai_praktek = $nilai_siswa[$id_s]['nilai_praktek'] ?? '';
                                $keterangan_siswa = $nilai_siswa[$id_s]['keterangan'] ?? '';
                                
                                // Hitung rata-rata
                                $nilai_array = array_filter([$nilai_harian, $nilai_tugas, $nilai_praktek], function($val) {
                                    return $val !== '' && $val !== null;
                                });
                                $rata_rata = !empty($nilai_array) ? number_format(array_sum($nilai_array)/count($nilai_array), 2) : '-';
                                if (!isset($nh_inactive_map)) $nh_inactive_map = siswa_status_inactive_by_kelas($conn, $selected_kelas ?? 0);
                                $inactNh = $nh_inactive_map[(int)$id_s] ?? null;
                            ?>
                            <tr class="<?= $inactNh ? 'table-danger' : '' ?>">
                                <td><?= $no++ ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($siswa['nama_siswa']) ?></strong>
                                    <?php if ($inactNh): ?><div><?= siswa_status_badge_html($inactNh['keterangan']) ?></div><?php endif; ?>
                                    <small class="text-muted">NIS: <?= htmlspecialchars($siswa['nis']) ?></small>
                                </td>
                                <td><input type="text" name="keterangan[<?= $id_s ?>]" value="<?= htmlspecialchars($keterangan_siswa) ?>" placeholder="Opsional"></td>
                                <td class="text-center"><input type="number" name="nilai_harian[<?= $id_s ?>]" value="<?= htmlspecialchars($nilai_harian) ?>" min="0" max="100" step="0.01" placeholder="-" class="nilai-input" data-id="<?= $id_s ?>"></td>
                                <td class="text-center"><input type="number" name="nilai_tugas[<?= $id_s ?>]" value="<?= htmlspecialchars($nilai_tugas) ?>" min="0" max="100" step="0.01" placeholder="-" class="nilai-input" data-id="<?= $id_s ?>"></td>
                                <td class="text-center"><input type="number" name="nilai_praktek[<?= $id_s ?>]" value="<?= htmlspecialchars($nilai_praktek) ?>" min="0" max="100" step="0.01" placeholder="-" class="nilai-input" data-id="<?= $id_s ?>"></td>
                                <td class="text-center"><span id="rata-<?= $id_s ?>"><?= $rata_rata ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <!-- Tombol Simpan Desktop -->
                    <button type="submit" class="btn btn-primary btn-simpan-desktop mt-4"><i class="fas fa-save me-2"></i>Simpan Semua Nilai</button>
                </div>
            </div>

            <!-- CARD UNTUK HP (<768px) -->
            <div class="siswa-list-mobile">
                <div class="mb-3">
                    <h5 class="mb-3"><i class="fas fa-users me-2"></i>Daftar Siswa untuk Penilaian</h5>
                </div>
                <?php $no = 1; foreach ($siswa_list as $siswa):
                    $id_s = $siswa['id_siswa'];
                    $nilai_harian = $nilai_siswa[$id_s]['nilai_harian'] ?? '';
                    $nilai_tugas = $nilai_siswa[$id_s]['nilai_tugas'] ?? '';
                    $nilai_praktek = $nilai_siswa[$id_s]['nilai_praktek'] ?? '';
                    $keterangan_siswa = $nilai_siswa[$id_s]['keterangan'] ?? '';
                    $inisial = strtoupper(substr($siswa['nama_siswa'], 0, 2)); // Ambil 2 huruf pertama untuk avatar
                    
                    // Hitung rata-rata
                    $nilai_array = array_filter([$nilai_harian, $nilai_tugas, $nilai_praktek], function($val) {
                        return $val !== '' && $val !== null;
                    });
                    $rata_rata = !empty($nilai_array) ? number_format(array_sum($nilai_array)/count($nilai_array), 2) : '-';
                ?>
                <div class="siswa-card" <?= isset($nh_inactive_map[(int)$id_s]) ? 'style="border:1.5px solid #ef4444;background:#fef2f2;"' : '' ?>>
                    <div class="siswa-header">
                        <div class="siswa-avatar"><?= htmlspecialchars($inisial) ?></div>
                        <div class="siswa-info">
                            <h5><?= htmlspecialchars($siswa['nama_siswa']) ?><?= isset($nh_inactive_map[(int)$id_s]) ? ' ' . siswa_status_badge_html($nh_inactive_map[(int)$id_s]['keterangan']) : '' ?></h5>
                            <p>NIS: <?= htmlspecialchars($siswa['nis']) ?> | No. <?= $no++ ?></p>
                        </div>
                    </div>
                    <div class="siswa-inputs">
                        <div class="input-group">
                            <label>Keterangan</label>
                            <input type="text" name="keterangan[<?= $id_s ?>]" value="<?= htmlspecialchars($keterangan_siswa) ?>" placeholder="Opsional">
                        </div>
                        <div class="row">
                            <div class="col-4">
                                <div class="input-group">
                                    <label>Nilai Harian</label>
                                    <input type="number" name="nilai_harian[<?= $id_s ?>]" value="<?= htmlspecialchars($nilai_harian) ?>" min="0" max="100" step="0.01" placeholder="-" class="nilai-input" data-id="<?= $id_s ?>">
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="input-group">
                                    <label>Nilai Tugas</label>
                                    <input type="number" name="nilai_tugas[<?= $id_s ?>]" value="<?= htmlspecialchars($nilai_tugas) ?>" min="0" max="100" step="0.01" placeholder="-" class="nilai-input" data-id="<?= $id_s ?>">
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="input-group">
                                    <label>Nilai Praktek</label>
                                    <input type="number" name="nilai_praktek[<?= $id_s ?>]" value="<?= htmlspecialchars($nilai_praktek) ?>" min="0" max="100" step="0.01" placeholder="-" class="nilai-input" data-id="<?= $id_s ?>">
                                </div>
                            </div>
                        </div>
                        <div class="input-group">
                            <label>Rata-rata: <span id="rata-mobile-<?= $id_s ?>"><?= $rata_rata ?></span></label>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- FAB Simpan -->
            <button type="submit" class="fab-simpan"><i class="fas fa-save"></i><span>Simpan Nilai</span></button>
        </form>

        <?php elseif ($filter_kelas > 0 && $filter_mapel > 0 && !empty($filter_tanggal)): ?>
        <div class="card-filter">
            <h5 class="mb-3"><i class="fas fa-users me-2"></i>Daftar Siswa untuk Penilaian</h5>
            <div class="table-responsive siswa-list-desktop">
                <table class="table-nilai w-100">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Siswa</th>
                            <th>Keterangan</th>
                            <th>Nilai Harian</th>
                            <th>Nilai Tugas</th>
                            <th>Nilai Praktik</th>
                            <th>Rata-rata</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                Tidak ada siswa pada kelas yang dipilih.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="siswa-list-mobile text-center text-muted py-3">
                Tidak ada siswa pada kelas yang dipilih.
            </div>
        </div>
        <?php elseif ($filter_kelas > 0 || $filter_mapel > 0 || !empty($filter_tanggal)): ?>
        <div class="card-filter text-center py-5">
            <i class="fas fa-info-circle text-primary mb-3" style="font-size:48px;"></i>
            <p>Silakan pilih semua filter (Kelas, Mapel, dan Tanggal) untuk menampilkan daftar siswa.</p>
        </div>
        <?php endif; ?>

        <footer class="text-center mt-4 py-3 text-muted">
            <small>E-Poin - Sistem Informasi Akademik &copy; <?php echo date('Y'); ?></small>
        </footer>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Fitur untuk mengisi semua keterangan siswa secara otomatis
        const masterKeteranganInput = document.getElementById('keterangan_master');
        if (masterKeteranganInput) {
            masterKeteranganInput.addEventListener('keyup', function() {
                const masterValue = this.value;
                // Select all input fields whose name starts with "keterangan["
                const allKeteranganInputs = document.querySelectorAll('input[name^="keterangan["]');
                allKeteranganInputs.forEach(function(input) {
                    input.value = masterValue;
                });
            });
        }

        // Fitur untuk menghitung rata-rata secara otomatis saat nilai diubah
        const allNilaiInputs = document.querySelectorAll('.nilai-input');
        allNilaiInputs.forEach(function(input) {
            input.addEventListener('input', function() {
                const id_siswa = this.getAttribute('data-id');
                hitungRataRata(id_siswa);
            });
        });

        // Desktop dan mobile memiliki input dengan nama yang sama; samakan keduanya
        // agar input layout tersembunyi tidak menimpa nilai yang sedang diisi.
        const nilaiForm = document.getElementById('form-input-nilai');
        if (nilaiForm) {
            nilaiForm.addEventListener('submit', function() {
                const activeLayout = window.matchMedia('(min-width: 768px)').matches
                    ? '.siswa-list-desktop'
                    : '.siswa-list-mobile';
                const allInputsByName = new Map();

                nilaiForm.querySelectorAll('input[name]').forEach(function(input) {
                    if (!allInputsByName.has(input.name)) {
                        allInputsByName.set(input.name, []);
                    }
                    allInputsByName.get(input.name).push(input);
                });

                nilaiForm.querySelectorAll(activeLayout + ' input[name]').forEach(function(activeInput) {
                    allInputsByName.get(activeInput.name).forEach(function(input) {
                        input.value = activeInput.value;
                    });
                });
            });
        }

        function hitungRataRata(id_siswa) {
            // Ambil semua nilai untuk siswa ini
            const nilaiInputs = document.querySelectorAll('.nilai-input[data-id="' + id_siswa + '"]');
            let total = 0;
            let count = 0;
            
            nilaiInputs.forEach(function(input) {
                const nilai = parseFloat(input.value);
                if (!isNaN(nilai) && nilai >= 0 && nilai <= 100) {
                    total += nilai;
                    count++;
                }
            });

            const rataRata = count > 0 ? (total / count).toFixed(2) : '-';
            
            // Update tampilan rata-rata di desktop dan mobile
            const rataElement = document.getElementById('rata-' + id_siswa);
            const rataMobileElement = document.getElementById('rata-mobile-' + id_siswa);
            
            if (rataElement) rataElement.textContent = rataRata;
            if (rataMobileElement) rataMobileElement.textContent = rataRata;
        }
    </script>
</body>
</html>
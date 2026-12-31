<?php
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/../../includes/nilai_policy_helper.php';

// Cek login dan role (hanya walas dan admin yang bisa input nilai)
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['walas', 'admin'])) {
    header('Location: ../../login.php');
    exit;
}

// ======================= HELPER =======================
function h($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function potong_teks($teks, $panjang)
{
    $teks = (string)$teks;
    return function_exists('mb_substr') ? mb_substr($teks, 0, $panjang, 'UTF-8') : substr($teks, 0, $panjang);
}

/**
 * Deteksi tabel nilai yang tersedia beserta nama kolom mapel-nya.
 * Mengembalikan ['tabel', 'kolom_mapel', 'punya_kelas'] atau null jika tidak ada yang cocok.
 */
function deteksi_tabel_nilai(mysqli $conn)
{
    foreach (['tb_leger_nilai', 'rapor_nilai'] as $tabel) {
        $cek = $conn->query("SHOW TABLES LIKE '$tabel'");
        if (!$cek || $cek->num_rows == 0) {
            continue;
        }
        $struktur = $conn->query("DESCRIBE `$tabel`");
        if (!$struktur) {
            continue;
        }
        $kolom = [];
        while ($col = $struktur->fetch_assoc()) {
            $kolom[] = $col['Field'];
        }
        $kolom_mapel = in_array('id_mapel', $kolom) ? 'id_mapel' : (in_array('id_pelajaran', $kolom) ? 'id_pelajaran' : null);
        $kolom_wajib = ['id_siswa', 'tahun_pelajaran', 'semester', 'nilai'];
        if ($kolom_mapel && count(array_diff($kolom_wajib, $kolom)) === 0) {
            return [
                'tabel'       => $tabel,
                'kolom_mapel' => $kolom_mapel,
                'punya_kelas' => in_array('id_kelas', $kolom), // tb_leger_nilai TIDAK punya id_kelas
            ];
        }
    }
    return null;
}

// ======================= INPUT FILTER =======================
$selected_tahun    = trim((string)($_POST['tahun_pelajaran'] ?? $_GET['tahun_pelajaran'] ?? ''));
$selected_semester = (int)($_POST['semester'] ?? $_GET['semester'] ?? 1);
$selected_kelas    = (int)($_POST['kelas'] ?? $_GET['kelas'] ?? 0);

if (!in_array($selected_semester, [1, 2], true)) {
    $selected_semester = 1;
}
if (strlen($selected_tahun) > 20) { // kolom tahun_pelajaran varchar(20)
    $selected_tahun = '';
}

// Dropdown tahun pelajaran & kelas
$list_tahun = $conn->query("SELECT DISTINCT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
$list_kelas = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas");

// Default ke tahun aktif
if ($selected_tahun === '') {
    $tahun_aktif = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
    if ($tahun_aktif && ($row = $tahun_aktif->fetch_assoc())) {
        $selected_tahun = $row['tahun_ajaran'];
    }
}

// Pesan flash (hasil simpan sebelum redirect)
$message = null;
if (isset($_SESSION['flash_nilai_massal'])) {
    $message = $_SESSION['flash_nilai_massal'];
    unset($_SESSION['flash_nilai_massal']);
}

$info_tabel = deteksi_tabel_nilai($conn);

// ======================= DATA KELAS, MAPEL, SISWA =======================
$mapel_list          = []; // key: id_mapel
$siswa_list          = []; // key: id_siswa
$nilai_existing      = [];
$nama_kelas_terpilih = '';
$group_key           = '';
$kelas_valid         = false;

if ($selected_kelas > 0 && $selected_tahun !== '') {
    $stmt = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $selected_kelas);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && ($row = $res->fetch_assoc())) {
            $nama_kelas_terpilih = $row['nama_kelas'];
            $kelas_valid = true;
        }
        $stmt->close();
    }
}

if ($kelas_valid) {
    // Grup tingkat-jurusan dari nama kelas, contoh: xi-tei1 -> XI-TEI, X-AGT -> X-AGT
    $tingkat = '';
    // Regex yang lebih robust untuk menangkap berbagai format nama kelas
    if (preg_match('/^(XII|XI|X|xii|xi|x)[^\w]*?([A-Za-z]+)[\d]*$/', trim($nama_kelas_terpilih), $matches)) {
        $group_key = strtoupper($matches[1]) . '-' . strtoupper($matches[2]);
        $tingkat = strtoupper($matches[1]);
        error_log("input_nilai_massal.php: Kelas '{$nama_kelas_terpilih}' -> group_key '{$group_key}'");
    } else {
        // Jika regex tidak cocok, coba extract secara manual dari nama kelas yang umum
        $nama_trim = trim(strtoupper($nama_kelas_terpilih));
        if (str_starts_with($nama_trim, 'XII')) {
            $t = 'XII';
            $sisa = substr($nama_trim, 3);
        } elseif (str_starts_with($nama_trim, 'XI')) {
            $t = 'XI';
            $sisa = substr($nama_trim, 2);
        } elseif (str_starts_with($nama_trim, 'X')) {
            $t = 'X';
            $sisa = substr($nama_trim, 1);
        } else {
            $t = '';
            $sisa = '';
        }
        
        if ($t && $sisa) {
            // Bersihkan sisa string dari angka dan karakter non-alphabet
            $jurusan = preg_replace('/[^A-Z]/', '', $sisa);
            if ($jurusan) {
                $group_key = $t . '-' . $jurusan;
                $tingkat = $t;
                error_log("input_nilai_massal.php: Kelas '{$nama_kelas_terpilih}' -> group_key '{$group_key}' (manual extract)");
            }
        } else {
            error_log("input_nilai_massal.php: Gagal membuat group_key untuk kelas '{$nama_kelas_terpilih}'");
        }
    }

    // Hitung semester aktual untuk disimpan ke database (X=1-2, XI=3-4, XII=5-6)
    $semester_aktual = $selected_semester;
    if ($tingkat === 'X') {
        $semester_aktual = $selected_semester; // X: 1, 2
    } elseif ($tingkat === 'XI') {
        $semester_aktual = $selected_semester + 2; // XI: 3, 4
    } elseif ($tingkat === 'XII') {
        $semester_aktual = $selected_semester + 4; // XII: 5, 6
    }

    // Mapel sesuai grup (sama seperti yang diatur di pages/data_pelajaran.php -> Mapel Per Tingkat Kelas)
    if ($group_key !== '') {
        $stmt = $conn->prepare("SELECT m.id_mapel, m.nama_mapel, mtj.urutan
                                FROM mapel m
                                JOIN mapel_tingkat_jurusan mtj ON m.id_mapel = mtj.id_mapel
                                WHERE mtj.group_key = ?
                                ORDER BY mtj.urutan ASC, m.nama_mapel ASC");
        if ($stmt) {
            $stmt->bind_param("s", $group_key);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                $mapel_list[(int)$row['id_mapel']] = $row; // key id_mapel mencegah duplikat
            }
            $stmt->close();
            error_log("input_nilai_massal.php: group_key '{$group_key}' -> jumlah mapel ditemukan: " . count($mapel_list));
        } else {
            error_log("input_nilai_massal: prepare mapel gagal: " . $conn->error);
        }
    } else {
        error_log("input_nilai_massal.php: group_key kosong, tidak bisa mengambil mapel spesifik kelas");
    }

    // Hanya fallback jika benar-benar tidak ada mapel (untuk backward compatibility)
    if (empty($mapel_list)) {
        error_log("input_nilai_massal.php: Peringatan! Tidak ada mapel ditemukan untuk group_key '{$group_key}', menggunakan semua mapel sebagai fallback");
        $res = $conn->query("SELECT id_mapel, nama_mapel, urutan FROM mapel ORDER BY urutan ASC, nama_mapel ASC");
        while ($res && ($row = $res->fetch_assoc())) {
            $mapel_list[(int)$row['id_mapel']] = $row;
        }
    }

    // Siswa di kelas ini
    $stmt = $conn->prepare("SELECT id_siswa, nama_siswa, nis FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa");
    if ($stmt) {
        $stmt->bind_param("i", $selected_kelas);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            $siswa_list[(int)$row['id_siswa']] = $row;
        }
        $stmt->close();
    } else {
        error_log("input_nilai_massal: prepare siswa gagal: " . $conn->error);
    }
}

// ======================= PROSES SIMPAN =======================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_semua'])) {
    $redirect_url = 'input_nilai_massal.php?' . http_build_query([
        'tahun_pelajaran' => $selected_tahun,
        'semester'        => $selected_semester,
        'kelas'           => $selected_kelas,
    ]);

    if (($_SESSION['level'] ?? '') === 'walas' && !nilai_policy_walas_can_edit($conn, (int)$selected_kelas)) {
        $_SESSION['flash_nilai_massal'] = ['type' => 'danger', 'text' => 'Akses input/edit nilai oleh Wali Kelas sedang dikunci oleh Kurikulum. Perubahan nilai hanya dapat dilakukan oleh Guru Pengampu atau Admin/Kurikulum.'];
    } elseif (!$info_tabel) {
        $_SESSION['flash_nilai_massal'] = ['type' => 'danger', 'text' => 'Tabel atau kolom nilai tidak ditemukan di database.'];
    } elseif (!$kelas_valid) {
        $_SESSION['flash_nilai_massal'] = ['type' => 'danger', 'text' => 'Kelas atau tahun pelajaran tidak valid.'];
    } elseif (empty($siswa_list) || empty($mapel_list)) {
        $_SESSION['flash_nilai_massal'] = ['type' => 'warning', 'text' => 'Tidak ada siswa atau mata pelajaran untuk kelas ini.'];
    } else {
        $tabel       = $info_tabel['tabel'];
        $kolom_mapel = $info_tabel['kolom_mapel'];
        $punya_kelas = $info_tabel['punya_kelas'];

        $where_kelas = $punya_kelas ? ' AND id_kelas = ?' : '';

        $cek_stmt = $conn->prepare("SELECT 1 FROM `$tabel`
                                    WHERE id_siswa = ? AND `$kolom_mapel` = ? AND tahun_pelajaran = ? AND semester = ?$where_kelas
                                    LIMIT 1");
        $upd_stmt = $conn->prepare("UPDATE `$tabel` SET nilai = ?
                                    WHERE id_siswa = ? AND `$kolom_mapel` = ? AND tahun_pelajaran = ? AND semester = ?$where_kelas");
        $ins_stmt = $punya_kelas
            ? $conn->prepare("INSERT INTO `$tabel` (id_siswa, `$kolom_mapel`, tahun_pelajaran, semester, id_kelas, nilai) VALUES (?, ?, ?, ?, ?, ?)")
            : $conn->prepare("INSERT INTO `$tabel` (id_siswa, `$kolom_mapel`, tahun_pelajaran, semester, nilai) VALUES (?, ?, ?, ?, ?)");

        if (!$cek_stmt || !$upd_stmt || !$ins_stmt) {
            error_log("input_nilai_massal: prepare simpan gagal: " . $conn->error);
            $_SESSION['flash_nilai_massal'] = ['type' => 'danger', 'text' => 'Gagal menyiapkan query penyimpanan. Silakan hubungi admin.'];
        } else {
            // Variabel yang di-bind (by reference), nilainya diubah di dalam loop
            $b_siswa = 0;
            $b_mapel = 0;
            $b_nilai = 0.0;
            $b_tahun = $selected_tahun;
            $b_sem   = $semester_aktual;
            $b_kelas = $selected_kelas;

            if ($punya_kelas) {
                $cek_stmt->bind_param("iisii", $b_siswa, $b_mapel, $b_tahun, $b_sem, $b_kelas);
                $upd_stmt->bind_param("diisii", $b_nilai, $b_siswa, $b_mapel, $b_tahun, $b_sem, $b_kelas);
                $ins_stmt->bind_param("iisiid", $b_siswa, $b_mapel, $b_tahun, $b_sem, $b_kelas, $b_nilai);
            } else {
                $cek_stmt->bind_param("iisi", $b_siswa, $b_mapel, $b_tahun, $b_sem);
                $upd_stmt->bind_param("diisi", $b_nilai, $b_siswa, $b_mapel, $b_tahun, $b_sem);
                $ins_stmt->bind_param("iisid", $b_siswa, $b_mapel, $b_tahun, $b_sem, $b_nilai);
            }

            $berhasil = 0;
            $gagal    = 0;
            $invalid  = 0;

            $post_nilai = (isset($_POST['nilai']) && is_array($_POST['nilai'])) ? $_POST['nilai'] : [];

            $conn->begin_transaction();
            try {
                foreach ($post_nilai as $id_siswa => $mapel_nilai) {
                    $id_siswa = (int)$id_siswa;
                    // Hanya siswa yang benar-benar ada di kelas ini
                    if (!isset($siswa_list[$id_siswa]) || !is_array($mapel_nilai)) {
                        continue;
                    }
                    foreach ($mapel_nilai as $id_mapel => $nilai) {
                        $id_mapel = (int)$id_mapel;
                        // Hanya mapel yang tampil untuk kelas ini
                        if (!isset($mapel_list[$id_mapel]) || is_array($nilai)) {
                            continue;
                        }
                        $nilai = str_replace(',', '.', trim((string)$nilai));
                        if ($nilai === '') {
                            continue;
                        }
                        if (!is_numeric($nilai) || (float)$nilai < 0 || (float)$nilai > 100) {
                            $invalid++;
                            continue;
                        }

                        $b_siswa = $id_siswa;
                        $b_mapel = $id_mapel;
                        $b_nilai = round((float)$nilai, 2); // decimal(5,2)
                        $oldValMassal = nilai_policy_get_current_nilai($conn, $id_siswa, $id_mapel, $semester_aktual, $selected_tahun);

                        if (!$cek_stmt->execute()) {
                            error_log("input_nilai_massal: cek gagal: " . $cek_stmt->error);
                            $gagal++;
                            continue;
                        }
                        $cek_stmt->store_result();
                        $sudah_ada = $cek_stmt->num_rows > 0;
                        $cek_stmt->free_result();

                        $stmt_simpan = $sudah_ada ? $upd_stmt : $ins_stmt;
                        if ($stmt_simpan->execute()) {
                            nilai_policy_log_change($conn, $id_siswa, $id_mapel, $semester_aktual, $selected_tahun, $oldValMassal, $b_nilai, 'dashboard/rapor/input_nilai_massal.php');
                            $berhasil++;
                        } else {
                            error_log("input_nilai_massal: simpan gagal: " . $stmt_simpan->error);
                            $gagal++;
                        }
                    }
                }
                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                error_log("input_nilai_massal: exception: " . $e->getMessage());
                $gagal++;
            }

            $cek_stmt->close();
            $upd_stmt->close();
            $ins_stmt->close();

            $teks = "Berhasil menyimpan $berhasil nilai.";
            if ($gagal > 0) {
                $teks .= " $gagal nilai gagal disimpan.";
            }
            if ($invalid > 0) {
                $teks .= " $invalid nilai diabaikan karena bukan angka 0–100.";
            }
            $_SESSION['flash_nilai_massal'] = [
                'type' => ($gagal > 0 || $invalid > 0) ? 'warning' : 'success',
                'text' => $teks,
            ];
        }
    }

    // Post/Redirect/Get: mencegah simpan ulang saat halaman di-refresh
    header('Location: ' . $redirect_url);
    exit;
}

// ======================= NILAI YANG SUDAH ADA =======================
if ($info_tabel && $kelas_valid && !empty($siswa_list) && !empty($mapel_list)) {
    $tabel       = $info_tabel['tabel'];
    $kolom_mapel = $info_tabel['kolom_mapel'];
    $ids_siswa   = implode(',', array_map('intval', array_keys($siswa_list))); // aman: semuanya int

    $sql = "SELECT id_siswa, `$kolom_mapel` AS id_mapel, nilai
            FROM `$tabel`
            WHERE tahun_pelajaran = ? AND semester = ? AND id_siswa IN ($ids_siswa)";
    if ($info_tabel['punya_kelas']) {
        $sql .= " AND id_kelas = ?";
    }
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if ($info_tabel['punya_kelas']) {
            $stmt->bind_param("sii", $selected_tahun, $semester_aktual, $selected_kelas);
        } else {
            $stmt->bind_param("si", $selected_tahun, $semester_aktual);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            $nilai_existing[(int)$row['id_siswa']][(int)$row['id_mapel']] = $row['nilai'];
        }
        $stmt->close();
    } else {
        error_log("input_nilai_massal: prepare nilai gagal: " . $conn->error);
    }
}

// Peringatan jika jumlah input melebihi max_input_vars (nilai akan terpotong diam-diam)
$peringatan_input = '';
$jumlah_input = count($siswa_list) * count($mapel_list) + 5;
$max_input_vars = (int)ini_get('max_input_vars');
if ($max_input_vars > 0 && $jumlah_input > $max_input_vars) {
    $peringatan_input = "Jumlah kolom nilai ($jumlah_input) melebihi batas max_input_vars PHP ($max_input_vars). "
        . "Sebagian nilai tidak akan tersimpan. Naikkan max_input_vars di php.ini.";
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Input Nilai Massal - e-Rapor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <style>
        .nilai-input {
            width: 70px;
        }
        .sticky-col {
            position: sticky;
            left: 0;
            background: white;
            z-index: 10;
        }
        .table-container {
            overflow-x: auto;
            max-height: 70vh;
            overflow-y: auto;
        }
    </style>
</head>
<body>
        <!-- Navbar Seragam untuk Semua Halaman Rapor -->
        <nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
            <div class="container">
                <a class="navbar-brand" href="index.php">e-Rapor</a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="navbarNav">
                    <ul class="navbar-nav ms-auto">
                        <li class="nav-item">
                            <a class="nav-link active" href="index.php">
                                <i class="bi bi-house-door"></i> Kembali ke Daftar Rapor
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">e-Rapor</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="index.php">
                            <i class="bi bi-house-door"></i> Kembali ke Daftar Rapor
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <h2 class="mb-4">Input Nilai Massal e-Rapor</h2>

        <?php if ($message && is_array($message)): ?>
            <div class="alert alert-<?= $message['type'] ?> alert-dismissible fade show" role="alert">
                <?= $message['text'] ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Filter Section -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Tahun Pelajaran</label>
                        <select name="tahun_pelajaran" class="form-select" required>
                            <?php if ($list_tahun && $list_tahun->num_rows > 0):
                                $list_tahun->data_seek(0);
                                while ($t = $list_tahun->fetch_assoc()): ?>
                            <option value="<?= $t['tahun_ajaran'] ?>" <?= $selected_tahun == $t['tahun_ajaran'] ? 'selected' : '' ?>>
                                <?= $t['tahun_ajaran'] ?>
                            </option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Semester</label>
                        <select name="semester" class="form-select" required>
                            <option value="1" <?= $selected_semester == 1 ? 'selected' : '' ?>>Semester 1</option>
                            <option value="2" <?= $selected_semester == 2 ? 'selected' : '' ?>>Semester 2</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Kelas</label>
                        <select name="kelas" class="form-select" required>
                            <option value="0">Pilih Kelas</option>
                            <?php if ($list_kelas && $list_kelas->num_rows > 0):
                                $list_kelas->data_seek(0);
                                while ($k = $list_kelas->fetch_assoc()): ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $selected_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                <?= $k['nama_kelas'] ?>
                            </option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-3 align-self-end">
                        <button type="submit" name="tampil" value="1" class="btn btn-primary w-100">Tampilkan Data</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Stat Cards -->
        <?php if ($selected_kelas > 0 && !empty($siswa_list) && !empty($mapel_list)): 
            // Hitung statistik
            $jumlah_siswa = count($siswa_list);
            $jumlah_mapel = count($mapel_list);
            $total_cell = $jumlah_siswa * $jumlah_mapel;
            // Hitung jumlah cell yang benar-benar terisi (karena $nilai_existing adalah array 2D)
            $cell_terisi = 0;
            foreach ($nilai_existing as $siswa_nilai) {
                if (is_array($siswa_nilai)) {
                    $cell_terisi += count($siswa_nilai);
                }
            }
            $persentase = $total_cell > 0 ? round(($cell_terisi / $total_cell) * 100, 2) : 0;
        ?>
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card bg-primary text-white h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="card-title">Jumlah Mata Pelajaran</h5>
                                <h2 class="mb-0"><?= $jumlah_mapel ?></h2>
                            </div>
                            <i class="bi bi-book fs-1"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card <?= $persentase >= 80 ? 'bg-success' : ($persentase >= 50 ? 'bg-warning' : 'bg-danger') ?> text-white h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="card-title">Persentase Keterisian Nilai</h5>
                                <h2 class="mb-0"><?= $persentase ?>%</h2>
                                <p class="mb-0 mt-1"><?= $cell_terisi ?> dari <?= $total_cell ?> cell terisi</p>
                            </div>
                            <i class="bi bi-bar-chart fs-1"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <!-- Form Input Nilai -->
        <?php if ($selected_kelas > 0 && !empty($siswa_list) && !empty($mapel_list)): ?>
        <div class="card">
            <div class="card-header">
                <h5>Input Nilai Kelas: <?= htmlspecialchars($nama_kelas_terpilih) ?> (<?= $selected_tahun ?> - Semester <?= $selected_semester ?>)</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="tahun_pelajaran" value="<?= $selected_tahun ?>">
                    <input type="hidden" name="semester" value="<?= $selected_semester ?>">
                    <input type="hidden" name="kelas" value="<?= $selected_kelas ?>">

                    <div class="table-container">
                        <table class="table table-bordered table-striped">
                            <thead>
                                <tr>
                                    <th class="sticky-col">No</th>
                                    <th class="sticky-col">Nama Siswa</th>
                                    <?php foreach ($mapel_list as $mapel): ?>
                                    <th><?= htmlspecialchars(substr($mapel['nama_mapel'], 0, 15)) ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $no = 1; foreach ($siswa_list as $siswa): ?>
                                <tr>
                                    <td class="sticky-col"><?= $no++ ?></td>
                                    <td class="sticky-col"><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                                    <?php foreach ($mapel_list as $mapel): ?>
                                    <td>
                                        <input type="number" step="0.01" min="0" max="100"
                                               name="nilai[<?= $siswa['id_siswa'] ?>][<?= $mapel['id_mapel'] ?>]"
                                               class="form-control nilai-input"
                                               value="<?= isset($nilai_existing[$siswa['id_siswa']][$mapel['id_mapel']]) ? $nilai_existing[$siswa['id_siswa']][$mapel['id_mapel']] : '' ?>">
                                    </td>
                                    <?php endforeach; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-3">
                        <button type="submit" name="simpan_semua" class="btn btn-success">Simpan Semua Nilai</button>
                        <a href="index.php" class="btn btn-secondary">Kembali</a>
                    </div>
                </form>
            </div>
        </div>
        <?php elseif ($selected_kelas > 0): ?>
        <div class="alert alert-warning">
            Tidak ada data siswa atau mapel yang ditemukan untuk kelas yang dipilih. Pastikan:
            <ul>
                <li>Kelas memiliki siswa yang terdaftar</li>
                <li>Mapel untuk kelompok kelas ini sudah di-setting di halaman Data Pelajaran</li>
            </ul>
        </div>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
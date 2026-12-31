<?php
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/../includes/nilai_policy_helper.php';

// Proteksi: hanya walas yang bisa akses
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'walas') {
    header("Location: ../login.php");
    exit;
}

$currentPage = basename($_SERVER['SCRIPT_NAME']);
$id_guru = (int)$_SESSION['id_guru'];

// Ambil tahun pelajaran aktif & seluruh daftar tahun pelajaran dari tb_tahun_ajaran
$tahun_aktif = @$conn->query("SELECT tahun_ajaran AS tahun_pelajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
$tahun_aktif_data = $tahun_aktif ? $tahun_aktif->fetch_assoc() : null;
$active_tahun_pelajaran = (is_array($tahun_aktif_data) && !empty($tahun_aktif_data['tahun_pelajaran']))
    ? trim((string)$tahun_aktif_data['tahun_pelajaran'])
    : (date('Y') . '/' . (date('Y') + 1));

$tahun_options_map = [];
$res_ta = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
if ($res_ta) {
    while ($rta = $res_ta->fetch_assoc()) {
        $ta_val = trim((string)($rta['tahun_ajaran'] ?? ''));
        if ($ta_val !== '') {
            $tahun_options_map[$ta_val] = true;
        }
    }
}
$tahun_sekarang = (int)date('Y');
for ($i = $tahun_sekarang + 1; $i >= $tahun_sekarang - 3; $i--) {
    $tahun_options_map[$i . '/' . ($i + 1)] = true;
}
$tahun_options_map[$active_tahun_pelajaran] = true;
$tahun_options = array_keys($tahun_options_map);
rsort($tahun_options);

// Ambil data guru dan kelas yang diampu sebagai walas
$query = "SELECT g.nama_guru, g.id_kelas, k.nama_kelas 
          FROM guru g
          LEFT JOIN tb_kelas k ON k.id_kelas = g.id_kelas
          WHERE g.id_guru = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $id_guru);
$stmt->execute();
$result = $stmt->get_result();
$guru = $result->fetch_assoc();
$stmt->close();

$id_kelas = (int)($guru['id_kelas'] ?? 0);
$nama_kelas = $guru['nama_kelas'] ?? '';

if (!$id_kelas) {
    die("<div class='alert alert-warning text-center'>Data kelas tidak ditemukan untuk akun walas ini.</div>");
}
$walas_can_edit_nilai = nilai_policy_walas_can_edit($conn, (int)$id_kelas);

// Ambil mata pelajaran yang dikonfigurasi untuk grup tingkat-jurusan kelas ini
$mapel_list = [];
$mapel_error = false;
$group_key = '';
if (preg_match('/^(XII|XI|X)[^A-Za-z]*([A-Za-z]+)/i', trim($nama_kelas), $matches)) {
    $group_key = strtoupper($matches[1]) . '-' . strtoupper($matches[2]);
}
if ($group_key !== '') {
    $stmt_mapel = $conn->prepare("
        SELECT m.id_mapel, m.nama_mapel
        FROM mapel_tingkat_jurusan mtj
        INNER JOIN mapel m ON m.id_mapel = mtj.id_mapel
        WHERE mtj.group_key = ?
        ORDER BY mtj.urutan ASC, m.nama_mapel ASC
    ");
    if (!$stmt_mapel) {
        $mapel_error = true;
        error_log("Gagal menyiapkan daftar mapel untuk kelas {$id_kelas}: " . $conn->error);
    } else {
        $stmt_mapel->bind_param("s", $group_key);
        if ($stmt_mapel->execute()) {
            $res_mapel = $stmt_mapel->get_result();
            while ($row = $res_mapel->fetch_assoc()) {
                $mapel_list[] = $row;
            }
        } else {
            $mapel_error = true;
            error_log("Gagal mengambil daftar mapel untuk kelas {$id_kelas}: " . $stmt_mapel->error);
        }
        $stmt_mapel->close();
    }
}

// Ambil daftar siswa di kelas walas
$siswa_list = [];
$stmt_sw = $conn->prepare("SELECT id_siswa, nama_siswa, nis FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa ASC");
if ($stmt_sw) {
    $stmt_sw->bind_param("i", $id_kelas);
    if ($stmt_sw->execute()) {
        $res_siswa = $stmt_sw->get_result();
        while ($row = $res_siswa->fetch_assoc()) {
            $siswa_list[] = $row;
        }
    }
    $stmt_sw->close();
}

// Daftar semester
$semester_list = ['1', '2', '3', '4', '5', '6'];
$semester_filter = $_GET['semester'] ?? '1';
$selected_semester = is_scalar($semester_filter) ? (string)$semester_filter : '1';
if (!in_array($selected_semester, $semester_list, true)) {
    $selected_semester = '1';
}

$tahun_filter = $_GET['tahun_pelajaran'] ?? $active_tahun_pelajaran;
$tahun_pelajaran = is_scalar($tahun_filter) ? trim((string)$tahun_filter) : $active_tahun_pelajaran;
if (!in_array($tahun_pelajaran, $tahun_options, true)) {
    $tahun_pelajaran = $active_tahun_pelajaran;
}

$siswa_filter = $_GET['siswa'] ?? 0;
$selected_siswa_id = is_scalar($siswa_filter) ? filter_var($siswa_filter, FILTER_VALIDATE_INT) : false;
$selected_siswa_id = $selected_siswa_id === false ? 0 : (int)$selected_siswa_id;
$selected_siswa = null;
$selected_siswa_idx = -1;
foreach ($siswa_list as $idx_sw => $siswa) {
    if ((int)$siswa['id_siswa'] === $selected_siswa_id) {
        $selected_siswa = $siswa;
        $selected_siswa_idx = $idx_sw;
        break;
    }
}
if (!$selected_siswa) {
    $selected_siswa_id = 0;
}

// Helper format tampilan angka nilai (85.00 -> 85, 85.50 -> 85.5)
$formatNilaiInput = function ($val) {
    if ($val === null || $val === '') return '';
    if (!is_numeric($val)) return (string)$val;
    $f = (float)$val;
    if (abs($f - round($f)) < 0.00001) {
        return (string)(int)round($f);
    }
    return rtrim(rtrim(number_format($f, 2, '.', ''), '0'), '.');
};

// Proses simpan / perbaiki / hapus nilai (Post-Redirect-Get)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_nilai'])) {
    $posted_semester_raw = $_POST['semester'] ?? '';
    $posted_tahun_raw = $_POST['tahun_pelajaran'] ?? '';
    $posted_siswa_id_raw = $_POST['id_siswa'] ?? 0;
    $posted_semester = is_scalar($posted_semester_raw) ? (string)$posted_semester_raw : '';
    $posted_tahun = is_scalar($posted_tahun_raw) ? trim((string)$posted_tahun_raw) : '';
    $posted_siswa_id = is_scalar($posted_siswa_id_raw) ? filter_var($posted_siswa_id_raw, FILTER_VALIDATE_INT) : false;
    $posted_siswa_id = $posted_siswa_id === false ? 0 : (int)$posted_siswa_id;

    $target_siswa = null;
    foreach ($siswa_list as $siswa) {
        if ((int)$siswa['id_siswa'] === $posted_siswa_id) {
            $target_siswa = $siswa;
            break;
        }
    }

    $flash_type = 'success';
    $flash_msg  = '';

    if (!$walas_can_edit_nilai) {
        $flash_type = 'danger';
        $flash_msg  = 'Akses edit nilai pelajaran oleh Wali Kelas sedang dikunci oleh Kurikulum. Hubungi Guru Pengampu atau Wakasek Kurikulum.';
    } elseif (!in_array($posted_semester, $semester_list, true)) {
        $flash_type = 'danger';
        $flash_msg  = 'Semester tidak valid. Silakan pilih semester 1 sampai 6.';
    } elseif (!in_array($posted_tahun, $tahun_options, true)) {
        $flash_type = 'danger';
        $flash_msg  = 'Tahun pelajaran tidak valid.';
    } elseif (!$target_siswa) {
        $flash_type = 'danger';
        $flash_msg  = 'Siswa tidak valid untuk kelas ini.';
    } else {
        $nilai_input = $_POST['nilai'] ?? [];
        if (!is_array($nilai_input)) {
            $flash_type = 'danger';
            $flash_msg  = 'Format nilai yang dikirim tidak valid.';
        } else {
            $semester_int = (int)$posted_semester;

            // Ambil nilai existing siswa ini pada semester & tahun ini untuk mendeteksi nilai yang dikosongkan (hapus)
            $existing_mapel_ids = [];
            $stEx = $conn->prepare("SELECT id_pelajaran FROM tb_leger_nilai WHERE id_siswa = ? AND semester = ? AND tahun_pelajaran = ?");
            if ($stEx) {
                $stEx->bind_param("iis", $posted_siswa_id, $semester_int, $posted_tahun);
                if ($stEx->execute()) {
                    $rEx = $stEx->get_result();
                    while ($rowEx = $rEx->fetch_assoc()) {
                        $existing_mapel_ids[(int)$rowEx['id_pelajaran']] = true;
                    }
                }
                $stEx->close();
            }

            $nilai_simpan = [];
            $mapel_hapus  = [];

            foreach ($mapel_list as $mapel) {
                $id_mapel = (int)$mapel['id_mapel'];
                $nilai_raw = isset($nilai_input[$id_mapel]) && is_scalar($nilai_input[$id_mapel])
                    ? trim((string)$nilai_input[$id_mapel])
                    : '';

                if ($nilai_raw === '') {
                    // Jika sebelumnya sudah ada nilai lalu dikosongkan walas -> tandai untuk dihapus
                    if (isset($existing_mapel_ids[$id_mapel])) {
                        $mapel_hapus[] = $id_mapel;
                    }
                    continue;
                }

                // Terima angka bulat maupun desimal (koma atau titik) dalam rentang 0..100
                $nilai_norm = str_replace(',', '.', $nilai_raw);
                if (!is_numeric($nilai_norm)) {
                    $flash_type = 'danger';
                    $flash_msg  = 'Nilai pada mata pelajaran "' . $mapel['nama_mapel'] . '" harus berupa angka 0 sampai 100.';
                    break;
                }
                $nilai_float = round((float)$nilai_norm, 2);
                if ($nilai_float < 0 || $nilai_float > 100) {
                    $flash_type = 'danger';
                    $flash_msg  = 'Nilai pada mata pelajaran "' . $mapel['nama_mapel'] . '" harus berada di antara 0 sampai 100.';
                    break;
                }
                $nilai_simpan[$id_mapel] = $nilai_float;
            }

            if ($flash_msg === '' && empty($nilai_simpan) && empty($mapel_hapus)) {
                $flash_type = 'warning';
                $flash_msg  = 'Tidak ada perubahan nilai. Masukkan angka (0–100) pada minimal satu mata pelajaran.';
            }

            if ($flash_msg === '') {
                $transaction_started = false;
                $stCek = null;
                $stUpd = null;
                $stIns = null;
                $stDel = null;

                try {
                    if (!$conn->begin_transaction()) {
                        throw new RuntimeException("Gagal memulai transaksi: " . $conn->error);
                    }
                    $transaction_started = true;

                    // Prepare seluruh statement SEKALI di luar loop
                    $stCek = $conn->prepare("SELECT id_leger FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ? LIMIT 1");
                    $stUpd = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                    $stIns = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?)");
                    $stDel = $conn->prepare("DELETE FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");

                    if (!$stCek || !$stUpd || !$stIns || !$stDel) {
                        throw new RuntimeException("Gagal menyiapkan query penyimpanan: " . $conn->error);
                    }

                    $jml_disimpan = 0;
                    $jml_dihapus  = 0;

                    foreach ($nilai_simpan as $id_mapel => $nilai_val) {
                        $oldValLog = nilai_policy_get_current_nilai($conn, $posted_siswa_id, (int)$id_mapel, $semester_int, $posted_tahun);
                        $stCek->bind_param("iiis", $posted_siswa_id, $id_mapel, $semester_int, $posted_tahun);
                        if (!$stCek->execute()) {
                            throw new RuntimeException("Gagal memeriksa nilai: " . $stCek->error);
                        }
                        $stCek->store_result();
                        $ada = ($stCek->num_rows > 0);
                        $stCek->free_result();

                        if ($ada) {
                            $stUpd->bind_param("diiis", $nilai_val, $posted_siswa_id, $id_mapel, $semester_int, $posted_tahun);
                            if (!$stUpd->execute()) {
                                throw new RuntimeException("Gagal memperbarui nilai: " . $stUpd->error);
                            }
                        } else {
                            $stIns->bind_param("iiisd", $posted_siswa_id, $id_mapel, $semester_int, $posted_tahun, $nilai_val);
                            if (!$stIns->execute()) {
                                throw new RuntimeException("Gagal menyimpan nilai: " . $stIns->error);
                            }
                        }
                        nilai_policy_log_change($conn, $posted_siswa_id, (int)$id_mapel, $semester_int, $posted_tahun, $oldValLog, $nilai_val, 'guru/input_nilai_semua_semester.php');
                        $jml_disimpan++;
                    }

                    foreach ($mapel_hapus as $id_mapel_del) {
                        $oldValDel = nilai_policy_get_current_nilai($conn, $posted_siswa_id, (int)$id_mapel_del, $semester_int, $posted_tahun);
                        $stDel->bind_param("iiis", $posted_siswa_id, $id_mapel_del, $semester_int, $posted_tahun);
                        if (!$stDel->execute()) {
                            throw new RuntimeException("Gagal menghapus nilai kosong: " . $stDel->error);
                        }
                        nilai_policy_log_change($conn, $posted_siswa_id, (int)$id_mapel_del, $semester_int, $posted_tahun, $oldValDel, null, 'guru/input_nilai_semua_semester.php');
                        $jml_dihapus++;
                    }

                    if (!$conn->commit()) {
                        throw new RuntimeException("Gagal menyelesaikan transaksi: " . $conn->error);
                    }
                    $transaction_started = false;

                    $bagian = [];
                    if ($jml_disimpan > 0) $bagian[] = "$jml_disimpan mapel disimpan/diperbarui";
                    if ($jml_dihapus > 0)  $bagian[] = "$jml_dihapus mapel dikosongkan";
                    $flash_type = 'success';
                    $flash_msg  = 'Berhasil: ' . implode(' dan ', $bagian) . ' untuk ' . $target_siswa['nama_siswa'] . ' (Semester ' . $posted_semester . ', ' . $posted_tahun . ').';
                } catch (Throwable $e) {
                    if ($transaction_started) {
                        $conn->rollback();
                    }
                    error_log("Gagal menyimpan nilai semua semester untuk siswa {$posted_siswa_id}, semester {$semester_int}, tahun {$posted_tahun}: " . $e->getMessage());
                    $flash_type = 'danger';
                    $flash_msg  = 'Gagal menyimpan nilai: ' . $e->getMessage();
                } finally {
                    if ($stCek) $stCek->close();
                    if ($stUpd) $stUpd->close();
                    if ($stIns) $stIns->close();
                    if ($stDel) $stDel->close();
                }
            }
        }
    }

    $_SESSION['inss_flash'] = [
        'type' => $flash_type,
        'msg'  => $flash_msg,
    ];

    $redir_params = [
        'semester'        => in_array($posted_semester, $semester_list, true) ? $posted_semester : $selected_semester,
        'tahun_pelajaran' => in_array($posted_tahun, $tahun_options, true) ? $posted_tahun : $tahun_pelajaran,
    ];
    if ($target_siswa) {
        $redir_params['siswa'] = $posted_siswa_id;
    }
    header('Location: input_nilai_semua_semester.php?' . http_build_query($redir_params) . ($target_siswa ? '#form-nilai' : ''));
    exit;
}

// Ambil flash message (PRG)
$alert = '';
if (!empty($_SESSION['inss_flash']) && is_array($_SESSION['inss_flash'])) {
    $fType = htmlspecialchars((string)($_SESSION['inss_flash']['type'] ?? 'info'), ENT_QUOTES, 'UTF-8');
    $fMsg  = htmlspecialchars((string)($_SESSION['inss_flash']['msg'] ?? ''), ENT_QUOTES, 'UTF-8');
    if ($fMsg !== '') {
        $alert = "<div class='alert alert-{$fType} alert-dismissible fade show' role='alert'>{$fMsg}<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Tutup'></button></div>";
    }
    unset($_SESSION['inss_flash']);
}

// Ambil nilai yang sudah ada untuk ditampilkan
$existing_nilai = [];
if (!empty($siswa_list) && !empty($mapel_list)) {
    $sql = "SELECT ln.id_siswa, ln.id_pelajaran, ln.semester, ln.nilai
            FROM tb_leger_nilai ln
            INNER JOIN tb_siswa s ON s.id_siswa = ln.id_siswa
            WHERE s.id_kelas = ? AND ln.tahun_pelajaran = ?";
    $stmt_nilai = $conn->prepare($sql);
    if ($stmt_nilai) {
        $stmt_nilai->bind_param("is", $id_kelas, $tahun_pelajaran);
        if ($stmt_nilai->execute()) {
            $res_nilai = $stmt_nilai->get_result();
            while ($row = $res_nilai->fetch_assoc()) {
                $existing_nilai[$row['id_siswa']][$row['id_pelajaran']][$row['semester']] = $row['nilai'];
            }
        }
        $stmt_nilai->close();
    }
}

$prev_siswa = ($selected_siswa_idx > 0) ? $siswa_list[$selected_siswa_idx - 1] : null;
$next_siswa = ($selected_siswa_idx >= 0 && $selected_siswa_idx < count($siswa_list) - 1) ? $siswa_list[$selected_siswa_idx + 1] : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Input Nilai Semua Semester - Walas</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
<link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
<style>
.nilai-input { width: 92px; text-align: center; }
.table-responsive { overflow-x: auto; }
</style>
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-graduation-cap me-2"></i>
                Input Nilai Semua Semester
                <span class="welcome-subject" style="color:#606770;font-weight:normal;font-size:14px;"> (<?= htmlspecialchars($nama_kelas) ?>)</span>
            </div>
        </div>
        <a href="../logout.php" class="nav-icon" title="Logout" aria-label="Keluar"><i class="fas fa-sign-out-alt"></i></a>
    </nav>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>
        <main class="flex-grow-1 d-flex flex-column">
        <div class="container-fluid">
        <h2 class="mb-4">Input &amp; Perbaikan Nilai Siswa - Semua Semester</h2>
        <h5 class="mb-3">Kelas: <?= htmlspecialchars($nama_kelas) ?></h5>
        
        <?php if ($alert) echo $alert; ?>
        
        <form method="GET" class="card card-body mb-4">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="tahun_pelajaran_filter" class="form-label">Tahun Pelajaran</label>
                    <select class="form-select" id="tahun_pelajaran_filter" name="tahun_pelajaran">
                        <?php foreach ($tahun_options as $tahun_option): ?>
                        <option value="<?= htmlspecialchars($tahun_option, ENT_QUOTES, 'UTF-8') ?>" <?= $tahun_pelajaran === $tahun_option ? 'selected' : '' ?>><?= htmlspecialchars($tahun_option, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="semester_filter" class="form-label">Semester</label>
                    <select class="form-select" id="semester_filter" name="semester">
                        <?php foreach ($semester_list as $sem): ?>
                        <option value="<?= htmlspecialchars($sem, ENT_QUOTES, 'UTF-8') ?>" <?= $selected_semester === $sem ? 'selected' : '' ?>>Semester <?= htmlspecialchars($sem, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-filter me-2"></i>Tampilkan Siswa</button>
                </div>
            </div>
        </form>

        <div class="card mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0">Daftar Siswa - Semester <?= htmlspecialchars($selected_semester, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($tahun_pelajaran, ENT_QUOTES, 'UTF-8') ?>)</h5>
                <span class="badge bg-primary-subtle text-primary"><?= count($siswa_list) ?> siswa &bull; <?= count($mapel_list) ?> mapel</span>
            </div>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th style="width: 70px;">No</th>
                            <th>Nama Siswa</th>
                            <th>Nilai Terisi</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($siswa_list)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada siswa di kelas ini.</td></tr>
                        <?php else: ?>
                        <?php foreach ($siswa_list as $index => $siswa):
                            $nilai_terisi = 0;
                            foreach ($mapel_list as $mapel) {
                                if (isset($existing_nilai[$siswa['id_siswa']][$mapel['id_mapel']][$selected_semester]) && $existing_nilai[$siswa['id_siswa']][$mapel['id_mapel']][$selected_semester] !== '') {
                                    $nilai_terisi++;
                                }
                            }
                            $lihat_nilai_url = '?' . http_build_query([
                                'semester' => $selected_semester,
                                'tahun_pelajaran' => $tahun_pelajaran,
                                'siswa' => (int)$siswa['id_siswa']
                            ]) . '#form-nilai';
                            $is_active_row = ((int)$siswa['id_siswa'] === $selected_siswa_id);
                        ?>
                        <tr class="<?= $is_active_row ? 'table-primary' : '' ?>">
                            <td><?= $index + 1 ?></td>
                            <td>
                                <strong><?= htmlspecialchars($siswa['nama_siswa'], ENT_QUOTES, 'UTF-8') ?></strong>
                                <?php if (!empty($siswa['nis'])): ?>
                                    <div class="small text-muted">NIS: <?= htmlspecialchars($siswa['nis'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= ($nilai_terisi === count($mapel_list) && count($mapel_list) > 0) ? 'bg-success' : ($nilai_terisi > 0 ? 'bg-warning text-dark' : 'bg-secondary') ?>">
                                    <?= $nilai_terisi ?> / <?= count($mapel_list) ?> mapel
                                </span>
                            </td>
                            <td class="text-end">
                                <a href="<?= htmlspecialchars($lihat_nilai_url, ENT_QUOTES, 'UTF-8') ?>" class="btn <?= $is_active_row ? 'btn-primary' : 'btn-outline-primary' ?> btn-sm">
                                    <i class="fas fa-edit me-1"></i><?= $is_active_row ? 'Sedang Diedit' : 'Input / Perbaiki Nilai' ?>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($mapel_error): ?>
        <div class="alert alert-danger">
            Daftar mata pelajaran untuk kelas ini gagal dimuat. Silakan coba lagi atau hubungi administrator.
        </div>
        <?php elseif (empty($mapel_list)): ?>
        <div class="alert alert-warning">
            Belum ada mata pelajaran yang dikonfigurasi untuk kelas <?= htmlspecialchars($nama_kelas, ENT_QUOTES, 'UTF-8') ?>.
            Silakan atur mapel pada menu pengaturan mapel per tingkat kelas.
        </div>
        <?php endif; ?>

        <?php if ($selected_siswa): ?>
        <section class="card shadow-sm" id="form-nilai">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0">Nilai Semua Mata Pelajaran</h5>
                    <small><?= htmlspecialchars($selected_siswa['nama_siswa'], ENT_QUOTES, 'UTF-8') ?> &middot; Semester <?= htmlspecialchars($selected_semester, ENT_QUOTES, 'UTF-8') ?> &middot; <?= htmlspecialchars($tahun_pelajaran, ENT_QUOTES, 'UTF-8') ?></small>
                </div>
                <div class="d-flex gap-1">
                    <?php if ($prev_siswa): ?>
                        <a href="?<?= htmlspecialchars(http_build_query(['semester' => $selected_semester, 'tahun_pelajaran' => $tahun_pelajaran, 'siswa' => (int)$prev_siswa['id_siswa']]), ENT_QUOTES, 'UTF-8') ?>#form-nilai" class="btn btn-light btn-sm" title="Siswa Sebelumnya: <?= htmlspecialchars($prev_siswa['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>">
                            <i class="fas fa-chevron-left me-1"></i>Sebelumnya
                        </a>
                    <?php endif; ?>
                    <?php if ($next_siswa): ?>
                        <a href="?<?= htmlspecialchars(http_build_query(['semester' => $selected_semester, 'tahun_pelajaran' => $tahun_pelajaran, 'siswa' => (int)$next_siswa['id_siswa']]), ENT_QUOTES, 'UTF-8') ?>#form-nilai" class="btn btn-light btn-sm" title="Siswa Berikutnya: <?= htmlspecialchars($next_siswa['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>">
                            Berikutnya<i class="fas fa-chevron-right ms-1"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <form method="POST">
                <input type="hidden" name="id_siswa" value="<?= (int)$selected_siswa['id_siswa'] ?>">
                <input type="hidden" name="semester" value="<?= htmlspecialchars($selected_semester, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="tahun_pelajaran" value="<?= htmlspecialchars($tahun_pelajaran, ENT_QUOTES, 'UTF-8') ?>">
                <div class="px-3 pt-3 pb-2 bg-light border-bottom small text-muted">
                    <i class="fas fa-info-circle text-primary me-1"></i>
                    Masukkan nilai <strong>0–100</strong> (mendukung bilangan bulat maupun desimal, mis. <code>85</code> atau <code>85.5</code>). Kosongkan kolom nilai lalu klik <strong>Simpan</strong> jika ingin menghapus nilai yang sudah tersimpan.
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 70px;">No</th>
                                <th>Mata Pelajaran</th>
                                <th style="width: 210px;" class="text-center">Nilai Semester <?= htmlspecialchars($selected_semester, ENT_QUOTES, 'UTF-8') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($mapel_list)): ?>
                            <tr><td colspan="3" class="text-center text-muted py-4">Belum ada mata pelajaran.</td></tr>
                            <?php else: ?>
                            <?php foreach ($mapel_list as $index => $mapel):
                                $nilai_raw_db = $existing_nilai[$selected_siswa_id][$mapel['id_mapel']][$selected_semester] ?? '';
                                $nilai_tampil = $formatNilaiInput($nilai_raw_db);
                                $mid_int = (int)$mapel['id_mapel'];
                            ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td><?= htmlspecialchars($mapel['nama_mapel'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <div class="d-flex justify-content-center align-items-center gap-1">
                                        <input type="number"
                                               id="nilai_mapel_<?= $mid_int ?>"
                                               class="form-control form-control-sm nilai-input"
                                               name="nilai[<?= $mid_int ?>]"
                                               value="<?= htmlspecialchars($nilai_tampil, ENT_QUOTES, 'UTF-8') ?>"
                                               min="0" max="100" step="any"
                                               placeholder="-"
                                               aria-label="Nilai <?= htmlspecialchars($mapel['nama_mapel'], ENT_QUOTES, 'UTF-8') ?>">
                                        <?php if ($nilai_tampil !== ''): ?>
                                            <button type="button" class="btn btn-outline-danger btn-sm" title="Kosongkan nilai mapel ini" onclick="kosongkanNilai(<?= $mid_int ?>)">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-body d-flex flex-wrap gap-2">
                    <button type="submit" name="simpan_nilai" value="1" class="btn btn-primary" <?= empty($mapel_list) ? 'disabled' : '' ?>>
                        <i class="fas fa-save me-2"></i>Simpan Perubahan Nilai
                    </button>
                    <a href="?<?= htmlspecialchars(http_build_query(['semester' => $selected_semester, 'tahun_pelajaran' => $tahun_pelajaran]), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-secondary">Tutup</a>
                </div>
            </form>
        </section>
        <?php endif; ?>

        <div class="mt-3">
            <a href="index.php" class="btn btn-secondary"><i class="fas fa-arrow-left me-2"></i>Kembali</a>
        </div>
        </div>
        </main>
    </div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() {
    var sb = document.getElementById('sidebar');
    var ov = document.getElementById('sidebarOverlay');
    var btn = document.getElementById('sidebarToggleButton');
    if (sb) sb.classList.toggle('active');
    if (ov) ov.classList.toggle('active');
    if (btn && sb) btn.setAttribute('aria-expanded', sb.classList.contains('active') ? 'true' : 'false');
}
function closeSidebar() {
    var sb = document.getElementById('sidebar');
    var ov = document.getElementById('sidebarOverlay');
    var btn = document.getElementById('sidebarToggleButton');
    if (sb) sb.classList.remove('active');
    if (ov) ov.classList.remove('active');
    if (btn) btn.setAttribute('aria-expanded', 'false');
}
function kosongkanNilai(idMapel) {
    var inp = document.getElementById('nilai_mapel_' + idMapel);
    if (inp) {
        inp.value = '';
        inp.focus();
    }
}
</script>
</body>
</html>

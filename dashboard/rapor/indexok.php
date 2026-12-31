<?php
session_start();
// Matikan error reporting yang mencetak output (untuk menghindari HTTP ERROR 500 di cloud)
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/capaian_helper.php';

// Cek login dan role (hanya walas dan admin, konsisten dengan cetak.php)
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['walas', 'admin'], true)) {
    header('Location: ../../login.php');
    exit;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// --- Inisialisasi input (GET) ---
$selected_tahun    = isset($_GET['tahun_pelajaran']) ? trim($_GET['tahun_pelajaran']) : '';
$selected_semester = isset($_GET['semester']) ? (int) $_GET['semester'] : 1;
$selected_kelas    = isset($_GET['kelas']) ? (int) $_GET['kelas'] : 0;
$selected_id_mapel = isset($_GET['id_mapel']) ? (int) $_GET['id_mapel'] : 0;
$msg               = isset($_GET['msg']) ? $_GET['msg'] : '';
$msg_type          = isset($_GET['msg_type']) && $_GET['msg_type'] === 'danger' ? 'danger' : 'success';

// ============================================================
// Proses simpan absensi (POST)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_absensi'])) {
    // Validasi CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        header('Location: index.php?msg=' . urlencode('Sesi tidak valid, silakan coba lagi.') . '&msg_type=danger');
        exit;
    }

    $tahun_pelajaran = isset($_POST['tahun_pelajaran']) ? trim($_POST['tahun_pelajaran']) : '';
    $semester        = isset($_POST['semester']) ? (int) $_POST['semester'] : 0;
    $kelas           = isset($_POST['kelas']) ? (int) $_POST['kelas'] : 0;
    $id_mapel_kirim  = isset($_POST['id_mapel']) ? (int) $_POST['id_mapel'] : 0;
    $sakit_list      = isset($_POST['sakit']) && is_array($_POST['sakit']) ? $_POST['sakit'] : [];
    $izin_list       = isset($_POST['izin']) && is_array($_POST['izin']) ? $_POST['izin'] : [];
    $alfa_list       = isset($_POST['alfa']) && is_array($_POST['alfa']) ? $_POST['alfa'] : [];

    $pesan   = 'Data tidak lengkap, absensi tidak disimpan.';
    $tipe    = 'danger';

    if ($tahun_pelajaran !== '' && $semester > 0 && $kelas > 0 && !empty($sakit_list)) {
        $gagal = 0;
        $conn->begin_transaction();
        foreach ($sakit_list as $id_siswa => $nilai_sakit) {
            $id_siswa = (int) $id_siswa;
            if ($id_siswa <= 0) {
                continue;
            }
            $sakit = max(0, (int) $nilai_sakit);
            $izin  = isset($izin_list[$id_siswa]) ? max(0, (int) $izin_list[$id_siswa]) : 0;
            $alfa  = isset($alfa_list[$id_siswa]) ? max(0, (int) $alfa_list[$id_siswa]) : 0;

            // INSERT ... ON DUPLICATE KEY UPDATE memakai UNIQUE KEY
            // (id_siswa, tahun_pelajaran, semester) -> tidak perlu cek-then-insert
            $stmt = $conn->prepare(
                "INSERT INTO absensi_override (id_siswa, tahun_pelajaran, semester, sakit, izin, alfa)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE sakit = VALUES(sakit), izin = VALUES(izin), alfa = VALUES(alfa)"
            );
            if (!$stmt) {
                $gagal++;
                continue;
            }
            $stmt->bind_param('isiiii', $id_siswa, $tahun_pelajaran, $semester, $sakit, $izin, $alfa);
            if (!$stmt->execute()) {
                $gagal++;
            }
            $stmt->close();
        }

        if ($gagal === 0) {
            $conn->commit();
            $pesan = 'Semua absensi berhasil disimpan.';
            $tipe  = 'success';
        } else {
            $conn->rollback();
            $pesan = "Gagal menyimpan $gagal data absensi. Perubahan dibatalkan.";
            $tipe  = 'danger';
        }
    }

    $redirect_params = [
        'tampil'          => 1,
        'tahun_pelajaran' => $tahun_pelajaran,
        'semester'        => $semester,
        'kelas'           => $kelas,
        'msg'             => $pesan,
        'msg_type'        => $tipe,
    ];
    if ($id_mapel_kirim > 0) {
        $redirect_params['id_mapel'] = $id_mapel_kirim;
    }
    header('Location: index.php?' . http_build_query($redirect_params));
    exit;
}

// ============================================================
// Data dropdown
// ============================================================
$list_tahun = $conn->query("SELECT DISTINCT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
$list_kelas = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas");

// Tahun ajaran aktif bila belum dipilih
if ($selected_tahun === '') {
    $tahun_aktif = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
    if ($tahun_aktif && $tahun_aktif->num_rows > 0) {
        $selected_tahun = $tahun_aktif->fetch_assoc()['tahun_ajaran'];
    }
}

// ============================================================
// Data halaman
// ============================================================
$siswa_list           = [];
$mapel_list           = [];
$filtered_mapel_list  = [];
$capaian_mapel        = [];
$absensi_list         = [];
$nama_kelas_terpilih  = '';
$tingkat_kelas        = '';
$group_key            = '';

$tampilkan = isset($_GET['tampil']) && $selected_kelas > 0 && $selected_tahun !== '';

if ($tampilkan) {
    // 1) Nama kelas + tingkat + group_key (SATU query saja)
    $kelas_stmt = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
    $kelas_stmt->bind_param("i", $selected_kelas);
    $kelas_stmt->execute();
    $kelas_row = $kelas_stmt->get_result()->fetch_assoc();
    $kelas_stmt->close();

    if ($kelas_row) {
        $nama_kelas_terpilih = $kelas_row['nama_kelas'];
        if (preg_match('/^(x|xi|xii)-(.+?)\d*$/i', $nama_kelas_terpilih, $matches)) {
            $tingkat_kelas = strtoupper($matches[1]);          // X, XI, XII
            $group_key     = $tingkat_kelas . '-' . strtoupper($matches[2]); // contoh: XI-TE
        }
    }

    // 2) Daftar mapel sesuai group_key (hanya mapel yang sudah di-mapping di mapel_tingkat_jurusan)
    $mapel_list = []; // Pastikan selalu diinisialisasi
    if ($group_key !== '') {
        $mapel_stmt = $conn->prepare(
            "SELECT m.id_mapel, m.nama_mapel
             FROM mapel_tingkat_jurusan mtj
             JOIN mapel m ON mtj.id_mapel = m.id_mapel
             WHERE mtj.group_key = ?
             ORDER BY mtj.urutan ASC, m.nama_mapel"
        );
        if ($mapel_stmt) { // Tambahkan pengecekan jika prepare berhasil
            $mapel_stmt->bind_param("s", $group_key);
            $mapel_stmt->execute();
            $mapel_result = $mapel_stmt->get_result();
            while ($row = $mapel_result->fetch_assoc()) {
                $mapel_list[] = $row;
            }
            $mapel_stmt->close();
        }
    }

    // 3) Capaian kompetensi sesuai tingkat (1 query, dikelompokkan per id_mapel)
    if ($tingkat_kelas !== '') {
        $capaian_stmt = $conn->prepare(
            "SELECT id_mapel, kategori, keterangan
             FROM mapel_capaian_kompetensi
             WHERE tingkat_kelas = ?
             ORDER BY id_mapel, kategori ASC, urutan ASC"
        );
        $capaian_stmt->bind_param("s", $tingkat_kelas);
        $capaian_stmt->execute();
        $capaian_result = $capaian_stmt->get_result();
        while ($row = $capaian_result->fetch_assoc()) {
            $capaian_mapel[$row['id_mapel']][] = $row;
        }
        $capaian_stmt->close();
    }

    // 4) Filter mapel yang ditampilkan bila dipilih dari dropdown
    if ($selected_id_mapel > 0 && !empty($mapel_list)) {
        foreach ($mapel_list as $mapel) {
            if ((int) $mapel['id_mapel'] === $selected_id_mapel) {
                $filtered_mapel_list[] = $mapel;
                break;
            }
        }
    }

    // 5) Daftar siswa kelas
    $query_siswa = $conn->prepare("SELECT id_siswa, nama_siswa FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa");
    $query_siswa->bind_param("i", $selected_kelas);
    $query_siswa->execute();
    $result_siswa = $query_siswa->get_result();
    while ($row = $result_siswa->fetch_assoc()) {
        $siswa_list[] = $row;
    }
    $query_siswa->close();

    // 6) Absensi (override + harian) dalam satu agregasi
    $absensi_list = hitung_absensi_kelas($conn, $siswa_list, $selected_tahun, $selected_semester);
}

// Jumlah kolom capaian yang benar-benar tampil (maks 1 mapel terfilter, else 1 placeholder)
$jumlah_kolom_capaian = !empty($filtered_mapel_list) ? count($filtered_mapel_list) : 1;
// No, Nama, Sakit, Izin, Alfa (5) + capaian + Aksi (1)
$jumlah_kolom_total = 6 + $jumlah_kolom_capaian;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>e-Rapor - Epoin 2025</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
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
                        <a class="nav-link active" href="../admin.php">
                            <i class="bi bi-arrow-left"></i> Kembali ke Dashboard Admin
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <?php if ($msg !== ''): ?>
        <div class="alert alert-<?= $msg_type ?> alert-dismissible fade show" role="alert">
            <i class="bi <?= $msg_type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?>"></i>
            <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>

        <h2 class="mb-4">Data e-Rapor Siswa</h2>

        <!-- Filter Section -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Tahun Pelajaran</label>
                        <select name="tahun_pelajaran" class="form-select">
                            <?php if ($list_tahun && $list_tahun->num_rows > 0):
                                $list_tahun->data_seek(0);
                                while ($t = $list_tahun->fetch_assoc()): ?>
                            <option value="<?= htmlspecialchars($t['tahun_ajaran']) ?>" <?= $selected_tahun == $t['tahun_ajaran'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($t['tahun_ajaran']) ?>
                            </option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Semester</label>
                        <select name="semester" class="form-select">
                            <option value="1" <?= $selected_semester == 1 ? 'selected' : '' ?>>Semester 1</option>
                            <option value="2" <?= $selected_semester == 2 ? 'selected' : '' ?>>Semester 2</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Kelas</label>
                        <select name="kelas" class="form-select">
                            <option value="0">Pilih Kelas</option>
                            <?php if ($list_kelas && $list_kelas->num_rows > 0):
                                $list_kelas->data_seek(0);
                                while ($k = $list_kelas->fetch_assoc()): ?>
                            <option value="<?= (int) $k['id_kelas'] ?>" <?= $selected_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['nama_kelas']) ?>
                            </option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-3 align-self-end">
                        <div class="d-grid gap-2 d-md-flex justify-content-md-start">
                            <button type="submit" name="tampil" value="1" class="btn btn-primary flex-fill">Tampil</button>
                            <div class="btn-group flex-fill" role="group">
                                <a href="input_nilai_massal.php" class="btn btn-success">Input Nilai</a>
                                <a href="input_catatan_walas.php" class="btn btn-warning">Catatan Walas</a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
<!-- Hasil: hanya tampil bila tombol Tampil ditekan & kelas dipilih -->
        <?php if ($tampilkan): ?>
        <div class="card mt-4">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="card-title mb-0">Daftar Siswa - Kelas <?= htmlspecialchars($nama_kelas_terpilih) ?></h5>
                <div class="d-flex gap-2">
                    <a href="cetak_semua_rapor.php?<?= htmlspecialchars(http_build_query([
                        'tahun_pelajaran' => $selected_tahun,
                        'semester'        => $selected_semester,
                        'kelas'           => $selected_kelas,
                    ])) ?>" class="btn btn-primary">Cetak Semua Rapor</a>
                    <a href="cetak_semua_biodata.php?<?= htmlspecialchars(http_build_query([
                        'tahun_pelajaran' => $selected_tahun,
                        'semester'        => $selected_semester,
                        'kelas'           => $selected_kelas,
                    ])) ?>" class="btn btn-warning">Cetak Semua Biodata</a>
                </div>
            </div>
            <div class="card-body">

                <!-- Toolbar filter mapel (form GET TERSENDIRI, di luar form simpan absensi) -->
                <?php if (!empty($mapel_list)): ?>
                <form method="GET" class="row g-2 align-items-center mb-3">
                    <input type="hidden" name="tahun_pelajaran" value="<?= htmlspecialchars($selected_tahun) ?>">
                    <input type="hidden" name="semester" value="<?= (int) $selected_semester ?>">
                    <input type="hidden" name="kelas" value="<?= (int) $selected_kelas ?>">
                    <input type="hidden" name="tampil" value="1">
                    <div class="col-auto">
                        <label class="col-form-label fw-bold">Tampilkan Capaian Mapel:</label>
                    </div>
                    <div class="col-md-5">
                        <select name="id_mapel" class="form-select" onchange="this.form.submit()">
                            <option value="">-- Pilih Mapel --</option>
                            <?php foreach ($mapel_list as $mapel):
                                $punya_capaian = isset($capaian_mapel[$mapel['id_mapel']]);
                            ?>
                            <option value="<?= (int) $mapel['id_mapel'] ?>" <?= $selected_id_mapel == $mapel['id_mapel'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($mapel['nama_mapel']) ?><?= $punya_capaian ? '' : ' (belum ada capaian)' ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <?php if ($selected_id_mapel > 0): ?>
                        <a href="index.php?<?= htmlspecialchars(http_build_query([
                            'tahun_pelajaran' => $selected_tahun,
                            'semester'        => $selected_semester,
                            'kelas'           => $selected_kelas,
                            'tampil'          => 1,
                        ])) ?>" class="btn btn-outline-secondary btn-sm">Reset filter</a>
                        <?php endif; ?>
                    </div>
                </form>
                <?php else: ?>
                <div class="alert alert-warning mb-3">
                    <strong>Peringatan:</strong> Belum ada mata pelajaran yang di-mapping untuk kelas ini. Silakan mapping mapel terlebih dahulu di <a href="../../pages/data_pelajaran.php" target="_blank">halaman Data Pelajaran</a>.
                </div>
                <?php endif; ?>

                <!-- SATU form POST untuk seluruh tabel (name array per baris) -->
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="tahun_pelajaran" value="<?= htmlspecialchars($selected_tahun) ?>">
                    <input type="hidden" name="semester" value="<?= (int) $selected_semester ?>">
                    <input type="hidden" name="kelas" value="<?= (int) $selected_kelas ?>">
                    <input type="hidden" name="id_mapel" value="<?= (int) $selected_id_mapel ?>">

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped align-middle">
                            <thead>
                                <tr>
                                    <th style="width:48px">No</th>
                                    <th>Nama Siswa</th>
                                    <th style="width:92px">Sakit<br><small class="fw-normal text-muted">(hari)</small></th>
                                    <th style="width:92px">Izin<br><small class="fw-normal text-muted">(hari)</small></th>
                                    <th style="width:92px">Alfa<br><small class="fw-normal text-muted">(hari)</small></th>
                                    <th>
                                        Capaian Kompetensi
                                        <?php if (!empty($filtered_mapel_list)): ?>
                                        <div class="fw-normal small text-muted"><?= htmlspecialchars($filtered_mapel_list[0]['nama_mapel']) ?></div>
                                        <?php endif; ?>
                                    </th>
                                    <th style="width:150px">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($siswa_list)): ?>
                                    <?php $no = 1; foreach ($siswa_list as $siswa):
                                        $id_siswa = (int) $siswa['id_siswa'];
                                        $absensi  = isset($absensi_list[$id_siswa]) ? $absensi_list[$id_siswa] : ['sakit' => 0, 'izin' => 0, 'alfa' => 0];
                                    ?>
                                    <tr>
                                        <td><?= $no++ ?></td>
                                        <td><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                                        <td><input type="number" class="form-control form-control-sm" name="sakit[<?= $id_siswa ?>]" min="0" value="<?= (int) $absensi['sakit'] ?>" style="width:80px"></td>
                                        <td><input type="number" class="form-control form-control-sm" name="izin[<?= $id_siswa ?>]" min="0" value="<?= (int) $absensi['izin'] ?>" style="width:80px"></td>
                                        <td><input type="number" class="form-control form-control-sm" name="alfa[<?= $id_siswa ?>]" min="0" value="<?= (int) $absensi['alfa'] ?>" style="width:80px"></td>
                                        <td>
                                            <?php if (!empty($filtered_mapel_list)):
                                                foreach ($filtered_mapel_list as $mapel):
                                                    $teks_capaian = isset($capaian_mapel[$mapel['id_mapel']])
                                                        ? format_capaian_text($capaian_mapel[$mapel['id_mapel']])
                                                        : '';
                                                    if ($teks_capaian !== ''): ?>
                                                        <small class="text-start d-block"><?= $teks_capaian ?></small>
                                                    <?php else: ?>
                                                        <small class="text-muted">Belum ada data capaian</small>
                                                    <?php endif;
                                                endforeach;
                                            else: ?>
                                                <small class="text-muted">Pilih mata pelajaran pada filter di atas untuk menampilkan capaian.</small>
                                            <?php endif; ?>
                                        </td>
                                        <td style="min-width: 350px; white-space: nowrap;">
                                            <div class="d-flex gap-1 flex-wrap" style="justify-content: flex-start; align-items: center;">
                                                <a href="cetak.php?<?= htmlspecialchars(http_build_query([
                                                    'id_siswa'        => $id_siswa,
                                                    'tahun_pelajaran' => $selected_tahun,
                                                    'semester'        => $selected_semester,
                                                    'kelas'           => $selected_kelas,
                                                ])) ?>" class="btn btn-info btn-sm" target="_blank">Cetak Rapor</a>
                                                <a href="cetak_biodata.php?<?= htmlspecialchars(http_build_query([
                                                    'id_siswa'        => $id_siswa,
                                                    'tahun_pelajaran' => $selected_tahun,
                                                    'semester'        => $selected_semester,
                                                    'kelas'           => $selected_kelas,
                                                ])) ?>" class="btn btn-warning btn-sm" target="_blank">Cetak Biodata</a>
                                                <a href="cetak_cover.php?<?= htmlspecialchars(http_build_query([
                                                    'id_siswa'        => $id_siswa,
                                                    'tahun_pelajaran' => $selected_tahun,
                                                    'semester'        => $selected_semester,
                                                    'kelas'           => $selected_kelas,
                                                ])) ?>" class="btn btn-secondary btn-sm" target="_blank">Cetak Cover</a>
                                                <a href="cetak_pkl.php?<?= htmlspecialchars(http_build_query([
                                                    'id_siswa'        => $id_siswa,
                                                    'tahun_pelajaran' => $selected_tahun,
                                                    'semester'        => $selected_semester,
                                                    'kelas'           => $selected_kelas,
                                                ])) ?>" class="btn btn-success btn-sm" target="_blank">Cetak PKL</a>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="<?= (int) $jumlah_kolom_total ?>" class="text-center">Tidak ada siswa yang ditemukan untuk kelas yang dipilih.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (!empty($siswa_list)): ?>
                    <div class="d-flex justify-content-end mt-3">
                        <button type="submit" name="simpan_absensi" value="1" class="btn btn-success">
                            <i class="bi bi-save"></i> Simpan Semua Absensi
                        </button>
                    </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
        <?php endif; ?>

    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
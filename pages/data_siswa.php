<?php
include '../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Ambil parameter filter & pagination lebih awal agar redirect POST tetap mempertahankan filter aktif
$limit = isset($_GET['limit']) ? min(max(1, (int)$_GET['limit']), 500) : 50;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$filter_kelas = isset($_GET['filter_kelas']) ? (int)$_GET['filter_kelas'] : 0;
$filter_tingkat = isset($_GET['filter_tingkat']) ? trim((string)$_GET['filter_tingkat']) : '';
$filter_jurusan = isset($_GET['filter_jurusan']) ? (int)$_GET['filter_jurusan'] : 0;
$search_q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$offset = ($page - 1) * $limit;

$build_redirect_url = function ($include_page = true) use ($page, $limit, $filter_kelas, $filter_tingkat, $filter_jurusan, $search_q) {
    $q = ['limit' => $limit];
    if ($include_page && $page > 1) $q['page'] = $page;
    if ($filter_kelas > 0) $q['filter_kelas'] = $filter_kelas;
    if ($filter_tingkat !== '') $q['filter_tingkat'] = $filter_tingkat;
    if ($filter_jurusan > 0) $q['filter_jurusan'] = $filter_jurusan;
    if ($search_q !== '') $q['q'] = $search_q;
    return 'data_siswa.php?' . http_build_query($q);
};

// PROSES RESET SISWA (HAPUS STATUS AKUN & USERNAME DI tb_user)
if (isset($_POST['reset_siswa']) && isset($_POST['id_siswa'])) {
    $id_siswa = (int)$_POST['id_siswa'];

    $cek_stmt = $conn->prepare("SELECT u.id_user, u.username, u.level, s.nama_siswa FROM tb_user u LEFT JOIN tb_siswa s ON s.id_siswa = u.id_siswa WHERE u.id_siswa = ? LIMIT 1");
    if ($cek_stmt) {
        $cek_stmt->bind_param("i", $id_siswa);
        $cek_stmt->execute();
        $user_row = $cek_stmt->get_result()->fetch_assoc();
        $cek_stmt->close();

        if (!$user_row) {
            $_SESSION['flash_message'] = "ℹ️ Siswa ini belum memiliki akun / username yang perlu direset.";
            $_SESSION['flash_type'] = "info";
        } else {
            $del_stmt = $conn->prepare("DELETE FROM tb_user WHERE id_siswa = ?");
            $del_stmt->bind_param("i", $id_siswa);
            if ($del_stmt->execute()) {
                $nama_lbl = htmlspecialchars($user_row['nama_siswa'] ?? ('ID ' . $id_siswa), ENT_QUOTES, 'UTF-8');
                $uname_lbl = htmlspecialchars($user_row['username'] ?? '-', ENT_QUOTES, 'UTF-8');
                $_SESSION['flash_message'] = "✅ Status akun &amp; username siswa <strong>{$nama_lbl}</strong> (<code>{$uname_lbl}</code>) berhasil direset. Silakan klik <strong>Generate User</strong> untuk membuat username baru.";
                $_SESSION['flash_type'] = "success";
            } else {
                $_SESSION['flash_message'] = "❌ Gagal mereset status akun siswa: " . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8');
                $_SESSION['flash_type'] = "danger";
            }
            $del_stmt->close();
        }
    }

    header("Location: " . $build_redirect_url(true));
    exit;
}

// PROSES GENERATE USER SISWA (SINGLE)
if (isset($_POST['generate_user']) && isset($_POST['id_siswa'])) {
    $id_siswa = (int)$_POST['id_siswa'];
    
    // Cek apakah user sudah ada untuk id_siswa ini, termasuk levelnya
    $check_stmt = $conn->prepare("SELECT level FROM tb_user WHERE id_siswa = ?");
    $check_stmt->bind_param("i", $id_siswa);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $user = $check_result->fetch_assoc();
        if ($user['level'] == 'km') {
            $_SESSION['flash_message'] = "⚠️ Siswa ini sudah memiliki akun sebagai KM, tidak bisa digenerate ulang.";
        } else {
            $_SESSION['flash_message'] = "⚠️ Siswa ini sudah memiliki akun siswa di sistem.";
        }
        $_SESSION['flash_type'] = "warning";
    } else {
        // Ambil data siswa untuk membuat username
        $siswa_stmt = $conn->prepare("SELECT nama_siswa, nis FROM tb_siswa WHERE id_siswa = ?");
        $siswa_stmt->bind_param("i", $id_siswa);
        $siswa_stmt->execute();
        $siswa = $siswa_stmt->get_result()->fetch_assoc();
        
        if ($siswa) {
            // Username = NIS sesuai permintaan
            $username = $siswa['nis'];
            
            // Cek apakah username sudah ada, jika ya tambahkan angka
            $counter = 1;
            $original_username = $username;
            $username_check = $conn->prepare("SELECT id_user FROM tb_user WHERE username = ? LIMIT 1");
            while ($username_check) {
                $username_check->bind_param("s", $username);
                $username_check->execute();
                if ($username_check->get_result()->num_rows == 0) break;
                $username = $original_username . $counter++;
            }
            if ($username_check) $username_check->close();
            
            // Password = siswa + 3 digit terakhir NIS sesuai permintaan
            $password = "siswa" . substr($siswa['nis'], -3);
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Insert ke tb_user sebagai level 'siswa'
            $insert_stmt = $conn->prepare("INSERT INTO tb_user (username, password, level, id_siswa, nama_user) VALUES (?, ?, 'siswa', ?, ?)");
            $insert_stmt->bind_param("ssis", $username, $hashed_password, $id_siswa, $siswa['nama_siswa']);
            
            if ($insert_stmt->execute()) {
                $_SESSION['flash_message'] = "User berhasil dibuat! Username: {$username}, Password: {$password}";
                $_SESSION['flash_type'] = "success";
            } else {
                $_SESSION['flash_message'] = "Gagal membuat user: " . $conn->error;
                $_SESSION['flash_type'] = "danger";
            }
            $insert_stmt->close();
        }
        $siswa_stmt->close();
    }
    $check_stmt->close();
    
    // Redirect kembali ke halaman ini dengan parameter yang sama
    header("Location: " . $build_redirect_url(true));
    exit;
}

// PROSES BULK GENERATE USER SISWA (dioptimasi: prepare statement di luar loop)
if (isset($_POST['bulk_generate_users']) && isset($_POST['id_siswa_array']) && is_array($_POST['id_siswa_array'])) {
    $success_count = 0;
    $skipped_km_count = 0;
    $skipped_siswa_count = 0;
    $error_list = [];

    $check_stmt     = $conn->prepare("SELECT level FROM tb_user WHERE id_siswa = ? LIMIT 1");
    $siswa_stmt     = $conn->prepare("SELECT nama_siswa, nis FROM tb_siswa WHERE id_siswa = ? LIMIT 1");
    $username_check = $conn->prepare("SELECT id_user FROM tb_user WHERE username = ? LIMIT 1");
    $insert_stmt    = $conn->prepare("INSERT INTO tb_user (username, password, level, id_siswa, nama_user) VALUES (?, ?, 'siswa', ?, ?)");

    if ($check_stmt && $siswa_stmt && $username_check && $insert_stmt) {
        foreach ($_POST['id_siswa_array'] as $id_siswa_raw) {
            $id_siswa = (int)$id_siswa_raw;
            if ($id_siswa <= 0) continue;

            $check_stmt->bind_param("i", $id_siswa);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();

            if ($check_result->num_rows > 0) {
                $user = $check_result->fetch_assoc();
                if ($user['level'] == 'km') {
                    $skipped_km_count++;
                } else {
                    $skipped_siswa_count++;
                }
                continue;
            }

            $siswa_stmt->bind_param("i", $id_siswa);
            $siswa_stmt->execute();
            $siswa = $siswa_stmt->get_result()->fetch_assoc();

            if ($siswa) {
                $username = $siswa['nis'];
                $counter = 1;
                $original_username = $username;
                while (true) {
                    $username_check->bind_param("s", $username);
                    $username_check->execute();
                    if ($username_check->get_result()->num_rows == 0) break;
                    $username = $original_username . $counter++;
                }

                $password = "siswa" . substr($siswa['nis'], -3);
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                $insert_stmt->bind_param("ssis", $username, $hashed_password, $id_siswa, $siswa['nama_siswa']);
                if ($insert_stmt->execute()) {
                    $success_count++;
                } else {
                    $error_list[] = "Gagal buat user untuk ID {$id_siswa}: " . $insert_stmt->error;
                }
            }
        }
    }
    if ($check_stmt) $check_stmt->close();
    if ($siswa_stmt) $siswa_stmt->close();
    if ($username_check) $username_check->close();
    if ($insert_stmt) $insert_stmt->close();

    $flash_msg = "✅ Bulk Generate Selesai! ";
    $flash_msg .= "<strong>{$success_count}</strong> akun siswa baru berhasil dibuat. ";
    $total_skipped = $skipped_km_count + $skipped_siswa_count;
    if ($total_skipped > 0) {
        $flash_msg .= "Total <strong>{$total_skipped}</strong> siswa dilewati: ";
        if ($skipped_km_count > 0) $flash_msg .= "<strong>{$skipped_km_count}</strong> sebagai KM, ";
        if ($skipped_siswa_count > 0) $flash_msg .= "<strong>{$skipped_siswa_count}</strong> sudah punya akun siswa.";
    }
    if (!empty($error_list)) $flash_msg .= " ⚠️ Error: " . implode(", ", $error_list);
    $_SESSION['flash_message'] = $flash_msg;
    $_SESSION['flash_type'] = $success_count > 0 ? "success" : "info";

    header("Location: " . $build_redirect_url(true));
    exit;
}

// =========================================================================
// OPTIMALISASI QUERY DATA SISWA:
// 1. COUNT(*) tanpa JOIN dapodik_siswa / tb_user (menghindari full scan O(N*M))
// 2. Query utama hanya mengambil kolom penting + LIMIT/OFFSET
// 3. Data tb_user, tb_kelas_km, dan dapodik_siswa (NISN) diambil secara batch
//    HANYA untuk baris siswa di halaman aktif (maks $limit baris)
// =========================================================================
$params = [];
$types = '';
$where_conditions = [];
$need_kelas_join = ($filter_jurusan > 0 || $filter_tingkat !== '');

if ($filter_kelas > 0) {
    $where_conditions[] = "s.id_kelas = ?";
    $params[] = $filter_kelas;
    $types .= 'i';
} elseif ($filter_jurusan > 0) {
    $where_conditions[] = "k.id_jurusan = ?";
    $params[] = $filter_jurusan;
    $types .= 'i';
}

if ($filter_tingkat !== '') {
    $where_conditions[] = "k.nama_kelas LIKE ?";
    $params[] = $filter_tingkat . '%';
    $types .= 's';
}

if ($search_q !== '') {
    $where_conditions[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ?)";
    $likeQ = '%' . $search_q . '%';
    $params[] = $likeQ;
    $params[] = $likeQ;
    $types .= 'ss';
}

$where_clause = !empty($where_conditions) ? (" WHERE " . implode(" AND ", $where_conditions)) : "";

// 1. Hitung total data siswa secara ringan
$count_from = $need_kelas_join
    ? "FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas"
    : "FROM tb_siswa s";
$sql_total = "SELECT COUNT(*) AS total $count_from $where_clause";
$stmt_total = $conn->prepare($sql_total);
if ($stmt_total === false) {
    die("Error preparing total query: " . htmlspecialchars($conn->error));
}
if (!empty($params)) {
    $stmt_total->bind_param($types, ...$params);
}
$stmt_total->execute();
$totalData = (int)($stmt_total->get_result()->fetch_assoc()['total'] ?? 0);
$totalPages = max(1, (int)ceil($totalData / $limit));
$stmt_total->close();

// 2. Ambil hanya baris siswa untuk halaman aktif (kolom spesifik, tanpa JOIN berat)
$sql_data = "SELECT s.id_siswa, s.nis, s.nisn AS nisn_siswa, s.nama_siswa, s.id_kelas, s.agama, s.foto_siswa, k.nama_kelas
             FROM tb_siswa s
             LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
             $where_clause
             ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
             LIMIT ? OFFSET ?";
$stmt_data = $conn->prepare($sql_data);
$data_params = $params;
$data_params[] = $limit;
$data_params[] = $offset;
$data_types = $types . 'ii';
$stmt_data->bind_param($data_types, ...$data_params);
$stmt_data->execute();
$res_siswa = $stmt_data->get_result();

$siswa_rows = [];
$page_siswa_ids = [];
$nis_need_dapodik = [];
while ($r = $res_siswa->fetch_assoc()) {
    $sid = (int)$r['id_siswa'];
    $r['is_km']    = 0;
    $r['username'] = null;
    $r['level']    = null;
    $r['nisn']     = trim((string)($r['nisn_siswa'] ?? ''));
    $siswa_rows[$sid] = $r;
    $page_siswa_ids[] = $sid;
    if ($r['nisn'] === '' && !empty($r['nis'])) {
        $nis_need_dapodik[] = trim((string)$r['nis']);
    }
}
$stmt_data->close();

// 3. Batch lookup untuk halaman aktif saja (3 query ringan berindeks / kecil)
if (!empty($page_siswa_ids)) {
    $in_ids = implode(',', $page_siswa_ids);

    // 3a. Status akun user (tb_user)
    if ($rU = @$conn->query("SELECT id_siswa, username, level FROM tb_user WHERE id_siswa IN ($in_ids)")) {
        while ($ru = $rU->fetch_assoc()) {
            $sid = (int)$ru['id_siswa'];
            if (isset($siswa_rows[$sid])) {
                $siswa_rows[$sid]['username'] = $ru['username'];
                $siswa_rows[$sid]['level']    = $ru['level'];
            }
        }
    }

    // 3b. Status KM (tb_kelas_km)
    if ($rKm = @$conn->query("SELECT DISTINCT id_siswa FROM tb_kelas_km WHERE id_siswa IN ($in_ids)")) {
        while ($rkm = $rKm->fetch_assoc()) {
            $sid = (int)$rkm['id_siswa'];
            if (isset($siswa_rows[$sid])) {
                $siswa_rows[$sid]['is_km'] = 1;
            }
        }
    }

    // 3c. Fallback NISN dari dapodik_siswa hanya untuk siswa yang belum punya nisn di tb_siswa
    $nis_need_dapodik = array_values(array_unique($nis_need_dapodik));
    if (!empty($nis_need_dapodik)) {
        $escaped_nis = array_map(function ($v) use ($conn) {
            return "'" . $conn->real_escape_string($v) . "'";
        }, $nis_need_dapodik);
        $in_nis = implode(',', $escaped_nis);
        $dp_nisn_map = [];
        if ($rDp = @$conn->query("SELECT nipd, nisn FROM dapodik_siswa WHERE nipd IN ($in_nis) AND nisn IS NOT NULL AND nisn != '' ORDER BY updated_at DESC, id_dapodik DESC")) {
            while ($rdp = $rDp->fetch_assoc()) {
                $k = trim((string)$rdp['nipd']);
                if (!isset($dp_nisn_map[$k])) {
                    $dp_nisn_map[$k] = $rdp['nisn'];
                }
            }
        }
        if (!empty($dp_nisn_map)) {
            foreach ($siswa_rows as $sid => $sr) {
                $k = trim((string)($sr['nis'] ?? ''));
                if ($sr['nisn'] === '' && $k !== '' && isset($dp_nisn_map[$k])) {
                    $siswa_rows[$sid]['nisn'] = $dp_nisn_map[$k];
                }
            }
        }
    }
}

// Ambil data kelas & jurusan untuk dropdown
$kelasList = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
$jurusanList = $conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan ASC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <title>Data Siswa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <style>
        .filter-section {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
<div class="container-fluid mt-4">
    <h3 class="mb-4">Data Siswa</h3>
    
    <!-- Flash Message -->
    <?php if (isset($_SESSION['flash_message'])): ?>
        <div class="alert alert-<?= htmlspecialchars($_SESSION['flash_type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
            <?= $_SESSION['flash_message'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
        endif;
    ?>

    <!-- Semua Elemen dalam 1 Baris Sejajar (Tanpa Nested Form) -->
     <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
         <!-- Bulk Generate Form -->
            <form method="POST" id="bulkForm" class="d-flex align-items-end">
                <button type="submit" name="bulk_generate_users" class="btn btn-warning btn-sm" 
                        onclick="return bulkGenerateConfirm()">
                    <i class="fas fa-users-cog"></i> Bulk Generate
                </button>
            </form>
         
         <!-- Filter Form -->
         <form method="GET" id="filterSiswaForm" class="d-flex flex-wrap align-items-end gap-2">
             <!-- Cari Nama / NIS -->
             <div class="d-flex flex-column">
                 <label for="search_q" class="form-label small mb-1">Cari Nama / NIS</label>
                 <input type="search" name="q" id="search_q" value="<?= htmlspecialchars($search_q) ?>" class="form-control form-control-sm" style="min-width: 170px;" placeholder="Nama atau NIS...">
             </div>

             <!-- Filter Tingkat -->
             <div class="d-flex flex-column">
                 <label for="filter_tingkat" class="form-label small mb-1">Tingkat</label>
                 <select name="filter_tingkat" id="filter_tingkat" class="form-select form-select-sm" style="min-width: 100px;">
                     <option value="">-- Semua --</option>
                     <option value="X" <?= ($filter_tingkat == 'X') ? 'selected' : '' ?>>X</option>
                     <option value="XI" <?= ($filter_tingkat == 'XI') ? 'selected' : '' ?>>XI</option>
                     <option value="XII" <?= ($filter_tingkat == 'XII') ? 'selected' : '' ?>>XII</option>
                 </select>
             </div>
             
             <!-- Filter Jurusan -->
             <div class="d-flex flex-column">
                 <label for="filter_jurusan" class="form-label small mb-1">Jurusan</label>
                 <select name="filter_jurusan" id="filter_jurusan" class="form-select form-select-sm" style="min-width: 150px;">
                     <option value="0">-- Semua Jurusan --</option>
                     <?php while ($j = $jurusanList->fetch_assoc()): ?>
                         <option value="<?= $j['id_jurusan'] ?>" <?= ($filter_jurusan == $j['id_jurusan']) ? 'selected' : '' ?>>
                             <?= htmlspecialchars($j['nama_jurusan']) ?>
                         </option>
                     <?php endwhile; ?>
                 </select>
             </div>
             
             <!-- Filter Kelas -->
             <div class="d-flex flex-column">
                 <label for="filter_kelas" class="form-label small mb-1">Kelas</label>
                 <select name="filter_kelas" id="filter_kelas" class="form-select form-select-sm" style="min-width: 120px;">
                     <option value="0">-- Semua Kelas --</option>
                     <?php 
                     $kelasList->data_seek(0);
                     while ($k = $kelasList->fetch_assoc()): ?>
                         <option value="<?= $k['id_kelas'] ?>" <?= ($filter_kelas == $k['id_kelas']) ? 'selected' : '' ?>>
                             <?= htmlspecialchars($k['nama_kelas']) ?>
                         </option>
                     <?php endwhile; ?>
                 </select>
             </div>
             
             <!-- Limit per halaman -->
             <div class="d-flex flex-column">
                 <label for="limit" class="form-label small mb-1">Tampilkan</label>
                 <select name="limit" id="limit" class="form-select form-select-sm" style="min-width: 80px;" onchange="this.form.submit()">
                     <?php foreach ([10, 25, 50, 100, 500] as $opt): ?>
                         <option value="<?= $opt ?>" <?= $limit == $opt ? 'selected' : '' ?>><?= $opt ?></option>
                     <?php endforeach; ?>
                 </select>
             </div>
             
             <!-- Tombol Reset -->
             <a href="data_siswa.php?limit=<?= $limit ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
         </form>
     </div>

    <!-- FORM BULK HAPUS -->
    <form method="POST" action="bulk_siswa_action.php" id="bulkDeleteForm">
        <div class="mb-3 d-flex gap-2 align-items-center flex-wrap">
            <a href="../dashboard/admin.php" class="btn btn-secondary">Kembali</a>
            <a href="tambah_siswa.php" class="btn btn-success">Tambah Siswa</a>

            <button type="submit" name="hapus" class="btn btn-danger"
                    onclick="return confirm('Yakin ingin menghapus siswa yang dipilih?')">
                Hapus Terpilih
            </button>
        </div>

        <table class="table table-bordered table-striped">
            <thead class="table-light">
                <tr>
                    <th><input type="checkbox" id="selectAll"></th>
                    <th>No</th>
                    <th>NIS</th>
                    <th>NISN</th>
                    <th>Nama</th>
                    <th>Kelas</th>
                    <th>Agama</th>
                    <th>KM</th>
                    <th>Status Akun</th>
                    <th>Foto</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($siswa_rows)):
                    $no = $offset + 1;
                    foreach ($siswa_rows as $row):
                        $foto_raw = trim((string)($row['foto_siswa'] ?? ''));
                        $foto_url = '../assets/img/default-user.png';
                        if ($foto_raw !== '') {
                            $foto_clean = ltrim(str_replace('\\', '/', $foto_raw), '/');
                            $foto_url = (strpos($foto_clean, '/') !== false) ? ('../' . $foto_clean) : ('../uploads/siswa/' . $foto_clean);
                        }
                ?>
                    <tr>
                        <td><input type="checkbox" name="id_siswa_array[]" value="<?= (int)$row['id_siswa'] ?>"></td>
                        <td><?= $no++ ?></td>
                        <td><?= htmlspecialchars($row['nis'] ?: '-') ?></td>
                        <td><?= htmlspecialchars($row['nisn'] ?: '-') ?></td>
                        <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                        <td><?= htmlspecialchars($row['nama_kelas'] ?? '-') ?></td>
                        <td><?= htmlspecialchars(ucfirst($row['agama'] ?: 'islam')) ?></td>
                        <td><?= $row['is_km'] ? 'Ya' : 'Tidak' ?></td>
                        <!-- Kolom Status Akun -->
                        <td>
                            <?php if (!empty($row['username']) && !empty($row['level'])): ?>
                                <?php if ($row['level'] == 'km'): ?>
                                    <span class="badge bg-primary me-1">KM</span><small><?= htmlspecialchars($row['username']) ?></small>
                                <?php else: ?>
                                    <span class="badge bg-success me-1">Siswa</span><small><?= htmlspecialchars($row['username']) ?></small>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge bg-secondary">Belum Punya</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <img src="<?= htmlspecialchars($foto_url) ?>"
                                 alt="Foto <?= htmlspecialchars($row['nama_siswa']) ?>"
                                 loading="lazy" decoding="async"
                                 onerror="this.onerror=null;this.src='../assets/img/default-user.png';"
                                 class="img-thumbnail"
                                 style="width: 50px; height: 50px; object-fit: cover;">
                        </td>
                        <td>
                            <a href="edit_siswa.php?id=<?= (int)$row['id_siswa'] ?><?= $filter_kelas ? '&filter_kelas='.$filter_kelas : '' ?>" class="btn btn-sm btn-primary">Edit</a>
                            <a href="../dashboard/detail_siswa.php?id=<?= (int)$row['id_siswa'] ?><?= $filter_kelas ? '&filter_kelas='.$filter_kelas : '' ?>" class="btn btn-sm btn-info">Detail</a>
                            <a href="upload_foto_siswa.php?id=<?= (int)$row['id_siswa'] ?>" class="btn btn-sm btn-success">Upload Foto</a>
                            <button type="button" class="btn btn-sm btn-warning"
                                    onclick="submitSingleAction('generate_user', <?= (int)$row['id_siswa'] ?>, 'Buatkan akun login untuk siswa ini?\nUsername = NIS, Password = siswa + 3 digit terakhir NIS')">Generate User</button>
                            <?php if (!empty($row['username']) || !empty($row['level'])): ?>
                            <button type="button" class="btn btn-sm btn-secondary"
                                    onclick="submitSingleAction('reset_siswa', <?= (int)$row['id_siswa'] ?>, 'Reset status akun & hapus username (<?= htmlspecialchars(addslashes($row['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>) milik <?= htmlspecialchars(addslashes($row['nama_siswa']), ENT_QUOTES, 'UTF-8') ?>?')">Reset Siswa</button>
                            <?php endif; ?>
                            <a href="hapus_siswa.php?id=<?= (int)$row['id_siswa'] ?>" class="btn btn-sm btn-danger"
                               onclick="return confirm('Yakin ingin menghapus siswa ini?')">Hapus</a>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="11" class="text-center">Belum ada data siswa<?= $filter_kelas ? ' di kelas ini' : '' ?>.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
     </form> <!-- Tutup form bulk -->

     <!-- Form terpisah untuk aksi tunggal (Generate User / Reset Siswa) agar tidak nested form -->
     <form method="POST" id="singleSiswaActionForm" style="display:none;">
         <input type="hidden" name="id_siswa" id="singleActionIdSiswa" value="">
         <input type="hidden" name="" id="singleActionType" value="1">
     </form>

    <!-- Pagination -->
<!-- Script untuk select all checkbox -->
<script>
document.getElementById('selectAll').addEventListener('change', function() {
    const checkboxes = document.querySelectorAll('input[name="id_siswa_array[]"]');
    checkboxes.forEach(checkbox => {
        checkbox.checked = this.checked;
    });
});

// Script untuk bulk generate - pindahkan semua checkbox yang terpilih ke dalam bulkForm sebelum submit
function bulkGenerateConfirm() {
    const checkboxes = document.querySelectorAll('input[name="id_siswa_array[]"]:checked');
    if (checkboxes.length === 0) {
        alert('Pilih setidaknya satu siswa terlebih dahulu!');
        return false;
    }
    
    // Konfirmasi
    if (confirm('Buatkan akun login untuk ' + checkboxes.length + ' siswa yang dipilih?\\nFormat: Username=NIS, Password=siswa+3digitNIS')) {
        // Pindahkan semua checkbox yang terpilih ke dalam bulkForm agar terkirim
        const bulkForm = document.getElementById('bulkForm');
        checkboxes.forEach(checkbox => {
            bulkForm.appendChild(checkbox.cloneNode(true));
        });
        return true;
    }
    return false;
}

function submitSingleAction(actionName, idSiswa, confirmMsg) {
    if (!confirm(confirmMsg)) return;
    const form = document.getElementById('singleSiswaActionForm');
    const idInput = document.getElementById('singleActionIdSiswa');
    const typeInput = document.getElementById('singleActionType');
    if (!form || !idInput || !typeInput) return;
    idInput.value = idSiswa;
    typeInput.name = actionName;
    form.submit();
}
</script>
    <nav aria-label="Page navigation">
        <ul class="pagination justify-content-center">
            <?php
            $url_params = '&limit=' . $limit;
            if ($filter_kelas) $url_params .= '&filter_kelas=' . $filter_kelas;
            if ($filter_tingkat) $url_params .= '&filter_tingkat=' . urlencode($filter_tingkat);
            if ($filter_jurusan) $url_params .= '&filter_jurusan=' . $filter_jurusan;
            if ($search_q !== '') $url_params .= '&q=' . urlencode($search_q);

            $num_links_to_show = 5; // Jumlah link halaman yang akan ditampilkan di sekitar halaman aktif
            $side_links = floor($num_links_to_show / 2);

            $start_page = $page - $side_links;
            $end_page = $page + $side_links;

            if ($start_page < 1) {
                $start_page = 1;
                $end_page = $num_links_to_show;
                if ($end_page > $totalPages) {
                    $end_page = $totalPages;
                }
            }

            if ($end_page > $totalPages) {
                $end_page = $totalPages;
                $start_page = $totalPages - $num_links_to_show + 1;
                if ($start_page < 1) {
                    $start_page = 1;
                }
            }
            ?>

            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                <a class="page-link" href="?page=<?= $page - 1 ?><?= $url_params ?>" tabindex="-1" aria-disabled="<?= ($page <= 1) ? 'true' : 'false' ?>">Previous</a>
            </li>

            <?php if ($start_page > 1): ?>
                <li class="page-item"><a class="page-link" href="?page=1<?= $url_params ?>">1</a></li>
                <?php if ($start_page > 2): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>

            <?php endif; ?>

            <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?><?= $url_params ?>"><?= $i ?></a>
                </li>
            <?php endfor; ?>

            <?php if ($end_page < $totalPages): ?>
                <?php if ($end_page < $totalPages - 1): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>
                <li class="page-item"><a class="page-link" href="?page=<?= $totalPages ?><?= $url_params ?>"><?= $totalPages ?></a></li>
            <?php endif; ?>

            <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
                <a class="page-link" href="?page=<?= $page + 1 ?><?= $url_params ?>" aria-disabled="<?= ($page >= $totalPages) ? 'true' : 'false' ?>">Next</a>
            </li>
        </ul>
    </nav>

    <!-- FORM BULK PINDAH -->
    <form method="POST" action="bulk_siswa_pindah.php" id="bulkPindahForm" class="mt-4">
        <input type="hidden" name="ids" id="bulkPindahIds" />
        <div class="input-group" style="max-width:400px;">
            <select name="kelas_baru" class="form-select" id="kelasSelect" required>
                <option value="">Pindah ke Kelas...</option>
                <?php
                $kelasList->data_seek(0);
                while ($k = $kelasList->fetch_assoc()): ?>
                    <option value="<?= htmlspecialchars($k['id_kelas']) ?>"><?= htmlspecialchars($k['nama_kelas']) ?></option>
                <?php endwhile; ?>
            </select>
            <button type="submit" class="btn btn-warning">Pindahkan Terpilih</button>
        </div>
    </form>
</div>

<script>
    // Auto-submit filter saat dropdown dipilih atau pencarian diketik
    (function() {
        const filterForm = document.getElementById('filterSiswaForm');
        if (!filterForm) return;

        const elTingkat = document.getElementById('filter_tingkat');
        const elJurusan = document.getElementById('filter_jurusan');
        const elKelas   = document.getElementById('filter_kelas');
        const elSearch  = document.getElementById('search_q');

        if (elTingkat) {
            elTingkat.addEventListener('change', function() {
                if (elKelas) elKelas.value = '0';
                filterForm.submit();
            });
        }

        if (elJurusan) {
            elJurusan.addEventListener('change', function() {
                if (elKelas) elKelas.value = '0';
                filterForm.submit();
            });
        }

        if (elKelas) {
            elKelas.addEventListener('change', function() {
                filterForm.submit();
            });
        }

        if (elSearch) {
            let searchTimer = null;
            elSearch.addEventListener('input', function() {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function() {
                    filterForm.submit();
                }, 450);
            });
            elSearch.addEventListener('search', function() {
                clearTimeout(searchTimer);
                filterForm.submit();
            });
        }
    })();

    // Kirim data ids checkbox terpilih ke form pindah kelas sebelum submit
    document.getElementById('bulkPindahForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const checkedBoxes = document.querySelectorAll('input[name="id_siswa_array[]"]:checked');
        if (checkedBoxes.length === 0) {
            alert('Pilih siswa terlebih dahulu!');
            return;
        }
        const ids = Array.from(checkedBoxes).map(cb => cb.value);
        document.getElementById('bulkPindahIds').value = ids.join(',');
        this.submit();
    });
</script>
</body>
</html>
<?php
session_start();

// Cek autentikasi - lebih fleksibel
$is_admin = isset($_SESSION['level']) && $_SESSION['level'] == 'admin';

if (!$is_admin) {
    header("Location: ../login.php");
    exit;
}

include '../config/koneksi.php';

// === Muat helper kategori (tahan banting: tidak 500 bila file hilang di server) ===
$km_path = dirname(__DIR__) . '/config/kategori_mapel.php';
if (file_exists($km_path)) {
    require_once $km_path;
} else {
    // Fallback minimal bila config/kategori_mapel.php tidak ditemukan di server ini
    $GLOBALS['has_kategori_col'] = true; // kolom kategori tetap dipakai bila ada di DB
    if (!function_exists('kategori_mapel')) {
        function kategori_mapel($nama_mapel) { return 'umum'; }
    }
    if (!function_exists('kategori_mapel_row')) {
        function kategori_mapel_row($mapel_row) {
            if (isset($mapel_row['kategori']) && in_array($mapel_row['kategori'], ['umum', 'jurusan', 'pilihan'], true)) {
                return $mapel_row['kategori'];
            }
            return kategori_mapel($mapel_row['nama_mapel']);
        }
    }
}

// === DEBUG SEMENTARA: tampilkan error asli di server cloud (HAPUS setelah masalah selesai) ===
if (isset($_GET['debug'])) {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
}

// === Deteksi kolom `kategori` pada tabel mapel (kompatibilitas server yang belum menjalankan migrasi) ===
$has_kategori_col = false;
$res_kol = $conn->query("SHOW COLUMNS FROM mapel LIKE 'kategori'");
if ($res_kol && $res_kol->num_rows > 0) {
    $has_kategori_col = true;
}

$error = "";
$success = "";
// Cek apakah ada parameter success dari redirect
if (isset($_GET['success']) && $_GET['success'] == 1) {
    $success = "Data berhasil disimpan!";
}
// Cek apakah ada parameter error dari redirect
if (isset($_GET['error'])) {
    $error = urldecode($_GET['error']);
}
$mapel_data = [];
$jurusan_list = [];
$kelas_list = [];
$tingkat_jurusan_groups = [];

// Ambil data Jurusan
$jurusan_result = $conn->query("SELECT * FROM jurusan ORDER BY nama_jurusan");
if ($jurusan_result) {
    while ($row = $jurusan_result->fetch_assoc()) {
        $jurusan_list[] = $row;
    }
}

// Ambil semua data kelas untuk dikelompokkan
$kelas_result = $conn->query("SELECT * FROM tb_kelas ORDER BY nama_kelas");
if ($kelas_result) {
    while ($row = $kelas_result->fetch_assoc()) {
        $kelas_list[] = $row;
        
        // Ekstrak tingkat dari nama kelas (x, xi, xii) - case insensitive
        $nama_kelas = $row['nama_kelas'];
        // Regex FINAL: menangkap semua format nama kelas, termasuk yang tanpa angka (XI-TEI, XI-TKJ, dll.)
        if (preg_match('/^(X|XI|XII)-([A-Z]+)/i', $nama_kelas, $matches)) {
            $tingkat = strtoupper($matches[1]); // X, XI, XII (dikonversi ke kapital)
            $kode_jurusan = strtoupper($matches[2]); // TE, TEI, AK, AKL, TKJ, dll.
            $group_key = $tingkat . '-' . $kode_jurusan; // Contoh: XI-TEI
            
            // Pastikan id_jurusan selalu terisi (jika row punya id_jurusan yang valid)
            if (!empty($row['id_jurusan'])) {
                if (!isset($tingkat_jurusan_groups[$group_key])) {
                    $tingkat_jurusan_groups[$group_key] = [
                        'tingkat' => $tingkat,
                        'kode_jurusan' => $kode_jurusan,
                        'id_jurusan' => $row['id_jurusan'],
                        'kelas_list' => []
                    ];
                }
                $tingkat_jurusan_groups[$group_key]['kelas_list'][] = $nama_kelas;
            }
        }
    }
}

// Ambil semua mapel untuk dropdown
$all_mapel = [];
$mapel_stmt = $conn->query("SELECT * FROM mapel ORDER BY nama_mapel");
if ($mapel_stmt) {
    while ($row = $mapel_stmt->fetch_assoc()) {
        $all_mapel[] = $row;
    }
}

// Ambil mapel yang sudah dipilih untuk setiap grup tingkat-jurusan
$selected_mapel_by_group = [];
$selected_stmt = $conn->query("SELECT * FROM mapel_tingkat_jurusan");
if ($selected_stmt) {
    while ($row = $selected_stmt->fetch_assoc()) {
        if (!isset($selected_mapel_by_group[$row['group_key']])) {
            $selected_mapel_by_group[$row['group_key']] = [];
        }
        $selected_mapel_by_group[$row['group_key']][] = $row['id_mapel'];
    }
}

$mapping_table_ready = $conn->query(
    "CREATE TABLE IF NOT EXISTS guru_mapel_kelas (
        id INT NOT NULL AUTO_INCREMENT,
        id_guru INT NOT NULL,
        id_kelas INT NOT NULL,
        id_mapel INT NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY unique_mapping (id_guru, id_kelas, id_mapel),
        KEY idx_mapping_kelas (id_kelas),
        KEY idx_mapping_mapel (id_mapel)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
);
if (!$mapping_table_ready) {
    $error = "Gagal menyiapkan tabel mapping guru-kelas-mapel: " . $conn->error;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Simpan mapping mapel ke tingkat jurusan
    if (isset($_POST['save_tingkat_mapel'])) {
        $group_key = $_POST['group_key'];
        $id_jurusan = $_POST['id_jurusan'];
        $tingkat = $_POST['tingkat'];
        $selected_mapel = isset($_POST['mapel_ids']) ? $_POST['mapel_ids'] : [];
        
        // Validasi semua data sebelum diproses
        if (empty($group_key) || empty($id_jurusan) || empty($tingkat)) {
            $error = "Gagal menyimpan: Data grup tidak lengkap! group_key: '$group_key', id_jurusan: '$id_jurusan', tingkat: '$tingkat'";
        } else {
            // Hapus hanya data lama untuk grup ini (hanya yang memiliki group_key yang sama)
            $delete_stmt = $conn->prepare("DELETE FROM mapel_tingkat_jurusan WHERE group_key = ?");
            $delete_stmt->bind_param("s", $group_key);
            
            if (!$delete_stmt->execute()) {
                $error = "Gagal menghapus data lama: " . $delete_stmt->error;
            } else {
                // Masukkan data baru dengan urutan
                if (!empty($selected_mapel)) {
                    $insert_stmt = $conn->prepare("INSERT INTO mapel_tingkat_jurusan (id_mapel, id_jurusan, tingkat, group_key, urutan) VALUES (?, ?, ?, ?, ?)");
                    $insert_success = true;
                    
                    foreach ($selected_mapel as $index => $id_mapel) {
                        $urutan = $index + 1; // Urutan dimulai dari 1
                        $insert_stmt->bind_param("iissi", $id_mapel, $id_jurusan, $tingkat, $group_key, $urutan);
                        
                        if (!$insert_stmt->execute()) {
                            $error = "Gagal menyimpan mapel ID $id_mapel: " . $insert_stmt->error;
                            $insert_success = false;
                            break;
                        }
                    }
                    $insert_stmt->close();
                    
                    if ($insert_success) {
                        $success = "Berhasil menyimpan mata pelajaran untuk grup $group_key!";
                    }
                } else {
                    $success = "Berhasil memperbarui (tidak ada mapel yang dipilih) untuk grup $group_key!";
                }
                $delete_stmt->close();
            }
        }
        
        // Refresh halaman dengan pesan error/success
        if (!empty($error)) {
            header("Location: data_pelajaran.php?error=" . urlencode($error));
        } else {
            header("Location: data_pelajaran.php?success=1");
        }
        exit;
    }

    if (isset($_POST['save_mapping']) || isset($_POST['update_mapping'])) {
        $id_guru = filter_var($_POST['id_guru'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $id_kelas_array = isset($_POST['id_kelas']) ? $_POST['id_kelas'] : [];
        $id_mapel = filter_var($_POST['id_mapel'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        // Filter array id_kelas agar hanya berisi integer yang valid
        $id_kelas_array = array_filter(array_map(function($id) {
            return filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        }, $id_kelas_array));

        if (!$mapping_table_ready) {
            $error = "Tabel mapping belum dapat digunakan.";
        } elseif (!$id_guru || empty($id_kelas_array) || !$id_mapel) {
            $error = "Guru, minimal satu kelas, dan mata pelajaran wajib dipilih.";
        } else {
            $success_count = 0;
            $duplicate_count = 0;
            
            // Loop untuk setiap kelas yang dipilih
            foreach ($id_kelas_array as $id_kelas) {
                // Cek apakah data sudah ada
                $check_stmt = $conn->prepare("SELECT COUNT(*) AS count FROM guru_mapel_kelas WHERE id_guru = ? AND id_kelas = ? AND id_mapel = ?");
                $check_stmt->bind_param("iii", $id_guru, $id_kelas, $id_mapel);
                $check_stmt->execute();
                $result = $check_stmt->get_result()->fetch_assoc();
                $check_stmt->close();

                if ($result['count'] == 0) {
                    // Insert mapping baru
                    $insert_stmt = $conn->prepare("INSERT INTO guru_mapel_kelas (id_guru, id_kelas, id_mapel) VALUES (?, ?, ?)");
                    $insert_stmt->bind_param("iii", $id_guru, $id_kelas, $id_mapel);
                    if ($insert_stmt->execute()) {
                        $success_count++;
                    }
                    $insert_stmt->close();
                } else {
                    $duplicate_count++;
                }
            }

            // Jika ini adalah mode edit, update data yang ada
            if (isset($_POST['update_mapping']) && isset($_POST['id_mapping'])) {
                $id_mapping = filter_var($_POST['id_mapping'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id_mapping) {
                    // Hapus semua mapping lama untuk guru dan mapel yang sama
                    $delete_stmt = $conn->prepare("DELETE FROM guru_mapel_kelas WHERE id_guru = ? AND id_mapel = ?");
                    $delete_stmt->bind_param("ii", $id_guru, $id_mapel);
                    $delete_stmt->execute();
                    $delete_stmt->close();
                    
                    // Insert mapping baru (semua kelas yang dipilih)
                    foreach ($id_kelas_array as $id_kelas) {
                        $check_stmt = $conn->prepare("SELECT COUNT(*) AS count FROM guru_mapel_kelas WHERE id_guru = ? AND id_kelas = ? AND id_mapel = ?");
                        $check_stmt->bind_param("iii", $id_guru, $id_kelas, $id_mapel);
                        $check_stmt->execute();
                        $result = $check_stmt->get_result()->fetch_assoc();
                        $check_stmt->close();

                        if ($result['count'] == 0) {
                            $insert_stmt = $conn->prepare("INSERT INTO guru_mapel_kelas (id_guru, id_kelas, id_mapel) VALUES (?, ?, ?)");
                            $insert_stmt->bind_param("iii", $id_guru, $id_kelas, $id_mapel);
                            if ($insert_stmt->execute()) {
                                $success_count++;
                            }
                            $insert_stmt->close();
                        }
                    }
                    
                    if ($success_count > 0) {
                        $success = "Berhasil memperbarui mapping!";
                    } else {
                        $error = "Gagal memperbarui mapping.";
                    }
                }
            } else {
                // Mode tambah baru
                if ($success_count > 0) {
                    $success = "Berhasil menambahkan $success_count mapping!";
                    if ($duplicate_count > 0) {
                        $success .= " ($duplicate_count mapping sudah ada sebelumnya).";
                    }
                } else {
                    $error = "Tidak ada mapping yang ditambahkan. Semua kelas yang dipilih sudah terdaftar untuk guru dan mata pelajaran ini.";
                }
            }
        }

        if (!empty($error)) {
            header("Location: data_pelajaran.php?error=" . urlencode($error) . "#mapping");
        } else {
            header("Location: data_pelajaran.php?success=1#mapping");
        }
        exit;
    }
}

// Handle edit mapping (ambil data untuk diedit) - DIPINDAHKAN KE ATAS!
$edit_data = null;
if (isset($_GET['edit_mapping'])) {
    $id_mapping = filter_var($_GET['edit_mapping'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($mapping_table_ready && $id_mapping) {
        $stmt = $conn->prepare("SELECT * FROM guru_mapel_kelas WHERE id = ?");
        $stmt->bind_param("i", $id_mapping);
        $stmt->execute();
        $result = $stmt->get_result();
        $edit_data = $result->fetch_assoc();
        $stmt->close();
    }
}

if (isset($_GET['hapus_mapping'])) {
    $id_mapping = filter_var($_GET['hapus_mapping'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$mapping_table_ready) {
        $error = "Tabel mapping belum dapat digunakan.";
    } elseif (!$id_mapping) {
        $error = "ID mapping tidak valid.";
    } else {
        $delete_stmt = $conn->prepare("DELETE FROM guru_mapel_kelas WHERE id = ?");
        if (!$delete_stmt) {
            $error = "Gagal menyiapkan penghapusan mapping: " . $conn->error;
        } else {
            $delete_stmt->bind_param("i", $id_mapping);
            if (!$delete_stmt->execute()) {
                $error = "Gagal menghapus mapping: " . $delete_stmt->error;
            } elseif ($delete_stmt->affected_rows === 0) {
                $error = "Mapping tidak ditemukan.";
            }
            $delete_stmt->close();
        }
    }

    if (!empty($error)) {
        header("Location: data_pelajaran.php?error=" . urlencode($error) . "#mapping");
    } else {
        header("Location: data_pelajaran.php?success=1#mapping");
    }
    exit;
}

// Pagination
$limit = isset($_GET['limit']) ? min(max(1, (int)$_GET['limit']), 100) : 10;
$page  = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

// Total data mapel
$sql_total = "SELECT COUNT(*) AS total FROM mapel";
$stmt_total = $conn->prepare($sql_total);
$stmt_total->execute();
$totalData = (int)$stmt_total->get_result()->fetch_assoc()['total'];
$totalPages = max(1, (int)ceil($totalData / $limit));
$stmt_total->close();

// Ambil data mapel (paged)
$sql = "SELECT * FROM mapel ORDER BY nama_mapel ASC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('ii', $limit, $offset);
$stmt->execute();
$result = $stmt->get_result();

if (!$result) {
    $error = "Error mengambil data: " . $conn->error;
} else {
    while ($row = $result->fetch_assoc()) {
        $mapel_data[] = $row;
    }
}

// Ambil data mapel yang sudah disimpan untuk setiap grup tingkat-jurusan
$selected_mapel_by_group = [];
$stmt_tingkat = $conn->prepare("SELECT group_key, id_mapel FROM mapel_tingkat_jurusan");
$stmt_tingkat->execute();
$result_tingkat = $stmt_tingkat->get_result();
while ($row = $result_tingkat->fetch_assoc()) {
    if (!isset($selected_mapel_by_group[$row['group_key']])) {
        $selected_mapel_by_group[$row['group_key']] = [];
    }
    $selected_mapel_by_group[$row['group_key']][] = (int)$row['id_mapel'];
}
$stmt_tingkat->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data Mata Pelajaran</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .page-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
        .header-actions { display: flex; gap: .5rem; flex-wrap: wrap; }
        .table-container { background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 5px rgba(0,0,0,0.08); }
        .card-mapel, .card-mapping { margin-bottom: 1rem; transition: transform 0.2s; }
        .card-mapel:hover, .card-mapping:hover { transform: scale(1.01); }
        .card-mapel .card-title, .card-mapping .card-title { line-height: 1.3; font-size: 1.02rem; overflow-wrap: anywhere; }
        .card-mapel .card-text, .card-mapping .card-text { margin-bottom: .35rem; overflow-wrap: anywhere; }
        .mapel-actions, .mapping-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
        .mapel-actions .btn, .mapping-actions .btn { width: 100%; min-height: 42px; display: inline-flex; align-items: center; justify-content: center; gap: .35rem; white-space: normal; }
        .mapel-actions .btn-full { grid-column: span 2; }
        .accordion-stat-table { min-width: 360px; }

        @media (max-width: 768px) {
            .table-responsive-desktop { display: none; }
            .container-fluid { margin-top: 1rem !important; padding-left: .75rem !important; padding-right: .75rem !important; }
            .page-header { align-items: stretch; flex-direction: column; }
            .header-actions { display: grid; grid-template-columns: 1fr; gap: .5rem; }
            .header-actions .btn { width: 100%; min-height: 42px; }
            .table-container { padding: 12px; }
            .nav-tabs { flex-wrap: nowrap; overflow-x: auto; overflow-y: hidden; -webkit-overflow-scrolling: touch; }
            .nav-tabs .nav-link { white-space: nowrap; font-size: .9rem; padding: .5rem .75rem; }
            .card-mapel, .card-mapping { transform: none; }
            .card-mapel .card-body, .card-mapping .card-body { padding: 1rem; }
            .accordion-stat-table { min-width: 100% !important; font-size: .78rem; }
            .accordion-button > div { gap: .5rem !important; }
            .mapel-add, .mapel-swap { max-width: 100% !important; width: 100% !important; }
            .pagination { flex-wrap: wrap; gap: 4px; }
        }
        @media (min-width: 769px) {
            .mobile-cards-wrap { display: none; }
        }
    </style>
</head>
<body class="bg-light">
<div class="container-fluid mt-4 px-4 pb-5">
    <div class="page-header mb-3">
        <h3 class="mb-0"><i class="bi bi-book"></i> Data Mata Pelajaran</h3>
        <div class="header-actions">
            <a href="tambah_pelajaran.php" class="btn btn-success"><i class="bi bi-plus-circle"></i> Tambah Mata Pelajaran</a>
            <a href="../dashboard/admin.php" class="btn btn-secondary">Kembali ke Dashboard</a>
        </div>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="table-container">
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if (!empty($success)): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <!-- Tab Navigation -->
        <ul class="nav nav-tabs mb-4" id="mapelTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="daftar-tab" data-bs-toggle="tab" data-bs-target="#daftar-content" type="button" role="tab">
                    <i class="bi bi-list-ul"></i> Daftar Mata Pelajaran
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tingkat-tab" data-bs-toggle="tab" data-bs-target="#tingkat-content" type="button" role="tab">
                    <i class="bi bi-collection"></i> Mapel per Tingkat Kelas
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="mapping-tab" data-bs-toggle="tab" data-bs-target="#mapping-content" type="button" role="tab">
                    <i class="bi bi-person-lines-fill"></i> Mapping Guru - Kelas - Mapel
                </button>
            </li>
        </ul>

        <!-- Tab Content -->
        <div class="tab-content" id="mapelTabsContent">
            <!-- Tab 1: Daftar Mata Pelajaran -->
            <div class="tab-pane fade show active" id="daftar-content" role="tabpanel" aria-labelledby="daftar-tab">
                <?php if (empty($mapel_data)): ?>
                    <div class="text-center py-5">
                        <i class="bi bi-inbox" style="font-size: 48px; color: #aaa;"></i>
                        <p class="mt-3 text-muted">Belum ada data mata pelajaran.</p>
                        <a href="tambah_pelajaran.php" class="btn btn-primary">Tambah Mata Pelajaran</a>
                    </div>
                <?php else: ?>
                    <!-- Pagination header -->
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <div class="text-muted">Halaman <?= $page ?> dari <?= $totalPages ?></div>
                        <form method="GET" class="d-flex gap-2 align-items-center">
                            <label for="limit" class="form-label mb-0">Tampilkan:</label>
                            <select name="limit" id="limit" class="form-select" style="width:auto" onchange="this.form.submit()">
                                <?php foreach ([10, 25, 50, 100] as $opt): ?>
                                    <option value="<?= $opt ?>" <?= $limit == $opt ? 'selected' : '' ?>><?= $opt ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="hidden" name="page" value="1">
                        </form>
                    </div>

                    <div class="table-responsive table-responsive-desktop">
                        <table class="table table-bordered table-striped table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>No</th>
                                    <th>Nama Mata Pelajaran</th>
                                    <th>Kategori</th>
                                    <th>Jurusan</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $no = $offset + 1;
                                $jurusan_map = [];
                                foreach ($jurusan_list as $j) {
                                    $jurusan_map[$j['id_jurusan']] = $j['nama_jurusan'];
                                }
                                
                                foreach ($mapel_data as $row): 
                                ?>
                                <tr>
                                    <td><?= $no++ ?></td>
                                    <td><?= htmlspecialchars($row['nama_mapel']) ?></td>
                                    <td>
                                        <?php $kat_row = kategori_mapel_row($row); ?>
                                        <?php if ($kat_row === 'jurusan'): ?>
                                            <span class="badge bg-success">Jurusan</span>
                                        <?php elseif ($kat_row === 'pilihan'): ?>
                                            <span class="badge bg-warning text-dark">Pilihan</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Umum</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['id_jurusan']) && isset($jurusan_map[$row['id_jurusan']])): ?>
                                            <span class="badge bg-primary"><?= htmlspecialchars($jurusan_map[$row['id_jurusan']]) ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Umum</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="capaian_kompetensi.php?id=<?= $row['id_mapel'] ?>" class="btn btn-sm btn-info"><i class="bi bi-journal-text"></i> Capaian Kompetensi</a>
                                        <a href="edit_pelajaran.php?id=<?= $row['id_mapel'] ?>" class="btn btn-sm btn-primary"><i class="bi bi-pencil"></i> Edit</a>
                                        <a href="hapus_pelajaran.php?id=<?= $row['id_mapel'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin ingin menghapus pelajaran ini?' )"><i class="bi bi-trash"></i> Hapus</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- CARD MAPEL UNTUK MOBILE -->
                    <div class="row mobile-cards-wrap">
                        <?php $noCard = $offset + 1; foreach ($mapel_data as $row):
                            $kat_row = kategori_mapel_row($row);
                            $jur_label = (!empty($row['id_jurusan']) && isset($jurusan_map[$row['id_jurusan']]))
                                ? $jurusan_map[$row['id_jurusan']]
                                : 'Umum';
                        ?>
                        <div class="col-12 col-md-6">
                            <div class="card card-mapel border-primary shadow-sm">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <h5 class="card-title text-primary mb-0"><?= htmlspecialchars($row['nama_mapel']) ?></h5>
                                        <span class="badge bg-light text-muted border">#<?= $noCard++ ?></span>
                                    </div>
                                    <div class="d-flex flex-wrap gap-1 mb-2">
                                        <?php if ($kat_row === 'jurusan'): ?>
                                            <span class="badge bg-success">Kategori: Jurusan</span>
                                        <?php elseif ($kat_row === 'pilihan'): ?>
                                            <span class="badge bg-warning text-dark">Kategori: Pilihan</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Kategori: Umum</span>
                                        <?php endif; ?>
                                        <span class="badge <?= $jur_label === 'Umum' ? 'bg-secondary' : 'bg-primary' ?>">Jurusan: <?= htmlspecialchars($jur_label) ?></span>
                                    </div>
                                    <div class="mapel-actions mt-3">
                                        <a href="capaian_kompetensi.php?id=<?= (int)$row['id_mapel'] ?>" class="btn btn-info btn-sm text-white btn-full"><i class="bi bi-journal-text"></i> Capaian Kompetensi</a>
                                        <a href="edit_pelajaran.php?id=<?= (int)$row['id_mapel'] ?>" class="btn btn-primary btn-sm"><i class="bi bi-pencil"></i> Edit Data</a>
                                        <a href="hapus_pelajaran.php?id=<?= (int)$row['id_mapel'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin ingin menghapus pelajaran ini?')"><i class="bi bi-trash"></i> Hapus</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="text-muted text-end mb-3">
                        Total: <?= count($mapel_data) ?> mata pelajaran
                    </div>

                    <!-- Pagination links -->
                    <?php
                    $url_params = '&limit=' . $limit;
                    ?>
                    <nav aria-label="Page navigation">
                        <ul class="pagination justify-content-center">
                            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                                <a class="page-link" href="?page=<?= $page - 1 ?><?= $url_params ?>" tabindex="-1" aria-disabled="<?= ($page <= 1) ? 'true' : 'false' ?>">Previous</a>
                            </li>

                            <?php
                            $num_links_to_show = 5;
                            $side_links = floor($num_links_to_show / 2);
                            $start_page = $page - $side_links;
                            $end_page = $page + $side_links;

                            if ($start_page < 1) {
                                $start_page = 1;
                                $end_page = min($totalPages, $num_links_to_show);
                            }
                            if ($end_page > $totalPages) {
                                $end_page = $totalPages;
                                $start_page = max(1, $totalPages - $num_links_to_show + 1);
                            }
                            ?>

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
                <?php endif; ?>
            </div>


            <!-- Tab 3: Mapel per Tingkat Kelas -->
            <div class="tab-pane fade" id="tingkat-content" role="tabpanel" aria-labelledby="tingkat-tab">
                <?php if (empty($tingkat_jurusan_groups)): ?>
                    <div class="text-center py-5">
                        <p class="text-muted">Belum ada grup tingkat-jurusan yang terdeteksi. Pastikan nama kelas berformat seperti "XI-TE1", "XII-TE2", "XI-TEI1".</p>
                        <pre class="text-start bg-light p-3 mt-3"><?php print_r($kelas_list); ?></pre>
                    </div>
                <?php else: ?>
                    <!-- Accordion untuk setiap grup tingkat-jurusan -->
                    <div class="accordion" id="tingkatAccordion">
                        <?php $accordion_idx = 0; ?>
                        <?php foreach ($tingkat_jurusan_groups as $group_key => $group): ?>
                            <?php
                            // HITUNG JUMLAH MAPEL DULU sebelum accordion header (untuk statistik)
                            // Ambil mapel yang sudah dipilih beserta urutannya dari database
                            $selected_mapel_with_order = [];
                            $stmt_get_selected = $conn->prepare("SELECT mtj.id_mapel, m.nama_mapel, mtj.urutan
                                                                                FROM mapel_tingkat_jurusan mtj
                                                                                JOIN mapel m ON mtj.id_mapel = m.id_mapel
                                                                                WHERE mtj.group_key = ?
                                                                                ORDER BY mtj.urutan ASC");
                            $stmt_get_selected->bind_param("s", $group_key);
                            $stmt_get_selected->execute();
                            $result_selected = $stmt_get_selected->get_result();
                            while ($row = $result_selected->fetch_assoc()) {
                                $selected_mapel_with_order[] = $row;
                            }
                            $stmt_get_selected->close();

                            // Semua mapel per kategori (untuk isi dropdown)
                            $kat_semua_umum = [];
                            $kat_semua_jurusan = [];
                            $kat_semua_pilihan = [];
                            $kategori_by_id = [];
                            foreach ($all_mapel as $m_) {
                                $k_ = kategori_mapel_row($m_);
                                $kategori_by_id[$m_['id_mapel']] = $k_;
                                if ($k_ === 'jurusan') {
                                    $kat_semua_jurusan[] = $m_;
                                } elseif ($k_ === 'pilihan') {
                                    $kat_semua_pilihan[] = $m_;
                                } else {
                                    $kat_semua_umum[] = $m_;
                                }
                            }

                            $selected_ids = array_column($selected_mapel_with_order, 'id_mapel');

                            // Mapel TERPILIH per kategori (sudah terurut sesuai urutan DB)
                            $terpilih_umum = [];
                            $terpilih_jurusan = [];
                            $terpilih_pilihan = [];
                            foreach ($selected_mapel_with_order as $sm) {
                                $k_ = $kategori_by_id[$sm['id_mapel']] ?? 'umum';
                                if ($k_ === 'jurusan') {
                                    $terpilih_jurusan[] = $sm;
                                } elseif ($k_ === 'pilihan') {
                                    $terpilih_pilihan[] = $sm;
                                } else {
                                    $terpilih_umum[] = $sm;
                                }
                            }
                            ?>
                            <div class="accordion-item mb-3">
                                <h2 class="accordion-header" id="heading<?= $accordion_idx ?>">
                                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse<?= $accordion_idx ?>" aria-expanded="false" aria-controls="collapse<?= $accordion_idx ?>">
                                        <div class="d-flex flex-wrap align-items-center gap-4 w-100">
                                            <div>
                                                <strong><?= $group_key ?></strong>
                                                <span class="badge bg-secondary ms-3">
                                                    Kelas: <?= implode(', ', $group['kelas_list']) ?>
                                                </span>
                                            </div>
                                            <div class="ms-md-auto w-100 w-md-auto">
                                                <table class="table table-sm table-bordered mb-0 accordion-stat-table">
                                                    <thead>
                                                        <tr>
                                                            <th class="text-center py-1 px-2" style="background-color: #e3f2fd;">Umum</th>
                                                            <th class="text-center py-1 px-2" style="background-color: #d4edda;">Jurusan</th>
                                                            <th class="text-center py-1 px-2" style="background-color: #fff3cd;">Pilihan</th>
                                                            <th class="text-center py-1 px-2" style="background-color: #f8d7da;">Total</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <tr>
                                                            <td class="text-center py-1 px-2"><?= count($terpilih_umum) ?></td>
                                                            <td class="text-center py-1 px-2"><?= count($terpilih_jurusan) ?></td>
                                                            <td class="text-center py-1 px-2"><?= count($terpilih_pilihan) ?></td>
                                                            <td class="text-center py-1 px-2 fw-bold"><?= count($terpilih_umum) + count($terpilih_jurusan) + count($terpilih_pilihan) ?></td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </button>
                                </h2>
                                <div id="collapse<?= $accordion_idx ?>" class="accordion-collapse collapse" aria-labelledby="heading<?= $accordion_idx ?>" data-bs-parent="#tingkatAccordion">
                                    <div class="accordion-body">
                                        <form method="POST" id="form_<?= $group_key ?>">
                                            <input type="hidden" name="group_key" value="<?= $group_key ?>">
                                            <input type="hidden" name="id_jurusan" value="<?= $group['id_jurusan'] ?>">
                                            <input type="hidden" name="tingkat" value="<?= $group['tingkat'] ?>">
                                            
                                            <!-- Pengaturan Mapel: 3 grup kategori, setiap nomor urutan punya dropdown untuk memilih mapel yang menempatinya -->
                                            <?php
                                            // (Helper kategori sudah dimuat di atas file - tahan banting)
                                              $def_grup = [
                                                'umum'    => ['judul' => '📚 Mata Pelajaran Umum',    'warna' => 'text-primary', 'terpilih' => $terpilih_umum,    'semua' => $kat_semua_umum],
                                                'jurusan' => ['judul' => '🏢 Mata Pelajaran Jurusan', 'warna' => 'text-success', 'terpilih' => $terpilih_jurusan, 'semua' => $kat_semua_jurusan],
                                                'pilihan' => ['judul' => '⭐ Mata Pelajaran Pilihan', 'warna' => 'text-warning', 'terpilih' => $terpilih_pilihan, 'semua' => $kat_semua_pilihan],
                                            ];
                                            foreach ($def_grup as $kat_k => $g):
                                            ?>
                                            <div class="card mb-3">
                                                <div class="card-header py-2">
                                                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                        <h6 class="<?= $g['warna'] ?> mb-0"><?= $g['judul'] ?></h6>
                                                        <div class="d-flex gap-2">
                                                            <select class="form-select form-select-sm mapel-add" style="max-width:300px" data-kategori="<?= $kat_k ?>">
                                                                <option value="">+ Pilih mapel untuk ditambahkan…</option>
                                                                <?php foreach ($g['semua'] as $mk):
                                                                    $sudah = in_array($mk['id_mapel'], $selected_ids); ?>
                                                                <option value="<?= $mk['id_mapel'] ?>" data-name="<?= htmlspecialchars($mk['nama_mapel']) ?>" <?= $sudah ? 'disabled' : '' ?>>
                                                                    <?= htmlspecialchars($mk['nama_mapel']) ?><?= $sudah ? ' (sudah dipakai)' : '' ?>
                                                                </option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                            <button type="button" class="btn btn-sm btn-outline-primary add-mapel-btn">
                                                                <i class="bi bi-plus"></i> Tambah
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="card-body py-2">
                                                    <ul class="list-group list-group-flush mapel-urutan" data-kategori="<?= $kat_k ?>">
                                                        <?php if (empty($g['terpilih'])): ?>
                                                        <li class="list-group-item text-muted placeholder">Belum ada mapel pada grup ini. Gunakan dropdown "Tambah" di atas.</li>
                                                        <?php else: foreach ($g['terpilih'] as $mk): ?>
                                                        <li class="list-group-item px-2 py-1 mapel-row" data-id="<?= $mk['id_mapel'] ?>">
                                                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                                                <span class="no-mapel fw-bold" style="min-width:36px"></span>
                                                                <input type="hidden" name="mapel_ids[]" value="<?= $mk['id_mapel'] ?>" class="mapel-order-input">
                                                                <select class="form-select form-select-sm mapel-swap" style="max-width:360px" data-kategori="<?= $kat_k ?>">
                                                                    <?php foreach ($g['semua'] as $mk2):
                                                                        $used_ = in_array($mk2['id_mapel'], $selected_ids) && $mk2['id_mapel'] != $mk['id_mapel']; ?>
                                                                    <option value="<?= $mk2['id_mapel'] ?>" <?= $mk2['id_mapel'] == $mk['id_mapel'] ? 'selected' : '' ?> <?= $used_ ? 'disabled' : '' ?>>
                                                                        <?= htmlspecialchars($mk2['nama_mapel']) ?>
                                                                    </option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button type="button" class="btn btn-sm btn-outline-danger remove-mapel" data-id="<?= $mk['id_mapel'] ?>">
                                                                    <i class="bi bi-x"></i> Hapus
                                                                </button>
                                                            </div>
                                                        </li>
                                                        <?php endforeach; endif; ?>
                                                    </ul>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                            
                                            <div class="d-flex justify-content-end">
                                                <button type="submit" name="save_tingkat_mapel" class="btn btn-primary">
                                                    <i class="bi bi-save"></i> Simpan Pengaturan & Urutan
                                                </button>
                                            </div>
                                        </form>

                                        <script>
                                        (function() {
                                            var form = document.getElementById('form_<?= $group_key ?>');
                                            if (!form) return;

                                            // Penomoran berjalan lanjut lintas 3 grup (sesuai rapor)
                                            function renumber() {
                                                var n = 0;
                                                form.querySelectorAll('ul.mapel-urutan li.mapel-row').forEach(function(li) {
                                                    n++;
                                                    var no = li.querySelector('.no-mapel');
                                                    if (no) no.textContent = n + '.';
                                                });
                                            }

                                            // Sinkronkan dropdown: mapel yang sudah dipakai dinonaktifkan
                                            function refreshOptions() {
                                                var used = {};
                                                form.querySelectorAll('li.mapel-row').forEach(function(li) {
                                                    var sel = li.querySelector('.mapel-swap');
                                                    if (sel) used[sel.value] = true;
                                                });
                                                form.querySelectorAll('select.mapel-swap').forEach(function(sel) {
                                                    sel.querySelectorAll('option').forEach(function(o) {
                                                        o.disabled = !!used[o.value] && o.value !== sel.value;
                                                    });
                                                });
                                                form.querySelectorAll('select.mapel-add').forEach(function(sel) {
                                                    sel.querySelectorAll('option').forEach(function(o) {
                                                        if (o.value !== '') o.disabled = !!used[o.value];
                                                    });
                                                });
                                            }
                                        
                                            // Ganti mapel pada suatu nomor urutan via dropdown
                                            form.addEventListener('change', function(e) {
                                                if (!e.target.classList.contains('mapel-swap')) return;
                                                var li = e.target.closest('li.mapel-row');
                                                if (!li) return;
                                                li.dataset.id = e.target.value;
                                                li.querySelector('.mapel-order-input').value = e.target.value;
                                                refreshOptions();
                                            });
                                        
                                            form.addEventListener('click', function(e) {
                                                // Hapus baris urutan
                                                var rm = e.target.closest('.remove-mapel');
                                                if (rm) {
                                                    rm.closest('li.mapel-row').remove();
                                                    renumber();
                                                    refreshOptions();
                                                    return;
                                                }
                                                // Tambah baris urutan baru dari dropdown "Tambah"
                                                var addBtn = e.target.closest('.add-mapel-btn');
                                                if (addBtn) {
                                                    var card = addBtn.closest('.card');
                                                    var addSel = card.querySelector('select.mapel-add');
                                                    if (!addSel.value) { addSel.classList.add('is-invalid'); return; }
                                                    addSel.classList.remove('is-invalid');
                                                    var id = addSel.value;
                                                    var kategori = card.querySelector('ul.mapel-urutan').dataset.kategori;

                                                    // Bangun opsi dropdown swap dari opsi dropdown tambah
                                                    var optsHtml = '';
                                                    addSel.querySelectorAll('option').forEach(function(o) {
                                                        if (o.value === '') return;
                                                        optsHtml += '<option value="' + o.value + '">' + o.textContent.replace(' (sudah dipakai)', '') + '</option>';
                                                    });

                                                    var ul = card.querySelector('ul.mapel-urutan');
                                                    var ph = ul.querySelector('li.placeholder');
                                                    if (ph) ph.remove();

                                                    var li = document.createElement('li');
                                                    li.className = 'list-group-item px-2 py-1 mapel-row';
                                                    li.dataset.id = id;
                                                    li.innerHTML =
                                                        '<div class="d-flex align-items-center gap-2 flex-wrap">' +
                                                            '<span class="no-mapel fw-bold" style="min-width:36px"></span>' +
                                                            '<input type="hidden" name="mapel_ids[]" value="' + id + '" class="mapel-order-input">' +
                                                            '<select class="form-select form-select-sm mapel-swap" style="max-width:360px" data-kategori="' + kategori + '">' + optsHtml + '</select>' +
                                                            '<button type="button" class="btn btn-sm btn-outline-danger remove-mapel" data-id="' + id + '">' +
                                                                '<i class="bi bi-x"></i> Hapus' +
                                                            '</button>' +
                                                        '</div>';
                                                    li.querySelector('.mapel-swap').value = id;
                                                    ul.appendChild(li);
                                                    addSel.value = '';
                                                    renumber();
                                                    refreshOptions();
                                                }
                                            });

                                            renumber();
                                            refreshOptions();
                                        })();
                                        </script>
                                    </div>
                                </div>
                            </div>
                            <?php $accordion_idx++; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                </div>
            </div>

            <!-- Tab 3: Mapping Guru - Kelas - Mapel -->
            <div class="tab-pane fade" id="mapping-content" role="tabpanel" aria-labelledby="mapping-tab">
                <?php
                // Ambil data guru, kelas, mapel untuk form
                $guru_list = [];
                $guru_result = $conn->query("SELECT * FROM guru ORDER BY nama_guru");
                if ($guru_result) {
                    while ($row = $guru_result->fetch_assoc()) {
                        $guru_list[] = $row;
                    }
                }

                // Ambil semua mapping yang sudah ada dengan filter
                $mapping_data = [];
                if ($mapping_table_ready) {
                    // Bangun query dinamis dengan filter
                    $sql_mapping = "SELECT gm.*, g.nama_guru, k.nama_kelas, m.nama_mapel 
                                   FROM guru_mapel_kelas gm
                                   JOIN guru g ON gm.id_guru = g.id_guru
                                   JOIN tb_kelas k ON gm.id_kelas = k.id_kelas
                                   JOIN mapel m ON gm.id_mapel = m.id_mapel
                                   WHERE 1=1";
                    
                    // Tambahkan filter jika ada
                    $params = [];
                    $types = "";
                    
                    if (isset($_GET['filter_guru']) && !empty($_GET['filter_guru'])) {
                        $filter_guru = filter_var($_GET['filter_guru'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        if ($filter_guru) {
                            $sql_mapping .= " AND gm.id_guru = ?";
                            $params[] = &$filter_guru;
                            $types .= "i";
                        }
                    }
                    
                    if (isset($_GET['filter_kelas']) && !empty($_GET['filter_kelas'])) {
                        $filter_kelas = filter_var($_GET['filter_kelas'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        if ($filter_kelas) {
                            $sql_mapping .= " AND gm.id_kelas = ?";
                            $params[] = &$filter_kelas;
                            $types .= "i";
                        }
                    }
                    
                    $sql_mapping .= " ORDER BY g.nama_guru, k.nama_kelas, m.nama_mapel";
                    
                    // Eksekusi prepared statement
                    $stmt_mapping = $conn->prepare($sql_mapping);
                    if (!empty($params)) {
                        array_unshift($params, $types);
                        call_user_func_array([$stmt_mapping, 'bind_param'], $params);
                    }
                    $stmt_mapping->execute();
                    $mapping_result = $stmt_mapping->get_result();
                    
                    while ($row = $mapping_result->fetch_assoc()) {
                        $mapping_data[] = $row;
                    }
                    $stmt_mapping->close();
                } else {
                    $mapping_result = false;
                }
                ?>

                <!-- Form Tambah/Edit Mapping -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5><i class="bi <?= $edit_data ? 'bi-pencil' : 'bi-plus-circle' ?>"></i> <?= $edit_data ? 'Edit Mapping' : 'Tambah Mapping' ?> Guru - Kelas - Mapel</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" class="row g-3">
                            <?php if ($edit_data): ?>
                            <input type="hidden" name="id_mapping" value="<?= $edit_data['id'] ?>">
                            <?php endif; ?>
                            <div class="col-md-4">
                                <label for="id_guru" class="form-label">Pilih Guru</label>
                                <select name="id_guru" id="id_guru" class="form-select" required>
                                    <option value="">-- Pilih Guru --</option>
                                    <?php foreach ($guru_list as $guru): ?>
                                    <option value="<?= $guru['id_guru'] ?>" <?= ($edit_data && $edit_data['id_guru'] == $guru['id_guru']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($guru['nama_guru']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="id_mapel" class="form-label">Pilih Mata Pelajaran</label>
                                <select name="id_mapel" id="id_mapel" class="form-select" required>
                                    <option value="">-- Pilih Mapel --</option>
                                    <?php foreach ($all_mapel as $mapel): ?>
                                    <option value="<?= $mapel['id_mapel'] ?>" <?= ($edit_data && $edit_data['id_mapel'] == $mapel['id_mapel']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($mapel['nama_mapel']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label for="id_kelas" class="form-label">Pilih Kelas (bisa pilih banyak)</label>
                                <select name="id_kelas[]" id="id_kelas" class="form-select" required multiple style="min-height: 150px;">
                                    <?php 
                                    // Ambil semua kelas yang sudah dipilih jika edit
                                    $selected_kelas = [];
                                    if ($edit_data && isset($conn)) {
                                        // Jika edit, ambil semua kelas yang terdaftar untuk mapping ini
                                        $cek_stmt = $conn->prepare("SELECT id_kelas FROM guru_mapel_kelas WHERE id_guru = ? AND id_mapel = ?");
                                        if ($cek_stmt) {
                                            $cek_stmt->bind_param("ii", $edit_data['id_guru'], $edit_data['id_mapel']);
                                            $cek_stmt->execute();
                                            $result = $cek_stmt->get_result();
                                            while ($row = $result->fetch_assoc()) {
                                                $selected_kelas[] = $row['id_kelas'];
                                            }
                                            $cek_stmt->close();
                                        } else {
                                            // Jika koneksi gagal, setidaknya kelas yang ada di edit_data terpilih
                                            $selected_kelas[] = $edit_data['id_kelas'];
                                        }
                                    } elseif ($edit_data) {
                                        // Jika $conn tidak tersedia, setidaknya kelas yang ada di edit_data terpilih
                                        $selected_kelas[] = $edit_data['id_kelas'];
                                    }
                                    foreach ($kelas_list as $kelas): 
                                    ?>
                                    <option value="<?= $kelas['id_kelas'] ?>" <?= in_array($kelas['id_kelas'], $selected_kelas) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($kelas['nama_kelas']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-1 d-flex align-items-end">
                                <?php if ($edit_data): ?>
                                <button type="submit" name="update_mapping" class="btn btn-warning w-100">
                                    <i class="bi bi-pencil"></i> Update
                                </button>
                                <?php else: ?>
                                <button type="submit" name="save_mapping" class="btn btn-primary w-100">
                                    <i class="bi bi-save"></i> Simpan
                                </button>
                                <?php endif; ?>
                            </div>
                            <?php if ($edit_data): ?>
                            <div class="col-12 mt-2">
                                <a href="?#mapping" class="btn btn-secondary">Batal Edit</a>
                            </div>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>

                <!-- Tabel Daftar Mapping -->
                <div class="card">
                    <div class="card-header">
                        <h5><i class="bi bi-table"></i> Daftar Mapping Guru - Kelas - Mapel</h5>
                    </div>
                    <div class="card-body">
                        <!-- Form Filter Mapping -->
                        <form method="GET" class="row g-3 mb-4">
                            <div class="col-md-4">
                                <label for="filter_guru" class="form-label">Filter Berdasarkan Guru</label>
                                <select name="filter_guru" id="filter_guru" class="form-select" onchange="this.form.submit()">
                                    <option value="">-- Semua Guru --</option>
                                    <?php foreach ($guru_list as $guru): ?>
                                    <option value="<?= $guru['id_guru'] ?>" <?= (isset($_GET['filter_guru']) && $_GET['filter_guru'] == $guru['id_guru']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($guru['nama_guru']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="filter_kelas" class="form-label">Filter Berdasarkan Kelas</label>
                                <select name="filter_kelas" id="filter_kelas" class="form-select" onchange="this.form.submit()">
                                    <option value="">-- Semua Kelas --</option>
                                    <?php foreach ($kelas_list as $kelas): ?>
                                    <option value="<?= $kelas['id_kelas'] ?>" <?= (isset($_GET['filter_kelas']) && $_GET['filter_kelas'] == $kelas['id_kelas']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($kelas['nama_kelas']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <a href="?#mapping" class="btn btn-secondary w-100">
                                    <i class="bi bi-arrow-clockwise"></i> Reset Filter
                                </a>
                            </div>
                        </form>

                        <?php if (empty($mapping_data)): ?>
                            <div class="text-center py-5">
                                <i class="bi bi-inbox" style="font-size: 48px; color: #aaa;"></i>
                                <p class="mt-3 text-muted">Belum ada data mapping.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive table-responsive-desktop">
                                <table class="table table-bordered table-striped table-hover align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th>No</th>
                                            <th>Nama Guru</th>
                                            <th>Kelas</th>
                                            <th>Mata Pelajaran</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $no = 1; foreach ($mapping_data as $map): ?>
                                        <tr>
                                            <td><?= $no++ ?></td>
                                            <td><?= htmlspecialchars($map['nama_guru']) ?></td>
                                            <td><span class="badge bg-primary"><?= htmlspecialchars($map['nama_kelas']) ?></span></td>
                                            <td><?= htmlspecialchars($map['nama_mapel']) ?></td>
                                            <td>
                                                <a href="?edit_mapping=<?= $map['id'] ?>#mapping" class="btn btn-sm btn-warning me-1">
                                                    <i class="bi bi-pencil"></i> Edit
                                                </a>
                                                <a href="?hapus_mapping=<?= $map['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin ingin menghapus mapping ini?')">
                                                    <i class="bi bi-trash"></i> Hapus
                                                </a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- CARD MAPPING UNTUK MOBILE -->
                            <div class="row mobile-cards-wrap">
                                <?php $noMapCard = 1; foreach ($mapping_data as $map): ?>
                                <div class="col-12 col-md-6">
                                    <div class="card card-mapping border-primary shadow-sm">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                                <h5 class="card-title text-primary mb-0"><?= htmlspecialchars($map['nama_guru']) ?></h5>
                                                <span class="badge bg-primary flex-shrink-0"><?= htmlspecialchars($map['nama_kelas']) ?></span>
                                            </div>
                                            <p class="card-text"><strong>Mata Pelajaran:</strong> <?= htmlspecialchars($map['nama_mapel']) ?></p>
                                            <p class="card-text small text-muted mb-0">No. #<?= $noMapCard++ ?></p>
                                            <div class="mapping-actions mt-3">
                                                <a href="?edit_mapping=<?= (int)$map['id'] ?>#mapping" class="btn btn-warning btn-sm">
                                                    <i class="bi bi-pencil"></i> Edit
                                                </a>
                                                <a href="?hapus_mapping=<?= (int)$map['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin ingin menghapus mapping ini?')">
                                                    <i class="bi bi-trash"></i> Hapus
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Otomatis buka tab mapping jika ada parameter edit_mapping atau jika ada hash #mapping
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('edit_mapping') || window.location.hash === '#mapping') {
        const mappingTab = document.getElementById('mapping-tab');
        if (mappingTab) {
            const tab = new bootstrap.Tab(mappingTab);
            tab.show();
        }
    }
});
</script>
</body>
</html>
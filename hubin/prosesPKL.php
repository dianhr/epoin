<?php
session_start();
// ADDED: autoload for PhpSpreadsheet
require '../vendor/autoload.php';
include '../config/koneksi.php';

// ADDED: use statements
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

// Security: Check if user is admin or hubin
require_once __DIR__ . '/_auth.php';
hubin_require_auth();

// ADDED: Get filter values
$filter_kelas = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;
$filter_tingkat = isset($_GET['tingkat']) ? $_GET['tingkat'] : '';
$filter_jurusan = isset($_GET['jurusan']) ? (int)$_GET['jurusan'] : 0;
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

// Available tingkat options
$tingkat_options = ['x', 'xi', 'xii'];

// MERGED: message variables
$message = '';
$message_type = 'info';
$error_list = [];

// Handle POST requests for delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'delete') {
        $id_pkl = intval($_POST['id_pkl']);
        if ($id_pkl > 0) {
            $delete_stmt = $conn->prepare("DELETE FROM data_pkl WHERE id_pkl = ?");
            $delete_stmt->bind_param("i", $id_pkl);
            if ($delete_stmt->execute()) {
                $message = "Data PKL berhasil dihapus.";
                $message_type = 'success';
            } else {
                $message = "Gagal menghapus data PKL: " . $conn->error;
                $message_type = 'danger';
            }
            $delete_stmt->close();
        }
    } elseif ($action === 'bulk_delete') {
        if (isset($_POST['selected_ids']) && is_array($_POST['selected_ids']) && !empty($_POST['selected_ids'])) {
            $ids = array_map('intval', $_POST['selected_ids']);
            // Filter out any 0s that might result from invalid values
            $ids = array_filter($ids, fn($id) => $id > 0);

            if (!empty($ids)) {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $types = str_repeat('i', count($ids));
                
                $stmt = $conn->prepare("DELETE FROM data_pkl WHERE id_pkl IN ($placeholders)");
                $stmt->bind_param($types, ...$ids);
                
                if ($stmt->execute()) {
                    $deleted_count = $stmt->affected_rows;
                    $message = "{$deleted_count} data PKL berhasil dihapus.";
                    $message_type = 'success';
                } else {
                    $message = "Gagal menghapus data PKL: " . $conn->error;
                    $message_type = 'danger';
                }
                $stmt->close();
            }
        } else {
            $message = "Tidak ada data yang dipilih untuk dihapus.";
            $message_type = 'warning';
        }
    }
}

// ADDED: Get options for filters
$kelas_list = [];
$kelas_query = "SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas";
$kelas_result = $conn->query($kelas_query);
while ($row = $kelas_result->fetch_assoc()) {
    $kelas_list[] = $row;
}

$jurusan_list = [];
$jurusan_query = "SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan";
$jurusan_result = $conn->query($jurusan_query);
while ($row = $jurusan_result->fetch_assoc()) {
    $jurusan_list[] = $row;
}

// ADDED: Proses Import Excel
if (isset($_POST['import_pkl']) && isset($_FILES['excel_file'])) {
    if ($_FILES['excel_file']['error'] === UPLOAD_ERR_OK) {
        $file_extension = pathinfo($_FILES['excel_file']['name'], PATHINFO_EXTENSION);
        $allowed_extensions = ['xlsx', 'xls', 'csv'];

        if (in_array(strtolower($file_extension), $allowed_extensions)) {
            try {
                $spreadsheet = IOFactory::load($_FILES['excel_file']['tmp_name']);
                $worksheet = $spreadsheet->getActiveSheet();
                $rows = $worksheet->toArray();

                $conn->begin_transaction();

                // Prepared statements
                $stmt_get_siswa = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE nis = ?"); // Column 0
                $stmt_get_perusahaan = $conn->prepare("SELECT id_perusahaan FROM perusahaan WHERE nama_perusahaan = ?"); // Column 3
                $stmt_get_guru = $conn->prepare("SELECT id_guru FROM guru WHERE nama_guru = ?"); // Column 6

                // ADDED: Statements to auto-create company/teacher
                $stmt_insert_perusahaan = $conn->prepare("INSERT INTO perusahaan (nama_perusahaan, pembimbing_industri) VALUES (?, ?)");
                $stmt_update_perusahaan_pembimbing = $conn->prepare("UPDATE perusahaan SET pembimbing_industri = ? WHERE id_perusahaan = ?");
                $stmt_insert_guru = $conn->prepare("INSERT INTO guru (nama_guru) VALUES (?)");

                // Asumsi tabel data_pkl memiliki UNIQUE key pada id_siswa untuk ON DUPLICATE KEY UPDATE
                $stmt_upsert_pkl = $conn->prepare(
                    "INSERT INTO data_pkl (id_siswa, id_perusahaan, id_guru, mulai, akhir, nilai_pkl) 
                     VALUES (?, ?, ?, ?, ?, ?) 
                     ON DUPLICATE KEY UPDATE 
                        id_perusahaan = VALUES(id_perusahaan), id_guru = VALUES(id_guru), 
                        mulai = VALUES(mulai), akhir = VALUES(akhir), 
                        nilai_pkl = VALUES(nilai_pkl)"
                );

                if (!$stmt_get_siswa || !$stmt_get_perusahaan || !$stmt_get_guru || !$stmt_upsert_pkl || !$stmt_insert_perusahaan || !$stmt_update_perusahaan_pembimbing || !$stmt_insert_guru) {
                    throw new Exception("Gagal mempersiapkan query: " . $conn->error);
                }

                $success_count = 0;
                $skipped_count = 0;
                $new_perusahaan_count = 0;
                $new_guru_count = 0;

                // Mulai dari baris ke-2 (indeks 1)
                for ($i = 1; $i < count($rows); $i++) { // Skip header row
                    $row_data = $rows[$i];
                    $nis = trim($row_data[0] ?? ''); // A
                    $nama_perusahaan_raw = trim($row_data[3] ?? ''); // D
                    $mulai_raw = $row_data[4] ?? ''; // E
                    $akhir_raw = $row_data[5] ?? ''; // F
                    $nama_guru_raw = trim($row_data[6] ?? ''); // G
                    $pembimbing_industri_raw = trim($row_data[7] ?? ''); // H
                    $nilai_pkl_raw = trim($row_data[8] ?? ''); // I

                    if (empty($nis)) {
                        continue; // Lewati baris jika NIS kosong
                    }

                    // Cari siswa berdasarkan NIS
                    $stmt_get_siswa->bind_param("s", $nis);
                    $stmt_get_siswa->execute();
                    $result_siswa = $stmt_get_siswa->get_result();

                    if ($result_siswa->num_rows > 0) {
                        $id_siswa = $result_siswa->fetch_assoc()['id_siswa'];

                        // Ambil data pembimbing industri dari Excel
                        $pembimbing_industri = !empty($pembimbing_industri_raw) ? $pembimbing_industri_raw : null;

                        // Cari id_perusahaan
                        $id_perusahaan = null;
                        if (!empty($nama_perusahaan_raw)) {
                            $stmt_get_perusahaan->bind_param("s", $nama_perusahaan_raw);
                            $stmt_get_perusahaan->execute();
                            $result_perusahaan = $stmt_get_perusahaan->get_result();
                            if ($result_perusahaan->num_rows > 0) {
                                $id_perusahaan = $result_perusahaan->fetch_assoc()['id_perusahaan'];
                                // Jika perusahaan sudah ada, update nama pembimbingnya jika diisi di Excel
                                if ($pembimbing_industri !== null) {
                                    $stmt_update_perusahaan_pembimbing->bind_param("si", $pembimbing_industri, $id_perusahaan);
                                    $stmt_update_perusahaan_pembimbing->execute();
                                }
                            } else {
                                $stmt_insert_perusahaan->bind_param("ss", $nama_perusahaan_raw, $pembimbing_industri);
                                if ($stmt_insert_perusahaan->execute()) {
                                    $id_perusahaan = $conn->insert_id;
                                    $new_perusahaan_count++;
                                }
                            }
                        }

                        // ADDED: Validation for required fields
                        if ($id_perusahaan === null) {
                            $skipped_count++;
                            $error_list[] = "Baris " . ($i + 1) . " (NIS: $nis): Nama Perusahaan wajib diisi atau tidak valid.";
                            continue;
                        }

                        // Cari id_guru
                        $id_guru = null;
                        if (!empty($nama_guru_raw)) {
                            $stmt_get_guru->bind_param("s", $nama_guru_raw);
                            $stmt_get_guru->execute();
                            $result_guru = $stmt_get_guru->get_result();
                            if ($result_guru->num_rows > 0) {
                                $id_guru = $result_guru->fetch_assoc()['id_guru'];
                            } else {
                                // Auto-create new teacher
                                $stmt_insert_guru->bind_param("s", $nama_guru_raw);
                                if ($stmt_insert_guru->execute()) {
                                    $id_guru = $conn->insert_id;
                                    $new_guru_count++;
                                }
                            }
                        }

                        if ($id_guru === null) {
                            $skipped_count++;
                            $error_list[] = "Baris " . ($i + 1) . " (NIS: $nis): Nama Guru Pembimbing wajib diisi atau tidak valid.";
                            continue;
                        }
                        
                        // Sinkronisasi: Update is_pembimbing menjadi 1 agar guru tampil di bimbingan_guru.php
                        $stmt_update_pembimbing = $conn->prepare("UPDATE guru SET is_pembimbing = 1 WHERE id_guru = ?");
                        $stmt_update_pembimbing->bind_param("i", $id_guru);
                        $stmt_update_pembimbing->execute();
                        $stmt_update_pembimbing->close();

                        // Konversi tanggal dari format Excel
                        $mulai = !empty($mulai_raw) ? (is_numeric($mulai_raw) ? Date::excelToDateTimeObject($mulai_raw)->format('Y-m-d') : date('Y-m-d', strtotime($mulai_raw))) : null;
                        $akhir = !empty($akhir_raw) ? (is_numeric($akhir_raw) ? Date::excelToDateTimeObject($akhir_raw)->format('Y-m-d') : date('Y-m-d', strtotime($akhir_raw))) : null;

                        $nilai_pkl = !empty($nilai_pkl_raw) && is_numeric($nilai_pkl_raw) ? (float)$nilai_pkl_raw : null;

                        // Insert atau Update data PKL
                        $stmt_upsert_pkl->bind_param("iiissd", $id_siswa, $id_perusahaan, $id_guru, $mulai, $akhir, $nilai_pkl);
                        if ($stmt_upsert_pkl->execute()) {
                            $success_count++;
                        } else {
                            $skipped_count++;
                            $error_list[] = "Baris " . ($i + 1) . " (NIS: $nis): Gagal menyimpan ke database. Error: " . $stmt_upsert_pkl->error;
                        }
                    } else {
                        $skipped_count++;
                        $error_list[] = "Baris " . ($i + 1) . ": Siswa dengan NIS '$nis' tidak ditemukan.";
                    }
                }
                $conn->commit();
                $stmt_get_siswa->close();
                $stmt_get_perusahaan->close();
                $stmt_get_guru->close();
                $stmt_upsert_pkl->close();

                $message = "✅ Import selesai! {$success_count} data berhasil diproses.";
                if ($skipped_count > 0) {
                    $message .= " ⚠️ {$skipped_count} data dilewati.";
                    $message_type = "warning";
                } else {
                    $message_type = "success";
                }

            } catch (Exception $e) {
                $conn->rollback();
                $message = "❌ Terjadi kesalahan: " . $e->getMessage();
                $message_type = "danger";
            }
        } else {
            $message = "❌ Format file tidak valid. Gunakan .xlsx, .xls, atau .csv.";
            $message_type = "danger";
        }
    } else {
        $message = "❌ Gagal mengunggah file. Error code: " . $_FILES['excel_file']['error'];
        $message_type = "danger";
    }
}

// Pagination setup
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 30; // Default 30 data per halaman
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$offset = ($page - 1) * $limit;

// --- REVISED: Build WHERE clause for queries ---
$where_conditions = ["dp.mulai IS NOT NULL AND dp.akhir IS NOT NULL"];
$params = [];
$types = '';

if (!empty($search_query)) {
    $where_conditions[] = "s.nama_siswa LIKE ?";
    $params[] = "%" . $search_query . "%";
    $types .= 's';
}

if ($filter_kelas > 0) {
    $where_conditions[] = "s.id_kelas = ?";
    $params[] = $filter_kelas;
    $types .= 'i';
} elseif ($filter_jurusan > 0) {
    $where_conditions[] = "k.id_jurusan = ?";
    $params[] = $filter_jurusan;
    $types .= 'i';
}

if (!empty($filter_tingkat) && in_array(strtolower($filter_tingkat), $tingkat_options)) {
    $where_conditions[] = "LOWER(k.nama_kelas) LIKE ?";
    $params[] = strtolower($filter_tingkat) . '%';
    $types .= 's';
}

$where_clause = "WHERE " . implode(" AND ", $where_conditions);

// Hitung total data untuk pagination
$total_query_sql = "
    SELECT COUNT(dp.id_pkl) as total 
    FROM data_pkl dp
    JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    $where_clause
";
$stmt_total = $conn->prepare($total_query_sql);
if (!empty($types)) {
    $stmt_total->bind_param($types, ...$params);
}
$stmt_total->execute();
$total_result = $stmt_total->get_result();
$total_row = $total_result->fetch_assoc();
$total_data = $total_row['total'];
$total_pages = ceil($total_data / $limit);
$stmt_total->close();

// Query untuk mengambil data siswa yang memiliki jadwal PKL dengan limit dan offset
$query_sql = "
    SELECT 
        dp.id_pkl,
        s.nama_siswa, 
        k.nama_kelas, 
        p.nama_perusahaan, 
        dp.mulai, 
        dp.akhir
    FROM data_pkl dp
    JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
    $where_clause
    ORDER BY dp.mulai DESC, s.nama_siswa ASC
    LIMIT ? OFFSET ?
";

$stmt_data = $conn->prepare($query_sql);
$data_params = array_merge($params, [$limit, $offset]);
$data_types = $types . 'ii';
$stmt_data->bind_param($data_types, ...$data_params);
$stmt_data->execute();
$result = $stmt_data->get_result();

function getStatusPKL($mulai, $akhir) {
    $today = new DateTime();
    $mulai_date = new DateTime($mulai);
    $akhir_date = new DateTime($akhir);

    if ($today < $mulai_date) {
        return '<span class="badge bg-secondary">Belum Berangkat</span>';
    } elseif ($today >= $mulai_date && $today <= $akhir_date) {
        return '<span class="badge bg-primary">Sedang PKL</span>';
    } else {
        return '<span class="badge bg-success">Sudah Selesai</span>';
    }
}
require_once __DIR__ . '/_layout.php';
$prosesExtraHead = '<style>
    #btnBulkDelete { display: none; transition: all 0.3s ease; }
    #btnBulkDelete.show { display: inline-block; }
    tr.selected-row { background-color: #ecfdf5 !important; }
    .search-container { position: relative; }
    .autocomplete-dropdown { position: absolute; top: 100%; left: 0; right: 0; background: white; border: 1px solid #dee2e6; border-top: none; border-radius: 0 0 8px 8px; max-height: 250px; overflow-y: auto; display: none; z-index: 1000; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
    .autocomplete-item { padding: 10px 15px; cursor: pointer; border-bottom: 1px solid #f8f9fa; }
    .autocomplete-item:hover, .autocomplete-item.active { background-color: #ecfdf5; }
    .autocomplete-item strong { color: #065f46; }
    .search-input.has-results { border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
</style>';
hubin_render_layout_start('Proses & Monitoring PKL', 'prosesPKL.php', $prosesExtraHead);
?>
<div class="hubin-card p-3 p-md-4">
    <h2>Manajemen Keberangkatan & Kepulangan PKL</h2>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?= htmlspecialchars($message_type) ?> alert-dismissible fade show" role="alert">
            <?= $message ?>
            <?php if (!empty($error_list)): ?>
                <hr>
                <p class="mb-0">Detail data yang dilewati:</p>
                <ul class="mb-0" style="font-size: 0.9em;">
                    <?php foreach (array_slice($error_list, 0, 5) as $error_item): ?>
                        <li><?= htmlspecialchars($error_item) ?></li>
                    <?php endforeach; ?>
                    <?php if (count($error_list) > 5): ?>
                        <li>... dan <?= count($error_list) - 5 ?> lainnya.</li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    
    <!-- ADDED: Filter Form -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filter Data</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="search" class="form-label">Cari Nama Siswa</label> 
                    <div class="search-container">
                        <input type="text" class="form-control search-input" id="search" name="search" placeholder="Ketik nama..." value="<?= htmlspecialchars($search_query) ?>" autocomplete="off">
                        <div class="autocomplete-dropdown" id="autocomplete-dropdown"></div>
                    </div>
                </div>
                <div class="col-md-2">
                    <label for="tingkat" class="form-label">Tingkat</label>
                    <select name="tingkat" id="tingkat" class="form-select">
                        <option value="">-- Semua --</option>
                        <?php foreach ($tingkat_options as $tingkat): ?>
                            <option value="<?= $tingkat; ?>" <?= ($filter_tingkat == $tingkat) ? 'selected' : ''; ?>><?= strtoupper($tingkat); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="jurusan" class="form-label">Jurusan</label>
                    <select name="jurusan" id="jurusan" class="form-select">
                        <option value="0">-- Semua --</option>
                        <?php foreach ($jurusan_list as $jurusan): ?>
                            <option value="<?= $jurusan['id_jurusan']; ?>" <?= ($filter_jurusan == $jurusan['id_jurusan']) ? 'selected' : ''; ?>><?= htmlspecialchars($jurusan['nama_jurusan']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="kelas" class="form-label">Kelas</label>
                    <select name="kelas" id="kelas" class="form-select">
                        <option value="0">-- Semua --</option>
                        <?php foreach ($kelas_list as $kelas): ?>
                            <option value="<?= $kelas['id_kelas']; ?>" <?= ($filter_kelas == $kelas['id_kelas']) ? 'selected' : ''; ?>><?= htmlspecialchars($kelas['nama_kelas']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2"><button type="submit" class="btn btn-primary w-100">Filter</button><a href="prosesPKL.php" class="btn btn-secondary w-100">Reset</a></div>
            </form>
        </div>
    </div>
    
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="d-flex align-items-center gap-3">
            <button type="button" class="btn btn-danger" id="btnBulkDelete">
                <i class="fas fa-trash-alt me-1"></i> Hapus Terpilih
            </button>
            <span id="selectedCountText" class="fw-bold text-primary"></span>
            <div class="d-flex align-items-center gap-2">
                <label for="limitSelect" class="fw-bold">Tampilkan:</label>
                <select id="limitSelect" class="form-select" style="width: auto;" onchange="changeLimit()">
                    <option value="30" <?= $limit == 30 ? 'selected' : '' ?>>30</option>
                    <option value="100" <?= $limit == 100 ? 'selected' : '' ?>>100</option>
                    <option value="<?= $total_data ?>" <?= $limit == $total_data ? 'selected' : '' ?>>Semua</option>
                </select>
            </div>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#importModal">
                <i class="fas fa-file-excel me-1"></i> Import Data PKL
            </button>
            <a href="tambahPKL.php" class="btn btn-primary">
                <i class="fas fa-plus me-1"></i> Tambah Manual
            </a>
        </div>
    </div>
    <form id="bulkDeleteForm" action="prosesPKL.php" method="post">
        <input type="hidden" name="action" value="bulk_delete">
        <div class="table-responsive">
            <table class="table table-hover table-bordered">
            <thead class="table-light">
                <tr class="text-center">
                    <th width="3%"><input class="form-check-input" type="checkbox" id="selectAll"></th>
                    <th width="3%">No</th>
                    <th width="21%">Nama Siswa</th>
                    <th width="8%">Kelas</th>
                    <th width="20%">Perusahaan</th>
                    <th width="18%">Periode PKL</th>
                    <th width="11%">Lamanya PKL</th>
                    <th width="9%">Status</th>
                    <th width="11%; min-width: 100px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && $result->num_rows > 0): ?>
                    <?php $no = $offset + 1; ?>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr data-id="<?= $row['id_pkl']; ?>" data-nama-siswa="<?= htmlspecialchars($row['nama_siswa']); ?>">
                            <td class="text-center">
                                <input class="form-check-input select-item" type="checkbox" name="selected_ids[]" value="<?= $row['id_pkl']; ?>">
                            </td>
                            <td class="text-center"><?= $no++; ?></td>
                            <td><?= htmlspecialchars($row['nama_siswa']); ?></td>
                            <td style="white-space: nowrap;"><?= htmlspecialchars($row['nama_kelas'] ?? '-'); ?></td>
                            <td><?= htmlspecialchars($row['nama_perusahaan'] ?? '-'); ?></td>
                            <td class="text-center">
                                <?php
                                $bulan = [
                                    'Jan' => 'Januari', 'Feb' => 'Februari', 'Mar' => 'Maret', 
                                    'Apr' => 'April', 'May' => 'Mei', 'Jun' => 'Juni', 
                                    'Jul' => 'Juli', 'Aug' => 'Agustus', 'Sep' => 'September', 
                                    'Oct' => 'Oktober', 'Nov' => 'November', 'Dec' => 'Desember'
                                ];
                                $mulai = date('d M Y', strtotime($row['mulai']));
                                $akhir = date('d M Y', strtotime($row['akhir']));
                                $mulai = strtr($mulai, $bulan);
                                $akhir = strtr($akhir, $bulan);
                                echo htmlspecialchars($mulai) . ' - ' . htmlspecialchars($akhir);
                                ?>
                            </td>
                            <td class="text-center">
                                <?php
                                // Hitung lamanya PKL
                                if (!empty($row['mulai']) && !empty($row['akhir'])) {
                                    $date_mulai = new DateTime($row['mulai']);
                                    $date_akhir = new DateTime($row['akhir']);
                                    
                                    // Cek jika tanggal akhir lebih awal dari tanggal mulai (termasuk tanggal epoch 1970-01-01)
                                    if ($date_akhir < $date_mulai) {
                                        echo '-';
                                    } else {
                                        $interval = $date_mulai->diff($date_akhir);
                                        
                                        $lama = [];
                                        if ($interval->m > 0) $lama[] = $interval->m . ' bulan';
                                        if ($interval->d > 0) $lama[] = $interval->d . ' hari';
                                        
                                        echo !empty($lama) ? implode(', ', $lama) : '1 hari';
                                    }
                                } else {
                                    echo '-';
                                }
                                ?>
                            </td>
                            <td class="text-center">
                                <?= getStatusPKL($row['mulai'], $row['akhir']); ?>
                            </td>
                            <td class="text-center" style="white-space: nowrap;">
                                <a href="editPKL.php?id=<?= $row['id_pkl']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <button type="button" class="btn btn-sm btn-danger btn-delete" data-id="<?= $row['id_pkl']; ?>" title="Hapus">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" class="text-center">Tidak ada data siswa dengan jadwal PKL.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        </div>
    </form>
    

    <?php if ($total_pages > 1): ?>
    <div class="d-flex justify-content-between align-items-center mt-3">
        <div>
            Menampilkan <?= $offset + 1 ?> - <?= min($offset + $result->num_rows, $total_data) ?> dari <?= $total_data ?> data
        </div>
        <nav aria-label="Page navigation">
            <ul class="pagination mb-0">
                <?php
                $url_params = '&limit=' . $limit;
                if (!empty($search_query)) $url_params .= '&search=' . urlencode($search_query);
                if (!empty($filter_tingkat)) $url_params .= '&tingkat=' . $filter_tingkat;
                if ($filter_jurusan > 0) $url_params .= '&jurusan=' . $filter_jurusan;
                if ($filter_kelas > 0) $url_params .= '&kelas=' . $filter_kelas;
                $num_links_to_show = 5;
                $side_links = floor($num_links_to_show / 2);

                $start_page = $page - $side_links;
                $end_page = $page + $side_links;

                if ($start_page < 1) {
                    $start_page = 1;
                    $end_page = min($num_links_to_show, $total_pages);
                }

                if ($end_page > $total_pages) {
                    $end_page = $total_pages;
                    $start_page = max(1, $total_pages - $num_links_to_show + 1);
                }
                ?>

                <!-- Tombol First -->
                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=1<?= $url_params ?>">First</a>
                </li>

                <!-- Tombol Previous -->
                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $page - 1 ?><?= $url_params ?>" aria-label="Previous">
                        <span aria-hidden="true">&laquo;</span>
                    </a>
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

                <?php if ($end_page < $total_pages): ?>
                    <?php if ($end_page < $total_pages - 1): ?>
                        <li class="page-item disabled"><span class="page-link">...</span></li>
                    <?php endif; ?>
                    <li class="page-item"><a class="page-link" href="?page=<?= $total_pages ?><?= $url_params ?>"><?= $total_pages ?></a></li>
                <?php endif; ?>

                <!-- Tombol Next -->
                <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $page + 1 ?><?= $url_params ?>" aria-label="Next">
                        <span aria-hidden="true">&raquo;</span>
                    </a>
                </li>

                <!-- Tombol Last -->
                <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $total_pages ?><?= $url_params ?>">Last</a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="importModalLabel">Import Data Keberangkatan & Kepulangan PKL</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form action="prosesPKL.php" method="post" enctype="multipart/form-data">
            <div class="mb-3">
                <label for="excel_file" class="form-label">Pilih File Excel (XLS, XLSX)</label>
                <input type="file" class="form-control" id="excel_file" name="excel_file" accept=".xls,.xlsx,.csv" required>
            </div>
            <button type="submit" name="import_pkl" class="btn btn-success">Upload & Import</button>
        </form>

        <hr>
        <p>📥 Jika belum punya format, silakan unduh template berikut:</p>
        <a href="contoh_import_pkl.php" class="btn btn-outline-primary btn-sm">
            Download Template Excel
        </a>

        <h6 class="mt-3">📌 Contoh Format Excel:</h6>
        <div class="table-responsive">
            <table class="table table-bordered table-sm">
                <thead class="table-light">
                    <tr>
                                    <th>NIS</th>
                                    <th>Nama Siswa</th>
                                    <th>Kelas</th>
                                    <th>Nama Perusahaan</th>
                                    <th>Mulai PKL</th>
                                    <th>Akhir PKL</th>
                                    <th>Lamanya PKL</th>
                                    <th>Nama Guru Pembimbing</th>
                                    <th>Pembimbing Industri</th>
                                    <th>Nilai PKL</th>
                    </tr>
                </thead>
                <tbody>
                                <tr><td>123456789</td><td>Dian H Rusdiana</td><td>XII TEI 1</td><td>PT Maju Jaya</td><td>2024-07-01</td><td>2024-12-31</td><td>6 bulan</td><td>Pak Anto</td><td>Bapak Budi</td><td>85</td></tr>
                </tbody>
            </table>
        </div>
        <div class="form-text mt-2">
            <strong>Catatan:</strong><br>
            - Agar data dapat diupdate, tabel <code>data_pkl</code> di database harus memiliki <i>UNIQUE index</i> pada kolom <code>id_siswa</code>.<br>
            - Jika <strong>Nama Perusahaan</strong> atau <strong>Nama Guru Pembimbing</strong> tidak ditemukan, sistem akan otomatis membuat data baru.<br>
            - Kolom <strong>Pembimbing Industri</strong> akan memperbarui data di tabel perusahaan.
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form id="deleteForm" method="POST" action="prosesPKL.php">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="deleteModalLabel">Hapus Data PKL</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          Apakah Anda yakin ingin menghapus data PKL ini? Tindakan ini tidak dapat dibatalkan.
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id_pkl" id="delete_id_pkl">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-danger">Hapus</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Bulk Delete Confirmation Modal -->
<div class="modal fade" id="bulkDeleteModal" tabindex="-1" aria-labelledby="bulkDeleteModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="bulkDeleteModalLabel">Konfirmasi Hapus Massal</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p>Apakah Anda yakin ingin menghapus <strong id="bulkDeleteCount">0</strong> data PKL berikut?</p>
        <ul class="list-group list-group-flush" id="bulkDeleteList" style="max-height: 300px; overflow-y: auto;"></ul>
        <p class="text-danger mt-2 mb-0"><small>Tindakan ini tidak dapat dibatalkan.</small></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-danger" id="confirmBulkDeleteBtn">
          <i class="fas fa-trash-alt me-1"></i> Hapus Semua
        </button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  function changeLimit() {
    const limit = document.getElementById('limitSelect').value;
    const url = new URL(window.location.href);
    url.searchParams.set('limit', limit);
    url.searchParams.set('page', '1'); // Reset to page 1 when limit changes
    window.location.href = url.toString();
  }

  document.addEventListener('DOMContentLoaded', function () {
    var deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
    document.querySelectorAll('.btn-delete').forEach(function(button) {
      button.addEventListener('click', function() {
        var id_pkl = this.getAttribute('data-id');
        document.getElementById('delete_id_pkl').value = id_pkl;
        deleteModal.show();
      });
    });

    // --- Bulk Delete Logic (Refined) ---
    const selectAllCheckbox = document.getElementById('selectAll');
    const itemCheckboxes = document.querySelectorAll('.select-item');
    const bulkDeleteBtn = document.getElementById('btnBulkDelete');
    const selectedCountText = document.getElementById('selectedCountText');
    const bulkDeleteForm = document.getElementById('bulkDeleteForm');
    const bulkDeleteModal = new bootstrap.Modal(document.getElementById('bulkDeleteModal'));
    const bulkDeleteCountSpan = document.getElementById('bulkDeleteCount');
    const bulkDeleteList = document.getElementById('bulkDeleteList');
    const confirmBulkDeleteBtn = document.getElementById('confirmBulkDeleteBtn');

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function updateBulkUI() {
        const checkedItems = document.querySelectorAll('.select-item:checked');
        const checkedCount = checkedItems.length;

        if (checkedCount > 0) {
            bulkDeleteBtn.classList.add('show');
            selectedCountText.textContent = `${checkedCount} data dipilih`;
        } else {
            bulkDeleteBtn.classList.remove('show');
            selectedCountText.textContent = '';
        }
        
        // Highlight rows
        document.querySelectorAll('tbody tr[data-id]').forEach(row => {
            const checkbox = row.querySelector('.select-item');
            if (checkbox && checkbox.checked) {
                row.classList.add('selected-row');
            } else {
                row.classList.remove('selected-row');
            }
        });
        
        if (itemCheckboxes.length > 0) {
            selectAllCheckbox.checked = (checkedCount === itemCheckboxes.length);
            selectAllCheckbox.indeterminate = (checkedCount > 0 && checkedCount < itemCheckboxes.length);
        }
    }

    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function() {
            itemCheckboxes.forEach(cb => { cb.checked = this.checked; });
            updateBulkUI();
        });
    }

    itemCheckboxes.forEach(cb => { cb.addEventListener('change', updateBulkUI); });

    // Click row to toggle checkbox
    document.querySelectorAll('tbody tr[data-id]').forEach(row => {
        row.addEventListener('click', function(e) {
            if (e.target.closest('button') || e.target.closest('a') || e.target.tagName === 'INPUT') {
                return;
            }
            const checkbox = this.querySelector('.select-item');
            if (checkbox) {
                checkbox.checked = !checkbox.checked;
                const event = new Event('change', { bubbles: true });
                checkbox.dispatchEvent(event);
            }
        });
    });

    if (bulkDeleteBtn) {
        bulkDeleteBtn.addEventListener('click', function() {
            const checkedItems = document.querySelectorAll('.select-item:checked');
            if (checkedItems.length === 0) return;

            bulkDeleteList.innerHTML = '';
            checkedItems.forEach(item => {
                const row = item.closest('tr');
                const studentName = row.dataset.namaSiswa || `ID: ${item.value}`;
                const li = document.createElement('li');
                li.className = 'list-group-item';
                li.innerHTML = `<i class="fas fa-user-graduate text-muted me-2"></i> ${escapeHtml(studentName)}`;
                bulkDeleteList.appendChild(li);
            });
            
            bulkDeleteCountSpan.textContent = checkedItems.length;
            bulkDeleteModal.show();
        });
    }

    if (confirmBulkDeleteBtn) {
        confirmBulkDeleteBtn.addEventListener('click', () => bulkDeleteForm.submit());
    }

    updateBulkUI(); // Initial check on page load

    // --- Autocomplete Search Logic ---
    let searchTimeout;
    let currentFocus = -1;
    const searchInput = document.getElementById('search');
    const autocompleteDropdown = document.getElementById('autocomplete-dropdown');

    if (searchInput) {
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            const query = this.value.trim();
            
            if (query.length < 2) {
                autocompleteDropdown.style.display = 'none';
                this.classList.remove('has-results');
                return;
            }

            searchTimeout = setTimeout(() => {
                // Using the existing siswa_search.php endpoint
                fetch(`../autocomplete/siswa_search.php?q=${encodeURIComponent(query)}`)
                    .then(response => response.json())
                    .then(data => {
                        autocompleteDropdown.innerHTML = '';
                        currentFocus = -1;
                        
                        if (data.length > 0) {
                            data.forEach((item) => {
                                const div = document.createElement('div');
                                div.className = 'autocomplete-item';
                                div.innerHTML = `
                                    <strong>${escapeHtml(item.nama_siswa)}</strong><br>
                                    <small class="text-muted">${escapeHtml(item.nama_kelas || 'Belum ada kelas')}</small>
                                `;
                                div.addEventListener('click', function() {
                                    searchInput.value = item.nama_siswa;
                                    autocompleteDropdown.style.display = 'none';
                                    searchInput.classList.remove('has-results');
                                    // Submit the form to apply the filter
                                    searchInput.form.submit();
                                });
                                autocompleteDropdown.appendChild(div);
                            });
                            autocompleteDropdown.style.display = 'block';
                            searchInput.classList.add('has-results');
                        } else {
                            autocompleteDropdown.style.display = 'none';
                            searchInput.classList.remove('has-results');
                        }
                    })
                    .catch(error => {
                        console.error('Error fetching autocomplete data:', error);
                        autocompleteDropdown.style.display = 'none';
                        searchInput.classList.remove('has-results');
                    });
            }, 300);
        });

        // Keyboard navigation
        searchInput.addEventListener('keydown', function(e) {
            const items = autocompleteDropdown.getElementsByClassName('autocomplete-item');
            if (items.length === 0) return;

            if (e.keyCode === 40) { // Arrow Down
                currentFocus++;
                addActive(items);
                e.preventDefault();
            } else if (e.keyCode === 38) { // Arrow Up
                currentFocus--;
                addActive(items);
                e.preventDefault();
            } else if (e.keyCode === 13) { // Enter
                e.preventDefault();
                if (currentFocus > -1 && items[currentFocus]) {
                    items[currentFocus].click();
                } else {
                    this.form.submit();
                }
            } else if (e.keyCode === 27) { // Escape
                autocompleteDropdown.style.display = 'none';
                searchInput.classList.remove('has-results');
            }
        });

        function addActive(items) {
            if (!items) return false;
            removeActive(items);
            if (currentFocus >= items.length) currentFocus = 0;
            if (currentFocus < 0) currentFocus = (items.length - 1);
            if (items[currentFocus]) {
                items[currentFocus].classList.add('active');
            }
        }

        function removeActive(items) {
            for (let i = 0; i < items.length; i++) {
                items[i].classList.remove('active');
            }
        }

        // Close dropdown when clicking outside
        document.addEventListener('click', function(e) {
            if (!searchInput.contains(e.target) && !autocompleteDropdown.contains(e.target)) {
                autocompleteDropdown.style.display = 'none';
                searchInput.classList.remove('has-results');
            }
        });
    }
  });
</script>
<?php hubin_render_layout_end(); ?>
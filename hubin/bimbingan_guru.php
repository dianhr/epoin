<?php
session_start();
include '../config/koneksi.php';

// Cek apakah kolom is_pembimbing sudah ada, jika belum buat otomatis
$check_column = $conn->query("SHOW COLUMNS FROM guru LIKE 'is_pembimbing'");
if ($check_column->num_rows == 0) {
    $conn->query("ALTER TABLE guru ADD COLUMN is_pembimbing TINYINT(1) NOT NULL DEFAULT 0");
}

// Pengecekan Keamanan
require_once __DIR__ . '/_auth.php';
hubin_require_auth();

// Kolom ini belum ada pada beberapa versi skema data_pkl.
$check_pembimbing_column = $conn->query("SHOW COLUMNS FROM data_pkl LIKE 'pembimbing_industri'");
if (!$check_pembimbing_column) {
    die("Gagal memeriksa kolom pembimbing_industri: " . $conn->error);
}
if ($check_pembimbing_column->num_rows === 0 && !$conn->query("ALTER TABLE data_pkl ADD COLUMN pembimbing_industri VARCHAR(150) DEFAULT NULL")) {
    die("Gagal menambahkan kolom pembimbing_industri: " . $conn->error);
}

// Sinkronisasi: Set is_pembimbing = 1 untuk semua guru yang memiliki data PKL sebagai pembimbing
$sync_query = "
    UPDATE guru g
    JOIN (SELECT DISTINCT id_guru FROM data_pkl WHERE id_guru IS NOT NULL) dp ON g.id_guru = dp.id_guru
    SET g.is_pembimbing = 1
";
$conn->query($sync_query);

// Handle aksi tambah, edit, hapus
$success = $error = "";
if (empty($_SESSION['csrf_bimbingan_guru'])) {
    $_SESSION['csrf_bimbingan_guru'] = bin2hex(random_bytes(16));
}
$csrf_bg = $_SESSION['csrf_bimbingan_guru'];

// Helper: pastikan kolom data_pkl.id_guru mengizinkan NULL agar tidak bentrok dengan FK fk_data_pkl_guru saat reset bimbingan
function hubin_ensure_data_pkl_guru_nullable(mysqli $conn): bool
{
    $col = null;
    if ($res = @$conn->query("SHOW COLUMNS FROM data_pkl LIKE 'id_guru'")) {
        $col = $res->fetch_assoc();
    }
    if (!$col) {
        return false;
    }
    if (strtoupper((string)($col['Null'] ?? '')) === 'YES') {
        return true;
    }
    $colType = trim((string)($col['Type'] ?? 'INT'));
    if ($colType === '') {
        $colType = 'INT';
    }
    try {
        return (bool)$conn->query("ALTER TABLE data_pkl MODIFY COLUMN id_guru {$colType} NULL DEFAULT NULL");
    } catch (Throwable $e) {
        return false;
    }
}

// ========== FITUR RESET DAFTAR BIMBINGAN GURU ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_bimbingan_guru'])) {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    $reset_id_guru = intval($_POST['id_guru'] ?? 0);
    if (!hash_equals($csrf_bg, $postedCsrf)) {
        $_SESSION['error_message'] = "Token keamanan tidak valid. Silakan coba lagi.";
    } elseif ($reset_id_guru <= 0) {
        $_SESSION['error_message'] = "ID guru tidak valid.";
    } else {
        $nama_g_reset = 'Guru #' . $reset_id_guru;
        if ($stNg = $conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1")) {
            $stNg->bind_param('i', $reset_id_guru);
            if ($stNg->execute() && ($rng = $stNg->get_result()->fetch_assoc()) && !empty($rng['nama_guru'])) {
                $nama_g_reset = (string)$rng['nama_guru'];
            }
            $stNg->close();
        }

        if (!hubin_ensure_data_pkl_guru_nullable($conn)) {
            $_SESSION['error_message'] = "Gagal mengubah kolom data_pkl.id_guru menjadi nullable (dibutuhkan oleh relasi foreign key guru).";
        } else {
            try {
                $stReset = $conn->prepare("UPDATE data_pkl SET id_guru = NULL WHERE id_guru = ?");
                if ($stReset) {
                    $stReset->bind_param('i', $reset_id_guru);
                    if ($stReset->execute()) {
                        $jmlReset = (int)$stReset->affected_rows;
                        $_SESSION['success_message'] = "Daftar bimbingan guru '{$nama_g_reset}' berhasil direset ({$jmlReset} siswa dilepas dari bimbingan, data penempatan DUDI siswa tetap aman).";
                    } else {
                        $_SESSION['error_message'] = "Gagal mereset daftar bimbingan: " . $stReset->error;
                    }
                    $stReset->close();
                } else {
                    $_SESSION['error_message'] = "Gagal menyiapkan perintah reset: " . $conn->error;
                }
            } catch (Throwable $e) {
                $_SESSION['error_message'] = "Gagal mereset daftar bimbingan: " . $e->getMessage();
            }
        }
    }
    header("Location: bimbingan_guru.php#daftar-guru");
    exit;
}

// ========== FITUR BULK RESET DAFTAR BIMBINGAN GURU ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_reset_bimbingan_guru'])) {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    $bulkMode = (string)($_POST['bulk_reset_mode'] ?? 'selected');
    if (!hash_equals($csrf_bg, $postedCsrf)) {
        $_SESSION['error_message'] = "Token keamanan tidak valid. Silakan coba lagi.";
    } elseif (!hubin_ensure_data_pkl_guru_nullable($conn)) {
        $_SESSION['error_message'] = "Gagal mengubah kolom data_pkl.id_guru menjadi nullable (dibutuhkan oleh relasi foreign key guru).";
    } else {
        try {
            if ($bulkMode === 'all') {
                $confirmWord = trim((string)($_POST['bulk_confirm_text'] ?? ''));
                if (strtoupper($confirmWord) !== 'RESET SEMUA') {
                    $_SESSION['error_message'] = "Konfirmasi teks tidak sesuai. Ketik 'RESET SEMUA' untuk mereset seluruh bimbingan.";
                } else {
                    $jmlGuruAktif = 0;
                    if ($rCnt = @$conn->query("SELECT COUNT(DISTINCT id_guru) AS jg FROM data_pkl WHERE id_guru IS NOT NULL AND id_guru > 0")) {
                        $jmlGuruAktif = (int)($rCnt->fetch_assoc()['jg'] ?? 0);
                    }
                    if ($conn->query("UPDATE data_pkl SET id_guru = NULL WHERE id_guru IS NOT NULL AND id_guru > 0")) {
                        $jmlSiswaReset = (int)$conn->affected_rows;
                        $_SESSION['success_message'] = "Bulk reset SEMUA bimbingan berhasil ({$jmlGuruAktif} guru pembimbing, {$jmlSiswaReset} siswa dilepas dari bimbingan; data penempatan DUDI siswa tetap aman).";
                    } else {
                        $_SESSION['error_message'] = "Gagal melakukan bulk reset semua bimbingan: " . $conn->error;
                    }
                }
            } else {
                $rawIds = $_POST['guru_ids'] ?? [];
                if (!is_array($rawIds)) {
                    $rawIds = [];
                }
                $guruIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), function ($v) {
                    return $v > 0;
                })));
                if (empty($guruIds)) {
                    $_SESSION['error_message'] = "Tidak ada guru pembimbing yang dipilih untuk direset.";
                } else {
                    $placeholders = implode(',', array_fill(0, count($guruIds), '?'));
                    $types = str_repeat('i', count($guruIds));
                    $sqlBulk = "UPDATE data_pkl SET id_guru = NULL WHERE id_guru IN ({$placeholders})";
                    $stBulk = $conn->prepare($sqlBulk);
                    if ($stBulk) {
                        $stBulk->bind_param($types, ...$guruIds);
                        if ($stBulk->execute()) {
                            $jmlSiswaReset = (int)$stBulk->affected_rows;
                            $jmlGuruDipilih = count($guruIds);
                            $_SESSION['success_message'] = "Bulk reset berhasil untuk {$jmlGuruDipilih} guru pembimbing ({$jmlSiswaReset} siswa dilepas dari bimbingan; data penempatan DUDI siswa tetap aman).";
                        } else {
                            $_SESSION['error_message'] = "Gagal melakukan bulk reset bimbingan: " . $stBulk->error;
                        }
                        $stBulk->close();
                    } else {
                        $_SESSION['error_message'] = "Gagal menyiapkan perintah bulk reset: " . $conn->error;
                    }
                }
            }
        } catch (Throwable $e) {
            $_SESSION['error_message'] = "Gagal melakukan bulk reset bimbingan: " . $e->getMessage();
        }
    }
    header("Location: bimbingan_guru.php#daftar-guru");
    exit;
}

// ========== FITUR TAMBAH GURU PEMBIMBING ==========
// Tambah guru yang sudah ada menjadi guru pembimbing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_guru'])) {
    $id_guru = intval($_POST['id_guru']); // Ambil ID guru dari dropdown
    
    // Cek apakah guru sudah terdaftar sebagai pembimbing
    $check_guru = "SELECT id_guru FROM guru WHERE id_guru = ? AND is_pembimbing = 1";
    $stmt_check = $conn->prepare($check_guru);
    $stmt_check->bind_param("i", $id_guru);
    $stmt_check->execute();
    $check_result = $stmt_check->get_result();
    
    if ($check_result->num_rows > 0) {
        $_SESSION['error_message'] = "Guru ini sudah menjadi guru pembimbing.";
    } else {
        // Update status is_pembimbing menjadi 1 (aktif sebagai pembimbing)
        $sql = "UPDATE guru SET is_pembimbing = 1 WHERE id_guru = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id_guru);
        
        if ($stmt->execute()) {
            // Ambil nama guru untuk pesan sukses
            $get_nama = $conn->query("SELECT nama_guru FROM guru WHERE id_guru = $id_guru");
            $nama_guru = $get_nama->fetch_assoc()['nama_guru'];
            $_SESSION['success_message'] = "Guru '$nama_guru' berhasil ditambahkan sebagai guru pembimbing.";
        } else {
            $_SESSION['error_message'] = "Gagal menambahkan guru: " . $stmt->error;
        }
        $stmt->close();
    }
    $stmt_check->close();
    header("Location: bimbingan_guru.php");
    exit;
}

// Hapus data siswa
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id_pkl'])) {
    $id_pkl = intval($_GET['id_pkl']);
    $delete_sql = "DELETE FROM data_pkl WHERE id_pkl = ?";
    $stmt = $conn->prepare($delete_sql);
    $stmt->bind_param("i", $id_pkl);
    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Data siswa berhasil dihapus dari bimbingan.";
    } else {
        $_SESSION['error_message'] = "Gagal menghapus data: " . $stmt->error;
    }
    $stmt->close();
    header("Location: bimbingan_guru.php");
    exit;
}

// Hapus guru dari daftar pembimbing
if (isset($_GET['action']) && $_GET['action'] == 'delete_guru' && isset($_GET['id_guru'])) {
    $id_guru = intval($_GET['id_guru']);
    // Cek apakah guru masih memiliki siswa
    $check_siswa = $conn->query("SELECT COUNT(*) as jml FROM data_pkl WHERE id_guru = $id_guru");
    $jml_siswa = $check_siswa->fetch_assoc()['jml'];
    
    if ($jml_siswa > 0) {
        $_SESSION['error_message'] = "Guru masih memiliki $jml_siswa orang siswa bimbingan, tidak bisa dihapus dari pembimbing.";
    } else {
        // Update status is_pembimbing menjadi 0
        $sql = "UPDATE guru SET is_pembimbing = 0 WHERE id_guru = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id_guru);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Guru berhasil dihapus dari daftar pembimbing.";
        } else {
            $_SESSION['error_message'] = "Gagal menghapus guru: " . $stmt->error;
        }
        $stmt->close();
    }
    header("Location: bimbingan_guru.php");
    exit;
}

// Update data siswa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_pkl'])) {
    $id_pkl = intval($_POST['id_pkl']);
    $id_siswa = intval($_POST['id_siswa']);
    $id_perusahaan = intval($_POST['id_perusahaan']);
    $id_guru = intval($_POST['id_guru']);
    $mulai = $conn->real_escape_string($_POST['mulai']);
    $akhir = $conn->real_escape_string($_POST['akhir']);
    $pembimbing_industri = $conn->real_escape_string($_POST['pembimbing_industri']);
    $nilai_pkl = floatval($_POST['nilai_pkl']);

    $sql = "UPDATE data_pkl SET id_siswa = ?, id_perusahaan = ?, id_guru = ?, mulai = ?, akhir = ?, pembimbing_industri = ?, nilai_pkl = ? WHERE id_pkl = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iiisssdi", $id_siswa, $id_perusahaan, $id_guru, $mulai, $akhir, $pembimbing_industri, $nilai_pkl, $id_pkl);
    
    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Data siswa berhasil diperbarui.";
    } else {
        $_SESSION['error_message'] = "Gagal memperbarui data: " . $stmt->error;
    }
    $stmt->close();
    header("Location: bimbingan_guru.php");
    exit;
}

// Tambah data siswa baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_pkl'])) {
    $id_siswa = intval($_POST['id_siswa']);
    $id_perusahaan = intval($_POST['id_perusahaan']);
    $id_guru = intval($_POST['id_guru']);
    $mulai = $conn->real_escape_string($_POST['mulai']);
    $akhir = $conn->real_escape_string($_POST['akhir']);
    $pembimbing_industri = $conn->real_escape_string($_POST['pembimbing_industri']);
    $nilai_pkl = floatval($_POST['nilai_pkl']);

    // Cek apakah siswa sudah punya data PKL
    $check_sql = "SELECT id_pkl FROM data_pkl WHERE id_siswa = ?";
    $check_stmt = $conn->prepare($check_sql);
    if (!$check_stmt) {
        $_SESSION['error_message'] = "Gagal menyiapkan pemeriksaan siswa: " . $conn->error;
        header("Location: bimbingan_guru.php");
        exit;
    }
    $check_stmt->bind_param("i", $id_siswa);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $_SESSION['error_message'] = "Siswa ini sudah terdaftar dalam bimbingan guru lain.";
    } else {
        $sql = "INSERT INTO data_pkl (id_siswa, id_perusahaan, id_guru, mulai, akhir, pembimbing_industri, nilai_pkl) VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            $_SESSION['error_message'] = "Gagal menyiapkan penambahan siswa: " . $conn->error;
        } else {
            $stmt->bind_param("iiisssd", $id_siswa, $id_perusahaan, $id_guru, $mulai, $akhir, $pembimbing_industri, $nilai_pkl);

            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Siswa berhasil ditambahkan ke bimbingan.";
            } else {
                $_SESSION['error_message'] = "Gagal menambahkan data: " . $stmt->error;
            }
            $stmt->close();
        }
    }
    $check_stmt->close();
    header("Location: bimbingan_guru.php");
    exit;
}

// Ambil pesan sukses/error dari session
if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $error = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Ambil SEMUA guru terlebih dahulu dengan query yang hanya menampilkan guru pembimbing
$all_guru = $conn->query("SELECT id_guru, nama_guru FROM guru WHERE is_pembimbing = 1 ORDER BY nama_guru");

// Ambil semua data untuk dropdown
$guru_list = $conn->query("SELECT id_guru, nama_guru FROM guru ORDER BY nama_guru");
$siswa_list = $conn->query("SELECT s.id_siswa, s.nama_siswa, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas ORDER BY s.nama_siswa");
$perusahaan_list = $conn->query("SELECT id_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan");
require_once __DIR__ . '/_layout.php';
$bimbinganExtraHead = '
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<style>
    .ts-wrapper.single .ts-control { border-radius: 10px; min-height: 36px; padding: 4px 10px; font-size: 0.88rem; }
    .ts-dropdown { border-radius: 10px; box-shadow: 0 10px 25px rgba(4, 40, 31, 0.14); border-color: #d1e3dc; z-index: 1060; }
    .ts-dropdown .active { background-color: #ecfdf5 !important; color: #065f46 !important; font-weight: 600; }
</style>';
hubin_render_layout_start('Bimbingan Guru PKL', 'bimbingan_guru.php', $bimbinganExtraHead);
?>
<div class="hubin-card p-3 p-md-4">
    <h4 class="fw-bold mb-3"><i class="bi bi-person-workspace text-success me-2"></i>Daftar Bimbingan Guru PKL</h4>
    
    <!-- Pesan Sukses/Error -->
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i><?= $success ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i><?= $error ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>


    <?php
    $detail_per_page = 50;
    $detail_page = max(1, (int) ($_GET['detail_page'] ?? 1));
    $search_detail_q = trim((string)($_GET['q_detail'] ?? ''));
    $detail_search_qs = $search_detail_q !== '' ? ('&q_detail=' . urlencode($search_detail_q)) : '';

    if ($search_detail_q !== '') {
        $likeDetail = '%' . $search_detail_q . '%';
        $stDCnt = $conn->prepare("
            SELECT COUNT(*) AS total
            FROM data_pkl dp
            JOIN guru g ON dp.id_guru = g.id_guru
            JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
            LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            LEFT JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
            WHERE g.nama_guru LIKE ? OR s.nama_siswa LIKE ? OR k.nama_kelas LIKE ? OR p.nama_perusahaan LIKE ?
        ");
        $stDCnt->bind_param("ssss", $likeDetail, $likeDetail, $likeDetail, $likeDetail);
        $stDCnt->execute();
        $detail_total = (int)($stDCnt->get_result()->fetch_assoc()['total'] ?? 0);
        $stDCnt->close();
    } else {
        $detail_count_result = $conn->query("
            SELECT COUNT(*) AS total
            FROM data_pkl dp
            JOIN guru g ON dp.id_guru = g.id_guru
            JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
        ");
        if (!$detail_count_result) {
            die("Gagal menghitung data detail bimbingan: " . $conn->error);
        }
        $detail_total = (int) $detail_count_result->fetch_assoc()['total'];
    }
    $detail_total_pages = max(1, (int) ceil($detail_total / $detail_per_page));
    $detail_page = min($detail_page, $detail_total_pages);
    $detail_offset = ($detail_page - 1) * $detail_per_page;
    $detail_start_page = max(1, min($detail_page - 2, $detail_total_pages - 4));
    $detail_end_page = min($detail_total_pages, $detail_start_page + 4);

    // Ambil satu halaman detail siswa PKL.
    if ($search_detail_q !== '') {
        $likeDetail = '%' . $search_detail_q . '%';
        $detail_sql = "
            SELECT 
                dp.id_pkl,
                g.nama_guru,
                s.nama_siswa,
                k.nama_kelas,
                p.nama_perusahaan,
                dp.mulai,
                dp.akhir,
                dp.nilai_pkl,
                dp.id_perusahaan,
                dp.id_siswa,
                dp.id_guru,
                dp.pembimbing_industri
            FROM data_pkl dp
            JOIN guru g ON dp.id_guru = g.id_guru
            JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
            LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            LEFT JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
            WHERE g.nama_guru LIKE ? OR s.nama_siswa LIKE ? OR k.nama_kelas LIKE ? OR p.nama_perusahaan LIKE ?
            ORDER BY g.nama_guru, s.nama_siswa, dp.id_pkl
            LIMIT ? OFFSET ?
        ";
        $detail_stmt = $conn->prepare($detail_sql);
        if (!$detail_stmt) {
            die("Gagal menyiapkan data detail bimbingan: " . $conn->error);
        }
        $detail_stmt->bind_param("ssssii", $likeDetail, $likeDetail, $likeDetail, $likeDetail, $detail_per_page, $detail_offset);
    } else {
        $detail_sql = "
            SELECT 
                dp.id_pkl,
                g.nama_guru,
                s.nama_siswa,
                k.nama_kelas,
                p.nama_perusahaan,
                dp.mulai,
                dp.akhir,
                dp.nilai_pkl,
                dp.id_perusahaan,
                dp.id_siswa,
                dp.id_guru,
                dp.pembimbing_industri
            FROM data_pkl dp
            JOIN guru g ON dp.id_guru = g.id_guru
            JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
            LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            LEFT JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
            ORDER BY g.nama_guru, s.nama_siswa, dp.id_pkl
            LIMIT ? OFFSET ?
        ";
        $detail_stmt = $conn->prepare($detail_sql);
        if (!$detail_stmt) {
            die("Gagal menyiapkan data detail bimbingan: " . $conn->error);
        }
        $detail_stmt->bind_param("ii", $detail_per_page, $detail_offset);
    }
    if (!$detail_stmt->execute()) {
        die("Gagal mengambil data detail bimbingan: " . $detail_stmt->error);
    }
    $all_siswa_pkl = $detail_stmt->get_result();
    ?>

    <!-- Tombol Tambah Guru Pembimbing -->
    <div class="mb-3 d-flex gap-2">
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addGuruModal">
            <i class="fas fa-user-plus me-1"></i>Tambah Guru Pembimbing
        </button>
    </div>

    <!-- TABEL DAFTAR GURU PEMBIMBING (SEMUA GURU YANG SUDAH DITAMBAHKAN) -->
    <?php
    $search_guru_id = isset($_GET['search_guru_id']) ? (int)$_GET['search_guru_id'] : 0;
    $search_guru_q = trim((string)($_GET['q_guru'] ?? ''));

    $guru_per_page = 50;
    $guru_page = max(1, (int) ($_GET['guru_page'] ?? 1));
    if ($search_guru_id > 0) {
        $stGCnt = $conn->prepare("SELECT COUNT(*) AS total FROM guru WHERE is_pembimbing = 1 AND id_guru = ?");
        $stGCnt->bind_param("i", $search_guru_id);
        $stGCnt->execute();
        $guru_total = (int)($stGCnt->get_result()->fetch_assoc()['total'] ?? 0);
        $stGCnt->close();
    } elseif ($search_guru_q !== '') {
        $likeGuru = '%' . $search_guru_q . '%';
        $stGCnt = $conn->prepare("SELECT COUNT(*) AS total FROM guru WHERE is_pembimbing = 1 AND nama_guru LIKE ?");
        $stGCnt->bind_param("s", $likeGuru);
        $stGCnt->execute();
        $guru_total = (int)($stGCnt->get_result()->fetch_assoc()['total'] ?? 0);
        $stGCnt->close();
    } else {
        $guru_count_result = $conn->query("SELECT COUNT(*) AS total FROM guru WHERE is_pembimbing = 1");
        if (!$guru_count_result) {
            die("Gagal menghitung guru pembimbing: " . $conn->error);
        }
        $guru_total = (int) $guru_count_result->fetch_assoc()['total'];
    }
    $guru_total_pages = max(1, (int) ceil($guru_total / $guru_per_page));
    $guru_page = min($guru_page, $guru_total_pages);
    $guru_offset = ($guru_page - 1) * $guru_per_page;
    $guru_start_page = max(1, min($guru_page - 2, $guru_total_pages - 4));
    $guru_end_page = min($guru_total_pages, $guru_start_page + 4);

    if ($search_guru_id > 0) {
        $guru_with_count_stmt = $conn->prepare("
            SELECT 
                g.id_guru,
                g.nama_guru,
                COUNT(dp.id_pkl) as jml_siswa
            FROM guru g
            LEFT JOIN data_pkl dp ON g.id_guru = dp.id_guru
            WHERE g.is_pembimbing = 1 AND g.id_guru = ?
            GROUP BY g.id_guru, g.nama_guru
            ORDER BY g.nama_guru, g.id_guru
            LIMIT ? OFFSET ?
        ");
        $guru_with_count_stmt->bind_param("iii", $search_guru_id, $guru_per_page, $guru_offset);
    } elseif ($search_guru_q !== '') {
        $likeGuru = '%' . $search_guru_q . '%';
        $guru_with_count_stmt = $conn->prepare("
            SELECT 
                g.id_guru,
                g.nama_guru,
                COUNT(dp.id_pkl) as jml_siswa
            FROM guru g
            LEFT JOIN data_pkl dp ON g.id_guru = dp.id_guru
            WHERE g.is_pembimbing = 1 AND g.nama_guru LIKE ?
            GROUP BY g.id_guru, g.nama_guru
            ORDER BY g.nama_guru, g.id_guru
            LIMIT ? OFFSET ?
        ");
        $guru_with_count_stmt->bind_param("sii", $likeGuru, $guru_per_page, $guru_offset);
    } else {
        $guru_with_count_stmt = $conn->prepare("
            SELECT 
                g.id_guru,
                g.nama_guru,
                COUNT(dp.id_pkl) as jml_siswa
            FROM guru g
            LEFT JOIN data_pkl dp ON g.id_guru = dp.id_guru
            WHERE g.is_pembimbing = 1
            GROUP BY g.id_guru, g.nama_guru
            ORDER BY g.nama_guru, g.id_guru
            LIMIT ? OFFSET ?
        ");
        $guru_with_count_stmt->bind_param("ii", $guru_per_page, $guru_offset);
    }
    if (!$guru_with_count_stmt) {
        die("Gagal menyiapkan daftar guru pembimbing: " . $conn->error);
    }
    if (!$guru_with_count_stmt->execute()) {
        die("Gagal mengambil daftar guru pembimbing: " . $guru_with_count_stmt->error);
    }
    $guru_with_count = $guru_with_count_stmt->get_result();
    $guru_search_qs = '';
    if ($search_guru_id > 0) {
        $guru_search_qs .= '&search_guru_id=' . $search_guru_id;
    }
    if ($search_guru_q !== '') {
        $guru_search_qs .= '&q_guru=' . urlencode($search_guru_q);
    }

    // Hitung total bimbingan aktif keseluruhan (untuk fitur Bulk Reset Semua)
    $total_guru_berbimbingan = 0;
    $total_siswa_berbimbingan = 0;
    if ($rBim = @$conn->query("SELECT COUNT(DISTINCT id_guru) AS jg, COUNT(*) AS js FROM data_pkl WHERE id_guru IS NOT NULL AND id_guru > 0")) {
        if ($rbRow = $rBim->fetch_assoc()) {
            $total_guru_berbimbingan = (int)($rbRow['jg'] ?? 0);
            $total_siswa_berbimbingan = (int)($rbRow['js'] ?? 0);
        }
    }
    ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 mb-3" id="daftar-guru">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h4 class="mb-0 fw-bold">Daftar Guru Pembimbing</h4>
            <div class="d-inline-flex align-items-center gap-1 flex-wrap ms-md-2">
                <button type="button" class="btn btn-sm btn-outline-danger" id="btnBulkResetSelected" disabled
                    data-bs-toggle="modal" data-bs-target="#bulkResetBimbinganModal"
                    title="Reset bimbingan untuk guru yang dicentang">
                    <i class="fas fa-undo-alt me-1"></i>Bulk Reset Terpilih (<span id="bulkResetSelectedCount">0</span>)
                </button>
                <button type="button" class="btn btn-sm btn-danger" id="btnBulkResetAll"
                    data-total_guru="<?= $total_guru_berbimbingan ?>"
                    data-total_siswa="<?= $total_siswa_berbimbingan ?>"
                    data-bs-toggle="modal" data-bs-target="#bulkResetBimbinganModal"
                    <?= $total_siswa_berbimbingan <= 0 ? 'disabled' : '' ?>
                    title="Reset seluruh daftar bimbingan semua guru pembimbing">
                    <i class="fas fa-trash-restore-alt me-1"></i>Reset Semua Bimbingan
                </button>
            </div>
        </div>
        <form method="GET" action="#daftar-guru" id="formCariGuruPembimbing" class="d-flex align-items-center gap-2 flex-wrap">
            <input type="hidden" name="detail_page" value="<?= (int)$detail_page ?>">
            <div class="input-group input-group-sm" style="min-width: 280px; max-width: 340px;">
                <span class="input-group-text bg-white text-muted"><i class="fas fa-search"></i></span>
                <input type="search" name="q_guru" id="searchGuruLiveInput" class="form-control"
                       value="<?= htmlspecialchars($search_guru_q, ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="Cari nama guru pembimbing..." autocomplete="off">
                <button type="submit" class="btn btn-success px-3">Cari</button>
            </div>
            <?php if ($search_guru_id > 0 || $search_guru_q !== ''): ?>
                <a href="?detail_page=<?= (int)$detail_page ?>#daftar-guru" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                    <i class="bi bi-x-lg me-1"></i>Reset
                </a>
            <?php endif; ?>
        </form>
    </div>
    <?php

    // Ambil data siswa hanya untuk guru yang tampil di halaman ini.
    $all_siswa_by_guru = [];
    $page_guru_ids = [];
    $guru_rows = [];
    while ($guru_row = $guru_with_count->fetch_assoc()) {
        $page_guru_ids[] = (int) $guru_row['id_guru'];
        $guru_rows[] = $guru_row;
    }
    if ($page_guru_ids) {
        $guru_placeholders = implode(',', array_fill(0, count($page_guru_ids), '?'));
        $query_all_siswa = "
        SELECT 
            dp.id_pkl,
            dp.id_guru,
            dp.id_siswa,
            dp.id_perusahaan,
            s.nama_siswa,
            s.nis,
            p.nama_perusahaan,
            dp.mulai,
            dp.akhir,
            dp.nilai_pkl,
            dp.pembimbing_industri
        FROM data_pkl dp
        JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
        LEFT JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
        WHERE dp.id_guru IN ($guru_placeholders)
        ORDER BY s.nama_siswa, dp.id_pkl
        ";
        $students_stmt = $conn->prepare($query_all_siswa);
        if (!$students_stmt) {
            die("Gagal menyiapkan data siswa per guru: " . $conn->error);
        }
        $guru_id_types = str_repeat('i', count($page_guru_ids));
        $students_stmt->bind_param($guru_id_types, ...$page_guru_ids);
        if (!$students_stmt->execute()) {
            die("Gagal mengambil data siswa per guru: " . $students_stmt->error);
        }
        $result_all_siswa = $students_stmt->get_result();
        while ($row = $result_all_siswa->fetch_assoc()) {
            $all_siswa_by_guru[$row['id_guru']][] = $row;
        }
    }
    ?>
    <div class="table-responsive mb-2 border rounded-3" style="max-height: 560px; overflow-y: auto;">
        <table class="table table-bordered table-hover table-primary mb-0" id="tabelDaftarGuruPembimbing">
            <thead class="table-dark" style="position: sticky; top: 0; z-index: 2;">
                <tr>
                    <th style="width: 42px;" class="text-center">
                        <input type="checkbox" class="form-check-input" id="chkSelectAllGuru" title="Pilih semua guru berbimbingan di halaman ini">
                    </th>
                    <th style="width: 60px;">No</th>
                    <th>Nama Guru Pembimbing</th>
                    <th>Jumlah Siswa Bimbingan</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($guru_total > 0): ?>
                    <?php $no = $guru_offset + 1; foreach ($guru_rows as $guru): ?>
                        <?php
                        // Ambil data siswa untuk guru ini dari array yang sudah disiapkan
                        $id_guru_current = $guru['id_guru'];
                        $siswa_guru = isset($all_siswa_by_guru[$id_guru_current]) ? $all_siswa_by_guru[$id_guru_current] : [];
                        ?>
                        <tr class="row-guru-pembimbing">
                            <td class="text-center align-middle">
                                <?php if ($guru['jml_siswa'] > 0): ?>
                                    <input type="checkbox" class="form-check-input chk-guru-reset"
                                        value="<?= (int)$guru['id_guru'] ?>"
                                        data-nama_guru="<?= htmlspecialchars($guru['nama_guru'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-jml_siswa="<?= (int)$guru['jml_siswa'] ?>"
                                        aria-label="Pilih <?= htmlspecialchars($guru['nama_guru'], ENT_QUOTES, 'UTF-8') ?>">
                                <?php else: ?>
                                    <input type="checkbox" class="form-check-input" disabled title="Tidak ada siswa bimbingan">
                                <?php endif; ?>
                            </td>
                            <td><?= $no++ ?></td>
                            <td><?= htmlspecialchars($guru['nama_guru']) ?></td>
                            <td>
                                <?php if ($guru['jml_siswa'] > 0): ?>
                                    <div class="d-inline-flex align-items-center gap-1 flex-wrap">
                                        <button type="button" class="btn btn-sm btn-info view-siswa-btn" 
                                            data-nama_guru="<?= htmlspecialchars($guru['nama_guru']) ?>"
                                            data-siswa="<?= htmlspecialchars(json_encode($siswa_guru, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>"
                                            data-bs-toggle="modal" data-bs-target="#viewSiswaModal">
                                            <i class="fas fa-users"></i> <?= $guru['jml_siswa'] ?> siswa
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger reset-bimbingan-btn"
                                            data-id_guru="<?= (int)$guru['id_guru'] ?>"
                                            data-nama_guru="<?= htmlspecialchars($guru['nama_guru'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-jml_siswa="<?= (int)$guru['jml_siswa'] ?>"
                                            data-bs-toggle="modal" data-bs-target="#resetBimbinganModal"
                                            title="Reset seluruh siswa bimbingan guru ini">
                                            <i class="fas fa-undo-alt"></i> Reset
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <span class="badge bg-secondary">0 siswa</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="rowGuruSearchEmpty" class="d-none">
                        <td colspan="4" class="text-center text-muted py-3">Guru pembimbing tidak ditemukan pada halaman ini. Tekan tombol <strong>Cari</strong> untuk mencari di seluruh halaman.</td>
                    </tr>
                <?php else: ?>
                    <tr>
                        <td colspan="4" class="text-center">
                            <?= $search_guru_q !== '' ? 'Tidak ada guru pembimbing dengan kata kunci "' . htmlspecialchars($search_guru_q) . '".' : 'Belum ada guru pembimbing. Klik tombol "Tambah Guru Pembimbing" untuk menambahkan.' ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($guru_total > 0): ?>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-5">
            <div class="text-muted">
                Menampilkan <?= $guru_offset + 1 ?>–<?= min($guru_offset + count($guru_rows), $guru_total) ?>
                dari <?= $guru_total ?> guru
            </div>
            <?php if ($guru_total_pages > 1): ?>
                <nav aria-label="Navigasi halaman daftar guru pembimbing">
                    <ul class="pagination pagination-sm flex-wrap mb-0">
                        <li class="page-item <?= $guru_page === 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?guru_page=1&detail_page=<?= $detail_page ?><?= $guru_search_qs ?>#daftar-guru" aria-label="Halaman pertama">Awal</a>
                        </li>
                        <li class="page-item <?= $guru_page === 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?guru_page=<?= max(1, $guru_page - 1) ?>&detail_page=<?= $detail_page ?><?= $guru_search_qs ?>#daftar-guru" aria-label="Halaman sebelumnya">&laquo;</a>
                        </li>
                        <?php if ($guru_start_page > 1): ?>
                            <li class="page-item disabled"><span class="page-link">…</span></li>
                        <?php endif; ?>
                        <?php for ($page_number = $guru_start_page; $page_number <= $guru_end_page; $page_number++): ?>
                            <li class="page-item <?= $page_number === $guru_page ? 'active' : '' ?>">
                                <a class="page-link" href="?guru_page=<?= $page_number ?>&detail_page=<?= $detail_page ?><?= $guru_search_qs ?>#daftar-guru" <?= $page_number === $guru_page ? 'aria-current="page"' : '' ?>>
                                    <?= $page_number ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($guru_end_page < $guru_total_pages): ?>
                            <li class="page-item disabled"><span class="page-link">…</span></li>
                        <?php endif; ?>
                        <li class="page-item <?= $guru_page === $guru_total_pages ? 'disabled' : '' ?>">
                            <a class="page-link" href="?guru_page=<?= min($guru_total_pages, $guru_page + 1) ?>&detail_page=<?= $detail_page ?><?= $guru_search_qs ?>#daftar-guru" aria-label="Halaman berikutnya">&raquo;</a>
                        </li>
                        <li class="page-item <?= $guru_page === $guru_total_pages ? 'disabled' : '' ?>">
                            <a class="page-link" href="?guru_page=<?= $guru_total_pages ?>&detail_page=<?= $detail_page ?><?= $guru_search_qs ?>#daftar-guru" aria-label="Halaman terakhir">Akhir</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- TABEL DAFTAR SEMUA SISWA PKL -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 mb-3" id="detail-bimbingan-wrap">
        <h4 class="mb-0 fw-bold">Detail Bimbingan Siswa PKL</h4>
        <form method="GET" action="#detail-bimbingan-wrap" class="d-flex align-items-center gap-2 flex-wrap">
            <input type="hidden" name="guru_page" value="<?= (int)$guru_page ?>">
            <?php if ($search_guru_q !== ''): ?>
                <input type="hidden" name="q_guru" value="<?= htmlspecialchars($search_guru_q, ENT_QUOTES, 'UTF-8') ?>">
            <?php endif; ?>
            <div class="input-group input-group-sm" style="min-width: 280px; max-width: 360px;">
                <span class="input-group-text bg-white text-muted"><i class="fas fa-search"></i></span>
                <input type="search" name="q_detail" id="searchDetailLiveInput" class="form-control"
                       value="<?= htmlspecialchars($search_detail_q, ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="Cari siswa / guru / kelas / DUDI..." autocomplete="off">
                <button type="submit" class="btn btn-success px-3">Cari</button>
            </div>
            <?php if ($search_detail_q !== ''): ?>
                <a href="?guru_page=<?= (int)$guru_page ?><?= $guru_search_qs ?>#detail-bimbingan-wrap" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                    <i class="bi bi-x-lg me-1"></i>Reset
                </a>
            <?php endif; ?>
        </form>
    </div>
    <?php if ($all_siswa_pkl && $all_siswa_pkl->num_rows > 0): ?>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-2">
            <div class="text-muted">
                Menampilkan <?= $detail_offset + 1 ?>–<?= min($detail_offset + $all_siswa_pkl->num_rows, $detail_total) ?>
                dari <?= $detail_total ?> siswa
            </div>
        </div>
        <div class="table-responsive border rounded-3" style="max-height: 560px; overflow-y: auto;">
            <table class="table table-striped table-hover mb-0" id="detail-bimbingan">
                <thead class="table-dark" style="position: sticky; top: 0; z-index: 2;">
                    <tr>
                        <th>Guru Pembimbing</th>
                        <th>Nama Siswa</th>
                        <th>Kelas</th>
                        <th>Perusahaan</th>
                        <th>Tanggal Mulai</th>
                        <th>Tanggal Akhir</th>
                        <th>Nilai PKL</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $all_siswa_pkl->fetch_assoc()): ?>
                        <tr class="row-detail-bimbingan">
                            <td><?= htmlspecialchars($row['nama_guru']) ?></td>
                            <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                            <td><?= htmlspecialchars($row['nama_kelas'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($row['nama_perusahaan'] ?? '-') ?></td>
                            <td>
                                <?php
                                if (!empty($row['mulai'])) {
                                    $bulan = [
                                        'Jan' => 'Januari', 'Feb' => 'Februari', 'Mar' => 'Maret', 
                                        'Apr' => 'April', 'May' => 'Mei', 'Jun' => 'Juni', 
                                        'Jul' => 'Juli', 'Aug' => 'Agustus', 'Sep' => 'September', 
                                        'Oct' => 'Oktober', 'Nov' => 'November', 'Dec' => 'Desember'
                                    ];
                                    $mulai = date('d M Y', strtotime($row['mulai']));
                                    echo htmlspecialchars(strtr($mulai, $bulan));
                                } else {
                                    echo '-';
                                }
                                ?>
                            </td>
                            <td>
                                <?php
                                if (!empty($row['akhir'])) {
                                    $bulan = [
                                        'Jan' => 'Januari', 'Feb' => 'Februari', 'Mar' => 'Maret', 
                                        'Apr' => 'April', 'May' => 'Mei', 'Jun' => 'Juni', 
                                        'Jul' => 'Juli', 'Aug' => 'Agustus', 'Sep' => 'September', 
                                        'Oct' => 'Oktober', 'Nov' => 'November', 'Dec' => 'Desember'
                                    ];
                                    $akhir = date('d M Y', strtotime($row['akhir']));
                                    echo htmlspecialchars(strtr($akhir, $bulan));
                                } else {
                                    echo '-';
                                }
                                ?>
                            </td>
                            <td><?= $row['nilai_pkl'] > 0 ? $row['nilai_pkl'] : '-' ?></td>
                            <td>
                                <button type="button" class="btn btn-sm btn-warning mb-1 edit-btn" 
                                    data-id_pkl="<?= $row['id_pkl'] ?>"
                                    data-id_guru="<?= $row['id_guru'] ?>"
                                    data-id_siswa="<?= $row['id_siswa'] ?>"
                                    data-id_perusahaan="<?= $row['id_perusahaan'] ?>"
                                    data-nama_siswa="<?= htmlspecialchars($row['nama_siswa']) ?>"
                                    data-mulai="<?= $row['mulai'] ?>"
                                    data-akhir="<?= $row['akhir'] ?>"
                                    data-nilai_pkl="<?= $row['nilai_pkl'] ?>"
                                    data-pembimbing_industri="<?= htmlspecialchars($row['pembimbing_industri']) ?>"
                                    data-bs-toggle="modal" data-bs-target="#editModal">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <a href="?action=delete&id_pkl=<?= $row['id_pkl'] ?>" class="btn btn-sm btn-danger mb-1" onclick="return confirm('Yakin ingin menghapus siswa ini dari bimbingan?')">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    <tr id="rowDetailSearchEmpty" class="d-none">
                        <td colspan="8" class="text-center text-muted py-3">Data bimbingan tidak ditemukan pada halaman ini. Tekan tombol <strong>Cari</strong> untuk mencari di seluruh halaman.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php if ($detail_total_pages > 1): ?>
            <nav class="d-flex justify-content-center mt-3" aria-label="Navigasi halaman detail bimbingan">
                <ul class="pagination pagination-sm flex-wrap mb-0">
                    <li class="page-item <?= $detail_page === 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?guru_page=<?= $guru_page ?><?= $guru_search_qs ?>&detail_page=1<?= $detail_search_qs ?>#detail-bimbingan-wrap" aria-label="Halaman pertama">Awal</a>
                    </li>
                    <li class="page-item <?= $detail_page === 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?guru_page=<?= $guru_page ?><?= $guru_search_qs ?>&detail_page=<?= max(1, $detail_page - 1) ?><?= $detail_search_qs ?>#detail-bimbingan-wrap" aria-label="Halaman sebelumnya">&laquo;</a>
                    </li>
                    <?php if ($detail_start_page > 1): ?>
                        <li class="page-item disabled"><span class="page-link">…</span></li>
                    <?php endif; ?>
                    <?php for ($page_number = $detail_start_page; $page_number <= $detail_end_page; $page_number++): ?>
                        <li class="page-item <?= $page_number === $detail_page ? 'active' : '' ?>">
                            <a class="page-link" href="?guru_page=<?= $guru_page ?><?= $guru_search_qs ?>&detail_page=<?= $page_number ?><?= $detail_search_qs ?>#detail-bimbingan-wrap" <?= $page_number === $detail_page ? 'aria-current="page"' : '' ?>>
                                <?= $page_number ?>
                            </a>
                        </li>
                    <?php endfor; ?>
                    <?php if ($detail_end_page < $detail_total_pages): ?>
                        <li class="page-item disabled"><span class="page-link">…</span></li>
                    <?php endif; ?>
                    <li class="page-item <?= $detail_page === $detail_total_pages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?guru_page=<?= $guru_page ?><?= $guru_search_qs ?>&detail_page=<?= min($detail_total_pages, $detail_page + 1) ?><?= $detail_search_qs ?>#detail-bimbingan-wrap" aria-label="Halaman berikutnya">&raquo;</a>
                    </li>
                    <li class="page-item <?= $detail_page === $detail_total_pages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?guru_page=<?= $guru_page ?><?= $guru_search_qs ?>&detail_page=<?= $detail_total_pages ?><?= $detail_search_qs ?>#detail-bimbingan-wrap" aria-label="Halaman terakhir">Akhir</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    <?php else: ?>
        <div class="alert alert-info text-center">Belum ada data siswa PKL. Silakan lakukan penempatan siswa melalui sub menu <strong>Mapping PKL</strong> atau <strong>Tambah Data PKL</strong>.</div>
    <?php endif; ?>
</div>

<!-- Modal Tambah Siswa (Satu untuk semua guru) -->
<div class="modal fade" id="addModal" tabindex="-1" aria-labelledby="addModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addModalLabel">Tambah Siswa ke Bimbingan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="add_pkl" value="1">
                    <input type="hidden" name="id_guru" id="add_id_guru" required>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Pilih Siswa</label>
                            <select name="id_siswa" class="form-select" required>
                                <option value="">-- Pilih Siswa --</option>
                                <?php 
                                // Reset pointer ke awal sebelum digunakan
                                $siswa_list->data_seek(0);
                                while ($s = $siswa_list->fetch_assoc()): ?>
                                    <option value="<?= $s['id_siswa'] ?>"><?= $s['nama_siswa'] ?> (<?= $s['nama_kelas'] ?>)</option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Pilih Perusahaan</label>
                            <select name="id_perusahaan" class="form-select" required>
                                <option value="">-- Pilih Perusahaan --</option>
                                <?php 
                                // Reset pointer ke awal sebelum digunakan
                                $perusahaan_list->data_seek(0);
                                while ($p = $perusahaan_list->fetch_assoc()): ?>
                                    <option value="<?= $p['id_perusahaan'] ?>"><?= $p['nama_perusahaan'] ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Tanggal Mulai PKL (dd/mm/yyyy)</label>
                            <input type="text" name="mulai" id="add_mulai" class="form-control datepicker" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Tanggal Akhir PKL (dd/mm/yyyy)</label>
                            <input type="text" name="akhir" id="add_akhir" class="form-control datepicker" required>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Pembimbing Industri</label>
                            <input type="text" name="pembimbing_industri" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nilai PKL</label>
                            <input type="number" step="0.01" name="nilai_pkl" class="form-control" min="0" max="100">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Tambah Siswa</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit Siswa (Satu untuk semua siswa) -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editModalLabel">Edit Data Siswa</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="id_pkl" id="edit_id_pkl">
                    <input type="hidden" name="id_siswa" id="edit_id_siswa">
                    <input type="hidden" name="id_perusahaan" id="edit_id_perusahaan">
                    <input type="hidden" name="update_pkl" value="1">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Guru Pembimbing</label>
                            <select name="id_guru" id="edit_id_guru" class="form-select" required>
                                <?php 
                                // Reset pointer ke awal sebelum digunakan
                                $guru_list->data_seek(0);
                                while ($g = $guru_list->fetch_assoc()): ?>
                                    <option value="<?= $g['id_guru'] ?>"><?= $g['nama_guru'] ?></option>
                                <?php endwhile; 
                                // Reset lagi setelah digunakan
                                $guru_list->data_seek(0);
                                ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nilai PKL</label>
                            <input type="number" step="0.01" name="nilai_pkl" id="edit_nilai_pkl" class="form-control" min="0" max="100">
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Tanggal Mulai (dd/mm/yyyy)</label>
                            <input type="text" name="mulai" id="edit_mulai" class="form-control datepicker" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Tanggal Akhir (dd/mm/yyyy)</label>
                            <input type="text" name="akhir" id="edit_akhir" class="form-control datepicker" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Pembimbing Industri</label>
                        <input type="text" name="pembimbing_industri" id="edit_pembimbing_industri" class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
        </div>
    </div>

    <!-- Modal Tambah Guru Pembimbing (Pilih Guru yang Sudah Ada) -->
    <div class="modal fade" id="addGuruModal" tabindex="-1" aria-labelledby="addGuruModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addGuruModalLabel">Tambah Guru Pembimbing Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="add_guru" value="1">
                        <div class="mb-3">
                            <label class="form-label">Pilih Guru yang Ingin Menjadi Pembimbing</label>
                            <select name="id_guru" class="form-select" required>
                                <option value="">-- Pilih Guru --</option>
                                <?php 
                                // Ambil guru yang BELUM menjadi pembimbing (is_pembimbing = 0)
                                $all_non_pembimbing = $conn->query("
                                    SELECT id_guru, nama_guru 
                                    FROM guru 
                                    WHERE is_pembimbing = 0 
                                    ORDER BY nama_guru
                                ");
                                while ($g = $all_non_pembimbing->fetch_assoc()): ?>
                                    <option value="<?= $g['id_guru'] ?>"><?= $g['nama_guru'] ?></option>
                                <?php endwhile;
                                if ($all_non_pembimbing->num_rows == 0): ?>
                                    <option value="" disabled>Semua guru sudah menjadi pembimbing</option>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success">Tambahkan sebagai Pembimbing</button>
                    </div>
                </form>
            </div>
        </div>
</div>

    <!-- Modal Lihat Daftar Siswa Bimbingan -->
    <div class="modal fade" id="viewSiswaModal" tabindex="-1" aria-labelledby="viewSiswaModalLabel" aria-hidden="true">
                 <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="viewSiswaModalLabel">Daftar Siswa Bimbingan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="siswa_list_container" style="overflow-x: auto;">
                        <table class="table table-bordered table-striped">
                            <thead class="table-dark">
                                <tr>
                                    <th style="width: 5%;">No</th>
                                     <th style="width: 23%;">Nama Siswa</th>
                                     <th style="width: 10%;">NIS</th>
                                     <th style="width: 22%;">Perusahaan</th>
                                     <th style="width: 25%; min-width: 180px;">Tanggal PKL</th>
                                      <th style="width: 15%; min-width: 140px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="siswa_list_body">
                                <!-- Data akan diisi secara dinamis via JavaScript -->
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Konfirmasi Reset Bimbingan Guru -->
    <div class="modal fade" id="resetBimbinganModal" tabindex="-1" aria-labelledby="resetBimbinganModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-danger">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="resetBimbinganModalLabel">
                        <i class="fas fa-exclamation-triangle me-2"></i>Konfirmasi Reset Bimbingan
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" id="formResetBimbingan">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_bg) ?>">
                    <input type="hidden" name="reset_bimbingan_guru" value="1">
                    <input type="hidden" name="id_guru" id="resetBgIdGuru" value="">
                    <div class="modal-body">
                        <p class="mb-2">Anda akan mereset seluruh daftar siswa bimbingan milik:</p>
                        <div class="alert alert-light border mb-3 py-2 px-3">
                            <div class="fw-bold text-dark" id="resetBgNamaGuru">-</div>
                            <div class="small text-muted">Jumlah siswa bimbingan: <span class="badge bg-danger" id="resetBgJmlSiswa">0</span> siswa</div>
                        </div>
                        <div class="alert alert-warning small mb-3">
                            <i class="fas fa-info-circle me-1"></i>
                            Seluruh siswa bimbingan guru ini akan dilepas dari pembimbingnya. Data penempatan DUDI dan nilai PKL siswa <strong>tidak akan dihapus</strong>.
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="chkConfirmResetBg">
                            <label class="form-check-label small fw-semibold text-danger" for="chkConfirmResetBg">
                                Saya yakin ingin mereset seluruh daftar bimbingan guru ini.
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger" id="btnConfirmResetBg" disabled>
                            <i class="fas fa-undo-alt me-1"></i>Ya, Reset Bimbingan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Konfirmasi Bulk Reset Bimbingan Guru -->
    <div class="modal fade" id="bulkResetBimbinganModal" tabindex="-1" aria-labelledby="bulkResetBimbinganModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-danger">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="bulkResetBimbinganModalLabel">
                        <i class="fas fa-exclamation-triangle me-2"></i>Konfirmasi Bulk Reset Bimbingan
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" id="formBulkResetBimbingan">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_bg) ?>">
                    <input type="hidden" name="bulk_reset_bimbingan_guru" value="1">
                    <input type="hidden" name="bulk_reset_mode" id="bulkResetModeInput" value="selected">
                    <div id="bulkResetHiddenInputs"></div>
                    <div class="modal-body">
                        <p class="mb-2" id="bulkResetIntroText">Anda akan mereset daftar bimbingan untuk guru pembimbing berikut:</p>
                        <div class="alert alert-light border mb-3 py-2 px-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small text-muted">Jumlah Guru Terdampak:</span>
                                <span class="badge bg-dark" id="bulkResetGuruCount">0 guru</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="small text-muted">Total Siswa Dilepas:</span>
                                <span class="badge bg-danger" id="bulkResetSiswaCount">0 siswa</span>
                            </div>
                            <ul class="small mb-0 mt-2 ps-3" id="bulkResetGuruPreview" style="max-height: 140px; overflow-y: auto;"></ul>
                        </div>
                        <div class="alert alert-warning small mb-3">
                            <i class="fas fa-info-circle me-1"></i>
                            Siswa akan dilepas dari pembimbingnya. Data penempatan DUDI dan nilai PKL siswa <strong>tidak akan dihapus</strong>.
                        </div>
                        <div class="mb-3 d-none" id="bulkResetTextConfirmWrap">
                            <label for="bulkResetConfirmText" class="form-label small fw-semibold text-danger mb-1">
                                Ketik <code>RESET SEMUA</code> untuk melanjutkan:
                            </label>
                            <input type="text" class="form-control form-control-sm" name="bulk_confirm_text" id="bulkResetConfirmText" placeholder="RESET SEMUA" autocomplete="off">
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="chkConfirmBulkReset">
                            <label class="form-check-label small fw-semibold text-danger" for="chkConfirmBulkReset" id="lblConfirmBulkReset">
                                Saya yakin ingin mereset seluruh daftar bimbingan guru yang dipilih.
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger" id="btnConfirmBulkReset" disabled>
                            <i class="fas fa-undo-alt me-1"></i>Ya, Jalankan Bulk Reset
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Tambahkan CSS Select2 untuk autocomplete dropdown -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <!-- jQuery diperlukan untuk Select2 -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
    // Inisialisasi Select2 untuk dropdown yang bisa dicari (autocomplete)
    $(document).ready(function() {
        // Inisialisasi saat modal dibuka agar Select2 berfungsi di dalam modal
        $('#addModal').on('shown.bs.modal', function() {
            $('select[name="id_siswa"]').select2({
                placeholder: "-- Cari dan Pilih Siswa --",
                allowClear: true,
                width: '100%',
                dropdownParent: $('#addModal')
            });
            $('select[name="id_perusahaan"]').select2({
                placeholder: "-- Cari dan Pilih Perusahaan --",
                allowClear: true,
                width: '100%',
                dropdownParent: $('#addModal')
            });
            
            // Inisialisasi datepicker untuk modal tambah dengan format dd/mm/yyyy
            $('.datepicker').datepicker({
                format: 'dd/mm/yyyy',
                language: 'id',
                autoclose: true,
                todayHighlight: true
            });
        });
        
        // Inisialisasi untuk modal edit juga
        $('#editModal').on('shown.bs.modal', function() {
            $('select[name="id_guru"]').select2({
                placeholder: "-- Cari dan Pilih Guru --",
                allowClear: true,
                width: '100%',
                dropdownParent: $('#editModal')
            });
            
            // Inisialisasi datepicker dengan format dd/mm/yyyy
            $('.datepicker').datepicker({
                format: 'dd/mm/yyyy',
                language: 'id',
                autoclose: true,
                todayHighlight: true
            });
        });
        
        // Inisialisasi untuk modal Tambah Guru Pembimbing
        $('#addGuruModal').on('shown.bs.modal', function() {
            $('select[name="id_guru"]').select2({
                placeholder: "-- Cari dan Pilih Guru yang Ingin Dijadikan Pembimbing --",
                allowClear: true,
                width: '100%',
                dropdownParent: $('#addGuruModal')
            });
        });
        
        // Script untuk mengkonversi tanggal dd/mm/yyyy ke YYYY-MM-DD sebelum form disubmit
        $('form').on('submit', function(e) {
            // Cari semua input datepicker
            const dateInputs = $(this).find('.datepicker');
            dateInputs.each(function() {
                const value = $(this).val();
                if (value) {
                    // Pisahkan tanggal dd/mm/yyyy menjadi bagian-bagian
                    const parts = value.split('/');
                    if (parts.length === 3) {
                        // Ubah menjadi format YYYY-MM-DD untuk database
                        const mysqlDate = `${parts[2]}-${parts[1]}-${parts[0]}`;
                        $(this).val(mysqlDate);
                    }
                }
            });
            return true;
        });

        // Script untuk mengisi data modal lihat siswa
        document.querySelectorAll('.view-siswa-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const namaGuru = this.dataset.nama_guru;
                let dataSiswa = [];
                try {
                    // Ambil raw dataset dan parse dengan aman
                    const rawData = this.dataset.siswa;
                    console.log('Raw data siswa:', rawData);
                    dataSiswa = JSON.parse(rawData);
                    console.log('Parsed data siswa:', dataSiswa);
                } catch (e) {
                    console.error('Error parsing JSON:', e);
                    console.log('Raw data:', this.dataset.siswa);
                }
                
                document.getElementById('viewSiswaModalLabel').textContent = `Daftar Siswa Bimbingan - ${namaGuru}`;
                
                // Isi tabel dengan data siswa yang sudah diambil dari atribut data-siswa
                const tbody = document.getElementById('siswa_list_body');
                tbody.innerHTML = '';
                
                if (!dataSiswa || dataSiswa.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center">Tidak ada siswa yang dibimbing</td></tr>';
                    return;
                }
                
                // Array mapping bulan Bahasa Indonesia untuk JavaScript
                const bulanIndo = {
                    'Jan': 'Januari', 'Feb': 'Februari', 'Mar': 'Maret', 
                    'Apr': 'April', 'May': 'Mei', 'Jun': 'Juni', 
                    'Jul': 'Juli', 'Aug': 'Agustus', 'Sep': 'September', 
                    'Oct': 'Oktober', 'Nov': 'November', 'Dec': 'Desember'
                };
                
                // Fungsi format tanggal ke Bahasa Indonesia (dd/mm/yyyy)
                function formatTanggal(tanggal) {
                    if (!tanggal) return '-';
                    const date = new Date(tanggal);
                    const day = String(date.getDate()).padStart(2, '0');
                    const month = String(date.getMonth() + 1).padStart(2, '0');
                    const year = date.getFullYear();
                    return `${day}/${month}/${year}`;
                }

                let no = 1;
                dataSiswa.forEach(siswa => {
                    console.log('Processing siswa:', siswa);
                    const row = document.createElement('tr');
                    const tanggalMulai = formatTanggal(siswa.mulai);
                    const tanggalAkhir = formatTanggal(siswa.akhir);
                    const tanggalPKL = siswa.mulai ? `${tanggalMulai} s/d ${tanggalAkhir}` : '-';
                    
                    // Create action buttons
                    const editBtn = document.createElement('button');
                    editBtn.className = 'btn btn-sm btn-warning me-1';
                    editBtn.innerHTML = '<i class="fas fa-edit"></i> Edit';
                    editBtn.onclick = function() {
                         $('#viewSiswaModal').modal('hide');
                         document.getElementById('edit_id_pkl').value = siswa.id_pkl;
                         document.getElementById('edit_id_guru').value = siswa.id_guru;
                         document.getElementById('edit_id_siswa').value = siswa.id_siswa;
                         document.getElementById('edit_id_perusahaan').value = siswa.id_perusahaan;
                         
                         // Konversi format tanggal dari YYYY-MM-DD (database) ke dd/mm/yyyy (datepicker)
                          if (siswa.mulai) {
                              const dateParts = siswa.mulai.split('-'); // Pisahkan "2025-07-01" menjadi ["2025", "07", "01"]
                              const formattedDate = `${dateParts[2]}/${dateParts[1]}/${dateParts[0]}`; // Ubah menjadi "01/07/2025"
                              document.getElementById('edit_mulai').value = formattedDate;
                          } else {
                              document.getElementById('edit_mulai').value = '';
                          }
                          if (siswa.akhir) {
                              const dateParts = siswa.akhir.split('-');
                              const formattedDate = `${dateParts[2]}/${dateParts[1]}/${dateParts[0]}`;
                              document.getElementById('edit_akhir').value = formattedDate;
                          } else {
                              document.getElementById('edit_akhir').value = '';
                          }
                         
                         document.getElementById('edit_nilai_pkl').value = siswa.nilai_pkl;
                         document.getElementById('edit_pembimbing_industri').value = siswa.pembimbing_industri;
                         document.getElementById('editModalLabel').textContent = `Edit Data Siswa - ${siswa.nama_siswa}`;
                         $('#editModal').modal('show');
                     };
                    
                    const deleteBtn = document.createElement('a');
                    deleteBtn.className = 'btn btn-sm btn-danger';
                    deleteBtn.innerHTML = '<i class="fas fa-trash"></i> Hapus';
                    deleteBtn.href = `?action=delete&id_pkl=${siswa.id_pkl}`;
                    deleteBtn.onclick = function() {
                        return confirm('Yakin ingin menghapus siswa ini dari bimbingan?');
                    };
                    
                    // Isi kolom-kolom data
                    const noCell = document.createElement('td');
                    noCell.textContent = no++;
                    row.appendChild(noCell);
                    
                    const namaCell = document.createElement('td');
                    namaCell.textContent = siswa.nama_siswa || '-';
                    row.appendChild(namaCell);
                    
                    const nisCell = document.createElement('td');
                    nisCell.textContent = siswa.nis || '-';
                    row.appendChild(nisCell);
                    
                    const perusahaanCell = document.createElement('td');
                    perusahaanCell.textContent = siswa.nama_perusahaan || '-';
                    row.appendChild(perusahaanCell);
                    
                    const tanggalCell = document.createElement('td');
                    tanggalCell.textContent = tanggalPKL;
                    tanggalCell.style.whiteSpace = 'nowrap'; // Mencegah tanggal turun ke baris berikutnya
                    row.appendChild(tanggalCell);
                    
                    // Isi kolom aksi
                    const actionCell = document.createElement('td');
                    actionCell.style.whiteSpace = 'nowrap'; // Mencegah tombol turun ke baris berikutnya
                    actionCell.appendChild(editBtn);
                    actionCell.appendChild(deleteBtn);
                    row.appendChild(actionCell);
                    tbody.appendChild(row);
                    console.log('Row added:', row);
                 });
            });
        });

            // Script untuk mengisi data modal tambah
            document.querySelectorAll('.add-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const namaGuru = this.getAttribute('data-nama_guru');
                    const idGuru = this.getAttribute('data-id_guru');
                    
                    // Isi data guru yang dipilih dari tombol aksi
                    document.getElementById('addModalLabel').textContent = `Tambah Siswa ke Bimbingan - ${namaGuru}`;
                    document.getElementById('add_id_guru').value = idGuru;
                });
            });

            // Script untuk mengisi data modal edit
            document.querySelectorAll('.edit-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const namaSiswa = this.getAttribute('data-nama_siswa');
                    document.getElementById('editModalLabel').textContent = `Edit Data Siswa - ${namaSiswa}`;
                    document.getElementById('edit_id_pkl').value = this.getAttribute('data-id_pkl');
                    document.getElementById('edit_id_guru').value = this.getAttribute('data-id_guru');
                    document.getElementById('edit_id_siswa').value = this.getAttribute('data-id_siswa');
                    document.getElementById('edit_id_perusahaan').value = this.getAttribute('data-id_perusahaan');
                    document.getElementById('edit_mulai').value = this.getAttribute('data-mulai');
                    document.getElementById('edit_akhir').value = this.getAttribute('data-akhir');
                    document.getElementById('edit_nilai_pkl').value = this.getAttribute('data-nilai_pkl');
                    document.getElementById('edit_pembimbing_industri').value = this.getAttribute('data-pembimbing_industri');
                });
            });

            // Script konfirmasi modal reset bimbingan guru
            const chkConfirmResetBg = document.getElementById('chkConfirmResetBg');
            const btnConfirmResetBg = document.getElementById('btnConfirmResetBg');
            document.querySelectorAll('.reset-bimbingan-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    document.getElementById('resetBgIdGuru').value = this.getAttribute('data-id_guru') || '';
                    document.getElementById('resetBgNamaGuru').textContent = this.getAttribute('data-nama_guru') || '-';
                    document.getElementById('resetBgJmlSiswa').textContent = this.getAttribute('data-jml_siswa') || '0';
                    if (chkConfirmResetBg) chkConfirmResetBg.checked = false;
                    if (btnConfirmResetBg) btnConfirmResetBg.disabled = true;
                });
            });
            if (chkConfirmResetBg && btnConfirmResetBg) {
                chkConfirmResetBg.addEventListener('change', function() {
                    btnConfirmResetBg.disabled = !this.checked;
                });
            }

            // Script Bulk Reset Bimbingan Guru (pilih beberapa / reset semua)
            const chkSelectAllGuru = document.getElementById('chkSelectAllGuru');
            const guruCheckboxes = Array.from(document.querySelectorAll('.chk-guru-reset'));
            const btnBulkResetSelected = document.getElementById('btnBulkResetSelected');
            const btnBulkResetAll = document.getElementById('btnBulkResetAll');
            const bulkResetSelectedCount = document.getElementById('bulkResetSelectedCount');

            const bulkResetModeInput = document.getElementById('bulkResetModeInput');
            const bulkResetHiddenInputs = document.getElementById('bulkResetHiddenInputs');
            const bulkResetIntroText = document.getElementById('bulkResetIntroText');
            const bulkResetGuruCount = document.getElementById('bulkResetGuruCount');
            const bulkResetSiswaCount = document.getElementById('bulkResetSiswaCount');
            const bulkResetGuruPreview = document.getElementById('bulkResetGuruPreview');
            const bulkResetTextConfirmWrap = document.getElementById('bulkResetTextConfirmWrap');
            const bulkResetConfirmText = document.getElementById('bulkResetConfirmText');
            const chkConfirmBulkReset = document.getElementById('chkConfirmBulkReset');
            const lblConfirmBulkReset = document.getElementById('lblConfirmBulkReset');
            const btnConfirmBulkReset = document.getElementById('btnConfirmBulkReset');

            function updateBulkSelectionUI() {
                const checked = guruCheckboxes.filter(cb => cb.checked);
                if (bulkResetSelectedCount) bulkResetSelectedCount.textContent = String(checked.length);
                if (btnBulkResetSelected) btnBulkResetSelected.disabled = checked.length === 0;
                if (chkSelectAllGuru) {
                    chkSelectAllGuru.disabled = guruCheckboxes.length === 0;
                    chkSelectAllGuru.checked = guruCheckboxes.length > 0 && checked.length === guruCheckboxes.length;
                    chkSelectAllGuru.indeterminate = checked.length > 0 && checked.length < guruCheckboxes.length;
                }
            }

            function validateBulkConfirmState() {
                if (!btnConfirmBulkReset || !chkConfirmBulkReset) return;
                const mode = bulkResetModeInput ? bulkResetModeInput.value : 'selected';
                let ok = chkConfirmBulkReset.checked;
                if (mode === 'all') {
                    const txt = (bulkResetConfirmText ? bulkResetConfirmText.value : '').trim().toUpperCase();
                    ok = ok && (txt === 'RESET SEMUA');
                }
                btnConfirmBulkReset.disabled = !ok;
            }

            if (chkSelectAllGuru) {
                chkSelectAllGuru.addEventListener('change', function() {
                    guruCheckboxes.forEach(cb => { cb.checked = this.checked; });
                    updateBulkSelectionUI();
                });
            }
            guruCheckboxes.forEach(cb => {
                cb.addEventListener('change', updateBulkSelectionUI);
            });
            updateBulkSelectionUI();

            if (btnBulkResetSelected) {
                btnBulkResetSelected.addEventListener('click', function() {
                    const checked = guruCheckboxes.filter(cb => cb.checked);
                    let totalSiswa = 0;
                    if (bulkResetModeInput) bulkResetModeInput.value = 'selected';
                    if (bulkResetHiddenInputs) bulkResetHiddenInputs.innerHTML = '';
                    if (bulkResetGuruPreview) {
                        bulkResetGuruPreview.innerHTML = '';
                        bulkResetGuruPreview.classList.remove('d-none');
                    }
                    checked.forEach(cb => {
                        const jml = parseInt(cb.getAttribute('data-jml_siswa') || '0', 10);
                        totalSiswa += jml;
                        if (bulkResetHiddenInputs) {
                            const inp = document.createElement('input');
                            inp.type = 'hidden';
                            inp.name = 'guru_ids[]';
                            inp.value = cb.value;
                            bulkResetHiddenInputs.appendChild(inp);
                        }
                        if (bulkResetGuruPreview) {
                            const li = document.createElement('li');
                            li.textContent = `${cb.getAttribute('data-nama_guru') || '-'} (${jml} siswa)`;
                            bulkResetGuruPreview.appendChild(li);
                        }
                    });
                    if (bulkResetIntroText) bulkResetIntroText.textContent = 'Anda akan mereset daftar bimbingan untuk guru pembimbing terpilih:';
                    if (bulkResetGuruCount) bulkResetGuruCount.textContent = `${checked.length} guru`;
                    if (bulkResetSiswaCount) bulkResetSiswaCount.textContent = `${totalSiswa} siswa`;
                    if (bulkResetTextConfirmWrap) bulkResetTextConfirmWrap.classList.add('d-none');
                    if (bulkResetConfirmText) bulkResetConfirmText.value = '';
                    if (lblConfirmBulkReset) lblConfirmBulkReset.textContent = 'Saya yakin ingin mereset seluruh daftar bimbingan guru yang dipilih.';
                    if (chkConfirmBulkReset) chkConfirmBulkReset.checked = false;
                    validateBulkConfirmState();
                });
            }

            if (btnBulkResetAll) {
                btnBulkResetAll.addEventListener('click', function() {
                    const totalGuru = parseInt(this.getAttribute('data-total_guru') || '0', 10);
                    const totalSiswa = parseInt(this.getAttribute('data-total_siswa') || '0', 10);
                    if (bulkResetModeInput) bulkResetModeInput.value = 'all';
                    if (bulkResetHiddenInputs) bulkResetHiddenInputs.innerHTML = '';
                    if (bulkResetGuruPreview) {
                        bulkResetGuruPreview.innerHTML = '';
                        bulkResetGuruPreview.classList.add('d-none');
                    }
                    if (bulkResetIntroText) bulkResetIntroText.innerHTML = 'Anda akan mereset <strong>SELURUH</strong> daftar siswa bimbingan pada <strong>semua guru pembimbing</strong> (termasuk yang ada di halaman lain):';
                    if (bulkResetGuruCount) bulkResetGuruCount.textContent = `${totalGuru} guru`;
                    if (bulkResetSiswaCount) bulkResetSiswaCount.textContent = `${totalSiswa} siswa`;
                    if (bulkResetTextConfirmWrap) bulkResetTextConfirmWrap.classList.remove('d-none');
                    if (bulkResetConfirmText) bulkResetConfirmText.value = '';
                    if (lblConfirmBulkReset) lblConfirmBulkReset.textContent = 'Saya yakin ingin mereset SEMUA daftar bimbingan guru pembimbing.';
                    if (chkConfirmBulkReset) chkConfirmBulkReset.checked = false;
                    validateBulkConfirmState();
                });
            }

            if (chkConfirmBulkReset) {
                chkConfirmBulkReset.addEventListener('change', validateBulkConfirmState);
            }
            if (bulkResetConfirmText) {
                bulkResetConfirmText.addEventListener('input', validateBulkConfirmState);
            }
        }); // Penutup jQuery document ready

        // Live search cepat pada tabel Daftar Guru Pembimbing (sambil tetap mendukung submit Cari lintas halaman)
        (function () {
            const inp = document.getElementById('searchGuruLiveInput');
            const tbl = document.getElementById('tabelDaftarGuruPembimbing');
            const emptyRow = document.getElementById('rowGuruSearchEmpty');
            if (!inp || !tbl) return;
            const rows = Array.from(tbl.querySelectorAll('tbody tr.row-guru-pembimbing'));
            inp.addEventListener('input', function () {
                const q = this.value.trim().toLowerCase();
                let visible = 0;
                rows.forEach(tr => {
                    const namaCell = tr.children[2] ? tr.children[2].textContent.toLowerCase() : tr.textContent.toLowerCase();
                    const show = !q || namaCell.includes(q);
                    tr.classList.toggle('d-none', !show);
                    if (show) visible++;
                });
                if (emptyRow) emptyRow.classList.toggle('d-none', visible > 0 || rows.length === 0);
            });
        })();

        // Live search cepat pada tabel Detail Bimbingan Siswa PKL (plus submit Cari lintas halaman)
        (function () {
            const inp = document.getElementById('searchDetailLiveInput');
            const tbl = document.getElementById('detail-bimbingan');
            const emptyRow = document.getElementById('rowDetailSearchEmpty');
            if (!inp || !tbl) return;
            const rows = Array.from(tbl.querySelectorAll('tbody tr.row-detail-bimbingan'));
            inp.addEventListener('input', function () {
                const q = this.value.trim().toLowerCase();
                let visible = 0;
                rows.forEach(tr => {
                    const show = !q || tr.textContent.toLowerCase().includes(q);
                    tr.classList.toggle('d-none', !show);
                    if (show) visible++;
                });
                if (emptyRow) emptyRow.classList.toggle('d-none', visible > 0 || rows.length === 0);
            });
        })();
    </script>
<?php hubin_render_layout_end(); ?>
<?php $conn->close(); ?>
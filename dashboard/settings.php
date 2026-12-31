<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../login.php');
    exit;
}
include_once '../vendor/autoload.php';
include_once '../config/koneksi.php';

// === Muat helper kategori mapel (tahan banting: tidak fatal bila file hilang di server) ===
$km_path = '../config/kategori_mapel.php';
if (file_exists($km_path)) {
    require_once $km_path;
} else {
    $GLOBALS['has_kategori_col'] = true;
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

use PhpOffice\PhpSpreadsheet\IOFactory;

// Perbaiki struktur tabel tb_ruangan secara aman (kompatibel MySQL 5.7/8.0 & MariaDB)
$ruangan_cols = [];
$ruangan_pk = 'id';
$res_rcol = @$conn->query("SHOW COLUMNS FROM tb_ruangan");
if ($res_rcol) {
    while ($rc = $res_rcol->fetch_assoc()) {
        $ruangan_cols[$rc['Field']] = true;
        if (($rc['Key'] ?? '') === 'PRI') {
            $ruangan_pk = $rc['Field'];
        }
    }
    if (!isset($ruangan_cols['id']) && isset($ruangan_cols['id_ruangan'])) {
        $ruangan_pk = 'id_ruangan';
    }
    if (!isset($ruangan_cols['keterangan'])) {
        if (@$conn->query("ALTER TABLE tb_ruangan ADD COLUMN keterangan TEXT NULL AFTER nama_ruangan")) {
            $ruangan_cols['keterangan'] = true;
        }
    }
    if (!isset($ruangan_cols['is_active'])) {
        if (@$conn->query("ALTER TABLE tb_ruangan ADD COLUMN is_active TINYINT(1) DEFAULT 1")) {
            $ruangan_cols['is_active'] = true;
        }
    }
}
$has_ruangan_ket = isset($ruangan_cols['keterangan']);

// Perbaiki struktur tabel dapodik_siswa untuk alamat
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS alamat_jalan VARCHAR(255) NULL AFTER jenis_kelamin");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS rt VARCHAR(5) NULL AFTER alamat_jalan");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS rw VARCHAR(5) NULL AFTER rt");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS dusun VARCHAR(100) NULL AFTER rw");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS kelurahan VARCHAR(100) NULL AFTER dusun");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS kecamatan VARCHAR(100) NULL AFTER kelurahan");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS kode_pos VARCHAR(10) NULL AFTER kecamatan");
// Tambahkan kolom data orang tua (ayah dan ibu)
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS nama_ayah VARCHAR(255) NULL AFTER kode_pos");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS tahun_lahir_ayah VARCHAR(4) NULL AFTER nama_ayah");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS pendidikan_ayah VARCHAR(100) NULL AFTER tahun_lahir_ayah");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS pekerjaan_ayah VARCHAR(100) NULL AFTER pendidikan_ayah");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS penghasilan_ayah VARCHAR(100) NULL AFTER pekerjaan_ayah");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS nik_ayah VARCHAR(16) NULL AFTER penghasilan_ayah");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS nama_ibu VARCHAR(255) NULL AFTER nik_ayah");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS tahun_lahir_ibu VARCHAR(4) NULL AFTER nama_ibu");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS pendidikan_ibu VARCHAR(100) NULL AFTER tahun_lahir_ibu");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS pekerjaan_ibu VARCHAR(100) NULL AFTER pendidikan_ibu");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS penghasilan_ibu VARCHAR(100) NULL AFTER pekerjaan_ibu");
$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN IF NOT EXISTS nik_ibu VARCHAR(16) NULL AFTER penghasilan_ibu");

$message = '';
$message_type = '';
if (isset($_SESSION['admin_flash_message'])) {
    $message = $_SESSION['admin_flash_message'];
    $message_type = $_SESSION['admin_flash_type'] ?? 'info';
    unset($_SESSION['admin_flash_message'], $_SESSION['admin_flash_type']);
}
$active_page = 'settings';
// Inisialisasi variabel untuk penyimpanan file Excel
$nama_file_simpan = '';
$file_tersimpan = false;

function normalize_dapodik_header($value) {
    if ($value === null) {
        return '';
    }
    $value = strtolower((string) $value);
    $value = preg_replace('/\s+/', '_', $value);
    $value = preg_replace('/[^a-z0-9_]/u', '', $value);
    $value = preg_replace('/_+/', '_', $value);
    return trim($value, '_');
}

function resolve_dapodik_value($row, $headerIndexMap, $aliases, $fallbackIndexes = []) {
    foreach ($aliases as $alias) {
        $headerKey = normalize_dapodik_header($alias);
        if ($headerKey !== '' && isset($headerIndexMap[$headerKey])) {
            $index = $headerIndexMap[$headerKey];
            if (array_key_exists($index, $row)) {
                $val = trim((string) ($row[$index] ?? ''));
                if ($val !== '') {
                    return $val;
                }
            }
        }
    }

    foreach ($fallbackIndexes as $idx) {
        if (isset($row[$idx])) {
            $val = trim((string) $row[$idx]);
            if ($val !== '') {
                return $val;
            }
        }
    }

    return '';
}

function normalize_yes_no_int($value) {
    if ($value === null || $value === '') {
        return null;
    }

    $raw = trim((string) $value);
    if ($raw === '') {
        return null;
    }

    $lower = strtolower($raw);
    if (in_array($lower, ['ya', 'y', 'yes', 'true', '1'], true)) {
        return 1;
    }
    if (in_array($lower, ['tidak', 't', 'no', 'false', '0'], true)) {
        return 0;
    }

    if (preg_match('/^\d+$/', $raw)) {
        return (int) $raw;
    }

    return null;
}

function normalize_int_or_null($value) {
    if ($value === null || $value === '') {
        return null;
    }

    $raw = trim((string) $value);
    if ($raw === '') {
        return null;
    }

    if (preg_match('/^-?\d+$/', $raw)) {
        return (int) $raw;
    }

    return null;
}

function normalize_float_or_null($value) {
    if ($value === null || $value === '') {
        return null;
    }

    $raw = trim((string) $value);
    if ($raw === '') {
        return null;
    }

    if (is_numeric($raw)) {
        return (float) $raw;
    }

    return null;
}

// --- Logika Pagination untuk Tabel Dapodik ---
$per_page_options = [50, 100, 'all'];
$limit = isset($_GET['limit']) && in_array($_GET['limit'], $per_page_options) ? $_GET['limit'] : 50;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;

// Hitung total data
$total_result = $conn->query("SELECT COUNT(*) as total FROM dapodik_siswa");
$total_rows = $total_result->fetch_assoc()['total'];
if ($limit === 'all') {
    $total_pages = 1;
    $offset = 0;
    $limit_query = 0; // 0 untuk tidak ada limit
} else {
    $limit = (int)$limit;
    $total_pages = ceil($total_rows / $limit);
    $offset = ($page - 1) * $limit;
    $limit_query = $limit;
}

// Ambil data dari dapodik_siswa
$dapodik_data = [];
if ($limit_query == 0) {
    $res = $conn->query("SELECT * FROM dapodik_siswa ORDER BY nama ASC");
} else {
    $stmt = $conn->prepare("SELECT * FROM dapodik_siswa ORDER BY nama ASC LIMIT ? OFFSET ?");
    $stmt->bind_param("ii", $limit_query, $offset);
    $stmt->execute();
    $res = $stmt->get_result();
}
while ($row = $res->fetch_assoc()) {
    $dapodik_data[] = $row;
}
// --- Akhir Logika Pagination ---

// --- PROSES TAHUN AJARAN & RUANGAN ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // --- PROSES TAHUN AJARAN ---
    if (isset($_POST['action_tahun'])) {
        $action = $_POST['action_tahun'];
        
        if ($action === 'add') {
            $tahun_baru = $_POST['tahun_ajaran'] ?? '';
            if (!empty($tahun_baru)) {
                $stmt = $conn->prepare("INSERT INTO tb_tahun_ajaran (tahun_ajaran, is_active) VALUES (?, 0)");
                if ($stmt) {
                    $stmt->bind_param("s", $tahun_baru);
                    if ($stmt->execute()) {
                        $message = "Tahun ajaran '$tahun_baru' berhasil ditambahkan!";
                        $message_type = 'success';
                    } else {
                        if (strpos($conn->error, 'Duplicate entry') !== false) {
                            $message = "Gagal menambahkan: Tahun ajaran '$tahun_baru' sudah ada di sistem!";
                        } else {
                            $message = "Gagal menambahkan tahun ajaran: " . $conn->error;
                        }
                        $message_type = 'danger';
                    }
                } else {
                    $message = "Query error: " . $conn->error;
                    $message_type = 'danger';
                }
            }
        } elseif ($action === 'set_active') {
            $conn->query("UPDATE tb_tahun_ajaran SET is_active = 0");
            $id = $_POST['id'];
            $stmt = $conn->prepare("UPDATE tb_tahun_ajaran SET is_active = 1 WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                $message = "Tahun ajaran berhasil diaktifkan!";
                $message_type = 'success';
            }
        } elseif ($action === 'delete') {
            $id = $_POST['id'];
            $stmt = $conn->prepare("DELETE FROM tb_tahun_ajaran WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                $message = "Tahun ajaran berhasil dihapus!";
                $message_type = 'success';
            }
        }
    }
    
    // --- PROSES RUANGAN ---
    elseif (isset($_POST['action_ruangan'])) {
        $action = $_POST['action_ruangan'];
    
        if ($action === 'add') {
            $nama = trim((string)($_POST['nama_ruangan'] ?? ''));
            $keterangan = trim((string)($_POST['keterangan'] ?? ''));
            if (!empty($nama)) {
                if ($has_ruangan_ket) {
                    $stmt = $conn->prepare("INSERT INTO tb_ruangan (nama_ruangan, keterangan) VALUES (?, ?)");
                    if ($stmt) $stmt->bind_param("ss", $nama, $keterangan);
                } else {
                    $stmt = $conn->prepare("INSERT INTO tb_ruangan (nama_ruangan) VALUES (?)");
                    if ($stmt) $stmt->bind_param("s", $nama);
                }
                if ($stmt) {
                    if ($stmt->execute()) {
                        $message = "Ruangan '$nama' berhasil ditambahkan!";
                        $message_type = 'success';
                    } else {
                        if (strpos($stmt->error, 'Duplicate entry') !== false) {
                            $message = "Gagal menambahkan: Ruangan '$nama' sudah ada di sistem!";
                        } else {
                            $message = "Gagal menambahkan ruangan: " . $stmt->error;
                        }
                        $message_type = 'danger';
                    }
                    $stmt->close();
                } else {
                    $message = "Query error: " . $conn->error;
                    $message_type = 'danger';
                }
            }
        } elseif ($action === 'edit') {
            $id = isset($_POST['edit_id']) ? (int)$_POST['edit_id'] : 0;
            $nama = trim((string)($_POST['nama_ruangan'] ?? ''));
            $keterangan = trim((string)($_POST['keterangan'] ?? ''));
            if ($id <= 0 || $nama === '') {
                $message = "ID atau Nama ruangan tidak valid!";
                $message_type = 'danger';
            } else {
                if ($has_ruangan_ket) {
                    $stmt = $conn->prepare("UPDATE tb_ruangan SET nama_ruangan = ?, keterangan = ? WHERE `$ruangan_pk` = ?");
                    if ($stmt) $stmt->bind_param("ssi", $nama, $keterangan, $id);
                } else {
                    $stmt = $conn->prepare("UPDATE tb_ruangan SET nama_ruangan = ? WHERE `$ruangan_pk` = ?");
                    if ($stmt) $stmt->bind_param("si", $nama, $id);
                }
                if ($stmt) {
                    if ($stmt->execute()) {
                        $message = "Ruangan berhasil diperbarui!";
                        $message_type = 'success';
                    } else {
                        if (strpos($stmt->error, 'Duplicate entry') !== false) {
                            $message = "Gagal memperbarui: Ruangan '$nama' sudah ada di sistem!";
                        } else {
                            $message = "Gagal memperbarui ruangan: " . $stmt->error;
                        }
                        $message_type = 'danger';
                    }
                    $stmt->close();
                } else {
                    $message = "Query error: " . $conn->error;
                    $message_type = 'danger';
                }
            }
        } elseif ($action === 'delete') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            if ($id <= 0) {
                $message = "ID ruangan tidak valid!";
                $message_type = 'danger';
            } else {
                $stmt = $conn->prepare("DELETE FROM tb_ruangan WHERE `$ruangan_pk` = ?");
                if ($stmt) {
                    $stmt->bind_param("i", $id);
                    if ($stmt->execute()) {
                        $message = "Ruangan berhasil dihapus!";
                        $message_type = 'success';
                    } else {
                        $message = "Gagal menghapus ruangan: " . $stmt->error;
                        $message_type = 'danger';
                    }
                    $stmt->close();
                } else {
                    $message = "Query error (prepare failed): " . $conn->error;
                    $message_type = 'danger';
                }
            }
        }
    }
}
// --- KELOLA KATEGORI MATA PELAJARAN ---
if (isset($_POST['action_kategori_mapel'])) {
    $res_kol = $conn->query("SHOW COLUMNS FROM mapel LIKE 'kategori'");
    if ($res_kol && $res_kol->num_rows > 0) {
        $list_kategori = $_POST['kategori'] ?? [];
        $stmt = $conn->prepare("UPDATE mapel SET kategori = ? WHERE id_mapel = ?");
        $ok = 0;
        $error = '';
        if ($stmt) {
            foreach ($list_kategori as $id_mapel => $kat) {
                $kat = in_array($kat, ['umum', 'jurusan', 'pilihan'], true) ? $kat : 'umum';
                $id_mapel = (int)$id_mapel;
                $stmt->bind_param("si", $kat, $id_mapel);
                if ($stmt->execute()) {
                    $ok++;
                } else {
                    $error .= $stmt->error . "; ";
                }
            }
            $stmt->close();
        }
        if (empty($error)) {
            $message = "Kategori $ok mata pelajaran berhasil disimpan!";
            $message_type = 'success';
        } else {
            $message = "Ada kesalahan saat menyimpan: $error";
            $message_type = 'danger';
        }
    } else {
        // Buat kolom kategori secara otomatis jika belum ada!
        $create_col = $conn->query("ALTER TABLE mapel ADD COLUMN IF NOT EXISTS kategori VARCHAR(20) DEFAULT 'umum' AFTER nama_mapel");
        if ($create_col) {
            $message = "Kolom kategori berhasil dibuat! Silakan coba simpan kembali kategori mata pelajaran.";
            $message_type = 'warning';
        } else {
            $message = "Kolom 'kategori' belum ada di tabel mapel dan gagal dibuat otomatis. Jalankan migrasi manual: ALTER TABLE mapel ADD COLUMN kategori VARCHAR(20) DEFAULT 'umum' AFTER nama_mapel; Error: " . $conn->error;
            $message_type = 'danger';
        }
    }
}

// --- TANGGAL TITI MANGSA RAPOR ---
// Tabel pengaturan dibuat otomatis bila belum ada (pola sama dengan auto-repair tabel lain)
// Buat atau perbarui tabel setting rapor
    $conn->query("CREATE TABLE IF NOT EXISTS tb_setting_rapor (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tanggal_rapor DATE DEFAULT NULL,
        tanggal_cetak_biodata DATE DEFAULT NULL,
        kepala_sekolah VARCHAR(255) DEFAULT NULL,
        nip_kepala VARCHAR(50) DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    
    // Cek apakah kolom sudah ada, jika belum tambahkan
    $check_columns = $conn->query("SHOW COLUMNS FROM tb_setting_rapor LIKE 'kepala_sekolah'");
    if ($check_columns->num_rows == 0) {
        $conn->query("ALTER TABLE tb_setting_rapor ADD COLUMN kepala_sekolah VARCHAR(255) DEFAULT NULL");
    }
    $check_columns = $conn->query("SHOW COLUMNS FROM tb_setting_rapor LIKE 'nip_kepala'");
    if ($check_columns->num_rows == 0) {
        $conn->query("ALTER TABLE tb_setting_rapor ADD COLUMN nip_kepala VARCHAR(50) DEFAULT NULL");
    }
    $check_columns = $conn->query("SHOW COLUMNS FROM tb_setting_rapor LIKE 'tanggal_cetak_biodata'");
    if ($check_columns->num_rows == 0) {
        $conn->query("ALTER TABLE tb_setting_rapor ADD COLUMN tanggal_cetak_biodata DATE DEFAULT NULL");
    }

if (isset($_POST['action_tanggal_rapor'])) {
    $tgl = trim($_POST['tanggal_rapor'] ?? '');
    $tgl_biodata = trim($_POST['tanggal_cetak_biodata'] ?? '');
    $kepala_sekolah = trim($_POST['kepala_sekolah'] ?? '');
    $nip_kepala = trim($_POST['nip_kepala'] ?? '');
    
    if ($_POST['action_tanggal_rapor'] === 'clear') {
        $conn->query("UPDATE tb_setting_rapor SET tanggal_rapor = NULL, tanggal_cetak_biodata = NULL, kepala_sekolah = NULL, nip_kepala = NULL");
        $message = "Pengaturan rapor dan biodata dikosongkan (cetak memakai tanggal hari ini).";
        $message_type = 'success';
    } else {
        $cek = $conn->query("SELECT id FROM tb_setting_rapor LIMIT 1");
        if ($cek && $cek->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE tb_setting_rapor SET tanggal_rapor = ?, tanggal_cetak_biodata = ?, kepala_sekolah = ?, nip_kepala = ?");
        } else {
            $stmt = $conn->prepare("INSERT INTO tb_setting_rapor (tanggal_rapor, tanggal_cetak_biodata, kepala_sekolah, nip_kepala) VALUES (?, ?, ?, ?)");
        }
        if ($stmt) {
            $stmt->bind_param("ssss", $tgl, $tgl_biodata, $kepala_sekolah, $nip_kepala);
            if ($stmt->execute()) {
                $message = "Pengaturan rapor dan biodata berhasil disimpan!";
                $message_type = 'success';
            } else {
                $message = "Gagal menyimpan pengaturan: " . $conn->error;
                $message_type = 'danger';
            }
            $stmt->close();
        }
    }
}

// Nilai saat ini untuk ditampilkan di form
$tanggal_rapor_now = '';
$tanggal_cetak_biodata_now = '';
$kepala_sekolah_now = '';
$nip_kepala_now = '';
$res_tr = $conn->query("SELECT tanggal_rapor, tanggal_cetak_biodata, kepala_sekolah, nip_kepala FROM tb_setting_rapor LIMIT 1");
if ($res_tr) {
    $row_tr = $res_tr->fetch_assoc();
    if ($row_tr && !empty($row_tr['tanggal_rapor'])) {
        $tanggal_rapor_now = $row_tr['tanggal_rapor'];
    }
    if ($row_tr && !empty($row_tr['tanggal_cetak_biodata'])) {
        $tanggal_cetak_biodata_now = $row_tr['tanggal_cetak_biodata'];
    }
    if ($row_tr && !empty($row_tr['kepala_sekolah'])) {
        $kepala_sekolah_now = $row_tr['kepala_sekolah'];
    }
    if ($row_tr && !empty($row_tr['nip_kepala'])) {
        $nip_kepala_now = $row_tr['nip_kepala'];
    }
}

// --- PROSES IMPORT SISWA DAPODIK ---
if (isset($_POST['action_import_siswa'])) {
    $allowed_extensions = ['xls', 'xlsx', 'csv'];
    $arr_file  = explode('.', $_FILES['file_excel']['name']);
    $extension = strtolower(end($arr_file));

    if (isset($_FILES['file_excel']['name']) && $_FILES['file_excel']['error'] === UPLOAD_ERR_OK && in_array($extension, $allowed_extensions)) {
        try {
            $tmp_file = $_FILES['file_excel']['tmp_name'];
            if (!is_uploaded_file($tmp_file)) {
                throw new Exception('File upload tidak valid.');
            }

            // Baca langsung dari file sementara PHP tanpa menyimpan file Excel ke folder server
            if ($extension === 'csv') {
                $reader = IOFactory::createReader('Csv');
            } elseif ($extension === 'xls') {
                $reader = IOFactory::createReader('Xls');
            } else {
                $reader = IOFactory::createReaderForFile($tmp_file);
            }
            if (method_exists($reader, 'setReadDataOnly')) {
                $reader->setReadDataOnly(true);
            }

            $spreadsheet = $reader->load($tmp_file);
            $sheetData   = $spreadsheet->getActiveSheet()->toArray();

            $rowCount     = 0;
            $duplikatList = [];
            $updateList   = [];
            $errorList    = [];

            // Cek struktur tabel dapodik_siswa (tabel khusus data DAPODIK)
            $table_check = $conn->query("DESCRIBE dapodik_siswa");
            $existing_columns = [];
            while ($col = $table_check->fetch_assoc()) {
                $existing_columns[] = $col['Field'];
            }

            
            $headerIndexMap = [];
            foreach ($sheetData as $rowIndex => $rowCells) {
                foreach ($rowCells as $colIndex => $cellValue) {
                    $headerKey = normalize_dapodik_header((string) $cellValue);
                    if ($headerKey !== '' && !isset($headerIndexMap[$headerKey])) {
                        $headerIndexMap[$headerKey] = $colIndex;
                    }
                }
            }

            for ($i = 4; $i < count($sheetData); $i++) {
                $row = $sheetData[$i] ?? [];

                $nama = resolve_dapodik_value($row, $headerIndexMap, ['nama', 'nama_siswa', 'nama_lengkap', 'nama_peserta_didik'], [1]);
                $nipd = resolve_dapodik_value($row, $headerIndexMap, ['nipd', 'nipd_siswa', 'no_induk_peserta_didik'], [2]);
                $jk = resolve_dapodik_value($row, $headerIndexMap, ['jenis_kelamin', 'jk', 'kelamin'], [3]);
                $nisn = resolve_dapodik_value($row, $headerIndexMap, ['nisn'], [4]);
                $tempat_lhr = resolve_dapodik_value($row, $headerIndexMap, ['tempat_lahir', 'tempat_lahir_siswa'], [5]);
                $tgl_lhr = resolve_dapodik_value($row, $headerIndexMap, ['tanggal_lahir', 'tgl_lahir', 'tanggal_lahir_siswa'], [6]);
                $nik = resolve_dapodik_value($row, $headerIndexMap, ['nik', 'nik_siswa'], [7]);
                $agama = resolve_dapodik_value($row, $headerIndexMap, ['agama'], [8]);
                $alamat_jalan = resolve_dapodik_value($row, $headerIndexMap, ['alamat_jalan', 'jalan', 'alamat', 'alamat_lengkap'], [9]);
                $rt = resolve_dapodik_value($row, $headerIndexMap, ['rt', 'rt_alamat'], [10]);
                $rw = resolve_dapodik_value($row, $headerIndexMap, ['rw', 'rw_alamat'], [11]);
                $dusun = resolve_dapodik_value($row, $headerIndexMap, ['dusun', 'dusun_kelurahan'], [12]);
                $kelurahan = resolve_dapodik_value($row, $headerIndexMap, ['kelurahan', 'desa_kelurahan'], [13]);
                $kecamatan = resolve_dapodik_value($row, $headerIndexMap, ['kecamatan'], [14]);
                $kode_pos = resolve_dapodik_value($row, $headerIndexMap, ['kode_pos', 'kodepos'], [15]);

                $nama_ayah = resolve_dapodik_value($row, $headerIndexMap, ['nama_ayah', 'nama_ayah_siswa', 'ayah', 'orang_tua_ayah', 'nama_orang_tua_ayah', 'nama_ayah_kandung', 'nama_orang_tua_wali_ayah'], [24, 60]);
                $tahun_lahir_ayah = resolve_dapodik_value($row, $headerIndexMap, ['tahun_lahir_ayah', 'tahun_lahir_ayah_siswa', 'lahir_ayah', 'thn_lahir_ayah', 't_lahir_ayah', 'tanggal_lahir_ayah'], [25, 61]);
                $pendidikan_ayah = resolve_dapodik_value($row, $headerIndexMap, ['pendidikan_ayah', 'pendidikan_terakhir_ayah', 'pendidikan_ayah_siswa', 'pendidikan_terakhir_orang_tua_ayah', 'pendidikan_ayah_kandung'], [26, 62]);
                $pekerjaan_ayah = resolve_dapodik_value($row, $headerIndexMap, ['pekerjaan_ayah', 'pekerjaan_orang_tua_ayah', 'pekerjaan_ayah_siswa', 'pekerjaan_ayah_kandung'], [27, 63]);
                $penghasilan_ayah = resolve_dapodik_value($row, $headerIndexMap, ['penghasilan_ayah', 'penghasilan_bulanan_ayah', 'penghasilan_orang_tua_ayah', 'penghasilan_ayah_kandung'], [28, 64]);
                $nik_ayah = resolve_dapodik_value($row, $headerIndexMap, ['nik_ayah', 'nik_ayah_siswa', 'nik_orang_tua_ayah', 'nik_ayah_kandung'], [29, 65]);
                $nama_ibu = resolve_dapodik_value($row, $headerIndexMap, ['nama_ibu', 'nama_ibu_siswa', 'ibu', 'orang_tua_ibu', 'nama_orang_tua_ibu', 'nama_ibu_kandung', 'nama_orang_tua_wali_ibu'], [30, 66]);
                $tahun_lahir_ibu = resolve_dapodik_value($row, $headerIndexMap, ['tahun_lahir_ibu', 'tahun_lahir_ibu_siswa', 'lahir_ibu', 'thn_lahir_ibu', 't_lahir_ibu', 'tanggal_lahir_ibu'], [31, 67]);
                $pendidikan_ibu = resolve_dapodik_value($row, $headerIndexMap, ['pendidikan_ibu', 'pendidikan_terakhir_ibu', 'pendidikan_ibu_siswa', 'pendidikan_terakhir_orang_tua_ibu', 'pendidikan_ibu_kandung'], [32, 68]);
                $pekerjaan_ibu = resolve_dapodik_value($row, $headerIndexMap, ['pekerjaan_ibu', 'pekerjaan_orang_tua_ibu', 'pekerjaan_ibu_siswa', 'pekerjaan_ibu_kandung'], [33, 69]);
                $penghasilan_ibu = resolve_dapodik_value($row, $headerIndexMap, ['penghasilan_ibu', 'penghasilan_bulanan_ibu', 'penghasilan_orang_tua_ibu', 'penghasilan_ibu_kandung'], [34, 70]);
                $nik_ibu = resolve_dapodik_value($row, $headerIndexMap, ['nik_ibu', 'nik_ibu_siswa', 'nik_orang_tua_ibu', 'nik_ibu_kandung'], [35, 71]);

                $penerima_kip = normalize_yes_no_int(resolve_dapodik_value($row, $headerIndexMap, ['penerima_kip', 'status_kip', 'penerima_kip_siswa'], []));
                $no_kks = resolve_dapodik_value($row, $headerIndexMap, ['no_kks', 'nomor_kks'], []);
                $no_rekening_bank = resolve_dapodik_value($row, $headerIndexMap, ['no_rekening_bank', 'rekening_bank', 'nomor_rekening'], []);
                $rekening_atas_nama = resolve_dapodik_value($row, $headerIndexMap, ['rekening_atas_nama', 'atas_nama_rekening'], []);
                $layak_pip = normalize_yes_no_int(resolve_dapodik_value($row, $headerIndexMap, ['layak_pip', 'status_pip', 'layak_pip_siswa'], []));
                $sekolah_asal = resolve_dapodik_value($row, $headerIndexMap, ['sekolah_asal', 'asal_sekolah'], []);
                $anak_ke = normalize_int_or_null(resolve_dapodik_value($row, $headerIndexMap, ['anak_ke', 'anak_keberapakah'], []));
                $lintang = normalize_float_or_null(resolve_dapodik_value($row, $headerIndexMap, ['lintang'], []));
                $bujur = normalize_float_or_null(resolve_dapodik_value($row, $headerIndexMap, ['bujur'], []));
                $berat_badan = normalize_float_or_null(resolve_dapodik_value($row, $headerIndexMap, ['berat_badan'], []));
                $tinggi_badan = normalize_float_or_null(resolve_dapodik_value($row, $headerIndexMap, ['tinggi_badan'], []));
                $rombel = resolve_dapodik_value($row, $headerIndexMap, ['rombel', 'kelas_rombel', 'kelas', 'rombel_siswa', 'rombel_siswa2'], [42]);

                if ($i <= 5) {
                    error_log("DEBUG BARIS $i - Data Ayah: nama=$nama_ayah, thn_lahir=$tahun_lahir_ayah, pendidikan=$pendidikan_ayah, pekerjaan=$pekerjaan_ayah, penghasilan=$penghasilan_ayah, nik=$nik_ayah");
                    error_log("DEBUG BARIS $i - Data Ibu: nama=$nama_ibu, thn_lahir=$tahun_lahir_ibu, pendidikan=$pendidikan_ibu, pekerjaan=$pekerjaan_ibu, penghasilan=$penghasilan_ibu, nik=$nik_ibu");
                }

                if (empty($nama) || strtolower($nama) == 'nama' || strtolower($nisn) == 'nisn' || strtolower($nik) == 'nik') {
                    continue;
                }

                // Ubah format tanggal lahir ke DATE MySQL
                if (!empty($tgl_lhr) && strtotime($tgl_lhr)) {
                    $tgl_lhr_mysql = date('Y-m-d', strtotime($tgl_lhr));
                } else {
                    $tgl_lhr_mysql = null;
                }

                // Validasi jenis kelamin
                $jenis_kelamin = ($jk == 'L' || $jk == 'P') ? $jk : null;

                // Ambil tahun ajaran yang dipilih dari form import
                $tahun_ajaran_import = $_POST['tahun_ajaran_import'] ?? date('Y');
                
                // Cek apakah siswa sudah ada - cek NISN (karena NISN unik!)
                $siswa_id = null;
                $siswa_ada = false;
                if (in_array('nisn', $existing_columns) && !empty($nisn)) {
                    $cek_nisn = $conn->prepare("SELECT id_dapodik, kelas_rombel FROM dapodik_siswa WHERE nisn = ?");
                    if ($cek_nisn) {
                        $cek_nisn->bind_param("s", $nisn);
                        $cek_nisn->execute();
                        $nisn_result = $cek_nisn->get_result();
                        if ($nisn_result->num_rows > 0) {
                            $siswa_ada = true;
                            $data_siswa = $nisn_result->fetch_assoc();
                            $siswa_id = $data_siswa['id_dapodik'];
                            $kelas_lama = $data_siswa['kelas_rombel'];
                        }
                    }
                }

                // Persiapkan data yang akan disimpan (update untuk siswa lama, insert untuk siswa baru)
                $data_untuk_disimpan = [
                    'nama' => $nama,
                    'nipd' => $nipd,
                    'nisn' => $nisn,
                    'nik' => $nik,
                    'tempat_lahir' => $tempat_lhr,
                    'tanggal_lahir' => $tgl_lhr_mysql,
                    'jenis_kelamin' => $jenis_kelamin,
                    'agama' => $agama,
                    'alamat_jalan' => $alamat_jalan,
                    'rt' => $rt,
                    'rw' => $rw,
                    'dusun' => $dusun,
                    'kelurahan' => $kelurahan,
                    'kecamatan' => $kecamatan,
                    'kode_pos' => $kode_pos,
                    'nama_ayah' => $nama_ayah,
                    'tahun_lahir_ayah' => $tahun_lahir_ayah,
                    'pendidikan_ayah' => $pendidikan_ayah,
                    'pekerjaan_ayah' => $pekerjaan_ayah,
                    'penghasilan_ayah' => $penghasilan_ayah,
                    'nik_ayah' => $nik_ayah,
                    'nama_ibu' => $nama_ibu,
                    'tahun_lahir_ibu' => $tahun_lahir_ibu,
                    'pendidikan_ibu' => $pendidikan_ibu,
                    'pekerjaan_ibu' => $pekerjaan_ibu,
                    'penghasilan_ibu' => $penghasilan_ibu,
                    'nik_ibu' => $nik_ibu,
                    'penerima_kip' => $penerima_kip,
                    'no_kks' => $no_kks,
                    'no_rekening_bank' => $no_rekening_bank,
                    'rekening_atas_nama' => $rekening_atas_nama,
                    'layak_pip' => $layak_pip,
                    'sekolah_asal' => $sekolah_asal,
                    'anak_ke' => $anak_ke,
                    'lintang' => $lintang,
                    'bujur' => $bujur,
                    'berat_badan' => $berat_badan,
                    'tinggi_badan' => $tinggi_badan,
                    'kelas_rombel' => $rombel,
                    'tahun_ajaran' => $tahun_ajaran_import,
                    'updated_at' => date('Y-m-d H:i:s')
                ];

                if ($siswa_ada) {
                    // SISWA LAMA: UPDATE data (termasuk kenaikan kelas)
                    try {
                        // Update semua kolom yang berubah dari tahun sebelumnya
                        $update_parts = [];
                        $update_values = [];
                        $update_types = "";
                        
                        foreach ($data_untuk_disimpan as $key => $value) {
                            if (!in_array($key, $existing_columns)) {
                                continue;
                            }

                            if ($value === null || $value === '') {
                                continue;
                            }

                            $update_parts[] = "$key = ?";
                            $update_values[] = $value;
                            $update_types .= is_int($value) ? "i" : (is_float($value) ? "d" : "s");
                        }
                        // Tambahkan ID untuk WHERE clause
                        $update_values[] = $siswa_id;
                        $update_types .= "i";
                        
                        if (!empty($update_parts)) {
                            $update_sql = "UPDATE dapodik_siswa SET " . implode(", ", $update_parts) . " WHERE id_dapodik = ?";
                            $stmt_update = $conn->prepare($update_sql);
                            if ($stmt_update) {
                                // Bind semua parameter
                                $types = $update_types;
                                $params = $update_values;
                                $stmt_update->bind_param($types, ...$params);
                                if ($stmt_update->execute()) {
                                    $rowCount++;
                                    $updateList[] = "$nama (NISN: $nisn) - diperbarui dari '$kelas_lama' menjadi '$rombel'";
                                } else {
                                    $errorList[] = "$nama (gagal update: " . $stmt_update->error . ")";
                                }
                            }
                        }
                    } catch (Exception $e) {
                        $errorList[] = "$nama (error: " . $e->getMessage() . ")";
                    }
                } else {
                    // SISWA BARU: INSERT data baru (hanya siswa kelas X yang benar-benar baru)
                    if (true) {
                        // Mulai dengan kolom wajib
                        $columns = ["nama", "tahun_ajaran", "created_at"];
                        $placeholders = ["?", "?", "?"];
                        $insert_types = "sss";
                        $insert_values = [$nama, $tahun_ajaran_import, date('Y-m-d H:i:s')];

                        // Tambahkan semua kolom lain yang ada di tabel dapodik_siswa
                        if (in_array('nipd', $existing_columns) && !empty($nipd)) {
                            $columns[] = "nipd";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $nipd;
                        }
                        if (in_array('nisn', $existing_columns) && !empty($nisn)) {
                            $columns[] = "nisn";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $nisn;
                        }
                        if (in_array('nik', $existing_columns) && !empty($nik)) {
                            $columns[] = "nik";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $nik;
                        }
                        if (in_array('tempat_lahir', $existing_columns) && !empty($tempat_lhr)) {
                            $columns[] = "tempat_lahir";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $tempat_lhr;
                        }
                        if (in_array('tanggal_lahir', $existing_columns) && $tgl_lhr_mysql) {
                            $columns[] = "tanggal_lahir";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $tgl_lhr_mysql;
                        }
                        if (in_array('jenis_kelamin', $existing_columns) && $jenis_kelamin) {
                            $columns[] = "jenis_kelamin";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $jenis_kelamin;
                        }
                        if (in_array('alamat_jalan', $existing_columns) && !empty($alamat_jalan)) {
                            $columns[] = "alamat_jalan";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $alamat_jalan;
                        }
                        if (in_array('rt', $existing_columns) && !empty($rt)) {
                            $columns[] = "rt";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $rt;
                        }
                        if (in_array('rw', $existing_columns) && !empty($rw)) {
                            $columns[] = "rw";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $rw;
                        }
                        if (in_array('dusun', $existing_columns) && !empty($dusun)) {
                            $columns[] = "dusun";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $dusun;
                        }
                        if (in_array('kelurahan', $existing_columns) && !empty($kelurahan)) {
                            $columns[] = "kelurahan";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $kelurahan;
                        }
                        if (in_array('kecamatan', $existing_columns) && !empty($kecamatan)) {
                            $columns[] = "kecamatan";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $kecamatan;
                        }
                        if (in_array('kode_pos', $existing_columns) && !empty($kode_pos)) {
                            $columns[] = "kode_pos";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $kode_pos;
                        }
                        if (in_array('nama_ayah', $existing_columns) && !empty($nama_ayah)) {
                            $columns[] = "nama_ayah";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $nama_ayah;
                        }
                        if (in_array('nama_ibu', $existing_columns) && !empty($nama_ibu)) {
                            $columns[] = "nama_ibu";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $nama_ibu;
                        }
                        if (in_array('tahun_lahir_ayah', $existing_columns) && !empty($tahun_lahir_ayah)) {
                            $columns[] = "tahun_lahir_ayah";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $tahun_lahir_ayah;
                        }
                        if (in_array('pendidikan_ayah', $existing_columns) && !empty($pendidikan_ayah)) {
                            $columns[] = "pendidikan_ayah";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $pendidikan_ayah;
                        }
                        if (in_array('pekerjaan_ayah', $existing_columns) && !empty($pekerjaan_ayah)) {
                            $columns[] = "pekerjaan_ayah";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $pekerjaan_ayah;
                        }
                        if (in_array('penghasilan_ayah', $existing_columns) && !empty($penghasilan_ayah)) {
                            $columns[] = "penghasilan_ayah";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $penghasilan_ayah;
                        }
                        if (in_array('nik_ayah', $existing_columns) && !empty($nik_ayah)) {
                            $columns[] = "nik_ayah";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $nik_ayah;
                        }
                        if (in_array('tahun_lahir_ibu', $existing_columns) && !empty($tahun_lahir_ibu)) {
                            $columns[] = "tahun_lahir_ibu";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $tahun_lahir_ibu;
                        }
                        if (in_array('pendidikan_ibu', $existing_columns) && !empty($pendidikan_ibu)) {
                            $columns[] = "pendidikan_ibu";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $pendidikan_ibu;
                        }
                        if (in_array('pekerjaan_ibu', $existing_columns) && !empty($pekerjaan_ibu)) {
                            $columns[] = "pekerjaan_ibu";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $pekerjaan_ibu;
                        }
                        if (in_array('penghasilan_ibu', $existing_columns) && !empty($penghasilan_ibu)) {
                            $columns[] = "penghasilan_ibu";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $penghasilan_ibu;
                        }
                        if (in_array('nik_ibu', $existing_columns) && !empty($nik_ibu)) {
                            $columns[] = "nik_ibu";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $nik_ibu;
                        }
                        if (in_array('rombel', $existing_columns) && !empty($rombel)) {
                            $columns[] = "rombel";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $rombel;
                        }
                        // Tambahkan semua kolom detail baru
                        if (in_array('penerima_kip', $existing_columns) && $penerima_kip !== null) {
                            $columns[] = "penerima_kip";
                            $placeholders[] = "?";
                            $insert_types .= "i";
                            $insert_values[] = $penerima_kip;
                        }
                        if (in_array('no_kks', $existing_columns) && !empty($no_kks)) {
                            $columns[] = "no_kks";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $no_kks;
                        }
                        if (in_array('no_rekening_bank', $existing_columns) && !empty($no_rekening_bank)) {
                            $columns[] = "no_rekening_bank";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $no_rekening_bank;
                        }
                        if (in_array('rekening_atas_nama', $existing_columns) && !empty($rekening_atas_nama)) {
                            $columns[] = "rekening_atas_nama";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $rekening_atas_nama;
                        }
                        if (in_array('layak_pip', $existing_columns) && $layak_pip !== null) {
                            $columns[] = "layak_pip";
                            $placeholders[] = "?";
                            $insert_types .= "i";
                            $insert_values[] = $layak_pip;
                        }
                        if (in_array('sekolah_asal', $existing_columns) && !empty($sekolah_asal)) {
                            $columns[] = "sekolah_asal";
                            $placeholders[] = "?";
                            $insert_types .= "s";
                            $insert_values[] = $sekolah_asal;
                        }
                        if (in_array('anak_ke', $existing_columns) && $anak_ke !== null) {
                            $columns[] = "anak_ke";
                            $placeholders[] = "?";
                            $insert_types .= "i";
                            $insert_values[] = $anak_ke;
                        }
                        if (in_array('lintang', $existing_columns) && $lintang !== null) {
                            $columns[] = "lintang";
                            $placeholders[] = "?";
                            $insert_types .= "d";
                            $insert_values[] = $lintang;
                        }
                        if (in_array('bujur', $existing_columns) && $bujur !== null) {
                            $columns[] = "bujur";
                            $placeholders[] = "?";
                            $insert_types .= "d";
                            $insert_values[] = $bujur;
                        }
                        if (in_array('berat_badan', $existing_columns) && $berat_badan !== null) {
                            $columns[] = "berat_badan";
                            $placeholders[] = "?";
                            $insert_types .= "d";
                            $insert_values[] = $berat_badan;
                        }
                        if (in_array('tinggi_badan', $existing_columns) && $tinggi_badan !== null) {
                            $columns[] = "tinggi_badan";
                            $placeholders[] = "?";
                            $insert_types .= "d";
                            $insert_values[] = $tinggi_badan;
                        }

                        // Buat query insert dinamis ke tabel dapodik_siswa
                        $insert_sql = "INSERT INTO dapodik_siswa (" . implode(", ", $columns) . ") VALUES (" . implode(", ", $placeholders) . ")";
                        
                        // Execute insert SATU KALI SAJA! (tidak double execute)
                        $stmt = $conn->prepare($insert_sql);
                        if ($stmt) {
                            $stmt->bind_param($insert_types, ...$insert_values);
                            if ($stmt->execute()) {
                                $rowCount++;
                            } else {
                                $errorList[] = "$nama (gagal insert: " . $conn->error . ")";
                            }
                            $stmt->close(); // Tutup statement untuk menghindari memory leak
                        } else {
                            $errorList[] = "$nama (gagal prepare: " . $conn->error . ")";
                        }
                    } // Tutup if(true) untuk lanjut insert
                } // Akhir else (!siswa_ada)
            } // Tutup for loop pemrosesan data siswa

            // Buat pesan hasil import (ditingkatkan untuk debugging data ayah/ibu)
            $message = "<strong>✅ Proses Import Selesai!</strong><br>";
            $message .= "📊 Total data siswa diproses: <b>{$rowCount}</b>.<br>";
            
            if (!empty($updateList)) {
                $message .= "🔄 <b>" . count($updateList) . "</b> data siswa lama berhasil diperbarui (termasuk data ayah & ibu jika ada):<br>";
                $message .= implode("<br>", array_slice($updateList, 0, 3));
                if (count($updateList) > 3) $message .= "<br>... (dan " . (count($updateList)-3) . " data lagi)";
                $message .= "<br>";
            }
            
            $insertBaru = $rowCount - count($updateList);
            if ($insertBaru > 0) {
                $message .= "✨ <b>$insertBaru</b> data siswa baru berhasil ditambahkan ke database.<br>";
            }
            
            if (!empty($duplikatList)) {
                $message .= "⚠️ <b>" . count($duplikatList) . "</b> data dilewati (duplikat NISN):<br>";
                $message .= implode("<br>", array_slice($duplikatList, 0, 3));
                if (count($duplikatList) > 3) $message .= "<br>... (dan " . (count($duplikatList)-3) . " data lagi)";
                $message .= "<br>";
            }
            
            if (!empty($errorList)) {
                $message .= "❌ <b>" . count($errorList) . "</b> data gagal diproses:<br>";
                $message .= implode("<br>", array_slice($errorList, 0, 5));
                if (count($errorList) > 5) $message .= "<br>... (dan " . (count($errorList)-5) . " data lagi)";
                $message .= "<br>";
                $message_type = 'danger';
            } else {
                $message_type = $rowCount > 0 ? 'success' : 'info';
            }
            
            $message .= "<br><small class='text-muted'>ℹ️ File Excel diproses langsung tanpa disimpan di server.</small>";

            $_SESSION['admin_flash_message'] = $message;
            $_SESSION['admin_flash_type'] = $message_type;
            header('Location: settings.php');
            exit;

        } catch (Exception $e) {
            $message = "<strong>❌ Gagal Import!</strong><br>";
            $message .= "Error saat membaca file Excel: " . $e->getMessage();
            $message_type = 'danger';
            error_log("ERROR PADA IMPORT: " . $e->getMessage());
        }
    } else {
        $message = "<strong>❌ Format File Tidak Valid!</strong><br>";
        $message .= "Silakan upload file dengan format XLS, XLSX, atau CSV (file Excel asli dari DAPODIK).";
        $message_type = 'danger';
    }
}

// --- Logika Pagination untuk Tabel Dapodik ---
$per_page_options = [50, 100, 'all'];
$limit = isset($_GET['limit']) && in_array($_GET['limit'], $per_page_options) ? $_GET['limit'] : 50;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;

// Hitung total data
$total_result = $conn->query("SELECT COUNT(*) as total FROM dapodik_siswa");
$total_rows = $total_result->fetch_assoc()['total'];
if ($limit === 'all') {
    $total_pages = 1;
    $offset = 0;
    $limit_query = 0;
} else {
    $limit = (int)$limit;
    $total_pages = ceil($total_rows / $limit);
    $offset = ($page - 1) * $limit;
    $limit_query = $limit;
}

// Ambil data dari dapodik_siswa
$dapodik_data = [];
if ($limit_query == 0) {
    $res = $conn->query("SELECT * FROM dapodik_siswa ORDER BY nama ASC");
} else {
    $stmt = $conn->prepare("SELECT * FROM dapodik_siswa ORDER BY nama ASC LIMIT ? OFFSET ?");
    $stmt->bind_param("ii", $limit_query, $offset);
    $stmt->execute();
    $res = $stmt->get_result();
}
while ($row = $res->fetch_assoc()) {
    $dapodik_data[] = $row;
}
// --- Akhir Logika Pagination ---

// Ambil data tahun ajaran
$tahun_ajaran = $conn->query("SELECT * FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
// Ambil data ruangan
$ruangan = $conn->query("SELECT * FROM tb_ruangan ORDER BY nama_ruangan ASC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Pengaturan Sistem - Dashboard Admin</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
    body { background-color: #f0f2f5; }
</style>
</head>
<body>
<div class="container-fluid mt-4 px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Pengaturan Sistem</h2>
        <a href="admin.php" class="btn btn-secondary">
            <i class="bi bi-arrow-left"></i> Kembali ke Dashboard
        </a>
    </div>

    <?php if (!empty($message)): ?>
    <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
        <?= $message ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="row">
        <!-- Card Tahun Ajaran -->
        <div class="col-md-6 mb-4">
            <div class="card shadow">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="bi bi-calendar-range"></i> Manajemen Tahun Ajaran</h5>
                </div>
                <div class="card-body">
                    <!-- Form Tambah Tahun -->
                    <form method="POST" class="mb-4">
                        <input type="hidden" name="action_tahun" value="add">
                        <div class="input-group">
                            <input type="text" name="tahun_ajaran" class="form-control" placeholder="Contoh: 2026/2027" required>
                            <button type="submit" class="btn btn-primary">Tambah</button>
                        </div>
                    </form>

                    <!-- Daftar Tahun Ajaran -->
                    <table class="table table-sm table-striped">
                        <thead>
                            <tr>
                                <th>Tahun Ajaran</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($row = $tahun_ajaran->fetch_assoc()): ?>
                            <tr>
                                <td><?= $row['tahun_ajaran'] ?></td>
                                <td>
                                    <?php if ($row['is_active']): ?>
                                        <span class="badge bg-success">Aktif</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Tidak Aktif</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!$row['is_active']): ?>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action_tahun" value="set_active">
                                        <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-warning">Aktifkan</button>
                                    </form>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action_tahun" value="delete">
                                        <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Yakin hapus?')">Hapus</button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Card Import Siswa DAPODIK - Sekarang berada di sebelah Tahun Ajaran! -->
        <div class="col-md-6 mb-4">
            <div class="card shadow">
                <div class="card-header bg-warning text-dark">
                    <h5 class="mb-0"><i class="bi bi-file-earmark-excel"></i> Import Data Siswa DAPODIK</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted small mb-3">Upload file Excel dari DAPODIK untuk mengimpor data siswa secara massal ke sistem.</p>
                    
                    <!-- Form Upload Excel -->
                    <form method="POST" enctype="multipart/form-data" class="mb-4">
                        <input type="hidden" name="action_import_siswa" value="upload">
                        <!-- Dropdown Pilih Tahun Ajaran -->
                        <div class="mb-3">
                            <label for="tahun_ajaran_import" class="form-label">Tahun Ajaran Import</label>
                            <select name="tahun_ajaran_import" id="tahun_ajaran_import" class="form-select" required>
                                <option value="">-- Pilih Tahun Ajaran --</option>
                                <?php 
                                // Ambil semua tahun ajaran dari database untuk pilihan
                                $tahun_ajaran_list = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
                                while ($tahun = $tahun_ajaran_list->fetch_assoc()):
                                ?>
                                <option value="<?= $tahun['tahun_ajaran'] ?>"><?= $tahun['tahun_ajaran'] ?></option>
                                <?php endwhile; ?>
                                <!-- Tambahkan opsi manual jika perlu -->
                                <option value="<?= date('Y') ?>"><?= date('Y') ?></option>
                            </select>
                            <small class="text-muted">Pilih tahun ajaran untuk data yang akan diimpor</small>
                        </div>
                        <div class="mb-3">
                            <input type="file" name="file_excel" class="form-control" accept=".xls,.xlsx,.csv" required>
                            <small class="text-muted">Format yang didukung: XLS, XLSX, CSV</small>
                        </div>
                        <button type="submit" class="btn btn-warning w-100" onclick="return confirm('Yakin ingin mengimpor data? Proses ini akan: 1) Memperbarui kelas siswa lama (XI → XII, X → XI) 2) Menambahkan siswa baru (kelas X). Pastikan format file Excel sesuai dengan format DAPODIK!')">
                            <i class="bi bi-upload"></i> Import Data Siswa
                        </button>
                    </form>

                    <div class="alert alert-light small">
                        <strong>Catatan:</strong>
                        <ul class="mb-0 mt-1">
                            <li>Data duplikat (berdasarkan NISN/NIPD) akan dilewati</li>
                            <li>Hanya data siswa dengan nama yang tidak kosong yang akan diproses</li>
                            <li>Pastikan file Excel berasal dari ekspor DAPODIK resmi</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Card Ruangan - Sekarang full width di baris berikutnya -->
        <div class="col-md-12 mb-4">
            <div class="card shadow">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="bi bi-house-door"></i> Manajemen Ruangan</h5>
                </div>
                <div class="card-body">
                    <!-- Form Tambah Ruangan -->
                    <form method="POST" class="mb-4" style="max-width: 600px;">
                        <input type="hidden" name="action_ruangan" value="add">
                        <div class="mb-2">
                            <input type="text" name="nama_ruangan" class="form-control" placeholder="Nama ruangan (misal: Ruang Kelas XI C)" required>
                        </div>
                        <div class="input-group" style="max-width: 500px;">
                            <input type="text" name="keterangan" class="form-control" placeholder="Keterangan (opsional)">
                            <button type="submit" class="btn btn-success">Tambah</button>
                        </div>
                    </form>

                    <!-- Daftar Ruangan dalam Tabel 3 kolom -->
                    <?php 
                    // Ambil semua data ruangan ke array dulu untuk diproses
                    $ruangan_list = [];
                    while ($row = $ruangan->fetch_assoc()) {
                        $ruangan_list[] = $row;
                    }
                    ?>
                    
                    <?php if (empty($ruangan_list)): ?>
                    <div class="alert alert-info">Belum ada data ruangan. Silakan tambahkan ruangan pertama Anda!</div>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped" style="max-width: 100%;">
                            <thead>
                                <tr>
                                    <!-- Kolom 1 -->
                                    <th width="7%">Nama</th>
                                    <th width="7%">Keterangan</th>
                                    <th width="6%">Aksi</th>
                                    <!-- Kolom 2 -->
                                    <th width="7%">Nama</th>
                                    <th width="7%">Keterangan</th>
                                    <th width="6%">Aksi</th>
                                    <!-- Kolom 3 -->
                                    <th width="7%">Nama</th>
                                    <th width="7%">Keterangan</th>
                                    <th width="6%">Aksi</th>
                                    <!-- Kolom 4 (identik) -->
                                    <th width="7%">Nama</th>
                                    <th width="7%">Keterangan</th>
                                    <th width="6%">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                // Bagi ruangan ke dalam grup (4 per baris)
                                $chunks = array_chunk($ruangan_list, 4);
                                foreach ($chunks as $chunk): 
                                ?>
                                <tr>
                                    <?php 
                                    // Isi keempat kolom dengan loop
                                    for ($i = 0; $i < 4; $i++):
                                        if (isset($chunk[$i])):
                                            $row = $chunk[$i];
                                    ?>
                                    <td><?= htmlspecialchars($row['nama_ruangan']) ?></td>
                                    <td><?= htmlspecialchars($row['keterangan'] ?? 'Tidak ada') ?></td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <?php $row_ruang_id = (int)($row[$ruangan_pk] ?? ($row['id'] ?? ($row['id_ruangan'] ?? 0))); ?>
                                            <button type="button" class="btn btn-sm btn-info py-0 px-1"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editRuanganModal"
                                                    data-id="<?= $row_ruang_id ?>"
                                                    data-nama="<?= htmlspecialchars($row['nama_ruangan']) ?>"
                                                    data-keterangan="<?= htmlspecialchars($row['keterangan'] ?? '') ?>">Edit</button>
                                            <button type="button" class="btn btn-sm btn-danger py-0 px-1" onclick="if(confirm('Yakin hapus?')){ document.getElementById('delete_id').value='<?= $row_ruang_id ?>'; document.getElementById('deleteForm').submit(); }">Hapus</button>
                                        </div>
                                    <?php else: ?>
                                    <!-- Jika tidak ada data, kosongkan -->
                                    <td>-</td><td>-</td><td>-</td>
                                    <?php endif;
                                    endfor; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    </div>

    <!-- Card Tanggal Titi Mangsa Rapor -->
    <div class="row">
        <div class="col-md-12 mb-4">
            <div class="card shadow">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0"><i class="bi bi-calendar-event"></i> Tanggal Titi Mangsa Rapor</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted mb-3">
                        Tanggal ini dipakai sebagai tanggal cetak pada tanda tangan rapor dan biodata (contoh: <em>Karawang, 19 September 2026</em>).
                        Jika dikosongkan, cetak otomatis memakai tanggal hari ini.
                    </p>
                    <form method="POST" class="row g-2 align-items-end">
                        <div class="col-auto">
                            <label for="tanggal_rapor" class="form-label mb-0">Tanggal Rapor</label>
                            <input type="date" name="tanggal_rapor" id="tanggal_rapor" class="form-control"
                                   value="<?= htmlspecialchars($tanggal_rapor_now) ?>">
                        </div>
                        <div class="col-auto">
                            <label for="tanggal_cetak_biodata" class="form-label mb-0">Tanggal Cetak Biodata</label>
                            <input type="date" name="tanggal_cetak_biodata" id="tanggal_cetak_biodata" class="form-control"
                                   value="<?= htmlspecialchars($tanggal_cetak_biodata_now) ?>">
                        </div>
                        <div class="col-auto">
                            <label for="kepala_sekolah" class="form-label mb-0">Nama Kepala Sekolah</label>
                            <input type="text" name="kepala_sekolah" id="kepala_sekolah" class="form-control" 
                                   style="min-width: 250px;" placeholder="Masukkan nama kepala sekolah"
                                   value="<?= htmlspecialchars($kepala_sekolah_now) ?>">
                        </div>
                        <div class="col-auto">
                            <label for="nip_kepala" class="form-label mb-0">NIP Kepala Sekolah</label>
                            <input type="text" name="nip_kepala" id="nip_kepala" class="form-control"
                                   style="min-width: 180px;" placeholder="Masukkan NIP"
                                   value="<?= htmlspecialchars($nip_kepala_now) ?>">
                        </div>
                        <div class="col-auto">
                            <button type="submit" name="action_tanggal_rapor" value="save" class="btn btn-primary">
                                <i class="bi bi-save"></i> Simpan
                            </button>
                            <button type="submit" name="action_tanggal_rapor" value="clear" class="btn btn-outline-secondary"
                                    title="Kosongkan — cetak memakai tanggal hari ini">
                                <i class="bi bi-eraser"></i> Kosongkan
                            </button>
                        </div>
                    </form>
                    <?php if ($tanggal_rapor_now !== '' || $tanggal_cetak_biodata_now !== ''): ?>
                        <small class="text-success mt-2 d-inline-block"><i class="bi bi-check-circle"></i> 
                            <?php if ($tanggal_rapor_now !== ''): ?>Aktif: tanggal cetak rapor. <?php endif; ?>
                            <?php if ($tanggal_cetak_biodata_now !== ''): ?>Aktif: tanggal cetak biodata.<?php endif; ?>
                        </small>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Card Kategori Mata Pelajaran -->
    <div class="row">
        <div class="col-md-12 mb-4">
            <div class="card shadow">
                <div class="card-header bg-secondary text-white">
                    <h5 class="mb-0"><i class="bi bi-tags"></i> Kategori Mata Pelajaran</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted mb-3">
                        Tentukan pengelompokan mapel untuk rapor: <strong>Umum</strong>, <strong>Jurusan</strong>, atau <strong>Pilihan</strong>.
                        Urutan tampil di rapor tetap diatur di <a href="../pages/data_pelajaran.php">Data Pelajaran &rarr; Mapel per Tingkat Kelas</a>.
                    </p>
                    <form method="POST">
                        <div class="table-responsive">
                            <table class="table table-sm table-striped align-middle">
                                <thead>
                                    <tr>
                                        <th style="width:60px">No</th>
                                        <th>Nama Mata Pelajaran</th>
                                        <th style="width:280px">Kategori</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    // Ambil semua kolom yang dibutuhkan, termasuk kategori jika ada
                                    $settings_mapel = $conn->query("SELECT id_mapel, nama_mapel, COALESCE(kategori, '') as kategori FROM mapel ORDER BY nama_mapel");
                                    $nm = 1;
                                    while ($m = $settings_mapel->fetch_assoc()):
                                        $kat_now = kategori_mapel_row($m);
                                    ?>
                                    <tr>
                                        <td><?= $nm++ ?></td>
                                        <td><?= htmlspecialchars($m['nama_mapel']) ?></td>
                                        <td>
                                            <select name="kategori[<?= (int)$m['id_mapel'] ?>]" class="form-select form-select-sm">
                                                <option value="umum" <?= $kat_now === 'umum' ? 'selected' : '' ?>>📚 Mata Pelajaran Umum</option>
                                                <option value="jurusan" <?= $kat_now === 'jurusan' ? 'selected' : '' ?>>🏢 Mata Pelajaran Jurusan</option>
                                                <option value="pilihan" <?= $kat_now === 'pilihan' ? 'selected' : '' ?>>⭐ Mata Pelajaran Pilihan</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                        <button type="submit" name="action_kategori_mapel" value="save" class="btn btn-primary">
                            <i class="bi bi-save"></i> Simpan Kategori
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Card Daftar Siswa DAPODIK -->
    <div class="row">
        <div class="col-md-12 mb-4">
            <div class="card shadow">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="bi bi-people"></i> Daftar Siswa DAPODIK (Total: <?= $total_rows ?>)</h5>
                </div>
                <div class="card-body">
                    <!-- Dropdown Pilih Jumlah Baris Per Halaman -->
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <form method="get" class="d-inline-flex gap-2 align-items-center">
                                <label for="limit" class="form-label mb-0">Tampilkan:</label>
                                <select name="limit" id="limit" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
                                    <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50</option>
                                    <option value="100" <?= $limit == 100 ? 'selected' : '' ?>>100</option>
                                    <option value="all" <?= $limit === 'all' ? 'selected' : '' ?>>Semua</option>
                                </select>
                            </form>
                        </div>
                        <?php if ($limit !== 'all' && $total_pages > 1): ?>
                        <nav aria-label="Page navigation">
                            <ul class="pagination pagination-sm mb-0">
                                <!-- Tombol Sebelumnya -->
                                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?page=<?= $page-1 ?>&limit=<?= $limit ?>">Sebelumnya</a>
                                </li>
                                
                                <!-- Halaman Pertama -->
                                <li class="page-item <?= $page == 1 ? 'active' : '' ?>">
                                    <a class="page-link" href="?page=1&limit=<?= $limit ?>">1</a>
                                </li>
                                
                                <!-- Tambahkan ellipsis jika page > 3 -->
                                <?php if ($page > 3): ?>
                                <li class="page-item disabled"><span class="page-link">...</span></li>
                                <?php endif; ?>
                                
                                <!-- 3 Halaman Aktif di sekitar page saat ini -->
                                <?php
                                // Hitung range halaman yang akan ditampilkan (3 halaman)
                                $start = max(2, $page - 1);
                                $end = min($total_pages - 1, $page + 1);
                                for ($i = $start; $i <= $end; $i++):
                                ?>
                                <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                    <a class="page-link" href="?page=<?= $i ?>&limit=<?= $limit ?>"><?= $i ?></a>
                                </li>
                                <?php endfor; ?>
                                
                                <!-- Tambahkan ellipsis jika page < total_pages - 2 -->
                                <?php if ($page < $total_pages - 2): ?>
                                <li class="page-item disabled"><span class="page-link">...</span></li>
                                <?php endif; ?>
                                
                                <!-- Halaman Terakhir -->
                                <?php if ($total_pages > 1): ?>
                                <li class="page-item <?= $page == $total_pages ? 'active' : '' ?>">
                                    <a class="page-link" href="?page=<?= $total_pages ?>&limit=<?= $limit ?>"><?= $total_pages ?></a>
                                </li>
                                <?php endif; ?>
                                
                                <!-- Tombol Selanjutnya -->
                                <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?page=<?= $page+1 ?>&limit=<?= $limit ?>">Selanjutnya</a>
                                </li>
                            </ul>
                        </nav>
                        <?php endif; ?>
                    </div>

                    <!-- Tabel Data Siswa DAPODIK -->
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Nama</th>
                                    <th>NIPD</th>
                                    <th>NISN</th>
                                    <th>NIK</th>
                                    <th>JK</th>
                                    <th>Tempat, Tgl Lahir</th>
                                    <th>Alamat</th>
                                    <th>Kode Pos</th>
                                    <th>Nama Ayah</th>
                                    <th>Thn Lahir Ayah</th>
                                    <th>Pendidikan Ayah</th>
                                    <th>Pekerjaan Ayah</th>
                                    <th>Penghasilan Ayah</th>
                                    <th>NIK Ayah</th>
                                    <th>Nama Ibu</th>
                                    <th>Thn Lahir Ibu</th>
                                    <th>Pendidikan Ibu</th>
                                    <th>Pekerjaan Ibu</th>
                                    <th>Penghasilan Ibu</th>
                                    <th>NIK Ibu</th>
                                    <th>Asal Sekolah</th>
<th>Lintang</th>
<th>Bujur</th>
<th>Berat Badan</th>
<th>Tinggi Badan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $no = $offset + 1; foreach ($dapodik_data as $ds): ?>
                                <tr>
                                    <td><?= $no++ ?></td>
                                    <td><?= htmlspecialchars($ds['nama']) ?></td>
                                    <td><?= htmlspecialchars($ds['nipd']) ?></td>
                                    <td><?= htmlspecialchars($ds['nisn'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['nik'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['jenis_kelamin'] ?? '-') ?></td>
                                    <td>
                                        <?= htmlspecialchars($ds['tempat_lahir'] ?? '-') ?>,
                                        <?= !empty($ds['tanggal_lahir']) ? date('d M Y', strtotime($ds['tanggal_lahir'])) : '-' ?>
                                    </td>
                                    <td>
                                        <?php
                                        $alamat = [];
                                        if (!empty($ds['dusun'])) $alamat[] = $ds['dusun'];
                                        if (!empty($ds['rt']) && !empty($ds['rw'])) $alamat[] = "RT/RW {$ds['rt']}/{$ds['rw']}";
                                        if (!empty($ds['kelurahan'])) $alamat[] = $ds['kelurahan'];
                                        if (!empty($ds['kecamatan'])) $alamat[] = $ds['kecamatan'];
                                        echo !empty($ds['alamat_jalan']) ? htmlspecialchars($ds['alamat_jalan'] . ', ' . implode(', ', $alamat)) : implode(', ', $alamat) ?: '-';
                                        ?>
                                    </td>
                                    <td><?= htmlspecialchars($ds['kode_pos'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['nama_ayah'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['tahun_lahir_ayah'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['pendidikan_ayah'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['pekerjaan_ayah'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['penghasilan_ayah'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['nik_ayah'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['nama_ibu'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['tahun_lahir_ibu'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['pendidikan_ibu'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['pekerjaan_ibu'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['penghasilan_ibu'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['nik_ibu'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($ds['sekolah_asal'] ?? '-') ?></td>
<td><?= htmlspecialchars($ds['lintang'] ?? '-') ?></td>
<td><?= htmlspecialchars($ds['bujur'] ?? '-') ?></td>
<td><?= htmlspecialchars($ds['berat_badan'] ?? '-') ?></td>
<td><?= htmlspecialchars($ds['tinggi_badan'] ?? '-') ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($dapodik_data)): ?>
                                <tr>
                                    <td colspan="28" class="text-center">Belum ada data siswa di tabel dapodik_siswa. Silakan import data terlebih dahulu.</td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Form penghapusan utama untuk ruangan -->
<form id="deleteForm" method="POST" action="<?= $_SERVER['PHP_SELF'] ?>">
    <input type="hidden" name="action_ruangan" value="delete">
    <input type="hidden" id="delete_id" name="id" value="">
</form>

<!-- Modal Edit Utama untuk Ruangan -->
<div class="modal fade" id="editRuanganModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action_ruangan" value="edit">
                <input type="hidden" id="edit_id" name="edit_id" value="">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Ruangan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label>Nama Ruangan</label>
                        <input type="text" name="nama_ruangan" id="edit_nama" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Keterangan</label>
                        <input type="text" name="keterangan" id="edit_keterangan" class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var editRuanganModal = document.getElementById('editRuanganModal');
        editRuanganModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget;
            var id = button.getAttribute('data-id');
            var nama = button.getAttribute('data-nama');
            var keterangan = button.getAttribute('data-keterangan');

            var modalTitle = editRuanganModal.querySelector('.modal-title');
            var modalBodyInputId = editRuanganModal.querySelector('#edit_id');
            var modalBodyInputNama = editRuanganModal.querySelector('#edit_nama');
            var modalBodyInputKeterangan = editRuanganModal.querySelector('#edit_keterangan');

            modalTitle.textContent = 'Edit Ruangan: ' + nama;
            modalBodyInputId.value = id;
            modalBodyInputNama.value = nama;
            modalBodyInputKeterangan.value = keterangan;
        });
    });
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
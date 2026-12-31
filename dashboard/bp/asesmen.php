<?php
session_start();
include '../../config/koneksi.php';

// Proteksi role: hanya BK atau Admin
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['bk', 'admin'])) {
    header("Location: ../../login.php");
    exit;
}

$id_user_bk = $_SESSION['id_user'] ?? 0;
$nama_user  = $_SESSION['nama_user'] ?? 'Pengguna';

// --- HELPER: pastikan kolom ada (kompatibel dengan tabel lama) ---
function ensureColumn($conn, $table, $column, $ddl) {
    $cek = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    if ($cek && $cek->num_rows == 0) {
        $conn->query("ALTER TABLE `$table` ADD COLUMN $ddl");
    }
}

// --- OTOMATIS CEK DAN BUAT TABEL JIKA BELUM ADA ---
// 1. Tabel jenis asesmen (MINAT, BAKAT, PRIBADI, AKADEMIK, KARIR, SOSIAL)
$cek_jenis = $conn->query("SHOW TABLES LIKE 'bk_jenis_asesmen'");
if (!$cek_jenis || $cek_jenis->num_rows == 0) {
    $conn->query("CREATE TABLE bk_jenis_asesmen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama_jenis VARCHAR(100) NOT NULL,
        deskripsi TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP
    )");
    // Seed 6 jenis asesmen bawaan
    $seed = [
        ['MINAT',    'Asesmen untuk memetakan minat siswa terhadap bidang studi / karier.'],
        ['BAKAT',    'Asesmen untuk mengidentifikasi bakat dan potensi khusus siswa.'],
        ['PRIBADI',  'Asesmen kepribadian: sikap, emosi, dan penyesuaian diri siswa.'],
        ['AKADEMIK', 'Asesmen kemampuan akademik dan prestasi belajar siswa.'],
        ['KARIR',    'Asesmen perencanaan karier dan kelanjutan studi siswa.'],
        ['SOSIAL',   'Asesmen kemampuan sosial dan hubungan interpersonal siswa.'],
    ];
    $stmt = $conn->prepare("INSERT INTO bk_jenis_asesmen (nama_jenis, deskripsi) VALUES (?, ?)");
    foreach ($seed as $s) { $stmt->bind_param("ss", $s[0], $s[1]); $stmt->execute(); }
    $stmt->close();
}

// 2. Tabel soal asesmen
$cek_soal = $conn->query("SHOW TABLES LIKE 'bk_soal_asesmen'");
if (!$cek_soal || $cek_soal->num_rows == 0) {
    $conn->query("CREATE TABLE bk_soal_asesmen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_jenis_asesmen INT NOT NULL,
        pertanyaan TEXT NOT NULL,
        jenis_soal ENUM('pilihan_ganda','isian','esai') DEFAULT 'pilihan_ganda',
        opsi_a VARCHAR(500) NULL,
        opsi_b VARCHAR(500) NULL,
        opsi_c VARCHAR(500) NULL,
        opsi_d VARCHAR(500) NULL,
        jawaban_benar VARCHAR(5) NULL,
        bobot INT DEFAULT 1,
        is_active BOOLEAN DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (id_jenis_asesmen) REFERENCES bk_jenis_asesmen(id) ON DELETE CASCADE
    )");
}
// Kompatibilitas tabel lama (kolom berbeda)
ensureColumn($conn, 'bk_soal_asesmen', 'pertanyaan',    "pertanyaan TEXT NULL AFTER id_jenis_asesmen");
ensureColumn($conn, 'bk_soal_asesmen', 'opsi_a',        "opsi_a VARCHAR(500) NULL");
ensureColumn($conn, 'bk_soal_asesmen', 'opsi_b',        "opsi_b VARCHAR(500) NULL");
ensureColumn($conn, 'bk_soal_asesmen', 'opsi_c',        "opsi_c VARCHAR(500) NULL");
ensureColumn($conn, 'bk_soal_asesmen', 'opsi_d',        "opsi_d VARCHAR(500) NULL");
ensureColumn($conn, 'bk_soal_asesmen', 'jawaban_benar', "jawaban_benar VARCHAR(5) NULL");
ensureColumn($conn, 'bk_soal_asesmen', 'bobot',         "bobot INT DEFAULT 1");
ensureColumn($conn, 'bk_soal_asesmen', 'opsi_e',        "opsi_e VARCHAR(500) NULL");
// Perluas ENUM jenis_soal: benar_salah & skala_likert (jika belum)
$cek_enum = $conn->query("SHOW COLUMNS FROM bk_soal_asesmen LIKE 'jenis_soal'");
if ($cek_enum && $cek_enum->num_rows > 0) {
    $row_enum = $cek_enum->fetch_assoc();
    if (strpos($row_enum['Type'], 'benar_salah') === false) {
        $conn->query("ALTER TABLE bk_soal_asesmen MODIFY jenis_soal ENUM('pilihan_ganda','isian','esai','benar_salah','skala_likert') DEFAULT 'pilihan_ganda'");
    }
}
// Migrasi data lama dari kolom 'soal' -> 'pertanyaan' jika ada
$cek_kolom_lama = $conn->query("SHOW COLUMNS FROM bk_soal_asesmen LIKE 'soal'");
if ($cek_kolom_lama && $cek_kolom_lama->num_rows > 0) {
    $conn->query("UPDATE bk_soal_asesmen SET pertanyaan = soal WHERE pertanyaan IS NULL OR pertanyaan = ''");
}
// Pastikan 6 jenis asesmen bawaan tersedia (jika tabel sudah ada tapi jenis belum lengkap)
$seed_jenis = [
    'MINAT'    => 'Asesmen untuk memetakan minat siswa terhadap bidang studi / karier.',
    'BAKAT'    => 'Asesmen untuk mengidentifikasi bakat dan potensi khusus siswa.',
    'PRIBADI'  => 'Asesmen kepribadian: sikap, emosi, dan penyesuaian diri siswa.',
    'AKADEMIK' => 'Asesmen kemampuan akademik dan prestasi belajar siswa.',
    'KARIR'    => 'Asesmen perencanaan karier dan kelanjutan studi siswa.',
    'SOSIAL'   => 'Asesmen kemampuan sosial dan hubungan interpersonal siswa.',
];
$stmt_seed = $conn->prepare("SELECT id FROM bk_jenis_asesmen WHERE nama_jenis = ?");
$stmt_ins  = $conn->prepare("INSERT INTO bk_jenis_asesmen (nama_jenis, deskripsi) VALUES (?, ?)");
foreach ($seed_jenis as $nama => $desk) {
    $stmt_seed->bind_param("s", $nama);
    $stmt_seed->execute();
    if ($stmt_seed->get_result()->num_rows == 0) {
        $stmt_ins->bind_param("ss", $nama, $desk);
        $stmt_ins->execute();
    }
}
$stmt_seed->close();
$stmt_ins->close();

// 3. Tabel jadwal asesmen
$cek_jadwal = $conn->query("SHOW TABLES LIKE 'bk_jadwal_asesmen'");
if (!$cek_jadwal || $cek_jadwal->num_rows == 0) {
    $conn->query("CREATE TABLE bk_jadwal_asesmen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_jenis_asesmen INT NOT NULL,
        judul VARCHAR(255) NOT NULL,
        deskripsi TEXT NULL,
        target_kelas VARCHAR(500) NULL,
        tanggal_mulai DATE NOT NULL,
        tanggal_selesai DATE NULL,
        waktu_mulai TIME NULL,
        durasi_menit INT DEFAULT 60,
        status ENUM('aktif','nonaktif','selesai') DEFAULT 'aktif',
        id_user INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (id_jenis_asesmen) REFERENCES bk_jenis_asesmen(id) ON DELETE CASCADE
    )");
}

// Flash message
$message = $_SESSION['flash_msg'] ?? '';
$message_type = $_SESSION['flash_type'] ?? 'danger';
unset($_SESSION['flash_msg'], $_SESSION['flash_type']);

$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'jenis';
$selected_jenis_id = isset($_GET['id_jenis']) ? (int)$_GET['id_jenis'] : 0;

function flash($msg, $type = 'success', $loc = 'asesmen.php') {
    $_SESSION['flash_msg'] = $msg;
    $_SESSION['flash_type'] = $type;
    header("Location: $loc");
    exit;
}

// ===================== PROSES JENIS ASESMEN =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_jenis'])) {
    $nama_jenis = strtoupper(trim($_POST['nama_jenis']));
    $deskripsi  = trim($_POST['deskripsi']);
    if ($nama_jenis === '') {
        flash("Nama jenis asesmen tidak boleh kosong.", "danger", "asesmen.php?tab=jenis");
    }
    $stmt = $conn->prepare("INSERT INTO bk_jenis_asesmen (nama_jenis, deskripsi) VALUES (?, ?)");
    $stmt->bind_param("ss", $nama_jenis, $deskripsi);
    $ok = $stmt->execute();
    flash($ok ? "Jenis asesmen berhasil ditambahkan." : "Gagal: " . $conn->error,
          $ok ? "success" : "danger", "asesmen.php?tab=jenis");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_jenis'])) {
    $id = (int)$_POST['id_jenis'];
    $nama_jenis = strtoupper(trim($_POST['nama_jenis']));
    $deskripsi  = trim($_POST['deskripsi']);
    $stmt = $conn->prepare("UPDATE bk_jenis_asesmen SET nama_jenis=?, deskripsi=? WHERE id=?");
    $stmt->bind_param("ssi", $nama_jenis, $deskripsi, $id);
    $ok = $stmt->execute();
    flash($ok ? "Jenis asesmen berhasil diperbarui." : "Gagal: " . $conn->error,
          $ok ? "success" : "danger", "asesmen.php?tab=jenis");
}

if (isset($_GET['hapus_jenis'])) {
    $id = (int)$_GET['hapus_jenis'];
    $stmt = $conn->prepare("DELETE FROM bk_jenis_asesmen WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    flash("Jenis asesmen (beserta soal & jadwal terkait) telah dihapus.", "success", "asesmen.php?tab=jenis");
}

// ===================== PROSES SOAL =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_soal'])) {
    $id_jenis   = (int)$_POST['id_jenis'];
    $pertanyaan = trim($_POST['pertanyaan']);
    $tipe_valid = ['pilihan_ganda','isian','esai','benar_salah','skala_likert'];
    $jenis_soal = in_array($_POST['jenis_soal'], $tipe_valid) ? $_POST['jenis_soal'] : 'pilihan_ganda';
    $bobot      = max(1, (int)$_POST['bobot']);
    $opsi_a = trim($_POST['opsi_a'] ?? '');
    $opsi_b = trim($_POST['opsi_b'] ?? '');
    $opsi_c = trim($_POST['opsi_c'] ?? '');
    $opsi_d = trim($_POST['opsi_d'] ?? '');
    $opsi_e = trim($_POST['opsi_e'] ?? '');
    $jawaban = strtoupper(trim($_POST['jawaban_benar'] ?? ''));

    // Aturan per tipe soal
    if ($jenis_soal === 'benar_salah') {
        $opsi_a = 'Benar'; $opsi_b = 'Salah'; $opsi_c = $opsi_d = $opsi_e = '';
        // Radio form mengirim A/B — konversi ke BENAR/SALAH
        if ($jawaban === 'A') $jawaban = 'BENAR';
        if ($jawaban === 'B') $jawaban = 'SALAH';
        if (!in_array($jawaban, ['BENAR', 'SALAH'])) {
            flash("Pilih jawaban benar (Benar/Salah) untuk soal benar-salah!", "danger", "asesmen.php?tab=soal&id_jenis=$id_jenis");
        }
    } elseif ($jenis_soal === 'skala_likert') {
        // Likert: semua opsi adalah skala, tidak ada jawaban benar
        $jawaban = '';
        if ($opsi_a === '' || $opsi_e === '') {
            flash("Skala Likert minimal mengisi label skala awal (A) dan akhir (E)!", "danger", "asesmen.php?tab=soal&id_jenis=$id_jenis");
        }
    } elseif ($jenis_soal !== 'pilihan_ganda') {
        $opsi_a = $opsi_b = $opsi_c = $opsi_d = $opsi_e = ''; $jawaban = '';
    } elseif ($opsi_a === '' || $opsi_b === '') {
        flash("Pilihan ganda minimal harus mengisi opsi A dan B!", "danger", "asesmen.php?tab=soal&id_jenis=$id_jenis");
    }

    if ($id_jenis <= 0 || $pertanyaan === '') {
        flash("Jenis asesmen dan pertanyaan wajib diisi!", "danger", "asesmen.php?tab=soal&id_jenis=$id_jenis");
    }
    $stmt = $conn->prepare("INSERT INTO bk_soal_asesmen
        (id_jenis_asesmen, pertanyaan, jenis_soal, opsi_a, opsi_b, opsi_c, opsi_d, opsi_e, jawaban_benar, bobot)
        VALUES (?,?,?,?,?,?,?,?,?,?)");
    $stmt->bind_param("issssssssi", $id_jenis, $pertanyaan, $jenis_soal, $opsi_a, $opsi_b, $opsi_c, $opsi_d, $opsi_e, $jawaban, $bobot);
    $ok = $stmt->execute();
    flash($ok ? "Soal berhasil ditambahkan!" : "Gagal: " . $conn->error,
          $ok ? "success" : "danger", "asesmen.php?tab=soal&id_jenis=$id_jenis");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_soal'])) {
    $id = (int)$_POST['id_soal'];
    $id_jenis   = (int)$_POST['id_jenis'];
    $pertanyaan = trim($_POST['pertanyaan']);
    $tipe_valid = ['pilihan_ganda','isian','esai','benar_salah','skala_likert'];
    $jenis_soal = in_array($_POST['jenis_soal'], $tipe_valid) ? $_POST['jenis_soal'] : 'pilihan_ganda';
    $bobot      = max(1, (int)$_POST['bobot']);
    $opsi_a = trim($_POST['opsi_a'] ?? '');
    $opsi_b = trim($_POST['opsi_b'] ?? '');
    $opsi_c = trim($_POST['opsi_c'] ?? '');
    $opsi_d = trim($_POST['opsi_d'] ?? '');
    $opsi_e = trim($_POST['opsi_e'] ?? '');
    $jawaban = strtoupper(trim($_POST['jawaban_benar'] ?? ''));

    // Aturan per tipe soal
    if ($jenis_soal === 'benar_salah') {
        $opsi_a = 'Benar'; $opsi_b = 'Salah'; $opsi_c = $opsi_d = $opsi_e = '';
        // Radio form mengirim A/B — konversi ke BENAR/SALAH
        if ($jawaban === 'A') $jawaban = 'BENAR';
        if ($jawaban === 'B') $jawaban = 'SALAH';
        if (!in_array($jawaban, ['BENAR', 'SALAH'])) $jawaban = 'BENAR';
    } elseif ($jenis_soal === 'skala_likert') {
        $jawaban = '';
        if ($opsi_a === '' || $opsi_e === '') {
            flash("Skala Likert minimal mengisi label skala awal (A) dan akhir (E)!", "danger", "asesmen.php?tab=soal&id_jenis=$id_jenis");
        }
    } elseif ($jenis_soal !== 'pilihan_ganda') {
        $opsi_a = $opsi_b = $opsi_c = $opsi_d = $opsi_e = ''; $jawaban = '';
    }
    $stmt = $conn->prepare("UPDATE bk_soal_asesmen SET id_jenis_asesmen=?, pertanyaan=?, jenis_soal=?, opsi_a=?, opsi_b=?, opsi_c=?, opsi_d=?, opsi_e=?, jawaban_benar=?, bobot=? WHERE id=?");
    $stmt->bind_param("issssssssii", $id_jenis, $pertanyaan, $jenis_soal, $opsi_a, $opsi_b, $opsi_c, $opsi_d, $opsi_e, $jawaban, $bobot, $id);
    $ok = $stmt->execute();
    flash($ok ? "Soal berhasil diperbarui!" : "Gagal: " . $conn->error,
          $ok ? "success" : "danger", "asesmen.php?tab=soal&id_jenis=$id_jenis");
}

if (isset($_GET['hapus_soal'])) {
    $id = (int)$_GET['hapus_soal'];
    $stmt = $conn->prepare("DELETE FROM bk_soal_asesmen WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    flash("Soal berhasil dihapus.", "success", "asesmen.php?tab=soal&id_jenis=$selected_jenis_id");
}

if (isset($_GET['toggle_soal'])) {
    $id = (int)$_GET['toggle_soal'];
    $conn->query("UPDATE bk_soal_asesmen SET is_active = 1 - is_active WHERE id = $id");
    flash("Status soal berhasil diubah.", "success", "asesmen.php?tab=soal&id_jenis=$selected_jenis_id");
}

// ===================== PROSES JADWAL ASESMEN =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_jadwal'])) {
    $id_jenis = (int)$_POST['id_jenis'];
    $judul    = trim($_POST['judul']);
    $deskripsi = trim($_POST['deskripsi']);
    $target_kelas = isset($_POST['target_kelas']) ? implode(',', array_map('intval', $_POST['target_kelas'])) : '';
    $tanggal_mulai   = $_POST['tanggal_mulai'];
    $tanggal_selesai = !empty($_POST['tanggal_selesai']) ? $_POST['tanggal_selesai'] : null;
    $waktu_mulai     = !empty($_POST['waktu_mulai']) ? $_POST['waktu_mulai'] : null;
    $durasi = max(1, (int)$_POST['durasi_menit']);

    if ($id_jenis <= 0 || $judul === '' || empty($tanggal_mulai)) {
        flash("Jenis asesmen, judul, dan tanggal mulai wajib diisi!", "danger", "asesmen.php?tab=jadwal");
    }
    $stmt = $conn->prepare("INSERT INTO bk_jadwal_asesmen
        (id_jenis_asesmen, judul, deskripsi, target_kelas, tanggal_mulai, tanggal_selesai, waktu_mulai, durasi_menit, id_user)
        VALUES (?,?,?,?,?,?,?,?,?)");
    $stmt->bind_param("issssssii", $id_jenis, $judul, $deskripsi, $target_kelas, $tanggal_mulai, $tanggal_selesai, $waktu_mulai, $durasi, $id_user_bk);
    $ok = $stmt->execute();
    flash($ok ? "Jadwal asesmen berhasil dibuat." : "Gagal: " . $conn->error,
          $ok ? "success" : "danger", "asesmen.php?tab=jadwal");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_jadwal'])) {
    $id = (int)$_POST['id_jadwal'];
    $id_jenis = (int)$_POST['id_jenis'];
    $judul = trim($_POST['judul']);
    $deskripsi = trim($_POST['deskripsi']);
    $target_kelas = isset($_POST['target_kelas']) ? implode(',', array_map('intval', $_POST['target_kelas'])) : '';
    $tanggal_mulai = $_POST['tanggal_mulai'];
    $tanggal_selesai = !empty($_POST['tanggal_selesai']) ? $_POST['tanggal_selesai'] : null;
    $waktu_mulai = !empty($_POST['waktu_mulai']) ? $_POST['waktu_mulai'] : null;
    $durasi = max(1, (int)$_POST['durasi_menit']);

    if ($id <= 0 || $id_jenis <= 0 || $judul === '' || empty($tanggal_mulai)) {
        flash("Jenis asesmen, judul, dan tanggal mulai wajib diisi!", "danger", "asesmen.php?tab=jadwal&edit_jadwal=$id");
    }
    $stmt = $conn->prepare("UPDATE bk_jadwal_asesmen
        SET id_jenis_asesmen=?, judul=?, deskripsi=?, target_kelas=?, tanggal_mulai=?, tanggal_selesai=?, waktu_mulai=?, durasi_menit=?
        WHERE id=?");
    $stmt->bind_param("issssssii", $id_jenis, $judul, $deskripsi, $target_kelas, $tanggal_mulai, $tanggal_selesai, $waktu_mulai, $durasi, $id);
    $ok = $stmt->execute();
    flash($ok ? "Jadwal asesmen berhasil diperbarui." : "Gagal: " . $conn->error,
          $ok ? "success" : "danger", "asesmen.php?tab=jadwal");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status_jadwal'])) {
    $id = (int)$_POST['id_jadwal'];
    $status = in_array($_POST['status'], ['aktif','nonaktif','selesai']) ? $_POST['status'] : 'aktif';
    $stmt = $conn->prepare("UPDATE bk_jadwal_asesmen SET status=? WHERE id=?");
    $stmt->bind_param("si", $status, $id);
    $ok = $stmt->execute();
    flash($ok ? "Status jadwal diperbarui." : "Gagal: " . $conn->error,
          $ok ? "success" : "danger", "asesmen.php?tab=jadwal");
}

if (isset($_GET['hapus_jadwal'])) {
    $id = (int)$_GET['hapus_jadwal'];
    $stmt = $conn->prepare("DELETE FROM bk_jadwal_asesmen WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    flash("Jadwal asesmen berhasil dihapus.", "success", "asesmen.php?tab=jadwal");
}

// ===================== PENGAMBILAN DATA =====================
// Jenis asesmen + jumlah soal & jadwal
$daftar_jenis = [];
$res = $conn->query("SELECT j.*,
        (SELECT COUNT(*) FROM bk_soal_asesmen s WHERE s.id_jenis_asesmen = j.id) AS jumlah_soal,
        (SELECT COUNT(*) FROM bk_jadwal_asesmen a WHERE a.id_jenis_asesmen = j.id) AS jumlah_jadwal
        FROM bk_jenis_asesmen j ORDER BY j.nama_jenis ASC");
if ($res) while ($row = $res->fetch_assoc()) $daftar_jenis[] = $row;

// Soal per jenis
$daftar_soal = [];
$jenis_terpilih = null;
if ($selected_jenis_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM bk_jenis_asesmen WHERE id = ?");
    $stmt->bind_param("i", $selected_jenis_id);
    $stmt->execute();
    $jenis_terpilih = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $stmt = $conn->prepare("SELECT * FROM bk_soal_asesmen WHERE id_jenis_asesmen = ? ORDER BY id ASC");
    $stmt->bind_param("i", $selected_jenis_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) $daftar_soal[] = $row;
    $stmt->close();
}

// Soal yang diedit (edit mode)
$soal_edit = null;
if (isset($_GET['edit_soal'])) {
    $id_edit = (int)$_GET['edit_soal'];
    $stmt = $conn->prepare("SELECT * FROM bk_soal_asesmen WHERE id = ?");
    $stmt->bind_param("i", $id_edit);
    $stmt->execute();
    $soal_edit = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($soal_edit && $selected_jenis_id == 0) $selected_jenis_id = (int)$soal_edit['id_jenis_asesmen'];
}

// Jenis yang diedit
$jenis_edit = null;
if (isset($_GET['edit_jenis'])) {
    $id_edit = (int)$_GET['edit_jenis'];
    $stmt = $conn->prepare("SELECT * FROM bk_jenis_asesmen WHERE id = ?");
    $stmt->bind_param("i", $id_edit);
    $stmt->execute();
    $jenis_edit = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Jadwal yang diedit
$jadwal_edit = null;
if (isset($_GET['edit_jadwal'])) {
    $id_edit = (int)$_GET['edit_jadwal'];
    $stmt = $conn->prepare("SELECT * FROM bk_jadwal_asesmen WHERE id = ?");
    $stmt->bind_param("i", $id_edit);
    $stmt->execute();
    $jadwal_edit = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Jadwal + nama jenis
$daftar_jadwal = [];
$res = $conn->query("SELECT a.*, j.nama_jenis,
        (SELECT COUNT(*) FROM bk_soal_asesmen s WHERE s.id_jenis_asesmen = a.id_jenis_asesmen) AS jumlah_soal
        FROM bk_jadwal_asesmen a
        JOIN bk_jenis_asesmen j ON a.id_jenis_asesmen = j.id
        ORDER BY a.tanggal_mulai DESC, a.id DESC");
if ($res) while ($row = $res->fetch_assoc()) $daftar_jadwal[] = $row;

// Daftar kelas untuk target jadwal
$daftar_kelas = [];
$res = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
if ($res) while ($row = $res->fetch_assoc()) $daftar_kelas[] = $row;

// Hitung progres pengerjaan setiap jadwal berdasarkan siswa sasaran.
$jumlah_siswa_per_kelas = [];
$total_siswa = 0;
$res_siswa = $conn->query("SELECT id_kelas, COUNT(*) AS jumlah FROM tb_siswa GROUP BY id_kelas");
if ($res_siswa) {
    while ($row = $res_siswa->fetch_assoc()) {
        $jumlah_siswa_per_kelas[(int)$row['id_kelas']] = (int)$row['jumlah'];
        $total_siswa += (int)$row['jumlah'];
    }
}

$jumlah_selesai_per_jadwal = [];
$cek_hasil = $conn->query("SHOW TABLES LIKE 'asesmen_bpbk'");
if ($cek_hasil && $cek_hasil->num_rows > 0) {
    $res_hasil = $conn->query("SELECT id_jadwal, COUNT(DISTINCT id_siswa) AS jumlah FROM asesmen_bpbk WHERE id_jadwal IS NOT NULL GROUP BY id_jadwal");
    if ($res_hasil) {
        while ($row = $res_hasil->fetch_assoc()) {
            $jumlah_selesai_per_jadwal[(int)$row['id_jadwal']] = (int)$row['jumlah'];
        }
    }
}

foreach ($daftar_jadwal as &$jadwal) {
    $target_ids = array_filter(array_map('intval', explode(',', (string)$jadwal['target_kelas'])));
    $jumlah_target = empty($target_ids) ? $total_siswa : 0;
    foreach ($target_ids as $target_id) {
        $jumlah_target += $jumlah_siswa_per_kelas[$target_id] ?? 0;
    }
    $jumlah_selesai = $jumlah_selesai_per_jadwal[(int)$jadwal['id']] ?? 0;
    $jadwal['jumlah_selesai'] = $jumlah_selesai;
    $jadwal['jumlah_target'] = $jumlah_target;
    $jadwal['persentase_selesai'] = $jumlah_target > 0 ? round(($jumlah_selesai / $jumlah_target) * 100, 1) : 0;
}
unset($jadwal);

$badge_colors = [
    'MINAT' => 'primary', 'BAKAT' => 'warning', 'PRIBADI' => 'info',
    'AKADEMIK' => 'success', 'KARIR' => 'danger', 'SOSIAL' => 'secondary',
];

// ===================== REKAP HASIL ASESMEN =====================
$rekap_jadwal_id = isset($_GET['rekap_jadwal']) ? (int)$_GET['rekap_jadwal'] : 0;
$rekap_kelas_id = isset($_GET['rekap_kelas']) ? (int)$_GET['rekap_kelas'] : 0;
if ($rekap_jadwal_id <= 0 && !empty($daftar_jadwal)) {
    $rekap_jadwal_id = (int)$daftar_jadwal[0]['id'];
}
$rekap_jadwal = null;
foreach ($daftar_jadwal as $jadwal) {
    if ((int)$jadwal['id'] === $rekap_jadwal_id) {
        $rekap_jadwal = $jadwal;
        break;
    }
}

$rekap_siswa = [];
if ($rekap_jadwal) {
    $hasil_table_tersedia = $conn->query("SHOW TABLES LIKE 'asesmen_bpbk'");
    $has_hasil = $hasil_table_tersedia && $hasil_table_tersedia->num_rows > 0;
    if ($has_hasil) {
        $kolom_jadwal = $conn->query("SHOW COLUMNS FROM asesmen_bpbk LIKE 'id_jadwal'");
        if ($kolom_jadwal && $kolom_jadwal->num_rows === 0) {
            $conn->query("ALTER TABLE asesmen_bpbk ADD COLUMN id_jadwal INT NULL AFTER id_siswa");
        }
        $kolom_jadwal = $conn->query("SHOW COLUMNS FROM asesmen_bpbk LIKE 'id_jadwal'");
        $has_hasil = $kolom_jadwal && $kolom_jadwal->num_rows > 0;
    }
    $sql_rekap = $has_hasil
        ? "SELECT s.id_siswa, s.id_kelas, s.nama_siswa, k.nama_kelas, h.hasil_asesmen, h.total_skor, h.tgl_asesmen
            FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            LEFT JOIN asesmen_bpbk h ON h.id_siswa = s.id_siswa AND h.id_jadwal = ?
            ORDER BY k.nama_kelas ASC, s.nama_siswa ASC"
        : "SELECT s.id_siswa, s.id_kelas, s.nama_siswa, k.nama_kelas, NULL AS hasil_asesmen, NULL AS total_skor, NULL AS tgl_asesmen
            FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            ORDER BY k.nama_kelas ASC, s.nama_siswa ASC";
    $stmt_rekap = $conn->prepare($sql_rekap);
    if ($stmt_rekap) {
        if ($has_hasil) {
            $stmt_rekap->bind_param("i", $rekap_jadwal_id);
        }
        $stmt_rekap->execute();
        $res_rekap = $stmt_rekap->get_result();
        $target_rekap = array_filter(array_map('intval', explode(',', (string)$rekap_jadwal['target_kelas'])));
        while ($row = $res_rekap->fetch_assoc()) {
            $sesuai_target = empty($target_rekap) || in_array((int)$row['id_kelas'], $target_rekap, true);
            $sesuai_kelas = $rekap_kelas_id <= 0 || (int)$row['id_kelas'] === $rekap_kelas_id;
            if ($sesuai_target && $sesuai_kelas) {
                $rekap_siswa[] = $row;
            }
        }
        $stmt_rekap->close();
    }
}

$rekap_detail_id = isset($_GET['detail_siswa']) ? (int)$_GET['detail_siswa'] : 0;
$rekap_detail = null;
foreach ($rekap_siswa as $siswa_rekap) {
    if ((int)$siswa_rekap['id_siswa'] === $rekap_detail_id) {
        $rekap_detail = $siswa_rekap;
        break;
    }
}
$rekap_cetak = isset($_GET['cetak']) && $_GET['cetak'] === '1' && $rekap_detail;
$rekap_per_halaman = 50;
$rekap_total_halaman = max(1, (int)ceil(count($rekap_siswa) / $rekap_per_halaman));
$rekap_halaman = isset($_GET['rekap_halaman']) ? max(1, (int)$_GET['rekap_halaman']) : 1;
$rekap_halaman = min($rekap_halaman, $rekap_total_halaman);
$rekap_offset = ($rekap_halaman - 1) * $rekap_per_halaman;
$rekap_siswa_tampil = array_slice($rekap_siswa, $rekap_offset, $rekap_per_halaman);
$rekap_page_numbers = [];
if ($rekap_total_halaman <= 5) {
    $rekap_page_numbers = range(1, $rekap_total_halaman);
} else {
    if ($rekap_halaman <= 2) {
        $rekap_page_numbers = [1, 2, 3, 4, $rekap_total_halaman];
    } elseif ($rekap_halaman >= $rekap_total_halaman - 1) {
        $rekap_page_numbers = [1, $rekap_total_halaman - 3, $rekap_total_halaman - 2, $rekap_total_halaman - 1, $rekap_total_halaman];
    } else {
        $rekap_page_numbers = [1, $rekap_halaman - 1, $rekap_halaman, $rekap_halaman + 1, $rekap_total_halaman];
    }
}
$rekap_query = ['tab' => 'rekap', 'rekap_jadwal' => $rekap_jadwal_id];
if ($rekap_kelas_id > 0) {
    $rekap_query['rekap_kelas'] = $rekap_kelas_id;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Manajemen Asesmen BP/BK</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../../assets/css/bk-dashboard.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/bk-dashboard.css') ?: time() ?>" rel="stylesheet">
    <style>
        .asesmen-shell {
            width: 100%;
            max-width: none;
            padding-left: clamp(16px, 2.5vw, 48px);
            padding-right: clamp(16px, 2.5vw, 48px);
        }
        .asesmen-shell > .row { width: 100%; }
        .status-sudah { color: #146c43; background: #d1e7dd; }
        .status-belum { color: #664d03; background: #fff3cd; }
        .status-sudah, .status-belum { display: inline-block; padding: .35rem .6rem; border-radius: 999px; font-weight: 600; font-size: .8rem; }
        @media print {
            body * { visibility: hidden; }
            .print-result, .print-result * { visibility: visible; }
            .print-result { position: absolute; inset: 0; padding: 24px; }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/_layout.php'; bk_render_shell_start('asesmen.php', 'Manajemen Asesmen BP/BK'); ?>

<div class="container-fluid px-0">
    <h3 class="mb-1"><i class="bi bi-clipboard-check me-2"></i>Manajemen Asesmen</h3>
    <p class="text-muted mb-4">Kelola jenis asesmen, bank soal, dan jadwal pelaksanaan asesmen BP/BK SMKN 1 Cikampek.</p>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?= $message_type == 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Navigasi Tab -->
    <ul class="nav nav-tabs mb-4">
        <li class="nav-item">
            <a class="nav-link <?= $active_tab == 'jenis' ? 'active fw-bold' : '' ?>" href="asesmen.php?tab=jenis">
                <i class="bi bi-tags me-1"></i>Jenis Asesmen
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $active_tab == 'soal' ? 'active fw-bold' : '' ?>" href="asesmen.php?tab=soal<?= $selected_jenis_id > 0 ? '&id_jenis='.$selected_jenis_id : '' ?>">
                <i class="bi bi-question-circle me-1"></i>Bank Soal
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $active_tab == 'jadwal' ? 'active fw-bold' : '' ?>" href="asesmen.php?tab=jadwal">
                <i class="bi bi-calendar-event me-1"></i>Jadwal Asesmen
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $active_tab == 'rekap' ? 'active fw-bold' : '' ?>" href="asesmen.php?tab=rekap">
                <i class="bi bi-bar-chart me-1"></i> Rekap Asesmen
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $active_tab == 'tes_koran' ? 'active fw-bold' : '' ?>" href="asesmen.php?tab=tes_koran">
                <i class="bi bi-calculator me-1"></i> Tes Koran
            </a>
        </li>
    </ul>

<?php if ($active_tab == 'jenis'): ?>
    <!-- Form Tambah/Edit Jenis (lebar penuh, di atas) -->
    <div class="card border-primary mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="bi bi-plus-circle me-2"></i><?= $jenis_edit ? 'Edit Jenis Asesmen' : 'Tambah Jenis Asesmen' ?></h5>
        </div>
        <div class="card-body">
            <form method="POST" action="asesmen.php?tab=jenis">
                <?php if ($jenis_edit): ?><input type="hidden" name="id_jenis" value="<?= $jenis_edit['id'] ?>"><?php endif; ?>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label"><strong>Nama Jenis</strong></label>
                        <select name="nama_jenis" class="form-select" required>
                            <option value="" disabled <?= $jenis_edit ? '' : 'selected' ?>>-- Pilih Jenis --</option>
                            <?php foreach (['MINAT','BAKAT','PRIBADI','AKADEMIK','KARIR','SOSIAL'] as $j): ?>
                                <option value="<?= $j ?>" <?= ($jenis_edit && $jenis_edit['nama_jenis'] == $j) ? 'selected' : '' ?>><?= $j ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-8 mb-3">
                        <label class="form-label"><strong>Deskripsi</strong></label>
                        <textarea name="deskripsi" class="form-control" rows="2" placeholder="Deskripsi singkat jenis asesmen..."><?= $jenis_edit ? htmlspecialchars($jenis_edit['deskripsi']) : '' ?></textarea>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" name="<?= $jenis_edit ? 'update_jenis' : 'simpan_jenis' ?>" class="btn <?= $jenis_edit ? 'btn-warning' : 'btn-success' ?>">
                        <i class="bi bi-save"></i> <?= $jenis_edit ? 'Perbarui' : 'Simpan' ?>
                    </button>
                    <?php if ($jenis_edit): ?>
                        <a href="asesmen.php?tab=jenis" class="btn btn-secondary"><i class="bi bi-x-circle"></i> Batal</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Daftar Jenis Asesmen (di bawah, memanjang ke bawah) -->
    <h5 class="mb-3"><i class="bi bi-list-check me-2"></i>Daftar Jenis Asesmen</h5>
    <?php if (empty($daftar_jenis)): ?>
        <div class="alert alert-info text-center">Belum ada jenis asesmen.</div>
    <?php else: ?>
        <div class="d-flex flex-column gap-3">
            <?php foreach ($daftar_jenis as $jenis): ?>
                <?php $warna = $badge_colors[$jenis['nama_jenis']] ?? 'dark'; ?>
                <div class="card shadow-sm border-<?= $warna ?>">
                    <div class="card-body py-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="badge bg-<?= $warna ?> fs-6 text-nowrap"><?= htmlspecialchars($jenis['nama_jenis']) ?></span>
                            <span class="text-muted small text-truncate flex-grow-1" title="<?= htmlspecialchars($jenis['deskripsi'] ?? '') ?>"><?= htmlspecialchars($jenis['deskripsi'] ?? '') ?></span>
                            <div class="d-flex align-items-center gap-2 flex-nowrap">
                                <a href="asesmen.php?tab=soal&id_jenis=<?= $jenis['id'] ?>" class="btn btn-sm btn-outline-secondary text-nowrap">
                                    <i class="bi bi-question-circle"></i> <?= $jenis['jumlah_soal'] ?> Soal
                                </a>
                                <a href="asesmen.php?tab=jadwal" class="btn btn-sm btn-outline-secondary text-nowrap">
                                    <i class="bi bi-calendar-event"></i> <?= $jenis['jumlah_jadwal'] ?> Jadwal
                                </a>
                                <span class="border-start" style="height: 28px;"></span>
                                <a href="asesmen.php?tab=jenis&edit_jenis=<?= $jenis['id'] ?>" class="btn btn-sm btn-outline-primary text-nowrap" title="Edit">
                                    <i class="bi bi-pencil"></i> Edit
                                </a>
                                <a href="asesmen.php?tab=jenis&hapus_jenis=<?= $jenis['id'] ?>" class="btn btn-sm btn-outline-danger text-nowrap" title="Hapus"
                                   onclick="return confirm('Yakin ingin menghapus? Semua soal & jadwal terkait juga akan terhapus.')"><i class="bi bi-trash"></i> Hapus</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($active_tab == 'soal'): ?>
    <div class="row">
        <div class="col-md-5">
            <div class="card border-primary mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="bi bi-plus-circle me-2"></i><?= $soal_edit ? 'Edit Soal' : 'Tambah Soal Baru' ?></h5>
                </div>
                <div class="card-body">
                    <?php if (empty($daftar_jenis)): ?>
                        <div class="alert alert-warning mb-0">Tambahkan jenis asesmen terlebih dahulu di tab <a href="asesmen.php?tab=jenis">Jenis Asesmen</a>.</div>
                    <?php else: ?>
                    <form method="POST" action="asesmen.php?tab=soal<?= $selected_jenis_id > 0 ? '&id_jenis='.$selected_jenis_id : '' ?>">
                        <?php if ($soal_edit): ?><input type="hidden" name="id_soal" value="<?= $soal_edit['id'] ?>"><?php endif; ?>
                        <div class="mb-3">
                            <label class="form-label"><strong>Jenis Asesmen</strong></label>
                            <select name="id_jenis" id="pilihJenis" class="form-select" required
                                    onchange="window.location='asesmen.php?tab=soal&id_jenis='+this.value;">
                                <option value="" disabled selected>-- Pilih Jenis --</option>
                                <?php foreach ($daftar_jenis as $jenis): ?>
                                    <option value="<?= $jenis['id'] ?>" <?= $selected_jenis_id == $jenis['id'] ? 'selected' : '' ?>><?= htmlspecialchars($jenis['nama_jenis']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><strong>Pertanyaan</strong></label>
                            <textarea name="pertanyaan" class="form-control" rows="4" placeholder="Tulis pertanyaan asesmen..." required><?= $soal_edit ? htmlspecialchars($soal_edit['pertanyaan']) : '' ?></textarea>
                        </div>
                        <div class="row">
                            <div class="col-7 mb-3">
                                <label class="form-label"><strong>Jenis Soal</strong></label>
                                <select name="jenis_soal" id="jenisSoal" class="form-select" onchange="toggleOpsi()">
                                    <?php foreach (['pilihan_ganda' => 'Pilihan Ganda', 'benar_salah' => 'Benar / Salah', 'skala_likert' => 'Skala Likert (1-5)', 'isian' => 'Isian Singkat', 'esai' => 'Esai'] as $k => $v): ?>
                                        <option value="<?= $k ?>" <?= ($soal_edit && $soal_edit['jenis_soal'] == $k) ? 'selected' : '' ?>><?= $v ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-5 mb-3">
                                <label class="form-label"><strong>Bobot Nilai</strong></label>
                                <input type="number" name="bobot" class="form-control" min="1" max="100" value="<?= $soal_edit ? $soal_edit['bobot'] : 1 ?>">
                            </div>
                        </div>
                        <div id="wrapOpsi">
                            <label class="form-label"><strong>Opsi Jawaban / Skala</strong></label>
                            <?php
                                $label_default = ['a' => 'Benar', 'b' => 'Salah', 'c' => 'Netral', 'd' => 'Setuju', 'e' => 'Sangat Setuju'];
                                $likert_default = ['a' => 'Sangat Tidak Setuju', 'b' => 'Tidak Setuju', 'c' => 'Netral', 'd' => 'Setuju', 'e' => 'Sangat Setuju'];
                                foreach (['a','b','c','d','e'] as $op):
                                    $val_soal = $soal_edit ? ($soal_edit['opsi_'.$op] ?? '') : '';
                                    $is_bs = ($soal_edit && ($soal_edit['jenis_soal'] ?? '') == 'benar_salah');
                            ?>
                                <div class="input-group mb-2" id="row_<?= $op ?>">
                                    <span class="input-group-text fw-bold"><?= strtoupper($op) ?></span>
                                    <input type="text" name="opsi_<?= $op ?>" class="form-control opsi-input" data-op="<?= $op ?>"
                                           value="<?= $soal_edit ? htmlspecialchars($val_soal) : '' ?>"
                                           placeholder="Teks opsi <?= strtoupper($op) ?> (wajib: A & B)">
                                    <?php
                                        $jb_edit = strtoupper($soal_edit['jawaban_benar'] ?? '');
                                        $radio_checked = ($jb_edit == strtoupper($op)) || ($val_soal !== '' && strcasecmp($jb_edit, $val_soal) == 0);
                                    ?>
                                    <input type="radio" class="btn-check btn-jawaban" name="jawaban_benar" id="jb_<?= $op ?>" value="<?= strtoupper($op) ?>"
                                           <?= ($soal_edit && $radio_checked) ? 'checked' : '' ?>>
                                    <label class="btn btn-outline-success btn-jawaban" for="jb_<?= $op ?>" title="Tandai sebagai jawaban benar"><i class="bi bi-check-lg"></i></label>
                                </div>
                            <?php endforeach; ?>
                            <small class="text-muted d-block mb-3" id="hintOpsi">Klik tombol <i class="bi bi-check-lg text-success"></i> di kanan opsi untuk menandai jawaban benar.</small>
                        </div>
                        <div class="d-grid gap-2">
                            <button type="submit" name="<?= $soal_edit ? 'update_soal' : 'simpan_soal' ?>" class="btn <?= $soal_edit ? 'btn-warning' : 'btn-success' ?>">
                                <i class="bi bi-save"></i> <?= $soal_edit ? 'Perbarui Soal' : 'Simpan Soal' ?>
                            </button>
                            <?php if ($soal_edit): ?>
                                <a href="asesmen.php?tab=soal&id_jenis=<?= $selected_jenis_id ?>" class="btn btn-secondary"><i class="bi bi-x-circle"></i> Batal</a>
                            <?php endif; ?>
                        </div>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-md-7">
            <?php if ($selected_jenis_id > 0 && $jenis_terpilih): ?>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0"><i class="bi bi-list-ol me-2"></i>Soal: <span class="badge bg-primary"><?= htmlspecialchars($jenis_terpilih['nama_jenis']) ?></span></h5>
                    <span class="text-muted">Total: <?= count($daftar_soal) ?> soal</span>
                </div>
                <?php if (empty($daftar_soal)): ?>
                    <div class="alert alert-info text-center">Belum ada soal untuk jenis asesmen ini.</div>
                <?php else: ?>
                    <?php foreach ($daftar_soal as $index => $soal): ?>
                        <div class="card mb-3 shadow-sm <?= $soal['is_active'] ? '' : 'opacity-50' ?>">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <h6 class="mb-2">
                                        <span class="badge bg-secondary me-1">#<?= $index + 1 ?></span>
                                        <span class="badge bg-<?= ['pilihan_ganda' => 'primary', 'benar_salah' => 'dark', 'skala_likert' => 'info', 'isian' => 'secondary', 'esai' => 'success'][$soal['jenis_soal']] ?? 'secondary' ?> me-1">
                                            <?= ucwords(str_replace('_', ' ', $soal['jenis_soal'])) ?>
                                        </span>
                                        <span class="badge bg-warning text-dark">Bobot: <?= $soal['bobot'] ?></span>
                                        <?php if (!$soal['is_active']): ?><span class="badge bg-dark">Nonaktif</span><?php endif; ?>
                                    </h6>
                                    <div class="text-nowrap">
                                        <a href="asesmen.php?tab=soal&id_jenis=<?= $selected_jenis_id ?>&toggle_soal=<?= $soal['id'] ?>" class="btn btn-sm btn-outline-secondary" title="<?= $soal['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                            <i class="bi bi-<?= $soal['is_active'] ? 'eye-slash' : 'eye' ?>"></i>
                                        </a>
                                        <a href="asesmen.php?tab=soal&id_jenis=<?= $selected_jenis_id ?>&edit_soal=<?= $soal['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                                        <a href="asesmen.php?tab=soal&id_jenis=<?= $selected_jenis_id ?>&hapus_soal=<?= $soal['id'] ?>" class="btn btn-sm btn-outline-danger"
                                           onclick="return confirm('Yakin ingin menghapus soal ini?')"><i class="bi bi-trash"></i></a>
                                    </div>
                                </div>
                                <p class="mb-2"><?= nl2br(htmlspecialchars($soal['pertanyaan'])) ?></p>
                                <?php if (in_array($soal['jenis_soal'], ['pilihan_ganda','benar_salah','skala_likert'])): ?>
                                    <ul class="list-unstyled mb-0 small">
                                        <?php $jb = strtoupper($soal['jawaban_benar'] ?? ''); ?>
                                        <?php foreach (['a','b','c','d','e'] as $op): if (!empty($soal['opsi_'.$op])): ?>
                                            <li>
                                                <strong><?= strtoupper($op) ?>.</strong> <?= htmlspecialchars($soal['opsi_'.$op]) ?>
                                                <?php if ($jb !== '' && ($jb == strtoupper($op) || strcasecmp($jb, $soal['opsi_'.$op]) == 0)): ?>
                                                    <i class="bi bi-check-circle-fill text-success" title="Jawaban benar"></i>
                                                <?php endif; ?>
                                            </li>
                                        <?php endif; endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php else: ?>
                <div class="alert alert-warning text-center">Pilih jenis asesmen pada dropdown di samping untuk melihat & mengelola daftar soal.</div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($active_tab == 'jadwal'): ?>
    <div class="row">
        <div class="col-12" id="form-jadwal">
            <div class="card border-success mb-4 <?= $jadwal_edit ? '' : 'd-none' ?>" id="jadwalFormCard">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="bi bi-calendar-plus me-2"></i><?= $jadwal_edit ? 'Edit Jadwal Asesmen' : 'Buat Jadwal Asesmen' ?></h5>
                </div>
                <div class="card-body">
                    <?php if (empty($daftar_jenis)): ?>
                        <div class="alert alert-warning mb-0">Tambahkan jenis asesmen terlebih dahulu di tab <a href="asesmen.php?tab=jenis">Jenis Asesmen</a>.</div>
                    <?php else: ?>
                    <form method="POST" action="asesmen.php?tab=jadwal">
                        <?php if ($jadwal_edit): ?>
                            <input type="hidden" name="id_jadwal" value="<?= $jadwal_edit['id'] ?>">
                        <?php endif; ?>
                        <div class="mb-3">
                            <label class="form-label"><strong>Judul Asesmen</strong></label>
                            <input type="text" name="judul" class="form-control" placeholder="cth: Asesmen Minat Kelas X Semester 1" value="<?= $jadwal_edit ? htmlspecialchars($jadwal_edit['judul']) : '' ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><strong>Jenis Asesmen</strong></label>
                            <select name="id_jenis" class="form-select" required>
                                <option value="" disabled <?= $jadwal_edit ? '' : 'selected' ?>>-- Pilih Jenis --</option>
                                <?php foreach ($daftar_jenis as $jenis): ?>
                                    <option value="<?= $jenis['id'] ?>" <?= ($jadwal_edit && (int)$jadwal_edit['id_jenis_asesmen'] === (int)$jenis['id']) ? 'selected' : '' ?>><?= htmlspecialchars($jenis['nama_jenis']) ?> (<?= $jenis['jumlah_soal'] ?> soal)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><strong>Target Kelas</strong> <small class="text-muted">(bisa pilih lebih dari satu)</small></label>
                            <select name="target_kelas[]" class="form-select" multiple size="5">
                                <?php foreach ($daftar_kelas as $kelas): ?>
                                    <?php $target_edit = $jadwal_edit && !empty($jadwal_edit['target_kelas']) ? explode(',', $jadwal_edit['target_kelas']) : []; ?>
                                    <option value="<?= $kelas['id_kelas'] ?>" <?= in_array($kelas['id_kelas'], $target_edit) ? 'selected' : '' ?>><?= htmlspecialchars($kelas['nama_kelas']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">Kosongkan / tidak memilih = untuk semua kelas.</small>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label"><strong>Tanggal Mulai</strong></label>
                                <input type="date" name="tanggal_mulai" class="form-control" value="<?= $jadwal_edit ? htmlspecialchars($jadwal_edit['tanggal_mulai']) : '' ?>" required>
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label"><strong>Tanggal Selesai</strong></label>
                                <input type="date" name="tanggal_selesai" class="form-control" value="<?= $jadwal_edit && !empty($jadwal_edit['tanggal_selesai']) ? htmlspecialchars($jadwal_edit['tanggal_selesai']) : '' ?>">
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label"><strong>Waktu Mulai</strong></label>
                                <input type="time" name="waktu_mulai" class="form-control" value="<?= $jadwal_edit && !empty($jadwal_edit['waktu_mulai']) ? htmlspecialchars(substr($jadwal_edit['waktu_mulai'], 0, 5)) : '' ?>">
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label"><strong>Durasi (menit)</strong></label>
                                <input type="number" name="durasi_menit" class="form-control" min="1" value="<?= $jadwal_edit ? (int)$jadwal_edit['durasi_menit'] : 60 ?>">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><strong>Deskripsi / Instruksi</strong></label>
                            <textarea name="deskripsi" class="form-control" rows="2" placeholder="Instruksi pelaksanaan untuk siswa..."><?= $jadwal_edit ? htmlspecialchars($jadwal_edit['deskripsi']) : '' ?></textarea>
                        </div>
                        <button type="submit" name="<?= $jadwal_edit ? 'update_jadwal' : 'simpan_jadwal' ?>" class="btn <?= $jadwal_edit ? 'btn-warning' : 'btn-success' ?> w-100"><i class="bi bi-save"></i> <?= $jadwal_edit ? 'Perbarui Jadwal' : 'Simpan Jadwal' ?></button>
                        <?php if ($jadwal_edit): ?>
                            <a href="asesmen.php?tab=jadwal" class="btn btn-outline-secondary w-100 mt-2">Batal Edit</a>
                        <?php endif; ?>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h5 class="mb-0"><i class="bi bi-calendar-week me-2"></i>Daftar Jadwal Asesmen</h5>
                <button type="button" class="btn btn-success" id="tambahJadwalBtn">
                    <i class="bi bi-plus-lg me-1"></i> Tambah Jadwal
                </button>
            </div>
            <?php if (empty($daftar_jadwal)): ?>
                <div class="alert alert-info text-center">Belum ada jadwal asesmen yang dibuat.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle bg-white shadow-sm">
                        <thead class="table-success">
                            <tr>
                                <th>Judul</th>
                                <th>Jenis</th>
                                <th>Tanggal</th>
                                <th>Target</th>
                                <th>Persentase</th>
                                <th>Status</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($daftar_jadwal as $jadwal): ?>
                                <?php
                                    $status_badge = ['aktif' => 'success', 'nonaktif' => 'secondary', 'selesai' => 'danger'][$jadwal['status']] ?? 'secondary';
                                    $nama_kelas_target = [];
                                    if (!empty($jadwal['target_kelas'])) {
                                        $ids_target = explode(',', $jadwal['target_kelas']);
                                        foreach ($daftar_kelas as $k) {
                                            if (in_array($k['id_kelas'], $ids_target)) $nama_kelas_target[] = $k['nama_kelas'];
                                        }
                                    }
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($jadwal['judul']) ?></strong>
                                        <?php if (!empty($jadwal['deskripsi'])): ?><br><small class="text-muted"><?= htmlspecialchars(mb_strimwidth($jadwal['deskripsi'], 0, 60, '...')) ?></small><?php endif; ?>
                                        <br><small class="text-muted"><i class="bi bi-question-circle"></i> <?= $jadwal['jumlah_soal'] ?> soal
                                        <?php if (!empty($jadwal['waktu_mulai'])): ?> &middot; <i class="bi bi-clock"></i> <?= substr($jadwal['waktu_mulai'], 0, 5) ?> (<?= $jadwal['durasi_menit'] ?> mnt)<?php endif; ?></small>
                                    </td>
                                    <td><span class="badge bg-<?= $badge_colors[$jadwal['nama_jenis']] ?? 'dark' ?>"><?= htmlspecialchars($jadwal['nama_jenis']) ?></span></td>
                                    <td>
                                        <?= date('d M Y', strtotime($jadwal['tanggal_mulai'])) ?>
                                        <?php if (!empty($jadwal['tanggal_selesai']) && $jadwal['tanggal_selesai'] != $jadwal['tanggal_mulai']): ?>
                                            <br>s.d. <?= date('d M Y', strtotime($jadwal['tanggal_selesai'])) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (empty($nama_kelas_target)): ?>
                                            <span class="badge bg-info text-dark">Semua Kelas</span>
                                        <?php else: ?>
                                            <small><?= htmlspecialchars(implode(', ', array_slice($nama_kelas_target, 0, 3))) ?><?= count($nama_kelas_target) > 3 ? ' +' . (count($nama_kelas_target) - 3) : '' ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td style="min-width: 150px;">
                                        <div class="d-flex justify-content-between small mb-1">
                                            <span><?= $jadwal['jumlah_selesai'] ?> / <?= $jadwal['jumlah_target'] ?> siswa</span>
                                            <strong><?= number_format($jadwal['persentase_selesai'], 1) ?>%</strong>
                                        </div>
                                        <div class="progress" role="progressbar" aria-label="Persentase pengerjaan" aria-valuenow="<?= $jadwal['persentase_selesai'] ?>" aria-valuemin="0" aria-valuemax="100" style="height: 8px;">
                                            <div class="progress-bar bg-success" style="width: <?= $jadwal['persentase_selesai'] ?>%;"></div>
                                        </div>
                                    </td>
                                    <td><span class="badge bg-<?= $status_badge ?>"><?= strtoupper($jadwal['status']) ?></span></td>
                                    <td class="text-center text-nowrap">
                                        <form method="POST" action="asesmen.php?tab=jadwal" class="d-inline" onchange="this.submit()">
                                            <input type="hidden" name="id_jadwal" value="<?= $jadwal['id'] ?>">
                                            <select name="status" class="form-select form-select-sm d-inline w-auto" title="Ubah status">
                                                <?php foreach (['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'selesai' => 'Selesai'] as $k => $v): ?>
                                                    <option value="<?= $k ?>" <?= $jadwal['status'] == $k ? 'selected' : '' ?>><?= $v ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="hidden" name="update_status_jadwal" value="1">
                                        </form>
                                        <a href="asesmen.php?tab=jadwal&edit_jadwal=<?= $jadwal['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit jadwal">
                                            <i class="bi bi-pencil"></i> Edit
                                        </a>
                                        <a href="asesmen.php?tab=jadwal&hapus_jadwal=<?= $jadwal['id'] ?>" class="btn btn-sm btn-outline-danger"
                                           onclick="return confirm('Yakin ingin menghapus jadwal ini?')"><i class="bi bi-trash"></i></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($active_tab == 'tes_koran'): ?>
            <?php
            // Ambil filter kelas dari GET
            $filter_kelas_tes = isset($_GET['filter_kelas_tes']) ? (int)$_GET['filter_kelas_tes'] : 0;
            // Ambil parameter pagination
            $limit_tes = isset($_GET['limit_tes']) ? (int)$_GET['limit_tes'] : 50; // Default 50
            $halaman_tes = isset($_GET['halaman_tes']) ? max(1, (int)$_GET['halaman_tes']) : 1;
            $allowed_limits = [50, 100, 0]; // 0 = Semua
            if (!in_array($limit_tes, $allowed_limits)) {
                $limit_tes = 50;
            }
            ?>
            <div class="container-fluid mt-4">
                <div class="card shadow-sm">
                    <div class="card-header bg-white py-3">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <h5 class="mb-0">Daftar Hasil Tes Koran (Kraepelin)</h5>
                            </div>
                            <div class="col-md-6">
                                <form method="GET" action="asesmen.php" class="d-flex justify-content-end gap-2">
                                    <input type="hidden" name="tab" value="tes_koran">
                                    <label class="form-label fw-bold mb-0 me-2">Filter Kelas:</label>
                                    <select name="limit_tes" class="form-select w-auto" onchange="this.form.submit()">
                                        <option value="50" <?= $limit_tes === 50 ? 'selected' : '' ?>>50 data</option>
                                        <option value="100" <?= $limit_tes === 100 ? 'selected' : '' ?>>100 data</option>
                                        <option value="0" <?= $limit_tes === 0 ? 'selected' : '' ?>>Semua</option>
                                    </select>
                                    <select name="filter_kelas_tes" class="form-select w-auto" onchange="this.form.submit()">
                                        <option value="0">Semua Kelas</option>
                                        <?php foreach ($daftar_kelas as $kelas): ?>
                                            <option value="<?= $kelas['id_kelas'] ?>" <?= (int)$kelas['id_kelas'] === $filter_kelas_tes ? 'selected' : '' ?>><?= htmlspecialchars($kelas['nama_kelas']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
            <?php
            // Cek apakah tabel test_kraepelin ada
            $cek_tabel = $conn->query("SHOW TABLES LIKE 'test_kraepelin'");
            $hasil_tes = [];
            if ($cek_tabel && $cek_tabel->num_rows > 0) {
                // Cek apakah tabel tb_siswa juga ada dan join bisa dilakukan
                $query_count = "SELECT COUNT(*) as total 
                               FROM test_kraepelin t 
                               LEFT JOIN tb_siswa s ON t.id_siswa = s.id_siswa 
                               LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas ";
                // Tambahkan filter jika filter kelas dipilih
                if ($filter_kelas_tes > 0) {
                    $query_count .= " WHERE k.id_kelas = " . (int)$filter_kelas_tes . " ";
                }
                // Hitung total data
                $result_count = $conn->query($query_count);
                $total_data = 0;
                if ($result_count) {
                    $total_data = $result_count->fetch_assoc()['total'];
                }
                
                // Hitung total halaman
                $total_halaman = 1;
                $offset = 0;
                if ($limit_tes > 0) {
                    $total_halaman = ceil($total_data / $limit_tes);
                    $offset = ($halaman_tes - 1) * $limit_tes;
                }
                
                // Ambil data sesuai limit
                $query_data = "SELECT t.*, s.nama_siswa, k.nama_kelas 
                              FROM test_kraepelin t 
                              LEFT JOIN tb_siswa s ON t.id_siswa = s.id_siswa 
                              LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas ";
                if ($filter_kelas_tes > 0) {
                    $query_data .= " WHERE k.id_kelas = " . (int)$filter_kelas_tes . " ";
                }
                $query_data .= "ORDER BY t.tgl_test DESC ";
                if ($limit_tes > 0) {
                    $query_data .= "LIMIT " . (int)$offset . ", " . (int)$limit_tes;
                }
                $result_data = $conn->query($query_data);
                $hasil_tes = [];
                if ($result_data) {
                    $hasil_tes = $result_data->fetch_all(MYSQLI_ASSOC);
                } else {
                    // Jika query gagal, coba tampilkan error untuk debug
                    error_log("Error query test_kraepelin: " . $conn->error);
                    // Coba tanpa join jika JOIN gagal
                    $result_simple = $conn->query("SELECT * FROM test_kraepelin ORDER BY tgl_test DESC");
                    if ($result_simple) {
                        $hasil_tes = $result_simple->fetch_all(MYSQLI_ASSOC);
                    }
                }
            }
            ?>
            
            <?php if (empty($hasil_tes)): ?>
                <div class="alert alert-info">Belum ada siswa yang mengikuti tes koran atau tabel test_kraepelin belum dibuat.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Siswa</th>
                                <th>Kelas</th>
                                <th>Skor Total</th>
                                <th>Kecepatan</th>
                                <th>Akurasi</th>
                                <th>Konsistensi</th>
                                <th>Waktu Tempuh</th>
                                <th>Tanggal Tes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($hasil_tes as $tes): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= isset($tes['nama_siswa']) ? htmlspecialchars($tes['nama_siswa']) : 'ID Siswa: ' . $tes['id_siswa'] ?></td>
                                <td><?= isset($tes['nama_kelas']) ? htmlspecialchars($tes['nama_kelas']) : '-' ?></td>
                                <td><span class="badge bg-primary"><?= $tes['skor_total'] ?></span></td>
                                <td><?= $tes['speed_score'] ?></td>
                                <td><?= $tes['accuracy_score'] ?>%</td>
                                <td><?= $tes['consistency_score'] ?>%</td>
                                <td><?= $tes['waktu_tempuh'] ?> detik</td>
                                <td><?= date('d/m/Y H:i', strtotime($tes['tgl_test'])) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if ($limit_tes > 0 && $total_halaman > 1): ?>
                        <nav aria-label="Pagination tes koran" class="mt-3">
                            <ul class="pagination justify-content-center mb-0">
                                <?php
                                // Buat array nomor halaman dengan logika yang sama seperti rekap
                                $page_numbers = [];
                                if ($total_halaman <= 5) {
                                    $page_numbers = range(1, $total_halaman);
                                } else {
                                    if ($halaman_tes <= 2) {
                                        $page_numbers = [1, 2, 3, 4, $total_halaman];
                                    } elseif ($halaman_tes >= $total_halaman - 1) {
                                        $page_numbers = [1, $total_halaman - 3, $total_halaman - 2, $total_halaman - 1, $total_halaman];
                                    } else {
                                        $page_numbers = [1, $halaman_tes - 1, $halaman_tes, $halaman_tes + 1, $total_halaman];
                                    }
                                }
                                foreach ($page_numbers as $page):
                                    $page_query = $_GET;
                                    $page_query['halaman_tes'] = $page;
                                    $page_query['limit_tes'] = $limit_tes;
                                    $page_query['filter_kelas_tes'] = $filter_kelas_tes;
                                ?>
                                    <li class="page-item <?= $page === $halaman_tes ? 'active' : ($total_halaman === 1 ? 'disabled' : '') ?>">
                                        <a class="page-link" href="asesmen.php?<?= htmlspecialchars(http_build_query($page_query)) ?>"><?= $page ?></a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($active_tab == 'rekap'): ?>
    <div class="card shadow-sm mb-4 <?= $rekap_cetak ? 'print-result' : '' ?>">
        <div class="card-header bg-primary text-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="mb-0"><i class="bi bi-bar-chart-line me-2"></i>Rekap Pengerjaan Asesmen</h5>
            <?php if ($rekap_cetak): ?>
                <button type="button" class="btn btn-light btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <?php if (empty($daftar_jadwal)): ?>
                <div class="alert alert-info mb-0">Belum ada jadwal asesmen.</div>
            <?php elseif (!$rekap_cetak): ?>
                <form method="GET" class="row g-2 align-items-end mb-4">
                    <input type="hidden" name="tab" value="rekap">
                    <div class="col-lg-5">
                        <label class="form-label fw-bold">Pilih Jadwal Asesmen</label>
                        <select name="rekap_jadwal" class="form-select" onchange="this.form.submit()">
                            <?php foreach ($daftar_jadwal as $jadwal): ?>
                                <option value="<?= $jadwal['id'] ?>" <?= (int)$jadwal['id'] === $rekap_jadwal_id ? 'selected' : '' ?>><?= htmlspecialchars($jadwal['judul']) ?> - <?= date('d/m/Y', strtotime($jadwal['tanggal_mulai'])) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label fw-bold">Filter Kelas</label>
                        <select name="rekap_kelas" class="form-select" onchange="this.form.submit()">
                            <option value="0">Semua Kelas</option>
                            <?php foreach ($daftar_kelas as $kelas): ?>
                                <?php $target_jadwal = array_filter(array_map('intval', explode(',', (string)($rekap_jadwal['target_kelas'] ?? '')))); ?>
                                <?php if (empty($target_jadwal) || in_array((int)$kelas['id_kelas'], $target_jadwal, true)): ?>
                                    <option value="<?= $kelas['id_kelas'] ?>" <?= (int)$kelas['id_kelas'] === $rekap_kelas_id ? 'selected' : '' ?>><?= htmlspecialchars($kelas['nama_kelas']) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
                <?php if ($rekap_jadwal): ?>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div><strong><?= htmlspecialchars($rekap_jadwal['judul']) ?></strong><br><small class="text-muted">Siswa ditampilkan: <?= count($rekap_siswa) ?></small></div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($rekap_cetak): ?>
                <h2>Hasil Asesmen Siswa</h2>
                <p><strong>Jadwal:</strong> <?= htmlspecialchars($rekap_jadwal['judul']) ?></p>
                <hr>
                <p><strong>Nama:</strong> <?= htmlspecialchars($rekap_detail['nama_siswa']) ?></p>
                <p><strong>Kelas:</strong> <?= htmlspecialchars($rekap_detail['nama_kelas'] ?? '-') ?></p>
                <p><strong>Status:</strong> Sudah mengerjakan</p>
                <p><strong>Hasil:</strong> <?= htmlspecialchars($rekap_detail['hasil_asesmen']) ?></p>
                <p><strong>Total skor:</strong> <?= (int)$rekap_detail['total_skor'] ?></p>
                <p><strong>Tanggal pengerjaan:</strong> <?= date('d/m/Y H:i', strtotime($rekap_detail['tgl_asesmen'])) ?></p>
            <?php elseif ($rekap_jadwal): ?>
                <?php if ($rekap_detail): ?>
                    <div class="alert alert-success d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <strong>Detail Hasil: <?= htmlspecialchars($rekap_detail['nama_siswa']) ?></strong><br>
                            <span>Kesimpulan: <?= htmlspecialchars($rekap_detail['hasil_asesmen']) ?></span><br>
                            <span>Skor: <?= (int)$rekap_detail['total_skor'] ?> · <?= date('d/m/Y H:i', strtotime($rekap_detail['tgl_asesmen'])) ?></span>
                        </div>
                        <a class="btn btn-sm btn-outline-secondary text-nowrap" target="_blank" href="asesmen.php?tab=rekap&rekap_jadwal=<?= $rekap_jadwal_id ?>&detail_siswa=<?= $rekap_detail_id ?>&cetak=1"><i class="bi bi-printer me-1"></i>Cetak Hasil</a>
                    </div>
                <?php endif; ?>
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle bg-white">
                        <thead class="table-light">
                            <tr><th>No</th><th>Nama Siswa</th><th>Kelas</th><th>Status</th><th>Hasil</th><th>Skor</th><th>Waktu</th><th>Aksi</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rekap_siswa_tampil as $nomor => $siswa_rekap): ?>
                                <?php $sudah_mengerjakan = $siswa_rekap['hasil_asesmen'] !== null; ?>
                                <tr>
                                    <td><?= $rekap_offset + $nomor + 1 ?></td>
                                    <td><?= htmlspecialchars($siswa_rekap['nama_siswa']) ?></td>
                                    <td><?= htmlspecialchars($siswa_rekap['nama_kelas'] ?? '-') ?></td>
                                    <td><span class="<?= $sudah_mengerjakan ? 'status-sudah' : 'status-belum' ?>"><?= $sudah_mengerjakan ? 'Sudah mengerjakan' : 'Belum mengerjakan' ?></span></td>
                                    <td><?= $sudah_mengerjakan ? htmlspecialchars($siswa_rekap['hasil_asesmen']) : '-' ?></td>
                                    <td><?= $sudah_mengerjakan ? (int)$siswa_rekap['total_skor'] : '-' ?></td>
                                    <td><?= $sudah_mengerjakan ? date('d/m/Y H:i', strtotime($siswa_rekap['tgl_asesmen'])) : '-' ?></td>
                                    <td class="text-nowrap">
                                        <?php if ($sudah_mengerjakan): ?>
                                            <a class="btn btn-sm btn-outline-primary" href="asesmen.php?tab=rekap&rekap_jadwal=<?= $rekap_jadwal_id ?>&detail_siswa=<?= $siswa_rekap['id_siswa'] ?>"><i class="bi bi-eye me-1"></i>Detail</a>
                                            <a class="btn btn-sm btn-outline-secondary" target="_blank" href="asesmen.php?tab=rekap&rekap_jadwal=<?= $rekap_jadwal_id ?>&detail_siswa=<?= $siswa_rekap['id_siswa'] ?>&cetak=1"><i class="bi bi-printer me-1"></i>Cetak</a>
                                        <?php else: ?>
                                            <span class="text-muted">Belum ada hasil</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($rekap_total_halaman >= 1): ?>
                    <nav aria-label="Pagination rekap asesmen" class="mt-3">
                        <ul class="pagination justify-content-center mb-0">
                            <?php foreach ($rekap_page_numbers as $page): ?>
                                <?php $page_query = $rekap_query; $page_query['rekap_halaman'] = $page; ?>
                                <li class="page-item <?= $page === $rekap_halaman ? 'active' : ($rekap_total_halaman === 1 ? 'disabled' : '') ?>">
                                    <a class="page-link" href="asesmen.php?<?= htmlspecialchars(http_build_query($page_query)) ?>"><?= $page ?></a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

</div><!-- /container -->

<script>
// Atur tampilan opsi sesuai jenis soal
function toggleOpsi() {
    var tipe = document.getElementById('jenisSoal').value;
    var wrap = document.getElementById('wrapOpsi');
    var hint = document.getElementById('hintOpsi');
    var rows = {a: document.getElementById('row_a'), b: document.getElementById('row_b'),
                c: document.getElementById('row_c'), d: document.getElementById('row_d'),
                e: document.getElementById('row_e')};
    var inputs = document.querySelectorAll('.opsi-input');
    var radios = document.querySelectorAll('.btn-jawaban');

    // Default: sembunyikan semuanya
    if (tipe === 'isian' || tipe === 'esai') {
        wrap.style.display = 'none';
        return;
    }
    wrap.style.display = 'block';

    // Tampilkan baris opsi sesuai tipe
    var tampil = [];
    if (tipe === 'pilihan_ganda') tampil = ['a','b','c','d','e'];
    if (tipe === 'benar_salah')   tampil = ['a','b'];
    if (tipe === 'skala_likert')  tampil = ['a','b','c','d','e'];
    for (var k in rows) {
        rows[k].style.display = tampil.indexOf(k) !== -1 ? 'flex' : 'none';
    }

    // Isi otomatis default label
    if (tipe === 'benar_salah') {
        inputs.forEach(function(inp) {
            if (inp.dataset.op === 'a' && (inp.value === '' || inp.value === 'Benar')) inp.value = 'Benar';
            if (inp.dataset.op === 'b' && (inp.value === '' || inp.value === 'Salah')) inp.value = 'Salah';
        });
        radios.forEach(function(el) { el.style.display = 'inline-block'; });
        // Otomatis pilih "Benar" jika belum ada yang dipilih
        if (!document.querySelector('.btn-jawaban:checked')) {
            var ra = document.getElementById('jb_a');
            if (ra) ra.checked = true;
        }
        hint.innerHTML = 'Klik tombol <i class="bi bi-check-lg text-success"></i> untuk menandai jawaban yang dianggap BENAR.';
    } else if (tipe === 'skala_likert') {
        var likert = {a: 'Sangat Tidak Setuju', b: 'Tidak Setuju', c: 'Netral', d: 'Setuju', e: 'Sangat Setuju'};
        inputs.forEach(function(inp) {
            if (inp.value === '') inp.value = likert[inp.dataset.op];
        });
        radios.forEach(function(el) { el.style.display = 'none'; });
        // Lepas pilihan jawaban benar jika ada
        var checkedRadio = document.querySelector('.btn-jawaban:checked');
        if (checkedRadio) checkedRadio.checked = false;
        hint.innerHTML = '<i class="bi bi-info-circle"></i> Skala Likert tidak memiliki jawaban benar — setiap pilihan adalah tingkat skala.';
    } else {
        radios.forEach(function(el) { el.style.display = 'inline-block'; });
        hint.innerHTML = 'Klik tombol <i class="bi bi-check-lg text-success"></i> di kanan opsi untuk menandai jawaban benar.';
    }
}
document.addEventListener('DOMContentLoaded', toggleOpsi);

var tambahJadwalBtn = document.getElementById('tambahJadwalBtn');
var jadwalFormCard = document.getElementById('jadwalFormCard');
if (tambahJadwalBtn && jadwalFormCard) {
    tambahJadwalBtn.addEventListener('click', function() {
        jadwalFormCard.classList.remove('d-none');
        jadwalFormCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
}
</script>
<?php bk_render_shell_end(); ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
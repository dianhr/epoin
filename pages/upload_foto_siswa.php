<?php
include '../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$db = $conn; // Gunakan variabel koneksi yang sudah ada dari koneksi.php
if (!$db) {
    exit('Koneksi database gagal');
}
$db->set_charset('utf8mb4');

function h(?string $value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function columns(mysqli $db): array {
    $result = $db->query('DESCRIBE `tb_siswa`');
    if (!$result) throw new RuntimeException('Tabel tb_siswa tidak ditemukan.');
    $columns = [];
    while ($row = $result->fetch_assoc()) $columns[] = $row;
    return $columns;
}
function firstExisting(array $available, array $candidates): ?string {
    foreach ($candidates as $candidate) if (in_array($candidate, $available, true)) return $candidate;
    return null;
}

try {
    $tableColumns = columns($db);
    $columnNames = array_column($tableColumns, 'Field');
    $primaryKey = null;
    foreach ($tableColumns as $column) if ($column['Key'] === 'PRI') { $primaryKey = $column['Field']; break; }
    $idColumn = $primaryKey ?: firstExisting($columnNames, ['id_siswa', 'id']) ?: $columnNames[0];
    $nameColumn = firstExisting($columnNames, ['nama_siswa', 'nama', 'nama_lengkap', 'nm_siswa']);
    $numberColumn = firstExisting($columnNames, ['nisn', 'nis', 'nis_siswa']);
    $photoColumn = firstExisting($columnNames, ['foto_siswa', 'foto', 'photo', 'foto_profil']);
    if (!$nameColumn) throw new RuntimeException('Kolom nama siswa tidak ditemukan pada tb_siswa.');
    if (!$photoColumn) throw new RuntimeException('Kolom foto belum tersedia. Jalankan SQL: ALTER TABLE `tb_siswa` ADD `foto_siswa` VARCHAR(255) NULL;');
} catch (Throwable $exception) {
    exit('Konfigurasi data siswa belum siap: ' . h($exception->getMessage()));
}

$uploadDirectory = realpath(__DIR__ . '/../uploads') ?: (__DIR__ . '/../uploads');
$uploadDirectory .= DIRECTORY_SEPARATOR . 'foto_siswa';
if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
    exit('Folder upload tidak dapat dibuat. Periksa izin folder.');
}
chmod($uploadDirectory, 0755); // Pastikan folder memiliki izin tulis
$uploadRoot = realpath($uploadDirectory);
if ($uploadRoot === false) exit('Folder upload tidak dapat diakses. Pastikan path folder uploads/foto_siswa benar dan memiliki izin 755/777.');

if (empty($_SESSION['upload_foto_csrf'])) $_SESSION['upload_foto_csrf'] = bin2hex(random_bytes(32));
$notice = $_SESSION['upload_foto_notice'] ?? null;
unset($_SESSION['upload_foto_notice']);
// Ambil id dari URL jika ada
$preselected_id = isset($_GET['id']) ? (int)$_GET['id'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['upload_foto_csrf'], (string) ($_POST['csrf'] ?? ''))) throw new RuntimeException('Permintaan tidak valid. Muat ulang halaman lalu coba lagi.');
        $studentId = filter_input(INPUT_POST, 'siswa_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$studentId) throw new RuntimeException('Pilih siswa terlebih dahulu.');
        if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Pilih berkas foto yang valid.');
        if ($_FILES['foto']['size'] > 2 * 1024 * 1024) throw new RuntimeException('Ukuran foto maksimal 2 MB.');

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['foto']['tmp_name']);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extensions[$mime]) || @getimagesize($_FILES['foto']['tmp_name']) === false) throw new RuntimeException('Gunakan foto JPG, PNG, atau WebP.');

        $findStudent = $db->prepare("SELECT `{$photoColumn}` FROM `tb_siswa` WHERE `{$idColumn}` = ? LIMIT 1");
        $findStudent->bind_param('i', $studentId);
        $findStudent->execute();
        $student = $findStudent->get_result()->fetch_assoc();
        if (!$student) throw new RuntimeException('Data siswa tidak ditemukan.');

        $fileName = 'siswa_' . $studentId . '_' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
        $destination = $uploadRoot . DIRECTORY_SEPARATOR . $fileName;
        // Tambahkan pengecekan error lebih detail untuk masalah izin atau path
        if (!move_uploaded_file($_FILES['foto']['tmp_name'], $destination)) {
            $error = error_get_last();
            throw new RuntimeException('Foto tidak dapat disimpan. Error: ' . ($error['message'] ?? 'Izin folder tidak cukup atau path salah. Pastikan folder uploads/foto_siswa memiliki izin 755/777.'));
        }
        $photoPath = 'uploads/foto_siswa/' . $fileName;

        $update = $db->prepare("UPDATE `tb_siswa` SET `{$photoColumn}` = ? WHERE `{$idColumn}` = ?");
        $update->bind_param('si', $photoPath, $studentId);
        if (!$update->execute()) {
            @unlink($destination);
            throw new RuntimeException('Referensi foto gagal disimpan ke database.');
        }
        $oldPath = (string) $student[$photoColumn];
        // Kompatibel dengan semua versi PHP (menggantikan str_starts_with)
        $cleanOldPath = str_replace('\\', '/', $oldPath);
        $prefix = 'uploads/foto_siswa/';
        if (substr($cleanOldPath, 0, strlen($prefix)) === $prefix) {
            $oldFile = realpath(__DIR__ . '/../' . $oldPath);
            $uploadPrefix = $uploadRoot . DIRECTORY_SEPARATOR;
            if ($oldFile && substr($oldFile, 0, strlen($uploadPrefix)) === $uploadPrefix) @unlink($oldFile);
        }
        $_SESSION['upload_foto_notice'] = ['ok', 'Foto siswa berhasil diperbarui.'];
        header('Location: data_siswa.php');
        exit;
    } catch (Throwable $exception) {
        $notice = ['error', $exception->getMessage()];
    }
}

$selectNumber = $numberColumn ? ", `{$numberColumn}` AS nomor" : ', NULL AS nomor';
$students = $db->query("SELECT `{$idColumn}` AS id, `{$nameColumn}` AS nama{$selectNumber} FROM `tb_siswa` ORDER BY `{$nameColumn}` ASC");
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Upload Foto Siswa</title>
  <style>
    body{font-family:Arial,sans-serif;background:#f5f7fb;color:#1d2939;margin:0;padding:32px}
    main{background:#fff;max-width:680px;margin:auto;padding:28px;border-radius:12px;box-shadow:0 5px 22px #10182814}
    label{display:block;font-weight:600;margin:20px 0 8px} select,input{box-sizing:border-box;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:7px;font:inherit}
    button{background:#166534;color:#fff;border:0;border-radius:7px;padding:11px 18px;font-weight:700;cursor:pointer;margin-top:24px}.note{padding:12px;border-radius:7px}.ok{background:#dcfce7;color:#166534}.error{background:#fee2e2;color:#991b1b}.hint{color:#667085;font-size:.9rem}
  </style>
</head>
<body><main>
  <h1>Upload Foto Siswa</h1>
  <p class="hint">Format yang didukung: JPG, PNG, WebP. Maksimal 2 MB.</p>
  <?php if ($notice): ?><p class="note <?= $notice[0] === 'ok' ? 'ok' : 'error' ?>"><?= h($notice[1]) ?></p><?php endif; ?>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['upload_foto_csrf']) ?>">
    <label for="siswa_id">Siswa</label>
    <select id="siswa_id" name="siswa_id" required><option value="">Pilih siswa</option>
      <?php while ($student = $students->fetch_assoc()): ?>
        <option value="<?= (int) $student['id'] ?>" <?= $preselected_id == $student['id'] ? 'selected' : '' ?>><?= h($student['nama']) ?><?= $student['nomor'] ? ' — ' . h($student['nomor']) : '' ?></option>
      <?php endwhile; ?>
    </select>
    <label for="foto">Foto</label>
    <input id="foto" name="foto" type="file" accept="image/jpeg,image/png,image/webp" required>
    <button type="submit">Simpan Foto</button>
  </form>
</main></body></html>
<?php
require_once 'config/koneksi.php';

$message = '';
$success = false;
$siswa_info = '';

if ($_POST && !isset($_POST['import_excel'])) {
    $nis = trim($_POST['nis'] ?? '');
    $nisn = trim($_POST['nisn'] ?? '');
    $tempat_lahir = trim($_POST['tempat_lahir'] ?? '');
    $tanggal_lahir = trim($_POST['tanggal_lahir'] ?? '');

    if (empty($nis)) {
        $message = '❌ NIS wajib diisi!';
    } elseif (empty($nisn) || empty($tempat_lahir) || empty($tanggal_lahir)) {
        $message = '❌ Semua field NISN, Tempat Lahir, Tanggal Lahir wajib diisi!';
    } else {
        if (!DateTime::createFromFormat('Y-m-d', $tanggal_lahir)) {
            $message = '❌ Format tanggal lahir tidak valid! Gunakan YYYY-MM-DD.';
        } else {
            $check = $conn->prepare("SELECT id_siswa, nama_siswa FROM tb_siswa WHERE nis = ?");
            $check->bind_param("s", $nis);
            $check->execute();
            $result = $check->get_result();
            
            if ($result->num_rows === 0) {
                $message = '❌ Siswa dengan NIS "' . htmlspecialchars($nis) . '" tidak ditemukan!';
            } else {
                $row = $result->fetch_assoc();
                $id_siswa = $row['id_siswa'];
                $nama_siswa = $row['nama_siswa'];
                $siswa_info = '<div class="info">📝 Siswa ditemukan: <strong>' . htmlspecialchars($nama_siswa) . '</strong> (ID: ' . $id_siswa . ')</div>';
                
                $update = $conn->prepare("UPDATE tb_siswa SET nisn = ?, tempat_lahir = ?, tanggal_lahir = ? WHERE id_siswa = ?");
                $update->bind_param("sssi", $nisn, $tempat_lahir, $tanggal_lahir, $id_siswa);
                
                if ($update->execute()) {
                    if ($update->affected_rows > 0) {
                        $success = true;
                        $message = "✅ Data berhasil diupdate untuk <strong>" . htmlspecialchars($nama_siswa) . "</strong> (NIS: $nis)";
                    } else {
                        $message = 'ℹ️ Data sudah ada atau tidak berubah.';
                    }
                } else {
                    $message = '❌ Gagal update: ' . $conn->error;
                }
                $update->close();
            }
            $check->close();
        }
    }
}

// Excel Import
$import_message = '';
if (isset($_POST['import_excel']) && isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === UPLOAD_ERR_OK) {
    require_once 'vendor/autoload.php';
    
    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['excel_file']['tmp_name']);
    $worksheet = $spreadsheet->getActiveSheet();
    $rows = $worksheet->toArray(null, true, true, true);
    
    $imported = 0;
    $errors = [];
    
    foreach ($rows as $index => $row) {
        if ($index === 1) continue; // Skip header
        $nis = trim((string)($row['A'] ?? ''));
        $nisn = trim((string)($row['B'] ?? ''));
        $tempat_tgl_str = trim((string)($row['C'] ?? ''));
        
        if (empty($nis) || empty($nisn) || empty($tempat_tgl_str)) continue;
        
        if (preg_match('/^(.+?),\\s*(\\d{1,2}-\\d{1,2}-\\d{4})$/', $tempat_tgl_str, $matches)) {
            $tempat = trim($matches[1]);
            $tgl_raw = $matches[2];
            $tgl = DateTime::createFromFormat('d-m-Y', $tgl_raw) ? DateTime::createFromFormat('d-m-Y', $tgl_raw)->format('Y-m-d') : null;
        } else {
            $errors[] = "Baris $index: Format 'tempat, dd-mm-yyyy' salah. Contoh: 'Bandung, 20-09-2007'";
            continue;
        }
        
        if (!$tgl || empty($tempat)) {
            $errors[] = "Baris $index: Parse gagal.";
            continue;
        }
        
        $stmt = $conn->prepare("UPDATE tb_siswa SET nisn = ?, tempat_lahir = ?, tanggal_lahir = ? WHERE nis = ?");
        $stmt->bind_param("ssss", $nisn, $tempat, $tgl, $nis);
        
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $imported++;
        }
        $stmt->close();
    }
    
    $import_message = '<div class="success">✅ Import selesai: <strong>' . $imported . '</strong> baris berhasil diupdate.';
    if (!empty($errors)) {
        $import_message .= '<br><strong>Errors:</strong><br>' . implode('<br>', $errors);
    }
    $import_message .= '</div>';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Input Data Siswa - NISN, Tempat Lahir, Tgl Lahir</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 700px; margin: 50px auto; padding: 20px; }
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; }
        input { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; }
        button { background: #007cba; color: white; padding: 12px 30px; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; }
        button:hover { background: #005a87; }
        .success { color: green; background: #d4edda; padding: 15px; border-radius: 4px; margin-bottom: 20px; }
        .error { color: red; background: #f8d7da; padding: 15px; border-radius: 4px; margin-bottom: 20px; }
        .info { color: blue; background: #d1ecf1; padding: 15px; border-radius: 4px; margin-bottom: 20px; }
        .section { margin-top: 40px; padding-top: 20px; border-top: 2px solid #eee; }
        h2 { color: #333; }
    </style>
</head>
<body>
    <h1>🔧 Update Data Siswa: NISN, Tempat Lahir, Tanggal Lahir</h1>
    <p><strong>Single:</strong> NIS → validate → update.</p>
    
    <?php if ($message): ?>
        <div class="<?php echo $success ? 'success' : (strpos($message, 'ℹ️') === 0 ? 'info' : 'error'); ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>
    
    <?php echo $siswa_info; ?>
    
    <form method="POST">
        <div class="form-group">
            <label>NIS*:</label>
            <input type="text" name="nis" value="<?php echo htmlspecialchars($_POST['nis'] ?? ''); ?>" required maxlength="20">
        </div>
        <div class="form-group">
            <label>NISN*:</label>
            <input type="text" name="nisn" value="<?php echo htmlspecialchars($_POST['nisn'] ?? ''); ?>" required maxlength="20">
        </div>
        <div class="form-group">
            <label>Tempat Lahir*:</label>
            <input type="text" name="tempat_lahir" value="<?php echo htmlspecialchars($_POST['tempat_lahir'] ?? ''); ?>" required placeholder="Jakarta">
        </div>
        <div class="form-group">
            <label>Tgl Lahir* (YYYY-MM-DD):</label>
            <input type="date" name="tanggal_lahir" value="<?php echo htmlspecialchars($_POST['tanggal_lahir'] ?? ''); ?>" required>
        </div>
        <button>Update Single</button>
    </form>

    <div class="section">
        <h2>📊 Bulk Excel Import</h2>
        <p><a href="assets/siswa_template.csv" download>⬇ Download CSV Template</a> (open Excel, fill, save .xlsx)</p>
        <p><strong>Format Kolom C:</strong> "Bandung, 20-09-2007"</p>
        <?php echo $import_message; ?>
        <form method="POST" enctype="multipart/form-data">
            <div class="form-group">
                <label>Upload .xlsx:</label>
                <input type="file" name="excel_file" accept=".xlsx,.xls" required>
            </div>
            <button name="import_excel">🚀 Import</button>
        </form>
    </div>

    <hr>
    <p><a href="dashboard/siswa.php">← Siswa</a></p>
</body>
</html>

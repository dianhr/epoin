<?php
session_start();
require_once '../vendor/autoload.php';
include '../config/koneksi.php';
require_once __DIR__ . '/_layout.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

// Pengecekan akses: hanya admin atau hubin
hubin_require_auth();

$success = $error = "";

// Handle upload file
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['excel_file'])) {
    $file = $_FILES['excel_file'];
    $file_tmp = $file['tmp_name'];
    $file_name = $file['name'];
    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    
    // Validasi ekstensi file
    if (!in_array($file_ext, ['xlsx', 'xls'])) {
        $error = "Format file tidak didukung! Gunakan .xlsx atau .xls";
    } else {
        try {
            $spreadsheet = IOFactory::load($file_tmp);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();
            
            $imported = 0;
            $skipped = 0;
            $errors_detail = [];
            
            // Lewati baris header (baris pertama)
            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                
                // Cek jika baris kosong
                if (empty(array_filter($row))) continue;
                
                $nis = trim($row[0] ?? '');
                $nilai_pkl = isset($row[8]) ? (int)trim($row[8]) : null;
                
                if (empty($nis)) {
                    $skipped++;
                    $errors_detail[] = "Baris " . ($i+1) . ": NIS kosong, dilewati.";
                    continue;
                }
                
                // Cari siswa berdasarkan NIS
                $stmt_siswa = $conn->prepare("SELECT s.id_siswa FROM tb_siswa s WHERE s.nis = ? LIMIT 1");
                $stmt_siswa->bind_param("s", $nis);
                $stmt_siswa->execute();
                $res_siswa = $stmt_siswa->get_result();
                $siswa = $res_siswa->fetch_assoc();
                
                if (!$siswa) {
                    $skipped++;
                    $errors_detail[] = "Baris " . ($i+1) . ": Siswa dengan NIS '$nis' tidak ditemukan.";
                    continue;
                }
                
                $id_siswa = $siswa['id_siswa'];
                
                // Cek apakah data PKL sudah ada untuk siswa ini
                $stmt_check_pkl = $conn->prepare("SELECT id_pkl FROM data_pkl WHERE id_siswa = ? LIMIT 1");
                $stmt_check_pkl->bind_param("i", $id_siswa);
                $stmt_check_pkl->execute();
                $res_pkl = $stmt_check_pkl->get_result();
                $pkl_exists = $res_pkl->num_rows > 0;
                
                if ($pkl_exists) {
                    // Update nilai PKL jika sudah ada
                    if ($nilai_pkl !== null) {
                        $stmt_update = $conn->prepare("UPDATE data_pkl SET nilai_pkl = ? WHERE id_siswa = ?");
                        $stmt_update->bind_param("ii", $nilai_pkl, $id_siswa);
                        if ($stmt_update->execute()) {
                            $imported++;
                        } else {
                            $errors_detail[] = "Baris " . ($i+1) . ": Gagal update nilai PKL untuk NIS '$nis': " . $conn->error;
                            $skipped++;
                        }
                        $stmt_update->close();
                    } else {
                        $skipped++;
                        $errors_detail[] = "Baris " . ($i+1) . ": Nilai PKL kosong untuk NIS '$nis', dilewati.";
                    }
                } else {
                    $skipped++;
                    $errors_detail[] = "Baris " . ($i+1) . ": Data PKL untuk NIS '$nis' belum ada, silakan buat data PKL terlebih dahulu.";
                }
                
                $stmt_siswa->close();
                $stmt_check_pkl->close();
            }
            
            if ($imported > 0) {
                $success = "Berhasil mengimport nilai PKL untuk $imported siswa. " . ($skipped > 0 ? "$skipped baris dilewati." : "");
            } else {
                $error = "Tidak ada data yang diimport. " . ($skipped > 0 ? "$skipped baris dilewati." : "");
            }
            
            if (!empty($errors_detail)) {
                $error .= "<br><small>Detail error:<br>" . implode("<br>", $errors_detail) . "</small>";
            }
            
        } catch (Exception $e) {
            $error = "Error membaca file: " . $e->getMessage();
        }
    }
}
hubin_render_layout_start('Import Data & Nilai PKL', 'import_pkl.php');
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="hubin-card">
            <div class="hubin-card-head" style="background:linear-gradient(125deg,#042f24,#065f46,#0284c7); color:#fff;">
                <h5 class="mb-0 fw-bold"><i class="bi bi-file-earmark-excel-fill me-2"></i>Import Nilai PKL dari Excel</h5>
            </div>
            <div class="p-4">
                <?php if ($success): ?>
                    <div class="alert alert-success"><?= $success ?></div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= $error ?></div>
                <?php endif; ?>
                
                <form method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Pilih File Excel</label>
                        <input type="file" class="form-control rounded-3" name="excel_file" accept=".xlsx,.xls" required>
                        <small class="text-muted">Format yang didukung: .xlsx, .xls</small>
                    </div>
                    
                    <div class="mb-3">
                        <a href="contoh_import_pkl.php" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold">
                            <i class="bi bi-download me-1"></i>Download Contoh Format Excel
                        </a>
                    </div>
                    
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-success rounded-pill px-4 fw-semibold">
                            <i class="bi bi-upload me-1"></i>Import Nilai PKL
                        </button>
                        <a href="index.php" class="btn btn-outline-secondary rounded-pill px-3">
                            <i class="bi bi-arrow-left me-1"></i>Kembali ke Dashboard
                        </a>
                    </div>
                </form>
                
                <hr>
                <div class="alert alert-info mb-0 rounded-3 small">
                    <h6 class="fw-bold"><i class="bi bi-info-circle me-1"></i>Catatan Import:</h6>
                    <ul class="mb-0">
                        <li>Pastikan kolom NIS di Excel sesuai dengan NIS siswa di sistem.</li>
                        <li>Hanya mengupdate <strong>nilai PKL</strong> untuk siswa yang sudah memiliki data PKL.</li>
                        <li>Jika siswa belum memiliki data PKL, silakan tambahkan data PKL terlebih dahulu.</li>
                        <li>Nilai PKL harus berupa angka (0&ndash;100).</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
<?php hubin_render_layout_end(); ?>
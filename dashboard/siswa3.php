<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';

// --- PERBAIKAN: Izinkan akses untuk user dengan level 'km' ---
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'km') {
    header("Location: ../login.php");
    exit;
}

$id_siswa = $_SESSION['id_siswa'] ?? 0;
$tanggal = date('Y-m-d');

// Fungsi resize gambar
function resizeImage($sourcePath, $targetPath, $maxWidth = 800) {
    list($width, $height, $type) = getimagesize($sourcePath);

    if ($width <= $maxWidth) {
        return move_uploaded_file($sourcePath, $targetPath);
    }

    $ratio = $height / $width;
    $newWidth = $maxWidth;
    $newHeight = $maxWidth * $ratio;

    switch ($type) {
        case IMAGETYPE_JPEG:
            $srcImage = imagecreatefromjpeg($sourcePath);
            break;
        case IMAGETYPE_PNG:
            $srcImage = imagecreatefrompng($sourcePath);
            break;
        case IMAGETYPE_GIF:
            $srcImage = imagecreatefromgif($sourcePath);
            break;
        default:
            return false;
    }

    $dstImage = imagecreatetruecolor($newWidth, $newHeight);

    if ($type == IMAGETYPE_PNG || $type == IMAGETYPE_GIF) {
        imagecolortransparent($dstImage, imagecolorallocatealpha($dstImage, 0, 0, 0, 127));
        imagealphablending($dstImage, false);
        imagesavealpha($dstImage, true);
    }

    imagecopyresampled($dstImage, $srcImage, 0,0,0,0, $newWidth, $newHeight, $width, $height);

    switch ($type) {
        case IMAGETYPE_JPEG:
            imagejpeg($dstImage, $targetPath, 85);
            break;
        case IMAGETYPE_PNG:
            imagepng($dstImage, $targetPath);
            break;
        case IMAGETYPE_GIF:
            imagegif($dstImage, $targetPath);
            break;
    }

    imagedestroy($srcImage);
    imagedestroy($dstImage);

    return true;
}

// Ambil data siswa dan kelas
$sql = "SELECT s.*, k.nama_kelas FROM tb_siswa s 
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
        WHERE s.id_siswa = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) die("Query error: " . $conn->error);
$stmt->bind_param("i", $id_siswa);
$stmt->execute();
$result = $stmt->get_result();
$siswa = $result->fetch_assoc();

if (!$siswa) {
    echo "<div class='alert alert-danger'>Data siswa tidak ditemukan.</div>";
    exit;
}

// --- PERBAIKAN: Cek status KM dari tabel tb_kelas_km, bukan tb_kelas.id_km ---
$stmt_check_km = $conn->prepare("SELECT COUNT(*) as is_km FROM tb_kelas_km WHERE id_siswa = ? AND id_kelas = ?");
$stmt_check_km->bind_param("ii", $id_siswa, $siswa['id_kelas']);
$stmt_check_km->execute();
$is_km = $stmt_check_km->get_result()->fetch_assoc()['is_km'];
$stmt_check_km->close();

if ($is_km == 0) {
    echo "<div class='alert alert-danger'>Anda bukan ketua murid (KM) di kelas ini.</div>";
    exit;
}

$id_kelas = $siswa['id_kelas'];
$siswaKelas = $conn->query("SELECT * FROM tb_siswa WHERE id_kelas = '$id_kelas' ORDER BY nama_siswa ASC");

// --- PERUBAHAN: Ambil data ruangan dari database ---
$ruanganList = $conn->query("SELECT * FROM tb_ruangan ORDER BY LENGTH(nama_ruangan), nama_ruangan ASC");

// Ambil data absensi hari ini
$absensiHariIni = [];
$resAbsen = $conn->query("SELECT * FROM absensi WHERE tanggal = '$tanggal'");
while ($row = $resAbsen->fetch_assoc()) {
    $absensiHariIni[$row['id_siswa']] = $row['status'];
}

// Persiapkan folder upload
$uploadDir = __DIR__ . "/../uploads/fotokelas/";
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

$errorUpload = '';
$successMsg = $_SESSION['success_msg'] ?? '';
unset($_SESSION['success_msg']); // Hapus pesan setelah dibaca agar tidak muncul lagi


// Proses form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['absen'])) {
    // Validasi foto wajib
    if (empty($_FILES['foto_kondisi']['tmp_name'])) {
        $errorUpload = "Foto kondisi kelas wajib diupload sebelum menyimpan absensi.";
    }
    
    // Validasi form tugas guru wajib diisi jika status tugas bukan 'Tidak Ada'
    $status_tugas_form = $_POST['status_tugas'] ?? 'Tidak Ada';
    if ($status_tugas_form !== 'Tidak Ada' && (empty($_POST['id_guru']) || empty($_POST['id_mapel']) || empty($_POST['ruangan']))) {
        $errorUpload = "Informasi Tugas Guru (Guru, Mapel, dan Ruangan) wajib diisi jika status tugas bukan 'Tidak Ada'.";
    }
    
    $maxFileSize = 5 * 1024 * 1024;
    $fotoKondisiName = null;
    
    // Handle file upload
    if (!empty($_FILES['foto_kondisi']['tmp_name'])) {
        if ($_FILES['foto_kondisi']['size'] > $maxFileSize) {
            $errorUpload = "Ukuran file foto kondisi terlalu besar. Maksimal 5MB.";
        } else {
            $tmpFile = $_FILES['foto_kondisi']['tmp_name'];
            $ext = pathinfo($_FILES['foto_kondisi']['name'], PATHINFO_EXTENSION);
            $deskripsi = 'smkn1ckp';
            $newName = $id_kelas . '_' . date('Y-m-d_H-i-s') . '_' . $deskripsi . '.' . strtolower($ext);
            $targetPath = $uploadDir . $newName;
            
            $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
            $type = exif_imagetype($_FILES['foto_kondisi']['tmp_name']);
            if (!in_array($type, $allowedTypes)) {
                $errorUpload = "Tipe file tidak valid. Harus JPG, PNG, atau GIF.";
            }
            
            if (empty($errorUpload)) {
                // resizeImage already handles moving the file if it's small enough.
                if (resizeImage($tmpFile, $targetPath)) {
                    $fotoKondisiName = $newName;
                } else {
                    $errorUpload = "Gagal memproses atau menyimpan foto kondisi kelas.";
                }
            }
        }
    }
    
    if (empty($errorUpload)) {
        $savedCount = isset($_POST['status']) ? count($_POST['status']) : 0;
        $timestamp = date('d M Y H:i:s');
        
        // Mulai transaksi database
        $conn->begin_transaction();
        try {
            // Simpan absensi untuk semua siswa
            if (isset($_POST['status']) && is_array($_POST['status'])) {
                foreach ($_POST['status'] as $studentId => $status) {
                    // Hanya KM yang menyimpan foto kondisi kelas
                    $currentFotoKondisi = ($studentId == $id_siswa) ? $fotoKondisiName : NULL;
                    
                    $stmt = $conn->prepare("INSERT INTO absensi (id_siswa, tanggal, status, foto_kondisi)
                                         VALUES (?, ?, ?, ?)
                                         ON DUPLICATE KEY UPDATE status = VALUES(status), foto_kondisi = VALUES(foto_kondisi)");
                    if ($stmt === false) {
                        throw new Exception('Error preparing statement for absensi: ' . htmlspecialchars($conn->error));
                    }
                    $stmt->bind_param("isss", $studentId, $tanggal, $status, $currentFotoKondisi);
                    $stmt->execute();
                    $stmt->close();
                }
            }
            
            // Simpan tugas guru (hanya satu record per kelas)
            $id_guru = $_POST['id_guru'] ?? null;
            $id_mapel = $_POST['id_mapel'] ?? null;
            $ruangan = $_POST['ruangan'] ?? '';
            $status_tugas = $_POST['status_tugas'] ?? 'Tidak Ada';
            $keterangan = $_POST['keterangan'] ?? '';
            
            // Hanya simpan tugas guru jika statusnya bukan 'Tidak Ada' dan data lengkap
            if ($status_tugas !== 'Tidak Ada' && !empty($id_guru) && !empty($id_mapel) && !empty($ruangan)) {
                $stmt_guru = $conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ?");
                if ($stmt_guru === false) {
                    throw new Exception('Error preparing statement for guru: ' . htmlspecialchars($conn->error));
                }
                $stmt_guru->bind_param("i", $id_guru);
                $stmt_guru->execute();
                $nama_guru = $stmt_guru->get_result()->fetch_assoc()['nama_guru'] ?? '';
                $stmt_guru->close();
                
                $stmt_mapel = $conn->prepare("SELECT nama_mapel FROM mapel WHERE id_mapel = ?");
                if ($stmt_mapel === false) {
                    throw new Exception('Error preparing statement for mapel: ' . htmlspecialchars($conn->error));
                }
                $stmt_mapel->bind_param("i", $id_mapel);
                $stmt_mapel->execute();
                $nama_mapel = $stmt_mapel->get_result()->fetch_assoc()['nama_mapel'] ?? '';
                $stmt_mapel->close();
                
                // Insert tugas guru hanya satu kali untuk kelas ini
                $stmt_tugas = $conn->prepare("INSERT INTO tugas_guru
                    (id_siswa, tanggal, id_guru, id_mapel, id_kelas, nama_guru, nama_mapel, ruangan, status_tugas, keterangan)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if ($stmt_tugas === false) {
                    throw new Exception('Error preparing statement for tugas_guru: ' . htmlspecialchars($conn->error));
                }
                // Menggunakan id_siswa KM untuk record tugas guru, dan id_kelas KM
                $stmt_tugas->bind_param("isiiisssss", $id_siswa, $tanggal, $id_guru, $id_mapel, $id_kelas, $nama_guru, $nama_mapel, $ruangan, $status_tugas, $keterangan);
                $stmt_tugas->execute();
                $stmt_tugas->close();
            }
            
            $conn->commit();
            $_SESSION['success_msg'] = "✅ Absensi {$savedCount} siswa & tugas guru berhasil disimpan pada {$timestamp}.";
            header("Location: siswa.php");
            exit;
        } catch (Exception $e) {
            $conn->rollback();
            $errorUpload = "Gagal menyimpan data: " . $e->getMessage();
        }
    }
}

// Ambil riwayat tugas hari ini
$resTugas = $conn->query("SELECT tg.*, g.nama_guru, m.nama_mapel 
                          FROM tugas_guru tg
                          LEFT JOIN guru g ON tg.id_guru = g.id_guru
                          LEFT JOIN mapel m ON tg.id_mapel = m.id_mapel
                          WHERE tg.tanggal = '$tanggal' AND tg.id_kelas = '$id_kelas'
                          ORDER BY tg.id_tugas DESC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Dashboard Ketua Kelas</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
body { background: #f6f8fb; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }
.container { max-width: 980px; }
.header { background: linear-gradient(135deg, #0d6efd, #0b5ed7); color: white; border-radius: 12px; padding: 16px; margin-bottom: 20px; }
.card-custom { border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); margin-bottom: 20px; border: none; }
.student-card { background: white; border-radius: 10px; padding: 16px; margin-bottom: 12px; box-shadow: 0 2px 6px rgba(0,0,0,0.05); }
.student-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
.student-name { font-weight: 600; font-size: 1rem; color: #333; }
.student-number { color: #6c757d; font-size: 0.85rem; }
.status-container { display: flex; flex-wrap: wrap; gap: 8px; }
.status-option { flex: 1; min-width: 80px; }
.status-btn { width: 100%; padding: 10px; text-align: center; border-radius: 8px; cursor: pointer; transition: all 0.2s; border: 2px solid transparent; background-color: #f8f9fa; display: flex; flex-direction: column; align-items: center; justify-content: center; }
.status-btn i { font-size: 1.2rem; margin-bottom: 5px; }
.status-btn.hadir { color: #28a745; border-color: #c8e6c9; }
.status-btn.izin { color: #17a2b8; border-color: #b3e5fc; }
.status-btn.sakit { color: #ffc107; border-color: #ffecb3; }
.status-btn.alfa { color: #dc3545; border-color: #ffcdd2; }
.status-btn.pkl { color: #6f42c1; border-color: #e2d9f3; }
.status-btn.hadir.active, .status-btn.hadir:hover { background-color: #28a745; color: white; box-shadow: 0 2px 8px rgba(40, 167, 69, 0.3); }
.status-btn.izin.active, .status-btn.izin:hover { background-color: #17a2b8; color: white; box-shadow: 0 2px 8px rgba(23, 162, 184, 0.3); }
.status-btn.sakit.active, .status-btn.sakit:hover { background-color: #ffc107; color: #212529; box-shadow: 0 2px 8px rgba(255, 193, 7, 0.3); }
.status-btn.alfa.active, .status-btn.alfa:hover { background-color: #dc3545; color: white; box-shadow: 0 2px 8px rgba(220, 53, 69, 0.3); }
.status-btn.pkl.active, .status-btn.pkl:hover { background-color: #6f42c1; color: white; box-shadow: 0 2px 8px rgba(111, 66, 193, 0.3); }
.img-preview { max-width: 200px; max-height: 200px; border-radius: 12px; margin-top: 10px; border: 1px solid #dee2e6; }
.btn-save { padding: 12px 24px; font-weight: 600; border-radius: 10px; font-size: 1.05rem; }

/* Tombol kamera modern */
.upload-camera-btn {
    position: relative;
    display: inline-block;
    width: 120px;
    height: 120px;
    border-radius: 50%;
    background: #0d6efd;
    color: white;
    text-align: center;
    cursor: pointer;
    transition: transform 0.2s;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    font-size: 1rem;
    margin: 0 auto;
}
.upload-camera-btn i {
    font-size: 2.5rem;
    margin-bottom: 6px;
}
.upload-camera-btn:hover { transform: scale(1.1); }
#foto_kondisi { display: none; }

.alert-top-banner {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    z-index: 1056; /* Higher than bootstrap navbar z-index (1030) */
    margin: 0;
    border-radius: 0;
    text-align: center;
    border: none;
    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
    font-weight: 600;
}

@media (max-width: 768px) {
    .status-option { min-width: 70px; }
    .status-btn { padding: 8px 5px; font-size: 0.85rem; }
    .status-btn i { font-size: 1rem; }
}
</style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3">
  <div class="container-fluid">
    <span class="navbar-brand">Dashboard Ketua Kelas</span>
    <div class="d-flex">
      <span class="text-white me-3"><?= htmlspecialchars($siswa['nama_siswa']) ?> (<?= htmlspecialchars($siswa['nama_kelas']) ?>)</span>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container py-3">
    <div class="header d-flex justify-content-between align-items-center">
        <div>
            <h4 class="mb-0">Dashboard Ketua Kelas</h4>
            <p class="mb-0"><?= htmlspecialchars($siswa['nama_kelas'] ?? '') ?> - <?= date('d F Y') ?></p>
        </div>
        <div>
            <span class="badge bg-light text-dark">Absensi Hari Ini</span>
        </div>
    </div>

    <?php if ($errorUpload): ?>
        <div class="alert alert-danger alert-dismissible fade show alert-top-banner" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars($errorUpload) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php elseif ($successMsg): ?>
        <div class="alert alert-success alert-dismissible fade show alert-top-banner" role="alert"><?= htmlspecialchars($successMsg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <!-- Daftar Siswa -->
        <div class="card card-custom mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0">Daftar Siswa</h5>
                <p class="text-muted mb-0">Klik untuk memilih status kehadiran</p>
            </div>
            <div class="card-body">
                <?php 
                $no = 1;
                $siswaKelas->data_seek(0);
                while ($s = $siswaKelas->fetch_assoc()): 
                    $id = $s['id_siswa'];
                    $currentStatus = $absensiHariIni[$id] ?? 'Hadir';
                ?>
                <div class="student-card">
                    <div class="student-header">
                        <span class="student-name"><?= htmlspecialchars($s['nama_siswa']) ?></span>
                        <span class="student-number">#<?= $no++ ?></span>
                    </div>
                    
                    <div class="status-container">
                        <div class="status-option">
                            <label class="status-btn hadir <?= ($currentStatus === 'Hadir') ? 'active' : '' ?>">
                                <input type="radio" name="status[<?= $id ?>]" value="Hadir" style="display:none;" <?= ($currentStatus === 'Hadir') ? 'checked' : '' ?>>
                                <i class="fas fa-check-circle"></i>
                                <span>Hadir</span>
                            </label>
                        </div>

                        <div class="status-option">
                            <label class="status-btn izin <?= ($currentStatus === 'Izin') ? 'active' : '' ?>">
                                <input type="radio" name="status[<?= $id ?>]" value="Izin" style="display:none;" <?= ($currentStatus === 'Izin') ? 'checked' : '' ?>>
                                <i class="fas fa-envelope"></i>
                                <span>Izin</span>
                            </label>
                        </div>

                        <div class="status-option">
                            <label class="status-btn sakit <?= ($currentStatus === 'Sakit') ? 'active' : '' ?>">
                                <input type="radio" name="status[<?= $id ?>]" value="Sakit" style="display:none;" <?= ($currentStatus === 'Sakit') ? 'checked' : '' ?>>
                                <i class="fas fa-procedures"></i>
                                <span>Sakit</span>
                            </label>
                        </div>

                        <div class="status-option">
                            <label class="status-btn alfa <?= ($currentStatus === 'Alfa') ? 'active' : '' ?>">
                                <input type="radio" name="status[<?= $id ?>]" value="Alfa" style="display:none;" <?= ($currentStatus === 'Alfa') ? 'checked' : '' ?>>
                                <i class="fas fa-times-circle"></i>
                                <span>Alfa</span>
                            </label>
                        </div>

                        <div class="status-option">
                            <label class="status-btn pkl <?= ($currentStatus === 'PKL') ? 'active' : '' ?>">
                                <input type="radio" name="status[<?= $id ?>]" value="PKL" style="display:none;" <?= ($currentStatus === 'PKL') ? 'checked' : '' ?>>
                                <i class="fas fa-briefcase"></i>
                                <span>PKL</span>
                            </label>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        </div>

        <!-- Upload Foto Kelas -->
        <div class="card card-custom mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0">Dokumentasi Kelas</h5>
            </div>
            <div class="card-body text-center">
                <label for="foto_kondisi" class="upload-camera-btn">
                    <i class="fas fa-camera"></i>
                    <span>Pilih Foto</span>
                </label>
                <input type="file" id="foto_kondisi" name="foto_kondisi" accept="image/*" required>
                <img id="preview" class="img-preview mt-2" src="" alt="" style="display:none;">
            </div>
        </div>

        <!-- Tugas Guru -->
        <div class="card card-custom mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0">Tugas Guru (jika tidak hadir)</h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="guru" class="form-label">Guru</label>
                        <input type="text" class="form-control" id="guru" placeholder="Cari nama guru..." required>
                        <input type="hidden" name="id_guru" id="id_guru">
                    </div>
                    <div class="col-md-6">
                        <label for="mapel" class="form-label">Mata Pelajaran</label>
                        <input type="text" class="form-control" id="mapel" placeholder="Cari mata pelajaran..." required>
                        <input type="hidden" name="id_mapel" id="id_mapel">
                    </div>
                    <div class="col-md-4">
                        <label for="ruangan" class="form-label">Ruangan</label>
                        <select class="form-select" id="ruangan" name="ruangan" required>
                            <option value="">-- Pilih Ruangan --</option>
                            <?php if ($ruanganList && $ruanganList->num_rows > 0): while($r = $ruanganList->fetch_assoc()): ?>
                                <option value="<?= htmlspecialchars($r['nama_ruangan']) ?>"><?= htmlspecialchars($r['nama_ruangan']) ?></option>
                            <?php endwhile; mysqli_data_seek($ruanganList, 0); endif; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="status_tugas" class="form-label">Status Tugas</label>
                        <select class="form-select" id="status_tugas" name="status_tugas">
                            <option value="Diberikan">Diberikan</option>
                            <option value="Tidak Ada">Tidak Ada</option>
                            <option value="Dibatalkan">Dibatalkan</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="keterangan" class="form-label">Keterangan</label>
                        <input type="text" class="form-control" id="keterangan" name="keterangan" placeholder="Keterangan tambahan">
                    </div>
                </div>
            </div>
        </div>

        <div class="d-grid">
            <button type="submit" name="absen" class="btn btn-primary btn-save">
                <i class="fas fa-save me-2"></i>Simpan Absensi
            </button>
        </div>
    </form>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(document).on('change', 'input[type="radio"][name^="status"]', function() {
    $(this).closest('.status-container').find('.status-btn').removeClass('active');
    $(this).parent().addClass('active');
});

// Preview gambar upload
document.getElementById('foto_kondisi').addEventListener('change', function(e){
    const preview = document.getElementById('preview');
    if (this.files && this.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            preview.src = e.target.result;
            preview.style.display = 'block';
        }
        reader.readAsDataURL(this.files[0]);
    } else {
        preview.src = '';
        preview.style.display = 'none';
    }
});

// Autocomplete guru & mapel
$(function() {
    $("#guru").autocomplete({
        source: "guru_search.php",
        minLength: 1,
        select: function(event, ui) {
            $("#guru").val(ui.item.label);
            $("#id_guru").val(ui.item.value);
            return false;
        }
    });
    $("#mapel").autocomplete({
        source: "mapel_search.php",
        minLength: 1,
        select: function(event, ui) {
            $("#mapel").val(ui.item.label);
            $("#id_mapel").val(ui.item.value);
            return false;
        }
    });
});
</script>
</body>
</html>

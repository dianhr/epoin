<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';

// Izinkan akses untuk user dengan level 'km' atau siswa yang login sebagai KM di kelasnya
$is_authorized = false;
// Cek jika user adalah level 'km' (untuk kompatibilitas lama)
if (isset($_SESSION['level']) && $_SESSION['level'] == 'km') {
    $is_authorized = true;
}
// Cek jika user adalah siswa yang login dan merupakan KM
elseif (isset($_SESSION['login_siswa']) && isset($_SESSION['siswa_id'])) {
    $id_siswa = $_SESSION['siswa_id'];
    $stmt_km = $conn->prepare("SELECT id FROM tb_kelas_km WHERE id_siswa = ?");
    $stmt_km->bind_param("i", $id_siswa);
    $stmt_km->execute();
    if ($stmt_km->get_result()->num_rows > 0) {
        $is_authorized = true;
    }
    $stmt_km->close();
}

if (!$is_authorized) {
    // Jika tidak diizinkan, arahkan ke halaman yang sesuai
    if (isset($_SESSION['login_siswa'])) {
        header("Location: ../pages/osis/dashboard.php");
    } else {
        header("Location: ../login.php");
    }
    exit;
}

// Mendukung dua jenis session: level 'km' (lama) dan siswa login (baru)
$id_siswa = isset($_SESSION['id_siswa']) ? $_SESSION['id_siswa'] : (isset($_SESSION['siswa_id']) ? $_SESSION['siswa_id'] : 0);
$tanggal = date('Y-m-d');

// Fungsi resize & kompresi gambar (mendukung batas lebar & tinggi, orientasi EXIF HP, JPG/PNG/GIF/WebP)
function resizeImage($sourcePath, $targetPath, $maxDim = 1024) {
    $info = @getimagesize($sourcePath);
    if (!$info) return false;
    list($width, $height, $type) = $info;

    switch ($type) {
        case IMAGETYPE_JPEG:
            $srcImage = @imagecreatefromjpeg($sourcePath);
            break;
        case IMAGETYPE_PNG:
            $srcImage = @imagecreatefrompng($sourcePath);
            break;
        case IMAGETYPE_GIF:
            $srcImage = @imagecreatefromgif($sourcePath);
            break;
        case IMAGETYPE_WEBP:
            $srcImage = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : false;
            break;
        default:
            return false;
    }

    if (!$srcImage) {
        return false;
    }

    // Perbaiki orientasi EXIF kamera HP untuk JPEG agar foto portrait tidak miring
    if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($sourcePath);
        $orient = isset($exif['Orientation']) ? (int)$exif['Orientation'] : 1;
        if ($orient === 3) {
            $srcImage = imagerotate($srcImage, 180, 0);
        } elseif ($orient === 6) {
            $srcImage = imagerotate($srcImage, -90, 0);
        } elseif ($orient === 8) {
            $srcImage = imagerotate($srcImage, 90, 0);
        }
        $width = imagesx($srcImage);
        $height = imagesy($srcImage);
    }

    $scale = min(1.0, $maxDim / max(1, $width), $maxDim / max(1, $height));
    $newWidth = max(1, (int)round($width * $scale));
    $newHeight = max(1, (int)round($height * $scale));

    $dstImage = imagecreatetruecolor($newWidth, $newHeight);

    if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_GIF || $type === IMAGETYPE_WEBP) {
        imagealphablending($dstImage, false);
        imagesavealpha($dstImage, true);
        $transparent = imagecolorallocatealpha($dstImage, 255, 255, 255, 127);
        imagefilledrectangle($dstImage, 0, 0, $newWidth, $newHeight, $transparent);
    } else {
        $white = imagecolorallocate($dstImage, 255, 255, 255);
        imagefill($dstImage, 0, 0, $white);
    }

    imagecopyresampled($dstImage, $srcImage, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

    $saved = false;
    switch ($type) {
        case IMAGETYPE_JPEG:
            $saved = @imagejpeg($dstImage, $targetPath, 80);
            break;
        case IMAGETYPE_PNG:
            $saved = @imagepng($dstImage, $targetPath, 9);
            break;
        case IMAGETYPE_GIF:
            $saved = @imagegif($dstImage, $targetPath);
            break;
        case IMAGETYPE_WEBP:
            $saved = function_exists('imagewebp') ? @imagewebp($dstImage, $targetPath, 80) : @imagejpeg($dstImage, $targetPath, 80);
            break;
    }

    imagedestroy($srcImage);
    imagedestroy($dstImage);

    return $saved;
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
    
    $maxFileSize = 15 * 1024 * 1024;
    $fotoKondisiName = null;
    
    // Handle file upload
    if (!empty($_FILES['foto_kondisi']['tmp_name'])) {
        if ($_FILES['foto_kondisi']['size'] > $maxFileSize) {
            $errorUpload = "Ukuran file foto kondisi terlalu besar. Maksimal 15MB.";
        } else {
            $tmpFile = $_FILES['foto_kondisi']['tmp_name'];
            $ext = strtolower(pathinfo($_FILES['foto_kondisi']['name'], PATHINFO_EXTENSION));
            $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
            if (defined('IMAGETYPE_WEBP')) {
                $allowedTypes[] = IMAGETYPE_WEBP;
            }
            $type = @exif_imagetype($tmpFile);
            if (!in_array($type, $allowedTypes, true)) {
                $errorUpload = "Tipe file tidak valid. Harus JPG, PNG, GIF, atau WebP.";
            } else {
                $extMap = [
                    IMAGETYPE_JPEG => 'jpg',
                    IMAGETYPE_PNG  => 'png',
                    IMAGETYPE_GIF  => 'gif',
                ];
                if (defined('IMAGETYPE_WEBP')) {
                    $extMap[IMAGETYPE_WEBP] = 'webp';
                }
                $safeExt = $extMap[$type] ?? ($ext ?: 'jpg');
                $deskripsi = 'smkn1ckp';
                $newName = $id_kelas . '_' . date('Y-m-d_H-i-s') . '_' . $deskripsi . '.' . $safeExt;
                $targetPath = $uploadDir . $newName;
            }
            
            if (empty($errorUpload)) {
                if (resizeImage($tmpFile, $targetPath, 1024)) {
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
        $waktu_kirim = date('Y-m-d H:i:s');
        
        // Mulai transaksi database
        $conn->begin_transaction();
        try {
            // Simpan absensi untuk semua siswa
            if (isset($_POST['status']) && is_array($_POST['status'])) {
                $stmt = $conn->prepare("INSERT INTO absensi (id_siswa, tanggal, status, foto_kondisi, waktu_kirim)
                                         VALUES (?, ?, ?, ?, ?)
                                         ON DUPLICATE KEY UPDATE status = VALUES(status), foto_kondisi = VALUES(foto_kondisi), waktu_kirim = VALUES(waktu_kirim)");
                if ($stmt === false) {
                    throw new Exception('Error preparing statement for absensi: ' . htmlspecialchars($conn->error));
                }

                foreach ($_POST['status'] as $studentId => $status) {
                    // Hanya KM yang menyimpan foto kondisi kelas
                    $currentFotoKondisi = ($studentId == $id_siswa) ? $fotoKondisiName : NULL;
                    
                    $stmt->bind_param("issss", $studentId, $tanggal, $status, $currentFotoKondisi, $waktu_kirim);
                    $stmt->execute();
                }
                $stmt->close();
            }
            
            // Simpan tugas guru (hanya satu record per kelas)
            $id_guru = $_POST['id_guru'] ?? null;
            $id_mapel = $_POST['id_mapel'] ?? null;
            $ruangan = $_POST['ruangan'] ?? '';
            $status_tugas = $_POST['status_tugas'] ?? 'Tidak Ada';
            $keterangan = $_POST['keterangan'] ?? '';
            
            // Simpan kehadiran guru untuk setiap pengiriman absensi siswa.
            if (!empty($id_guru) && !empty($id_mapel) && !empty($ruangan)) {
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
            <div class="card-body">
                <!-- Area Upload dengan Icon -->
                <div class="upload-area" style="border: 2px dashed #d1d5db; border-radius: 16px; padding: 40px 20px; text-align: center; background: #f9fafb; transition: all 0.3s ease;">
                    <div class="upload-icon" style="width: 80px; height: 80px; margin: 0 auto 20px; background: #e0e7ff; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M21 19V5c0-1.1-.9-2-2-2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2zM8.5 13.5l2.5 3.01L14.5 12l4.5 6H5l3.5-4.5z" fill="#6366f1"/>
                        </svg>
                    </div>
                    <p style="font-size: 1.1rem; font-weight: 600; color: #374151; margin-bottom: 8px;">Upload Foto Dokumentasi Kelas</p>
                    <p style="font-size: 0.875rem; color: #6b7280; margin-bottom: 20px;">Ambil foto langsung dari kamera atau pilih dari galeri HP</p>
                    
                    <div class="d-grid gap-2 mb-3" style="max-width: 300px; margin: 0 auto;">
                        <label for="foto_kondisi" class="btn btn-primary" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none; border-radius: 12px; padding: 12px 20px; font-weight: 500; cursor: pointer;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="display: inline-block; vertical-align: middle; margin-right: 8px;">
                                <path d="M12 15.2c1.77 0 3.2-1.43 3.2-3.2s-1.43-3.2-3.2-3.2-3.2 1.43-3.2 3.2 1.43 3.2 3.2 3.2zm6.4-6.4h-3.27l-.81-1.62c-.19-.38-.57-.58-.99-.58H9.67c-.42 0-.8.2-.99.58L7.87 8.8H5.6c-.88 0-1.6.72-1.6 1.6v6.4c0 .88.72 1.6 1.6 1.6h12.8c.88 0 1.6-.72 1.6-1.6v-6.4c0-.88-.72-1.6-1.6-1.6z" fill="white"/>
                            </svg>
                            Ambil Foto / Pilih dari Galeri
                        </label>
                        <input type="file" id="foto_kondisi" name="foto_kondisi" accept="image/*" capture="environment" style="display: none;" required>
                    </div>
                    
                    <p style="font-size: 0.8rem; color: #9ca3af;">Foto otomatis diperkecil &amp; dikompresi sebelum dikirim • Format JPG, PNG, GIF, atau WebP</p>
                </div>
                
                <!-- Preview Foto yang Dipilih -->
                <div id="previewContainer" style="margin-top: 30px; display: none;">
                    <div style="background: #f0fdf4; border: 2px solid #86efac; border-radius: 16px; padding: 20px; text-align: center;">
                        <p style="font-weight: 700; color: #166534; margin-bottom: 8px; font-size: 1.1rem;">📸 Preview Foto yang Akan Diupload</p>
                        <p id="previewSizeInfo" style="margin-bottom: 14px; font-size: 0.85rem; color: #047857; font-weight: 600;"></p>
                        <img id="preview" class="img-preview" src="" alt="Preview Foto" style="max-width: 100%; max-height: 450px; border-radius: 12px; margin: 0 auto; display: block; box-shadow: 0 8px 24px rgba(0,0,0,0.2);">
                        <p style="margin-top: 16px; color: #15803d; font-size: 0.9rem;">Foto di atas sudah benar? Jika ya, silakan klik tombol "Simpan Absensi" di bawah.</p>
                    </div>
                </div>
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
                            <option value="Guru Berhalangan Hadir">Guru Berhalangan Hadir</option>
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
            <button type="submit" name="absen" class="btn btn-primary btn-save" onclick="return konfirmasiKirimAbsen()">
                <i class="fas fa-save me-2"></i>Simpan Absensi
            </button>
        </div>
    </form>
    
    <script>
    function konfirmasiKirimAbsen() {
        const previewContainer = document.getElementById('previewContainer');
        const fileInput = document.getElementById('foto_kondisi');
        
        // Cek apakah foto sudah dipilih
        if (!fileInput.files || fileInput.files.length === 0) {
            alert('⚠️ Silakan pilih atau ambil foto dokumentasi kelas terlebih dahulu sebelum mengirim absensi!');
            return false;
        }
        
        // Cek apakah preview sudah muncul (menandakan foto sudah dipilih dengan benar)
        if (previewContainer.style.display === 'none') {
            alert('⚠️ Pastikan Anda sudah memeriksa preview foto sebelum mengirim absensi!');
            return false;
        }
        
        // Konfirmasi terakhir sebelum mengirim
        return confirm('✅ Apakah semua data absensi dan foto yang diupload sudah benar? Absensi akan disimpan dan tidak bisa diubah kembali.');
    }
    </script>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(document).on('change', 'input[type="radio"][name^="status"]', function() {
    $(this).closest('.status-container').find('.status-btn').removeClass('active');
    $(this).parent().addClass('active');
});

// Preview + kompresi/resize otomatis di browser sebelum dikirim (hemat kuota & anti gagal upload HP)
document.getElementById('foto_kondisi').addEventListener('change', function(){
    const inputEl = this;
    const previewContainer = document.getElementById('previewContainer');
    const preview = document.getElementById('preview');
    const sizeInfoEl = document.getElementById('previewSizeInfo');

    if (!inputEl.files || !inputEl.files[0]) {
        preview.src = '';
        preview.style.display = 'none';
        previewContainer.style.display = 'none';
        if (sizeInfoEl) sizeInfoEl.textContent = '';
        return;
    }

    const origFile = inputEl.files[0];
    const fmtSize = (bytes) => bytes >= 1024 * 1024
        ? (bytes / (1024 * 1024)).toFixed(2) + ' MB'
        : Math.max(1, Math.round(bytes / 1024)) + ' KB';

    const showPreview = (dataUrl, infoText) => {
        preview.src = dataUrl;
        preview.style.display = 'block';
        previewContainer.style.display = 'block';
        if (sizeInfoEl) sizeInfoEl.textContent = infoText;
        previewContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    const reader = new FileReader();
    reader.onload = function(ev) {
        const img = new Image();
        img.onload = function() {
            const maxDim = 1024;
            const scale = Math.min(1, maxDim / Math.max(1, img.width), maxDim / Math.max(1, img.height));
            const dstW = Math.max(1, Math.round(img.width * scale));
            const dstH = Math.max(1, Math.round(img.height * scale));

            const canvas = document.createElement('canvas');
            canvas.width = dstW;
            canvas.height = dstH;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, dstW, dstH);
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(img, 0, 0, dstW, dstH);

            if (canvas.toBlob && typeof DataTransfer !== 'undefined') {
                canvas.toBlob(function(blob) {
                    if (blob && blob.size < origFile.size) {
                        const baseName = origFile.name.replace(/\.[^.]+$/, '') || 'foto_kelas';
                        const compressedFile = new File([blob], baseName + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
                        const dt = new DataTransfer();
                        dt.items.add(compressedFile);
                        inputEl.files = dt.files;

                        const previewUrl = URL.createObjectURL(compressedFile);
                        showPreview(previewUrl, `Ukuran dioptimalkan: ${fmtSize(origFile.size)} → ${fmtSize(compressedFile.size)} (${dstW}×${dstH} px)`);
                    } else {
                        showPreview(ev.target.result, `Ukuran foto: ${fmtSize(origFile.size)} (${img.width}×${img.height} px)`);
                    }
                }, 'image/jpeg', 0.80);
            } else {
                showPreview(ev.target.result, `Ukuran foto: ${fmtSize(origFile.size)} (${img.width}×${img.height} px)`);
            }
        };
        img.onerror = function() {
            showPreview(ev.target.result, `Ukuran foto: ${fmtSize(origFile.size)}`);
        };
        img.src = ev.target.result;
    };
    reader.readAsDataURL(origFile);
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
<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';

// Mendukung dua jenis session: level 'km' (lama) dan siswa login (baru)
$id_siswa = isset($_SESSION['id_siswa']) ? (int)$_SESSION['id_siswa'] : (isset($_SESSION['siswa_id']) ? (int)$_SESSION['siswa_id'] : 0);
$hasSession = (isset($_SESSION['level']) && $_SESSION['level'] === 'km')
    || (isset($_SESSION['login_siswa']) && isset($_SESSION['siswa_id']));

if (!$hasSession || $id_siswa <= 0) {
    header("Location: ../login.php");
    exit;
}

$tanggal = date('Y-m-d');

// Fungsi resize & kompresi gambar (mendukung batas lebar & tinggi, orientasi EXIF HP, JPG/PNG/GIF/WebP)
// Jika ekstensi PHP GD tidak aktif (mis. di lokal XAMPP), fallback aman ke move_uploaded_file/copy
function resizeImage($sourcePath, $targetPath, $maxDim = 1024) {
    $fallbackSave = function () use ($sourcePath, $targetPath) {
        if (is_uploaded_file($sourcePath)) {
            return @move_uploaded_file($sourcePath, $targetPath);
        }
        return @copy($sourcePath, $targetPath);
    };

    if (!function_exists('imagecreatetruecolor')) {
        return $fallbackSave();
    }

    $info = @getimagesize($sourcePath);
    if (!$info) return false;
    list($width, $height, $type) = $info;

    switch ($type) {
        case IMAGETYPE_JPEG:
            if (!function_exists('imagecreatefromjpeg')) return $fallbackSave();
            $srcImage = @imagecreatefromjpeg($sourcePath);
            break;
        case IMAGETYPE_PNG:
            if (!function_exists('imagecreatefrompng')) return $fallbackSave();
            $srcImage = @imagecreatefrompng($sourcePath);
            break;
        case IMAGETYPE_GIF:
            if (!function_exists('imagecreatefromgif')) return $fallbackSave();
            $srcImage = @imagecreatefromgif($sourcePath);
            break;
        case IMAGETYPE_WEBP:
            if (!function_exists('imagecreatefromwebp')) return $fallbackSave();
            $srcImage = @imagecreatefromwebp($sourcePath);
            break;
        default:
            return false;
    }

    if (!$srcImage) {
        return $fallbackSave();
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

// Ambil data siswa dan kelas (kolom spesifik saja)
$stmt = $conn->prepare("SELECT s.id_siswa, s.nama_siswa, s.id_kelas, k.nama_kelas
                        FROM tb_siswa s
                        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
                        WHERE s.id_siswa = ? LIMIT 1");
if (!$stmt) die("Query error: " . $conn->error);
$stmt->bind_param("i", $id_siswa);
$stmt->execute();
$siswa = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$siswa) {
    echo "<div class='alert alert-danger'>Data siswa tidak ditemukan.</div>";
    exit;
}

$id_kelas = (int)$siswa['id_kelas'];

// Cek status KM cukup 1 kali dari tabel tb_kelas_km
$stmt_check_km = $conn->prepare("SELECT 1 FROM tb_kelas_km WHERE id_siswa = ? AND id_kelas = ? LIMIT 1");
$stmt_check_km->bind_param("ii", $id_siswa, $id_kelas);
$stmt_check_km->execute();
$is_km = $stmt_check_km->get_result()->num_rows > 0;
$stmt_check_km->close();

if (!$is_km) {
    if (isset($_SESSION['login_siswa'])) {
        header("Location: ../pages/osis/dashboard.php");
        exit;
    }
    echo "<div class='alert alert-danger'>Anda bukan ketua murid (KM) di kelas ini.</div>";
    exit;
}

// Ambil daftar siswa di kelas ini saja (kolom spesifik + prepared statement)
$siswaList = [];
$validStudentIds = [];
$stmtSiswa = $conn->prepare("SELECT id_siswa, nama_siswa FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa ASC");
$stmtSiswa->bind_param("i", $id_kelas);
$stmtSiswa->execute();
$resSiswa = $stmtSiswa->get_result();
while ($row = $resSiswa->fetch_assoc()) {
    $sid = (int)$row['id_siswa'];
    $siswaList[] = ['id_siswa' => $sid, 'nama_siswa' => $row['nama_siswa']];
    $validStudentIds[$sid] = true;
}
$stmtSiswa->close();

// Ambil data absensi hari ini KHUSUS kelas ini (bukan seluruh sekolah!)
$absensiHariIni = [];
$fotoKondisiHariIni = '';
$stmtAbsen = $conn->prepare("SELECT a.id_siswa, a.status, a.foto_kondisi
                             FROM absensi a
                             INNER JOIN tb_siswa s ON a.id_siswa = s.id_siswa
                             WHERE a.tanggal = ? AND s.id_kelas = ?");
$stmtAbsen->bind_param("si", $tanggal, $id_kelas);
$stmtAbsen->execute();
$resAbsen = $stmtAbsen->get_result();
while ($row = $resAbsen->fetch_assoc()) {
    $absensiHariIni[(int)$row['id_siswa']] = $row['status'];
    if (!empty($row['foto_kondisi'])) {
        $fotoKondisiHariIni = (string)$row['foto_kondisi'];
    }
}
$stmtAbsen->close();

// Master data ruangan, guru & mapel dengan file cache ringan 10 menit (0 AJAX saat KM mengetik)
$cacheDir = __DIR__ . '/../uploads/_thumb_cache';
$masterCacheFile = $cacheDir . '/siswa_km_master_cache.json';
$masterCacheTtl = 600; // 10 menit
$ruanganList = [];
$guruList = [];
$mapelList = [];
$masterLoaded = false;

if (is_file($masterCacheFile) && (time() - (int)@filemtime($masterCacheFile)) < $masterCacheTtl) {
    $rawMaster = @file_get_contents($masterCacheFile);
    $decodedMaster = $rawMaster ? @json_decode($rawMaster, true) : null;
    if (is_array($decodedMaster) && isset($decodedMaster['ruangan'], $decodedMaster['guru'], $decodedMaster['mapel'])) {
        $ruanganList = $decodedMaster['ruangan'];
        $guruList = $decodedMaster['guru'];
        $mapelList = $decodedMaster['mapel'];
        $masterLoaded = true;
    }
}

if (!$masterLoaded) {
    $resRuangan = $conn->query("SELECT nama_ruangan FROM tb_ruangan ORDER BY LENGTH(nama_ruangan), nama_ruangan ASC");
    if ($resRuangan) {
        while ($r = $resRuangan->fetch_assoc()) {
            $ruanganList[] = (string)$r['nama_ruangan'];
        }
    }
    $resGuru = $conn->query("SELECT id_guru, nama_guru FROM guru ORDER BY nama_guru ASC");
    if ($resGuru) {
        while ($g = $resGuru->fetch_assoc()) {
            $guruList[] = ['id' => (int)$g['id_guru'], 'nama' => (string)$g['nama_guru']];
        }
    }
    $resMapel = $conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel ASC");
    if ($resMapel) {
        while ($m = $resMapel->fetch_assoc()) {
            $mapelList[] = ['id' => (int)$m['id_mapel'], 'nama' => (string)$m['nama_mapel']];
        }
    }
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    @file_put_contents($masterCacheFile, json_encode([
        'ruangan' => $ruanganList,
        'guru'    => $guruList,
        'mapel'   => $mapelList,
    ], JSON_UNESCAPED_UNICODE), LOCK_EX);
}

// Persiapkan folder upload
$uploadDir = __DIR__ . "/../uploads/fotokelas/";
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0775, true);
}

$errorUpload = '';
$successSummary = $_SESSION['success_summary'] ?? null;
unset($_SESSION['success_summary'], $_SESSION['success_msg']);

// Proses form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['absen'])) {
    $isEditKehadiran = (isset($_POST['mode_edit_kehadiran']) && $_POST['mode_edit_kehadiran'] === '1' && $fotoKondisiHariIni !== '');

    if (!$isEditKehadiran && empty($_FILES['foto_kondisi']['tmp_name'])) {
        $errorUpload = "Foto kondisi kelas wajib diupload sebelum menyimpan absensi.";
    }

    $id_guru = isset($_POST['id_guru']) ? (int)$_POST['id_guru'] : 0;
    $id_mapel = isset($_POST['id_mapel']) ? (int)$_POST['id_mapel'] : 0;
    $ruangan = trim((string)($_POST['ruangan'] ?? ''));
    $status_tugas_form = trim((string)($_POST['status_tugas'] ?? 'Tidak Ada'));
    $keterangan = trim((string)($_POST['keterangan'] ?? ''));

    // Validasi form tugas guru wajib diisi jika bukan mode edit kehadiran dan status tugas bukan 'Tidak Ada'
    if (!$isEditKehadiran && $status_tugas_form !== 'Tidak Ada' && ($id_guru <= 0 || $id_mapel <= 0 || $ruangan === '')) {
        $errorUpload = "Informasi Tugas Guru (pilih Guru dari daftar, Mapel dari daftar, dan Ruangan) wajib diisi jika status tugas bukan 'Tidak Ada'.";
    }

    $maxFileSize = 15 * 1024 * 1024;
    $fotoKondisiName = $isEditKehadiran ? $fotoKondisiHariIni : null;

    if (empty($errorUpload) && !empty($_FILES['foto_kondisi']['tmp_name'])) {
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
                $newName = $id_kelas . '_' . date('Y-m-d_H-i-s') . '_smkn1ckp.' . $safeExt;
                $targetPath = $uploadDir . $newName;

                if (resizeImage($tmpFile, $targetPath, 1024)) {
                    $fotoKondisiName = $newName;
                } else {
                    $errorUpload = "Gagal memproses atau menyimpan foto kondisi kelas.";
                }
            }
        }
    }

    if (empty($errorUpload)) {
        $allowedStatuses = ['Hadir', 'Izin', 'Sakit', 'Alfa', 'PKL'];
        $statusCounts = ['Hadir' => 0, 'Izin' => 0, 'Sakit' => 0, 'Alfa' => 0, 'PKL' => 0];
        $savedCount = 0;
        $nama_guru = '';
        $nama_mapel = '';
        $timestamp = date('d M Y H:i:s');
        $waktu_kirim = date('Y-m-d H:i:s');

        $conn->begin_transaction();
        try {
            if (isset($_POST['status']) && is_array($_POST['status'])) {
                $stmt = $conn->prepare("INSERT INTO absensi (id_siswa, tanggal, status, foto_kondisi, waktu_kirim)
                                         VALUES (?, ?, ?, ?, ?)
                                         ON DUPLICATE KEY UPDATE status = VALUES(status), foto_kondisi = VALUES(foto_kondisi), waktu_kirim = VALUES(waktu_kirim)");
                if ($stmt === false) {
                    throw new Exception('Error preparing statement for absensi: ' . htmlspecialchars($conn->error));
                }

                foreach ($_POST['status'] as $studentIdRaw => $statusVal) {
                    $studentId = (int)$studentIdRaw;
                    if (!isset($validStudentIds[$studentId])) continue;
                    $statusClean = in_array($statusVal, $allowedStatuses, true) ? $statusVal : 'Hadir';
                    $currentFotoKondisi = ($studentId === $id_siswa) ? $fotoKondisiName : null;

                    $stmt->bind_param("issss", $studentId, $tanggal, $statusClean, $currentFotoKondisi, $waktu_kirim);
                    $stmt->execute();
                    $statusCounts[$statusClean]++;
                    $savedCount++;
                }
                $stmt->close();
            }

            if ($id_guru > 0 && $id_mapel > 0 && $ruangan !== '') {
                $nama_guru = '';
                foreach ($guruList as $gItem) {
                    if ($gItem['id'] === $id_guru) { $nama_guru = $gItem['nama']; break; }
                }
                if ($nama_guru === '') {
                    $stmt_guru = $conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1");
                    $stmt_guru->bind_param("i", $id_guru);
                    $stmt_guru->execute();
                    $nama_guru = $stmt_guru->get_result()->fetch_assoc()['nama_guru'] ?? '';
                    $stmt_guru->close();
                }

                $nama_mapel = '';
                foreach ($mapelList as $mItem) {
                    if ($mItem['id'] === $id_mapel) { $nama_mapel = $mItem['nama']; break; }
                }
                if ($nama_mapel === '') {
                    $stmt_mapel = $conn->prepare("SELECT nama_mapel FROM mapel WHERE id_mapel = ? LIMIT 1");
                    $stmt_mapel->bind_param("i", $id_mapel);
                    $stmt_mapel->execute();
                    $nama_mapel = $stmt_mapel->get_result()->fetch_assoc()['nama_mapel'] ?? '';
                    $stmt_mapel->close();
                }

                $stmt_tugas = $conn->prepare("INSERT INTO tugas_guru
                    (id_siswa, tanggal, id_guru, id_mapel, id_kelas, nama_guru, nama_mapel, ruangan, status_tugas, keterangan)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if ($stmt_tugas === false) {
                    throw new Exception('Error preparing statement for tugas_guru: ' . htmlspecialchars($conn->error));
                }
                $stmt_tugas->bind_param("isiiisssss", $id_siswa, $tanggal, $id_guru, $id_mapel, $id_kelas, $nama_guru, $nama_mapel, $ruangan, $status_tugas_form, $keterangan);
                $stmt_tugas->execute();
                $stmt_tugas->close();
            }

            $conn->commit();

            // Bersihkan cache beranda index.php agar foto kondisi kelas baru langsung tampil
            @unlink($cacheDir . '/index_public_cache.json');

            $_SESSION['success_summary'] = [
                'kelas'        => $siswa['nama_kelas'] ?? '',
                'waktu'        => $timestamp,
                'total'        => $savedCount,
                'counts'       => $statusCounts,
                'guru'         => $nama_guru,
                'mapel'        => $nama_mapel,
                'ruangan'      => $ruangan,
                'status_tugas' => $status_tugas_form,
            ];
            header("Location: siswa.php");
            exit;
        } catch (Exception $e) {
            $conn->rollback();
            $errorUpload = "Gagal menyimpan data: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Dashboard Ketua Kelas</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
<link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"></noscript>
<style>
body { background: #f6f8fb; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }
.container { max-width: 980px; }
.header { background: linear-gradient(135deg, #0d6efd, #0b5ed7); color: white; border-radius: 12px; padding: 16px; margin-bottom: 16px; }
.card-custom { border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); margin-bottom: 20px; border: none; }
.sticky-rekap {
    position: sticky;
    top: 8px;
    z-index: 1020;
    background: rgba(255,255,255,0.96);
    backdrop-filter: blur(6px);
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 10px 14px;
    margin-bottom: 16px;
    box-shadow: 0 4px 14px rgba(15,23,42,0.07);
}
.rekap-pill { font-size: 0.78rem; font-weight: 700; padding: 4px 10px; border-radius: 999px; display: inline-flex; align-items: center; gap: 5px; }
.student-card { background: white; border-radius: 10px; padding: 14px 16px; margin-bottom: 10px; box-shadow: 0 2px 6px rgba(0,0,0,0.05); border: 1px solid #f1f5f9; }
.student-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
.student-name { font-weight: 600; font-size: 0.98rem; color: #1e293b; }
.student-number { color: #6c757d; font-size: 0.82rem; font-weight: 600; }
.status-container { display: flex; flex-wrap: wrap; gap: 8px; }
.status-option { flex: 1; min-width: 80px; }
.status-btn { width: 100%; padding: 9px 6px; text-align: center; border-radius: 8px; cursor: pointer; transition: background-color 0.15s, color 0.15s, box-shadow 0.15s; border: 2px solid transparent; background-color: #f8f9fa; display: flex; flex-direction: column; align-items: center; justify-content: center; user-select: none; }
.status-btn i { font-size: 1.15rem; margin-bottom: 4px; }
.status-btn.hadir { color: #28a745; border-color: #c8e6c9; }
.status-btn.izin { color: #17a2b8; border-color: #b3e5fc; }
.status-btn.sakit { color: #d39e00; border-color: #ffecb3; }
.status-btn.alfa { color: #dc3545; border-color: #ffcdd2; }
.status-btn.pkl { color: #6f42c1; border-color: #e2d9f3; }
.status-btn.hadir.active, .status-btn.hadir:hover { background-color: #28a745; color: white; box-shadow: 0 2px 8px rgba(40, 167, 69, 0.28); }
.status-btn.izin.active, .status-btn.izin:hover { background-color: #17a2b8; color: white; box-shadow: 0 2px 8px rgba(23, 162, 184, 0.28); }
.status-btn.sakit.active, .status-btn.sakit:hover { background-color: #ffc107; color: #212529; box-shadow: 0 2px 8px rgba(255, 193, 7, 0.28); }
.status-btn.alfa.active, .status-btn.alfa:hover { background-color: #dc3545; color: white; box-shadow: 0 2px 8px rgba(220, 53, 69, 0.28); }
.status-btn.pkl.active, .status-btn.pkl:hover { background-color: #6f42c1; color: white; box-shadow: 0 2px 8px rgba(111, 66, 193, 0.28); }
.img-preview { max-width: 100%; max-height: 450px; border-radius: 12px; border: 1px solid #dee2e6; }
.btn-save { padding: 12px 24px; font-weight: 600; border-radius: 10px; font-size: 1.05rem; }
#foto_kondisi { display: none; }

/* Lightweight Vanilla Autocomplete Dropdown */
.ac-wrap { position: relative; }
.ac-list {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    z-index: 1040;
    background: #fff;
    border: 1px solid #cbd5e1;
    border-top: none;
    border-radius: 0 0 10px 10px;
    max-height: 220px;
    overflow-y: auto;
    box-shadow: 0 10px 24px rgba(15,23,42,0.12);
    display: none;
}
.ac-item {
    padding: 9px 12px;
    font-size: 0.9rem;
    cursor: pointer;
    border-bottom: 1px solid #f1f5f9;
}
.ac-item:last-child { border-bottom: none; }
.ac-item:hover, .ac-item.ac-active { background: #eff6ff; color: #0d6efd; font-weight: 600; }

.alert-top-banner {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    z-index: 1056;
    margin: 0;
    border-radius: 0;
    text-align: center;
    border: none;
    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
    font-weight: 600;
}

.km-success-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1080;
    background: rgba(15, 23, 42, 0.65);
    backdrop-filter: blur(4px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 12px;
}
.km-success-modal {
    width: 100%;
    max-width: 350px;
    max-height: 86vh;
    max-height: 86dvh;
    background: #fff;
    border-radius: 18px;
    box-shadow: 0 20px 50px rgba(15, 23, 42, 0.35);
    overflow: hidden;
    display: flex;
    flex-direction: column;
    animation: kmModalPop 0.2s ease-out;
}
.km-modal-head {
    background: linear-gradient(135deg, #16a34a, #059669);
    color: #fff;
    padding: 14px 16px 12px;
    text-align: center;
    flex-shrink: 0;
}
.km-modal-body {
    padding: 14px 16px;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    flex: 1 1 auto;
}
.km-modal-footer {
    padding: 10px 16px 14px;
    border-top: 1px solid #f1f5f9;
    background: #fff;
    flex-shrink: 0;
}
@keyframes kmModalPop {
    from { opacity: 0; transform: scale(0.94) translateY(8px); }
    to { opacity: 1; transform: scale(1) translateY(0); }
}
.km-stat-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 6px;
}
.km-stat-box {
    border-radius: 10px;
    padding: 7px 4px;
    text-align: center;
    border: 1px solid transparent;
}
.km-stat-val {
    font-size: 1.1rem;
    font-weight: 800;
    line-height: 1.1;
}
.km-stat-lbl {
    font-size: 0.7rem;
    font-weight: 700;
    margin-top: 2px;
}

@media (max-width: 768px) {
    .status-option { min-width: 60px; }
    .status-btn { padding: 8px 4px; font-size: 0.82rem; }
    .status-btn i { font-size: 1rem; }
}
</style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3">
  <div class="container-fluid">
    <span class="navbar-brand">Dashboard Ketua Kelas</span>
    <div class="d-flex align-items-center">
      <span class="text-white me-3 small"><?= htmlspecialchars($siswa['nama_siswa']) ?> (<?= htmlspecialchars($siswa['nama_kelas']) ?>)</span>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container py-2 pb-5">
    <div class="header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4 class="mb-0">Dashboard Ketua Kelas</h4>
            <p class="mb-0 small opacity-90"><?= htmlspecialchars($siswa['nama_kelas'] ?? '') ?> &bull; <?= date('d F Y') ?> &bull; <?= count($siswaList) ?> Siswa</p>
        </div>
        <div>
            <span class="badge bg-light text-dark px-3 py-2">Absensi Hari Ini</span>
        </div>
    </div>

    <?php if ($errorUpload): ?>
        <div class="alert alert-danger alert-dismissible fade show alert-top-banner" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars($errorUpload) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (is_array($successSummary)):
        $c = $successSummary['counts'] ?? [];
        $nHadir = (int)($c['Hadir'] ?? 0);
        $nIzin  = (int)($c['Izin'] ?? 0);
        $nSakit = (int)($c['Sakit'] ?? 0);
        $nAlfa  = (int)($c['Alfa'] ?? 0);
        $nPKL   = (int)($c['PKL'] ?? 0);
        $nTotal = (int)($successSummary['total'] ?? ($nHadir + $nIzin + $nSakit + $nAlfa + $nPKL));
    ?>
    <div id="modalSuksesAbsen" class="km-success-backdrop" role="dialog" aria-modal="true" aria-labelledby="modalSuksesTitle">
        <div class="km-success-modal">
            <div class="km-modal-head">
                <div style="width: 40px; height: 40px; border-radius: 50%; background: rgba(255,255,255,0.22); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 6px;">
                    <i class="fas fa-check" style="font-size: 1.2rem;"></i>
                </div>
                <h6 id="modalSuksesTitle" class="mb-0 fw-bold" style="font-size: 1rem;">Absensi Berhasil Disimpan!</h6>
                <div style="font-size: 0.74rem; opacity: 0.92; margin-top: 2px;">
                    <?= htmlspecialchars($successSummary['kelas'] ?? '') ?> &bull; <?= htmlspecialchars($successSummary['waktu'] ?? '') ?>
                </div>
            </div>
            <div class="km-modal-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-bold text-dark text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.03em;">Resume Kehadiran</span>
                    <span class="badge bg-dark rounded-pill" style="font-size: 0.7rem;">Total <?= $nTotal ?> Siswa</span>
                </div>
                <div class="km-stat-grid mb-2">
                    <div class="km-stat-box" style="background:#f0fdf4; border-color:#bbf7d0; color:#15803d;">
                        <div class="km-stat-val"><?= $nHadir ?></div>
                        <div class="km-stat-lbl">Hadir</div>
                    </div>
                    <div class="km-stat-box" style="background:#fffbeb; border-color:#fde68a; color:#b45309;">
                        <div class="km-stat-val"><?= $nSakit ?></div>
                        <div class="km-stat-lbl">Sakit</div>
                    </div>
                    <div class="km-stat-box" style="background:#ecfeff; border-color:#a5f3fc; color:#0e7490;">
                        <div class="km-stat-val"><?= $nIzin ?></div>
                        <div class="km-stat-lbl">Izin</div>
                    </div>
                    <div class="km-stat-box" style="background:#fef2f2; border-color:#fecaca; color:#b91c1c;">
                        <div class="km-stat-val"><?= $nAlfa ?></div>
                        <div class="km-stat-lbl">Alfa</div>
                    </div>
                    <div class="km-stat-box" style="background:#faf5ff; border-color:#e9d5ff; color:#7e22ce;">
                        <div class="km-stat-val"><?= $nPKL ?></div>
                        <div class="km-stat-lbl">PKL</div>
                    </div>
                    <div class="km-stat-box" style="background:#f8fafc; border-color:#e2e8f0; color:#334155;">
                        <div class="km-stat-val"><?= $nTotal ?></div>
                        <div class="km-stat-lbl">Total</div>
                    </div>
                </div>

                <?php if (!empty($successSummary['guru']) || !empty($successSummary['mapel'])): ?>
                <div class="rounded-3 mb-2" style="background:#f8fafc; border:1px solid #e2e8f0; padding: 8px 10px; font-size: 0.78rem; line-height: 1.4;">
                    <div class="fw-bold text-secondary mb-1" style="font-size:0.68rem;">INFO PEMBELAJARAN / TUGAS</div>
                    <?php if (!empty($successSummary['guru'])): ?>
                        <div><strong>Guru:</strong> <?= htmlspecialchars($successSummary['guru']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($successSummary['mapel'])): ?>
                        <div><strong>Mapel:</strong> <?= htmlspecialchars($successSummary['mapel']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($successSummary['ruangan'])): ?>
                        <div><strong>Ruangan:</strong> <?= htmlspecialchars($successSummary['ruangan']) ?> &bull; <strong>Status:</strong> <?= htmlspecialchars($successSummary['status_tugas'] ?? '-') ?></div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <?php
                require_once __DIR__ . '/../includes/pantun_smk_helper.php';
                $pantunObj = pantun_smk_pick_today($conn);
                $pantunTerpilih = (string)($pantunObj['isi_pantun'] ?? '');
                $pantunTema = trim((string)($pantunObj['tema'] ?? 'Semangat SMK'));
                ?>
                <div class="rounded-3 d-flex align-items-center gap-2" style="background: #fffbeb; border: 1px dashed #f59e0b; padding: 8px 10px; color: #78350f; font-size: 0.78rem;">
                    <img src="../api/media_thumb.php?f=assets/lucu.png&w=128"
                         alt="Ikon Pantun Lucu"
                         width="46"
                         height="46"
                         loading="lazy"
                         decoding="async"
                         style="width: 46px; height: 46px; object-fit: contain; flex-shrink: 0; border-radius: 8px;"
                         onerror="this.onerror=null;this.src='../assets/lucu.png';">
                    <div class="flex-grow-1 min-w-0">
                        <div class="fw-bold mb-1 d-flex align-items-center justify-content-between gap-1 flex-wrap" style="font-size: 0.68rem; color: #b45309; letter-spacing: 0.02em;">
                            <span>PANTUN ANAK SMK</span>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill" style="font-size:0.62rem;"><?= htmlspecialchars($pantunTema) ?></span>
                        </div>
                        <div style="white-space: pre-line; line-height: 1.38; font-style: italic;"><?= htmlspecialchars($pantunTerpilih) ?></div>
                    </div>
                </div>
            </div>
            <div class="km-modal-footer">
                <div class="d-grid gap-2" style="grid-template-columns: 1fr 1fr;">
                    <button type="button" class="btn btn-outline-primary fw-bold rounded-3" style="font-size: 0.9rem; padding: 9px;" onclick="window.masukModeEditKehadiran()">
                        <i class="fas fa-pen me-1"></i>Edit
                    </button>
                    <button type="button" class="btn btn-success fw-bold rounded-3" style="font-size: 0.9rem; padding: 9px;" onclick="document.getElementById('modalSuksesAbsen').remove();">
                        OK
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Sticky Rekap Cepat Real-Time -->
    <div class="sticky-rekap d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex flex-wrap gap-1.5">
            <span class="rekap-pill bg-success-subtle text-success">Hadir: <span id="cntHadir">0</span></span>
            <span class="rekap-pill bg-info-subtle text-info-emphasis">Izin: <span id="cntIzin">0</span></span>
            <span class="rekap-pill bg-warning-subtle text-warning-emphasis">Sakit: <span id="cntSakit">0</span></span>
            <span class="rekap-pill bg-danger-subtle text-danger">Alfa: <span id="cntAlfa">0</span></span>
            <span class="rekap-pill" style="background:#f3e8ff;color:#6b21a8;">PKL: <span id="cntPKL">0</span></span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <input type="search" id="cariSiswa" class="form-control form-control-sm" placeholder="Cari nama siswa..." style="max-width:170px;">
        </div>
    </div>

    <form method="POST" enctype="multipart/form-data" id="formAbsenKM">
        <input type="hidden" name="absen" value="1">
        <input type="hidden" name="mode_edit_kehadiran" id="mode_edit_kehadiran" value="0">
        <div id="editModeBanner" class="alert alert-info border-0 shadow-sm mb-3 small" style="display:none; border-radius:12px;">
            <i class="fas fa-edit me-1"></i><strong>Mode Edit Kehadiran:</strong> Ubah status kehadiran siswa di bawah, lalu klik <strong>Simpan Perubahan Kehadiran</strong>. Foto &amp; info guru sebelumnya tetap tersimpan (tidak perlu foto ulang kecuali ingin mengganti).
        </div>
        <!-- Daftar Siswa -->
        <div class="card card-custom mb-4" id="daftarSiswaCard">
            <div class="card-header bg-white">
                <h5 class="mb-0">Daftar Siswa</h5>
                <p class="text-muted small mb-0">Status default <strong>Hadir</strong> &mdash; klik tombol lain jika ada siswa yang tidak hadir</p>
            </div>
            <div class="card-body" id="daftarSiswaWrap">
                <?php
                $no = 1;
                $statusNormMap = [
                    'hadir' => 'Hadir', 'h' => 'Hadir',
                    'izin'  => 'Izin',  'i' => 'Izin',
                    'sakit' => 'Sakit', 's' => 'Sakit',
                    'alfa'  => 'Alfa',  'alpha' => 'Alfa', 'a' => 'Alfa',
                    'pkl'   => 'PKL',
                ];
                foreach ($siswaList as $s):
                    $id = $s['id_siswa'];
                    $rawSt = strtolower(trim((string)($absensiHariIni[$id] ?? '')));
                    $currentStatus = $statusNormMap[$rawSt] ?? 'Hadir';
                ?>
                <div class="student-card" data-nama="<?= htmlspecialchars(strtolower($s['nama_siswa'])) ?>">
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
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Upload Foto Kelas -->
        <div class="card card-custom mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0">Dokumentasi Kelas</h5>
            </div>
            <div class="card-body">
                <div class="upload-area" style="border: 2px dashed #d1d5db; border-radius: 16px; padding: 34px 20px; text-align: center; background: #f9fafb;">
                    <div class="upload-icon" style="width: 72px; height: 72px; margin: 0 auto 16px; background: #e0e7ff; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                        <svg width="36" height="36" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M21 19V5c0-1.1-.9-2-2-2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2zM8.5 13.5l2.5 3.01L14.5 12l4.5 6H5l3.5-4.5z" fill="#6366f1"/>
                        </svg>
                    </div>
                    <p style="font-size: 1.05rem; font-weight: 600; color: #374151; margin-bottom: 6px;">Foto Dokumentasi Kelas (Wajib Kamera Langsung)</p>
                    <p style="font-size: 0.85rem; color: #6b7280; margin-bottom: 18px;">Ambil foto kondisi kelas secara langsung menggunakan kamera HP</p>

                    <div class="d-grid gap-2 mb-3" style="max-width: 300px; margin: 0 auto;">
                        <label for="foto_kondisi" class="btn btn-primary" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none; border-radius: 12px; padding: 12px 20px; font-weight: 500; cursor: pointer;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="display: inline-block; vertical-align: middle; margin-right: 8px;">
                                <path d="M12 15.2c1.77 0 3.2-1.43 3.2-3.2s-1.43-3.2-3.2-3.2-3.2 1.43-3.2 3.2 1.43 3.2 3.2 3.2zm6.4-6.4h-3.27l-.81-1.62c-.19-.38-.57-.58-.99-.58H9.67c-.42 0-.8.2-.99.58L7.87 8.8H5.6c-.88 0-1.6.72-1.6 1.6v6.4c0 .88.72 1.6 1.6 1.6h12.8c.88 0 1.6-.72 1.6-1.6v-6.4c0-.88-.72-1.6-1.6-1.6z" fill="white"/>
                            </svg>
                            Buka Kamera &amp; Ambil Foto
                        </label>
                        <input type="file" id="foto_kondisi" name="foto_kondisi" accept="image/*" capture="environment" style="display: none;" required>
                    </div>

                    <p style="font-size: 0.78rem; color: #9ca3af; margin-bottom: 0;">Foto otomatis diperkecil &amp; dikompresi sebelum dikirim &bull; Format JPG, PNG, GIF, atau WebP</p>
                </div>

                <!-- Preview Foto yang Dipilih -->
                <div id="previewContainer" style="margin-top: 24px; display: none;">
                    <div style="background: #f0fdf4; border: 2px solid #86efac; border-radius: 16px; padding: 18px; text-align: center;">
                        <p style="font-weight: 700; color: #166534; margin-bottom: 6px; font-size: 1.05rem;">📸 Preview Foto yang Akan Diupload</p>
                        <p id="previewSizeInfo" style="margin-bottom: 12px; font-size: 0.85rem; color: #047857; font-weight: 600;"></p>
                        <img id="preview" class="img-preview" src="" alt="Preview Foto" style="margin: 0 auto; display: block; box-shadow: 0 8px 24px rgba(0,0,0,0.18);">
                        <p style="margin-top: 14px; margin-bottom: 0; color: #15803d; font-size: 0.88rem;">Foto di atas sudah benar? Jika ya, silakan klik tombol "Simpan Absensi" di bawah.</p>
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
                        <div class="ac-wrap">
                            <input type="text" class="form-control" id="guru" placeholder="Ketik &amp; pilih nama guru..." autocomplete="off" required>
                            <div class="ac-list" id="guruAcList"></div>
                        </div>
                        <input type="hidden" name="id_guru" id="id_guru">
                    </div>
                    <div class="col-md-6">
                        <label for="mapel" class="form-label">Mata Pelajaran</label>
                        <div class="ac-wrap">
                            <input type="text" class="form-control" id="mapel" placeholder="Ketik &amp; pilih mata pelajaran..." autocomplete="off" required>
                            <div class="ac-list" id="mapelAcList"></div>
                        </div>
                        <input type="hidden" name="id_mapel" id="id_mapel">
                    </div>
                    <div class="col-md-4">
                        <label for="ruangan" class="form-label">Ruangan</label>
                        <select class="form-select" id="ruangan" name="ruangan" required>
                            <option value="">-- Pilih Ruangan --</option>
                            <?php foreach ($ruanganList as $namaR): ?>
                                <option value="<?= htmlspecialchars($namaR) ?>"><?= htmlspecialchars($namaR) ?></option>
                            <?php endforeach; ?>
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
            <button type="submit" name="absen" value="1" id="btnSimpanAbsen" class="btn btn-primary btn-save">
                <i class="fas fa-save me-2"></i>Simpan Absensi
            </button>
        </div>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
<script>
(function () {
    const GURU_LIST = <?= json_encode($guruList, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const MAPEL_LIST = <?= json_encode($mapelList, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

    const daftarWrap = document.getElementById('daftarSiswaWrap');
    const formEl = document.getElementById('formAbsenKM');
    const btnSimpan = document.getElementById('btnSimpanAbsen');
    let isSubmitting = false;

    // 1. Live Counter Rekap Kehadiran (Hadir / Izin / Sakit / Alfa / PKL)
    function updateRekapCounter() {
        const counts = { Hadir: 0, Izin: 0, Sakit: 0, Alfa: 0, PKL: 0 };
        document.querySelectorAll('input[type="radio"][name^="status"]:checked').forEach(function (r) {
            if (counts[r.value] !== undefined) counts[r.value]++;
        });
        document.getElementById('cntHadir').textContent = counts.Hadir;
        document.getElementById('cntIzin').textContent = counts.Izin;
        document.getElementById('cntSakit').textContent = counts.Sakit;
        document.getElementById('cntAlfa').textContent = counts.Alfa;
        document.getElementById('cntPKL').textContent = counts.PKL;
    }

    if (daftarWrap) {
        daftarWrap.addEventListener('change', function (e) {
            const target = e.target;
            if (target && target.matches('input[type="radio"][name^="status"]')) {
                const container = target.closest('.status-container');
                if (container) {
                    container.querySelectorAll('.status-btn').forEach(function (btn) {
                        btn.classList.remove('active');
                    });
                }
                if (target.parentElement) target.parentElement.classList.add('active');
                updateRekapCounter();
            }
        });
    }

    // Filter cepat nama siswa
    const cariSiswa = document.getElementById('cariSiswa');
    if (cariSiswa) {
        cariSiswa.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('.student-card').forEach(function (card) {
                const nama = card.getAttribute('data-nama') || '';
                card.style.display = (!q || nama.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    // Pastikan setiap siswa punya status aktif (default Hadir) & sinkronkan tampilan tombol
    function syncAllStudentButtons() {
        document.querySelectorAll('.student-card').forEach(function (card) {
            let checked = card.querySelector('input[type="radio"][name^="status"]:checked');
            if (!checked) {
                checked = card.querySelector('input[type="radio"][value="Hadir"]');
                if (checked) checked.checked = true;
            }
            card.querySelectorAll('.status-btn').forEach(function (btn) {
                const inp = btn.querySelector('input[type="radio"]');
                btn.classList.toggle('active', !!(inp && inp.checked));
            });
        });
        updateRekapCounter();
    }

    syncAllStudentButtons();

    // 2. Vanilla JS Local Autocomplete (0 KB jQuery UI, 0 AJAX request saat mengetik)
    function initLocalAutocomplete(inputId, hiddenId, listId, items) {
        const inputEl = document.getElementById(inputId);
        const hiddenEl = document.getElementById(hiddenId);
        const listEl = document.getElementById(listId);
        if (!inputEl || !hiddenEl || !listEl) return;

        let activeIdx = -1;
        let currentMatches = [];

        function closeList() {
            listEl.style.display = 'none';
            listEl.innerHTML = '';
            activeIdx = -1;
        }

        function selectItem(item) {
            inputEl.value = item.nama;
            hiddenEl.value = String(item.id);
            inputEl.classList.remove('is-invalid');
            closeList();
        }

        function renderMatches(q) {
            const kw = q.trim().toLowerCase();
            if (!kw) {
                currentMatches = items.slice(0, 12);
            } else {
                currentMatches = items.filter(function (it) {
                    return it.nama.toLowerCase().indexOf(kw) !== -1;
                }).slice(0, 12);
            }

            if (currentMatches.length === 0) {
                closeList();
                return;
            }

            listEl.innerHTML = '';
            currentMatches.forEach(function (it, idx) {
                const div = document.createElement('div');
                div.className = 'ac-item';
                div.textContent = it.nama;
                div.addEventListener('mousedown', function (ev) {
                    ev.preventDefault();
                    selectItem(it);
                });
                listEl.appendChild(div);
            });
            activeIdx = -1;
            listEl.style.display = 'block';
        }

        inputEl.addEventListener('input', function () {
            hiddenEl.value = '';
            renderMatches(this.value);
        });

        inputEl.addEventListener('focus', function () {
            renderMatches(this.value);
        });

        inputEl.addEventListener('keydown', function (e) {
            if (listEl.style.display !== 'block') return;
            const els = listEl.querySelectorAll('.ac-item');
            if (!els.length) return;
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                activeIdx = (activeIdx + 1) % els.length;
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                activeIdx = (activeIdx - 1 + els.length) % els.length;
            } else if (e.key === 'Enter' && activeIdx >= 0) {
                e.preventDefault();
                selectItem(currentMatches[activeIdx]);
                return;
            } else if (e.key === 'Escape') {
                closeList();
                return;
            } else {
                return;
            }
            els.forEach(function (el, i) { el.classList.toggle('ac-active', i === activeIdx); });
            if (els[activeIdx]) els[activeIdx].scrollIntoView({ block: 'nearest' });
        });

        inputEl.addEventListener('blur', function () {
            setTimeout(function () {
                if (!hiddenEl.value && inputEl.value.trim() !== '') {
                    const exact = items.find(function (it) {
                        return it.nama.toLowerCase() === inputEl.value.trim().toLowerCase();
                    });
                    if (exact) {
                        hiddenEl.value = String(exact.id);
                    }
                }
                closeList();
            }, 150);
        });
    }

    initLocalAutocomplete('guru', 'id_guru', 'guruAcList', GURU_LIST);
    initLocalAutocomplete('mapel', 'id_mapel', 'mapelAcList', MAPEL_LIST);

    // 3. Preview + Kompresi Foto Hemat Memori HP (URL.createObjectURL)
    let activeObjectUrl = null;
    const fotoInput = document.getElementById('foto_kondisi');
    const previewContainer = document.getElementById('previewContainer');
    const preview = document.getElementById('preview');
    const sizeInfoEl = document.getElementById('previewSizeInfo');

    function revokePreviewUrl() {
        if (activeObjectUrl) {
            URL.revokeObjectURL(activeObjectUrl);
            activeObjectUrl = null;
        }
    }

    function fmtSize(bytes) {
        return bytes >= 1024 * 1024
            ? (bytes / (1024 * 1024)).toFixed(2) + ' MB'
            : Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function showPreview(url, infoText) {
        preview.src = url;
        preview.style.display = 'block';
        previewContainer.style.display = 'block';
        if (sizeInfoEl) sizeInfoEl.textContent = infoText;
        previewContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    if (fotoInput) {
        fotoInput.addEventListener('change', function () {
            revokePreviewUrl();
            if (!fotoInput.files || !fotoInput.files[0]) {
                preview.src = '';
                preview.style.display = 'none';
                previewContainer.style.display = 'none';
                if (sizeInfoEl) sizeInfoEl.textContent = '';
                return;
            }

            const origFile = fotoInput.files[0];
            const tempUrl = URL.createObjectURL(origFile);
            const img = new Image();

            img.onload = function () {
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
                    canvas.toBlob(function (blob) {
                        URL.revokeObjectURL(tempUrl);
                        if (blob && blob.size < origFile.size) {
                            const baseName = origFile.name.replace(/\.[^.]+$/, '') || 'foto_kelas';
                            const compressedFile = new File([blob], baseName + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
                            const dt = new DataTransfer();
                            dt.items.add(compressedFile);
                            fotoInput.files = dt.files;

                            activeObjectUrl = URL.createObjectURL(compressedFile);
                            showPreview(activeObjectUrl, `Ukuran dioptimalkan: ${fmtSize(origFile.size)} → ${fmtSize(compressedFile.size)} (${dstW}×${dstH} px)`);
                        } else {
                            activeObjectUrl = URL.createObjectURL(origFile);
                            showPreview(activeObjectUrl, `Ukuran foto: ${fmtSize(origFile.size)} (${img.width}×${img.height} px)`);
                        }
                    }, 'image/jpeg', 0.80);
                } else {
                    activeObjectUrl = tempUrl;
                    showPreview(activeObjectUrl, `Ukuran foto: ${fmtSize(origFile.size)} (${img.width}×${img.height} px)`);
                }
            };

            img.onerror = function () {
                activeObjectUrl = tempUrl;
                showPreview(activeObjectUrl, `Ukuran foto: ${fmtSize(origFile.size)}`);
            };

            img.src = tempUrl;
        });
    }

    // 4. Mode Edit Kehadiran dari Modal Konfirmasi
    window.masukModeEditKehadiran = function () {
        const modal = document.getElementById('modalSuksesAbsen');
        if (modal) modal.remove();

        const modeInput = document.getElementById('mode_edit_kehadiran');
        if (modeInput) modeInput.value = '1';

        ['foto_kondisi', 'guru', 'mapel', 'ruangan'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el) el.removeAttribute('required');
        });

        const banner = document.getElementById('editModeBanner');
        if (banner) banner.style.display = 'block';

        if (btnSimpan) {
            btnSimpan.innerHTML = '<i class="fas fa-save me-2"></i>Simpan Perubahan Kehadiran';
        }

        const cardSiswa = document.getElementById('daftarSiswaCard');
        if (cardSiswa) {
            cardSiswa.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };

    // 5. Validasi & Proteksi Double Submit
    if (formEl) {
        formEl.addEventListener('submit', function (e) {
            if (isSubmitting) {
                e.preventDefault();
                return;
            }
            const isEditMode = (document.getElementById('mode_edit_kehadiran')?.value === '1');

            if (!isEditMode) {
                if (!fotoInput.files || fotoInput.files.length === 0) {
                    e.preventDefault();
                    alert('⚠️ Silakan pilih atau ambil foto dokumentasi kelas terlebih dahulu sebelum mengirim absensi!');
                    return;
                }
                if (previewContainer.style.display === 'none') {
                    e.preventDefault();
                    alert('⚠️ Pastikan Anda sudah memeriksa preview foto sebelum mengirim absensi!');
                    return;
                }
                const statusTugas = document.getElementById('status_tugas').value;
                const idGuruVal = document.getElementById('id_guru').value;
                const idMapelVal = document.getElementById('id_mapel').value;
                if (statusTugas !== 'Tidak Ada' && (!idGuruVal || !idMapelVal)) {
                    e.preventDefault();
                    if (!idGuruVal) document.getElementById('guru').classList.add('is-invalid');
                    if (!idMapelVal) document.getElementById('mapel').classList.add('is-invalid');
                    alert('⚠️ Pilih nama Guru dan Mata Pelajaran dari daftar dropdown yang muncul.');
                    return;
                }
            }

            const confirmMsg = isEditMode
                ? '✅ Simpan perubahan status kehadiran siswa?'
                : '✅ Apakah semua data absensi dan foto yang diupload sudah benar? Absensi akan disimpan.';
            if (!confirm(confirmMsg)) {
                e.preventDefault();
                return;
            }

            isSubmitting = true;
            if (btnSimpan) {
                btnSimpan.disabled = true;
                btnSimpan.innerHTML = isEditMode
                    ? '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Menyimpan Perubahan...'
                    : '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Menyimpan &amp; Mengunggah Foto...';
            }
        });
    }
})();
</script>
</body>
</html>

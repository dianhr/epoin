<?php
session_start();
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'media'], true)) {
    header('Location: login.php');
    exit;
}
include 'config/koneksi.php';

// Handle form submission
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $judul = trim($_POST['judul'] ?? '');
    $isi = trim($_POST['isi'] ?? '');
    $kategori = trim($_POST['kategori'] ?? 'berita');
    $penulis = trim($_POST['penulis'] ?? 'Admin');
    $video_url = trim($_POST['video_url'] ?? null);
    // Default saat tambah berita dari fitur Home: selalu masukkan sebagai draft
    $status = $_POST['status'] ?? 'draft';

    
    // Handle image upload
    $gambar = null;
    if (isset($_FILES['gambar']) && $_FILES['gambar']['error'] == 0) {
        $upload_dir = 'uploads/berita/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $file_ext = strtolower(pathinfo($_FILES['gambar']['name'], PATHINFO_EXTENSION));
        $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $allowed_img_types = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
        $detected_img = @exif_imagetype($_FILES['gambar']['tmp_name']);
        
        if (($_FILES['gambar']['size'] ?? 0) > 5 * 1024 * 1024) {
            $error = "Ukuran gambar maksimal 5MB.";
        } elseif (!in_array($file_ext, $allowed_ext, true) || !$detected_img || !in_array($detected_img, $allowed_img_types, true)) {
            $error = "File gambar tidak valid. Gunakan format JPG, PNG, GIF, atau WEBP.";
        } else {
            $new_filename = time() . '_' . bin2hex(random_bytes(4)) . '.' . $file_ext;
            $target_path = $upload_dir . $new_filename;
            
            if (move_uploaded_file($_FILES['gambar']['tmp_name'], $target_path)) {
                $gambar = $target_path; // Simpan path lengkap ke database
            } else {
                // Jika upload file gagal, set pesan error dan hentikan proses
                $error = "Gagal memindahkan file yang di-upload. Pastikan folder 'uploads/berita' dapat ditulis (writable).";
            }
        }
    }
    
    // Handle video upload (overwrites video_url if successful)
    if (empty($error) && isset($_FILES['video_upload']) && $_FILES['video_upload']['error'] == 0) {
        $video_upload_dir = 'uploads/berita_videos/';
        if (!is_dir($video_upload_dir)) {
            mkdir($video_upload_dir, 0755, true);
        }
        
        $video_file_ext = strtolower(pathinfo($_FILES['video_upload']['name'], PATHINFO_EXTENSION));
        $allowed_video_ext = ['mp4', 'webm', 'ogg'];
        $allowed_video_mime = ['video/mp4', 'video/webm', 'video/ogg', 'application/ogg'];
        $finfo = function_exists('finfo_open') ? @finfo_open(FILEINFO_MIME_TYPE) : false;
        $video_mime = $finfo ? @finfo_file($finfo, $_FILES['video_upload']['tmp_name']) : '';
        if ($finfo) @finfo_close($finfo);
        
        if (($_FILES['video_upload']['size'] ?? 0) > 50 * 1024 * 1024) {
            $error = "Ukuran file video maksimal 50MB.";
        } elseif (in_array($video_file_ext, $allowed_video_ext, true) && ($video_mime === '' || in_array($video_mime, $allowed_video_mime, true))) {
            $video_new_filename = time() . '_vid_' . bin2hex(random_bytes(4)) . '.' . $video_file_ext;
            $video_target_path = $video_upload_dir . $video_new_filename;
            
            if (move_uploaded_file($_FILES['video_upload']['tmp_name'], $video_target_path)) {
                // Upload success, use this path as the video_url
                $video_url = $video_target_path; 
            } else {
                $error = "Gagal memindahkan file video. Pastikan folder 'uploads/berita_videos' dapat ditulis.";
            }
        } else {
            $error = "Format file video tidak diizinkan. Gunakan: mp4, webm, ogg.";
        }
    }
    
    // Lanjutkan hanya jika tidak ada error dari upload file
    if (!empty($error)) {
        // Biarkan script menampilkan error di bawah
    } elseif (empty($judul) || empty($isi)) {
        $error = 'Judul dan isi berita harus diisi!';
    } else {
        if (isset($_POST['id_berita']) && $_POST['id_berita']) {
            // Update existing
            $id = (int)$_POST['id_berita'];
            $stmt = null;
            if ($gambar) {
                $stmt = $conn->prepare("UPDATE berita SET judul=?, isi=?, kategori=?, gambar=?, penulis=?, status=?, video_url=? WHERE id_berita=?");
                if ($stmt) {
                    $stmt->bind_param("sssssssi", $judul, $isi, $kategori, $gambar, $penulis, $status, $video_url, $id);
                }
            } else {
                $stmt = $conn->prepare("UPDATE berita SET judul=?, isi=?, kategori=?, penulis=?, status=?, video_url=? WHERE id_berita=?");
                if ($stmt) {
                    $stmt->bind_param("ssssssi", $judul, $isi, $kategori, $penulis, $status, $video_url, $id);
                }
            }

            if ($stmt) {
                if ($stmt->execute()) {
                    $message = 'Berita berhasil diperbarui!';
                } else {
                    $error = "Gagal memperbarui berita: " . $stmt->error;
                }
                $stmt->close();
            } else {
                $error = "Gagal mempersiapkan statement update: " . $conn->error;
            }
        } else {
            // Insert new
            $stmt = $conn->prepare("INSERT INTO berita (judul, isi, kategori, gambar, penulis, status, video_url) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("sssssss", $judul, $isi, $kategori, $gambar, $penulis, $status, $video_url);
                if ($stmt->execute()) {
                    $message = 'Berita berhasil ditambahkan!';
                } else {
                    $error = "Gagal menambahkan berita: " . $stmt->error;
                }
                $stmt->close();
            } else {
                $error = "Gagal mempersiapkan statement insert: " . $conn->error;
            }
        }
    }
}

// Handle delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id_to_delete = (int)$_GET['delete'];

    // Gunakan prepared statement untuk keamanan
    $stmt_select = $conn->prepare("SELECT gambar FROM berita WHERE id_berita = ?");
    $stmt_select->bind_param("i", $id_to_delete);
    $stmt_select->execute();
    $result_select = $stmt_select->get_result();

    if ($row = $result_select->fetch_assoc()) {
        // Hapus file gambar jika ada (menggunakan path lengkap dari DB)
        if (!empty($row['gambar']) && file_exists($row['gambar'])) {
            unlink($row['gambar']);
        }
    }
    $stmt_select->close();

    // Hapus record dari database
    $stmt_delete = $conn->prepare("DELETE FROM berita WHERE id_berita = ?");
    $stmt_delete->bind_param("i", $id_to_delete);
    if ($stmt_delete->execute()) {
        header('Location: berita.php?message=Berita berhasil dihapus');
        exit;
    } else {
        $error = "Gagal menghapus berita: " . $stmt_delete->error;
    }
    $stmt_delete->close();
}

// Get all berita (check if table exists first)
$berita_list = false;
$table_exists = $conn->query("SHOW TABLES LIKE 'berita'")->num_rows > 0;
if ($table_exists) {
    $berita_list = $conn->query("SELECT * FROM berita ORDER BY created_at DESC");
}

// Get single berita for edit
$edit_berita = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $id_to_edit = (int)$_GET['edit'];
    // Gunakan prepared statement untuk keamanan
    $stmt = $conn->prepare("SELECT * FROM berita WHERE id_berita = ?");
    $stmt->bind_param("i", $id_to_edit);
    $stmt->execute();
    $result = $stmt->get_result();
    $edit_berita = $result->fetch_assoc();
    $stmt->close();
}

$kategori_options = ['berita', 'pengumuman', 'info', 'artikel', 'liputan'];

// Tentukan status saat ini untuk form, default 'publish' untuk berita baru
$current_status = 'publish';
if ($edit_berita && isset($edit_berita['status'])) {
    $current_status = $edit_berita['status'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Aplikasi Kelola Berita E-Poin SMKN 1 Cikampek">
    <meta name="theme-color" content="#0d6efd">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="E-Poin Berita">
    <link rel="manifest" href="manifest.json">
    <link rel="apple-touch-icon" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/icons/newspaper.svg">
    <title>Kelola Berita - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f0f2f5; min-height: 100vh; }
        .berita-card { background: #fff; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); overflow: hidden; }
        .berita-card img { width: 100%; height: 150px; object-fit: cover; }
        .berita-kategori { display: inline-block; padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 600; }
        .kategori-berita { background: #e7f3ff; color: #1877f2; }
        .kategori-pengumuman { background: #fff3cd; color: #856404; }
        .kategori-info { background: #d4edda; color: #155724; }
        .kategori-artikel { background: #f8d7da; color: #721c24; }
        .kategori-liputan { background: #d1ecf1; color: #0c5460; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
    <div class="container-fluid">
        <a class="navbar-brand" href="berita.php"><i class="fas fa-newspaper me-2"></i>Kelola Berita</a>
        <a href="index.php" class="btn btn-light btn-sm">Kembali ke Home</a>
    </div>
</nav>

<div class="container-fluid py-4">
    <?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    
    <?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="row">
        <!-- Form Tambah/Edit Berita -->
        <div class="col-lg-12 mb-4">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-plus-circle me-2"></i><?= $edit_berita ? 'Edit' : 'Tambah' ?> Berita</h5>
                </div>
                <div class="card-body">
                    <form method="POST" enctype="multipart/form-data">
                        <?php if ($edit_berita): ?>
                        <input type="hidden" name="id_berita" value="<?= $edit_berita['id_berita'] ?>">
                        <?php endif; ?>
                        
                        <div class="mb-3">
                            <label class="form-label">Judul</label>
                            <input type="text" name="judul" class="form-control" required value="<?= htmlspecialchars($edit_berita['judul'] ?? '') ?>">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Isi Berita</label>
                            <textarea name="isi" class="form-control" rows="5" required><?= htmlspecialchars($edit_berita['isi'] ?? '') ?></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Kategori</label>
                            <select name="kategori" class="form-select">
                                <?php foreach ($kategori_options as $kat): ?>
                                <option value="<?= $kat ?>" <?= ($edit_berita['kategori'] ?? 'berita') == $kat ? 'selected' : '' ?>><?= ucfirst($kat) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Penulis</label>
                            <input type="text" name="penulis" class="form-control" value="<?= htmlspecialchars($edit_berita['penulis'] ?? 'Admin') ?>">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Gambar</label>
                            <input type="file" name="gambar" class="form-control" accept="image/*">
                            <?php if ($edit_berita && $edit_berita['gambar']): ?>
                            <img src="<?= htmlspecialchars($edit_berita['gambar']) ?>" alt="Gambar saat ini" class="img-fluid rounded mt-2" style="max-height: 150px;">
                            <small class="text-muted d-block">Gambar saat ini. Upload baru untuk mengganti.</small>
                            <?php endif; ?>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Upload Video (MP4, WebM)</label>
                            <input type="file" name="video_upload" class="form-control" accept="video/mp4,video/webm,video/ogg">
                            <small class="text-muted d-block">Opsional. Jika diisi, akan <strong>diutamakan</strong> daripada Video URL di bawah.</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Atau Video URL (YouTube, dll)</label>
                            <input type="url" name="video_url" class="form-control" placeholder="Contoh: https://www.youtube.com/watch?v=... atau https://example.com/video.mp4" value="<?= htmlspecialchars($edit_berita['video_url'] ?? '') ?>">
                            <small class="text-muted d-block">Opsional. Alternatif jika tidak meng-upload video secara langsung.</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="publish" <?= $current_status == 'publish' ? 'selected' : '' ?>>Publish</option>
                                <option value="draft" <?= $current_status == 'draft' ? 'selected' : '' ?>>Draft</option>
                            </select>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Simpan</button>
                            <?php if ($edit_berita): ?>
                            <a href="berita.php" class="btn btn-secondary">Batal</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
        </div>
        
        <!-- Daftar Berita -->
        <div class="col-lg-12">
            <div class="card">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="fas fa-list me-2"></i>Daftar Berita</h5>
                </div>
                <div class="card-body">
                    <?php if ($berita_list && $berita_list->num_rows > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Judul</th>
                                    <th>Kategori</th>
                                    <th>Views</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $no = 1; while ($berita = $berita_list->fetch_assoc()): ?>
                                <tr>
                                    <td class="fw-bold"><?= $no++ ?></td>
                                    <td>
                                        <div class="fw-bold"><?= htmlspecialchars($berita['judul']) ?></div>
                                        <small class="text-muted"><?= date('d M Y, H:i', strtotime($berita['created_at'])) ?></small>
                                    </td>
                                    <td>
                                        <span class="berita-kategori kategori-<?= htmlspecialchars($berita['kategori']) ?>"><?= ucfirst(htmlspecialchars($berita['kategori'])) ?></span>
                                    </td>
                                    <td><?= (int)$berita['views'] ?></td>
                                    <td><span class="badge bg-<?= $berita['status'] == 'publish' ? 'success' : 'secondary' ?>"><?= ucfirst($berita['status']) ?></span></td>
                                    <td>
                                        <a href="?edit=<?= $berita['id_berita'] ?>" class="btn btn-sm btn-warning" title="Edit"><i class="fas fa-edit"></i></a>
                                        <a href="?delete=<?= $berita['id_berita'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin hapus berita ini?')" title="Hapus"><i class="fas fa-trash"></i></a>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <p class="text-center text-muted py-4">Belum ada berita. Silakan tambah berita pertama!</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Register Service Worker untuk PWA
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('sw.js')
                .then(registration => {
                    console.log('SW registered: ', registration);
                })
                .catch(registrationError => {
                    console.log('SW registration failed: ', registrationError);
                });
        });
    }

    // Request notification permission (optional - untuk notifikasi)
    if ('Notification' in window && Notification.permission !== 'granted') {
        Notification.requestPermission();
    }
</script>
</body>
</html>

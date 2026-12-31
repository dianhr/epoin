<?php
session_start();
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'media', 'guru', 'walas'], true)) {
    http_response_code(403);
    header('Location: login.php');
    exit;
}
include 'config/koneksi.php';

// Tambah berita dari modal (status default = draft)
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $judul = trim($_POST['judul'] ?? '');
    $isi = trim($_POST['isi'] ?? '');
    $kategori = trim($_POST['kategori'] ?? 'berita');
    $penulis = trim($_POST['penulis'] ?? 'Admin');
    $status = trim($_POST['status'] ?? 'draft');

    // Default aman
    if ($status !== 'publish' && $status !== 'draft') {
        $status = 'draft';
    }

    // Handle image upload (optional)
    $gambar = null;
    if (isset($_FILES['gambar']) && isset($_FILES['gambar']['error']) && $_FILES['gambar']['error'] === 0) {
        $upload_dir = 'uploads/berita/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

        $file_ext = strtolower(pathinfo($_FILES['gambar']['name'], PATHINFO_EXTENSION));
        $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $allowed_img_types = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
        $detected_img = @exif_imagetype($_FILES['gambar']['tmp_name']);

        if (($_FILES['gambar']['size'] ?? 0) <= 5 * 1024 * 1024 && in_array($file_ext, $allowed_ext, true) && $detected_img && in_array($detected_img, $allowed_img_types, true)) {
            $new_filename = time() . '_' . bin2hex(random_bytes(4)) . '.' . $file_ext;
            $target_path = $upload_dir . $new_filename;

            if (move_uploaded_file($_FILES['gambar']['tmp_name'], $target_path)) {
                $gambar = $new_filename;
            }
        }
    }

    if (empty($judul) || empty($isi)) {
        $error = 'Judul dan isi berita harus diisi!';
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO berita (judul, isi, kategori, gambar, penulis, status) VALUES (?, ?, ?, ?, ?, ?)"
        );

        if (!$stmt) {
            $error = 'Gagal menyiapkan query: ' . ($conn->error ?? 'unknown');
        } else {
            // gambar boleh null
            if ($gambar === null) {
                $stmt->bind_param('ssssss', $judul, $isi, $kategori, $gambar_val, $penulis, $status);
                $gambar_val = null;
            } else {
                $gambar_val = $gambar;
                $stmt->bind_param('ssssss', $judul, $isi, $kategori, $gambar_val, $penulis, $status);
            }

            if ($stmt->execute()) {
                $message = 'Berita berhasil ditambahkan sebagai draft!';
            } else {
                $error = 'Gagal menyimpan berita: ' . ($stmt->error ?? 'unknown');
            }
            $stmt->close();
        }
    }
}

// Redirect balik ke index.php dengan pesan
$redirectTo = 'index.php';
if (!empty($error)) {
    header('Location: ' . $redirectTo . '?berita_error=' . urlencode($error));
    exit;
}
if (!empty($message)) {
    header('Location: ' . $redirectTo . '?berita_message=' . urlencode($message));
    exit;
}

header('Location: ' . $redirectTo);
exit;


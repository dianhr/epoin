<?php
session_start();
include '../config/koneksi.php';

// Proteksi: hanya admin yang bisa mengakses
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

if (!isset($_POST['ids']) || !is_array($_POST['ids']) || empty($_POST['ids'])) {
    header("Location: data_guru.php?message=Tidak ada guru yang dipilih.");
    exit;
}

$ids = $_POST['ids'];
$success_count = 0;
$error_count = 0;
$error_messages = [];

// --- Handle SET ROLE action ---
if (isset($_POST['set_role'])) {
    // Prepare statements outside the loop for efficiency
    $stmt_get_guru = $conn->prepare("SELECT nama_guru, nip FROM guru WHERE id_guru = ?");
    $stmt_check_user = $conn->prepare("SELECT id_user FROM tb_user WHERE id_guru = ?");
    $stmt_insert_user = $conn->prepare("INSERT INTO tb_user (username, password, nama_user, level, id_guru) VALUES (?, ?, ?, 'guru', ?)");
    $stmt_update_user = $conn->prepare("UPDATE tb_user SET username = ?, password = ?, nama_user = ?, level = 'guru' WHERE id_guru = ?");

    foreach ($ids as $id_guru) {
        $id_guru = (int)$id_guru;

        // 1. Get guru details
        $stmt_get_guru->bind_param("i", $id_guru);
        $stmt_get_guru->execute();
        $guru_result = $stmt_get_guru->get_result();
        if ($guru = $guru_result->fetch_assoc()) {
            $nama_guru = $guru['nama_guru'];
            $nip = $guru['nip'];

            if (empty($nip)) {
                $error_count++;
                $error_messages[] = htmlspecialchars($nama_guru) . " (NIP kosong)";
                continue;
            }

            // 2. Hash the default password
            $password = "123456";
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            // 3. Check if user exists, then insert or update
            $stmt_check_user->bind_param("i", $id_guru);
            $stmt_check_user->execute();
            $user_exists = $stmt_check_user->get_result()->num_rows > 0;

            if ($user_exists) {
                // Update existing user
                $stmt_update_user->bind_param("sssi", $nip, $hashed_password, $nama_guru, $id_guru);
                if ($stmt_update_user->execute()) {
                    $success_count++;
                } else {
                    $error_count++;
                    $error_messages[] = htmlspecialchars($nama_guru) . " (Gagal update)";
                }
            } else {
                // Insert new user
                $stmt_insert_user->bind_param("sssi", $nip, $hashed_password, $nama_guru, $id_guru);
                if ($stmt_insert_user->execute()) {
                    $success_count++;
                } else {
                    $error_count++;
                    $error_messages[] = htmlspecialchars($nama_guru) . " (Gagal insert)";
                }
            }
        } else {
            $error_count++;
            $error_messages[] = "Guru dengan ID $id_guru tidak ditemukan";
        }
    }
    
    $stmt_get_guru->close();
    $stmt_check_user->close();
    $stmt_insert_user->close();
    $stmt_update_user->close();

    $message = "$success_count role guru berhasil diatur/diupdate.";
    if ($error_count > 0) {
        $message .= " $error_count gagal: " . implode(', ', $error_messages);
    }
    header("Location: data_guru.php?message=" . urlencode($message));
    exit;
}

// --- Handle SET ROLE KAJUR action ---
if (isset($_POST['set_role_kajur'])) {
    foreach ($ids as $id_guru) {
        $id_guru = (int)$id_guru;
        
        // Cek apakah guru sudah terdaftar sebagai kajur aktif
        $check_kajur = "SELECT id_kajur FROM tb_kajur WHERE id_guru = ? AND status = 'aktif'";
        $stmt_check = $conn->prepare($check_kajur);
        $stmt_check->bind_param("i", $id_guru);
        $stmt_check->execute();
        $sudah_jadi_kajur = $stmt_check->get_result()->num_rows > 0;
        
        if (!$sudah_jadi_kajur) {
            // Tambahkan ke tabel tb_kajur sebagai kajur baru
            $insert_kajur = "INSERT INTO tb_kajur (id_guru, tanggal_menjabat, status) VALUES (?, CURDATE(), 'aktif')";
            $stmt_insert = $conn->prepare($insert_kajur);
            $stmt_insert->bind_param("i", $id_guru);
            if ($stmt_insert->execute()) {
                $success_count++;
            } else {
                $error_count++;
            }
        } else {
            // Skip jika sudah jadi kajur
            continue;
        }
    }
    header("Location: data_guru.php?message=Berhasil+set+$success_count+guru+menjadi+Kajur.");
    exit;
}
    
    $message = "$success_count role Kajur berhasil diatur/diupdate.";
    if ($error_count > 0) {
        $message .= " $error_count gagal.";
    }
    header("Location: data_guru.php?message=" . urlencode($message));
    exit;
}

// --- Handle RESET ROLE action ---
if (isset($_POST['reset_role'])) {
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    // 1. Hapus user dari tb_user
    $stmt_delete = $conn->prepare("DELETE FROM tb_user WHERE id_guru IN ($placeholders)");
    if ($stmt_delete) {
        $stmt_delete->bind_param($types, ...$ids);
        $stmt_delete->execute();
        $delete_count = $stmt_delete->affected_rows;
        $stmt_delete->close();
    }
    
    // 2. Ubah status kajur menjadi tidak aktif di tb_kajur
    $stmt_update = $conn->prepare("UPDATE tb_kajur SET status = 'tidak_aktif' WHERE id_guru IN ($placeholders) AND status = 'aktif'");
    if ($stmt_update) {
        $stmt_update->bind_param($types, ...$ids);
        $stmt_update->execute();
        $update_count = $stmt_update->affected_rows;
        $stmt_update->close();
    }
    
    $success_count = $delete_count + $update_count;
    $message = "$success_count role guru berhasil direset ($delete_count user dihapus, $update_count kajur dinonaktifkan).";
    header("Location: data_guru.php?message=" . urlencode($message));
    exit;
}

// Fallback redirect
header("Location: data_guru.php");
exit;
?>
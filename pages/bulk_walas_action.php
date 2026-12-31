<?php
session_start();
include '../config/koneksi.php';

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

if (isset($_POST['hapus_terpilih']) && !empty($_POST['ids'])) {
    $ids = array_map('intval', $_POST['ids']);
    $ids = array_filter($ids, function($id) { return $id > 0; }); // Pastikan hanya ID yang valid

    if (count($ids) > 0) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));

        $conn->begin_transaction();

        try {
            // 1. Ambil id_guru dari walas yang akan dihapus untuk mereset role mereka
            $sql_get_gurus = "SELECT id_guru FROM tb_walas WHERE id_walas IN ($placeholders)";
            $stmt_get_gurus = $conn->prepare($sql_get_gurus);
            $stmt_get_gurus->bind_param($types, ...$ids);
            $stmt_get_gurus->execute();
            $result_gurus = $stmt_get_gurus->get_result();
            
            $guru_ids_to_reset = [];
            while ($row = $result_gurus->fetch_assoc()) {
                $guru_ids_to_reset[] = $row['id_guru'];
            }
            $stmt_get_gurus->close();

            // 2. Hapus data dari tb_walas
            $sql_delete = "DELETE FROM tb_walas WHERE id_walas IN ($placeholders)";
            $stmt_delete = $conn->prepare($sql_delete);
            $stmt_delete->bind_param($types, ...$ids);
            if (!$stmt_delete->execute()) {
                throw new Exception("Gagal menghapus data wali kelas.");
            }
            $stmt_delete->close();

            // 3. Reset role di tb_user dari 'walas' menjadi 'guru' (jika ada)
            if (!empty($guru_ids_to_reset)) {
                $guru_placeholders = implode(',', array_fill(0, count($guru_ids_to_reset), '?'));
                $guru_types = str_repeat('i', count($guru_ids_to_reset));
                
                $sql_reset_user = "UPDATE tb_user SET level = 'guru', id_kelas = NULL WHERE id_guru IN ($guru_placeholders) AND level = 'walas'";
                $stmt_reset_user = $conn->prepare($sql_reset_user);
                $stmt_reset_user->bind_param($guru_types, ...$guru_ids_to_reset);
                $stmt_reset_user->execute(); // Eksekusi tanpa melempar error jika gagal, karena mungkin user tidak ada
                $stmt_reset_user->close();
            }

            $conn->commit();
            $_SESSION['flash_message'] = count($ids) . " data wali kelas berhasil dihapus dan role guru telah direset.";
            $_SESSION['flash_type'] = "success";

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['flash_message'] = "Error saat menghapus data: " . $e->getMessage();
            $_SESSION['flash_type'] = "danger";
        }
    } else {
        $_SESSION['flash_message'] = "Tidak ada data valid yang dipilih.";
        $_SESSION['flash_type'] = "warning";
    }
} else {
    $_SESSION['flash_message'] = "Tidak ada data yang dipilih untuk dihapus.";
    $_SESSION['flash_type'] = "warning";
}

header("Location: data_walas.php");
exit;
?>
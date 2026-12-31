<?php
session_start(); // Mulai sesi untuk pesan notifikasi
include '../config/koneksi.php';

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

if (isset($_POST['hapus']) && !empty($_POST['ids'])) {
    $ids = array_map('intval', $_POST['ids']);
    $ids = array_filter($ids, function($id) { return $id > 0; }); // Pastikan hanya ID yang valid

    if (count($ids) > 0) {
        $ids_string = implode(',', $ids);

        // Daftar tabel yang memiliki relasi ke tb_siswa.id_siswa
        $child_tables = [
            'tb_pemilihan',
            'tb_leger_nilai',
            'tb_nilai_us',
            'data_pkl',
            'tb_user',
            'absensi'
        ];

        $conn->begin_transaction();

        try {
            // Hapus data dari tabel anak terlebih dahulu
            foreach ($child_tables as $table) {
                $table_exists_result = $conn->query("SHOW TABLES LIKE '$table'");
                if ($table_exists_result->num_rows > 0) {
                    $delete_child_sql = "DELETE FROM `$table` WHERE id_siswa IN ($ids_string)";
                    if (!$conn->query($delete_child_sql)) {
                        throw new Exception("Gagal menghapus data dari tabel $table.");
                    }
                }
            }

            // Terakhir, hapus data dari tabel induk (tb_siswa)
            $delete_parent_sql = "DELETE FROM tb_siswa WHERE id_siswa IN ($ids_string)";
            if (!$conn->query($delete_parent_sql)) {
                throw new Exception("Gagal menghapus data siswa.");
            }

            $conn->commit();
            $_SESSION['flash_message'] = count($ids) . " siswa dan data terkait berhasil dihapus.";
            $_SESSION['flash_type'] = "success";

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['flash_message'] = "Error saat menghapus data: " . $e->getMessage();
            $_SESSION['flash_type'] = "danger";
        }
    } else {
        $_SESSION['flash_message'] = "Tidak ada siswa valid yang dipilih.";
        $_SESSION['flash_type'] = "warning";
    }
}
header("Location: data_siswa.php");
exit;
?>

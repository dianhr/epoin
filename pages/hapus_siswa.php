<?php
include '../config/koneksi.php';
session_start();

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// Pastikan ada ID siswa yang dikirim
if (isset($_GET['id']) && intval($_GET['id']) > 0) {
    $id = intval($_GET['id']);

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
                $stmt = $conn->prepare("DELETE FROM `$table` WHERE id_siswa = ?");
                if ($stmt === false) throw new Exception("Gagal mempersiapkan query untuk tabel $table.");
                $stmt->bind_param("i", $id);
                if (!$stmt->execute()) throw new Exception("Gagal menghapus data dari tabel $table.");
                $stmt->close();
            }
        }

        // Terakhir, hapus data dari tabel induk (tb_siswa)
        $stmt = $conn->prepare("DELETE FROM tb_siswa WHERE id_siswa = ?");
        if ($stmt === false) throw new Exception("Gagal mempersiapkan query untuk tabel tb_siswa.");
        $stmt->bind_param("i", $id);
        if (!$stmt->execute()) throw new Exception("Gagal menghapus data siswa.");
        $stmt->close();

        $conn->commit();
        $_SESSION['flash_message'] = "Siswa dan semua data terkait berhasil dihapus.";
        $_SESSION['flash_type'] = "success";
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['flash_message'] = "Error saat menghapus data: " . $e->getMessage();
        $_SESSION['flash_type'] = "danger";
    }
}

// Kembali ke halaman data siswa
header("Location: data_siswa.php");
exit;
?>

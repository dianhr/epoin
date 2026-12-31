<?php
session_start();
include '../../config/koneksi.php';

if (!isset($_SESSION['id_guru'])) {
    header("Location: ../../login.php");
    exit;
}

$id_paket = (int)($_GET['id_paket'] ?? $_GET['id'] ?? 0);
if ($id_paket <= 0) {
    die("ID Paket tidak ditemukan");
}

$qPaket = mysqli_query($conn,"
    SELECT *
    FROM paket_soal
    WHERE id_paket='$id_paket'
");

$paket = mysqli_fetch_assoc($qPaket);

if (!$paket) {
    die("Paket soal tidak ditemukan");
}

if ((int)$paket['id_guru'] !== (int)$_SESSION['id_guru']) {
    die("Hanya pembuat paket soal yang dapat menghapus seluruh paket ini.");
}

mysqli_begin_transaction($conn);

try {

    /*
    |--------------------------------------------------
    | Hapus seluruh gambar soal
    |--------------------------------------------------
    */
    $qGambar = mysqli_query($conn,"
        SELECT gambar
        FROM soal
        WHERE id_paket='$id_paket'
        AND gambar IS NOT NULL
        AND gambar <> ''
    ");

    while($g = mysqli_fetch_assoc($qGambar)) {

        $file = "../../assets/uploads/soal/".$g['gambar'];

        if (file_exists($file)) {
            unlink($file);
        }
    }

    /*
    |--------------------------------------------------
    | Hapus data soal
    |--------------------------------------------------
    */
    mysqli_query($conn,"
        DELETE FROM soal
        WHERE id_paket='$id_paket'
    ");

    /*
    |--------------------------------------------------
    | Hapus riwayat export xml
    |--------------------------------------------------
    */
    mysqli_query($conn,"
        DELETE FROM export_xml
        WHERE id_paket='$id_paket'
    ");

    /*
    |--------------------------------------------------
    | Hapus paket soal
    |--------------------------------------------------
    */
    mysqli_query($conn,"
        DELETE FROM paket_soal
        WHERE id_paket='$id_paket'
    ");

    mysqli_commit($conn);

    echo "
    <script>
        alert('Paket soal berhasil dihapus');
        window.location='index.php';
    </script>
    ";

} catch (Exception $e) {

    mysqli_rollback($conn);

    echo "
    <script>
        alert('Gagal menghapus paket soal');
        window.location='index.php';
    </script>
    ";
}
?>
<?php
session_start();
include '../../config/koneksi.php';

if (!isset($_SESSION['id_guru'])) {
    header("Location: ../../login.php");
    exit;
}

if (!isset($_GET['id_soal'])) {
    die("ID Soal tidak ditemukan");
}

$id_soal = (int)$_GET['id_soal'];

require_once __DIR__ . '/../../includes/banksoal_opsi_gambar_helper.php';
banksoal_ensure_opsi_gambar_columns($conn);

$q = mysqli_query($conn,"
    SELECT
        id_soal,
        id_paket,
        gambar,
        gambar_a,
        gambar_b,
        gambar_c,
        gambar_d,
        gambar_e
    FROM soal
    WHERE id_soal='$id_soal'
");

$data = mysqli_fetch_assoc($q);

if (!$data) {
    die("Data soal tidak ditemukan");
}

$id_paket = $data['id_paket'];
$uploadFolder = __DIR__ . '/../../assets/uploads/soal/';
foreach (['gambar', 'gambar_a', 'gambar_b', 'gambar_c', 'gambar_d', 'gambar_e'] as $imgCol) {
    if (!empty($data[$imgCol])) {
        banksoal_delete_image_file((string)$data[$imgCol], $uploadFolder);
    }
}

mysqli_query($conn,"
    DELETE FROM soal
    WHERE id_soal='$id_soal'
");

echo "
<script>
    alert('Soal berhasil dihapus');
    window.location='soal.php?id_paket=".$id_paket."';
</script>
";
exit;
?>
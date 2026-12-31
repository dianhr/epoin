<?php
// dashboard/perusahaan/hapus.php
include '../../config/koneksi.php';

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $query = mysqli_query($conn, "DELETE FROM perusahaan WHERE id_perusahaan=$id");

    if ($query) {
        header("Location: index.php?msg=deleted");
        exit;
    } else {
        echo "Error: " . mysqli_error($conn);
    }
} else {
    header("Location: index.php");
}

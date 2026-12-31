<?php
include '../../../config/koneksi.php';

if(isset($_GET['jurusan'])) {
    $jurusan = $_GET['jurusan'];

    $query = mysqli_query($conn, "SELECT * FROM kelas WHERE id_jurusan='$jurusan' ORDER BY nama_kelas ASC");

    while($k = mysqli_fetch_assoc($query)) {
        echo "<option value='".$k['id_kelas']."'>".$k['nama_kelas']."</option>";
    }
}

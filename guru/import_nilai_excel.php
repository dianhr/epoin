<?php
session_start();
include '../config/koneksi.php';

// Cek login sebagai guru
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'guru') {
    header("Location: ../login.php");
    exit;
}

// Ambil parameter dari POST
$id_pelajaran = intval($_POST['id_pelajaran']);
$semester = intval($_POST['semester']);
$tahun_pelajaran = $_POST['tahun_pelajaran'];
$filter_kelas = intval($_POST['filter_kelas']);

// Cek apakah file diunggah
if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] != 0) {
    header("Location: input_nilai_mapel.php?filter_kelas=$filter_kelas&filter_mapel=$id_pelajaran&filter_semester=$semester&filter_tahun=$tahun_pelajaran&msg=error_upload");
    exit;
}

// Load PHPSpreadsheet
require '../vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

$file = $_FILES['excel_file']['tmp_name'];
$spreadsheet = IOFactory::load($file);
$worksheet = $spreadsheet->getActiveSheet();
$rows = $worksheet->toArray();

$success_count = 0;
$error_count = 0;

// Mulai dari baris ke-9 (sesuai template)
for ($i = 8; $i < count($rows); $i++) {
    $id_siswa = intval($rows[$i][0]); // Kolom A = id_siswa
    $nilai = $rows[$i][3]; // Kolom D = nilai

    if ($id_siswa > 0 && $nilai !== '') {
        $nilai = floatval($nilai);
        if ($nilai >= 0 && $nilai <= 100) {
            // Simpan atomik (insert/update) berdasarkan unique key (id_siswa, id_pelajaran, semester, tahun_pelajaran)
            $upsert = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)");
            if ($upsert) {
                $upsert->bind_param("iiisd", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran, $nilai);
                if ($upsert->execute()) {
                    $success_count++;
                } else {
                    $error_count++;
                }
                $upsert->close();
            } else {
                $error_count++;
            }
        } else {
            $error_count++;
        }
    }
}

// Redirect kembali dengan pesan
header("Location: input_nilai_mapel.php?filter_kelas=$filter_kelas&filter_mapel=$id_pelajaran&filter_semester=$semester&filter_tahun=$tahun_pelajaran&msg=import_berhasil&success=$success_count&error=$error_count");
exit;
?>
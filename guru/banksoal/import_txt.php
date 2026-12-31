<?php
// Debug/logging helper
session_start();
include '../../config/koneksi.php';

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../error.log');
error_reporting(E_ALL);


if (!isset($_SESSION['id_guru'])) {
    header("Location: ../../login.php");
    exit;
}

if (!isset($_GET['id_paket'])) {
    die("ID Paket tidak ditemukan");
}

$id_paket = (int)$_GET['id_paket'];

$berhasil = 0;
$gagal = 0;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    if (!empty($_FILES['file_txt']['name'])) {

        $isi = file_get_contents(
            $_FILES['file_txt']['tmp_name']
        );

        $isi = str_replace("\r\n","\n",$isi);
        $isi = trim($isi);

        // Pecah file menjadi blok per soal dengan memecah pada baris
        // yang diawali "<angka>. " (penanda awal pertanyaan / nomor soal).
        // Pendekatan ini robust terhadap baris kosong di dalam blok
        // (mis. baris kosong antara pertanyaan dan opsi jawaban).
        $isi_norm = "\n" . $isi;

        $blokSoal = preg_split(
            '/\n[ \t]*\d+\.[ \t]+/',
            $isi_norm
        );

        // Buang elemen pertama (kosong, berasal dari newline awal)
        if (is_array($blokSoal) && count($blokSoal) > 0 && trim($blokSoal[0]) === '') {
            array_shift($blokSoal);
        }

        $nomor = 1;

        foreach($blokSoal as $blok) {

            $baris = explode("\n",$blok);
            $baris = array_filter($baris); // Hapus baris kosong
            $baris = array_values($baris); // Reset index
            
            if(count($baris) < 2){
                $gagal++;
                continue;
            }

            // Bersihkan pertanyaan dari nomor urut (1., 2., dll)
            $pertanyaan = trim($baris[0]);
            $pertanyaan = preg_replace('/^\d+\.\s*/', '', $pertanyaan);

            $opsi_a='';
            $opsi_b='';
            $opsi_c='';
            $opsi_d='';
            $opsi_e='';

            $jawaban='';

            foreach($baris as $row){

                $row = trim($row);

                if(preg_match('/^\*A\./',$row)){
                    $jawaban='A';
                    $opsi_a=trim(substr($row,3));
                }
                elseif(preg_match('/^\*B\./',$row)){
                    $jawaban='B';
                    $opsi_b=trim(substr($row,3));
                }
                elseif(preg_match('/^\*C\./',$row)){
                    $jawaban='C';
                    $opsi_c=trim(substr($row,3));
                }
                elseif(preg_match('/^\*D\./',$row)){
                    $jawaban='D';
                    $opsi_d=trim(substr($row,3));
                }
                elseif(preg_match('/^\*E\./',$row)){
                    $jawaban='E';
                    $opsi_e=trim(substr($row,3));
                }
                elseif(preg_match('/^A\./',$row)){
                    $opsi_a=trim(substr($row,2));
                }
                elseif(preg_match('/^B\./',$row)){
                    $opsi_b=trim(substr($row,2));
                }
                elseif(preg_match('/^C\./',$row)){
                    $opsi_c=trim(substr($row,2));
                }
                elseif(preg_match('/^D\./',$row)){
                    $opsi_d=trim(substr($row,2));
                }
                elseif(preg_match('/^E\./',$row)){
                    $opsi_e=trim(substr($row,2));
                }
            }

            if(empty($jawaban)){
                $gagal++;
                continue;
            }

            $tipe_soal = 'multichoice';
            $skor = 1;

            $stmt = $conn->prepare("
                INSERT INTO soal
                (
                    id_paket,
                    nomor,
                    tipe_soal,
                    pertanyaan,
                    opsi_a,
                    opsi_b,
                    opsi_c,
                    opsi_d,
                    opsi_e,
                    jawaban,
                    skor
                )
                VALUES
                (
                    ?,?,?,?,?,?,?,?,?,?,?
                )
            ");

            // 11 kolom -> 11 parameter -> 11 karakter tipe
            // i = int, s = string, d = double
            $stmt->bind_param(
                "iissssssssd",
                $id_paket,
                $nomor,
                $tipe_soal,
                $pertanyaan,
                $opsi_a,
                $opsi_b,
                $opsi_c,
                $opsi_d,
                $opsi_e,
                $jawaban,
                $skor
            );

            if($stmt->execute()){
                $berhasil++;
                $nomor++;
            }else{
                $gagal++;
            }
        }
    }
}

require_once __DIR__ . '/_layout.php';
banksoal_render_layout_start($conn, 'Import Soal TXT');
?>

<div class="card shadow-sm">

<div class="card-header bg-success text-white">

<h4>Import Soal TXT Blackboard / Aiken</h4>

</div>

<div class="card-body">

<?php if($_SERVER['REQUEST_METHOD']=='POST'): ?>

<div class="alert alert-info">

Berhasil Import :
<strong><?= $berhasil ?></strong>

<br>

Gagal :
<strong><?= $gagal ?></strong>

</div>

<?php endif; ?>

<form method="post" enctype="multipart/form-data">

<div class="mb-3">

<label>File TXT</label>

<input
type="file"
name="file_txt"
class="form-control"
accept=".txt"
required>

</div>

<div class="alert alert-secondary">

Contoh Format Blackboard:

<pre>
1. Ibu kota Indonesia?

A. Bandung
*B. Jakarta
C. Surabaya
D. Medan
E. Semarang
</pre>

Tanda (*) menunjukkan jawaban benar.

</div>

<button
type="submit"
class="btn btn-success">

Import Soal

</button>

<a
href="soal.php?id_paket=<?= $id_paket ?>"
class="btn btn-secondary">

Kembali

</a>

</form>

</div>

</div>

<?php banksoal_render_layout_end(); ?>
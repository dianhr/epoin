<?php
session_start();
include '../../config/koneksi.php';

$isAdmin = isset($_SESSION['level']) && $_SESSION['level'] === 'admin';
if (!isset($_SESSION['id_guru']) && !$isAdmin) {
    die("Akses ditolak");
}

$id_guru = $_SESSION['id_guru'] ?? 0;

if (!isset($_GET['id_paket'])) {
    die("ID Paket tidak ditemukan");
}

$id_paket = (int)$_GET['id_paket'];

$qPaket = mysqli_query($conn,"
    SELECT
        p.*,
        m.nama_mapel
    FROM paket_soal p
    LEFT JOIN mapel m
        ON p.id_mapel = m.id_mapel
    WHERE p.id_paket='$id_paket'
");

$paket = mysqli_fetch_assoc($qPaket);

if (!$paket) {
    die("Paket tidak ditemukan");
}

$qSoal = mysqli_query($conn,"
    SELECT *
    FROM soal
    WHERE id_paket='$id_paket'
    ORDER BY nomor ASC
");

$total_soal = mysqli_num_rows($qSoal);

$xml = '';

$xml .= '<?xml version="1.0" encoding="UTF-8"?>'."\n";
$xml .= '<quiz>'."\n";

while($soal = mysqli_fetch_assoc($qSoal)) {

    if ($soal['tipe_soal'] == 'essay') {

        $xml .= '<question type="essay">'."\n";

        $xml .= '<name>';
        $xml .= '<text>Soal '.$soal['nomor'].'</text>';
        $xml .= '</name>'."\n";

        $xml .= '<questiontext format="html">'."\n";

        $isi = '<p>'.htmlspecialchars($soal['pertanyaan']).'</p>';

        if (!empty($soal['gambar'])) {

            $fileGambar =
                '../../assets/uploads/soal/' .
                $soal['gambar'];

            if (file_exists($fileGambar)) {

                $isi .= '<p><img src="@@PLUGINFILE@@/' .
                        $soal['gambar'] .
                        '" /></p>';
            }
        }

        $xml .= '<text><![CDATA['.$isi.']]></text>'."\n";

        if (!empty($soal['gambar'])) {

            $fileGambar =
                '../../assets/uploads/soal/' .
                $soal['gambar'];

            if (file_exists($fileGambar)) {

                $base64 = base64_encode(
                    file_get_contents($fileGambar)
                );

                $xml .= '<file ';
                $xml .= 'name="'.$soal['gambar'].'" ';
                $xml .= 'path="/" ';
                $xml .= 'encoding="base64">';
                $xml .= $base64;
                $xml .= '</file>'."\n";
            }
        }

        $xml .= '</questiontext>'."\n";

        $xml .= '<defaultgrade>'.
                $soal['skor'].
                '</defaultgrade>'."\n";

        $xml .= '</question>'."\n";

        continue;
    }

    $xml .= '<question type="multichoice">'."\n";

    $xml .= '<name>';
    $xml .= '<text>Soal '.$soal['nomor'].'</text>';
    $xml .= '</name>'."\n";

    $xml .= '<questiontext format="html">'."\n";

    $isi = '<p>'.htmlspecialchars($soal['pertanyaan']).'</p>';

    if (!empty($soal['gambar'])) {

        $fileGambar =
            '../../assets/uploads/soal/' .
            $soal['gambar'];

        if (file_exists($fileGambar)) {

            $isi .= '<p><img src="@@PLUGINFILE@@/' .
                    $soal['gambar'] .
                    '" /></p>';
        }
    }

    $xml .= '<text><![CDATA['.$isi.']]></text>'."\n";

    if (!empty($soal['gambar'])) {

        $fileGambar =
            '../../assets/uploads/soal/' .
            $soal['gambar'];

        if (file_exists($fileGambar)) {

            $base64 = base64_encode(
                file_get_contents($fileGambar)
            );

            $xml .= '<file ';
            $xml .= 'name="'.$soal['gambar'].'" ';
            $xml .= 'path="/" ';
            $xml .= 'encoding="base64">';
            $xml .= $base64;
            $xml .= '</file>'."\n";
        }
    }

    $xml .= '</questiontext>'."\n";

    $xml .= '<single>true</single>'."\n";
    $xml .= '<shuffleanswers>true</shuffleanswers>'."\n";
    $xml .= '<defaultgrade>'.$soal['skor'].'</defaultgrade>'."\n";
    $xml .= '<answernumbering>abc</answernumbering>'."\n";

    $jawabanBenar = strtoupper($soal['jawaban']);

    $opsi = [
        'A' => $soal['opsi_a'],
        'B' => $soal['opsi_b'],
        'C' => $soal['opsi_c'],
        'D' => $soal['opsi_d'],
        'E' => $soal['opsi_e']
    ];

    foreach($opsi as $huruf => $isiJawaban) {

        if (trim($isiJawaban) == '') {
            continue;
        }

        $fraction =
            ($huruf == $jawabanBenar)
            ? '100'
            : '0';

        $xml .= '<answer fraction="'.$fraction.'" format="html">'."\n";

        $xml .= '<text><![CDATA['.
                htmlspecialchars($isiJawaban).
                ']]></text>'."\n";

        $xml .= '</answer>'."\n";
    }

    $xml .= '</question>'."\n";
}

$xml .= '</quiz>';

$namaFile =
    preg_replace(
        '/[^a-zA-Z0-9_-]/',
        '_',
        $paket['nama_paket']
    );

$namaFile .= '_'.date('Ymd_His').'.xml';

mysqli_query($conn,"
    INSERT INTO export_xml
    (
        id_paket,
        id_guru,
        nama_file,
        jumlah_soal
    )
    VALUES
    (
        '$id_paket',
        '$id_guru',
        '$namaFile',
        '$total_soal'
    )
");

header('Content-Type: application/xml');
header('Content-Disposition: attachment; filename="'.$namaFile.'"');
header('Content-Length: '.strlen($xml));

echo $xml;
exit;
?>
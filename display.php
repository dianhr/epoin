<?php
include "config/koneksi.php";
$tanggal = date("Y-m-d");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Display Absen & Foto Kelas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
    body { background: #f5f5f5; }

    /* ================= SLIDER BESAR 16:9 ================= */
    .slider-wrapper {
        position: relative;
        width: 100%;
        max-width: 1800px;
        margin: 0 auto;
        overflow: hidden;
        border-radius: 14px;
    }

    .slider-inner {
        width: 100%;
        padding-top: 46.25%; /* 16:9 ratio */
        position: relative;
    }

    .slider-img {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: none;
        border-radius: 14px;
    }

    .slider-img.active {
        display: block;
    }

    /* =============== THUMBNAIL =============== */
    .thumbnail-list {
        position: absolute;
        top: 15px;
        right: 15px;
        max-height: 380px;
        width: 160px;
        overflow-y: auto;
        padding: 5px;
        display: flex;
        flex-direction: column;
        gap: 6px;
        background: rgba(0,0,0,0.25);
        border-radius: 10px;
        backdrop-filter: blur(4px);
    }
    .thumbnail-item {
        width: 100%;
        height: 90px;
        object-fit: cover;
        border-radius: 8px;
        opacity: 0.6;
        cursor: pointer;
        transition: 0.2s;
    }
    .thumbnail-item:hover {
        opacity: 1;
        transform: scale(1.05);
    }
    .thumbnail-active {
        border: 3px solid #fff;
        opacity: 1 !important;
    }
</style>

</head>

<body>

<div class="container py-4">

<h2 class="text-center mb-4 fw-bold">DISPLAY ABSENSI HARI INI</h2>

<!-- ===================== SLIDER FOTO ===================== -->
<?php
$folder = "uploads/fotokelas/";
$files = glob($folder . "*.{jpg,jpeg,png}", GLOB_BRACE);
?>



<div class="slider-wrapper">

    <div class="slider-inner">

        <!-- FOTO BESAR -->
        <?php if (!empty($files)) { ?>
            <?php foreach ($files as $i => $foto): ?>
                <img src="<?= $foto ?>" class="slider-img <?= $i == 0 ? 'active' : '' ?>" id="slide<?= $i ?>">
            <?php endforeach; ?>
        <?php } ?>

        <!-- THUMBNAIL -->
        <?php if (!empty($files)) { ?>
        <div class="thumbnail-list">
            <?php foreach ($files as $i => $thumb): ?>
                <img src="<?= $thumb ?>"
                     onclick="goToSlide(<?= $i ?>)"
                     class="thumbnail-item <?= $i == 0 ? 'thumbnail-active' : '' ?>"
                     id="thumb<?= $i ?>">
            <?php endforeach; ?>
        </div>
        <?php } ?>

    </div>
</div>

<?php if (!empty($files)) { ?>
<script>
    let slides = document.querySelectorAll('.slider-img');
    let thumbs = document.querySelectorAll('.thumbnail-item');
    let index = 0;

    function showSlide(i) {
        slides.forEach(s => s.classList.remove('active'));
        thumbs.forEach(t => t.classList.remove('thumbnail-active'));

        slides[i].classList.add('active');
        thumbs[i].classList.add('thumbnail-active');
    }

    function goToSlide(i) {
        index = i;
        showSlide(index);
    }

    setInterval(() => {
        index = (index + 1) % slides.length;
        showSlide(index);
    }, 3000);
</script>
<?php } ?>

<!-- ===================== REKAP ABSENSI ===================== -->
<hr class="my-5">

<div class="text-center mb-4">
    <h3>📊 Rekapitulasi Absensi Hari Ini
    <small>(<?= $tanggal ?>)</small></h3>
</div>

<?php
$sqlRekap = "
    SELECT 
        SUM(status='Hadir') AS hadir,
        SUM(status='Izin') AS izin,
        SUM(status='Sakit') AS sakit,
        SUM(status='Alfa') AS alfa,
        SUM(status='PKL') AS pkl
    FROM absensi
    WHERE tanggal = '$tanggal'
";
$rekap = $conn->query($sqlRekap)->fetch_assoc();

$total = $rekap['hadir'] + $rekap['izin'] + $rekap['sakit'] + $rekap['alfa'] + $rekap['pkl'];
$persen = $total > 0 ? round(($rekap['hadir'] / $total) * 100, 1) : 0;
?>

<div class="row text-center justify-content-center">

<?php
$cards = [
    ['Hadir', 'success', $rekap['hadir']],
    ['Izin', 'warning', $rekap['izin']],
    ['Sakit', 'info', $rekap['sakit']],
    ['Alfa', 'danger', $rekap['alfa']],
    ['PKL', 'primary', $rekap['pkl']],
];

foreach ($cards as $c) {
    echo "
    <div class='col-6 col-md-2 mb-2'>
        <div class='card shadow-sm border-$c[1]'>
            <div class='card-body p-2'>
                <h6 class='text-$c[1] mb-1'>$c[0]</h6>
                <h3 class='m-0 fw-bold'>$c[2]</h3>
            </div>
        </div>
    </div>";
}
?>

<div class="col-6 col-md-2 mb-2">
    <div class='card shadow-sm border-dark'>
        <div class='card-body p-2'>
            <h6 class='text-dark mb-1'>Persentase</h6>
            <h3 class='m-0 fw-bold'><?= $persen ?>%</h3>
        </div>
    </div>
</div>

</div>


<!-- ===================== KELAS BELUM ABSEN ===================== -->
<hr class="my-5">

<div class="text-center mb-4">
    <h3>🚨 Kelas yang Belum Mengirim Absen Hari Ini
    <small>(<?= $tanggal ?>)</small></h3>
</div>

<?php
$sqlBelum = "
    SELECT 
        k.id_kelas,
        k.nama_kelas,
        COUNT(s.id_siswa) AS jumlah_siswa,
        g.nama_guru AS wali_kelas
    FROM tb_kelas k
    LEFT JOIN guru g ON g.id_kelas = k.id_kelas
    JOIN tb_siswa s ON s.id_kelas = k.id_kelas
    WHERE k.id_kelas NOT IN (
        SELECT DISTINCT tb_siswa.id_kelas
        FROM absensi
        JOIN tb_siswa ON tb_siswa.id_siswa = absensi.id_siswa
        WHERE absensi.tanggal = '$tanggal'
    )
    GROUP BY k.id_kelas
    ORDER BY k.nama_kelas ASC
";

$qBelum = $conn->query($sqlBelum);
?>

<div class="table-responsive">
<table class="table table-bordered table-striped bg-white shadow-sm">
    <thead class="table-danger">
        <tr class="text-center">
            <th>No</th>
            <th>Kelas</th>
            <th>Wali Kelas</th>
            <th>Jumlah Siswa</th>
            <th>Status</th>
        </tr>
    </thead>

    <tbody>
    <?php
    if ($qBelum->num_rows > 0) {
        $no = 1;
        while ($row = $qBelum->fetch_assoc()) {
            $wali = $row['wali_kelas'] ? $row['wali_kelas'] : "<i>Tidak terdaftar</i>";

            echo "
                <tr>
                    <td class='text-center fw-bold'>$no</td>
                    <td class='fw-bold'>{$row['nama_kelas']}</td>
                    <td>$wali</td>
                    <td class='text-center'>{$row['jumlah_siswa']}</td>
                    <td class='text-center'>
                        <span class='badge bg-danger'>BELUM ABSEN</span>
                    </td>
                </tr>
            ";
            $no++;
        }
    } else {
        echo "
            <tr>
                <td colspan='5' class='text-center text-success fw-bold'>
                    ✔ Semua kelas sudah mengirim absen hari ini
                </td>
            </tr>
        ";
    }
    ?>
    </tbody>
</table>
</div>

</div>

</body>
</html>

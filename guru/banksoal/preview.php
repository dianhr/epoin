<?php
session_start();
include '../../config/koneksi.php';

if (!isset($_SESSION['id_guru'])) {
    header("Location: ../../login.php");
    exit;
}

if (!isset($_GET['id_paket'])) {
    die("ID Paket tidak ditemukan");
}

$id_paket = (int)$_GET['id_paket'];

$qPaket = mysqli_query($conn,"
    SELECT
        p.*,
        m.nama_mapel,
        j.nama_jurusan
    FROM paket_soal p
    LEFT JOIN mapel m
        ON p.id_mapel=m.id_mapel
    LEFT JOIN jurusan j
        ON m.id_jurusan=j.id_jurusan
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

require_once __DIR__ . '/_layout.php';
$extraHead = <<<'HTML'
<style>
.soal-box { background: #fff; border-radius: 10px; padding: 20px; margin-bottom: 20px; box-shadow: 0 2px 5px rgba(0,0,0,.08); }
.soal-image { max-width: 500px; max-height: 350px; border: 1px solid #ddd; padding: 5px; margin-top: 10px; margin-bottom: 10px; }
.opsi { padding: 8px; border-bottom: 1px dashed #ddd; }
.jawaban { margin-top: 10px; }
@media print {
    .no-print { display: none !important; }
    .soal-box { box-shadow: none; border: 1px solid #ccc; }
}
</style>
HTML;
banksoal_render_layout_start($conn, 'Preview Soal - ' . ($paket['nama_paket'] ?? 'Paket Soal'), $extraHead);
?>

    <div class="card shadow-sm mb-4">

        <div class="card-header bg-primary text-white">

            <div class="d-flex justify-content-between">

                <div>

                    <h4 class="mb-1">

                        <?= htmlspecialchars($paket['nama_paket']); ?>

                    </h4>

                    <small>

                        <?= htmlspecialchars($paket['nama_mapel']); ?>

                        <?php if(!empty($paket['nama_jurusan'])): ?>

                            -
                            <?= htmlspecialchars($paket['nama_jurusan']); ?>

                        <?php endif; ?>

                    </small>

                </div>

                <div class="no-print">

                    <a href="soal.php?id_paket=<?= $id_paket; ?>"
                       class="btn btn-light btn-sm">

                        <i class="fas fa-arrow-left"></i>
                        Kembali

                    </a>

                    <button
                        onclick="window.print()"
                        class="btn btn-success btn-sm">

                        <i class="fas fa-print"></i>
                        Cetak

                    </button>

                </div>

            </div>

        </div>

        <div class="card-body">

            <div class="row">

                <div class="col-md-3">

                    <div class="alert alert-info">

                        <strong>Jumlah Soal</strong>

                        <h3><?= $total_soal; ?></h3>

                    </div>

                </div>

                <div class="col-md-3">

                    <div class="alert alert-success">

                        <strong>Semester</strong>

                        <h3><?= $paket['semester']; ?></h3>

                    </div>

                </div>

                <div class="col-md-3">

                    <div class="alert alert-warning">

                        <strong>Status</strong>

                        <h5><?= strtoupper($paket['status']); ?></h5>

                    </div>

                </div>

                <div class="col-md-3">

                    <div class="alert alert-secondary">

                        <strong>Dibuat</strong>

                        <h6>

                            <?= date(
                                'd-m-Y',
                                strtotime($paket['created_at'])
                            ); ?>

                        </h6>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <?php
    mysqli_data_seek($qSoal,0);

    while($soal = mysqli_fetch_assoc($qSoal)):
    ?>

    <div class="soal-box">

        <h5>

            <?= $soal['nomor']; ?>.

            <?= nl2br(htmlspecialchars($soal['pertanyaan'])); ?>

        </h5>

        <?php if(!empty($soal['gambar'])): ?>

            <div>

                <img
                    src="../../assets/uploads/soal/<?= $soal['gambar']; ?>"
                    class="img-fluid soal-image">

            </div>

        <?php endif; ?>

        <?php if($soal['tipe_soal']=='multichoice'): ?>

            <?php foreach (['A' => 'a', 'B' => 'b', 'C' => 'c', 'D' => 'd', 'E' => 'e'] as $h => $k):
                $teksOpsi = (string)($soal['opsi_' . $k] ?? '');
                $gbrOpsi  = trim((string)($soal['gambar_' . $k] ?? ''));
                if (trim($teksOpsi) === '' && $gbrOpsi === '') continue;
            ?>
            <div class="opsi">
                <strong><?= $h ?>.</strong>
                <?= nl2br(htmlspecialchars($teksOpsi)); ?>
                <?php if ($gbrOpsi !== '' && file_exists("../../assets/uploads/soal/" . $gbrOpsi)): ?>
                    <div class="mt-2">
                        <img src="../../assets/uploads/soal/<?= htmlspecialchars($gbrOpsi); ?>"
                             alt="Gambar Opsi <?= $h ?>"
                             class="img-fluid rounded border"
                             style="max-height:200px; background:#fff; padding:3px;">
                    </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>

            <div class="jawaban alert alert-success mt-3">

                <strong>Jawaban Benar:</strong>

                <?= $soal['jawaban']; ?>

            </div>

        <?php elseif($soal['tipe_soal']=='truefalse'): ?>

            <div class="opsi">
                <strong>Benar</strong>
            </div>

            <div class="opsi">
                <strong>Salah</strong>
            </div>

            <div class="jawaban alert alert-success mt-3">

                <strong>Jawaban:</strong>

                <?= $soal['jawaban']; ?>

            </div>

        <?php else: ?>

            <div class="alert alert-secondary mt-3">

                Soal Essay

            </div>

        <?php endif; ?>

        <div class="mt-3">

            <small class="text-muted">

                Tipe:
                <?= ucfirst($soal['tipe_soal']); ?>

                |

                Skor:
                <?= $soal['skor']; ?>

            </small>

        </div>

    </div>

    <?php endwhile; ?>

<?php banksoal_render_layout_end(); ?>
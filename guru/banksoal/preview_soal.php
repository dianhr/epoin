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

$qSoal = mysqli_query($conn, "
    SELECT s.*, p.nama_paket, p.semester, p.status, p.created_at,
           m.nama_mapel, j.nama_jurusan
    FROM soal s
    LEFT JOIN paket_soal p ON s.id_paket = p.id_paket
    LEFT JOIN mapel m ON p.id_mapel = m.id_mapel
    LEFT JOIN jurusan j ON m.id_jurusan = j.id_jurusan
    WHERE s.id_soal = '$id_soal'
");

$soal = mysqli_fetch_assoc($qSoal);

if (!$soal) {
    die("Soal tidak ditemukan");
}

$id_paket = (int)$soal['id_paket'];

require_once __DIR__ . '/_layout.php';
$extraHead = <<<'HTML'
<style>
.info-paket { background: #fff; border-radius: 10px; padding: 15px 20px; margin-bottom: 20px; box-shadow: 0 2px 5px rgba(0,0,0,.08); }
.soal-box { background: #fff; border-radius: 10px; padding: 25px; margin-bottom: 20px; box-shadow: 0 2px 5px rgba(0,0,0,.08); }
.pertanyaan { font-size: 17px; line-height: 1.6; margin-bottom: 20px; }
.soal-image { max-width: 500px; max-height: 350px; border: 1px solid #ddd; padding: 5px; margin: 10px 0; border-radius: 6px; }
.opsi { padding: 12px 15px; border: 1px solid #e0e0e0; border-radius: 8px; margin-bottom: 10px; background: #fafafa; transition: all 0.2s; }
.opsi-benar { background: #d4edda; border-color: #28a745; font-weight: bold; }
.opsi-benar::after { content: " \f00c"; font-family: "Font Awesome 6 Free"; font-weight: 900; color: #28a745; margin-left: 10px; }
.opsi-label { display: inline-block; width: 30px; height: 30px; line-height: 30px; text-align: center; background: #0d6efd; color: #fff; border-radius: 50%; font-weight: bold; margin-right: 10px; }
.opsi-benar .opsi-label { background: #28a745; }
.jawaban-box { background: #d4edda; border: 1px solid #c3e6cb; border-radius: 8px; padding: 15px; margin-top: 20px; }
@media print {
    .no-print { display: none !important; }
    .soal-box, .info-paket { box-shadow: none; border: 1px solid #ccc; }
}
</style>
HTML;
banksoal_render_layout_start($conn, 'Preview Soal', $extraHead);
?>

    <div class="info-paket">

        <div class="d-flex justify-content-between align-items-center flex-wrap">

            <div>

                <h5 class="mb-1">

                    <i class="fas fa-folder-open text-primary"></i>

                    <?= htmlspecialchars($soal['nama_paket']); ?>

                </h5>

                <small class="text-muted">

                    <?= htmlspecialchars($soal['nama_mapel'] ?? '-'); ?>

                    <?php if(!empty($soal['nama_jurusan'])): ?>

                        - <?= htmlspecialchars($soal['nama_jurusan']); ?>

                    <?php endif; ?>

                    | Semester: <?= htmlspecialchars($soal['semester'] ?? '-'); ?>

                    | Tipe: <?= ucfirst($soal['tipe_soal']); ?>

                </small>

            </div>

            <div class="no-print">

                <a href="soal.php?id_paket=<?= $id_paket; ?>"
                   class="btn btn-secondary btn-sm">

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

    <div class="soal-box">

        <div class="mb-3">

            <span class="badge bg-primary">
                Nomor <?= $soal['nomor']; ?>
            </span>

            <span class="badge bg-info">
                Skor: <?= $soal['skor']; ?>
            </span>

        </div>

        <div class="pertanyaan">

            <?= nl2br(htmlspecialchars_decode($soal['pertanyaan'])); ?>

        </div>

        <?php if(!empty($soal['gambar'])): ?>

            <div class="text-center my-3">

                <?php $gambar_path = "../../assets/uploads/soal/" . $soal['gambar']; ?>

                <?php if(file_exists($gambar_path)): ?>

                    <img
                        src="<?= $gambar_path ?>"
                        class="soal-image img-fluid"
                        alt="Gambar Soal">

                <?php else: ?>

                    <div class="alert alert-warning">
                        File gambar tidak ditemukan di server.
                    </div>

                <?php endif; ?>

            </div>

        <?php endif; ?>

        <?php if($soal['tipe_soal'] == 'multichoice'): ?>

            <div class="mt-4">

                <h6 class="mb-3">
                    <i class="fas fa-list-ol"></i>
                    Pilihan Jawaban:
                </h6>

                <?php
                $opsi_data = [
                    'A' => ['text' => $soal['opsi_a'] ?? '', 'img' => $soal['gambar_a'] ?? ''],
                    'B' => ['text' => $soal['opsi_b'] ?? '', 'img' => $soal['gambar_b'] ?? ''],
                    'C' => ['text' => $soal['opsi_c'] ?? '', 'img' => $soal['gambar_c'] ?? ''],
                    'D' => ['text' => $soal['opsi_d'] ?? '', 'img' => $soal['gambar_d'] ?? ''],
                    'E' => ['text' => $soal['opsi_e'] ?? '', 'img' => $soal['gambar_e'] ?? ''],
                ];

                $jawaban_benar = strtoupper(trim($soal['jawaban']));

                foreach($opsi_data as $key => $item):
                    $val = (string)$item['text'];
                    $imgFile = trim((string)$item['img']);
                    if (trim($val) === '' && $imgFile === '') continue;
                    $is_benar = ($key === $jawaban_benar);
                ?>

                    <div class="opsi <?= $is_benar ? 'opsi-benar' : ''; ?>">

                        <span class="opsi-label"><?= $key; ?></span>

                        <?= nl2br(htmlspecialchars_decode($val)); ?>

                        <?php if ($imgFile !== '' && file_exists("../../assets/uploads/soal/" . $imgFile)): ?>
                            <div class="mt-2 ms-5">
                                <img src="../../assets/uploads/soal/<?= htmlspecialchars($imgFile); ?>"
                                     alt="Gambar Opsi <?= $key; ?>"
                                     class="img-fluid rounded border"
                                     style="max-height:220px; background:#fff; padding:3px;">
                            </div>
                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

            <div class="jawaban-box">

                <i class="fas fa-check-circle text-success"></i>

                <strong>Jawaban Benar:</strong>

                <span class="badge bg-success ms-2" style="font-size:16px;">
                    <?= htmlspecialchars($soal['jawaban']); ?>
                </span>

            </div>

        <?php elseif($soal['tipe_soal'] == 'truefalse'): ?>

            <div class="mt-4">

                <h6 class="mb-3">
                    <i class="fas fa-list-ol"></i>
                    Pilihan Jawaban:
                </h6>

                <?php
                $tf_opsi = ['Benar', 'Salah'];
                $jawaban_tf = strtolower(trim($soal['jawaban']));
                $jawaban_tf_teks = ($jawaban_tf == 'true' || $jawaban_tf == 'benar' || $jawaban_tf == '1') ? 'Benar' : 'Salah';
                ?>

                <?php foreach($tf_opsi as $tf): ?>

                    <div class="opsi <?= ($tf === $jawaban_tf_teks) ? 'opsi-benar' : ''; ?>">

                        <span class="opsi-label">
                            <i class="fas fa-<?= ($tf === 'Benar') ? 'check' : 'times'; ?>"></i>
                        </span>

                        <?= $tf; ?>

                    </div>

                <?php endforeach; ?>

            </div>

            <div class="jawaban-box">

                <i class="fas fa-check-circle text-success"></i>

                <strong>Jawaban:</strong>

                <span class="badge bg-success ms-2" style="font-size:16px;">
                    <?= htmlspecialchars($soal['jawaban']); ?>
                </span>

            </div>

        <?php else: ?>

            <div class="jawaban-box">

                <i class="fas fa-info-circle text-primary"></i>

                <strong>Soal Essay</strong>

                <p class="mb-0 mt-2">
                    Jawaban akan dinilai secara manual oleh guru.
                </p>

            </div>

        <?php endif; ?>

        <hr class="mt-4">

        <div class="d-flex justify-content-between no-print">

            <a href="soal.php?id_paket=<?= $id_paket; ?>"
               class="btn btn-secondary">

                <i class="fas fa-arrow-left"></i>
                Kembali ke Daftar Soal

            </a>

            <div>

                <a href="edit_soal.php?id_soal=<?= $id_soal; ?>"
                   class="btn btn-warning">

                    <i class="fas fa-edit"></i>
                    Edit Soal

                </a>

            </div>

        </div>

    </div>

<?php banksoal_render_layout_end(); ?>

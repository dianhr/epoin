<?php
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_akses.php';

if (!isset($_SESSION['id_guru'])) {
    header("Location: ../../login.php");
    exit;
}

$id_guru = (int)$_SESSION['id_guru'];

if (!isset($_GET['id_paket'])) {
    die("ID Paket tidak ditemukan");
}

$id_paket = (int)$_GET['id_paket'];

if (!banksoal_can_access_paket($conn, $id_paket, $id_guru)) {
    die("Anda tidak memiliki akses ke paket soal ini (hanya pembuat atau guru mata pelajaran yang sama).");
}

$qPaket = mysqli_query($conn, "
    SELECT
        p.*,
        m.nama_mapel,
        j.nama_jurusan
    FROM paket_soal p
    LEFT JOIN mapel m
        ON p.id_mapel = m.id_mapel
    LEFT JOIN jurusan j
        ON m.id_jurusan = j.id_jurusan
    WHERE p.id_paket = '$id_paket'
");

$paket = mysqli_fetch_assoc($qPaket);

if (!$paket) {
    die("Paket soal tidak ditemukan");
}

$qJumlah = mysqli_query($conn, "
    SELECT COUNT(*) as total
    FROM soal
    WHERE id_paket = '$id_paket'
");

$jumlah = mysqli_fetch_assoc($qJumlah);

$qSoal = mysqli_query($conn, "
    SELECT *
    FROM soal
    WHERE id_paket = '$id_paket'
    ORDER BY nomor ASC
");

// =====================
// BULK DELETE HANDLER
// =====================
$bulk_msg = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_delete'])) {

    $ids = $_POST['id_soal'] ?? [];

    if (!is_array($ids) || count($ids) === 0) {
        $bulk_msg = '<div class="alert alert-warning">Tidak ada soal yang dipilih.</div>';
    } else {

        // Sanitize & cast to int
        $ids = array_map('intval', $ids);
        $ids = array_filter($ids, function($v){ return $v > 0; });

        if (count($ids) === 0) {
            $bulk_msg = '<div class="alert alert-warning">Tidak ada soal yang dipilih.</div>';
        } else {

            // Ambil gambar milik id_paket ini saja (keamanan tambahan)
            $idList = implode(',', $ids);
            $qImg = mysqli_query($conn, "
                SELECT gambar
                FROM soal
                WHERE id_paket = '$id_paket'
                  AND id_soal IN ($idList)
            ");

            $hapusGambar = 0;
            $gagalHapusGambar = 0;

            if ($qImg) {
                while ($r = mysqli_fetch_assoc($qImg)) {
                    if (!empty($r['gambar'])) {
                        $file = "../../assets/uploads/soal/" . $r['gambar'];
                        if (file_exists($file)) {
                            if (@unlink($file)) {
                                $hapusGambar++;
                            } else {
                                $gagalHapusGambar++;
                            }
                        }
                    }
                }
            }

            $sqlDel = "
                DELETE FROM soal
                WHERE id_paket = '$id_paket'
                  AND id_soal IN ($idList)
            ";

            if (mysqli_query($conn, $sqlDel)) {
                $affected = mysqli_affected_rows($conn);
                $bulk_msg = '<div class="alert alert-success">'
                    . "Berhasil menghapus <strong>$affected</strong> soal"
                    . ($hapusGambar ? " dan $hapusGambar gambar terkait" : "")
                    . '.</div>';
            } else {
                $bulk_msg = '<div class="alert alert-danger">Gagal menghapus soal: '
                    . htmlspecialchars(mysqli_error($conn)) . '</div>';
            }
        }
    }
}

require_once __DIR__ . '/_layout.php';
$extraHead = <<<'HTML'
<style>
.card { border: none; }
.table td { vertical-align: middle; }
.thumb { width: 80px; height: 60px; object-fit: cover; border-radius: 6px; border: 1px solid #ddd; }
.soal-text { max-width: 600px; }
.badge-tipe { font-size: 12px; }
</style>
HTML;
banksoal_render_layout_start($conn, 'Bank Soal - ' . ($paket['nama_paket'] ?? 'Daftar Soal'), $extraHead);
?>

    <div class="card shadow-sm">

        <div class="card-header bg-primary text-white">

            <div class="d-flex justify-content-between align-items-center">

                <div>

                    <h4 class="mb-1">

                        <i class="fas fa-folder-open"></i>

                        <?= htmlspecialchars($paket['nama_paket']); ?>

                    </h4>

                    <small>

                        <?= htmlspecialchars($paket['nama_mapel']); ?>

                        <?php if(!empty($paket['nama_jurusan'])) : ?>

                            -
                            <?= htmlspecialchars($paket['nama_jurusan']); ?>

                        <?php endif; ?>

                    </small>

                </div>

                <div>

                    <a href="index.php"
                       class="btn btn-light btn-sm">

                        <i class="fas fa-arrow-left"></i>
                        Kembali

                    </a>

                    <a href="tambah_soal.php?id_paket=<?= $id_paket; ?>"
                       class="btn btn-success btn-sm">

                        <i class="fas fa-plus"></i>
                        Tambah Soal

                    </a>
                    <div class="btn-group">
                        <a href="import_soal.php?id_paket=<?= $id_paket ?>"
                           class="btn btn-primary btn-sm">
                            <i class="fas fa-file-import"></i>
                            Import Soal
                        </a>
                        <button type="button" class="btn btn-primary btn-sm dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="visually-hidden">Pilih Format</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="import_soal.php?id_paket=<?= $id_paket ?>&format=blackboard"><i class="fas fa-file-archive text-warning me-2"></i>Import Blackboard (ZIP)</a></li>
                            <li><a class="dropdown-item" href="import_soal.php?id_paket=<?= $id_paket ?>&format=txt"><i class="fas fa-file-alt text-primary me-2"></i>Import TXT (Bintang / Aiken)</a></li>
                            <li><a class="dropdown-item" href="import_soal.php?id_paket=<?= $id_paket ?>&format=moodle"><i class="fas fa-file-code text-success me-2"></i>Import XML Moodle</a></li>
                        </ul>
                    </div>

                    <a href="preview.php?id_paket=<?= $id_paket; ?>"
                       class="btn btn-info btn-sm">

                        <i class="fas fa-eye"></i>
                        Preview

                    </a>

                    <a href="analisis_butir.php?id_paket=<?= $id_paket; ?>"
                       class="btn btn-success btn-sm"
                       title="Analisis Butir Soal Seluruh Paket">

                        <i class="fas fa-chart-bar"></i>
                        Analisis Butir

                    </a>

                    <a href="export_xml.php?id_paket=<?= $id_paket; ?>"
                       class="btn btn-warning btn-sm">

                        <i class="fas fa-file-code"></i>
                        Export XML

                    </a>

                </div>

            </div>

        </div>

        <div class="card-body">

            <div class="row mb-3">

                <div class="col-md-3">

                    <div class="alert alert-primary mb-0">

                        <strong>Jumlah Soal</strong>

                        <h3 class="mb-0">
                            <?= $jumlah['total']; ?>
                        </h3>

                    </div>

                </div>

                <div class="col-md-3">

                    <div class="alert alert-success mb-0">

                        <strong>Semester</strong>

                        <h3 class="mb-0">
                            <?= $paket['semester']; ?>
                        </h3>

                    </div>

                </div>

                <div class="col-md-3">

                    <div class="alert alert-warning mb-0">

                        <strong>Status</strong>

                        <h5 class="mb-0 mt-2">

                            <?= strtoupper($paket['status']); ?>

                        </h5>

                    </div>

                </div>

                <div class="col-md-3">

                    <div class="alert alert-secondary mb-0">

                        <strong>Dibuat</strong>

                        <h6 class="mb-0 mt-2">

                            <?= date('d-m-Y', strtotime($paket['created_at'])); ?>

                        </h6>

                    </div>

                </div>

            </div>

            <?= $bulk_msg ?>

            <form method="post" id="formBulk" onsubmit="return confirmBulkDelete();">
            <input type="hidden" name="bulk_delete" value="1">

            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="checkAll">
                    <label class="form-check-label" for="checkAll">
                        Pilih Semua
                    </label>
                </div>

                <div>
                    <span id="selectedCount" class="me-2 text-muted">0 dipilih</span>
                    <button
                        type="submit"
                        class="btn btn-danger btn-sm"
                        id="btnBulkDelete"
                        disabled>

                        <i class="fas fa-trash"></i>
                        Hapus Terpilih
                    </button>
                </div>

            </div>

            <div class="table-responsive">

                <table class="table table-bordered table-hover">

                    <thead class="table-dark">

                    <tr>

                        <th width="40" class="text-center">
                            <i class="fas fa-check-square"></i>
                        </th>

                        <th width="60">No</th>

                        <th width="120">Tipe</th>

                        <th>Pertanyaan</th>

                        <th width="80">Jawaban</th>

                        <th width="120">Gambar</th>

                        <th width="190" class="text-center">Aksi</th>

                    </tr>

                    </thead>

                    <tbody>

                    <?php if(mysqli_num_rows($qSoal) > 0): ?>

                        <?php while($s = mysqli_fetch_assoc($qSoal)): ?>

                            <tr>

                                <td class="text-center">
                                    <input
                                        type="checkbox"
                                        class="form-check-input row-check"
                                        name="id_soal[]"
                                        value="<?= (int)$s['id_soal']; ?>">
                                </td>

                                <td>
                                    <?= $s['nomor']; ?>
                                </td>

                                <td>

                                    <?php
                                    switch($s['tipe_soal']){

                                        case 'multichoice':
                                            echo '<span class="badge bg-primary badge-tipe">Pilihan Ganda</span>';
                                            break;

                                        case 'truefalse':
                                            echo '<span class="badge bg-success badge-tipe">True False</span>';
                                            break;

                                        case 'essay':
                                            echo '<span class="badge bg-warning text-dark badge-tipe">Essay</span>';
                                            break;

                                        default:
                                            echo $s['tipe_soal'];
                                    }
                                    ?>

                                </td>

                                <td class="soal-text">

                                    <?php

                                    $teks = strip_tags($s['pertanyaan']);

                                    if(strlen($teks) > 180){

                                        echo htmlspecialchars(substr($teks,0,180)).'...';

                                    }else{

                                        echo htmlspecialchars($teks);

                                    }

                                    ?>

                                </td>

                                <td>

                                    <span class="badge bg-success">

                                        <?= htmlspecialchars($s['jawaban']); ?>

                                    </span>

                                </td>

                                <td>

                                    <?php if(!empty($s['gambar'])) : ?>
                                        <?php $gambar_path = "../../assets/uploads/soal/" . $s['gambar']; ?>
                                        <?php if(file_exists($gambar_path)): ?>
                                            <a href="<?= $gambar_path ?>"
                                               target="_blank">
                                                <img
                                                    src="<?= $gambar_path ?>"
                                                    class="thumb">
                                            </a>
                                        <?php else: ?>
                                            <span class="badge bg-danger">
                                                File Tidak Ditemukan
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">
                                            Tidak Ada
                                        </span>
                                    <?php endif; ?>

                                </td>

                                <td class="text-center text-nowrap">
                                    <div class="d-inline-flex flex-nowrap align-items-center gap-1">
                                        <a href="analisis_butir.php?id_soal=<?= (int)$s['id_soal']; ?>&id_paket=<?= (int)$id_paket; ?>"
                                           class="btn btn-success btn-sm"
                                           title="Analisis Butir Soal">
                                            <i class="fas fa-chart-bar"></i>
                                        </a>

                                        <a href="preview_soal.php?id_soal=<?= (int)$s['id_soal']; ?>"
                                           class="btn btn-info btn-sm"
                                           title="Preview Soal">
                                            <i class="fas fa-eye"></i>
                                        </a>

                                        <a href="edit_soal.php?id_soal=<?= (int)$s['id_soal']; ?>"
                                           class="btn btn-warning btn-sm"
                                           title="Edit Soal">
                                            <i class="fas fa-edit"></i>
                                        </a>

                                        <a href="hapus_soal.php?id_soal=<?= (int)$s['id_soal']; ?>&id_paket=<?= (int)$id_paket; ?>"
                                           class="btn btn-danger btn-sm"
                                           onclick="return confirm('Yakin ingin menghapus soal ini?')"
                                           title="Hapus Soal">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="7" class="text-center">

                                <div class="py-4">

                                    <i class="fas fa-question-circle fa-3x text-secondary mb-3"></i>

                                    <h5>Belum Ada Soal</h5>

                                    <p class="text-muted">

                                        Silakan tambahkan soal pertama untuk paket ini.

                                    </p>

                                    <a href="tambah_soal.php?id_paket=<?= $id_paket; ?>"
                                       class="btn btn-success">

                                        <i class="fas fa-plus"></i>
                                        Tambah Soal

                                    </a>

                                </div>

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            </form>

        </div>

    </div>

<script>
(function(){
    var checkAll  = document.getElementById('checkAll');
    var rowChecks = document.querySelectorAll('.row-check');
    var btn       = document.getElementById('btnBulkDelete');
    var counter   = document.getElementById('selectedCount');

    function updateUi(){
        var n = 0;
        rowChecks.forEach(function(c){ if (c.checked) n++; });
        if (counter) counter.textContent = n + ' dipilih';
        if (btn) btn.disabled = (n === 0);
        if (checkAll) {
            checkAll.checked = (n === rowChecks.length && rowChecks.length > 0);
            checkAll.indeterminate = (n > 0 && n < rowChecks.length);
        }
    }

    if (checkAll) {
        checkAll.addEventListener('change', function(){
            rowChecks.forEach(function(c){ c.checked = checkAll.checked; });
            updateUi();
        });
    }

    rowChecks.forEach(function(c){
        c.addEventListener('change', updateUi);
    });

    updateUi();
})();

function confirmBulkDelete(){
    var n = document.querySelectorAll('.row-check:checked').length;
    if (n === 0) {
        alert('Pilih minimal satu soal untuk dihapus.');
        return false;
    }
    return confirm('Yakin ingin menghapus ' + n + ' soal yang dipilih? Tindakan ini tidak dapat dibatalkan.');
}
</script>

<?php banksoal_render_layout_end(); ?>

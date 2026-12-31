<?php
require_once __DIR__ . '/_auth.php';
hubin_require_auth();
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/_layout.php';

hubin_render_layout_start('Kotak Saran Siswa — Hubin', 'kotak_saran.php');
?>
<div class="container-fluid px-0">
    <?php
    $saran_unit_key     = 'hubin';
    $saran_api_url      = '../ajax/kotak_saran_unit.php';
    $saran_refresh_mode = 'reload';
    include __DIR__ . '/../includes/kotak_saran_unit_view.php';
    ?>
</div>
<?php
$ksJsVer = @filemtime(__DIR__ . '/../assets/js/kotak-saran-unit.js') ?: time();
hubin_render_layout_end('<script src="../assets/js/kotak-saran-unit.js?v=' . $ksJsVer . '"></script>');

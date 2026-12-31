<?php
date_default_timezone_set('Asia/Jakarta');
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

tu_require_auth();
tu_ensure_tables($conn);

$id_siswa = (int)($_GET['id'] ?? 0);
if ($id_siswa <= 0) {
    header('Location: data_induk.php');
    exit;
}

// Ambil data utama siswa + kelas + jurusan
$stmt = $conn->prepare("
    SELECT s.*, k.nama_kelas, j.nama_jurusan
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
    WHERE s.id_siswa = ?
    LIMIT 1
");
$stmt->bind_param('i', $id_siswa);
$stmt->execute();
$siswa = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$siswa) {
    header('Location: data_induk.php');
    exit;
}

// Ambil data lengkap dari dapodik_siswa (prioritas: NISN -> NIPD/NIS -> Nama, ambil data terbaru)
$dapodik = [];
$dapodik_match_by = '';
$nisVal  = trim((string)($siswa['nis'] ?? ''));
$nisnVal = trim((string)($siswa['nisn'] ?? ''));
$namaVal = trim((string)($siswa['nama_siswa'] ?? ''));

if ($nisnVal !== '') {
    $stD = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE TRIM(nisn) = ? ORDER BY updated_at DESC, id_dapodik DESC LIMIT 1");
    if ($stD) {
        $stD->bind_param('s', $nisnVal);
        if ($stD->execute() && ($rD = $stD->get_result()->fetch_assoc())) {
            $dapodik = $rD;
            $dapodik_match_by = 'NISN';
        }
        $stD->close();
    }
}
if (empty($dapodik) && $nisVal !== '') {
    $stD = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE TRIM(nipd) = ? ORDER BY updated_at DESC, id_dapodik DESC LIMIT 1");
    if ($stD) {
        $stD->bind_param('s', $nisVal);
        if ($stD->execute() && ($rD = $stD->get_result()->fetch_assoc())) {
            $dapodik = $rD;
            $dapodik_match_by = 'NIPD/NIS';
        }
        $stD->close();
    }
}
if (empty($dapodik) && $namaVal !== '') {
    $stD = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE LOWER(TRIM(nama)) = LOWER(?) ORDER BY updated_at DESC, id_dapodik DESC LIMIT 1");
    if ($stD) {
        $stD->bind_param('s', $namaVal);
        if ($stD->execute() && ($rD = $stD->get_result()->fetch_assoc())) {
            $dapodik = $rD;
            $dapodik_match_by = 'Nama';
        }
        $stD->close();
    }
}

$tu_val = function ($v, $default = '-') {
    $s = trim((string)($v ?? ''));
    return ($s === '' || $s === '-') ? $default : $s;
};

// Susun alamat lengkap dari dapodik_siswa / tb_siswa (tanpa duplikasi prefix Desa/Kel. / Kec. / Dusun)
$alamatParts = [];
$jalan = trim((string)($dapodik['alamat_jalan'] ?? ''));
if ($jalan !== '' && $jalan !== '-') {
    $alamatParts[] = $jalan;
} elseif (!empty($siswa['alamat']) && trim((string)$siswa['alamat']) !== '-') {
    $alamatParts[] = trim((string)$siswa['alamat']);
}
$rtVal = trim((string)($dapodik['rt'] ?? ''));
$rwVal = trim((string)($dapodik['rw'] ?? ''));
$rtRw = [];
if ($rtVal !== '' && $rtVal !== '0' && $rtVal !== '-') $rtRw[] = 'RT ' . $rtVal;
if ($rwVal !== '' && $rwVal !== '0' && $rwVal !== '-') $rtRw[] = 'RW ' . $rwVal;
if (!empty($rtRw)) $alamatParts[] = implode('/', $rtRw);

$dusunVal = trim((string)($dapodik['dusun'] ?? ''));
if ($dusunVal !== '' && $dusunVal !== '-') {
    $alamatParts[] = preg_match('/^(dusun|dsn\.?)\b/i', $dusunVal) ? $dusunVal : ('Dusun ' . $dusunVal);
}
$kelVal = trim((string)($dapodik['kelurahan'] ?? ''));
if ($kelVal !== '' && $kelVal !== '-') {
    $alamatParts[] = preg_match('/^(desa|kel\.?|desa\/kel\.?)\b/i', $kelVal) ? $kelVal : ('Desa/Kel. ' . $kelVal);
}
$kecVal = trim((string)($dapodik['kecamatan'] ?? ''));
if ($kecVal !== '' && $kecVal !== '-') {
    $alamatParts[] = preg_match('/^kec\.?\b/i', $kecVal) ? $kecVal : ('Kec. ' . $kecVal);
}
$kodePosVal = trim((string)($dapodik['kode_pos'] ?? ''));
if ($kodePosVal !== '' && $kodePosVal !== '-' && $kodePosVal !== '0') {
    $alamatParts[] = 'Kode Pos ' . $kodePosVal;
}
$alamat_lengkap = !empty($alamatParts) ? implode(', ', $alamatParts) : '-';

// Ambil nilai semua semester (1 s/d 6) dari tb_leger_nilai
$nilai_mapel = [];
$sem_totals = [1 => ['sum' => 0, 'cnt' => 0], 2 => ['sum' => 0, 'cnt' => 0], 3 => ['sum' => 0, 'cnt' => 0], 4 => ['sum' => 0, 'cnt' => 0], 5 => ['sum' => 0, 'cnt' => 0], 6 => ['sum' => 0, 'cnt' => 0]];
$stN = @$conn->prepare("
    SELECT ln.id_pelajaran, m.nama_mapel, ln.semester, ln.nilai, ln.tahun_pelajaran
    FROM tb_leger_nilai ln
    JOIN mapel m ON m.id_mapel = ln.id_pelajaran
    WHERE ln.id_siswa = ?
    ORDER BY m.nama_mapel ASC, ln.semester ASC, ln.id_leger DESC
");
if ($stN) {
    $stN->bind_param('i', $id_siswa);
    if ($stN->execute()) {
        $resN = $stN->get_result();
        while ($rn = $resN->fetch_assoc()) {
            $mid = (int)$rn['id_pelajaran'];
            $sem = (int)$rn['semester'];
            if ($sem < 1 || $sem > 6) continue;
            if (!isset($nilai_mapel[$mid])) {
                $nilai_mapel[$mid] = [
                    'nama_mapel' => $rn['nama_mapel'],
                    'sem'        => [1 => null, 2 => null, 3 => null, 4 => null, 5 => null, 6 => null],
                ];
            }
            if ($nilai_mapel[$mid]['sem'][$sem] === null && $rn['nilai'] !== null && $rn['nilai'] !== '') {
                $val = (float)$rn['nilai'];
                $nilai_mapel[$mid]['sem'][$sem] = $val;
                $sem_totals[$sem]['sum'] += $val;
                $sem_totals[$sem]['cnt']++;
            }
        }
    }
    $stN->close();
}

// Ambil riwayat PKL siswa jika ada
$pkl_rows = [];
$stPkl = @$conn->prepare("
    SELECT dp.mulai, dp.akhir, dp.nilai_pkl, dp.catatan_pkl, p.nama_perusahaan, g.nama_guru
    FROM data_pkl dp
    LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan
    LEFT JOIN guru g ON g.id_guru = dp.id_guru
    WHERE dp.id_siswa = ?
    ORDER BY dp.mulai DESC
");
if ($stPkl) {
    $stPkl->bind_param('i', $id_siswa);
    if ($stPkl->execute()) {
        $resPkl = $stPkl->get_result();
        while ($rp = $resPkl->fetch_assoc()) $pkl_rows[] = $rp;
    }
    $stPkl->close();
}

$jk_raw = strtoupper(trim((string)($dapodik['jenis_kelamin'] ?? $siswa['jenis_kelamin'] ?? '')));
$jk_label = ($jk_raw === 'L' || $jk_raw === 'LAKI-LAKI') ? 'Laki-laki' : (($jk_raw === 'P' || $jk_raw === 'PEREMPUAN') ? 'Perempuan' : ($jk_raw ?: '-'));
$tempat_lahir = $tu_val($dapodik['tempat_lahir'] ?? ($siswa['tempat_lahir'] ?? ''));
$tgl_lahir = !empty($dapodik['tanggal_lahir']) ? tu_tgl_indo($dapodik['tanggal_lahir']) : (!empty($siswa['tanggal_lahir']) ? tu_tgl_indo($siswa['tanggal_lahir']) : '-');
$foto_exists = !empty($siswa['foto_siswa']) && file_exists(__DIR__ . '/../../' . $siswa['foto_siswa']);

// Data tambahan dari hasil upload DAPODIK (dashboard/settings.php)
$has_dapodik       = !empty($dapodik);
$dp_nipd           = $tu_val($dapodik['nipd'] ?? ($siswa['nis'] ?? ''));
$dp_nisn           = $tu_val($dapodik['nisn'] ?? ($siswa['nisn'] ?? ''));
$dp_nik            = $tu_val($dapodik['nik'] ?? '');
$dp_agama          = $tu_val($dapodik['agama'] ?? ($siswa['agama'] ?? ''));
$dp_rombel         = $tu_val($dapodik['kelas_rombel'] ?? ($dapodik['rombel'] ?? ''));
$dp_tahun_ajaran   = $tu_val($dapodik['tahun_ajaran'] ?? '');
$dp_sekolah_asal   = $tu_val($dapodik['sekolah_asal'] ?? '');
$dp_anak_ke        = (isset($dapodik['anak_ke']) && $dapodik['anak_ke'] !== null && $dapodik['anak_ke'] !== '') ? (string)(int)$dapodik['anak_ke'] : '-';
$dp_berat_badan    = (isset($dapodik['berat_badan']) && is_numeric($dapodik['berat_badan']) && (float)$dapodik['berat_badan'] > 0) ? rtrim(rtrim(number_format((float)$dapodik['berat_badan'], 2, '.', ''), '0'), '.') . ' kg' : '-';
$dp_tinggi_badan   = (isset($dapodik['tinggi_badan']) && is_numeric($dapodik['tinggi_badan']) && (float)$dapodik['tinggi_badan'] > 0) ? rtrim(rtrim(number_format((float)$dapodik['tinggi_badan'], 2, '.', ''), '0'), '.') . ' cm' : '-';
$dp_lintang        = (isset($dapodik['lintang']) && is_numeric($dapodik['lintang'])) ? (float)$dapodik['lintang'] : 0.0;
$dp_bujur          = (isset($dapodik['bujur']) && is_numeric($dapodik['bujur'])) ? (float)$dapodik['bujur'] : 0.0;
$dp_has_coord      = ($dp_lintang != 0.0 && $dp_bujur != 0.0);
$dp_penerima_kip   = !empty($dapodik['penerima_kip']) && (int)$dapodik['penerima_kip'] === 1;
$dp_layak_pip      = !empty($dapodik['layak_pip']) && (int)$dapodik['layak_pip'] === 1;
$dp_no_kks         = $tu_val($dapodik['no_kks'] ?? '');
if ($dp_no_kks === '0') $dp_no_kks = '-';
$dp_no_rekening    = $tu_val($dapodik['no_rekening_bank'] ?? '');
$dp_rek_atas_nama  = $tu_val($dapodik['rekening_atas_nama'] ?? '');
$dp_updated_at     = !empty($dapodik['updated_at']) ? date('d/m/Y H:i', strtotime($dapodik['updated_at'])) : (!empty($dapodik['created_at']) ? date('d/m/Y H:i', strtotime($dapodik['created_at'])) : '');
$has_ortu_data     = !empty($dapodik['nama_ayah']) || !empty($dapodik['nama_ibu']) || !empty($dapodik['pekerjaan_ayah']) || !empty($dapodik['pekerjaan_ibu']);

tu_render_layout_start('Detail Siswa - ' . $siswa['nama_siswa'], 'data_induk');
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <div>
        <h4 class="fw-bold mb-0"><i class="bi bi-person-vcard-fill text-primary me-2"></i>Lembar Buku Induk Siswa</h4>
        <div class="small text-muted">Data diri lengkap, alamat, orang tua, dan rekap nilai seluruh semester</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="data_induk.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
        <a href="surat.php" class="btn btn-outline-primary btn-sm rounded-pill px-3"><i class="bi bi-envelope-paper me-1"></i>Buat Surat</a>
        <a href="cetak_detail_siswa_pdf.php?id=<?= (int)$id_siswa ?>" target="_blank" class="btn btn-danger btn-sm rounded-pill px-3 fw-semibold">
            <i class="bi bi-file-earmark-pdf-fill me-1"></i>Cetak PDF
        </a>
        <a href="cetak_detail_siswa_pdf.php?id=<?= (int)$id_siswa ?>&download=1" class="btn btn-outline-danger btn-sm rounded-pill px-3">
            <i class="bi bi-download me-1"></i>Unduh PDF
        </a>
        <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i>Print Halaman
        </button>
    </div>
</div>

<!-- Header Profil Siswa -->
<div class="tu-card mb-4">
    <div class="p-4 d-flex flex-wrap align-items-center gap-4">
        <div class="flex-shrink-0">
            <?php if ($foto_exists): ?>
                <img src="../../<?= tu_h($siswa['foto_siswa']) ?>" alt="Foto Siswa" class="rounded-4 border shadow-sm" style="width: 105px; height: 130px; object-fit: cover;">
            <?php else: ?>
                <div class="rounded-4 border bg-light d-flex align-items-center justify-content-center text-secondary" style="width: 105px; height: 130px; font-size: 42px;">
                    <i class="bi bi-person-fill"></i>
                </div>
            <?php endif; ?>
        </div>
        <div class="flex-grow-1 min-w-0">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span class="badge bg-primary rounded-pill px-3"><?= tu_h($siswa['nama_kelas'] ?? '-') ?></span>
                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill px-3"><?= tu_h($siswa['nama_jurusan'] ?? '-') ?></span>
                <?php if ($has_dapodik): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3" title="Cocok berdasarkan <?= tu_h($dapodik_match_by) ?>">
                        <i class="bi bi-patch-check-fill me-1"></i>Tersinkron Dapodik<?= $dp_tahun_ajaran !== '-' ? ' (' . tu_h($dp_tahun_ajaran) . ')' : '' ?>
                    </span>
                <?php else: ?>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3">
                        <i class="bi bi-exclamation-circle me-1"></i>Belum Terhubung Dapodik
                    </span>
                <?php endif; ?>
            </div>
            <h3 class="fw-bold mb-1"><?= tu_h($siswa['nama_siswa']) ?></h3>
            <div class="text-muted small">
                NIS/NIPD: <strong><?= tu_h($dp_nipd) ?></strong>
                &bull; NISN: <strong><?= tu_h($dp_nisn) ?></strong>
                &bull; NIK: <strong><?= tu_h($dp_nik) ?></strong>
                <?php if ($dp_sekolah_asal !== '-'): ?>
                    &bull; Asal Sekolah: <strong><?= tu_h($dp_sekolah_asal) ?></strong>
                <?php endif; ?>
            </div>
            <?php if ($has_dapodik && $dp_updated_at !== ''): ?>
                <div class="text-muted mt-1" style="font-size:0.75rem;">
                    <i class="bi bi-clock-history me-1"></i>Pembaruan Dapodik: <?= tu_h($dp_updated_at) ?> WIB
                    <?php if ($dp_rombel !== '-'): ?> &bull; Rombel Dapodik: <strong><?= tu_h($dp_rombel) ?></strong><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Data Diri, Alamat & Dapodik Lengkap -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="tu-card h-100">
            <div class="tu-card-header">
                <h6 class="mb-0 fw-bold"><i class="bi bi-person-lines-fill text-primary me-2"></i>Data Diri &amp; Alamat (Dapodik)</h6>
            </div>
            <div class="p-3">
                <table class="table table-sm table-borderless mb-0 small">
                    <tr><td class="text-muted" style="width:38%;">Nama Lengkap</td><td class="fw-semibold">: <?= tu_h($siswa['nama_siswa']) ?></td></tr>
                    <tr><td class="text-muted">NIPD / NIS</td><td>: <?= tu_h($dp_nipd) ?></td></tr>
                    <tr><td class="text-muted">NISN</td><td>: <?= tu_h($dp_nisn) ?></td></tr>
                    <tr><td class="text-muted">NIK</td><td>: <?= tu_h($dp_nik) ?></td></tr>
                    <tr><td class="text-muted">Jenis Kelamin</td><td>: <?= tu_h($jk_label) ?></td></tr>
                    <tr><td class="text-muted">Tempat, Tgl Lahir</td><td>: <?= tu_h($tempat_lahir) ?>, <?= tu_h($tgl_lahir) ?></td></tr>
                    <tr><td class="text-muted">Agama</td><td>: <?= tu_h($dp_agama !== '-' ? ucfirst($dp_agama) : '-') ?></td></tr>
                    <tr><td class="text-muted">Anak Ke-</td><td>: <?= tu_h($dp_anak_ke) ?></td></tr>
                    <tr><td class="text-muted">Sekolah Asal</td><td>: <?= tu_h($dp_sekolah_asal) ?></td></tr>
                    <tr><td class="text-muted">Rombel / TA Dapodik</td><td>: <?= tu_h($dp_rombel) ?><?= $dp_tahun_ajaran !== '-' ? ' (' . tu_h($dp_tahun_ajaran) . ')' : '' ?></td></tr>
                    <tr><td class="text-muted">No. HP / Telepon</td><td>: <?= tu_h($tu_val($dapodik['hp'] ?? ($dapodik['telepon'] ?? ($siswa['no_hp'] ?? '')))) ?></td></tr>
                    <tr><td class="text-muted align-top">Alamat Lengkap</td><td>: <?= tu_h($alamat_lengkap) ?></td></tr>
                    <tr>
                        <td class="text-muted">Koordinat Rumah</td>
                        <td>:
                            <?php if ($dp_has_coord): ?>
                                <span><?= tu_h($dp_lintang . ', ' . $dp_bujur) ?></span>
                                <a href="https://www.google.com/maps?q=<?= urlencode($dp_lintang . ',' . $dp_bujur) ?>" target="_blank" rel="noopener" class="badge bg-primary-subtle text-primary text-decoration-none ms-1 no-print">
                                    <i class="bi bi-geo-alt-fill me-1"></i>Peta
                                </a>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="tu-card h-100">
            <div class="tu-card-header">
                <h6 class="mb-0 fw-bold"><i class="bi bi-card-checklist text-success me-2"></i>Data Periodik, KIP/PIP &amp; Orang Tua</h6>
            </div>
            <div class="p-3">
                <div class="small fw-bold text-primary mb-1"><i class="bi bi-heart-pulse me-1"></i>Data Fisik / Periodik</div>
                <table class="table table-sm table-borderless mb-3 small">
                    <tr><td class="text-muted" style="width:42%;">Tinggi Badan</td><td class="fw-semibold">: <?= tu_h($dp_tinggi_badan) ?></td></tr>
                    <tr><td class="text-muted">Berat Badan</td><td class="fw-semibold">: <?= tu_h($dp_berat_badan) ?></td></tr>
                </table>

                <div class="small fw-bold text-success mb-1"><i class="bi bi-wallet2 me-1"></i>Program Bantuan (KIP / PIP / KKS)</div>
                <table class="table table-sm table-borderless mb-3 small">
                    <tr>
                        <td class="text-muted" style="width:42%;">Penerima KIP</td>
                        <td>:
                            <span class="badge <?= $dp_penerima_kip ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?> rounded-pill px-2">
                                <?= $dp_penerima_kip ? 'Ya' : 'Tidak' ?>
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <td class="text-muted">Layak PIP</td>
                        <td>:
                            <span class="badge <?= $dp_layak_pip ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?> rounded-pill px-2">
                                <?= $dp_layak_pip ? 'Ya' : 'Tidak' ?>
                            </span>
                        </td>
                    </tr>
                    <tr><td class="text-muted">No. KKS</td><td>: <?= tu_h($dp_no_kks) ?></td></tr>
                    <tr><td class="text-muted">No. Rekening Bank</td><td>: <?= tu_h($dp_no_rekening) ?></td></tr>
                    <tr><td class="text-muted">Rekening Atas Nama</td><td>: <?= tu_h($dp_rek_atas_nama) ?></td></tr>
                </table>

                <?php if ($has_ortu_data): ?>
                    <div class="small fw-bold text-primary mb-1">Data Ayah</div>
                    <table class="table table-sm table-borderless mb-2 small">
                        <tr><td class="text-muted" style="width:42%;">Nama Ayah</td><td class="fw-semibold">: <?= tu_h($tu_val($dapodik['nama_ayah'] ?? '')) ?></td></tr>
                        <tr><td class="text-muted">NIK / Thn Lahir</td><td>: <?= tu_h($tu_val($dapodik['nik_ayah'] ?? '')) ?> / <?= tu_h($tu_val($dapodik['tahun_lahir_ayah'] ?? '')) ?></td></tr>
                        <tr><td class="text-muted">Pendidikan / Pekerjaan</td><td>: <?= tu_h($tu_val($dapodik['pendidikan_ayah'] ?? '')) ?> / <?= tu_h($tu_val($dapodik['pekerjaan_ayah'] ?? '')) ?></td></tr>
                        <tr><td class="text-muted">Penghasilan</td><td>: <?= tu_h($tu_val($dapodik['penghasilan_ayah'] ?? '')) ?></td></tr>
                    </table>

                    <div class="small fw-bold text-success mb-1">Data Ibu</div>
                    <table class="table table-sm table-borderless mb-0 small">
                        <tr><td class="text-muted" style="width:42%;">Nama Ibu</td><td class="fw-semibold">: <?= tu_h($tu_val($dapodik['nama_ibu'] ?? '')) ?></td></tr>
                        <tr><td class="text-muted">NIK / Thn Lahir</td><td>: <?= tu_h($tu_val($dapodik['nik_ibu'] ?? '')) ?> / <?= tu_h($tu_val($dapodik['tahun_lahir_ibu'] ?? '')) ?></td></tr>
                        <tr><td class="text-muted">Pendidikan / Pekerjaan</td><td>: <?= tu_h($tu_val($dapodik['pendidikan_ibu'] ?? '')) ?> / <?= tu_h($tu_val($dapodik['pekerjaan_ibu'] ?? '')) ?></td></tr>
                        <tr><td class="text-muted">Penghasilan</td><td>: <?= tu_h($tu_val($dapodik['penghasilan_ibu'] ?? '')) ?></td></tr>
                    </table>
                <?php else: ?>
                    <div class="small text-muted border-top pt-2">
                        <i class="bi bi-info-circle me-1"></i>Data orang tua (Ayah/Ibu) belum tersedia pada hasil import Dapodik saat ini.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Rekap Nilai Semua Semester (Semester 1 s/d 6) -->
<div class="tu-card mb-4">
    <div class="tu-card-header">
        <div>
            <h6 class="mb-0 fw-bold"><i class="bi bi-award-fill text-warning me-2"></i>Rekap Nilai Semua Semester (Semester 1 &ndash; 6)</h6>
            <div class="small text-muted">Sumber: Leger Nilai (`tb_leger_nilai`)</div>
        </div>
        <span class="badge bg-primary-subtle text-primary rounded-pill px-3"><?= count($nilai_mapel) ?> Mata Pelajaran</span>
    </div>
    <div class="table-responsive">
        <table class="table tu-table mb-0">
            <thead>
                <tr>
                    <th style="width:50px">No</th>
                    <th>Mata Pelajaran</th>
                    <th class="text-center">Sem 1</th>
                    <th class="text-center">Sem 2</th>
                    <th class="text-center">Sem 3</th>
                    <th class="text-center">Sem 4</th>
                    <th class="text-center">Sem 5</th>
                    <th class="text-center">Sem 6</th>
                    <th class="text-center">Rata-rata</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($nilai_mapel)): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">Belum ada data nilai rapor yang tercatat untuk siswa ini.</td></tr>
            <?php else: ?>
                <?php $no = 1; foreach ($nilai_mapel as $nm):
                    $rowSum = 0; $rowCnt = 0;
                    foreach ($nm['sem'] as $v) {
                        if ($v !== null) { $rowSum += $v; $rowCnt++; }
                    }
                    $rowAvg = $rowCnt > 0 ? round($rowSum / $rowCnt, 1) : null;
                ?>
                <tr>
                    <td class="text-muted"><?= $no++ ?></td>
                    <td class="fw-semibold"><?= tu_h($nm['nama_mapel']) ?></td>
                    <?php for ($s = 1; $s <= 6; $s++): $v = $nm['sem'][$s]; ?>
                        <td class="text-center <?= ($v !== null && $v < 75) ? 'text-danger fw-bold' : '' ?>">
                            <?= $v !== null ? number_format($v, 1) : '<span class="text-muted">-</span>' ?>
                        </td>
                    <?php endfor; ?>
                    <td class="text-center fw-bold text-primary">
                        <?= $rowAvg !== null ? number_format($rowAvg, 1) : '-' ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
            <?php if (!empty($nilai_mapel)): ?>
            <tfoot class="table-light fw-bold">
                <tr>
                    <td colspan="2" class="text-end">Rata-rata Semester</td>
                    <?php
                    $grandSum = 0; $grandCnt = 0;
                    for ($s = 1; $s <= 6; $s++):
                        $avgS = $sem_totals[$s]['cnt'] > 0 ? round($sem_totals[$s]['sum'] / $sem_totals[$s]['cnt'], 1) : null;
                        if ($avgS !== null) { $grandSum += $avgS; $grandCnt++; }
                    ?>
                        <td class="text-center text-primary"><?= $avgS !== null ? number_format($avgS, 1) : '-' ?></td>
                    <?php endfor; ?>
                    <td class="text-center text-success"><?= $grandCnt > 0 ? number_format($grandSum / $grandCnt, 1) : '-' ?></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<!-- Riwayat PKL Siswa (Jika Ada) -->
<?php if (!empty($pkl_rows)): ?>
<div class="tu-card">
    <div class="tu-card-header">
        <h6 class="mb-0 fw-bold"><i class="bi bi-briefcase-fill text-info me-2"></i>Riwayat Praktik Kerja Lapangan (PKL)</h6>
    </div>
    <div class="table-responsive">
        <table class="table tu-table mb-0">
            <thead>
                <tr>
                    <th>Perusahaan Mitra</th>
                    <th>Periode</th>
                    <th>Pembimbing</th>
                    <th class="text-center">Nilai PKL</th>
                    <th>Catatan</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pkl_rows as $pr): ?>
                <tr>
                    <td class="fw-semibold"><?= tu_h($pr['nama_perusahaan'] ?? '-') ?></td>
                    <td class="small"><?= tu_tgl_indo($pr['mulai'] ?? null) ?> s/d <?= tu_tgl_indo($pr['akhir'] ?? null) ?></td>
                    <td class="small"><?= tu_h($pr['nama_guru'] ?? '-') ?></td>
                    <td class="text-center">
                        <span class="badge bg-success-subtle text-success rounded-pill px-3">
                            <?= ($pr['nilai_pkl'] !== null && $pr['nilai_pkl'] !== '') ? number_format((float)$pr['nilai_pkl'], 1) : 'Belum' ?>
                        </span>
                    </td>
                    <td class="small text-muted"><?= tu_h($pr['catatan_pkl'] ?: '-') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php tu_render_layout_end(); ?>

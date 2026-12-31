<?php
date_default_timezone_set('Asia/Jakarta');
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

tu_require_auth();
tu_ensure_tables($conn);

$id_surat = (int)($_GET['id'] ?? 0);
if ($id_surat <= 0) {
    die('ID surat tidak valid.');
}

$stmt = $conn->prepare("
    SELECT ts.*, s.nis, s.nisn, s.nama_siswa, k.nama_kelas, j.nama_jurusan
    FROM tu_surat ts
    LEFT JOIN tb_siswa s ON s.id_siswa = ts.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
    WHERE ts.id_surat = ?
    LIMIT 1
");
$stmt->bind_param('i', $id_surat);
$stmt->execute();
$surat = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$surat) {
    die('Data surat tidak ditemukan.');
}

// Ambil identitas kepala sekolah & tahun ajaran aktif
$kepsek_nama = 'Kepala SMK Negeri 1 Cikampek';
$kepsek_nip  = '-';
if ($rSet = @$conn->query("SELECT kepala_sekolah, nip_kepala FROM tb_setting_rapor LIMIT 1")) {
    if ($sRow = $rSet->fetch_assoc()) {
        if (!empty($sRow['kepala_sekolah'])) $kepsek_nama = $sRow['kepala_sekolah'];
        if (!empty($sRow['nip_kepala'])) $kepsek_nip = $sRow['nip_kepala'];
    }
}

$tahun_ajaran = date('Y') . '/' . (date('Y') + 1);
if ($rTa = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1")) {
    if ($taRow = $rTa->fetch_assoc()) {
        $tahun_ajaran = $taRow['tahun_ajaran'];
    }
}

// Cek poin pelanggaran siswa (khusus Surat Kelakuan Baik / placeholder {poin})
$total_poin_siswa = 0;
if (!empty($surat['id_siswa'])) {
    $stP = @$conn->prepare("SELECT COALESCE(SUM(poin), 0) AS tp FROM poin WHERE id_siswa = ?");
    if ($stP) {
        $sid = (int)$surat['id_siswa'];
        $stP->bind_param('i', $sid);
        $stP->execute();
        $total_poin_siswa = (int)($stP->get_result()->fetch_assoc()['tp'] ?? 0);
        $stP->close();
    }
}

// Cek template dinamis dari tabel tu_jenis_surat
$custom_template = '';
$stTpl = @$conn->prepare("SELECT template_isi FROM tu_jenis_surat WHERE nama_jenis = ? LIMIT 1");
if ($stTpl) {
    $jsNama = (string)($surat['jenis_surat'] ?? '');
    $stTpl->bind_param('s', $jsNama);
    if ($stTpl->execute()) {
        $rTpl = $stTpl->get_result()->fetch_assoc();
        $custom_template = trim((string)($rTpl['template_isi'] ?? ''));
    }
    $stTpl->close();
}
if ($custom_template !== '') {
    $custom_template = str_replace(
        ['{tahun_ajaran}', '{nama_siswa}', '{kelas}', '{jurusan}', '{poin}'],
        [
            $tahun_ajaran,
            $surat['nama_siswa'] ?: $surat['tujuan_asal'],
            $surat['nama_kelas'] ?: '-',
            $surat['nama_jurusan'] ?: '-',
            (string)$total_poin_siswa
        ],
        $custom_template
    );
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak <?= tu_h($surat['jenis_surat']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #e2e8f0; font-family: 'Times New Roman', Times, serif; color: #000; }
        .toolbar-print { font-family: system-ui, sans-serif; background: #0b1528; color: #fff; padding: 12px 20px; position: sticky; top: 0; z-index: 100; }
        .sheet {
            background: #fff;
            width: 210mm;
            min-height: 297mm;
            margin: 18px auto;
            padding: 18mm 22mm;
            box-shadow: 0 8px 28px rgba(15, 23, 42, .16);
            font-size: 12pt;
            line-height: 1.6;
        }
        .kop { display: flex; align-items: center; gap: 16px; border-bottom: 3px double #000; padding-bottom: 10px; margin-bottom: 20px; }
        .kop img { width: 72px; height: 72px; object-fit: contain; }
        .kop-text { flex: 1; text-align: center; line-height: 1.25; }
        .kop-text .inst { font-size: 13pt; font-weight: bold; }
        .kop-text .school { font-size: 16pt; font-weight: bold; }
        .kop-text .addr { font-size: 9.5pt; }
        .judul-surat { text-align: center; margin: 14px 0 22px; }
        .judul-surat h4 { font-size: 14pt; font-weight: bold; text-transform: uppercase; text-decoration: underline; margin: 0 0 4px; }
        .bio-table { width: 100%; margin: 12px 0 18px 24px; }
        .bio-table td { padding: 3px 4px; vertical-align: top; }
        .ttd-wrap { width: 260px; margin-left: auto; margin-top: 34px; text-align: left; }
        .ttd-space { height: 70px; }
        @media print {
            body { background: #fff; margin: 0; }
            .no-print { display: none !important; }
            .sheet { margin: 0; width: auto; min-height: auto; box-shadow: none; padding: 12mm 16mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar-print no-print d-flex justify-content-between align-items-center">
        <strong><i class="bi bi-printer me-2 text-warning"></i>Cetak <?= tu_h($surat['jenis_surat']) ?></strong>
        <div class="d-flex gap-2">
            <a href="surat.php" class="btn btn-outline-light btn-sm rounded-pill px-3"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
            <button type="button" class="btn btn-warning btn-sm rounded-pill px-3 fw-bold text-dark" onclick="window.print()">
                <i class="bi bi-printer-fill me-1"></i>Cetak / Simpan PDF
            </button>
        </div>
    </div>

    <div class="sheet">
        <div class="kop">
            <img src="../../assets/logo.png" alt="Logo SMKN 1 Cikampek">
            <div class="kop-text">
                <div class="inst">PEMERINTAH DAERAH PROVINSI JAWA BARAT</div>
                <div class="inst">DINAS PENDIDIKAN</div>
                <div class="school">SMK NEGERI 1 CIKAMPEK</div>
                <div class="addr">Jalan Sukamanah Timur, Cikampek, Kabupaten Karawang &bull; Telp. (0264) 301849</div>
            </div>
        </div>

        <div class="judul-surat">
            <h4><?= tu_h($surat['jenis_surat']) ?></h4>
            <div>Nomor: <?= tu_h($surat['nomor_surat']) ?></div>
        </div>

        <p>Yang bertanda tangan di bawah ini, Kepala SMK Negeri 1 Cikampek Kabupaten Karawang menerangkan bahwa:</p>

        <table class="bio-table">
            <tr>
                <td style="width: 30%;">Nama Lengkap</td>
                <td style="width: 3%;">:</td>
                <td><strong><?= tu_h($surat['nama_siswa'] ?: $surat['tujuan_asal']) ?></strong></td>
            </tr>
            <tr>
                <td>NIS / NISN</td>
                <td>:</td>
                <td><?= tu_h($surat['nis'] ?: '-') ?> / <?= tu_h($surat['nisn'] ?: '-') ?></td>
            </tr>
            <tr>
                <td>Kelas</td>
                <td>:</td>
                <td><?= tu_h($surat['nama_kelas'] ?: '-') ?></td>
            </tr>
            <tr>
                <td>Program Keahlian</td>
                <td>:</td>
                <td><?= tu_h($surat['nama_jurusan'] ?: '-') ?></td>
            </tr>
            <tr>
                <td>Tahun Pelajaran</td>
                <td>:</td>
                <td><?= tu_h($tahun_ajaran) ?></td>
            </tr>
        </table>

        <?php if ($custom_template !== ''): ?>
            <p style="text-align: justify;"><?= nl2br(tu_h($custom_template)) ?></p>
        <?php elseif (stripos($surat['jenis_surat'], 'Kelakuan Baik') !== false): ?>
            <p style="text-align: justify;">
                Adalah benar peserta didik aktif SMK Negeri 1 Cikampek dan selama mengikuti pendidikan di sekolah kami
                <strong>berkelakuan baik</strong> serta tidak pernah terlibat pelanggaran berat tata tertib sekolah
                (catatan poin pelanggaran: <?= $total_poin_siswa ?> poin).
            </p>
        <?php elseif (stripos($surat['jenis_surat'], 'Pindah') !== false || stripos($surat['jenis_surat'], 'Mutasi') !== false): ?>
            <p style="text-align: justify;">
                Adalah benar peserta didik SMK Negeri 1 Cikampek yang mengajukan permohonan <strong>pindah / mutasi sekolah</strong>
                sesuai permintaan orang tua/wali peserta didik yang bersangkutan.
            </p>
        <?php elseif (stripos($surat['jenis_surat'], 'PKL') !== false): ?>
            <p style="text-align: justify;">
                Adalah benar peserta didik SMK Negeri 1 Cikampek yang ditugaskan untuk melaksanakan kegiatan
                <strong>Praktik Kerja Lapangan (PKL)</strong> pada dunia usaha/dunia industri mitra sekolah.
            </p>
        <?php else: ?>
            <p style="text-align: justify;">
                Adalah benar <strong>peserta didik aktif</strong> yang terdaftar dan mengikuti kegiatan belajar mengajar di
                SMK Negeri 1 Cikampek pada Tahun Pelajaran <?= tu_h($tahun_ajaran) ?>.
            </p>
        <?php endif; ?>

        <?php if (!empty($surat['perihal']) && $surat['perihal'] !== $surat['jenis_surat']): ?>
            <p style="text-align: justify;">Surat keterangan ini diterbitkan untuk keperluan: <strong><?= tu_h($surat['perihal']) ?></strong>.</p>
        <?php endif; ?>

        <?php if (!empty($surat['keterangan'])): ?>
            <p style="text-align: justify;"><?= nl2br(tu_h($surat['keterangan'])) ?></p>
        <?php endif; ?>

        <p style="text-align: justify;">Demikian surat keterangan ini dibuat dengan sebenarnya untuk dapat dipergunakan sebagaimana mestinya.</p>

        <div class="ttd-wrap">
            Cikampek, <?= tu_tgl_indo($surat['tanggal_surat']) ?><br>
            Kepala Sekolah,
            <div class="ttd-space"></div>
            <strong><u><?= tu_h($kepsek_nama) ?></u></strong><br>
            NIP. <?= tu_h($kepsek_nip) ?>
        </div>
    </div>
</body>
</html>

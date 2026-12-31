<?php
/**
 * Cetak Massal (Bulk Cetak) Hasil Tes Kemampuan Akademik (TKA) — 1 Halaman per Siswa.
 * Mendukung filter:
 * - ?ids=1,2,3     : cetak berdasarkan daftar ID tb_nilai_tka terpilih
 * - ?kelas=12      : cetak seluruh siswa pada 1 kelas tertentu
 * - ?all=1         : cetak seluruh siswa TKA dalam cakupan hak akses
 * Kompatibel PHP 7.4 & PHP 8.1+.
 */
session_start();
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/tka_abm_db.php';

tka_abm_ensure_tables($conn);

$access = tka_abm_get_user_access($conn);
if (empty($access['can_kurikulum_bk'])) {
    http_response_code(403);
    exit('Akses ditolak. Fitur bulk cetak hanya tersedia untuk akun Admin, Kurikulum, dan BP/BK.');
}

$canManage     = $access['can_manage'];
$isWalasOnly   = $access['is_walas_only'];
$walasKelasIds = $access['walas_kelas_ids'];

$where = [];
$idsParam = trim((string)($_GET['ids'] ?? ''));
$kelasParam = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;

if ($idsParam !== '') {
    $rawIds = explode(',', $idsParam);
    $cleanIds = [];
    foreach ($rawIds as $v) {
        $iv = (int)trim($v);
        if ($iv > 0) $cleanIds[] = $iv;
    }
    $cleanIds = array_values(array_unique($cleanIds));
    if (empty($cleanIds)) {
        exit('Tidak ada data TKA yang dipilih untuk dicetak.');
    }
    $where[] = 't.id IN (' . implode(',', $cleanIds) . ')';
} elseif ($kelasParam > 0) {
    $where[] = 'COALESCE(t.id_kelas, s.id_kelas) = ' . $kelasParam;
}

if ($isWalasOnly) {
    if (empty($walasKelasIds)) {
        http_response_code(403);
        exit('Anda tidak memiliki kelas perwalian.');
    }
    $safeK = array_map('intval', $walasKelasIds);
    $where[] = 'COALESCE(t.id_kelas, s.id_kelas) IN (' . implode(',', $safeK) . ')';
}

$whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$rows = [];
$sql = "
    SELECT t.*, s.nama_siswa, s.nis, k.nama_kelas
    FROM tb_nilai_tka t
    LEFT JOIN tb_siswa s ON s.id_siswa = t.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = COALESCE(t.id_kelas, s.id_kelas)
    {$whereSql}
    ORDER BY k.nama_kelas ASC, COALESCE(s.nama_siswa, t.nama_peserta) ASC
";
if ($res = @$conn->query($sql)) {
    while ($r = $res->fetch_assoc()) {
        $rows[] = $r;
    }
}

if (empty($rows)) {
    exit('Tidak ditemukan data hasil TKA untuk dicetak.');
}

// Ambil info kepala sekolah (aman PHP 7.4 & 8.1+)
$namaKepsek = 'Jaka Slamet Riyadi, S.Pd, M.Pd';
$nipKepsek  = '196701191990031005';
try {
    $chkSr = @$conn->query("SHOW TABLES LIKE 'tb_setting_rapor'");
    if ($chkSr && $chkSr->num_rows > 0) {
        if ($rSr = @$conn->query("SELECT * FROM tb_setting_rapor LIMIT 1")) {
            if ($sr = $rSr->fetch_assoc()) {
                if (!empty($sr['kepala_sekolah'])) $namaKepsek = trim((string)$sr['kepala_sekolah']);
                if (!empty($sr['nip_kepala']))     $nipKepsek  = trim((string)$sr['nip_kepala']);
            }
        }
    }
} catch (Throwable $e) {
    // pakai default
}

$bulanIndo = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$tglCetak = (int)date('j') . ' ' . $bulanIndo[(int)date('n')] . ' ' . date('Y');
$totalRows = count($rows);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Massal Hasil TKA (<?= $totalRows ?> Siswa)</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #e2e8f0; font-family: 'Segoe UI', Arial, sans-serif; color: #0f172a; margin: 0; }
        .toolbar-sticky {
            position: sticky; top: 0; z-index: 100;
            background: #064e3b; color: #fff;
            padding: 12px 20px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.16);
        }
        .sheet {
            max-width: 820px;
            margin: 22px auto;
            background: #fff;
            padding: 34px 40px;
            border-radius: 12px;
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.12);
            page-break-after: always;
            break-after: page;
        }
        .sheet:last-child {
            page-break-after: auto;
            break-after: auto;
        }
        .kop {
            display: flex;
            align-items: center;
            gap: 16px;
            border-bottom: 3px double #0f172a;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }
        .kop img { height: 68px; width: auto; object-fit: contain; }
        .kop-text { flex: 1; text-align: center; line-height: 1.3; }
        .meta-tbl td { padding: 4px 8px; vertical-align: top; font-size: 0.91rem; }
        .nilai-tbl th, .nilai-tbl td { border: 1px solid #334155 !important; padding: 8px 11px; font-size: 0.91rem; }
        .nilai-tbl thead th { background: #f1f5f9 !important; font-weight: 700; text-align: center; }
        @media print {
            @page { size: A4 portrait; margin: 12mm; }
            body { background: #fff; }
            .no-print { display: none !important; }
            .sheet { margin: 0; padding: 4mm 6mm; box-shadow: none; border-radius: 0; max-width: 100%; }
        }
    </style>
</head>
<body>
<div class="toolbar-sticky no-print d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-printer-fill text-warning fs-5"></i>
        <div>
            <div class="fw-bold">Bulk Cetak Hasil TKA &mdash; <?= $totalRows ?> Siswa</div>
            <div class="small opacity-75">Setiap siswa otomatis dicetak pada 1 halaman A4 terpisah.</div>
        </div>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-warning text-dark fw-bold rounded-pill px-4" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i>Cetak Semua / Simpan PDF
        </button>
        <button type="button" class="btn btn-outline-light rounded-pill px-3" onclick="window.close()">
            <i class="bi bi-x-lg me-1"></i>Tutup
        </button>
    </div>
</div>

<?php foreach ($rows as $row):
    $mapels = [
        ['no' => 1, 'kel' => 'Wajib',     'nama' => 'Bahasa Indonesia',                'nilai' => $row['bind_nilai'], 'pred' => $row['bind_predikat']],
        ['no' => 2, 'kel' => 'Wajib',     'nama' => 'Bahasa Inggris',                  'nilai' => $row['bing_nilai'], 'pred' => $row['bing_predikat']],
        ['no' => 3, 'kel' => 'Wajib',     'nama' => 'Matematika',                      'nilai' => $row['mat_nilai'],  'pred' => $row['mat_predikat']],
        ['no' => 4, 'kel' => 'Pilihan 1', 'nama' => $row['pil1_mapel'] ?: 'Pilihan 1', 'nilai' => $row['pil1_nilai'], 'pred' => $row['pil1_predikat']],
        ['no' => 5, 'kel' => 'Pilihan 2', 'nama' => $row['pil2_mapel'] ?: 'Pilihan 2', 'nilai' => $row['pil2_nilai'], 'pred' => $row['pil2_predikat']],
    ];
?>
<div class="sheet">
    <div class="kop">
        <img src="../../assets/logo.png" alt="Logo SMK" onerror="this.style.display='none'">
        <div class="kop-text">
            <div style="font-size:0.86rem; font-weight:700; text-transform:uppercase;">Kementerian Pendidikan Dasar dan Menengah</div>
            <div style="font-size:0.9rem; font-weight:700; text-transform:uppercase;">Dinas Pendidikan Provinsi Jawa Barat &bull; SMKN 1 Cikampek</div>
            <div style="font-size:1.08rem; font-weight:800; margin-top:4px; letter-spacing:0.03em;">HASIL TES KEMAMPUAN AKADEMIK (TKA)</div>
            <div style="font-size:0.8rem; color:#475569;">Berdasarkan Daftar Kolektif Hasil Tes Kemampuan Akademik (DKHTKA) Tahun Ajaran <?= htmlspecialchars($row['tahun_ajaran'] ?: '-') ?></div>
        </div>
    </div>

    <table class="meta-tbl w-100 mb-3">
        <tr>
            <td style="width:175px;"><strong>Nama Peserta</strong></td>
            <td style="width:12px;">:</td>
            <td><strong><?= htmlspecialchars($row['nama_peserta'] ?: ($row['nama_siswa'] ?? '-')) ?></strong></td>
            <td style="width:125px;"><strong>Nomor Peserta</strong></td>
            <td style="width:12px;">:</td>
            <td><?= htmlspecialchars($row['nomor_peserta'] ?: '-') ?></td>
        </tr>
        <tr>
            <td><strong>NISN</strong></td>
            <td>:</td>
            <td><?= htmlspecialchars($row['nisn'] ?: '-') ?></td>
            <td><strong>Kelas</strong></td>
            <td>:</td>
            <td><?= htmlspecialchars($row['nama_kelas'] ?: '-') ?></td>
        </tr>
        <tr>
            <td><strong>Tempat, Tanggal Lahir</strong></td>
            <td>:</td>
            <td><?= htmlspecialchars($row['ttl'] ?: '-') ?></td>
            <td><strong>NPSN / Sekolah</strong></td>
            <td>:</td>
            <td>20217803 / SMKN 1 Cikampek</td>
        </tr>
    </table>

    <table class="table nilai-tbl mb-4">
        <thead>
            <tr>
                <th style="width:45px;">No</th>
                <th style="width:110px;">Kelompok</th>
                <th>Mata Pelajaran</th>
                <th style="width:110px;">Nilai</th>
                <th style="width:130px;">Kategori</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($mapels as $mp):
                $pb = tka_abm_predikat_badge($mp['pred']);
            ?>
            <tr>
                <td class="text-center"><?= $mp['no'] ?></td>
                <td class="text-center"><?= htmlspecialchars($mp['kel']) ?></td>
                <td class="fw-semibold"><?= htmlspecialchars($mp['nama']) ?></td>
                <td class="text-center fw-bold"><?= htmlspecialchars($mp['nilai'] ?: '-') ?></td>
                <td class="text-center">
                    <span class="badge rounded-pill px-3 py-1" style="background:<?= $pb[2] ?>; color:<?= $pb[3] ?>; border:1px solid <?= $pb[3] ?>33;">
                        <?= htmlspecialchars($pb[0]) ?>
                    </span>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="d-flex justify-content-between align-items-end mt-4 pt-2">
        <div class="small text-muted" style="max-width:340px;">
            Dokumen ini dicetak melalui Sistem Informasi Akademik SMKN 1 Cikampek berdasarkan data resmi DKHTKA Kemendikdasmen.
        </div>
        <div style="min-width:250px; font-size:0.9rem;">
            <div>Cikampek, <?= htmlspecialchars($tglCetak) ?></div>
            <div>Kepala Satuan Pendidikan,</div>
            <div style="height:64px;"></div>
            <div class="fw-bold text-decoration-underline"><?= htmlspecialchars($namaKepsek) ?></div>
            <div>NIP. <?= htmlspecialchars($nipKepsek) ?></div>
        </div>
    </div>
</div>
<?php endforeach; ?>
</body>
</html>

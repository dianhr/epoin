<?php
session_start();
include '../config/koneksi.php';
include '../includes/pkl_monitoring_db.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true)) {
    header('Location: ../login.php');
    exit;
}

$id_guru = isset($_SESSION['id_guru']) ? (int) $_SESSION['id_guru'] : 0;
if ($id_guru <= 0) {
    header('Location: index.php');
    exit;
}

if (file_exists('../config/app_config.php')) {
    include '../config/app_config.php';
}

pkl_monitoring_ensure_tables($conn);

$currentPage = basename($_SERVER['SCRIPT_NAME']);
$siswa_bimbingan = [];
$query_error = '';
$stmt = $conn->prepare("
    SELECT dp.id_pkl, dp.id_siswa, dp.id_perusahaan, dp.mulai, dp.akhir, dp.nilai_pkl, dp.pembimbing_industri, dp.catatan_pkl,
           s.nama_siswa, s.nis, s.nisn, s.foto_siswa,
           k.nama_kelas,
           p.nama_perusahaan, p.alamat, p.pembimbing_industri AS pembimbing_industri_perusahaan
    FROM data_pkl dp
    LEFT JOIN tb_siswa s ON s.id_siswa = dp.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan AND dp.id_perusahaan > 0
    WHERE dp.id_guru = ?
    ORDER BY dp.mulai DESC, s.nama_siswa ASC
");

if (!$stmt) {
    $query_error = "Data bimbingan PKL gagal dimuat.";
    error_log("Prepare daftar bimbingan PKL gagal: " . $conn->error);
} else {
    $stmt->bind_param('i', $id_guru);
    if (!$stmt->execute()) {
        $query_error = "Data bimbingan PKL gagal dimuat.";
        error_log("Execute daftar bimbingan PKL gagal: " . $stmt->error);
    } else {
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $siswa_bimbingan[] = $row;
        }
    }
    $stmt->close();
}

$tanggal_hari_ini = date('Y-m-d');
$jumlah_aktif = 0;
$siswa_ids = [];
$siswa_meta_map = [];
foreach ($siswa_bimbingan as $item) {
    $sid = (int)($item['id_siswa'] ?? 0);
    if ($sid > 0) {
        $siswa_ids[$sid] = $sid;
        if (!isset($siswa_meta_map[$sid])) {
            $siswa_meta_map[$sid] = $item;
        }
    }
    if (!empty($item['mulai']) && !empty($item['akhir']) && $item['mulai'] <= $tanggal_hari_ini && $item['akhir'] >= $tanggal_hari_ini) {
        $jumlah_aktif++;
    }
}

// Data Monitoring Kehadiran (Selfie) & Jurnal Harian PKL
$absen_today_map = [];
$absen_latest_foto_map = [];
$absen_count_map = [];
$jurnal_count_map = [];
$monitoring_absensi = [];
$monitoring_jurnal = [];
$monitoring_laporan = [];
$jumlah_hadir_hari_ini = 0;
$jumlah_jurnal_hari_ini = 0;
$belum_absen_hari_ini = [];

if (!empty($siswa_ids)) {
    $ids_in = implode(',', array_map('intval', array_values($siswa_ids)));

    // Ringkasan absen per siswa
    $res_sum_a = $conn->query("
        SELECT id_siswa,
               SUM(CASE WHEN status = 'hadir' THEN 1 ELSE 0 END) AS total_hadir,
               COUNT(*) AS total_absen
        FROM pkl_absensi
        WHERE id_siswa IN ($ids_in)
        GROUP BY id_siswa
    ");
    if ($res_sum_a) {
        while ($r = $res_sum_a->fetch_assoc()) {
            $absen_count_map[(int)$r['id_siswa']] = [
                'hadir' => (int)$r['total_hadir'],
                'total' => (int)$r['total_absen'],
            ];
        }
    }

    // Ringkasan jurnal per siswa
    $res_sum_j = $conn->query("
        SELECT id_siswa,
               COUNT(*) AS total_jurnal,
               SUM(CASE WHEN tanggal = '" . $conn->real_escape_string($tanggal_hari_ini) . "' THEN 1 ELSE 0 END) AS jurnal_hari_ini
        FROM pkl_jurnal
        WHERE id_siswa IN ($ids_in)
        GROUP BY id_siswa
    ");
    if ($res_sum_j) {
        while ($r = $res_sum_j->fetch_assoc()) {
            $jurnal_count_map[(int)$r['id_siswa']] = (int)$r['total_jurnal'];
            $jumlah_jurnal_hari_ini += (int)$r['jurnal_hari_ini'];
        }
    }

    // Ringkasan ringan untuk Tab 1 & angka badge Tab 2/3/4 (data lengkap Tab 2-4 dimuat lazy via SPA AJAX)
    $cnt_tab_kehadiran = 0;
    $cnt_tab_jurnal = 0;
    $cnt_tab_laporan = 0;

    if ($rCk = @$conn->query("SELECT COUNT(*) AS c FROM pkl_absensi WHERE id_siswa IN ($ids_in)")) {
        $cnt_tab_kehadiran = (int)($rCk->fetch_assoc()['c'] ?? 0);
    }
    if ($rCj = @$conn->query("SELECT COUNT(*) AS c FROM pkl_jurnal WHERE id_siswa IN ($ids_in)")) {
        $cnt_tab_jurnal = (int)($rCj->fetch_assoc()['c'] ?? 0);
    }
    if ($rCl = @$conn->query("SELECT COUNT(*) AS c FROM pkl_laporan WHERE id_siswa IN ($ids_in)")) {
        $cnt_tab_laporan = (int)($rCl->fetch_assoc()['c'] ?? 0);
    }

    // Absensi hari ini (untuk status hadir di Tab 1 & KPI hero)
    if ($stAt = @$conn->prepare("SELECT id_siswa, status, waktu_absen, foto_selfie, tanggal FROM pkl_absensi WHERE id_siswa IN ($ids_in) AND tanggal = ?")) {
        $stAt->bind_param('s', $tanggal_hari_ini);
        if ($stAt->execute()) {
            $resAt = $stAt->get_result();
            while ($r = $resAt->fetch_assoc()) {
                $sid = (int)$r['id_siswa'];
                $absen_today_map[$sid] = $r;
                if (!empty($r['foto_selfie'])) {
                    $absen_latest_foto_map[$sid] = [
                        'foto' => $r['foto_selfie'],
                        'tanggal' => $r['tanggal'],
                        'waktu' => $r['waktu_absen'],
                    ];
                }
            }
        }
        $stAt->close();
    }
    $jumlah_hadir_hari_ini = count($absen_today_map);

    // Foto selfie terbaru per siswa untuk yang belum absen hari ini (ringan)
    if ($rLf = @$conn->query("
        SELECT pa.id_siswa, pa.foto_selfie, pa.tanggal, pa.waktu_absen
        FROM pkl_absensi pa
        INNER JOIN (
            SELECT id_siswa, MAX(id_absen) AS max_id
            FROM pkl_absensi
            WHERE id_siswa IN ($ids_in) AND foto_selfie IS NOT NULL AND foto_selfie != ''
            GROUP BY id_siswa
        ) latest ON latest.max_id = pa.id_absen
    ")) {
        while ($rlf = $rLf->fetch_assoc()) {
            $sid = (int)$rlf['id_siswa'];
            if (!isset($absen_latest_foto_map[$sid])) {
                $absen_latest_foto_map[$sid] = [
                    'foto' => $rlf['foto_selfie'],
                    'tanggal' => $rlf['tanggal'],
                    'waktu' => $rlf['waktu_absen'],
                ];
            }
        }
    }
}
$cnt_tab_kehadiran = $cnt_tab_kehadiran ?? 0;
$cnt_tab_jurnal = $cnt_tab_jurnal ?? 0;
$cnt_tab_laporan = $cnt_tab_laporan ?? 0;

// Ambil daftar mata pelajaran KHUSUS PKL (Praktik/Praktek Kerja Lapangan)
$capaian_master_rows = [];
$capaian_mapel_options = [];
$default_capaian_mapel_id = 0;

$pkl_mapel_where = "(
    LOWER(m.nama_mapel) LIKE '%pkl%'
    OR LOWER(m.nama_mapel) LIKE '%praktik kerja%'
    OR LOWER(m.nama_mapel) LIKE '%praktek kerja%'
    OR LOWER(m.nama_mapel) LIKE '%prakerin%'
)";

$pkl_mapel_ids = [];
// 1. Prioritas: Mapel PKL yang diampu guru yang sedang login
$stGm = @$conn->prepare("
    SELECT DISTINCT m.id_mapel, m.nama_mapel
    FROM mapel m
    WHERE $pkl_mapel_where
      AND m.id_mapel IN (
          SELECT id_mapel FROM guru_mapel WHERE id_guru = ?
          UNION
          SELECT id_mapel FROM guru_mapel_kelas WHERE id_guru = ?
      )
    ORDER BY m.nama_mapel ASC
");
if ($stGm) {
    $stGm->bind_param('ii', $id_guru, $id_guru);
    if ($stGm->execute()) {
        $resGm = $stGm->get_result();
        while ($gm = $resGm->fetch_assoc()) {
            $mid = (int)$gm['id_mapel'];
            $mnama = trim((string)($gm['nama_mapel'] ?? 'PKL #' . $mid));
            $pkl_mapel_ids[$mid] = $mid;
            $capaian_mapel_options[$mid] = [
                'id_mapel' => $mid,
                'nama_mapel' => $mnama,
            ];
        }
    }
    $stGm->close();
}

// 2. Fallback: jika pembimbing PKL belum termapping ke mapel PKL di guru_mapel, tampilkan semua mapel PKL saja
if (empty($pkl_mapel_ids)) {
    $resPklAll = @$conn->query("
        SELECT DISTINCT m.id_mapel, m.nama_mapel
        FROM mapel m
        WHERE $pkl_mapel_where
        ORDER BY m.nama_mapel ASC
    ");
    if ($resPklAll) {
        while ($gm = $resPklAll->fetch_assoc()) {
            $mid = (int)$gm['id_mapel'];
            $mnama = trim((string)($gm['nama_mapel'] ?? 'PKL #' . $mid));
            $pkl_mapel_ids[$mid] = $mid;
            $capaian_mapel_options[$mid] = [
                'id_mapel' => $mid,
                'nama_mapel' => $mnama,
            ];
        }
    }
}

// Ambil master deskripsi Capaian Kompetensi KHUSUS untuk mapel PKL
if (!empty($pkl_mapel_ids)) {
    $pkl_in = implode(',', array_values($pkl_mapel_ids));
    $resCapMaster = @$conn->query("
        SELECT c.id, c.id_mapel, c.kategori, c.urutan, c.keterangan, c.tingkat_kelas, c.semester_tipe, c.semester_aktual,
               m.nama_mapel
        FROM mapel_capaian_kompetensi c
        LEFT JOIN mapel m ON m.id_mapel = c.id_mapel
        WHERE c.id_mapel IN ($pkl_in)
        ORDER BY m.nama_mapel ASC, c.tingkat_kelas DESC, c.semester_aktual ASC, c.kategori ASC, c.urutan ASC, c.id ASC
    ");
    if ($resCapMaster) {
        while ($cm = $resCapMaster->fetch_assoc()) {
            $mid = (int)$cm['id_mapel'];
            $mnama = trim((string)($cm['nama_mapel'] ?? 'PKL #' . $mid));
            $capaian_master_rows[] = [
                'id' => (int)$cm['id'],
                'id_mapel' => $mid,
                'nama_mapel' => $mnama,
                'kategori' => (string)$cm['kategori'],
                'keterangan' => (string)$cm['keterangan'],
                'tingkat_kelas' => (string)$cm['tingkat_kelas'],
                'semester_aktual' => (int)$cm['semester_aktual'],
            ];
        }
    }
}

if (!empty($capaian_mapel_options)) {
    $firstOpt = reset($capaian_mapel_options);
    $default_capaian_mapel_id = (int)$firstOpt['id_mapel'];
}

// Ambil nilai capaian kompetensi PKL yang sudah tersimpan untuk siswa bimbingan ini
$pkl_nilai_capaian_map = [];
$pkl_ids_list = [];
foreach ($siswa_bimbingan as $sb_row) {
    $pid = (int)($sb_row['id_pkl'] ?? 0);
    if ($pid > 0) $pkl_ids_list[$pid] = $pid;
}
if (!empty($pkl_ids_list)) {
    $pkl_ids_in = implode(',', array_values($pkl_ids_list));
    $resPnc = @$conn->query("SELECT id_pkl, id_capaian, deskripsi, nilai FROM pkl_nilai_capaian WHERE id_pkl IN ($pkl_ids_in) ORDER BY id ASC");
    if ($resPnc) {
        while ($pnc = $resPnc->fetch_assoc()) {
            $pkl_nilai_capaian_map[(int)$pnc['id_pkl']][] = [
                'id_capaian' => (int)$pnc['id_capaian'],
                'deskripsi' => (string)$pnc['deskripsi'],
                'nilai' => $pnc['nilai'] !== null ? (float)$pnc['nilai'] : null,
            ];
        }
    }
}

function resolve_foto_siswa_pkl($raw)
{
    $raw = trim((string)$raw);
    if ($raw === '') return '';
    $clean = ltrim(str_replace('\\', '/', $raw), '/');
    $root = dirname(__DIR__);
    $cands = [
        $clean,
        'uploads/foto_siswa/' . basename($clean),
        'uploads/siswa/' . basename($clean),
        'assets/foto_siswa/' . basename($clean),
    ];
    foreach ($cands as $c) {
        if (is_file($root . '/' . $c)) {
            return '../' . $c;
        }
    }
    return '';
}

function format_tanggal_pkl($tanggal)
{
    if (empty($tanggal) || strtotime($tanggal) === false) {
        return '-';
    }
    return date('d M Y', strtotime($tanggal));
}

function status_bimbingan_pkl($mulai, $akhir, $hari_ini)
{
    if (empty($mulai) || empty($akhir)) {
        return ['Tidak diketahui', 'secondary'];
    }
    if ($hari_ini < $mulai) {
        return ['Belum dimulai', 'info'];
    }
    if ($hari_ini > $akhir) {
        return ['Selesai', 'success'];
    }
    return ['Berlangsung', 'primary'];
}

function badge_status_absen_pkl($st)
{
    if ($st === 'hadir') return ['Hadir', 'success'];
    if ($st === 'izin') return ['Izin', 'info'];
    if ($st === 'sakit') return ['Sakit', 'warning'];
    return [ucfirst((string)$st), 'secondary'];
}

function badge_validasi_pkl($st)
{
    if ($st === 'disetujui') return ['Disetujui', 'success'];
    if ($st === 'ditolak') return ['Ditolak', 'danger'];
    if ($st === 'revisi') return ['Perlu Revisi', 'warning'];
    return ['Menunggu', 'secondary'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bimbingan &amp; Monitoring PKL - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <link href="../assets/css/guru-bimbingan-pkl.css?v=<?= filemtime(__DIR__ . '/../assets/css/guru-bimbingan-pkl.css') ?>" rel="stylesheet">
</head>
<body>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" type="button" onclick="toggleSidebar()" aria-label="Buka menu">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text"><i class="fas fa-user-graduate me-2"></i>Bimbingan &amp; Monitoring PKL</div>
        </div>
        <a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>
    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <main class="flex-grow-1 d-flex flex-column pkl-content">
            <section class="pkl-hero">
                <div>
                    <h1>Bimbingan &amp; Monitoring PKL</h1>
                    <p>Pantau penempatan, kehadiran foto selfie harian, serta jurnal kegiatan siswa bimbingan PKL Anda.</p>
                </div>
                <div class="pkl-hero-icon"><i class="fas fa-briefcase"></i></div>
            </section>

            <?php if ($query_error !== ''): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($query_error) ?></div>
            <?php else: ?>
                <div class="row g-3 mb-4">
                    <div class="col-6 col-lg-3">
                        <div class="pkl-stat d-flex align-items-center justify-content-between">
                            <div>
                                <div class="pkl-stat-label">Siswa Bimbingan</div>
                                <div class="pkl-stat-value"><?= count($siswa_bimbingan) ?></div>
                            </div>
                            <div class="pkl-stat-icon"><i class="fas fa-users"></i></div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="pkl-stat d-flex align-items-center justify-content-between">
                            <div>
                                <div class="pkl-stat-label">PKL Berlangsung</div>
                                <div class="pkl-stat-value"><?= $jumlah_aktif ?></div>
                            </div>
                            <div class="pkl-stat-icon"><i class="fas fa-person-circle-check"></i></div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="pkl-stat d-flex align-items-center justify-content-between">
                            <div>
                                <div class="pkl-stat-label">Absen Selfie Hari Ini</div>
                                <div class="pkl-stat-value text-success"><?= $jumlah_hadir_hari_ini ?><small class="fs-6 text-muted fw-normal"> / <?= count($siswa_ids) ?></small></div>
                            </div>
                            <div class="pkl-stat-icon" style="background:#dcfce7;color:#15803d;"><i class="fas fa-camera"></i></div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="pkl-stat d-flex align-items-center justify-content-between">
                            <div>
                                <div class="pkl-stat-label">Jurnal Hari Ini</div>
                                <div class="pkl-stat-value text-primary"><?= $jumlah_jurnal_hari_ini ?></div>
                            </div>
                            <div class="pkl-stat-icon" style="background:#e0f2fe;color:#0369a1;"><i class="fas fa-book-open"></i></div>
                        </div>
                    </div>
                </div>

                <!-- Navigation Tabs -->
                <ul class="nav nav-tabs pkl-nav-tabs" id="pklMonitoringTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="tab-bimbingan-btn" data-bs-toggle="tab" data-bs-target="#tab-bimbingan" type="button" role="tab">
                            <i class="fas fa-list-check"></i> Daftar Bimbingan
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-kehadiran-btn" data-bs-toggle="tab" data-bs-target="#tab-kehadiran" type="button" role="tab">
                            <i class="fas fa-camera"></i> Monitoring Kehadiran (Selfie)
                            <span class="badge rounded-pill text-bg-light text-dark" id="badgeTabKehadiran"><?= $cnt_tab_kehadiran ?></span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-jurnal-btn" data-bs-toggle="tab" data-bs-target="#tab-jurnal" type="button" role="tab">
                            <i class="fas fa-journal-whills"></i> Jurnal Harian Siswa
                            <span class="badge rounded-pill text-bg-light text-dark" id="badgeTabJurnal"><?= $cnt_tab_jurnal ?></span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-laporan-btn" data-bs-toggle="tab" data-bs-target="#tab-laporan" type="button" role="tab">
                            <i class="fas fa-file-pdf"></i> Laporan PKL Siswa
                            <span class="badge rounded-pill text-bg-light text-dark" id="badgeTabLaporan"><?= $cnt_tab_laporan ?></span>
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <!-- TAB 1: DAFTAR BIMBINGAN -->
                    <div class="tab-pane fade show active" id="tab-bimbingan" role="tabpanel">
                        <section class="pkl-panel">
                            <div class="pkl-panel-header d-flex align-items-center justify-content-between gap-3">
                                <div>
                                    <h2><i class="fas fa-list-check me-2 text-success"></i>Daftar Bimbingan PKL</h2>
                                    <small class="text-muted">Ringkasan penempatan, kehadiran selfie hari ini, dan total jurnal siswa bimbingan Anda.</small>
                                </div>
                                <?php if (!empty($siswa_bimbingan)): ?>
                                    <input type="search" id="filterSiswaPkl" class="form-control pkl-filter" placeholder="Cari nama, kelas, atau perusahaan..." aria-label="Cari siswa bimbingan PKL">
                                <?php endif; ?>
                            </div>

                            <?php if (empty($siswa_bimbingan)): ?>
                                <div class="p-5 text-center">
                                    <div class="pkl-stat-icon mx-auto mb-3"><i class="fas fa-user-graduate"></i></div>
                                    <h3 class="h5">Belum ada siswa bimbingan PKL</h3>
                                    <p class="mb-0 text-muted">Data siswa yang ditugaskan kepada Anda akan tampil di sini.</p>
                                </div>
                            <?php else: ?>
                                <?php
                                    // Siapkan metadata terstruktur untuk tabel desktop & kartu mobile
                                    $bimbingan_prepared = [];
                                    foreach ($siswa_bimbingan as $item) {
                                        $sid = (int)($item['id_siswa'] ?? 0);
                                        $status = status_bimbingan_pkl($item['mulai'], $item['akhir'], $tanggal_hari_ini);
                                        $pembimbing_industri = $item['pembimbing_industri'] ?: $item['pembimbing_industri_perusahaan'];
                                        $abs_today = $absen_today_map[$sid] ?? null;
                                        $tot_hadir = $absen_count_map[$sid]['hadir'] ?? 0;
                                        $tot_jurnal = $jurnal_count_map[$sid] ?? 0;
                                        $latest_sf = $absen_latest_foto_map[$sid] ?? null;
                                        $foto_profil_url = resolve_foto_siswa_pkl($item['foto_siswa'] ?? '');
                                        $latest_selfie_url = $latest_sf ? ('../' . ltrim((string)$latest_sf['foto'], '/')) : '';
                                        $item_detail = $item;
                                        $item_detail['foto_siswa_url'] = $foto_profil_url;
                                        $item_detail['latest_selfie_url'] = $latest_selfie_url;
                                        $item_detail['latest_selfie_info'] = $latest_sf ? (format_tanggal_pkl($latest_sf['tanggal']) . ' · ' . date('H:i', strtotime($latest_sf['waktu'])) . ' WIB') : '';
                                        $item_detail['total_hadir'] = $tot_hadir;
                                        $item_detail['total_jurnal'] = $tot_jurnal;
                                        $item_detail['status_label'] = $status[0];
                                        $item_detail['status_badge'] = $status[1];
                                        $item_detail['nilai_capaian'] = $pkl_nilai_capaian_map[(int)$item['id_pkl']] ?? [];
                                        $bimbingan_prepared[] = [
                                            'item' => $item,
                                            'sid' => $sid,
                                            'status' => $status,
                                            'pembimbing_industri' => $pembimbing_industri,
                                            'abs_today' => $abs_today,
                                            'tot_hadir' => $tot_hadir,
                                            'tot_jurnal' => $tot_jurnal,
                                            'foto_utama' => $foto_profil_url ?: $latest_selfie_url,
                                            'item_json' => htmlspecialchars(json_encode($item_detail), ENT_QUOTES, 'UTF-8'),
                                        ];
                                    }
                                ?>

                                <!-- Tampilan PC / Desktop: Tabel -->
                                <div class="table-responsive d-none d-md-block">
                                    <table class="table pkl-table" id="tabelBimbinganPkl">
                                        <thead>
                                            <tr>
                                                <th>Siswa</th>
                                                <th>Perusahaan &amp; Pembimbing Industri</th>
                                                <th>Periode</th>
                                                <th>Status</th>
                                                <th>Monitoring PKL</th>
                                                <th>Nilai</th>
                                                <th>Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($bimbingan_prepared as $bp):
                                                $item = $bp['item'];
                                                $sid = $bp['sid'];
                                                $status = $bp['status'];
                                                $pembimbing_industri = $bp['pembimbing_industri'];
                                                $abs_today = $bp['abs_today'];
                                                $tot_hadir = $bp['tot_hadir'];
                                                $tot_jurnal = $bp['tot_jurnal'];
                                                $item_json = $bp['item_json'];
                                            ?>
                                                <tr>
                                                    <td>
                                                        <strong><?= htmlspecialchars($item['nama_siswa'] ?? 'Siswa tidak ditemukan') ?></strong><br>
                                                        <small class="text-muted">
                                                            <?= htmlspecialchars($item['nama_kelas'] ?? '-') ?>
                                                            <?php if (!empty($item['nis'])): ?> · NIS <?= htmlspecialchars($item['nis']) ?><?php endif; ?>
                                                        </small>
                                                    </td>
                                                    <td class="pkl-company">
                                                        <strong><?= htmlspecialchars($item['nama_perusahaan'] ?? '-') ?></strong>
                                                        <?php if (!empty($item['alamat'])): ?>
                                                            <div class="small text-muted"><?= nl2br(htmlspecialchars($item['alamat'])) ?></div>
                                                        <?php endif; ?>
                                                        <?php if (!empty($pembimbing_industri)): ?>
                                                            <div class="small mt-1"><i class="fas fa-user-tie me-1 text-muted"></i><?= htmlspecialchars($pembimbing_industri) ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="pkl-date">
                                                        <?= htmlspecialchars(format_tanggal_pkl($item['mulai'])) ?><br>
                                                        <small class="text-muted">s.d. <?= htmlspecialchars(format_tanggal_pkl($item['akhir'])) ?></small>
                                                    </td>
                                                    <td><span class="badge text-bg-<?= htmlspecialchars($status[1]) ?>"><?= htmlspecialchars($status[0]) ?></span></td>
                                                    <td>
                                                        <?php if ($abs_today): ?>
                                                            <span class="badge text-bg-success mb-1"><i class="fas fa-check-circle me-1"></i>Absen <?= date('H:i', strtotime($abs_today['waktu_absen'])) ?></span>
                                                        <?php else: ?>
                                                            <span class="badge text-bg-warning text-dark mb-1"><i class="fas fa-clock me-1"></i>Belum Absen</span>
                                                        <?php endif; ?>
                                                        <div class="small text-muted">
                                                            Hadir: <strong><?= $tot_hadir ?></strong> &bull; Jurnal: <strong><?= $tot_jurnal ?></strong>
                                                        </div>
                                                    </td>
                                                    <td class="pkl-score"><?= $item['nilai_pkl'] !== null && $item['nilai_pkl'] !== '' ? htmlspecialchars($item['nilai_pkl']) : '-' ?></td>
                                                    <td class="text-nowrap">
                                                        <?php if ($sid > 0): ?>
                                                            <button class="btn btn-sm btn-success" type="button" onclick="openMonitoringSiswa(<?= $sid ?>)" title="Lihat Selfie &amp; Jurnal PKL Siswa">
                                                                <i class="fas fa-camera"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                        <button class="btn btn-sm btn-warning text-dark" data-bs-toggle="modal" data-bs-target="#nilaiCapaianPklModal" data-pkl='<?= $item_json ?>' title="Isi Nilai per Capaian Kompetensi">
                                                            <i class="fas fa-award"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#detailPklModal" data-pkl='<?= $item_json ?>' title="Detail Bimbingan">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#editPklModal" data-pkl='<?= $item_json ?>' title="Edit Bimbingan">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Tampilan HP / Mobile: Card per Siswa -->
                                <div class="d-md-none p-3" id="bimbinganMobileCards">
                                    <div class="d-flex flex-column gap-3">
                                        <?php foreach ($bimbingan_prepared as $bp):
                                            $item = $bp['item'];
                                            $sid = $bp['sid'];
                                            $status = $bp['status'];
                                            $pembimbing_industri = $bp['pembimbing_industri'];
                                            $abs_today = $bp['abs_today'];
                                            $tot_hadir = $bp['tot_hadir'];
                                            $tot_jurnal = $bp['tot_jurnal'];
                                            $foto_utama = $bp['foto_utama'];
                                            $item_json = $bp['item_json'];
                                            $nama_raw = trim((string)($item['nama_siswa'] ?? 'Siswa'));
                                            $parts = preg_split('/\s+/', $nama_raw);
                                            $initials = count($parts) >= 2
                                                ? strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1))
                                                : strtoupper(substr($nama_raw, 0, 2));
                                        ?>
                                            <div class="pkl-mobile-card">
                                                <div class="pkl-mc-header">
                                                    <div class="pkl-mc-avatar">
                                                        <?php if ($foto_utama !== ''): ?>
                                                            <img src="<?= htmlspecialchars($foto_utama) ?>" alt="<?= htmlspecialchars($nama_raw) ?>" onclick="previewFotoPkl('<?= htmlspecialchars($foto_utama, ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($nama_raw, ENT_QUOTES, 'UTF-8') ?>')">
                                                        <?php else: ?>
                                                            <?= htmlspecialchars($initials ?: 'PK') ?>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="flex-grow-1 min-w-0">
                                                        <div class="pkl-mc-name"><?= htmlspecialchars($nama_raw) ?></div>
                                                        <div class="pkl-mc-sub">
                                                            <?= htmlspecialchars($item['nama_kelas'] ?? '-') ?>
                                                            <?php if (!empty($item['nis'])): ?> &bull; NIS <?= htmlspecialchars($item['nis']) ?><?php endif; ?>
                                                        </div>
                                                    </div>
                                                    <span class="badge rounded-pill text-bg-<?= htmlspecialchars($status[1]) ?> flex-shrink-0"><?= htmlspecialchars($status[0]) ?></span>
                                                </div>

                                                <div class="pkl-mc-info">
                                                    <div class="pkl-mc-info-row">
                                                        <i class="fas fa-building text-success"></i>
                                                        <div>
                                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($item['nama_perusahaan'] ?? '-') ?></div>
                                                            <?php if (!empty($pembimbing_industri)): ?>
                                                                <div class="text-muted" style="font-size:0.78rem;"><i class="fas fa-user-tie me-1"></i><?= htmlspecialchars($pembimbing_industri) ?></div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                    <div class="pkl-mc-info-row">
                                                        <i class="far fa-calendar-alt text-primary"></i>
                                                        <span><?= htmlspecialchars(format_tanggal_pkl($item['mulai'])) ?> s.d. <?= htmlspecialchars(format_tanggal_pkl($item['akhir'])) ?></span>
                                                    </div>
                                                </div>

                                                <div class="pkl-mc-monitor">
                                                    <div class="d-flex align-items-center justify-content-between mb-2">
                                                        <span class="small fw-semibold text-muted">Absen Hari Ini</span>
                                                        <?php if ($abs_today): ?>
                                                            <span class="badge text-bg-success"><i class="fas fa-check-circle me-1"></i>Hadir <?= date('H:i', strtotime($abs_today['waktu_absen'])) ?></span>
                                                        <?php else: ?>
                                                            <span class="badge text-bg-warning text-dark"><i class="fas fa-clock me-1"></i>Belum Absen</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="pkl-mc-stats-grid">
                                                        <div class="pkl-mc-stat-box">
                                                            <span class="lbl">Total Hadir</span>
                                                            <span class="val text-success"><?= $tot_hadir ?></span>
                                                        </div>
                                                        <div class="pkl-mc-stat-box">
                                                            <span class="lbl">Total Jurnal</span>
                                                            <span class="val text-primary"><?= $tot_jurnal ?></span>
                                                        </div>
                                                        <div class="pkl-mc-stat-box">
                                                            <span class="lbl">Nilai PKL</span>
                                                            <span class="val" style="color:#0f766e;"><?= $item['nilai_pkl'] !== null && $item['nilai_pkl'] !== '' ? htmlspecialchars($item['nilai_pkl']) : '-' ?></span>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="pkl-mc-actions">
                                                    <?php if ($sid > 0): ?>
                                                        <button class="btn btn-sm btn-success" type="button" onclick="openMonitoringSiswa(<?= $sid ?>)">
                                                            <i class="fas fa-camera me-1"></i>Selfie &amp; Jurnal
                                                        </button>
                                                    <?php endif; ?>
                                                    <button class="btn btn-sm btn-warning text-dark" type="button" data-bs-toggle="modal" data-bs-target="#nilaiCapaianPklModal" data-pkl='<?= $item_json ?>'>
                                                        <i class="fas fa-award me-1"></i>Nilai
                                                    </button>
                                                    <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#detailPklModal" data-pkl='<?= $item_json ?>'>
                                                        <i class="fas fa-eye me-1"></i>Detail
                                                    </button>
                                                    <button class="btn btn-sm btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#editPklModal" data-pkl='<?= $item_json ?>'>
                                                        <i class="fas fa-edit me-1"></i>Edit
                                                    </button>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div id="hasilFilterKosong" class="d-none p-4 text-center text-muted">Tidak ada siswa yang cocok dengan pencarian.</div>
                                <div id="bimbinganPaginationBar" class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-3 border-top bg-light">
                                    <div class="d-flex align-items-center gap-2 small text-muted">
                                        <span id="bimbinganPageInfo">Menampilkan 0 data</span>
                                        <select id="bimbinganPerPage" class="form-select form-select-sm" style="width:auto;" onchange="changeBimbinganPerPage(this.value)">
                                            <option value="all" selected>Semua</option>
                                            <option value="5">5 / hal</option>
                                            <option value="10">10 / hal</option>
                                            <option value="20">20 / hal</option>
                                            <option value="50">50 / hal</option>
                                        </select>
                                    </div>
                                    <nav aria-label="Pagination Daftar Bimbingan PKL">
                                        <ul class="pagination pagination-sm mb-0" id="bimbinganPaginationList"></ul>
                                    </nav>
                                </div>
                            <?php endif; ?>
                        </section>
                    </div>

                    <!-- TAB 2: MONITORING KEHADIRAN (SPA LAZY) -->
                    <div class="tab-pane fade" id="tab-kehadiran" role="tabpanel">
                        <section class="pkl-panel">
                            <div class="pkl-panel-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div>
                                    <h2><i class="fas fa-camera me-2 text-success"></i>Monitoring Kehadiran PKL (Foto Selfie)</h2>
                                    <small class="text-muted">Cek foto selfie kehadiran harian siswa bimbingan dan berikan validasi atau catatan.</small>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <input type="date" id="filterAbsenTanggal" class="form-control form-control-sm" style="width:auto;" title="Filter tanggal absensi">
                                    <select id="filterAbsenSiswa" class="form-select form-select-sm" style="width:auto; min-width:170px;">
                                        <option value="">Semua Siswa Bimbingan</option>
                                        <?php foreach ($siswa_meta_map as $sid => $meta): ?>
                                            <option value="<?= $sid ?>"><?= htmlspecialchars($meta['nama_siswa'] ?? '-') ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <select id="filterAbsenStatus" class="form-select form-select-sm" style="width:auto;">
                                        <option value="">Semua Status</option>
                                        <option value="hadir">Hadir</option>
                                        <option value="izin">Izin</option>
                                        <option value="sakit">Sakit</option>
                                    </select>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="resetFilterAbsen()">Reset</button>
                                    <button type="button" class="btn btn-sm btn-outline-success" onclick="loadTabKehadiran(true)" title="Muat ulang"><i class="fas fa-sync-alt"></i></button>
                                </div>
                            </div>
                            <div id="kehadiranContentWrap">
                                <div class="p-5 text-center text-muted small">Klik tab ini untuk memuat data kehadiran selfie PKL.</div>
                            </div>
                        </section>
                    </div>

                    <!-- TAB 3: MONITORING JURNAL HARIAN (SPA LAZY) -->
                    <div class="tab-pane fade" id="tab-jurnal" role="tabpanel">
                        <section class="pkl-panel">
                            <div class="pkl-panel-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div>
                                    <h2><i class="fas fa-book-open me-2 text-primary"></i>Monitoring Jurnal Harian PKL</h2>
                                    <small class="text-muted">Laporan kegiatan harian beserta foto dokumentasi dari siswa bimbingan Anda.</small>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <input type="date" id="filterJurnalTanggal" class="form-control form-control-sm" style="width:auto;" title="Filter tanggal jurnal">
                                    <select id="filterJurnalSiswa" class="form-select form-select-sm" style="width:auto; min-width:170px;">
                                        <option value="">Semua Siswa Bimbingan</option>
                                        <?php foreach ($siswa_meta_map as $sid => $meta): ?>
                                            <option value="<?= $sid ?>"><?= htmlspecialchars($meta['nama_siswa'] ?? '-') ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <select id="filterJurnalValidasi" class="form-select form-select-sm" style="width:auto;">
                                        <option value="">Semua Validasi</option>
                                        <option value="menunggu">Menunggu</option>
                                        <option value="disetujui">Disetujui</option>
                                        <option value="revisi">Perlu Revisi</option>
                                    </select>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="resetFilterJurnal()">Reset</button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="loadTabJurnal(true)" title="Muat ulang"><i class="fas fa-sync-alt"></i></button>
                                </div>
                            </div>
                            <div id="jurnalContentWrap">
                                <div class="p-5 text-center text-muted small">Klik tab ini untuk memuat jurnal harian siswa PKL.</div>
                            </div>
                        </section>
                    </div>

                    <!-- TAB 4: LAPORAN PKL SISWA (SPA LAZY) -->
                    <div class="tab-pane fade" id="tab-laporan" role="tabpanel">
                        <section class="pkl-panel">
                            <div class="pkl-panel-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div>
                                    <h2><i class="fas fa-file-pdf me-2 text-danger"></i>Laporan PKL Siswa</h2>
                                    <div class="small text-muted">Berkas laporan PKL yang diunggah oleh siswa bimbingan Anda</div>
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <input type="search" id="cariLaporanPkl" class="form-control form-control-sm" style="min-width:210px;" placeholder="Cari siswa / judul / DUDI..." oninput="filterLaporanPkl()">
                                    <select id="filterStatusLaporanPkl" class="form-select form-select-sm" style="width:auto;" onchange="filterLaporanPkl()">
                                        <option value="">Semua Status</option>
                                        <option value="menunggu">Menunggu Review</option>
                                        <option value="disetujui">Disetujui</option>
                                        <option value="revisi">Perlu Revisi</option>
                                    </select>
                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="loadTabLaporan(true)" title="Muat ulang"><i class="fas fa-sync-alt"></i></button>
                                </div>
                            </div>
                            <div id="laporanContentWrap">
                                <div class="p-5 text-center text-muted small">Klik tab ini untuk memuat daftar laporan PKL siswa.</div>
                            </div>
                        </section>
                    </div>
                </div>
            <?php endif; ?>

            <footer class="text-center mt-3 py-3">
                <i class="fas fa-school me-2"></i>E-Poin - Sistem Informasi Akademik &copy; <?= date('Y') ?>
            </footer>
        </main>

        <?php include __DIR__ . '/partials/bimbingan_pkl_modals.php'; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>window.PKL_CAPAIAN_MASTER = <?= json_encode($capaian_master_rows, JSON_UNESCAPED_UNICODE) ?>;</script>
    <script src="../assets/js/guru-bimbingan-pkl.js?v=<?= filemtime(__DIR__ . '/../assets/js/guru-bimbingan-pkl.js') ?>"></script>
</body>
</html>

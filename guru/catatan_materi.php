<?php
session_start();
include '../config/koneksi.php';

if (file_exists('../config/app_config.php')) { include '../config/app_config.php'; }
$currentPage = basename($_SERVER['SCRIPT_NAME']);

// Autentikasi: Pastikan pengguna adalah guru atau walas
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true)) {
    header("Location: ../login.php");
    exit;
}

$id_guru = (int)($_SESSION['id_guru'] ?? 0);
$flash_msg = '';
$flash_type = 'success';

// Ambil daftar kelas yang diampu guru (fallback semua kelas jika mapping kosong)
$kelas_list = [];
$allowed_kelas = [];
if ($id_guru > 0) {
    $stK = @$conn->prepare("
        SELECT DISTINCT k.id_kelas, k.nama_kelas
        FROM guru_mapel_kelas gm
        JOIN tb_kelas k ON gm.id_kelas = k.id_kelas
        WHERE gm.id_guru = ?
        ORDER BY k.nama_kelas ASC
    ");
    if ($stK) {
        $stK->bind_param('i', $id_guru);
        if ($stK->execute()) {
            $rkRes = $stK->get_result();
            while ($rk = $rkRes->fetch_assoc()) {
                $kelas_list[] = $rk;
                $allowed_kelas[(int)$rk['id_kelas']] = true;
            }
        }
        $stK->close();
    }
}
if (empty($kelas_list)) {
    $kelas_result = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas");
    if ($kelas_result) {
        while ($row = $kelas_result->fetch_assoc()) {
            $kelas_list[] = $row;
            $allowed_kelas[(int)$row['id_kelas']] = true;
        }
    }
}

// Ambil daftar mapel yang diampu guru (fallback semua mapel jika kosong)
$mapel_list = [];
if ($id_guru > 0) {
    $stM = @$conn->prepare("
        SELECT DISTINCT m.id_mapel, m.nama_mapel
        FROM mapel m
        WHERE m.id_mapel IN (
            SELECT id_mapel FROM guru_mapel WHERE id_guru = ?
            UNION
            SELECT id_mapel FROM guru_mapel_kelas WHERE id_guru = ?
        )
        ORDER BY m.nama_mapel ASC
    ");
    if ($stM) {
        $stM->bind_param('ii', $id_guru, $id_guru);
        if ($stM->execute()) {
            $rmRes = $stM->get_result();
            while ($rm = $rmRes->fetch_assoc()) {
                $mapel_list[] = $rm;
            }
        }
        $stM->close();
    }
}
if (empty($mapel_list)) {
    if ($rM = @$conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel ASC")) {
        while ($rm = $rM->fetch_assoc()) {
            $mapel_list[] = $rm;
        }
    }
}

// Proses POST: Tambah / Edit / Hapus Jurnal Materi (langsung tanpa perlu isi kehadiran siswa)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id_guru > 0) {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'save_jurnal') {
        $edit_id   = (int)($_POST['id_absensi_guru'] ?? 0);
        $id_kelas  = (int)($_POST['id_kelas'] ?? 0);
        $id_mapel  = (int)($_POST['id_mapel'] ?? 0);
        $tanggal   = trim((string)($_POST['tanggal'] ?? date('Y-m-d')));
        $jam_mulai = trim((string)($_POST['jam_mulai'] ?? ''));
        $jam_selesai = trim((string)($_POST['jam_selesai'] ?? ''));
        $materi    = trim((string)($_POST['materi_pembahasan'] ?? ''));

        if ($id_kelas <= 0 || $id_mapel <= 0 || $tanggal === '' || $materi === '') {
            $flash_msg = 'Mohon lengkapi Tanggal, Kelas, Mata Pelajaran, dan Kegiatan/Materi.';
            $flash_type = 'danger';
        } else {
            $jm = $jam_mulai !== '' ? $jam_mulai : null;
            $js = $jam_selesai !== '' ? $jam_selesai : null;

            if ($edit_id > 0) {
                $stUpd = $conn->prepare("
                    UPDATE absensi_guru
                    SET id_kelas = ?, id_mapel = ?, tanggal = ?, jam_mulai = ?, jam_selesai = ?, materi_pembahasan = ?
                    WHERE id_absensi_guru = ? AND id_guru = ?
                ");
                if ($stUpd) {
                    $stUpd->bind_param('iissssii', $id_kelas, $id_mapel, $tanggal, $jm, $js, $materi, $edit_id, $id_guru);
                    if ($stUpd->execute()) {
                        $flash_msg = 'Jurnal materi berhasil diperbarui.';
                        $flash_type = 'success';
                    } else {
                        $flash_msg = 'Gagal memperbarui jurnal (pastikan tidak bentrok dengan tanggal & kelas yang sama).';
                        $flash_type = 'danger';
                    }
                    $stUpd->close();
                }
            } else {
                $status_default = 'Hadir';
                $stIns = $conn->prepare("
                    INSERT INTO absensi_guru (id_guru, id_kelas, id_mapel, tanggal, jam_mulai, jam_selesai, status_kehadiran, materi_pembahasan)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        id_mapel = VALUES(id_mapel),
                        jam_mulai = COALESCE(VALUES(jam_mulai), jam_mulai),
                        jam_selesai = COALESCE(VALUES(jam_selesai), jam_selesai),
                        materi_pembahasan = VALUES(materi_pembahasan)
                ");
                if ($stIns) {
                    $stIns->bind_param('iiisssss', $id_guru, $id_kelas, $id_mapel, $tanggal, $jm, $js, $status_default, $materi);
                    if ($stIns->execute()) {
                        $flash_msg = 'Jurnal materi berhasil disimpan.';
                        $flash_type = 'success';
                    } else {
                        $flash_msg = 'Gagal menyimpan jurnal materi: ' . $stIns->error;
                        $flash_type = 'danger';
                    }
                    $stIns->close();
                }
            }
        }
    } elseif ($action === 'delete_jurnal') {
        $del_id = (int)($_POST['id_absensi_guru'] ?? 0);
        if ($del_id > 0) {
            $stDel = $conn->prepare("DELETE FROM absensi_guru WHERE id_absensi_guru = ? AND id_guru = ?");
            if ($stDel) {
                $stDel->bind_param('ii', $del_id, $id_guru);
                if ($stDel->execute()) {
                    $flash_msg = 'Jurnal materi berhasil dihapus.';
                    $flash_type = 'success';
                }
                $stDel->close();
            }
        }
    }
}

// Filter
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_tanggal_mulai = isset($_GET['filter_tanggal_mulai']) && !empty($_GET['filter_tanggal_mulai']) ? $_GET['filter_tanggal_mulai'] : date('Y-m-01');
$filter_tanggal_akhir = isset($_GET['filter_tanggal_akhir']) && !empty($_GET['filter_tanggal_akhir']) ? $_GET['filter_tanggal_akhir'] : date('Y-m-t');

// Query jurnal materi (urutan kronologis dulu untuk nomor pertemuan per kelas-mapel)
$sql = "SELECT ag.id_absensi_guru, ag.id_kelas, ag.id_mapel, ag.tanggal, ag.jam_mulai, ag.jam_selesai, ag.materi_pembahasan,
               k.nama_kelas, m.nama_mapel
        FROM absensi_guru ag
        LEFT JOIN tb_kelas k ON ag.id_kelas = k.id_kelas
        LEFT JOIN mapel m ON ag.id_mapel = m.id_mapel
        WHERE ag.id_guru = ? AND ag.tanggal BETWEEN ? AND ?";

$params = [$id_guru, $filter_tanggal_mulai, $filter_tanggal_akhir];
$types = "iss";

if ($filter_kelas > 0) {
    $sql .= " AND ag.id_kelas = ?";
    $params[] = $filter_kelas;
    $types .= "i";
}
if ($filter_mapel > 0) {
    $sql .= " AND ag.id_mapel = ?";
    $params[] = $filter_mapel;
    $types .= "i";
}

$sql .= " ORDER BY ag.tanggal ASC, ag.jam_mulai ASC, ag.id_absensi_guru ASC";

$stmt = $conn->prepare($sql);
if ($stmt === false) {
    die("Prepare statement gagal: " . htmlspecialchars($conn->error));
}

$stmt->bind_param($types, ...$params);
$stmt->execute();
$result_materi = $stmt->get_result();
$raw_chronological = [];
if ($result_materi) {
    while ($row = $result_materi->fetch_assoc()) {
        $raw_chronological[] = $row;
    }
}
$stmt->close();

$pertemuan_counter = [];
foreach ($raw_chronological as &$row) {
    $gKey = (int)($row['id_kelas'] ?? 0) . '_' . (int)($row['id_mapel'] ?? 0);
    if (!isset($pertemuan_counter[$gKey])) {
        $pertemuan_counter[$gKey] = 0;
    }
    $pertemuan_counter[$gKey]++;
    $row['pertemuan_ke'] = $pertemuan_counter[$gKey];
}
unset($row);

$catatan_materi = array_reverse($raw_chronological);
$default_mapel_id = (count($mapel_list) === 1) ? (int)$mapel_list[0]['id_mapel'] : $filter_mapel;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jurnal Materi - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        body { background: #f3f6fb; color: #172033; }
        .jurnal-hero {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 18px 22px;
            margin-bottom: 16px;
            border-radius: 16px;
            background: linear-gradient(120deg, #064e3b 0%, #0f766e 65%, #14b8a6 100%);
            color: #fff;
            box-shadow: 0 8px 22px rgba(15, 118, 110, 0.16);
        }
        .jurnal-hero h1 { margin: 0 0 3px; font-size: clamp(1.15rem, 2vw, 1.5rem); font-weight: 750; }
        .jurnal-hero p { margin: 0; color: rgba(255,255,255,.88); font-size: 0.85rem; }
        /* Card sederhana & bersih untuk tampilan HP */
        .jurnal-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-left: 4px solid #0f766e;
            border-radius: 14px;
            padding: 13px 14px;
            box-shadow: 0 3px 10px rgba(15, 23, 42, 0.04);
        }
        .jurnal-card-body {
            background: #f8fafc;
            border-radius: 10px;
            padding: 9px 11px;
            margin: 9px 0 10px;
            font-size: 0.87rem;
            color: #1e293b;
            line-height: 1.5;
            white-space: pre-line;
        }
        @media (max-width: 767.98px) {
            .jurnal-hero { flex-direction: column; align-items: stretch; padding: 16px; }
            .jurnal-hero .btn { width: 100%; }
            #cariJurnalMateri { max-width: 100% !important; width: 100%; }
        }
    </style>
</head>
<body>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>
            <div class="welcome-text"><i class="fas fa-book-reader me-2"></i>Jurnal Materi</div>
        </div>
        <div class="d-flex gap-2"><a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a></div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column" style="min-width:0;">
            <!-- Header Ringkas + Tombol Tambah Langsung -->
            <div class="jurnal-hero">
                <div>
                    <h1><i class="fas fa-book-open me-2"></i>Jurnal Materi</h1>
                    <p>Catatan kegiatan &amp; capaian materi harian di kelas tanpa perlu mengisi kehadiran siswa.</p>
                </div>
                <button type="button" class="btn btn-light text-success fw-bold rounded-pill px-3 flex-shrink-0" onclick="openTambahJurnal()">
                    <i class="fas fa-plus-circle me-1"></i>Tambah Jurnal Materi
                </button>
            </div>

            <?php if ($flash_msg !== ''): ?>
                <div class="alert alert-<?= htmlspecialchars($flash_type) ?> alert-dismissible fade show rounded-3 py-2 px-3 small" role="alert">
                    <?= htmlspecialchars($flash_msg) ?>
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
            <?php endif; ?>

            <!-- Filter Ringkas -->
            <div class="card border-0 shadow-sm rounded-4 mb-3">
                <div class="card-body p-3">
                    <form method="GET" class="row g-2 align-items-end">
                        <div class="col-6 col-md-3">
                            <label for="filter_tanggal_mulai" class="form-label small fw-semibold mb-1">Dari Tanggal</label>
                            <input type="date" name="filter_tanggal_mulai" id="filter_tanggal_mulai" class="form-control form-control-sm" value="<?= htmlspecialchars($filter_tanggal_mulai) ?>">
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="filter_tanggal_akhir" class="form-label small fw-semibold mb-1">Sampai Tanggal</label>
                            <input type="date" name="filter_tanggal_akhir" id="filter_tanggal_akhir" class="form-control form-control-sm" value="<?= htmlspecialchars($filter_tanggal_akhir) ?>">
                        </div>
                        <div class="col-6 col-md-2">
                            <label for="filter_kelas" class="form-label small fw-semibold mb-1">Kelas</label>
                            <select name="filter_kelas" id="filter_kelas" class="form-select form-select-sm">
                                <option value="0">Semua Kelas</option>
                                <?php foreach ($kelas_list as $kelas): ?>
                                <option value="<?= (int)$kelas['id_kelas'] ?>" <?= $filter_kelas == $kelas['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($kelas['nama_kelas']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label for="filter_mapel" class="form-label small fw-semibold mb-1">Mata Pelajaran</label>
                            <select name="filter_mapel" id="filter_mapel" class="form-select form-select-sm">
                                <option value="0">Semua Mapel</option>
                                <?php foreach ($mapel_list as $mp): ?>
                                <option value="<?= (int)$mp['id_mapel'] ?>" <?= $filter_mapel == $mp['id_mapel'] ? 'selected' : '' ?>><?= htmlspecialchars($mp['nama_mapel']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-2">
                            <button type="submit" class="btn btn-sm btn-success w-100 rounded-pill fw-semibold">
                                <i class="fas fa-filter me-1"></i>Tampilkan
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Daftar Jurnal Materi -->
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="fw-bold text-dark">
                        <i class="fas fa-list-ul text-success me-2"></i>Daftar Jurnal Materi
                        <span class="badge bg-success-subtle text-success rounded-pill ms-1"><?= count($catatan_materi) ?></span>
                    </div>
                    <?php if (!empty($catatan_materi)): ?>
                    <input type="search" id="cariJurnalMateri" class="form-control form-control-sm rounded-pill px-3" style="max-width:250px;" placeholder="Cari materi / kelas / mapel...">
                    <?php endif; ?>
                </div>

                <?php if (empty($catatan_materi)): ?>
                    <div class="p-5 text-center text-muted">
                        <i class="fas fa-book-open fa-2x mb-2 opacity-50 d-block"></i>
                        <div class="fw-semibold">Belum ada jurnal materi pada rentang tanggal ini.</div>
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3 mt-3" onclick="openTambahJurnal()">
                            <i class="fas fa-plus me-1"></i>Tambah Jurnal Pertama
                        </button>
                    </div>
                <?php else: ?>
                    <!-- Tampilan PC / Desktop: Tabel Ringkas -->
                    <div class="table-responsive d-none d-md-block">
                        <table class="table table-hover align-middle mb-0" id="tabelJurnalMateri">
                            <thead class="table-light small text-uppercase text-muted">
                                <tr>
                                    <th style="width:95px;">Pertemuan</th>
                                    <th style="width:135px;">Tanggal &amp; Jam</th>
                                    <th>Kelas &amp; Mapel</th>
                                    <th>Kegiatan / Capaian Materi</th>
                                    <th style="width:110px;" class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($catatan_materi as $catatan):
                                    $jamMulaiShort = !empty($catatan['jam_mulai']) ? substr((string)$catatan['jam_mulai'], 0, 5) : '';
                                    $jamSelesaiShort = !empty($catatan['jam_selesai']) ? substr((string)$catatan['jam_selesai'], 0, 5) : '';
                                    $jamTxt = ($jamMulaiShort !== '' || $jamSelesaiShort !== '') ? trim($jamMulaiShort . ' - ' . $jamSelesaiShort, ' -') : '';
                                    $materiVal = trim((string)($catatan['materi_pembahasan'] ?? ''));
                                    $rowJson = htmlspecialchars(json_encode([
                                        'id'          => (int)$catatan['id_absensi_guru'],
                                        'id_kelas'    => (int)$catatan['id_kelas'],
                                        'id_mapel'    => (int)$catatan['id_mapel'],
                                        'tanggal'     => (string)$catatan['tanggal'],
                                        'jam_mulai'   => $jamMulaiShort,
                                        'jam_selesai' => $jamSelesaiShort,
                                        'materi'      => $materiVal,
                                    ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Ke-<?= (int)$catatan['pertemuan_ke'] ?></span>
                                    </td>
                                    <td class="text-nowrap small">
                                        <div class="fw-bold text-dark"><?= htmlspecialchars(date('d M Y', strtotime($catatan['tanggal']))) ?></div>
                                        <?php if ($jamTxt !== ''): ?>
                                            <div class="text-muted"><i class="far fa-clock me-1"></i><?= htmlspecialchars($jamTxt) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle mb-1"><?= htmlspecialchars($catatan['nama_kelas'] ?? 'N/A') ?></span>
                                        <div class="fw-semibold text-dark small"><?= htmlspecialchars($catatan['nama_mapel'] ?? 'N/A') ?></div>
                                    </td>
                                    <td class="small" style="min-width:260px;">
                                        <?= $materiVal !== '' ? nl2br(htmlspecialchars($materiVal)) : '<span class="text-muted fst-italic">Belum ada catatan materi</span>' ?>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2" data-jurnal="<?= $rowJson ?>" onclick="openEditJurnal(this)" title="Edit Jurnal">
                                            <i class="fas fa-pen"></i>
                                        </button>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus jurnal materi ini?')">
                                            <input type="hidden" name="action" value="delete_jurnal">
                                            <input type="hidden" name="id_absensi_guru" value="<?= (int)$catatan['id_absensi_guru'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2" title="Hapus Jurnal"><i class="fas fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Tampilan HP / Mobile: Card Sederhana & Fokus Materi -->
                    <div class="d-md-none p-3" id="jurnalMateriMobileCards">
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($catatan_materi as $catatan):
                                $jamMulaiShort = !empty($catatan['jam_mulai']) ? substr((string)$catatan['jam_mulai'], 0, 5) : '';
                                $jamSelesaiShort = !empty($catatan['jam_selesai']) ? substr((string)$catatan['jam_selesai'], 0, 5) : '';
                                $jamTxt = ($jamMulaiShort !== '' || $jamSelesaiShort !== '') ? trim($jamMulaiShort . ' - ' . $jamSelesaiShort, ' -') : '';
                                $materiVal = trim((string)($catatan['materi_pembahasan'] ?? ''));
                                $rowJson = htmlspecialchars(json_encode([
                                    'id'          => (int)$catatan['id_absensi_guru'],
                                    'id_kelas'    => (int)$catatan['id_kelas'],
                                    'id_mapel'    => (int)$catatan['id_mapel'],
                                    'tanggal'     => (string)$catatan['tanggal'],
                                    'jam_mulai'   => $jamMulaiShort,
                                    'jam_selesai' => $jamSelesaiShort,
                                    'materi'      => $materiVal,
                                ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                            ?>
                            <div class="jurnal-card">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                    <div class="d-flex align-items-center gap-1 flex-wrap">
                                        <span class="badge bg-success-subtle text-success rounded-pill">Ke-<?= (int)$catatan['pertemuan_ke'] ?></span>
                                        <span class="badge bg-primary-subtle text-primary"><?= htmlspecialchars($catatan['nama_kelas'] ?? 'N/A') ?></span>
                                    </div>
                                    <span class="small text-muted text-nowrap"><?= htmlspecialchars(date('d M Y', strtotime($catatan['tanggal']))) ?></span>
                                </div>
                                <div class="fw-bold text-dark" style="font-size:0.93rem;">
                                    <?= htmlspecialchars($catatan['nama_mapel'] ?? 'N/A') ?>
                                    <?php if ($jamTxt !== ''): ?>
                                        <span class="fw-normal small text-muted ms-1">&bull; <?= htmlspecialchars($jamTxt) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="jurnal-card-body">
                                    <?= $materiVal !== '' ? htmlspecialchars($materiVal) : '<span class="text-muted fst-italic">Belum ada catatan materi.</span>' ?>
                                </div>
                                <div class="d-flex justify-content-end gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-jurnal="<?= $rowJson ?>" onclick="openEditJurnal(this)">
                                        <i class="fas fa-pen me-1"></i>Edit
                                    </button>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus jurnal materi ini?')">
                                        <input type="hidden" name="action" value="delete_jurnal">
                                        <input type="hidden" name="id_absensi_guru" value="<?= (int)$catatan['id_absensi_guru'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                            <i class="fas fa-trash me-1"></i>Hapus
                                        </button>
                                    </form>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div id="jurnalMateriKosong" class="d-none p-4 text-center text-muted small">
                        Tidak ada jurnal materi yang cocok dengan pencarian.
                    </div>
                <?php endif; ?>
            </div>

            <footer class="text-center mt-3 py-3">
                <i class="fas fa-school me-2"></i>E-Poin - Sistem Informasi Akademik &copy; <?= date('Y') ?>
            </footer>
        </div>
    </div>

    <!-- Modal Tambah / Edit Jurnal Materi (Tanpa Absensi Siswa) -->
    <div class="modal fade" id="modalJurnalMateri" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow rounded-4 overflow-hidden">
                <form method="POST">
                    <input type="hidden" name="action" value="save_jurnal">
                    <input type="hidden" name="id_absensi_guru" id="jm_id" value="0">
                    <div class="modal-header text-white" style="background:linear-gradient(120deg,#064e3b,#0f766e);">
                        <h5 class="modal-title fw-bold" id="jm_modal_title"><i class="fas fa-book-open me-2"></i>Tambah Jurnal Materi</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-6">
                                <label class="form-label small fw-bold">Tanggal <span class="text-danger">*</span></label>
                                <input type="date" name="tanggal" id="jm_tanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold">Kelas <span class="text-danger">*</span></label>
                                <select name="id_kelas" id="jm_kelas" class="form-select" required>
                                    <option value="">-- Pilih Kelas --</option>
                                    <?php foreach ($kelas_list as $kelas): ?>
                                    <option value="<?= (int)$kelas['id_kelas'] ?>" <?= $filter_kelas == $kelas['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($kelas['nama_kelas']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold">Mata Pelajaran <span class="text-danger">*</span></label>
                                <select name="id_mapel" id="jm_mapel" class="form-select" required>
                                    <option value="">-- Pilih Mata Pelajaran --</option>
                                    <?php foreach ($mapel_list as $mp): ?>
                                    <option value="<?= (int)$mp['id_mapel'] ?>" <?= $default_mapel_id == $mp['id_mapel'] ? 'selected' : '' ?>><?= htmlspecialchars($mp['nama_mapel']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold">Jam Mulai <span class="text-muted fw-normal">(Opsional)</span></label>
                                <input type="time" name="jam_mulai" id="jm_jam_mulai" class="form-control">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold">Jam Selesai <span class="text-muted fw-normal">(Opsional)</span></label>
                                <input type="time" name="jam_selesai" id="jm_jam_selesai" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold">Kegiatan / Capaian Materi <span class="text-danger">*</span></label>
                                <textarea name="materi_pembahasan" id="jm_materi" class="form-control" rows="4" placeholder="Contoh: Praktik instalasi jaringan LAN, pengenalan subnetting kelas C..." required></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success rounded-pill px-4 fw-semibold"><i class="fas fa-save me-1"></i>Simpan Jurnal</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('active');
            document.getElementById('sidebarOverlay').classList.toggle('active');
        }
        function closeSidebar() {
            document.getElementById('sidebar').classList.remove('active');
            document.getElementById('sidebarOverlay').classList.remove('active');
        }
        function openTambahJurnal() {
            document.getElementById('jm_modal_title').innerHTML = '<i class="fas fa-book-open me-2"></i>Tambah Jurnal Materi';
            document.getElementById('jm_id').value = '0';
            document.getElementById('jm_tanggal').value = '<?= date('Y-m-d') ?>';
            document.getElementById('jm_kelas').value = '<?= $filter_kelas > 0 ? (int)$filter_kelas : '' ?>';
            document.getElementById('jm_mapel').value = '<?= $default_mapel_id > 0 ? (int)$default_mapel_id : '' ?>';
            document.getElementById('jm_jam_mulai').value = '';
            document.getElementById('jm_jam_selesai').value = '';
            document.getElementById('jm_materi').value = '';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalJurnalMateri')).show();
        }
        function openEditJurnal(btn) {
            var raw = btn.getAttribute('data-jurnal');
            if (!raw) return;
            var d;
            try { d = JSON.parse(raw); } catch (e) { return; }
            document.getElementById('jm_modal_title').innerHTML = '<i class="fas fa-pen me-2"></i>Edit Jurnal Materi';
            document.getElementById('jm_id').value = d.id || 0;
            document.getElementById('jm_tanggal').value = d.tanggal || '';
            document.getElementById('jm_kelas').value = d.id_kelas || '';
            document.getElementById('jm_mapel').value = d.id_mapel || '';
            document.getElementById('jm_jam_mulai').value = d.jam_mulai || '';
            document.getElementById('jm_jam_selesai').value = d.jam_selesai || '';
            document.getElementById('jm_materi').value = d.materi || '';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalJurnalMateri')).show();
        }
        const cariJmEl = document.getElementById('cariJurnalMateri');
        if (cariJmEl) {
            cariJmEl.addEventListener('input', function () {
                const q = this.value.trim().toLowerCase();
                let visible = 0;
                document.querySelectorAll('#tabelJurnalMateri tbody tr').forEach(function (tr) {
                    const ok = !q || tr.textContent.toLowerCase().includes(q);
                    tr.style.display = ok ? '' : 'none';
                    if (ok) visible++;
                });
                document.querySelectorAll('#jurnalMateriMobileCards .jurnal-card').forEach(function (card) {
                    const ok = !q || card.textContent.toLowerCase().includes(q);
                    card.style.display = ok ? '' : 'none';
                });
                const emptyEl = document.getElementById('jurnalMateriKosong');
                if (emptyEl) emptyEl.classList.toggle('d-none', visible > 0);
            });
        }
    </script>
</body>
</html>

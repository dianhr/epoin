<?php
session_start();
require_once __DIR__ . '/../../config/koneksi.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header('Location: ../../login.php');
    exit;
}

$cari         = trim((string)($_GET['cari'] ?? ''));
$filter_guru  = (int)($_GET['id_guru'] ?? 0);
$filter_mapel = (int)($_GET['id_mapel'] ?? 0);

// Dropdown filter guru & mapel yang memiliki paket soal
$guru_opts = [];
$resG = @$conn->query("SELECT DISTINCT g.id_guru, g.nama_guru FROM paket_soal p JOIN guru g ON p.id_guru = g.id_guru ORDER BY g.nama_guru ASC");
if ($resG) {
    while ($r = $resG->fetch_assoc()) $guru_opts[] = $r;
}

$mapel_opts = [];
$resM = @$conn->query("SELECT DISTINCT m.id_mapel, m.nama_mapel FROM paket_soal p JOIN mapel m ON p.id_mapel = m.id_mapel ORDER BY m.nama_mapel ASC");
if ($resM) {
    while ($r = $resM->fetch_assoc()) $mapel_opts[] = $r;
}

// Query paket soal dari seluruh guru (mengacu ke guru/banksoal/soal.php)
$where  = [];
$types  = '';
$params = [];

if ($cari !== '') {
    $where[]  = "(p.nama_paket LIKE ? OR g.nama_guru LIKE ? OR m.nama_mapel LIKE ?)";
    $types   .= 'sss';
    $kw       = '%' . $cari . '%';
    $params[] = $kw;
    $params[] = $kw;
    $params[] = $kw;
}
if ($filter_guru > 0) {
    $where[]  = "p.id_guru = ?";
    $types   .= 'i';
    $params[] = $filter_guru;
}
if ($filter_mapel > 0) {
    $where[]  = "p.id_mapel = ?";
    $types   .= 'i';
    $params[] = $filter_mapel;
}

$sql = "
    SELECT
        p.*,
        g.nama_guru,
        g.nip AS nip_guru,
        m.nama_mapel,
        j.nama_jurusan,
        (SELECT COUNT(*) FROM soal s WHERE s.id_paket = p.id_paket) AS jumlah_soal
    FROM paket_soal p
    LEFT JOIN guru g ON p.id_guru = g.id_guru
    LEFT JOIN mapel m ON p.id_mapel = m.id_mapel
    LEFT JOIN jurusan j ON m.id_jurusan = j.id_jurusan
" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . "
    ORDER BY p.created_at DESC, p.id_paket DESC
";

$paket_list = [];
$total_soal_all = 0;
$guru_unik = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $paket_list[] = $row;
            $total_soal_all += (int)$row['jumlah_soal'];
            if (!empty($row['id_guru'])) $guru_unik[(int)$row['id_guru']] = true;
        }
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manajemen Soal - Dashboard Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background-color: #f3f6fb; }
        .stat-card { border: 1px solid #e6ecf5; border-radius: 14px; background: #fff; padding: 16px 20px; }
    </style>
</head>
<body>
<div class="container-fluid py-4 px-3 px-md-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-journal-text text-warning me-2"></i>Manajemen Bank Soal Guru</h3>
            <p class="text-muted small mb-0">Lihat, cetak, dan download seluruh paket soal yang dibuat oleh guru (Word &amp; Moodle XML).</p>
        </div>
        <a href="../admin.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Dashboard Admin
        </a>
    </div>

    <!-- Ringkasan -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4">
            <div class="stat-card">
                <div class="text-muted small">Total Paket Soal</div>
                <div class="fs-3 fw-bold text-primary"><?= count($paket_list) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-4">
            <div class="stat-card">
                <div class="text-muted small">Total Butir Soal</div>
                <div class="fs-3 fw-bold text-success"><?= $total_soal_all ?></div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="stat-card">
                <div class="text-muted small">Guru Pembuat Soal</div>
                <div class="fs-3 fw-bold text-dark"><?= count($guru_unik) ?></div>
            </div>
        </div>
    </div>

    <!-- Filter -->
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold text-muted mb-1">Cari Paket / Guru / Mapel</label>
                    <input type="text" name="cari" value="<?= htmlspecialchars($cari) ?>" class="form-control form-control-sm" placeholder="Ketik kata kunci...">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1">Filter Guru</label>
                    <select name="id_guru" class="form-select form-select-sm">
                        <option value="0">-- Semua Guru --</option>
                        <?php foreach ($guru_opts as $g): ?>
                        <option value="<?= (int)$g['id_guru'] ?>" <?= $filter_guru === (int)$g['id_guru'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($g['nama_guru']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1">Filter Mata Pelajaran</label>
                    <select name="id_mapel" class="form-select form-select-sm">
                        <option value="0">-- Semua Mapel --</option>
                        <?php foreach ($mapel_opts as $m): ?>
                        <option value="<?= (int)$m['id_mapel'] ?>" <?= $filter_mapel === (int)$m['id_mapel'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($m['nama_mapel']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="bi bi-search me-1"></i>Filter</button>
                    <a href="index.php" class="btn btn-outline-secondary btn-sm" title="Reset"><i class="bi bi-x-lg"></i></a>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabel Paket Soal -->
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width:55px;">No</th>
                            <th>Nama Paket Soal</th>
                            <th>Guru Pembuat</th>
                            <th>Mata Pelajaran</th>
                            <th class="text-center">Semester / Status</th>
                            <th class="text-center">Jumlah Soal</th>
                            <th>Dibuat</th>
                            <th class="text-end" style="width:280px;">Aksi Cetak &amp; Download</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($paket_list)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-5">
                                <i class="bi bi-inbox fs-2 d-block mb-2 opacity-50"></i>
                                Belum ada paket soal yang ditemukan.
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($paket_list as $i => $p): ?>
                        <tr>
                            <td class="text-center text-muted"><?= $i + 1 ?></td>
                            <td>
                                <div class="fw-semibold"><?= htmlspecialchars($p['nama_paket'] ?? '-') ?></div>
                                <?php if (!empty($p['nama_jurusan'])): ?>
                                <small class="text-muted"><?= htmlspecialchars($p['nama_jurusan']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-medium"><?= htmlspecialchars($p['nama_guru'] ?? '-') ?></div>
                                <?php if (!empty($p['nip_guru'])): ?>
                                <small class="text-muted">NIP. <?= htmlspecialchars($p['nip_guru']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($p['nama_mapel'] ?? '-') ?></td>
                            <td class="text-center">
                                <span class="badge bg-info-subtle text-info border border-info-subtle">Smt <?= htmlspecialchars((string)($p['semester'] ?? '-')) ?></span>
                                <?php if (!empty($p['status'])): ?>
                                <span class="badge bg-secondary-subtle text-secondary border"><?= htmlspecialchars(strtoupper((string)$p['status'])) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-primary rounded-pill px-3"><?= (int)$p['jumlah_soal'] ?> soal</span>
                            </td>
                            <td class="small text-muted">
                                <?= !empty($p['created_at']) ? date('d M Y', strtotime($p['created_at'])) : '-' ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="cetak.php?id_paket=<?= (int)$p['id_paket'] ?>" class="btn btn-primary btn-sm" title="Lihat &amp; Cetak Soal">
                                    <i class="bi bi-printer me-1"></i>Cetak
                                </a>
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-success dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bi bi-download me-1"></i>Download
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li>
                                            <a class="dropdown-item" href="download.php?id_paket=<?= (int)$p['id_paket'] ?>&kunci=0">
                                                <i class="bi bi-file-earmark-word text-primary me-2"></i>Word (.doc) — Naskah Soal
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item" href="download.php?id_paket=<?= (int)$p['id_paket'] ?>&kunci=1">
                                                <i class="bi bi-file-earmark-check text-success me-2"></i>Word (.doc) — Soal + Kunci
                                            </a>
                                        </li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            <a class="dropdown-item" href="../../guru/banksoal/export_xml.php?id_paket=<?= (int)$p['id_paket'] ?>">
                                                <i class="bi bi-filetype-xml text-warning me-2"></i>Moodle XML (.xml)
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php
include '../config/koneksi.php';
session_start();

// Generate CSRF token untuk mencegah double submit
if (empty($_SESSION['csrf_token_capaian'])) {
    $_SESSION['csrf_token_capaian'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token_capaian'];

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'])) {
    header("Location: ../login.php");
    exit;
}

$id_mapel = (int)($_GET['id'] ?? 0);
$error = '';
$success = '';

if (empty($id_mapel)) {
    header("Location: ../guru/index.php");
    exit;
}

// Jika guru atau walas, pastikan dia mengampu mapel ini (cek guru_mapel maupun guru_mapel_kelas)
if (in_array($_SESSION['level'], ['guru', 'walas']) && isset($_SESSION['id_guru'])) {
    $cek_guru_mapel = $conn->prepare("
        SELECT 1 FROM (
            SELECT id_guru, id_mapel FROM guru_mapel
            UNION
            SELECT id_guru, id_mapel FROM guru_mapel_kelas
        ) t
        WHERE t.id_guru = ? AND t.id_mapel = ?
        LIMIT 1
    ");
    $cek_guru_mapel->bind_param("ii", $_SESSION['id_guru'], $id_mapel);
    $cek_guru_mapel->execute();
    if ($cek_guru_mapel->get_result()->num_rows == 0) {
        header("Location: ../guru/index.php");
        exit;
    }
    $cek_guru_mapel->close();
}

// Ambil data mapel
$stmt = $conn->prepare("SELECT * FROM mapel WHERE id_mapel = ?");
$stmt->bind_param("i", $id_mapel);
$stmt->execute();
$mapel = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$mapel) {
    header("Location: data_pelajaran.php");
    exit;
}

// ---- Proses simpan / edit / hapus ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Cek CSRF token untuk mencegah double submit
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token_capaian']) {
        $error = "Token keamanan tidak valid. Silakan coba lagi.";
    } else {
        // Hapus token setelah digunakan agar tidak bisa dipakai ulang
        unset($_SESSION['csrf_token_capaian']);
        $_SESSION['csrf_token_capaian'] = bin2hex(random_bytes(32)); // Generate token baru untuk permintaan berikutnya
        
        $tingkat_kelas = in_array($_POST['tingkat_kelas'], ['X', 'XI', 'XII']) ? $_POST['tingkat_kelas'] : 'X';
    
    if (isset($_POST['simpan'])) {
        $kategori   = ($_POST['kategori'] === 'perlu_peningkatan') ? 'perlu_peningkatan' : 'mencapai';
        $keterangan = trim($_POST['keterangan']);
        $urutan     = (int)($_POST['urutan'] ?? 0);
        $semester_tipe = in_array($_POST['semester_tipe'], ['ganjil', 'genap']) ? $_POST['semester_tipe'] : 'ganjil';

        // Hitung semester_aktual sesuai aturan: X=1-2, XI=3-4, XII=5-6
        if ($tingkat_kelas === 'X') {
            $semester_aktual = ($semester_tipe === 'ganjil') ? 1 : 2;
        } elseif ($tingkat_kelas === 'XI') {
            $semester_aktual = ($semester_tipe === 'ganjil') ? 3 : 4;
        } elseif ($tingkat_kelas === 'XII') {
            $semester_aktual = ($semester_tipe === 'ganjil') ? 5 : 6;
        } else {
            $semester_aktual = 1; // Default
        }

        if ($keterangan === '') {
            $error = "Catatan capaian kompetensi tidak boleh kosong.";
        } else {
            $stmt = $conn->prepare("INSERT INTO mapel_capaian_kompetensi (id_mapel, kategori, urutan, keterangan, tingkat_kelas, semester_tipe, semester_aktual) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isisssi", $id_mapel, $kategori, $urutan, $keterangan, $tingkat_kelas, $semester_tipe, $semester_aktual);
            $stmt->execute();
            $stmt->close();
            header("Location: capaian_kompetensi.php?id=$id_mapel&tingkat=$tingkat_kelas&success=1");
            exit;
        }
    } elseif (isset($_POST['edit'])) {
        $id_capaian = (int)($_POST['id_capaian'] ?? 0);
        $kategori   = ($_POST['kategori'] === 'perlu_peningkatan') ? 'perlu_peningkatan' : 'mencapai';
        $keterangan = trim($_POST['keterangan']);
        $urutan     = (int)($_POST['urutan'] ?? 0);
        $semester_tipe = in_array($_POST['semester_tipe'], ['ganjil', 'genap']) ? $_POST['semester_tipe'] : 'ganjil';

        // Hitung semester_aktual sesuai aturan: X=1-2, XI=3-4, XII=5-6
        if ($tingkat_kelas === 'X') {
            $semester_aktual = ($semester_tipe === 'ganjil') ? 1 : 2;
        } elseif ($tingkat_kelas === 'XI') {
            $semester_aktual = ($semester_tipe === 'ganjil') ? 3 : 4;
        } elseif ($tingkat_kelas === 'XII') {
            $semester_aktual = ($semester_tipe === 'ganjil') ? 5 : 6;
        } else {
            $semester_aktual = 1; // Default
        }

        if ($keterangan === '') {
            $error = "Catatan capaian kompetensi tidak boleh kosong.";
        } else {
            $stmt = $conn->prepare("UPDATE mapel_capaian_kompetensi SET kategori = ?, urutan = ?, keterangan = ?, tingkat_kelas = ?, semester_tipe = ?, semester_aktual = ? WHERE id = ? AND id_mapel = ?");
            $stmt->bind_param("sisssiii", $kategori, $urutan, $keterangan, $tingkat_kelas, $semester_tipe, $semester_aktual, $id_capaian, $id_mapel);
            $stmt->execute();
            $stmt->close();
            header("Location: capaian_kompetensi.php?id=$id_mapel&tingkat=$tingkat_kelas&success=1");
            exit;
        }
    }
    } // Tutup blok else CSRF
}

// Proses hapus via GET
if (isset($_GET['hapus'])) {
    $id_capaian = (int)$_GET['hapus'];
    $tingkat_back = in_array($_GET['tingkat'] ?? '', ['X', 'XI', 'XII'], true) ? $_GET['tingkat'] : 'X';
    $stmt = $conn->prepare("DELETE FROM mapel_capaian_kompetensi WHERE id = ? AND id_mapel = ?");
    $stmt->bind_param("ii", $id_capaian, $id_mapel);
    $stmt->execute();
    $stmt->close();
    header("Location: capaian_kompetensi.php?id=$id_mapel&tingkat=$tingkat_back&deleted=1");
    exit;
}

if (isset($_GET['deleted'])) {
    $success = "Catatan berhasil dihapus.";
}
if (isset($_GET['success'])) {
    $success = "Catatan Capaian Kompetensi berhasil diproses.";
}

// Daftar tingkat kelas yang didukung
$tingkat_kelas_list = ['X', 'XI', 'XII'];
$selected_tingkat = in_array($_GET['tingkat'] ?? '', $tingkat_kelas_list, true) ? $_GET['tingkat'] : 'X';

// Mode edit
$edit_data = null;
if (isset($_GET['edit'])) {
    $id_capaian = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM mapel_capaian_kompetensi WHERE id = ? AND id_mapel = ?");
    $stmt->bind_param("ii", $id_capaian, $id_mapel);
    $stmt->execute();
    $edit_data = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($edit_data && in_array($edit_data['tingkat_kelas'] ?? '', $tingkat_kelas_list, true)) {
        $selected_tingkat = $edit_data['tingkat_kelas'];
    }
}

// Ambil daftar capaian kompetensi utk mapel ini dan tingkat yang dipilih
$capaian_list = ['mencapai' => [], 'perlu_peningkatan' => []];
$stmt = $conn->prepare("SELECT * FROM mapel_capaian_kompetensi WHERE id_mapel = ? AND tingkat_kelas = ? ORDER BY kategori ASC, semester_aktual ASC, urutan ASC, id ASC");
$stmt->bind_param("is", $id_mapel, $selected_tingkat);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $capaian_list[$row['kategori']][] = $row;
}
$stmt->close();

$judul_kategori = [
    'mencapai'          => 'Mencapai Kompetensi',
    'perlu_peningkatan' => 'Perlu Peningkatan'
];

$is_guru_view = in_array($_SESSION['level'], ['guru', 'walas'], true);
$currentPage  = 'capaian_kompetensi.php';
$guruBase     = '../guru/';
$nama_guru_nav = $_SESSION['nama_user'] ?? 'Guru';
if ($is_guru_view && !empty($_SESSION['id_guru'])) {
    $stGNav = $conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1");
    if ($stGNav) {
        $stGNav->bind_param("i", $_SESSION['id_guru']);
        $stGNav->execute();
        if ($rGNav = $stGNav->get_result()->fetch_assoc()) {
            $nama_guru_nav = $rGNav['nama_guru'];
        }
        $stGNav->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Capaian Kompetensi - <?= htmlspecialchars($mapel['nama_mapel']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <?php if ($is_guru_view): ?>
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <?php endif; ?>
    <style>
        body { background-color: #f1f5f9; }
        .ck-hero {
            background: linear-gradient(120deg, #0b1528 0%, #1d4ed8 68%, #2563eb 100%);
            color: #fff;
            border-radius: 16px;
            padding: 20px 24px;
            margin-bottom: 18px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, .12);
        }
        .ck-tabs-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }
        .ck-level-pills {
            display: inline-flex;
            background: #e2e8f0;
            padding: 4px;
            border-radius: 12px;
            gap: 4px;
        }
        .ck-level-pill {
            padding: 8px 18px;
            border-radius: 9px;
            font-size: 13.5px;
            font-weight: 700;
            color: #475569;
            text-decoration: none;
            transition: all .18s ease;
        }
        .ck-level-pill:hover { color: #0f172a; }
        .ck-level-pill.active {
            background: #ffffff;
            color: #1d4ed8;
            box-shadow: 0 2px 8px rgba(15, 23, 42, .1);
        }
        .ck-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, .04);
            overflow: hidden;
        }
        .ck-card-header {
            padding: 15px 20px;
            border-bottom: 1px solid #eef2f6;
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .ck-card-header.is-edit {
            background: #fffbeb;
            border-bottom-color: #fde68a;
        }
        .ck-table th {
            background: #f8fafc !important;
            color: #475569 !important;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 2px solid #e2e8f0 !important;
            padding: 11px 14px;
        }
        .ck-table td {
            padding: 12px 14px;
            vertical-align: middle;
            border-color: #eef2f6;
            font-size: 13.5px;
        }
        .ck-table tbody tr:hover { background: #f8fafc; }
    </style>
</head>
<body class="<?= $is_guru_view ? 'guru-dashboard-page' : '' ?>">
<?php if ($is_guru_view): ?>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-graduation-cap me-2 text-primary"></i>
                <?= htmlspecialchars($nama_guru_nav) ?>
                <span class="welcome-role ms-2 badge bg-primary">Capaian Kompetensi</span>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="../logout.php" class="nav-logout-btn" title="Keluar dari akun" aria-label="Keluar" onclick="return confirm('Yakin ingin keluar dari E-Poin?')">
                <span class="nav-logout-icon"><i class="fas fa-sign-out-alt"></i></span>
                <span class="nav-logout-text">Keluar</span>
            </a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include __DIR__ . '/../guru/_sidebar.php'; ?>
        </div>
        <div class="flex-grow-1" style="min-width: 0;">
<?php else: ?>
<div class="container-fluid py-4 px-3 px-md-4" style="max-width: 1360px;">
<?php endif; ?>
    <?php
    $link_kembali = ($_SESSION['level'] == 'admin') ? "data_pelajaran.php" : "../guru/index.php";
    $teks_kembali = ($_SESSION['level'] == 'admin') ? "Data Pelajaran" : "Beranda";
    $total_mencapai = count($capaian_list['mencapai']);
    $total_peningkatan = count($capaian_list['perlu_peningkatan']);
    ?>

    <div class="ck-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase fw-semibold opacity-75 mb-1">
                <i class="bi bi-journal-bookmark-fill me-1 text-warning"></i> Capaian Kompetensi E-Rapor
            </div>
            <h4 class="mb-1 fw-bold"><?= htmlspecialchars($mapel['nama_mapel']) ?></h4>
            <p class="mb-0 small opacity-75">Kelola deskripsi capaian kompetensi yang akan ditampilkan pada rapor siswa.</p>
        </div>
        <a href="<?= $link_kembali ?>" class="btn btn-light btn-sm fw-semibold rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i> <?= $teks_kembali ?>
        </a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3 border-0 shadow-sm">
            <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($success)): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3 border-0 shadow-sm">
            <i class="bi bi-check-circle-fill me-1"></i> <?= htmlspecialchars($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Tab Pilihan Tingkat Kelas + Ringkasan -->
    <div class="ck-tabs-bar">
        <div class="ck-level-pills" role="tablist" aria-label="Pilih Tingkat Kelas">
            <?php foreach ($tingkat_kelas_list as $tingkat): ?>
                <a href="capaian_kompetensi.php?id=<?= $id_mapel ?>&tingkat=<?= $tingkat ?>"
                   class="ck-level-pill <?= $selected_tingkat === $tingkat ? 'active' : '' ?>">
                    Kelas <?= $tingkat ?>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-2">
                <i class="bi bi-check-circle-fill me-1"></i> Mencapai: <?= $total_mencapai ?>
            </span>
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3 py-2">
                <i class="bi bi-arrow-up-circle-fill me-1"></i> Perlu Peningkatan: <?= $total_peningkatan ?>
            </span>
        </div>
    </div>

    <div class="row g-4 align-items-start">
        <!-- Form tambah / edit -->
        <div class="col-lg-4">
            <div class="ck-card">
                <div class="ck-card-header <?= $edit_data ? 'is-edit' : '' ?>">
                    <h6 class="mb-0 fw-bold <?= $edit_data ? 'text-warning-emphasis' : 'text-dark' ?>">
                        <i class="bi bi-<?= $edit_data ? 'pencil-square text-warning' : 'plus-circle-fill text-primary' ?> me-1"></i>
                        <?= $edit_data ? 'Edit Catatan (Kelas ' . htmlspecialchars($selected_tingkat) . ')' : 'Tambah Catatan (Kelas ' . htmlspecialchars($selected_tingkat) . ')' ?>
                    </h6>
                    <?php if ($edit_data): ?>
                        <span class="badge bg-warning text-dark rounded-pill">Mode Edit</span>
                    <?php endif; ?>
                </div>
                <div class="p-4">
                    <form method="POST" action="capaian_kompetensi.php?id=<?= $id_mapel ?>&tingkat=<?= urlencode($selected_tingkat) ?>">
                        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                        <?php if ($edit_data): ?>
                            <input type="hidden" name="id_capaian" value="<?= (int)$edit_data['id'] ?>">
                        <?php endif; ?>
                        <input type="hidden" name="tingkat_kelas" value="<?= htmlspecialchars($selected_tingkat) ?>">

                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label class="form-label small fw-semibold text-secondary mb-1">Semester</label>
                                <select class="form-select" name="semester_tipe">
                                    <option value="ganjil" <?= ($edit_data && $edit_data['semester_tipe'] === 'ganjil') || (!$edit_data) ? 'selected' : '' ?>>
                                        Semester <?= $selected_tingkat === 'X' ? '1 (Ganjil)' : ($selected_tingkat === 'XI' ? '3 (Ganjil)' : '5 (Ganjil)') ?>
                                    </option>
                                    <option value="genap" <?= ($edit_data && $edit_data['semester_tipe'] === 'genap') ? 'selected' : '' ?>>
                                        Semester <?= $selected_tingkat === 'X' ? '2 (Genap)' : ($selected_tingkat === 'XI' ? '4 (Genap)' : '6 (Genap)') ?>
                                    </option>
                                </select>
                            </div>
                            <div class="col-5">
                                <label class="form-label small fw-semibold text-secondary mb-1">Urutan</label>
                                <input type="number" name="urutan" class="form-control" min="0" value="<?= $edit_data ? (int)$edit_data['urutan'] : 0 ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary mb-1">Kategori Capaian</label>
                            <select class="form-select" name="kategori">
                                <option value="mencapai" <?= $edit_data && $edit_data['kategori'] === 'mencapai' ? 'selected' : '' ?>>Mencapai Kompetensi</option>
                                <option value="perlu_peningkatan" <?= $edit_data && $edit_data['kategori'] === 'perlu_peningkatan' ? 'selected' : '' ?>>Perlu Peningkatan</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary mb-1">Deskripsi Capaian Kompetensi</label>
                            <textarea name="keterangan" class="form-control" rows="4" required placeholder="Tuliskan deskripsi capaian kompetensi siswa..."><?= $edit_data ? htmlspecialchars($edit_data['keterangan']) : '' ?></textarea>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" name="<?= $edit_data ? 'edit' : 'simpan' ?>" class="btn btn-<?= $edit_data ? 'warning text-dark' : 'primary' ?> fw-semibold flex-grow-1 rounded-3">
                                <i class="bi bi-save me-1"></i> <?= $edit_data ? 'Perbarui Catatan' : 'Simpan Catatan' ?>
                            </button>
                            <?php if ($edit_data): ?>
                                <a href="capaian_kompetensi.php?id=<?= $id_mapel ?>&tingkat=<?= urlencode($selected_tingkat) ?>" class="btn btn-outline-secondary rounded-3">Batal</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Daftar capaian -->
        <div class="col-lg-8 d-flex flex-column gap-3">
            <?php if (empty($capaian_list['mencapai']) && empty($capaian_list['perlu_peningkatan'])): ?>
                <div class="ck-card text-center py-5 px-4">
                    <i class="bi bi-journal-x text-secondary opacity-50" style="font-size: 46px;"></i>
                    <h6 class="fw-bold mt-3 mb-1">Belum Ada Catatan di Kelas <?= htmlspecialchars($selected_tingkat) ?></h6>
                    <p class="text-muted small mb-0">Gunakan formulir di sebelah kiri untuk menambahkan catatan capaian kompetensi.</p>
                </div>
            <?php else: ?>
                <?php foreach (['mencapai', 'perlu_peningkatan'] as $kat): ?>
                    <?php if (empty($capaian_list[$kat])) continue;
                        $isMencapai = ($kat === 'mencapai');
                    ?>
                    <div class="ck-card">
                        <div class="ck-card-header">
                            <h6 class="mb-0 fw-bold">
                                <i class="bi bi-<?= $isMencapai ? 'check-circle-fill text-success' : 'arrow-up-circle-fill text-warning' ?> me-2"></i>
                                <?= htmlspecialchars($judul_kategori[$kat]) ?>
                            </h6>
                            <span class="badge <?= $isMencapai ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?> rounded-pill px-3">
                                <?= count($capaian_list[$kat]) ?> catatan
                            </span>
                        </div>
                        <div class="table-responsive">
                            <table class="table ck-table mb-0">
                                <thead>
                                    <tr>
                                        <th style="width:52px">No</th>
                                        <th>Deskripsi Capaian</th>
                                        <th style="width:115px" class="text-center">Semester</th>
                                        <th style="width:135px" class="text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $no = 1; foreach ($capaian_list[$kat] as $c):
                                        $isRowEditing = ($edit_data && (int)$edit_data['id'] === (int)$c['id']);
                                    ?>
                                    <tr class="<?= $isRowEditing ? 'table-warning' : '' ?>">
                                        <td class="text-muted fw-semibold"><?= $no++ ?></td>
                                        <td style="line-height: 1.5;"><?= htmlspecialchars($c['keterangan']) ?></td>
                                        <td class="text-center">
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3">
                                                Sem <?= (int)($c['semester_aktual'] ?? 1) ?>
                                            </span>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="capaian_kompetensi.php?id=<?= $id_mapel ?>&tingkat=<?= urlencode($selected_tingkat) ?>&edit=<?= (int)$c['id'] ?>"
                                               class="btn btn-sm btn-outline-warning text-dark" title="Edit">
                                                <i class="bi bi-pencil-square"></i> Edit
                                            </a>
                                            <a href="capaian_kompetensi.php?id=<?= $id_mapel ?>&tingkat=<?= urlencode($selected_tingkat) ?>&hapus=<?= (int)$c['id'] ?>"
                                               class="btn btn-sm btn-outline-danger" title="Hapus"
                                               onclick="return confirm('Yakin ingin menghapus catatan ini?')">
                                                <i class="bi bi-trash"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
<?php if ($is_guru_view): ?>
        </div>
    </div>
<?php else: ?>
</div>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
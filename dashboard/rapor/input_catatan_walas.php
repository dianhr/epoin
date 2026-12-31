<?php
session_start();
include '../../config/koneksi.php';

// Cek login dan role (mendukung walas, admin, dan multi-role)
$level_cw = strtolower(trim((string)($_SESSION['level'] ?? '')));
$roles_cw = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
    ? array_map(function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
    : [];
$is_admin_cw = ($level_cw === 'admin') || in_array('admin', $roles_cw, true);
$is_walas_cw = ($level_cw === 'walas') || in_array('walas', $roles_cw, true);

// Endpoint ringan untuk menjaga session tetap aktif (anti-logout saat mengetik catatan lama)
if (isset($_GET['keepalive']) && $_GET['keepalive'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$is_admin_cw && !$is_walas_cw) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'expired' => true]);
        exit;
    }
    $_SESSION['_last_catatan_ping'] = time();
    echo json_encode(['ok' => true, 'time' => date('H:i:s')]);
    exit;
}

if (!$is_admin_cw && !$is_walas_cw) {
    header('Location: ../../login.php');
    exit;
}

// Endpoint AJAX simpan satuan per siswa (agar tidak perlu tunggu selesai 1 kelas)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_simpan_satu'])) {
    header('Content-Type: application/json; charset=utf-8');
    $sid_one = (int)($_POST['id_siswa'] ?? 0);
    $kls_one = (int)($_POST['id_kelas'] ?? 0);
    $cat_one = trim((string)($_POST['catatan'] ?? ''));

    if ($sid_one <= 0 || $kls_one <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Data siswa/kelas tidak valid.']);
        exit;
    }

    // Pastikan kolom catatan_walas bertipe TEXT
    if ($chkC = @$conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'catatan_walas'")) {
        if ($chkC->num_rows === 0) {
            @$conn->query("ALTER TABLE tb_siswa ADD COLUMN catatan_walas TEXT NULL DEFAULT NULL");
        } else {
            $ci = $chkC->fetch_assoc();
            if (stripos((string)($ci['Type'] ?? ''), 'varchar') !== false) {
                @$conn->query("ALTER TABLE tb_siswa MODIFY COLUMN catatan_walas TEXT NULL DEFAULT NULL");
            }
        }
    }

    $stOne = $conn->prepare("UPDATE tb_siswa SET catatan_walas = ? WHERE id_siswa = ? AND id_kelas = ?");
    if (!$stOne) {
        echo json_encode(['ok' => false, 'message' => 'Gagal menyiapkan query: ' . $conn->error]);
        exit;
    }
    $stOne->bind_param('sii', $cat_one, $sid_one, $kls_one);
    if ($stOne->execute()) {
        $stOne->close();
        echo json_encode(['ok' => true, 'message' => 'Tersimpan', 'time' => date('H:i:s')]);
    } else {
        $err = $stOne->error;
        $stOne->close();
        echo json_encode(['ok' => false, 'message' => 'Gagal menyimpan: ' . $err]);
    }
    exit;
}

// Deteksi kelas perwalian khusus Walas (agar Walas otomatis melihat kelasnya sendiri)
$walas_kelas_ids = [];
if (!$is_admin_cw && !empty($_SESSION['id_guru'])) {
    $id_g_cw = (int)$_SESSION['id_guru'];
    if ($stWk1 = @$conn->prepare("SELECT id_kelas FROM guru WHERE id_guru = ? AND id_kelas IS NOT NULL AND id_kelas > 0")) {
        $stWk1->bind_param('i', $id_g_cw);
        if ($stWk1->execute()) {
            $rWk1 = $stWk1->get_result();
            while ($rw = $rWk1->fetch_assoc()) {
                $kid = (int)$rw['id_kelas'];
                if ($kid > 0 && !in_array($kid, $walas_kelas_ids, true)) $walas_kelas_ids[] = $kid;
            }
        }
        $stWk1->close();
    }
    if ($stWk2 = @$conn->prepare("SELECT id_kelas FROM tb_walas WHERE id_guru = ? AND id_kelas IS NOT NULL AND id_kelas > 0")) {
        $stWk2->bind_param('i', $id_g_cw);
        if ($stWk2->execute()) {
            $rWk2 = $stWk2->get_result();
            while ($rw = $rWk2->fetch_assoc()) {
                $kid = (int)$rw['id_kelas'];
                if ($kid > 0 && !in_array($kid, $walas_kelas_ids, true)) $walas_kelas_ids[] = $kid;
            }
        }
        $stWk2->close();
    }
}

// Inisialisasi variable
$selected_tahun = isset($_POST['tahun_pelajaran']) ? $_POST['tahun_pelajaran'] : (isset($_GET['tahun_pelajaran']) ? $_GET['tahun_pelajaran'] : '');
$selected_semester = isset($_POST['semester']) ? (int)$_POST['semester'] : (isset($_GET['semester']) ? (int)$_GET['semester'] : 1);
$selected_kelas = isset($_POST['kelas']) ? (int)$_POST['kelas'] : (isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0);

// Jika walas (bukan admin), kunci pilihan kelas hanya pada kelas perwaliannya
if (!$is_admin_cw && !empty($walas_kelas_ids)) {
    if ($selected_kelas <= 0 || !in_array($selected_kelas, $walas_kelas_ids, true)) {
        $selected_kelas = $walas_kelas_ids[0];
    }
}

// Ambil semua tahun pelajaran untuk dropdown
$list_tahun = $conn->query("SELECT DISTINCT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");

// Ambil kelas untuk dropdown (walas hanya kelas perwaliannya, admin semua kelas)
if (!$is_admin_cw && !empty($walas_kelas_ids)) {
    $in_kls = implode(',', array_map('intval', $walas_kelas_ids));
    $list_kelas = $conn->query("SELECT * FROM tb_kelas WHERE id_kelas IN ($in_kls) ORDER BY nama_kelas");
} else {
    $list_kelas = $conn->query("SELECT * FROM tb_kelas ORDER BY nama_kelas");
}

// Ambil tahun aktif jika ada
$tahun_aktif = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
if ($tahun_aktif && $tahun_aktif->num_rows > 0) {
    $tahun_aktif_data = $tahun_aktif->fetch_assoc();
    if (empty($selected_tahun)) {
        $selected_tahun = $tahun_aktif_data['tahun_ajaran'];
    }
}

// Pastikan kolom catatan_walas tersedia & bertipe TEXT agar catatan panjang tidak terpotong / ditolak MySQL Strict Mode
if ($chkCol = @$conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'catatan_walas'")) {
    if ($chkCol->num_rows === 0) {
        @$conn->query("ALTER TABLE tb_siswa ADD COLUMN catatan_walas TEXT NULL DEFAULT NULL");
    } else {
        $colInfo = $chkCol->fetch_assoc();
        if (stripos((string)($colInfo['Type'] ?? ''), 'varchar') !== false) {
            @$conn->query("ALTER TABLE tb_siswa MODIFY COLUMN catatan_walas TEXT NULL DEFAULT NULL");
        }
    }
}

// Proses simpan catatan massal (PRG agar aman saat F5/Refresh)
$message = '';
if (!empty($_SESSION['cw_flash_msg'])) {
    $message = $_SESSION['cw_flash_msg'];
    unset($_SESSION['cw_flash_msg']);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_semua'])) {
    $catatan_post = isset($_POST['catatan']) && is_array($_POST['catatan']) ? $_POST['catatan'] : [];
    $berhasil = 0;
    $gagal = 0;
    $last_err = '';
    $update = $conn->prepare("UPDATE tb_siswa SET catatan_walas = ? WHERE id_siswa = ? AND id_kelas = ?");
    if ($update) {
        foreach ($catatan_post as $id_siswa_key => $catatan_val) {
            $id_siswa_int = (int)$id_siswa_key;
            $catatan_clean = trim((string)$catatan_val);
            if ($id_siswa_int <= 0) continue;
            $update->bind_param("sii", $catatan_clean, $id_siswa_int, $selected_kelas);
            if ($update->execute()) {
                $berhasil++;
            } else {
                $gagal++;
                $last_err = $update->error;
            }
        }
        $update->close();
    } else {
        $gagal = 1;
        $last_err = $conn->error;
    }

    if ($gagal > 0) {
        $_SESSION['cw_flash_msg'] = "<div class='alert alert-warning'>Tersimpan untuk {$berhasil} siswa, gagal {$gagal} siswa (" . htmlspecialchars($last_err) . ").</div>";
    } else {
        $_SESSION['cw_flash_msg'] = "<div class='alert alert-success'><i class='bi bi-check-circle-fill me-1'></i>Berhasil menyimpan catatan wali kelas untuk {$berhasil} siswa.</div>";
    }
    $redir = 'input_catatan_walas.php?' . http_build_query([
        'tahun_pelajaran' => $selected_tahun,
        'semester'        => $selected_semester,
        'kelas'           => $selected_kelas,
        'tampil'          => 1,
    ]);
    header('Location: ' . $redir);
    exit;
}

// Inisialisasi data siswa
$siswa_list = [];
$catatan_existing = [];
$nama_kelas_terpilih = '';

// Jika kelas sudah dipilih, ambil data siswa
if ($selected_kelas > 0) {
    // Ambil nama kelas
    $kelas_result = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = $selected_kelas");
    if ($kelas_result && $kelas_result->num_rows > 0) {
        $kelas_data = $kelas_result->fetch_assoc();
        $nama_kelas_terpilih = $kelas_data['nama_kelas'];
    }

    // Ambil semua siswa di kelas ini (sama dengan query di index.php)
    $siswa_sql = "SELECT id_siswa, nama_siswa, nis, catatan_walas 
                  FROM tb_siswa 
                  WHERE id_kelas = ?
                  ORDER BY nama_siswa";
    $siswa_stmt = $conn->prepare($siswa_sql);
    $siswa_stmt->bind_param("i", $selected_kelas);
    $siswa_stmt->execute();
    $siswa_result = $siswa_stmt->get_result();
    while ($row = $siswa_result->fetch_assoc()) {
        $siswa_list[] = $row;
        $catatan_existing[$row['id_siswa']] = $row['catatan_walas'];
    }
    $siswa_stmt->close();
}

$is_walas_view = in_array($_SESSION['level'] ?? '', ['walas', 'guru'], true);
$currentPage   = 'input_catatan_walas.php';
$guruBase      = '../../guru/';
$rootBase      = '../../';
$nama_nav_user = $_SESSION['nama_user'] ?? 'Wali Kelas';
if ($is_walas_view && !empty($_SESSION['id_guru'])) {
    $stGN = $conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1");
    if ($stGN) {
        $stGN->bind_param("i", $_SESSION['id_guru']);
        $stGN->execute();
        if ($rGN = $stGN->get_result()->fetch_assoc()) $nama_nav_user = $rGN['nama_guru'];
        $stGN->close();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Input Catatan Walas - e-Rapor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <?php if ($is_walas_view): ?>
    <link href="../../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../../assets/css/style-guru.css') ?>" rel="stylesheet">
    <?php endif; ?>
    <style>
        .catatan-textarea {
            min-width: 250px;
            min-height: 80px;
        }
    </style>
</head>
<body class="<?= $is_walas_view ? 'guru-dashboard-page' : '' ?>">
<?php if ($is_walas_view): ?>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-sticky-note me-2"></i>
                <?= htmlspecialchars($nama_nav_user) ?>
                <span class="welcome-role ms-2 badge bg-primary">Input Catatan Walas</span>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../../logout.php" class="nav-icon" title="Logout" aria-label="Keluar"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include __DIR__ . '/../../guru/_sidebar.php'; ?>
        </div>
        <div class="flex-grow-1" style="min-width: 0;">
            <div class="group-card">
<?php else: ?>
    <!-- Navbar Seragam untuk Semua Halaman Rapor (Admin) -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
        <div class="container">
            <a class="navbar-brand" href="index.php">e-Rapor</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="index.php">
                            <i class="bi bi-house-door"></i> Kembali ke Daftar Rapor
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
<?php endif; ?>
        <h2 class="mb-4">Input Catatan Wali Kelas e-Rapor</h2>
        
        <?php if ($message) echo $message; ?>

        <!-- Filter Section -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Tahun Pelajaran</label>
                        <select name="tahun_pelajaran" class="form-select" required>
                            <?php if ($list_tahun && $list_tahun->num_rows > 0):
                                $list_tahun->data_seek(0);
                                while ($t = $list_tahun->fetch_assoc()): ?>
                            <option value="<?= $t['tahun_ajaran'] ?>" <?= $selected_tahun == $t['tahun_ajaran'] ? 'selected' : '' ?>>
                                <?= $t['tahun_ajaran'] ?>
                            </option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Semester</label>
                        <select name="semester" class="form-select" required>
                            <option value="1" <?= $selected_semester == 1 ? 'selected' : '' ?>>Semester 1</option>
                            <option value="2" <?= $selected_semester == 2 ? 'selected' : '' ?>>Semester 2</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Kelas</label>
                        <select name="kelas" class="form-select" required>
                            <option value="0">Pilih Kelas</option>
                            <?php if ($list_kelas && $list_kelas->num_rows > 0):
                                $list_kelas->data_seek(0);
                                while ($k = $list_kelas->fetch_assoc()): ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $selected_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                <?= $k['nama_kelas'] ?>
                            </option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-3 align-self-end">
                        <button type="submit" name="tampil" value="1" class="btn btn-primary w-100">Tampilkan Data</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Form Input Catatan -->
        <?php if ($selected_kelas > 0 && !empty($siswa_list)): ?>
        <div class="card">
            <div class="card-header">
                <h5>Input Catatan Wali Kelas untuk Kelas: <?= htmlspecialchars($nama_kelas_terpilih) ?></h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="tahun_pelajaran" value="<?= $selected_tahun ?>">
                    <input type="hidden" name="semester" value="<?= $selected_semester ?>">
                    <input type="hidden" name="kelas" value="<?= $selected_kelas ?>">
                    
                    <?php $no = 1; foreach ($siswa_list as $siswa): ?>
                    <div class="row mb-3 p-3 border rounded">
                        <div class="col-md-3">
                            <h6><?= $no++ ?>. <?= htmlspecialchars($siswa['nama_siswa']) ?></h6>
                            <small class="text-muted">NIS: <?= $siswa['nis'] ?></small>
                        </div>
                        <div class="col-md-9">
                            <textarea name="catatan[<?= $siswa['id_siswa'] ?>]" id="catatan_<?= (int)$siswa['id_siswa'] ?>" class="form-control catatan-textarea" placeholder="Masukkan catatan untuk siswa ini..."><?= htmlspecialchars((string)($catatan_existing[$siswa['id_siswa']] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></textarea>
                            <div class="d-flex justify-content-between align-items-center mt-1">
                                <small id="status_catatan_<?= (int)$siswa['id_siswa'] ?>" class="text-muted"></small>
                                <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3" onclick="simpanSatuCatatan(<?= (int)$siswa['id_siswa'] ?>, this)">
                                    <i class="bi bi-check2 me-1"></i>Simpan Siswa Ini
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    
                    <div class="mt-3">
                        <button type="submit" name="simpan_semua" class="btn btn-success">Simpan Semua Catatan</button>
                        <a href="index.php" class="btn btn-secondary">Kembali</a>
                    </div>
                </form>
            </div>
        </div>
        <?php elseif ($selected_kelas > 0): ?>
        <div class="alert alert-warning">Tidak ada siswa yang ditemukan untuk kelas yang dipilih.</div>
        <?php endif; ?>
    <?php if ($is_walas_view): ?>
            </div>
        </div>
    </div>
    <?php else: ?>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // 1. Keep-alive session otomatis tiap 4 menit agar TIDAK logout saat mengetik catatan lama
        setInterval(function () {
            fetch('input_catatan_walas.php?keepalive=1', { credentials: 'same-origin', cache: 'no-store' })
                .then(r => {
                    if (r.status === 401) {
                        alert('Sesi login Anda telah habis. Silakan login kembali di tab baru agar catatan yang sedang diketik tidak hilang.');
                    }
                })
                .catch(() => {});
        }, 240000);

        // 2. Simpan satuan per siswa via AJAX (langsung masuk database tanpa reload)
        async function simpanSatuCatatan(idSiswa, btn) {
            const ta = document.getElementById('catatan_' + idSiswa);
            const stEl = document.getElementById('status_catatan_' + idSiswa);
            if (!ta) return;

            const origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...';
            if (stEl) stEl.textContent = '';

            try {
                const fd = new FormData();
                fd.append('ajax_simpan_satu', '1');
                fd.append('id_siswa', idSiswa);
                fd.append('id_kelas', <?= (int)$selected_kelas ?>);
                fd.append('catatan', ta.value);

                const resp = await fetch('input_catatan_walas.php', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                });
                const ct = resp.headers.get('content-type') || '';
                if (!ct.includes('application/json')) {
                    throw new Error('Sesi login berakhir. Silakan login di tab baru lalu klik simpan lagi.');
                }
                const res = await resp.json();
                if (res && res.ok) {
                    if (stEl) {
                        stEl.className = 'text-success fw-semibold';
                        stEl.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>Tersimpan (' + (res.time || '') + ')';
                    }
                } else {
                    if (stEl) {
                        stEl.className = 'text-danger fw-semibold';
                        stEl.textContent = (res && res.message) ? res.message : 'Gagal menyimpan.';
                    }
                }
            } catch (err) {
                if (stEl) {
                    stEl.className = 'text-danger fw-semibold';
                    stEl.textContent = err.message || 'Kesalahan jaringan.';
                }
            } finally {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        }
    </script>
</body>
</html>
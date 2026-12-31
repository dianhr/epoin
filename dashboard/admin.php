<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}
include '../config/koneksi.php';
require_once __DIR__ . '/../includes/online_users.php';
epoin_touch_online_user($conn, true);

// Endpoint AJAX untuk live refresh jumlah & daftar user online
if (isset($_GET['ajax_online']) && $_GET['ajax_online'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(epoin_get_online_summary($conn, 5));
    exit;
}

$online_summary = epoin_get_online_summary($conn, 5);
$has_multi_roles = isset($_SESSION['roles']) && is_array($_SESSION['roles']) && count($_SESSION['roles']) > 1;

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Dashboard Admin</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
    body {
        background-color: #f0f2f5;
    }
    .dashboard-card {
        border-radius: 16px;
        padding: 20px;
        text-align: center;
        transition: transform 0.3s, box-shadow 0.3s;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        min-height: 130px;
        font-weight: 600;
        text-decoration: none;
        color: #fff;
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        position: relative;
        overflow: hidden;
    }
    .dashboard-card i {
        font-size: 40px;
        margin-bottom: 12px;
        transition: transform 0.3s;
    }
    .dashboard-card:hover {
        transform: translateY(-6px);
        box-shadow: 0 8px 18px rgba(0,0,0,0.2);
    }
    .dashboard-card:hover i {
        transform: scale(1.2) rotate(10deg);
    }

    .grad-primary { background: linear-gradient(135deg, #4e73df, #224abe); }
    .grad-success { background: linear-gradient(135deg, #1cc88a, #17a673); }
    .grad-secondary { background: linear-gradient(135deg, #858796, #5a5c69); }
    .grad-info { background: linear-gradient(135deg, #36b9cc, #2c9faf); }
    .grad-warning { background: linear-gradient(135deg, #f6c23e, #dda20a); }
    .grad-danger { background: linear-gradient(135deg, #e74a3b, #be2617); }
    .grad-dark { background: linear-gradient(135deg, #5a5c69, #2c2e33); }
    .grad-teal { background: linear-gradient(135deg, #0d9488, #0f766e); }

    .online-bar {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-left: 5px solid #10b981;
        border-radius: 16px;
        padding: 14px 20px;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.06);
    }
    .pulse-dot {
        width: 11px;
        height: 11px;
        border-radius: 50%;
        background: #10b981;
        display: inline-block;
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
        animation: pulseGreen 1.8s infinite;
    }
    @keyframes pulseGreen {
        0%   { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
        70%  { box-shadow: 0 0 0 9px rgba(16, 185, 129, 0); }
        100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
    }

    @media (max-width: 576px) {
        .dashboard-card {
            min-height: 100px;
            font-size: 14px;
        }
        .dashboard-card i {
            font-size: 30px;
            margin-bottom: 8px;
        }
    }
</style>
</head>
<body>
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h2 class="mb-0 fw-bold">Selamat Datang, Admin</h2>
        <div class="d-flex gap-2">
            <?php if ($has_multi_roles): ?>
                <a href="../pilih_role.php" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-semibold">
                    <i class="bi bi-arrow-left-right me-1"></i>Ganti Role
                </a>
            <?php endif; ?>
            <a href="../logout.php" class="btn btn-danger btn-sm rounded-pill px-3">
                <i class="bi bi-box-arrow-right me-1"></i>Logout
            </a>
        </div>
    </div>

    <!-- Panel Live User Sedang Online -->
    <div class="online-bar mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <div class="d-flex align-items-center gap-2">
                <span class="pulse-dot"></span>
                <div>
                    <div class="small text-muted fw-semibold lh-1">User Sedang Online (5 menit terakhir)</div>
                    <div class="d-flex align-items-baseline gap-2 mt-1">
                        <span class="fs-3 fw-bold text-success lh-1" id="onlineTotalCount"><?= (int)$online_summary['total'] ?></span>
                        <span class="small text-muted">pengguna aktif &bull; Update <span id="onlineLastCheck"><?= htmlspecialchars($online_summary['checked']) ?></span></span>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-1" id="onlineRoleBadges">
                <?php foreach ($online_summary['by_role'] as $rName => $rCnt): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1">
                        <?= htmlspecialchars(ucwords(str_replace('_', ' ', $rName))) ?>: <strong><?= (int)$rCnt ?></strong>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalOnlineUsers">
                <i class="bi bi-people-fill me-1"></i>Lihat Daftar
            </button>
            <button type="button" class="btn btn-light border btn-sm rounded-pill px-3" onclick="refreshOnlineUsers(true)" title="Perbarui Sekarang">
                <i class="bi bi-arrow-clockwise" id="icoRefreshOnline"></i>
            </button>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12">
            <?php
                require_once __DIR__ . '/../includes/pengumuman_kegiatan_db.php';
                echo pengumuman_kegiatan_render_banner($conn, 'admin', 'pengumuman_kegiatan.php');
            ?>
        </div>
        <div class="col-6 col-md-3">
            <a href="../pages/data_siswa.php" class="dashboard-card grad-primary">
                <i class="bi bi-people-fill"></i>
                Manajemen Siswa
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="../pages/data_kelas.php" class="dashboard-card grad-success">
                <i class="bi bi-house-fill"></i>
                Manajemen Kelas
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="../pages/data_jurusan.php" class="dashboard-card grad-secondary">
                <i class="bi bi-book-fill"></i>
                Manajemen Jurusan
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="../pages/data_pelajaran.php" class="dashboard-card grad-info">
                <i class="bi bi-journal-bookmark-fill"></i>
                Manajemen Pelajaran
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="role/index.php" class="dashboard-card grad-warning">
                <i class="bi bi-person-gear"></i>
                Manajemen Role
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="users/index.php" class="dashboard-card grad-info">
                <i class="bi bi-people-fill"></i>
                Manajemen User
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="../pages/data_walas.php" class="dashboard-card grad-warning">
                <i class="bi bi-person-badge-fill"></i>
                Manajemen Wali Kelas
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="../pages/data_guru.php" class="dashboard-card grad-danger">
                <i class="bi bi-person-fill"></i>
                Manajemen Guru
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="../pages/guru.php" class="dashboard-card grad-secondary">
                <i class="bi bi-person-fill"></i>
               Laporan Guru
            </a>
        </div>

        <!-- Baris Baru -->
        <div class="col-6 col-md-3">
            <a href="../pages/data_poin.php" class="dashboard-card grad-dark">
                <i class="bi bi-award-fill"></i>
                Manajemen Poin
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="../hubin/index.php" class="dashboard-card grad-primary">
                <i class="bi bi-building-fill"></i>
                Manajemen Hubungin Industri
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="../pages/leger/index.php" class="dashboard-card grad-success">
                <i class="bi bi-file-earmark-text-fill"></i>
                <span>Leger Nilai</span>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="nilaiharian/index.php" class="dashboard-card grad-info">
                <i class="bi bi-calendar2-check-fill"></i>
                <span>Nilai Harian</span>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="pjj/manajemen.php" class="dashboard-card grad-dark">
                <i class="bi bi-journal-code"></i>
                Manajemen PJJ
            </a>
        </div>
     

        <!-- Baris Baru -->
        <div class="col-6 col-md-3">
            <a href="manage_piket.php" class="dashboard-card grad-danger">
                <i class="bi bi-kanban-fill"></i>
                Manajemen Piket
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="../pages/kelulusan/index.php" class="dashboard-card grad-danger">
                <i class="bi bi-mortarboard-fill"></i>
                Manajemen Kelulusan
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="media/index.php" class="dashboard-card grad-warning">
                <i class="bi bi-image-fill"></i>
                Manajemen Media
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="settings.php" class="dashboard-card grad-dark">
                <i class="bi bi-gear-fill"></i>
                Pengaturan Sistem
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="uprak/index.php" class="dashboard-card grad-warning">
                <i class="bi bi-clipboard2-check"></i>
                Manajemen Ujian Praktek
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="bp/index.php" class="dashboard-card grad-dark">
                <i class="bi bi-heart-pulse-fill"></i>
                Dashboard BK
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="../dashboard/rapor/index.php" class="dashboard-card grad-success">
                <i class="bi bi-file-earmark-bar-graph-fill"></i>
                e-Rapor
            </a>
        </div>

        <!-- Baris Terakhir -->
        <div class="col-6 col-md-3">
            <a href="ekstra/index.php" class="dashboard-card grad-info">
                <i class="bi bi-dribbble"></i>
                Ekstrakurikuler
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="satgas/index.php" class="dashboard-card grad-success">
                <i class="bi bi-shield-fill-check"></i>
                Satgas Kedisiplinan
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="kesiswaan/index.php" class="dashboard-card grad-primary">
                <i class="bi bi-award-fill"></i>
                Wakasek Kesiswaan
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="kurikulum/index.php" class="dashboard-card grad-info">
                <i class="bi bi-mortarboard-fill"></i>
                Wakasek Kurikulum
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="sarpras/index.php" class="dashboard-card grad-success">
                <i class="bi bi-building-gear"></i>
                Wakasek Sarpras
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="pra_arkas/index.php" class="dashboard-card grad-warning">
                <i class="bi bi-calculator-fill"></i>
                Pra-ARKAS
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="pengumuman_kegiatan.php" class="dashboard-card grad-danger">
                <i class="bi bi-megaphone-fill"></i>
                Pengumuman Kegiatan
            </a>
        </div>
     
        <div class="col-6 col-md-3">
            <a href="kajur/index.php" class="dashboard-card grad-dark">
                <i class="bi bi-person-lines-fill"></i>
                Dashboard Kajur
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="observasipbm/index.php" class="dashboard-card grad-primary">
                <i class="bi bi-clipboard-check-fill"></i>
                Observasi Pembelajaran
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="banksoal/index.php" class="dashboard-card grad-warning">
                <i class="bi bi-journal-text"></i>
                Manajemen Soal
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="tu/index.php" class="dashboard-card grad-info">
                <i class="bi bi-envelope-paper-fill"></i>
                Dashboard TU
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="monitoring_evaluasi.php" class="dashboard-card grad-success">
                <i class="bi bi-broadcast"></i>
                Monitoring Evaluasi
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="backup_db.php" class="dashboard-card grad-dark">
                <i class="bi bi-database-fill-down"></i>
                Backup Database
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="../perpus/index.php" class="dashboard-card grad-success">
                <i class="bi bi-book-half"></i>
                ePerpus Digital
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="../exam_node/panel.php" class="dashboard-card grad-teal">
                <i class="bi bi-hdd-network-fill"></i>
                Hybrid VPS Ujian
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="update_aplikasi.php" class="dashboard-card grad-primary">
                <i class="bi bi-cloud-arrow-down-fill"></i>
                Update Aplikasi
            </a>
        </div>

    </div>



</div>

<!-- Modal Daftar User Sedang Online -->
<div class="modal fade" id="modalOnlineUsers" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px; overflow:hidden;">
            <div class="modal-header bg-success text-white">
                <div>
                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-broadcast me-2"></i>Daftar User Sedang Online</h5>
                    <small class="text-white-50">Aktif dalam 5 menit terakhir (auto-refresh setiap 30 detik)</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width:45px;">No</th>
                                <th>Nama &amp; Username</th>
                                <th class="text-center">Role</th>
                                <th>Halaman Terakhir</th>
                                <th class="text-center">Aktif</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyOnlineUsers">
                            <?php if (empty($online_summary['users'])): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada user online tercatat.</td></tr>
                            <?php else: $noOn = 1; foreach ($online_summary['users'] as $ou): ?>
                                <tr>
                                    <td class="text-center text-muted"><?= $noOn++ ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($ou['nama_user']) ?></div>
                                        <div class="text-muted" style="font-size:0.75rem;"><code><?= htmlspecialchars($ou['username']) ?></code></div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-primary-subtle text-primary rounded-pill px-2">
                                            <?= htmlspecialchars(ucwords(str_replace('_', ' ', $ou['level']))) ?>
                                        </span>
                                    </td>
                                    <td class="text-muted text-truncate" style="max-width:220px;" title="<?= htmlspecialchars($ou['last_page']) ?>">
                                        <?= htmlspecialchars($ou['last_page'] ?: '-') ?>
                                    </td>
                                    <td class="text-center text-nowrap text-success fw-semibold"><?= htmlspecialchars($ou['last_activity']) ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3" onclick="refreshOnlineUsers(true)">
                    <i class="bi bi-arrow-clockwise me-1"></i>Refresh
                </button>
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function escOnlineHtml(s) {
    return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function fmtRoleName(r) {
    return String(r || 'user').replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
}
function refreshOnlineUsers(manual) {
    const ico = document.getElementById('icoRefreshOnline');
    if (manual && ico) ico.classList.add('opacity-50');
    fetch('admin.php?ajax_online=1', { cache: 'no-store' })
        .then(r => r.json())
        .then(data => {
            if (!data) return;
            const totalEl = document.getElementById('onlineTotalCount');
            const chkEl = document.getElementById('onlineLastCheck');
            const badgesEl = document.getElementById('onlineRoleBadges');
            const tbodyEl = document.getElementById('tbodyOnlineUsers');

            if (totalEl) totalEl.textContent = Number(data.total || 0);
            if (chkEl) chkEl.textContent = data.checked || '';

            if (badgesEl) {
                const byRole = data.by_role || {};
                badgesEl.innerHTML = Object.keys(byRole).map(k =>
                    `<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1">${escOnlineHtml(fmtRoleName(k))}: <strong>${Number(byRole[k])}</strong></span>`
                ).join('');
            }
            if (tbodyEl) {
                const users = Array.isArray(data.users) ? data.users : [];
                if (users.length === 0) {
                    tbodyEl.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">Belum ada user online tercatat.</td></tr>';
                } else {
                    tbodyEl.innerHTML = users.map((u, idx) => `
                        <tr>
                            <td class="text-center text-muted">${idx + 1}</td>
                            <td>
                                <div class="fw-semibold text-dark">${escOnlineHtml(u.nama_user)}</div>
                                <div class="text-muted" style="font-size:0.75rem;"><code>${escOnlineHtml(u.username)}</code></div>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-primary-subtle text-primary rounded-pill px-2">${escOnlineHtml(fmtRoleName(u.level))}</span>
                            </td>
                            <td class="text-muted text-truncate" style="max-width:220px;" title="${escOnlineHtml(u.last_page)}">${escOnlineHtml(u.last_page || '-')}</td>
                            <td class="text-center text-nowrap text-success fw-semibold">${escOnlineHtml(u.last_activity)}</td>
                        </tr>
                    `).join('');
                }
            }
        })
        .catch(() => {})
        .finally(() => {
            if (ico) ico.classList.remove('opacity-50');
        });
}
setInterval(() => refreshOnlineUsers(false), 30000);
</script>
</body>
</html>
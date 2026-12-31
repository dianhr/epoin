<?php
session_start();
require_once __DIR__ . '/config/koneksi.php';

if (empty($_SESSION['id_user'])) {
    header('Location: login.php');
    exit;
}

$redirect_map = [
    'admin'              => ['url' => 'dashboard/admin.php', 'icon' => 'bi-shield-lock-fill', 'color' => '#1d4ed8'],
    'kajur'              => ['url' => 'dashboard/kajur/index.php', 'icon' => 'bi-diagram-3-fill', 'color' => '#0284c7'],
    'piket'              => ['url' => 'dashboard/piket.php', 'icon' => 'bi-clipboard2-check-fill', 'color' => '#d97706'],
    'km'                 => ['url' => 'pages/osis/dashboard.php', 'icon' => 'bi-person-badge-fill', 'color' => '#0d9488'],
    'siswa'              => ['url' => 'pages/osis/dashboard.php', 'icon' => 'bi-mortarboard-fill', 'color' => '#059669'],
    'guru'               => ['url' => 'guru/index.php', 'icon' => 'bi-person-workspace', 'color' => '#2563eb'],
    'walas'              => ['url' => 'guru/index.php', 'icon' => 'bi-people-fill', 'color' => '#4f46e5'],
    'bk'                 => ['url' => 'dashboard/bp/index.php', 'icon' => 'bi-heart-pulse-fill', 'color' => '#db2777'],
    'kesiswaan'          => ['url' => 'dashboard/kesiswaan/index.php', 'icon' => 'bi-award-fill', 'color' => '#7c3aed'],
    'wakasek_kesiswaan'  => ['url' => 'dashboard/kesiswaan/index.php', 'icon' => 'bi-award-fill', 'color' => '#7c3aed'],
    'wakasek kesiswaan'  => ['url' => 'dashboard/kesiswaan/index.php', 'icon' => 'bi-award-fill', 'color' => '#7c3aed'],
    'waka_kesiswaan'     => ['url' => 'dashboard/kesiswaan/index.php', 'icon' => 'bi-award-fill', 'color' => '#7c3aed'],
    'kurikulum'          => ['url' => 'dashboard/kurikulum/index.php', 'icon' => 'bi-book-half', 'color' => '#0f766e'],
    'wakasek_kurikulum'  => ['url' => 'dashboard/kurikulum/index.php', 'icon' => 'bi-book-half', 'color' => '#0f766e'],
    'wakasek kurikulum'  => ['url' => 'dashboard/kurikulum/index.php', 'icon' => 'bi-book-half', 'color' => '#0f766e'],
    'waka_kurikulum'     => ['url' => 'dashboard/kurikulum/index.php', 'icon' => 'bi-book-half', 'color' => '#0f766e'],
    'sarpras'            => ['url' => 'dashboard/sarpras/index.php', 'icon' => 'bi-building-gear', 'color' => '#0369a1'],
    'wakasek_sarpras'    => ['url' => 'dashboard/sarpras/index.php', 'icon' => 'bi-building-gear', 'color' => '#0369a1'],
    'wakasek sarpras'    => ['url' => 'dashboard/sarpras/index.php', 'icon' => 'bi-building-gear', 'color' => '#0369a1'],
    'waka_sarpras'       => ['url' => 'dashboard/sarpras/index.php', 'icon' => 'bi-building-gear', 'color' => '#0369a1'],
    'operator_arkas'     => ['url' => 'dashboard/pra_arkas/index.php', 'icon' => 'bi-calculator-fill', 'color' => '#0f766e'],
    'bendahara'          => ['url' => 'dashboard/pra_arkas/index.php', 'icon' => 'bi-cash-coin', 'color' => '#15803d'],
    'hubin'              => ['url' => 'hubin/index.php', 'icon' => 'bi-briefcase-fill', 'color' => '#ea580c'],
    'media'              => ['url' => 'dashboard/media/index.php', 'icon' => 'bi-camera-fill', 'color' => '#0891b2'],
    'sdm'                => ['url' => 'dashboard/sdm/index.php', 'icon' => 'bi-person-lines-fill', 'color' => '#047857'],
    'wakasek_sdm'        => ['url' => 'dashboard/sdm/index.php', 'icon' => 'bi-person-lines-fill', 'color' => '#047857'],
    'wakasek sdm'        => ['url' => 'dashboard/sdm/index.php', 'icon' => 'bi-person-lines-fill', 'color' => '#047857'],
    'waka_sdm'           => ['url' => 'dashboard/sdm/index.php', 'icon' => 'bi-person-lines-fill', 'color' => '#047857'],
    'staf_sdm'           => ['url' => 'dashboard/sdm/index.php', 'icon' => 'bi-person-lines-fill', 'color' => '#047857'],
    'staff_sdm'          => ['url' => 'dashboard/sdm/index.php', 'icon' => 'bi-person-lines-fill', 'color' => '#047857'],
    'admin_sdm'          => ['url' => 'dashboard/sdm/index.php', 'icon' => 'bi-person-lines-fill', 'color' => '#047857'],
    'perpus'             => ['url' => 'perpus/index.php', 'icon' => 'bi-book-half', 'color' => '#059669'],
    'pustakawan'         => ['url' => 'perpus/index.php', 'icon' => 'bi-book-half', 'color' => '#059669'],
    'admin_perpus'       => ['url' => 'perpus/index.php', 'icon' => 'bi-book-half', 'color' => '#047857'],
    'tu'                 => ['url' => 'dashboard/tu/index.php', 'icon' => 'bi-folder-fill', 'color' => '#059669'],
    'tata_usaha'         => ['url' => 'dashboard/tu/index.php', 'icon' => 'bi-folder-fill', 'color' => '#059669'],
    'tata usaha'         => ['url' => 'dashboard/tu/index.php', 'icon' => 'bi-folder-fill', 'color' => '#059669'],
    'petugas_tu'         => ['url' => 'dashboard/tu/index.php', 'icon' => 'bi-folder-fill', 'color' => '#059669'],
    'staf_tu'            => ['url' => 'dashboard/tu/index.php', 'icon' => 'bi-folder-fill', 'color' => '#059669'],
    'staff_tu'           => ['url' => 'dashboard/tu/index.php', 'icon' => 'bi-folder-fill', 'color' => '#059669'],
    'admin_tu'           => ['url' => 'dashboard/tu/index.php', 'icon' => 'bi-folder-fill', 'color' => '#059669'],
    'token tk'           => ['url' => 'dashboard/tu/index.php', 'icon' => 'bi-folder-fill', 'color' => '#059669'],
    'token_tk'           => ['url' => 'dashboard/tu/index.php', 'icon' => 'bi-folder-fill', 'color' => '#059669'],
    'tk'                 => ['url' => 'dashboard/tu/index.php', 'icon' => 'bi-folder-fill', 'color' => '#059669'],
    'tendik'             => ['url' => 'dashboard/tu/index.php', 'icon' => 'bi-folder-fill', 'color' => '#059669'],
    'admin_osis'         => ['url' => 'pages/osis/admin_dashboard.php', 'icon' => 'bi-stars', 'color' => '#9333ea'],
];

// Ambil daftar role aktif user dari session / refresh live dari DB (tb_user_role) agar role baru langsung tampil
$user_roles = isset($_SESSION['roles']) && is_array($_SESSION['roles']) ? $_SESSION['roles'] : [];
$id_user_sess = (int)($_SESSION['id_user'] ?? 0);
if ($id_user_sess > 0 && ($chkUr = @$conn->query("SHOW TABLES LIKE 'tb_user_role'")) && $chkUr->num_rows > 0) {
    if ($stUr = @$conn->prepare("
        SELECT r.nama_role
        FROM tb_user_role ur
        INNER JOIN tb_role r ON r.id_role = ur.id_role
        WHERE ur.id_user = ?
    ")) {
        $stUr->bind_param('i', $id_user_sess);
        if ($stUr->execute()) {
            $resUr = $stUr->get_result();
            $freshRoles = [];
            while ($rur = $resUr->fetch_assoc()) {
                $rn = strtolower(trim((string)($rur['nama_role'] ?? '')));
                if ($rn !== '') $freshRoles[] = $rn;
            }
            if (!empty($freshRoles)) {
                $user_roles = array_values(array_unique(array_merge($freshRoles, $user_roles)));
                $_SESSION['roles'] = $user_roles;
            }
        }
        $stUr->close();
    }
}
if (empty($user_roles) && !empty($_SESSION['level'])) {
    $user_roles = [strtolower(trim((string)$_SESSION['level']))];
}
// Admin selalu memiliki akses pintasan ke Sarpras, Operator ARKAS, Bendahara/Approver RKAS, dan Perpustakaan di pilih_role.php
if (in_array('admin', $user_roles, true)) {
    foreach (['sarpras', 'sdm', 'operator_arkas', 'bendahara', 'admin_perpus'] as $adminExtraRole) {
        if (!in_array($adminExtraRole, $user_roles, true)) {
            $user_roles[] = $adminExtraRole;
        }
    }
}

// Ambil label role dari tb_role
$role_labels = [];
if ($rr = @$conn->query("SELECT nama_role, label_role FROM tb_role")) {
    while ($row = $rr->fetch_assoc()) {
        $role_labels[strtolower(trim((string)$row['nama_role']))] = $row['label_role'];
    }
}
if (!isset($role_labels['sarpras'])) {
    $role_labels['sarpras'] = 'Sarana & Prasarana';
}
if (!isset($role_labels['operator_arkas'])) {
    $role_labels['operator_arkas'] = 'Operator ARKAS';
}
if (!isset($role_labels['bendahara'])) {
    $role_labels['bendahara'] = 'Bendahara / Approver RKAS';
}
if (!isset($role_labels['perpus'])) {
    $role_labels['perpus'] = 'Perpustakaan Digital';
}
if (!isset($role_labels['pustakawan'])) {
    $role_labels['pustakawan'] = 'Petugas Perpustakaan';
}
if (!isset($role_labels['admin_perpus'])) {
    $role_labels['admin_perpus'] = 'Admin Perpustakaan';
}
if (!isset($role_labels['sdm'])) {
    $role_labels['sdm'] = 'SDM & Kepegawaian';
}

// Proses pemilihan role
if (isset($_GET['role'])) {
    $chosen = strtolower(trim((string)$_GET['role']));
    if (in_array($chosen, $user_roles, true)) {
        $_SESSION['level'] = $chosen;
        if ($chosen === 'admin' && ($_SESSION['username'] ?? '') === 'admin_osis') {
            header('Location: pages/osis/admin_dashboard.php');
        } elseif (isset($redirect_map[$chosen])) {
            header('Location: ' . $redirect_map[$chosen]['url']);
        } else {
            header('Location: index.php');
        }
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pilih Role Aktif - Epoin 2025</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 60%, #2563eb 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .role-box {
            max-width: 720px;
            width: 100%;
            background: #fff;
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 24px 50px -15px rgba(15, 23, 42, 0.45);
        }
        .role-tile {
            display: flex;
            align-items: center;
            gap: 0.9rem;
            padding: 1rem 1.15rem;
            border: 1.5px solid #e2e8f0;
            border-radius: 14px;
            text-decoration: none;
            color: #0f172a;
            transition: all 0.18s ease;
            background: #f8fafc;
        }
        .role-tile:hover {
            border-color: #2563eb;
            background: #eff6ff;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px -8px rgba(37, 99, 235, 0.3);
        }
        .role-tile-ico {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 1.25rem;
            flex-shrink: 0;
        }
    </style>
</head>
<body>
    <div class="role-box">
        <div class="d-flex justify-content-between align-items-start gap-2 mb-4">
            <div>
                <span class="badge bg-primary-subtle text-primary rounded-pill px-3 mb-2">Multi-Role Aktif</span>
                <h4 class="fw-bold mb-1">Selamat Datang, <?= htmlspecialchars($_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'User') ?></h4>
                <div class="small text-muted">Akun Anda memiliki beberapa role aktif. Silakan pilih dashboard yang ingin dibuka:</div>
            </div>
            <a href="logout.php" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                <i class="bi bi-box-arrow-right me-1"></i>Logout
            </a>
        </div>

        <div class="row g-3">
            <?php foreach ($user_roles as $rKey):
                $cfg = $redirect_map[$rKey] ?? ['url' => 'index.php', 'icon' => 'bi-person-circle', 'color' => '#2563eb'];
                $lbl = $role_labels[$rKey] ?? ucwords(str_replace('_', ' ', $rKey));
            ?>
            <div class="col-md-6">
                <a href="?role=<?= urlencode($rKey) ?>" class="role-tile">
                    <span class="role-tile-ico" style="background: <?= htmlspecialchars($cfg['color']) ?>;">
                        <i class="bi <?= htmlspecialchars($cfg['icon']) ?>"></i>
                    </span>
                    <div class="flex-grow-1">
                        <div class="fw-bold"><?= htmlspecialchars($lbl) ?></div>
                        <div class="small text-muted">Masuk sebagai <?= htmlspecialchars($rKey) ?></div>
                    </div>
                    <i class="bi bi-chevron-right text-muted"></i>
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</body>
</html>

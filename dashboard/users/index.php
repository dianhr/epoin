<?php
session_start();
include '../../config/koneksi.php';

// Hanya admin yang bisa akses
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../../login.php");
    exit;
}

// Pastikan tabel relasi multi-role tersedia
@$conn->query("
    CREATE TABLE IF NOT EXISTS tb_user_roles (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_user INT NOT NULL,
        nama_role VARCHAR(50) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_user_role (id_user, nama_role),
        KEY idx_user (id_user),
        KEY idx_role (nama_role)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$message = '';
$message_type = '';

// Ambil semua role dari tabel tb_role (dinamis)
$roles_result = @$conn->query("SELECT * FROM tb_role ORDER BY id_role ASC");
$available_roles = [];
$role_labels = [];
if ($roles_result && $roles_result->num_rows > 0) {
    while ($r = $roles_result->fetch_assoc()) {
        $rn = strtolower(trim((string)$r['nama_role']));
        if ($rn === '') continue;
        $available_roles[] = $rn;
        $role_labels[$rn] = $r['label_role'] ?: ucfirst($rn);
    }
}
if (empty($available_roles)) {
    $available_roles = ['admin', 'guru', 'walas', 'kurikulum', 'kesiswaan', 'tu', 'bk', 'hubin', 'piket', 'kajur', 'media', 'siswa', 'km'];
    foreach ($available_roles as $ar) {
        $role_labels[$ar] = ucfirst($ar);
    }
}

// Handle Edit User + Multi-Role (Checklist)
if (isset($_POST['edit_user'])) {
    $id_user      = (int)($_POST['id_user'] ?? 0);
    $username     = trim((string)($_POST['username'] ?? ''));
    $nama_user    = trim((string)($_POST['nama_user'] ?? ''));
    $new_password = (string)($_POST['password'] ?? '');
    $raw_roles    = isset($_POST['roles']) && is_array($_POST['roles']) ? $_POST['roles'] : [];
    $primary_role = strtolower(trim((string)($_POST['primary_role'] ?? '')));

    $clean_roles = [];
    foreach ($raw_roles as $rr) {
        $rn = strtolower(trim((string)$rr));
        // Role 'siswa' tidak diperbolehkan pada checklist multi-role (tidak boleh disandingkan dengan akun guru/staf)
        if ($rn === 'siswa') continue;
        if ($rn !== '' && in_array($rn, $available_roles, true) && !in_array($rn, $clean_roles, true)) {
            $clean_roles[] = $rn;
        }
    }

    if ($id_user <= 0 || $username === '' || $nama_user === '') {
        $message = "Username dan Nama User wajib diisi.";
        $message_type = "danger";
    } elseif (empty($clean_roles)) {
        $message = "Pilih minimal 1 role pada checklist.";
        $message_type = "danger";
    } else {
        if ($primary_role === '' || !in_array($primary_role, $clean_roles, true)) {
            $primary_role = $clean_roles[0];
        }

        // Cek duplikat username selain id_user ini
        $cekU = $conn->prepare("SELECT id_user FROM tb_user WHERE username = ? AND id_user != ? LIMIT 1");
        $cekU->bind_param("si", $username, $id_user);
        $cekU->execute();
        $dup = $cekU->get_result()->num_rows > 0;
        $cekU->close();

        if ($dup) {
            $message = "Username '" . htmlspecialchars($username) . "' sudah digunakan oleh user lain.";
            $message_type = "danger";
        } else {
            $conn->begin_transaction();
            try {
                if (trim($new_password) !== '') {
                    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                    $stUpd = $conn->prepare("UPDATE tb_user SET username = ?, nama_user = ?, level = ?, password = ? WHERE id_user = ?");
                    $stUpd->bind_param("ssssi", $username, $nama_user, $primary_role, $hashed, $id_user);
                } else {
                    $stUpd = $conn->prepare("UPDATE tb_user SET username = ?, nama_user = ?, level = ? WHERE id_user = ?");
                    $stUpd->bind_param("sssi", $username, $nama_user, $primary_role, $id_user);
                }
                if (!$stUpd || !$stUpd->execute()) {
                    throw new Exception($stUpd ? $stUpd->error : $conn->error);
                }
                $stUpd->close();

                // Sinkronkan multi-role di tb_user_roles
                $stDel = $conn->prepare("DELETE FROM tb_user_roles WHERE id_user = ?");
                $stDel->bind_param("i", $id_user);
                $stDel->execute();
                $stDel->close();

                $stIns = $conn->prepare("INSERT INTO tb_user_roles (id_user, nama_role) VALUES (?, ?)");
                foreach ($clean_roles as $rName) {
                    $stIns->bind_param("is", $id_user, $rName);
                    if (!$stIns->execute()) {
                        throw new Exception($stIns->error);
                    }
                }
                $stIns->close();

                $conn->commit();
                $roleCount = count($clean_roles);
                $message = "User <strong>" . htmlspecialchars($nama_user) . "</strong> berhasil diperbarui dengan <strong>{$roleCount} role aktif</strong>.";
                $message_type = "success";
            } catch (Exception $e) {
                $conn->rollback();
                $message = "Gagal memperbarui user: " . htmlspecialchars($e->getMessage());
                $message_type = "danger";
            }
        }
    }
}

// Handle hapus user
if (isset($_POST['delete_user'])) {
    $id_user = (int)($_POST['id_user'] ?? 0);
    if ($id_user > 0) {
        $conn->begin_transaction();
        $stDelR = $conn->prepare("DELETE FROM tb_user_roles WHERE id_user = ?");
        if ($stDelR) {
            $stDelR->bind_param("i", $id_user);
            $stDelR->execute();
            $stDelR->close();
        }
        $stmt = $conn->prepare("DELETE FROM tb_user WHERE id_user = ?");
        $stmt->bind_param("i", $id_user);
        if ($stmt->execute()) {
            $conn->commit();
            $message = "User berhasil dihapus!";
            $message_type = "success";
        } else {
            $conn->rollback();
            $message = "Gagal hapus user: " . htmlspecialchars($conn->error);
            $message_type = "danger";
        }
        $stmt->close();
    }
}

// Konfigurasi Filter, Search & Pagination
$limit = 15;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;
$filter_level = isset($_GET['level']) ? strtolower(trim((string)$_GET['level'])) : 'semua';
$search_q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';

$where_parts = [];
$params = [];
$types = '';

if ($filter_level !== 'semua' && $filter_level !== '') {
    $where_parts[] = "(LOWER(u.level) = ? OR EXISTS (SELECT 1 FROM tb_user_roles ur WHERE ur.id_user = u.id_user AND LOWER(ur.nama_role) = ?))";
    $params[] = $filter_level;
    $params[] = $filter_level;
    $types .= 'ss';
}
if ($search_q !== '') {
    $where_parts[] = "(u.username LIKE ? OR u.nama_user LIKE ?)";
    $likeQ = '%' . $search_q . '%';
    $params[] = $likeQ;
    $params[] = $likeQ;
    $types .= 'ss';
}
$where_sql = !empty($where_parts) ? ('WHERE ' . implode(' AND ', $where_parts)) : '';

// Hitung total user
$stCount = $conn->prepare("SELECT COUNT(*) AS total FROM tb_user u $where_sql");
if (!empty($params)) {
    $stCount->bind_param($types, ...$params);
}
$stCount->execute();
$total_users = (int)($stCount->get_result()->fetch_assoc()['total'] ?? 0);
$stCount->close();
$total_pages = max(1, (int)ceil($total_users / $limit));
if ($page > $total_pages) {
    $page = $total_pages;
    $offset = ($page - 1) * $limit;
}

// Ambil user halaman aktif
$stUsers = $conn->prepare("SELECT u.* FROM tb_user u $where_sql ORDER BY u.id_user DESC LIMIT ? OFFSET ?");
$uParams = $params;
$uParams[] = $limit;
$uParams[] = $offset;
$uTypes = $types . 'ii';
$stUsers->bind_param($uTypes, ...$uParams);
$stUsers->execute();
$resUsers = $stUsers->get_result();

$user_rows = [];
$page_user_ids = [];
while ($u = $resUsers->fetch_assoc()) {
    $uid = (int)$u['id_user'];
    $primary = strtolower(trim((string)($u['level'] ?? '')));
    $u['roles_list'] = $primary !== '' ? [$primary] : [];
    $user_rows[$uid] = $u;
    $page_user_ids[] = $uid;
}
$stUsers->close();

// Ambil multi-role dari tb_user_roles untuk user di halaman aktif
if (!empty($page_user_ids)) {
    $in_ids = implode(',', $page_user_ids);
    if ($rUR = @$conn->query("SELECT id_user, nama_role FROM tb_user_roles WHERE id_user IN ($in_ids) ORDER BY id ASC")) {
        while ($ur = $rUR->fetch_assoc()) {
            $uid = (int)$ur['id_user'];
            $rn  = strtolower(trim((string)$ur['nama_role']));
            if (isset($user_rows[$uid]) && $rn !== '' && !in_array($rn, $user_rows[$uid]['roles_list'], true)) {
                $user_rows[$uid]['roles_list'][] = $rn;
            }
        }
    }
}

$base_q = [];
if ($filter_level !== 'semua') $base_q['level'] = $filter_level;
if ($search_q !== '') $base_q['q'] = $search_q;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Manajemen User - Dashboard Admin</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
    body { background-color: #f1f5f9; color: #0f172a; }
    .user-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 60%, #2563eb 100%);
        color: #fff;
        border-radius: 16px;
        padding: 1.25rem 1.5rem;
        box-shadow: 0 10px 25px -10px rgba(30, 58, 138, 0.45);
    }
    .user-card {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 4px 16px -6px rgba(15, 23, 42, 0.06);
        overflow: hidden;
    }
    .role-check-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(165px, 1fr));
        gap: 0.5rem;
    }
    .role-check-item {
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        padding: 0.45rem 0.7rem;
        background: #f8fafc;
        display: flex;
        align-items: center;
        gap: 0.45rem;
        cursor: pointer;
        transition: all 0.15s ease;
        user-select: none;
    }
    .role-check-item:hover {
        border-color: #2563eb;
        background: #eff6ff;
    }
    .role-check-item.is-checked {
        border-color: #2563eb;
        background: #eff6ff;
        color: #1d4ed8;
        font-weight: 600;
    }
</style>
</head>
<body>
<div class="container py-4">
    <div class="user-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-white-50 text-uppercase fw-semibold" style="letter-spacing:0.05em;">
                <i class="bi bi-shield-lock-fill me-1"></i>Administrasi Sistem
            </div>
            <h3 class="fw-bold mb-1">Manajemen User &amp; Multi-Role</h3>
            <div class="small text-white-50">Kelola akun pengguna dan aktifkan satu atau beberapa role sekaligus per user.</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="create.php" class="btn btn-light text-primary fw-semibold btn-sm rounded-pill px-3">
                <i class="bi bi-plus-lg me-1"></i>Tambah User
            </a>
            <a href="../admin.php" class="btn btn-outline-light fw-semibold btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke Dashboard
            </a>
        </div>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($message_type) ?> alert-dismissible fade show rounded-3 border-0 shadow-sm mb-3" role="alert">
            <i class="bi <?= $message_type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>
            <?= $message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="user-card">
        <div class="p-3 p-md-4 border-bottom bg-white d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="fw-bold mb-0"><i class="bi bi-people-fill text-primary me-2"></i>Daftar Semua User</h5>
                <div class="small text-muted">Total <?= number_format($total_users) ?> akun ditemukan</div>
            </div>
            <form method="GET" action="" class="d-flex flex-wrap gap-2 align-items-center">
                <div class="input-group input-group-sm" style="width:220px;">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="search" name="q" value="<?= htmlspecialchars($search_q) ?>" class="form-control" placeholder="Cari username / nama...">
                </div>
                <select class="form-select form-select-sm" style="width:auto;" name="level" onchange="this.form.submit()">
                    <option value="semua" <?= $filter_level === 'semua' ? 'selected' : '' ?>>Semua Role</option>
                    <?php foreach ($role_labels as $rKey => $rLbl): ?>
                        <option value="<?= htmlspecialchars($rKey) ?>" <?= $filter_level === $rKey ? 'selected' : '' ?>>
                            <?= htmlspecialchars($rLbl) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3">Filter</button>
                <?php if ($filter_level !== 'semua' || $search_q !== ''): ?>
                    <a href="index.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width:55px;">No</th>
                        <th>Username</th>
                        <th>Nama User</th>
                        <th>Role Aktif</th>
                        <th class="text-end" style="width:170px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($user_rows)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada user yang ditemukan.</td></tr>
                    <?php else:
                        $nomor = $offset + 1;
                        foreach ($user_rows as $user):
                            $primary_r = strtolower(trim((string)($user['level'] ?? '')));
                            $editPayload = [
                                'id_user'      => (int)$user['id_user'],
                                'username'     => $user['username'],
                                'nama_user'    => $user['nama_user'],
                                'primary_role' => $primary_r,
                                'roles'        => $user['roles_list'],
                            ];
                    ?>
                    <tr>
                        <td class="text-center text-muted small"><?= $nomor++ ?></td>
                        <td class="fw-semibold"><code><?= htmlspecialchars($user['username']) ?></code></td>
                        <td><?= htmlspecialchars($user['nama_user']) ?></td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                <?php foreach ($user['roles_list'] as $rItem):
                                    $isPrimary = ($rItem === $primary_r);
                                    $rText = $role_labels[$rItem] ?? ucfirst($rItem);
                                ?>
                                    <span class="badge <?= $isPrimary ? 'bg-primary' : 'bg-info-subtle text-info-emphasis border border-info-subtle' ?> rounded-pill px-2 py-1"
                                          title="<?= $isPrimary ? 'Role Utama (Default Login)' : 'Role Tambahan' ?>">
                                        <?php if ($isPrimary && count($user['roles_list']) > 1): ?>
                                            <i class="bi bi-star-fill me-1" style="font-size:0.65rem;"></i>
                                        <?php endif; ?>
                                        <?= htmlspecialchars($rText) ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td class="text-end text-nowrap">
                            <button type="button"
                                    class="btn btn-primary btn-sm rounded-pill px-3"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editUserModal"
                                    data-user="<?= htmlspecialchars(json_encode($editPayload), ENT_QUOTES, 'UTF-8') ?>">
                                <i class="bi bi-pencil-square me-1"></i>Edit
                            </button>
                            <form method="POST" class="d-inline" onsubmit="return confirm('Yakin hapus user <?= htmlspecialchars(addslashes($user['nama_user']), ENT_QUOTES, 'UTF-8') ?>?')">
                                <input type="hidden" name="id_user" value="<?= (int)$user['id_user'] ?>">
                                <button type="submit" name="delete_user" class="btn btn-outline-danger btn-sm rounded-pill px-2 ms-1" title="Hapus User">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <div class="p-3 border-top bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="small text-muted">
                Menampilkan <?= min($offset + 1, $total_users) ?>–<?= min($offset + $limit, $total_users) ?> dari <?= number_format($total_users) ?> user
            </div>
            <nav aria-label="Page navigation">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= htmlspecialchars(http_build_query(array_merge($base_q, ['page' => $page - 1]))) ?>">&laquo;</a>
                    </li>
                    <?php
                    $startP = max(1, $page - 2);
                    $endP   = min($total_pages, $page + 2);
                    if ($startP > 1) {
                        echo '<li class="page-item"><a class="page-link" href="?' . htmlspecialchars(http_build_query(array_merge($base_q, ['page' => 1]))) . '">1</a></li>';
                        if ($startP > 2) echo '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
                    }
                    for ($i = $startP; $i <= $endP; $i++): ?>
                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                            <a class="page-link" href="?<?= htmlspecialchars(http_build_query(array_merge($base_q, ['page' => $i]))) ?>"><?= $i ?></a>
                        </li>
                    <?php endfor;
                    if ($endP < $total_pages) {
                        if ($endP < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
                        echo '<li class="page-item"><a class="page-link" href="?' . htmlspecialchars(http_build_query(array_merge($base_q, ['page' => $total_pages]))) . '">' . $total_pages . '</a></li>';
                    }
                    ?>
                    <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= htmlspecialchars(http_build_query(array_merge($base_q, ['page' => $page + 1]))) ?>">&raquo;</a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Edit User & Multi-Role (Checklist) -->
<div class="modal fade" id="editUserModal" tabindex="-1" aria-labelledby="editUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px; overflow:hidden;">
            <form method="POST" id="formEditUser">
                <input type="hidden" name="id_user" id="edit_id_user">
                <div class="modal-header bg-primary text-white">
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="editUserModalLabel">
                            <i class="bi bi-person-gear me-2"></i>Edit User &amp; Multi-Role
                        </h5>
                        <small class="text-white-50">Centang satu atau beberapa role yang aktif untuk user ini.</small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Username <span class="text-danger">*</span></label>
                            <input type="text" name="username" id="edit_username" class="form-control rounded-3" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Nama User <span class="text-danger">*</span></label>
                            <input type="text" name="nama_user" id="edit_nama_user" class="form-control rounded-3" required>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Password Baru <span class="fw-normal text-muted">(Opsional)</span></label>
                            <input type="password" name="password" id="edit_password" class="form-control rounded-3" placeholder="Kosongkan jika tidak diubah" autocomplete="new-password">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Role Utama (Default)</label>
                            <select name="primary_role" id="edit_primary_role" class="form-select rounded-3">
                                <?php foreach ($role_labels as $rKey => $rLbl):
                                    if ($rKey === 'siswa') continue;
                                ?>
                                    <option value="<?= htmlspecialchars($rKey) ?>"><?= htmlspecialchars($rLbl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-2 d-flex justify-content-between align-items-center">
                        <label class="form-label small fw-bold text-secondary mb-0">
                            <i class="bi bi-check2-square text-primary me-1"></i>Role Aktif (Checklist Multi-Role) <span class="text-danger">*</span>
                        </label>
                        <span class="badge bg-primary-subtle text-primary rounded-pill" id="edit_role_count">0 role dipilih</span>
                    </div>

                    <div class="role-check-grid" id="editRoleChecklist">
                        <?php foreach ($role_labels as $rKey => $rLbl):
                            if ($rKey === 'siswa') continue;
                        ?>
                            <label class="role-check-item" data-role-card="<?= htmlspecialchars($rKey) ?>">
                                <input type="checkbox"
                                       class="form-check-input mt-0 role-checkbox"
                                       name="roles[]"
                                       value="<?= htmlspecialchars($rKey) ?>"
                                       data-label="<?= htmlspecialchars($rLbl) ?>">
                                <span class="small"><?= htmlspecialchars($rLbl) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-text mt-2">
                        <i class="bi bi-info-circle me-1"></i>Jika lebih dari 1 role dicentang, user akan dapat memilih dashboard role yang ingin digunakan saat login.
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="edit_user" value="1" class="btn btn-primary rounded-pill px-4 fw-semibold">
                        <i class="bi bi-save me-1"></i>Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    const modalEl = document.getElementById('editUserModal');
    const primarySelect = document.getElementById('edit_primary_role');
    const countBadge = document.getElementById('edit_role_count');
    const formEl = document.getElementById('formEditUser');

    function syncRoleUI(preferredPrimary) {
        const boxes = Array.from(modalEl.querySelectorAll('.role-checkbox'));
        const checked = [];
        boxes.forEach(cb => {
            const card = cb.closest('.role-check-item');
            if (cb.checked) {
                checked.push({ value: cb.value, label: cb.getAttribute('data-label') || cb.value });
                if (card) card.classList.add('is-checked');
            } else {
                if (card) card.classList.remove('is-checked');
            }
        });
        if (countBadge) countBadge.textContent = checked.length + ' role dipilih';

        if (primarySelect) {
            const curVal = preferredPrimary !== undefined ? preferredPrimary : primarySelect.value;
            primarySelect.innerHTML = '';
            if (checked.length === 0) {
                const opt = document.createElement('option');
                opt.value = '';
                opt.textContent = '-- Centang minimal 1 role --';
                primarySelect.appendChild(opt);
            } else {
                checked.forEach(item => {
                    const opt = document.createElement('option');
                    opt.value = item.value;
                    opt.textContent = item.label;
                    if (item.value === curVal) opt.selected = true;
                    primarySelect.appendChild(opt);
                });
            }
        }
    }

    if (modalEl) {
        modalEl.addEventListener('change', function (e) {
            if (e.target && e.target.classList.contains('role-checkbox')) {
                syncRoleUI();
            }
        });

        modalEl.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn) return;
            let data = {};
            try {
                data = JSON.parse(btn.getAttribute('data-user') || '{}');
            } catch (e) {}

            document.getElementById('edit_id_user').value = data.id_user || '';
            document.getElementById('edit_username').value = data.username || '';
            document.getElementById('edit_nama_user').value = data.nama_user || '';
            document.getElementById('edit_password').value = '';

            const activeRoles = Array.isArray(data.roles) ? data.roles.map(r => String(r).toLowerCase()) : [];
            modalEl.querySelectorAll('.role-checkbox').forEach(cb => {
                cb.checked = activeRoles.includes(cb.value.toLowerCase());
            });
            syncRoleUI(String(data.primary_role || '').toLowerCase());
        });
    }

    if (formEl) {
        formEl.addEventListener('submit', function (e) {
            const anyChecked = modalEl.querySelectorAll('.role-checkbox:checked').length > 0;
            if (!anyChecked) {
                e.preventDefault();
                alert('Pilih minimal 1 role aktif pada checklist.');
            }
        });
    }
})();
</script>
</body>
</html>

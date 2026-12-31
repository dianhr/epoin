<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}
include '../config/koneksi.php';

if (empty($_SESSION['csrf_data_guru'])) {
    $_SESSION['csrf_data_guru'] = bin2hex(random_bytes(16));
}
$csrf_token = $_SESSION['csrf_data_guru'];

// Handle messages from other pages
$message = '';
$message_type = 'info';
$reset_info_copy = '';
if (isset($_GET['message'])) {
    $message = htmlspecialchars($_GET['message']);
}

// Handle Reset / Set Password Guru (Admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'reset_password_guru') {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    $targetId   = (int)($_POST['id_guru_reset'] ?? 0);
    $newPass    = trim((string)($_POST['new_password'] ?? ''));
    if ($newPass === '') $newPass = '123456';

    if (!hash_equals($csrf_token, $postedCsrf)) {
        $message = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
        $message_type = 'danger';
    } elseif ($targetId <= 0) {
        $message = 'ID guru tidak valid.';
        $message_type = 'danger';
    } elseif (strlen($newPass) < 4) {
        $message = 'Password baru minimal 4 karakter.';
        $message_type = 'danger';
    } else {
        $stG = $conn->prepare("SELECT id_guru, nama_guru, nip FROM guru WHERE id_guru = ? LIMIT 1");
        $stG->bind_param('i', $targetId);
        $stG->execute();
        $gRow = $stG->get_result()->fetch_assoc();
        $stG->close();

        if (!$gRow) {
            $message = 'Data guru tidak ditemukan.';
            $message_type = 'danger';
        } else {
            $hashed = password_hash($newPass, PASSWORD_DEFAULT);
            $stU = $conn->prepare("SELECT id_user, username FROM tb_user WHERE id_guru = ? LIMIT 1");
            $stU->bind_param('i', $targetId);
            $stU->execute();
            $uRow = $stU->get_result()->fetch_assoc();
            $stU->close();

            if ($uRow) {
                $uid = (int)$uRow['id_user'];
                $uname = (string)$uRow['username'];
                $stUp = $conn->prepare("UPDATE tb_user SET password = ? WHERE id_user = ?");
                $stUp->bind_param('si', $hashed, $uid);
                if ($stUp->execute()) {
                    $message = 'Password untuk <strong>' . htmlspecialchars($gRow['nama_guru']) . '</strong> berhasil direset! Username: <code>' . htmlspecialchars($uname) . '</code> | Password Baru: <code>' . htmlspecialchars($newPass) . '</code>';
                    $message_type = 'success';
                    $reset_info_copy = "Akun E-Poin Guru\nNama: {$gRow['nama_guru']}\nUsername: {$uname}\nPassword: {$newPass}";
                } else {
                    $message = 'Gagal memperbarui password: ' . htmlspecialchars($stUp->error);
                    $message_type = 'danger';
                }
                $stUp->close();
            } else {
                $uname = !empty(trim((string)$gRow['nip'])) ? trim((string)$gRow['nip']) : ('guru' . $targetId);
                $namaG = (string)$gRow['nama_guru'];
                $stIns = $conn->prepare("INSERT INTO tb_user (username, password, nama_user, level, id_guru) VALUES (?, ?, ?, 'guru', ?)");
                $stIns->bind_param('sssi', $uname, $hashed, $namaG, $targetId);
                if ($stIns->execute()) {
                    $message = 'Akun login guru <strong>' . htmlspecialchars($namaG) . '</strong> berhasil dibuat! Username: <code>' . htmlspecialchars($uname) . '</code> | Password: <code>' . htmlspecialchars($newPass) . '</code>';
                    $message_type = 'success';
                    $reset_info_copy = "Akun E-Poin Guru\nNama: {$namaG}\nUsername: {$uname}\nPassword: {$newPass}";
                } else {
                    $message = 'Gagal membuat akun guru: ' . htmlspecialchars($stIns->error);
                    $message_type = 'danger';
                }
                $stIns->close();
            }
        }
    }
}


// Ambil parameter
$limit = isset($_GET['limit']) ? max(1, (int)$_GET['limit']) : 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$offset = ($page - 1) * $limit;

// Hitung total guru (dengan filter pencarian)
$sqlCount = "SELECT COUNT(*) as total FROM guru g LEFT JOIN tb_user u ON g.id_guru = u.id_guru LEFT JOIN tb_kajur k ON g.id_guru = k.id_guru AND k.status = 'aktif' WHERE g.nama_guru LIKE ?";
$stmtCount = $conn->prepare($sqlCount);
if ($stmtCount === false) {
    die("Query error: " . $conn->error);
}
$searchLike = "%{$search}%";
$stmtCount->bind_param("s", $searchLike);
$stmtCount->execute();
$totalGuru = $stmtCount->get_result()->fetch_assoc()['total'];
$totalPages = ceil($totalGuru / $limit);

// Ambil data guru + cek status kajur dari tb_kajur + akun tb_user
$sqlData = "SELECT g.*, u.id_user, u.username AS user_username, u.password AS user_password, u.level AS status_role, COALESCE(g.jumlah_kelas, 0) AS jumlah_kelas,
                   GROUP_CONCAT(DISTINCT k.nama_kelas ORDER BY k.nama_kelas ASC SEPARATOR ', ') AS walas_kelas,
                   CASE WHEN kaj.id_kajur IS NOT NULL THEN 'Aktif' ELSE '-' END AS status_kajur
            FROM guru g
            LEFT JOIN tb_user u ON g.id_guru = u.id_guru
            LEFT JOIN tb_walas w ON g.id_guru = w.id_guru
            LEFT JOIN tb_kelas k ON w.id_kelas = k.id_kelas
            LEFT JOIN tb_kajur kaj ON g.id_guru = kaj.id_guru AND kaj.status = 'aktif'
            WHERE g.nama_guru LIKE ?
            GROUP BY g.id_guru
            ORDER BY g.nama_guru ASC
            LIMIT ? OFFSET ?";
$stmtData = $conn->prepare($sqlData);
$stmtData->bind_param("sii", $searchLike, $limit, $offset);
$stmtData->execute();
$result = $stmtData->get_result();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Data Guru</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
    .card-guru { margin-bottom: 1rem; transition: transform 0.2s; }
    .card-guru:hover { transform: scale(1.02); }
    .card-guru .card-title { line-height: 1.3; }
    .guru-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
    .guru-actions .btn { width: 100%; min-height: 42px; white-space: normal; }
    .guru-actions .btn-role { grid-column: span 2; }
    .page-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
    .dashboard-link { white-space: nowrap; }
    .col-aksi { white-space: nowrap; width: 1%; min-width: 265px; }
    .aksi-row { display: inline-flex; flex-wrap: nowrap; align-items: center; gap: 4px; white-space: nowrap; }
    .aksi-row .btn { white-space: nowrap; }

    @media (max-width: 768px) {
        .table-responsive { display: none; }
        .container-fluid { margin-top: 1rem !important; padding-left: .75rem !important; padding-right: .75rem !important; }
        .mobile-toolbar { display: grid !important; grid-template-columns: 1fr; gap: .5rem !important; }
        .mobile-toolbar .btn { width: 100%; }
        .page-header { align-items: stretch; flex-direction: column; }
        .dashboard-link { width: 100%; }
        .card-guru { transform: none; }
        .card-guru .card-body { padding: 1rem; }
        .card-guru .card-text { overflow-wrap: anywhere; }
    }
    @media (min-width: 769px) {
        .card-guru { display: none; }
        .mobile-toolbar { display: none !important; }
    }
</style>
<script>
function toggleAll(source) {
    const checkboxes = document.querySelectorAll('.guru-checkbox');
    for (let checkbox of checkboxes) {
        checkbox.checked = source.checked;
    }
}
</script>
</head>
<body class="bg-light">
<div class="container-fluid mt-4 px-4">
    <div class="page-header mb-3">
        <h3 class="mb-0">📋 Data Guru</h3>
        <a href="../dashboard/admin.php" class="btn btn-secondary dashboard-link" aria-label="Kembali ke Dashboard Admin">Kembali ke Dashboard</a>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $message_type ?> alert-dismissible fade show d-flex flex-wrap align-items-center justify-content-between gap-2" role="alert">
            <div><?= $message ?></div>
            <?php if ($reset_info_copy !== ''): ?>
                <button type="button" class="btn btn-sm btn-outline-success" onclick="copyResetInfo(this)" data-copy="<?= htmlspecialchars($reset_info_copy, ENT_QUOTES, 'UTF-8') ?>">📋 Salin Info Login</button>
            <?php endif; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Filter & Search -->
    <form method="GET" class="row g-2 align-items-center mb-3">
        <div class="col-auto">
            <label for="limit" class="form-label">Tampilkan:</label>
        </div>
        <div class="col-auto">
            <select name="limit" id="limit" class="form-select" onchange="this.form.submit()">
                <?php foreach ([10,25,50,100] as $opt): ?>
                    <option value="<?= $opt ?>" <?= $limit==$opt?'selected':'' ?>><?= $opt ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-auto ms-auto">
            <input type="text" name="search" class="form-control" placeholder="Cari nama guru..." 
                   value="<?= htmlspecialchars($search) ?>" onkeydown="if(event.key==='Enter'){this.form.submit()}">
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-primary">Cari</button>
        </div>
    </form>

    <div class="mb-3 d-flex flex-wrap gap-2 mobile-toolbar">
        <a href="tambah_guru.php" class="btn btn-success">Tambah Guru</a>
        <a href="../dashboard/admin.php" class="btn btn-secondary">Kembali ke Dashboard</a>
        <a href="import_guru.php" class="btn btn-warning">Import Excel</a>
    </div>

    <!-- TABEL UNTUK DESKTOP -->
    <div class="table-responsive">
        <form method="POST" action="bulk_guru_action.php" id="bulkForm">
            <!-- Bulk Action Button - Above Table -->
            <div class="mb-3 d-flex justify-content-end gap-2">
                <a href="tambah_guru.php" class="btn btn-success">➕ Tambah Guru</a>
                <button type="submit" name="set_role" class="btn btn-success" onclick="return confirm('Yakin ingin Menetapkan role GURU untuk guru yang dipilih?')">🎓 Set Role Guru Terpilih</button>
                <button type="submit" name="set_role_kajur" class="btn btn-info" onclick="return confirm('Yakin ingin Menetapkan role KAJUR untuk guru yang dipilih?')">📚 Set Role Kajur Terpilih</button>
                <button type="submit" name="reset_role" class="btn btn-warning" onclick="return confirm('Yakin ingin mereset role untuk guru yang dipilih?')">🔄 Reset Role Terpilih</button>
            </div>
            
            <table class="table table-bordered table-striped">
                <thead class="table-light">
                    <tr>
                        <th rowspan="2"><input type="checkbox" id="selectAll" onclick="toggleAll(this)"></th>
                        <th rowspan="2">No</th>
                        <th rowspan="2">Nama Guru</th>
                        <th rowspan="2">Email / NIP</th>
                        <th rowspan="2">Akun &amp; Password</th>
                        <th rowspan="2">Mata Pelajaran</th>
                        <th rowspan="2">Jumlah Kelas</th>
                        <th colspan="3">Status Role</th>
                        <th rowspan="2" class="col-aksi">Aksi</th>
                    </tr>
                    <tr>
                        <th>Guru</th>
                        <th>Walas</th>
                        <th>Kajur</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($result->num_rows>0): ?>
                        <?php 
                        $no=$offset+1; 
                        while($row=$result->fetch_assoc()): 
                            // Ambil mata pelajaran dari guru_mapel
                            $id_guru = $row['id_guru'];
                            $mapel_list = [];
                            $stmt_mapel = $conn->prepare("SELECT m.nama_mapel FROM guru_mapel gm JOIN mapel m ON gm.id_mapel = m.id_mapel WHERE gm.id_guru = ?");
                            $stmt_mapel->bind_param("i", $id_guru);
                            $stmt_mapel->execute();
                            $result_mapel = $stmt_mapel->get_result();
                            while ($m = $result_mapel->fetch_assoc()) {
                                $mapel_list[] = $m['nama_mapel'];
                            }
                            $stmt_mapel->close();
                            
                            // Jika tidak ada di guru_mapel, gunakan data lama (backward compatibility)
                            if (empty($mapel_list) && !empty($row['mapel'])) {
                                $mapel_list[] = $row['mapel'];
                            }
                            $mapel_display = !empty($mapel_list) ? implode(', ', $mapel_list) : '-';
                            $hasUser = !empty($row['id_user']);
                            $uName   = (string)($row['user_username'] ?? '');
                            $uHash   = (string)($row['user_password'] ?? '');
                            $isDefaultPw = ($hasUser && $uHash !== '' && password_verify('123456', $uHash));
                        ?>
                            <tr>
                                <td><input type="checkbox" name="ids[]" value="<?= $row['id_guru'] ?>" class="guru-checkbox"></td>
                                <td><?= $no++ ?></td>
                                <td><?= htmlspecialchars($row['nama_guru']) ?></td>
                                <td><?= !empty($row['nip'])?htmlspecialchars($row['nip']):'-' ?></td>
                                <td>
                                    <?php if (!$hasUser): ?>
                                        <span class="badge bg-secondary">Belum Ada Akun</span>
                                    <?php else: ?>
                                        <div class="small">User: <code class="text-dark"><?= htmlspecialchars($uName) ?></code></div>
                                        <?php if ($isDefaultPw): ?>
                                            <span class="badge bg-warning text-dark">Default: 123456</span>
                                        <?php else: ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">Terenkripsi (Diganti)</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($mapel_display) ?></td>
                                <td><?= (int)$row['jumlah_kelas'] ?></td>
                                <td><?= !empty($row['status_role']) ? htmlspecialchars($row['status_role']) : '-' ?></td>
                                <td><?= !empty($row['walas_kelas']) ? htmlspecialchars($row['walas_kelas']) : '-' ?></td>
                                <td><?= htmlspecialchars($row['status_kajur']) ?></td>
                                <td class="col-aksi">
                                    <div class="aksi-row">
                                        <button type="button" class="btn btn-sm btn-warning text-dark" onclick="openResetPwModal(<?= (int)$row['id_guru'] ?>, '<?= htmlspecialchars($row['nama_guru'], ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') ?>')" title="Reset / Buat Password Login Guru">🔑 Password</button>
                                        <a href="edit_guru.php?id=<?= $row['id_guru'] ?>" class="btn btn-sm btn-primary">Edit</a>
                                        <a href="hapus_guru.php?id=<?= $row['id_guru'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin ingin menghapus guru ini?')">Hapus</a>
                                        <a href="set_role_kajur.php?id_guru=<?= $row['id_guru'] ?>" class="btn btn-sm btn-success" onclick="return confirm('Yakin ingin menetapkan role Kajur untuk guru ini?')">Kajur</a>
                                        <a href="reset_role.php?id_guru=<?= $row['id_guru'] ?>" class="btn btn-sm btn-secondary" onclick="return confirm('Yakin ingin reset role guru ini?')">Reset Role</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="11" class="text-center">Belum ada data guru.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </form>
    </div>

<!-- CARD UNTUK MOBILE -->
    <div class="row">
        <?php if($result->num_rows>0): $result->data_seek(0); while($row=$result->fetch_assoc()): 
            // Ambil mata pelajaran dari guru_mapel
            $id_guru_card = $row['id_guru'];
            $mapel_list_card = [];
            $stmt_mapel_card = $conn->prepare("SELECT m.nama_mapel FROM guru_mapel gm JOIN mapel m ON gm.id_mapel = m.id_mapel WHERE gm.id_guru = ?");
            $stmt_mapel_card->bind_param("i", $id_guru_card);
            $stmt_mapel_card->execute();
            $result_mapel_card = $stmt_mapel_card->get_result();
            while ($m = $result_mapel_card->fetch_assoc()) {
                $mapel_list_card[] = $m['nama_mapel'];
            }
            $stmt_mapel_card->close();
            
            // Jika tidak ada di guru_mapel, gunakan data lama (backward compatibility)
            if (empty($mapel_list_card) && !empty($row['mapel'])) {
                $mapel_list_card[] = $row['mapel'];
            }
            $mapel_display_card = !empty($mapel_list_card) ? implode(', ', $mapel_list_card) : '-';
            $hasUserCard = !empty($row['id_user']);
            $uNameCard   = (string)($row['user_username'] ?? '');
            $uHashCard   = (string)($row['user_password'] ?? '');
            $isDefaultPwCard = ($hasUserCard && $uHashCard !== '' && password_verify('123456', $uHashCard));
        ?>
            <div class="col-12 col-md-6">
                <div class="card card-guru border-primary shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title text-primary"><?= htmlspecialchars($row['nama_guru']) ?></h5>
                        <p class="card-text"><strong>Email / NIP:</strong> <?= !empty($row['nip'])?htmlspecialchars($row['nip']):'-' ?></p>
                        <p class="card-text"><strong>Akun &amp; Password:</strong>
                            <?php if (!$hasUserCard): ?>
                                <span class="badge bg-secondary">Belum Ada Akun</span>
                            <?php else: ?>
                                <code><?= htmlspecialchars($uNameCard) ?></code> &bull;
                                <?php if ($isDefaultPwCard): ?>
                                    <span class="badge bg-warning text-dark">Default: 123456</span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Terenkripsi (Diganti)</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </p>
                        <p class="card-text"><strong>Mata Pelajaran:</strong> <?= htmlspecialchars($mapel_display_card) ?></p>
                        <p class="card-text"><strong>Jumlah Kelas:</strong> <?= (int)$row['jumlah_kelas'] ?></p>
                        <p class="card-text"><strong>Status Role:</strong> <?= !empty($row['status_role']) ? htmlspecialchars($row['status_role']) : '-' ?></p>
                        <p class="card-text"><strong>Wali Kelas:</strong> <?= !empty($row['walas_kelas']) ? htmlspecialchars($row['walas_kelas']) : '-' ?></p>
                        <div class="guru-actions mt-3">
                            <a href="edit_guru.php?id=<?= $row['id_guru'] ?>" class="btn btn-primary btn-sm">Edit Data</a>
                            <a href="hapus_guru.php?id=<?= $row['id_guru'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin ingin menghapus guru ini?')">Hapus</a>
                            <button type="button" class="btn btn-warning text-dark btn-sm btn-role" onclick="openResetPwModal(<?= (int)$row['id_guru'] ?>, '<?= htmlspecialchars($row['nama_guru'], ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($uNameCard, ENT_QUOTES, 'UTF-8') ?>')">🔑 Reset Password Guru</button>
                            <a href="reset_role.php?id_guru=<?= $row['id_guru'] ?>" class="btn btn-secondary btn-sm btn-role" onclick="return confirm('Yakin ingin reset role guru ini?')">Reset Role Guru</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endwhile; else: ?>
            <div class="col-12"><p class="text-center">Belum ada data guru.</p></div>
        <?php endif; ?>
    </div>

    <!-- Pagination -->
    <?php if($totalPages>1): ?>
    <nav>
        <ul class="pagination justify-content-center">
            <?php
            $start = max(1, $page-2);
            $end = min($totalPages, $page+2);

            if($page>1) echo '<li class="page-item"><a class="page-link" href="?page='.($page-1).'&limit='.$limit.'&search='.urlencode($search).'">&laquo;</a></li>';

            for($i=$start;$i<=$end;$i++){
                echo '<li class="page-item '.($i==$page?'active':'').'"><a class="page-link" href="?page='.$i.'&limit='.$limit.'&search='.urlencode($search).'">'.$i.'</a></li>';
            }

            if($page<$totalPages) echo '<li class="page-item"><a class="page-link" href="?page='.($page+1).'&limit='.$limit.'&search='.urlencode($search).'">&raquo;</a></li>';
            ?>
        </ul>
    </nav>
    <?php endif; ?>
</div>

<!-- Modal Reset Password Guru -->
<div class="modal fade" id="modalResetPw" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="aksi" value="reset_password_guru">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="id_guru_reset" id="resetPwIdGuru" value="0">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title fw-bold text-dark">🔑 Reset Password Guru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2 small">Guru: <strong id="resetPwNamaGuru">-</strong></div>
                    <div class="mb-3 small text-muted">Username saat ini: <code id="resetPwUsername">-</code></div>
                    <label class="form-label fw-semibold small">Password Baru</label>
                    <div class="input-group">
                        <input type="text" name="new_password" id="resetPwInput" class="form-control font-monospace" value="123456" minlength="4" required>
                        <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('resetPwInput').value='123456'">Default</button>
                        <button type="button" class="btn btn-outline-primary" onclick="genRandomPwGuru()">Acak</button>
                    </div>
                    <div class="form-text">Password akan disimpan terenkripsi (bcrypt) dan ditampilkan sekali setelah disimpan agar mudah diberikan ke guru.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-warning text-dark btn-sm fw-bold">Simpan Password Baru</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function openResetPwModal(idGuru, nama, uname) {
    document.getElementById('resetPwIdGuru').value = idGuru;
    document.getElementById('resetPwNamaGuru').textContent = nama || '-';
    document.getElementById('resetPwUsername').textContent = uname || '(Akan dibuat otomatis dari NIP)';
    document.getElementById('resetPwInput').value = '123456';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalResetPw')).show();
}
function genRandomPwGuru() {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
    let out = '';
    for (let i = 0; i < 8; i++) out += chars[Math.floor(Math.random() * chars.length)];
    document.getElementById('resetPwInput').value = out;
}
function copyResetInfo(btn) {
    const txt = btn.getAttribute('data-copy') || '';
    if (!txt) return;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(txt).then(() => {
            const orig = btn.innerHTML;
            btn.innerHTML = '✅ Tersalin!';
            setTimeout(() => { btn.innerHTML = orig; }, 1600);
        });
    } else {
        prompt('Salin info login guru:', txt);
    }
}
</script>
</body>
</html>
<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../login.php');
    exit;
}
include '../../config/koneksi.php';

$id_user = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id_user <= 0) {
    header('Location: index.php');
    exit;
}

// Fetch user data
$stmt = $conn->prepare("SELECT * FROM tb_user WHERE id_user = ?");
$stmt->bind_param("i", $id_user);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    header('Location: index.php');
    exit;
}

// Update
if ($_POST) {
    $nama = trim($_POST['nama_user']);
    $username = trim($_POST['username']);
    $level = $_POST['level'];
    $status = $_POST['status'] ?? 'aktif';

    // Use prepared statements for security
    $stmt_update = $conn->prepare("UPDATE tb_user SET nama_user = ?, username = ?, level = ?, status = ? WHERE id_user = ?");
    if ($stmt_update) {
        $stmt_update->bind_param("ssssi", $nama, $username, $level, $status, $id_user);
        if ($stmt_update->execute()) {
            header('Location: index.php?success=User+berhasil+diperbarui');
            exit;
        } else {
            $error = "Update gagal: " . $stmt_update->error;
        }
        $stmt_update->close();
    } else {
        $error = "Gagal mempersiapkan query update: " . $conn->error;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit User #<?= $id_user ?> - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .form-card { background: white; border-radius: 20px; box-shadow: 0 20px 40px rgba(0,0,0,0.1); }
        .header-section { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 20px 20px 0 0; padding: 2rem; }
        .btn-save { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); border: none; }
        .btn-save:hover { transform: translateY(-2px); }
    </style>
</head>
<body class="py-4">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8 col-xl-6">
                <div class="form-card">
                    <div class="header-section position-relative overflow-hidden">
                        <div class="position-absolute opacity-10" style="font-size: 8rem; top: -2rem; right: -2rem;">
                            <i class="bi bi-person-gear"></i>
                        </div>
                        <div class="text-center">
                            <i class="bi bi-person-gear fs-1 mb-3 d-block"></i>
                            <h2 class="mb-1">Edit User</h2>
                            <p class="mb-0 opacity-90">ID: <strong>#<?= $user['id_user'] ?></strong></p>
                        </div>
                    </div>
                    <div class="p-5">
                        <?php if (isset($error)): ?>
                            <div class="alert alert-danger d-flex align-items-center">
                                <i class="bi bi-exclamation-triangle me-2"></i>
                                <?= $error ?>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST">
                            <div class="mb-4">
                                <label class="form-label fw-bold">Nama Lengkap <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-lg" name="nama_user" value="<?= htmlspecialchars($user['nama_user']) ?>" required>
                            </div>
                            
                            <div class="mb-4">
                                <label class="form-label fw-bold">Username <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-lg" name="username" value="<?= htmlspecialchars($user['username']) ?>" required>
                            </div>
                            
                            <div class="row g-4 mb-4">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Level <span class="text-danger">*</span></label>
                                    <select class="form-select form-select-lg" name="level" required>
                                        <option value="admin" <?= $user['level']=='admin'?'selected':'' ?>>🔐 Admin</option>
                                        <option value="guru" <?= $user['level']=='guru'?'selected':'' ?>>👨‍🏫 Guru</option>
                                        <option value="piket" <?= $user['level']=='piket'?'selected':'' ?>>📅 Piket</option>
                                        <option value="walas" <?= $user['level']=='walas'?'selected':'' ?>>👩‍🏫 Walas</option>
                                        <option value="km" <?= $user['level']=='km'?'selected':'' ?>>⭐ KM</option>
                                        <option value="siswa" <?= $user['level']=='siswa'?'selected':'' ?>>👨‍🎓 Siswa</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Status</label>
                                    <select class="form-select form-select-lg" name="status">
                                        <option value="aktif" <?= (isset($user['status']) && $user['status'] == 'aktif') ? 'selected' : '' ?>>✅ Aktif</option>
                                        <option value="nonaktif" <?= (isset($user['status']) && $user['status'] == 'nonaktif') ? 'selected' : '' ?>>⏸ Nonaktif</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="d-grid gap-3 d-md-flex justify-content-md-between">
                                <a href="index.php" class="btn btn-secondary btn-lg px-5">
                                    <i class="bi bi-arrow-left me-2"></i>Kembali
                                </a>
                                <button type="submit" class="btn btn-save btn-lg px-5">
                                    <i class="bi bi-check-lg me-2"></i>Simpan Perubahan
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

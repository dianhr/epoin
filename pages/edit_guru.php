<?php
include '../config/koneksi.php';
session_start();

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header("Location: data_guru.php");
    exit;
}

// Ambil data guru
$stmt = $conn->prepare("SELECT * FROM guru WHERE id_guru = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$guru = $result->fetch_assoc();
$stmt->close();

if (!$guru) {
    echo "Data tidak ditemukan!";
    exit;
}

// Ambil akun user terkait guru jika sudah ada.
$stmt_check_user = $conn->prepare("SELECT id_user, level FROM tb_user WHERE id_guru = ? ORDER BY id_user LIMIT 1");
$stmt_check_user->bind_param("i", $id);
$stmt_check_user->execute();
$user_account = $stmt_check_user->get_result()->fetch_assoc();
$has_user_account = $user_account !== null;
$stmt_check_user->close();

// Ambil role yang tersedia dari tabel role agar pilihan selalu mengikuti konfigurasi.
$roles = [];
$roles_result = $conn->query("SELECT nama_role, label_role FROM tb_role ORDER BY id_role ASC");
while ($role_row = $roles_result->fetch_assoc()) {
    $roles[] = $role_row;
}

$available_roles = array_column($roles, 'nama_role');
$selected_role = $user_account['level'] ?? 'guru';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected_role = trim($_POST['level'] ?? '');
}
if (!in_array($selected_role, $available_roles, true) && !empty($available_roles)) {
    $selected_role = in_array('guru', $available_roles, true) ? 'guru' : $available_roles[0];
}

// Ambil data mapel yang sudah dipilih oleh guru
$selected_mapel = [];
$stmt_mapel = $conn->prepare("SELECT id_mapel FROM guru_mapel WHERE id_guru = ?");
$stmt_mapel->bind_param("i", $id);
$stmt_mapel->execute();
$result_mapel = $stmt_mapel->get_result();
while ($row = $result_mapel->fetch_assoc()) {
    $selected_mapel[] = $row['id_mapel'];
}
$stmt_mapel->close();

$jumlah_kelas = (int)($guru['jumlah_kelas'] ?? 0);

// Jika belum ada di guru_mapel, gunakan data lama dari tabel guru (backward compatibility)
if (empty($selected_mapel) && !empty($guru['id_mapel'])) {
    $selected_mapel[] = $guru['id_mapel'];
}

// Ambil semua mapel & kelas
$mapel_result = $conn->query("SELECT * FROM mapel ORDER BY nama_mapel");
$kelas_result = $conn->query("SELECT * FROM tb_kelas ORDER BY nama_kelas");

$error = "";
if (isset($_POST['submit'])) {
    $nama = trim($_POST['nama_guru']);
    $nip = trim($_POST['nip']);
    if ($nip === '') {
        $nip = null;
    }
    $selected_role = trim($_POST['level'] ?? '');
    $Id_mapel_list = isset($_POST['Id_mapel']) ? $_POST['Id_mapel'] : [];
    $jumlah_kelas = isset($_POST['jumlah_kelas']) ? max(0, (int)$_POST['jumlah_kelas']) : 0;
    $id_kelas = !empty($_POST['id_kelas']) ? (int)$_POST['id_kelas'] : null;

    if (!in_array($selected_role, $available_roles, true)) {
        $error = "Role tidak valid. Pilih role yang tersedia.";
    }

    // Cek duplikat NIP dengan guru lain jika NIP diisi
    if (empty($error) && $nip !== null) {
        $cek_nip = $conn->prepare("SELECT id_guru, nama_guru FROM guru WHERE nip = ? AND id_guru != ? LIMIT 1");
        if ($cek_nip) {
            $cek_nip->bind_param("si", $nip, $id);
            $cek_nip->execute();
            $dup = $cek_nip->get_result()->fetch_assoc();
            $cek_nip->close();
            if ($dup) {
                $error = "NIP/Email '" . $nip . "' sudah digunakan oleh guru lain (" . $dup['nama_guru'] . ").";
            }
        }
    }

    if (empty($error) && !empty($nama) && !empty($Id_mapel_list)) {
        $Id_mapel_list = array_values(array_unique(array_map('intval', $Id_mapel_list)));
        $nama_mapel_list = [];
        $stmt_mapel_name = $conn->prepare("SELECT nama_mapel FROM mapel WHERE id_mapel = ?");
        foreach ($Id_mapel_list as $id_mapel) {
            $stmt_mapel_name->bind_param("i", $id_mapel);
            $stmt_mapel_name->execute();
            $row_mapel = $stmt_mapel_name->get_result()->fetch_assoc();
            if ($row_mapel) {
                $nama_mapel_list[] = $row_mapel['nama_mapel'];
            }
        }
        $stmt_mapel_name->close();

        if (empty($nama_mapel_list)) {
            $error = "Mata pelajaran tidak ditemukan.";
        }

        $first_mapel_id = $Id_mapel_list[0];
        $nama_mapel = implode(', ', $nama_mapel_list);

        // Sesuaikan panjang teks dengan batas kolom guru.mapel (detail lengkap tetap tersimpan di guru_mapel)
        $mapel_max_len = 100;
        $col_res = @$conn->query("SHOW COLUMNS FROM guru LIKE 'mapel'");
        if ($col_res && ($col_row = $col_res->fetch_assoc())) {
            if (preg_match('/varchar\((\d+)\)/i', $col_row['Type'] ?? '', $m)) {
                $mapel_max_len = (int)$m[1];
            } elseif (stripos($col_row['Type'] ?? '', 'text') !== false) {
                $mapel_max_len = 65000;
            }
        }
        if ($mapel_max_len > 0 && function_exists('mb_strlen') && mb_strlen($nama_mapel, 'UTF-8') > $mapel_max_len) {
            $nama_mapel = mb_substr($nama_mapel, 0, $mapel_max_len, 'UTF-8');
        } elseif ($mapel_max_len > 0 && strlen($nama_mapel) > $mapel_max_len) {
            $nama_mapel = substr($nama_mapel, 0, $mapel_max_len);
        }

        if (empty($error)) {
            $conn->begin_transaction();
        try {
            // Update tabel guru; kelas walas boleh dikosongkan
            $update = $conn->prepare("UPDATE guru SET nama_guru = ?, nip = ?, mapel = ?, id_mapel = ?, jumlah_kelas = ?, id_kelas = ? WHERE id_guru = ?");
            if (!$update) {
                throw new Exception("Gagal menyiapkan query update guru: " . $conn->error);
            }
            $update->bind_param("sssiiii", $nama, $nip, $nama_mapel, $first_mapel_id, $jumlah_kelas, $id_kelas, $id);
            if (!$update->execute()) {
                throw new Exception("Gagal mengupdate data guru: " . $update->error);
            }
            $update->close();

            // Hapus mapping lama
            $delete_mapel = $conn->prepare("DELETE FROM guru_mapel WHERE id_guru = ?");
            $delete_mapel->bind_param("i", $id);
            $delete_mapel->execute();
            $delete_mapel->close();

            // Insert mapping baru
            $insert_mapel = $conn->prepare("INSERT INTO guru_mapel (id_guru, id_mapel) VALUES (?, ?)");
            foreach ($Id_mapel_list as $id_mapel) {
                $insert_mapel->bind_param("ii", $id, $id_mapel);
                $insert_mapel->execute();
            }
            $insert_mapel->close();

            // Logika untuk membuat akun user jika diminta dan belum ada
            $create_user_account = isset($_POST['create_user_account']) && !$has_user_account;
            if ($create_user_account) {
                if (empty($nip)) {
                    throw new Exception("NIP/Email harus diisi untuk membuat akun login.");
                }
                // Cek apakah username (nip) sudah dipakai user lain
                $stmt_check_username = $conn->prepare("SELECT id_user FROM tb_user WHERE username = ?");
                $stmt_check_username->bind_param("s", $nip);
                $stmt_check_username->execute();
                $stmt_check_username->store_result();
                if ($stmt_check_username->num_rows > 0) {
                    // Jika username sudah ada, update id_guru di user yang sudah ada agar terhubung ke guru ini
                    $stmt_update_existing = $conn->prepare("UPDATE tb_user SET id_guru = ?, nama_user = ? WHERE username = ? AND id_guru IS NULL");
                    $stmt_update_existing->bind_param("iss", $id, $nama, $nip);
                    if (!$stmt_update_existing->execute()) {
                        throw new Exception("Gagal menghubungkan akun yang sudah ada dengan guru ini: " . $stmt_update_existing->error);
                    }
                    $stmt_update_existing->close();
                } else {
                    // Jika username belum ada, buat akun baru
                    $password = "123456"; // default password
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $stmtInsertUser = $conn->prepare("INSERT INTO tb_user (username, password, nama_user, level, id_guru, id_kelas) VALUES (?, ?, ?, ?, ?, NULL)");
                    $stmtInsertUser->bind_param("ssssi", $nip, $hashed_password, $nama, $selected_role, $id);
                    if (!$stmtInsertUser->execute()) {
                        throw new Exception("Gagal membuat akun login guru: " . $stmtInsertUser->error);
                    }
                    $stmtInsertUser->close();
                }
                $stmt_check_username->close();
            }

            // Sinkronkan relasi wali kelas dan role akun yang dipilih.
            $delete_walas = $conn->prepare("DELETE FROM tb_walas WHERE id_guru = ?");
            $delete_walas->bind_param("i", $id);
            $delete_walas->execute();
            $delete_walas->close();

            if ($id_kelas !== null) {
                $check_kelas = $conn->prepare("SELECT id_walas FROM tb_walas WHERE id_kelas = ?");
                $check_kelas->bind_param("i", $id_kelas);
                $check_kelas->execute();
                if ($check_kelas->get_result()->num_rows > 0) {
                    $check_kelas->close();
                    throw new Exception("Kelas tersebut sudah memiliki wali kelas.");
                }
                $check_kelas->close();

                $insert_walas = $conn->prepare("INSERT INTO tb_walas (id_kelas, id_guru) VALUES (?, ?)");
                $insert_walas->bind_param("ii", $id_kelas, $id);
                if (!$insert_walas->execute()) {
                    throw new Exception("Gagal menyimpan data wali kelas.");
                }
                $insert_walas->close();
            }

            if ($selected_role === 'walas' && $id_kelas !== null) {
                $update_user = $conn->prepare("UPDATE tb_user SET level = ?, id_kelas = ? WHERE id_guru = ?");
                $update_user->bind_param("sii", $selected_role, $id_kelas, $id);
            } else {
                $update_user = $conn->prepare("UPDATE tb_user SET level = ?, id_kelas = NULL WHERE id_guru = ?");
                $update_user->bind_param("si", $selected_role, $id);
            }
            if (!$update_user->execute()) {
                throw new Exception("Gagal menyimpan role akun guru: " . $update_user->error);
            }
            $update_user->close();

            $conn->commit();
            header("Location: data_guru.php");
            exit;
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
        }
    } elseif (empty($error)) {
        $error = "Nama guru dan minimal 1 mata pelajaran wajib diisi.";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { overflow-x: hidden; }
        .select2-container--default .select2-selection--multiple {
            min-height: 45px;
            border: 1px solid #ced4da;
        }
        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background-color: #0d6efd;
            border-color: #0d6efd;
            color: white;
        }
        .edit-guru-page { width: 100%; max-width: 960px; margin-left: auto; margin-right: auto; }
        .edit-guru-page .form-control,
        .edit-guru-page .form-select,
        .edit-guru-page .select2-container { width: 100% !important; max-width: 100%; }
        .edit-guru-page .form-control,
        .edit-guru-page .form-select { min-height: 44px; }
        .form-actions { display: flex; gap: .75rem; flex-wrap: wrap; }
        .form-actions .btn { min-height: 44px; }

        @media (max-width: 576px) {
            .edit-guru-page { margin-top: 1rem !important; padding-left: .75rem; padding-right: .75rem; }
            .edit-guru-page h3 { font-size: 1.35rem; }
            .edit-guru-page .btn-back { width: 100%; }
            .edit-guru-page .form-label { line-height: 1.35; }
            .select2-container--default .select2-selection--multiple { min-height: 48px; }
            .select2-container--default .select2-selection--multiple .select2-selection__rendered { padding: 2px 6px; }
            .select2-container--default .select2-selection--multiple .select2-selection__choice { margin-top: 5px; }
            .form-actions { display: grid; grid-template-columns: 1fr; }
            .form-actions .btn { width: 100%; }
        }
    </style>
</head>
<body>
<div class="container-fluid mt-4 edit-guru-page">
    <h3>Edit Guru</h3>
    <a href="data_guru.php" class="btn btn-secondary btn-back mb-3">← Kembali</a>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="mb-3">
            <label class="form-label">Nama Guru <span class="text-danger">*</span></label>
            <input type="text" name="nama_guru" value="<?= htmlspecialchars($guru['nama_guru']) ?>" class="form-control" required>
        </div>
        <div class="mb-3">
            <label class="form-label">NIP / Email</label>
            <input type="text" name="nip" value="<?= htmlspecialchars($guru['nip'] ?? '') ?>" class="form-control">
        </div>
        <div class="mb-3">
            <label for="level" class="form-label">Role akun <span class="text-danger">*</span></label>
            <select name="level" id="level" class="form-select" required>
                <?php foreach ($roles as $role): ?>
                    <option value="<?= htmlspecialchars($role['nama_role'], ENT_QUOTES, 'UTF-8') ?>" <?= $selected_role === $role['nama_role'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($role['label_role'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <small class="text-muted">
                <?= $has_user_account ? 'Role ini akan diterapkan ke akun login guru yang sudah terhubung.' : 'Role ini digunakan jika Anda memilih untuk membuat akun login guru.' ?>
            </small>
        </div>
        <?php if (!$has_user_account): ?>
        <div class="mb-3 form-check">
            <input type="checkbox" class="form-check-input" id="create_user_account" name="create_user_account">
            <label class="form-check-label" for="create_user_account">Buat Akun Login Guru (Username: NIP/Email, Password Default: 123456)</label>
            <small class="text-muted d-block">Pastikan NIP/Email terisi jika ingin membuat akun.</small>
        </div>
        <?php endif; ?>
        <div class="mb-3">
            <label class="form-label">Mata Pelajaran <span class="text-danger">*</span> (Bisa pilih lebih dari satu)</label>
            <select name="Id_mapel[]" class="form-select select2" multiple="multiple" required>
                <?php 
                $mapel_result->data_seek(0);
                while ($row = $mapel_result->fetch_assoc()): ?>
                    <option value="<?= $row['id_mapel'] ?>" <?= in_array($row['id_mapel'], $selected_mapel) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($row['nama_mapel']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
            <small class="text-muted">Pilih satu atau lebih mata pelajaran yang diajar oleh guru ini</small>
        </div>
        <div class="mb-3">
            <label class="form-label">Jumlah Kelas yang Diampu</label>
            <input type="number" name="jumlah_kelas" class="form-control" min="0" value="<?= $jumlah_kelas ?>" required>
            <small class="text-muted">Masukkan jumlah kelas yang diampu guru ini.</small>
        </div>
        <div class="mb-3">
            <label class="form-label">Jadikan Wali Kelas (Opsional)</label>
            <select name="id_kelas" class="form-select">
                <option value="">-- Tidak menjadi wali kelas --</option>
                <?php while ($row = $kelas_result->fetch_assoc()): ?>
                    <option value="<?= $row['id_kelas'] ?>" <?= $guru['id_kelas'] == $row['id_kelas'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($row['nama_kelas']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
            <small class="text-muted">Kosongkan jika guru tidak menjadi wali kelas.</small>
        </div>
        <div class="form-actions">
            <button type="submit" name="submit" class="btn btn-primary">Simpan Perubahan</button>
            <a href="data_guru.php" class="btn btn-outline-secondary">Batal</a>
        </div>
    </form>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function() {
    $('.select2').select2({
        placeholder: "-- Pilih Mata Pelajaran --",
        allowClear: true,
        maximumSelectionLength: 10
    });
});
</script>
</body>
</html>
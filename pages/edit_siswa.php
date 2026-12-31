<?php
include '../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

function getSiswaData($conn, $id_siswa) {
    $sql = "SELECT s.*, k.nama_kelas, 
            (SELECT COUNT(*) FROM tb_kelas_km WHERE id_siswa = s.id_siswa) as is_km
            FROM tb_siswa s
            LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            WHERE s.id_siswa = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return null;
    $stmt->bind_param("i", $id_siswa);
    $stmt->execute();
    $result = $stmt->get_result();
    $siswa = $result->fetch_assoc();
    $stmt->close();
    return $siswa;
}

$id_siswa = $_GET['id'] ?? 0;

// Ambil data siswa
$siswa = getSiswaData($conn, $id_siswa);

if (!$siswa) {
    $_SESSION['flash_message'] = "Data siswa tidak ditemukan.";
    $_SESSION['flash_type'] = "danger";
    header("Location: data_siswa.php");
    exit;
}

$pesan = '';
$pesan_type = 'danger';
$km_account_info = null;

// Proses update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_siswa = $_POST['nama_siswa'];
    $id_kelas = $_POST['id_kelas'];
    $agama = $_POST['agama'] ?? 'islam';
    $is_km = isset($_POST['is_km']) ? 1 : 0;
    
    // Mulai transaction
    $conn->begin_transaction();
    
    try {
        // 1. Update data siswa
        $stmt = $conn->prepare("UPDATE tb_siswa SET nama_siswa = ?, id_kelas = ?, agama = ? WHERE id_siswa = ?");
        $stmt->bind_param("sisi", $nama_siswa, $id_kelas, $agama, $id_siswa);
        $stmt->execute();

        $hapus_km = $conn->prepare("DELETE FROM tb_kelas_km WHERE id_siswa = ?");
        $hapus_km->bind_param("i", $id_siswa);
        $hapus_km->execute();
        $hapus_km->close();
        
        // 2. Handle status KM
        if ($is_km) {
            // Cek jumlah KM di kelas tujuan
            $stmt_count_km = $conn->prepare("SELECT COUNT(DISTINCT km.id_siswa) as total
                FROM tb_kelas_km km
                INNER JOIN tb_siswa s ON s.id_siswa = km.id_siswa AND s.id_kelas = km.id_kelas
                WHERE km.id_kelas = ?");
            $stmt_count_km->bind_param("i", $id_kelas);
            $stmt_count_km->execute();
            $total_km_in_class = $stmt_count_km->get_result()->fetch_assoc()['total'];
            $stmt_count_km->close();
            
            if ($total_km_in_class >= 3) {
                throw new Exception("Kelas ini sudah memiliki 3 Ketua Murid. Batas maksimal tercapai.");
            }
            
            // Tambahkan siswa sebagai KM di kelas baru (INSERT IGNORE aman jika sudah ada)
            $set_km = $conn->prepare("INSERT IGNORE INTO tb_kelas_km (id_kelas, id_siswa) VALUES (?, ?)");
            $set_km->bind_param("ii", $id_kelas, $id_siswa);
            $set_km->execute();
            $set_km->close();

            // 3. Buat/update user untuk KM (password disimpan plain text)
            $username = $siswa['nis']; // Gunakan NIS sebagai username
            $password_plain = "km" . substr($siswa['nis'], -4); // Password: km + 4 digit terakhir NIS
            // --- PERBAIKAN: Hash password agar sesuai dengan verifikasi di login.php ---
            $password_hashed = password_hash($password_plain, PASSWORD_DEFAULT);

            // Cek apakah user sudah ada
            $cek_user = $conn->prepare("SELECT id_user FROM tb_user WHERE id_siswa = ?");
            $cek_user->bind_param("i", $id_siswa);
            $cek_user->execute();

            if ($cek_user->get_result()->num_rows > 0) {
                // Update user yang sudah ada (set level km dan id_kelas)
                $update_user = $conn->prepare("UPDATE tb_user SET 
                    username = ?, 
                    password = ?,
                    nama_user = ?, 
                    level = 'km',
                    id_kelas = ?
                    WHERE id_siswa = ?");
                $update_user->bind_param("sssii", $username, $password_hashed, $nama_siswa, $id_kelas, $id_siswa);
                $update_user->execute();
                $update_user->close();
            } else {
                // Buat user baru (dengan level km dan id_kelas)
                $insert_user = $conn->prepare("INSERT INTO tb_user 
                    (username, password, nama_user, level, id_siswa, id_kelas)
                    VALUES (?, ?, ?, 'km', ?, ?)");
                $insert_user->bind_param("sssii", $username, $password_hashed, $nama_siswa, $id_siswa, $id_kelas);
                $insert_user->execute();
                $insert_user->close();
            }
            
            // Simpan info login untuk ditampilkan
            $km_account_info = [
                'username' => $username,
                'password' => $password_plain // Tampilkan password yg belum di-hash ke admin
            ];
        } else {
            // Update user kembali ke status siswa biasa (level siswa dan null id_kelas)
            $reset_user = $conn->prepare("UPDATE tb_user SET level = 'siswa', id_kelas = NULL WHERE id_siswa = ?");
            $reset_user->bind_param("i", $id_siswa);
            $reset_user->execute();
            $reset_user->close();
        }
        
        $conn->commit();
        $pesan = "Data siswa berhasil diperbarui.";
        $pesan_type = "success";
        
        // Refresh data siswa
        $siswa = getSiswaData($conn, $id_siswa);
        
    } catch (Exception $e) {
        $conn->rollback();
        $pesan = "Gagal memperbarui data: " . $e->getMessage();
        $pesan_type = "danger";
    }
}

// Ambil data kelas untuk dropdown
$kelas = $conn->query("SELECT * FROM tb_kelas ORDER BY nama_kelas ASC");

// Cek apakah siswa ini adalah KM dan ambil username jika ada
$is_km_now = ($siswa && $siswa['is_km'] > 0);
$km_username = null;
if ($is_km_now) {
    $cek_user = $conn->prepare("SELECT username FROM tb_user WHERE id_siswa = ? AND level = 'km'");
    $cek_user->bind_param("i", $id_siswa);
    $cek_user->execute();
    $km_username = $cek_user->get_result()->fetch_assoc()['username'] ?? null;
    $cek_user->close();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Siswa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>        .km-info {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 10px;
            margin-top: 10px;
        }
        .account-info {
            background-color: #e8f4fd;
            border-left: 4px solid #0d6efd;
            padding: 10px;
            margin-top: 15px;
        }
    </style>
</head>
<body>
<div class="container-fluid mt-4">
    <h2 class="mb-4">Edit Data Siswa</h2>
    
    <?php if (!empty($pesan)): ?>
        <div class="alert alert-<?= htmlspecialchars($pesan_type) ?>">
            <?= htmlspecialchars($pesan) ?>
        </div>
    <?php endif; ?>
    
    <?php if ($km_account_info): ?>
        <div class="alert alert-info account-info">
            <h5>Informasi Akun KM Baru</h5>
            <p><strong>Username:</strong> <?= htmlspecialchars($km_account_info['username']) ?></p>
            <p><strong>Password:</strong> <?= htmlspecialchars($km_account_info['password']) ?></p>
            <p class="text-muted">Harap catat dan berikan informasi ini kepada siswa.</p>
        </div>
    <?php endif; ?>
    
    <div class="card">
        <div class="card-body">
            <form method="POST">
                <div class="mb-3">
                    <label for="nama_siswa" class="form-label">Nama Siswa</label>
                    <input type="text" class="form-control" id="nama_siswa" name="nama_siswa" 
                           value="<?= htmlspecialchars($siswa['nama_siswa'] ?? '') ?>" required>
                </div>
                
                <div class="mb-3">
                    <label for="nis" class="form-label">NIS</label>
                    <input type="text" class="form-control" id="nis" name="nis" 
                           value="<?= htmlspecialchars($siswa['nis'] ?? '') ?>" readonly>
                </div>
                
                <div class="mb-3">
                    <label for="id_kelas" class="form-label">Kelas</label>
                    <select class="form-select" id="id_kelas" name="id_kelas" required>
                        <option value="">-- Pilih Kelas --</option>
                        <?php while ($k = $kelas->fetch_assoc()): ?>
                            <option value="<?= $k['id_kelas'] ?>" 
                                <?= (($siswa['id_kelas'] ?? null) == $k['id_kelas']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['nama_kelas']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label for="agama" class="form-label">Agama</label>
                    <select class="form-select" id="agama" name="agama" required>
                        <option value="islam" <?= (($siswa['agama'] ?? 'islam') == 'islam') ? 'selected' : '' ?>>Islam</option>
                        <option value="kristen" <?= (($siswa['agama'] ?? '') == 'kristen') ? 'selected' : '' ?>>Kristen</option>
                        <option value="katolik" <?= (($siswa['agama'] ?? '') == 'katolik') ? 'selected' : '' ?>>Katolik</option>
                        <option value="hindu" <?= (($siswa['agama'] ?? '') == 'hindu') ? 'selected' : '' ?>>Hindu</option>
                        <option value="budha" <?= (($siswa['agama'] ?? '') == 'budha') ? 'selected' : '' ?>>Budha</option>
                    </select>
                </div>
                
                <div class="mb-3">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="is_km" name="is_km" value="1" 
                               <?= $is_km_now ? 'checked' : '' ?> 
                               <?= empty($siswa['id_kelas']) ? 'disabled' : '' ?>>
                        <label class="form-check-label" for="is_km">
                            Jadikan sebagai Ketua Murid (KM)
                        </label>
                    </div>
                    
                    <?php if ($is_km_now && $km_username): ?>
                        <div class="km-info mt-2">
                            <strong>Info Login KM:</strong><br>
                            Username: <?= htmlspecialchars($km_username) ?><br>
                            <small class="text-muted">Password tidak ditampilkan demi keamanan.</small>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="d-flex justify-content-between mt-4">
                    <a href="data_siswa.php" class="btn btn-secondary">Kembali</a>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Disable checkbox KM jika kelas belum dipilih
    document.getElementById('id_kelas').addEventListener('change', function() {
        const kmCheckbox = document.getElementById('is_km');
        kmCheckbox.disabled = this.value === '';
        if (this.value === '') {
            kmCheckbox.checked = false;
        }
    });
</script>
</body>
</html>
<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../../login.php');
    exit;
}
include '../../config/koneksi.php';

$message = '';
$error = '';

// Ambil semua role dari tabel tb_role (dinamis) untuk validasi
$roles_result = $conn->query("SELECT * FROM tb_role ORDER BY id_role ASC");
$available_roles = [];
$role_labels = [];
while ($r = $roles_result->fetch_assoc()) {
    $available_roles[] = $r['nama_role'];
    $role_labels[$r['nama_role']] = $r['label_role'];
}
// Reset pointer untuk penggunaan di frontend
$roles_result->data_seek(0);

if ($_POST) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    if (empty($password)) $password = '123456'; // Default password
    $nama_user = trim($_POST['nama_user']);
    $level = $_POST['level'] ?? ''; // Single role system
    $id_guru = !empty($_POST['id_guru']) ? (int)$_POST['id_guru'] : NULL;
    $id_kelas = !empty($_POST['id_kelas']) ? (int)$_POST['id_kelas'] : NULL;
    $nis = trim($_POST['nis'] ?? '');

    // Validation
    if (empty($username) || empty($nama_user) || empty($level)) {
        $error = 'Username, Nama, Level wajib diisi!';
    } else {
        // Validasi level yang dipilih
        if (!in_array($level, $available_roles)) {
            $error = 'Level user tidak valid! Pilih role yang tersedia.';
        } elseif (strlen($password) < 6) {
            $error = 'Password minimal 6 karakter!';
        } else {
            // Check duplicate
            $check_sql = "SELECT id_user FROM tb_user WHERE username = '" . $conn->real_escape_string($username) . "'";
            $check_result = $conn->query($check_sql);
            if ($check_result && $check_result->num_rows > 0) {
                $error = 'Username sudah digunakan!';
            } else {
                $hashed_pass = password_hash($password, PASSWORD_DEFAULT);
                $id_kelas_sql = $id_kelas !== NULL ? (int)$id_kelas : 'NULL';
                $nis_sql = $nis ? "'" . $conn->real_escape_string($nis) . "'" : 'NULL';
                 
                 // Lupakan semua logika rumit - buat yang PALING SEDERHANA
                  $id_guru_sql = 'NULL';
                  
                  // KHUSUS UNTUK LEVEL GURU: SELALU BUAT DATA GURU BARU DENGAN CARA TERAMAN
                  if ($level === 'guru') {
                      $guru_id_column = $conn->query("SHOW COLUMNS FROM guru LIKE 'id_guru'");
                      if (!$guru_id_column || !($guru_id_definition = $guru_id_column->fetch_assoc())) {
                          $error = "Gagal memeriksa kolom ID guru: " . $conn->error;
                      } else {
                          $manual_guru_id = stripos($guru_id_definition['Extra'], 'auto_increment') === false;
                          $guru_id_lock_acquired = false;

                          if ($manual_guru_id) {
                              $lock_result = $conn->query("SELECT GET_LOCK('epoin2025_guru_id_insert', 10) AS acquired");
                              $lock_row = $lock_result ? $lock_result->fetch_assoc() : null;
                              if (!$lock_row || (int)$lock_row['acquired'] !== 1) {
                                  $error = "Gagal mengunci pembuatan ID guru. Silakan coba lagi.";
                              } else {
                                  $guru_id_lock_acquired = true;
                              }
                          }

                          if (empty($error)) {
                              if ($manual_guru_id) {
                                  $next_id_result = $conn->query("SELECT COALESCE(MAX(id_guru), 0) + 1 AS next_id FROM guru");
                                  $next_id_row = $next_id_result ? $next_id_result->fetch_assoc() : null;
                                  if (!$next_id_row) {
                                      $error = "Gagal menentukan ID guru berikutnya: " . $conn->error;
                                  } else {
                                      $id_guru_baru = (int)$next_id_row['next_id'];
                                      $stmt_guru = $conn->prepare("INSERT INTO guru (id_guru, nama_guru, nip) VALUES (?, ?, ?)");
                                  }
                              } else {
                                  $stmt_guru = $conn->prepare("INSERT INTO guru (nama_guru, nip) VALUES (?, ?)");
                              }

                              if (empty($error) && !$stmt_guru) {
                                  $error = "Gagal menyiapkan data guru: " . $conn->error;
                              } elseif (empty($error)) {
                                  if ($manual_guru_id) {
                                      $stmt_guru->bind_param("iss", $id_guru_baru, $nama_user, $username);
                                  } else {
                                      $stmt_guru->bind_param("ss", $nama_user, $username);
                                  }
                                  if ($stmt_guru->execute()) {
                                      $id_guru_baru = $manual_guru_id ? $id_guru_baru : $stmt_guru->insert_id;
                                      if ($id_guru_baru > 0) {
                                          $id_guru_sql = (int)$id_guru_baru;
                                      } else {
                                          $error = "Gagal membuat data guru: database tidak menghasilkan ID guru yang valid.";
                                      }
                                  } else {
                                      $error = "Gagal membuat data guru: " . $stmt_guru->error;
                                  }
                                  $stmt_guru->close();
                              }
                          }

                          if ($guru_id_lock_acquired) {
                              $release_result = $conn->query("SELECT RELEASE_LOCK('epoin2025_guru_id_insert') AS released");
                              $release_row = $release_result ? $release_result->fetch_assoc() : null;
                              if ((!$release_row || (int)$release_row['released'] !== 1) && empty($error)) {
                                  $error = "Gagal melepaskan kunci pembuatan ID guru: " . $conn->error;
                              }
                          }
                      }
                  }
                  // KHUSUS UNTUK LEVEL WALAS: gunakan id_guru yang sudah ada
                  else if ($level === 'walas' && !empty($id_guru)) {
                      $id_guru_sql = (int)$id_guru;
                  }
                  // SEMUA LEVEL LAIN: id_guru NULL
                
                // Jika tidak ada error, lanjutkan membuat user
                if (empty($error)) {
                    // Simpan level sebagai string (single role)
$insert_sql = "INSERT INTO tb_user (username, password, nama_user, level, id_guru, id_kelas, created_at) VALUES (
                '" . $conn->real_escape_string($username) . "',
                '" . $conn->real_escape_string($hashed_pass) . "',
                '" . $conn->real_escape_string($nama_user) . "',
                '" . $conn->real_escape_string($level) . "',
                $id_guru_sql,
                $id_kelas_sql,
                NOW()
            )";
            if ($conn->query($insert_sql)) {
                $message = 'User berhasil dibuat! ID: ' . $conn->insert_id . '<br>Password default: <strong>123456</strong> (hashed)';
                if ($level === 'guru') {
                    $message .= '<br>Data guru juga telah otomatis ditambahkan ke tabel Data Guru!';
                }
            } else {
                $error = 'Error Database: ' . $conn->error . '<br>Level yang dicoba: ' . htmlspecialchars($level);
            }
            } // End if (empty($error))
            } // End else (username tidak duplicate)
        } // End if (check duplicate query)
    } // End elseif (password length)
} // End if($_POST)

// Options
$guru_list = $conn->query("SELECT id_guru, nama_guru FROM guru ORDER BY nama_guru");
$kelas_list = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas");
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Tambah User - Dashboard Admin</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
    body { background-color: #f0f2f5; }
</style>
</head>
<body>
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Tambah User Baru</h2>
        <div class="d-flex gap-2">
            <a href="index.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Kembali ke Manajemen User
            </a>
            <a href="../admin.php" class="btn btn-secondary">Kembali ke Dashboard</a>
        </div>
    </div>
    <div class="row justify-content-center">
        <div class="col-lg-8 col-xl-6">
            <div class="card shadow-sm mb-5">
                <div class="card-header bg-primary text-white py-3">
                    <h5 class="mb-0">
                        <i class="bi bi-person-plus me-2"></i>Form Tambah User Baru
                    </h5>
                </div>
                    <div class="card-body p-4">
                        <?php if ($message): ?>
                            <div class="alert alert-success alert-dismissible fade show">
                                <?= $message ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show">
                                <i class="bi bi-exclamation-triangle"></i> <?= $error ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        <form method="POST">
                            <div class="mb-4">
                                <label class="form-label fw-bold">Username <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-lg" name="username" required maxlength="100">
                            </div>
                            <div class="row g-4 mb-4">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Password <span class="text-info">(kosong = 123456 auto-hash)</span></label>
                                    <input type="password" class="form-control form-control-lg" name="password" minlength="6">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Nama Lengkap <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control form-control-lg" name="nama_user" required>
                                </div>
                            </div>
                            <div class="row g-4 mb-4">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Level <span class="text-danger">*</span></label>
                                    <select class="form-select form-select-lg" name="level" required onchange="toggleSections(this.value)">
                                        <option value="">Pilih satu role</option>
                                        <?php $roles_result->data_seek(0); while ($r = $roles_result->fetch_assoc()): 
                                            // Tambahkan icon sesuai role
                                            $icon = '👤'; // default icon
                                            if ($r['nama_role'] === 'admin') $icon = '🔐';
                                            elseif ($r['nama_role'] === 'guru') $icon = '👨‍🏫';
                                            elseif ($r['nama_role'] === 'walas') $icon = '👩‍🏫';
                                            elseif ($r['nama_role'] === 'piket') $icon = '📅';
                                            elseif ($r['nama_role'] === 'km') $icon = '⭐';
                                            elseif ($r['nama_role'] === 'siswa') $icon = '👨‍🎓';
                                        ?>
                                        <option value="<?= htmlspecialchars($r['nama_role']) ?>"><?= $icon . ' ' . htmlspecialchars($r['label_role']) ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">NIS Siswa</label>
                                    <input type="text" class="form-control form-control-lg" name="nis" maxlength="20">
                                </div>
                            </div>
                            <div class="row g-4 mb-4" id="walasSection" style="display:none;">
                                <div class="col-12">
                                    <label class="form-label">Guru (Walas)</label>
                                    <select class="form-select form-control-lg" name="id_guru">
                                        <option value="">-- Tidak perlu pilih guru jika hanya sebagai guru biasa --</option>
                                        <?php while ($g = $guru_list->fetch_assoc()): ?>
                                            <option value="<?= $g['id_guru'] ?>"><?= htmlspecialchars($g['nama_guru']) ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                    <small class="text-muted">Hanya diisi jika user menjadi wali kelas (walas), untuk guru biasa tidak perlu diisi</small>
                                </div>
                            </div>
                            <div class="row g-4 mb-4" id="kelasSection" style="display:none;">
                                <div class="col-12">
                                    <label class="form-label">Kelas Siswa</label>
                                    <select class="form-select form-control-lg" name="id_kelas">
                                        <option value="">Pilih Kelas</option>
                                        <?php $kelas_list->data_seek(0); while ($k = $kelas_list->fetch_assoc()): ?>
                                            <option value="<?= $k['id_kelas'] ?>"><?= htmlspecialchars($k['nama_kelas']) ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="d-grid">
                                <button type="submit" class="btn btn-success btn-lg py-3 fs-5">
                                    <i class="bi bi-check-lg me-2"></i> Buat User
                                </button>
                            </div>
                        </form>
                    </div>
                    <div class="card-footer text-center py-3 bg-light">
                        <small class="text-muted">Password default: <strong>123456</strong> (otomatis hashed)</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle section berdasarkan level yang dipilih
        function toggleSections(level) {
            const walasSection = document.getElementById('walasSection');
            const kelasSection = document.getElementById('kelasSection');
            
            // Reset semua section
            walasSection.style.display = 'none';
            kelasSection.style.display = 'none';
            
            // Tampilkan section sesuai level
            if (level === 'walas') {
                walasSection.style.display = 'block';
                kelasSection.style.display = 'block';
            } else if (level === 'siswa' || level === 'km') {
                kelasSection.style.display = 'block';
            }
            // Untuk level 'guru', 'admin', 'piket' - tidak perlu menampilkan section apa pun
        }
        
        // Jalankan sekali saat halaman load untuk menyesuaikan section
        document.addEventListener('DOMContentLoaded', function() {
            const levelSelect = document.querySelector('select[name="level"]');
            if (levelSelect.value) {
                toggleSections(levelSelect.value);
            }
        });

        function toggleSections(level) {
            // Tampilkan section guru hanya jika level adalah walas
            document.getElementById('walasSection').style.display = (level === 'walas') ? 'block' : 'none';
            // Tampilkan section kelas jika level adalah siswa
            document.getElementById('kelasSection').style.display = level === 'siswa' ? 'block' : 'none';
        }
    </script>
</div> <!-- /container -->
</body>
</html>
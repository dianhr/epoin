<?php
/**
 * Setting User — Pusat Pengelolaan Akun Terpadu (1 Halaman)
 * Segmen Filter:
 *   1. Guru & Bidang (Default) — Data Guru + Wali Kelas + Kajur + Role Bidang (Dropdown Multi-Role) + Password + Bulk Action
 *   2. Staf / TU / Admin       — Akun Non-Guru (Admin, TU, Tendik, Perpus, OSIS, dll.) + Multi-Role + Password
 *   3. Siswa & KM              — Akun Siswa, Toggle Cepat Siswa <-> KM, & Reset Password
 */
session_start();
date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header('Location: ../../login.php');
    exit;
}

require_once __DIR__ . '/../../config/koneksi.php';

// Pastikan tabel multi-role tersedia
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

if (empty($_SESSION['csrf_setting_user'])) {
    $_SESSION['csrf_setting_user'] = bin2hex(random_bytes(16));
}
$csrf_token = $_SESSION['csrf_setting_user'];

function su_h($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

// Ambil semua role dinamis dari tb_role
$available_roles = [];
$role_labels = [];
if ($rr = @$conn->query("SELECT nama_role, label_role FROM tb_role ORDER BY id_role ASC")) {
    while ($r = $rr->fetch_assoc()) {
        $rn = strtolower(trim((string)$r['nama_role']));
        if ($rn === '') continue;
        $available_roles[] = $rn;
        $role_labels[$rn] = $r['label_role'] ?: ucfirst(str_replace('_', ' ', $rn));
    }
}
if (empty($available_roles)) {
    $available_roles = ['admin', 'guru', 'walas', 'kurikulum', 'kesiswaan', 'sarpras', 'hubin', 'sdm', 'tu', 'bk', 'piket', 'kajur', 'media', 'operator_arkas', 'bendahara', 'perpus', 'siswa', 'km'];
    foreach ($available_roles as $ar) {
        $role_labels[$ar] = ucwords(str_replace('_', ' ', $ar));
    }
}

// Daftar Role Bidang (untuk dropdown tambah bidang di Guru & Staf — mengecualikan guru/walas/kajur/siswa/km yang sudah punya kolom sendiri)
$non_bidang_roles = ['guru', 'walas', 'kajur', 'siswa', 'km'];
$bidang_roles = array_values(array_filter($available_roles, fn($r) => !in_array($r, $non_bidang_roles, true)));

// Resolve segmen aktif (kompatibel juga dengan parameter ?tab= lama)
$seg = strtolower(trim((string)($_GET['seg'] ?? '')));
$filter_guru = strtolower(trim((string)($_GET['filter_guru'] ?? 'semua')));
if ($seg === '' && isset($_GET['tab'])) {
    $oldTab = strtolower(trim((string)$_GET['tab']));
    if ($oldTab === 'walas') {
        $seg = 'guru';
        $filter_guru = 'walas';
    } elseif ($oldTab === 'users') {
        $seg = 'staf';
    } else {
        $seg = 'guru';
    }
}
if (!in_array($seg, ['guru', 'staf', 'siswa'], true)) {
    $seg = 'guru';
}
if (!in_array($filter_guru, ['semua', 'walas', 'bidang', 'non_walas', 'no_akun'], true)) {
    $filter_guru = 'semua';
}

$message = '';
$message_type = 'info';
$reset_info_copy = '';

if (!empty($_SESSION['su_flash_msg'])) {
    $message = (string)$_SESSION['su_flash_msg'];
    $message_type = (string)($_SESSION['su_flash_type'] ?? 'info');
    $reset_info_copy = (string)($_SESSION['su_flash_copy'] ?? '');
    unset($_SESSION['su_flash_msg'], $_SESSION['su_flash_type'], $_SESSION['su_flash_copy']);
} elseif (!empty($_GET['message'])) {
    $message = su_h($_GET['message']);
}

// Helper: pastikan guru memiliki akun tb_user (jika belum, buatkan otomatis dengan password 123456)
function su_ensure_guru_user(mysqli $conn, int $id_guru): ?array
{
    if ($stU = $conn->prepare("SELECT id_user, username, nama_user, level FROM tb_user WHERE id_guru = ? LIMIT 1")) {
        $stU->bind_param('i', $id_guru);
        $stU->execute();
        $uRow = $stU->get_result()->fetch_assoc();
        $stU->close();
        if ($uRow) {
            return $uRow;
        }
    }
    $gRow = null;
    if ($stG = $conn->prepare("SELECT id_guru, nama_guru, nip FROM guru WHERE id_guru = ? LIMIT 1")) {
        $stG->bind_param('i', $id_guru);
        $stG->execute();
        $gRow = $stG->get_result()->fetch_assoc();
        $stG->close();
    }
    if (!$gRow) return null;

    $uname = !empty(trim((string)$gRow['nip'])) ? trim((string)$gRow['nip']) : ('guru' . $id_guru);
    // Hindari duplikat username
    if ($stC = $conn->prepare("SELECT 1 FROM tb_user WHERE username = ? LIMIT 1")) {
        $stC->bind_param('s', $uname);
        $stC->execute();
        if ($stC->get_result()->num_rows > 0) {
            $uname = 'guru' . $id_guru . '_' . random_int(10, 99);
        }
        $stC->close();
    }
    $hashed = password_hash('123456', PASSWORD_DEFAULT);
    $namaG = (string)$gRow['nama_guru'];
    if ($stIns = $conn->prepare("INSERT INTO tb_user (username, password, nama_user, level, id_guru) VALUES (?, ?, ?, 'guru', ?)")) {
        $stIns->bind_param('sssi', $uname, $hashed, $namaG, $id_guru);
        if ($stIns->execute()) {
            $newId = (int)$conn->insert_id;
            $stIns->close();
            @$conn->query("INSERT IGNORE INTO tb_user_roles (id_user, nama_role) VALUES ({$newId}, 'guru')");
            return ['id_user' => $newId, 'username' => $uname, 'nama_user' => $namaG, 'level' => 'guru', '_created' => true];
        }
        $stIns->close();
    }
    return null;
}

// =========================================================================
// HANDLER POST — SEMUA AKSI TERPADU
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    $aksi       = (string)($_POST['aksi'] ?? '');
    $returnSeg  = in_array($_POST['return_seg'] ?? '', ['guru', 'staf', 'siswa'], true) ? (string)$_POST['return_seg'] : $seg;
    $returnQs   = trim((string)($_POST['return_qs'] ?? ''));
    $redirectUrl = 'index.php?' . ($returnQs !== '' ? $returnQs : ('seg=' . urlencode($returnSeg)));

    if (!hash_equals($csrf_token, $postedCsrf)) {
        $_SESSION['su_flash_msg']  = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
        $_SESSION['su_flash_type'] = 'danger';
        header('Location: ' . $redirectUrl);
        exit;
    }

    // 1. TAMBAH ROLE BIDANG (LANGSUNG DARI DROPDOWN DI TABEL GURU / STAF)
    if ($aksi === 'add_role_bidang') {
        $roleAdd = strtolower(trim((string)($_POST['role_bidang'] ?? '')));
        $uid     = (int)($_POST['id_user'] ?? 0);
        $gid     = (int)($_POST['id_guru'] ?? 0);

        if ($roleAdd === '' || !in_array($roleAdd, $available_roles, true) || $roleAdd === 'siswa') {
            $_SESSION['su_flash_msg']  = 'Role bidang tidak valid.';
            $_SESSION['su_flash_type'] = 'danger';
        } else {
            $createdNote = '';
            if ($uid <= 0 && $gid > 0) {
                $uAuto = su_ensure_guru_user($conn, $gid);
                if ($uAuto) {
                    $uid = (int)$uAuto['id_user'];
                    if (!empty($uAuto['_created'])) {
                        $createdNote = ' (akun baru dibuat: <code>' . su_h($uAuto['username']) . '</code> / <code>123456</code>)';
                    }
                }
            }
            if ($uid <= 0) {
                $_SESSION['su_flash_msg']  = 'Akun user tidak ditemukan.';
                $_SESSION['su_flash_type'] = 'danger';
            } else {
                // Pastikan role utama saat ini juga tercatat di tb_user_roles agar multi-role tetap utuh
                if ($stCur = $conn->prepare("SELECT level, nama_user FROM tb_user WHERE id_user = ? LIMIT 1")) {
                    $stCur->bind_param('i', $uid);
                    $stCur->execute();
                    $curU = $stCur->get_result()->fetch_assoc();
                    $stCur->close();
                    if ($curU) {
                        $curLvl = strtolower(trim((string)($curU['level'] ?? '')));
                        if ($curLvl !== '') {
                            $stP = $conn->prepare("INSERT IGNORE INTO tb_user_roles (id_user, nama_role) VALUES (?, ?)");
                            $stP->bind_param('is', $uid, $curLvl);
                            $stP->execute();
                            $stP->close();
                        }
                        $stAdd = $conn->prepare("INSERT IGNORE INTO tb_user_roles (id_user, nama_role) VALUES (?, ?)");
                        $stAdd->bind_param('is', $uid, $roleAdd);
                        $stAdd->execute();
                        $stAdd->close();

                        $lbl = $role_labels[$roleAdd] ?? ucfirst($roleAdd);
                        $_SESSION['su_flash_msg']  = 'Role bidang <strong>' . su_h($lbl) . '</strong> berhasil ditambahkan ke <strong>' . su_h($curU['nama_user']) . '</strong>' . $createdNote . '.';
                        $_SESSION['su_flash_type'] = 'success';
                    }
                }
            }
        }
    }

    // 2. HAPUS 1 ROLE BIDANG (KLIK TOMBOL x DI BADGE ROLE BIDANG)
    elseif ($aksi === 'remove_role_bidang') {
        $roleRem = strtolower(trim((string)($_POST['role_bidang'] ?? '')));
        $uid     = (int)($_POST['id_user'] ?? 0);
        if ($uid > 0 && $roleRem !== '') {
            $stDel = $conn->prepare("DELETE FROM tb_user_roles WHERE id_user = ? AND LOWER(nama_role) = ?");
            $stDel->bind_param('is', $uid, $roleRem);
            $stDel->execute();
            $stDel->close();

            // Jika role yang dihapus kebetulan adalah level utama, pindahkan level utama ke role lain yang tersisa (atau 'guru' jika punya id_guru)
            if ($stU = $conn->prepare("SELECT level, id_guru FROM tb_user WHERE id_user = ? LIMIT 1")) {
                $stU->bind_param('i', $uid);
                $stU->execute();
                $uRow = $stU->get_result()->fetch_assoc();
                $stU->close();
                if ($uRow && strtolower(trim((string)$uRow['level'])) === $roleRem) {
                    $fallbackRole = !empty($uRow['id_guru']) ? 'guru' : 'tu';
                    if ($rNext = @$conn->query("SELECT nama_role FROM tb_user_roles WHERE id_user = {$uid} ORDER BY id ASC LIMIT 1")) {
                        if ($rn = $rNext->fetch_assoc()) {
                            $fallbackRole = strtolower(trim((string)$rn['nama_role']));
                        }
                    }
                    $stUp = $conn->prepare("UPDATE tb_user SET level = ? WHERE id_user = ?");
                    $stUp->bind_param('si', $fallbackRole, $uid);
                    $stUp->execute();
                    $stUp->close();
                }
            }
            $lbl = $role_labels[$roleRem] ?? ucfirst($roleRem);
            $_SESSION['su_flash_msg']  = 'Role bidang <strong>' . su_h($lbl) . '</strong> berhasil dilepas.';
            $_SESSION['su_flash_type'] = 'success';
        }
    }

    // 3. TAMBAH USER STAF / NON-GURU BARU
    elseif ($aksi === 'create_user') {
        $username  = trim((string)($_POST['username'] ?? ''));
        $nama_user = trim((string)($_POST['nama_user'] ?? ''));
        $password  = trim((string)($_POST['password'] ?? ''));
        if ($password === '') $password = '123456';
        $raw_roles = isset($_POST['roles']) && is_array($_POST['roles']) ? $_POST['roles'] : [];
        $clean_roles = [];
        foreach ($raw_roles as $rr) {
            $rn = strtolower(trim((string)$rr));
            if ($rn !== '' && $rn !== 'siswa' && in_array($rn, $available_roles, true) && !in_array($rn, $clean_roles, true)) {
                $clean_roles[] = $rn;
            }
        }
        if ($username === '' || $nama_user === '' || empty($clean_roles)) {
            $_SESSION['su_flash_msg']  = 'Username, Nama User, dan minimal 1 role wajib diisi.';
            $_SESSION['su_flash_type'] = 'danger';
        } else {
            $primary_role = $clean_roles[0];
            $cek = $conn->prepare("SELECT id_user FROM tb_user WHERE username = ? LIMIT 1");
            $cek->bind_param('s', $username);
            $cek->execute();
            $exists = $cek->get_result()->num_rows > 0;
            $cek->close();
            if ($exists) {
                $_SESSION['su_flash_msg']  = 'Username "' . su_h($username) . '" sudah digunakan.';
                $_SESSION['su_flash_type'] = 'danger';
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $conn->begin_transaction();
                try {
                    $st = $conn->prepare("INSERT INTO tb_user (username, password, nama_user, level) VALUES (?, ?, ?, ?)");
                    $st->bind_param('ssss', $username, $hashed, $nama_user, $primary_role);
                    if (!$st->execute()) throw new Exception($st->error);
                    $newUid = (int)$conn->insert_id;
                    $st->close();

                    $stR = $conn->prepare("INSERT IGNORE INTO tb_user_roles (id_user, nama_role) VALUES (?, ?)");
                    foreach ($clean_roles as $rName) {
                        $stR->bind_param('is', $newUid, $rName);
                        $stR->execute();
                    }
                    $stR->close();
                    $conn->commit();

                    $_SESSION['su_flash_msg']  = 'User <strong>' . su_h($nama_user) . '</strong> berhasil dibuat! Username: <code>' . su_h($username) . '</code> | Password: <code>' . su_h($password) . '</code>';
                    $_SESSION['su_flash_type'] = 'success';
                    $_SESSION['su_flash_copy'] = "Akun E-Poin\nNama: {$nama_user}\nUsername: {$username}\nPassword: {$password}";
                } catch (Throwable $e) {
                    $conn->rollback();
                    $_SESSION['su_flash_msg']  = 'Gagal membuat user: ' . su_h($e->getMessage());
                    $_SESSION['su_flash_type'] = 'danger';
                }
            }
        }
    }

    // 4. EDIT USER + MULTI-ROLE (STAF)
    elseif ($aksi === 'edit_user') {
        $id_user      = (int)($_POST['id_user'] ?? 0);
        $username     = trim((string)($_POST['username'] ?? ''));
        $nama_user    = trim((string)($_POST['nama_user'] ?? ''));
        $new_password = (string)($_POST['password'] ?? '');
        $raw_roles    = isset($_POST['roles']) && is_array($_POST['roles']) ? $_POST['roles'] : [];
        $primary_role = strtolower(trim((string)($_POST['primary_role'] ?? '')));

        $clean_roles = [];
        foreach ($raw_roles as $rr) {
            $rn = strtolower(trim((string)$rr));
            if ($rn === 'siswa') continue;
            if ($rn !== '' && in_array($rn, $available_roles, true) && !in_array($rn, $clean_roles, true)) {
                $clean_roles[] = $rn;
            }
        }
        if ($id_user <= 0 || $username === '' || $nama_user === '' || empty($clean_roles)) {
            $_SESSION['su_flash_msg']  = 'Username, Nama User, dan minimal 1 role wajib diisi.';
            $_SESSION['su_flash_type'] = 'danger';
        } else {
            if ($primary_role === '' || !in_array($primary_role, $clean_roles, true)) {
                $primary_role = $clean_roles[0];
            }
            $cekU = $conn->prepare("SELECT id_user FROM tb_user WHERE username = ? AND id_user != ? LIMIT 1");
            $cekU->bind_param('si', $username, $id_user);
            $cekU->execute();
            $dup = $cekU->get_result()->num_rows > 0;
            $cekU->close();
            if ($dup) {
                $_SESSION['su_flash_msg']  = 'Username "' . su_h($username) . '" sudah digunakan user lain.';
                $_SESSION['su_flash_type'] = 'danger';
            } else {
                $conn->begin_transaction();
                try {
                    if (trim($new_password) !== '') {
                        $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                        $stUpd = $conn->prepare("UPDATE tb_user SET username = ?, nama_user = ?, level = ?, password = ? WHERE id_user = ?");
                        $stUpd->bind_param('ssssi', $username, $nama_user, $primary_role, $hashed, $id_user);
                    } else {
                        $stUpd = $conn->prepare("UPDATE tb_user SET username = ?, nama_user = ?, level = ? WHERE id_user = ?");
                        $stUpd->bind_param('sssi', $username, $nama_user, $primary_role, $id_user);
                    }
                    if (!$stUpd->execute()) throw new Exception($stUpd->error);
                    $stUpd->close();

                    $stDel = $conn->prepare("DELETE FROM tb_user_roles WHERE id_user = ?");
                    $stDel->bind_param('i', $id_user);
                    $stDel->execute();
                    $stDel->close();

                    $stIns = $conn->prepare("INSERT INTO tb_user_roles (id_user, nama_role) VALUES (?, ?)");
                    foreach ($clean_roles as $rName) {
                        $stIns->bind_param('is', $id_user, $rName);
                        $stIns->execute();
                    }
                    $stIns->close();
                    $conn->commit();

                    $_SESSION['su_flash_msg']  = 'User <strong>' . su_h($nama_user) . '</strong> berhasil diperbarui (' . count($clean_roles) . ' role aktif).';
                    $_SESSION['su_flash_type'] = 'success';
                } catch (Throwable $e) {
                    $conn->rollback();
                    $_SESSION['su_flash_msg']  = 'Gagal memperbarui user: ' . su_h($e->getMessage());
                    $_SESSION['su_flash_type'] = 'danger';
                }
            }
        }
    }

    // 5. RESET PASSWORD USER (STAF / SISWA)
    elseif ($aksi === 'reset_password_user') {
        $id_user = (int)($_POST['id_user_reset'] ?? 0);
        $newPass = trim((string)($_POST['new_password'] ?? ''));
        if ($newPass === '') $newPass = '123456';
        if ($id_user <= 0 || strlen($newPass) < 4) {
            $_SESSION['su_flash_msg']  = 'ID user tidak valid atau password minimal 4 karakter.';
            $_SESSION['su_flash_type'] = 'danger';
        } else {
            $stU = $conn->prepare("SELECT username, nama_user FROM tb_user WHERE id_user = ? LIMIT 1");
            $stU->bind_param('i', $id_user);
            $stU->execute();
            $uRow = $stU->get_result()->fetch_assoc();
            $stU->close();
            if ($uRow) {
                $hashed = password_hash($newPass, PASSWORD_DEFAULT);
                $stUp = $conn->prepare("UPDATE tb_user SET password = ? WHERE id_user = ?");
                $stUp->bind_param('si', $hashed, $id_user);
                if ($stUp->execute()) {
                    $_SESSION['su_flash_msg']  = 'Password untuk <strong>' . su_h($uRow['nama_user']) . '</strong> berhasil direset! Username: <code>' . su_h($uRow['username']) . '</code> | Password Baru: <code>' . su_h($newPass) . '</code>';
                    $_SESSION['su_flash_type'] = 'success';
                    $_SESSION['su_flash_copy'] = "Akun E-Poin\nNama: {$uRow['nama_user']}\nUsername: {$uRow['username']}\nPassword: {$newPass}";
                }
                $stUp->close();
            }
        }
    }

    // 6. RESET / BUAT PASSWORD GURU
    elseif ($aksi === 'reset_password_guru') {
        $targetId = (int)($_POST['id_guru_reset'] ?? 0);
        $newPass  = trim((string)($_POST['new_password'] ?? ''));
        if ($newPass === '') $newPass = '123456';
        if ($targetId <= 0 || strlen($newPass) < 4) {
            $_SESSION['su_flash_msg']  = 'ID guru tidak valid atau password minimal 4 karakter.';
            $_SESSION['su_flash_type'] = 'danger';
        } else {
            $uRow = su_ensure_guru_user($conn, $targetId);
            if ($uRow) {
                $uid = (int)$uRow['id_user'];
                $hashed = password_hash($newPass, PASSWORD_DEFAULT);
                $stUp = $conn->prepare("UPDATE tb_user SET password = ? WHERE id_user = ?");
                $stUp->bind_param('si', $hashed, $uid);
                $stUp->execute();
                $stUp->close();

                $_SESSION['su_flash_msg']  = 'Password untuk <strong>' . su_h($uRow['nama_user']) . '</strong> berhasil diatur! Username: <code>' . su_h($uRow['username']) . '</code> | Password Baru: <code>' . su_h($newPass) . '</code>';
                $_SESSION['su_flash_type'] = 'success';
                $_SESSION['su_flash_copy'] = "Akun E-Poin Guru\nNama: {$uRow['nama_user']}\nUsername: {$uRow['username']}\nPassword: {$newPass}";
            } else {
                $_SESSION['su_flash_msg']  = 'Data guru tidak ditemukan.';
                $_SESSION['su_flash_type'] = 'danger';
            }
        }
    }

    // 7. HAPUS USER (STAF)
    elseif ($aksi === 'delete_user') {
        $id_user = (int)($_POST['id_user'] ?? 0);
        if ($id_user > 0) {
            $conn->begin_transaction();
            try {
                $stR = $conn->prepare("DELETE FROM tb_user_roles WHERE id_user = ?");
                $stR->bind_param('i', $id_user);
                $stR->execute();
                $stR->close();

                $stU = $conn->prepare("DELETE FROM tb_user WHERE id_user = ?");
                $stU->bind_param('i', $id_user);
                $stU->execute();
                $stU->close();

                $conn->commit();
                $_SESSION['su_flash_msg']  = 'User berhasil dihapus.';
                $_SESSION['su_flash_type'] = 'success';
            } catch (Throwable $e) {
                $conn->rollback();
                $_SESSION['su_flash_msg']  = 'Gagal menghapus user: ' . su_h($e->getMessage());
                $_SESSION['su_flash_type'] = 'danger';
            }
        }
    }

    // 8. TOGGLE STATUS SISWA <-> KM
    elseif ($aksi === 'toggle_siswa_km') {
        $id_user  = (int)($_POST['id_user'] ?? 0);
        $newRole  = ($_POST['target_role'] ?? '') === 'km' ? 'km' : 'siswa';
        if ($id_user > 0) {
            $stUp = $conn->prepare("UPDATE tb_user SET level = ? WHERE id_user = ?");
            $stUp->bind_param('si', $newRole, $id_user);
            if ($stUp->execute()) {
                @$conn->query("DELETE FROM tb_user_roles WHERE id_user = {$id_user} AND LOWER(nama_role) IN ('siswa','km')");
                $stIns = $conn->prepare("INSERT IGNORE INTO tb_user_roles (id_user, nama_role) VALUES (?, ?)");
                $stIns->bind_param('is', $id_user, $newRole);
                $stIns->execute();
                $stIns->close();
                $_SESSION['su_flash_msg']  = 'Status akun siswa berhasil diubah menjadi <strong>' . strtoupper($newRole) . '</strong>.';
                $_SESSION['su_flash_type'] = 'success';
            }
            $stUp->close();
        }
    }

    // 9. SIMPAN / UBAH WALI KELAS
    elseif ($aksi === 'save_walas') {
        $id_walas = (int)($_POST['id_walas'] ?? 0);
        $id_kelas = (int)($_POST['id_kelas'] ?? 0);
        $id_guru  = (int)($_POST['id_guru'] ?? 0);

        if ($id_kelas <= 0 || $id_guru <= 0) {
            $_SESSION['su_flash_msg']  = 'Kelas dan Guru Wali Kelas wajib dipilih.';
            $_SESSION['su_flash_type'] = 'danger';
        } else {
            if ($id_walas > 0) {
                $stW = $conn->prepare("UPDATE tb_walas SET id_kelas = ?, id_guru = ? WHERE id_walas = ?");
                $stW->bind_param('iii', $id_kelas, $id_guru, $id_walas);
                $okW = $stW->execute();
                $stW->close();
            } else {
                $cekW = $conn->prepare("SELECT id_walas FROM tb_walas WHERE id_kelas = ? LIMIT 1");
                $cekW->bind_param('i', $id_kelas);
                $cekW->execute();
                $existW = $cekW->get_result()->fetch_assoc();
                $cekW->close();

                if ($existW) {
                    $stW = $conn->prepare("UPDATE tb_walas SET id_guru = ? WHERE id_walas = ?");
                    $stW->bind_param('ii', $id_guru, $existW['id_walas']);
                    $okW = $stW->execute();
                    $stW->close();
                } else {
                    $stW = $conn->prepare("INSERT INTO tb_walas (id_kelas, id_guru) VALUES (?, ?)");
                    $stW->bind_param('ii', $id_kelas, $id_guru);
                    $okW = $stW->execute();
                    $stW->close();
                }
            }
            if (!empty($okW)) {
                @$conn->query("UPDATE guru SET id_kelas = {$id_kelas} WHERE id_guru = {$id_guru}");
                $uAuto = su_ensure_guru_user($conn, $id_guru);
                if ($uAuto) {
                    $uidG = (int)$uAuto['id_user'];
                    if (strtolower((string)$uAuto['level']) === 'guru') {
                        @$conn->query("UPDATE tb_user SET level = 'walas', id_kelas = {$id_kelas} WHERE id_user = {$uidG}");
                    }
                    @$conn->query("INSERT IGNORE INTO tb_user_roles (id_user, nama_role) VALUES ({$uidG}, 'walas')");
                }
                $_SESSION['su_flash_msg']  = 'Penugasan Wali Kelas berhasil disimpan & disinkronkan.';
                $_SESSION['su_flash_type'] = 'success';
            }
        }
    }

    // 10. LEPAS WALI KELAS 1 GURU
    elseif ($aksi === 'lepas_walas_guru') {
        $gid = (int)($_POST['id_guru'] ?? 0);
        if ($gid > 0) {
            @$conn->query("DELETE FROM tb_walas WHERE id_guru = {$gid}");
            @$conn->query("UPDATE guru SET id_kelas = NULL WHERE id_guru = {$gid}");
            @$conn->query("UPDATE tb_user SET level = 'guru', id_kelas = NULL WHERE id_guru = {$gid} AND LOWER(level) = 'walas'");
            @$conn->query("DELETE ur FROM tb_user_roles ur INNER JOIN tb_user u ON u.id_user = ur.id_user WHERE u.id_guru = {$gid} AND LOWER(ur.nama_role) = 'walas'");
            $_SESSION['su_flash_msg']  = 'Status Wali Kelas guru berhasil dilepas.';
            $_SESSION['su_flash_type'] = 'success';
        }
    }

    // 11. BULK ACTION GURU
    elseif ($aksi === 'bulk_guru') {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($v) => $v > 0)));
        $bulkType = (string)($_POST['bulk_type'] ?? '');
        if (empty($ids)) {
            $_SESSION['su_flash_msg']  = 'Pilih minimal 1 guru terlebih dahulu.';
            $_SESSION['su_flash_type'] = 'warning';
        } else {
            $ok = 0;
            foreach ($ids as $gid) {
                if ($bulkType === 'lepas_walas') {
                    @$conn->query("DELETE FROM tb_walas WHERE id_guru = {$gid}");
                    @$conn->query("UPDATE guru SET id_kelas = NULL WHERE id_guru = {$gid}");
                    @$conn->query("UPDATE tb_user SET level = 'guru', id_kelas = NULL WHERE id_guru = {$gid} AND LOWER(level) = 'walas'");
                    @$conn->query("DELETE ur FROM tb_user_roles ur INNER JOIN tb_user u ON u.id_user = ur.id_user WHERE u.id_guru = {$gid} AND LOWER(ur.nama_role) = 'walas'");
                    $ok++;
                } elseif ($bulkType === 'set_role') {
                    $u = su_ensure_guru_user($conn, $gid);
                    if ($u) {
                        $uid = (int)$u['id_user'];
                        @$conn->query("UPDATE tb_user SET level = 'guru' WHERE id_user = {$uid}");
                        @$conn->query("INSERT IGNORE INTO tb_user_roles (id_user, nama_role) VALUES ({$uid}, 'guru')");
                        $ok++;
                    }
                } elseif ($bulkType === 'set_role_kajur') {
                    $u = su_ensure_guru_user($conn, $gid);
                    if ($u) {
                        $uid = (int)$u['id_user'];
                        @$conn->query("UPDATE tb_user SET level = 'kajur' WHERE id_user = {$uid}");
                        @$conn->query("INSERT IGNORE INTO tb_user_roles (id_user, nama_role) VALUES ({$uid}, 'kajur')");
                        $ok++;
                    }
                } elseif ($bulkType === 'reset_role') {
                    if ($stU = $conn->prepare("SELECT id_user FROM tb_user WHERE id_guru = ? LIMIT 1")) {
                        $stU->bind_param('i', $gid);
                        $stU->execute();
                        $ur = $stU->get_result()->fetch_assoc();
                        $stU->close();
                        if ($ur) {
                            $uid = (int)$ur['id_user'];
                            @$conn->query("UPDATE tb_user SET level = 'guru' WHERE id_user = {$uid}");
                            @$conn->query("DELETE FROM tb_user_roles WHERE id_user = {$uid} AND LOWER(nama_role) != 'guru'");
                        }
                    }
                    $ok++;
                }
            }
            $_SESSION['su_flash_msg']  = "Bulk action berhasil diterapkan ke <strong>{$ok} guru</strong>.";
            $_SESSION['su_flash_type'] = 'success';
        }
    }

    header('Location: ' . $redirectUrl);
    exit;
}

// =========================================================================
// KPI RINGKASAN GLOBAL (4 KARTU)
// =========================================================================
$kpi_guru       = 0;
$kpi_walas      = 0;
$kpi_staf       = 0;
$kpi_siswa_akun = 0;
$kpi_km_akun    = 0;

if ($r = @$conn->query("SELECT COUNT(*) AS c FROM guru")) $kpi_guru = (int)($r->fetch_assoc()['c'] ?? 0);
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM tb_walas")) $kpi_walas = (int)($r->fetch_assoc()['c'] ?? 0);
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM tb_user WHERE (id_guru IS NULL OR id_guru = 0) AND (id_siswa IS NULL OR id_siswa = 0) AND LOWER(level) NOT IN ('siswa','km')")) {
    $kpi_staf = (int)($r->fetch_assoc()['c'] ?? 0);
}
if ($r = @$conn->query("SELECT COUNT(*) AS tot, SUM(CASE WHEN LOWER(level) = 'km' THEN 1 ELSE 0 END) AS jml_km FROM tb_user WHERE (id_siswa IS NOT NULL AND id_siswa > 0) OR LOWER(level) IN ('siswa','km')")) {
    if ($rw = $r->fetch_assoc()) {
        $kpi_siswa_akun = (int)($rw['tot'] ?? 0);
        $kpi_km_akun    = (int)($rw['jml_km'] ?? 0);
    }
}

// =========================================================================
// QUERY DATA SESUAI SEGMEN AKTIF
// =========================================================================
$limit  = isset($_GET['limit']) ? min(max(5, (int)$_GET['limit']), 100) : 15;
$page   = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;
$q      = trim((string)($_GET['q'] ?? ''));

$total_filtered = 0;
$total_pages    = 1;

// SEGMEN 1: GURU & BIDANG
$guru_rows     = [];
$all_kelas_opt = [];
$all_guru_opt  = [];
if ($seg === 'guru') {
    $likeQ = '%' . $q . '%';
    $conds = ["(g.nama_guru LIKE ? OR COALESCE(g.nip,'') LIKE ? OR COALESCE(u.username,'') LIKE ?)"];
    if ($filter_guru === 'walas') {
        $conds[] = "EXISTS (SELECT 1 FROM tb_walas w2 WHERE w2.id_guru = g.id_guru)";
    } elseif ($filter_guru === 'non_walas') {
        $conds[] = "NOT EXISTS (SELECT 1 FROM tb_walas w2 WHERE w2.id_guru = g.id_guru)";
    } elseif ($filter_guru === 'no_akun') {
        $conds[] = "u.id_user IS NULL";
    } elseif ($filter_guru === 'bidang') {
        $conds[] = "(LOWER(COALESCE(u.level,'')) NOT IN ('','guru','walas','kajur','siswa','km') OR EXISTS (SELECT 1 FROM tb_user_roles ur2 WHERE ur2.id_user = u.id_user AND LOWER(ur2.nama_role) NOT IN ('guru','walas','kajur','siswa','km')))";
    }
    $whereG = implode(' AND ', $conds);

    $stC = $conn->prepare("SELECT COUNT(DISTINCT g.id_guru) AS total FROM guru g LEFT JOIN tb_user u ON g.id_guru = u.id_guru WHERE {$whereG}");
    $stC->bind_param('sss', $likeQ, $likeQ, $likeQ);
    $stC->execute();
    $total_filtered = (int)($stC->get_result()->fetch_assoc()['total'] ?? 0);
    $stC->close();
    $total_pages = max(1, (int)ceil($total_filtered / $limit));
    if ($page > $total_pages) { $page = $total_pages; $offset = ($page - 1) * $limit; }

    $stD = $conn->prepare("
        SELECT g.*, u.id_user, u.username AS user_username, u.password AS user_password, u.level AS status_role,
               COALESCE(g.jumlah_kelas, 0) AS jumlah_kelas,
               MIN(w.id_walas) AS id_walas_first,
               MIN(w.id_kelas) AS id_kelas_walas,
               GROUP_CONCAT(DISTINCT k.nama_kelas ORDER BY k.nama_kelas ASC SEPARATOR ', ') AS walas_kelas,
               CASE WHEN kaj.id_kajur IS NOT NULL THEN 'Aktif' ELSE '-' END AS status_kajur
        FROM guru g
        LEFT JOIN tb_user u ON g.id_guru = u.id_guru
        LEFT JOIN tb_walas w ON g.id_guru = w.id_guru
        LEFT JOIN tb_kelas k ON w.id_kelas = k.id_kelas
        LEFT JOIN tb_kajur kaj ON g.id_guru = kaj.id_guru AND kaj.status = 'aktif'
        WHERE {$whereG}
        GROUP BY g.id_guru
        ORDER BY g.nama_guru ASC
        LIMIT ? OFFSET ?
    ");
    $stD->bind_param('sssii', $likeQ, $likeQ, $likeQ, $limit, $offset);
    $stD->execute();
    $resD = $stD->get_result();

    $stMapel = $conn->prepare("SELECT m.nama_mapel FROM guru_mapel gm JOIN mapel m ON gm.id_mapel = m.id_mapel WHERE gm.id_guru = ?");
    $pageUids = [];
    while ($row = $resD->fetch_assoc()) {
        $ml = [];
        if ($stMapel) {
            $gid = (int)$row['id_guru'];
            $stMapel->bind_param('i', $gid);
            $stMapel->execute();
            $rm = $stMapel->get_result();
            while ($m = $rm->fetch_assoc()) $ml[] = $m['nama_mapel'];
        }
        if (empty($ml) && !empty($row['mapel'])) $ml[] = $row['mapel'];
        $row['mapel_display'] = !empty($ml) ? implode(', ', $ml) : '-';
        $row['bidang_list'] = [];
        $primLvl = strtolower(trim((string)($row['status_role'] ?? '')));
        if ($primLvl !== '' && !in_array($primLvl, $non_bidang_roles, true)) {
            $row['bidang_list'][] = $primLvl;
        }
        if (!empty($row['id_user'])) {
            $pageUids[] = (int)$row['id_user'];
        }
        $guru_rows[] = $row;
    }
    if ($stMapel) $stMapel->close();
    $stD->close();

    if (!empty($pageUids)) {
        $inU = implode(',', array_unique($pageUids));
        $urMap = [];
        if ($rUR = @$conn->query("SELECT id_user, nama_role FROM tb_user_roles WHERE id_user IN ({$inU}) ORDER BY id ASC")) {
            while ($ur = $rUR->fetch_assoc()) {
                $rn = strtolower(trim((string)$ur['nama_role']));
                if ($rn !== '' && !in_array($rn, $non_bidang_roles, true)) {
                    $urMap[(int)$ur['id_user']][] = $rn;
                }
            }
        }
        foreach ($guru_rows as &$gr) {
            $uid = (int)($gr['id_user'] ?? 0);
            if ($uid > 0 && !empty($urMap[$uid])) {
                foreach ($urMap[$uid] as $rn) {
                    if (!in_array($rn, $gr['bidang_list'], true)) {
                        $gr['bidang_list'][] = $rn;
                    }
                }
            }
        }
        unset($gr);
    }

    if ($rk = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
        while ($r = $rk->fetch_assoc()) $all_kelas_opt[] = $r;
    }
    if ($rg = @$conn->query("SELECT id_guru, nama_guru FROM guru ORDER BY nama_guru ASC")) {
        while ($r = $rg->fetch_assoc()) $all_guru_opt[] = $r;
    }
}

// SEGMEN 2: STAF / TU / ADMIN (NON-GURU & NON-SISWA)
$staf_rows = [];
$filter_role_staf = strtolower(trim((string)($_GET['role_staf'] ?? 'semua')));
if ($seg === 'staf') {
    $wp = ["(u.id_guru IS NULL OR u.id_guru = 0)", "(u.id_siswa IS NULL OR u.id_siswa = 0)", "LOWER(u.level) NOT IN ('siswa','km')"];
    $pm = []; $tp = '';
    if ($filter_role_staf !== 'semua' && $filter_role_staf !== '') {
        $wp[] = "(LOWER(u.level) = ? OR EXISTS (SELECT 1 FROM tb_user_roles ur WHERE ur.id_user = u.id_user AND LOWER(ur.nama_role) = ?))";
        $pm[] = $filter_role_staf; $pm[] = $filter_role_staf; $tp .= 'ss';
    }
    if ($q !== '') {
        $wp[] = "(u.username LIKE ? OR u.nama_user LIKE ?)";
        $lk = '%' . $q . '%';
        $pm[] = $lk; $pm[] = $lk; $tp .= 'ss';
    }
    $wSql = 'WHERE ' . implode(' AND ', $wp);

    $stC = $conn->prepare("SELECT COUNT(*) AS total FROM tb_user u {$wSql}");
    if ($tp !== '') $stC->bind_param($tp, ...$pm);
    $stC->execute();
    $total_filtered = (int)($stC->get_result()->fetch_assoc()['total'] ?? 0);
    $stC->close();
    $total_pages = max(1, (int)ceil($total_filtered / $limit));
    if ($page > $total_pages) { $page = $total_pages; $offset = ($page - 1) * $limit; }

    $stU = $conn->prepare("SELECT u.* FROM tb_user u {$wSql} ORDER BY u.id_user DESC LIMIT ? OFFSET ?");
    $uPm = $pm; $uPm[] = $limit; $uPm[] = $offset; $uTp = $tp . 'ii';
    $stU->bind_param($uTp, ...$uPm);
    $stU->execute();
    $resU = $stU->get_result();
    $pageUids = [];
    while ($u = $resU->fetch_assoc()) {
        $uid = (int)$u['id_user'];
        $prim = strtolower(trim((string)($u['level'] ?? '')));
        $u['roles_list'] = $prim !== '' ? [$prim] : [];
        $staf_rows[$uid] = $u;
        $pageUids[] = $uid;
    }
    $stU->close();

    if (!empty($pageUids)) {
        $inU = implode(',', $pageUids);
        if ($rUR = @$conn->query("SELECT id_user, nama_role FROM tb_user_roles WHERE id_user IN ({$inU}) ORDER BY id ASC")) {
            while ($ur = $rUR->fetch_assoc()) {
                $uid = (int)$ur['id_user'];
                $rn = strtolower(trim((string)$ur['nama_role']));
                if (isset($staf_rows[$uid]) && $rn !== '' && !in_array($rn, $staf_rows[$uid]['roles_list'], true)) {
                    $staf_rows[$uid]['roles_list'][] = $rn;
                }
            }
        }
    }
}

// SEGMEN 3: SISWA & KM
$siswa_rows = [];
$filter_siswa_role = strtolower(trim((string)($_GET['siswa_role'] ?? 'semua')));
$filter_kelas_siswa = (int)($_GET['id_kelas'] ?? 0);
if ($seg === 'siswa') {
    $wp = ["((u.id_siswa IS NOT NULL AND u.id_siswa > 0) OR LOWER(u.level) IN ('siswa','km'))"];
    $pm = []; $tp = '';
    if ($filter_siswa_role === 'km') {
        $wp[] = "LOWER(u.level) = 'km'";
    } elseif ($filter_siswa_role === 'siswa') {
        $wp[] = "LOWER(u.level) = 'siswa'";
    }
    if ($filter_kelas_siswa > 0) {
        $wp[] = "COALESCE(s.id_kelas, u.id_kelas) = ?";
        $pm[] = $filter_kelas_siswa; $tp .= 'i';
    }
    if ($q !== '') {
        $wp[] = "(u.username LIKE ? OR u.nama_user LIKE ? OR COALESCE(s.nama_siswa,'') LIKE ? OR COALESCE(s.nis,'') LIKE ?)";
        $lk = '%' . $q . '%';
        array_push($pm, $lk, $lk, $lk, $lk);
        $tp .= 'ssss';
    }
    $wSql = 'WHERE ' . implode(' AND ', $wp);

    $stC = $conn->prepare("SELECT COUNT(*) AS total FROM tb_user u LEFT JOIN tb_siswa s ON s.id_siswa = u.id_siswa {$wSql}");
    if ($tp !== '') $stC->bind_param($tp, ...$pm);
    $stC->execute();
    $total_filtered = (int)($stC->get_result()->fetch_assoc()['total'] ?? 0);
    $stC->close();
    $total_pages = max(1, (int)ceil($total_filtered / $limit));
    if ($page > $total_pages) { $page = $total_pages; $offset = ($page - 1) * $limit; }

    $stS = $conn->prepare("
        SELECT u.id_user, u.username, u.nama_user, u.level, u.password,
               s.nama_siswa, s.nis, k.nama_kelas
        FROM tb_user u
        LEFT JOIN tb_siswa s ON s.id_siswa = u.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = COALESCE(s.id_kelas, u.id_kelas)
        {$wSql}
        ORDER BY k.nama_kelas ASC, COALESCE(s.nama_siswa, u.nama_user) ASC
        LIMIT ? OFFSET ?
    ");
    $sPm = $pm; $sPm[] = $limit; $sPm[] = $offset; $sTp = $tp . 'ii';
    $stS->bind_param($sTp, ...$sPm);
    $stS->execute();
    $resS = $stS->get_result();
    while ($rw = $resS->fetch_assoc()) $siswa_rows[] = $rw;
    $stS->close();

    if ($rk = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
        while ($r = $rk->fetch_assoc()) $all_kelas_opt[] = $r;
    }
}

$currentQs = http_build_query($_GET);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Setting User &mdash; Dashboard Admin E-Poin</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
    body {
        font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
        background: #f3f6f4;
        color: #0f172a;
    }
    .pw-ribbon { height: 4px; background: linear-gradient(90deg, #065f46, #10b981, #f59e0b, #0284c7); }
    .su-hero {
        background: linear-gradient(125deg, #04332a 0%, #065f46 58%, #0f766e 100%);
        color: #fff;
        border-radius: 20px;
        padding: 1.35rem 1.65rem;
        box-shadow: 0 12px 28px rgba(4, 51, 42, 0.18);
    }
    .su-card {
        background: #fff;
        border: 1px solid #e2e8e4;
        border-radius: 18px;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
        overflow: hidden;
    }
    .su-seg-bar {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 6px;
        background: #e9efec;
        padding: 5px;
        border-radius: 999px;
    }
    .su-seg-btn {
        border-radius: 999px;
        padding: 0.48rem 1.1rem;
        font-weight: 700;
        font-size: 0.85rem;
        color: #334155;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: all .16s ease;
    }
    .su-seg-btn:hover { background: rgba(255,255,255,0.7); color: #065f46; }
    .su-seg-btn.active {
        background: linear-gradient(135deg, #065f46, #0f766e);
        color: #fff;
        box-shadow: 0 4px 12px rgba(6, 95, 70, 0.25);
    }
    .su-seg-btn .cnt {
        font-size: 0.72rem;
        padding: 1px 7px;
        border-radius: 999px;
        background: rgba(15, 23, 42, 0.08);
    }
    .su-seg-btn.active .cnt { background: rgba(255, 255, 255, 0.22); color: #fff; }
    .bidang-pill {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        font-size: 0.72rem;
        font-weight: 600;
        padding: 2px 8px;
        border-radius: 999px;
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
    }
    .bidang-pill button {
        border: 0;
        background: transparent;
        color: #dc2626;
        padding: 0;
        line-height: 1;
        font-weight: 800;
        cursor: pointer;
    }
    .bidang-select {
        font-size: 0.72rem !important;
        padding: 2px 22px 2px 8px !important;
        border-radius: 999px !important;
        width: auto !important;
        max-width: 155px;
        flex-shrink: 0;
    }
</style>
</head>
<body>
<div class="pw-ribbon"></div>

<div class="container-fluid py-4 px-3 px-md-4" style="max-width: 1520px;">
    <!-- HERO -->
    <div class="su-hero d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="small fw-bold text-warning text-uppercase mb-1" style="letter-spacing:0.06em;">
                <i class="bi bi-shield-lock-fill me-1"></i>Administrator E-Poin &bull; Pusat Pengelolaan Akun Terpadu
            </div>
            <h3 class="fw-bold mb-1">Setting User</h3>
            <div class="small opacity-75">Satu halaman terpadu untuk mengatur Guru, Wali Kelas, Kajur, Role Bidang (Multi-Role), Staf/TU/Admin, dan Siswa/KM.</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="../role/index.php" class="btn btn-warning btn-sm fw-bold text-dark rounded-pill px-3">
                <i class="bi bi-person-gear me-1"></i>Manajemen Role
            </a>
            <a href="../admin.php" class="btn btn-light btn-sm fw-bold text-success rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i>Dashboard Admin
            </a>
        </div>
    </div>

    <!-- FLASH MESSAGE -->
    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= su_h($message_type) ?> alert-dismissible fade show rounded-4 d-flex flex-wrap align-items-center justify-content-between gap-2" role="alert">
            <div><?= $message ?></div>
            <div class="d-flex align-items-center gap-2">
                <?php if ($reset_info_copy !== ''): ?>
                    <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3" onclick="copyLoginInfo(this)" data-copy="<?= su_h($reset_info_copy) ?>">
                        <i class="bi bi-clipboard me-1"></i>Salin Info Login
                    </button>
                <?php endif; ?>
                <button type="button" class="btn-close position-static" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        </div>
    <?php endif; ?>

    <!-- FILTER SEGMEN CEPAT (1 HALAMAN TERPADU) -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="su-seg-bar">
            <a href="?seg=guru" class="su-seg-btn <?= $seg === 'guru' ? 'active' : '' ?>">
                <i class="bi bi-person-workspace"></i>Guru &amp; Bidang
                <span class="cnt"><?= number_format($kpi_guru) ?></span>
            </a>
            <a href="?seg=staf" class="su-seg-btn <?= $seg === 'staf' ? 'active' : '' ?>">
                <i class="bi bi-shield-fill-check"></i>Staf / TU / Admin
                <span class="cnt"><?= number_format($kpi_staf) ?></span>
            </a>
            <a href="?seg=siswa" class="su-seg-btn <?= $seg === 'siswa' ? 'active' : '' ?>">
                <i class="bi bi-mortarboard-fill"></i>Siswa &amp; KM
                <span class="cnt"><?= number_format($kpi_siswa_akun) ?></span>
            </a>
        </div>
        <div class="small text-muted">
            Wali Kelas Aktif: <strong class="text-success"><?= number_format($kpi_walas) ?></strong>
            &bull; Ketua Murid (KM): <strong class="text-primary"><?= number_format($kpi_km_akun) ?></strong>
        </div>
    </div>

    <!-- ===================================================================
         SEGMEN 1: GURU & PEJABAT BIDANG (DEFAULT)
         =================================================================== -->
    <?php if ($seg === 'guru'): ?>
    <div class="su-card">
        <div class="p-3 border-bottom bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
            <form method="GET" class="d-flex flex-wrap align-items-center gap-2">
                <input type="hidden" name="seg" value="guru">
                <select name="filter_guru" class="form-select form-select-sm fw-semibold" style="width:auto;" onchange="this.form.submit()">
                    <option value="semua" <?= $filter_guru === 'semua' ? 'selected' : '' ?>>Semua Guru</option>
                    <option value="walas" <?= $filter_guru === 'walas' ? 'selected' : '' ?>>Hanya Wali Kelas (<?= number_format($kpi_walas) ?>)</option>
                    <option value="bidang" <?= $filter_guru === 'bidang' ? 'selected' : '' ?>>Punya Role Bidang</option>
                    <option value="non_walas" <?= $filter_guru === 'non_walas' ? 'selected' : '' ?>>Bukan Wali Kelas</option>
                    <option value="no_akun" <?= $filter_guru === 'no_akun' ? 'selected' : '' ?>>Belum Punya Akun</option>
                </select>
                <select name="limit" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <?php foreach ([15, 25, 50, 100] as $opt): ?>
                        <option value="<?= $opt ?>" <?= $limit === $opt ? 'selected' : '' ?>><?= $opt ?> / hal</option>
                    <?php endforeach; ?>
                </select>
                <input type="search" name="q" class="form-control form-control-sm" style="width:220px;" value="<?= su_h($q) ?>" placeholder="Cari nama guru / NIP / username...">
                <button type="submit" class="btn btn-primary btn-sm px-3"><i class="bi bi-search me-1"></i>Cari</button>
                <?php if ($q !== '' || $filter_guru !== 'semua'): ?>
                    <a href="?seg=guru" class="btn btn-outline-secondary btn-sm">Reset</a>
                <?php endif; ?>
            </form>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 fw-bold" onclick="openWalasModal(0, 0, 0)">
                    <i class="bi bi-person-badge-fill me-1"></i>Set Wali Kelas
                </button>
                <a href="../../pages/tambah_guru.php" class="btn btn-success btn-sm rounded-pill px-3 fw-bold"><i class="bi bi-plus-lg me-1"></i>Tambah Guru</a>
                <a href="../../pages/import_guru.php" class="btn btn-warning btn-sm text-dark rounded-pill px-3 fw-bold"><i class="bi bi-file-earmark-excel me-1"></i>Import Excel</a>
            </div>
        </div>

        <form method="POST" id="bulkGuruForm">
            <input type="hidden" name="csrf_token" value="<?= su_h($csrf_token) ?>">
            <input type="hidden" name="return_seg" value="guru">
            <input type="hidden" name="return_qs" value="<?= su_h($currentQs) ?>">
            <input type="hidden" name="aksi" value="bulk_guru">
            <input type="hidden" name="bulk_type" id="bulkGuruType" value="">

            <div class="px-3 py-2 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2 bg-white">
                <div class="small text-muted">Centang guru untuk aksi massal:</div>
                <div class="d-flex flex-wrap gap-1">
                    <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3" onclick="submitBulkGuru('set_role', 'Tetapkan role GURU untuk guru terpilih?')">
                        <i class="bi bi-mortarboard me-1"></i>Set Role Guru
                    </button>
                    <button type="button" class="btn btn-outline-info btn-sm rounded-pill px-3" onclick="submitBulkGuru('set_role_kajur', 'Tetapkan role KAJUR untuk guru terpilih?')">
                        <i class="bi bi-diagram-3 me-1"></i>Set Role Kajur
                    </button>
                    <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3" onclick="submitBulkGuru('lepas_walas', 'Lepas status Wali Kelas dari guru terpilih?')">
                        <i class="bi bi-person-x me-1"></i>Lepas Walas
                    </button>
                    <button type="button" class="btn btn-outline-warning btn-sm rounded-pill px-3 text-dark" onclick="submitBulkGuru('reset_role', 'Reset semua role tambahan guru terpilih ke guru biasa?')">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Reset Role
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0 small">
                    <thead class="table-light text-center">
                        <tr>
                            <th style="width:36px;"><input type="checkbox" class="form-check-input" onclick="toggleCheckboxes('.guru-cb', this.checked)"></th>
                            <th style="width:42px;">No</th>
                            <th class="text-start">Nama Guru &amp; NIP</th>
                            <th>Akun &amp; Password</th>
                            <th class="text-start">Mapel &amp; Kls</th>
                            <th>Wali Kelas</th>
                            <th>Kajur</th>
                            <th class="text-start" style="min-width:215px;">Role Bidang (Multi-Role)</th>
                            <th style="width:215px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($guru_rows)): ?>
                            <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada data guru yang sesuai filter.</td></tr>
                        <?php else: ?>
                            <?php $no = $offset + 1; foreach ($guru_rows as $g):
                                $gid = (int)$g['id_guru'];
                                $uid = (int)($g['id_user'] ?? 0);
                                $hasU = ($uid > 0);
                                $uName = (string)($g['user_username'] ?? '');
                                $uHash = (string)($g['user_password'] ?? '');
                                $isDefPw = ($hasU && $uHash !== '' && password_verify('123456', $uHash));
                                $hasWalas = !empty($g['walas_kelas']);
                                $bidangList = $g['bidang_list'] ?? [];
                            ?>
                            <tr>
                                <td class="text-center"><input type="checkbox" name="ids[]" value="<?= $gid ?>" class="form-check-input guru-cb"></td>
                                <td class="text-center text-muted"><?= $no++ ?></td>
                                <td>
                                    <div class="fw-bold text-dark"><?= su_h($g['nama_guru']) ?></div>
                                    <div class="text-muted" style="font-size:0.73rem;"><?= su_h($g['nip'] ?: '-') ?></div>
                                </td>
                                <td class="text-center">
                                    <?php if (!$hasU): ?>
                                        <span class="badge bg-secondary">Belum Ada Akun</span>
                                    <?php else: ?>
                                        <div><code class="text-dark fw-semibold"><?= su_h($uName) ?></code></div>
                                        <?php if ($isDefPw): ?>
                                            <span class="badge bg-warning text-dark">Default: 123456</span>
                                        <?php else: ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">Terenkripsi</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td style="max-width:170px;">
                                    <div class="text-truncate" title="<?= su_h($g['mapel_display']) ?>"><?= su_h($g['mapel_display']) ?></div>
                                    <div class="text-muted" style="font-size:0.72rem;"><?= (int)$g['jumlah_kelas'] ?> kelas/minggu</div>
                                </td>
                                <td class="text-center text-nowrap">
                                    <?php if ($hasWalas): ?>
                                        <div class="mb-1"><span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2"><?= su_h($g['walas_kelas']) ?></span></div>
                                        <div class="d-inline-flex gap-1">
                                            <button type="button" class="btn btn-outline-primary py-0 px-2" style="font-size:0.7rem;"
                                                    onclick="openWalasModal(<?= (int)($g['id_walas_first'] ?? 0) ?>, <?= (int)($g['id_kelas_walas'] ?? 0) ?>, <?= $gid ?>)">Ubah</button>
                                            <button type="button" class="btn btn-outline-danger py-0 px-2" style="font-size:0.7rem;"
                                                    onclick="lepasWalasGuru(<?= $gid ?>, '<?= su_h($g['nama_guru']) ?>')">Lepas</button>
                                        </div>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-outline-success btn-sm rounded-pill py-0 px-2" style="font-size:0.72rem;"
                                                onclick="openWalasModal(0, 0, <?= $gid ?>)">+ Set Walas</button>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($g['status_kajur'] === 'Aktif'): ?>
                                        <span class="badge bg-info text-dark rounded-pill">Aktif</span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap align-items-center gap-1">
                                        <?php foreach ($bidangList as $rb): ?>
                                            <span class="bidang-pill">
                                                <?= su_h($role_labels[$rb] ?? ucfirst($rb)) ?>
                                                <?php if ($uid > 0): ?>
                                                    <button type="button" title="Lepas role <?= su_h($rb) ?>" onclick="removeRoleBidang(<?= $uid ?>, '<?= su_h($rb) ?>', '<?= su_h($g['nama_guru']) ?>')">&times;</button>
                                                <?php endif; ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <select class="form-select form-select-sm bidang-select" onchange="addRoleBidang(<?= $uid ?>, <?= $gid ?>, this)">
                                            <option value="">+ Tambah Bidang...</option>
                                            <?php foreach ($bidang_roles as $br):
                                                if (in_array($br, $bidangList, true)) continue;
                                            ?>
                                                <option value="<?= su_h($br) ?>"><?= su_h($role_labels[$br] ?? ucfirst($br)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </td>
                                <td class="text-center text-nowrap">
                                    <button type="button" class="btn btn-sm btn-warning text-dark py-1 px-2"
                                            onclick="openResetGuruPwModal(<?= $gid ?>, '<?= su_h($g['nama_guru']) ?>', '<?= su_h($uName) ?>')" title="Reset / Buat Password">
                                        <i class="bi bi-key-fill"></i> PW
                                    </button>
                                    <a href="../../pages/edit_guru.php?id=<?= $gid ?>" class="btn btn-sm btn-primary py-1 px-2">Edit</a>
                                    <a href="../../pages/set_role_kajur.php?id_guru=<?= $gid ?>" class="btn btn-sm btn-success py-1 px-2" onclick="return confirm('Tetapkan role Kajur untuk guru ini?')">Kajur</a>
                                    <a href="../../pages/hapus_guru.php?id=<?= $gid ?>" class="btn btn-sm btn-danger py-1 px-2" onclick="return confirm('Yakin hapus guru ini?')"><i class="bi bi-trash"></i></a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </form>

    <!-- ===================================================================
         SEGMEN 2: STAF / TU / ADMIN (NON-GURU)
         =================================================================== -->
    <?php elseif ($seg === 'staf'): ?>
    <div class="su-card">
        <div class="p-3 border-bottom bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
            <form method="GET" class="d-flex flex-wrap align-items-center gap-2">
                <input type="hidden" name="seg" value="staf">
                <select name="role_staf" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="semua" <?= $filter_role_staf === 'semua' ? 'selected' : '' ?>>Semua Role Staf</option>
                    <?php foreach ($bidang_roles as $br): ?>
                        <option value="<?= su_h($br) ?>" <?= $filter_role_staf === $br ? 'selected' : '' ?>><?= su_h($role_labels[$br] ?? ucfirst($br)) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="limit" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <?php foreach ([15, 25, 50, 100] as $opt): ?>
                        <option value="<?= $opt ?>" <?= $limit === $opt ? 'selected' : '' ?>><?= $opt ?> / hal</option>
                    <?php endforeach; ?>
                </select>
                <input type="search" name="q" class="form-control form-control-sm" style="width:220px;" value="<?= su_h($q) ?>" placeholder="Cari username / nama staf...">
                <button type="submit" class="btn btn-primary btn-sm px-3"><i class="bi bi-search me-1"></i>Cari</button>
                <?php if ($q !== '' || $filter_role_staf !== 'semua'): ?>
                    <a href="?seg=staf" class="btn btn-outline-secondary btn-sm">Reset</a>
                <?php endif; ?>
            </form>
            <button type="button" class="btn btn-success btn-sm rounded-pill px-3 fw-bold" data-bs-toggle="modal" data-bs-target="#modalCreateUser">
                <i class="bi bi-person-plus-fill me-1"></i>Tambah User Staf
            </button>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width:65px;" class="text-center">ID</th>
                        <th>Username</th>
                        <th>Nama User</th>
                        <th>Role Bidang (Multi-Role)</th>
                        <th class="text-center" style="width:235px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($staf_rows)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada akun staf/non-guru ditemukan.</td></tr>
                    <?php else: ?>
                        <?php foreach ($staf_rows as $u):
                            $uid = (int)$u['id_user'];
                            $prim = strtolower(trim((string)($u['level'] ?? '')));
                            $rList = $u['roles_list'] ?? [];
                        ?>
                        <tr>
                            <td class="text-center text-muted">#<?= $uid ?></td>
                            <td><code class="fw-bold text-dark"><?= su_h($u['username']) ?></code></td>
                            <td class="fw-semibold"><?= su_h($u['nama_user']) ?></td>
                            <td>
                                <div class="d-flex flex-wrap align-items-center gap-1">
                                    <?php foreach ($rList as $rl): ?>
                                        <span class="bidang-pill">
                                            <?= su_h($role_labels[$rl] ?? ucfirst($rl)) ?>
                                            <?php if (count($rList) > 1): ?>
                                                <button type="button" title="Lepas role <?= su_h($rl) ?>" onclick="removeRoleBidang(<?= $uid ?>, '<?= su_h($rl) ?>', '<?= su_h($u['nama_user']) ?>')">&times;</button>
                                            <?php endif; ?>
                                        </span>
                                    <?php endforeach; ?>
                                    <select class="form-select form-select-sm bidang-select" onchange="addRoleBidang(<?= $uid ?>, 0, this)">
                                        <option value="">+ Tambah Bidang...</option>
                                        <?php foreach ($bidang_roles as $br):
                                            if (in_array($br, $rList, true)) continue;
                                        ?>
                                            <option value="<?= su_h($br) ?>"><?= su_h($role_labels[$br] ?? ucfirst($br)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </td>
                            <td class="text-center text-nowrap">
                                <button type="button" class="btn btn-sm btn-primary py-1 px-2"
                                        onclick='openEditUserModal(<?= json_encode([
                                            "id_user" => $uid,
                                            "username" => (string)$u["username"],
                                            "nama_user" => (string)$u["nama_user"],
                                            "primary_role" => $prim,
                                            "roles" => $rList,
                                        ], JSON_UNESCAPED_UNICODE) ?>)'>
                                    <i class="bi bi-pencil-square"></i> Edit
                                </button>
                                <button type="button" class="btn btn-sm btn-warning text-dark py-1 px-2"
                                        onclick="openResetUserPwModal(<?= $uid ?>, '<?= su_h($u['nama_user']) ?>', '<?= su_h($u['username']) ?>')">
                                    <i class="bi bi-key-fill"></i> PW
                                </button>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Yakin hapus user <?= su_h($u['username']) ?>?')">
                                    <input type="hidden" name="csrf_token" value="<?= su_h($csrf_token) ?>">
                                    <input type="hidden" name="return_seg" value="staf">
                                    <input type="hidden" name="return_qs" value="<?= su_h($currentQs) ?>">
                                    <input type="hidden" name="aksi" value="delete_user">
                                    <input type="hidden" name="id_user" value="<?= $uid ?>">
                                    <button type="submit" class="btn btn-sm btn-danger py-1 px-2"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    <!-- ===================================================================
         SEGMEN 3: SISWA & KM
         =================================================================== -->
    <?php elseif ($seg === 'siswa'): ?>
    <div class="su-card">
        <div class="p-3 border-bottom bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
            <form method="GET" class="d-flex flex-wrap align-items-center gap-2">
                <input type="hidden" name="seg" value="siswa">
                <select name="siswa_role" class="form-select form-select-sm fw-semibold" style="width:auto;" onchange="this.form.submit()">
                    <option value="semua" <?= $filter_siswa_role === 'semua' ? 'selected' : '' ?>>Semua Siswa &amp; KM</option>
                    <option value="km" <?= $filter_siswa_role === 'km' ? 'selected' : '' ?>>Hanya KM (<?= number_format($kpi_km_akun) ?>)</option>
                    <option value="siswa" <?= $filter_siswa_role === 'siswa' ? 'selected' : '' ?>>Hanya Siswa Biasa</option>
                </select>
                <select name="id_kelas" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="0">Semua Kelas</option>
                    <?php foreach ($all_kelas_opt as $k): ?>
                        <option value="<?= (int)$k['id_kelas'] ?>" <?= $filter_kelas_siswa === (int)$k['id_kelas'] ? 'selected' : '' ?>><?= su_h($k['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="limit" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <?php foreach ([15, 25, 50, 100] as $opt): ?>
                        <option value="<?= $opt ?>" <?= $limit === $opt ? 'selected' : '' ?>><?= $opt ?> / hal</option>
                    <?php endforeach; ?>
                </select>
                <input type="search" name="q" class="form-control form-control-sm" style="width:220px;" value="<?= su_h($q) ?>" placeholder="Cari nama / NIS / username...">
                <button type="submit" class="btn btn-primary btn-sm px-3"><i class="bi bi-search me-1"></i>Cari</button>
                <?php if ($q !== '' || $filter_siswa_role !== 'semua' || $filter_kelas_siswa > 0): ?>
                    <a href="?seg=siswa" class="btn btn-outline-secondary btn-sm">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width:50px;" class="text-center">No</th>
                        <th>Username</th>
                        <th>Nama Siswa &amp; NIS</th>
                        <th>Kelas</th>
                        <th class="text-center">Status Siswa / KM</th>
                        <th class="text-center" style="width:210px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($siswa_rows)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada akun siswa ditemukan.</td></tr>
                    <?php else: ?>
                        <?php $no = $offset + 1; foreach ($siswa_rows as $s):
                            $uid = (int)$s['id_user'];
                            $isKm = (strtolower(trim((string)$s['level'])) === 'km');
                            $namaDisp = $s['nama_siswa'] ?: $s['nama_user'];
                        ?>
                        <tr>
                            <td class="text-center text-muted"><?= $no++ ?></td>
                            <td><code class="fw-bold text-dark"><?= su_h($s['username']) ?></code></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= su_h($namaDisp) ?></div>
                                <?php if (!empty($s['nis'])): ?><div class="text-muted" style="font-size:0.73rem;">NIS: <?= su_h($s['nis']) ?></div><?php endif; ?>
                            </td>
                            <td><?= su_h($s['nama_kelas'] ?: '-') ?></td>
                            <td class="text-center">
                                <?php if ($isKm): ?>
                                    <span class="badge bg-primary rounded-pill px-3">KM (Ketua Murid)</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary rounded-pill px-3">Siswa</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center text-nowrap">
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= su_h($csrf_token) ?>">
                                    <input type="hidden" name="return_seg" value="siswa">
                                    <input type="hidden" name="return_qs" value="<?= su_h($currentQs) ?>">
                                    <input type="hidden" name="aksi" value="toggle_siswa_km">
                                    <input type="hidden" name="id_user" value="<?= $uid ?>">
                                    <input type="hidden" name="target_role" value="<?= $isKm ? 'siswa' : 'km' ?>">
                                    <button type="submit" class="btn btn-sm <?= $isKm ? 'btn-outline-secondary' : 'btn-outline-primary' ?> py-1 px-2">
                                        <?= $isKm ? 'Jadikan Siswa' : 'Jadikan KM' ?>
                                    </button>
                                </form>
                                <button type="button" class="btn btn-sm btn-warning text-dark py-1 px-2"
                                        onclick="openResetUserPwModal(<?= $uid ?>, '<?= su_h($namaDisp) ?>', '<?= su_h($s['username']) ?>')">
                                    <i class="bi bi-key-fill"></i> PW
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

        <!-- PAGINATION BERSAMA -->
        <?php if ($total_pages > 1): ?>
        <div class="p-3 border-top bg-light d-flex justify-content-between align-items-center flex-wrap gap-2 small">
            <div class="text-muted">Halaman <?= $page ?> dari <?= $total_pages ?> (<?= number_format($total_filtered) ?> data)</div>
            <ul class="pagination pagination-sm mb-0">
                <?php $qBase = $_GET; $qBase['seg'] = $seg; ?>
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="?<?= http_build_query(array_merge($qBase, ['page' => $page - 1])) ?>">&laquo;</a></li>
                <?php for ($p = max(1, $page - 2); $p <= min($total_pages, $page + 2); $p++): ?>
                    <li class="page-item <?= $p === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= http_build_query(array_merge($qBase, ['page' => $p])) ?>"><?= $p ?></a></li>
                <?php endfor; ?>
                <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>"><a class="page-link" href="?<?= http_build_query(array_merge($qBase, ['page' => $page + 1])) ?>">&raquo;</a></li>
            </ul>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- FORM TERSEMBUNYI UNTUK AKSI INLINE -->
<form method="POST" id="inlineRoleForm" class="d-none">
    <input type="hidden" name="csrf_token" value="<?= su_h($csrf_token) ?>">
    <input type="hidden" name="return_seg" value="<?= su_h($seg) ?>">
    <input type="hidden" name="return_qs" value="<?= su_h($currentQs) ?>">
    <input type="hidden" name="aksi" id="irAksi" value="">
    <input type="hidden" name="id_user" id="irUid" value="0">
    <input type="hidden" name="id_guru" id="irGid" value="0">
    <input type="hidden" name="role_bidang" id="irRole" value="">
</form>

<form method="POST" id="lepasWalasGuruForm" class="d-none">
    <input type="hidden" name="csrf_token" value="<?= su_h($csrf_token) ?>">
    <input type="hidden" name="return_seg" value="guru">
    <input type="hidden" name="return_qs" value="<?= su_h($currentQs) ?>">
    <input type="hidden" name="aksi" value="lepas_walas_guru">
    <input type="hidden" name="id_guru" id="lepasWalasGuruId" value="">
</form>

<!-- MODAL TAMBAH USER STAF -->
<div class="modal fade" id="modalCreateUser" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content rounded-4">
            <input type="hidden" name="csrf_token" value="<?= su_h($csrf_token) ?>">
            <input type="hidden" name="return_seg" value="staf">
            <input type="hidden" name="aksi" value="create_user">
            <div class="modal-header bg-success text-white">
                <h6 class="modal-title fw-bold"><i class="bi bi-person-plus-fill me-1"></i>Tambah User Staf / Non-Guru</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-4"><label class="form-label small fw-bold">Username *</label><input type="text" name="username" class="form-control" required></div>
                    <div class="col-md-4"><label class="form-label small fw-bold">Nama Lengkap *</label><input type="text" name="nama_user" class="form-control" required></div>
                    <div class="col-md-4"><label class="form-label small fw-bold">Password (default: 123456)</label><input type="text" name="password" class="form-control" value="123456"></div>
                </div>
                <label class="form-label small fw-bold">Pilih Role Bidang (Multi-Role)</label>
                <div class="row g-2 border rounded-3 p-2 bg-light">
                    <?php foreach ($bidang_roles as $br): ?>
                    <div class="col-6 col-md-4">
                        <label class="form-check small mb-0">
                            <input type="checkbox" class="form-check-input" name="roles[]" value="<?= su_h($br) ?>">
                            <span class="form-check-label"><?= su_h($role_labels[$br] ?? ucfirst($br)) ?></span>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success btn-sm rounded-pill px-4 fw-bold">Simpan User</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT USER STAF -->
<div class="modal fade" id="modalEditUser" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content rounded-4">
            <input type="hidden" name="csrf_token" value="<?= su_h($csrf_token) ?>">
            <input type="hidden" name="return_seg" value="staf">
            <input type="hidden" name="return_qs" value="<?= su_h($currentQs) ?>">
            <input type="hidden" name="aksi" value="edit_user">
            <input type="hidden" name="id_user" id="euIdUser" value="">
            <div class="modal-header bg-primary text-white">
                <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-1"></i>Edit User &amp; Multi-Role</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-4"><label class="form-label small fw-bold">Username *</label><input type="text" name="username" id="euUsername" class="form-control" required></div>
                    <div class="col-md-4"><label class="form-label small fw-bold">Nama User *</label><input type="text" name="nama_user" id="euNamaUser" class="form-control" required></div>
                    <div class="col-md-4"><label class="form-label small fw-bold">Password Baru (opsional)</label><input type="text" name="password" id="euPassword" class="form-control" placeholder="Kosongkan jika tetap"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Role Utama</label>
                    <select name="primary_role" id="euPrimaryRole" class="form-select form-select-sm">
                        <?php foreach ($available_roles as $ar): if ($ar === 'siswa') continue; ?>
                            <option value="<?= su_h($ar) ?>"><?= su_h($role_labels[$ar] ?? ucfirst($ar)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <label class="form-label small fw-bold">Checklist Role Aktif</label>
                <div class="row g-2 border rounded-3 p-2 bg-light">
                    <?php foreach ($available_roles as $ar): if ($ar === 'siswa') continue; ?>
                    <div class="col-6 col-md-4">
                        <label class="form-check small mb-0">
                            <input type="checkbox" class="form-check-input eu-role-cb" name="roles[]" value="<?= su_h($ar) ?>">
                            <span class="form-check-label"><?= su_h($role_labels[$ar] ?? ucfirst($ar)) ?></span>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm rounded-pill px-4 fw-bold">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL RESET PASSWORD -->
<div class="modal fade" id="modalResetPw" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content rounded-4">
            <input type="hidden" name="csrf_token" value="<?= su_h($csrf_token) ?>">
            <input type="hidden" name="return_seg" value="<?= su_h($seg) ?>">
            <input type="hidden" name="return_qs" value="<?= su_h($currentQs) ?>">
            <input type="hidden" name="aksi" id="rpwAksi" value="reset_password_user">
            <input type="hidden" name="id_user_reset" id="rpwUserId" value="">
            <input type="hidden" name="id_guru_reset" id="rpwGuruId" value="">
            <div class="modal-header bg-warning text-dark">
                <h6 class="modal-title fw-bold"><i class="bi bi-key-fill me-1"></i>Reset / Atur Password Login</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2 small">Target: <strong id="rpwTargetName">-</strong> (<code id="rpwTargetUser">-</code>)</div>
                <label class="form-label small fw-bold">Password Baru</label>
                <input type="text" name="new_password" class="form-control" value="123456" minlength="4" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning text-dark btn-sm rounded-pill px-4 fw-bold">Simpan Password</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL SET / UBAH WALI KELAS -->
<?php if ($seg === 'guru'): ?>
<div class="modal fade" id="modalWalas" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content rounded-4">
            <input type="hidden" name="csrf_token" value="<?= su_h($csrf_token) ?>">
            <input type="hidden" name="return_seg" value="guru">
            <input type="hidden" name="return_qs" value="<?= su_h($currentQs) ?>">
            <input type="hidden" name="aksi" value="save_walas">
            <input type="hidden" name="id_walas" id="wlIdWalas" value="0">
            <div class="modal-header bg-success text-white">
                <h6 class="modal-title fw-bold" id="wlModalTitle"><i class="bi bi-person-badge-fill me-1"></i>Set Wali Kelas</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Pilih Kelas *</label>
                    <select name="id_kelas" id="wlIdKelas" class="form-select" required>
                        <option value="">-- Pilih Kelas --</option>
                        <?php foreach ($all_kelas_opt as $k): ?>
                            <option value="<?= (int)$k['id_kelas'] ?>"><?= su_h($k['nama_kelas']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-bold">Pilih Guru (Wali Kelas) *</label>
                    <select name="id_guru" id="wlIdGuru" class="form-select" required>
                        <option value="">-- Pilih Guru --</option>
                        <?php foreach ($all_guru_opt as $g): ?>
                            <option value="<?= (int)$g['id_guru'] ?>"><?= su_h($g['nama_guru']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success btn-sm rounded-pill px-4 fw-bold">Simpan Wali Kelas</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleCheckboxes(selector, checked) {
    document.querySelectorAll(selector).forEach(cb => { cb.checked = checked; });
}

function submitBulkGuru(type, msg) {
    const selected = document.querySelectorAll('.guru-cb:checked');
    if (!selected.length) { alert('Pilih minimal 1 guru terlebih dahulu.'); return; }
    if (!confirm(msg)) return;
    document.getElementById('bulkGuruType').value = type;
    document.getElementById('bulkGuruForm').submit();
}

function addRoleBidang(uid, gid, selEl) {
    const roleVal = selEl ? selEl.value : '';
    if (!roleVal) return;
    document.getElementById('irAksi').value = 'add_role_bidang';
    document.getElementById('irUid').value  = uid || 0;
    document.getElementById('irGid').value  = gid || 0;
    document.getElementById('irRole').value = roleVal;
    document.getElementById('inlineRoleForm').submit();
}

function removeRoleBidang(uid, roleVal, nama) {
    if (!confirm('Lepas role bidang "' + roleVal + '" dari ' + nama + '?')) return;
    document.getElementById('irAksi').value = 'remove_role_bidang';
    document.getElementById('irUid').value  = uid || 0;
    document.getElementById('irGid').value  = 0;
    document.getElementById('irRole').value = roleVal;
    document.getElementById('inlineRoleForm').submit();
}

function openEditUserModal(u) {
    document.getElementById('euIdUser').value = u.id_user || '';
    document.getElementById('euUsername').value = u.username || '';
    document.getElementById('euNamaUser').value = u.nama_user || '';
    document.getElementById('euPassword').value = '';
    const primSel = document.getElementById('euPrimaryRole');
    if (primSel && u.primary_role) primSel.value = u.primary_role;
    const roles = Array.isArray(u.roles) ? u.roles : [];
    document.querySelectorAll('.eu-role-cb').forEach(cb => { cb.checked = roles.includes(cb.value); });
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEditUser')).show();
}

function openResetUserPwModal(uid, nama, uname) {
    document.getElementById('rpwAksi').value = 'reset_password_user';
    document.getElementById('rpwUserId').value = uid;
    document.getElementById('rpwGuruId').value = '';
    document.getElementById('rpwTargetName').textContent = nama || '-';
    document.getElementById('rpwTargetUser').textContent = uname || '-';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalResetPw')).show();
}

function openResetGuruPwModal(gid, nama, uname) {
    document.getElementById('rpwAksi').value = 'reset_password_guru';
    document.getElementById('rpwUserId').value = '';
    document.getElementById('rpwGuruId').value = gid;
    document.getElementById('rpwTargetName').textContent = nama || '-';
    document.getElementById('rpwTargetUser').textContent = uname || '(akan dibuat otomatis)';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalResetPw')).show();
}

function openWalasModal(idWalas, idKelas, idGuru) {
    const el = document.getElementById('modalWalas');
    if (!el) return;
    document.getElementById('wlIdWalas').value = idWalas || 0;
    document.getElementById('wlIdKelas').value = idKelas || '';
    document.getElementById('wlIdGuru').value  = idGuru || '';
    document.getElementById('wlModalTitle').innerHTML = idWalas > 0
        ? '<i class="bi bi-pencil me-1"></i>Ubah Wali Kelas'
        : '<i class="bi bi-person-badge-fill me-1"></i>Set Wali Kelas';
    bootstrap.Modal.getOrCreateInstance(el).show();
}

function lepasWalasGuru(idGuru, namaGuru) {
    if (!confirm('Lepas status Wali Kelas dari ' + namaGuru + '? Role walas akan dikembalikan ke guru biasa.')) return;
    document.getElementById('lepasWalasGuruId').value = idGuru;
    document.getElementById('lepasWalasGuruForm').submit();
}

function copyLoginInfo(btn) {
    const txt = btn.getAttribute('data-copy') || '';
    if (!txt) return;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(txt).then(() => { btn.innerHTML = '<i class="bi bi-check2 me-1"></i>Tersalin!'; });
    } else {
        prompt('Salin info login berikut:', txt);
    }
}
</script>
</body>
</html>

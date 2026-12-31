<?php
/**
 * Shared bootstrap, otorisasi, dan konteks filter untuk SPA Modular Dashboard Kajur.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../../config/koneksi.php';

if (!function_exists('kajur_bootstrap_context')) {
    function kajur_bootstrap_context(mysqli $conn, bool $isAjax = false): array
    {
        $is_authorized = false;
        $id_guru_login = (int)($_SESSION['id_guru'] ?? 0);
        $user_level    = (string)($_SESSION['level'] ?? '');

        if ($user_level === 'admin') {
            $is_authorized = true;
        } elseif ($id_guru_login > 0) {
            $check_kajur = $conn->prepare("SELECT 1 FROM tb_kajur WHERE id_guru = ? AND status = 'aktif' LIMIT 1");
            if ($check_kajur) {
                $check_kajur->bind_param("i", $id_guru_login);
                $check_kajur->execute();
                $check_kajur->store_result();
                if ($check_kajur->num_rows > 0) {
                    $is_authorized = true;
                }
                $check_kajur->close();
            }
        }

        if (!$is_authorized || !isset($_SESSION['username'])) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(401);
                echo json_encode(['status' => 'unauthorized', 'message' => 'Sesi login berakhir atau tidak memiliki akses Kajur.']);
                exit;
            }
            header("Location: ../../login.php");
            exit;
        }

        $nama_user      = (string)($_SESSION['nama_user'] ?? 'Kajur');
        $is_admin_kajur = ($user_level === 'admin');

        // Daftar jurusan yang boleh diakses
        $jurusan_list = [];
        if ($is_admin_kajur) {
            $jurusan_result = $conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan");
            if ($jurusan_result) {
                while ($j = $jurusan_result->fetch_assoc()) {
                    $jurusan_list[] = $j;
                }
            }
        } else {
            $allowed_jurusan_ids = [];

            $chkCol = @$conn->query("SHOW COLUMNS FROM tb_kajur LIKE 'id_jurusan'");
            if ($chkCol && $chkCol->num_rows > 0) {
                $stKj = $conn->prepare("SELECT DISTINCT id_jurusan FROM tb_kajur WHERE id_guru = ? AND status = 'aktif' AND id_jurusan IS NOT NULL AND id_jurusan > 0");
                if ($stKj) {
                    $stKj->bind_param("i", $id_guru_login);
                    $stKj->execute();
                    $rKj = $stKj->get_result();
                    while ($rk = $rKj->fetch_assoc()) {
                        $allowed_jurusan_ids[(int)$rk['id_jurusan']] = true;
                    }
                    $stKj->close();
                }
            }

            if (empty($allowed_jurusan_ids)) {
                $stGm = @$conn->prepare("
                    SELECT DISTINCT m.id_jurusan
                    FROM guru_mapel gm
                    JOIN mapel m ON gm.id_mapel = m.id_mapel
                    WHERE gm.id_guru = ? AND m.id_jurusan IS NOT NULL AND m.id_jurusan > 0
                ");
                if ($stGm) {
                    $stGm->bind_param("i", $id_guru_login);
                    $stGm->execute();
                    $rGm = $stGm->get_result();
                    while ($rg = $rGm->fetch_assoc()) {
                        $allowed_jurusan_ids[(int)$rg['id_jurusan']] = true;
                    }
                    $stGm->close();
                }
            }

            if (empty($allowed_jurusan_ids)) {
                $fallbackQueries = [
                    "SELECT DISTINCT k.id_jurusan FROM guru_mapel_kelas gmk JOIN tb_kelas k ON gmk.id_kelas = k.id_kelas WHERE gmk.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
                    "SELECT DISTINCT k.id_jurusan FROM tb_walas w JOIN tb_kelas k ON w.id_kelas = k.id_kelas WHERE w.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
                    "SELECT DISTINCT k.id_jurusan FROM guru g JOIN tb_kelas k ON g.id_kelas = k.id_kelas WHERE g.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0"
                ];
                foreach ($fallbackQueries as $fq) {
                    $stF = @$conn->prepare($fq);
                    if ($stF) {
                        $stF->bind_param("i", $id_guru_login);
                        if ($stF->execute()) {
                            $rF = $stF->get_result();
                            while ($rf = $rF->fetch_assoc()) {
                                $allowed_jurusan_ids[(int)$rf['id_jurusan']] = true;
                            }
                        }
                        $stF->close();
                    }
                    if (!empty($allowed_jurusan_ids)) {
                        break;
                    }
                }
            }

            if (!empty($allowed_jurusan_ids)) {
                $inJur = implode(',', array_map('intval', array_keys($allowed_jurusan_ids)));
                $jurusan_result = $conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan WHERE id_jurusan IN ($inJur) ORDER BY nama_jurusan");
                if ($jurusan_result) {
                    while ($j = $jurusan_result->fetch_assoc()) {
                        $jurusan_list[] = $j;
                    }
                }
            }
        }

        $allowed_map = [];
        foreach ($jurusan_list as $j) {
            $allowed_map[(int)$j['id_jurusan']] = (string)$j['nama_jurusan'];
        }

        $requested_jurusan = isset($_REQUEST['pilih_jurusan']) ? (int)$_REQUEST['pilih_jurusan'] : 0;
        if ($requested_jurusan > 0 && isset($allowed_map[$requested_jurusan])) {
            $id_jurusan = $requested_jurusan;
        } elseif (!empty($jurusan_list)) {
            $id_jurusan = (int)$jurusan_list[0]['id_jurusan'];
        } else {
            $id_jurusan = 0;
        }
        $nama_jurusan = $allowed_map[$id_jurusan] ?? '';

        // Range tanggal
        $tgl_mulai_raw   = trim((string)($_REQUEST['tgl_mulai'] ?? date('Y-m-01')));
        $tgl_selesai_raw = trim((string)($_REQUEST['tgl_selesai'] ?? date('Y-m-d')));
        $tgl_mulai   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_mulai_raw) ? $tgl_mulai_raw : date('Y-m-01');
        $tgl_selesai = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_selesai_raw) ? $tgl_selesai_raw : date('Y-m-d');
        if ($tgl_mulai > $tgl_selesai) {
            $tmp = $tgl_mulai;
            $tgl_mulai = $tgl_selesai;
            $tgl_selesai = $tmp;
        }

        $abs_range = isset($_REQUEST['abs_range']) && in_array((string)$_REQUEST['abs_range'], ['30d', 'bulan', 'all'], true)
            ? (string)$_REQUEST['abs_range']
            : '30d';

        // Tahun ajaran aktif
        $tahun_aktif = '';
        if ($rTa = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1")) {
            if ($taRow = $rTa->fetch_assoc()) {
                $tahun_aktif = (string)$taRow['tahun_ajaran'];
            }
        }
        if ($tahun_aktif === '' && ($rTa2 = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC LIMIT 1"))) {
            if ($taRow2 = $rTa2->fetch_assoc()) {
                $tahun_aktif = (string)$taRow2['tahun_ajaran'];
            }
        }

        return [
            'id_guru_login'  => $id_guru_login,
            'user_level'     => $user_level,
            'nama_user'      => $nama_user,
            'is_admin_kajur' => $is_admin_kajur,
            'jurusan_list'   => $jurusan_list,
            'id_jurusan'     => $id_jurusan,
            'nama_jurusan'   => $nama_jurusan,
            'tgl_mulai'      => $tgl_mulai,
            'tgl_selesai'    => $tgl_selesai,
            'abs_range'      => $abs_range,
            'tahun_aktif'    => $tahun_aktif,
            'back_url'       => ($user_level === 'admin') ? '../admin.php' : '../../guru/index.php',
            'back_label'     => ($user_level === 'admin') ? 'Dashboard Admin' : 'Beranda Guru',
        ];
    }
}

if (!function_exists('kajur_ensure_pkl_columns')) {
    function kajur_ensure_pkl_columns(mysqli $conn): string
    {
        try {
            foreach ([
                'nilai_pkl'   => 'DECIMAL(5,2) NULL',
                'catatan_pkl' => 'TEXT NULL',
            ] as $column => $definition) {
                $check_column = $conn->query("SHOW COLUMNS FROM data_pkl LIKE '$column'");
                if (!$check_column) {
                    throw new mysqli_sql_exception($conn->error);
                }
                if ($check_column->num_rows === 0) {
                    if (!$conn->query("ALTER TABLE data_pkl ADD COLUMN `$column` $definition")) {
                        throw new mysqli_sql_exception($conn->error);
                    }
                }
                $check_column->free();
            }
            return '';
        } catch (mysqli_sql_exception $e) {
            return 'Gagal menyiapkan kolom nilai PKL: ' . $e->getMessage();
        }
    }
}

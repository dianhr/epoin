<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';

// Proteksi akses: hanya admin atau guru yang terdaftar sebagai kajur aktif
$is_authorized = false;
$id_guru_login = (int)($_SESSION['id_guru'] ?? 0);
$user_level    = (string)($_SESSION['level'] ?? '');

if ($user_level === 'admin') {
    $is_authorized = true;
} elseif ($id_guru_login > 0) {
    $chk = $conn->prepare("SELECT 1 FROM tb_kajur WHERE id_guru = ? AND status = 'aktif' LIMIT 1");
    if ($chk) {
        $chk->bind_param('i', $id_guru_login);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows > 0) $is_authorized = true;
        $chk->close();
    }
}

if (!$is_authorized || !isset($_SESSION['username'])) {
    header('Location: ../../login.php');
    exit;
}

$nama_user      = (string)($_SESSION['nama_user'] ?? 'Kajur');
$is_admin_kajur = ($user_level === 'admin');
$back_url       = ($user_level === 'admin') ? '../admin.php' : '../../guru/index.php';
$back_label     = ($user_level === 'admin') ? 'Dashboard Admin' : 'Beranda Guru';

function lsp_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// =========================================================================
// 1. PASTIKAN TABEL UJI KOMPETENSI FORMAT LSP TERSEDIA
// =========================================================================
@$conn->query("
    CREATE TABLE IF NOT EXISTS lsp_skema (
        id_skema INT AUTO_INCREMENT PRIMARY KEY,
        id_jurusan INT NOT NULL,
        tahun_pelajaran VARCHAR(20) NOT NULL DEFAULT '',
        kode_skema VARCHAR(80) NOT NULL,
        nama_skema VARCHAR(255) NOT NULL,
        tuk VARCHAR(180) DEFAULT NULL,
        tanggal_uji DATE DEFAULT NULL,
        asesor_nama VARCHAR(150) DEFAULT NULL,
        asesor_met VARCHAR(80) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_lsp_skema_jur (id_jurusan, tahun_pelajaran)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

@$conn->query("
    CREATE TABLE IF NOT EXISTS lsp_unit_kompetensi (
        id_unit INT AUTO_INCREMENT PRIMARY KEY,
        id_skema INT NOT NULL,
        kode_unit VARCHAR(80) NOT NULL,
        judul_unit VARCHAR(255) NOT NULL,
        urutan INT NOT NULL DEFAULT 1,
        INDEX idx_lsp_unit_skema (id_skema, urutan)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

@$conn->query("
    CREATE TABLE IF NOT EXISTS lsp_asesmen_detail (
        id_detail INT AUTO_INCREMENT PRIMARY KEY,
        id_skema INT NOT NULL,
        id_unit INT NOT NULL,
        id_siswa INT NOT NULL,
        status ENUM('K','BK') NOT NULL DEFAULT 'K',
        nilai DECIMAL(5,2) DEFAULT NULL,
        catatan VARCHAR(255) DEFAULT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_lsp_asesmen (id_skema, id_unit, id_siswa),
        INDEX idx_lsp_asesmen_siswa (id_siswa)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// =========================================================================
// 2. RESOLVE JURUSAN YANG BOLEH DIAKSES KAJUR
// =========================================================================
$jurusan_list = [];
if ($is_admin_kajur) {
    if ($jr = $conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan")) {
        while ($j = $jr->fetch_assoc()) $jurusan_list[] = $j;
    }
} else {
    $allowed_jurusan_ids = [];
    $chkCol = @$conn->query("SHOW COLUMNS FROM tb_kajur LIKE 'id_jurusan'");
    if ($chkCol && $chkCol->num_rows > 0) {
        if ($stKj = $conn->prepare("SELECT DISTINCT id_jurusan FROM tb_kajur WHERE id_guru = ? AND status = 'aktif' AND id_jurusan IS NOT NULL AND id_jurusan > 0")) {
            $stKj->bind_param('i', $id_guru_login);
            $stKj->execute();
            $rKj = $stKj->get_result();
            while ($rk = $rKj->fetch_assoc()) $allowed_jurusan_ids[(int)$rk['id_jurusan']] = true;
            $stKj->close();
        }
    }
    if (empty($allowed_jurusan_ids)) {
        if ($stGm = @$conn->prepare("SELECT DISTINCT m.id_jurusan FROM guru_mapel gm JOIN mapel m ON gm.id_mapel = m.id_mapel WHERE gm.id_guru = ? AND m.id_jurusan IS NOT NULL AND m.id_jurusan > 0")) {
            $stGm->bind_param('i', $id_guru_login);
            $stGm->execute();
            $rGm = $stGm->get_result();
            while ($rg = $rGm->fetch_assoc()) $allowed_jurusan_ids[(int)$rg['id_jurusan']] = true;
            $stGm->close();
        }
    }
    if (empty($allowed_jurusan_ids)) {
        foreach ([
            "SELECT DISTINCT k.id_jurusan FROM guru_mapel_kelas gmk JOIN tb_kelas k ON gmk.id_kelas = k.id_kelas WHERE gmk.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
            "SELECT DISTINCT k.id_jurusan FROM tb_walas w JOIN tb_kelas k ON w.id_kelas = k.id_kelas WHERE w.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
            "SELECT DISTINCT k.id_jurusan FROM guru g JOIN tb_kelas k ON g.id_kelas = k.id_kelas WHERE g.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
        ] as $fq) {
            if ($stF = @$conn->prepare($fq)) {
                $stF->bind_param('i', $id_guru_login);
                if ($stF->execute()) {
                    $rF = $stF->get_result();
                    while ($rf = $rF->fetch_assoc()) $allowed_jurusan_ids[(int)$rf['id_jurusan']] = true;
                }
                $stF->close();
            }
            if (!empty($allowed_jurusan_ids)) break;
        }
    }
    if (!empty($allowed_jurusan_ids)) {
        $inJur = implode(',', array_map('intval', array_keys($allowed_jurusan_ids)));
        if ($jr = $conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan WHERE id_jurusan IN ($inJur) ORDER BY nama_jurusan")) {
            while ($j = $jr->fetch_assoc()) $jurusan_list[] = $j;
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

// Tahun Pelajaran aktif
$tahun_aktif = '';
if ($rTa = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1")) {
    if ($taRow = $rTa->fetch_assoc()) $tahun_aktif = (string)$taRow['tahun_ajaran'];
}
if ($tahun_aktif === '') {
    $tahun_aktif = date('Y') . '/' . (date('Y') + 1);
}

$flash_ok  = '';
$flash_err = '';
$selected_skema_id = isset($_REQUEST['id_skema']) ? (int)$_REQUEST['id_skema'] : 0;
$selected_kelas_id = isset($_REQUEST['id_kelas']) ? (int)$_REQUEST['id_kelas'] : 0;

// =========================================================================
// 3. PROSES POST CRUD (SKEMA, UNIT KOMPETENSI, PENILAIAN ASESMEN K/BK)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id_jurusan > 0) {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'simpan_skema') {
        $id_skema   = (int)($_POST['id_skema_edit'] ?? 0);
        $kode_skema = trim((string)($_POST['kode_skema'] ?? ''));
        $nama_skema = trim((string)($_POST['nama_skema'] ?? ''));
        $tp_skema   = trim((string)($_POST['tahun_pelajaran'] ?? $tahun_aktif));
        $tuk        = trim((string)($_POST['tuk'] ?? ''));
        $tgl_uji    = trim((string)($_POST['tanggal_uji'] ?? ''));
        $tgl_uji    = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_uji) ? $tgl_uji : null;
        $asesor_nm  = trim((string)($_POST['asesor_nama'] ?? ''));
        $asesor_met = trim((string)($_POST['asesor_met'] ?? ''));

        if ($kode_skema === '' || $nama_skema === '') {
            $flash_err = 'Kode Skema dan Nama Skema / Klaster LSP wajib diisi.';
        } elseif ($id_skema > 0) {
            $st = $conn->prepare("
                UPDATE lsp_skema
                SET tahun_pelajaran=?, kode_skema=?, nama_skema=?, tuk=?, tanggal_uji=?, asesor_nama=?, asesor_met=?
                WHERE id_skema=? AND id_jurusan=?
            ");
            if ($st) {
                $st->bind_param('sssssssii', $tp_skema, $kode_skema, $nama_skema, $tuk, $tgl_uji, $asesor_nm, $asesor_met, $id_skema, $id_jurusan);
                if ($st->execute()) {
                    $selected_skema_id = $id_skema;
                    $flash_ok = 'Skema sertifikasi LSP berhasil diperbarui.';
                } else {
                    $flash_err = 'Gagal memperbarui skema: ' . $st->error;
                }
                $st->close();
            }
        } else {
            $st = $conn->prepare("
                INSERT INTO lsp_skema (id_jurusan, tahun_pelajaran, kode_skema, nama_skema, tuk, tanggal_uji, asesor_nama, asesor_met)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($st) {
                $st->bind_param('isssssss', $id_jurusan, $tp_skema, $kode_skema, $nama_skema, $tuk, $tgl_uji, $asesor_nm, $asesor_met);
                if ($st->execute()) {
                    $selected_skema_id = (int)$conn->insert_id;
                    $flash_ok = 'Skema sertifikasi LSP baru berhasil ditambahkan.';
                } else {
                    $flash_err = 'Gagal menambah skema: ' . $st->error;
                }
                $st->close();
            }
        }
    } elseif ($action === 'hapus_skema') {
        $id_skema = (int)($_POST['id_skema_del'] ?? 0);
        if ($id_skema > 0) {
            // Pastikan skema milik jurusan ini
            $chk = $conn->prepare("SELECT 1 FROM lsp_skema WHERE id_skema = ? AND id_jurusan = ? LIMIT 1");
            $chk->bind_param('ii', $id_skema, $id_jurusan);
            $chk->execute();
            $own = ($chk->get_result()->num_rows > 0);
            $chk->close();
            if ($own) {
                $conn->query("DELETE FROM lsp_asesmen_detail WHERE id_skema = $id_skema");
                $conn->query("DELETE FROM lsp_unit_kompetensi WHERE id_skema = $id_skema");
                $conn->query("DELETE FROM lsp_skema WHERE id_skema = $id_skema AND id_jurusan = $id_jurusan");
                if ($selected_skema_id === $id_skema) $selected_skema_id = 0;
                $flash_ok = 'Skema LSP beserta unit & asesmennya berhasil dihapus.';
            }
        }
    } elseif ($action === 'tambah_unit') {
        $id_skema   = (int)($_POST['id_skema'] ?? 0);
        $kode_unit  = trim((string)($_POST['kode_unit'] ?? ''));
        $judul_unit = trim((string)($_POST['judul_unit'] ?? ''));
        $urutan     = max(1, (int)($_POST['urutan'] ?? 1));

        // Validasi kepemilikan skema
        $chk = $conn->prepare("SELECT 1 FROM lsp_skema WHERE id_skema = ? AND id_jurusan = ? LIMIT 1");
        $chk->bind_param('ii', $id_skema, $id_jurusan);
        $chk->execute();
        $own = ($chk->get_result()->num_rows > 0);
        $chk->close();

        if (!$own) {
            $flash_err = 'Skema tidak valid untuk jurusan ini.';
        } elseif ($kode_unit === '' || $judul_unit === '') {
            $flash_err = 'Kode Unit dan Judul Unit Kompetensi wajib diisi.';
        } else {
            $st = $conn->prepare("INSERT INTO lsp_unit_kompetensi (id_skema, kode_unit, judul_unit, urutan) VALUES (?, ?, ?, ?)");
            if ($st) {
                $st->bind_param('issi', $id_skema, $kode_unit, $judul_unit, $urutan);
                if ($st->execute()) {
                    $selected_skema_id = $id_skema;
                    $flash_ok = 'Unit kompetensi berhasil ditambahkan.';
                } else {
                    $flash_err = 'Gagal menambah unit kompetensi: ' . $st->error;
                }
                $st->close();
            }
        }
    } elseif ($action === 'hapus_unit') {
        $id_unit  = (int)($_POST['id_unit_del'] ?? 0);
        $id_skema = (int)($_POST['id_skema'] ?? 0);
        $chk = $conn->prepare("SELECT 1 FROM lsp_skema WHERE id_skema = ? AND id_jurusan = ? LIMIT 1");
        $chk->bind_param('ii', $id_skema, $id_jurusan);
        $chk->execute();
        $own = ($chk->get_result()->num_rows > 0);
        $chk->close();
        if ($own && $id_unit > 0) {
            $conn->query("DELETE FROM lsp_asesmen_detail WHERE id_skema = $id_skema AND id_unit = $id_unit");
            $conn->query("DELETE FROM lsp_unit_kompetensi WHERE id_unit = $id_unit AND id_skema = $id_skema");
            $selected_skema_id = $id_skema;
            $flash_ok = 'Unit kompetensi berhasil dihapus.';
        }
    } elseif ($action === 'simpan_asesmen') {
        $id_skema = (int)($_POST['id_skema'] ?? 0);
        $chk = $conn->prepare("SELECT 1 FROM lsp_skema WHERE id_skema = ? AND id_jurusan = ? LIMIT 1");
        $chk->bind_param('ii', $id_skema, $id_jurusan);
        $chk->execute();
        $own = ($chk->get_result()->num_rows > 0);
        $chk->close();

        if (!$own) {
            $flash_err = 'Skema tidak valid untuk jurusan ini.';
        } else {
            $status_post  = is_array($_POST['status_unit'] ?? null) ? $_POST['status_unit'] : [];
            $catatan_post = is_array($_POST['catatan_siswa'] ?? null) ? $_POST['catatan_siswa'] : [];

            // Validasi daftar unit milik skema ini
            $valid_units = [];
            $resU = $conn->query("SELECT id_unit FROM lsp_unit_kompetensi WHERE id_skema = $id_skema");
            if ($resU) {
                while ($ru = $resU->fetch_assoc()) $valid_units[(int)$ru['id_unit']] = true;
            }
            // Validasi daftar siswa milik jurusan ini
            $valid_siswa = [];
            $stSwV = $conn->prepare("SELECT s.id_siswa FROM tb_siswa s JOIN tb_kelas k ON k.id_kelas = s.id_kelas WHERE k.id_jurusan = ?");
            if ($stSwV) {
                $stSwV->bind_param('i', $id_jurusan);
                $stSwV->execute();
                $resSwV = $stSwV->get_result();
                while ($rsv = $resSwV->fetch_assoc()) $valid_siswa[(int)$rsv['id_siswa']] = true;
                $stSwV->close();
            }

            $conn->begin_transaction();
            try {
                $stUp = $conn->prepare("
                    INSERT INTO lsp_asesmen_detail (id_skema, id_unit, id_siswa, status, catatan)
                    VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE status = VALUES(status), catatan = VALUES(catatan), updated_at = CURRENT_TIMESTAMP
                ");
                $stDel = $conn->prepare("DELETE FROM lsp_asesmen_detail WHERE id_skema = ? AND id_unit = ? AND id_siswa = ?");
                if (!$stUp || !$stDel) {
                    throw new RuntimeException($conn->error);
                }

                $savedCount = 0;
                foreach ($status_post as $sidRaw => $unitsArr) {
                    $sid = (int)$sidRaw;
                    if (!isset($valid_siswa[$sid]) || !is_array($unitsArr)) continue;
                    $catatan = trim((string)($catatan_post[$sid] ?? ''));
                    foreach ($unitsArr as $uidRaw => $stVal) {
                        $uid = (int)$uidRaw;
                        if (!isset($valid_units[$uid])) continue;
                        $stClean = strtoupper(trim((string)$stVal));
                        if ($stClean === 'K' || $stClean === 'BK') {
                            $stUp->bind_param('iiiss', $id_skema, $uid, $sid, $stClean, $catatan);
                            if (!$stUp->execute()) throw new RuntimeException($stUp->error);
                            $savedCount++;
                        } else {
                            $stDel->bind_param('iii', $id_skema, $uid, $sid);
                            $stDel->execute();
                        }
                    }
                }
                $stUp->close();
                $stDel->close();
                $conn->commit();
                $selected_skema_id = $id_skema;
                $flash_ok = "Hasil asesmen LSP berhasil disimpan ({$savedCount} entri unit kompetensi).";
            } catch (Throwable $e) {
                $conn->rollback();
                $flash_err = 'Gagal menyimpan hasil asesmen: ' . $e->getMessage();
            }
        }
    }
}

// =========================================================================
// 4. LOAD DATA SKEMA, UNIT, KELAS, SISWA, & HASIL ASESMEN
// =========================================================================
$skema_list = [];
if ($id_jurusan > 0) {
    $stSk = $conn->prepare("
        SELECT s.*,
               (SELECT COUNT(*) FROM lsp_unit_kompetensi u WHERE u.id_skema = s.id_skema) AS jml_unit
        FROM lsp_skema s
        WHERE s.id_jurusan = ?
        ORDER BY s.id_skema DESC
    ");
    if ($stSk) {
        $stSk->bind_param('i', $id_jurusan);
        $stSk->execute();
        $resSk = $stSk->get_result();
        while ($row = $resSk->fetch_assoc()) $skema_list[] = $row;
        $stSk->close();
    }
}

$active_skema = null;
foreach ($skema_list as $sk) {
    if ((int)$sk['id_skema'] === $selected_skema_id) {
        $active_skema = $sk;
        break;
    }
}
if (!$active_skema && !empty($skema_list)) {
    $active_skema = $skema_list[0];
    $selected_skema_id = (int)$active_skema['id_skema'];
}

$unit_list = [];
if ($active_skema) {
    $sidAct = (int)$active_skema['id_skema'];
    if ($resU = $conn->query("SELECT * FROM lsp_unit_kompetensi WHERE id_skema = $sidAct ORDER BY urutan ASC, id_unit ASC")) {
        while ($ru = $resU->fetch_assoc()) $unit_list[] = $ru;
    }
}

// Daftar kelas pada jurusan ini (prioritas kelas XII terlebih dahulu untuk UKK/LSP)
$kelas_jurusan = [];
if ($id_jurusan > 0) {
    $stKj = $conn->prepare("SELECT id_kelas, nama_kelas FROM tb_kelas WHERE id_jurusan = ? ORDER BY nama_kelas DESC");
    if ($stKj) {
        $stKj->bind_param('i', $id_jurusan);
        $stKj->execute();
        $resKj = $stKj->get_result();
        while ($rk = $resKj->fetch_assoc()) $kelas_jurusan[] = $rk;
        $stKj->close();
    }
}
$valid_kelas_ids = [];
foreach ($kelas_jurusan as $kj) $valid_kelas_ids[(int)$kj['id_kelas']] = (string)$kj['nama_kelas'];
if ($selected_kelas_id <= 0 || !isset($valid_kelas_ids[$selected_kelas_id])) {
    $selected_kelas_id = !empty($kelas_jurusan) ? (int)$kelas_jurusan[0]['id_kelas'] : 0;
}
$nama_kelas_aktif = $valid_kelas_ids[$selected_kelas_id] ?? '';

// Daftar siswa pada kelas terpilih
$siswa_list = [];
if ($selected_kelas_id > 0) {
    $stSw = $conn->prepare("SELECT id_siswa, nis, nama_siswa FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa ASC");
    if ($stSw) {
        $stSw->bind_param('i', $selected_kelas_id);
        $stSw->execute();
        $resSw = $stSw->get_result();
        while ($rsw = $resSw->fetch_assoc()) $siswa_list[] = $rsw;
        $stSw->close();
    }
}

// Peta asesmen eksisting: [id_siswa][id_unit] => ['status' => 'K'|'BK', 'catatan' => '...']
$asesmen_map = [];
$catatan_map = [];
if ($active_skema && !empty($siswa_list)) {
    $sidAct = (int)$active_skema['id_skema'];
    $inSw = implode(',', array_map(static fn($s) => (int)$s['id_siswa'], $siswa_list));
    if ($resAs = $conn->query("SELECT id_siswa, id_unit, status, catatan FROM lsp_asesmen_detail WHERE id_skema = $sidAct AND id_siswa IN ($inSw)")) {
        while ($ra = $resAs->fetch_assoc()) {
            $idS = (int)$ra['id_siswa'];
            $idU = (int)$ra['id_unit'];
            $asesmen_map[$idS][$idU] = (string)$ra['status'];
            if (trim((string)($ra['catatan'] ?? '')) !== '') {
                $catatan_map[$idS] = (string)$ra['catatan'];
            }
        }
    }
}

// Hitung Rekomendasi Akhir (K / BK / Belum Diuji) per siswa
$stat_lsp = ['total' => count($siswa_list), 'kompeten' => 0, 'belum_kompeten' => 0, 'belum_diuji' => 0];
$rekomendasi_siswa = [];
$total_unit = count($unit_list);
foreach ($siswa_list as $sw) {
    $sid = (int)$sw['id_siswa'];
    $cntK = 0;
    $cntBK = 0;
    foreach ($unit_list as $u) {
        $stU = $asesmen_map[$sid][(int)$u['id_unit']] ?? '';
        if ($stU === 'K') $cntK++;
        elseif ($stU === 'BK') $cntBK++;
    }
    if ($total_unit === 0 || ($cntK === 0 && $cntBK === 0)) {
        $rek = 'BELUM';
        $stat_lsp['belum_diuji']++;
    } elseif ($cntBK > 0) {
        $rek = 'BK';
        $stat_lsp['belum_kompeten']++;
    } elseif ($cntK === $total_unit) {
        $rek = 'K';
        $stat_lsp['kompeten']++;
    } else {
        $rek = 'BK';
        $stat_lsp['belum_kompeten']++;
    }
    $rekomendasi_siswa[$sid] = ['rek' => $rek, 'k' => $cntK, 'bk' => $cntBK];
}
$persen_kompeten = $stat_lsp['total'] > 0 ? round(($stat_lsp['kompeten'] / $stat_lsp['total']) * 100, 1) : 0;

// =========================================================================
// 5. EXPORT EXCEL FORMAT LSP (.xlsx)
// =========================================================================
if (isset($_GET['export_excel']) && $_GET['export_excel'] === '1' && $active_skema && !empty($siswa_list)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Rekap Uji LSP');

    $sheet->setCellValue('A1', 'REKAPITULASI HASIL UJI KOMPETENSI KEAHLIAN (FORMAT LSP / BNSP)');
    $sheet->setCellValue('A2', 'Program Keahlian: ' . $nama_jurusan . ' | Kelas: ' . $nama_kelas_aktif . ' | TP: ' . ($active_skema['tahun_pelajaran'] ?: $tahun_aktif));
    $sheet->setCellValue('A3', 'Skema: [' . $active_skema['kode_skema'] . '] ' . $active_skema['nama_skema'] . ' | TUK: ' . ($active_skema['tuk'] ?: '-') . ' | Asesor: ' . ($active_skema['asesor_nama'] ?: '-') . ($active_skema['asesor_met'] ? ' (' . $active_skema['asesor_met'] . ')' : ''));

    $headers = ['No', 'NIS', 'Nama Asesi (Siswa)'];
    foreach ($unit_list as $idxU => $u) {
        $headers[] = 'UK ' . ($idxU + 1) . "\n" . $u['kode_unit'];
    }
    $headers[] = 'Rekomendasi (K/BK)';
    $headers[] = 'Catatan Asesor';
    $sheet->fromArray($headers, null, 'A5');

    $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
    $sheet->getStyle("A5:{$lastCol}5")->getFont()->setBold(true);
    $sheet->getStyle("A5:{$lastCol}5")->getAlignment()->setWrapText(true)->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

    $rIdx = 6;
    $noE = 1;
    foreach ($siswa_list as $sw) {
        $sid = (int)$sw['id_siswa'];
        $rowArr = [$noE++, (string)($sw['nis'] ?? ''), (string)$sw['nama_siswa']];
        foreach ($unit_list as $u) {
            $rowArr[] = $asesmen_map[$sid][(int)$u['id_unit']] ?? '-';
        }
        $rek = $rekomendasi_siswa[$sid]['rek'] ?? 'BELUM';
        $rowArr[] = ($rek === 'K') ? 'KOMPETEN (K)' : (($rek === 'BK') ? 'BELUM KOMPETEN (BK)' : 'Belum Diuji');
        $rowArr[] = $catatan_map[$sid] ?? '';
        $sheet->fromArray($rowArr, null, 'A' . $rIdx);
        $rIdx++;
    }

    $safeKls = preg_replace('/[^A-Za-z0-9_-]+/', '_', $nama_kelas_aktif);
    $safeSkm = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$active_skema['kode_skema']);
    $fname = "Rekap_Uji_LSP_{$safeKls}_{$safeSkm}.xlsx";

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Uji Kompetensi (LSP) - <?= lsp_h($nama_jurusan) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <style>
        :root {
            --kj-navy: #04332a;
            --kj-primary: #065f46;
            --kj-gold: #d97706;
            --kj-bg: #f6f7f2;
            --kj-border: #e5e7df;
        }
        body {
            background: var(--kj-bg);
            color: #0f172a;
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            min-height: 100vh;
            overflow-x: hidden;
        }
        .pw-ribbon {
            height: 4px;
            background: linear-gradient(90deg, #065f46 0%, #10b981 35%, #f59e0b 70%, #0284c7 100%);
            position: fixed; top: 0; left: 0; right: 0; z-index: 1060;
        }
        .kj-layout { display: flex; min-height: 100vh; padding-top: 4px; }
        .kj-sidebar {
            width: 268px; flex: 0 0 268px;
            background: linear-gradient(180deg, #04332a 0%, #065f46 62%, #0a4d44 100%);
            color: #ecfdf5; position: fixed; top: 4px; left: 0; bottom: 0; z-index: 1045;
            display: flex; flex-direction: column;
            box-shadow: 4px 0 24px rgba(4, 51, 42, 0.2);
            transition: width .24s ease, transform .25s ease;
        }
        .kj-sb-brand {
            padding: 15px 14px; border-bottom: 1px solid rgba(255,255,255,0.12);
            display: flex; align-items: center; justify-content: space-between; gap: 8px;
        }
        .kj-sb-brand-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .kj-sb-logos { display: inline-flex; align-items: center; gap: 4px; flex-shrink: 0; }
        .kj-sb-logos img { width: 28px; height: 28px; object-fit: contain; background: #fff; border-radius: 50%; padding: 2px; }
        .kj-sb-collapse-btn {
            width: 30px; height: 30px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.22);
            background: rgba(255,255,255,0.1); color: #fff; display: inline-flex; align-items: center; justify-content: center; cursor: pointer;
        }
        .kj-sb-body { flex: 1; overflow-y: auto; padding: 12px 10px 14px; }
        .kj-sb-section-label {
            font-size: 10.5px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase;
            color: rgba(209,250,229,0.65); padding: 10px 12px 4px; white-space: nowrap;
        }
        .kj-sb-link {
            width: 100%; display: flex; align-items: center; gap: 10px;
            padding: 9px 12px; margin-bottom: 3px; border: 0; border-radius: 10px;
            background: transparent; color: #d1fae5; font-size: 13.5px; font-weight: 600;
            text-decoration: none; cursor: pointer; transition: all .16s ease; white-space: nowrap;
        }
        .kj-sb-link i { font-size: 15.5px; width: 20px; text-align: center; flex-shrink: 0; }
        .kj-sb-link:hover { background: rgba(255,255,255,0.12); color: #fff; }
        .kj-sb-link.active {
            background: linear-gradient(90deg, rgba(245,158,11,0.95) 0%, rgba(217,119,6,0.95) 100%);
            color: #04332a !important; font-weight: 700;
        }
        .kj-sb-footer { padding: 10px; border-top: 1px solid rgba(255,255,255,0.12); display: flex; flex-direction: column; gap: 6px; }
        .kj-main { flex: 1; min-width: 0; margin-left: 268px; display: flex; flex-direction: column; transition: margin-left .24s ease; }
        .kj-topbar {
            position: sticky; top: 4px; z-index: 1030;
            background: rgba(255,255,255,0.94); backdrop-filter: blur(8px);
            border-bottom: 1px solid var(--kj-border); padding: 10px 22px;
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
        }
        .kj-wide-wrap { width: 100%; max-width: 1680px; margin: 0 auto; padding: 20px 24px 40px; }
        .kj-sb-overlay { display: none; position: fixed; inset: 0; background: rgba(15,23,42,0.5); z-index: 1040; }
        .kj-sb-overlay.show { display: block; }
        .kj-card { background: #fff; border: 1px solid var(--kj-border); border-radius: 16px; box-shadow: 0 2px 10px rgba(4,51,42,.045); overflow: hidden; }
        .kj-card-header {
            background: linear-gradient(180deg, #ffffff 0%, #fafbf7 100%);
            border-bottom: 1px solid #eef0e8; padding: 14px 20px;
            display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;
        }
        .lsp-hero {
            background: linear-gradient(125deg, #04332a 0%, #065f46 58%, #0f766e 100%);
            color: #fff; border-radius: 18px; padding: 20px 24px; margin-bottom: 18px;
            border: 1px solid rgba(251,191,36,0.3);
        }
        .lsp-select-k { background: #ecfdf5 !important; border-color: #10b981 !important; color: #065f46 !important; font-weight: 700; }
        .lsp-select-bk { background: #fef2f2 !important; border-color: #ef4444 !important; color: #b91c1c !important; font-weight: 700; }
        @media (min-width: 992px) {
            body.kj-sb-collapsed .kj-sidebar { width: 76px; flex-basis: 76px; }
            body.kj-sb-collapsed .kj-main { margin-left: 76px; }
            body.kj-sb-collapsed .kj-sb-brand { justify-content: center; padding: 14px 8px; }
            body.kj-sb-collapsed .kj-sb-brand-left,
            body.kj-sb-collapsed .kj-sb-section-label,
            body.kj-sb-collapsed .kj-sb-link span { display: none; }
            body.kj-sb-collapsed .kj-sb-link { justify-content: center; padding: 10px 8px; }
        }
        @media (max-width: 991.98px) {
            .kj-sidebar { transform: translateX(-100%); }
            .kj-sidebar.open { transform: translateX(0); }
            .kj-main { margin-left: 0 !important; }
            .kj-wide-wrap { padding: 14px 12px 32px; }
        }
        @media print {
            .no-print, .kj-sidebar, .kj-topbar, .pw-ribbon { display: none !important; }
            .kj-main { margin-left: 0 !important; }
            body { background: #fff !important; }
            .kj-card { border: 1px solid #cbd5e1 !important; box-shadow: none !important; }
        }
    </style>
</head>
<body>
<div class="pw-ribbon no-print"></div>
<div class="kj-sb-overlay no-print" id="kjSbOverlay" onclick="toggleKjSidebar(false)"></div>

<div class="kj-layout">
    <!-- SIDEBAR KAJUR -->
    <aside class="kj-sidebar no-print" id="kjSidebar">
        <div class="kj-sb-brand">
            <div class="kj-sb-brand-left">
                <span class="kj-sb-logos">
                    <img src="../../assets/jabar.png" alt="Jabar" onerror="this.style.display='none'">
                    <img src="../../assets/logo.png" alt="SMK" onerror="this.style.display='none'">
                </span>
                <div class="lh-sm text-truncate">
                    <div class="fw-bold text-white" style="font-size:0.95rem;">Portal Kajur</div>
                    <small style="font-size:0.65rem; color:#fde68a; letter-spacing:0.06em; font-weight:700;">UJI KOMPETENSI LSP</small>
                </div>
            </div>
            <button type="button" class="kj-sb-collapse-btn d-none d-lg-inline-flex" onclick="toggleKjDesktopSidebar()" title="Kecilkan Sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
        </div>

        <nav class="kj-sb-body">
            <div class="kj-sb-section-label">Menu Kajur</div>
            <a class="kj-sb-link" href="index.php?pilih_jurusan=<?= (int)$id_jurusan ?>" title="Beranda Kajur">
                <i class="bi bi-house-door-fill"></i><span>Beranda Kajur</span>
            </a>
            <a class="kj-sb-link active" href="uji_kompetensi.php?pilih_jurusan=<?= (int)$id_jurusan ?>" title="Uji Kompetensi (LSP)">
                <i class="bi bi-patch-check-fill"></i><span>Uji Kompetensi (LSP)</span>
            </a>
            <a class="kj-sb-link" href="monitoring_evaluasi.php?id_jurusan=<?= (int)$id_jurusan ?>" title="Monitoring Evaluasi">
                <i class="bi bi-broadcast"></i><span>Monitoring Evaluasi</span>
            </a>
        </nav>

        <div class="kj-sb-footer">
            <a href="<?= lsp_h($back_url) ?>" class="kj-sb-link" style="background:rgba(255,255,255,0.08);" title="<?= lsp_h($back_label) ?>">
                <i class="bi bi-arrow-left-circle"></i><span><?= lsp_h($back_label) ?></span>
            </a>
            <a href="../../logout.php" class="kj-sb-link" style="background:rgba(220,38,38,0.28); color:#fecaca;" onclick="return confirm('Yakin ingin keluar?')" title="Keluar">
                <i class="bi bi-box-arrow-right"></i><span>Keluar</span>
            </a>
        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <div class="kj-main">
        <header class="kj-topbar no-print">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button type="button" class="btn btn-sm btn-outline-success" onclick="handleKjSidebarToggle()" title="Buka / Tutup Sidebar">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="min-w-0">
                    <div class="fw-bold text-dark text-truncate" style="font-size:0.96rem;">Manajemen Uji Kompetensi (Format LSP / BNSP)</div>
                    <div class="small text-muted text-truncate" style="font-size:0.75rem;">
                        <?= lsp_h($nama_jurusan ?: 'Semua Jurusan') ?> &bull; TA <?= lsp_h($tahun_aktif) ?>
                    </div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if (count($jurusan_list) > 1): ?>
                <form method="GET" class="d-flex align-items-center gap-1">
                    <select name="pilih_jurusan" class="form-select form-select-sm rounded-pill" onchange="this.form.submit()">
                        <?php foreach ($jurusan_list as $j): ?>
                            <option value="<?= (int)$j['id_jurusan'] ?>" <?= (int)$j['id_jurusan'] === $id_jurusan ? 'selected' : '' ?>>
                                <?= lsp_h($j['nama_jurusan']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <?php endif; ?>
                <span class="badge bg-success-subtle text-success rounded-pill px-3 py-2 d-none d-md-inline-block">
                    <i class="bi bi-person-circle me-1"></i><?= lsp_h($nama_user) ?>
                </span>
            </div>
        </header>

        <div class="kj-wide-wrap">
            <!-- Hero -->
            <div class="lsp-hero no-print">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <span class="badge bg-warning text-dark rounded-pill mb-2 px-3">LSP-P1 SMK &bull; Format BNSP (FR.AK.02)</span>
                        <h4 class="fw-bold mb-1">Manajemen Uji Kompetensi Keahlian (Format LSP)</h4>
                        <div class="small opacity-75">
                            Kelola Skema Sertifikasi, Unit Kompetensi (SKKNI), Asesor (MET), dan Rekomendasi Kompeten (<strong>K</strong>) / Belum Kompeten (<strong>BK</strong>) per Asesi.
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-warning text-dark fw-bold rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalSkema" onclick="openModalSkemaNew()">
                            <i class="bi bi-plus-circle me-1"></i>Tambah Skema LSP
                        </button>
                        <?php if ($active_skema && !empty($siswa_list)): ?>
                        <a href="cetak_sertifikat_ukk.php?id_skema=<?= (int)$selected_skema_id ?>&id_kelas=<?= (int)$selected_kelas_id ?>" target="_blank" class="btn btn-light text-success fw-bold rounded-pill px-3">
                            <i class="bi bi-award-fill me-1"></i>Cetak Sertifikat UKK (<?= $stat_lsp['kompeten'] ?>)
                        </a>
                        <a href="?pilih_jurusan=<?= (int)$id_jurusan ?>&id_skema=<?= (int)$selected_skema_id ?>&id_kelas=<?= (int)$selected_kelas_id ?>&export_excel=1" class="btn btn-outline-light fw-semibold rounded-pill px-3">
                            <i class="bi bi-file-earmark-excel me-1"></i>Export Excel
                        </a>
                        <button type="button" class="btn btn-outline-light fw-semibold rounded-pill px-3" onclick="window.print()">
                            <i class="bi bi-printer me-1"></i>Cetak Rekap
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if ($flash_ok !== ''): ?>
                <div class="alert alert-success alert-dismissible fade show rounded-3 no-print">
                    <i class="bi bi-check-circle-fill me-2"></i><?= lsp_h($flash_ok) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if ($flash_err !== ''): ?>
                <div class="alert alert-danger alert-dismissible fade show rounded-3 no-print">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?= lsp_h($flash_err) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- 1. PILIH SKEMA & UNIT KOMPETENSI -->
            <div class="row g-3 mb-4 no-print">
                <div class="col-lg-5">
                    <div class="kj-card h-100">
                        <div class="kj-card-header">
                            <h6 class="mb-0 fw-bold text-success"><i class="bi bi-award-fill me-2"></i>Daftar Skema Sertifikasi (<?= count($skema_list) ?>)</h6>
                            <button type="button" class="btn btn-sm btn-success rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalSkema" onclick="openModalSkemaNew()">
                                <i class="bi bi-plus-lg me-1"></i>Baru
                            </button>
                        </div>
                        <div class="p-3">
                            <?php if (empty($skema_list)): ?>
                                <div class="text-center text-muted py-4 small">
                                    Belum ada skema sertifikasi LSP untuk jurusan <strong><?= lsp_h($nama_jurusan) ?></strong>.<br>
                                    Klik tombol <strong>Tambah Skema LSP</strong> untuk memulai.
                                </div>
                            <?php else: ?>
                                <div class="d-flex flex-column gap-2">
                                    <?php foreach ($skema_list as $sk):
                                        $isAct = ((int)$sk['id_skema'] === $selected_skema_id);
                                    ?>
                                    <div class="border rounded-3 p-2 px-3 <?= $isAct ? 'border-success bg-success-subtle bg-opacity-25' : 'bg-white' ?>">
                                        <div class="d-flex justify-content-between align-items-start gap-2">
                                            <a href="?pilih_jurusan=<?= (int)$id_jurusan ?>&id_skema=<?= (int)$sk['id_skema'] ?>&id_kelas=<?= (int)$selected_kelas_id ?>" class="text-decoration-none text-dark flex-grow-1">
                                                <div class="d-flex align-items-center gap-2 mb-1">
                                                    <span class="badge <?= $isAct ? 'bg-success' : 'bg-secondary' ?>"><?= lsp_h($sk['kode_skema']) ?></span>
                                                    <span class="badge bg-light text-dark border"><?= (int)$sk['jml_unit'] ?> Unit</span>
                                                    <span class="small text-muted"><?= lsp_h($sk['tahun_pelajaran']) ?></span>
                                                </div>
                                                <div class="fw-bold small"><?= lsp_h($sk['nama_skema']) ?></div>
                                                <div class="text-muted" style="font-size:0.75rem;">
                                                    TUK: <?= lsp_h($sk['tuk'] ?: '-') ?> &bull;
                                                    Asesor: <?= lsp_h($sk['asesor_nama'] ?: '-') ?><?= !empty($sk['asesor_met']) ? ' (' . lsp_h($sk['asesor_met']) . ')' : '' ?>
                                                </div>
                                            </a>
                                            <div class="d-flex gap-1">
                                                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2"
                                                        data-skema="<?= lsp_h(json_encode($sk)) ?>"
                                                        onclick="openModalSkemaEdit(this)" title="Edit Skema">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <form method="POST" onsubmit="return confirm('Hapus skema ini beserta seluruh unit & data asesmennya?')">
                                                    <input type="hidden" name="action" value="hapus_skema">
                                                    <input type="hidden" name="pilih_jurusan" value="<?= (int)$id_jurusan ?>">
                                                    <input type="hidden" name="id_skema_del" value="<?= (int)$sk['id_skema'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Hapus Skema">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- UNIT KOMPETENSI (SKKNI) UNTUK SKEMA AKTIF -->
                <div class="col-lg-7">
                    <div class="kj-card h-100">
                        <div class="kj-card-header">
                            <div>
                                <h6 class="mb-0 fw-bold text-success"><i class="bi bi-list-check me-2"></i>Unit Kompetensi (SKKNI)</h6>
                                <?php if ($active_skema): ?>
                                    <div class="small text-muted">Skema aktif: <strong><?= lsp_h($active_skema['kode_skema']) ?></strong> &mdash; <?= lsp_h($active_skema['nama_skema']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="p-3">
                            <?php if (!$active_skema): ?>
                                <div class="text-center text-muted py-4 small">Pilih atau tambahkan skema LSP terlebih dahulu.</div>
                            <?php else: ?>
                                <form method="POST" class="row g-2 mb-3">
                                    <input type="hidden" name="action" value="tambah_unit">
                                    <input type="hidden" name="pilih_jurusan" value="<?= (int)$id_jurusan ?>">
                                    <input type="hidden" name="id_skema" value="<?= (int)$selected_skema_id ?>">
                                    <input type="hidden" name="id_kelas" value="<?= (int)$selected_kelas_id ?>">
                                    <div class="col-sm-3">
                                        <input type="text" name="kode_unit" class="form-control form-control-sm" placeholder="Kode Unit (mis. C.26...)" required>
                                    </div>
                                    <div class="col-sm-6">
                                        <input type="text" name="judul_unit" class="form-control form-control-sm" placeholder="Judul Unit Kompetensi..." required>
                                    </div>
                                    <div class="col-sm-1">
                                        <input type="number" name="urutan" class="form-control form-control-sm" value="<?= count($unit_list) + 1 ?>" min="1" title="Urutan">
                                    </div>
                                    <div class="col-sm-2">
                                        <button type="submit" class="btn btn-success btn-sm w-100 fw-semibold">
                                            <i class="bi bi-plus-lg"></i> Unit
                                        </button>
                                    </div>
                                </form>

                                <?php if (empty($unit_list)): ?>
                                    <div class="alert alert-light border text-muted small mb-0">
                                        Belum ada Unit Kompetensi pada skema ini. Tambahkan minimal 1 Unit Kompetensi agar tabel penilaian LSP (K/BK) bisa diisi.
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive rounded-3 border">
                                        <table class="table table-sm table-hover align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width:55px;" class="text-center">UK</th>
                                                    <th style="width:170px;">Kode Unit</th>
                                                    <th>Judul Unit Kompetensi</th>
                                                    <th style="width:60px;" class="text-center">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($unit_list as $idxU => $u): ?>
                                                <tr>
                                                    <td class="text-center fw-bold text-success">UK <?= $idxU + 1 ?></td>
                                                    <td class="font-monospace small fw-semibold"><?= lsp_h($u['kode_unit']) ?></td>
                                                    <td class="small"><?= lsp_h($u['judul_unit']) ?></td>
                                                    <td class="text-center">
                                                        <form method="POST" onsubmit="return confirm('Hapus unit kompetensi ini?')">
                                                            <input type="hidden" name="action" value="hapus_unit">
                                                            <input type="hidden" name="pilih_jurusan" value="<?= (int)$id_jurusan ?>">
                                                            <input type="hidden" name="id_skema" value="<?= (int)$selected_skema_id ?>">
                                                            <input type="hidden" name="id_kelas" value="<?= (int)$selected_kelas_id ?>">
                                                            <input type="hidden" name="id_unit_del" value="<?= (int)$u['id_unit'] ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2"><i class="bi bi-x-lg"></i></button>
                                                        </form>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. PENILAIAN ASESMEN ASESI FORMAT LSP (K / BK) -->
            <?php if ($active_skema): ?>
            <div class="kj-card">
                <div class="kj-card-header">
                    <div>
                        <h5 class="mb-0 fw-bold text-success">
                            <i class="bi bi-clipboard2-check-fill me-2"></i>Lembar Penilaian &amp; Rekomendasi Asesmen LSP (FR.AK.02)
                        </h5>
                        <div class="small text-muted">
                            Skema: <strong><?= lsp_h($active_skema['kode_skema']) ?> &mdash; <?= lsp_h($active_skema['nama_skema']) ?></strong>
                            | TUK: <?= lsp_h($active_skema['tuk'] ?: '-') ?>
                            | Tanggal: <?= !empty($active_skema['tanggal_uji']) ? date('d/m/Y', strtotime($active_skema['tanggal_uji'])) : '-' ?>
                            | Asesor: <?= lsp_h($active_skema['asesor_nama'] ?: '-') ?><?= !empty($active_skema['asesor_met']) ? ' (' . lsp_h($active_skema['asesor_met']) . ')' : '' ?>
                        </div>
                    </div>
                    <form method="GET" class="d-flex flex-wrap align-items-center gap-2 no-print">
                        <input type="hidden" name="pilih_jurusan" value="<?= (int)$id_jurusan ?>">
                        <input type="hidden" name="id_skema" value="<?= (int)$selected_skema_id ?>">
                        <label class="small fw-semibold text-muted mb-0">Kelas:</label>
                        <select name="id_kelas" class="form-select form-select-sm rounded-pill" style="width:auto;" onchange="this.form.submit()">
                            <?php foreach ($kelas_jurusan as $kj): ?>
                                <option value="<?= (int)$kj['id_kelas'] ?>" <?= (int)$kj['id_kelas'] === $selected_kelas_id ? 'selected' : '' ?>>
                                    <?= lsp_h($kj['nama_kelas']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>

                <div class="p-3">
                    <!-- Ringkasan Statistik K / BK -->
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-3">
                            <div class="border rounded-3 p-2 px-3 bg-light">
                                <div class="small text-muted">Total Asesi (<?= lsp_h($nama_kelas_aktif) ?>)</div>
                                <div class="fs-5 fw-bold text-dark"><?= $stat_lsp['total'] ?> Siswa</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="border rounded-3 p-2 px-3 bg-success-subtle bg-opacity-25">
                                <div class="small text-success fw-semibold">Kompeten (K)</div>
                                <div class="fs-5 fw-bold text-success"><?= $stat_lsp['kompeten'] ?> <span class="small fw-normal">(<?= $persen_kompeten ?>%)</span></div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="border rounded-3 p-2 px-3 bg-danger-subtle bg-opacity-25">
                                <div class="small text-danger fw-semibold">Belum Kompeten (BK)</div>
                                <div class="fs-5 fw-bold text-danger"><?= $stat_lsp['belum_kompeten'] ?></div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="border rounded-3 p-2 px-3 bg-secondary-subtle bg-opacity-25">
                                <div class="small text-secondary fw-semibold">Belum Diuji</div>
                                <div class="fs-5 fw-bold text-secondary"><?= $stat_lsp['belum_diuji'] ?></div>
                            </div>
                        </div>
                    </div>

                    <?php if (empty($unit_list)): ?>
                        <div class="alert alert-warning mb-0 small">
                            Tambahkan minimal satu <strong>Unit Kompetensi (SKKNI)</strong> pada panel di atas terlebih dahulu untuk mengisi penilaian K/BK asesi.
                        </div>
                    <?php elseif (empty($siswa_list)): ?>
                        <div class="alert alert-info mb-0 small">Tidak ada siswa pada kelas ini.</div>
                    <?php else: ?>
                        <form method="POST">
                            <input type="hidden" name="action" value="simpan_asesmen">
                            <input type="hidden" name="pilih_jurusan" value="<?= (int)$id_jurusan ?>">
                            <input type="hidden" name="id_skema" value="<?= (int)$selected_skema_id ?>">
                            <input type="hidden" name="id_kelas" value="<?= (int)$selected_kelas_id ?>">

                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 no-print">
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3" onclick="setAllLspStatus('K')">
                                        <i class="bi bi-check2-all me-1"></i>Set Semua Kompeten (K)
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="setAllLspStatus('')">
                                        <i class="bi bi-eraser me-1"></i>Kosongkan Semua
                                    </button>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm fw-bold rounded-pill px-4">
                                    <i class="bi bi-save me-1"></i>Simpan Hasil Asesmen LSP
                                </button>
                            </div>

                            <div class="table-responsive rounded-3 border">
                                <table class="table table-bordered table-hover align-middle mb-0" style="font-size:0.86rem;">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width:45px;" class="text-center">No</th>
                                            <th style="min-width:210px;">Nama Asesi / NIS</th>
                                            <?php foreach ($unit_list as $idxU => $u): ?>
                                                <th class="text-center" style="min-width:92px;" title="<?= lsp_h($u['kode_unit'] . ' - ' . $u['judul_unit']) ?>">
                                                    <div>UK <?= $idxU + 1 ?></div>
                                                    <div class="text-muted fw-normal" style="font-size:0.7rem;"><?= lsp_h($u['kode_unit']) ?></div>
                                                </th>
                                            <?php endforeach; ?>
                                            <th class="text-center" style="min-width:130px;">Rekomendasi</th>
                                            <th style="min-width:170px;">Catatan Asesor</th>
                                            <th class="text-center no-print" style="width:110px;">Sertifikat</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $noS = 1; foreach ($siswa_list as $sw):
                                            $sid = (int)$sw['id_siswa'];
                                            $rek = $rekomendasi_siswa[$sid]['rek'] ?? 'BELUM';
                                        ?>
                                        <tr>
                                            <td class="text-center text-muted"><?= $noS++ ?></td>
                                            <td>
                                                <div class="fw-bold text-dark"><?= lsp_h($sw['nama_siswa']) ?></div>
                                                <div class="small text-muted">NIS: <?= lsp_h($sw['nis'] ?: '-') ?></div>
                                            </td>
                                            <?php foreach ($unit_list as $u):
                                                $uid = (int)$u['id_unit'];
                                                $curSt = $asesmen_map[$sid][$uid] ?? '';
                                                $selCls = $curSt === 'K' ? 'lsp-select-k' : ($curSt === 'BK' ? 'lsp-select-bk' : '');
                                            ?>
                                            <td class="text-center p-1">
                                                <select name="status_unit[<?= $sid ?>][<?= $uid ?>]"
                                                        class="form-select form-select-sm text-center lsp-unit-select <?= $selCls ?>"
                                                        onchange="styleLspSelect(this)">
                                                    <option value="">-</option>
                                                    <option value="K" <?= $curSt === 'K' ? 'selected' : '' ?>>K</option>
                                                    <option value="BK" <?= $curSt === 'BK' ? 'selected' : '' ?>>BK</option>
                                                </select>
                                            </td>
                                            <?php endforeach; ?>
                                            <td class="text-center">
                                                <?php if ($rek === 'K'): ?>
                                                    <span class="badge bg-success rounded-pill px-3 py-2">KOMPETEN (K)</span>
                                                <?php elseif ($rek === 'BK'): ?>
                                                    <span class="badge bg-danger rounded-pill px-3 py-2">BELUM KOMPETEN (BK)</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary rounded-pill px-3 py-2">Belum Diuji</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-1">
                                                <input type="text" name="catatan_siswa[<?= $sid ?>]" class="form-control form-control-sm"
                                                       value="<?= lsp_h($catatan_map[$sid] ?? '') ?>" placeholder="Catatan / tindak lanjut...">
                                            </td>
                                            <td class="text-center no-print">
                                                <?php if ($rek === 'K'): ?>
                                                    <a href="cetak_sertifikat_ukk.php?id_skema=<?= (int)$selected_skema_id ?>&id_siswa=<?= $sid ?>&id_kelas=<?= (int)$selected_kelas_id ?>"
                                                       target="_blank"
                                                       class="btn btn-sm btn-outline-success rounded-pill px-2 text-nowrap"
                                                       title="Cetak Sertifikat UKK (LSP)">
                                                        <i class="bi bi-award-fill me-1"></i>Cetak
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted small">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <div class="d-flex justify-content-end mt-3 no-print">
                                <button type="submit" class="btn btn-primary fw-bold rounded-pill px-4">
                                    <i class="bi bi-save me-1"></i>Simpan Hasil Asesmen LSP
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Tambah / Edit Skema LSP -->
<div class="modal fade" id="modalSkema" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content rounded-4">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="modalSkemaTitle"><i class="bi bi-patch-check-fill text-success me-2"></i>Tambah Skema Sertifikasi LSP</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="action" value="simpan_skema">
                <input type="hidden" name="pilih_jurusan" value="<?= (int)$id_jurusan ?>">
                <input type="hidden" name="id_kelas" value="<?= (int)$selected_kelas_id ?>">
                <input type="hidden" name="id_skema_edit" id="f_id_skema" value="0">

                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Kode Skema *</label>
                        <input type="text" name="kode_skema" id="f_kode_skema" class="form-control form-control-sm" placeholder="Contoh: SKM/LSP-P1/001" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Tahun Pelajaran</label>
                        <input type="text" name="tahun_pelajaran" id="f_tp_skema" class="form-control form-control-sm" value="<?= lsp_h($tahun_aktif) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Nama Skema / Klaster Sertifikasi *</label>
                        <input type="text" name="nama_skema" id="f_nama_skema" class="form-control form-control-sm" placeholder="Contoh: KKNI Level II Kompetensi Keahlian ..." required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold">Tempat Uji Kompetensi (TUK)</label>
                        <input type="text" name="tuk" id="f_tuk" class="form-control form-control-sm" placeholder="Contoh: TUK Sewaktu Lab / Bengkel ...">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Tanggal Pelaksanaan</label>
                        <input type="date" name="tanggal_uji" id="f_tgl_uji" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold">Nama Asesor Penguji</label>
                        <input type="text" name="asesor_nama" id="f_asesor_nama" class="form-control form-control-sm" placeholder="Nama lengkap asesor">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">No. Reg MET Asesor</label>
                        <input type="text" name="asesor_met" id="f_asesor_met" class="form-control form-control-sm" placeholder="MET.000.XXXXXX">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success fw-bold rounded-pill px-4"><i class="bi bi-save me-1"></i>Simpan Skema</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleKjSidebar(force) {
    const sb = document.getElementById('kjSidebar');
    const ov = document.getElementById('kjSbOverlay');
    if (!sb) return;
    const willOpen = typeof force === 'boolean' ? force : !sb.classList.contains('open');
    sb.classList.toggle('open', willOpen);
    if (ov) ov.classList.toggle('show', willOpen);
}
function toggleKjDesktopSidebar(forceCollapsed) {
    const willCollapse = typeof forceCollapsed === 'boolean'
        ? forceCollapsed
        : !document.body.classList.contains('kj-sb-collapsed');
    document.body.classList.toggle('kj-sb-collapsed', willCollapse);
    try { localStorage.setItem('kj_sb_collapsed', willCollapse ? '1' : '0'); } catch (e) {}
}
function handleKjSidebarToggle() {
    if (window.innerWidth >= 992) toggleKjDesktopSidebar();
    else toggleKjSidebar();
}
(function () {
    try {
        if (window.innerWidth >= 992 && localStorage.getItem('kj_sb_collapsed') === '1') {
            document.body.classList.add('kj-sb-collapsed');
        }
    } catch (e) {}
})();

function openModalSkemaNew() {
    document.getElementById('modalSkemaTitle').innerHTML = '<i class="bi bi-patch-check-fill text-success me-2"></i>Tambah Skema Sertifikasi LSP';
    document.getElementById('f_id_skema').value = 0;
    document.getElementById('f_kode_skema').value = '';
    document.getElementById('f_nama_skema').value = '';
    document.getElementById('f_tp_skema').value = <?= json_encode($tahun_aktif) ?>;
    document.getElementById('f_tuk').value = '';
    document.getElementById('f_tgl_uji').value = '';
    document.getElementById('f_asesor_nama').value = '';
    document.getElementById('f_asesor_met').value = '';
}

function openModalSkemaEdit(btn) {
    const d = JSON.parse(btn.getAttribute('data-skema') || '{}');
    document.getElementById('modalSkemaTitle').innerHTML = '<i class="bi bi-pencil-square text-primary me-2"></i>Edit Skema Sertifikasi LSP';
    document.getElementById('f_id_skema').value = d.id_skema || 0;
    document.getElementById('f_kode_skema').value = d.kode_skema || '';
    document.getElementById('f_nama_skema').value = d.nama_skema || '';
    document.getElementById('f_tp_skema').value = d.tahun_pelajaran || '';
    document.getElementById('f_tuk').value = d.tuk || '';
    document.getElementById('f_tgl_uji').value = d.tanggal_uji || '';
    document.getElementById('f_asesor_nama').value = d.asesor_nama || '';
    document.getElementById('f_asesor_met').value = d.asesor_met || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalSkema')).show();
}

function styleLspSelect(sel) {
    sel.classList.remove('lsp-select-k', 'lsp-select-bk');
    if (sel.value === 'K') sel.classList.add('lsp-select-k');
    else if (sel.value === 'BK') sel.classList.add('lsp-select-bk');
}

function setAllLspStatus(val) {
    document.querySelectorAll('.lsp-unit-select').forEach(sel => {
        sel.value = val;
        styleLspSelect(sel);
    });
}
</script>
</body>
</html>

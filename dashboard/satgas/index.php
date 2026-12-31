<?php
session_start();
include '../../config/koneksi.php';
include __DIR__ . '/_init.php';

satgas_ensure_tables($conn);

$level = strtolower(trim((string)($_SESSION['level'] ?? '')));
$is_manager = in_array($level, ['admin', 'bk', 'kesiswaan', 'wakasek_kesiswaan', 'wakasek kesiswaan', 'waka_kesiswaan'], true);
$id_siswa_login = (int)($_SESSION['siswa_id'] ?? $_SESSION['id_siswa'] ?? 0);
$satgas_member = $id_siswa_login > 0 ? satgas_is_student_member($conn, $id_siswa_login) : null;

if (!$is_manager && !$satgas_member) {
    header('Location: ../../login.php');
    exit;
}

$nama_aktor = $is_manager
    ? (trim((string)($_SESSION['nama_user'] ?? ucfirst($level))) . ' (' . strtoupper($level) . ')')
    : (trim((string)($_SESSION['nama_siswa'] ?? 'Anggota Satgas')) . ' (' . ($satgas_member['jabatan'] ?? 'Satgas') . ')');

$back_url = $level === 'admin'
    ? '../admin.php'
    : ($level === 'bk'
        ? '../bp/index.php'
        : (in_array($level, ['kesiswaan', 'wakasek_kesiswaan', 'wakasek kesiswaan', 'waka_kesiswaan'], true)
            ? '../kesiswaan/index.php'
            : '../../pages/osis/dashboard.php'));

$today = date('Y-m-d');
$flash_msg = '';
$flash_type = 'success';
$active_tab = isset($_GET['tab']) ? trim((string)$_GET['tab']) : 'catat';
if (!in_array($active_tab, ['catat', 'riwayat', 'anggota'], true)) {
    $active_tab = 'catat';
}
if ($active_tab === 'anggota' && !$is_manager) {
    $active_tab = 'catat';
}

// =================================================================
// PROSES POST
// =================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'catat_pelanggaran') {
        $active_tab = 'catat';
        $id_pelanggar = (int)($_POST['id_siswa_pelanggar'] ?? 0);
        $tanggal = trim((string)($_POST['tanggal'] ?? $today));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal = $today;
        }
        $waktu = trim((string)($_POST['waktu'] ?? date('H:i')));
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $waktu)) {
            $waktu = date('H:i:s');
        } elseif (strlen($waktu) === 5) {
            $waktu .= ':00';
        }
        $lokasi = trim((string)($_POST['lokasi'] ?? ''));
        $catatan = trim((string)($_POST['catatan_kejadian'] ?? ''));
        $foto_b64 = trim((string)($_POST['foto_bukti_base64'] ?? ''));

        // Kumpulkan multi-item pelanggaran (keterangan_item[] & poin_item[])
        $ket_items = isset($_POST['keterangan_item']) && is_array($_POST['keterangan_item']) ? $_POST['keterangan_item'] : [];
        $poin_items = isset($_POST['poin_item']) && is_array($_POST['poin_item']) ? $_POST['poin_item'] : [];
        $valid_items = [];
        foreach ($ket_items as $idx => $kv) {
            $kc = trim((string)$kv);
            $pc = max(0, (int)($poin_items[$idx] ?? 0));
            if ($kc !== '') {
                // Untuk siswa Satgas, bobot wajib mengikuti pedoman resmi Kesiswaan
                if (!$is_manager) {
                    $pc = satgas_resolve_bobot($conn, $kc, $pc);
                }
                $valid_items[] = ['keterangan' => $kc, 'poin' => $pc];
            }
        }
        // Fallback single input jika dipanggil form lama
        if (empty($valid_items) && trim((string)($_POST['keterangan'] ?? '')) !== '') {
            $valid_items[] = [
                'keterangan' => trim((string)$_POST['keterangan']),
                'poin' => max(0, (int)($_POST['poin'] ?? 0)),
            ];
        }

        if ($id_pelanggar <= 0 || empty($valid_items)) {
            $flash_msg = 'Siswa pelanggar dan minimal 1 item jenis pelanggaran wajib diisi.';
            $flash_type = 'danger';
        } elseif ($lokasi === '') {
            $flash_msg = 'Tempat / lokasi kejadian wajib diisi.';
            $flash_type = 'danger';
        } elseif (!$is_manager && $foto_b64 === '') {
            $flash_msg = 'Foto bukti wajib diambil langsung melalui kamera HP.';
            $flash_type = 'danger';
        } elseif (!$is_manager && $id_pelanggar === $id_siswa_login) {
            $flash_msg = 'Anda tidak dapat mencatat pelanggaran untuk diri sendiri.';
            $flash_type = 'danger';
        } else {
            $upload = satgas_save_bukti_photo($foto_b64, $id_pelanggar, dirname(__DIR__, 2));
            if (!$upload['ok']) {
                $flash_msg = $upload['error'];
                $flash_type = 'danger';
            } else {
                $foto_path = $upload['path'];
                $conn->begin_transaction();
                try {
                    $id_satgas_pencatat = $is_manager ? 0 : $id_siswa_login;
                    $status_ver = $is_manager ? 'terverifikasi' : 'tercatat';
                    $ver_oleh = $is_manager ? $nama_aktor : null;
                    $ver_at = $is_manager ? date('Y-m-d H:i:s') : null;
                    $total_poin_added = 0;

                    $stP = $conn->prepare("INSERT INTO poin (id_siswa, keterangan, poin, tanggal) VALUES (?, ?, ?, ?)");
                    $stL = $conn->prepare("
                        INSERT INTO satgas_pelanggaran
                            (id_poin, id_siswa_pelanggar, id_siswa_satgas, nama_pencatat, keterangan, poin, tanggal, waktu, lokasi, catatan_kejadian, foto_bukti, status_verifikasi, verifikasi_oleh, verifikasi_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    if (!$stP || !$stL) {
                        throw new Exception('Gagal mempersiapkan penyimpanan pelanggaran.');
                    }

                    foreach ($valid_items as $it) {
                        $ket_poin = '[Satgas] ' . $it['keterangan'];
                        $p_val = (int)$it['poin'];
                        $stP->bind_param('isis', $id_pelanggar, $ket_poin, $p_val, $tanggal);
                        if (!$stP->execute()) {
                            throw new Exception($stP->error);
                        }
                        $new_id_poin = (int)$conn->insert_id;

                        $stL->bind_param(
                            'iiississssssss',
                            $new_id_poin,
                            $id_pelanggar,
                            $id_satgas_pencatat,
                            $nama_aktor,
                            $it['keterangan'],
                            $p_val,
                            $tanggal,
                            $waktu,
                            $lokasi,
                            $catatan,
                            $foto_path,
                            $status_ver,
                            $ver_oleh,
                            $ver_at
                        );
                        if (!$stL->execute()) {
                            throw new Exception($stL->error);
                        }
                        $total_poin_added += $p_val;
                    }
                    $stP->close();
                    $stL->close();

                    if ($total_poin_added > 0) {
                        $stU = $conn->prepare("UPDATE tb_siswa SET catatan_pelanggaran = COALESCE(catatan_pelanggaran, 0) + ? WHERE id_siswa = ?");
                        if ($stU) {
                            $stU->bind_param('ii', $total_poin_added, $id_pelanggar);
                            $stU->execute();
                            $stU->close();
                        }
                    }

                    $conn->commit();
                    $flash_msg = count($valid_items) . ' item pelanggaran (Total +' . $total_poin_added . ' poin) berhasil dicatat oleh Satgas dan langsung masuk ke sistem poin.';
                    $flash_type = 'success';
                } catch (Exception $e) {
                    $conn->rollback();
                    $flash_msg = 'Gagal menyimpan pencatatan pelanggaran: ' . $e->getMessage();
                    $flash_type = 'danger';
                }
            }
        }
    } elseif ($action === 'tambah_anggota' && $is_manager) {
        $active_tab = 'anggota';
        $id_calon = (int)($_POST['id_siswa_satgas'] ?? 0);
        $jabatan = trim((string)($_POST['jabatan'] ?? 'Anggota Satgas'));
        if ($jabatan === '') $jabatan = 'Anggota Satgas';
        $regu = trim((string)($_POST['regu'] ?? ''));

        if ($id_calon <= 0) {
            $flash_msg = 'Silakan pilih siswa yang akan diberi tugas tambahan Satgas.';
            $flash_type = 'danger';
        } else {
            $diangkat_oleh = trim((string)($_SESSION['nama_user'] ?? strtoupper($level)));
            $stAdd = $conn->prepare("
                INSERT INTO satgas_anggota (id_siswa, jabatan, regu, status, diangkat_oleh)
                VALUES (?, ?, ?, 'aktif', ?)
                ON DUPLICATE KEY UPDATE
                    jabatan = VALUES(jabatan),
                    regu = VALUES(regu),
                    status = 'aktif',
                    diangkat_oleh = VALUES(diangkat_oleh)
            ");
            if ($stAdd) {
                $stAdd->bind_param('isss', $id_calon, $jabatan, $regu, $diangkat_oleh);
                if ($stAdd->execute()) {
                    $flash_msg = 'Siswa berhasil ditetapkan sebagai Anggota Satgas Kedisiplinan. Menu Satgas otomatis aktif di akun siswa tersebut.';
                    $flash_type = 'success';
                } else {
                    $flash_msg = 'Gagal menambahkan anggota Satgas: ' . $stAdd->error;
                    $flash_type = 'danger';
                }
                $stAdd->close();
            }
        }
    } elseif ($action === 'toggle_anggota' && $is_manager) {
        $active_tab = 'anggota';
        $id_sat = (int)($_POST['id_satgas'] ?? 0);
        $new_st = ($_POST['new_status'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';
        if ($id_sat > 0) {
            $stT = $conn->prepare("UPDATE satgas_anggota SET status = ? WHERE id_satgas = ?");
            if ($stT) {
                $stT->bind_param('si', $new_st, $id_sat);
                $stT->execute();
                $stT->close();
                $flash_msg = 'Status anggota Satgas berhasil diperbarui menjadi ' . strtoupper($new_st) . '.';
                $flash_type = 'success';
            }
        }
    } elseif ($action === 'hapus_anggota' && $is_manager) {
        $active_tab = 'anggota';
        $id_sat = (int)($_POST['id_satgas'] ?? 0);
        if ($id_sat > 0) {
            $stD = $conn->prepare("DELETE FROM satgas_anggota WHERE id_satgas = ?");
            if ($stD) {
                $stD->bind_param('i', $id_sat);
                $stD->execute();
                $stD->close();
                $flash_msg = 'Anggota Satgas berhasil dihapus dari daftar tugas tambahan.';
                $flash_type = 'success';
            }
        }
    }
}

// =================================================================
// AMBIL DATA PENDUKUNG (PEDOMAN JENIS PELANGGARAN KESISWAAN, KELAS, KPI, RIWAYAT, ANGGOTA)
// =================================================================
$master_poin = satgas_get_master_pelanggaran($conn);

$daftar_kelas = [];
$res_kls = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
if ($res_kls) {
    while ($r = $res_kls->fetch_assoc()) {
        $daftar_kelas[] = $r;
    }
}

// KPI
$kpi_hari_ini = 0;
$kpi_total = 0;
$kpi_menunggu = 0;
$kpi_anggota_aktif = 0;

$res_kpi = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN tanggal = '" . $conn->real_escape_string($today) . "' AND status_verifikasi != 'dibatalkan' THEN 1 ELSE 0 END) AS hari_ini,
        SUM(CASE WHEN status_verifikasi = 'tercatat' THEN 1 ELSE 0 END) AS menunggu
    FROM satgas_pelanggaran
");
if ($res_kpi && $rk = $res_kpi->fetch_assoc()) {
    $kpi_total = (int)($rk['total'] ?? 0);
    $kpi_hari_ini = (int)($rk['hari_ini'] ?? 0);
    $kpi_menunggu = (int)($rk['menunggu'] ?? 0);
}
$res_ka = $conn->query("SELECT COUNT(*) AS total FROM satgas_anggota WHERE status = 'aktif'");
if ($res_ka && $rka = $res_ka->fetch_assoc()) {
    $kpi_anggota_aktif = (int)($rka['total'] ?? 0);
}

// Riwayat pencatatan pelanggaran Satgas
$riwayat_logs = [];
$sql_logs = "
    SELECT sp.*, s.nama_siswa AS nama_pelanggar, s.nis AS nis_pelanggar, k.nama_kelas AS kelas_pelanggar
    FROM satgas_pelanggaran sp
    LEFT JOIN tb_siswa s ON s.id_siswa = sp.id_siswa_pelanggar
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
";
if (!$is_manager) {
    $sql_logs .= " WHERE sp.id_siswa_satgas = " . (int)$id_siswa_login;
}
$sql_logs .= " ORDER BY sp.tanggal DESC, sp.id_log DESC LIMIT 150";
$res_logs = $conn->query($sql_logs);
if ($res_logs) {
    while ($rl = $res_logs->fetch_assoc()) {
        $riwayat_logs[] = $rl;
    }
}

// Daftar anggota Satgas (khusus manager)
$daftar_anggota = [];
if ($is_manager) {
    $res_ag = $conn->query("
        SELECT sa.*, s.nama_siswa, s.nis, k.nama_kelas, j.nama_jurusan,
               (SELECT COUNT(*) FROM satgas_pelanggaran sp WHERE sp.id_siswa_satgas = sa.id_siswa AND sp.status_verifikasi != 'dibatalkan') AS total_catat
        FROM satgas_anggota sa
        LEFT JOIN tb_siswa s ON s.id_siswa = sa.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
        ORDER BY sa.status ASC, k.nama_kelas ASC, s.nama_siswa ASC
    ");
    if ($res_ag) {
        while ($ra = $res_ag->fetch_assoc()) {
            $daftar_anggota[] = $ra;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Satgas Kedisiplinan Sekolah — Gapura Pancawaluya</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --sg-forest: #053d2e;
            --sg-emerald: #065f46;
            --sg-teal: #0f766e;
            --sg-gold: #d97706;
            --sg-cream: #f6f7f2;
            --sg-border: #dfe7e1;
        }
        body {
            background:
                radial-gradient(circle at 0% 0%, rgba(16, 185, 129, 0.08), transparent 36%),
                radial-gradient(circle at 100% 0%, rgba(245, 158, 11, 0.08), transparent 32%),
                var(--sg-cream);
            font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, sans-serif;
            color: #142822;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .pw-ribbon {
            height: 4px;
            background: linear-gradient(90deg, #065f46 0%, #10b981 35%, #f59e0b 70%, #0284c7 100%);
        }
        .sg-nav {
            background: rgba(255,255,255,0.95);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--sg-border);
        }
        .sg-wrap {
            max-width: 1360px;
            width: 100%;
            margin: 0 auto;
            padding: 22px 18px 40px;
            flex: 1;
        }
        .sg-hero {
            position: relative;
            overflow: hidden;
            background: linear-gradient(125deg, #043326 0%, #065f46 52%, #0f766e 100%);
            color: #fff;
            border-radius: 22px;
            padding: 26px 28px;
            margin-bottom: 22px;
            box-shadow: 0 16px 36px rgba(5, 61, 46, 0.18);
        }
        .sg-hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background: radial-gradient(circle at 88% 20%, rgba(251, 191, 36, 0.25), transparent 35%);
            pointer-events: none;
        }
        .sg-hero-inner {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .sg-badge {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 5px 12px; border-radius: 999px;
            background: rgba(251, 191, 36, 0.2);
            border: 1px solid rgba(251, 191, 36, 0.45);
            color: #fde68a; font-size: 0.74rem; font-weight: 700;
            letter-spacing: 0.05em; text-transform: uppercase; margin-bottom: 8px;
        }
        .sg-kpi {
            background: #fff;
            border: 1px solid var(--sg-border);
            border-top: 3px solid var(--sg-emerald);
            border-radius: 16px;
            padding: 16px 18px;
            height: 100%;
            box-shadow: 0 6px 18px rgba(6, 78, 59, 0.04);
        }
        .sg-kpi.gold { border-top-color: #f59e0b; }
        .sg-kpi.red { border-top-color: #dc2626; }
        .sg-kpi.blue { border-top-color: #0284c7; }
        .sg-tabs { border-bottom: 0; gap: 8px; margin-bottom: 18px; }
        .sg-tabs .nav-link {
            background: #fff;
            border: 1px solid var(--sg-border);
            border-radius: 13px;
            color: #2c4742;
            font-weight: 700;
            font-size: 0.9rem;
            padding: 10px 16px;
            display: inline-flex; align-items: center; gap: 8px;
        }
        .sg-tabs .nav-link.active {
            background: linear-gradient(125deg, #065f46, #0f766e);
            border-color: #065f46;
            color: #fff;
            box-shadow: 0 8px 18px rgba(6, 95, 70, 0.22);
        }
        .sg-panel {
            background: #fff;
            border: 1px solid var(--sg-border);
            border-radius: 18px;
            box-shadow: 0 8px 24px rgba(6, 78, 59, 0.045);
            overflow: hidden;
        }
        .sg-panel-head {
            background: #fafbf8;
            padding: 15px 20px;
            border-bottom: 1px solid #e9efe9;
            display: flex; align-items: center; justify-content: space-between;
            gap: 12px; flex-wrap: wrap;
        }
        .sg-panel-head h5 { margin: 0; font-size: 1rem; font-weight: 800; color: var(--sg-forest); }
        .siswa-result-box {
            max-height: 220px;
            overflow-y: auto;
            border: 1px solid #d7e5de;
            border-radius: 12px;
            background: #fcfffd;
        }
        .siswa-pick-item {
            padding: 9px 13px;
            border-bottom: 1px solid #edf3ef;
            cursor: pointer;
            display: flex; justify-content: space-between; align-items: center; gap: 8px;
            font-size: 0.88rem;
            transition: background 0.15s;
        }
        .siswa-pick-item:last-child { border-bottom: 0; }
        .siswa-pick-item:hover { background: #e8f7f1; }
        .siswa-pick-item.selected { background: #d1fae5; font-weight: 700; color: #065f46; }
        .sg-thumb {
            width: 52px; height: 52px; object-fit: cover; border-radius: 9px;
            border: 1.5px solid #cde2da; cursor: pointer;
        }
        /* Card Pelaporan Pelanggaran — Mobile-First Clean UI */
        .sg-report-card {
            background: #ffffff;
            border: 1px solid #d5e6df;
            border-radius: 20px;
            padding: 20px;
            box-shadow: 0 12px 30px rgba(6, 78, 59, 0.08);
        }
        .sg-student-strip {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 8px;
            padding: 18px 14px 16px;
            border-radius: 16px;
            background: linear-gradient(180deg, #eff8f4 0%, #ffffff 100%);
            border: 1px solid #d7ebe3;
            margin-bottom: 18px;
            overflow: hidden;
        }
        .sg-student-name {
            width: 100%;
            font-size: 1.05rem;
            font-weight: 800;
            color: #102a24;
            line-height: 1.35;
            white-space: normal;
            word-break: break-word;
            overflow-wrap: anywhere;
            margin: 0;
        }
        .sg-student-meta {
            width: 100%;
            font-size: 0.82rem;
            color: #5b706a;
            line-height: 1.4;
            white-space: normal;
            word-break: break-word;
            overflow-wrap: anywhere;
        }
        .sg-section-box {
            background: #f9fbfa;
            border: 1px solid #e2ede8;
            border-radius: 16px;
            padding: 14px;
            margin-bottom: 16px;
        }
        .sg-cam-box {
            background: linear-gradient(180deg, #f4faf7 0%, #ffffff 100%);
            border: 1.5px dashed #86c5b5;
            border-radius: 16px;
            padding: 16px 14px;
            text-align: center;
            margin-bottom: 16px;
        }
        .portal-item-row {
            background: #ffffff !important;
            border: 1px solid #dfece6 !important;
            border-radius: 13px !important;
            padding: 10px !important;
            margin: 0 !important;
        }
        @media (max-width: 640px) {
            .sg-wrap { padding: 14px 12px 32px; }
            .sg-hero { padding: 18px 16px; border-radius: 18px; margin-bottom: 14px; }
            .sg-hero h1 { font-size: 1.15rem !important; }
            .sg-hero p { font-size: 0.82rem; }
            .sg-tabs { flex-wrap: nowrap; overflow-x: auto; padding-bottom: 4px; }
            .sg-tabs .nav-link { white-space: nowrap; font-size: 0.83rem; padding: 9px 13px; }
            .sg-panel-head { padding: 13px 14px; }
            .sg-report-card { padding: 14px; border-radius: 16px; }
            .sg-student-strip { padding: 12px; gap: 11px; }
            .sg-section-box { padding: 12px; border-radius: 14px; }
            .sg-cam-box { padding: 14px 12px; }
        }
    </style>
</head>
<body>
<div class="pw-ribbon"></div>
<nav class="navbar navbar-light sg-nav sticky-top">
    <div class="container-fluid px-3 px-lg-4">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold text-success" href="index.php">
            <img src="../../assets/logo.png" alt="Logo" height="30" onerror="this.style.display='none'">
            <span>SATGAS KEDISIPLINAN</span>
        </a>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-success-subtle text-success border border-success-subtle d-none d-sm-inline-block px-3 py-2 rounded-pill">
                <i class="bi bi-shield-fill-check me-1"></i><?= htmlspecialchars($nama_aktor) ?>
            </span>
            <a href="<?= htmlspecialchars($back_url) ?>" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold">
                <i class="bi bi-arrow-left me-1"></i>Kembali
            </a>
        </div>
    </div>
</nav>

<main class="sg-wrap">
    <section class="sg-hero">
        <div class="sg-hero-inner">
            <div>
                <div class="sg-badge"><i class="bi bi-shield-lock-fill"></i> Ekstrakurikuler Satgas &bull; Penegak Kedisiplinan Sekolah</div>
                <h1 class="h3 fw-bold mb-1">Portal Tugas Tambahan Satgas Kedisiplinan</h1>
                <p class="mb-0 opacity-75" style="max-width:680px;">
                    Pengamanan lingkungan sekolah, penegakan tata tertib, dan pencatatan pelanggaran siswa yang terintegrasi langsung dengan sistem poin BK &amp; Wali Kelas.
                </p>
            </div>
            <?php if ($satgas_member): ?>
                <div class="p-3 rounded-4" style="background:rgba(255,255,255,0.12); border:1px solid rgba(255,255,255,0.22);">
                    <div class="small text-warning fw-bold">TUGAS TAMBAHAN AKTIF</div>
                    <div class="fw-bold"><?= htmlspecialchars($satgas_member['jabatan']) ?></div>
                    <?php if (!empty($satgas_member['regu'])): ?>
                        <div class="small opacity-75">Regu/Seksi: <?= htmlspecialchars($satgas_member['regu']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($flash_msg !== ''): ?>
        <div class="alert alert-<?= $flash_type === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show rounded-3 shadow-sm">
            <i class="bi <?= $flash_type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>
            <?= htmlspecialchars($flash_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($is_manager): ?>
    <!-- KPI CARDS (KHUSUS ADMIN / BK / KESISWAAN) -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="sg-kpi red">
                <div class="small text-muted fw-bold text-uppercase">Pelanggaran Hari Ini</div>
                <div class="fs-3 fw-bold text-danger mt-1"><?= number_format($kpi_hari_ini) ?></div>
                <div class="small text-muted"><?= date('d M Y') ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="sg-kpi">
                <div class="small text-muted fw-bold text-uppercase">Total Laporan Satgas</div>
                <div class="fs-3 fw-bold text-success mt-1"><?= number_format($kpi_total) ?></div>
                <div class="small text-muted">Terhubung ke tabel poin</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="sg-kpi gold">
                <div class="small text-muted fw-bold text-uppercase">Menunggu Verifikasi</div>
                <div class="fs-3 fw-bold text-warning mt-1"><?= number_format($kpi_menunggu) ?></div>
                <div class="small text-muted">Review Admin / BK</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="sg-kpi blue">
                <div class="small text-muted fw-bold text-uppercase">Anggota Satgas Aktif</div>
                <div class="fs-3 fw-bold text-primary mt-1"><?= number_format($kpi_anggota_aktif) ?></div>
                <div class="small text-muted">Siswa bertugas</div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- TABS -->
    <ul class="nav nav-tabs sg-tabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'catat' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-catat" type="button">
                <i class="bi bi-journal-plus"></i> Catat Pelanggaran Siswa
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'riwayat' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-riwayat" type="button">
                <i class="bi bi-clipboard2-check"></i> Riwayat Pencatatan
                <span class="badge bg-light text-dark rounded-pill"><?= count($riwayat_logs) ?></span>
            </button>
        </li>
        <?php if ($is_manager): ?>
        <li class="nav-item">
            <button class="nav-link <?= $active_tab === 'anggota' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-anggota" type="button">
                <i class="bi bi-people-fill"></i> Kelola Anggota Satgas
                <span class="badge bg-light text-dark rounded-pill"><?= $kpi_anggota_aktif ?></span>
            </button>
        </li>
        <?php endif; ?>
    </ul>

    <div class="tab-content">
        <!-- TAB 1: CATAT PELANGGARAN SISWA -->
        <div class="tab-pane fade <?= $active_tab === 'catat' ? 'show active' : '' ?>" id="tab-catat">
            <div class="sg-panel">
                <div class="sg-panel-head">
                    <div>
                        <h5><i class="bi bi-shield-exclamation text-danger me-2"></i>Form Pencatatan Pelanggaran Tata Tertib</h5>
                        <small class="text-muted">Pencatatan ini otomatis masuk ke poin siswa dan dapat diverifikasi oleh Guru BK / Admin.</small>
                    </div>
                </div>
                <div class="p-4">
                    <!-- Langkah 1: Cari & Pilih Siswa Pelanggar -->
                    <div class="mb-3">
                        <label class="form-label fw-bold">Cari &amp; Pilih Siswa yang Melanggar <span class="text-danger">*</span></label>
                        <div class="row g-2 mb-2">
                            <div class="col-md-4">
                                <select id="filterKelasPelanggar" class="form-select">
                                    <option value="0">Semua Kelas</option>
                                    <?php foreach ($daftar_kelas as $k): ?>
                                        <option value="<?= (int)$k['id_kelas'] ?>"><?= htmlspecialchars($k['nama_kelas']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-8">
                                <div class="input-group">
                                    <input type="search" id="cariPelanggarInput" class="form-control" placeholder="Ketik nama siswa atau NIS lalu pilih dari daftar...">
                                    <button type="button" class="btn btn-success" onclick="cariSiswaUntuk('pelanggar')"><i class="bi bi-search me-1"></i>Cari</button>
                                </div>
                            </div>
                        </div>
                        <div id="hasilPelanggarBox" class="siswa-result-box d-none"></div>
                    </div>

                    <!-- CARD FORM PELANGGARAN SISWA (MUNCUL SAAT SISWA DIPILIH) -->
                    <form method="POST" id="formCatatPelanggaran" class="d-none sg-report-card">
                        <input type="hidden" name="action" value="catat_pelanggaran">
                        <input type="hidden" name="id_siswa_pelanggar" id="id_siswa_pelanggar">
                        <input type="hidden" name="foto_bukti_base64" id="foto_bukti_base64">

                        <!-- 1. FOTO & IDENTITAS SISWA (VERTIKAL: FOTO DI ATAS, IDENTITAS DI BAWAH) -->
                        <div class="sg-student-strip">
                            <div id="portalFotoSiswaWrap" class="mb-1"></div>
                            <span class="badge bg-danger-subtle text-danger rounded-pill px-3 py-1" style="font-size:0.7rem; letter-spacing:0.04em;">SISWA PELANGGAR</span>
                            <h6 class="sg-student-name" id="portalNamaSiswa">-</h6>
                            <div class="sg-student-meta" id="portalMetaSiswa">-</div>
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 mt-1" onclick="resetPelanggarPortal()">
                                <i class="bi bi-arrow-repeat me-1"></i>Ganti Siswa
                            </button>
                        </div>

                        <!-- 2. TANGGAL & 3. TEMPAT -->
                        <div class="sg-section-box">
                            <div class="row g-2">
                                <div class="col-6 col-md-4">
                                    <label class="form-label small fw-bold mb-1" for="inputTanggal">Tanggal <span class="text-danger">*</span></label>
                                    <input type="date" class="form-control form-control-sm" id="inputTanggal" name="tanggal" value="<?= htmlspecialchars($today) ?>" max="<?= htmlspecialchars($today) ?>" required>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label small fw-bold mb-1" for="inputWaktu">Waktu</label>
                                    <input type="time" class="form-control form-control-sm" id="inputWaktu" name="waktu" value="<?= date('H:i') ?>">
                                </div>
                                <div class="col-12 col-md-5">
                                    <label class="form-label small fw-bold mb-1" for="inputLokasi">Tempat / Lokasi <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control form-control-sm" id="inputLokasi" name="lokasi" required placeholder="Gerbang Utama / Kantin / Koridor">
                                </div>
                            </div>
                        </div>

                        <!-- 4. JENIS PELANGGARAN (+ TAMBAH ITEM) & 5. BOBOT -->
                        <div class="sg-section-box">
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                                <label class="form-label small fw-bold mb-0 text-success">Jenis Pelanggaran &amp; Bobot <span class="text-danger">*</span></label>
                                <span class="badge bg-danger rounded-pill px-3 py-1" id="portalTotalBobot">Total Bobot: 5 Poin</span>
                            </div>
                            <div id="portalItemsContainer" class="d-grid gap-2 mb-2"></div>
                            <button type="button" class="btn btn-sm btn-outline-success rounded-pill w-100 fw-bold" onclick="tambahItemPortal()">
                                <i class="bi bi-plus-circle-fill me-1"></i>Tambah Item Pelanggaran
                            </button>
                        </div>

                        <!-- 6. FOTO BUKTI (WAJIB CAPTURE KAMERA HP + RESIZE KOMPRES KECIL) -->
                        <div class="sg-cam-box">
                            <div class="small fw-bold text-success mb-2">
                                <i class="bi bi-camera-fill me-1"></i>Foto Bukti <span class="text-danger">* (Wajib Kamera HP)</span>
                            </div>
                            <div class="d-flex justify-content-center flex-wrap gap-2 mb-2">
                                <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold" id="pBtnOpenCam" onclick="togglePortalCam()">
                                    <i class="bi bi-camera-video me-1"></i>Buka Kamera HP
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 d-none" id="pBtnSwitchCam" onclick="switchPortalCam()">
                                    <i class="bi bi-arrow-left-right me-1"></i>Ganti
                                </button>
                                <button type="button" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3 d-none" id="pBtnSnapCam" onclick="snapPortalCam()">
                                    <i class="bi bi-camera-fill me-1"></i>Jepret Foto
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 d-none" id="pBtnRetakeCam" onclick="retakePortalCam()">
                                    <i class="bi bi-arrow-repeat me-1"></i>Ulangi
                                </button>
                            </div>
                            <video id="pCamVideo" autoplay playsinline muted class="d-none rounded-3 bg-dark mx-auto my-2" style="width:100%; max-width:340px;"></video>
                            <canvas id="pCamCanvas" class="d-none"></canvas>
                            <img id="pCamPreview" class="d-none rounded-3 border border-success mx-auto mt-2 shadow-sm" style="max-height:220px; max-width:100%; object-fit:cover;" alt="Preview Bukti">
                            <div id="pCamHint" class="text-muted mt-2" style="font-size:0.75rem;">
                                Kamera langsung saja (tanpa galeri). Otomatis di-resize &amp; kompres kecil (&le; 100 KB).
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold mb-1" for="inputCatatan">Catatan Kronologi (Opsional)</label>
                            <textarea class="form-control form-control-sm" id="inputCatatan" name="catatan_kejadian" rows="2" placeholder="Catatan singkat kejadian di lapangan..."></textarea>
                        </div>

                        <button type="submit" class="btn btn-success py-2 px-4 rounded-pill fw-bold w-100 shadow-sm">
                            <i class="bi bi-send-check-fill me-2"></i>Simpan Laporan Pelanggaran
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- TAB 2: RIWAYAT PENCATATAN -->
        <div class="tab-pane fade <?= $active_tab === 'riwayat' ? 'show active' : '' ?>" id="tab-riwayat">
            <div class="sg-panel">
                <div class="sg-panel-head">
                    <div>
                        <h5><i class="bi bi-list-ul text-success me-2"></i>Riwayat Pelanggaran Dicatat Satgas</h5>
                        <small class="text-muted"><?= $is_manager ? 'Seluruh laporan pelanggaran dari anggota Satgas.' : 'Laporan pelanggaran yang Anda catat.' ?></small>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <input type="date" id="filterLogTgl" class="form-control form-control-sm" style="width:auto;">
                        <input type="search" id="filterLogCari" class="form-control form-control-sm" style="width:220px;" placeholder="Cari siswa / pelanggaran...">
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tabelRiwayatSatgas">
                        <thead class="table-light small text-uppercase">
                            <tr>
                                <th>Tanggal &amp; Jam</th>
                                <th>Siswa Pelanggar</th>
                                <th>Pelanggaran &amp; Poin</th>
                                <th>Lokasi &amp; Kronologi</th>
                                <th>Bukti</th>
                                <th>Pencatat</th>
                                <th>Status</th>
                                <?php if ($is_manager): ?><th class="text-center">Verifikasi</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($riwayat_logs)): ?>
                                <tr><td colspan="<?= $is_manager ? 8 : 7 ?>" class="text-center text-muted py-4">Belum ada pencatatan pelanggaran oleh Satgas.</td></tr>
                            <?php else: ?>
                                <?php foreach ($riwayat_logs as $lg):
                                    $st = $lg['status_verifikasi'];
                                    $st_cls = $st === 'terverifikasi' ? 'success' : ($st === 'dibatalkan' ? 'secondary' : 'warning');
                                ?>
                                <tr data-tgl="<?= htmlspecialchars($lg['tanggal']) ?>">
                                    <td class="text-nowrap small">
                                        <strong><?= date('d M Y', strtotime($lg['tanggal'])) ?></strong><br>
                                        <span class="text-muted"><?= !empty($lg['waktu']) ? substr($lg['waktu'], 0, 5) . ' WIB' : '-' ?></span>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($lg['nama_pelanggar'] ?? '-') ?></strong>
                                        <div class="small text-muted"><?= htmlspecialchars($lg['kelas_pelanggar'] ?? '-') ?></div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold"><?= htmlspecialchars($lg['keterangan']) ?></div>
                                        <span class="badge bg-danger rounded-pill">+<?= (int)$lg['poin'] ?> Poin</span>
                                    </td>
                                    <td class="small" style="max-width:240px;">
                                        <?php if (!empty($lg['lokasi'])): ?>
                                            <div><i class="bi bi-geo-alt text-danger me-1"></i><?= htmlspecialchars($lg['lokasi']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($lg['catatan_kejadian'])): ?>
                                            <div class="text-muted"><?= htmlspecialchars($lg['catatan_kejadian']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($lg['foto_bukti'])): ?>
                                            <img src="../../<?= htmlspecialchars($lg['foto_bukti']) ?>" class="sg-thumb" alt="Bukti"
                                                 onclick="previewBukti('../../<?= htmlspecialchars($lg['foto_bukti'], ENT_QUOTES) ?>', '<?= htmlspecialchars(($lg['nama_pelanggar'] ?? '') . ' — ' . $lg['keterangan'], ENT_QUOTES) ?>')">
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small"><?= htmlspecialchars($lg['nama_pencatat'] ?? '-') ?></td>
                                    <td>
                                        <span class="badge text-bg-<?= $st_cls ?>"><?= ucfirst($st) ?></span>
                                        <?php if (!empty($lg['verifikasi_oleh'])): ?>
                                            <div class="text-muted" style="font-size:0.7rem;">oleh <?= htmlspecialchars($lg['verifikasi_oleh']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($is_manager): ?>
                                    <td class="text-center text-nowrap">
                                        <?php if ($st !== 'terverifikasi'): ?>
                                            <button type="button" class="btn btn-sm btn-outline-success" onclick="verifikasiLog(<?= (int)$lg['id_log'] ?>, 'terverifikasi')" title="Verifikasi">
                                                <i class="bi bi-check-lg"></i>
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($st !== 'dibatalkan'): ?>
                                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="verifikasiLog(<?= (int)$lg['id_log'] ?>, 'dibatalkan')" title="Batalkan &amp; Kembalikan Poin">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 3: KELOLA ANGGOTA SATGAS (KHUSUS ADMIN / BK) -->
        <?php if ($is_manager): ?>
        <div class="tab-pane fade <?= $active_tab === 'anggota' ? 'show active' : '' ?>" id="tab-anggota">
            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="sg-panel h-100">
                        <div class="sg-panel-head">
                            <h5><i class="bi bi-person-plus-fill text-success me-2"></i>Tunjuk Siswa Sebagai Satgas</h5>
                        </div>
                        <div class="p-4">
                            <form method="POST" class="d-grid gap-3">
                                <input type="hidden" name="action" value="tambah_anggota">
                                <input type="hidden" name="id_siswa_satgas" id="id_siswa_satgas" required>

                                <div>
                                    <label class="form-label fw-bold">Cari Siswa</label>
                                    <div class="d-flex gap-2 mb-2">
                                        <select id="filterKelasAnggota" class="form-select form-select-sm" style="max-width:140px;">
                                            <option value="0">Semua Kelas</option>
                                            <?php foreach ($daftar_kelas as $k): ?>
                                                <option value="<?= (int)$k['id_kelas'] ?>"><?= htmlspecialchars($k['nama_kelas']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="search" id="cariAnggotaInput" class="form-control form-control-sm" placeholder="Nama / NIS siswa...">
                                        <button type="button" class="btn btn-sm btn-success" onclick="cariSiswaUntuk('anggota')"><i class="bi bi-search"></i></button>
                                    </div>
                                    <div id="selectedAnggotaBadge" class="alert alert-success py-2 px-3 d-none mb-2 small fw-semibold"></div>
                                    <div id="hasilAnggotaBox" class="siswa-result-box d-none"></div>
                                </div>

                                <div>
                                    <label class="form-label fw-bold" for="jabatanSatgas">Jabatan di Satgas</label>
                                    <select id="jabatanSatgas" name="jabatan" class="form-select">
                                        <option value="Anggota Satgas">Anggota Satgas</option>
                                        <option value="Ketua Satgas">Ketua Satgas</option>
                                        <option value="Wakil Ketua Satgas">Wakil Ketua Satgas</option>
                                        <option value="Koordinator Lapangan">Koordinator Lapangan</option>
                                        <option value="Sekretaris Satgas">Sekretaris Satgas</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="form-label fw-bold" for="reguSatgas">Regu / Seksi Tugas (Opsional)</label>
                                    <input type="text" id="reguSatgas" name="regu" class="form-control" placeholder="Contoh: Piket Gerbang / Patroli Lingkungan">
                                </div>

                                <button type="submit" class="btn btn-success fw-bold rounded-pill">
                                    <i class="bi bi-shield-fill-plus me-1"></i>Aktifkan Tugas Tambahan Satgas
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="sg-panel h-100">
                        <div class="sg-panel-head">
                            <h5><i class="bi bi-people-fill text-success me-2"></i>Daftar Anggota Satgas Kedisiplinan</h5>
                            <span class="badge bg-success-subtle text-success"><?= count($daftar_anggota) ?> Siswa</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-uppercase">
                                    <tr>
                                        <th>Siswa</th>
                                        <th>Jabatan &amp; Regu</th>
                                        <th class="text-center">Laporan</th>
                                        <th>Status</th>
                                        <th class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($daftar_anggota)): ?>
                                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada siswa yang ditunjuk sebagai anggota Satgas.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($daftar_anggota as $ag): ?>
                                        <tr>
                                            <td>
                                                <strong><?= htmlspecialchars($ag['nama_siswa'] ?? '-') ?></strong>
                                                <div class="small text-muted"><?= htmlspecialchars($ag['nama_kelas'] ?? '-') ?> &bull; NIS <?= htmlspecialchars($ag['nis'] ?: '-') ?></div>
                                            </td>
                                            <td class="small">
                                                <div class="fw-semibold"><?= htmlspecialchars($ag['jabatan']) ?></div>
                                                <?php if (!empty($ag['regu'])): ?>
                                                    <div class="text-muted"><?= htmlspecialchars($ag['regu']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center fw-bold text-success"><?= (int)$ag['total_catat'] ?></td>
                                            <td>
                                                <span class="badge text-bg-<?= $ag['status'] === 'aktif' ? 'success' : 'secondary' ?>">
                                                    <?= ucfirst($ag['status']) ?>
                                                </span>
                                            </td>
                                            <td class="text-center text-nowrap">
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="action" value="toggle_anggota">
                                                    <input type="hidden" name="id_satgas" value="<?= (int)$ag['id_satgas'] ?>">
                                                    <input type="hidden" name="new_status" value="<?= $ag['status'] === 'aktif' ? 'nonaktif' : 'aktif' ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-<?= $ag['status'] === 'aktif' ? 'warning' : 'success' ?>" title="<?= $ag['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                                        <i class="bi bi-power"></i>
                                                    </button>
                                                </form>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Hapus siswa ini dari daftar Satgas?');">
                                                    <input type="hidden" name="action" value="hapus_anggota">
                                                    <input type="hidden" name="id_satgas" value="<?= (int)$ag['id_satgas'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</main>

<!-- Modal Preview Foto Bukti -->
<div class="modal fade" id="buktiModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content bg-dark text-white border-0">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title" id="buktiCaption">Foto Bukti</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <img id="buktiImg" src="" class="img-fluid rounded" style="max-height:75vh;" alt="Foto Bukti">
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const portalMasterPoin = <?= json_encode($master_poin, JSON_UNESCAPED_UNICODE) ?>;
const portalIsManager = <?= $is_manager ? 'true' : 'false' ?>;
let pCamStream = null;
let pCamFacing = 'environment';

function escapeHtml(str) {
    return String(str || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}

function cariSiswaUntuk(target) {
    const isPel = target === 'pelanggar';
    const q = (document.getElementById(isPel ? 'cariPelanggarInput' : 'cariAnggotaInput')?.value || '').trim();
    const idKelas = document.getElementById(isPel ? 'filterKelasPelanggar' : 'filterKelasAnggota')?.value || '0';
    const box = document.getElementById(isPel ? 'hasilPelanggarBox' : 'hasilAnggotaBox');
    box.classList.remove('d-none');
    box.innerHTML = '<div class="p-3 text-center text-muted small">Mencari siswa...</div>';

    fetch('ajax_satgas.php?action=cari_siswa&q=' + encodeURIComponent(q) + '&id_kelas=' + encodeURIComponent(idKelas))
        .then(r => r.json())
        .then(res => {
            const list = (res && res.data) ? res.data : [];
            if (list.length === 0) {
                box.innerHTML = '<div class="p-3 text-center text-muted small">Siswa tidak ditemukan.</div>';
                return;
            }
            window['_cache_' + target] = list;
            box.innerHTML = list.map((s, idx) => `
                <div class="siswa-pick-item" onclick="pilihSiswaByIdx('${target}', ${idx})">
                    <div class="d-flex align-items-center gap-2">
                        ${s.foto_rel
                            ? `<img src="../../${escapeHtml(s.foto_rel)}" style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:1px solid #cbd5e1;">`
                            : `<span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success-subtle text-success" style="width:32px;height:32px;"><i class="bi bi-person-fill"></i></span>`}
                        <div>
                            <strong>${escapeHtml(s.nama_siswa)}</strong>
                            <span class="text-muted small ms-1">(${escapeHtml(s.nama_kelas || '-')})</span>
                        </div>
                    </div>
                    <span class="badge bg-light text-dark border">NIS: ${escapeHtml(s.nis || '-')}</span>
                </div>
            `).join('');
        })
        .catch(() => {
            box.innerHTML = '<div class="p-3 text-center text-danger small">Gagal memuat data siswa.</div>';
        });
}

function pilihSiswaByIdx(target, idx) {
    const s = (window['_cache_' + target] || [])[idx];
    if (!s) return;
    if (target === 'pelanggar') {
        document.getElementById('id_siswa_pelanggar').value = s.id_siswa;
        document.getElementById('portalNamaSiswa').textContent = s.nama_siswa || '-';
        document.getElementById('portalMetaSiswa').textContent = (s.nama_kelas || '-') + (s.nama_jurusan ? ' • ' + s.nama_jurusan : '') + ' • NIS: ' + (s.nis || '-');
        const fw = document.getElementById('portalFotoSiswaWrap');
        fw.innerHTML = s.foto_rel
            ? `<img src="../../${escapeHtml(s.foto_rel)}" alt="Foto Siswa" class="rounded-4 border border-2 border-success shadow-sm" style="width:96px;height:116px;object-fit:cover;">`
            : `<div class="rounded-4 border bg-success-subtle text-success d-flex flex-column align-items-center justify-content-center shadow-sm" style="width:96px;height:116px;"><i class="bi bi-person-fill" style="font-size:2.4rem;"></i><span style="font-size:0.68rem;font-weight:600;">Tanpa Foto</span></div>`;
        document.getElementById('hasilPelanggarBox').classList.add('d-none');
        document.getElementById('formCatatPelanggaran').classList.remove('d-none');
        if (document.getElementById('portalItemsContainer').children.length === 0) {
            tambahItemPortal();
        }
    } else {
        document.getElementById('id_siswa_satgas').value = s.id_siswa;
        const badge = document.getElementById('selectedAnggotaBadge');
        badge.classList.remove('d-none');
        badge.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i>Dipilih: <strong>${escapeHtml(s.nama_siswa)}</strong> (${escapeHtml(s.nama_kelas || '-')} • NIS ${escapeHtml(s.nis || '-')})`;
        document.getElementById('hasilAnggotaBox').classList.add('d-none');
    }
}

function resetPelanggarPortal() {
    stopPortalCam();
    document.getElementById('id_siswa_pelanggar').value = '';
    document.getElementById('formCatatPelanggaran').classList.add('d-none');
    document.getElementById('cariPelanggarInput').focus();
}

function tambahItemPortal() {
    const cont = document.getElementById('portalItemsContainer');
    const row = document.createElement('div');
    row.className = 'row g-2 align-items-start p-2 rounded-3 bg-light border portal-item-row';
    let opts = '<option value="">-- Pilih Jenis Pelanggaran (Pedoman Kesiswaan) --</option>';
    portalMasterPoin.forEach(mp => {
        const kat = mp.kategori ? '[' + escapeHtml(mp.kategori) + '] ' : '';
        opts += `<option value="${escapeHtml(mp.keterangan)}" data-poin="${parseInt(mp.poin, 10) || 0}">${kat}${escapeHtml(mp.keterangan)} (${mp.poin} poin)</option>`;
    });
    if (portalIsManager || portalMasterPoin.length === 0) {
        opts += '<option value="__custom__">+ Lainnya (Ketik Manual)</option>';
    }

    const roAttr = !portalIsManager && portalMasterPoin.length > 0 ? 'readonly style="background:#f1f5f9;"' : '';
    const ketRoAttr = !portalIsManager && portalMasterPoin.length > 0 ? 'readonly style="background:#f8fafc;"' : '';

    row.innerHTML = `
        <div class="col-md-8">
            <select class="form-select form-select-sm mb-1" onchange="onSelectMasterPortal(this)" required>${opts}</select>
            <input type="text" name="keterangan_item[]" class="form-control form-control-sm p-inp-ket" ${ketRoAttr} required placeholder="Pilih jenis pelanggaran di atas...">
        </div>
        <div class="col-8 col-md-3">
            <div class="input-group input-group-sm">
                <span class="input-group-text">Bobot</span>
                <input type="number" name="poin_item[]" class="form-control p-inp-poin fw-bold text-center text-danger" min="0" max="500" value="0" ${roAttr} required oninput="hitungTotalPortal()">
            </div>
        </div>
        <div class="col-4 col-md-1 text-end">
            <button type="button" class="btn btn-sm btn-outline-danger w-100" onclick="hapusItemPortal(this)" title="Hapus item"><i class="bi bi-trash"></i></button>
        </div>
    `;
    cont.appendChild(row);
    hitungTotalPortal();
}

function onSelectMasterPortal(sel) {
    const row = sel.closest('.portal-item-row');
    const ket = row.querySelector('.p-inp-ket');
    const poin = row.querySelector('.p-inp-poin');
    const opt = sel.options[sel.selectedIndex];
    if (sel.value === '__custom__') {
        ket.value = '';
        ket.focus();
    } else if (sel.value !== '') {
        ket.value = sel.value;
        poin.value = opt.getAttribute('data-poin') || 5;
    }
    hitungTotalPortal();
}

function hapusItemPortal(btn) {
    const cont = document.getElementById('portalItemsContainer');
    if (cont.children.length <= 1) {
        alert('Minimal harus ada 1 item pelanggaran.');
        return;
    }
    btn.closest('.portal-item-row').remove();
    hitungTotalPortal();
}

function hitungTotalPortal() {
    let total = 0;
    document.querySelectorAll('#portalItemsContainer .p-inp-poin').forEach(inp => {
        total += Math.max(0, parseInt(inp.value, 10) || 0);
    });
    document.getElementById('portalTotalBobot').textContent = 'Total Bobot: ' + total + ' Poin';
}

function stopPortalCam() {
    if (pCamStream) {
        pCamStream.getTracks().forEach(t => t.stop());
        pCamStream = null;
    }
    const v = document.getElementById('pCamVideo');
    if (v) { v.srcObject = null; v.classList.add('d-none'); }
    document.getElementById('pBtnSnapCam')?.classList.add('d-none');
    document.getElementById('pBtnSwitchCam')?.classList.add('d-none');
    const bOpen = document.getElementById('pBtnOpenCam');
    if (bOpen) bOpen.innerHTML = '<i class="bi bi-camera-video me-1"></i>Buka Kamera HP';
}

async function startPortalCam() {
    stopPortalCam();
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        alert('Kamera langsung membutuhkan koneksi HTTPS (atau localhost) dan izin kamera di browser.');
        return;
    }
    try {
        let stream;
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: pCamFacing }, width: { ideal: 960 }, height: { ideal: 720 } },
                audio: false
            });
        } catch (e) {
            stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
        }
        pCamStream = stream;
        const v = document.getElementById('pCamVideo');
        v.srcObject = stream;
        v.classList.remove('d-none');
        document.getElementById('pBtnSnapCam')?.classList.remove('d-none');
        document.getElementById('pBtnSwitchCam')?.classList.remove('d-none');
        document.getElementById('pBtnOpenCam').innerHTML = '<i class="bi bi-x-circle me-1"></i>Tutup Kamera';
    } catch (err) {
        alert('Gagal membuka kamera HP (' + err.message + '). Pastikan izin kamera aktif.');
    }
}

function togglePortalCam() {
    if (pCamStream) stopPortalCam();
    else startPortalCam();
}

function switchPortalCam() {
    pCamFacing = pCamFacing === 'environment' ? 'user' : 'environment';
    startPortalCam();
}

function snapPortalCam() {
    const v = document.getElementById('pCamVideo');
    const c = document.getElementById('pCamCanvas');
    if (!v || !v.videoWidth) return;

    const maxDim = 640;
    let w = v.videoWidth, h = v.videoHeight;
    if (w > maxDim || h > maxDim) {
        if (w >= h) { h = Math.round((h * maxDim) / w); w = maxDim; }
        else { w = Math.round((w * maxDim) / h); h = maxDim; }
    }
    c.width = w; c.height = h;
    c.getContext('2d').drawImage(v, 0, 0, w, h);

    const qualities = [0.65, 0.55, 0.45, 0.35];
    let dataUrl = '';
    let sizeKb = 0;
    for (let i = 0; i < qualities.length; i++) {
        dataUrl = c.toDataURL('image/jpeg', qualities[i]);
        sizeKb = Math.round((dataUrl.length * 0.75) / 1024);
        if (sizeKb <= 100) break;
    }
    document.getElementById('foto_bukti_base64').value = dataUrl;
    const prev = document.getElementById('pCamPreview');
    prev.src = dataUrl;
    prev.classList.remove('d-none');
    document.getElementById('pBtnRetakeCam')?.classList.remove('d-none');
    document.getElementById('pCamHint').textContent = 'Foto kamera siap dikirim (' + sizeKb + ' KB, ' + w + 'x' + h + ' px).';
    stopPortalCam();
}

function retakePortalCam() {
    document.getElementById('foto_bukti_base64').value = '';
    startPortalCam();
}

function previewBukti(src, caption) {
    document.getElementById('buktiImg').src = src;
    document.getElementById('buktiCaption').textContent = caption || 'Foto Bukti';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('buktiModal')).show();
}

function verifikasiLog(idLog, statusBaru) {
    const msg = statusBaru === 'dibatalkan'
        ? 'Batalkan laporan ini? Poin pelanggaran yang tercatat pada siswa akan otomatis dikembalikan.'
        : 'Verifikasi laporan pelanggaran Satgas ini?';
    if (!confirm(msg)) return;

    const fd = new FormData();
    fd.append('action', 'verifikasi_log');
    fd.append('id_log', idLog);
    fd.append('status_verifikasi', statusBaru);

    fetch('ajax_satgas.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            alert(res.message || 'Selesai.');
            if (res.status === 'success') location.reload();
        })
        .catch(() => alert('Gagal memproses verifikasi.'));
}

// Validasi sebelum submit form catat pelanggaran
const formCatat = document.getElementById('formCatatPelanggaran');
if (formCatat) {
    formCatat.addEventListener('submit', function (e) {
        if (!document.getElementById('id_siswa_pelanggar').value) {
            e.preventDefault();
            alert('Silakan cari dan pilih siswa pelanggar terlebih dahulu.');
            return;
        }
        if (!portalIsManager && !(document.getElementById('foto_bukti_base64').value || '').trim()) {
            e.preventDefault();
            alert('Foto bukti wajib diambil langsung melalui kamera HP sebelum menyimpan laporan.');
            return;
        }
    });
}
window.addEventListener('beforeunload', stopPortalCam);

// Enter untuk cari cepat
['cariPelanggarInput', 'cariAnggotaInput'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
        el.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                cariSiswaUntuk(id === 'cariPelanggarInput' ? 'pelanggar' : 'anggota');
            }
        });
    }
});
if (document.getElementById('filterKelasPelanggar')) {
    document.getElementById('filterKelasPelanggar').addEventListener('change', () => cariSiswaUntuk('pelanggar'));
}
if (document.getElementById('filterKelasAnggota')) {
    document.getElementById('filterKelasAnggota').addEventListener('change', () => cariSiswaUntuk('anggota'));
}

// Filter tabel riwayat
function filterRiwayatSatgas() {
    const tgl = (document.getElementById('filterLogTgl')?.value || '').trim();
    const q = (document.getElementById('filterLogCari')?.value || '').trim().toLowerCase();
    const tbl = document.getElementById('tabelRiwayatSatgas');
    if (!tbl) return;
    tbl.querySelectorAll('tbody tr[data-tgl]').forEach(tr => {
        const okTgl = !tgl || tr.dataset.tgl === tgl;
        const okQ = !q || tr.textContent.toLowerCase().includes(q);
        tr.classList.toggle('d-none', !(okTgl && okQ));
    });
}
if (document.getElementById('filterLogTgl')) document.getElementById('filterLogTgl').addEventListener('change', filterRiwayatSatgas);
if (document.getElementById('filterLogCari')) document.getElementById('filterLogCari').addEventListener('input', filterRiwayatSatgas);
</script>
</body>
</html>

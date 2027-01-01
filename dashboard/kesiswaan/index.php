<?php
/**
 * Dashboard Wakasek Kesiswaan — Sidebar Dinamis & SPA Modular
 * - Initial load hanya memuat KPI shell + modul aktif ($active_tab).
 * - Perpindahan menu sidebar memuat modul secara lazy-load via ajax_kesiswaan.php.
 * - Seluruh proses CRUD POST (OSIS, MPK, Satgas, Kegiatan, Jenis Pelanggaran, Ekstrakurikuler) tetap utuh.
 */
session_start();
include '../../config/koneksi.php';
include __DIR__ . '/_init.php';

if (!kesiswaan_is_authorized()) {
    header('Location: ../../login.php');
    exit;
}

kesiswaan_ensure_tables($conn);

$nama_user = trim((string)($_SESSION['nama_user'] ?? 'Wakasek Kesiswaan'));
$level_raw = strtolower(trim((string)($_SESSION['level'] ?? '')));
$is_admin = strpos($level_raw, 'admin') !== false;
$session_roles = isset($_SESSION['roles']) && is_array($_SESSION['roles']) ? $_SESSION['roles'] : [];
$has_multi_roles = count($session_roles) > 1;

// Sinkronkan session agar Wakasek Kesiswaan / Admin bisa langsung membuka pages/osis/admin_dashboard.php tanpa login ulang
if (empty($_SESSION['user_level'])) {
    $_SESSION['user_level'] = 'admin';
}
if (empty($_SESSION['id_user'])) {
    $_SESSION['id_user'] = 1;
}
if (empty($_SESSION['nama_admin'])) {
    $_SESSION['nama_admin'] = $nama_user;
}
$today = date('Y-m-d');

$tgl_guru = isset($_GET['tgl_guru']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tgl_guru']) ? $_GET['tgl_guru'] : $today;
$tgl_siswa = isset($_GET['tgl_siswa']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tgl_siswa']) ? $_GET['tgl_siswa'] : $today;
$filter_kelas_siswa = isset($_GET['kelas_siswa']) ? (int)$_GET['kelas_siswa'] : 0;

$active_tab = isset($_GET['tab']) ? trim((string)$_GET['tab']) : 'ews';
if ($active_tab === 'beranda') {
    $active_tab = 'ews';
}
$allowed_tabs = ['ews', 'guru', 'siswa', 'osis', 'mpk', 'satgas', 'kegiatan', 'pelanggaran', 'ekstra', 'saran', 'pantun'];
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'ews';
}
$selected_ekstra_id = isset($_GET['id_ekstra']) ? (int)$_GET['id_ekstra'] : 0;

$flash_msg = '';
$flash_type = 'success';

// =================================================================
// PROSES POST CRUD (OSIS, MPK, SATGAS, KEGIATAN, PELANGGARAN, EKSTRA)
// =================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (in_array($action, ['pantun_add', 'pantun_edit', 'pantun_toggle', 'pantun_delete'], true)) {
        require_once dirname(__DIR__, 2) . '/includes/pantun_smk_helper.php';
        $active_tab = 'pantun';
        $resP = pantun_smk_handle_post($conn, 'Kesiswaan', $nama_user);
        if (is_array($resP)) {
            $flash_type = $resP['type'];
            $flash_msg  = $resP['msg'];
        }
    }

    if ($action === 'simpan_pengurus') {
        $org = ($_POST['organisasi'] ?? '') === 'mpk' ? 'mpk' : 'osis';
        $active_tab = $org;
        $id_siswa_p = (int)($_POST['id_siswa'] ?? 0);
        $jabatan = trim((string)($_POST['jabatan'] ?? 'Anggota'));
        if ($jabatan === '') $jabatan = 'Anggota';
        $bidang = trim((string)($_POST['bidang_sekbid'] ?? ''));
        $periode = trim((string)($_POST['periode'] ?? (date('Y') . '/' . (date('Y') + 1))));

        if ($id_siswa_p <= 0) {
            $flash_msg = 'Silakan cari dan pilih siswa terlebih dahulu.';
            $flash_type = 'danger';
        } else {
            $st = $conn->prepare("
                INSERT INTO kesiswaan_pengurus (organisasi, id_siswa, jabatan, bidang_sekbid, periode, status)
                VALUES (?, ?, ?, ?, ?, 'aktif')
                ON DUPLICATE KEY UPDATE
                    jabatan = VALUES(jabatan),
                    bidang_sekbid = VALUES(bidang_sekbid),
                    periode = VALUES(periode),
                    status = 'aktif'
            ");
            if ($st) {
                $st->bind_param('sisss', $org, $id_siswa_p, $jabatan, $bidang, $periode);
                if ($st->execute()) {
                    $flash_msg = 'Pengurus ' . strtoupper($org) . ' berhasil disimpan.';
                    $flash_type = 'success';
                } else {
                    $flash_msg = 'Gagal menyimpan pengurus: ' . $st->error;
                    $flash_type = 'danger';
                }
                $st->close();
            }
        }
    } elseif ($action === 'toggle_pengurus') {
        $org = ($_POST['organisasi'] ?? '') === 'mpk' ? 'mpk' : 'osis';
        $active_tab = $org;
        $id_p = (int)($_POST['id_pengurus'] ?? 0);
        $new_st = ($_POST['new_status'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';
        if ($id_p > 0) {
            $st = $conn->prepare("UPDATE kesiswaan_pengurus SET status = ? WHERE id_pengurus = ?");
            if ($st) {
                $st->bind_param('si', $new_st, $id_p);
                $st->execute();
                $st->close();
                $flash_msg = 'Status pengurus ' . strtoupper($org) . ' diperbarui menjadi ' . strtoupper($new_st) . '.';
            }
        }
    } elseif ($action === 'hapus_pengurus') {
        $org = ($_POST['organisasi'] ?? '') === 'mpk' ? 'mpk' : 'osis';
        $active_tab = $org;
        $id_p = (int)($_POST['id_pengurus'] ?? 0);
        if ($id_p > 0) {
            $st = $conn->prepare("DELETE FROM kesiswaan_pengurus WHERE id_pengurus = ?");
            if ($st) {
                $st->bind_param('i', $id_p);
                $st->execute();
                $st->close();
                $flash_msg = 'Pengurus ' . strtoupper($org) . ' berhasil dihapus.';
            }
        }
    } elseif ($action === 'simpan_satgas') {
        $active_tab = 'satgas';
        $id_calon = (int)($_POST['id_siswa'] ?? 0);
        $jabatan = trim((string)($_POST['jabatan'] ?? 'Anggota Satgas'));
        if ($jabatan === '') $jabatan = 'Anggota Satgas';
        $regu = trim((string)($_POST['regu'] ?? ''));

        if ($id_calon <= 0) {
            $flash_msg = 'Silakan cari dan pilih siswa untuk anggota Satgas.';
            $flash_type = 'danger';
        } else {
            $st = $conn->prepare("
                INSERT INTO satgas_anggota (id_siswa, jabatan, regu, status, diangkat_oleh)
                VALUES (?, ?, ?, 'aktif', ?)
                ON DUPLICATE KEY UPDATE
                    jabatan = VALUES(jabatan),
                    regu = VALUES(regu),
                    status = 'aktif',
                    diangkat_oleh = VALUES(diangkat_oleh)
            ");
            if ($st) {
                $st->bind_param('isss', $id_calon, $jabatan, $regu, $nama_user);
                if ($st->execute()) {
                    $flash_msg = 'Anggota Satgas berhasil ditetapkan & akses catat pelanggaran otomatis aktif di akun siswa.';
                } else {
                    $flash_msg = 'Gagal menyimpan anggota Satgas: ' . $st->error;
                    $flash_type = 'danger';
                }
                $st->close();
            }
        }
    } elseif ($action === 'toggle_satgas') {
        $active_tab = 'satgas';
        $id_sat = (int)($_POST['id_satgas'] ?? 0);
        $new_st = ($_POST['new_status'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';
        if ($id_sat > 0) {
            $st = $conn->prepare("UPDATE satgas_anggota SET status = ? WHERE id_satgas = ?");
            if ($st) {
                $st->bind_param('si', $new_st, $id_sat);
                $st->execute();
                $st->close();
                $flash_msg = 'Status anggota Satgas diperbarui.';
            }
        }
    } elseif ($action === 'hapus_satgas') {
        $active_tab = 'satgas';
        $id_sat = (int)($_POST['id_satgas'] ?? 0);
        if ($id_sat > 0) {
            $st = $conn->prepare("DELETE FROM satgas_anggota WHERE id_satgas = ?");
            if ($st) {
                $st->bind_param('i', $id_sat);
                $st->execute();
                $st->close();
                $flash_msg = 'Anggota Satgas berhasil dihapus.';
            }
        }
    } elseif ($action === 'simpan_kegiatan') {
        $active_tab = 'kegiatan';
        $id_keg = (int)($_POST['id_kegiatan'] ?? 0);
        $nama_keg = trim((string)($_POST['nama_kegiatan'] ?? ''));
        $kategori = $_POST['kategori'] ?? 'OSIS';
        $valid_kat = ['OSIS', 'MPK', 'Satgas', 'Ekstrakurikuler', 'Upacara & Karakter', 'Lomba & Prestasi', 'Umum'];
        if (!in_array($kategori, $valid_kat, true)) $kategori = 'OSIS';
        $tgl_mulai = trim((string)($_POST['tanggal_mulai'] ?? $today));
        $tgl_selesai = trim((string)($_POST['tanggal_selesai'] ?? ''));
        if ($tgl_selesai === '') $tgl_selesai = $tgl_mulai;
        $lokasi = trim((string)($_POST['lokasi'] ?? ''));
        $pj = trim((string)($_POST['penanggung_jawab'] ?? ''));
        $target = trim((string)($_POST['target_peserta'] ?? ''));
        $status_keg = $_POST['status'] ?? 'direncanakan';
        if (!in_array($status_keg, ['direncanakan', 'berlangsung', 'selesai', 'dibatalkan'], true)) {
            $status_keg = 'direncanakan';
        }
        $deskripsi = trim((string)($_POST['deskripsi'] ?? ''));

        if ($nama_keg === '') {
            $flash_msg = 'Nama kegiatan kesiswaan wajib diisi.';
            $flash_type = 'danger';
        } elseif ($id_keg > 0) {
            $st = $conn->prepare("
                UPDATE kesiswaan_kegiatan
                SET nama_kegiatan = ?, kategori = ?, tanggal_mulai = ?, tanggal_selesai = ?,
                    lokasi = ?, penanggung_jawab = ?, target_peserta = ?, status = ?, deskripsi = ?
                WHERE id_kegiatan = ?
            ");
            if ($st) {
                $st->bind_param('sssssssssi', $nama_keg, $kategori, $tgl_mulai, $tgl_selesai, $lokasi, $pj, $target, $status_keg, $deskripsi, $id_keg);
                if ($st->execute()) {
                    $flash_msg = 'Kegiatan kesiswaan berhasil diperbarui.';
                } else {
                    $flash_msg = 'Gagal memperbarui kegiatan: ' . $st->error;
                    $flash_type = 'danger';
                }
                $st->close();
            }
        } else {
            $st = $conn->prepare("
                INSERT INTO kesiswaan_kegiatan
                    (nama_kegiatan, kategori, tanggal_mulai, tanggal_selesai, lokasi, penanggung_jawab, target_peserta, status, deskripsi, dibuat_oleh)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($st) {
                $st->bind_param('ssssssssss', $nama_keg, $kategori, $tgl_mulai, $tgl_selesai, $lokasi, $pj, $target, $status_keg, $deskripsi, $nama_user);
                if ($st->execute()) {
                    $flash_msg = 'Kegiatan kesiswaan baru berhasil ditambahkan.';
                } else {
                    $flash_msg = 'Gagal menambah kegiatan: ' . $st->error;
                    $flash_type = 'danger';
                }
                $st->close();
            }
        }
    } elseif ($action === 'hapus_kegiatan') {
        $active_tab = 'kegiatan';
        $id_keg = (int)($_POST['id_kegiatan'] ?? 0);
        if ($id_keg > 0) {
            $st = $conn->prepare("DELETE FROM kesiswaan_kegiatan WHERE id_kegiatan = ?");
            if ($st) {
                $st->bind_param('i', $id_keg);
                $st->execute();
                $st->close();
                $flash_msg = 'Kegiatan kesiswaan berhasil dihapus.';
            }
        }
    } elseif ($action === 'simpan_jenis_pelanggaran') {
        $active_tab = 'pelanggaran';
        $id_jenis = (int)($_POST['id_jenis'] ?? 0);
        $kode = trim((string)($_POST['kode'] ?? ''));
        $kategori_p = trim((string)($_POST['kategori_pelanggaran'] ?? 'Kedisiplinan'));
        if ($kategori_p === '') $kategori_p = 'Kedisiplinan';
        $nama_p = trim((string)($_POST['nama_pelanggaran'] ?? ''));
        $bobot_p = max(0, min(500, (int)($_POST['bobot'] ?? 5)));
        $status_p = ($_POST['status_pelanggaran'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';

        if ($nama_p === '') {
            $flash_msg = 'Nama / jenis pelanggaran wajib diisi.';
            $flash_type = 'danger';
        } elseif ($id_jenis > 0) {
            $st = $conn->prepare("
                UPDATE kesiswaan_jenis_pelanggaran
                SET kode = ?, kategori = ?, nama_pelanggaran = ?, bobot = ?, status = ?
                WHERE id_jenis = ?
            ");
            if ($st) {
                $st->bind_param('sssisi', $kode, $kategori_p, $nama_p, $bobot_p, $status_p, $id_jenis);
                if ($st->execute()) {
                    $flash_msg = 'Jenis & bobot pelanggaran berhasil diperbarui dan otomatis sinkron ke halaman Satgas.';
                } else {
                    $flash_msg = 'Gagal memperbarui jenis pelanggaran: ' . $st->error;
                    $flash_type = 'danger';
                }
                $st->close();
            }
        } else {
            $st = $conn->prepare("
                INSERT INTO kesiswaan_jenis_pelanggaran (kode, kategori, nama_pelanggaran, bobot, status)
                VALUES (?, ?, ?, ?, ?)
            ");
            if ($st) {
                $st->bind_param('sssis', $kode, $kategori_p, $nama_p, $bobot_p, $status_p);
                if ($st->execute()) {
                    $flash_msg = 'Jenis & bobot pelanggaran baru berhasil ditambahkan sebagai pedoman Satgas.';
                } else {
                    $flash_msg = 'Gagal menambah jenis pelanggaran: ' . $st->error;
                    $flash_type = 'danger';
                }
                $st->close();
            }
        }
    } elseif ($action === 'toggle_jenis_pelanggaran') {
        $active_tab = 'pelanggaran';
        $id_jenis = (int)($_POST['id_jenis'] ?? 0);
        $new_st = ($_POST['new_status'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';
        if ($id_jenis > 0) {
            $st = $conn->prepare("UPDATE kesiswaan_jenis_pelanggaran SET status = ? WHERE id_jenis = ?");
            if ($st) {
                $st->bind_param('si', $new_st, $id_jenis);
                $st->execute();
                $st->close();
                $flash_msg = 'Status jenis pelanggaran diperbarui menjadi ' . strtoupper($new_st) . '.';
            }
        }
    } elseif ($action === 'hapus_jenis_pelanggaran') {
        $active_tab = 'pelanggaran';
        $id_jenis = (int)($_POST['id_jenis'] ?? 0);
        if ($id_jenis > 0) {
            $st = $conn->prepare("DELETE FROM kesiswaan_jenis_pelanggaran WHERE id_jenis = ?");
            if ($st) {
                $st->bind_param('i', $id_jenis);
                $st->execute();
                $st->close();
                $flash_msg = 'Jenis pelanggaran berhasil dihapus.';
            }
        }
    } elseif ($action === 'simpan_ekstra') {
        $active_tab = 'ekstra';
        $id_ek = (int)($_POST['id_ekstra'] ?? 0);
        $nama_ek = trim((string)($_POST['nama_ekstra'] ?? ''));
        $pembina_ek = trim((string)($_POST['pembina'] ?? ''));
        $jadwal_ek = trim((string)($_POST['jadwal'] ?? ''));
        $desk_ek = trim((string)($_POST['deskripsi'] ?? ''));

        if ($nama_ek === '') {
            $flash_msg = 'Nama ekstrakurikuler wajib diisi.';
            $flash_type = 'danger';
        } elseif ($id_ek > 0) {
            $st = $conn->prepare("UPDATE tb_ekstrakurikuler SET nama_ekstra = ?, pembina = ?, jadwal = ?, deskripsi = ? WHERE id = ?");
            if ($st) {
                $st->bind_param('ssssi', $nama_ek, $pembina_ek, $jadwal_ek, $desk_ek, $id_ek);
                if ($st->execute()) {
                    $flash_msg = 'Data ekstrakurikuler berhasil diperbarui.';
                } else {
                    $flash_msg = 'Gagal memperbarui ekstrakurikuler: ' . $st->error;
                    $flash_type = 'danger';
                }
                $st->close();
            }
        } else {
            $st = $conn->prepare("INSERT INTO tb_ekstrakurikuler (nama_ekstra, pembina, jadwal, deskripsi) VALUES (?, ?, ?, ?)");
            if ($st) {
                $st->bind_param('ssss', $nama_ek, $pembina_ek, $jadwal_ek, $desk_ek);
                if ($st->execute()) {
                    $flash_msg = 'Ekstrakurikuler baru berhasil ditambahkan.';
                } else {
                    $flash_msg = strpos($st->error, 'Duplicate') !== false
                        ? 'Nama ekstrakurikuler sudah terdaftar.'
                        : ('Gagal menambah ekstrakurikuler: ' . $st->error);
                    $flash_type = 'danger';
                }
                $st->close();
            }
        }
    } elseif ($action === 'hapus_ekstra') {
        $active_tab = 'ekstra';
        $id_ek = (int)($_POST['id_ekstra'] ?? 0);
        if ($id_ek > 0) {
            $st1 = $conn->prepare("DELETE FROM kesiswaan_ekstra_anggota WHERE id_ekstra = ?");
            if ($st1) {
                $st1->bind_param('i', $id_ek);
                $st1->execute();
                $st1->close();
            }
            $st2 = $conn->prepare("DELETE FROM tb_ekstrakurikuler WHERE id = ?");
            if ($st2) {
                $st2->bind_param('i', $id_ek);
                $st2->execute();
                $st2->close();
                $flash_msg = 'Ekstrakurikuler beserta daftar anggotanya berhasil dihapus.';
            }
        }
    } elseif ($action === 'simpan_anggota_ekstra') {
        $active_tab = 'ekstra';
        $id_ek = (int)($_POST['id_ekstra'] ?? 0);
        $selected_ekstra_id = $id_ek;
        $id_sw = (int)($_POST['id_siswa'] ?? 0);
        $jab_ek = trim((string)($_POST['jabatan_ekstra'] ?? 'Anggota'));
        if ($jab_ek === '') $jab_ek = 'Anggota';

        if ($id_ek <= 0 || $id_sw <= 0) {
            $flash_msg = 'Silakan pilih ekstrakurikuler dan siswa terlebih dahulu.';
            $flash_type = 'danger';
        } else {
            $st = $conn->prepare("
                INSERT INTO kesiswaan_ekstra_anggota (id_ekstra, id_siswa, jabatan, status)
                VALUES (?, ?, ?, 'aktif')
                ON DUPLICATE KEY UPDATE jabatan = VALUES(jabatan), status = 'aktif'
            ");
            if ($st) {
                $st->bind_param('iis', $id_ek, $id_sw, $jab_ek);
                if ($st->execute()) {
                    $flash_msg = 'Anggota ekstrakurikuler berhasil ditambahkan.';
                } else {
                    $flash_msg = 'Gagal menambahkan anggota ekstrakurikuler: ' . $st->error;
                    $flash_type = 'danger';
                }
                $st->close();
            }
        }
    } elseif ($action === 'toggle_anggota_ekstra') {
        $active_tab = 'ekstra';
        $id_ag = (int)($_POST['id_anggota'] ?? 0);
        $selected_ekstra_id = (int)($_POST['id_ekstra'] ?? 0);
        $new_st = ($_POST['new_status'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';
        if ($id_ag > 0) {
            $st = $conn->prepare("UPDATE kesiswaan_ekstra_anggota SET status = ? WHERE id_anggota = ?");
            if ($st) {
                $st->bind_param('si', $new_st, $id_ag);
                $st->execute();
                $st->close();
                $flash_msg = 'Status anggota ekstrakurikuler diperbarui.';
            }
        }
    } elseif ($action === 'hapus_anggota_ekstra') {
        $active_tab = 'ekstra';
        $id_ag = (int)($_POST['id_anggota'] ?? 0);
        $selected_ekstra_id = (int)($_POST['id_ekstra'] ?? 0);
        if ($id_ag > 0) {
            $st = $conn->prepare("DELETE FROM kesiswaan_ekstra_anggota WHERE id_anggota = ?");
            if ($st) {
                $st->bind_param('i', $id_ag);
                $st->execute();
                $st->close();
                $flash_msg = 'Anggota ekstrakurikuler berhasil dihapus.';
            }
        }
    }
}

// Muat hanya KPI shell + modul tab aktif (modul lain lazy-load via SPA)
$ks_load_tabs = ['shell', $active_tab];
require __DIR__ . '/api/data_loader.php';

$tab_titles = [
    'ews'         => 'Beranda — Deteksi Dini Presensi (EWS)',
    'guru'        => 'Kehadiran Mengajar Guru',
    'siswa'       => 'Kehadiran Siswa',
    'osis'        => 'Kelola Pengurus OSIS',
    'mpk'         => 'Kelola Pengurus MPK',
    'satgas'      => 'Kelola Satgas Kedisiplinan',
    'pelanggaran' => 'Jenis & Bobot Pelanggaran',
    'kegiatan'    => 'Kegiatan Kesiswaan',
    'ekstra'      => 'Manajemen Ekstrakurikuler',
    'saran'       => 'Kotak Saran Siswa',
    'pantun'      => 'Manajemen Pantun Semangat SMK',
];
$active_title = $tab_titles[$active_tab] ?? 'Dashboard Kesiswaan';

$ksCssVer = @filemtime(__DIR__ . '/../../assets/css/ks-dashboard.css') ?: time();
$ksJsVer  = @filemtime(__DIR__ . '/../../assets/js/ks-dashboard.js') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard Wakasek Kesiswaan — Gapura Pancawaluya</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../../assets/css/ks-dashboard.css?v=<?= $ksCssVer ?>" rel="stylesheet">
</head>
<body>
<div class="pw-ribbon"></div>
<div class="ks-sb-backdrop" onclick="toggleKsSidebar(false)"></div>

<div class="ks-shell">
    <!-- ==================== SIDEBAR DINAMIS KESISWAAN ==================== -->
    <aside class="ks-sidebar" aria-label="Sidebar Kesiswaan">
        <div class="ks-sb-head">
            <a href="index.php" class="ks-sb-brand">
                <span class="pw-logos">
                    <img src="../../assets/jabar.png" alt="Jabar" onerror="this.style.display='none'">
                    <img src="../../assets/logo.png" alt="SMK" onerror="this.style.display='none'">
                </span>
                <div class="lh-sm min-w-0 ks-sb-brand-text">
                    <div class="fw-bold text-white text-truncate" style="font-size:0.92rem;">Kesiswaan</div>
                    <small style="font-size:0.62rem; color:#fde68a; letter-spacing:0.06em; font-weight:700;">GAPURA PANCAWALUYA</small>
                </div>
            </a>
            <button type="button" class="ks-sb-collapse-btn d-none d-lg-inline-flex" onclick="toggleKsDesktopSidebar()" title="Kecilkan / Perbesar Sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
        </div>

        <nav class="ks-sb-body" aria-label="Navigasi Modul Kesiswaan">
            <div class="ks-sb-section">Menu Utama</div>
            <button type="button" class="ks-sb-link <?= $active_tab === 'ews' ? 'active' : '' ?>" data-ks-tab="ews" onclick="activateKsTab('ews')" title="Beranda (Deteksi Presensi EWS)">
                <i class="bi bi-house-door-fill text-warning"></i><span>Beranda</span>
                <span class="ks-sb-badge">EWS</span>
            </button>

            <div class="ks-sb-section">Monitoring &amp; Analitik</div>
            <button type="button" class="ks-sb-link <?= $active_tab === 'guru' ? 'active' : '' ?>" data-ks-tab="guru" onclick="activateKsTab('guru')" title="Kehadiran Guru">
                <i class="bi bi-person-workspace"></i><span>Kehadiran Guru</span>
            </button>
            <a href="../tka_abm/analisis_ml.php" class="ks-sb-link" title="Analisis TKA &amp; ABM (ML)">
                <i class="bi bi-graph-up-arrow text-info"></i><span>Analisis TKA / ABM</span>
                <span class="ks-sb-badge">ML</span>
            </a>

            <div class="ks-sb-section">Organisasi &amp; Disiplin</div>
            <button type="button" class="ks-sb-link <?= $active_tab === 'osis' ? 'active' : '' ?>" data-ks-tab="osis" onclick="activateKsTab('osis')" title="Kelola OSIS">
                <i class="bi bi-award-fill"></i><span>Kelola OSIS</span>
                <span class="ks-sb-badge"><?= $cnt_osis ?></span>
            </button>
            <button type="button" class="ks-sb-link <?= $active_tab === 'mpk' ? 'active' : '' ?>" data-ks-tab="mpk" onclick="activateKsTab('mpk')" title="Kelola MPK">
                <i class="bi bi-bank2"></i><span>Kelola MPK</span>
                <span class="ks-sb-badge"><?= $cnt_mpk ?></span>
            </button>
            <button type="button" class="ks-sb-link <?= $active_tab === 'satgas' ? 'active' : '' ?>" data-ks-tab="satgas" onclick="activateKsTab('satgas')" title="Kelola Satgas">
                <i class="bi bi-shield-fill-check"></i><span>Kelola Satgas</span>
                <span class="ks-sb-badge"><?= $cnt_satgas ?></span>
            </button>
            <button type="button" class="ks-sb-link <?= $active_tab === 'pelanggaran' ? 'active' : '' ?>" data-ks-tab="pelanggaran" onclick="activateKsTab('pelanggaran')" title="Jenis &amp; Bobot Pelanggaran">
                <i class="bi bi-list-check"></i><span>Jenis Pelanggaran</span>
                <span class="ks-sb-badge"><?= $jumlah_jp_aktif ?></span>
            </button>

            <div class="ks-sb-section">Program &amp; Kegiatan</div>
            <button type="button" class="ks-sb-link <?= $active_tab === 'kegiatan' ? 'active' : '' ?>" data-ks-tab="kegiatan" onclick="activateKsTab('kegiatan')" title="Kegiatan Kesiswaan">
                <i class="bi bi-calendar-event-fill"></i><span>Kegiatan Kesiswaan</span>
                <span class="ks-sb-badge"><?= $kegiatan_aktif_count ?></span>
            </button>
            <button type="button" class="ks-sb-link <?= $active_tab === 'ekstra' ? 'active' : '' ?>" data-ks-tab="ekstra" onclick="activateKsTab('ekstra')" title="Ekstrakurikuler">
                <i class="bi bi-dribbble"></i><span>Ekstrakurikuler</span>
                <span class="ks-sb-badge"><?= $cnt_ekstra ?></span>
            </button>
            <button type="button" class="ks-sb-link <?= $active_tab === 'saran' ? 'active' : '' ?>" data-ks-tab="saran" onclick="activateKsTab('saran')" title="Kotak Saran Siswa">
                <i class="bi bi-chat-heart-fill"></i><span>Kotak Saran</span>
                <?php if (!empty($cnt_saran_baru)): ?>
                <span class="ks-sb-badge" style="background:#dc2626; color:#fff;"><?= (int)$cnt_saran_baru ?></span>
                <?php endif; ?>
            </button>
            <button type="button" class="ks-sb-link <?= $active_tab === 'pantun' ? 'active' : '' ?>" data-ks-tab="pantun" onclick="activateKsTab('pantun')" title="Manajemen Pantun Penyemangat SMK">
                <i class="bi bi-emoji-smile-fill text-warning"></i><span>Pantun Semangat</span>
            </button>

            <div class="ks-sb-section">Portal &amp; Akses</div>
            <a href="../pra_arkas/index.php" class="ks-sb-link" title="Pra-ARKAS (Usulan Anggaran)">
                <i class="bi bi-calculator-fill text-warning"></i><span>Pra-ARKAS</span>
            </a>
            <a href="../pengumuman_kegiatan.php" class="ks-sb-link" title="Pengumuman Kegiatan">
                <i class="bi bi-megaphone-fill text-warning"></i><span>Pengumuman Kegiatan</span>
            </a>
            <a href="../satgas/index.php" class="ks-sb-link" title="Portal Satgas">
                <i class="bi bi-shield-check"></i><span>Portal Satgas</span>
            </a>
            <a href="../../pages/osis/admin_dashboard.php" class="ks-sb-link" title="Pemilihan OSIS / MPK">
                <i class="bi bi-box2-heart"></i><span>Pemilihan OSIS/MPK</span>
            </a>
            <?php if ($has_multi_roles): ?>
            <a href="../../pilih_role.php" class="ks-sb-link" style="color:#fde68a;" title="Ganti Role Aktif">
                <i class="bi bi-arrow-left-right"></i><span>Ganti Role Aktif</span>
            </a>
            <?php endif; ?>
            <?php if ($is_admin): ?>
            <a href="../admin.php" class="ks-sb-link" title="Dashboard Admin">
                <i class="bi bi-arrow-left-circle"></i><span>Dashboard Admin</span>
            </a>
            <?php endif; ?>
        </nav>

        <div class="ks-sb-footer">
            <div class="ks-sb-user">
                <i class="bi bi-person-circle fs-5 text-warning flex-shrink-0"></i>
                <div class="min-w-0 ks-sb-user-text">
                    <div class="small fw-bold text-white text-truncate"><?= htmlspecialchars($nama_user) ?></div>
                    <div style="font-size:0.68rem; color:rgba(209,250,229,0.75);">Wakasek Kesiswaan</div>
                </div>
            </div>
            <a href="../../logout.php" class="ks-sb-link" style="background:rgba(220,38,38,0.28); color:#fecaca;" onclick="return confirm('Yakin ingin keluar?')" title="Logout">
                <i class="bi bi-box-arrow-right"></i><span>Logout</span>
            </a>
        </div>
    </aside>

    <!-- ==================== MAIN CONTENT ==================== -->
    <div class="ks-main">
        <header class="ks-topbar">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button type="button" class="btn btn-sm btn-outline-success d-lg-none rounded-3" onclick="toggleKsSidebar()" aria-label="Buka Menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="min-w-0">
                    <div class="fw-bold text-dark text-truncate" id="ksTopbarTitle" style="font-size:1rem;"><?= htmlspecialchars($active_title) ?></div>
                    <div class="small text-muted d-none d-sm-block" style="font-size:0.74rem;">Dashboard Wakil Kepala Sekolah Kesiswaan &bull; SMKN 1 Cikampek</div>
                </div>
            </div>
            <?php
                require_once __DIR__ . '/../../includes/pengumuman_kegiatan_db.php';
                echo pengumuman_kegiatan_render_topbar_widget($conn, 'kesiswaan', '../pengumuman_kegiatan.php');
            ?>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <button type="button" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3" onclick="openModalKegiatan()">
                    <i class="bi bi-calendar-plus-fill me-1"></i><span class="d-none d-md-inline">Tambah Kegiatan</span>
                </button>
                <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3" onclick="refreshActiveKsTab()" title="Muat Ulang Modul Aktif">
                    <i class="bi bi-arrow-clockwise"></i><span class="d-none d-md-inline ms-1">Segarkan</span>
                </button>
            </div>
        </header>

        <main class="ks-wrap">
            <!-- HERO PANCAWALUYA -->
            <section class="ks-hero">
                <div class="ks-hero-inner">
                    <div>
                        <div class="pw-eyebrow"><i class="bi bi-stars"></i> Bidang Kesiswaan &bull; SMKN 1 Cikampek</div>
                        <h1 class="h4 fw-bold mb-1">Dashboard Wakil Kepala Sekolah Kesiswaan</h1>
                        <p class="mb-0 opacity-75 small" style="max-width:720px;">
                            Pusat kendali kehadiran guru &amp; siswa, Deteksi Dini (ML/EWS), pengelolaan pengurus OSIS, MPK, Satgas Kedisiplinan, ekstrakurikuler, serta seluruh agenda kegiatan kesiswaan.
                        </p>
                        <div class="pw-pillars">
                            <span class="pw-pillar">Cageur</span>
                            <span class="pw-pillar">Bageur</span>
                            <span class="pw-pillar">Bener</span>
                            <span class="pw-pillar">Pinter</span>
                            <span class="pw-pillar">Singer</span>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3" onclick="activateKsTab('ews')">
                            <i class="bi bi-cpu-fill me-1"></i> Deteksi Presensi Siswa
                        </button>
                        <a href="../../pages/osis/admin_dashboard.php" class="btn btn-sm btn-outline-light fw-semibold rounded-pill px-3">
                            <i class="bi bi-box2-heart me-1"></i> Pemilihan OSIS/MPK
                        </a>
                    </div>
                </div>
            </section>

            <?php if ($flash_msg !== ''): ?>
                <div class="alert alert-<?= $flash_type === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show rounded-3 shadow-sm">
                    <i class="bi <?= $flash_type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>
                    <?= htmlspecialchars($flash_msg) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- 6 KPI CARDS -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="ks-kpi" onclick="activateKsTab('guru')">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Kehadiran Guru</div>
                        <div class="fs-4 fw-bold text-success mt-1"><?= $stat_guru['hadir'] ?><small class="fs-6 text-muted fw-normal"> / <?= $stat_guru['total'] ?></small></div>
                        <div class="small text-muted"><?= date('d M', strtotime($tgl_guru)) ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="ks-kpi blue" onclick="activateKsTab('ews')">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Kehadiran Siswa</div>
                        <div class="fs-4 fw-bold text-primary mt-1"><?= $stat_siswa['persen'] ?>%</div>
                        <div class="small text-muted">A: <?= $stat_siswa['alfa'] ?> · I: <?= $stat_siswa['izin'] ?> · S: <?= $stat_siswa['sakit'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="ks-kpi gold" onclick="activateKsTab('osis')">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Pengurus OSIS</div>
                        <div class="fs-4 fw-bold text-warning mt-1"><?= $cnt_osis ?></div>
                        <div class="small text-muted">Terdata</div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="ks-kpi purple" onclick="activateKsTab('mpk')">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Pengurus MPK</div>
                        <div class="fs-4 fw-bold" style="color:#7c3aed;"><?= $cnt_mpk ?></div>
                        <div class="small text-muted">Terdata</div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="ks-kpi red" onclick="activateKsTab('satgas')">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Anggota Satgas</div>
                        <div class="fs-4 fw-bold text-danger mt-1"><?= $cnt_satgas ?></div>
                        <div class="small text-muted">Penegak disiplin</div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="ks-kpi" onclick="activateKsTab('kegiatan')">
                        <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Kegiatan Aktif</div>
                        <div class="fs-4 fw-bold text-success mt-1"><?= $kegiatan_aktif_count ?></div>
                        <div class="small text-muted">Total <?= $cnt_kegiatan_total ?> agenda</div>
                    </div>
                </div>
            </div>

            <!-- SPA MODULE HOST -->
            <div id="ksTabHost">
                <?php include __DIR__ . '/modules/tab_' . $active_tab . '.php'; ?>
            </div>
        </main>

        <footer class="bg-white border-top text-center text-muted small py-3 mt-auto">
            &copy; <?= date('Y') ?> Bidang Kesiswaan SMKN 1 Cikampek &bull; Gapura Pancawaluya Jawa Barat
        </footer>
    </div>
</div>

<?php include __DIR__ . '/partials/modals.php'; ?>

<script>
window.KS_INITIAL_TAB = <?= json_encode($active_tab) ?>;
window.KS_TODAY = <?= json_encode($today) ?>;
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="../../assets/js/ks-dashboard.js?v=<?= $ksJsVer ?>"></script>
<script src="../../assets/js/kotak-saran-unit.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/kotak-saran-unit.js') ?: time() ?>"></script>
</body>
</html>

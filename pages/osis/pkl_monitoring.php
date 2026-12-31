<?php
session_start();
include '../../config/koneksi.php';
include '../../includes/pkl_monitoring_db.php';

if (!isset($_SESSION['login_siswa'])) {
    header("Location: ../../login_siswa.php");
    exit;
}

pkl_monitoring_ensure_tables($conn);

$id_siswa = (int)($_SESSION['siswa_id'] ?? 0);
$nama_siswa = $_SESSION['nama_siswa'] ?? 'Siswa';
$today = date('Y-m-d');

// Ambil info siswa & kelas
$nama_kelas = '';
$nis_siswa = '';
$id_kelas_siswa = 0;
$stmt_s = $conn->prepare("
    SELECT s.nama_siswa, s.nis, s.id_kelas, k.nama_kelas
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    WHERE s.id_siswa = ?
    LIMIT 1
");
if ($stmt_s) {
    $stmt_s->bind_param("i", $id_siswa);
    $stmt_s->execute();
    if ($rs = $stmt_s->get_result()->fetch_assoc()) {
        $nama_siswa = $rs['nama_siswa'] ?: $nama_siswa;
        $nis_siswa = $rs['nis'] ?? '';
        $id_kelas_siswa = (int)($rs['id_kelas'] ?? 0);
        $nama_kelas = $rs['nama_kelas'] ?? '';
    }
    $stmt_s->close();
}

// Ambil data PKL siswa
$pkl_data = null;
$has_pkl = false;
$id_pkl = 0;
$stmt_pkl = $conn->prepare("
    SELECT dp.*, p.nama_perusahaan, p.alamat AS alamat_perusahaan, p.pembimbing_industri AS pembimbing_industri_perusahaan,
           g.nama_guru AS nama_pembimbing
    FROM data_pkl dp
    LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan AND dp.id_perusahaan > 0
    LEFT JOIN guru g ON g.id_guru = dp.id_guru
    WHERE dp.id_siswa = ?
    ORDER BY dp.mulai DESC, dp.id_pkl DESC
    LIMIT 1
");
if ($stmt_pkl) {
    $stmt_pkl->bind_param("i", $id_siswa);
    $stmt_pkl->execute();
    if ($rp = $stmt_pkl->get_result()->fetch_assoc()) {
        $pkl_data = $rp;
        $has_pkl = true;
        $id_pkl = (int)$rp['id_pkl'];
    }
    $stmt_pkl->close();
}

$is_kelas_xii = pkl_is_kelas_xii($nama_kelas);
$is_eligible = $is_kelas_xii || $has_pkl;

// Ambil absensi hari ini (jika sudah ada)
$absen_hari_ini = null;
$stmt_today = $conn->prepare("SELECT * FROM pkl_absensi WHERE id_siswa = ? AND tanggal = ? LIMIT 1");
if ($stmt_today) {
    $stmt_today->bind_param("is", $id_siswa, $today);
    $stmt_today->execute();
    $absen_hari_ini = $stmt_today->get_result()->fetch_assoc();
    $stmt_today->close();
}

$flash_msg = '';
$flash_type = 'success';
$active_tab = isset($_GET['tab']) && $_GET['tab'] === 'jurnal' ? 'jurnal' : 'absen';
$root_dir = dirname(__DIR__, 2);

// Proses form POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $is_eligible) {
    $action = $_POST['action'] ?? '';

    if ($action === 'simpan_absen') {
        $active_tab = 'absen';
        $status = $_POST['status'] ?? 'hadir';
        if (!in_array($status, ['hadir', 'izin', 'sakit'], true)) {
            $status = 'hadir';
        }
        $keterangan = trim((string)($_POST['keterangan'] ?? ''));
        $lokasi = trim((string)($_POST['lokasi'] ?? ''));
        if ($lokasi === '' && $pkl_data && !empty($pkl_data['nama_perusahaan'])) {
            $lokasi = $pkl_data['nama_perusahaan'];
        }
        $base64_selfie = $_POST['foto_selfie_base64'] ?? '';

        // Wajib dari kamera langsung (file upload ditolak/diabaikan) + kompresi otomatis
        $upload = pkl_save_image_upload(null, $base64_selfie, 'selfie', $id_siswa, 'selfie', $root_dir);
        if (!$upload['ok']) {
            $flash_msg = $upload['error'];
            $flash_type = 'danger';
        } else {
            $foto_path = $upload['path'];
            $existing_foto = $absen_hari_ini['foto_selfie'] ?? null;

            if ($status === 'hadir' && empty($foto_path) && empty($existing_foto)) {
                $flash_msg = 'Foto selfie wajib diambil atau diunggah untuk absensi Hadir PKL.';
                $flash_type = 'danger';
            } else {
                $final_foto = $foto_path ?: $existing_foto;
                $now_dt = date('Y-m-d H:i:s');

                $stmt_save = $conn->prepare("
                    INSERT INTO pkl_absensi (id_pkl, id_siswa, tanggal, waktu_absen, status, foto_selfie, keterangan, lokasi, status_validasi)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'menunggu')
                    ON DUPLICATE KEY UPDATE
                        id_pkl = VALUES(id_pkl),
                        waktu_absen = VALUES(waktu_absen),
                        status = VALUES(status),
                        foto_selfie = VALUES(foto_selfie),
                        keterangan = VALUES(keterangan),
                        lokasi = VALUES(lokasi)
                ");
                if ($stmt_save) {
                    $stmt_save->bind_param("iissssss", $id_pkl, $id_siswa, $today, $now_dt, $status, $final_foto, $keterangan, $lokasi);
                    if ($stmt_save->execute()) {
                        // Hapus foto lama jika diganti foto baru
                        if ($foto_path && $existing_foto && $existing_foto !== $foto_path) {
                            $old_abs = $root_dir . '/' . ltrim($existing_foto, '/');
                            if (is_file($old_abs)) {
                                @unlink($old_abs);
                            }
                        }
                        $flash_msg = 'Absensi kehadiran PKL hari ini berhasil dikirim!';
                        $flash_type = 'success';
                    } else {
                        $flash_msg = 'Gagal menyimpan absensi PKL: ' . $stmt_save->error;
                        $flash_type = 'danger';
                    }
                    $stmt_save->close();
                } else {
                    $flash_msg = 'Gagal mempersiapkan penyimpanan absensi.';
                    $flash_type = 'danger';
                }
            }
        }

        // Refresh data absen hari ini
        $stmt_today = $conn->prepare("SELECT * FROM pkl_absensi WHERE id_siswa = ? AND tanggal = ? LIMIT 1");
        if ($stmt_today) {
            $stmt_today->bind_param("is", $id_siswa, $today);
            $stmt_today->execute();
            $absen_hari_ini = $stmt_today->get_result()->fetch_assoc();
            $stmt_today->close();
        }
    } elseif ($action === 'simpan_jurnal') {
        $active_tab = 'jurnal';
        $tgl_jurnal = trim((string)($_POST['tanggal'] ?? $today));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_jurnal)) {
            $tgl_jurnal = $today;
        }
        $judul = trim((string)($_POST['judul_kegiatan'] ?? ''));
        $kegiatan = trim((string)($_POST['kegiatan_harian'] ?? ''));
        $base64_kegiatan = $_POST['foto_kegiatan_base64'] ?? '';

        if ($kegiatan === '') {
            $flash_msg = 'Uraian kegiatan harian wajib diisi.';
            $flash_type = 'danger';
        } else {
            // Wajib dari kamera langsung (file upload ditolak/diabaikan) + kompresi otomatis
            $upload = pkl_save_image_upload(null, $base64_kegiatan, 'jurnal', $id_siswa, 'jurnal', $root_dir);
            if (!$upload['ok']) {
                $flash_msg = $upload['error'];
                $flash_type = 'danger';
            } else {
                $foto_kegiatan = $upload['path'];
                $stmt_j = $conn->prepare("
                    INSERT INTO pkl_jurnal (id_pkl, id_siswa, tanggal, judul_kegiatan, kegiatan_harian, foto_kegiatan, status_validasi)
                    VALUES (?, ?, ?, ?, ?, ?, 'menunggu')
                ");
                if ($stmt_j) {
                    $stmt_j->bind_param("iissss", $id_pkl, $id_siswa, $tgl_jurnal, $judul, $kegiatan, $foto_kegiatan);
                    if ($stmt_j->execute()) {
                        $flash_msg = 'Jurnal harian PKL berhasil dikirim ke pembimbing!';
                        $flash_type = 'success';
                    } else {
                        $flash_msg = 'Gagal menyimpan jurnal harian: ' . $stmt_j->error;
                        $flash_type = 'danger';
                    }
                    $stmt_j->close();
                } else {
                    $flash_msg = 'Gagal mempersiapkan penyimpanan jurnal.';
                    $flash_type = 'danger';
                }
            }
        }
    } elseif ($action === 'hapus_jurnal') {
        $active_tab = 'jurnal';
        $id_jurnal_del = (int)($_POST['id_jurnal'] ?? 0);
        if ($id_jurnal_del > 0) {
            $stmt_cek = $conn->prepare("SELECT foto_kegiatan, status_validasi FROM pkl_jurnal WHERE id_jurnal = ? AND id_siswa = ? LIMIT 1");
            if ($stmt_cek) {
                $stmt_cek->bind_param("ii", $id_jurnal_del, $id_siswa);
                $stmt_cek->execute();
                $row_del = $stmt_cek->get_result()->fetch_assoc();
                $stmt_cek->close();
                if ($row_del && $row_del['status_validasi'] === 'menunggu') {
                    $stmt_d = $conn->prepare("DELETE FROM pkl_jurnal WHERE id_jurnal = ? AND id_siswa = ?");
                    if ($stmt_d) {
                        $stmt_d->bind_param("ii", $id_jurnal_del, $id_siswa);
                        if ($stmt_d->execute()) {
                            if (!empty($row_del['foto_kegiatan'])) {
                                $abs_f = $root_dir . '/' . ltrim($row_del['foto_kegiatan'], '/');
                                if (is_file($abs_f)) {
                                    @unlink($abs_f);
                                }
                            }
                            $flash_msg = 'Jurnal harian berhasil dihapus.';
                            $flash_type = 'success';
                        }
                        $stmt_d->close();
                    }
                } else {
                    $flash_msg = 'Jurnal yang sudah divalidasi pembimbing tidak dapat dihapus.';
                    $flash_type = 'danger';
                }
            }
        }
    }
}

// Ambil riwayat absensi PKL siswa
$riwayat_absen = [];
$total_hadir_pkl = 0;
$total_izin_pkl = 0;
$total_sakit_pkl = 0;
$stmt_ra = $conn->prepare("SELECT * FROM pkl_absensi WHERE id_siswa = ? ORDER BY tanggal DESC, waktu_absen DESC LIMIT 60");
if ($stmt_ra) {
    $stmt_ra->bind_param("i", $id_siswa);
    $stmt_ra->execute();
    $res_ra = $stmt_ra->get_result();
    while ($r = $res_ra->fetch_assoc()) {
        $riwayat_absen[] = $r;
        if ($r['status'] === 'hadir') $total_hadir_pkl++;
        elseif ($r['status'] === 'izin') $total_izin_pkl++;
        elseif ($r['status'] === 'sakit') $total_sakit_pkl++;
    }
    $stmt_ra->close();
}

// Ambil riwayat jurnal harian PKL siswa
$riwayat_jurnal = [];
$stmt_rj = $conn->prepare("SELECT * FROM pkl_jurnal WHERE id_siswa = ? ORDER BY tanggal DESC, id_jurnal DESC LIMIT 60");
if ($stmt_rj) {
    $stmt_rj->bind_param("i", $id_siswa);
    $stmt_rj->execute();
    $res_rj = $stmt_rj->get_result();
    while ($r = $res_rj->fetch_assoc()) {
        $riwayat_jurnal[] = $r;
    }
    $stmt_rj->close();
}

function pkl_badge_validasi($status)
{
    if ($status === 'disetujui') return ['Disetujui', '#d1fae5', '#065f46'];
    if ($status === 'ditolak') return ['Ditolak', '#fee2e2', '#991b1b'];
    if ($status === 'revisi') return ['Perlu Revisi', '#fef3c7', '#92400e'];
    return ['Menunggu Review', '#e0f2fe', '#075985'];
}

function pkl_badge_kehadiran($status)
{
    if ($status === 'hadir') return ['Hadir', '#d1fae5', '#065f46'];
    if ($status === 'izin') return ['Izin', '#dbeafe', '#1e40af'];
    if ($status === 'sakit') return ['Sakit', '#fef3c7', '#92400e'];
    return [ucfirst((string)$status), '#f1f5f9', '#475569'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Monitoring & Jurnal PKL - Siswa</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
body { background: #eafaf7; color: #16302d; min-height: 100vh; display: flex; }
.sidebar {
    width: 260px; min-width: 260px; min-height: 100vh;
    background: linear-gradient(180deg, #0b6e63 0%, #0a4d46 100%);
    color: #fff; padding: 24px 18px; display: flex; flex-direction: column; gap: 18px;
}
.brand-box { display: flex; align-items: center; gap: 12px; padding-bottom: 14px; border-bottom: 1px solid rgba(255,255,255,0.14); }
.brand-icon { width: 42px; height: 42px; border-radius: 12px; background: rgba(255,255,255,0.16); display: grid; place-items: center; font-size: 1.3rem; }
.brand-box h2 { font-size: 1.05rem; line-height: 1.2; }
.brand-box small { font-size: 0.78rem; color: rgba(255,255,255,0.75); }
.nav-group { display: flex; flex-direction: column; gap: 8px; }
.nav-item {
    display: flex; align-items: center; gap: 12px; min-height: 46px;
    padding: 11px 14px; border-radius: 10px; text-decoration: none; color: #fff;
    background: rgba(255,255,255,0.08); font-weight: 600; font-size: 0.94rem; transition: 0.2s ease;
}
.nav-item:hover, .nav-item.active { background: rgba(255,255,255,0.2); }
.nav-item.logout { background: #d95b5b; margin-top: 10px; }

.main { flex: 1; min-width: 0; padding: 26px 28px 40px; max-width: 1180px; }
.mobile-topbar {
    display: none; position: fixed; top: 0; left: 0; right: 0; z-index: 1000;
    background: #0b6e63; color: #fff; padding: 12px 16px;
    align-items: center; justify-content: space-between; box-shadow: 0 3px 12px rgba(0,0,0,0.15);
}
.mobile-topbar button {
    background: rgba(255,255,255,0.16); color: #fff; border: 0; width: 38px; height: 38px;
    border-radius: 10px; font-size: 1.25rem; cursor: pointer;
}
.sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.45); z-index: 1001; }

.hero-card {
    background: linear-gradient(120deg, #065f46 0%, #0b6e63 58%, #0f766e 100%);
    color: #fff; border-radius: 18px; padding: 22px 24px; margin-bottom: 20px;
    box-shadow: 0 12px 28px rgba(6, 95, 70, 0.18);
    display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;
}
.hero-card h1 { font-size: 1.45rem; margin-bottom: 4px; }
.hero-card p { font-size: 0.9rem; color: rgba(255,255,255,0.86); }
.hero-pill {
    display: inline-flex; align-items: center; gap: 7px; padding: 7px 14px;
    border-radius: 999px; background: rgba(255,255,255,0.16); font-size: 0.85rem; font-weight: 600;
}

.alert-box {
    padding: 13px 16px; border-radius: 12px; margin-bottom: 18px; font-weight: 600; font-size: 0.92rem;
    display: flex; align-items: center; gap: 10px;
}
.alert-success { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
.alert-danger { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

.stats-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 20px; }
.stat-card {
    background: #fff; border-radius: 14px; padding: 16px 18px;
    box-shadow: 0 6px 18px rgba(15, 39, 40, 0.06); border: 1px solid #dceee9;
}
.stat-card .lbl { font-size: 0.8rem; color: #5b6b6a; font-weight: 600; }
.stat-card .val { font-size: 1.5rem; font-weight: 800; color: #0b6e63; margin-top: 4px; }
.stat-card .sub { font-size: 0.78rem; color: #64748b; margin-top: 2px; }

.tabs-bar {
    display: flex; gap: 10px; margin-bottom: 18px; flex-wrap: wrap;
}
.tab-btn {
    border: 1px solid #c7e2dd; background: #fff; color: #0d544d;
    padding: 11px 18px; border-radius: 12px; font-weight: 700; font-size: 0.94rem;
    cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: 0.2s;
}
.tab-btn.active {
    background: #0b6e63; color: #fff; border-color: #0b6e63;
    box-shadow: 0 6px 16px rgba(11, 110, 99, 0.22);
}

.tab-panel { display: none; }
.tab-panel.active { display: block; }

.card-box {
    background: #fff; border-radius: 16px; padding: 22px; margin-bottom: 20px;
    box-shadow: 0 8px 24px rgba(15, 39, 40, 0.07); border: 1px solid #e2f1ee;
}
.card-box h2 { font-size: 1.12rem; color: #0a4d46; margin-bottom: 6px; display: flex; align-items: center; gap: 8px; }
.card-box .desc { font-size: 0.88rem; color: #5b6b6a; margin-bottom: 18px; }

.form-grid { display: grid; gap: 15px; }
.form-label { display: block; font-size: 0.86rem; font-weight: 700; color: #164e47; margin-bottom: 6px; }
.form-control {
    width: 100%; padding: 11px 13px; border: 1.5px solid #cbdcd9; border-radius: 11px;
    font-size: 0.94rem; color: #16302d; background: #fcfffe; transition: border-color 0.2s;
}
.form-control:focus { outline: none; border-color: #0b6e63; background: #fff; }
textarea.form-control { min-height: 108px; resize: vertical; line-height: 1.5; }

.status-radio-group { display: flex; gap: 10px; flex-wrap: wrap; }
.status-radio { flex: 1; min-width: 95px; }
.status-radio input { display: none; }
.status-radio label {
    display: flex; align-items: center; justify-content: center; gap: 7px;
    padding: 11px 14px; border-radius: 11px; border: 1.5px solid #cbdcd9;
    font-weight: 700; font-size: 0.9rem; cursor: pointer; background: #f8fcfb; color: #365652; transition: 0.2s;
}
.status-radio input:checked + label {
    background: #0b6e63; color: #fff; border-color: #0b6e63;
}

.camera-box {
    border: 2px dashed #99cfc7; border-radius: 14px; padding: 16px; background: #f5fbfa; text-align: center;
}
.camera-actions { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; margin-bottom: 12px; }
.btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 7px;
    padding: 10px 16px; border-radius: 10px; border: 0; font-weight: 700; font-size: 0.9rem;
    cursor: pointer; text-decoration: none; transition: 0.2s;
}
.btn-primary { background: #0b6e63; color: #fff; }
.btn-primary:hover { background: #08564d; }
.btn-outline { background: #fff; color: #0b6e63; border: 1.5px solid #0b6e63; }
.btn-outline:hover { background: #e8f7f4; }
.btn-danger-soft { background: #fee2e2; color: #991b1b; padding: 6px 11px; font-size: 0.8rem; }
.btn-lg { padding: 13px 22px; font-size: 0.98rem; width: 100%; }

video.cam-video {
    width: 100%; max-width: 360px; border-radius: 12px; background: #0f172a; display: none; margin: 10px auto;
}
.preview-img {
    width: 100%; max-width: 320px; max-height: 280px; object-fit: cover;
    border-radius: 12px; border: 2px solid #0b6e63; display: none; margin: 10px auto 0;
}

.history-list { display: grid; gap: 12px; }
.history-item {
    display: flex; gap: 14px; align-items: flex-start; padding: 14px;
    border: 1px solid #e0efec; border-radius: 14px; background: #fafefd;
}
.history-thumb {
    width: 82px; height: 82px; flex: 0 0 82px; border-radius: 11px;
    object-fit: cover; border: 1px solid #cbdcd9; cursor: pointer; background: #e2e8f0;
}
.history-thumb-placeholder {
    width: 82px; height: 82px; flex: 0 0 82px; border-radius: 11px;
    display: grid; place-items: center; background: #e6f4f1; color: #0b6e63; font-size: 1.5rem;
}
.history-body { flex: 1; min-width: 0; }
.history-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 5px; }
.pill {
    display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 0.76rem; font-weight: 700;
}
.note-pembimbing {
    margin-top: 8px; padding: 8px 11px; border-radius: 9px; background: #fef9c3; color: #854d0e; font-size: 0.83rem;
}

.lightbox {
    position: fixed; inset: 0; background: rgba(10, 20, 20, 0.84); z-index: 2000;
    display: none; align-items: center; justify-content: center; padding: 20px;
}
.lightbox.open { display: flex; }
.lightbox-inner { max-width: 680px; width: 100%; text-align: center; }
.lightbox-inner img { max-width: 100%; max-height: 78vh; border-radius: 14px; box-shadow: 0 18px 40px rgba(0,0,0,0.45); }
.lightbox-caption { color: #fff; margin-top: 10px; font-size: 0.92rem; }
.lightbox-close {
    position: fixed; top: 18px; right: 20px; background: rgba(255,255,255,0.2); color: #fff;
    border: 0; width: 42px; height: 42px; border-radius: 50%; font-size: 1.3rem; cursor: pointer;
}

@media (max-width: 820px) {
    body { display: block; }
    .mobile-topbar { display: flex; }
    .sidebar {
        position: fixed; inset: 0 auto 0 0; z-index: 1002;
        transform: translateX(-100%); transition: transform 0.25s ease;
    }
    .sidebar.active { transform: translateX(0); }
    .sidebar-overlay.active { display: block; }
    .main { padding: 76px 14px 32px; }
    .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .history-item { flex-direction: column; }
    .history-thumb, .history-thumb-placeholder { width: 100%; height: 180px; flex: none; }
}
</style>
</head>
<body>
    <div class="mobile-topbar">
        <button type="button" onclick="toggleStudentSidebar()" aria-label="Menu"><i class="bi bi-list"></i></button>
        <strong>Monitoring &amp; Jurnal PKL</strong>
        <a href="dashboard.php" style="color:#fff;font-size:1.2rem;" title="Dashboard"><i class="bi bi-house"></i></a>
    </div>

    <aside class="sidebar" id="studentSidebar">
        <div class="brand-box">
            <div class="brand-icon"><i class="bi bi-briefcase-fill"></i></div>
            <div>
                <h2>Portal Siswa PKL</h2>
                <small><?= htmlspecialchars($nama_kelas ?: 'Kelas XII') ?></small>
            </div>
        </div>
        <nav class="nav-group">
            <a href="dashboard.php" class="nav-item"><i class="bi bi-speedometer2"></i><span>Dashboard</span></a>
            <a href="pkl_monitoring.php" class="nav-item active"><i class="bi bi-camera-fill"></i><span>Absensi &amp; Jurnal PKL</span></a>
            <a href="cek_fisik.php" class="nav-item"><i class="bi bi-heart-pulse"></i><span>Cek Kondisi Fisik</span></a>
            <a href="asesmen_bpbk.php" class="nav-item"><i class="bi bi-clipboard2-pulse"></i><span>Asesmen BP BK</span></a>
            <a href="../../dashboard/logout.php" class="nav-item logout"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a>
        </nav>
    </aside>
    <div class="sidebar-overlay" id="studentSidebarOverlay" onclick="toggleStudentSidebar(false)"></div>

    <main class="main">
        <section class="hero-card">
            <div>
                <h1><i class="bi bi-geo-alt-fill" style="margin-right:8px;"></i>Monitoring Kehadiran &amp; Jurnal PKL</h1>
                <p>
                    <strong><?= htmlspecialchars($nama_siswa) ?></strong>
                    <?php if ($nama_kelas !== ''): ?> &bull; <?= htmlspecialchars($nama_kelas) ?><?php endif; ?>
                    <?php if ($pkl_data && !empty($pkl_data['nama_perusahaan'])): ?>
                        &bull; <?= htmlspecialchars($pkl_data['nama_perusahaan']) ?>
                    <?php endif; ?>
                </p>
            </div>
            <div class="hero-pill">
                <i class="bi bi-calendar-event"></i>
                <span><?= date('d M Y') ?></span>
            </div>
        </section>

        <?php if ($flash_msg !== ''): ?>
            <div class="alert-box <?= $flash_type === 'success' ? 'alert-success' : 'alert-danger' ?>">
                <i class="bi <?= $flash_type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?>"></i>
                <span><?= htmlspecialchars($flash_msg) ?></span>
            </div>
        <?php endif; ?>

        <?php if (!$is_eligible): ?>
            <div class="card-box" style="text-align:center; padding: 38px 24px;">
                <div style="font-size:3rem; color:#0b6e63; margin-bottom:10px;"><i class="bi bi-info-circle"></i></div>
                <h2 style="justify-content:center;">Fitur Khusus Siswa Kelas XII / Peserta PKL</h2>
                <p class="desc" style="max-width:520px; margin:8px auto 18px;">
                    Halaman absensi selfie dan jurnal harian PKL ini hanya tersedia untuk siswa kelas XII atau siswa yang sudah terdaftar pada data PKL.
                </p>
                <a href="dashboard.php" class="btn btn-primary"><i class="bi bi-arrow-left"></i> Kembali ke Dashboard</a>
            </div>
        <?php else: ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="lbl">Absen Hari Ini</div>
                <div class="val" style="font-size:1.15rem; color:<?= $absen_hari_ini ? '#065f46' : '#b45309' ?>;">
                    <?= $absen_hari_ini ? 'Sudah (' . ucfirst($absen_hari_ini['status']) . ')' : 'Belum Absen' ?>
                </div>
                <div class="sub"><?= $absen_hari_ini ? date('H:i', strtotime($absen_hari_ini['waktu_absen'])) . ' WIB' : 'Segera kirim selfie' ?></div>
            </div>
            <div class="stat-card">
                <div class="lbl">Total Hadir PKL</div>
                <div class="val"><?= $total_hadir_pkl ?></div>
                <div class="sub">Izin: <?= $total_izin_pkl ?> &bull; Sakit: <?= $total_sakit_pkl ?></div>
            </div>
            <div class="stat-card">
                <div class="lbl">Jurnal Harian</div>
                <div class="val"><?= count($riwayat_jurnal) ?></div>
                <div class="sub">Laporan terkirim</div>
            </div>
            <div class="stat-card">
                <div class="lbl">Pembimbing Sekolah</div>
                <div class="val" style="font-size:0.95rem; line-height:1.3;">
                    <?= htmlspecialchars($pkl_data['nama_pembimbing'] ?? 'Belum ditentukan') ?>
                </div>
                <div class="sub"><?= htmlspecialchars($pkl_data['nama_perusahaan'] ?? 'Menunggu penempatan') ?></div>
            </div>
        </div>

        <div class="tabs-bar">
            <button type="button" class="tab-btn <?= $active_tab === 'absen' ? 'active' : '' ?>" data-tab="absen" onclick="switchPklTab('absen')">
                <i class="bi bi-person-bounding-box"></i> Absen Selfie PKL
            </button>
            <button type="button" class="tab-btn <?= $active_tab === 'jurnal' ? 'active' : '' ?>" data-tab="jurnal" onclick="switchPklTab('jurnal')">
                <i class="bi bi-journal-richtext"></i> Jurnal Harian PKL
            </button>
        </div>

        <!-- TAB 1: ABSENSI SELFIE PKL -->
        <section id="panel-absen" class="tab-panel <?= $active_tab === 'absen' ? 'active' : '' ?>">
            <div class="card-box">
                <h2><i class="bi bi-camera-fill"></i> Kirim Absensi Kehadiran PKL (Foto Selfie)</h2>
                <p class="desc">Ambil foto selfie di lokasi PKL sebagai bukti kehadiran harian. Data akan langsung tampil di halaman pembimbing PKL.</p>

                <?php if ($absen_hari_ini): ?>
                    <div class="alert-box alert-success" style="margin-bottom:16px;">
                        <i class="bi bi-check-circle-fill"></i>
                        <span>Anda sudah mengirim absen hari ini pukul <strong><?= date('H:i', strtotime($absen_hari_ini['waktu_absen'])) ?> WIB</strong> (Status: <strong><?= ucfirst($absen_hari_ini['status']) ?></strong>). Anda dapat memperbarui foto/keterangan di bawah jika diperlukan.</span>
                    </div>
                <?php endif; ?>

                <form method="POST" id="formAbsenPkl" class="form-grid">
                    <input type="hidden" name="action" value="simpan_absen">
                    <input type="hidden" name="foto_selfie_base64" id="foto_selfie_base64">

                    <div>
                        <span class="form-label">Status Kehadiran Hari Ini</span>
                        <div class="status-radio-group">
                            <?php $cur_st = $absen_hari_ini['status'] ?? 'hadir'; ?>
                            <div class="status-radio">
                                <input type="radio" id="st_hadir" name="status" value="hadir" <?= $cur_st === 'hadir' ? 'checked' : '' ?>>
                                <label for="st_hadir"><i class="bi bi-check-circle"></i> Hadir</label>
                            </div>
                            <div class="status-radio">
                                <input type="radio" id="st_izin" name="status" value="izin" <?= $cur_st === 'izin' ? 'checked' : '' ?>>
                                <label for="st_izin"><i class="bi bi-envelope-paper"></i> Izin</label>
                            </div>
                            <div class="status-radio">
                                <input type="radio" id="st_sakit" name="status" value="sakit" <?= $cur_st === 'sakit' ? 'checked' : '' ?>>
                                <label for="st_sakit"><i class="bi bi-bandaid"></i> Sakit</label>
                            </div>
                        </div>
                    </div>

                    <div>
                        <span class="form-label">Foto Selfie Kehadiran <small style="font-weight:500;color:#64748b;">(Wajib kamera langsung untuk status Hadir)</small></span>
                        <div class="camera-box">
                            <div class="camera-actions">
                                <button type="button" class="btn btn-primary" id="btnStartSelfie" onclick="toggleCamera('selfie')">
                                    <i class="bi bi-camera-video"></i> Buka Kamera Selfie
                                </button>
                                <button type="button" class="btn btn-primary" id="btnCaptureSelfie" onclick="captureCamera('selfie')" style="display:none; background:#d97706;">
                                    <i class="bi bi-camera-fill"></i> Jepret Selfie
                                </button>
                                <button type="button" class="btn btn-outline" id="btnRetakeSelfie" onclick="retakeCamera('selfie')" style="display:none;">
                                    <i class="bi bi-arrow-repeat"></i> Ambil Ulang
                                </button>
                            </div>
                            <video id="selfieVideo" class="cam-video" autoplay playsinline muted></video>
                            <canvas id="selfieCanvas" style="display:none;"></canvas>
                            <img id="selfiePreview" class="preview-img"
                                 src="<?= !empty($absen_hari_ini['foto_selfie']) ? '../../' . htmlspecialchars($absen_hari_ini['foto_selfie']) : '' ?>"
                                 style="<?= !empty($absen_hari_ini['foto_selfie']) ? 'display:block;' : '' ?>"
                                 alt="Preview Selfie">
                            <div id="selfieHint" style="font-size:0.8rem; color:#64748b; margin-top:8px;">
                                Foto hanya dapat diambil langsung dari kamera perangkat (tidak bisa dari galeri/file) dan otomatis dikompres ke ukuran kecil.
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="form-label" for="inputLokasi">Lokasi / Tempat PKL</label>
                        <div style="display:flex; gap:8px;">
                            <input type="text" class="form-control" id="inputLokasi" name="lokasi"
                                   value="<?= htmlspecialchars($absen_hari_ini['lokasi'] ?? ($pkl_data['nama_perusahaan'] ?? '')) ?>"
                                   placeholder="Nama perusahaan / lokasi PKL">
                            <button type="button" class="btn btn-outline" onclick="ambilKoordinatGps()" title="Tambahkan koordinat GPS" style="white-space:nowrap;">
                                <i class="bi bi-crosshair"></i> GPS
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="form-label" for="inputKetAbsen">Keterangan Tambahan (Opsional)</label>
                        <input type="text" class="form-control" id="inputKetAbsen" name="keterangan"
                               value="<?= htmlspecialchars($absen_hari_ini['keterangan'] ?? '') ?>"
                               placeholder="Contoh: Shift pagi / alasan izin atau sakit">
                    </div>

                    <div>
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="bi bi-send-check-fill"></i> <?= $absen_hari_ini ? 'Perbarui Absensi Hari Ini' : 'Kirim Absensi Selfie Sekarang' ?>
                        </button>
                    </div>
                </form>
            </div>

            <div class="card-box">
                <h2><i class="bi bi-clock-history"></i> Riwayat Kehadiran PKL</h2>
                <p class="desc">Daftar absensi selfie yang sudah Anda kirimkan.</p>
                <?php if (empty($riwayat_absen)): ?>
                    <p style="color:#64748b; text-align:center; padding:18px 0;">Belum ada riwayat absensi PKL.</p>
                <?php else: ?>
                    <div class="history-list">
                        <?php foreach ($riwayat_absen as $ab):
                            $bk = pkl_badge_kehadiran($ab['status']);
                            $bv = pkl_badge_validasi($ab['status_validasi']);
                        ?>
                        <div class="history-item">
                            <?php if (!empty($ab['foto_selfie'])): ?>
                                <img src="../../<?= htmlspecialchars($ab['foto_selfie']) ?>" alt="Selfie" class="history-thumb"
                                     onclick="openLightbox('../../<?= htmlspecialchars($ab['foto_selfie'], ENT_QUOTES) ?>', 'Absensi <?= date('d M Y', strtotime($ab['tanggal'])) ?> • <?= date('H:i', strtotime($ab['waktu_absen'])) ?> WIB')">
                            <?php else: ?>
                                <div class="history-thumb-placeholder"><i class="bi bi-person-circle"></i></div>
                            <?php endif; ?>
                            <div class="history-body">
                                <div class="history-top">
                                    <strong><?= date('d M Y', strtotime($ab['tanggal'])) ?> &bull; <?= date('H:i', strtotime($ab['waktu_absen'])) ?> WIB</strong>
                                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <span class="pill" style="background:<?= $bk[1] ?>; color:<?= $bk[2] ?>;"><?= $bk[0] ?></span>
                                        <span class="pill" style="background:<?= $bv[1] ?>; color:<?= $bv[2] ?>;"><?= $bv[0] ?></span>
                                    </div>
                                </div>
                                <?php if (!empty($ab['lokasi'])): ?>
                                    <div style="font-size:0.84rem; color:#475569;"><i class="bi bi-geo-alt"></i> <?= htmlspecialchars($ab['lokasi']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($ab['keterangan'])): ?>
                                    <div style="font-size:0.86rem; color:#1e293b; margin-top:4px;"><?= htmlspecialchars($ab['keterangan']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($ab['catatan_pembimbing'])): ?>
                                    <div class="note-pembimbing">
                                        <strong>Catatan Pembimbing:</strong> <?= htmlspecialchars($ab['catatan_pembimbing']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- TAB 2: JURNAL HARIAN PKL -->
        <section id="panel-jurnal" class="tab-panel <?= $active_tab === 'jurnal' ? 'active' : '' ?>">
            <div class="card-box">
                <h2><i class="bi bi-journal-plus"></i> Kirim Jurnal Harian PKL</h2>
                <p class="desc">Laporkan kegiatan harian yang Anda kerjakan di tempat PKL beserta foto dokumentasi kegiatan.</p>

                <form method="POST" id="formJurnalPkl" class="form-grid">
                    <input type="hidden" name="action" value="simpan_jurnal">
                    <input type="hidden" name="foto_kegiatan_base64" id="foto_kegiatan_base64">

                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px;">
                        <div>
                            <label class="form-label" for="tglJurnal">Tanggal Kegiatan</label>
                            <input type="date" class="form-control" id="tglJurnal" name="tanggal" value="<?= htmlspecialchars($today) ?>" max="<?= htmlspecialchars($today) ?>" required>
                        </div>
                        <div>
                            <label class="form-label" for="judulJurnal">Judul / Topik Kegiatan</label>
                            <input type="text" class="form-control" id="judulJurnal" name="judul_kegiatan" placeholder="Contoh: Perawatan jaringan LAN / input data gudang">
                        </div>
                    </div>

                    <div>
                        <label class="form-label" for="kegiatanJurnal">Uraian Kegiatan Harian <span style="color:#dc2626;">*</span></label>
                        <textarea class="form-control" id="kegiatanJurnal" name="kegiatan_harian" required
                                  placeholder="Jelaskan secara ringkas dan jelas pekerjaan atau praktik yang dilakukan hari ini..."></textarea>
                    </div>

                    <div>
                        <span class="form-label">Foto Kegiatan Harian <small style="font-weight:500;color:#64748b;">(Kamera langsung)</small></span>
                        <div class="camera-box">
                            <div class="camera-actions">
                                <button type="button" class="btn btn-primary" id="btnStartKegiatan" onclick="toggleCamera('kegiatan')">
                                    <i class="bi bi-camera-video"></i> Buka Kamera Kegiatan
                                </button>
                                <button type="button" class="btn btn-outline" id="btnSwitchKegiatan" onclick="switchKegiatanFacing()" style="display:none;">
                                    <i class="bi bi-arrow-left-right"></i> Ganti Kamera
                                </button>
                                <button type="button" class="btn btn-primary" id="btnCaptureKegiatan" onclick="captureCamera('kegiatan')" style="display:none; background:#d97706;">
                                    <i class="bi bi-camera-fill"></i> Jepret Foto
                                </button>
                                <button type="button" class="btn btn-outline" id="btnRetakeKegiatan" onclick="retakeCamera('kegiatan')" style="display:none;">
                                    <i class="bi bi-arrow-repeat"></i> Ambil Ulang
                                </button>
                            </div>
                            <video id="kegiatanVideo" class="cam-video" autoplay playsinline muted></video>
                            <canvas id="kegiatanCanvas" style="display:none;"></canvas>
                            <img id="kegiatanPreview" class="preview-img" alt="Preview Foto Kegiatan">
                            <div id="kegiatanHint" style="font-size:0.8rem; color:#64748b; margin-top:8px;">
                                Foto dokumentasi hanya dapat diambil langsung dari kamera perangkat (tidak bisa dari galeri/file) dan otomatis dikompres agar ukuran kecil.
                            </div>
                        </div>
                    </div>

                    <div>
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="bi bi-send-fill"></i> Kirim Jurnal Harian
                        </button>
                    </div>
                </form>
            </div>

            <div class="card-box">
                <h2><i class="bi bi-journal-text"></i> Riwayat Jurnal Harian PKL</h2>
                <p class="desc">Semua laporan kegiatan harian yang telah Anda kirimkan.</p>
                <?php if (empty($riwayat_jurnal)): ?>
                    <p style="color:#64748b; text-align:center; padding:18px 0;">Belum ada jurnal harian yang dikirim.</p>
                <?php else: ?>
                    <div class="history-list">
                        <?php foreach ($riwayat_jurnal as $jn):
                            $bv = pkl_badge_validasi($jn['status_validasi']);
                        ?>
                        <div class="history-item">
                            <?php if (!empty($jn['foto_kegiatan'])): ?>
                                <img src="../../<?= htmlspecialchars($jn['foto_kegiatan']) ?>" alt="Foto Kegiatan" class="history-thumb"
                                     onclick="openLightbox('../../<?= htmlspecialchars($jn['foto_kegiatan'], ENT_QUOTES) ?>', 'Jurnal <?= date('d M Y', strtotime($jn['tanggal'])) ?> — <?= htmlspecialchars($jn['judul_kegiatan'] ?: 'Kegiatan Harian', ENT_QUOTES) ?>')">
                            <?php else: ?>
                                <div class="history-thumb-placeholder"><i class="bi bi-journal-check"></i></div>
                            <?php endif; ?>
                            <div class="history-body">
                                <div class="history-top">
                                    <div>
                                        <strong><?= date('d M Y', strtotime($jn['tanggal'])) ?></strong>
                                        <?php if (!empty($jn['judul_kegiatan'])): ?>
                                            &mdash; <span style="color:#0b6e63; font-weight:700;"><?= htmlspecialchars($jn['judul_kegiatan']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="pill" style="background:<?= $bv[1] ?>; color:<?= $bv[2] ?>;"><?= $bv[0] ?></span>
                                </div>
                                <div style="font-size:0.9rem; color:#1e293b; line-height:1.5; white-space:pre-line;"><?= htmlspecialchars($jn['kegiatan_harian']) ?></div>
                                <?php if (!empty($jn['catatan_pembimbing'])): ?>
                                    <div class="note-pembimbing">
                                        <strong>Catatan Pembimbing:</strong> <?= htmlspecialchars($jn['catatan_pembimbing']) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($jn['status_validasi'] === 'menunggu'): ?>
                                    <form method="POST" style="margin-top:9px;" onsubmit="return confirm('Hapus jurnal harian ini?');">
                                        <input type="hidden" name="action" value="hapus_jurnal">
                                        <input type="hidden" name="id_jurnal" value="<?= (int)$jn['id_jurnal'] ?>">
                                        <button type="submit" class="btn btn-danger-soft"><i class="bi bi-trash"></i> Hapus</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <?php endif; ?>
    </main>

    <!-- Lightbox Preview -->
    <div class="lightbox" id="photoLightbox" onclick="closeLightbox(event)">
        <button type="button" class="lightbox-close" onclick="closeLightbox()" aria-label="Tutup">&times;</button>
        <div class="lightbox-inner">
            <img id="lightboxImg" src="" alt="Preview">
            <div class="lightbox-caption" id="lightboxCaption"></div>
        </div>
    </div>

<script>
const cameraState = {
    selfie: {
        stream: null,
        facing: 'user',
        videoId: 'selfieVideo',
        canvasId: 'selfieCanvas',
        previewId: 'selfiePreview',
        hiddenId: 'foto_selfie_base64',
        hintId: 'selfieHint',
        btnStartId: 'btnStartSelfie',
        btnCaptureId: 'btnCaptureSelfie',
        btnRetakeId: 'btnRetakeSelfie',
        btnSwitchId: null,
        openLabel: '<i class="bi bi-camera-video"></i> Buka Kamera Selfie'
    },
    kegiatan: {
        stream: null,
        facing: 'environment',
        videoId: 'kegiatanVideo',
        canvasId: 'kegiatanCanvas',
        previewId: 'kegiatanPreview',
        hiddenId: 'foto_kegiatan_base64',
        hintId: 'kegiatanHint',
        btnStartId: 'btnStartKegiatan',
        btnCaptureId: 'btnCaptureKegiatan',
        btnRetakeId: 'btnRetakeKegiatan',
        btnSwitchId: 'btnSwitchKegiatan',
        openLabel: '<i class="bi bi-camera-video"></i> Buka Kamera Kegiatan'
    }
};

function toggleStudentSidebar(force) {
    const sb = document.getElementById('studentSidebar');
    const ov = document.getElementById('studentSidebarOverlay');
    const willOpen = typeof force === 'boolean' ? force : !sb.classList.contains('active');
    sb.classList.toggle('active', willOpen);
    ov.classList.toggle('active', willOpen);
}

function switchPklTab(tabName) {
    stopAllCameras();
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.tab === tabName);
    });
    document.querySelectorAll('.tab-panel').forEach(panel => {
        panel.classList.toggle('active', panel.id === 'panel-' + tabName);
    });
}

if (window.location.hash === '#tab-jurnal') {
    switchPklTab('jurnal');
}

function stopCamera(mode) {
    const cfg = cameraState[mode];
    if (!cfg) return;
    if (cfg.stream) {
        cfg.stream.getTracks().forEach(t => t.stop());
        cfg.stream = null;
    }
    const video = document.getElementById(cfg.videoId);
    const btnStart = document.getElementById(cfg.btnStartId);
    const btnCapture = document.getElementById(cfg.btnCaptureId);
    const btnSwitch = cfg.btnSwitchId ? document.getElementById(cfg.btnSwitchId) : null;
    if (video) {
        video.srcObject = null;
        video.style.display = 'none';
    }
    if (btnCapture) btnCapture.style.display = 'none';
    if (btnSwitch) btnSwitch.style.display = 'none';
    if (btnStart) btnStart.innerHTML = cfg.openLabel;
}

function stopAllCameras() {
    stopCamera('selfie');
    stopCamera('kegiatan');
}

async function startCamera(mode) {
    const cfg = cameraState[mode];
    if (!cfg) return;
    stopAllCameras();

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        alert('Kamera langsung tidak tersedia pada browser/koneksi ini. Pastikan halaman diakses melalui HTTPS (atau localhost) dan izinkan akses kamera pada browser.');
        return;
    }

    const video = document.getElementById(cfg.videoId);
    const btnStart = document.getElementById(cfg.btnStartId);
    const btnCapture = document.getElementById(cfg.btnCaptureId);
    const btnSwitch = cfg.btnSwitchId ? document.getElementById(cfg.btnSwitchId) : null;

    try {
        let stream;
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: cfg.facing }, width: { ideal: 960 }, height: { ideal: 720 } },
                audio: false
            });
        } catch (firstErr) {
            // Fallback ke kamera default perangkat jika facingMode tidak tersedia
            stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
        }
        cfg.stream = stream;
        video.srcObject = stream;
        video.style.display = 'block';
        btnCapture.style.display = 'inline-flex';
        if (btnSwitch) btnSwitch.style.display = 'inline-flex';
        btnStart.innerHTML = '<i class="bi bi-x-circle"></i> Tutup Kamera';
    } catch (err) {
        alert('Gagal mengakses kamera (' + err.message + '). Pastikan izin kamera diaktifkan di browser Anda.');
    }
}

function toggleCamera(mode) {
    const cfg = cameraState[mode];
    if (!cfg) return;
    if (cfg.stream) {
        stopCamera(mode);
    } else {
        startCamera(mode);
    }
}

function switchKegiatanFacing() {
    cameraState.kegiatan.facing = cameraState.kegiatan.facing === 'environment' ? 'user' : 'environment';
    startCamera('kegiatan');
}

function captureCamera(mode) {
    const cfg = cameraState[mode];
    if (!cfg) return;
    const video = document.getElementById(cfg.videoId);
    const canvas = document.getElementById(cfg.canvasId);
    const preview = document.getElementById(cfg.previewId);
    const hidden = document.getElementById(cfg.hiddenId);
    const hint = document.getElementById(cfg.hintId);
    const btnRetake = document.getElementById(cfg.btnRetakeId);

    if (!video || !video.videoWidth || !video.videoHeight) return;

    // Resize maks 720px & kompresi adaptif agar ukuran foto kecil (<= 120 KB)
    const maxDim = 720;
    let w = video.videoWidth;
    let h = video.videoHeight;
    if (w > maxDim || h > maxDim) {
        if (w >= h) {
            h = Math.round((h * maxDim) / w);
            w = maxDim;
        } else {
            w = Math.round((w * maxDim) / h);
            h = maxDim;
        }
    }

    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(video, 0, 0, w, h);

    const qualities = [0.68, 0.58, 0.48, 0.38];
    let dataUrl = '';
    let sizeKb = 0;
    for (let i = 0; i < qualities.length; i++) {
        dataUrl = canvas.toDataURL('image/jpeg', qualities[i]);
        sizeKb = Math.round((dataUrl.length * 0.75) / 1024);
        if (sizeKb <= 120) break;
    }

    hidden.value = dataUrl;
    preview.src = dataUrl;
    preview.style.display = 'block';
    if (btnRetake) btnRetake.style.display = 'inline-flex';
    if (hint) {
        hint.textContent = 'Foto kamera berhasil diambil & dikompres (' + sizeKb + ' KB, ' + w + 'x' + h + ' px).';
    }
    stopCamera(mode);
}

function retakeCamera(mode) {
    const cfg = cameraState[mode];
    if (!cfg) return;
    document.getElementById(cfg.hiddenId).value = '';
    startCamera(mode);
}

// Validasi sebelum kirim absen Hadir (wajib foto selfie dari kamera)
const formAbsen = document.getElementById('formAbsenPkl');
if (formAbsen) {
    const sudahPunyaSelfieHariIni = <?= !empty($absen_hari_ini['foto_selfie']) ? 'true' : 'false' ?>;
    formAbsen.addEventListener('submit', function (e) {
        const statusEl = this.querySelector('input[name="status"]:checked');
        const statusVal = statusEl ? statusEl.value : 'hadir';
        const base64Val = (document.getElementById('foto_selfie_base64').value || '').trim();
        if (statusVal === 'hadir' && !base64Val && !sudahPunyaSelfieHariIni) {
            e.preventDefault();
            alert('Silakan buka kamera dan jepret foto selfie terlebih dahulu untuk absensi Hadir PKL.');
        }
    });
}

window.addEventListener('beforeunload', stopAllCameras);

function ambilKoordinatGps() {
    const inp = document.getElementById('inputLokasi');
    if (!navigator.geolocation) {
        alert('Perangkat tidak mendukung GPS.');
        return;
    }
    navigator.geolocation.getCurrentPosition(
        pos => {
            const lat = pos.coords.latitude.toFixed(5);
            const lng = pos.coords.longitude.toFixed(5);
            const base = inp.value.replace(/\s*\(GPS:[^)]*\)/g, '').trim();
            inp.value = (base ? base + ' ' : '') + '(GPS: ' + lat + ', ' + lng + ')';
        },
        err => {
            alert('Gagal mengambil lokasi GPS: ' + err.message);
        },
        { enableHighAccuracy: true, timeout: 8000 }
    );
}

function openLightbox(src, caption) {
    document.getElementById('lightboxImg').src = src;
    document.getElementById('lightboxCaption').textContent = caption || '';
    document.getElementById('photoLightbox').classList.add('open');
}

function closeLightbox(e) {
    if (e && e.target && e.target.id === 'lightboxImg') return;
    document.getElementById('photoLightbox').classList.remove('open');
}
</script>
</body>
</html>

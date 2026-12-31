<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../../includes/lab_bahasa_db.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas', 'admin'], true) || empty($_SESSION['id_guru'])) {
    header('Location: ../../login.php');
    exit;
}

lms_ensure_tables($conn);
lab_bahasa_ensure_tables($conn);

$id_guru   = (int)$_SESSION['id_guru'];
$langs     = lab_bahasa_languages();
$modes     = lab_bahasa_modes();
$flash     = '';
$flash_cls = 'success';

function lb_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// Daftar mapel & kelas yang diampu guru
$mapel_guru = [];
if ($stM = @$conn->prepare("SELECT DISTINCT m.id_mapel, m.nama_mapel FROM guru_mapel gm JOIN mapel m ON m.id_mapel = gm.id_mapel WHERE gm.id_guru = ? ORDER BY m.nama_mapel ASC")) {
    $stM->bind_param('i', $id_guru);
    if ($stM->execute()) {
        $rm = $stM->get_result();
        while ($r = $rm->fetch_assoc()) $mapel_guru[] = $r;
    }
    $stM->close();
}
if (empty($mapel_guru)) {
    if ($rmAll = @$conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel ASC")) {
        while ($r = $rmAll->fetch_assoc()) $mapel_guru[] = $r;
    }
}

$kelas_guru = [];
if ($stK = @$conn->prepare("SELECT DISTINCT k.id_kelas, k.nama_kelas FROM guru_mapel_kelas gm JOIN tb_kelas k ON k.id_kelas = gm.id_kelas WHERE gm.id_guru = ? ORDER BY k.nama_kelas ASC")) {
    $stK->bind_param('i', $id_guru);
    if ($stK->execute()) {
        $rk = $stK->get_result();
        while ($r = $rk->fetch_assoc()) $kelas_guru[] = $r;
    }
    $stK->close();
}
if (empty($kelas_guru)) {
    if ($rkAll = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
        while ($r = $rkAll->fetch_assoc()) $kelas_guru[] = $r;
    }
}

$view_sesi_id = isset($_REQUEST['sesi']) ? (int)$_REQUEST['sesi'] : 0;

// =========================================================================
// HANDLE POST CRUD SESI & PENILAIAN SISWA
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'simpan_sesi') {
        $id_sesi   = (int)($_POST['id_sesi'] ?? 0);
        $judul     = trim((string)($_POST['judul'] ?? ''));
        $id_mapel  = (int)($_POST['id_mapel'] ?? 0);
        $bahasa    = (string)($_POST['bahasa'] ?? 'en-US');
        if (!isset($langs[$bahasa])) $bahasa = 'en-US';
        $mode_lat  = (string)($_POST['mode_latihan'] ?? 'kombinasi');
        if (!isset($modes[$mode_lat])) $mode_lat = 'kombinasi';
        $instruksi = trim((string)($_POST['instruksi'] ?? ''));
        $naskah    = trim((string)($_POST['naskah_teks'] ?? ''));
        $terjemah  = trim((string)($_POST['terjemahan'] ?? ''));
        $kkm       = max(0, min(100, (int)($_POST['kkm'] ?? 75)));
        $status    = ($_POST['status'] ?? 'aktif') === 'draft' ? 'draft' : 'aktif';
        $kelas_ids = is_array($_POST['kelas_ids'] ?? null) ? array_values(array_unique(array_filter(array_map('intval', $_POST['kelas_ids']), static fn($x) => $x > 0))) : [];

        // Upload audio opsional (MP3/WAV/OGG/M4A/WEBM, maks 15MB)
        $audio_path_new = null;
        if (!empty($_FILES['audio_file']['name']) && ($_FILES['audio_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['audio_file']['name'], PATHINFO_EXTENSION));
            $allowed_audio = ['mp3', 'wav', 'ogg', 'm4a', 'webm'];
            if (($_FILES['audio_file']['size'] ?? 0) > 15 * 1024 * 1024) {
                $flash = 'Ukuran file audio maksimal 15 MB.';
                $flash_cls = 'danger';
            } elseif (!in_array($ext, $allowed_audio, true)) {
                $flash = 'Format audio tidak didukung. Gunakan MP3, WAV, OGG, M4A, atau WEBM.';
                $flash_cls = 'danger';
            } else {
                $uploadDir = dirname(__DIR__, 2) . '/uploads/lab_bahasa/audio/';
                if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);
                $fname = 'guru_' . $id_guru . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                if (move_uploaded_file($_FILES['audio_file']['tmp_name'], $uploadDir . $fname)) {
                    $audio_path_new = 'uploads/lab_bahasa/audio/' . $fname;
                } else {
                    $flash = 'Gagal mengunggah file audio.';
                    $flash_cls = 'danger';
                }
            }
        }

        if ($flash === '') {
            if ($judul === '' || $naskah === '') {
                $flash = 'Judul sesi dan Naskah / Teks Target wajib diisi.';
                $flash_cls = 'danger';
            } elseif ($id_sesi > 0) {
                // Pastikan milik guru ini
                $existingAudio = null;
                $stCek = $conn->prepare("SELECT audio_path FROM lms_lab_sesi WHERE id_sesi = ? AND id_guru = ? LIMIT 1");
                $stCek->bind_param('ii', $id_sesi, $id_guru);
                $stCek->execute();
                $rowCek = $stCek->get_result()->fetch_assoc();
                $stCek->close();

                if ($rowCek) {
                    $finalAudio = $audio_path_new ?? $rowCek['audio_path'];
                    if (isset($_POST['hapus_audio']) && $_POST['hapus_audio'] === '1') {
                        if (!empty($rowCek['audio_path'])) {
                            $absOld = dirname(__DIR__, 2) . '/' . ltrim($rowCek['audio_path'], '/');
                            if (is_file($absOld)) @unlink($absOld);
                        }
                        $finalAudio = null;
                    }
                    $stUp = $conn->prepare("
                        UPDATE lms_lab_sesi
                        SET id_mapel=?, judul=?, bahasa=?, mode_latihan=?, instruksi=?, naskah_teks=?, terjemahan=?, audio_path=?, kkm=?, status=?
                        WHERE id_sesi=? AND id_guru=?
                    ");
                    if ($stUp) {
                        $stUp->bind_param('isssssssisii', $id_mapel, $judul, $bahasa, $mode_lat, $instruksi, $naskah, $terjemah, $finalAudio, $kkm, $status, $id_sesi, $id_guru);
                        $stUp->execute();
                        $stUp->close();
                    }
                    $conn->query("DELETE FROM lms_lab_sesi_kelas WHERE id_sesi = $id_sesi");
                    if (!empty($kelas_ids)) {
                        $stIk = $conn->prepare("INSERT IGNORE INTO lms_lab_sesi_kelas (id_sesi, id_kelas) VALUES (?, ?)");
                        foreach ($kelas_ids as $kid) {
                            $stIk->bind_param('ii', $id_sesi, $kid);
                            $stIk->execute();
                        }
                        $stIk->close();
                    }
                    $flash = 'Sesi Virtual Lab Bahasa berhasil diperbarui.';
                }
            } else {
                $token = lab_bahasa_gen_token();
                $stIn = $conn->prepare("
                    INSERT INTO lms_lab_sesi
                        (id_guru, id_mapel, judul, bahasa, mode_latihan, instruksi, naskah_teks, terjemahan, audio_path, kkm, status, share_token)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                if ($stIn) {
                    $stIn->bind_param('iisssssssiss', $id_guru, $id_mapel, $judul, $bahasa, $mode_lat, $instruksi, $naskah, $terjemah, $audio_path_new, $kkm, $status, $token);
                    if ($stIn->execute()) {
                        $newId = (int)$conn->insert_id;
                        if (!empty($kelas_ids)) {
                            $stIk = $conn->prepare("INSERT IGNORE INTO lms_lab_sesi_kelas (id_sesi, id_kelas) VALUES (?, ?)");
                            foreach ($kelas_ids as $kid) {
                                $stIk->bind_param('ii', $newId, $kid);
                                $stIk->execute();
                            }
                            $stIk->close();
                        }
                        $flash = 'Sesi Virtual Lab Bahasa baru berhasil dibuat dan siap dibagikan ke siswa.';
                    } else {
                        $flash = 'Gagal menyimpan sesi: ' . $stIn->error;
                        $flash_cls = 'danger';
                    }
                    $stIn->close();
                }
            }
        }
    } elseif ($aksi === 'hapus_sesi') {
        $id_del = (int)($_POST['id_sesi'] ?? 0);
        if ($id_del > 0) {
            $stC = $conn->prepare("SELECT audio_path FROM lms_lab_sesi WHERE id_sesi = ? AND id_guru = ? LIMIT 1");
            $stC->bind_param('ii', $id_del, $id_guru);
            $stC->execute();
            $rC = $stC->get_result()->fetch_assoc();
            $stC->close();
            if ($rC) {
                if (!empty($rC['audio_path'])) {
                    $absA = dirname(__DIR__, 2) . '/' . ltrim($rC['audio_path'], '/');
                    if (is_file($absA)) @unlink($absA);
                }
                if ($rH = $conn->query("SELECT audio_rekaman FROM lms_lab_hasil WHERE id_sesi = $id_del AND audio_rekaman IS NOT NULL")) {
                    while ($rh = $rH->fetch_assoc()) {
                        $absR = dirname(__DIR__, 2) . '/' . ltrim($rh['audio_rekaman'], '/');
                        if (is_file($absR)) @unlink($absR);
                    }
                }
                $conn->query("DELETE FROM lms_lab_hasil WHERE id_sesi = $id_del");
                $conn->query("DELETE FROM lms_lab_sesi_kelas WHERE id_sesi = $id_del");
                $conn->query("DELETE FROM lms_lab_sesi WHERE id_sesi = $id_del AND id_guru = $id_guru");
                if ($view_sesi_id === $id_del) $view_sesi_id = 0;
                $flash = 'Sesi Virtual Lab Bahasa berhasil dihapus.';
            }
        }
    } elseif ($aksi === 'simpan_nilai_hasil') {
        $id_hasil = (int)($_POST['id_hasil'] ?? 0);
        $id_sesi_n = (int)($_POST['id_sesi'] ?? 0);
        $nilai_g  = trim((string)($_POST['nilai_guru'] ?? ''));
        $cat_g    = trim((string)($_POST['catatan_guru'] ?? ''));

        // Pastikan sesi milik guru ini
        $stOwn = $conn->prepare("SELECT 1 FROM lms_lab_sesi WHERE id_sesi = ? AND id_guru = ? LIMIT 1");
        $stOwn->bind_param('ii', $id_sesi_n, $id_guru);
        $stOwn->execute();
        $isOwn = ($stOwn->get_result()->num_rows > 0);
        $stOwn->close();

        if ($isOwn && $id_hasil > 0 && is_numeric($nilai_g) && (float)$nilai_g >= 0 && (float)$nilai_g <= 100) {
            $nilaiFloat = round((float)$nilai_g, 2);
            $stU = $conn->prepare("UPDATE lms_lab_hasil SET nilai_guru = ?, catatan_guru = ?, status_kumpul = 'dinilai' WHERE id_hasil = ? AND id_sesi = ?");
            if ($stU) {
                $stU->bind_param('dsii', $nilaiFloat, $cat_g, $id_hasil, $id_sesi_n);
                $stU->execute();
                $stU->close();
                $view_sesi_id = $id_sesi_n;
                $flash = 'Nilai & umpan balik guru berhasil disimpan.';
            }
        } else {
            $flash = 'Nilai harus berupa angka 0 sampai 100.';
            $flash_cls = 'danger';
        }
    }
}

// Ambil daftar semua sesi milik guru
$sesi_list = [];
$stSesi = $conn->prepare("
    SELECT s.*,
           m.nama_mapel,
           (SELECT COUNT(*) FROM lms_lab_hasil h WHERE h.id_sesi = s.id_sesi) AS jml_kumpul,
           (SELECT ROUND(AVG(COALESCE(h2.nilai_guru, h2.skor_otomatis)), 1) FROM lms_lab_hasil h2 WHERE h2.id_sesi = s.id_sesi) AS avg_skor,
           (SELECT GROUP_CONCAT(k.nama_kelas ORDER BY k.nama_kelas SEPARATOR ', ')
            FROM lms_lab_sesi_kelas sk JOIN tb_kelas k ON k.id_kelas = sk.id_kelas
            WHERE sk.id_sesi = s.id_sesi) AS daftar_kelas,
           (SELECT GROUP_CONCAT(sk2.id_kelas SEPARATOR ',')
            FROM lms_lab_sesi_kelas sk2 WHERE sk2.id_sesi = s.id_sesi) AS kelas_ids_csv
    FROM lms_lab_sesi s
    LEFT JOIN mapel m ON m.id_mapel = s.id_mapel
    WHERE s.id_guru = ?
    ORDER BY s.created_at DESC
");
if ($stSesi) {
    $stSesi->bind_param('i', $id_guru);
    if ($stSesi->execute()) {
        $resS = $stSesi->get_result();
        while ($r = $resS->fetch_assoc()) $sesi_list[] = $r;
    }
    $stSesi->close();
}

$total_kumpul_all = 0;
foreach ($sesi_list as $sl) $total_kumpul_all += (int)$sl['jml_kumpul'];

// Jika guru membuka panel monitoring untuk satu sesi
$monitoring_sesi = null;
$monitoring_hasil = [];
if ($view_sesi_id > 0) {
    foreach ($sesi_list as $sl) {
        if ((int)$sl['id_sesi'] === $view_sesi_id) {
            $monitoring_sesi = $sl;
            break;
        }
    }
    if ($monitoring_sesi) {
        $stH = $conn->prepare("
            SELECT h.*, k.nama_kelas
            FROM lms_lab_hasil h
            LEFT JOIN tb_kelas k ON k.id_kelas = h.id_kelas
            WHERE h.id_sesi = ?
            ORDER BY h.submitted_at DESC, h.id_hasil DESC
        ");
        if ($stH) {
            $stH->bind_param('i', $view_sesi_id);
            if ($stH->execute()) {
                $rH = $stH->get_result();
                while ($rh = $rH->fetch_assoc()) $monitoring_hasil[] = $rh;
            }
            $stH->close();
        }
    }
}

$extraHead = <<<'HTML'
<style>
    .lab-hero {
        background: linear-gradient(125deg, #1e1b4b 0%, #312e81 52%, #0f766e 100%);
        color: #fff;
        border-radius: 18px;
        padding: 20px 24px;
        margin-bottom: 18px;
        box-shadow: 0 10px 26px rgba(30, 27, 75, 0.18);
    }
    .lab-chip {
        border: 1px solid #cbd5e1; background: #fff; color: #334155;
        font-size: 12.5px; font-weight: 600; padding: 6px 13px; border-radius: 999px;
        cursor: pointer; transition: all .15s ease; white-space: nowrap;
    }
    .lab-chip.active { background: #312e81; color: #fff; border-color: #312e81; }
    .min-w-0 { min-width: 0 !important; }
    .lab-card {
        background: #fff; border: 1px solid #e2e8f0; border-radius: 16px;
        padding: 18px; box-shadow: 0 4px 14px rgba(15, 23, 42, .04);
        transition: transform .15s ease, box-shadow .15s ease;
    }
    .lab-card:hover {
        box-shadow: 0 8px 22px rgba(15, 23, 42, .07);
    }
    .lab-naskah-box {
        background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px;
        padding: 10px 14px; font-size: 0.92rem; line-height: 1.6;
    }
    .lab-naskah-rtl {
        direction: rtl; text-align: right; font-size: 1.15rem; font-family: 'Amiri', 'Traditional Arabic', 'Segoe UI', serif;
    }
    /* ===== MODERN ZELLO-STYLE BROADCAST STUDIO CONSOLE (GURU) ===== */
    .live-card {
        background: linear-gradient(155deg, #0b1120 0%, #111c33 55%, #0f172a 100%);
        color: #f8fafc;
        border: 1.5px solid rgba(148, 163, 184, 0.22);
        border-radius: 22px;
        padding: 18px 22px;
        margin-bottom: 20px;
        box-shadow: 0 14px 34px rgba(2, 6, 23, 0.26);
        transition: border-color .25s ease, box-shadow .25s ease;
        overflow: hidden;
    }
    .live-card.is-live {
        border-color: rgba(239, 68, 68, 0.72);
        box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.16), 0 18px 40px rgba(2, 6, 23, 0.34);
    }
    .live-card .form-label { color: #cbd5e1 !important; }
    .live-card .form-select,
    .live-card .form-control {
        background-color: rgba(255, 255, 255, 0.08);
        border-color: rgba(148, 163, 184, 0.26);
        color: #f8fafc;
        border-radius: 11px;
    }
    .live-card .form-select option {
        background-color: #0f172a;
        color: #f8fafc;
    }
    .live-card .form-control::placeholder { color: #94a3b8; }
    .live-card .form-select:focus,
    .live-card .form-control:focus {
        background-color: rgba(255, 255, 255, 0.12);
        border-color: #38bdf8;
        color: #fff;
        box-shadow: 0 0 0 0.2rem rgba(56, 189, 248, 0.2);
    }
    .live-studio-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding-bottom: 14px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    }
    .live-studio-subbox {
        background: rgba(255, 255, 255, 0.04);
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 16px;
        padding: 14px 16px;
    }
    .live-ai-chip {
        border: 1px solid rgba(148, 163, 184, 0.35);
        background: rgba(255, 255, 255, 0.06);
        color: #cbd5e1;
        border-radius: 999px;
        padding: 4px 12px;
        font-size: 0.74rem;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        transition: all 0.16s ease;
    }
    .live-ai-chip.is-on {
        background: rgba(16, 185, 129, 0.22);
        border-color: rgba(52, 211, 153, 0.65);
        color: #6ee7b7;
    }
    .live-ai-chip.clarity.is-on {
        background: rgba(56, 189, 248, 0.2);
        border-color: rgba(125, 211, 252, 0.65);
        color: #bae6fd;
    }
    .host-eq {
        display: inline-flex;
        align-items: flex-end;
        gap: 3px;
        height: 24px;
        padding: 0 4px;
    }
    .host-eq span {
        width: 4px;
        height: 4px;
        border-radius: 99px;
        background: rgba(148, 163, 184, 0.38);
        transition: height 0.07s linear, background-color 0.14s ease;
    }
    .mp3-eq {
        display: inline-flex;
        align-items: flex-end;
        gap: 3px;
        height: 26px;
        padding: 4px 10px;
        border-radius: 999px;
        background: rgba(2, 6, 23, 0.45);
        border: 1px solid rgba(56, 189, 248, 0.22);
    }
    .mp3-eq span {
        width: 4px;
        height: 4px;
        border-radius: 99px;
        background: rgba(148, 163, 184, 0.35);
        transition: height 0.07s linear, background-color 0.14s ease;
    }
    @keyframes livePulseDot {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: .35; transform: scale(1.35); }
    }
    .live-dot {
        display: inline-block; width: 9px; height: 9px; border-radius: 50%;
        background: #ef4444; margin-right: 6px; animation: livePulseDot 1.2s infinite;
    }
    .live-meter-wrap {
        height: 8px; background: rgba(255, 255, 255, 0.12); border-radius: 999px; overflow: hidden; width: 110px;
    }
    .live-meter-bar {
        height: 100%; width: 0%; background: linear-gradient(90deg, #10b981, #f59e0b, #ef4444);
        transition: width .08s linear; border-radius: 999px;
    }
    @media (max-width: 575.98px) {
        .live-card { padding: 14px; border-radius: 18px; }
        .live-studio-subbox { padding: 12px; }
    }
</style>
HTML;

lms_render_layout_start($conn, 'Virtual Lab Bahasa — LMS Guru', $extraHead);
?>

<div class="lab-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="small text-uppercase fw-bold" style="color:#fde68a; letter-spacing:0.06em;">
            <i class="fas fa-headphones-alt me-1"></i>Virtual Language Laboratory &bull; 5 Bahasa
        </div>
        <h4 class="fw-bold mb-1">Virtual Lab Bahasa (Inggris, Jepang, Indonesia, Sunda, Arab)</h4>
        <div class="small opacity-75">
            Buat latihan <strong>Listening (Audio / TTS)</strong>, <strong>Speaking (Rekam Suara + Cek Pengucapan)</strong>, dan <strong>Dictation</strong> lalu pantau &amp; nilai hasil siswa secara langsung.
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="index.php" class="btn btn-outline-light btn-sm rounded-pill px-3">
            <i class="fas fa-arrow-left me-1"></i>Kembali ke LMS
        </a>
        <button type="button" class="btn btn-warning text-dark fw-bold btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalLabSesi" onclick="openLabModalNew()">
            <i class="fas fa-plus me-1"></i>Buat Sesi Lab Bahasa
        </button>
    </div>
</div>

<?php if ($flash !== ''): ?>
    <div class="alert alert-<?= lb_h($flash_cls) ?> alert-dismissible fade show">
        <i class="fas <?= $flash_cls === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle' ?> me-1"></i><?= lb_h($flash) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- SALURAN AUDIO REALTIME (ZELLO BROADCAST STUDIO — WebRTC 1-to-Many) -->
<div class="live-card" id="liveBroadcastCard">
    <div class="live-studio-head mb-3">
        <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
            <span class="badge rounded-pill bg-secondary px-3 py-2 flex-shrink-0" id="liveStatusBadge">
                <i class="fas fa-broadcast-tower me-1"></i>OFFLINE
            </span>
            <div class="min-w-0">
                <div class="fw-bold text-white text-truncate" style="font-size:1rem;">
                    Studio Siaran Live Kelas &mdash; Walkie-Talkie WebRTC
                </div>
                <div class="small" style="color:#94a3b8;" id="liveSubInfo">
                    Bicara langsung melalui mikrofon dengan AI Noise Cancel &amp; Suara HD, siswa mendengarkan realtime (&lt; 0,5 detik).
                </div>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 d-none" id="liveActiveMeta">
            <span class="badge rounded-pill bg-info text-dark px-2 py-1" id="liveBitrateBadge" title="Profil Codec Audio WebRTC">Opus Mono 24 kbps</span>
            <span class="badge rounded-pill bg-light text-dark px-2 py-1 fw-bold" id="liveTimer">00:00</span>
            <span class="badge rounded-pill bg-success px-2 py-1" id="hostQualityBadge" style="font-size:0.72rem;">AI Audio Siap</span>
            <div class="d-inline-flex align-items-center gap-2 px-2 py-1 rounded-pill" style="background:rgba(255,255,255,0.07); border:1px solid rgba(255,255,255,0.12);" title="Spektrum Audio Siaran Realtime (Mic Guru + MP3)">
                <i class="fas fa-microphone text-danger small" id="liveMicIcon"></i>
                <div class="host-eq" id="hostLiveEq"><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span></div>
                <div class="live-meter-wrap d-none d-sm-block"><div class="live-meter-bar" id="liveMeterBar"></div></div>
            </div>
        </div>
    </div>

    <!-- Bar AI Audio (Noise Cancellation & Suara HD) -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="live-ai-chip is-on" id="btnHostAiNoise" onclick="toggleHostAiAudio('noiseCancel')" title="Redam kebisingan kelas otomatis">
                <i class="fas fa-magic"></i> AI Noise Cancel: ON
            </button>
            <button type="button" class="live-ai-chip clarity is-on" id="btnHostAiClarity" onclick="toggleHostAiAudio('voiceClarity')" title="Perjelas artikulasi suara & stabilkan volume">
                <i class="fas fa-sliders-h"></i> Suara HD: ON
            </button>
        </div>
        <span class="small" style="color:#94a3b8; font-size:0.74rem;">
            <i class="fas fa-shield-alt text-success me-1"></i>Adaptive VAD Noise Gate + Presence EQ 2.8 kHz
        </span>
    </div>

    <!-- Form Pengaturan Sebelum Mulai -->
    <div class="live-studio-subbox" id="liveSetupRow">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold mb-1">Target Kelas</label>
                <select id="liveKelasSelect" class="form-select form-select-sm">
                    <option value="0">Semua Kelas (Terbuka)</option>
                    <?php foreach ($kelas_guru as $kg): ?>
                        <option value="<?= (int)$kg['id_kelas'] ?>"><?= lb_h($kg['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Bahasa</label>
                <select id="liveBahasaSelect" class="form-select form-select-sm">
                    <?php foreach ($langs as $kodeL => $infoL): ?>
                        <option value="<?= lb_h($kodeL) ?>"><?= lb_h($infoL['nama']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Kualitas Audio</label>
                <select id="liveBitrateSelect" class="form-select form-select-sm" title="Pilih 24 kbps untuk kelas besar agar hemat upload">
                    <option value="24000" selected>Hemat (24 kbps)</option>
                    <option value="36000">Jernih (36 kbps)</option>
                    <option value="48000">MP3/HD (48 kbps)</option>
                </select>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold mb-1">Judul / Topik Siaran</label>
                <input type="text" id="liveJudulInput" class="form-control form-control-sm" value="Siaran Audio Kelas" maxlength="180" placeholder="Misal: Listening Practice">
            </div>
            <div class="col-12 col-md-2">
                <button type="button" class="btn btn-danger btn-sm fw-bold w-100 rounded-pill py-2 shadow-sm" id="btnStartLive" onclick="startLiveBroadcast()">
                    <i class="fas fa-microphone me-1"></i>Mulai LIVE
                </button>
            </div>
        </div>
    </div>

    <!-- Panel Kontrol Saat LIVE -->
    <div class="d-none mt-2" id="liveControlRow">
        <div class="live-studio-subbox mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge bg-success rounded-pill px-3 py-2" id="liveFloorBadge">
                        <i class="fas fa-microphone me-1"></i>Giliran Bicara: Guru (Prioritas)
                    </span>
                    <button type="button" class="btn btn-primary btn-sm rounded-pill fw-bold d-none" id="btnTakeFloor" onclick="takeHostFloor()">
                        <i class="fas fa-microphone me-1"></i>Ambil Alih Bicara (Guru)
                    </button>
                    <button type="button" class="btn btn-outline-light btn-sm rounded-pill fw-semibold" id="btnToggleMic" onclick="toggleHostMic()">
                        <i class="fas fa-microphone-slash me-1"></i>Bisukan Mic
                    </button>
                    <button type="button" class="btn btn-danger btn-sm rounded-pill fw-bold" id="btnStopLive" onclick="stopLiveBroadcast()">
                        <i class="fas fa-stop-circle me-1"></i>Hentikan Siaran
                    </button>
                </div>
                <div class="small text-success fw-semibold">
                    <i class="fas fa-users me-1"></i>Siswa Mendengarkan: <span class="badge bg-success rounded-pill px-2" id="livePeerCount">0</span>
                </div>
            </div>
            <div id="livePeerList" class="d-flex flex-wrap gap-1 small" style="color:#cbd5e1;">
                <span class="fst-italic">Menunggu siswa bergabung dari halaman Virtual Lab Bahasa...</span>
            </div>
            <div id="liveSpeakerMonitor" class="mt-2 d-none"></div>
        </div>

        <!-- Pemutar Audio MP3 Live ke Semua Siswa -->
        <div class="live-studio-subbox" id="liveMp3Box">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div class="small fw-bold" style="color:#7dd3fc;">
                    <i class="fas fa-music me-1"></i>Putar Audio MP3 ke Semua Siswa (Live Listening)
                </div>
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="liveMp3AutoLoop" onchange="toggleLiveMp3Loop(this.checked)">
                        <label class="form-check-label small" style="color:#fde68a; font-weight:600;" for="liveMp3AutoLoop"><i class="fas fa-redo-alt me-1"></i>Auto-Loop</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="liveMp3AutoMuteMic" checked>
                        <label class="form-check-label small" style="color:#cbd5e1;" for="liveMp3AutoMuteMic">Bisukan mic guru otomatis saat MP3 diputar</label>
                    </div>
                </div>
            </div>
            <div class="row g-2 align-items-center">
                <div class="col-12 col-md-4">
                    <input type="file" id="liveMp3FileInput" class="form-control form-control-sm" accept=".mp3,.wav,.ogg,.m4a,.webm,audio/*" onchange="onLiveMp3FileSelected(this)">
                </div>
                <?php
                $sesi_audio_opts = array_values(array_filter($sesi_list, static fn($s) => !empty($s['audio_path'])));
                if (!empty($sesi_audio_opts)):
                ?>
                <div class="col-12 col-md-3">
                    <select id="liveMp3SesiSelect" class="form-select form-select-sm" onchange="onLiveMp3SesiSelected(this)">
                        <option value="">-- Atau pilih audio sesi --</option>
                        <?php foreach ($sesi_audio_opts as $sa): ?>
                            <option value="../../<?= lb_h(ltrim($sa['audio_path'], '/')) ?>"><?= lb_h($sa['judul']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="col-12 <?= !empty($sesi_audio_opts) ? 'col-md-5' : 'col-md-8' ?>">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div id="liveMp3AudioMount" class="flex-grow-1" style="min-width:190px;">
                            <audio id="liveMp3Player" controls crossorigin="anonymous" class="w-100" style="height:34px;"></audio>
                        </div>
                        <div class="d-flex align-items-center gap-1" title="Volume Audio MP3">
                            <i class="fas fa-volume-up text-info small"></i>
                            <input type="range" id="liveMp3Volume" min="0" max="1" step="0.05" value="0.9" style="width:70px; accent-color:#38bdf8;" oninput="setLiveMp3Volume(this.value)">
                        </div>
                        <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-2 d-none" id="btnStopLiveMp3" onclick="stopLiveMp3()" title="Hentikan Audio MP3">
                            <i class="fas fa-stop"></i>
                        </button>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                <div class="small" style="color:#94a3b8;" id="liveMp3Status">
                    Pilih file <strong>.mp3 / .wav / .ogg / .m4a</strong> lalu tekan tombol <strong>Play</strong> &mdash; audio langsung terdengar jernih oleh semua siswa.
                </div>
                <div class="mp3-eq" id="liveMp3Eq" title="Spektrum Musik MP3 Live">
                    <span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span>
                    <span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- KPI Ringkas -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="lms-stat">
            <div class="small text-muted fw-semibold">Total Sesi Lab</div>
            <div class="fs-3 fw-bold text-primary"><?= count($sesi_list) ?></div>
            <div class="small text-muted">Sesi latihan bahasa</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="lms-stat">
            <div class="small text-muted fw-semibold">Bahasa Didukung</div>
            <div class="fs-3 fw-bold text-success">5</div>
            <div class="small text-muted">EN, JP, ID, SU, AR</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="lms-stat">
            <div class="small text-muted fw-semibold">Pengumpulan Siswa</div>
            <div class="fs-3 fw-bold text-warning"><?= $total_kumpul_all ?></div>
            <div class="small text-muted">Rekaman &amp; dikte masuk</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="lms-stat">
            <div class="small text-muted fw-semibold">Link Portal Siswa</div>
            <div class="mt-1">
                <a href="../../lab_bahasa.php" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                    <i class="fas fa-external-link-alt me-1"></i>Buka Lab Siswa
                </a>
            </div>
        </div>
    </div>
</div>

<!-- PANEL MONITORING & PENILAIAN SISWA (JIKA ?sesi=ID AKTIF) -->
<?php if ($monitoring_sesi):
    $mLang = $langs[$monitoring_sesi['bahasa']] ?? $langs['en-US'];
    $isRtlM = ($mLang['dir'] === 'rtl');
?>
<div class="lab-card mb-4 border-primary">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <span class="badge border <?= lb_h($mLang['badge_cls']) ?> me-1"><?= lb_h($mLang['nama']) ?></span>
            <span class="badge bg-light text-dark border"><?= lb_h($modes[$monitoring_sesi['mode_latihan']] ?? $monitoring_sesi['mode_latihan']) ?></span>
            <h5 class="fw-bold mb-0 mt-1">Monitoring &amp; Penilaian: <?= lb_h($monitoring_sesi['judul']) ?></h5>
        </div>
        <a href="lab_bahasa.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
            <i class="fas fa-times me-1"></i>Tutup Monitoring
        </a>
    </div>

    <div class="lab-naskah-box <?= $isRtlM ? 'lab-naskah-rtl' : '' ?> mb-3">
        <div class="small text-muted fw-bold mb-1" dir="ltr">Naskah Target:</div>
        <?= nl2br(lb_h($monitoring_sesi['naskah_teks'])) ?>
    </div>

    <?php if (empty($monitoring_hasil)): ?>
        <div class="alert alert-light border text-muted small mb-0">
            Belum ada siswa yang mengumpulkan hasil praktik pada sesi ini. Bagikan tautan siswa agar siswa dapat mulai berlatih.
        </div>
    <?php else: ?>
        <div class="table-responsive rounded-3 border">
            <table class="table table-hover align-middle mb-0" style="font-size:0.86rem;">
                <thead class="table-light">
                    <tr>
                        <th style="width:45px;">No</th>
                        <th style="min-width:170px;">Siswa &amp; Kelas</th>
                        <th style="min-width:220px;">Rekaman Suara Siswa</th>
                        <th style="min-width:220px;">Transkrip Ucapan / Dikte</th>
                        <th class="text-center" style="width:95px;">Skor Auto</th>
                        <th style="min-width:250px;">Nilai Guru &amp; Umpan Balik</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $noH = 1; foreach ($monitoring_hasil as $h): ?>
                    <tr>
                        <td class="text-muted"><?= $noH++ ?></td>
                        <td>
                            <div class="fw-bold text-dark"><?= lb_h($h['nama_siswa']) ?></div>
                            <div class="small text-muted"><?= lb_h($h['nama_kelas'] ?: '-') ?> &bull; NIS: <?= lb_h($h['nis'] ?: '-') ?></div>
                            <div class="text-muted" style="font-size:0.72rem;"><?= !empty($h['submitted_at']) ? date('d/m/Y H:i', strtotime($h['submitted_at'])) : '-' ?></div>
                        </td>
                        <td>
                            <?php if (!empty($h['audio_rekaman'])): ?>
                                <audio controls preload="none" style="height:34px; width:210px;">
                                    <source src="../../<?= lb_h(ltrim($h['audio_rekaman'], '/')) ?>">
                                </audio>
                            <?php else: ?>
                                <span class="text-muted small fst-italic">Tidak ada rekaman audio</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($h['transkrip_ucapan'])): ?>
                                <div class="small mb-1"><strong>Speaking:</strong> <span class="<?= $isRtlM ? 'd-block text-end' : '' ?>" dir="<?= $isRtlM ? 'rtl' : 'ltr' ?>"><?= lb_h($h['transkrip_ucapan']) ?></span></div>
                            <?php endif; ?>
                            <?php if (!empty($h['jawaban_dikte'])): ?>
                                <div class="small"><strong>Dikte:</strong> <span class="<?= $isRtlM ? 'd-block text-end' : '' ?>" dir="<?= $isRtlM ? 'rtl' : 'ltr' ?>"><?= lb_h($h['jawaban_dikte']) ?></span></div>
                            <?php endif; ?>
                            <?php if (empty($h['transkrip_ucapan']) && empty($h['jawaban_dikte'])): ?>
                                <span class="text-muted small">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($h['skor_otomatis'] !== null): ?>
                                <span class="badge <?= (float)$h['skor_otomatis'] >= (int)$monitoring_sesi['kkm'] ? 'bg-success' : 'bg-warning text-dark' ?> rounded-pill px-2 py-1">
                                    <?= number_format((float)$h['skor_otomatis'], 0) ?>%
                                </span>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="POST" class="d-flex flex-column gap-1">
                                <input type="hidden" name="aksi" value="simpan_nilai_hasil">
                                <input type="hidden" name="id_sesi" value="<?= (int)$monitoring_sesi['id_sesi'] ?>">
                                <input type="hidden" name="id_hasil" value="<?= (int)$h['id_hasil'] ?>">
                                <div class="d-flex gap-1">
                                    <input type="number" name="nilai_guru" class="form-control form-control-sm" style="width:82px;" min="0" max="100" step="0.5"
                                           value="<?= $h['nilai_guru'] !== null ? lb_h($h['nilai_guru']) : ($h['skor_otomatis'] !== null ? round((float)$h['skor_otomatis']) : '') ?>"
                                           placeholder="0-100" required>
                                    <input type="text" name="catatan_guru" class="form-control form-control-sm"
                                           value="<?= lb_h($h['catatan_guru'] ?? '') ?>" placeholder="Feedback pelafalan...">
                                    <button type="submit" class="btn btn-sm btn-primary text-nowrap"><i class="fas fa-save"></i></button>
                                </div>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Filter Bahasa -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap gap-2" id="labLangChips">
        <button type="button" class="lab-chip active" data-lang="all">Semua Bahasa (<?= count($sesi_list) ?>)</button>
        <?php foreach ($langs as $lKey => $lMeta): ?>
            <button type="button" class="lab-chip" data-lang="<?= lb_h($lKey) ?>"><?= lb_h($lMeta['short']) ?> &bull; <?= lb_h($lMeta['nama']) ?></button>
        <?php endforeach; ?>
    </div>
</div>

<!-- Daftar Sesi Lab Bahasa -->
<?php if (empty($sesi_list)): ?>
    <div class="lab-card text-center py-5">
        <i class="fas fa-headphones-alt fa-3x text-primary opacity-50 mb-3"></i>
        <h5 class="fw-bold">Belum Ada Sesi Virtual Lab Bahasa</h5>
        <p class="text-muted small mb-3">Mulai buat latihan Listening, Speaking, atau Dictation untuk Bahasa Inggris, Jepang, Indonesia, Sunda, atau Arab.</p>
        <button type="button" class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#modalLabSesi" onclick="openLabModalNew()">
            <i class="fas fa-plus me-1"></i>Buat Sesi Pertama
        </button>
    </div>
<?php else: ?>
    <div class="row g-3" id="labSesiGrid">
        <?php foreach ($sesi_list as $s):
            $lMeta = $langs[$s['bahasa']] ?? $langs['en-US'];
            $isRtl = ($lMeta['dir'] === 'rtl');
            $shareUrl = '../../lab_bahasa.php?token=' . urlencode($s['share_token']);
        ?>
        <div class="col-12 col-lg-6 lab-sesi-item" data-lang="<?= lb_h($s['bahasa']) ?>">
            <div class="lab-card h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div class="d-flex flex-wrap gap-1">
                            <span class="badge border <?= lb_h($lMeta['badge_cls']) ?>"><?= lb_h($lMeta['nama']) ?></span>
                            <span class="badge bg-light text-dark border"><?= lb_h(ucfirst($s['mode_latihan'])) ?></span>
                            <span class="badge <?= $s['status'] === 'aktif' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?>">
                                <?= strtoupper($s['status']) ?>
                            </span>
                        </div>
                        <span class="small text-muted"><?= date('d M Y', strtotime($s['created_at'])) ?></span>
                    </div>

                    <h5 class="fw-bold mb-1"><?= lb_h($s['judul']) ?></h5>
                    <div class="small text-muted mb-2">
                        <i class="fas fa-book me-1"></i><?= lb_h($s['nama_mapel'] ?: 'Umum') ?>
                        &bull; <i class="fas fa-users me-1"></i><?= lb_h($s['daftar_kelas'] ?: 'Semua Kelas') ?>
                    </div>

                    <div class="lab-naskah-box <?= $isRtl ? 'lab-naskah-rtl' : '' ?> mb-2">
                        <?= nl2br(lb_h(mb_strimwidth($s['naskah_teks'], 0, 220, '...'))) ?>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2 small text-muted mb-3">
                        <span class="badge bg-primary-subtle text-primary rounded-pill px-2 py-1">
                            <i class="fas fa-user-check me-1"></i><?= (int)$s['jml_kumpul'] ?> siswa mengumpulkan
                        </span>
                        <?php if ($s['avg_skor'] !== null): ?>
                        <span class="badge bg-success-subtle text-success rounded-pill px-2 py-1">
                            Rerata Skor: <?= lb_h($s['avg_skor']) ?>
                        </span>
                        <?php endif; ?>
                        <?php if (!empty($s['audio_path'])): ?>
                        <span class="badge bg-info-subtle text-info-emphasis rounded-pill px-2 py-1">
                            <i class="fas fa-volume-up me-1"></i>Audio Guru
                        </span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-1 pt-2 border-top">
                    <a href="lab_bahasa.php?sesi=<?= (int)$s['id_sesi'] ?>" class="btn btn-sm btn-primary rounded-pill px-3">
                        <i class="fas fa-headphones me-1"></i>Monitoring &amp; Nilai
                    </a>
                    <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3"
                            onclick="copyLabShareLink('<?= lb_h($s['share_token']) ?>', this)">
                        <i class="fas fa-link me-1"></i>Salin Link Siswa
                    </button>
                    <a href="<?= lb_h($shareUrl) ?>" target="_blank" class="btn btn-sm btn-outline-secondary rounded-pill px-2" title="Preview Ruang Lab Siswa">
                        <i class="fas fa-eye"></i>
                    </a>
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2"
                            data-sesi="<?= lb_h(json_encode($s)) ?>"
                            onclick="openLabModalEdit(this)" title="Edit Sesi">
                        <i class="fas fa-edit"></i>
                    </button>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus sesi lab bahasa ini beserta seluruh rekaman siswa?')">
                        <input type="hidden" name="aksi" value="hapus_sesi">
                        <input type="hidden" name="id_sesi" value="<?= (int)$s['id_sesi'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2" title="Hapus Sesi">
                            <i class="fas fa-trash"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Modal Buat / Edit Sesi Virtual Lab Bahasa -->
<div class="modal fade" id="modalLabSesi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" enctype="multipart/form-data" class="modal-content rounded-4">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="modalLabTitle"><i class="fas fa-headphones-alt text-primary me-2"></i>Buat Sesi Virtual Lab Bahasa</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="aksi" value="simpan_sesi">
                <input type="hidden" name="id_sesi" id="lb_id_sesi" value="0">

                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold">Judul Sesi / Latihan *</label>
                        <input type="text" name="judul" id="lb_judul" class="form-control form-control-sm" placeholder="Contoh: Speaking Practice - Self Introduction / Percakapan Bahasa Jepang" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Bahasa Pembelajaran *</label>
                        <select name="bahasa" id="lb_bahasa" class="form-select form-select-sm" onchange="onChangeLabLang()">
                            <?php foreach ($langs as $lKey => $lMeta): ?>
                                <option value="<?= lb_h($lKey) ?>"><?= lb_h($lMeta['nama']) ?> (<?= lb_h($lMeta['short']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Mata Pelajaran</label>
                        <select name="id_mapel" id="lb_mapel" class="form-select form-select-sm">
                            <option value="0">-- Pilih Mapel --</option>
                            <?php foreach ($mapel_guru as $mg): ?>
                                <option value="<?= (int)$mg['id_mapel'] ?>"><?= lb_h($mg['nama_mapel']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Mode Latihan</label>
                        <select name="mode_latihan" id="lb_mode" class="form-select form-select-sm">
                            <?php foreach ($modes as $mKey => $mLbl): ?>
                                <option value="<?= lb_h($mKey) ?>"><?= lb_h($mLbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">KKM / Status</label>
                        <select name="status" id="lb_status" class="form-select form-select-sm">
                            <option value="aktif">Aktif</option>
                            <option value="draft">Draft</option>
                        </select>
                        <input type="hidden" name="kkm" value="75">
                    </div>

                    <div class="col-12">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                            <label class="form-label small fw-semibold mb-0">Naskah / Teks Target (Dibaca TTS &amp; Dicocokkan dengan Suara/Dikte Siswa) *</label>
                            <div class="d-flex gap-1">
                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="fillLabExample()">Isi Contoh</button>
                                <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2 small" onclick="testLabTts()"><i class="fas fa-volume-up me-1"></i>Tes Suara TTS</button>
                            </div>
                        </div>
                        <textarea name="naskah_teks" id="lb_naskah" rows="4" class="form-control form-control-sm" placeholder="Ketik teks dialog/kalimat target dalam bahasa yang dipilih..." required></textarea>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Terjemahan / Kosakata Bantu (Opsional)</label>
                        <textarea name="terjemahan" id="lb_terjemahan" rows="2" class="form-control form-control-sm" placeholder="Arti dalam Bahasa Indonesia atau catatan pelafalan..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Instruksi untuk Siswa (Opsional)</label>
                        <textarea name="instruksi" id="lb_instruksi" rows="2" class="form-control form-control-sm" placeholder="Contoh: Dengarkan audio 2x, lalu rekam suara Anda membaca naskah dengan jelas."></textarea>
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-semibold">Upload Audio Rekaman Guru (Opsional — MP3/WAV/OGG/M4A, maks 15MB)</label>
                        <input type="file" name="audio_file" class="form-control form-control-sm" accept=".mp3,.wav,.ogg,.m4a,.webm,audio/*">
                        <div class="form-text small">Jika dikosongkan, siswa tetap dapat mendengarkan audio otomatis lewat <strong>Text-to-Speech (TTS)</strong> browser.</div>
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-semibold">Bagikan ke Kelas Target</label>
                        <div class="border rounded-3 p-2 bg-light d-flex flex-wrap gap-2" style="max-height:130px; overflow-y:auto;">
                            <?php foreach ($kelas_guru as $kg): ?>
                            <label class="form-check form-check-inline mb-0 small bg-white border rounded-pill px-2 py-1">
                                <input type="checkbox" class="form-check-input lb-kelas-chk" name="kelas_ids[]" value="<?= (int)$kg['id_kelas'] ?>">
                                <span class="form-check-label"><?= lb_h($kg['nama_kelas']) ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary fw-bold rounded-pill px-4"><i class="fas fa-save me-1"></i>Simpan Sesi Lab</button>
            </div>
        </form>
    </div>
</div>

<script>
const LAB_LANGS = <?= json_encode($langs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

function onChangeLabLang() {
    const kode = document.getElementById('lb_bahasa').value;
    const meta = LAB_LANGS[kode] || LAB_LANGS['en-US'];
    const ta = document.getElementById('lb_naskah');
    if (ta) {
        ta.dir = meta.dir || 'ltr';
        ta.style.textAlign = (meta.dir === 'rtl') ? 'right' : 'left';
        ta.style.fontSize = (meta.dir === 'rtl') ? '1.15rem' : '';
    }
}

function fillLabExample() {
    const kode = document.getElementById('lb_bahasa').value;
    const meta = LAB_LANGS[kode] || LAB_LANGS['en-US'];
    document.getElementById('lb_naskah').value = meta.contoh || '';
    onChangeLabLang();
}

let guruTtsAudio = null;
let guruTtsQueue = [];
let guruTtsStopFlag = false;

function splitTtsChunks(text, maxLen) {
    const clean = String(text || '').replace(/\s+/g, ' ').trim();
    if (!clean) return [];
    const parts = clean.split(/(?<=[.!?؟،。、\n])\s+/);
    const chunks = [];
    let cur = '';
    parts.forEach(p => {
        if ((cur + ' ' + p).trim().length <= maxLen) {
            cur = (cur + ' ' + p).trim();
        } else {
            if (cur) chunks.push(cur);
            if (p.length <= maxLen) {
                cur = p;
            } else {
                const words = p.split(' ');
                let sub = '';
                words.forEach(w => {
                    if ((sub + ' ' + w).trim().length <= maxLen) sub = (sub + ' ' + w).trim();
                    else { if (sub) chunks.push(sub); sub = w; }
                });
                cur = sub;
            }
        }
    });
    if (cur) chunks.push(cur);
    return chunks;
}

function playFallbackTtsGuru(text, langCode) {
    if (guruTtsAudio) { guruTtsAudio.pause(); guruTtsAudio = null; }
    guruTtsStopFlag = false;
    guruTtsQueue = splitTtsChunks(text, 160);
    const nextChunk = () => {
        if (guruTtsStopFlag || guruTtsQueue.length === 0) return;
        const q = guruTtsQueue.shift();
        const url = '../../lab_bahasa_tts.php?lang=' + encodeURIComponent(langCode) + '&q=' + encodeURIComponent(q);
        guruTtsAudio = new Audio(url);
        guruTtsAudio.playbackRate = 0.95;
        guruTtsAudio.onended = nextChunk;
        guruTtsAudio.onerror = () => {
            alert('Gagal memutar audio TTS untuk bahasa ini. Pastikan koneksi internet aktif atau unggah file audio rekaman guru.');
        };
        guruTtsAudio.play().catch(() => {});
    };
    nextChunk();
}

function testLabTts() {
    const text = (document.getElementById('lb_naskah').value || '').trim();
    if (!text) {
        alert('Isi naskah terlebih dahulu untuk tes suara.');
        return;
    }
    const kode = document.getElementById('lb_bahasa').value;
    const meta = LAB_LANGS[kode] || LAB_LANGS['en-US'];
    const shortPrefix = String(kode || 'en').split('-')[0].toLowerCase();

    if ('speechSynthesis' in window) {
        window.speechSynthesis.cancel();
        const voices = window.speechSynthesis.getVoices() || [];
        const matched = voices.find(v => (v.lang || '').toLowerCase().startsWith(shortPrefix));
        if (matched && shortPrefix !== 'su') {
            const u = new SpeechSynthesisUtterance(text);
            u.voice = matched;
            u.lang = matched.lang;
            u.rate = 0.92;
            window.speechSynthesis.speak(u);
            return;
        }
    }
    // Fallback otomatis ke proxy TTS (terutama Bahasa Arab & Sunda bila OS belum punya voice)
    playFallbackTtsGuru(text, kode);
}
if ('speechSynthesis' in window) {
    window.speechSynthesis.getVoices();
}

function openLabModalNew() {
    document.getElementById('modalLabTitle').innerHTML = '<i class="fas fa-headphones-alt text-primary me-2"></i>Buat Sesi Virtual Lab Bahasa';
    document.getElementById('lb_id_sesi').value = 0;
    document.getElementById('lb_judul').value = '';
    document.getElementById('lb_bahasa').value = 'en-US';
    document.getElementById('lb_mapel').value = '0';
    document.getElementById('lb_mode').value = 'kombinasi';
    document.getElementById('lb_status').value = 'aktif';
    document.getElementById('lb_naskah').value = '';
    document.getElementById('lb_terjemahan').value = '';
    document.getElementById('lb_instruksi').value = '';
    document.querySelectorAll('.lb-kelas-chk').forEach(cb => cb.checked = false);
    onChangeLabLang();
}

function openLabModalEdit(btn) {
    const d = JSON.parse(btn.getAttribute('data-sesi') || '{}');
    document.getElementById('modalLabTitle').innerHTML = '<i class="fas fa-edit text-primary me-2"></i>Edit Sesi Virtual Lab Bahasa';
    document.getElementById('lb_id_sesi').value = d.id_sesi || 0;
    document.getElementById('lb_judul').value = d.judul || '';
    document.getElementById('lb_bahasa').value = d.bahasa || 'en-US';
    document.getElementById('lb_mapel').value = d.id_mapel || '0';
    document.getElementById('lb_mode').value = d.mode_latihan || 'kombinasi';
    document.getElementById('lb_status').value = d.status || 'aktif';
    document.getElementById('lb_naskah').value = d.naskah_teks || '';
    document.getElementById('lb_terjemahan').value = d.terjemahan || '';
    document.getElementById('lb_instruksi').value = d.instruksi || '';
    const ids = String(d.kelas_ids_csv || '').split(',').filter(Boolean);
    document.querySelectorAll('.lb-kelas-chk').forEach(cb => {
        cb.checked = ids.includes(String(cb.value));
    });
    onChangeLabLang();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalLabSesi')).show();
}

function copyLabShareLink(token, btn) {
    const base = window.location.origin + window.location.pathname.replace(/\/guru\/lms\/lab_bahasa\.php.*$/i, '/lab_bahasa.php?token=' + encodeURIComponent(token));
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(base).then(() => {
            const orig = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check me-1"></i>Tersalin!';
            setTimeout(() => { btn.innerHTML = orig; }, 1600);
        });
    } else {
        prompt('Salin tautan Virtual Lab Bahasa untuk siswa:', base);
    }
}

document.querySelectorAll('#labLangChips .lab-chip').forEach(ch => {
    ch.addEventListener('click', function () {
        document.querySelectorAll('#labLangChips .lab-chip').forEach(c => c.classList.remove('active'));
        this.classList.add('active');
        const lang = this.dataset.lang;
        document.querySelectorAll('.lab-sesi-item').forEach(el => {
            el.classList.toggle('d-none', lang !== 'all' && el.dataset.lang !== lang);
        });
    });
});

// =========================================================================
// SALURAN AUDIO REALTIME (WebRTC Host — Guru -> Semua Siswa di Kelas)
// =========================================================================
const LIVE_API_URL = '../../lab_bahasa_live_api.php';
const LIVE_RTC_CONFIG = {
    iceServers: [
        { urls: 'stun:stun.l.google.com:19302' },
        { urls: 'stun:stun1.l.google.com:19302' },
        { urls: 'stun:stun.cloudflare.com:3478' }
    ]
};

const liveHost = {
    active: false,
    roomId: 0,
    stream: null,          // mic asli guru
    broadcastStream: null, // stream campuran (mic guru + suara siswa yang diizinkan bicara + MP3)
    muted: false,
    autoMutedForStudent: false,
    autoMutedForMp3: false,
    maxBitrate: 24000,
    pollTimer: null,
    pollInFlight: false,
    clockTimer: null,
    startedAt: 0,
    pcs: new Map(),           // peer_id -> RTCPeerConnection
    iceQueue: new Map(),      // peer_id -> RTCIceCandidateInit[]
    iceRetries: new Map(),    // peer_id -> count
    iceOutBuffer: [],         // [{ to_peer, sig_type, payload }]
    iceFlushTimer: null,
    connectQueue: [],         // Staggered Connection FIFO queue of peer_ids
    connectQueuedSet: new Set(),
    connectQueueTimer: null,
    peerMeta: new Map(),      // peer_id -> { nama_peer, nama_kelas, state, hand_raised, can_speak }
    peerAudioNodes: new Map(),// peer_id -> { wrapEl, audioEl, srcNode, gainNode }
    audioCtx: null,
    mixDest: null,
    micGain: null,
    mp3Source: null,
    mp3Gain: null,
    mp3ObjectUrl: '',
    analyser: null,
    meterRaf: 0
};

// Optimasi SDP Opus: mono + DTX (hemat saat jeda bicara) + In-band FEC (tahan packet loss WiFi) + bitrate cap
function tuneOpusSdp(sdp, maxBitrate) {
    if (!sdp || typeof sdp !== 'string') return sdp;
    const br = Math.max(16000, Math.min(64000, Number(maxBitrate) || 24000));
    const lines = sdp.split(/\r\n/);
    let opusPt = null;
    for (const line of lines) {
        const m = line.match(/^a=rtpmap:(\d+)\s+opus\/48000/i);
        if (m) { opusPt = m[1]; break; }
    }
    if (!opusPt) return sdp;
    const extra = `usedtx=1;useinbandfec=1;maxaveragebitrate=${br};stereo=0;sprop-stereo=0`;
    let replaced = false;
    for (let i = 0; i < lines.length; i++) {
        if (lines[i].startsWith(`a=fmtp:${opusPt} `)) {
            let cur = lines[i]
                .replace(/;?\s*(usedtx|useinbandfec|maxaveragebitrate|stereo|sprop-stereo)=[^;\s]*/gi, '');
            lines[i] = cur + (cur.endsWith(' ') ? '' : ';') + extra;
            replaced = true;
            break;
        }
    }
    if (!replaced) {
        const idx = lines.findIndex(l => l.startsWith(`a=rtpmap:${opusPt} `));
        if (idx >= 0) lines.splice(idx + 1, 0, `a=fmtp:${opusPt} ${extra}`);
    }
    return lines.join('\r\n');
}

function applySenderBitrateLimit(pc, maxBitrate) {
    if (!pc || !pc.getSenders) return;
    const br = Math.max(16000, Math.min(64000, Number(maxBitrate) || 24000));
    pc.getSenders().forEach(sender => {
        if (!sender.track || sender.track.kind !== 'audio' || !sender.getParameters || !sender.setParameters) return;
        try {
            const params = sender.getParameters();
            if (!params.encodings || params.encodings.length === 0) params.encodings = [{}];
            params.encodings[0].maxBitrate = br;
            sender.setParameters(params).catch(() => {});
        } catch (e) {}
    });
}

function queueHostIce(peerId, candidate) {
    if (!liveHost.active || !liveHost.roomId || !candidate) return;
    liveHost.iceOutBuffer.push({
        to_peer: peerId,
        sig_type: 'ice',
        payload: candidate.toJSON ? candidate.toJSON() : candidate
    });
    if (!liveHost.iceFlushTimer) {
        liveHost.iceFlushTimer = setTimeout(flushHostIceBatch, 200);
    }
}

function flushHostIceBatch() {
    if (liveHost.iceFlushTimer) {
        clearTimeout(liveHost.iceFlushTimer);
        liveHost.iceFlushTimer = null;
    }
    if (!liveHost.active || !liveHost.roomId || liveHost.iceOutBuffer.length === 0) {
        liveHost.iceOutBuffer = [];
        return;
    }
    const batch = liveHost.iceOutBuffer.splice(0, 50);
    liveApiPost({
        action: 'send_signals_batch',
        room_id: liveHost.roomId,
        from_peer: 'host',
        items: batch
    }).catch(() => {});
    if (liveHost.iceOutBuffer.length > 0) {
        liveHost.iceFlushTimer = setTimeout(flushHostIceBatch, 150);
    }
}

async function liveApiPost(payload) {
    const res = await fetch(LIVE_API_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
        credentials: 'same-origin'
    });
    return await res.json();
}

function renderHostPeerList() {
    const cntEl = document.getElementById('livePeerCount');
    const listEl = document.getElementById('livePeerList');
    if (cntEl) cntEl.textContent = String(liveHost.peerMeta.size);
    if (!listEl) return;
    if (liveHost.peerMeta.size === 0) {
        listEl.innerHTML = '<span class="fst-italic text-muted">Menunggu siswa bergabung dari halaman Virtual Lab Bahasa...</span>';
        return;
    }
    const items = [];
    liveHost.peerMeta.forEach((m, pid) => {
        const isConn = m.state === 'connected';
        const kls = m.nama_kelas ? ' (' + m.nama_kelas + ')' : '';
        const safePid = escapeHtmlLive(pid);
        const safeLabel = escapeHtmlLive(m.nama_peer + kls);

        if (m.can_speak) {
            items.push(`
                <span class="d-inline-flex align-items-center gap-1 badge border bg-primary text-white px-2 py-1">
                    <i class="fas fa-microphone"></i> ${safeLabel} <span class="badge bg-warning text-dark">Bicara</span>
                    <button type="button" class="btn btn-xs btn-light text-danger py-0 px-1 ms-1 fw-bold" style="font-size:11px;line-height:1.3;" onclick="setHostPeerSpeak('${safePid}', 0)" title="Matikan Mic Siswa">
                        <i class="fas fa-microphone-slash"></i> Tutup Mic
                    </button>
                </span>
            `);
        } else if (m.hand_raised) {
            items.push(`
                <span class="d-inline-flex align-items-center gap-1 badge border bg-warning-subtle text-dark border-warning px-2 py-1">
                    <i class="fas fa-hand-paper text-warning"></i> <strong>${safeLabel}</strong>
                    <button type="button" class="btn btn-xs btn-success py-0 px-2 ms-1 fw-bold" style="font-size:11px;line-height:1.3;" onclick="setHostPeerSpeak('${safePid}', 1)" title="Izinkan Siswa Bicara">
                        <i class="fas fa-microphone me-1"></i>Izinkan Bicara
                    </button>
                </span>
            `);
        } else {
            const cls = isConn ? 'bg-success-subtle text-success border-success-subtle' : 'bg-light text-muted border';
            const icon = isConn ? 'fa-volume-up' : 'fa-spinner fa-spin';
            items.push(`
                <span class="d-inline-flex align-items-center gap-1 badge border ${cls} px-2 py-1">
                    <i class="fas ${icon}"></i> ${safeLabel}
                    <button type="button" class="btn btn-xs btn-outline-primary py-0 px-1 ms-1" style="font-size:10px;line-height:1.3;" onclick="setHostPeerSpeak('${safePid}', 1)" title="Beri akses bicara ke siswa ini">
                        <i class="fas fa-microphone"></i>
                    </button>
                </span>
            `);
        }
    });
    listEl.innerHTML = items.join('');
    updateHostFloorUi();
}

function getActiveSpeakingPeer() {
    for (const [pid, m] of liveHost.peerMeta.entries()) {
        if (m.can_speak) return { peerId: pid, meta: m };
    }
    return null;
}

function updateHostFloorUi() {
    const badge = document.getElementById('liveFloorBadge');
    const btnTake = document.getElementById('btnTakeFloor');
    const activeSpk = getActiveSpeakingPeer();
    if (activeSpk) {
        if (badge) {
            badge.className = 'badge bg-primary text-white rounded-pill px-3 py-2';
            badge.innerHTML = `<i class="fas fa-user-graduate me-1"></i>Giliran Bicara: ${escapeHtmlLive(activeSpk.meta.nama_peer)}`;
        }
        if (btnTake) btnTake.classList.remove('d-none');
    } else {
        if (badge) {
            badge.className = liveHost.muted
                ? 'badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3 py-2'
                : 'badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-2';
            badge.innerHTML = liveHost.muted
                ? '<i class="fas fa-microphone-slash me-1"></i>Mic Guru Dibisukan'
                : '<i class="fas fa-microphone me-1"></i>Giliran Bicara: Guru (Prioritas)';
        }
        if (btnTake) btnTake.classList.add('d-none');
    }
}

function setHostMicMuted(muted) {
    if (!liveHost.stream) return;
    liveHost.muted = !!muted;
    liveHost.stream.getAudioTracks().forEach(t => { t.enabled = !liveHost.muted; });
    if (liveHost.micGain) liveHost.micGain.gain.value = liveHost.muted ? 0 : 1.0;
    const btn = document.getElementById('btnToggleMic');
    const icon = document.getElementById('liveMicIcon');
    if (liveHost.muted) {
        if (btn) {
            btn.className = 'btn btn-warning text-dark btn-sm rounded-pill fw-bold';
            btn.innerHTML = '<i class="fas fa-microphone me-1"></i>Aktifkan Mic Guru';
        }
        if (icon) icon.className = 'fas fa-microphone-slash text-muted small';
    } else {
        if (btn) {
            btn.className = 'btn btn-outline-secondary btn-sm rounded-pill fw-semibold';
            btn.innerHTML = '<i class="fas fa-microphone-slash me-1"></i>Bisukan Mic';
        }
        if (icon) icon.className = 'fas fa-microphone text-danger small';
    }
    updateHostFloorUi();
}

async function takeHostFloor() {
    if (!liveHost.active || !liveHost.roomId) return;
    liveHost.autoMutedForStudent = false;
    // Prioritas Guru: matikan mic semua siswa lalu aktifkan mic guru
    liveHost.peerMeta.forEach((m, pid) => {
        if (m.can_speak) {
            m.can_speak = 0;
            detachPeerIncomingAudio(pid);
        }
    });
    setHostMicMuted(false);
    renderHostPeerList();
    try {
        await liveApiPost({
            action: 'host_set_speak',
            room_id: liveHost.roomId,
            peer_id: 'all',
            allow: 0
        });
    } catch (e) {}
}

async function setHostPeerSpeak(peerId, allow) {
    if (!liveHost.active || !liveHost.roomId) return;
    // Buka kunci AudioContext di dalam gesture klik guru agar suara siswa tidak diblokir autoplay
    if (allow && liveHost.audioCtx && liveHost.audioCtx.state === 'suspended') {
        liveHost.audioCtx.resume().catch(() => {});
    }
    try {
        const resp = await liveApiPost({
            action: 'host_set_speak',
            room_id: liveHost.roomId,
            peer_id: peerId,
            allow: allow ? 1 : 0
        });
        if (resp && resp.ok) {
            if (allow) {
                // Single-speaker: matikan siswa lain yang sedang bicara & auto-mute mic guru sementara
                liveHost.peerMeta.forEach((m, pid) => {
                    if (pid !== peerId && m.can_speak) {
                        m.can_speak = 0;
                        detachPeerIncomingAudio(pid);
                    }
                });
                const meta = liveHost.peerMeta.get(peerId);
                if (meta) {
                    meta.can_speak = 1;
                    meta.hand_raised = 0;
                }
                if (!liveHost.muted) {
                    liveHost.autoMutedForStudent = true;
                    setHostMicMuted(true);
                }
                const pc = liveHost.pcs.get(peerId);
                if (pc) ensureHostReceiversAttached(peerId, pc);
            } else {
                const meta = liveHost.peerMeta.get(peerId);
                if (meta) {
                    meta.can_speak = 0;
                    meta.hand_raised = 0;
                }
                detachPeerIncomingAudio(peerId);
                // Prioritas kembali ke guru otomatis jika mic guru tadi di-auto-mute
                if (liveHost.autoMutedForStudent && !getActiveSpeakingPeer()) {
                    liveHost.autoMutedForStudent = false;
                    setHostMicMuted(false);
                }
            }
            renderHostPeerList();
        }
    } catch (e) {}
}

function ensureHostReceiversAttached(peerId, pc) {
    if (!pc) return;
    const meta = liveHost.peerMeta.get(peerId);
    if (!meta || !meta.can_speak) return;
    const receivers = pc.getReceivers ? pc.getReceivers() : [];
    const audioRec = receivers.find(r => r.track && r.track.kind === 'audio');
    if (audioRec && audioRec.track) {
        const stream = new MediaStream([audioRec.track]);
        attachPeerIncomingAudio(peerId, stream);
    }
}

function refreshHostSpeakerMonitorVisibility() {
    const mon = document.getElementById('liveSpeakerMonitor');
    if (!mon) return;
    mon.classList.toggle('d-none', liveHost.peerAudioNodes.size === 0);
}

function attachPeerIncomingAudio(peerId, stream) {
    if (!stream) return;
    const meta = liveHost.peerMeta.get(peerId);
    if (!meta || !meta.can_speak) return;
    detachPeerIncomingAudio(peerId);

    const mon = document.getElementById('liveSpeakerMonitor');
    const wrap = document.createElement('div');
    wrap.className = 'd-flex flex-wrap align-items-center gap-2 p-2 rounded-3 bg-primary-subtle border border-primary-subtle small';
    wrap.innerHTML = `<span class="fw-bold text-primary"><i class="fas fa-volume-up me-1"></i>Suara Siswa: ${escapeHtmlLive(meta.nama_peer)}</span>`;

    const audioEl = document.createElement('audio');
    audioEl.autoplay = true;
    audioEl.playsInline = true;
    audioEl.controls = true;
    audioEl.muted = false;
    audioEl.volume = 1.0;
    audioEl.style.height = '30px';
    audioEl.style.maxWidth = '240px';
    audioEl.srcObject = stream;
    wrap.appendChild(audioEl);

    if (mon) {
        mon.appendChild(wrap);
        mon.classList.remove('d-none');
    } else {
        audioEl.style.display = 'none';
        document.body.appendChild(audioEl);
    }
    audioEl.play().catch(() => {});

    let srcNode = null;
    let gainNode = null;
    if (liveHost.audioCtx && liveHost.mixDest) {
        try {
            if (liveHost.audioCtx.state === 'suspended') liveHost.audioCtx.resume().catch(() => {});
            srcNode = liveHost.audioCtx.createMediaStreamSource(stream);
            gainNode = liveHost.audioCtx.createGain();
            gainNode.gain.value = 1.0;
            srcNode.connect(gainNode);
            gainNode.connect(liveHost.mixDest);
        } catch (e) {}
    }

    liveHost.peerAudioNodes.set(peerId, { wrapEl: wrap, audioEl, srcNode, gainNode });
    refreshHostSpeakerMonitorVisibility();
}

function detachPeerIncomingAudio(peerId) {
    const node = liveHost.peerAudioNodes.get(peerId);
    if (!node) return;
    try { if (node.srcNode) node.srcNode.disconnect(); } catch (e) {}
    try { if (node.gainNode) node.gainNode.disconnect(); } catch (e) {}
    if (node.audioEl) {
        try { node.audioEl.pause(); node.audioEl.srcObject = null; } catch (e) {}
    }
    if (node.wrapEl) {
        try { node.wrapEl.remove(); } catch (e) {}
    } else if (node.audioEl) {
        try { node.audioEl.remove(); } catch (e) {}
    }
    liveHost.peerAudioNodes.delete(peerId);
    refreshHostSpeakerMonitorVisibility();
}

function escapeHtmlLive(str) {
    return String(str || '').replace(/[&<>"']/g, s => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[s]));
}

function startHostAudioMixerAndMeter(stream) {
    try {
        const AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) {
            liveHost.broadcastStream = stream;
            return;
        }
        liveHost.audioCtx = new AC();
        if (liveHost.audioCtx.state === 'suspended') {
            liveHost.audioCtx.resume().catch(() => {});
        }
        liveHost.mixDest = liveHost.audioCtx.createMediaStreamDestination();
        // Paksa mono (1 channel) agar hemat 50% bandwidth upload guru
        try { liveHost.mixDest.channelCount = 1; } catch (e) {}

        // Master bus menggabungkan Mic Guru + MP3 sehingga spektrum mencerminkan seluruh audio siaran
        liveHost.masterBus = liveHost.audioCtx.createGain();
        liveHost.masterBus.gain.value = 1.0;

        const src = liveHost.audioCtx.createMediaStreamSource(stream);
        liveHost.micGain = liveHost.audioCtx.createGain();
        liveHost.micGain.gain.value = 1.0;

        liveHost.analyser = liveHost.audioCtx.createAnalyser();
        liveHost.analyser.fftSize = 256;
        liveHost.analyser.smoothingTimeConstant = 0.72;

        src.connect(liveHost.micGain);
        liveHost.micGain.connect(liveHost.masterBus);
        liveHost.masterBus.connect(liveHost.analyser);
        liveHost.masterBus.connect(liveHost.mixDest);

        liveHost.broadcastStream = liveHost.mixDest.stream;

        const timeData = new Uint8Array(liveHost.analyser.frequencyBinCount);
        const freqData = new Uint8Array(liveHost.analyser.frequencyBinCount);
        const mp3FreqData = new Uint8Array(128);
        const bar = document.getElementById('liveMeterBar');

        // 12 pita frekuensi untuk spektrum Master (Mic Guru + MP3)
        const hostBands = [
            [1, 2], [2, 3], [3, 5], [5, 7], [7, 10], [10, 14],
            [14, 18], [18, 23], [23, 29], [29, 36], [36, 45], [45, 58]
        ];
        // 16 pita frekuensi untuk spektrum khusus Musik MP3 (bass -> treble)
        const mp3Bands = [
            [1, 2], [2, 3], [3, 4], [4, 6], [6, 8], [8, 10], [10, 13], [13, 16],
            [16, 20], [20, 25], [25, 31], [31, 38], [38, 46], [46, 56], [56, 70], [70, 90]
        ];

        const tick = () => {
            if (!liveHost.active || !liveHost.analyser) return;

            // 1. Meter Level Master (Mic + MP3)
            liveHost.analyser.getByteTimeDomainData(timeData);
            let sum = 0;
            for (let i = 0; i < timeData.length; i++) {
                const v = (timeData[i] - 128) / 128;
                sum += v * v;
            }
            const rms = Math.sqrt(sum / timeData.length);
            const pct = Math.min(100, Math.round(rms * 360));
            if (bar) bar.style.width = pct + '%';

            // 2. Spektrum FFT 12-Bar Master (Mic Guru = hijau, MP3 aktif = biru cyan)
            const mp3El = document.getElementById('liveMp3Player');
            const mp3Playing = !!(mp3El && !mp3El.paused && !mp3El.ended && mp3El.src);
            liveHost.analyser.getByteFrequencyData(freqData);
            const hostEq = document.getElementById('hostLiveEq');
            if (hostEq) {
                const bars = hostEq.querySelectorAll('span');
                const activeColor = (mp3Playing && liveHost.muted) ? '#38bdf8' : '#34d399';
                bars.forEach((b, idx) => {
                    const rng = hostBands[idx] || [2, 5];
                    let s = 0;
                    const cnt = Math.max(1, rng[1] - rng[0]);
                    for (let k = rng[0]; k < rng[1] && k < freqData.length; k++) s += freqData[k];
                    const avg = s / cnt;
                    const h = Math.max(4, Math.min(24, Math.round(4 + (avg / 255) * 22)));
                    b.style.height = h + 'px';
                    b.style.backgroundColor = avg > 8 ? activeColor : 'rgba(148, 163, 184, 0.35)';
                });
            }

            // 3. Spektrum FFT 16-Bar Khusus Musik MP3
            const mp3Eq = document.getElementById('liveMp3Eq');
            if (mp3Eq) {
                const mBars = mp3Eq.querySelectorAll('span');
                if (liveHost.mp3Analyser && mp3Playing) {
                    liveHost.mp3Analyser.getByteFrequencyData(mp3FreqData);
                    mBars.forEach((b, idx) => {
                        const rng = mp3Bands[idx] || [2, 5];
                        let s = 0;
                        const cnt = Math.max(1, rng[1] - rng[0]);
                        for (let k = rng[0]; k < rng[1] && k < mp3FreqData.length; k++) s += mp3FreqData[k];
                        const avg = s / cnt;
                        const h = Math.max(4, Math.min(22, Math.round(4 + (avg / 255) * 20)));
                        b.style.height = h + 'px';
                        if (avg > 140) b.style.backgroundColor = '#a78bfa';
                        else if (avg > 45) b.style.backgroundColor = '#38bdf8';
                        else if (avg > 8) b.style.backgroundColor = '#34d399';
                        else b.style.backgroundColor = 'rgba(148, 163, 184, 0.32)';
                    });
                } else {
                    mBars.forEach((b) => {
                        b.style.height = '4px';
                        b.style.backgroundColor = 'rgba(148, 163, 184, 0.32)';
                    });
                }
            }

            liveHost.meterRaf = requestAnimationFrame(tick);
        };
        tick();
    } catch (e) {
        liveHost.broadcastStream = stream;
    }
}

function stopHostMicMeter() {
    if (liveHost.meterRaf) cancelAnimationFrame(liveHost.meterRaf);
    liveHost.meterRaf = 0;
    liveHost.peerAudioNodes.forEach((_, pid) => detachPeerIncomingAudio(pid));
    liveHost.peerAudioNodes.clear();
    if (liveHost.audioCtx) {
        try { liveHost.audioCtx.close(); } catch (e) {}
        liveHost.audioCtx = null;
    }
    liveHost.mixDest = null;
    liveHost.masterBus = null;
    liveHost.micGain = null;
    liveHost.analyser = null;
    liveHost.mp3Analyser = null;
    liveHost.broadcastStream = null;
    const bar = document.getElementById('liveMeterBar');
    if (bar) bar.style.width = '0%';
    ['hostLiveEq', 'liveMp3Eq'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.querySelectorAll('span').forEach((b) => {
            b.style.height = '4px';
            b.style.backgroundColor = 'rgba(148, 163, 184, 0.35)';
        });
    });
}

async function createHostPeerConnection(peerId) {
    const outStream = liveHost.broadcastStream || liveHost.stream;
    if (!liveHost.active || !outStream) return;
    if (liveHost.pcs.has(peerId)) return;

    const pc = new RTCPeerConnection(LIVE_RTC_CONFIG);
    liveHost.pcs.set(peerId, pc);
    liveHost.iceQueue.set(peerId, []);

    outStream.getAudioTracks().forEach(track => {
        pc.addTrack(track, outStream);
    });

    pc.ontrack = (ev) => {
        const meta = liveHost.peerMeta.get(peerId);
        if (meta && meta.can_speak && ev.track && ev.track.kind === 'audio') {
            const incomingStream = (ev.streams && ev.streams[0]) ? ev.streams[0] : new MediaStream([ev.track]);
            attachPeerIncomingAudio(peerId, incomingStream);
        }
    };

    pc.onicecandidate = (ev) => {
        if (ev.candidate && liveHost.active) {
            queueHostIce(peerId, ev.candidate);
        }
    };

    pc.onconnectionstatechange = () => {
        const meta = liveHost.peerMeta.get(peerId);
        if (meta) {
            meta.state = pc.connectionState;
            renderHostPeerList();
        }
        if (pc.connectionState === 'connected') {
            liveHost.iceRetries.set(peerId, 0);
            applySenderBitrateLimit(pc, liveHost.maxBitrate);
        } else if (pc.connectionState === 'failed') {
            attemptHostIceRestart(peerId);
        } else if (pc.connectionState === 'closed') {
            closeHostPeer(peerId);
        }
    };

    try {
        const offer = await pc.createOffer({ offerToReceiveAudio: true, offerToReceiveVideo: false });
        offer.sdp = tuneOpusSdp(offer.sdp, liveHost.maxBitrate);
        await pc.setLocalDescription(offer);
        applySenderBitrateLimit(pc, liveHost.maxBitrate);
        await liveApiPost({
            action: 'send_signal',
            room_id: liveHost.roomId,
            from_peer: 'host',
            to_peer: peerId,
            sig_type: 'offer',
            payload: pc.localDescription
        });
    } catch (e) {
        console.error('Gagal membuat offer WebRTC untuk peer', peerId, e);
        closeHostPeer(peerId);
    }
}

async function attemptHostIceRestart(peerId) {
    if (!liveHost.active || !liveHost.roomId) return;
    const pc = liveHost.pcs.get(peerId);
    if (!pc) return;
    const retries = (liveHost.iceRetries.get(peerId) || 0) + 1;
    if (retries > 2) {
        closeHostPeer(peerId);
        return;
    }
    liveHost.iceRetries.set(peerId, retries);
    try {
        const offer = await pc.createOffer({ iceRestart: true, offerToReceiveAudio: true, offerToReceiveVideo: false });
        offer.sdp = tuneOpusSdp(offer.sdp, liveHost.maxBitrate);
        await pc.setLocalDescription(offer);
        await liveApiPost({
            action: 'send_signal',
            room_id: liveHost.roomId,
            from_peer: 'host',
            to_peer: peerId,
            sig_type: 'offer',
            payload: pc.localDescription
        });
    } catch (e) {
        closeHostPeer(peerId);
    }
}

const HOST_STAGGER_BATCH = 2;    // Maks 2 koneksi baru per gelombang
const HOST_STAGGER_DELAY = 350;  // Jeda 350 ms antar gelombang agar CPU & jaringan stabil

function enqueueHostPeerConnection(peerId) {
    if (!liveHost.active || !peerId) return;
    if (liveHost.pcs.has(peerId) || liveHost.connectQueuedSet.has(peerId)) return;
    liveHost.connectQueuedSet.add(peerId);
    liveHost.connectQueue.push(peerId);
    if (!liveHost.connectQueueTimer) {
        processHostConnectQueue();
    }
}

function processHostConnectQueue() {
    liveHost.connectQueueTimer = null;
    if (!liveHost.active || liveHost.connectQueue.length === 0) {
        liveHost.connectQueue = [];
        liveHost.connectQueuedSet.clear();
        return;
    }

    let started = 0;
    while (started < HOST_STAGGER_BATCH && liveHost.connectQueue.length > 0) {
        const pid = liveHost.connectQueue.shift();
        liveHost.connectQueuedSet.delete(pid);
        if (!liveHost.peerMeta.has(pid) || liveHost.pcs.has(pid)) continue;
        createHostPeerConnection(pid);
        started++;
    }

    if (liveHost.connectQueue.length > 0 && liveHost.active) {
        liveHost.connectQueueTimer = setTimeout(processHostConnectQueue, HOST_STAGGER_DELAY);
    }
}

function closeHostPeer(peerId) {
    detachPeerIncomingAudio(peerId);
    liveHost.connectQueuedSet.delete(peerId);
    const pc = liveHost.pcs.get(peerId);
    if (pc) {
        try { pc.close(); } catch (e) {}
        liveHost.pcs.delete(peerId);
    }
    liveHost.iceQueue.delete(peerId);
    liveHost.iceRetries.delete(peerId);
}

function scheduleHostPoll(delayMs) {
    if (!liveHost.active) return;
    if (liveHost.pollTimer) { clearTimeout(liveHost.pollTimer); liveHost.pollTimer = null; }
    let ms = delayMs;
    if (typeof ms !== 'number') {
        let hasConnecting = false;
        liveHost.peerMeta.forEach(m => { if (m.state !== 'connected') hasConnecting = true; });
        ms = hasConnecting ? 1200 : 2500;
    }
    liveHost.pollTimer = setTimeout(pollHostLive, ms);
}

async function pollHostLive() {
    if (!liveHost.active || !liveHost.roomId || liveHost.pollInFlight) return;
    liveHost.pollInFlight = true;
    try {
        const res = await fetch(`${LIVE_API_URL}?action=host_poll&room_id=${encodeURIComponent(liveHost.roomId)}`, {
            credentials: 'same-origin',
            cache: 'no-store'
        });
        const data = await res.json();
        if (!data.ok || data.room_active === false) {
            stopLiveBroadcast(true);
            return;
        }

        const activePeerIds = new Set();
        (data.peers || []).forEach(p => {
            activePeerIds.add(p.peer_id);
            const existing = liveHost.peerMeta.get(p.peer_id);
            const canSpeakNow = parseInt(p.can_speak || 0, 10) ? 1 : 0;
            liveHost.peerMeta.set(p.peer_id, {
                nama_peer: p.nama_peer || 'Siswa',
                nama_kelas: p.nama_kelas || '',
                state: existing ? existing.state : 'connecting',
                hand_raised: parseInt(p.hand_raised || 0, 10) ? 1 : 0,
                can_speak: canSpeakNow
            });
            if (!canSpeakNow) {
                detachPeerIncomingAudio(p.peer_id);
            }
            if (!liveHost.pcs.has(p.peer_id)) {
                enqueueHostPeerConnection(p.peer_id);
            }
        });

        // Hapus peer yang sudah keluar
        Array.from(liveHost.peerMeta.keys()).forEach(pid => {
            if (!activePeerIds.has(pid)) {
                closeHostPeer(pid);
                liveHost.peerMeta.delete(pid);
            }
        });
        // Jika siswa selesai bicara atau keluar, kembalikan prioritas bicara otomatis ke guru
        if (liveHost.autoMutedForStudent && !getActiveSpeakingPeer()) {
            liveHost.autoMutedForStudent = false;
            setHostMicMuted(false);
        }
        renderHostPeerList();

        // Proses sinyal masuk dari siswa (offer renegotiation / answer / ice / bye)
        for (const sig of (data.signals || [])) {
            const pid = sig.from_peer;
            const pc = liveHost.pcs.get(pid);
            if (sig.type === 'bye') {
                closeHostPeer(pid);
                liveHost.peerMeta.delete(pid);
                renderHostPeerList();
                continue;
            }
            if (!pc) continue;
            if (sig.type === 'offer' && sig.payload) {
                // Renegotiation dari siswa saat mikrofon siswa aktif
                try {
                    await pc.setRemoteDescription(new RTCSessionDescription(sig.payload));
                    const ans = await pc.createAnswer();
                    ans.sdp = tuneOpusSdp(ans.sdp, liveHost.maxBitrate);
                    await pc.setLocalDescription(ans);
                    applySenderBitrateLimit(pc, liveHost.maxBitrate);
                    await liveApiPost({
                        action: 'send_signal',
                        room_id: liveHost.roomId,
                        from_peer: 'host',
                        to_peer: pid,
                        sig_type: 'answer',
                        payload: pc.localDescription
                    });
                    const q = liveHost.iceQueue.get(pid) || [];
                    for (const c of q) {
                        await pc.addIceCandidate(new RTCIceCandidate(c)).catch(() => {});
                    }
                    liveHost.iceQueue.set(pid, []);
                    ensureHostReceiversAttached(pid, pc);
                } catch (e) {
                    console.error('Gagal proses offer siswa', pid, e);
                }
            } else if (sig.type === 'answer' && sig.payload) {
                try {
                    if (pc.signalingState !== 'stable') {
                        await pc.setRemoteDescription(new RTCSessionDescription(sig.payload));
                        const q = liveHost.iceQueue.get(pid) || [];
                        for (const c of q) {
                            await pc.addIceCandidate(new RTCIceCandidate(c)).catch(() => {});
                        }
                        liveHost.iceQueue.set(pid, []);
                    }
                } catch (e) {}
            } else if (sig.type === 'ice' && sig.payload) {
                if (pc.remoteDescription && pc.remoteDescription.type) {
                    await pc.addIceCandidate(new RTCIceCandidate(sig.payload)).catch(() => {});
                } else {
                    const q = liveHost.iceQueue.get(pid) || [];
                    q.push(sig.payload);
                    liveHost.iceQueue.set(pid, q);
                }
            }
        }
    } catch (e) {
        // Abaikan error jaringan sesaat, coba lagi di siklus berikutnya
    } finally {
        liveHost.pollInFlight = false;
        if (liveHost.active) scheduleHostPoll();
    }
}

async function startLiveBroadcast() {
    if (liveHost.active) return;
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        alert('Browser tidak mendukung akses mikrofon atau halaman tidak dibuka melalui HTTPS.');
        return;
    }

    const btn = document.getElementById('btnStartLive');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Membuka Mikrofon...';

    try {
        const stream = await navigator.mediaDevices.getUserMedia({
            audio: {
                channelCount: 1,
                echoCancellation: true,
                noiseSuppression: true,
                autoGainControl: true
            },
            video: false
        });

        const idKelas = parseInt(document.getElementById('liveKelasSelect').value || '0', 10);
        const bahasa  = document.getElementById('liveBahasaSelect').value || 'en-US';
        const judul   = (document.getElementById('liveJudulInput').value || 'Siaran Audio Kelas').trim();
        const bitrate = parseInt(document.getElementById('liveBitrateSelect')?.value || '24000', 10) || 24000;

        const resp = await liveApiPost({
            action: 'host_start',
            id_kelas: idKelas,
            bahasa: bahasa,
            judul: judul
        });

        if (!resp.ok) {
            stream.getTracks().forEach(t => t.stop());
            alert(resp.message || 'Gagal memulai siaran audio.');
            btn.disabled = false;
            btn.innerHTML = origHtml;
            return;
        }

        liveHost.active = true;
        liveHost.roomId = resp.room_id;
        liveHost.rawStream = stream;
        liveHost.micMlProc = null;

        let processedStream = stream;
        if (window.LabAudioML && typeof window.LabAudioML.createProcessor === 'function') {
            liveHost.micMlProc = window.LabAudioML.createProcessor(stream, (m) => {
                const qb = document.getElementById('hostQualityBadge');
                if (qb) {
                    if (liveHost.muted) {
                        const mp3El = document.getElementById('liveMp3Player');
                        const mp3On = !!(mp3El && !mp3El.paused && !mp3El.ended && mp3El.src);
                        qb.className = mp3On ? 'badge rounded-pill bg-info text-dark px-2 py-1' : 'badge rounded-pill bg-secondary px-2 py-1';
                        qb.textContent = mp3On ? 'MP3 Live Aktif' : 'Mic Dibisukan';
                    } else {
                        qb.className = 'badge rounded-pill bg-' + m.qualityTone + (m.qualityTone === 'warning' || m.qualityTone === 'info' ? ' text-dark' : '') + ' px-2 py-1';
                        qb.textContent = m.qualityLabel + ' • ' + m.qualityScore + '%';
                    }
                }
            });
            processedStream = liveHost.micMlProc.stream || stream;
        }

        liveHost.stream = processedStream;
        liveHost.muted = false;
        liveHost.maxBitrate = bitrate;
        liveHost.startedAt = Date.now();
        liveHost.pollInFlight = false;
        liveHost.pcs.clear();
        liveHost.iceQueue.clear();
        liveHost.iceRetries.clear();
        liveHost.iceOutBuffer = [];
        liveHost.connectQueue = [];
        liveHost.connectQueuedSet.clear();
        if (liveHost.connectQueueTimer) { clearTimeout(liveHost.connectQueueTimer); liveHost.connectQueueTimer = null; }
        liveHost.peerMeta.clear();

        document.getElementById('liveBroadcastCard').classList.add('is-live');
        document.getElementById('liveStatusBadge').className = 'badge rounded-pill bg-danger px-3 py-2 flex-shrink-0';
        document.getElementById('liveStatusBadge').innerHTML = '<span class="live-dot" style="background:#fff;"></span>LIVE AUDIO';
        const brBadge = document.getElementById('liveBitrateBadge');
        if (brBadge) brBadge.textContent = `Opus Mono ${Math.round(bitrate / 1000)} kbps`;
        document.getElementById('liveSubInfo').innerHTML = `Sedang menyiarkan <strong class="text-white">${escapeHtmlLive(resp.judul)}</strong> untuk <strong class="text-warning">${escapeHtmlLive(resp.nama_kelas)}</strong>.`;
        document.getElementById('liveSetupRow').classList.add('d-none');
        document.getElementById('liveControlRow').classList.remove('d-none');
        document.getElementById('liveActiveMeta').classList.remove('d-none');
        renderHostPeerList();
        startHostAudioMixerAndMeter(processedStream);

        liveHost.clockTimer = setInterval(() => {
            const sec = Math.floor((Date.now() - liveHost.startedAt) / 1000);
            const mm = String(Math.floor(sec / 60)).padStart(2, '0');
            const ss = String(sec % 60).padStart(2, '0');
            const el = document.getElementById('liveTimer');
            if (el) el.textContent = mm + ':' + ss;
        }, 1000);

        pollHostLive();
    } catch (err) {
        alert('Izin mikrofon ditolak atau perangkat audio tidak ditemukan: ' + (err.message || err));
    } finally {
        btn.disabled = false;
        btn.innerHTML = origHtml;
    }
}

function toggleHostMic() {
    if (!liveHost.active || !liveHost.stream) return;
    if (liveHost.muted) {
        // Prioritas Guru: begitu guru mengaktifkan mic, otomatis ambil alih giliran bicara dari siswa
        if (getActiveSpeakingPeer()) {
            takeHostFloor();
            return;
        }
        liveHost.autoMutedForStudent = false;
        setHostMicMuted(false);
    } else {
        liveHost.autoMutedForStudent = false;
        setHostMicMuted(true);
    }
}

function stopLiveBroadcast(skipApi) {
    const rid = liveHost.roomId;
    liveHost.active = false;
    liveHost.roomId = 0;

    if (liveHost.pollTimer) { clearTimeout(liveHost.pollTimer); liveHost.pollTimer = null; }
    if (liveHost.iceFlushTimer) { clearTimeout(liveHost.iceFlushTimer); liveHost.iceFlushTimer = null; }
    if (liveHost.connectQueueTimer) { clearTimeout(liveHost.connectQueueTimer); liveHost.connectQueueTimer = null; }
    liveHost.connectQueue = [];
    liveHost.connectQueuedSet.clear();
    liveHost.iceOutBuffer = [];
    liveHost.pollInFlight = false;
    if (liveHost.clockTimer) { clearInterval(liveHost.clockTimer); liveHost.clockTimer = null; }
    resetLiveMp3Player();
    stopHostMicMeter();

    liveHost.pcs.forEach(pc => { try { pc.close(); } catch (e) {} });
    liveHost.pcs.clear();
    liveHost.iceQueue.clear();
    liveHost.peerMeta.clear();

    if (liveHost.micMlProc) {
        liveHost.micMlProc.destroy();
        liveHost.micMlProc = null;
    }
    if (liveHost.rawStream) {
        liveHost.rawStream.getTracks().forEach(t => t.stop());
        liveHost.rawStream = null;
    }
    if (liveHost.stream) {
        liveHost.stream.getTracks().forEach(t => t.stop());
        liveHost.stream = null;
    }

    if (!skipApi && rid > 0) {
        liveApiPost({ action: 'host_stop', room_id: rid }).catch(() => {});
    }

    document.getElementById('liveBroadcastCard').classList.remove('is-live');
    document.getElementById('liveStatusBadge').className = 'badge rounded-pill bg-secondary px-3 py-2 flex-shrink-0';
    document.getElementById('liveStatusBadge').innerHTML = '<i class="fas fa-broadcast-tower me-1"></i>OFFLINE';
    document.getElementById('liveSubInfo').textContent = 'Bicara langsung melalui mikrofon dengan AI Noise Cancel & Suara HD, siswa mendengarkan realtime (< 0,5 detik).';
    document.getElementById('liveSetupRow').classList.remove('d-none');
    document.getElementById('liveControlRow').classList.add('d-none');
    document.getElementById('liveActiveMeta').classList.add('d-none');

    const btnMic = document.getElementById('btnToggleMic');
    if (btnMic) {
        btnMic.className = 'btn btn-outline-light btn-sm rounded-pill fw-semibold';
        btnMic.innerHTML = '<i class="fas fa-microphone-slash me-1"></i>Bisukan Mic';
    }
}

function toggleHostAiAudio(key) {
    if (!window.LabAudioML) return;
    window.LabAudioML.settings[key] = !window.LabAudioML.settings[key];
    if (liveHost.micMlProc) liveHost.micMlProc.updateSettings();
    const btnN = document.getElementById('btnHostAiNoise');
    const btnC = document.getElementById('btnHostAiClarity');
    if (btnN) {
        const on = !!window.LabAudioML.settings.noiseCancel;
        btnN.classList.toggle('is-on', on);
        btnN.innerHTML = `<i class="fas fa-magic"></i> AI Noise Cancel: ${on ? 'ON' : 'OFF'}`;
    }
    if (btnC) {
        const on = !!window.LabAudioML.settings.voiceClarity;
        btnC.classList.toggle('is-on', on);
        btnC.innerHTML = `<i class="fas fa-sliders-h"></i> Suara HD: ${on ? 'ON' : 'OFF'}`;
    }
}

// =========================================================================
// PEMUTAR AUDIO MP3 LIVE KE SEMUA SISWA (MELALUI WEB AUDIO MIXER)
// =========================================================================
function bindLiveMp3PlayerEvents(audioEl) {
    if (!audioEl) return;
    audioEl.loop = !!document.getElementById('liveMp3AutoLoop')?.checked;
    if (audioEl.dataset.boundLiveMp3 === '1') return;
    audioEl.dataset.boundLiveMp3 = '1';

    audioEl.addEventListener('play', () => {
        if (!liveHost.active) return;
        audioEl.loop = !!document.getElementById('liveMp3AutoLoop')?.checked;
        ensureLiveMp3ConnectedToMixer(audioEl);
        if (liveHost.audioCtx && liveHost.audioCtx.state === 'suspended') {
            liveHost.audioCtx.resume().catch(() => {});
        }
        const autoMute = document.getElementById('liveMp3AutoMuteMic')?.checked;
        if (autoMute && !liveHost.muted) {
            liveHost.autoMutedForMp3 = true;
            setHostMicMuted(true);
        }
        const btnStop = document.getElementById('btnStopLiveMp3');
        if (btnStop) btnStop.classList.remove('d-none');
        const stEl = document.getElementById('liveMp3Status');
        const loopTag = audioEl.loop ? ' <span class="badge bg-warning text-dark rounded-pill ms-1"><i class="fas fa-redo-alt me-1"></i>Auto-Loop</span>' : '';
        if (stEl) stEl.innerHTML = '<span class="text-success fw-semibold"><i class="fas fa-broadcast-tower me-1"></i>Sedang menyiarkan audio MP3 ke seluruh siswa...</span>' + loopTag;
    });

    const onPauseOrEnd = () => {
        if (liveHost.autoMutedForMp3 && liveHost.active && !getActiveSpeakingPeer()) {
            liveHost.autoMutedForMp3 = false;
            setHostMicMuted(false);
        }
        const stEl = document.getElementById('liveMp3Status');
        if (stEl && audioEl.src) {
            stEl.innerHTML = '<span class="text-muted"><i class="fas fa-pause-circle me-1"></i>Audio dijeda / selesai. Tekan <strong>Play</strong> untuk memutar lagi.</span>';
        }
    };
    audioEl.addEventListener('pause', onPauseOrEnd);
    audioEl.addEventListener('ended', onPauseOrEnd);
}

function ensureLiveMp3ConnectedToMixer(audioEl) {
    if (!audioEl || !liveHost.audioCtx || !liveHost.mixDest) return;
    if (liveHost.mp3Source) return; // Sudah terhubung ke mixer untuk sesi siaran ini
    try {
        liveHost.mp3Source = liveHost.audioCtx.createMediaElementSource(audioEl);
        liveHost.mp3Gain = liveHost.audioCtx.createGain();
        const volEl = document.getElementById('liveMp3Volume');
        liveHost.mp3Gain.gain.value = volEl ? Math.max(0, Math.min(1, parseFloat(volEl.value) || 0.9)) : 0.9;

        liveHost.mp3Analyser = liveHost.audioCtx.createAnalyser();
        liveHost.mp3Analyser.fftSize = 256;
        liveHost.mp3Analyser.smoothingTimeConstant = 0.72;

        // Kirim ke Master Bus (spektrum header + mixDest ke semua siswa), spektrum khusus MP3, DAN speaker guru
        liveHost.mp3Source.connect(liveHost.mp3Gain);
        liveHost.mp3Gain.connect(liveHost.mp3Analyser);
        if (liveHost.masterBus) {
            liveHost.mp3Gain.connect(liveHost.masterBus);
        } else {
            liveHost.mp3Gain.connect(liveHost.mixDest);
        }
        liveHost.mp3Gain.connect(liveHost.audioCtx.destination);
    } catch (e) {
        console.error('Gagal menghubungkan MP3 ke mixer WebRTC:', e);
    }
}

function onLiveMp3FileSelected(input) {
    const file = input && input.files && input.files[0];
    if (!file) return;
    const sesiSel = document.getElementById('liveMp3SesiSelect');
    if (sesiSel) sesiSel.value = '';

    if (liveHost.mp3ObjectUrl) {
        try { URL.revokeObjectURL(liveHost.mp3ObjectUrl); } catch (e) {}
        liveHost.mp3ObjectUrl = '';
    }
    const url = URL.createObjectURL(file);
    liveHost.mp3ObjectUrl = url;

    const audioEl = document.getElementById('liveMp3Player');
    if (audioEl) {
        bindLiveMp3PlayerEvents(audioEl);
        audioEl.src = url;
        audioEl.load();
        const stEl = document.getElementById('liveMp3Status');
        if (stEl) stEl.innerHTML = `<i class="fas fa-file-audio text-primary me-1"></i>Siap diputar: <strong>${escapeHtmlLive(file.name)}</strong> &mdash; klik <strong>Play</strong> untuk menyiarkan ke semua siswa.`;
    }
}

function onLiveMp3SesiSelected(sel) {
    const url = sel ? sel.value : '';
    if (!url) return;
    const fileInp = document.getElementById('liveMp3FileInput');
    if (fileInp) fileInp.value = '';
    if (liveHost.mp3ObjectUrl) {
        try { URL.revokeObjectURL(liveHost.mp3ObjectUrl); } catch (e) {}
        liveHost.mp3ObjectUrl = '';
    }
    const audioEl = document.getElementById('liveMp3Player');
    if (audioEl) {
        bindLiveMp3PlayerEvents(audioEl);
        audioEl.src = url;
        audioEl.load();
        const label = sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].textContent : 'Audio Sesi';
        const stEl = document.getElementById('liveMp3Status');
        if (stEl) stEl.innerHTML = `<i class="fas fa-music text-primary me-1"></i>Siap diputar: <strong>${escapeHtmlLive(label)}</strong> &mdash; klik <strong>Play</strong> untuk menyiarkan ke semua siswa.`;
    }
}

function toggleLiveMp3Loop(enabled) {
    const audioEl = document.getElementById('liveMp3Player');
    if (audioEl) {
        audioEl.loop = !!enabled;
        if (!audioEl.paused && liveHost.active) {
            const stEl = document.getElementById('liveMp3Status');
            const loopTag = audioEl.loop ? ' <span class="badge bg-warning text-dark rounded-pill ms-1"><i class="fas fa-redo-alt me-1"></i>Auto-Loop</span>' : '';
            if (stEl) stEl.innerHTML = '<span class="text-success fw-semibold"><i class="fas fa-broadcast-tower me-1"></i>Sedang menyiarkan audio MP3 ke seluruh siswa...</span>' + loopTag;
        }
    }
}

function setLiveMp3Volume(val) {
    const v = Math.max(0, Math.min(1, parseFloat(val) || 0));
    if (liveHost.mp3Gain) {
        liveHost.mp3Gain.gain.value = v;
    } else {
        const audioEl = document.getElementById('liveMp3Player');
        if (audioEl) audioEl.volume = v;
    }
}

function stopLiveMp3() {
    const audioEl = document.getElementById('liveMp3Player');
    if (audioEl) {
        try { audioEl.pause(); audioEl.currentTime = 0; } catch (e) {}
    }
    const btnStop = document.getElementById('btnStopLiveMp3');
    if (btnStop) btnStop.classList.add('d-none');
}

function resetLiveMp3Player() {
    liveHost.autoMutedForMp3 = false;
    try { if (liveHost.mp3Source) liveHost.mp3Source.disconnect(); } catch (e) {}
    try { if (liveHost.mp3Gain) liveHost.mp3Gain.disconnect(); } catch (e) {}
    liveHost.mp3Source = null;
    liveHost.mp3Gain = null;

    if (liveHost.mp3ObjectUrl) {
        try { URL.revokeObjectURL(liveHost.mp3ObjectUrl); } catch (e) {}
        liveHost.mp3ObjectUrl = '';
    }
    const mount = document.getElementById('liveMp3AudioMount');
    if (mount) {
        mount.innerHTML = '<audio id="liveMp3Player" controls crossorigin="anonymous" class="w-100" style="height:34px;"></audio>';
    }
    const fileInp = document.getElementById('liveMp3FileInput');
    if (fileInp) fileInp.value = '';
    const sesiSel = document.getElementById('liveMp3SesiSelect');
    if (sesiSel) sesiSel.value = '';
    const btnStop = document.getElementById('btnStopLiveMp3');
    if (btnStop) btnStop.classList.add('d-none');
    const stEl = document.getElementById('liveMp3Status');
    if (stEl) stEl.innerHTML = 'Pilih file <strong>.mp3 / .wav / .ogg / .m4a</strong> lalu tekan tombol <strong>Play</strong> &mdash; audio langsung terdengar jernih oleh semua siswa.';
}

bindLiveMp3PlayerEvents(document.getElementById('liveMp3Player'));

window.addEventListener('beforeunload', () => {
    if (liveHost.active && liveHost.roomId > 0 && navigator.sendBeacon) {
        const blob = new Blob([JSON.stringify({ action: 'host_stop', room_id: liveHost.roomId })], { type: 'application/json' });
        navigator.sendBeacon(LIVE_API_URL, blob);
    }
});
</script>

<script src="../../assets/js/lab-audio-ml.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/lab-audio-ml.js') ?: time() ?>"></script>
<?php lms_render_layout_end(); ?>

<?php
/**
 * Lapor Kerusakan Fasilitas / Sarpras — Portal Guru & Wali Kelas
 * Terhubung langsung ke Dashboard Sarana & Prasarana (sarpras_kerusakan).
 * Kompatibel penuh PHP 7.4 & PHP 8.1+.
 */
session_start();
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/sarpras_db.php';
require_once __DIR__ . '/../includes/kbm_daring_compress.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true)) {
    header('Location: ../login.php');
    exit;
}

sarpras_ensure_tables($conn);

$currentPage = basename($_SERVER['SCRIPT_NAME']);
$id_guru = (int)($_SESSION['id_guru'] ?? 0);
$nama_guru = trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'Guru'));
if ($id_guru > 0 && ($stG = @$conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1"))) {
    $stG->bind_param('i', $id_guru);
    if ($stG->execute() && ($rg = $stG->get_result()->fetch_assoc()) && !empty($rg['nama_guru'])) {
        $nama_guru = (string)$rg['nama_guru'];
    }
    $stG->close();
}

$ruangan_opts = [];
if ($r = @$conn->query("SELECT id, kode_ruang, nama_ruang, kategori FROM sarpras_ruangan ORDER BY kategori ASC, nama_ruang ASC")) {
    while ($w = $r->fetch_assoc()) $ruangan_opts[] = $w;
}

$flash_msg = '';
$flash_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'kirim_laporan') {
    $idR   = (int)($_POST['id_ruangan'] ?? 0);
    $lok   = trim((string)($_POST['nama_lokasi'] ?? ''));
    $brg   = trim((string)($_POST['nama_barang_manual'] ?? ''));
    $desk  = trim((string)($_POST['deskripsi'] ?? ''));
    $prio  = trim((string)($_POST['prioritas'] ?? 'Sedang'));
    $tgl   = date('Y-m-d');

    if (!in_array($prio, ['Rendah', 'Sedang', 'Tinggi', 'Darurat'], true)) $prio = 'Sedang';
    if ($brg === '' || $desk === '') {
        $flash_msg = 'Nama fasilitas/alat dan deskripsi kerusakan wajib diisi.';
        $flash_type = 'danger';
    } else {
        $foto = null;
        $cmpNote = '';
        $saveDir = __DIR__ . '/../uploads/sarpras_kerusakan';
        if (!is_dir($saveDir)) {
            @mkdir($saveDir, 0755, true);
        }

        // Jalur 1: Foto hasil capture kamera HP (base64 JPEG/PNG/WebP — otomatis dikompres kecil)
        $fotoB64 = trim((string)($_POST['foto_bukti_base64'] ?? ''));
        if ($fotoB64 !== '' && preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/i', $fotoB64, $mB64)) {
            $rawBin = base64_decode($mB64[2], true);
            if ($rawBin !== false && strlen($rawBin) > 100 && strlen($rawBin) <= 10 * 1024 * 1024) {
                $fname = 'guru_' . $id_guru . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.jpg';
                $absTarget = $saveDir . '/' . $fname;
                $savedOk = false;

                if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
                    $srcImg = @imagecreatefromstring($rawBin);
                    if ($srcImg !== false) {
                        $sw = imagesx($srcImg);
                        $sh = imagesy($srcImg);
                        $maxDim = 1280;
                        $scale = min(1.0, $maxDim / max(1, $sw), $maxDim / max(1, $sh));
                        $dw = max(1, (int)round($sw * $scale));
                        $dh = max(1, (int)round($sh * $scale));
                        $dstImg = imagecreatetruecolor($dw, $dh);
                        $white = imagecolorallocate($dstImg, 255, 255, 255);
                        imagefill($dstImg, 0, 0, $white);
                        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $dw, $dh, $sw, $sh);
                        $savedOk = @imagejpeg($dstImg, $absTarget, 78);
                        imagedestroy($dstImg);
                        imagedestroy($srcImg);
                    }
                }
                if (!$savedOk) {
                    $savedOk = (@file_put_contents($absTarget, $rawBin) !== false);
                }
                if ($savedOk && is_file($absTarget)) {
                    $foto = $fname;
                    $cmpNote = ' (Foto kamera dikompresi ke ' . kbm_daring_fmt_bytes((int)@filesize($absTarget)) . ')';
                }
            }
        }

        // Jalur 2: Upload file biasa (atau fallback native camera input)
        if ($foto === null && !empty($_FILES['foto_bukti']['name']) && (int)($_FILES['foto_bukti']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = kbm_daring_save_uploaded_file($_FILES['foto_bukti'], $saveDir, 'guru_' . $id_guru);
            if ($up['ok']) {
                $foto = $up['file_name'];
                if ($up['compressed']) {
                    $cmpNote = ' (Foto dikompresi ke ' . kbm_daring_fmt_bytes($up['size_after']) . ')';
                }
            }
        }

        $tiket = 'TKT-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $role  = strtolower((string)($_SESSION['level'] ?? 'guru'));
        $st = $conn->prepare("
            INSERT INTO sarpras_kerusakan
                (kode_tiket, id_ruangan, nama_lokasi, nama_barang_manual, deskripsi, prioritas, foto_bukti, pelapor_id_guru, pelapor_nama, pelapor_role, status, tanggal_lapor)
            VALUES (?, NULLIF(?,0), ?, ?, ?, ?, ?, NULLIF(?,0), ?, ?, 'dilaporkan', ?)
        ");
        if ($st) {
            $st->bind_param('sisssssisss', $tiket, $idR, $lok, $brg, $desk, $prio, $foto, $id_guru, $nama_guru, $role, $tgl);
            if ($st->execute()) {
                $flash_msg = 'Laporan kerusakan (' . $tiket . ') berhasil dikirim ke Sarpras!' . $cmpNote;
                $flash_type = 'success';
            } else {
                $flash_msg = 'Gagal mengirim laporan: ' . $st->error;
                $flash_type = 'danger';
            }
            $st->close();
        }
    }
}

// Riwayat laporan milik guru ini
$riwayat = [];
if ($stR = @$conn->prepare("
    SELECT k.*, r.nama_ruang
    FROM sarpras_kerusakan k
    LEFT JOIN sarpras_ruangan r ON r.id = k.id_ruangan
    WHERE k.pelapor_id_guru = ? OR k.pelapor_nama = ?
    ORDER BY k.id DESC
    LIMIT 50
")) {
    $stR->bind_param('is', $id_guru, $nama_guru);
    if ($stR->execute()) {
        $resR = $stR->get_result();
        while ($w = $resR->fetch_assoc()) $riwayat[] = $w;
    }
    $stR->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lapor Kerusakan Sarpras - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style-guru.css') ?: time() ?>" rel="stylesheet">
    <style>
        body { background: #f3f6fb; color: #172033; }
        .lk-hero {
            background: linear-gradient(120deg, #991b1b 0%, #dc2626 60%, #ea580c 100%);
            color: #fff;
            border-radius: 16px;
            padding: 20px 22px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            box-shadow: 0 10px 24px rgba(220, 38, 38, 0.18);
        }
        .lk-hero h1 { margin: 0 0 3px; font-size: clamp(1.15rem, 2vw, 1.5rem); font-weight: 750; }
        .lk-hero p { margin: 0; font-size: 0.86rem; color: rgba(255,255,255,0.88); }
        .lk-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 15px;
            padding: 14px 16px;
            box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
        }
        .lk-cam-box {
            background: linear-gradient(145deg, #fff5f5 0%, #f8fafc 100%);
            border: 1.5px dashed #fca5a5;
            border-radius: 14px;
            padding: 12px;
            text-align: center;
        }
        .lk-cam-frame {
            position: relative;
            border-radius: 14px;
            overflow: hidden;
            border: 3.5px solid #ef4444;
            box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.22);
            margin: 0 auto 10px;
            background: #0f172a;
            transition: border-color 0.22s ease, box-shadow 0.22s ease;
        }
        .lk-cam-frame.frame-good {
            border-color: #10b981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.28);
        }
        .lk-cam-video {
            width: 100%;
            max-height: 280px;
            background: #0f172a;
            object-fit: cover;
            display: block;
        }
        .lk-cam-guide-lbl {
            position: absolute;
            bottom: 8px;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(220, 38, 38, 0.88);
            color: #fff;
            padding: 3px 11px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
            max-width: calc(100% - 16px);
            overflow: hidden;
            text-overflow: ellipsis;
            transition: background-color 0.22s ease;
        }
        .lk-cam-frame.frame-good .lk-cam-guide-lbl {
            background: rgba(5, 150, 105, 0.90);
        }
        .lk-cam-preview {
            width: 100%;
            max-height: 240px;
            object-fit: cover;
            border-radius: 12px;
            border: 2px solid #16a34a;
            display: block;
            margin: 0 auto 8px;
        }
        /* Di HP: otomatis tampilkan mode Capture Kamera HP yang modern */
        .lk-mobile-cam-ui { display: none; }
        @media (max-width: 767.98px) {
            .lk-hero { flex-direction: column; align-items: stretch; }
            .lk-hero .btn { width: 100%; }
            .lk-desktop-file-ui { display: none; }
            .lk-mobile-cam-ui { display: block; }
        }
    </style>
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" type="button" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>
            <div class="welcome-text"><i class="fas fa-tools me-2"></i>Lapor Kerusakan Sarpras</div>
        </div>
        <div class="d-flex gap-2"><a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a></div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column" style="min-width:0;">
            <div class="lk-hero">
                <div>
                    <h1><i class="fas fa-tools me-2"></i>Lapor Kerusakan Fasilitas</h1>
                    <p>Laporkan kerusakan alat kelas, lab, atau bengkel langsung ke Bidang Sarana &amp; Prasarana.</p>
                </div>
                <button type="button" class="btn btn-light text-danger fw-bold rounded-pill px-4 flex-shrink-0" data-bs-toggle="modal" data-bs-target="#modalLaporRusak">
                    <i class="fas fa-plus-circle me-1"></i>Buat Laporan Baru
                </button>
            </div>

            <?php if ($flash_msg !== ''): ?>
                <div class="alert alert-<?= htmlspecialchars($flash_type) ?> alert-dismissible fade show rounded-3 py-2 px-3 small">
                    <?= htmlspecialchars($flash_msg) ?>
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-dark"><i class="fas fa-history text-danger me-2"></i>Riwayat Laporan Saya (<?= count($riwayat) ?>)</span>
                </div>
                <div class="p-3">
                    <?php if (empty($riwayat)): ?>
                        <div class="text-center text-muted py-4 small">
                            <i class="fas fa-check-circle fa-2x text-success opacity-50 mb-2 d-block"></i>
                            Belum ada laporan kerusakan yang Anda kirimkan.
                        </div>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php foreach ($riwayat as $rw):
                                $stC = $rw['status'] === 'selesai' ? 'success' : ($rw['status'] === 'perbaikan' ? 'primary' : ($rw['status'] === 'dicek' ? 'info' : 'danger'));
                                $topC = $rw['status'] === 'selesai' ? '#16a34a' : ($rw['status'] === 'perbaikan' ? '#2563eb' : '#dc2626');
                            ?>
                            <div class="col-12 col-md-6">
                                <div class="lk-card h-100" style="border-top: 3px solid <?= $topC ?>;">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                        <div>
                                            <code class="small"><?= htmlspecialchars($rw['kode_tiket']) ?></code>
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($rw['nama_barang_manual'] ?: 'Fasilitas') ?></div>
                                            <div class="small text-muted">
                                                <?= htmlspecialchars($rw['nama_ruang'] ?: ($rw['nama_lokasi'] ?: '-')) ?> &bull;
                                                <?= htmlspecialchars(date('d M Y', strtotime($rw['tanggal_lapor']))) ?>
                                            </div>
                                        </div>
                                        <span class="badge rounded-pill text-bg-<?= $stC ?>"><?= ucfirst($rw['status']) ?></span>
                                    </div>
                                    <div class="small bg-light rounded-3 p-2 my-2"><?= nl2br(htmlspecialchars($rw['deskripsi'])) ?></div>
                                    <?php if (!empty($rw['catatan_sarpras']) || !empty($rw['teknisi'])): ?>
                                        <div class="small text-success bg-success-subtle rounded-3 p-2 mb-2">
                                            <strong>Tindak Lanjut Sarpras:</strong> <?= htmlspecialchars($rw['catatan_sarpras'] ?: '-') ?>
                                            <?php if (!empty($rw['teknisi'])): ?><div class="text-muted">Teknisi: <?= htmlspecialchars($rw['teknisi']) ?></div><?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($rw['foto_bukti'])): ?>
                                        <a href="../uploads/sarpras_kerusakan/<?= rawurlencode(basename($rw['foto_bukti'])) ?>" target="_blank" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                                            <i class="fas fa-image me-1"></i>Lihat Foto Bukti
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <footer class="text-center mt-4 py-3 text-muted small">
                <i class="fas fa-school me-2"></i>E-Poin - Sistem Informasi Akademik &copy; <?= date('Y') ?>
            </footer>
        </div>
    </div>

    <!-- Modal Buat Laporan Kerusakan -->
    <div class="modal fade" id="modalLaporRusak" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow rounded-4 overflow-hidden">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="kirim_laporan">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title fw-bold"><i class="fas fa-tools me-2"></i>Lapor Kerusakan Fasilitas</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <?php if (!empty($ruangan_opts)): ?>
                            <div class="col-6">
                                <label class="form-label small fw-bold">Ruangan / Bengkel</label>
                                <select name="id_ruangan" class="form-select form-select-sm">
                                    <option value="0">-- Ketik Manual --</option>
                                    <?php foreach ($ruangan_opts as $ro): ?>
                                        <option value="<?= (int)$ro['id'] ?>"><?= htmlspecialchars($ro['nama_ruang']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold">Lokasi / Kelas</label>
                                <input type="text" name="nama_lokasi" class="form-control form-control-sm" placeholder="Contoh: R. XI-TKJ2">
                            </div>
                            <?php else: ?>
                            <div class="col-12">
                                <label class="form-label small fw-bold">Lokasi / Kelas / Bengkel <span class="text-danger">*</span></label>
                                <input type="text" name="nama_lokasi" class="form-control form-control-sm" placeholder="Contoh: R. XI-TKJ2 / Bengkel TPM" required>
                            </div>
                            <?php endif; ?>
                            <div class="col-8">
                                <label class="form-label small fw-bold">Nama Fasilitas / Alat <span class="text-danger">*</span></label>
                                <input type="text" name="nama_barang_manual" class="form-control form-control-sm" placeholder="Proyektor / AC / Kursi / Komputer" required>
                            </div>
                            <div class="col-4">
                                <label class="form-label small fw-bold">Prioritas</label>
                                <select name="prioritas" class="form-select form-select-sm">
                                    <option>Rendah</option>
                                    <option selected>Sedang</option>
                                    <option>Tinggi</option>
                                    <option>Darurat</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold">Deskripsi Kerusakan <span class="text-danger">*</span></label>
                                <textarea name="deskripsi" class="form-control form-control-sm" rows="3" placeholder="Jelaskan kondisi kerusakan secara singkat..." required></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold d-flex justify-content-between align-items-center">
                                    <span>Foto Bukti <span class="text-muted fw-normal">(Opsional, otomatis dikompres kecil)</span></span>
                                    <span id="lkFotoSizeBadge" class="badge rounded-pill bg-success d-none"></span>
                                </label>
                                <input type="hidden" name="foto_bukti_base64" id="lkFotoBase64" value="">

                                <!-- Tampilan Desktop: File Upload + Opsi Kamera -->
                                <div class="lk-desktop-file-ui">
                                    <div class="input-group input-group-sm">
                                        <input type="file" name="foto_bukti" id="lkFotoFileDesktop" class="form-control form-control-sm" accept="image/*" onchange="lkOnFileSelected(this)">
                                        <button type="button" class="btn btn-outline-danger fw-semibold" onclick="lkOpenCamera()">
                                            <i class="fas fa-camera me-1"></i>Kamera
                                        </button>
                                    </div>
                                </div>

                                <!-- Tampilan Otomatis di HP: Capture Kamera HP Modern -->
                                <div class="lk-mobile-cam-ui">
                                    <div class="lk-cam-box" id="lkMobilePromptBox">
                                        <div class="text-danger mb-2" style="font-size:1.75rem;"><i class="fas fa-camera"></i></div>
                                        <div class="fw-bold small text-dark mb-1">Ambil Foto Bukti Langsung dari Kamera HP</div>
                                        <div class="text-muted mb-3" style="font-size:0.75rem;">Otomatis di-resize &amp; dikompres kecil agar cepat terkirim.</div>
                                        <div class="d-grid gap-2">
                                            <button type="button" class="btn btn-danger btn-sm rounded-pill fw-bold py-2" onclick="lkOpenCamera()">
                                                <i class="fas fa-camera me-1"></i>Buka Kamera HP
                                            </button>
                                            <label class="btn btn-outline-secondary btn-sm rounded-pill mb-0 fw-semibold" for="lkFotoNativeMobile">
                                                <i class="fas fa-images me-1"></i>Atau Pilih dari Galeri / Kamera Bawaan
                                            </label>
                                            <input type="file" id="lkFotoNativeMobile" class="d-none" accept="image/*" capture="environment" onchange="lkOnFileSelected(this)">
                                        </div>
                                    </div>
                                </div>

                                <!-- Live Viewfinder Kamera (HP & Desktop) dengan Deteksi Cahaya & Ketajaman -->
                                <div id="lkCamLiveWrap" class="lk-cam-box mt-2 d-none">
                                    <div class="d-flex flex-wrap justify-content-center gap-1 mb-2">
                                        <span id="lkBadgeLight" class="badge rounded-pill text-bg-secondary">Cahaya: Menganalisis...</span>
                                        <span id="lkBadgeSharp" class="badge rounded-pill text-bg-secondary">Fokus: Menganalisis...</span>
                                    </div>
                                    <div class="lk-cam-frame" id="lkCamFrameBox">
                                        <video id="lkCamVideo" class="lk-cam-video" autoplay playsinline muted></video>
                                        <div class="lk-cam-guide-lbl" id="lkCamGuideLbl">Menganalisis cahaya &amp; fokus...</div>
                                    </div>
                                    <canvas id="lkCamCanvas" class="d-none"></canvas>
                                    <div class="d-flex flex-wrap justify-content-center gap-2">
                                        <button type="button" class="btn btn-danger btn-sm rounded-pill px-4 fw-bold" onclick="lkSnapPhoto()">
                                            <i class="fas fa-camera me-1"></i>Jepret &amp; Perbaiki
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" onclick="lkSwitchCamera()" title="Ganti Kamera Belakang / Depan">
                                            <i class="fas fa-sync-alt me-1"></i>Balik Kamera
                                        </button>
                                        <button type="button" class="btn btn-outline-dark btn-sm rounded-pill px-3" onclick="lkStopCam()">
                                            Batal
                                        </button>
                                    </div>
                                </div>

                                <!-- Preview Hasil Foto Terkompresi + Kontrol Perbaikan Foto -->
                                <div id="lkPreviewWrap" class="lk-cam-box mt-2 d-none" style="border-color:#86efac; background:#f0fdf4;">
                                    <img id="lkPreviewImg" class="lk-cam-preview" alt="Preview Foto Bukti">
                                    <div class="bg-white rounded-3 border p-2 px-3 mb-2 text-start small">
                                        <div class="d-flex justify-content-between align-items-center mb-1 pb-1 border-bottom">
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" id="lkEnhanceChk" checked onchange="lkRenderEnhancedPreview()">
                                                <label class="form-check-label fw-bold text-dark" for="lkEnhanceChk" style="font-size:0.78rem;">Perbaiki Foto Otomatis (Cahaya &amp; Tajam)</label>
                                            </div>
                                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-muted" style="font-size:0.74rem;" onclick="lkResetEnhance()">Reset</button>
                                        </div>
                                        <div class="row g-2 mt-1">
                                            <div class="col-6">
                                                <label class="form-label fw-semibold mb-0" for="lkBrightRange" style="font-size:0.72rem;">Kecerahan</label>
                                                <input type="range" class="form-range" id="lkBrightRange" min="-25" max="35" value="0" oninput="lkRenderEnhancedPreview()">
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label fw-semibold mb-0" for="lkSharpRange" style="font-size:0.72rem;">Ketajaman</label>
                                                <input type="range" class="form-range" id="lkSharpRange" min="0" max="100" value="45" oninput="lkRenderEnhancedPreview()">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-flex flex-wrap justify-content-center gap-2">
                                        <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold" onclick="lkOpenCamera()">
                                            <i class="fas fa-redo me-1"></i>Ambil Ulang
                                        </button>
                                        <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3" onclick="lkClearPhoto()">
                                            <i class="fas fa-trash-alt me-1"></i>Hapus Foto
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-sm btn-danger rounded-pill px-4 fw-semibold"><i class="fas fa-paper-plane me-1"></i>Kirim ke Sarpras</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('active');
            document.getElementById('sidebarOverlay').classList.toggle('active');
        }
        function closeSidebar() {
            document.getElementById('sidebar').classList.remove('active');
            document.getElementById('sidebarOverlay').classList.remove('active');
        }

        // ===== CAPTURE KAMERA HP, DETEKSI CAHAYA/FOKUS & AUTO-ENHANCE =====
        let lkStream = null;
        let lkFacing = 'environment';
        let lkAnalyzeTimer = null;
        let lkRawCanvas = null;

        const lkProbeCanvas = document.createElement('canvas');
        lkProbeCanvas.width = 140;
        lkProbeCanvas.height = 105;
        const lkProbeCtx = lkProbeCanvas.getContext('2d', { willReadFrequently: true });

        function lkClamp(v) { return v < 0 ? 0 : (v > 255 ? 255 : v); }

        function lkAnalyzeLiveFrame() {
            const video = document.getElementById('lkCamVideo');
            if (!lkStream || !video || !video.videoWidth || !video.videoHeight) return;

            lkProbeCtx.drawImage(video, 0, 0, lkProbeCanvas.width, lkProbeCanvas.height);
            const imgData = lkProbeCtx.getImageData(15, 12, 110, 80);
            const d = imgData.data;
            const w = imgData.width;
            const h = imgData.height;
            const gray = new Float32Array(w * h);

            let sumLum = 0;
            for (let i = 0, p = 0; i < d.length; i += 4, p++) {
                const lum = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
                gray[p] = lum;
                sumLum += lum;
            }
            const meanLum = sumLum / (w * h);

            let lapSum = 0, lapSqSum = 0, lapCnt = 0;
            for (let y = 1; y < h - 1; y++) {
                for (let x = 1; x < w - 1; x++) {
                    const idx = y * w + x;
                    const lap = 4 * gray[idx] - gray[idx - 1] - gray[idx + 1] - gray[idx - w] - gray[idx + w];
                    lapSum += lap;
                    lapSqSum += lap * lap;
                    lapCnt++;
                }
            }
            const lapMean = lapSum / Math.max(1, lapCnt);
            const lapVar = (lapSqSum / Math.max(1, lapCnt)) - (lapMean * lapMean);

            const bLight = document.getElementById('lkBadgeLight');
            const bSharp = document.getElementById('lkBadgeSharp');
            const frameBox = document.getElementById('lkCamFrameBox');
            const guideLbl = document.getElementById('lkCamGuideLbl');

            let lightOk = true, lightHint = '';
            if (meanLum < 70) {
                lightOk = false;
                lightHint = 'Cahaya terlalu gelap';
                if (bLight) { bLight.className = 'badge rounded-pill text-bg-warning text-dark'; bLight.textContent = 'Cahaya Gelap'; }
            } else if (meanLum > 215) {
                lightOk = false;
                lightHint = 'Cahaya terlalu terang / silau';
                if (bLight) { bLight.className = 'badge rounded-pill text-bg-warning text-dark'; bLight.textContent = 'Terlalu Terang'; }
            } else {
                if (bLight) { bLight.className = 'badge rounded-pill text-bg-success'; bLight.textContent = 'Cahaya Baik'; }
            }

            let sharpOk = true, sharpHint = '';
            if (lapVar < 55) {
                sharpOk = false;
                sharpHint = 'Tahan kamera agar tidak blur';
                if (bSharp) { bSharp.className = 'badge rounded-pill text-bg-danger'; bSharp.textContent = 'Agak Blur'; }
            } else if (lapVar < 130) {
                if (bSharp) { bSharp.className = 'badge rounded-pill text-bg-info text-dark'; bSharp.textContent = 'Cukup Tajam'; }
            } else {
                if (bSharp) { bSharp.className = 'badge rounded-pill text-bg-success'; bSharp.textContent = 'Fokus Tajam'; }
            }

            const allGood = lightOk && sharpOk;
            if (frameBox) frameBox.classList.toggle('frame-good', allGood);
            if (guideLbl) {
                if (allGood) guideLbl.textContent = '✓ Cahaya & Fokus Baik — Siap Jepret';
                else if (!lightOk) guideLbl.textContent = lightHint;
                else guideLbl.textContent = sharpHint;
            }
        }

        function lkApplyEnhance(srcCanvas, opts) {
            const w = srcCanvas.width;
            const h = srcCanvas.height;
            const out = document.createElement('canvas');
            out.width = w;
            out.height = h;
            const ctx = out.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(srcCanvas, 0, 0, w, h);

            if (!opts.enhance && opts.brightness === 0) return out;

            const imgData = ctx.getImageData(0, 0, w, h);
            const data = imgData.data;

            let sumR = 0, sumG = 0, sumB = 0, sumL = 0, cnt = 0;
            for (let i = 0; i < data.length; i += 16) {
                const r = data[i], g = data[i + 1], b = data[i + 2];
                sumR += r; sumG += g; sumB += b;
                sumL += 0.299 * r + 0.587 * g + 0.114 * b;
                cnt++;
            }
            const avgR = sumR / Math.max(1, cnt);
            const avgG = sumG / Math.max(1, cnt);
            const avgB = sumB / Math.max(1, cnt);
            const avgL = sumL / Math.max(1, cnt);
            const grayAvg = (avgR + avgG + avgB) / 3;

            let gainR = 1, gainG = 1, gainB = 1, gamma = 1.0, contrast = 1.0;
            if (opts.enhance) {
                gainR = Math.max(0.86, Math.min(1.16, 1 + 0.35 * ((grayAvg / Math.max(20, avgR)) - 1)));
                gainG = Math.max(0.90, Math.min(1.12, 1 + 0.35 * ((grayAvg / Math.max(20, avgG)) - 1)));
                gainB = Math.max(0.86, Math.min(1.18, 1 + 0.35 * ((grayAvg / Math.max(20, avgB)) - 1)));
                if (avgL < 125) gamma = Math.max(0.70, avgL / 135);
                else if (avgL > 180) gamma = Math.min(1.22, avgL / 160);
                contrast = 1.08;
            }
            const brightShift = Number(opts.brightness || 0) * 1.4;

            const lutR = new Uint8ClampedArray(256);
            const lutG = new Uint8ClampedArray(256);
            const lutB = new Uint8ClampedArray(256);
            for (let i = 0; i < 256; i++) {
                const mapV = (v) => {
                    let x = lkClamp(v) / 255;
                    x = Math.pow(x, gamma);
                    x = ((x - 0.5) * contrast + 0.5) * 255 + brightShift;
                    return lkClamp(x);
                };
                lutR[i] = mapV(i * gainR);
                lutG[i] = mapV(i * gainG);
                lutB[i] = mapV(i * gainB);
            }
            for (let i = 0; i < data.length; i += 4) {
                data[i]     = lutR[data[i]];
                data[i + 1] = lutG[data[i + 1]];
                data[i + 2] = lutB[data[i + 2]];
            }

            const sharpAmt = opts.enhance ? (Number(opts.sharpness || 0) / 100) * 0.72 : 0;
            if (sharpAmt > 0.02) {
                const copy = new Uint8ClampedArray(data);
                for (let y = 1; y < h - 1; y++) {
                    const row = y * w;
                    for (let x = 1; x < w - 1; x++) {
                        const idx = (row + x) * 4;
                        for (let c = 0; c < 3; c++) {
                            const center = copy[idx + c];
                            const blur = (
                                copy[idx - 4 + c] + copy[idx + 4 + c] +
                                copy[idx - w * 4 + c] + copy[idx + w * 4 + c] +
                                center * 4
                            ) * 0.125;
                            const diff = center - blur;
                            if (Math.abs(diff) > 4) {
                                data[idx + c] = lkClamp(center + diff * sharpAmt);
                            }
                        }
                    }
                }
            }

            ctx.putImageData(imgData, 0, 0);
            return out;
        }

        function lkRenderEnhancedPreview() {
            if (!lkRawCanvas) return;
            const enh = !!document.getElementById('lkEnhanceChk')?.checked;
            const br  = parseInt(document.getElementById('lkBrightRange')?.value || '0', 10) || 0;
            const sh  = parseInt(document.getElementById('lkSharpRange')?.value || '45', 10) || 0;
            const out = lkApplyEnhance(lkRawCanvas, { enhance: enh, brightness: br, sharpness: sh });
            const dataUrl = out.toDataURL('image/jpeg', 0.76);
            lkShowCompressedPreview(dataUrl, enh ? 'Auto-Enhanced' : 'Asli');
        }

        function lkResetEnhance() {
            const chk = document.getElementById('lkEnhanceChk');
            const br  = document.getElementById('lkBrightRange');
            const sh  = document.getElementById('lkSharpRange');
            if (chk) chk.checked = true;
            if (br) br.value = '0';
            if (sh) sh.value = '45';
            lkRenderEnhancedPreview();
        }

        async function lkOpenCamera() {
            const liveWrap = document.getElementById('lkCamLiveWrap');
            const video = document.getElementById('lkCamVideo');
            const mobilePrompt = document.getElementById('lkMobilePromptBox');
            const previewWrap = document.getElementById('lkPreviewWrap');

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                const nativeInp = document.getElementById('lkFotoNativeMobile');
                if (nativeInp) nativeInp.click();
                return;
            }

            lkStopCam(true);
            try {
                lkStream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: lkFacing }, width: { ideal: 1280 }, height: { ideal: 960 } },
                    audio: false
                });
                if (video) video.srcObject = lkStream;
                if (mobilePrompt) mobilePrompt.classList.add('d-none');
                if (previewWrap) previewWrap.classList.add('d-none');
                if (liveWrap) liveWrap.classList.remove('d-none');
                lkAnalyzeTimer = setInterval(lkAnalyzeLiveFrame, 380);
            } catch (err) {
                const nativeInp = document.getElementById('lkFotoNativeMobile');
                if (nativeInp && window.matchMedia('(max-width: 767.98px)').matches) {
                    nativeInp.click();
                } else {
                    alert('Tidak dapat membuka kamera: ' + (err.message || err));
                }
            }
        }

        function lkStopCam(keepHidden) {
            if (lkAnalyzeTimer) {
                clearInterval(lkAnalyzeTimer);
                lkAnalyzeTimer = null;
            }
            if (lkStream) {
                lkStream.getTracks().forEach(t => t.stop());
                lkStream = null;
            }
            const video = document.getElementById('lkCamVideo');
            if (video) video.srcObject = null;
            const liveWrap = document.getElementById('lkCamLiveWrap');
            if (liveWrap) liveWrap.classList.add('d-none');

            if (!keepHidden) {
                const hasPhoto = !!(document.getElementById('lkFotoBase64')?.value);
                const mobilePrompt = document.getElementById('lkMobilePromptBox');
                const previewWrap = document.getElementById('lkPreviewWrap');
                if (hasPhoto) {
                    if (previewWrap) previewWrap.classList.remove('d-none');
                } else if (mobilePrompt) {
                    mobilePrompt.classList.remove('d-none');
                }
            }
        }

        async function lkSwitchCamera() {
            lkFacing = (lkFacing === 'environment') ? 'user' : 'environment';
            await lkOpenCamera();
        }

        function lkShowCompressedPreview(dataUrl, modeTag) {
            const b64Input = document.getElementById('lkFotoBase64');
            const previewWrap = document.getElementById('lkPreviewWrap');
            const previewImg = document.getElementById('lkPreviewImg');
            const mobilePrompt = document.getElementById('lkMobilePromptBox');
            const sizeBadge = document.getElementById('lkFotoSizeBadge');

            if (b64Input) b64Input.value = dataUrl;
            if (previewImg) previewImg.src = dataUrl;
            if (previewWrap) previewWrap.classList.remove('d-none');
            if (mobilePrompt) mobilePrompt.classList.add('d-none');

            if (sizeBadge) {
                const estKb = Math.max(1, Math.round(((dataUrl.length - 'data:image/jpeg;base64,'.length) * 3 / 4) / 1024));
                sizeBadge.textContent = (modeTag ? modeTag + ' • ' : '') + '~' + estKb + ' KB';
                sizeBadge.classList.remove('d-none');
            }
        }

        function lkSnapPhoto() {
            const video = document.getElementById('lkCamVideo');
            if (!lkStream || !video || !video.videoWidth) return;

            const vw = video.videoWidth;
            const vh = video.videoHeight;
            const maxDim = 1280;
            const scale = Math.min(1, maxDim / Math.max(vw, vh));
            const rawC = document.createElement('canvas');
            rawC.width = Math.max(1, Math.round(vw * scale));
            rawC.height = Math.max(1, Math.round(vh * scale));

            const ctx = rawC.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, rawC.width, rawC.height);
            ctx.drawImage(video, 0, 0, rawC.width, rawC.height);

            lkRawCanvas = rawC;
            const fDesk = document.getElementById('lkFotoFileDesktop');
            if (fDesk) fDesk.value = '';

            lkStopCam(true);
            lkResetEnhance();
        }

        function lkOnFileSelected(input) {
            const file = input && input.files && input.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function (ev) {
                const img = new Image();
                img.onload = function () {
                    const maxDim = 1280;
                    const scale = Math.min(1, maxDim / Math.max(img.width, img.height));
                    const rawC = document.createElement('canvas');
                    rawC.width = Math.max(1, Math.round(img.width * scale));
                    rawC.height = Math.max(1, Math.round(img.height * scale));
                    const ctx = rawC.getContext('2d');
                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(0, 0, rawC.width, rawC.height);
                    ctx.drawImage(img, 0, 0, rawC.width, rawC.height);
                    lkRawCanvas = rawC;
                    lkResetEnhance();
                };
                img.src = ev.target.result;
            };
            reader.readAsDataURL(file);
        }

        function lkClearPhoto() {
            lkRawCanvas = null;
            const b64Input = document.getElementById('lkFotoBase64');
            const fDesk = document.getElementById('lkFotoFileDesktop');
            const fMob = document.getElementById('lkFotoNativeMobile');
            const previewWrap = document.getElementById('lkPreviewWrap');
            const mobilePrompt = document.getElementById('lkMobilePromptBox');
            const sizeBadge = document.getElementById('lkFotoSizeBadge');
            if (b64Input) b64Input.value = '';
            if (fDesk) fDesk.value = '';
            if (fMob) fMob.value = '';
            if (previewWrap) previewWrap.classList.add('d-none');
            if (mobilePrompt) mobilePrompt.classList.remove('d-none');
            if (sizeBadge) sizeBadge.classList.add('d-none');
        }

        const lkModalEl = document.getElementById('modalLaporRusak');
        if (lkModalEl) {
            lkModalEl.addEventListener('hidden.bs.modal', function () {
                lkStopCam(true);
            });
        }
    </script>
</body>
</html>

<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';
include '../../includes/pkl_monitoring_db.php';

if (!isset($_SESSION['login_siswa'])) {
    header("Location: ../../login_siswa.php");
    exit;
}

pkl_monitoring_ensure_tables($conn);

$id_siswa = (int)($_SESSION['siswa_id'] ?? $_SESSION['id_siswa'] ?? 0);
$nama_siswa = $_SESSION['nama_siswa'] ?? 'Siswa';

if (empty($_SESSION['csrf_pkl_laporan'])) {
    $_SESSION['csrf_pkl_laporan'] = bin2hex(random_bytes(16));
}
$csrf_token = $_SESSION['csrf_pkl_laporan'];

// Ambil info siswa & kelas
$nama_kelas = '';
$nis_siswa = '';
$stmt_s = $conn->prepare("
    SELECT s.nama_siswa, s.nis, k.nama_kelas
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
        $nama_kelas = $rs['nama_kelas'] ?? '';
    }
    $stmt_s->close();
}

// Ambil data PKL siswa
$pkl_data = null;
$has_pkl = false;
$id_pkl = 0;
$stmt_pkl = $conn->prepare("
    SELECT dp.*, p.nama_perusahaan, g.nama_guru AS nama_pembimbing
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
$is_pkl_eligible = $is_kelas_xii || $has_pkl;
$active_template = pkl_get_active_template($conn);

$flash_msg = $_SESSION['pkl_laporan_msg'] ?? '';
$flash_type = $_SESSION['pkl_laporan_type'] ?? 'success';
$flash_show_compress_help = !empty($_SESSION['pkl_laporan_too_large']);
unset($_SESSION['pkl_laporan_msg'], $_SESSION['pkl_laporan_type'], $_SESSION['pkl_laporan_too_large']);

// Handle POST: Upload Laporan PKL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf_token, $postedCsrf)) {
        $_SESSION['pkl_laporan_msg'] = 'Token keamanan tidak valid. Silakan ulangi.';
        $_SESSION['pkl_laporan_type'] = 'danger';
        header('Location: pkl_laporan.php');
        exit;
    }

    if ($_POST['action'] === 'upload_laporan') {
        $judul = trim((string)($_POST['judul_laporan'] ?? ''));
        $keterangan = trim((string)($_POST['keterangan'] ?? ''));
        if ($judul === '') {
            $_SESSION['pkl_laporan_msg'] = 'Judul laporan PKL wajib diisi.';
            $_SESSION['pkl_laporan_type'] = 'danger';
        } elseif (empty($_FILES['file_laporan']) || empty($_FILES['file_laporan']['tmp_name'])) {
            $_SESSION['pkl_laporan_msg'] = 'Silakan pilih file laporan (PDF / DOC / DOCX).';
            $_SESSION['pkl_laporan_type'] = 'danger';
        } else {
            if (mb_strlen($judul, 'UTF-8') > 200) {
                $judul = mb_substr($judul, 0, 200, 'UTF-8');
            }
            $saved = pkl_save_laporan_file($_FILES['file_laporan'], $id_siswa);
            if (empty($saved['ok'])) {
                $_SESSION['pkl_laporan_msg'] = $saved['message'] ?? 'Gagal mengunggah file laporan.';
                $_SESSION['pkl_laporan_type'] = 'danger';
                if (($saved['code'] ?? '') === 'too_large') {
                    $_SESSION['pkl_laporan_too_large'] = true;
                }
            } else {
                $stIns = $conn->prepare("
                    INSERT INTO pkl_laporan (id_pkl, id_siswa, judul_laporan, keterangan, file_path, file_name, file_size, file_ext, status_validasi)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'menunggu')
                ");
                if ($stIns) {
                    $stIns->bind_param(
                        'iissssis',
                        $id_pkl,
                        $id_siswa,
                        $judul,
                        $keterangan,
                        $saved['rel_path'],
                        $saved['file_name'],
                        $saved['file_size'],
                        $saved['file_ext']
                    );
                    if ($stIns->execute()) {
                        $_SESSION['pkl_laporan_msg'] = 'Laporan PKL berhasil diunggah dan otomatis terkirim ke Guru Pembimbing.';
                        $_SESSION['pkl_laporan_type'] = 'success';
                    } else {
                        $_SESSION['pkl_laporan_msg'] = 'Gagal menyimpan data laporan: ' . $stIns->error;
                        $_SESSION['pkl_laporan_type'] = 'danger';
                    }
                    $stIns->close();
                } else {
                    $_SESSION['pkl_laporan_msg'] = 'Gagal menyiapkan penyimpanan laporan.';
                    $_SESSION['pkl_laporan_type'] = 'danger';
                }
            }
        }
        header('Location: pkl_laporan.php');
        exit;
    }

    if ($_POST['action'] === 'hapus_laporan') {
        $id_lap = (int)($_POST['id_laporan'] ?? 0);
        if ($id_lap > 0) {
            $stCek = $conn->prepare("SELECT file_path, status_validasi FROM pkl_laporan WHERE id_laporan = ? AND id_siswa = ? LIMIT 1");
            if ($stCek) {
                $stCek->bind_param('ii', $id_lap, $id_siswa);
                $stCek->execute();
                $rowDel = $stCek->get_result()->fetch_assoc();
                $stCek->close();

                if (!$rowDel) {
                    $_SESSION['pkl_laporan_msg'] = 'Data laporan tidak ditemukan.';
                    $_SESSION['pkl_laporan_type'] = 'danger';
                } elseif ($rowDel['status_validasi'] === 'disetujui') {
                    $_SESSION['pkl_laporan_msg'] = 'Laporan yang sudah disetujui Guru Pembimbing tidak dapat dihapus.';
                    $_SESSION['pkl_laporan_type'] = 'warning';
                } else {
                    $stDel = $conn->prepare("DELETE FROM pkl_laporan WHERE id_laporan = ? AND id_siswa = ?");
                    if ($stDel) {
                        $stDel->bind_param('ii', $id_lap, $id_siswa);
                        if ($stDel->execute()) {
                            $absDel = dirname(__DIR__, 2) . '/' . ltrim((string)$rowDel['file_path'], '/');
                            if (is_file($absDel)) {
                                @unlink($absDel);
                            }
                            $_SESSION['pkl_laporan_msg'] = 'Laporan PKL berhasil dihapus.';
                            $_SESSION['pkl_laporan_type'] = 'success';
                        }
                        $stDel->close();
                    }
                }
            }
        }
        header('Location: pkl_laporan.php');
        exit;
    }
}

// Ambil daftar laporan siswa ini
$laporan_list = [];
$stList = $conn->prepare("
    SELECT *
    FROM pkl_laporan
    WHERE id_siswa = ?
    ORDER BY created_at DESC, id_laporan DESC
");
if ($stList) {
    $stList->bind_param('i', $id_siswa);
    if ($stList->execute()) {
        $resL = $stList->get_result();
        while ($rl = $resL->fetch_assoc()) {
            $laporan_list[] = $rl;
        }
    }
    $stList->close();
}

function pkl_fmt_bytes(int $bytes): string
{
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024) return number_format($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Laporan PKL - <?= htmlspecialchars($nama_siswa) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background: #f4f7f6;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            color: #1e293b;
        }
        .pkl-top-hero {
            background: linear-gradient(135deg, #064e3b 0%, #0b6e63 55%, #0f766e 100%);
            color: #fff;
            border-radius: 18px;
            padding: 22px 24px;
            box-shadow: 0 10px 26px rgba(6, 78, 59, 0.16);
        }
        .pkl-card {
            background: #fff;
            border: 1px solid #e2ece9;
            border-radius: 16px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        }
        .file-drop-box {
            border: 2px dashed #99d5c9;
            background: #f8fdfc;
            border-radius: 12px;
            padding: 18px;
            text-align: center;
            transition: border-color 0.2s, background 0.2s;
        }
        .file-drop-box:hover {
            border-color: #0b6e63;
            background: #f0faf7;
        }
    </style>
</head>
<body>
<div class="container py-3 py-md-4" style="max-width: 960px;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <a href="dashboard.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke Dashboard
            </a>
            <a href="pkl_monitoring.php" class="btn btn-outline-success btn-sm rounded-pill px-3">
                <i class="bi bi-camera-fill me-1"></i>Absensi &amp; Jurnal PKL
            </a>
        </div>
        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-2">
            <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($nama_siswa) ?><?= $nama_kelas !== '' ? ' • ' . htmlspecialchars($nama_kelas) : '' ?>
        </span>
    </div>

    <div class="pkl-top-hero mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="small text-uppercase fw-semibold opacity-75 mb-1">
                    <i class="bi bi-briefcase-fill me-1"></i>Menu PKL Siswa
                </div>
                <h3 class="fw-bold mb-1">Upload Laporan PKL</h3>
                <p class="mb-0 small opacity-75">
                    Unggah berkas laporan PKL (PDF/DOC/DOCX). Laporan yang diunggah otomatis tampil di akun Guru Pembimbing PKL Anda untuk direview.
                </p>
            </div>
            <?php if ($has_pkl): ?>
            <div class="bg-white bg-opacity-10 rounded-3 px-3 py-2 small">
                <div><i class="bi bi-building me-1 text-warning"></i><strong><?= htmlspecialchars($pkl_data['nama_perusahaan'] ?: '-') ?></strong></div>
                <div><i class="bi bi-person-workspace me-1 text-warning"></i>Pembimbing: <?= htmlspecialchars($pkl_data['nama_pembimbing'] ?: 'Belum ditentukan') ?></div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($flash_msg !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($flash_type) ?> alert-dismissible fade show rounded-3 mb-3" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i><?= htmlspecialchars($flash_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (!$is_pkl_eligible): ?>
        <div class="alert alert-warning rounded-4">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            Menu Upload Laporan PKL diperuntukkan bagi siswa peserta PKL / Kelas XII.
        </div>
    <?php else: ?>
        <?php if ($active_template):
            $tplBagian = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string)($active_template['bagian_wajib'] ?? '')))));
        ?>
        <div class="pkl-card p-3 p-md-4 mb-4" style="border-left: 4px solid #0b6e63; background: #f8fdfc;">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="small fw-bold text-success text-uppercase mb-1">
                        <i class="bi bi-file-earmark-richtext-fill me-1"></i>Template Resmi Sekolah (Wajib Digunakan)
                    </div>
                    <div class="fw-bold text-dark fs-6"><?= htmlspecialchars($active_template['nama_template']) ?></div>
                    <div class="small text-muted">
                        <?= htmlspecialchars($active_template['file_name']) ?> (<?= pkl_fmt_bytes((int)$active_template['file_size']) ?>)
                    </div>
                    <?php if (!empty($active_template['keterangan'])): ?>
                        <div class="small text-dark mt-1"><?= nl2br(htmlspecialchars($active_template['keterangan'])) ?></div>
                    <?php endif; ?>
                </div>
                <a href="../../<?= htmlspecialchars(ltrim((string)$active_template['file_path'], '/')) ?>" target="_blank" class="btn btn-success btn-sm rounded-pill px-4 fw-semibold">
                    <i class="bi bi-download me-1"></i>Unduh Template Laporan PKL
                </a>
            </div>
            <?php if (!empty($tplBagian)): ?>
                <div class="mt-2 pt-2 border-top d-flex flex-wrap align-items-center gap-1">
                    <span class="small text-muted fw-semibold me-1">Struktur Wajib:</span>
                    <?php foreach ($tplBagian as $tb): ?>
                        <span class="badge bg-white text-dark border rounded-pill fw-normal" style="font-size:0.72rem;"><?= htmlspecialchars($tb) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="pkl-card p-3 p-md-4 mb-4">
            <h5 class="fw-bold mb-3 text-dark">
                <i class="bi bi-cloud-arrow-up-fill text-success me-2"></i>Form Upload Laporan PKL
            </h5>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="action" value="upload_laporan">

                <div class="mb-3">
                    <label for="judul_laporan" class="form-label fw-semibold small">Judul Laporan PKL <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="judul_laporan" name="judul_laporan" maxlength="200" required
                           placeholder="Contoh: Laporan Akhir PKL di PT Contoh Nusantara - Bidang Teknik Industri">
                </div>

                <div class="mb-3">
                    <label for="file_laporan" class="form-label fw-semibold small">File Laporan (PDF / DOC / DOCX, maks. 5 MB) <span class="text-danger">*</span></label>
                    <div class="file-drop-box">
                        <i class="bi bi-file-earmark-pdf-fill text-danger fs-2 d-block mb-1"></i>
                        <input type="file" class="form-control" id="file_laporan" name="file_laporan" accept=".pdf,.doc,.docx" required>
                        <div class="small text-muted mt-2">
                            Batas ukuran maksimal <strong>5 MB</strong>. Disarankan format <strong>DOCX</strong> atau <strong>PDF hasil Save As Word</strong> (bukan scan foto).
                        </div>
                        <div id="clientSizeError" class="alert alert-danger py-2 px-3 small mt-2 mb-0 d-none text-start"></div>
                    </div>

                    <div class="mt-2">
                        <button class="btn btn-link btn-sm text-decoration-none p-0 fw-semibold text-success" type="button" data-bs-toggle="collapse" data-bs-target="#panduanKompresBox" aria-expanded="<?= $flash_show_compress_help ? 'true' : 'false' ?>" aria-controls="panduanKompresBox">
                            <i class="bi bi-question-circle-fill me-1"></i>Gagal upload karena file lebih dari 5 MB? Lihat cara kompres gambar di sini
                        </button>
                        <div class="collapse <?= $flash_show_compress_help ? 'show' : '' ?> mt-2" id="panduanKompresBox">
                            <div class="border border-warning-subtle rounded-3 p-3 small" style="background:#fffbeb;">
                                <div class="fw-bold text-dark mb-2">
                                    <i class="bi bi-lightbulb-fill text-warning me-1"></i>Cara Memperkecil Ukuran File Laporan (Compress Pictures)
                                </div>
                                <div class="fw-semibold text-dark mb-1">A. Jika file berbentuk Microsoft Word (<code>.docx</code>):</div>
                                <ol class="mb-2 ps-3" style="line-height:1.55;">
                                    <li>Buka file laporan PKL kamu di <strong>Microsoft Word</strong>.</li>
                                    <li>Klik salah satu <strong>foto/gambar</strong> di dalam dokumen.</li>
                                    <li>Klik tab <strong>Picture Format</strong> (Format Gambar) di menu atas.</li>
                                    <li>Pilih tombol <strong>Compress Pictures</strong> (Kompres Gambar).</li>
                                    <li><strong>Hilangkan centang</strong> pada <em>"Apply only to this picture"</em> (agar semua gambar di seluruh halaman ikut terkompres sekaligus).</li>
                                    <li>Pastikan <em>"Delete cropped areas of pictures"</em> dicentang.</li>
                                    <li>Pada bagian Resolution, pilih <strong>Web (150 ppi)</strong> atau <strong>E-mail (96 ppi)</strong>, lalu klik <strong>OK</strong>.</li>
                                    <li>Tekan <strong>Ctrl + S</strong> (Simpan), lalu unggah ulang file tersebut.</li>
                                </ol>
                                <div class="fw-semibold text-dark mb-1">B. Jika file berbentuk PDF (<code>.pdf</code>):</div>
                                <ul class="mb-0 ps-3" style="line-height:1.55;">
                                    <li>Jika mengekspor dari Word: pilih <strong>File &rarr; Save As &rarr; PDF</strong>, lalu centang opsi <strong>Minimum size (publishing online)</strong> sebelum klik Save.</li>
                                    <li>Atau kompres gambar terlebih dahulu di Word (langkah A), baru simpan sebagai PDF.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="keterangan" class="form-label fw-semibold small">Catatan / Keterangan untuk Pembimbing (Opsional)</label>
                    <textarea class="form-control" id="keterangan" name="keterangan" rows="2" placeholder="Contoh: Draft Bab 1-3 / Revisi ke-1 sesuai masukan pembimbing..."></textarea>
                </div>

                <div class="d-flex justify-content-end">
                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-semibold">
                        <i class="bi bi-upload me-1"></i>Upload Laporan PKL
                    </button>
                </div>
            </form>
        </div>

        <div class="pkl-card p-3 p-md-4">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h5 class="fw-bold mb-0 text-dark">
                    <i class="bi bi-files text-primary me-2"></i>Riwayat Laporan PKL Kamu (<?= count($laporan_list) ?>)
                </h5>
            </div>

            <?php if (empty($laporan_list)): ?>
                <div class="text-center text-muted py-4 small">
                    <i class="bi bi-file-earmark-text fs-1 d-block mb-2 opacity-25"></i>
                    Belum ada laporan PKL yang diunggah.
                </div>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($laporan_list as $lap):
                        $st = (string)($lap['status_validasi'] ?? 'menunggu');
                        $stBadge = $st === 'disetujui'
                            ? ['Disetujui Pembimbing', 'bg-success-subtle text-success border-success-subtle']
                            : ($st === 'revisi'
                                ? ['Perlu Revisi', 'bg-warning-subtle text-warning-emphasis border-warning-subtle']
                                : ['Menunggu Review', 'bg-secondary-subtle text-secondary border-secondary-subtle']);
                    ?>
                    <div class="border rounded-3 p-3 bg-light bg-opacity-50">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($lap['judul_laporan']) ?></div>
                                <div class="small text-muted">
                                    <i class="bi bi-paperclip me-1"></i><?= htmlspecialchars($lap['file_name']) ?>
                                    (<?= pkl_fmt_bytes((int)$lap['file_size']) ?>)
                                    &bull; Diunggah <?= date('d M Y H:i', strtotime($lap['created_at'])) ?> WIB
                                </div>
                            </div>
                            <span class="badge border rounded-pill px-3 py-2 <?= $stBadge[1] ?>"><?= $stBadge[0] ?></span>
                        </div>

                        <?php if (!empty($lap['keterangan'])): ?>
                            <div class="small text-muted mb-2"><?= nl2br(htmlspecialchars($lap['keterangan'])) ?></div>
                        <?php endif; ?>

                        <?php if (!empty($lap['catatan_pembimbing'])): ?>
                            <div class="alert alert-info py-2 px-3 small mb-2">
                                <strong><i class="bi bi-chat-left-text-fill me-1"></i>Catatan Guru Pembimbing:</strong><br>
                                <?= nl2br(htmlspecialchars($lap['catatan_pembimbing'])) ?>
                            </div>
                        <?php endif; ?>

                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <a href="../../<?= htmlspecialchars(ltrim($lap['file_path'], '/')) ?>" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                <i class="bi bi-eye-fill me-1"></i>Lihat / Unduh
                            </a>
                            <?php if ($st !== 'disetujui'): ?>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Hapus file laporan ini?')">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                    <input type="hidden" name="action" value="hapus_laporan">
                                    <input type="hidden" name="id_laporan" value="<?= (int)$lap['id_laporan'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                        <i class="bi bi-trash me-1"></i>Hapus
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    const fileInput = document.getElementById('file_laporan');
    const errBox = document.getElementById('clientSizeError');
    const helpBox = document.getElementById('panduanKompresBox');
    const MAX_BYTES = 5 * 1024 * 1024; // 5 MB

    if (fileInput) {
        fileInput.addEventListener('change', function () {
            if (!errBox) return;
            const f = this.files && this.files[0];
            if (f && f.size > MAX_BYTES) {
                const mb = (f.size / (1024 * 1024)).toFixed(2);
                errBox.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1"></i>Ukuran file <strong>${mb} MB</strong> melebihi batas maksimal <strong>5 MB</strong>. Silakan kompres gambar terlebih dahulu mengikuti panduan di bawah ini.`;
                errBox.classList.remove('d-none');
                this.value = '';
                if (helpBox && typeof bootstrap !== 'undefined') {
                    bootstrap.Collapse.getOrCreateInstance(helpBox, { toggle: false }).show();
                }
            } else {
                errBox.classList.add('d-none');
                errBox.innerHTML = '';
            }
        });
    }
})();
</script>
</body>
</html>

<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true) || empty($_SESSION['id_guru'])) {
    header('Location: ../../login.php');
    exit;
}

lms_ensure_tables($conn);

$id_guru   = (int)$_SESSION['id_guru'];
$id_materi = (int)($_GET['id'] ?? 0);
$is_edit   = $id_materi > 0;
$error     = '';

$materi = [
    'id_mapel'       => 0,
    'judul'          => '',
    'deskripsi'      => '',
    'tipe_materi'    => 'pdf',
    'file_path'      => '',
    'file_nama_asli' => '',
    'file_ukuran'    => 0,
    'youtube_url'    => '',
    'youtube_id'     => '',
    'embed_url'             => '',
    'status'                => 'aktif',
    'wajib_tuntas'          => 1,
    'cegah_skip'            => 1,
    'minimal_menit_baca'    => 3,
    'minimal_persen_tonton' => 80,
];
$selected_kelas = [];
$video_questions = [];

if ($is_edit) {
    $stmt = $conn->prepare("SELECT * FROM lms_materi WHERE id_materi = ? AND id_guru = ? LIMIT 1");
    $stmt->bind_param('ii', $id_materi, $id_guru);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        header('Location: index.php');
        exit;
    }
    $materi = array_merge($materi, $row);

    $stmtK = $conn->prepare("SELECT id_kelas FROM lms_materi_kelas WHERE id_materi = ?");
    $stmtK->bind_param('i', $id_materi);
    $stmtK->execute();
    $resK = $stmtK->get_result();
    while ($rk = $resK->fetch_assoc()) {
        $selected_kelas[] = (int)$rk['id_kelas'];
    }
    $stmtK->close();

    $stmtVp = $conn->prepare("SELECT * FROM lms_video_pertanyaan WHERE id_materi = ? ORDER BY waktu_detik ASC, id_pertanyaan ASC");
    if ($stmtVp) {
        $stmtVp->bind_param('i', $id_materi);
        $stmtVp->execute();
        $resVp = $stmtVp->get_result();
        while ($rvp = $resVp->fetch_assoc()) {
            $video_questions[] = [
                'waktu'      => lms_format_seconds_mmss((int)$rvp['waktu_detik']),
                'pertanyaan' => (string)$rvp['pertanyaan'],
                'opsi_a'     => (string)$rvp['opsi_a'],
                'opsi_b'     => (string)$rvp['opsi_b'],
                'opsi_c'     => (string)($rvp['opsi_c'] ?? ''),
                'opsi_d'     => (string)($rvp['opsi_d'] ?? ''),
                'kunci'      => strtoupper((string)($rvp['jawaban_benar'] ?? 'A')),
                'pembahasan' => (string)($rvp['pembahasan'] ?? ''),
            ];
        }
        $stmtVp->close();
    }
}

$mapel_groups = lms_get_mapel_options($conn, $id_guru);
$kelas_groups = lms_get_kelas_options($conn, $id_guru);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_mapel    = (int)($_POST['id_mapel'] ?? 0);
    $judul       = trim((string)($_POST['judul'] ?? ''));
    $deskripsi   = trim((string)($_POST['deskripsi'] ?? ''));
    $tipe_materi = trim((string)($_POST['tipe_materi'] ?? 'pdf'));
    $youtube_url = trim((string)($_POST['youtube_url'] ?? ''));
    $embed_url   = trim((string)($_POST['embed_url'] ?? ''));
    $status      = ($_POST['status'] ?? 'aktif') === 'draft' ? 'draft' : 'aktif';
    $wajib_tuntas          = isset($_POST['wajib_tuntas']) ? 1 : 0;
    $cegah_skip            = isset($_POST['cegah_skip']) ? 1 : 0;
    $minimal_menit_baca    = max(0, min(120, (int)($_POST['minimal_menit_baca'] ?? 3)));
    $minimal_persen_tonton = max(10, min(100, (int)($_POST['minimal_persen_tonton'] ?? 80)));

    if (!in_array($tipe_materi, ['pdf', 'ppt', 'youtube'], true)) {
        $tipe_materi = 'pdf';
    }

    $kelas_ids_raw = $_POST['kelas_ids'] ?? [];
    if (!is_array($kelas_ids_raw)) $kelas_ids_raw = [];
    $selected_kelas = array_values(array_unique(array_filter(array_map('intval', $kelas_ids_raw), function ($v) {
        return $v > 0;
    })));

    $materi['id_mapel']    = $id_mapel;
    $materi['judul']       = $judul;
    $materi['deskripsi']   = $deskripsi;
    $materi['tipe_materi'] = $tipe_materi;
    $materi['youtube_url'] = $youtube_url;
    $materi['embed_url']   = $embed_url;
    $materi['status']      = $status;
    $materi['wajib_tuntas']          = $wajib_tuntas;
    $materi['cegah_skip']            = $cegah_skip;
    $materi['minimal_menit_baca']    = $minimal_menit_baca;
    $materi['minimal_persen_tonton'] = $minimal_persen_tonton;

    // Kumpulkan pertanyaan selingan video interaktif (jika tipe youtube)
    $video_questions = [];
    if ($tipe_materi === 'youtube' && isset($_POST['vp_pertanyaan']) && is_array($_POST['vp_pertanyaan'])) {
        $arrWaktu = $_POST['vp_waktu'] ?? [];
        $arrTanya = $_POST['vp_pertanyaan'] ?? [];
        $arrA     = $_POST['vp_a'] ?? [];
        $arrB     = $_POST['vp_b'] ?? [];
        $arrC     = $_POST['vp_c'] ?? [];
        $arrD     = $_POST['vp_d'] ?? [];
        $arrKunci = $_POST['vp_kunci'] ?? [];
        $arrBah   = $_POST['vp_pembahasan'] ?? [];

        foreach ($arrTanya as $idx => $tRaw) {
            $tStr = trim((string)$tRaw);
            $aStr = trim((string)($arrA[$idx] ?? ''));
            $bStr = trim((string)($arrB[$idx] ?? ''));
            if ($tStr === '' || ($aStr === '' && $bStr === '')) {
                continue;
            }
            $kStr = strtoupper(trim((string)($arrKunci[$idx] ?? 'A')));
            if (!in_array($kStr, ['A', 'B', 'C', 'D'], true)) $kStr = 'A';
            $wRaw = trim((string)($arrWaktu[$idx] ?? '00:30'));
            $wSec = lms_parse_time_to_seconds($wRaw);
            $video_questions[] = [
                'waktu_detik' => $wSec,
                'waktu'       => lms_format_seconds_mmss($wSec),
                'pertanyaan'  => $tStr,
                'opsi_a'      => $aStr,
                'opsi_b'      => $bStr,
                'opsi_c'      => trim((string)($arrC[$idx] ?? '')),
                'opsi_d'      => trim((string)($arrD[$idx] ?? '')),
                'kunci'       => $kStr,
                'pembahasan'  => trim((string)($arrBah[$idx] ?? '')),
            ];
        }
        usort($video_questions, function ($x, $y) {
            return ($x['waktu_detik'] ?? 0) <=> ($y['waktu_detik'] ?? 0);
        });
    }

    $file_path      = (string)($materi['file_path'] ?? '');
    $file_nama_asli = (string)($materi['file_nama_asli'] ?? '');
    $file_ukuran    = (int)($materi['file_ukuran'] ?? 0);
    $youtube_id     = '';
    $new_uploaded_abs = '';
    $old_file_to_delete = '';

    if ($judul === '') {
        $error = 'Judul materi wajib diisi.';
    } elseif ($id_mapel <= 0) {
        $error = 'Pilih mata pelajaran terlebih dahulu.';
    } elseif (empty($selected_kelas)) {
        $error = 'Pilih minimal satu kelas tujuan agar materi dapat dibagikan.';
    } elseif ($tipe_materi === 'youtube') {
        $youtube_id = lms_extract_youtube_id($youtube_url);
        if ($youtube_id === '') {
            $error = 'Tautan atau kode embed YouTube tidak valid. Contoh: https://www.youtube.com/watch?v=dQw4w9WgXcQ';
        }
    } else {
        // Validasi upload file PDF / PPT
        $hasUpload = isset($_FILES['file_materi']) && is_array($_FILES['file_materi']) && (int)($_FILES['file_materi']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($hasUpload) {
            $fErr  = (int)$_FILES['file_materi']['error'];
            $fTmp  = (string)$_FILES['file_materi']['tmp_name'];
            $fName = (string)$_FILES['file_materi']['name'];
            $fSize = (int)$_FILES['file_materi']['size'];
            $ext   = strtolower(pathinfo($fName, PATHINFO_EXTENSION));

            $allowedExts = ($tipe_materi === 'pdf') ? ['pdf'] : ['ppt', 'pptx'];
            if ($fErr !== UPLOAD_ERR_OK) {
                $error = 'Gagal mengunggah file (kode error: ' . $fErr . ').';
            } elseif (!in_array($ext, $allowedExts, true)) {
                $error = ($tipe_materi === 'pdf')
                    ? 'Format file harus .PDF untuk tipe materi PDF.'
                    : 'Format file harus .PPT atau .PPTX untuk tipe materi Presentasi (PPT).';
            } elseif ($fSize > 25 * 1024 * 1024) {
                $error = 'Ukuran file maksimal 25 MB.';
            } else {
                $uploadDir = dirname(__DIR__, 2) . '/uploads/lms';
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0755, true);
                }
                if (!is_dir($uploadDir)) {
                    $error = 'Direktori penyimpanan uploads/lms gagal dibuat.';
                } else {
                    $safeName = 'lms_' . $id_guru . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $destAbs  = $uploadDir . '/' . $safeName;
                    if (!move_uploaded_file($fTmp, $destAbs)) {
                        $error = 'Gagal menyimpan file ke server.';
                    } else {
                        if ($file_path !== '') {
                            $old_file_to_delete = dirname(__DIR__, 2) . '/' . ltrim(str_replace('\\', '/', $file_path), '/');
                        }
                        $new_uploaded_abs = $destAbs;
                        $file_path      = 'uploads/lms/' . $safeName;
                        $file_nama_asli = $fName;
                        $file_ukuran    = $fSize;
                    }
                }
            }
        } elseif (!$is_edit || $file_path === '') {
            // Untuk PPT, izinkan jika guru hanya memasukkan link embed Google Slides/Canva tanpa upload file
            if ($tipe_materi === 'ppt' && $embed_url !== '') {
                // OK: pakai link embed presentasi
            } else {
                $error = ($tipe_materi === 'pdf')
                    ? 'Silakan unggah file PDF materi.'
                    : 'Silakan unggah file PPT/PPTX atau masukkan tautan embed Google Slides/Presentasi.';
            }
        }
    }

    if ($error === '') {
        // Ekstrak src jika user menempelkan tag <iframe> di embed_url
        if ($embed_url !== '' && preg_match('/src=["\']([^"\']+)["\']/i', $embed_url, $mEmb)) {
            $embed_url = trim($mEmb[1]);
        }

        $conn->begin_transaction();
        try {
            if ($is_edit) {
                $stUpd = $conn->prepare("
                    UPDATE lms_materi
                    SET id_mapel = ?, judul = ?, deskripsi = ?, tipe_materi = ?,
                        file_path = ?, file_nama_asli = ?, file_ukuran = ?,
                        youtube_url = ?, youtube_id = ?, embed_url = ?, status = ?,
                        wajib_tuntas = ?, cegah_skip = ?, minimal_menit_baca = ?, minimal_persen_tonton = ?
                    WHERE id_materi = ? AND id_guru = ?
                ");
                $stUpd->bind_param(
                    'isssssissssiiiiii',
                    $id_mapel, $judul, $deskripsi, $tipe_materi,
                    $file_path, $file_nama_asli, $file_ukuran,
                    $youtube_url, $youtube_id, $embed_url, $status,
                    $wajib_tuntas, $cegah_skip, $minimal_menit_baca, $minimal_persen_tonton,
                    $id_materi, $id_guru
                );
                if (!$stUpd->execute()) {
                    throw new Exception($stUpd->error);
                }
                $stUpd->close();
                $saved_id = $id_materi;
            } else {
                $token = lms_generate_token();
                $stIns = $conn->prepare("
                    INSERT INTO lms_materi
                    (id_guru, id_mapel, judul, deskripsi, tipe_materi, file_path, file_nama_asli, file_ukuran, youtube_url, youtube_id, embed_url, status, wajib_tuntas, cegah_skip, minimal_menit_baca, minimal_persen_tonton, share_token)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stIns->bind_param(
                    'iisssssissssiiiis',
                    $id_guru, $id_mapel, $judul, $deskripsi, $tipe_materi,
                    $file_path, $file_nama_asli, $file_ukuran,
                    $youtube_url, $youtube_id, $embed_url, $status,
                    $wajib_tuntas, $cegah_skip, $minimal_menit_baca, $minimal_persen_tonton, $token
                );
                if (!$stIns->execute()) {
                    throw new Exception($stIns->error);
                }
                $saved_id = (int)$conn->insert_id;
                $stIns->close();
            }

            // Simpan target kelas (lms_materi_kelas)
            $stDelK = $conn->prepare("DELETE FROM lms_materi_kelas WHERE id_materi = ?");
            $stDelK->bind_param('i', $saved_id);
            $stDelK->execute();
            $stDelK->close();

            $stInsK = $conn->prepare("INSERT INTO lms_materi_kelas (id_materi, id_kelas) VALUES (?, ?)");
            foreach ($selected_kelas as $kid) {
                $stInsK->bind_param('ii', $saved_id, $kid);
                $stInsK->execute();
            }
            $stInsK->close();

            // Simpan pertanyaan selingan video interaktif
            $stDelVp = $conn->prepare("DELETE FROM lms_video_pertanyaan WHERE id_materi = ?");
            if ($stDelVp) {
                $stDelVp->bind_param('i', $saved_id);
                $stDelVp->execute();
                $stDelVp->close();
            }
            if ($tipe_materi === 'youtube' && !empty($video_questions)) {
                $stInsVp = $conn->prepare("
                    INSERT INTO lms_video_pertanyaan
                    (id_materi, waktu_detik, pertanyaan, opsi_a, opsi_b, opsi_c, opsi_d, jawaban_benar, pembahasan)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                if ($stInsVp) {
                    foreach ($video_questions as $vq) {
                        $wSec = (int)($vq['waktu_detik'] ?? lms_parse_time_to_seconds((string)$vq['waktu']));
                        $stInsVp->bind_param(
                            'iisssssss',
                            $saved_id,
                            $wSec,
                            $vq['pertanyaan'],
                            $vq['opsi_a'],
                            $vq['opsi_b'],
                            $vq['opsi_c'],
                            $vq['opsi_d'],
                            $vq['kunci'],
                            $vq['pembahasan']
                        );
                        $stInsVp->execute();
                    }
                    $stInsVp->close();
                }
            }

            $conn->commit();

            if ($old_file_to_delete !== '' && is_file($old_file_to_delete)) {
                @unlink($old_file_to_delete);
            }

            $msg = $is_edit ? 'Materi LMS berhasil diperbarui.' : 'Materi LMS berhasil dibuat dan siap dibagikan ke kelas terpilih.';
            header('Location: index.php?msg=' . urlencode($msg));
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            if ($new_uploaded_abs !== '' && is_file($new_uploaded_abs)) {
                @unlink($new_uploaded_abs);
            }
            $error = 'Gagal menyimpan materi: ' . $e->getMessage();
        }
    }
}

$extraHead = <<<'HTML'
<style>
    .lms-type-card {
        border: 2px solid #e2e8f0;
        border-radius: 14px;
        padding: 14px;
        cursor: pointer;
        transition: all .15s ease;
        background: #fff;
        height: 100%;
    }
    .lms-type-card:hover { border-color: #10b981; background: #f0fdf4; }
    .lms-type-card.active {
        border-color: #059669;
        background: #ecfdf5;
        box-shadow: 0 4px 12px rgba(5, 150, 105, .14);
    }
    .lms-kelas-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
        gap: 8px;
    }
    .lms-kelas-pill {
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        padding: 7px 10px;
        background: #fff;
        display: flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        font-size: 13px;
        transition: all .12s ease;
    }
    .lms-kelas-pill:has(input:checked) {
        border-color: #059669;
        background: #ecfdf5;
        color: #065f46;
        font-weight: 600;
    }
</style>
HTML;

lms_render_layout_start($conn, $is_edit ? 'Edit Materi LMS' : 'Tambah Materi LMS', $extraHead);
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-0">
            <i class="fas fa-laptop-house text-success me-2"></i>
            <?= $is_edit ? 'Edit Materi LMS' : 'Tambah Materi Pembelajaran Daring (LMS)' ?>
        </h4>
        <div class="small text-muted">Unggah PDF, PPT/PPTX, atau embed video YouTube dan bagikan ke kelas tujuan.</div>
    </div>
    <a href="index.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
        <i class="fas fa-arrow-left me-1"></i>Kembali ke Daftar LMS
    </a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data" class="row g-4">
    <!-- Kolom Kiri: Detail Materi & Konten -->
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold mb-0"><i class="fas fa-book-open text-success me-2"></i>1. Informasi &amp; Sumber Materi</h6>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="judul" class="form-label fw-semibold small">Judul Materi <span class="text-danger">*</span></label>
                    <input type="text" name="judul" id="judul" class="form-control" required maxlength="220"
                           value="<?= htmlspecialchars((string)$materi['judul'], ENT_QUOTES, 'UTF-8') ?>"
                           placeholder="Contoh: Bab 2 — Sistem Kontrol Pneumatik Dasar">
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-8">
                        <label for="id_mapel" class="form-label fw-semibold small">Mata Pelajaran <span class="text-danger">*</span></label>
                        <select name="id_mapel" id="id_mapel" class="form-select" required>
                            <option value="">-- Pilih Mata Pelajaran --</option>
                            <?php if (!empty($mapel_groups['diampu'])): ?>
                                <optgroup label="Mata Pelajaran yang Anda Ampu">
                                    <?php foreach ($mapel_groups['diampu'] as $mp): ?>
                                        <option value="<?= (int)$mp['id_mapel'] ?>" <?= (int)$materi['id_mapel'] === (int)$mp['id_mapel'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($mp['nama_mapel'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                            <?php if (!empty($mapel_groups['lainnya'])): ?>
                                <optgroup label="Mata Pelajaran Lainnya">
                                    <?php foreach ($mapel_groups['lainnya'] as $mp): ?>
                                        <option value="<?= (int)$mp['id_mapel'] ?>" <?= (int)$materi['id_mapel'] === (int)$mp['id_mapel'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($mp['nama_mapel'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="status" class="form-label fw-semibold small">Status</label>
                        <select name="status" id="status" class="form-select">
                            <option value="aktif" <?= ($materi['status'] ?? 'aktif') === 'aktif' ? 'selected' : '' ?>>Aktif (Dibagikan)</option>
                            <option value="draft" <?= ($materi['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft (Disembunyikan)</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="deskripsi" class="form-label fw-semibold small">Deskripsi / Instruksi Belajar</label>
                    <textarea name="deskripsi" id="deskripsi" class="form-control" rows="3" placeholder="Tuliskan ringkasan materi, tujuan pembelajaran, atau instruksi untuk siswa..."><?= htmlspecialchars((string)$materi['deskripsi'], ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>

                <label class="form-label fw-semibold small d-block mb-2">Pilih Jenis Materi <span class="text-danger">*</span></label>
                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <label class="lms-type-card d-block text-center" data-type="pdf">
                            <input type="radio" name="tipe_materi" value="pdf" class="d-none" <?= ($materi['tipe_materi'] === 'pdf') ? 'checked' : '' ?>>
                            <i class="fas fa-file-pdf fa-2x text-danger mb-1"></i>
                            <div class="fw-bold small">Dokumen PDF</div>
                            <div class="text-muted" style="font-size:11px;">Modul / Handout</div>
                        </label>
                    </div>
                    <div class="col-4">
                        <label class="lms-type-card d-block text-center" data-type="ppt">
                            <input type="radio" name="tipe_materi" value="ppt" class="d-none" <?= ($materi['tipe_materi'] === 'ppt') ? 'checked' : '' ?>>
                            <i class="fas fa-file-powerpoint fa-2x text-warning mb-1"></i>
                            <div class="fw-bold small">Presentasi PPT</div>
                            <div class="text-muted" style="font-size:11px;">.ppt / .pptx / Slides</div>
                        </label>
                    </div>
                    <div class="col-4">
                        <label class="lms-type-card d-block text-center" data-type="youtube">
                            <input type="radio" name="tipe_materi" value="youtube" class="d-none" <?= ($materi['tipe_materi'] === 'youtube') ? 'checked' : '' ?>>
                            <i class="fab fa-youtube fa-2x text-danger mb-1"></i>
                            <div class="fw-bold small">Video YouTube</div>
                            <div class="text-muted" style="font-size:11px;">Embed Link / Iframe</div>
                        </label>
                    </div>
                </div>

                <!-- Panel Upload PDF / PPT -->
                <div id="panelFileUpload" class="p-3 rounded-3 border bg-light mb-2">
                    <label for="file_materi" class="form-label fw-semibold small" id="labelFileUpload">Unggah File PDF (Maks. 25 MB)</label>
                    <input type="file" name="file_materi" id="file_materi" class="form-control form-control-sm" accept=".pdf">
                    <?php if ($is_edit && !empty($materi['file_path'])): ?>
                        <div class="small text-success mt-2">
                            <i class="fas fa-check-circle me-1"></i>File tersimpan:
                            <strong><?= htmlspecialchars((string)$materi['file_nama_asli'], ENT_QUOTES, 'UTF-8') ?></strong>
                            (<?= lms_format_bytes((int)$materi['file_ukuran']) ?>). Biarkan kosong jika tidak ingin mengganti file.
                        </div>
                    <?php endif; ?>

                    <div id="panelPptEmbed" class="mt-3 d-none">
                        <label for="embed_url" class="form-label fw-semibold small">Tautan Embed Presentasi (Opsional — Google Slides / Canva)</label>
                        <input type="text" name="embed_url" id="embed_url" class="form-control form-control-sm"
                               value="<?= htmlspecialchars((string)$materi['embed_url'], ENT_QUOTES, 'UTF-8') ?>"
                               placeholder="https://docs.google.com/presentation/d/.../embed atau kode iframe">
                        <div class="form-text" style="font-size:11.5px;">Opsional: jika diisi, slide dapat langsung diputar di halaman siswa selain tombol download PPT.</div>
                    </div>
                </div>

                <!-- Panel YouTube Embed -->
                <div id="panelYoutube" class="p-3 rounded-3 border bg-light d-none">
                    <label for="youtube_url" class="form-label fw-semibold small">URL Video YouTube / Kode Embed Iframe <span class="text-danger">*</span></label>
                    <input type="text" name="youtube_url" id="youtube_url" class="form-control form-control-sm"
                           value="<?= htmlspecialchars((string)$materi['youtube_url'], ENT_QUOTES, 'UTF-8') ?>"
                           placeholder="https://www.youtube.com/watch?v=... atau https://youtu.be/...">
                    <div class="form-text" style="font-size:11.5px;">Mendukung link YouTube biasa, youtu.be, Shorts, atau tag <code>&lt;iframe&gt;</code> embed.</div>
                    <div id="ytPreviewWrap" class="ratio ratio-16x9 mt-3 rounded-3 overflow-hidden border d-none">
                        <iframe id="ytPreviewFrame" src="" title="Preview Video YouTube" allowfullscreen loading="lazy"></iframe>
                    </div>

                    <!-- Builder Pertanyaan Selingan Video Interaktif -->
                    <div class="mt-4 pt-3 border-top">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                            <div>
                                <div class="fw-bold small text-success">
                                    <i class="fas fa-question-circle me-1"></i>Pertanyaan Selingan Interaktif (Opsional)
                                </div>
                                <div class="text-muted" style="font-size:11.5px;">
                                    Video otomatis berhenti (pause) pada menit:detik yang ditentukan dan memunculkan pertanyaan untuk siswa.
                                </div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3" id="btnAddVideoQ">
                                <i class="fas fa-plus me-1"></i>Tambah Pertanyaan
                            </button>
                        </div>

                        <div id="videoQuestionsContainer" class="d-grid gap-3">
                            <?php foreach ($video_questions as $idxQ => $vq): ?>
                            <div class="card border shadow-sm vp-item-card">
                                <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                                    <span class="fw-bold small text-dark vp-item-title">Pertanyaan #<?= $idxQ + 1 ?></span>
                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 btn-remove-vp" title="Hapus pertanyaan">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                                <div class="card-body p-3">
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold mb-1">Waktu Muncul (MM:SS)</label>
                                            <input type="text" name="vp_waktu[]" class="form-control form-control-sm" value="<?= htmlspecialchars($vq['waktu'], ENT_QUOTES, 'UTF-8') ?>" placeholder="01:15">
                                        </div>
                                        <div class="col-md-8">
                                            <label class="form-label small fw-semibold mb-1">Kunci Jawaban</label>
                                            <select name="vp_kunci[]" class="form-select form-select-sm">
                                                <?php foreach (['A', 'B', 'C', 'D'] as $optK): ?>
                                                    <option value="<?= $optK ?>" <?= $vq['kunci'] === $optK ? 'selected' : '' ?>>Pilihan <?= $optK ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-semibold mb-1">Pertanyaan</label>
                                        <textarea name="vp_pertanyaan[]" class="form-control form-control-sm" rows="2" placeholder="Tuliskan pertanyaan selingan..."><?= htmlspecialchars($vq['pertanyaan'], ENT_QUOTES, 'UTF-8') ?></textarea>
                                    </div>
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-6"><input type="text" name="vp_a[]" class="form-control form-control-sm" value="<?= htmlspecialchars($vq['opsi_a'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Pilihan A (wajib)"></div>
                                        <div class="col-md-6"><input type="text" name="vp_b[]" class="form-control form-control-sm" value="<?= htmlspecialchars($vq['opsi_b'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Pilihan B (wajib)"></div>
                                        <div class="col-md-6"><input type="text" name="vp_c[]" class="form-control form-control-sm" value="<?= htmlspecialchars($vq['opsi_c'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Pilihan C (opsional)"></div>
                                        <div class="col-md-6"><input type="text" name="vp_d[]" class="form-control form-control-sm" value="<?= htmlspecialchars($vq['opsi_d'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Pilihan D (opsional)"></div>
                                    </div>
                                    <div>
                                        <input type="text" name="vp_pembahasan[]" class="form-control form-control-sm" value="<?= htmlspecialchars($vq['pembahasan'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Pembahasan singkat setelah siswa menjawab (opsional)">
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Kolom Kanan: Target Kelas (mirip guru/evaluasi/form.php) -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h6 class="fw-bold mb-0"><i class="fas fa-users text-success me-2"></i>2. Bagikan ke Kelas Tertentu <span class="text-danger">*</span></h6>
                <div class="d-flex gap-1">
                    <?php if (!empty($kelas_groups['diampu'])): ?>
                        <button type="button" class="btn btn-outline-success btn-sm py-0 px-2" style="font-size:11.5px;" onclick="pilihSemuaKelasDiampu()">
                            Pilih Semua Diampu
                        </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:11.5px;" onclick="resetPilihanKelas()">
                        Reset
                    </button>
                </div>
            </div>
            <div class="card-body">
                <?php if (!empty($kelas_groups['diampu'])): ?>
                    <div class="small fw-bold text-success mb-2">
                        <i class="fas fa-chalkboard-teacher me-1"></i>Kelas yang Anda Ampu (<?= count($kelas_groups['diampu']) ?>)
                    </div>
                    <div class="lms-kelas-grid mb-3" id="kelasDiampuWrap">
                        <?php foreach ($kelas_groups['diampu'] as $k): $idk = (int)$k['id_kelas']; ?>
                            <label class="lms-kelas-pill">
                                <input type="checkbox" name="kelas_ids[]" value="<?= $idk ?>" class="form-check-input m-0 cb-kelas-diampu" <?= in_array($idk, $selected_kelas, true) ? 'checked' : '' ?>>
                                <span><?= htmlspecialchars($k['nama_kelas'], ENT_QUOTES, 'UTF-8') ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($kelas_groups['lainnya'])): ?>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-bold text-secondary">Kelas Lainnya (<?= count($kelas_groups['lainnya']) ?>)</span>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-bs-toggle="collapse" data-bs-target="#collapseKelasLainnya">
                            Tampilkan / Sembunyikan
                        </button>
                    </div>
                    <div class="collapse <?= empty($kelas_groups['diampu']) ? 'show' : '' ?>" id="collapseKelasLainnya">
                        <div class="lms-kelas-grid" style="max-height:240px; overflow-y:auto;">
                            <?php foreach ($kelas_groups['lainnya'] as $k): $idk = (int)$k['id_kelas']; ?>
                                <label class="lms-kelas-pill">
                                    <input type="checkbox" name="kelas_ids[]" value="<?= $idk ?>" class="form-check-input m-0" <?= in_array($idk, $selected_kelas, true) ? 'checked' : '' ?>>
                                    <span><?= htmlspecialchars($k['nama_kelas'], ENT_QUOTES, 'UTF-8') ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Aturan Wajib Baca / Tonton & Anti-Skip -->
                <div class="border-top mt-4 pt-3">
                    <div class="small fw-bold text-success mb-2">
                        <i class="fas fa-shield-alt me-1"></i>3. Aturan Wajib Baca / Tonton
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" id="wajib_tuntas" name="wajib_tuntas" value="1" <?= !empty($materi['wajib_tuntas']) ? 'checked' : '' ?>>
                        <label class="form-check-label small fw-semibold" for="wajib_tuntas">Wajib Tuntas (Pantau progres &amp; status tuntas siswa)</label>
                    </div>
                    <div id="aturanYoutubeWrap" class="ps-2 border-start border-2 border-success-subtle mb-2 d-none">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="cegah_skip" name="cegah_skip" value="1" <?= !empty($materi['cegah_skip']) ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="cegah_skip"><strong>Aktifkan Anti-Skip</strong> (cegah siswa melompat ke depan)</label>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <label for="minimal_persen_tonton" class="form-label small mb-0 text-muted">Minimal tonton untuk tuntas:</label>
                            <div class="input-group input-group-sm" style="width:110px;">
                                <input type="number" name="minimal_persen_tonton" id="minimal_persen_tonton" class="form-control text-center" min="10" max="100" value="<?= (int)($materi['minimal_persen_tonton'] ?? 80) ?>">
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                    </div>
                    <div id="aturanDokumenWrap" class="ps-2 border-start border-2 border-success-subtle mb-2">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <label for="minimal_menit_baca" class="form-label small mb-0 text-muted">Timer baca minimal aktif:</label>
                            <div class="input-group input-group-sm" style="width:125px;">
                                <input type="number" name="minimal_menit_baca" id="minimal_menit_baca" class="form-control text-center" min="0" max="120" value="<?= (int)($materi['minimal_menit_baca'] ?? 3) ?>">
                                <span class="input-group-text">menit</span>
                            </div>
                        </div>
                        <div class="form-text" style="font-size:11px;">Timer otomatis berhenti jika siswa pindah tab browser. Isi <code>0</code> jika tanpa batas waktu minimal.</div>
                    </div>
                </div>

                <div class="border-top mt-3 pt-3 d-grid gap-2">
                    <button type="submit" class="btn btn-success fw-bold rounded-pill py-2">
                        <i class="fas fa-save me-1"></i><?= $is_edit ? 'Simpan Perubahan Materi' : 'Simpan &amp; Bagikan Materi LMS' ?>
                    </button>
                    <a href="index.php" class="btn btn-outline-secondary btn-sm rounded-pill">Batal</a>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
(function () {
    const typeCards  = document.querySelectorAll('.lms-type-card');
    const panelFile  = document.getElementById('panelFileUpload');
    const panelPpt   = document.getElementById('panelPptEmbed');
    const panelYt    = document.getElementById('panelYoutube');
    const lblFile    = document.getElementById('labelFileUpload');
    const inpFile    = document.getElementById('file_materi');
    const inpYt      = document.getElementById('youtube_url');
    const ytWrap     = document.getElementById('ytPreviewWrap');
    const ytFrame    = document.getElementById('ytPreviewFrame');

    function extractYtId(raw) {
        if (!raw) return '';
        let s = raw.trim();
        const mSrc = s.match(/src=["']([^"']+)["']/i);
        if (mSrc) s = mSrc[1];
        if (/^[a-zA-Z0-9_-]{11}$/.test(s)) return s;
        const pats = [
            /youtu\.be\/([a-zA-Z0-9_-]{11})/i,
            /youtube(?:-nocookie)?\.com\/embed\/([a-zA-Z0-9_-]{11})/i,
            /youtube\.com\/shorts\/([a-zA-Z0-9_-]{11})/i,
            /youtube\.com\/live\/([a-zA-Z0-9_-]{11})/i,
            /[?&]v=([a-zA-Z0-9_-]{11})/i
        ];
        for (const p of pats) {
            const m = s.match(p);
            if (m) return m[1];
        }
        return '';
    }

    function updateYtPreview() {
        const id = extractYtId(inpYt ? inpYt.value : '');
        if (id && ytWrap && ytFrame) {
            ytFrame.src = 'https://www.youtube-nocookie.com/embed/' + id;
            ytWrap.classList.remove('d-none');
        } else if (ytWrap && ytFrame) {
            ytFrame.src = '';
            ytWrap.classList.add('d-none');
        }
    }

    function syncTypeUi() {
        const checked = document.querySelector('input[name="tipe_materi"]:checked');
        const val = checked ? checked.value : 'pdf';
        typeCards.forEach(c => c.classList.toggle('active', c.dataset.type === val));

        if (val === 'youtube') {
            panelFile.classList.add('d-none');
            panelYt.classList.remove('d-none');
            const ay = document.getElementById('aturanYoutubeWrap');
            const ad = document.getElementById('aturanDokumenWrap');
            if (ay) ay.classList.remove('d-none');
            if (ad) ad.classList.add('d-none');
            updateYtPreview();
        } else {
            panelYt.classList.add('d-none');
            panelFile.classList.remove('d-none');
            const ay = document.getElementById('aturanYoutubeWrap');
            const ad = document.getElementById('aturanDokumenWrap');
            if (ay) ay.classList.add('d-none');
            if (ad) ad.classList.remove('d-none');
            if (val === 'pdf') {
                lblFile.textContent = 'Unggah File PDF (Maks. 25 MB)';
                inpFile.setAttribute('accept', '.pdf');
                panelPpt.classList.add('d-none');
            } else {
                lblFile.textContent = 'Unggah File Presentasi PPT / PPTX (Maks. 25 MB)';
                inpFile.setAttribute('accept', '.ppt,.pptx');
                panelPpt.classList.remove('d-none');
            }
        }
    }

    typeCards.forEach(card => {
        card.addEventListener('click', function () {
            const rb = this.querySelector('input[type="radio"]');
            if (rb) {
                rb.checked = true;
                syncTypeUi();
            }
        });
    });

    if (inpYt) inpYt.addEventListener('input', updateYtPreview);
    syncTypeUi();

    // Builder Dinamis Pertanyaan Selingan Video YouTube
    const vpContainer = document.getElementById('videoQuestionsContainer');
    const btnAddVp    = document.getElementById('btnAddVideoQ');

    function renumberVp() {
        if (!vpContainer) return;
        vpContainer.querySelectorAll('.vp-item-card').forEach((card, i) => {
            const title = card.querySelector('.vp-item-title');
            if (title) title.textContent = 'Pertanyaan #' + (i + 1);
        });
    }

    if (btnAddVp && vpContainer) {
        btnAddVp.addEventListener('click', function () {
            const idx = vpContainer.querySelectorAll('.vp-item-card').length + 1;
            const defaultMin = String(idx).padStart(2, '0') + ':00';
            const card = document.createElement('div');
            card.className = 'card border shadow-sm vp-item-card';
            card.innerHTML =
                '<div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">' +
                    '<span class="fw-bold small text-dark vp-item-title">Pertanyaan #' + idx + '</span>' +
                    '<button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 btn-remove-vp" title="Hapus pertanyaan"><i class="fas fa-trash"></i></button>' +
                '</div>' +
                '<div class="card-body p-3">' +
                    '<div class="row g-2 mb-2">' +
                        '<div class="col-md-4">' +
                            '<label class="form-label small fw-semibold mb-1">Waktu Muncul (MM:SS)</label>' +
                            '<input type="text" name="vp_waktu[]" class="form-control form-control-sm" value="' + defaultMin + '" placeholder="01:15">' +
                        '</div>' +
                        '<div class="col-md-8">' +
                            '<label class="form-label small fw-semibold mb-1">Kunci Jawaban</label>' +
                            '<select name="vp_kunci[]" class="form-select form-select-sm">' +
                                '<option value="A">Pilihan A</option><option value="B">Pilihan B</option><option value="C">Pilihan C</option><option value="D">Pilihan D</option>' +
                            '</select>' +
                        '</div>' +
                    '</div>' +
                    '<div class="mb-2">' +
                        '<label class="form-label small fw-semibold mb-1">Pertanyaan</label>' +
                        '<textarea name="vp_pertanyaan[]" class="form-control form-control-sm" rows="2" placeholder="Tuliskan pertanyaan selingan..."></textarea>' +
                    '</div>' +
                    '<div class="row g-2 mb-2">' +
                        '<div class="col-md-6"><input type="text" name="vp_a[]" class="form-control form-control-sm" placeholder="Pilihan A (wajib)"></div>' +
                        '<div class="col-md-6"><input type="text" name="vp_b[]" class="form-control form-control-sm" placeholder="Pilihan B (wajib)"></div>' +
                        '<div class="col-md-6"><input type="text" name="vp_c[]" class="form-control form-control-sm" placeholder="Pilihan C (opsional)"></div>' +
                        '<div class="col-md-6"><input type="text" name="vp_d[]" class="form-control form-control-sm" placeholder="Pilihan D (opsional)"></div>' +
                    '</div>' +
                    '<div>' +
                        '<input type="text" name="vp_pembahasan[]" class="form-control form-control-sm" placeholder="Pembahasan singkat setelah siswa menjawab (opsional)">' +
                    '</div>' +
                '</div>';
            vpContainer.appendChild(card);
            renumberVp();
        });

        vpContainer.addEventListener('click', function (e) {
            const rm = e.target.closest('.btn-remove-vp');
            if (rm) {
                rm.closest('.vp-item-card').remove();
                renumberVp();
            }
        });
    }
})();

function pilihSemuaKelasDiampu() {
    document.querySelectorAll('.cb-kelas-diampu').forEach(cb => { cb.checked = true; });
}
function resetPilihanKelas() {
    document.querySelectorAll('input[name="kelas_ids[]"]').forEach(cb => { cb.checked = false; });
}
</script>

<?php lms_render_layout_end(); ?>

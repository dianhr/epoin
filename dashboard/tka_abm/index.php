<?php
/**
 * Portal Hasil TKA (Kelas XII — Impor 1 File PDF DKHTKA Kolektif) & ABM (Kelas XI — Upload PDF/ZIP per Siswa)
 * - Kurikulum, BP/BK, & Admin: Impor DKHTKA kolektif, unggah massal PDF/ZIP ABM, mapping manual, hapus.
 * - Wali Kelas: Memantau & mencetak/mengunduh hasil TKA/ABM siswa di kelas perwaliannya.
 * - Kompatibel PHP 7.4 & PHP 8.1+.
 */
session_start();
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/tka_abm_db.php';

tka_abm_ensure_tables($conn);

$access = tka_abm_get_user_access($conn);
if (!$access['can_view']) {
    header('Location: ../../login.php');
    exit;
}

$canManage     = $access['can_manage'];
$canFullAction = !empty($access['can_kurikulum_bk']); // Hapus, Cetak, Download khusus Admin, Kurikulum & BP/BK
$isWalasOnly   = $access['is_walas_only'];
$walasKelasIds = $access['walas_kelas_ids'];
$namaUser      = trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? $access['role_label']));

// Ambil tahun ajaran aktif (fallback aman)
$tahunAktif = (date('n') >= 7) ? (date('Y') . '/' . (date('Y') + 1)) : ((date('Y') - 1) . '/' . date('Y'));
try {
    $chkTa = @$conn->query("SHOW TABLES LIKE 'tahun_pelajaran'");
    if ($chkTa && $chkTa->num_rows > 0) {
        if ($rTa = @$conn->query("SELECT tahun_pelajaran FROM tahun_pelajaran WHERE status = 'aktif' LIMIT 1")) {
            if ($rowTa = $rTa->fetch_assoc()) {
                if (!empty($rowTa['tahun_pelajaran'])) $tahunAktif = trim((string)$rowTa['tahun_pelajaran']);
            }
        }
    }
} catch (Throwable $e) {
    // pakai default
}

$activeTab = isset($_REQUEST['tab']) ? strtolower(trim((string)$_REQUEST['tab'])) : 'tka';
if (!in_array($activeTab, ['tka', 'abm', 'unmatched'], true)) {
    $activeTab = 'tka';
}
if ($isWalasOnly && $activeTab === 'unmatched') {
    $activeTab = 'tka';
}

$flashMsg  = '';
$flashType = 'success';
$uploadReport = null;

// =========================================================================
// PROSES POST (KHUSUS KURIKULUM / BP-BK / ADMIN)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $action = trim((string)($_POST['action'] ?? ''));

    // 1. UPLOAD MASSAL PDF / ZIP (TERUTAMA ABM KELAS XI, ATAU PDF INDIVIDU)
    if ($action === 'upload_bulk') {
        $jenis = strtoupper(trim((string)($_POST['jenis'] ?? 'ABM'))) === 'TKA' ? 'TKA' : 'ABM';
        $ta    = trim((string)($_POST['tahun_ajaran'] ?? $tahunAktif));
        if ($ta === '') $ta = $tahunAktif;
        $activeTab = strtolower($jenis);

        $index = tka_abm_build_student_index($conn);
        $cntMatched = 0;
        $cntReplaced = 0;
        $cntUnmatched = 0;
        $cntFailed = 0;
        $failedNotes = [];

        $processSinglePdf = static function (string $tmpPath, string $origName) use (
            $conn, $jenis, $ta, $index, $namaUser, $access,
            &$cntMatched, &$cntReplaced, &$cntUnmatched, &$cntFailed, &$failedNotes
        ) {
            $match = tka_abm_match_student($origName, $index, $jenis);
            $idSiswa = $match ? (int)$match['student']['id_siswa'] : null;
            $idKelas = $match ? (int)$match['student']['id_kelas'] : null;
            $method  = $match ? (string)$match['method'] : 'unmatched';

            $res = tka_abm_save_record(
                $conn, $tmpPath, $origName, $jenis, $ta,
                $idSiswa, $idKelas, $method, $namaUser, $access['role_label']
            );
            if ($res['ok']) {
                if ($idSiswa !== null) {
                    $cntMatched++;
                    if (!empty($res['replaced'])) $cntReplaced++;
                } else {
                    $cntUnmatched++;
                }
            } else {
                $cntFailed++;
                if (count($failedNotes) < 10) {
                    $failedNotes[] = $res['error'] ?? ('Gagal: ' . $origName);
                }
            }
        };

        if (!empty($_FILES['pdf_files']['name']) && is_array($_FILES['pdf_files']['name'])) {
            $totalFiles = count($_FILES['pdf_files']['name']);
            for ($i = 0; $i < $totalFiles; $i++) {
                $err  = (int)($_FILES['pdf_files']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
                $name = (string)($_FILES['pdf_files']['name'][$i] ?? '');
                $tmp  = (string)($_FILES['pdf_files']['tmp_name'][$i] ?? '');
                if ($err === UPLOAD_ERR_NO_FILE || $name === '') continue;
                if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
                    $cntFailed++;
                    $failedNotes[] = "Gagal unggah file {$name} (kode error {$err}).";
                    continue;
                }

                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if ($ext === 'pdf') {
                    $processSinglePdf($tmp, $name);
                } elseif ($ext === 'zip') {
                    if (!class_exists('ZipArchive')) {
                        $cntFailed++;
                        $failedNotes[] = "Ekstensi PHP ZipArchive tidak aktif untuk membaca {$name}.";
                        continue;
                    }
                    $zip = new ZipArchive();
                    if ($zip->open($tmp) === true) {
                        $tmpDir = sys_get_temp_dir() . '/tka_abm_zip_' . bin2hex(random_bytes(5));
                        @mkdir($tmpDir, 0775, true);
                        for ($z = 0; $z < $zip->numFiles; $z++) {
                            $entryName = $zip->getNameIndex($z);
                            if (!$entryName || substr($entryName, -1) === '/') continue;
                            if (strpos($entryName, '__MACOSX/') !== false) continue;
                            $baseEntry = basename($entryName);
                            if ($baseEntry === '' || $baseEntry[0] === '.') continue;
                            if (strtolower(pathinfo($baseEntry, PATHINFO_EXTENSION)) !== 'pdf') continue;

                            $content = $zip->getFromIndex($z);
                            if ($content === false) continue;
                            $extractPath = $tmpDir . '/' . $z . '_' . preg_replace('/[^a-zA-Z0-9._-]+/', '_', $baseEntry);
                            file_put_contents($extractPath, $content);
                            $processSinglePdf($extractPath, $baseEntry);
                            @unlink($extractPath);
                        }
                        $zip->close();
                        @rmdir($tmpDir);
                    } else {
                        $cntFailed++;
                        $failedNotes[] = "Gagal membuka arsip ZIP: {$name}.";
                    }
                } else {
                    $cntFailed++;
                    $failedNotes[] = "Format tidak didukung (harus .pdf atau .zip): {$name}";
                }
            }
        }

        $totalProcessed = $cntMatched + $cntUnmatched + $cntFailed;
        if ($totalProcessed === 0) {
            $flashMsg = 'Silakan pilih minimal satu file PDF atau ZIP terlebih dahulu.';
            $flashType = 'warning';
        } else {
            $uploadReport = [
                'jenis'     => $jenis,
                'matched'   => $cntMatched,
                'replaced'  => $cntReplaced,
                'unmatched' => $cntUnmatched,
                'failed'    => $cntFailed,
                'notes'     => $failedNotes,
            ];
            $flashMsg = "Upload {$jenis} selesai: {$cntMatched} cocok otomatis" . ($cntReplaced > 0 ? " ({$cntReplaced} diperbarui)" : '') . ", {$cntUnmatched} belum cocok, {$cntFailed} gagal.";
            $flashType = ($cntFailed > 0 && $cntMatched === 0 && $cntUnmatched === 0) ? 'danger' : 'success';
            if ($cntUnmatched > 0 && $cntMatched === 0) {
                $activeTab = 'unmatched';
            }
        }
    }

    // 2. UPLOAD SATUAN PDF UNTUK 1 SISWA
    elseif ($action === 'upload_single') {
        $jenis   = strtoupper(trim((string)($_POST['jenis'] ?? 'ABM'))) === 'TKA' ? 'TKA' : 'ABM';
        $idSiswa = (int)($_POST['id_siswa'] ?? 0);
        $ta      = trim((string)($_POST['tahun_ajaran'] ?? $tahunAktif));
        if ($ta === '') $ta = $tahunAktif;
        $activeTab = strtolower($jenis);

        if ($idSiswa <= 0) {
            $flashMsg = 'Silakan pilih siswa terlebih dahulu.';
            $flashType = 'danger';
        } elseif (empty($_FILES['pdf_single']['tmp_name']) || (int)($_FILES['pdf_single']['error'] ?? 1) !== UPLOAD_ERR_OK) {
            $flashMsg = 'Silakan pilih file PDF yang valid.';
            $flashType = 'danger';
        } else {
            $idKelas = 0;
            if ($stK = @$conn->prepare("SELECT id_kelas FROM tb_siswa WHERE id_siswa = ? LIMIT 1")) {
                $stK->bind_param('i', $idSiswa);
                if ($stK->execute() && ($rk = $stK->get_result()->fetch_assoc())) {
                    $idKelas = (int)($rk['id_kelas'] ?? 0);
                }
                $stK->close();
            }
            $res = tka_abm_save_record(
                $conn,
                (string)$_FILES['pdf_single']['tmp_name'],
                (string)$_FILES['pdf_single']['name'],
                $jenis,
                $ta,
                $idSiswa,
                $idKelas,
                'manual',
                $namaUser,
                $access['role_label']
            );
            if ($res['ok']) {
                $flashMsg = "File PDF {$jenis} siswa berhasil disimpan" . (!empty($res['replaced']) ? ' (menggantikan file lama).' : '.');
                $flashType = 'success';
            } else {
                $flashMsg = $res['error'] ?? 'Gagal menyimpan file PDF.';
                $flashType = 'danger';
            }
        }
    }

    // 3. MAPPING MANUAL FILE PDF ABM BELUM COCOK -> SISWA
    elseif ($action === 'assign_unmatched') {
        $activeTab = 'unmatched';
        $docId   = (int)($_POST['doc_id'] ?? 0);
        $idSiswa = (int)($_POST['id_siswa'] ?? 0);

        if ($docId > 0 && $idSiswa > 0) {
            $doc = null;
            if ($stD = @$conn->prepare("SELECT * FROM tb_hasil_tka_abm WHERE id = ? LIMIT 1")) {
                $stD->bind_param('i', $docId);
                if ($stD->execute()) $doc = $stD->get_result()->fetch_assoc();
                $stD->close();
            }
            $idKelas = 0;
            if ($stK = @$conn->prepare("SELECT id_kelas FROM tb_siswa WHERE id_siswa = ? LIMIT 1")) {
                $stK->bind_param('i', $idSiswa);
                if ($stK->execute() && ($rk = $stK->get_result()->fetch_assoc())) {
                    $idKelas = (int)($rk['id_kelas'] ?? 0);
                }
                $stK->close();
            }

            if ($doc) {
                $jenisDoc = (string)$doc['jenis'];
                if ($stOld = @$conn->prepare("SELECT id, file_path FROM tb_hasil_tka_abm WHERE jenis = ? AND id_siswa = ? AND id != ?")) {
                    $stOld->bind_param('sii', $jenisDoc, $idSiswa, $docId);
                    if ($stOld->execute()) {
                        $rOld = $stOld->get_result();
                        $root = tka_abm_upload_root();
                        while ($ro = $rOld->fetch_assoc()) {
                            $fOld = $root . '/' . ltrim((string)$ro['file_path'], '/');
                            if (is_file($fOld)) @unlink($fOld);
                            @$conn->query("DELETE FROM tb_hasil_tka_abm WHERE id = " . (int)$ro['id']);
                        }
                    }
                    $stOld->close();
                }

                if ($stUpd = @$conn->prepare("UPDATE tb_hasil_tka_abm SET id_siswa = ?, id_kelas = NULLIF(?, 0), match_method = 'manual', updated_at = NOW() WHERE id = ?")) {
                    $stUpd->bind_param('iii', $idSiswa, $idKelas, $docId);
                    $stUpd->execute();
                    $stUpd->close();
                    $flashMsg = 'File PDF berhasil dipasangkan ke siswa terkait.';
                    $flashType = 'success';
                }
            }
        }
    }

    // 4. MAPPING MANUAL BARIS DKHTKA BELUM COCOK -> SISWA
    elseif ($action === 'assign_tka_unmatched') {
        $activeTab = 'unmatched';
        $tkaId   = (int)($_POST['tka_id'] ?? 0);
        $idSiswa = (int)($_POST['id_siswa'] ?? 0);

        if ($tkaId > 0 && $idSiswa > 0) {
            $idKelas = 0;
            if ($stK = @$conn->prepare("SELECT id_kelas FROM tb_siswa WHERE id_siswa = ? LIMIT 1")) {
                $stK->bind_param('i', $idSiswa);
                if ($stK->execute() && ($rk = $stK->get_result()->fetch_assoc())) {
                    $idKelas = (int)($rk['id_kelas'] ?? 0);
                }
                $stK->close();
            }
            if ($stU = @$conn->prepare("UPDATE tb_nilai_tka SET id_siswa = ?, id_kelas = NULLIF(?, 0), match_method = 'manual', updated_at = NOW() WHERE id = ?")) {
                $stU->bind_param('iii', $idSiswa, $idKelas, $tkaId);
                $stU->execute();
                $stU->close();
                $flashMsg = 'Data nilai TKA berhasil dipasangkan ke akun siswa.';
                $flashType = 'success';
            }
        }
    }

    // 5. HAPUS FILE PDF (KHUSUS KURIKULUM & BP/BK)
    elseif ($action === 'delete_doc') {
        if (!$canFullAction) {
            $flashMsg = 'Aksi hapus dokumen hanya diizinkan untuk akun Admin, Kurikulum, dan BP/BK.';
            $flashType = 'danger';
        } else {
            $docId = (int)($_POST['doc_id'] ?? 0);
            if ($docId > 0) {
                if ($stD = @$conn->prepare("SELECT file_path, jenis, id_siswa FROM tb_hasil_tka_abm WHERE id = ? LIMIT 1")) {
                    $stD->bind_param('i', $docId);
                    if ($stD->execute() && ($doc = $stD->get_result()->fetch_assoc())) {
                        $activeTab = empty($doc['id_siswa']) ? 'unmatched' : strtolower((string)$doc['jenis']);
                        $root = tka_abm_upload_root();
                        $full = $root . '/' . ltrim((string)$doc['file_path'], '/');
                        if (is_file($full)) @unlink($full);
                        @$conn->query("DELETE FROM tb_hasil_tka_abm WHERE id = " . $docId);
                        $flashMsg = 'Dokumen PDF berhasil dihapus.';
                        $flashType = 'success';
                    }
                    $stD->close();
                }
            }
        }
    }

    // 6. HAPUS BARIS NILAI TKA (KHUSUS KURIKULUM & BP/BK)
    elseif ($action === 'delete_tka') {
        $activeTab = trim((string)($_POST['return_tab'] ?? 'tka'));
        if (!$canFullAction) {
            $flashMsg = 'Aksi hapus data nilai TKA hanya diizinkan untuk akun Admin, Kurikulum, dan BP/BK.';
            $flashType = 'danger';
        } else {
            $tkaId = (int)($_POST['tka_id'] ?? 0);
            if ($tkaId > 0) {
                @$conn->query("DELETE FROM tb_nilai_tka WHERE id = " . $tkaId);
                $flashMsg = 'Data nilai TKA berhasil dihapus.';
                $flashType = 'success';
            }
        }
    }
}

// =========================================================================
// MUAT DATA SISWA, KELAS, NILAI TKA (DKHTKA), DAN PDF ABM
// =========================================================================
$studentIndex = tka_abm_build_student_index($conn);
$allStudents  = $studentIndex['students'];

if ($isWalasOnly) {
    $allStudents = array_filter($allStudents, static function ($st) use ($walasKelasIds) {
        return in_array((int)$st['id_kelas'], $walasKelasIds, true);
    });
}

$kelasXII = [];
$kelasXI  = [];
$siswaXII = [];
$siswaXI  = [];

foreach ($allStudents as $st) {
    $tk = $st['tingkat'];
    if ($tk === 'XII') {
        $siswaXII[$st['id_siswa']] = $st;
        if ($st['id_kelas'] > 0) $kelasXII[$st['id_kelas']] = $st['nama_kelas'];
    } elseif ($tk === 'XI') {
        $siswaXI[$st['id_siswa']] = $st;
        if ($st['id_kelas'] > 0) $kelasXI[$st['id_kelas']] = $st['nama_kelas'];
    }
}
asort($kelasXII);
asort($kelasXI);

if ($isWalasOnly && !isset($_REQUEST['tab']) && empty($siswaXII) && !empty($siswaXI)) {
    $activeTab = 'abm';
}

// 1. Data Nilai TKA (dari DKHTKA)
$tkaBySiswa = [];
$unmatchedTka = [];
$tkaViewedCount = 0;

if ($resTka = @$conn->query("SELECT * FROM tb_nilai_tka ORDER BY no_urut ASC, id ASC")) {
    while ($tr = $resTka->fetch_assoc()) {
        $sid = (int)($tr['id_siswa'] ?? 0);
        if ($sid > 0) {
            if (!isset($tkaBySiswa[$sid])) {
                $tkaBySiswa[$sid] = $tr;
            }
            if ((int)($tr['view_count'] ?? 0) > 0 && (!$isWalasOnly || isset($allStudents[$sid]))) {
                $tkaViewedCount++;
            }
        } elseif ($canManage) {
            $unmatchedTka[] = $tr;
        }
    }
}

// 2. Data File PDF (terutama ABM Kelas XI)
$docsByKey = [];
$unmatchedDocs = [];
$pdfViewedCount = 0;

if ($resDocs = @$conn->query("SELECT * FROM tb_hasil_tka_abm ORDER BY updated_at DESC, id DESC")) {
    while ($d = $resDocs->fetch_assoc()) {
        $sid = (int)($d['id_siswa'] ?? 0);
        if ($sid > 0) {
            $key = strtoupper((string)$d['jenis']) . '_' . $sid;
            if (!isset($docsByKey[$key])) {
                $docsByKey[$key] = $d;
            }
            if ((int)($d['download_count'] ?? 0) > 0 && (!$isWalasOnly || isset($allStudents[$sid]))) {
                $pdfViewedCount++;
            }
        } elseif ($canManage) {
            $unmatchedDocs[] = $d;
        }
    }
}

// Statistik TKA (XII) & ABM (XI)
$statTka = ['total' => count($siswaXII), 'ada' => 0, 'belum' => 0, 'dilihat' => 0];
foreach ($siswaXII as $sid => $st) {
    if (isset($tkaBySiswa[$sid])) {
        $statTka['ada']++;
        if ((int)$tkaBySiswa[$sid]['view_count'] > 0) $statTka['dilihat']++;
    } else {
        $statTka['belum']++;
    }
}

$statAbm = ['total' => count($siswaXI), 'ada' => 0, 'belum' => 0, 'dilihat' => 0];
foreach ($siswaXI as $sid => $st) {
    if (isset($docsByKey['ABM_' . $sid])) {
        $statAbm['ada']++;
        if ((int)$docsByKey['ABM_' . $sid]['download_count'] > 0) $statAbm['dilihat']++;
    } else {
        $statAbm['belum']++;
    }
}

$cntUnmatched = count($unmatchedTka) + count($unmatchedDocs);
$totalViewed  = $tkaViewedCount + $pdfViewedCount;

function tka_abm_fmt_size($bytes) {
    $b = (int)$bytes;
    if ($b >= 1048576) return number_format($b / 1048576, 2) . ' MB';
    if ($b >= 1024) return number_format($b / 1024, 1) . ' KB';
    return $b . ' B';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil TKA (XII) &amp; ABM (XI) — SMKN 1 Cikampek</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, sans-serif;
            background: #f3f6f4;
            color: #0f172a;
        }
        .pw-ribbon {
            height: 4px;
            background: linear-gradient(90deg, #065f46 0%, #10b981 35%, #f59e0b 70%, #0284c7 100%);
        }
        .hero-box {
            background: linear-gradient(125deg, #043326 0%, #065f46 55%, #0f766e 100%);
            color: #fff;
            border-radius: 18px;
            padding: 22px 26px;
            box-shadow: 0 12px 28px rgba(4, 51, 38, 0.16);
        }
        .kpi-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 16px 18px;
            height: 100%;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
        }
        .panel-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
            overflow: hidden;
        }
        .nav-pills .nav-link.active {
            background: #065f46;
            color: #fff;
            font-weight: 700;
        }
        .nav-pills .nav-link {
            color: #334155;
            font-weight: 600;
            border-radius: 999px;
            padding: 8px 18px;
        }
        .tka-score-pill {
            display: inline-block;
            font-size: 0.72rem;
            padding: 2px 7px;
            border-radius: 8px;
            font-weight: 700;
            line-height: 1.3;
        }
    </style>
</head>
<body>
<div class="pw-ribbon"></div>

<div class="container-fluid py-4 px-3 px-md-4" style="max-width: 1440px;">
    <!-- Header -->
    <div class="hero-box mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="small fw-bold text-warning text-uppercase mb-1" style="letter-spacing:0.06em;">
                    <i class="bi bi-file-earmark-pdf-fill me-1"></i> Manajemen Dokumen Asesmen Nasional
                </div>
                <h1 class="h4 fw-bold mb-1">Hasil TKA (Kelas XII) &amp; ABM (Kelas XI)</h1>
                <p class="mb-0 small opacity-75">
                    <?php if ($canManage): ?>
                        <strong>TKA (Kelas XII)</strong>: impor langsung dari 1 file PDF kolektif <strong>DKHTKA</strong> (otomatis dibaca per siswa).
                        <strong>ABM (Kelas XI)</strong>: unggah banyak PDF sekaligus atau arsip ZIP (cocok otomatis lewat NISN/NIS/Nama).
                    <?php else: ?>
                        Pantau dan lihat detail hasil TKA &amp; ABM siswa.
                    <?php endif; ?>
                </p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($access['can_analytics']): ?>
                <a href="analisis_ml.php?tab=<?= htmlspecialchars($activeTab === 'abm' ? 'abm' : 'tka') ?>" class="btn btn-sm btn-info text-dark fw-bold rounded-pill px-3">
                    <i class="bi bi-cpu-fill me-1"></i>Analisis ML
                </a>
                <?php endif; ?>
                <span class="badge bg-white text-dark rounded-pill px-3 py-2">
                    <i class="bi bi-person-badge-fill text-success me-1"></i><?= htmlspecialchars($namaUser) ?> (<?= htmlspecialchars($access['role_label']) ?>)
                </span>
                <a href="<?= htmlspecialchars($access['back_url']) ?>" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3">
                    <i class="bi bi-arrow-left-circle-fill me-1"></i>Kembali ke Dashboard
                </a>
            </div>
        </div>
    </div>

    <?php if ($flashMsg !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($flashType) ?> alert-dismissible fade show rounded-4 shadow-sm">
            <i class="bi <?= $flashType === 'success' ? 'bi-check-circle-fill' : ($flashType === 'warning' ? 'bi-exclamation-triangle-fill' : 'bi-x-circle-fill') ?> me-2"></i>
            <strong><?= htmlspecialchars($flashMsg) ?></strong>
            <?php if ($uploadReport && !empty($uploadReport['notes'])): ?>
                <ul class="mb-0 mt-2 small">
                    <?php foreach ($uploadReport['notes'] as $note): ?>
                        <li><?= htmlspecialchars($note) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="kpi-card">
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.72rem;">TKA Kelas XII Terimpor</div>
                <div class="fs-3 fw-bold text-success mt-1">
                    <?= $statTka['ada'] ?> <span class="fs-6 text-muted fw-normal">/ <?= $statTka['total'] ?> siswa</span>
                </div>
                <div class="small text-muted">Belum ada: <strong><?= $statTka['belum'] ?></strong> &bull; Dilihat siswa: <strong><?= $statTka['dilihat'] ?></strong></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="kpi-card">
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.72rem;">ABM Kelas XI Terunggah</div>
                <div class="fs-3 fw-bold text-primary mt-1">
                    <?= $statAbm['ada'] ?> <span class="fs-6 text-muted fw-normal">/ <?= $statAbm['total'] ?> siswa</span>
                </div>
                <div class="small text-muted">Belum ada: <strong><?= $statAbm['belum'] ?></strong> &bull; Dilihat siswa: <strong><?= $statAbm['dilihat'] ?></strong></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="kpi-card">
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.72rem;">Total Siswa Sudah Membuka</div>
                <div class="fs-3 fw-bold text-info mt-1"><?= $totalViewed ?></div>
                <div class="small text-muted">Siswa yang sudah melihat/cetak hasil</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="kpi-card">
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.72rem;">Data / File Belum Cocok</div>
                <div class="fs-3 fw-bold <?= $cntUnmatched > 0 ? 'text-danger' : 'text-secondary' ?> mt-1"><?= $cntUnmatched ?></div>
                <div class="small text-muted"><?= $canManage ? 'Perlu dipasangkan manual' : 'Dikelola Kurikulum / BK' ?></div>
            </div>
        </div>
    </div>

    <!-- Tab Navigasi -->
    <ul class="nav nav-pills mb-3 gap-2" role="tablist">
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'tka' ? 'active' : '' ?>" href="?tab=tka">
                <i class="bi bi-mortarboard-fill me-1"></i>Hasil TKA (Kelas XII)
                <span class="badge bg-light text-dark ms-1"><?= $statTka['ada'] ?>/<?= $statTka['total'] ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'abm' ? 'active' : '' ?>" href="?tab=abm">
                <i class="bi bi-compass-fill me-1"></i>Hasil ABM (Kelas XI)
                <span class="badge bg-light text-dark ms-1"><?= $statAbm['ada'] ?>/<?= $statAbm['total'] ?></span>
            </a>
        </li>
        <?php if ($canManage): ?>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'unmatched' ? 'active' : '' ?>" href="?tab=unmatched">
                <i class="bi bi-question-circle-fill me-1"></i>Belum Cocok
                <?php if ($cntUnmatched > 0): ?>
                    <span class="badge bg-danger ms-1"><?= $cntUnmatched ?></span>
                <?php else: ?>
                    <span class="badge bg-secondary ms-1">0</span>
                <?php endif; ?>
            </a>
        </li>
        <?php endif; ?>
    </ul>

    <?php if ($activeTab === 'tka'): ?>
        <?php if ($canManage): ?>
        <!-- Panel Impor 1 File PDF DKHTKA Kolektif -->
        <div class="panel-card mb-4">
            <div class="p-3 p-md-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="fw-bold mb-0"><i class="bi bi-file-earmark-spreadsheet-fill text-success me-2"></i>Impor 1 File PDF DKHTKA Kolektif (Kelas XII)</h5>
                        <small class="text-muted">Unggah file PDF resmi <strong>DKHTKA</strong> dari Kemendikdasmen. Sistem otomatis mengekstrak seluruh nilai 5 mapel tiap peserta dan mencocokkannya lewat <strong>NISN / Nama Siswa</strong> agar tiap siswa hanya melihat nilainya sendiri.</small>
                    </div>
                </div>
                <div class="row g-3 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">Tahun Ajaran</label>
                        <input type="text" id="dkhtkaTahunAjaran" class="form-control" value="<?= htmlspecialchars($tahunAktif) ?>" maxlength="20">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-bold">Pilih 1 File PDF DKHTKA Kolektif <span class="text-danger">*</span></label>
                        <input type="file" id="dkhtkaPdfFile" class="form-control" accept=".pdf,application/pdf">
                    </div>
                    <div class="col-md-3 d-grid">
                        <button type="button" id="btnImportDkhtka" class="btn btn-success fw-bold" onclick="startImportDkhtkaPdf()">
                            <i class="bi bi-magic me-1"></i>Baca &amp; Impor DKHTKA
                        </button>
                    </div>
                </div>
                <div id="dkhtkaStatusBox" class="d-none"></div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Tabel Hasil TKA Kelas XII -->
        <div class="panel-card">
            <div class="p-3 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="fw-bold text-dark d-flex align-items-center flex-wrap gap-2">
                    <span><i class="bi bi-table text-success me-1"></i> Daftar Nilai TKA Siswa Kelas XII</span>
                    <?php if ($canFullAction): ?>
                    <button type="button" id="btnBulkCetakTka" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold" onclick="bulkCetakTka()">
                        <i class="bi bi-printer-fill me-1"></i>Bulk Cetak <span id="bulkTkaCountLbl"></span>
                    </button>
                    <?php endif; ?>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <select id="filterKelas" class="form-select form-select-sm" style="width:auto;" onchange="filterTkaTable()">
                        <option value="">Semua Kelas XII</option>
                        <?php foreach ($kelasXII as $idk => $nmk): ?>
                            <option value="<?= (int)$idk ?>"><?= htmlspecialchars($nmk) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="filterStatus" class="form-select form-select-sm" style="width:auto;" onchange="filterTkaTable()">
                        <option value="">Semua Status</option>
                        <option value="ada">Sudah Ada Nilai TKA</option>
                        <option value="belum">Belum Ada Nilai TKA</option>
                        <option value="dilihat">Sudah Dilihat Siswa</option>
                    </select>
                    <input type="search" id="filterCari" class="form-control form-control-sm" style="width:220px;" placeholder="Cari nama / NISN / mapel..." oninput="filterTkaTable()">
                </div>
            </div>

            <?php if (empty($siswaXII)): ?>
                <div class="p-5 text-center text-muted">Tidak ada data siswa Kelas XII dalam cakupan Anda.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tabelTkaAbm">
                        <thead class="table-light small text-uppercase text-muted">
                            <tr>
                                <?php if ($canFullAction): ?>
                                <th style="width:36px;" class="text-center">
                                    <input type="checkbox" class="form-check-input" id="chkAllBulk" onchange="toggleAllBulkChecks(this)" title="Pilih semua siswa yang tampil">
                                </th>
                                <?php endif; ?>
                                <th style="width:40px;">No</th>
                                <th>Siswa &amp; Kelas</th>
                                <th class="text-center">B. Indo</th>
                                <th class="text-center">B. Ing</th>
                                <th class="text-center">Matematika</th>
                                <th>Pilihan 1</th>
                                <th>Pilihan 2</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($siswaXII as $sid => $st):
                                $tr = $tkaBySiswa[$sid] ?? null;
                                $hasTka = ($tr !== null);
                                $viewed = ($hasTka && (int)$tr['view_count'] > 0);
                            ?>
                            <tr data-kelas="<?= (int)$st['id_kelas'] ?>" data-status="<?= $hasTka ? 'ada' : 'belum' ?>" data-viewed="<?= $viewed ? '1' : '0' ?>">
                                <?php if ($canFullAction): ?>
                                <td class="text-center">
                                    <?php if ($hasTka): ?>
                                        <input type="checkbox" class="form-check-input bulk-item-chk" value="<?= (int)$tr['id'] ?>" onchange="updateBulkCount()">
                                    <?php else: ?>
                                        <input type="checkbox" class="form-check-input" disabled>
                                    <?php endif; ?>
                                </td>
                                <?php endif; ?>
                                <td class="text-muted small"><?= $no++ ?></td>
                                <td>
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($st['nama_siswa']) ?></div>
                                    <div class="small text-muted">
                                        <span class="badge bg-light text-dark border me-1"><?= htmlspecialchars($st['nama_kelas']) ?></span>
                                        NISN: <?= htmlspecialchars(($hasTka && !empty($tr['nisn'])) ? $tr['nisn'] : ($st['nisn'] ?: '-')) ?>
                                    </div>
                                </td>
                                <?php if ($hasTka):
                                    $b1 = tka_abm_predikat_badge($tr['bind_predikat']);
                                    $b2 = tka_abm_predikat_badge($tr['bing_predikat']);
                                    $b3 = tka_abm_predikat_badge($tr['mat_predikat']);
                                    $b4 = tka_abm_predikat_badge($tr['pil1_predikat']);
                                    $b5 = tka_abm_predikat_badge($tr['pil2_predikat']);
                                ?>
                                <td class="text-center">
                                    <div class="fw-bold small"><?= htmlspecialchars($tr['bind_nilai'] ?: '-') ?></div>
                                    <span class="tka-score-pill" style="background:<?= $b1[2] ?>; color:<?= $b1[3] ?>;"><?= $b1[0] ?></span>
                                </td>
                                <td class="text-center">
                                    <div class="fw-bold small"><?= htmlspecialchars($tr['bing_nilai'] ?: '-') ?></div>
                                    <span class="tka-score-pill" style="background:<?= $b2[2] ?>; color:<?= $b2[3] ?>;"><?= $b2[0] ?></span>
                                </td>
                                <td class="text-center">
                                    <div class="fw-bold small"><?= htmlspecialchars($tr['mat_nilai'] ?: '-') ?></div>
                                    <span class="tka-score-pill" style="background:<?= $b3[2] ?>; color:<?= $b3[3] ?>;"><?= $b3[0] ?></span>
                                </td>
                                <td class="small">
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($tr['pil1_mapel'] ?: '-') ?></div>
                                    <span class="fw-bold"><?= htmlspecialchars($tr['pil1_nilai'] ?: '-') ?></span>
                                    <span class="tka-score-pill ms-1" style="background:<?= $b4[2] ?>; color:<?= $b4[3] ?>;"><?= $b4[0] ?></span>
                                </td>
                                <td class="small">
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($tr['pil2_mapel'] ?: '-') ?></div>
                                    <span class="fw-bold"><?= htmlspecialchars($tr['pil2_nilai'] ?: '-') ?></span>
                                    <span class="tka-score-pill ms-1" style="background:<?= $b5[2] ?>; color:<?= $b5[3] ?>;"><?= $b5[0] ?></span>
                                </td>
                                <td class="text-center text-nowrap">
                                    <?php
                                        $detailPayload = json_encode([
                                            'nama'          => $st['nama_siswa'],
                                            'kelas'         => $st['nama_kelas'],
                                            'nisn'          => (!empty($tr['nisn']) ? $tr['nisn'] : ($st['nisn'] ?: '-')),
                                            'nomor_peserta' => (string)($tr['nomor_peserta'] ?? '-'),
                                            'tahun_ajaran'  => (string)($tr['tahun_ajaran'] ?? $tahunAktif),
                                            'bind_nilai'    => (string)($tr['bind_nilai'] ?? '-'),
                                            'bind_predikat' => $b1[0],
                                            'bing_nilai'    => (string)($tr['bing_nilai'] ?? '-'),
                                            'bing_predikat' => $b2[0],
                                            'mat_nilai'     => (string)($tr['mat_nilai'] ?? '-'),
                                            'mat_predikat'  => $b3[0],
                                            'pil1_mapel'    => (string)($tr['pil1_mapel'] ?? 'Pilihan 1'),
                                            'pil1_nilai'    => (string)($tr['pil1_nilai'] ?? '-'),
                                            'pil1_predikat' => $b4[0],
                                            'pil2_mapel'    => (string)($tr['pil2_mapel'] ?? 'Pilihan 2'),
                                            'pil2_nilai'    => (string)($tr['pil2_nilai'] ?? '-'),
                                            'pil2_predikat' => $b5[0],
                                        ], JSON_UNESCAPED_UNICODE);
                                    ?>
                                    <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-2"
                                            data-tka="<?= htmlspecialchars($detailPayload, ENT_QUOTES, 'UTF-8') ?>"
                                            onclick="openDetailTka(this)" title="Lihat Detail Nilai TKA">
                                        <i class="bi bi-eye-fill me-1"></i>Detail
                                    </button>
                                    <?php if ($canFullAction): ?>
                                        <a href="cetak_tka_siswa.php?id=<?= (int)$tr['id'] ?>" target="_blank" class="btn btn-sm btn-outline-success rounded-pill px-2" title="Cetak Hasil Individual">
                                            <i class="bi bi-printer-fill me-1"></i>Cetak
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($viewed): ?>
                                        <span class="badge bg-info-subtle text-info-emphasis rounded-pill" title="Dilihat siswa <?= (int)$tr['view_count'] ?>x"><i class="bi bi-eye-fill"></i> <?= (int)$tr['view_count'] ?></span>
                                    <?php endif; ?>
                                    <?php if ($canFullAction): ?>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus data nilai TKA siswa ini?')">
                                            <input type="hidden" name="action" value="delete_tka">
                                            <input type="hidden" name="tka_id" value="<?= (int)$tr['id'] ?>">
                                            <input type="hidden" name="return_tab" value="tka">
                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2" title="Hapus"><i class="bi bi-trash-fill"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <?php else: ?>
                                <td colspan="5" class="text-center text-muted small fst-italic">Belum ada data nilai TKA</td>
                                <td class="text-center text-muted small">-</td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    <?php elseif ($activeTab === 'abm'): ?>
        <?php if ($canManage): ?>
        <!-- Panel Upload Massal PDF / ZIP ABM (Kelas XI) -->
        <div class="panel-card mb-4">
            <div class="p-3 p-md-4">
                <div class="mb-3">
                    <h5 class="fw-bold mb-0"><i class="bi bi-cloud-arrow-up-fill text-primary me-2"></i>Unggah Hasil PDF ABM (Kelas XI)</h5>
                    <small class="text-muted">Bisa pilih <strong>beberapa file .ZIP kelas sekaligus</strong> (meski ukuran 70MB+) atau banyak file <strong>.PDF</strong>. Arsip ZIP otomatis dibuka di browser dan diunggah 1 per 1 lalu dicocokkan lewat <strong>NISN / Nama Siswa</strong>.</small>
                </div>
                <div class="row g-3 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">Tahun Ajaran</label>
                        <input type="text" id="abmTahunAjaran" class="form-control" value="<?= htmlspecialchars($tahunAktif) ?>" maxlength="20">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-bold">Pilih File .ZIP Kelas (Bisa Banyak) atau File .PDF ABM <span class="text-danger">*</span></label>
                        <input type="file" id="abmFilesInput" class="form-control" accept=".pdf,.zip,application/pdf,application/zip" multiple>
                    </div>
                    <div class="col-md-3 d-grid">
                        <button type="button" id="btnUploadAbm" class="btn btn-primary fw-bold" onclick="startUploadAbmZipOrPdf()">
                            <i class="bi bi-upload me-1"></i>Unggah &amp; Cocokkan ABM
                        </button>
                    </div>
                </div>
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" id="abmCompressChk" checked>
                    <label class="form-check-label small text-muted" for="abmCompressChk">
                        <i class="bi bi-arrows-angle-contract text-success me-1"></i><strong>Kompresi PDF otomatis sebelum diunggah</strong> (~1,96 MB &rarr; ~200 KB, hemat &plusmn;85&ndash;90% ruang disk server, tampilan tetap asli BP3 &amp; tajam dicetak A4)
                    </label>
                </div>
                <div id="abmProgressWrap" class="progress mt-3 d-none" style="height: 20px;">
                    <div id="abmProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary fw-bold" style="width: 0%;">0%</div>
                </div>
                <div id="abmUploadStatus" class="d-none"></div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Tabel Hasil ABM Kelas XI -->
        <div class="panel-card">
            <div class="p-3 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="fw-bold text-dark d-flex align-items-center flex-wrap gap-2">
                    <span><i class="bi bi-table text-primary me-1"></i> Daftar Siswa &amp; Dokumen PDF ABM (Kelas XI)</span>
                    <?php if ($canFullAction): ?>
                    <button type="button" id="btnBulkCetakAbm" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" onclick="bulkCetakAbm()">
                        <i class="bi bi-printer-fill me-1"></i>Bulk Cetak PDF <span id="bulkAbmCountLbl"></span>
                    </button>
                    <?php endif; ?>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <select id="filterKelas" class="form-select form-select-sm" style="width:auto;" onchange="filterTkaTable()">
                        <option value="">Semua Kelas XI</option>
                        <?php foreach ($kelasXI as $idk => $nmk): ?>
                            <option value="<?= (int)$idk ?>"><?= htmlspecialchars($nmk) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="filterStatus" class="form-select form-select-sm" style="width:auto;" onchange="filterTkaTable()">
                        <option value="">Semua Status</option>
                        <option value="ada">Sudah Ada PDF</option>
                        <option value="belum">Belum Ada PDF</option>
                        <option value="dilihat">Sudah Dilihat Siswa</option>
                    </select>
                    <input type="search" id="filterCari" class="form-control form-control-sm" style="width:220px;" placeholder="Cari nama / NIS / NISN..." oninput="filterTkaTable()">
                </div>
            </div>
            <div id="bulkAbmMergeStatus" class="d-none px-3 pt-3"></div>

            <?php if (empty($siswaXI)): ?>
                <div class="p-5 text-center text-muted">Tidak ada data siswa Kelas XI dalam cakupan Anda.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tabelTkaAbm">
                        <thead class="table-light small text-uppercase text-muted">
                            <tr>
                                <?php if ($canFullAction): ?>
                                <th style="width:36px;" class="text-center">
                                    <input type="checkbox" class="form-check-input" id="chkAllBulk" onchange="toggleAllBulkChecks(this)" title="Pilih semua siswa yang tampil">
                                </th>
                                <?php endif; ?>
                                <th style="width:45px;">No</th>
                                <th>Nama Siswa &amp; NIS/NISN</th>
                                <th>Kelas</th>
                                <th>Status PDF ABM</th>
                                <th>Akses Siswa</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($siswaXI as $sid => $st):
                                $doc = $docsByKey['ABM_' . $sid] ?? null;
                                $hasDoc = ($doc !== null);
                                $viewed = ($hasDoc && (int)$doc['download_count'] > 0);
                            ?>
                            <tr data-kelas="<?= (int)$st['id_kelas'] ?>" data-status="<?= $hasDoc ? 'ada' : 'belum' ?>" data-viewed="<?= $viewed ? '1' : '0' ?>">
                                <?php if ($canFullAction): ?>
                                <td class="text-center">
                                    <?php if ($hasDoc): ?>
                                        <input type="checkbox" class="form-check-input bulk-item-chk" value="<?= (int)$doc['id'] ?>" onchange="updateBulkCount()">
                                    <?php else: ?>
                                        <input type="checkbox" class="form-check-input" disabled>
                                    <?php endif; ?>
                                </td>
                                <?php endif; ?>
                                <td class="text-muted small"><?= $no++ ?></td>
                                <td>
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($st['nama_siswa']) ?></div>
                                    <div class="small text-muted">
                                        NIS: <?= htmlspecialchars($st['nis'] ?: '-') ?>
                                        <?php if ($st['nisn'] !== ''): ?> &bull; NISN: <?= htmlspecialchars($st['nisn']) ?><?php endif; ?>
                                    </div>
                                </td>
                                <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($st['nama_kelas']) ?></span></td>
                                <td>
                                    <?php if ($hasDoc): ?>
                                        <span class="badge bg-success-subtle text-success rounded-pill"><i class="bi bi-file-earmark-pdf-fill me-1"></i>Tersedia</span>
                                        <div class="small text-muted mt-1 text-truncate" style="max-width:250px;" title="<?= htmlspecialchars($doc['nama_file_asli']) ?>">
                                            <?= htmlspecialchars($doc['nama_file_asli']) ?> (<?= tka_abm_fmt_size($doc['file_size']) ?>)
                                        </div>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary rounded-pill">Belum Diunggah</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <?php if ($viewed): ?>
                                        <span class="badge bg-info-subtle text-info-emphasis rounded-pill"><i class="bi bi-eye-fill me-1"></i>Dilihat <?= (int)$doc['download_count'] ?>x</span>
                                        <?php if (!empty($doc['last_viewed_at'])): ?>
                                            <div class="text-muted" style="font-size:0.72rem;"><?= date('d M Y H:i', strtotime($doc['last_viewed_at'])) ?></div>
                                        <?php endif; ?>
                                    <?php elseif ($hasDoc): ?>
                                        <span class="text-muted">Belum dibuka siswa</span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center text-nowrap">
                                    <?php if ($hasDoc): ?>
                                        <a href="../../ajax/tka_abm_file.php?id=<?= (int)$doc['id'] ?>" target="_blank" class="btn btn-sm btn-outline-success rounded-pill px-2" title="Lihat PDF">
                                            <i class="bi bi-eye-fill me-1"></i>Lihat
                                        </a>
                                        <?php if ($canFullAction): ?>
                                            <a href="../../ajax/tka_abm_file.php?id=<?= (int)$doc['id'] ?>&download=1" class="btn btn-sm btn-outline-primary rounded-pill px-2" title="Unduh PDF">
                                                <i class="bi bi-download"></i>
                                            </a>
                                        <?php endif; ?>
                                    <?php elseif (!$canFullAction): ?>
                                        <span class="text-muted small">-</span>
                                    <?php endif; ?>
                                    <?php if ($canFullAction): ?>
                                        <button type="button" class="btn btn-sm <?= $hasDoc ? 'btn-outline-secondary' : 'btn-primary' ?> rounded-pill px-2"
                                                onclick="openSingleUpload(<?= (int)$sid ?>, <?= htmlspecialchars(json_encode($st['nama_siswa'] . ' (' . $st['nama_kelas'] . ')'), ENT_QUOTES, 'UTF-8') ?>, 'ABM')">
                                            <i class="bi bi-upload me-1"></i><?= $hasDoc ? 'Ganti' : 'Unggah' ?>
                                        </button>
                                        <?php if ($hasDoc): ?>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Hapus file PDF ABM milik siswa ini?')">
                                                <input type="hidden" name="action" value="delete_doc">
                                                <input type="hidden" name="doc_id" value="<?= (int)$doc['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2" title="Hapus PDF"><i class="bi bi-trash-fill"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    <?php elseif ($activeTab === 'unmatched' && $canManage): ?>
        <!-- Tab Data / File Belum Cocok -->
        <div class="panel-card">
            <div class="p-3 bg-light border-bottom">
                <div class="fw-bold text-dark"><i class="bi bi-exclamation-circle-fill text-danger me-1"></i> Data TKA &amp; File ABM Belum Cocok Otomatis</div>
                <small class="text-muted">Pasangkan data atau file di bawah ke akun siswa yang sesuai.</small>
            </div>
            <?php if ($cntUnmatched === 0): ?>
                <div class="p-5 text-center text-muted">
                    <i class="bi bi-check-circle-fill text-success fs-1 d-block mb-2"></i>
                    Semua data TKA dan file PDF ABM sudah terpasang ke siswa masing-masing!
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-uppercase text-muted">
                            <tr>
                                <th>Jenis</th>
                                <th>Identitas / Nama File</th>
                                <th>Preview</th>
                                <th style="min-width:320px;">Pasangkan ke Siswa</th>
                                <?php if ($canFullAction): ?>
                                <th class="text-center">Hapus</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($unmatchedTka as $ut):
                                $poolXII = !empty($siswaXII) ? $siswaXII : $allStudents;
                                $ub1 = tka_abm_predikat_badge($ut['bind_predikat'] ?? '');
                                $ub2 = tka_abm_predikat_badge($ut['bing_predikat'] ?? '');
                                $ub3 = tka_abm_predikat_badge($ut['mat_predikat'] ?? '');
                                $ub4 = tka_abm_predikat_badge($ut['pil1_predikat'] ?? '');
                                $ub5 = tka_abm_predikat_badge($ut['pil2_predikat'] ?? '');
                                $utPayload = json_encode([
                                    'nama'          => (string)($ut['nama_peserta'] ?? '-'),
                                    'kelas'         => 'Belum Dipasangkan',
                                    'nisn'          => (string)($ut['nisn'] ?? '-'),
                                    'nomor_peserta' => (string)($ut['nomor_peserta'] ?? '-'),
                                    'tahun_ajaran'  => (string)($ut['tahun_ajaran'] ?? $tahunAktif),
                                    'bind_nilai'    => (string)($ut['bind_nilai'] ?? '-'),
                                    'bind_predikat' => $ub1[0],
                                    'bing_nilai'    => (string)($ut['bing_nilai'] ?? '-'),
                                    'bing_predikat' => $ub2[0],
                                    'mat_nilai'     => (string)($ut['mat_nilai'] ?? '-'),
                                    'mat_predikat'  => $ub3[0],
                                    'pil1_mapel'    => (string)($ut['pil1_mapel'] ?? 'Pilihan 1'),
                                    'pil1_nilai'    => (string)($ut['pil1_nilai'] ?? '-'),
                                    'pil1_predikat' => $ub4[0],
                                    'pil2_mapel'    => (string)($ut['pil2_mapel'] ?? 'Pilihan 2'),
                                    'pil2_nilai'    => (string)($ut['pil2_nilai'] ?? '-'),
                                    'pil2_predikat' => $ub5[0],
                                ], JSON_UNESCAPED_UNICODE);
                            ?>
                            <tr>
                                <td><span class="badge bg-success">TKA</span></td>
                                <td class="small">
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($ut['nama_peserta'] ?: '-') ?></div>
                                    <div class="text-muted">NISN: <?= htmlspecialchars($ut['nisn'] ?: '-') ?> &bull; <?= htmlspecialchars($ut['nomor_peserta']) ?></div>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-3"
                                            data-tka="<?= htmlspecialchars($utPayload, ENT_QUOTES, 'UTF-8') ?>"
                                            onclick="openDetailTka(this)">
                                        <i class="bi bi-eye-fill me-1"></i>Detail
                                    </button>
                                </td>
                                <td>
                                    <form method="POST" class="d-flex gap-2">
                                        <input type="hidden" name="action" value="assign_tka_unmatched">
                                        <input type="hidden" name="tka_id" value="<?= (int)$ut['id'] ?>">
                                        <select name="id_siswa" class="form-select form-select-sm" required>
                                            <option value="">-- Pilih Siswa Kelas XII --</option>
                                            <?php foreach ($poolXII as $ps): ?>
                                                <option value="<?= (int)$ps['id_siswa'] ?>">
                                                    <?= htmlspecialchars($ps['nama_kelas'] . ' — ' . $ps['nama_siswa'] . ' (' . ($ps['nisn'] ?: $ps['nis']) . ')') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-primary text-nowrap"><i class="bi bi-link-45deg me-1"></i>Pasangkan</button>
                                    </form>
                                </td>
                                <?php if ($canFullAction): ?>
                                <td class="text-center">
                                    <form method="POST" onsubmit="return confirm('Hapus data TKA ini?')">
                                        <input type="hidden" name="action" value="delete_tka">
                                        <input type="hidden" name="tka_id" value="<?= (int)$ut['id'] ?>">
                                        <input type="hidden" name="return_tab" value="unmatched">
                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2"><i class="bi bi-trash-fill"></i></button>
                                    </form>
                                </td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>

                            <?php foreach ($unmatchedDocs as $ud):
                                $poolSiswa = ($ud['jenis'] === 'ABM') ? $siswaXI : $siswaXII;
                                if (empty($poolSiswa)) $poolSiswa = $allStudents;
                            ?>
                            <tr>
                                <td><span class="badge bg-primary"><?= htmlspecialchars($ud['jenis']) ?> PDF</span></td>
                                <td class="small">
                                    <div class="fw-bold"><?= htmlspecialchars($ud['nama_file_asli']) ?></div>
                                    <div class="text-muted"><?= tka_abm_fmt_size($ud['file_size']) ?> &bull; <?= date('d M Y H:i', strtotime($ud['created_at'])) ?></div>
                                </td>
                                <td>
                                    <a href="../../ajax/tka_abm_file.php?id=<?= (int)$ud['id'] ?>" target="_blank" class="btn btn-sm btn-outline-success rounded-pill px-3">
                                        <i class="bi bi-eye-fill me-1"></i>Lihat PDF
                                    </a>
                                </td>
                                <td>
                                    <form method="POST" class="d-flex gap-2">
                                        <input type="hidden" name="action" value="assign_unmatched">
                                        <input type="hidden" name="doc_id" value="<?= (int)$ud['id'] ?>">
                                        <select name="id_siswa" class="form-select form-select-sm" required>
                                            <option value="">-- Pilih Siswa --</option>
                                            <?php foreach ($poolSiswa as $ps): ?>
                                                <option value="<?= (int)$ps['id_siswa'] ?>">
                                                    <?= htmlspecialchars($ps['nama_kelas'] . ' — ' . $ps['nama_siswa'] . ' (' . ($ps['nis'] ?: '-') . ')') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-primary text-nowrap"><i class="bi bi-link-45deg me-1"></i>Pasangkan</button>
                                    </form>
                                </td>
                                <?php if ($canFullAction): ?>
                                <td class="text-center">
                                    <form method="POST" onsubmit="return confirm('Hapus file PDF ini?')">
                                        <input type="hidden" name="action" value="delete_doc">
                                        <input type="hidden" name="doc_id" value="<?= (int)$ud['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2"><i class="bi bi-trash-fill"></i></button>
                                    </form>
                                </td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Detail Nilai TKA (Read-only untuk semua role) -->
<div class="modal fade" id="modalDetailTka" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header text-white" style="background:linear-gradient(110deg,#043326,#065f46);">
                <h5 class="modal-title"><i class="bi bi-mortarboard-fill me-2"></i>Detail Nilai TKA Siswa</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="p-3 rounded-3 bg-light border mb-3">
                    <div class="fw-bold fs-6 text-dark" id="dt_nama">-</div>
                    <div class="small text-muted mt-1">
                        Kelas: <strong id="dt_kelas">-</strong> &bull;
                        NISN: <strong id="dt_nisn">-</strong> &bull;
                        No. Peserta: <strong id="dt_nopes">-</strong> &bull;
                        TA: <strong id="dt_ta">-</strong>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-light small text-uppercase text-muted">
                            <tr>
                                <th>Mata Pelajaran</th>
                                <th class="text-center" style="width:120px;">Nilai</th>
                                <th class="text-center" style="width:160px;">Kategori / Predikat</th>
                            </tr>
                        </thead>
                        <tbody id="dt_tbody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php if ($canFullAction): ?>
<!-- Modal Upload Satuan -->
<div class="modal fade" id="modalSingleUpload" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload_single">
                <input type="hidden" name="id_siswa" id="su_id_siswa">
                <input type="hidden" name="jenis" id="su_jenis">
                <input type="hidden" name="tahun_ajaran" value="<?= htmlspecialchars($tahunAktif) ?>">
                <div class="modal-header text-white" style="background:linear-gradient(110deg,#064e3b,#0f766e);">
                    <h5 class="modal-title"><i class="bi bi-file-earmark-pdf-fill me-2"></i>Unggah PDF <span id="su_jenis_lbl">ABM</span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3 p-2 rounded-3 bg-light border small">
                        Siswa: <strong id="su_nama_siswa">-</strong>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Pilih File PDF <span class="text-danger">*</span></label>
                        <input type="file" name="pdf_single" class="form-control" accept=".pdf,application/pdf" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-upload me-1"></i>Simpan PDF</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($canManage && $activeTab === 'tka'): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
if (window.pdfjsLib) {
    window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
}
</script>
<script src="../../assets/js/tka-dkhtka-parser.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/tka-dkhtka-parser.js') ?: time() ?>"></script>
<?php elseif ($activeTab === 'abm'): ?>
<script src="https://unpkg.com/pdf-lib@1.17.1/dist/pdf-lib.min.js"></script>
<?php if ($canManage): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
if (window.pdfjsLib) {
    window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
}
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="../../assets/js/abm-zip-uploader.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/abm-zip-uploader.js') ?: time() ?>"></script>
<?php endif; ?>
<?php endif; ?>
<script>
function filterTkaTable() {
    var kls = (document.getElementById('filterKelas') ? document.getElementById('filterKelas').value : '').trim();
    var st  = (document.getElementById('filterStatus') ? document.getElementById('filterStatus').value : '').trim();
    var q   = (document.getElementById('filterCari') ? document.getElementById('filterCari').value : '').trim().toLowerCase();
    var tbl = document.getElementById('tabelTkaAbm');
    if (!tbl) return;
    tbl.querySelectorAll('tbody tr').forEach(function (tr) {
        var okK = !kls || tr.dataset.kelas === kls;
        var okS = true;
        if (st === 'ada') okS = (tr.dataset.status === 'ada');
        else if (st === 'belum') okS = (tr.dataset.status === 'belum');
        else if (st === 'dilihat') okS = (tr.dataset.viewed === '1');
        var okQ = !q || tr.textContent.toLowerCase().indexOf(q) !== -1;
        tr.classList.toggle('d-none', !(okK && okS && okQ));
    });
    updateBulkCount();
}
function toggleAllBulkChecks(master) {
    var tbl = document.getElementById('tabelTkaAbm');
    if (!tbl) return;
    tbl.querySelectorAll('tbody tr:not(.d-none) .bulk-item-chk').forEach(function (cb) {
        cb.checked = !!master.checked;
    });
    updateBulkCount();
}
function getBulkTargetIds() {
    var tbl = document.getElementById('tabelTkaAbm');
    if (!tbl) return [];
    var checked = [];
    tbl.querySelectorAll('tbody tr:not(.d-none) .bulk-item-chk:checked').forEach(function (cb) {
        if (cb.value) checked.push(cb.value);
    });
    if (checked.length > 0) return checked;
    var visible = [];
    tbl.querySelectorAll('tbody tr:not(.d-none) .bulk-item-chk').forEach(function (cb) {
        if (cb.value) visible.push(cb.value);
    });
    return visible;
}
function updateBulkCount() {
    var tbl = document.getElementById('tabelTkaAbm');
    if (!tbl) return;
    var checkedCount = tbl.querySelectorAll('tbody tr:not(.d-none) .bulk-item-chk:checked').length;
    var visibleCount = tbl.querySelectorAll('tbody tr:not(.d-none) .bulk-item-chk').length;
    var txt = checkedCount > 0 ? ('(' + checkedCount + ' terpilih)') : ('(' + visibleCount + ' tampil)');
    var lblTka = document.getElementById('bulkTkaCountLbl');
    var lblAbm = document.getElementById('bulkAbmCountLbl');
    if (lblTka) lblTka.textContent = txt;
    if (lblAbm) lblAbm.textContent = txt;
}
function bulkCetakTka() {
    var tbl = document.getElementById('tabelTkaAbm');
    if (!tbl) return;
    var checked = [];
    tbl.querySelectorAll('tbody tr:not(.d-none) .bulk-item-chk:checked').forEach(function (cb) {
        if (cb.value) checked.push(cb.value);
    });
    if (checked.length > 0) {
        window.open('cetak_tka_bulk.php?ids=' + encodeURIComponent(checked.join(',')), '_blank');
        return;
    }
    var kls = (document.getElementById('filterKelas') ? document.getElementById('filterKelas').value : '').trim();
    var visible = getBulkTargetIds();
    if (visible.length === 0) {
        alert('Belum ada data nilai TKA yang tersedia untuk dicetak.');
        return;
    }
    if (kls !== '') {
        window.open('cetak_tka_bulk.php?kelas=' + encodeURIComponent(kls), '_blank');
    } else if (visible.length <= 150) {
        window.open('cetak_tka_bulk.php?ids=' + encodeURIComponent(visible.join(',')), '_blank');
    } else {
        window.open('cetak_tka_bulk.php?all=1', '_blank');
    }
}
async function bulkCetakAbm() {
    var ids = getBulkTargetIds();
    if (!ids.length) {
        alert('Belum ada dokumen PDF ABM yang tersedia untuk dicetak.');
        return;
    }
    if (ids.length > 50) {
        if (!confirm('Anda akan menggabungkan ' + ids.length + ' file PDF ABM sekaligus. Disarankan filter per kelas terlebih dahulu agar lebih cepat. Tetap lanjutkan?')) {
            return;
        }
    }
    if (typeof window.PDFLib === 'undefined') {
        alert('Library penggabung PDF (pdf-lib) belum termuat. Pastikan koneksi internet aktif lalu muat ulang halaman.');
        return;
    }
    var btn = document.getElementById('btnBulkCetakAbm');
    var box = document.getElementById('bulkAbmMergeStatus');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menggabungkan...';
    box.className = 'px-3 pt-3';
    box.innerHTML = '<div class="alert alert-info mb-0 small py-2">Menyiapkan penggabungan ' + ids.length + ' file PDF ABM...</div>';

    try {
        var mergedPdf = await window.PDFLib.PDFDocument.create();
        for (var i = 0; i < ids.length; i++) {
            box.innerHTML = '<div class="alert alert-info mb-0 small py-2">Menggabungkan PDF ' + (i + 1) + ' dari ' + ids.length + '...</div>';
            var resp = await fetch('../../ajax/tka_abm_file.php?id=' + encodeURIComponent(ids[i]), { credentials: 'same-origin' });
            if (!resp.ok) continue;
            var bytes = await resp.arrayBuffer();
            var srcDoc = await window.PDFLib.PDFDocument.load(bytes);
            var copiedPages = await mergedPdf.copyPages(srcDoc, srcDoc.getPageIndices());
            copiedPages.forEach(function (p) { mergedPdf.addPage(p); });
        }
        var outBytes = await mergedPdf.save();
        var blob = new Blob([outBytes], { type: 'application/pdf' });
        var blobUrl = URL.createObjectURL(blob);
        window.open(blobUrl, '_blank');
        box.innerHTML = '<div class="alert alert-success alert-dismissible fade show mb-0 small py-2"><strong>Berhasil!</strong> ' + ids.length + ' file PDF ABM telah digabungkan dan dibuka di tab baru (siap cetak dengan Ctrl+P). <a href="' + blobUrl + '" target="_blank" class="fw-bold ms-1">Buka lagi</a><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    } catch (err) {
        box.innerHTML = '<div class="alert alert-danger mb-0 small py-2">Gagal menggabungkan PDF ABM: ' + (err && err.message ? err.message : String(err)) + '</div>';
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-printer-fill me-1"></i>Bulk Cetak PDF <span id="bulkAbmCountLbl"></span>';
        updateBulkCount();
    }
}
document.addEventListener('DOMContentLoaded', updateBulkCount);
function openSingleUpload(idSiswa, namaSiswa, jenis) {
    var modalEl = document.getElementById('modalSingleUpload');
    if (!modalEl) return;
    document.getElementById('su_id_siswa').value = idSiswa;
    document.getElementById('su_jenis').value = jenis;
    document.getElementById('su_jenis_lbl').textContent = jenis;
    document.getElementById('su_nama_siswa').textContent = namaSiswa;
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}
function escapeHtmlTka(str) {
    return String(str == null ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}
function openDetailTka(btn) {
    var raw = btn.getAttribute('data-tka');
    if (!raw) return;
    var d;
    try { d = JSON.parse(raw); } catch (e) { return; }
    document.getElementById('dt_nama').textContent = d.nama || '-';
    document.getElementById('dt_kelas').textContent = d.kelas || '-';
    document.getElementById('dt_nisn').textContent = d.nisn || '-';
    document.getElementById('dt_nopes').textContent = d.nomor_peserta || '-';
    document.getElementById('dt_ta').textContent = d.tahun_ajaran || '-';
    var rows = [
        { mapel: 'Bahasa Indonesia (Wajib)', nilai: d.bind_nilai, pred: d.bind_predikat },
        { mapel: 'Bahasa Inggris (Wajib)', nilai: d.bing_nilai, pred: d.bing_predikat },
        { mapel: 'Matematika (Wajib)', nilai: d.mat_nilai, pred: d.mat_predikat },
        { mapel: (d.pil1_mapel || 'Pilihan 1') + ' (Pilihan 1)', nilai: d.pil1_nilai, pred: d.pil1_predikat },
        { mapel: (d.pil2_mapel || 'Pilihan 2') + ' (Pilihan 2)', nilai: d.pil2_nilai, pred: d.pil2_predikat }
    ];
    var html = '';
    for (var i = 0; i < rows.length; i++) {
        html += '<tr>'
            + '<td class="fw-semibold">' + escapeHtmlTka(rows[i].mapel) + '</td>'
            + '<td class="text-center fw-bold fs-6">' + escapeHtmlTka(rows[i].nilai || '-') + '</td>'
            + '<td class="text-center"><span class="badge bg-success-subtle text-success-emphasis rounded-pill px-3">' + escapeHtmlTka(rows[i].pred || '-') + '</span></td>'
            + '</tr>';
    }
    document.getElementById('dt_tbody').innerHTML = html;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalDetailTka')).show();
}
</script>
</body>
</html>

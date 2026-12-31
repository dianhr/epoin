<?php
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_akses.php';

if (!isset($_SESSION['id_guru'])) {
    header("Location: ../../login.php");
    exit;
}

$id_guru  = (int)$_SESSION['id_guru'];
$id_soal  = isset($_GET['id_soal']) ? (int)$_GET['id_soal'] : 0;
$id_paket = isset($_GET['id_paket']) ? (int)$_GET['id_paket'] : 0;
$filter_quiz  = isset($_GET['id_quiz']) ? (int)$_GET['id_quiz'] : 0;
$filter_kelas = isset($_GET['id_kelas']) ? (int)$_GET['id_kelas'] : 0;

// Jika hanya id_soal yang diberikan, cari id_paket dari tabel soal
if ($id_paket <= 0 && $id_soal > 0) {
    $stFind = $conn->prepare("SELECT id_paket FROM soal WHERE id_soal = ? LIMIT 1");
    if ($stFind) {
        $stFind->bind_param('i', $id_soal);
        $stFind->execute();
        $rowFind = $stFind->get_result()->fetch_assoc();
        if ($rowFind) {
            $id_paket = (int)$rowFind['id_paket'];
        }
        $stFind->close();
    }
}

if ($id_paket <= 0) {
    die("ID Paket atau ID Soal tidak ditemukan.");
}

if (!banksoal_can_access_paket($conn, $id_paket, $id_guru)) {
    die("Anda tidak memiliki akses ke paket soal ini (hanya pembuat atau guru mata pelajaran yang sama).");
}

// Ambil info paket soal
$stmtPkt = $conn->prepare("
    SELECT p.*, m.nama_mapel, j.nama_jurusan, g.nama_guru AS pembuat_nama
    FROM paket_soal p
    LEFT JOIN mapel m ON p.id_mapel = m.id_mapel
    LEFT JOIN jurusan j ON m.id_jurusan = j.id_jurusan
    LEFT JOIN guru g ON p.id_guru = g.id_guru
    WHERE p.id_paket = ?
    LIMIT 1
");
$stmtPkt->bind_param('i', $id_paket);
$stmtPkt->execute();
$paket = $stmtPkt->get_result()->fetch_assoc();
$stmtPkt->close();

if (!$paket) {
    die("Paket soal tidak ditemukan.");
}

// Ambil semua soal dalam paket ini
$soal_list = [];
$soal_by_id = [];
$stmtSoal = $conn->prepare("SELECT * FROM soal WHERE id_paket = ? ORDER BY nomor ASC, id_soal ASC");
$stmtSoal->bind_param('i', $id_paket);
$stmtSoal->execute();
$resSoal = $stmtSoal->get_result();
while ($r = $resSoal->fetch_assoc()) {
    $soal_list[] = $r;
    $soal_by_id[(int)$r['id_soal']] = $r;
}
$stmtSoal->close();

$selected_soal = ($id_soal > 0 && isset($soal_by_id[$id_soal])) ? $soal_by_id[$id_soal] : null;
$prev_soal_id = 0;
$next_soal_id = 0;
if ($selected_soal) {
    foreach ($soal_list as $idx => $sItem) {
        if ((int)$sItem['id_soal'] === $id_soal) {
            if ($idx > 0) $prev_soal_id = (int)$soal_list[$idx - 1]['id_soal'];
            if ($idx < count($soal_list) - 1) $next_soal_id = (int)$soal_list[$idx + 1]['id_soal'];
            break;
        }
    }
}

// Cek ketersediaan tabel evaluasi_quiz & evaluasi_hasil
$hasEvaluasiTables = false;
$chkQ = @$conn->query("SHOW TABLES LIKE 'evaluasi_quiz'");
$chkH = @$conn->query("SHOW TABLES LIKE 'evaluasi_hasil'");
if ($chkQ && $chkQ->num_rows > 0 && $chkH && $chkH->num_rows > 0) {
    $hasEvaluasiTables = true;
}

// Ambil daftar quiz yang menggunakan paket ini
$quiz_list = [];
$quiz_ids = [];
if ($hasEvaluasiTables) {
    $stQz = $conn->prepare("
        SELECT q.id_quiz, q.judul_quiz, q.created_at,
               (SELECT COUNT(*) FROM evaluasi_hasil h WHERE h.id_quiz = q.id_quiz) AS jml_peserta
        FROM evaluasi_quiz q
        WHERE q.id_paket = ?
        ORDER BY q.created_at DESC
    ");
    if ($stQz) {
        $stQz->bind_param('i', $id_paket);
        $stQz->execute();
        $resQz = $stQz->get_result();
        while ($qz = $resQz->fetch_assoc()) {
            $quiz_list[] = $qz;
            $quiz_ids[] = (int)$qz['id_quiz'];
        }
        $stQz->close();
    }
}

// Ambil seluruh hasil pengerjaan siswa untuk paket ini (dengan filter quiz & kelas)
$hasil_rows = [];
$kelas_options = [];
if ($hasEvaluasiTables && !empty($quiz_ids)) {
    $inQuiz = implode(',', $quiz_ids);

    // Opsi filter kelas dari peserta yang pernah mengerjakan
    $rKls = @$conn->query("
        SELECT DISTINCT h.id_kelas, COALESCE(k.nama_kelas, CONCAT('Kelas #', h.id_kelas)) AS nama_kelas
        FROM evaluasi_hasil h
        LEFT JOIN tb_kelas k ON k.id_kelas = h.id_kelas
        WHERE h.id_quiz IN ($inQuiz)
        ORDER BY nama_kelas ASC
    ");
    if ($rKls) {
        while ($rk = $rKls->fetch_assoc()) {
            $kelas_options[] = $rk;
        }
    }

    $whereH = ["h.id_quiz IN ($inQuiz)"];
    if ($filter_quiz > 0 && in_array($filter_quiz, $quiz_ids, true)) {
        $whereH[] = "h.id_quiz = " . (int)$filter_quiz;
    }
    if ($filter_kelas > 0) {
        $whereH[] = "h.id_kelas = " . (int)$filter_kelas;
    }
    $sqlHasil = "
        SELECT h.id_hasil, h.id_quiz, h.id_siswa, h.id_kelas, h.nama_siswa, h.nis,
               h.nilai, h.jawaban_json, h.selesai_at,
               COALESCE(k.nama_kelas, '-') AS nama_kelas,
               COALESCE(q.judul_quiz, '-') AS judul_quiz
        FROM evaluasi_hasil h
        LEFT JOIN tb_kelas k ON k.id_kelas = h.id_kelas
        LEFT JOIN evaluasi_quiz q ON q.id_quiz = h.id_quiz
        WHERE " . implode(' AND ', $whereH) . "
        ORDER BY h.nilai DESC, h.nama_siswa ASC
    ";
    $rH = @$conn->query($sqlHasil);
    if ($rH) {
        while ($rh = $rH->fetch_assoc()) {
            $decoded = json_decode((string)($rh['jawaban_json'] ?? ''), true);
            $rh['_answers'] = is_array($decoded) ? $decoded : [];
            $hasil_rows[] = $rh;
        }
    }
}

/**
 * Helper analisis psikometri satu butir soal (Teori Tes Klasik)
 */
function analisis_hitung_butir(array $soalRow, array $hasilRows): array
{
    $sid      = (int)$soalRow['id_soal'];
    $tipe     = strtolower(trim((string)($soalRow['tipe_soal'] ?? 'multichoice')));
    $kunciRaw = strtoupper(trim((string)($soalRow['jawaban'] ?? '')));

    $kunciNorm = $kunciRaw;
    if ($tipe === 'truefalse') {
        $kunciNorm = in_array($kunciRaw, ['TRUE', 'BENAR', '1'], true) ? 'TRUE' : 'FALSE';
    }

    $n = count($hasilRows);
    $benar = 0;
    $salah = 0;
    $kosong = 0;
    $distribusi = [];
    $detail_siswa = [];

    if ($tipe === 'multichoice') {
        foreach (['A', 'B', 'C', 'D', 'E'] as $optKey) {
            $col = 'opsi_' . strtolower($optKey);
            if ($optKey === $kunciNorm || trim(strip_tags((string)($soalRow[$col] ?? ''))) !== '') {
                $distribusi[$optKey] = ['total' => 0, 'atas' => 0, 'bawah' => 0];
            }
        }
        $distribusi['KOSONG'] = ['total' => 0, 'atas' => 0, 'bawah' => 0];
    } elseif ($tipe === 'truefalse') {
        $distribusi['TRUE']   = ['total' => 0, 'atas' => 0, 'bawah' => 0];
        $distribusi['FALSE']  = ['total' => 0, 'atas' => 0, 'bawah' => 0];
        $distribusi['KOSONG'] = ['total' => 0, 'atas' => 0, 'bawah' => 0];
    }

    // Urutkan salinan berdasarkan nilai DESC untuk kelompok atas & bawah (27%)
    $sorted = $hasilRows;
    usort($sorted, function ($a, $b) {
        $na = (float)$a['nilai'];
        $nb = (float)$b['nilai'];
        if ($na === $nb) return 0;
        return ($na < $nb) ? 1 : -1;
    });

    $groupSize = 0;
    if ($n >= 4) {
        $groupSize = ($n >= 8) ? max(1, (int)round($n * 0.27)) : (int)floor($n / 2);
    }

    $atasBenar  = 0;
    $bawahBenar = 0;
    $skorSemua  = [];
    $skorBenar  = [];
    $skorSalah  = [];

    foreach ($sorted as $idx => $hr) {
        $ansRaw = '';
        if (isset($hr['_answers'][$sid])) {
            $ansRaw = trim((string)$hr['_answers'][$sid]);
        } elseif (isset($hr['_answers'][(string)$sid])) {
            $ansRaw = trim((string)$hr['_answers'][(string)$sid]);
        }

        $ansUp = strtoupper($ansRaw);
        $isAtas  = ($groupSize > 0 && $idx < $groupSize);
        $isBawah = ($groupSize > 0 && $idx >= ($n - $groupSize));

        $status = 'salah';
        $ansKey = 'KOSONG';

        if ($tipe === 'essay') {
            if ($ansRaw === '') {
                $kosong++;
                $status = 'kosong';
            } else {
                $benar++; // dihitung "terjawab" untuk essay
                $status = 'terjawab';
            }
            $ansKey = $ansRaw;
        } elseif ($tipe === 'truefalse') {
            $ansNorm = in_array($ansUp, ['TRUE', 'BENAR', '1'], true)
                ? 'TRUE'
                : (in_array($ansUp, ['FALSE', 'SALAH', '0'], true) ? 'FALSE' : '');
            if ($ansNorm === '') {
                $kosong++;
                $salah++;
                $status = 'kosong';
                $ansKey = 'KOSONG';
            } elseif ($ansNorm === $kunciNorm) {
                $benar++;
                $status = 'benar';
                $ansKey = $ansNorm;
            } else {
                $salah++;
                $status = 'salah';
                $ansKey = $ansNorm;
            }
        } else {
            if ($ansUp === '') {
                $kosong++;
                $salah++;
                $status = 'kosong';
                $ansKey = 'KOSONG';
            } elseif ($ansUp === $kunciNorm) {
                $benar++;
                $status = 'benar';
                $ansKey = $ansUp;
            } else {
                $salah++;
                $status = 'salah';
                $ansKey = $ansUp;
            }
        }

        if ($tipe !== 'essay') {
            if (!isset($distribusi[$ansKey])) {
                $distribusi[$ansKey] = ['total' => 0, 'atas' => 0, 'bawah' => 0];
            }
            $distribusi[$ansKey]['total']++;
            if ($isAtas)  $distribusi[$ansKey]['atas']++;
            if ($isBawah) $distribusi[$ansKey]['bawah']++;

            if ($status === 'benar') {
                if ($isAtas)  $atasBenar++;
                if ($isBawah) $bawahBenar++;
                $skorBenar[] = (float)$hr['nilai'];
            } else {
                $skorSalah[] = (float)$hr['nilai'];
            }
            $skorSemua[] = (float)$hr['nilai'];
        }

        $detail_siswa[] = [
            'nama_siswa' => $hr['nama_siswa'],
            'nis'        => $hr['nis'] ?: '-',
            'nama_kelas' => $hr['nama_kelas'],
            'judul_quiz' => $hr['judul_quiz'],
            'jawaban'    => $ansRaw,
            'status'     => $status,
            'nilai'      => (float)$hr['nilai'],
            'kelompok'   => $isAtas ? 'Atas' : ($isBawah ? 'Bawah' : 'Tengah'),
        ];
    }

    // Tingkat Kesukaran (P)
    $p = ($n > 0 && $tipe !== 'essay') ? round($benar / $n, 2) : null;
    $p_label = '-';
    $p_badge = 'secondary';
    if ($p !== null) {
        if ($p > 0.70) {
            $p_label = 'Mudah';
            $p_badge = 'info';
        } elseif ($p >= 0.30) {
            $p_label = 'Sedang (Ideal)';
            $p_badge = 'success';
        } else {
            $p_label = 'Sukar';
            $p_badge = 'danger';
        }
    }

    // Daya Pembeda (D = Pa - Pb)
    $d = ($groupSize > 0 && $tipe !== 'essay')
        ? round(($atasBenar / $groupSize) - ($bawahBenar / $groupSize), 2)
        : null;
    $d_label = '-';
    $d_badge = 'secondary';
    if ($d !== null) {
        if ($d >= 0.40) {
            $d_label = 'Sangat Baik';
            $d_badge = 'success';
        } elseif ($d >= 0.30) {
            $d_label = 'Baik';
            $d_badge = 'primary';
        } elseif ($d >= 0.20) {
            $d_label = 'Cukup';
            $d_badge = 'warning';
        } elseif ($d >= 0.00) {
            $d_label = 'Jelek';
            $d_badge = 'danger';
        } else {
            $d_label = 'Sangat Jelek (Negatif)';
            $d_badge = 'dark';
        }
    }

    // Validitas Point-Biserial (r_pbis)
    $r_pbis = null;
    $r_label = '-';
    $r_badge = 'secondary';
    if ($tipe !== 'essay' && $n >= 3 && count($skorBenar) > 0 && count($skorSalah) > 0) {
        $meanAll = array_sum($skorSemua) / $n;
        $varSum = 0.0;
        foreach ($skorSemua as $xv) {
            $varSum += pow($xv - $meanAll, 2);
        }
        $sd = sqrt($varSum / $n);
        if ($sd > 0) {
            $mean1 = array_sum($skorBenar) / count($skorBenar);
            $mean0 = array_sum($skorSalah) / count($skorSalah);
            $pRaw  = $benar / $n;
            $r_pbis = round((($mean1 - $mean0) / $sd) * sqrt($pRaw * (1 - $pRaw)), 2);
            if ($r_pbis >= 0.30) {
                $r_label = 'Valid';
                $r_badge = 'success';
            } elseif ($r_pbis >= 0.20) {
                $r_label = 'Cukup Valid';
                $r_badge = 'warning';
            } else {
                $r_label = 'Kurang Valid';
                $r_badge = 'danger';
            }
        }
    }

    // Rekomendasi Kualitas Butir
    $rekom = 'Belum Ada Data';
    $rekom_badge = 'secondary';
    if ($tipe === 'essay') {
        $rekom = $n > 0 ? 'Dinilai Manual (Essay)' : 'Belum Ada Data';
        $rekom_badge = 'info';
    } elseif ($n > 0) {
        if ($d !== null) {
            if ($d >= 0.30 && $p >= 0.30 && $p <= 0.70) {
                $rekom = 'Layak Pakai (Diterima)';
                $rekom_badge = 'success';
            } elseif ($d >= 0.20) {
                $rekom = 'Revisi Ringan';
                $rekom_badge = 'warning';
            } else {
                $rekom = 'Perlu Revisi / Ganti';
                $rekom_badge = 'danger';
            }
        } else {
            // Responden < 4: nilai berdasarkan tingkat kesukaran sementara
            $rekom = ($p >= 0.30 && $p <= 0.70) ? 'Indikasi Baik (Sampel Kecil)' : 'Sampel Kecil (< 4 Siswa)';
            $rekom_badge = 'info';
        }
    }

    return [
        'n'            => $n,
        'tipe'         => $tipe,
        'kunci'        => $kunciNorm,
        'benar'        => $benar,
        'salah'        => $salah,
        'kosong'       => $kosong,
        'group_size'   => $groupSize,
        'atas_benar'   => $atasBenar,
        'bawah_benar'  => $bawahBenar,
        'p'            => $p,
        'p_label'      => $p_label,
        'p_badge'      => $p_badge,
        'd'            => $d,
        'd_label'      => $d_label,
        'd_badge'      => $d_badge,
        'r_pbis'       => $r_pbis,
        'r_label'      => $r_label,
        'r_badge'      => $r_badge,
        'rekom'        => $rekom,
        'rekom_badge'  => $rekom_badge,
        'distribusi'   => $distribusi,
        'detail_siswa' => $detail_siswa,
    ];
}

// Hitung analisis untuk mode yang aktif
$analisis_single = $selected_soal ? analisis_hitung_butir($selected_soal, $hasil_rows) : null;
$analisis_paket  = [];
$rekap_kualitas  = ['layak' => 0, 'revisi_ringan' => 0, 'perlu_revisi' => 0, 'lainnya' => 0];
if (!$selected_soal) {
    foreach ($soal_list as $sRow) {
        $st = analisis_hitung_butir($sRow, $hasil_rows);
        $analisis_paket[(int)$sRow['id_soal']] = $st;
        if ($st['rekom_badge'] === 'success') $rekap_kualitas['layak']++;
        elseif ($st['rekom_badge'] === 'warning') $rekap_kualitas['revisi_ringan']++;
        elseif ($st['rekom_badge'] === 'danger') $rekap_kualitas['perlu_revisi']++;
        else $rekap_kualitas['lainnya']++;
    }
}

$filterQueryBase = 'id_paket=' . $id_paket
    . ($filter_quiz > 0 ? '&id_quiz=' . $filter_quiz : '')
    . ($filter_kelas > 0 ? '&id_kelas=' . $filter_kelas : '');

require_once __DIR__ . '/_layout.php';
$extraHead = <<<'HTML'
<style>
.ab-kpi-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 16px;
    height: 100%;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
}
.ab-kpi-label {
    font-size: 0.78rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #64748b;
    font-weight: 700;
}
.ab-kpi-val {
    font-size: 1.65rem;
    font-weight: 800;
    line-height: 1.2;
    margin: 4px 0;
}
.ab-soal-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 16px 18px;
}
.ab-soal-img {
    max-width: 420px;
    max-height: 260px;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
    padding: 4px;
    background: #fff;
}
@media print {
    .no-print, .navbar-fb, .sidebar, .sidebar-overlay, footer { display: none !important; }
    .container-fb { display: block !important; padding: 0 !important; }
    .card { border: 1px solid #ccc !important; box-shadow: none !important; }
}
</style>
HTML;

$pageTitle = $selected_soal
    ? ('Analisis Butir Soal #' . (int)$selected_soal['nomor'])
    : 'Analisis Butir Soal — Rekap Paket';
banksoal_render_layout_start($conn, $pageTitle, $extraHead);
?>

<div class="card shadow-sm mb-3">
    <div class="card-header bg-success text-white">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0">
                    <i class="fas fa-chart-bar me-2"></i>
                    Analisis Butir Soal<?= $selected_soal ? (' — Nomor ' . (int)$selected_soal['nomor']) : ' — Rekap Paket' ?>
                </h5>
                <small class="opacity-75">
                    <?= htmlspecialchars($paket['nama_paket']); ?>
                    &bull; <?= htmlspecialchars($paket['nama_mapel'] ?? '-'); ?>
                    <?php if (!empty($paket['nama_jurusan'])): ?>
                        (<?= htmlspecialchars($paket['nama_jurusan']); ?>)
                    <?php endif; ?>
                    &bull; Semester <?= htmlspecialchars((string)($paket['semester'] ?? '-')); ?>
                </small>
            </div>
            <div class="d-flex flex-wrap gap-2 no-print">
                <a href="soal.php?id_paket=<?= $id_paket; ?>" class="btn btn-light btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Daftar Soal
                </a>
                <?php if ($selected_soal): ?>
                    <a href="analisis_butir.php?<?= $filterQueryBase; ?>" class="btn btn-outline-light btn-sm">
                        <i class="fas fa-table me-1"></i>Rekap Semua Butir
                    </a>
                <?php endif; ?>
                <button type="button" onclick="window.print()" class="btn btn-warning btn-sm text-dark fw-semibold">
                    <i class="fas fa-print me-1"></i>Cetak
                </button>
            </div>
        </div>
    </div>

    <div class="card-body">
        <!-- Filter Sesi Quiz & Kelas -->
        <form method="get" class="row g-2 align-items-end mb-4 no-print">
            <input type="hidden" name="id_paket" value="<?= $id_paket; ?>">
            <?php if ($selected_soal): ?>
                <input type="hidden" name="id_soal" value="<?= $id_soal; ?>">
            <?php endif; ?>
            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Filter Sesi Quiz</label>
                <select name="id_quiz" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="0">-- Semua Quiz Paket Ini (<?= count($quiz_list); ?> sesi) --</option>
                    <?php foreach ($quiz_list as $qz): ?>
                        <option value="<?= (int)$qz['id_quiz']; ?>" <?= $filter_quiz === (int)$qz['id_quiz'] ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($qz['judul_quiz']); ?> (<?= (int)$qz['jml_peserta']; ?> siswa)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Filter Kelas</label>
                <select name="id_kelas" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="0">-- Semua Kelas --</option>
                    <?php foreach ($kelas_options as $ko): ?>
                        <option value="<?= (int)$ko['id_kelas']; ?>" <?= $filter_kelas === (int)$ko['id_kelas'] ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($ko['nama_kelas']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($selected_soal): ?>
            <div class="col-md-5 d-flex justify-content-md-end gap-2">
                <?php if ($prev_soal_id > 0): ?>
                    <a href="analisis_butir.php?id_soal=<?= $prev_soal_id; ?>&<?= $filterQueryBase; ?>" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-chevron-left me-1"></i>Soal Sebelumnya
                    </a>
                <?php endif; ?>
                <?php if ($next_soal_id > 0): ?>
                    <a href="analisis_butir.php?id_soal=<?= $next_soal_id; ?>&<?= $filterQueryBase; ?>" class="btn btn-outline-primary btn-sm">
                        Soal Berikutnya<i class="fas fa-chevron-right ms-1"></i>
                    </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </form>

        <?php if (empty($hasil_rows)): ?>
            <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div>
                    <i class="fas fa-info-circle me-2"></i>
                    <strong>Belum ada data pengerjaan siswa</strong> untuk paket soal ini (atau pada filter quiz/kelas yang dipilih).
                    Analisis tingkat kesukaran, daya pembeda, validitas, dan pengecoh akan otomatis muncul setelah siswa mengerjakan quiz menggunakan paket soal ini.
                </div>
                <a href="../evaluasi/form.php" class="btn btn-sm btn-primary no-print">
                    <i class="fas fa-plus me-1"></i>Buat Quiz dari Paket Ini
                </a>
            </div>
        <?php endif; ?>

        <?php if ($selected_soal && $analisis_single): ?>
            <!-- ===================== MODE 1: DETAIL PER BUTIR SOAL ===================== -->
            <div class="ab-soal-box mb-4">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <div>
                        <span class="badge bg-primary me-1">Nomor <?= (int)$selected_soal['nomor']; ?></span>
                        <span class="badge bg-secondary me-1"><?= htmlspecialchars(strtoupper((string)$selected_soal['tipe_soal'])); ?></span>
                        <?php if ($analisis_single['tipe'] !== 'essay'): ?>
                            <span class="badge bg-success">Kunci: <?= htmlspecialchars($analisis_single['kunci'] ?: '-'); ?></span>
                        <?php endif; ?>
                    </div>
                    <a href="edit_soal.php?id_soal=<?= (int)$selected_soal['id_soal']; ?>" class="btn btn-warning btn-sm no-print">
                        <i class="fas fa-edit me-1"></i>Edit Soal Ini
                    </a>
                </div>
                <div class="fs-6 lh-base">
                    <?= nl2br(htmlspecialchars_decode((string)$selected_soal['pertanyaan'])); ?>
                </div>
                <?php if (!empty($selected_soal['gambar']) && file_exists('../../assets/uploads/soal/' . $selected_soal['gambar'])): ?>
                    <div class="mt-2">
                        <img src="../../assets/uploads/soal/<?= htmlspecialchars($selected_soal['gambar']); ?>" class="ab-soal-img" alt="Gambar Soal">
                    </div>
                <?php endif; ?>
            </div>

            <!-- 4 KPI Cards Psikometri -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="ab-kpi-card">
                        <div class="ab-kpi-label">Total Responden</div>
                        <div class="ab-kpi-val text-primary"><?= (int)$analisis_single['n']; ?> <small class="fs-6 fw-normal text-muted">siswa</small></div>
                        <div class="small text-muted">
                            <?php if ($analisis_single['tipe'] === 'essay'): ?>
                                Terjawab: <strong class="text-success"><?= (int)$analisis_single['benar']; ?></strong> &bull;
                                Kosong: <strong class="text-secondary"><?= (int)$analisis_single['kosong']; ?></strong>
                            <?php else: ?>
                                Benar: <strong class="text-success"><?= (int)$analisis_single['benar']; ?></strong> &bull;
                                Salah: <strong class="text-danger"><?= (int)$analisis_single['salah']; ?></strong>
                                <?php if ($analisis_single['kosong'] > 0): ?>
                                    (Kosong: <?= (int)$analisis_single['kosong']; ?>)
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="ab-kpi-card">
                        <div class="ab-kpi-label">Tingkat Kesukaran (P)</div>
                        <div class="ab-kpi-val text-<?= $analisis_single['p_badge']; ?>">
                            <?= $analisis_single['p'] !== null ? number_format($analisis_single['p'], 2) : '-'; ?>
                        </div>
                        <span class="badge bg-<?= $analisis_single['p_badge']; ?>"><?= htmlspecialchars($analisis_single['p_label']); ?></span>
                        <div class="small text-muted mt-1" style="font-size:0.74rem;">Ideal: 0.30 – 0.70</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="ab-kpi-card">
                        <div class="ab-kpi-label">Daya Pembeda (D)</div>
                        <div class="ab-kpi-val text-<?= $analisis_single['d_badge']; ?>">
                            <?= $analisis_single['d'] !== null ? number_format($analisis_single['d'], 2) : '-'; ?>
                        </div>
                        <span class="badge bg-<?= $analisis_single['d_badge']; ?>"><?= htmlspecialchars($analisis_single['d_label']); ?></span>
                        <div class="small text-muted mt-1" style="font-size:0.74rem;">
                            <?php if ($analisis_single['group_size'] > 0): ?>
                                Atas: <?= (int)$analisis_single['atas_benar']; ?>/<?= (int)$analisis_single['group_size']; ?> &bull;
                                Bawah: <?= (int)$analisis_single['bawah_benar']; ?>/<?= (int)$analisis_single['group_size']; ?>
                            <?php else: ?>
                                Minimal 4 responden
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="ab-kpi-card">
                        <div class="ab-kpi-label">Validitas (r<sub>pbis</sub>) &amp; Status</div>
                        <div class="ab-kpi-val text-<?= $analisis_single['r_badge']; ?>">
                            <?= $analisis_single['r_pbis'] !== null ? number_format($analisis_single['r_pbis'], 2) : '-'; ?>
                        </div>
                        <span class="badge bg-<?= $analisis_single['rekom_badge']; ?>"><?= htmlspecialchars($analisis_single['rekom']); ?></span>
                        <div class="small text-muted mt-1" style="font-size:0.74rem;">Validitas: <?= htmlspecialchars($analisis_single['r_label']); ?></div>
                    </div>
                </div>
            </div>

            <?php if ($analisis_single['tipe'] !== 'essay'): ?>
            <!-- Analisis Pengecoh (Distractor Analysis) -->
            <h6 class="fw-bold mb-2"><i class="fas fa-tasks text-success me-2"></i>Analisis Pengecoh (Distribusi Pilihan Jawaban)</h6>
            <div class="table-responsive mb-4">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr>
                            <th style="width:85px;" class="text-center">Opsi</th>
                            <th>Isi Pilihan Jawaban</th>
                            <th style="width:180px;">Distribusi Pemilih</th>
                            <th style="width:110px;" class="text-center">Kel. Atas / Bawah</th>
                            <th style="width:165px;" class="text-center">Kualitas Pengecoh</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($analisis_single['distribusi'] as $optKey => $dInfo):
                            $cntOpt = (int)$dInfo['total'];
                            $pctOpt = $analisis_single['n'] > 0 ? round(($cntOpt / $analisis_single['n']) * 100, 1) : 0;
                            $isKunci = ($optKey === $analisis_single['kunci']);

                            $opsiTeks = '';
                            if ($optKey === 'KOSONG') {
                                $opsiTeks = '<em class="text-muted">Tidak dijawab / kosong</em>';
                            } elseif ($analisis_single['tipe'] === 'truefalse') {
                                $opsiTeks = ($optKey === 'TRUE') ? 'Benar (True)' : 'Salah (False)';
                            } else {
                                $colName = 'opsi_' . strtolower($optKey);
                                $opsiTeks = nl2br(htmlspecialchars_decode((string)($selected_soal[$colName] ?? '-')));
                            }

                            if ($isKunci) {
                                $qBadge = '<span class="badge bg-success"><i class="fas fa-check me-1"></i>Kunci Jawaban</span>';
                            } elseif ($optKey === 'KOSONG') {
                                $qBadge = '<span class="badge bg-secondary">Tidak Dijawab</span>';
                            } elseif ($analisis_single['n'] === 0) {
                                $qBadge = '<span class="badge bg-secondary">-</span>';
                            } elseif ($cntOpt === 0) {
                                $qBadge = '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Tidak Dipilih (0%)</span>';
                            } elseif ($pctOpt >= 5.0) {
                                $qBadge = '<span class="badge bg-primary-subtle text-primary border border-primary-subtle">Pengecoh Efektif</span>';
                            } else {
                                $qBadge = '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Kurang Efektif (&lt;5%)</span>';
                            }
                        ?>
                        <tr class="<?= $isKunci ? 'table-success' : ''; ?>">
                            <td class="text-center fw-bold">
                                <span class="badge <?= $isKunci ? 'bg-success' : ($optKey === 'KOSONG' ? 'bg-secondary' : 'bg-primary'); ?>">
                                    <?= htmlspecialchars($optKey); ?>
                                </span>
                            </td>
                            <td class="small"><?= $opsiTeks; ?></td>
                            <td>
                                <div class="d-flex justify-content-between small mb-1">
                                    <strong><?= $cntOpt; ?> siswa</strong>
                                    <span><?= $pctOpt; ?>%</span>
                                </div>
                                <div class="progress" style="height:7px;">
                                    <div class="progress-bar <?= $isKunci ? 'bg-success' : 'bg-primary'; ?>" style="width:<?= min(100, $pctOpt); ?>%;"></div>
                                </div>
                            </td>
                            <td class="text-center small text-nowrap">
                                <span class="text-success fw-semibold"><?= (int)$dInfo['atas']; ?></span>
                                /
                                <span class="text-danger fw-semibold"><?= (int)$dInfo['bawah']; ?></span>
                            </td>
                            <td class="text-center"><?= $qBadge; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <!-- Daftar Jawaban Siswa -->
            <?php if (!empty($analisis_single['detail_siswa'])): ?>
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                <h6 class="fw-bold mb-0"><i class="fas fa-users text-primary me-2"></i>Rincian Jawaban Siswa (<?= count($analisis_single['detail_siswa']); ?>)</h6>
                <input type="search" id="cariSiswaAnalisis" class="form-control form-control-sm no-print" style="width:240px;" placeholder="Cari nama / NIS / kelas...">
            </div>
            <div class="table-responsive" style="max-height: 420px;">
                <table class="table table-sm table-bordered table-hover align-middle mb-0" id="tabelSiswaAnalisis">
                    <thead class="table-light small text-uppercase">
                        <tr>
                            <th style="width:45px;" class="text-center">No</th>
                            <th>Nama Siswa</th>
                            <th>Kelas</th>
                            <th>Quiz</th>
                            <th>Jawaban Siswa</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Nilai Quiz</th>
                            <th class="text-center">Kelompok</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $noS = 1; foreach ($analisis_single['detail_siswa'] as $ds): ?>
                        <tr>
                            <td class="text-center small"><?= $noS++; ?></td>
                            <td class="small">
                                <strong><?= htmlspecialchars($ds['nama_siswa']); ?></strong>
                                <div class="text-muted" style="font-size:0.75rem;">NIS: <?= htmlspecialchars($ds['nis']); ?></div>
                            </td>
                            <td class="small"><?= htmlspecialchars($ds['nama_kelas']); ?></td>
                            <td class="small text-muted"><?= htmlspecialchars($ds['judul_quiz']); ?></td>
                            <td class="small">
                                <?= $ds['jawaban'] !== '' ? nl2br(htmlspecialchars($ds['jawaban'])) : '<em class="text-muted">Kosong</em>'; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($ds['status'] === 'benar'): ?>
                                    <span class="badge bg-success">Benar</span>
                                <?php elseif ($ds['status'] === 'terjawab'): ?>
                                    <span class="badge bg-info text-dark">Terjawab</span>
                                <?php elseif ($ds['status'] === 'kosong'): ?>
                                    <span class="badge bg-secondary">Kosong</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Salah</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center small fw-bold"><?= number_format($ds['nilai'], 1); ?></td>
                            <td class="text-center">
                                <?php if ($ds['kelompok'] === 'Atas'): ?>
                                    <span class="badge bg-success-subtle text-success">Atas (27%)</span>
                                <?php elseif ($ds['kelompok'] === 'Bawah'): ?>
                                    <span class="badge bg-danger-subtle text-danger">Bawah (27%)</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-secondary border">Tengah</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

        <?php else: ?>
            <!-- ===================== MODE 2: REKAP SELURUH PAKET SOAL ===================== -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3">
                    <div class="ab-kpi-card">
                        <div class="ab-kpi-label">Total Responden</div>
                        <div class="ab-kpi-val text-primary"><?= count($hasil_rows); ?></div>
                        <div class="small text-muted"><?= count($soal_list); ?> butir soal</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="ab-kpi-card">
                        <div class="ab-kpi-label">Layak Pakai</div>
                        <div class="ab-kpi-val text-success"><?= (int)$rekap_kualitas['layak']; ?></div>
                        <div class="small text-muted">Ideal &amp; daya pembeda baik</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="ab-kpi-card">
                        <div class="ab-kpi-label">Revisi Ringan</div>
                        <div class="ab-kpi-val text-warning"><?= (int)$rekap_kualitas['revisi_ringan']; ?></div>
                        <div class="small text-muted">Perlu penyesuaian minor</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="ab-kpi-card">
                        <div class="ab-kpi-label">Perlu Revisi / Ganti</div>
                        <div class="ab-kpi-val text-danger"><?= (int)$rekap_kualitas['perlu_revisi']; ?></div>
                        <div class="small text-muted">Daya pembeda jelek/negatif</div>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead class="table-dark small">
                        <tr>
                            <th class="text-center" style="width:55px;">No</th>
                            <th>Cuplikan Pertanyaan</th>
                            <th class="text-center" style="width:70px;">Kunci</th>
                            <th class="text-center" style="width:100px;">Benar / N</th>
                            <th class="text-center" style="width:130px;">Kesukaran (P)</th>
                            <th class="text-center" style="width:130px;">Daya Pembeda (D)</th>
                            <th class="text-center" style="width:110px;">Validitas (r)</th>
                            <th class="text-center" style="width:145px;">Rekomendasi</th>
                            <th class="text-center no-print" style="width:95px;">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($soal_list)): ?>
                            <tr><td colspan="9" class="text-center text-muted py-4">Belum ada soal pada paket ini.</td></tr>
                        <?php else: foreach ($soal_list as $sRow):
                            $sid = (int)$sRow['id_soal'];
                            $st  = $analisis_paket[$sid];
                            $cuplikan = trim(strip_tags((string)$sRow['pertanyaan']));
                            if (strlen($cuplikan) > 100) $cuplikan = substr($cuplikan, 0, 100) . '...';
                        ?>
                        <tr>
                            <td class="text-center fw-bold"><?= (int)$sRow['nomor']; ?></td>
                            <td class="small"><?= htmlspecialchars($cuplikan); ?></td>
                            <td class="text-center">
                                <span class="badge bg-success"><?= htmlspecialchars($st['tipe'] === 'essay' ? 'Essay' : ($st['kunci'] ?: '-')); ?></span>
                            </td>
                            <td class="text-center small">
                                <strong><?= (int)$st['benar']; ?></strong> / <?= (int)$st['n']; ?>
                            </td>
                            <td class="text-center small">
                                <?php if ($st['p'] !== null): ?>
                                    <div class="fw-bold"><?= number_format($st['p'], 2); ?></div>
                                    <span class="badge bg-<?= $st['p_badge']; ?>" style="font-size:0.7rem;"><?= htmlspecialchars($st['p_label']); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center small">
                                <?php if ($st['d'] !== null): ?>
                                    <div class="fw-bold"><?= number_format($st['d'], 2); ?></div>
                                    <span class="badge bg-<?= $st['d_badge']; ?>" style="font-size:0.7rem;"><?= htmlspecialchars($st['d_label']); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center small">
                                <?php if ($st['r_pbis'] !== null): ?>
                                    <div class="fw-bold"><?= number_format($st['r_pbis'], 2); ?></div>
                                    <span class="badge bg-<?= $st['r_badge']; ?>" style="font-size:0.7rem;"><?= htmlspecialchars($st['r_label']); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-<?= $st['rekom_badge']; ?>"><?= htmlspecialchars($st['rekom']); ?></span>
                            </td>
                            <td class="text-center no-print">
                                <a href="analisis_butir.php?id_soal=<?= $sid; ?>&<?= $filterQueryBase; ?>" class="btn btn-sm btn-outline-success">
                                    <i class="fas fa-chart-bar me-1"></i>Detail
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    const inp = document.getElementById('cariSiswaAnalisis');
    if (!inp) return;
    inp.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        document.querySelectorAll('#tabelSiswaAnalisis tbody tr').forEach(tr => {
            tr.classList.toggle('d-none', q !== '' && !tr.textContent.toLowerCase().includes(q));
        });
    });
})();
</script>

<?php banksoal_render_layout_end(); ?>

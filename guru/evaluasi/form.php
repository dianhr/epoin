<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true) || empty($_SESSION['id_guru'])) {
    header('Location: ../../login.php');
    exit;
}

evaluasi_ensure_tables($conn);

$id_guru = (int)$_SESSION['id_guru'];

// AJAX: Ambil daftar butir soal dari suatu paket (untuk mode Campuran Multi-Paket)
if (isset($_GET['ajax_soal_paket'])) {
    header('Content-Type: application/json; charset=utf-8');
    $pid = (int)$_GET['ajax_soal_paket'];
    if ($pid <= 0 || !banksoal_can_access_paket($conn, $pid, $id_guru)) {
        echo json_encode(['ok' => false, 'message' => 'Anda tidak memiliki akses ke paket soal ini.']);
        exit;
    }
    $items = [];
    $stS = $conn->prepare("SELECT id_soal, nomor, tipe_soal, pertanyaan, skor FROM soal WHERE id_paket = ? ORDER BY nomor ASC, id_soal ASC");
    if ($stS) {
        $stS->bind_param('i', $pid);
        if ($stS->execute()) {
            $rs = $stS->get_result();
            while ($r = $rs->fetch_assoc()) {
                $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string)($r['pertanyaan'] ?? '')), ENT_QUOTES, 'UTF-8')));
                if (mb_strlen($plain) > 130) {
                    $plain = mb_substr($plain, 0, 130) . '...';
                }
                if ($plain === '') $plain = '(Soal bergambar / tanpa teks)';
                $items[] = [
                    'id_soal'    => (int)$r['id_soal'],
                    'nomor'      => (int)($r['nomor'] ?? 0),
                    'tipe_soal'  => (string)($r['tipe_soal'] ?? 'pg'),
                    'pertanyaan' => $plain,
                    'skor'       => (float)($r['skor'] ?? 1),
                ];
            }
        }
        $stS->close();
    }
    echo json_encode(['ok' => true, 'id_paket' => $pid, 'items' => $items], JSON_UNESCAPED_UNICODE);
    exit;
}

$id_quiz = (int)($_GET['id'] ?? 0);
$is_edit = $id_quiz > 0;
$error = '';
$sumber_mode = 'single';
$selected_soal_seed = []; // [{id_soal, id_paket, nama_paket, nomor}]

$quiz = [
    'id_paket'        => 0,
    'judul_quiz'      => '',
    'deskripsi'       => '',
    'durasi_menit'    => 30,
    'waktu_mulai'     => date('Y-m-d\TH:i'),
    'waktu_selesai'   => date('Y-m-d\TH:i', strtotime('+7 days')),
    'acak_soal'       => 0,
    'tampilkan_nilai' => 1,
    'status'          => 'aktif',
];
$selected_kelas = [];

if ($is_edit) {
    $stmt = $conn->prepare("SELECT * FROM evaluasi_quiz WHERE id_quiz = ? AND id_guru = ? LIMIT 1");
    $stmt->bind_param('ii', $id_quiz, $id_guru);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        header('Location: index.php');
        exit;
    }

    $quiz = $row;
    $quiz['waktu_mulai'] = !empty($row['waktu_mulai']) ? date('Y-m-d\TH:i', strtotime($row['waktu_mulai'])) : '';
    $quiz['waktu_selesai'] = !empty($row['waktu_selesai']) ? date('Y-m-d\TH:i', strtotime($row['waktu_selesai'])) : '';

    $stmtK = $conn->prepare("SELECT id_kelas FROM evaluasi_quiz_kelas WHERE id_quiz = ?");
    $stmtK->bind_param('i', $id_quiz);
    $stmtK->execute();
    $resK = $stmtK->get_result();
    while ($rk = $resK->fetch_assoc()) {
        $selected_kelas[] = (int)$rk['id_kelas'];
    }
    $stmtK->close();

    // Cek apakah quiz menggunakan mode Campuran Multi-Paket (evaluasi_quiz_soal)
    $stQS = @$conn->prepare("
        SELECT qs.id_soal, s.id_paket, s.nomor, p.nama_paket
        FROM evaluasi_quiz_soal qs
        INNER JOIN soal s ON s.id_soal = qs.id_soal
        LEFT JOIN paket_soal p ON p.id_paket = s.id_paket
        WHERE qs.id_quiz = ?
        ORDER BY qs.urutan ASC, qs.id ASC
    ");
    if ($stQS) {
        $stQS->bind_param('i', $id_quiz);
        if ($stQS->execute()) {
            $resQS = $stQS->get_result();
            while ($rqs = $resQS->fetch_assoc()) {
                $selected_soal_seed[] = [
                    'id_soal'    => (int)$rqs['id_soal'],
                    'id_paket'   => (int)$rqs['id_paket'],
                    'nama_paket' => (string)($rqs['nama_paket'] ?? ('Paket #' . (int)$rqs['id_paket'])),
                    'nomor'      => (int)($rqs['nomor'] ?? 0),
                ];
            }
        }
        $stQS->close();
    }
    if (!empty($selected_soal_seed)) {
        $sumber_mode = 'multi';
    }
}

$paket_list = evaluasi_get_accessible_paket($conn, $id_guru);
$kelas_groups = evaluasi_get_kelas_options($conn, $id_guru);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sumber_mode = (($_POST['sumber_mode'] ?? 'single') === 'multi') ? 'multi' : 'single';
    $id_paket = (int)($_POST['id_paket'] ?? 0);
    $judul_quiz = trim($_POST['judul_quiz'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $durasi_menit = max(1, (int)($_POST['durasi_menit'] ?? 30));
    $waktu_mulai_raw = trim($_POST['waktu_mulai'] ?? '');
    $waktu_selesai_raw = trim($_POST['waktu_selesai'] ?? '');
    $acak_soal = isset($_POST['acak_soal']) ? 1 : 0;
    $tampilkan_nilai = isset($_POST['tampilkan_nilai']) ? 1 : 0;
    $status = $_POST['status'] ?? 'aktif';
    if (!in_array($status, ['draft', 'aktif', 'selesai'], true)) {
        $status = 'aktif';
    }

    $kelas_ids_raw = $_POST['kelas_ids'] ?? [];
    if (!is_array($kelas_ids_raw)) {
        $kelas_ids_raw = [];
    }
    $selected_kelas = array_values(array_unique(array_filter(array_map('intval', $kelas_ids_raw), function ($v) {
        return $v > 0;
    })));

    // Jika mode multi-paket, validasi seluruh id_soal terpilih
    $validated_multi_soal = []; // [['id_soal'=>int, 'id_paket'=>int, 'nama_paket'=>string, 'nomor'=>int]]
    if ($sumber_mode === 'multi') {
        $rawSoalIds = $_POST['selected_soal_ids'] ?? [];
        if (!is_array($rawSoalIds)) $rawSoalIds = [];
        $reqSoalIds = array_values(array_unique(array_filter(array_map('intval', $rawSoalIds), static fn($v) => $v > 0)));
        if (!empty($reqSoalIds)) {
            $inS = implode(',', $reqSoalIds);
            $soalMetaMap = [];
            if ($resSM = $conn->query("SELECT s.id_soal, s.id_paket, s.nomor, p.nama_paket FROM soal s LEFT JOIN paket_soal p ON p.id_paket = s.id_paket WHERE s.id_soal IN ($inS)")) {
                while ($rsm = $resSM->fetch_assoc()) {
                    $soalMetaMap[(int)$rsm['id_soal']] = $rsm;
                }
            }
            $pktAccessCache = [];
            foreach ($reqSoalIds as $sid) {
                if (!isset($soalMetaMap[$sid])) continue;
                $pid = (int)$soalMetaMap[$sid]['id_paket'];
                if (!array_key_exists($pid, $pktAccessCache)) {
                    $pktAccessCache[$pid] = banksoal_can_access_paket($conn, $pid, $id_guru);
                }
                if ($pktAccessCache[$pid]) {
                    $validated_multi_soal[] = [
                        'id_soal'    => $sid,
                        'id_paket'   => $pid,
                        'nama_paket' => (string)($soalMetaMap[$sid]['nama_paket'] ?? ('Paket #' . $pid)),
                        'nomor'      => (int)($soalMetaMap[$sid]['nomor'] ?? 0),
                    ];
                }
            }
            $selected_soal_seed = $validated_multi_soal;
            if (!empty($validated_multi_soal)) {
                $id_paket = $validated_multi_soal[0]['id_paket'];
            }
        } else {
            $selected_soal_seed = [];
        }
    }

    $quiz['id_paket'] = $id_paket;
    $quiz['judul_quiz'] = $judul_quiz;
    $quiz['deskripsi'] = $deskripsi;
    $quiz['durasi_menit'] = $durasi_menit;
    $quiz['waktu_mulai'] = $waktu_mulai_raw;
    $quiz['waktu_selesai'] = $waktu_selesai_raw;
    $quiz['acak_soal'] = $acak_soal;
    $quiz['tampilkan_nilai'] = $tampilkan_nilai;
    $quiz['status'] = $status;

    $waktu_mulai_db = ($waktu_mulai_raw !== '') ? date('Y-m-d H:i:s', strtotime($waktu_mulai_raw)) : null;
    $waktu_selesai_db = ($waktu_selesai_raw !== '') ? date('Y-m-d H:i:s', strtotime($waktu_selesai_raw)) : null;

    if ($judul_quiz === '') {
        $error = 'Judul quiz wajib diisi.';
    } elseif ($sumber_mode === 'single' && ($id_paket <= 0 || !banksoal_can_access_paket($conn, $id_paket, $id_guru))) {
        $error = 'Pilih paket Bank Soal yang valid (milik Anda atau grup mata pelajaran Anda).';
    } elseif ($sumber_mode === 'multi' && empty($validated_multi_soal)) {
        $error = 'Pilih minimal 1 butir soal dari satu atau beberapa paket Bank Soal pada mode Campuran Multi-Paket.';
    } elseif (empty($selected_kelas)) {
        $error = 'Pilih minimal 1 kelas tujuan untuk membagikan quiz ini.';
    } elseif ($waktu_mulai_db !== null && $waktu_selesai_db !== null && strtotime($waktu_selesai_db) <= strtotime($waktu_mulai_db)) {
        $error = 'Waktu selesai harus lebih akhir daripada waktu mulai.';
    } else {
        $jmlSoal = 0;
        if ($sumber_mode === 'multi') {
            $jmlSoal = count($validated_multi_soal);
        } else {
            $cntStmt = $conn->prepare("SELECT COUNT(*) AS total FROM soal WHERE id_paket = ?");
            $cntStmt->bind_param('i', $id_paket);
            $cntStmt->execute();
            $jmlSoal = (int)($cntStmt->get_result()->fetch_assoc()['total'] ?? 0);
            $cntStmt->close();
        }

        if ($jmlSoal <= 0) {
            $error = 'Paket Bank Soal yang dipilih belum memiliki soal. Tambahkan soal terlebih dahulu di menu Bank Soal.';
        } else {
            $conn->begin_transaction();
            try {
                if ($is_edit) {
                    $upd = $conn->prepare("
                        UPDATE evaluasi_quiz
                        SET id_paket = ?, judul_quiz = ?, deskripsi = ?, durasi_menit = ?,
                            waktu_mulai = ?, waktu_selesai = ?, acak_soal = ?, tampilkan_nilai = ?, status = ?
                        WHERE id_quiz = ? AND id_guru = ?
                    ");
                    $upd->bind_param(
                        'ississiisii',
                        $id_paket,
                        $judul_quiz,
                        $deskripsi,
                        $durasi_menit,
                        $waktu_mulai_db,
                        $waktu_selesai_db,
                        $acak_soal,
                        $tampilkan_nilai,
                        $status,
                        $id_quiz,
                        $id_guru
                    );
                    if (!$upd->execute()) {
                        throw new Exception('Gagal memperbarui quiz: ' . $upd->error);
                    }
                    $upd->close();
                    $target_quiz_id = $id_quiz;
                } else {
                    $token = evaluasi_generate_token();
                    $ins = $conn->prepare("
                        INSERT INTO evaluasi_quiz
                        (id_guru, id_paket, judul_quiz, deskripsi, durasi_menit, waktu_mulai, waktu_selesai, acak_soal, tampilkan_nilai, status, share_token)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $ins->bind_param(
                        'iississiiss',
                        $id_guru,
                        $id_paket,
                        $judul_quiz,
                        $deskripsi,
                        $durasi_menit,
                        $waktu_mulai_db,
                        $waktu_selesai_db,
                        $acak_soal,
                        $tampilkan_nilai,
                        $status,
                        $token
                    );
                    if (!$ins->execute()) {
                        throw new Exception('Gagal membuat quiz: ' . $ins->error);
                    }
                    $target_quiz_id = (int)$conn->insert_id;
                    $ins->close();
                }

                // Sinkronkan butir soal campuran (jika mode multi) atau bersihkan (jika mode single)
                $delQS = $conn->prepare("DELETE FROM evaluasi_quiz_soal WHERE id_quiz = ?");
                $delQS->bind_param('i', $target_quiz_id);
                $delQS->execute();
                $delQS->close();

                if ($sumber_mode === 'multi' && !empty($validated_multi_soal)) {
                    $insQS = $conn->prepare("INSERT INTO evaluasi_quiz_soal (id_quiz, id_soal, id_paket, urutan) VALUES (?, ?, ?, ?)");
                    $urut = 1;
                    foreach ($validated_multi_soal as $vs) {
                        $sidV = (int)$vs['id_soal'];
                        $pidV = (int)$vs['id_paket'];
                        $insQS->bind_param('iiii', $target_quiz_id, $sidV, $pidV, $urut);
                        $insQS->execute();
                        $urut++;
                    }
                    $insQS->close();
                }

                // Sinkronkan kelas tujuan
                $delK = $conn->prepare("DELETE FROM evaluasi_quiz_kelas WHERE id_quiz = ?");
                $delK->bind_param('i', $target_quiz_id);
                $delK->execute();
                $delK->close();

                $insK = $conn->prepare("INSERT INTO evaluasi_quiz_kelas (id_quiz, id_kelas) VALUES (?, ?)");
                foreach ($selected_kelas as $idk) {
                    $insK->bind_param('ii', $target_quiz_id, $idk);
                    $insK->execute();
                }
                $insK->close();

                $conn->commit();
                $msg = $is_edit ? 'Quiz berhasil diperbarui.' : 'Quiz berhasil dibuat dan siap dibagikan ke kelas tujuan.';
                header('Location: index.php?msg=' . urlencode($msg));
                exit;
            } catch (Throwable $e) {
                $conn->rollback();
                $error = $e->getMessage();
            }
        }
    }
}

evaluasi_render_layout_start($conn, $is_edit ? 'Edit Quiz Evaluasi' : 'Buat Quiz Evaluasi');
?>

<div class="card shadow-sm border-0 rounded-4 overflow-hidden">
    <div class="card-header bg-primary text-white py-3 d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold">
            <i class="fas fa-<?= $is_edit ? 'edit' : 'plus-circle' ?> me-2"></i>
            <?= $is_edit ? 'Edit Quiz Evaluasi' : 'Buat Quiz Evaluasi Baru' ?>
        </h5>
        <a href="index.php" class="btn btn-light btn-sm fw-semibold">
            <i class="fas fa-arrow-left me-1"></i> Kembali
        </a>
    </div>
    <div class="card-body p-4">
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger rounded-3">
                <i class="fas fa-exclamation-triangle me-1"></i> <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if (empty($paket_list)): ?>
            <div class="alert alert-warning rounded-3">
                Belum ada paket Bank Soal yang tersedia untuk mata pelajaran Anda.
                <a href="../banksoal/tambah_paket.php" class="alert-link">Buat paket soal dulu di sini</a>.
            </div>
        <?php endif; ?>

        <form method="POST" class="row g-3">
            <div class="col-md-7">
                <label class="form-label fw-semibold">Judul Quiz <span class="text-danger">*</span></label>
                <input type="text" name="judul_quiz" class="form-control" required placeholder="Contoh: Quiz Bab 1 - Pemrograman Dasar" value="<?= htmlspecialchars($quiz['judul_quiz'], ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <div class="col-md-5">
                <label class="form-label fw-semibold">Status Quiz</label>
                <select name="status" class="form-select">
                    <option value="aktif" <?= ($quiz['status'] === 'aktif') ? 'selected' : '' ?>>Aktif (Bisa dikerjakan siswa)</option>
                    <option value="draft" <?= ($quiz['status'] === 'draft') ? 'selected' : '' ?>>Draft (Belum dibuka)</option>
                    <option value="selesai" <?= ($quiz['status'] === 'selesai') ? 'selected' : '' ?>>Selesai (Ditutup)</option>
                </select>
            </div>

            <div class="col-12">
                <?php
                $paket_sendiri = [];
                $paket_grup    = [];
                foreach ($paket_list as $pItem) {
                    if ((int)$pItem['id_guru'] === $id_guru) {
                        $paket_sendiri[] = $pItem;
                    } else {
                        $paket_grup[] = $pItem;
                    }
                }
                ?>
                <label class="form-label fw-semibold">Sumber Soal Quiz <span class="text-danger">*</span></label>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="d-flex align-items-start gap-2 p-3 border rounded-3 bg-white h-100" style="cursor:pointer;">
                            <input type="radio" class="form-check-input mt-1" name="sumber_mode" value="single" <?= $sumber_mode === 'single' ? 'checked' : '' ?> onchange="toggleSumberMode('single')">
                            <div>
                                <div class="fw-bold small text-dark"><i class="fas fa-folder text-primary me-1"></i>1 Paket Soal Penuh</div>
                                <div class="text-muted" style="font-size:12px;">Gunakan seluruh butir soal dari satu paket Bank Soal.</div>
                            </div>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="d-flex align-items-start gap-2 p-3 border rounded-3 bg-white h-100" style="cursor:pointer;">
                            <input type="radio" class="form-check-input mt-1" name="sumber_mode" value="multi" <?= $sumber_mode === 'multi' ? 'checked' : '' ?> onchange="toggleSumberMode('multi')">
                            <div>
                                <div class="fw-bold small text-dark"><i class="fas fa-layer-group text-success me-1"></i>Campuran Multi-Paket (Pilih Soal)</div>
                                <div class="text-muted" style="font-size:12px;">Ambil sebagian soal dari Paket A, sebagian dari Paket B, dst. (milik sendiri / rekan grup mapel).</div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- MODE 1: 1 PAKET PENUH -->
                <div id="boxSinglePaket" class="<?= $sumber_mode === 'multi' ? 'd-none' : '' ?>">
                    <label class="form-label fw-semibold">Pilih Paket Bank Soal (Milik Anda / Grup Mata Pelajaran) <span class="text-danger">*</span></label>
                    <select name="id_paket" id="singlePaketSelect" class="form-select" <?= $sumber_mode === 'single' ? 'required' : '' ?>>
                        <option value="">-- Pilih Paket Bank Soal --</option>
                        <?php if (!empty($paket_sendiri)): ?>
                        <optgroup label="Paket Soal Milik Anda (<?= count($paket_sendiri) ?>)">
                            <?php foreach ($paket_sendiri as $p):
                                $mapel = $p['nama_mapel'] ?? '-';
                                $jur   = !empty($p['nama_jurusan']) ? (' - ' . $p['nama_jurusan']) : '';
                                $jml   = (int)($p['jumlah_soal'] ?? 0);
                            ?>
                                <option value="<?= (int)$p['id_paket'] ?>" <?= ((int)$quiz['id_paket'] === (int)$p['id_paket']) ? 'selected' : '' ?>>
                                    [<?= htmlspecialchars($mapel . $jur, ENT_QUOTES, 'UTF-8') ?>] <?= htmlspecialchars($p['nama_paket'], ENT_QUOTES, 'UTF-8') ?> — <?= $jml ?> soal (Milik Anda)
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endif; ?>
                        <?php if (!empty($paket_grup)): ?>
                        <optgroup label="Paket Soal Guru Lain — Grup Mata Pelajaran Sama (<?= count($paket_grup) ?>)">
                            <?php foreach ($paket_grup as $p):
                                $mapel = $p['nama_mapel'] ?? '-';
                                $jur   = !empty($p['nama_jurusan']) ? (' - ' . $p['nama_jurusan']) : '';
                                $jml   = (int)($p['jumlah_soal'] ?? 0);
                                $pembuat = $p['pembuat_nama'] ?? 'Rekan Guru';
                            ?>
                                <option value="<?= (int)$p['id_paket'] ?>" <?= ((int)$quiz['id_paket'] === (int)$p['id_paket']) ? 'selected' : '' ?>>
                                    [<?= htmlspecialchars($mapel . $jur, ENT_QUOTES, 'UTF-8') ?>] <?= htmlspecialchars($p['nama_paket'], ENT_QUOTES, 'UTF-8') ?> — <?= $jml ?> soal (Guru: <?= htmlspecialchars($pembuat, ENT_QUOTES, 'UTF-8') ?>)
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endif; ?>
                    </select>
                    <div class="form-text">
                        Tersedia <strong><?= count($paket_sendiri) ?></strong> paket milik Anda dan <strong><?= count($paket_grup) ?></strong> paket dari guru lain pada grup mata pelajaran yang sama (lintas jurusan/tingkat).
                    </div>
                </div>

                <!-- MODE 2: CAMPURAN MULTI-PAKET -->
                <div id="boxMultiPaket" class="p-3 rounded-3 bg-light border <?= $sumber_mode === 'multi' ? '' : 'd-none' ?>">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <h6 class="fw-bold mb-0 text-success"><i class="fas fa-layer-group me-1"></i>Pemilih Soal Campuran Multi-Paket</h6>
                        <span class="badge bg-success rounded-pill px-3 py-2" id="multiTotalBadge">Total Terpilih: 0 soal</span>
                    </div>
                    <div class="row g-2 align-items-end mb-2">
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold mb-1">1. Pilih Paket Sumber untuk Melihat Butir Soalnya</label>
                            <select id="multiSourcePaketSelect" class="form-select form-select-sm" onchange="loadMultiPaketSoal(this.value)">
                                <option value="">-- Pilih Paket Bank Soal --</option>
                                <?php if (!empty($paket_sendiri)): ?>
                                <optgroup label="Paket Soal Milik Anda (<?= count($paket_sendiri) ?>)">
                                    <?php foreach ($paket_sendiri as $p):
                                        $mapel = $p['nama_mapel'] ?? '-';
                                        $jur   = !empty($p['nama_jurusan']) ? (' - ' . $p['nama_jurusan']) : '';
                                        $jml   = (int)($p['jumlah_soal'] ?? 0);
                                    ?>
                                        <option value="<?= (int)$p['id_paket'] ?>" data-nama="<?= htmlspecialchars($p['nama_paket'], ENT_QUOTES, 'UTF-8') ?>">
                                            [<?= htmlspecialchars($mapel . $jur, ENT_QUOTES, 'UTF-8') ?>] <?= htmlspecialchars($p['nama_paket'], ENT_QUOTES, 'UTF-8') ?> (<?= $jml ?> soal — Milik Anda)
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                                <?php endif; ?>
                                <?php if (!empty($paket_grup)): ?>
                                <optgroup label="Paket Soal Guru Lain — Grup Mapel Sama (<?= count($paket_grup) ?>)">
                                    <?php foreach ($paket_grup as $p):
                                        $mapel = $p['nama_mapel'] ?? '-';
                                        $jur   = !empty($p['nama_jurusan']) ? (' - ' . $p['nama_jurusan']) : '';
                                        $jml   = (int)($p['jumlah_soal'] ?? 0);
                                        $pembuat = $p['pembuat_nama'] ?? 'Rekan Guru';
                                    ?>
                                        <option value="<?= (int)$p['id_paket'] ?>" data-nama="<?= htmlspecialchars($p['nama_paket'], ENT_QUOTES, 'UTF-8') ?>">
                                            [<?= htmlspecialchars($mapel . $jur, ENT_QUOTES, 'UTF-8') ?>] <?= htmlspecialchars($p['nama_paket'], ENT_QUOTES, 'UTF-8') ?> (<?= $jml ?> soal — Guru: <?= htmlspecialchars($pembuat, ENT_QUOTES, 'UTF-8') ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <div class="d-flex flex-wrap align-items-center gap-1 justify-content-md-end">
                                <div class="input-group input-group-sm" style="width:170px;">
                                    <input type="number" id="multiRandomCount" class="form-control" min="1" value="5" placeholder="Jml">
                                    <button type="button" class="btn btn-outline-primary fw-semibold" onclick="pickRandomFromCurrentPaket()">Ambil Acak</button>
                                </div>
                                <button type="button" class="btn btn-outline-success btn-sm" onclick="selectAllCurrentPaket(true)">Pilih Semua</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="selectAllCurrentPaket(false)">Kosongkan</button>
                            </div>
                        </div>
                    </div>

                    <div id="multiSoalListBox" class="bg-white border rounded-3 p-2 mb-3" style="max-height:280px; overflow-y:auto;">
                        <div class="text-center text-muted small py-3">
                            Pilih salah satu paket di atas untuk mencentang soal-soal yang ingin diambil, lalu pindah ke paket lain untuk menambah soal berikutnya.
                        </div>
                    </div>

                    <div class="p-2 px-3 bg-white border rounded-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                            <span class="small fw-bold text-dark"><i class="fas fa-check-circle text-success me-1"></i>Ringkasan Soal Terpilih per Paket:</span>
                            <button type="button" class="btn btn-link btn-sm text-danger p-0 text-decoration-none" onclick="clearAllMultiSelected()">Kosongkan Semua</button>
                        </div>
                        <div id="multiSummaryChips" class="d-flex flex-wrap gap-1 small text-muted">
                            <span class="fst-italic">Belum ada soal yang dipilih.</span>
                        </div>
                    </div>
                    <div id="multiSoalHiddenInputs"></div>
                </div>
            </div>

            <div class="col-12">
                <label class="form-label fw-semibold">Deskripsi / Petunjuk Pengerjaan (Opsional)</label>
                <textarea name="deskripsi" rows="2" class="form-control" placeholder="Contoh: Kerjakan dengan jujur, waktu pengerjaan otomatis berjalan saat tombol Mulai diklik."><?= htmlspecialchars($quiz['deskripsi'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <!-- Setting Waktu -->
            <div class="col-12">
                <div class="p-3 rounded-3 bg-light border">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <h6 class="fw-bold mb-0"><i class="fas fa-clock text-primary me-1"></i> Pengaturan Waktu Quiz</h6>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                            <i class="fas fa-globe-asia me-1"></i>Zona Waktu: WIB (Asia/Jakarta) &bull; Sekarang: <?= date('d/m/Y H:i') ?> WIB
                        </span>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Durasi Pengerjaan (Menit) <span class="text-danger">*</span></label>
                            <input type="number" name="durasi_menit" class="form-control" min="1" max="300" required value="<?= (int)$quiz['durasi_menit'] ?>">
                            <div class="form-text">Timer hitung mundur otomatis per siswa.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Jadwal Mulai Akses</label>
                            <input type="datetime-local" name="waktu_mulai" class="form-control" value="<?= htmlspecialchars($quiz['waktu_mulai'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            <div class="form-text">Kosongkan jika bisa langsung dibuka.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Jadwal Tutup Akses</label>
                            <input type="datetime-local" name="waktu_selesai" class="form-control" value="<?= htmlspecialchars($quiz['waktu_selesai'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            <div class="form-text">Kosongkan jika tanpa batas tanggal tutup.</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Share ke Kelas Tertentu -->
            <div class="col-12">
                <div class="p-3 rounded-3 bg-light border">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <h6 class="fw-bold mb-0"><i class="fas fa-users text-success me-1"></i> Share ke Kelas Tertentu <span class="text-danger">*</span></h6>
                        <?php if (!empty($kelas_groups['diampu'])): ?>
                            <button type="button" class="btn btn-outline-success btn-sm" onclick="toggleKelasDiampu()">
                                <i class="fas fa-check-double me-1"></i> Pilih Semua Kelas Diampu
                            </button>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($kelas_groups['diampu'])): ?>
                        <div class="small fw-semibold text-success mb-2">Kelas yang Anda Ampu:</div>
                        <div class="row g-2 mb-3">
                            <?php foreach ($kelas_groups['diampu'] as $k):
                                $idk = (int)$k['id_kelas'];
                                $checked = in_array($idk, $selected_kelas, true) ? 'checked' : '';
                            ?>
                                <div class="col-6 col-md-3 col-lg-2">
                                    <label class="d-flex align-items-center gap-2 p-2 bg-white border rounded-3" style="cursor:pointer;">
                                        <input type="checkbox" class="form-check-input mt-0 kelas-diampu-cb" name="kelas_ids[]" value="<?= $idk ?>" <?= $checked ?>>
                                        <span class="small fw-semibold"><?= htmlspecialchars($k['nama_kelas'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($kelas_groups['lainnya'])): ?>
                        <details <?= empty($kelas_groups['diampu']) ? 'open' : '' ?>>
                            <summary class="small fw-semibold text-muted mb-2" style="cursor:pointer;">
                                <?= empty($kelas_groups['diampu']) ? 'Daftar Semua Kelas:' : 'Tampilkan Kelas Lainnya (' . count($kelas_groups['lainnya']) . ' kelas)' ?>
                            </summary>
                            <div class="row g-2 mt-1">
                                <?php foreach ($kelas_groups['lainnya'] as $k):
                                    $idk = (int)$k['id_kelas'];
                                    $checked = in_array($idk, $selected_kelas, true) ? 'checked' : '';
                                ?>
                                    <div class="col-6 col-md-3 col-lg-2">
                                        <label class="d-flex align-items-center gap-2 p-2 bg-white border rounded-3" style="cursor:pointer;">
                                            <input type="checkbox" class="form-check-input mt-0" name="kelas_ids[]" value="<?= $idk ?>" <?= $checked ?>>
                                            <span class="small"><?= htmlspecialchars($k['nama_kelas'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Opsi Tambahan -->
            <div class="col-12">
                <div class="d-flex flex-wrap gap-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="acak_soal" name="acak_soal" value="1" <?= !empty($quiz['acak_soal']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="acak_soal">Acak urutan soal untuk setiap siswa</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="tampilkan_nilai" name="tampilkan_nilai" value="1" <?= !empty($quiz['tampilkan_nilai']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="tampilkan_nilai">Tampilkan nilai langsung setelah siswa submit</label>
                    </div>
                </div>
            </div>

            <div class="col-12 d-flex justify-content-end gap-2 pt-2">
                <a href="index.php" class="btn btn-outline-secondary px-4">Batal</a>
                <button type="submit" class="btn btn-primary px-4 fw-semibold">
                    <i class="fas fa-save me-1"></i> <?= $is_edit ? 'Simpan Perubahan' : 'Simpan & Buat Link Share' ?>
                </button>
            </div>
        </form>
    </div>
</div>

<?php
$seedJson = json_encode($selected_soal_seed, JSON_UNESCAPED_UNICODE);
$extraScripts = <<<HTML
<script>
function toggleKelasDiampu() {
    const cbs = document.querySelectorAll('.kelas-diampu-cb');
    const allChecked = Array.from(cbs).every(cb => cb.checked);
    cbs.forEach(cb => cb.checked = !allChecked);
}

// =========================================================================
// PEMILIH SOAL CAMPURAN MULTI-PAKET
// =========================================================================
const multiSelected = new Map(); // id_soal -> { id_soal, id_paket, nama_paket, nomor }
let currentLoadedPaketId = 0;
let currentLoadedPaketNama = '';
let currentLoadedItems = [];

(function initSeedMulti() {
    const seed = {$seedJson};
    if (Array.isArray(seed)) {
        seed.forEach(it => {
            if (it && it.id_soal) {
                multiSelected.set(Number(it.id_soal), {
                    id_soal: Number(it.id_soal),
                    id_paket: Number(it.id_paket || 0),
                    nama_paket: String(it.nama_paket || ('Paket #' + it.id_paket)),
                    nomor: Number(it.nomor || 0)
                });
            }
        });
    }
    renderMultiSummary();
})();

function escM(s) {
    return String(s || '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
}

function toggleSumberMode(mode) {
    const isMulti = (mode === 'multi');
    document.getElementById('boxSinglePaket').classList.toggle('d-none', isMulti);
    document.getElementById('boxMultiPaket').classList.toggle('d-none', !isMulti);
    const singleSel = document.getElementById('singlePaketSelect');
    if (singleSel) singleSel.required = !isMulti;
}

function renderMultiSummary() {
    const totalEl = document.getElementById('multiTotalBadge');
    const chipsEl = document.getElementById('multiSummaryChips');
    const hiddenEl = document.getElementById('multiSoalHiddenInputs');

    const byPaket = new Map();
    const hiddenHtml = [];
    multiSelected.forEach(it => {
        hiddenHtml.push(`<input type="hidden" name="selected_soal_ids[]" value="\${it.id_soal}">`);
        const cur = byPaket.get(it.id_paket) || { nama: it.nama_paket, count: 0 };
        cur.count++;
        byPaket.set(it.id_paket, cur);
    });

    if (hiddenEl) hiddenEl.innerHTML = hiddenHtml.join('');
    if (totalEl) {
        totalEl.textContent = `Total Terpilih: \${multiSelected.size} soal` + (byPaket.size > 0 ? ` (\${byPaket.size} paket)` : '');
    }
    if (chipsEl) {
        if (byPaket.size === 0) {
            chipsEl.innerHTML = '<span class="fst-italic text-muted">Belum ada soal yang dipilih.</span>';
        } else {
            const parts = [];
            byPaket.forEach((info, pid) => {
                parts.push(`<span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 d-inline-flex align-items-center gap-1">
                    <span>\${escM(info.nama)}: <strong>\${info.count} soal</strong></span>
                    <button type="button" class="btn-close" style="font-size:8px;" onclick="removePaketFromMulti(\${pid})" title="Hapus semua soal dari paket ini"></button>
                </span>`);
            });
            chipsEl.innerHTML = parts.join('');
        }
    }
}

function removePaketFromMulti(pid) {
    Array.from(multiSelected.values()).forEach(it => {
        if (it.id_paket === Number(pid)) multiSelected.delete(it.id_soal);
    });
    syncCurrentChecklistUi();
    renderMultiSummary();
}

function clearAllMultiSelected() {
    multiSelected.clear();
    syncCurrentChecklistUi();
    renderMultiSummary();
}

function syncCurrentChecklistUi() {
    document.querySelectorAll('.multi-soal-cb').forEach(cb => {
        const sid = Number(cb.value);
        cb.checked = multiSelected.has(sid);
    });
}

function onToggleMultiSoalCb(cb) {
    const sid = Number(cb.value);
    const nomor = Number(cb.dataset.nomor || 0);
    if (cb.checked) {
        multiSelected.set(sid, {
            id_soal: sid,
            id_paket: currentLoadedPaketId,
            nama_paket: currentLoadedPaketNama,
            nomor: nomor
        });
    } else {
        multiSelected.delete(sid);
    }
    renderMultiSummary();
}

function selectAllCurrentPaket(checked) {
    if (!currentLoadedPaketId || currentLoadedItems.length === 0) return;
    currentLoadedItems.forEach(it => {
        if (checked) {
            multiSelected.set(it.id_soal, {
                id_soal: it.id_soal,
                id_paket: currentLoadedPaketId,
                nama_paket: currentLoadedPaketNama,
                nomor: it.nomor
            });
        } else {
            multiSelected.delete(it.id_soal);
        }
    });
    syncCurrentChecklistUi();
    renderMultiSummary();
}

function pickRandomFromCurrentPaket() {
    if (!currentLoadedPaketId || currentLoadedItems.length === 0) {
        alert('Pilih paket soal terlebih dahulu.');
        return;
    }
    const n = Math.max(1, parseInt(document.getElementById('multiRandomCount')?.value || '5', 10));
    // Hapus dulu pilihan lama dari paket ini lalu pilih acak N soal
    currentLoadedItems.forEach(it => multiSelected.delete(it.id_soal));
    const shuffled = currentLoadedItems.slice().sort(() => Math.random() - 0.5);
    shuffled.slice(0, Math.min(n, shuffled.length)).forEach(it => {
        multiSelected.set(it.id_soal, {
            id_soal: it.id_soal,
            id_paket: currentLoadedPaketId,
            nama_paket: currentLoadedPaketNama,
            nomor: it.nomor
        });
    });
    syncCurrentChecklistUi();
    renderMultiSummary();
}

async function loadMultiPaketSoal(paketId) {
    const box = document.getElementById('multiSoalListBox');
    const sel = document.getElementById('multiSourcePaketSelect');
    const pid = Number(paketId || 0);
    currentLoadedPaketId = pid;
    currentLoadedPaketNama = (sel && sel.options[sel.selectedIndex]) ? (sel.options[sel.selectedIndex].dataset.nama || sel.options[sel.selectedIndex].textContent) : ('Paket #' + pid);
    currentLoadedItems = [];

    if (!pid) {
        if (box) box.innerHTML = '<div class="text-center text-muted small py-3">Pilih salah satu paket di atas untuk mencentang soal-soal yang ingin diambil.</div>';
        return;
    }

    if (box) box.innerHTML = '<div class="text-center text-muted small py-3"><i class="fas fa-spinner fa-spin me-1"></i>Memuat daftar soal...</div>';
    try {
        const res = await fetch('form.php?ajax_soal_paket=' + encodeURIComponent(pid), { credentials: 'same-origin' });
        const d = await res.json();
        if (!d || !d.ok) {
            if (box) box.innerHTML = `<div class="text-center text-danger small py-3">\${escM(d?.message || 'Gagal memuat soal.')}</div>`;
            return;
        }
        currentLoadedItems = d.items || [];
        if (currentLoadedItems.length === 0) {
            if (box) box.innerHTML = '<div class="text-center text-muted small py-3">Paket ini belum memiliki butir soal.</div>';
            return;
        }
        const rowsHtml = currentLoadedItems.map((it, idx) => {
            const chk = multiSelected.has(it.id_soal) ? 'checked' : '';
            return `<label class="d-flex align-items-start gap-2 p-2 border-bottom small mb-0" style="cursor:pointer;">
                <input type="checkbox" class="form-check-input mt-1 multi-soal-cb" value="\${it.id_soal}" data-nomor="\${it.nomor || (idx+1)}" \${chk} onchange="onToggleMultiSoalCb(this)">
                <div class="flex-grow-1">
                    <span class="badge bg-light text-dark border me-1">#\${it.nomor || (idx+1)}</span>
                    <span class="badge bg-primary-subtle text-primary me-1">\${escM(String(it.tipe_soal || 'pg').toUpperCase())}</span>
                    <span>\${escM(it.pertanyaan)}</span>
                </div>
                <span class="text-muted text-nowrap" style="font-size:11px;">Skor \${it.skor}</span>
            </label>`;
        });
        if (box) box.innerHTML = rowsHtml.join('');
    } catch (e) {
        if (box) box.innerHTML = '<div class="text-center text-danger small py-3">Gagal memuat soal dari server.</div>';
    }
}
</script>
HTML;
evaluasi_render_layout_end($extraScripts);

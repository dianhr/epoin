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
$flash = '';
$flash_type = 'success';

// Handle hapus quiz atau ubah status
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $id_quiz = (int)($_POST['id_quiz'] ?? 0);

    if ($id_quiz > 0 && $aksi === 'hapus') {
        $cek = $conn->prepare("SELECT id_quiz FROM evaluasi_quiz WHERE id_quiz = ? AND id_guru = ? LIMIT 1");
        $cek->bind_param('ii', $id_quiz, $id_guru);
        $cek->execute();
        if ($cek->get_result()->num_rows > 0) {
            $del1 = $conn->prepare("DELETE FROM evaluasi_hasil WHERE id_quiz = ?");
            $del1->bind_param('i', $id_quiz);
            $del1->execute();
            $del1->close();

            $del2 = $conn->prepare("DELETE FROM evaluasi_quiz_kelas WHERE id_quiz = ?");
            $del2->bind_param('i', $id_quiz);
            $del2->execute();
            $del2->close();

            $del3 = $conn->prepare("DELETE FROM evaluasi_quiz WHERE id_quiz = ? AND id_guru = ?");
            $del3->bind_param('ii', $id_quiz, $id_guru);
            $del3->execute();
            $del3->close();

            $flash = 'Quiz berhasil dihapus beserta data hasilnya.';
        }
        $cek->close();
    } elseif ($id_quiz > 0 && $aksi === 'set_status') {
        $new_status = $_POST['status'] ?? 'aktif';
        if (in_array($new_status, ['draft', 'aktif', 'selesai'], true)) {
            $upd = $conn->prepare("UPDATE evaluasi_quiz SET status = ? WHERE id_quiz = ? AND id_guru = ?");
            $upd->bind_param('sii', $new_status, $id_quiz, $id_guru);
            if ($upd->execute()) {
                $flash = 'Status quiz diperbarui menjadi ' . strtoupper($new_status) . '.';
            }
            $upd->close();
        }
    }
}

if (!empty($_GET['msg'])) {
    $flash = (string)$_GET['msg'];
}

// Ambil daftar quiz milik guru
$quizzes = [];
$stmt = $conn->prepare("
    SELECT
        q.*,
        p.nama_paket,
        p.id_guru AS paket_id_guru,
        g_pkt.nama_guru AS paket_pembuat,
        m.nama_mapel,
        CASE
            WHEN (SELECT COUNT(*) FROM evaluasi_quiz_soal qs WHERE qs.id_quiz = q.id_quiz) > 0
            THEN (SELECT COUNT(*) FROM evaluasi_quiz_soal qs WHERE qs.id_quiz = q.id_quiz)
            ELSE (SELECT COUNT(*) FROM soal s WHERE s.id_paket = q.id_paket)
        END AS jumlah_soal,
        (SELECT COUNT(DISTINCT qs.id_paket) FROM evaluasi_quiz_soal qs WHERE qs.id_quiz = q.id_quiz) AS jumlah_paket_campuran,
        (SELECT COUNT(*) FROM evaluasi_hasil h WHERE h.id_quiz = q.id_quiz) AS jumlah_peserta,
        (SELECT COUNT(*) FROM evaluasi_sesi_aktif sa
         WHERE sa.id_quiz = q.id_quiz
           AND sa.last_ping >= DATE_SUB(NOW(), INTERVAL 90 SECOND)
           AND sa.deadline_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)) AS jumlah_online,
        (SELECT GROUP_CONCAT(k.nama_kelas ORDER BY k.nama_kelas SEPARATOR ', ')
         FROM evaluasi_quiz_kelas qk
         JOIN tb_kelas k ON k.id_kelas = qk.id_kelas
         WHERE qk.id_quiz = q.id_quiz) AS daftar_kelas
    FROM evaluasi_quiz q
    LEFT JOIN paket_soal p ON p.id_paket = q.id_paket
    LEFT JOIN guru g_pkt ON g_pkt.id_guru = p.id_guru
    LEFT JOIN mapel m ON m.id_mapel = p.id_mapel
    WHERE q.id_guru = ?
    ORDER BY q.created_at DESC
");
if ($stmt) {
    $stmt->bind_param('i', $id_guru);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $quizzes[] = $r;
    }
    $stmt->close();
}

$total_quiz = count($quizzes);
$quiz_aktif = 0;
$total_peserta = 0;
foreach ($quizzes as $qz) {
    if (($qz['status'] ?? '') === 'aktif') $quiz_aktif++;
    $total_peserta += (int)($qz['jumlah_peserta'] ?? 0);
}

$extraHead = <<<'HTML'
<style>
    /* Native Android Material 3 Mobile UX */
    .eval-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 14px;
    }
    .eval-chips {
        display: flex;
        gap: 8px;
        overflow-x: auto;
        padding-bottom: 2px;
        scrollbar-width: none;
        -webkit-overflow-scrolling: touch;
    }
    .eval-chips::-webkit-scrollbar { display: none; }
    .eval-chip {
        border: 1px solid #cbd5e1;
        background: #fff;
        color: #334155;
        font-size: 13px;
        font-weight: 600;
        padding: 7px 14px;
        border-radius: 999px;
        white-space: nowrap;
        cursor: pointer;
        transition: all .15s ease;
    }
    .eval-chip.active {
        background: #1d4ed8;
        color: #fff;
        border-color: #1d4ed8;
        box-shadow: 0 3px 10px rgba(29, 78, 216, .25);
    }
    .eval-search-wrap {
        position: relative;
        flex: 1;
        min-width: 210px;
        max-width: 340px;
    }
    .eval-search-wrap i {
        position: absolute;
        left: 13px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 14px;
    }
    .eval-search-input {
        width: 100%;
        border: 1px solid #cbd5e1;
        border-radius: 999px;
        padding: 8px 14px 8px 36px;
        font-size: 14px;
        background: #fff;
        outline: none;
    }
    .eval-search-input:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, .14);
    }

    /* Mobile Native Card List */
    .m-quiz-list {
        display: flex;
        flex-direction: column;
        gap: 12px;
        padding-bottom: 84px;
    }
    .m-quiz-card {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 18px;
        padding: 16px;
        box-shadow: 0 2px 10px rgba(15, 23, 42, .05);
    }
    .m-quiz-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 8px;
    }
    .m-quiz-title {
        font-size: 16px;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.3;
        margin-bottom: 4px;
    }
    .m-quiz-meta {
        font-size: 12.5px;
        color: #64748b;
        display: flex;
        flex-wrap: wrap;
        gap: 6px 12px;
        margin-bottom: 10px;
    }
    .m-quiz-info-box {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 10px 12px;
        font-size: 12.5px;
        margin-bottom: 12px;
    }
    .m-quiz-actions-primary {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
        margin-bottom: 8px;
    }
    .m-quiz-actions-primary .btn {
        min-height: 44px;
        border-radius: 12px;
        font-weight: 700;
        font-size: 13.5px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
    }
    .m-quiz-actions-secondary {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }
    .m-quiz-actions-secondary .btn {
        min-height: 40px;
        border-radius: 10px;
        font-size: 12.5px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        width: 100%;
    }

    /* Android FAB */
    .android-fab {
        position: fixed;
        right: 18px;
        bottom: calc(18px + env(safe-area-inset-bottom));
        z-index: 1030;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 14px 20px;
        border-radius: 16px;
        background: linear-gradient(135deg, #2563eb, #1d4ed8);
        color: #fff;
        font-weight: 700;
        font-size: 14px;
        text-decoration: none;
        box-shadow: 0 8px 24px rgba(37, 99, 235, .42);
        transition: transform .15s ease;
    }
    .android-fab:active { transform: scale(0.96); color: #fff; }
    .android-fab:hover { color: #fff; }

    /* Android Snackbar Toast */
    .android-snackbar {
        position: fixed;
        left: 50%;
        bottom: calc(82px + env(safe-area-inset-bottom));
        transform: translateX(-50%) translateY(20px);
        background: #0f172a;
        color: #fff;
        padding: 12px 18px;
        border-radius: 12px;
        font-size: 13.5px;
        font-weight: 600;
        box-shadow: 0 10px 28px rgba(0, 0, 0, .3);
        z-index: 1080;
        opacity: 0;
        pointer-events: none;
        transition: all .22s ease;
        max-width: calc(100vw - 32px);
        text-align: center;
    }
    .android-snackbar.show {
        opacity: 1;
        transform: translateX(-50%) translateY(0);
    }

    @media (max-width: 767.98px) {
        .eval-hero {
            padding: 16px 18px;
            border-radius: 16px;
            margin-bottom: 12px;
        }
        .eval-hero h4 { font-size: 1.15rem; }
        .eval-stat {
            padding: 12px 10px;
            border-radius: 14px;
            text-align: center;
        }
        .eval-stat .fs-3 { font-size: 1.45rem !important; }
        .eval-stat .small { font-size: 11px; }
        .eval-search-wrap { max-width: 100%; width: 100%; }
    }
</style>
HTML;

evaluasi_render_layout_start($conn, 'Evaluasi (Quiz)', $extraHead);
?>

<div class="eval-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <h4 class="mb-1 fw-bold"><i class="fas fa-clipboard-check me-2 text-warning"></i>Evaluasi &amp; Quiz Online</h4>
        <p class="mb-0 opacity-75 small">Buat quiz terjadwal dari Bank Soal milik sendiri maupun grup mapel, lalu bagikan ke kelas tertentu.</p>
    </div>
    <div class="d-none d-md-flex gap-2">
        <?php
        $enActiveBadge = false;
        if (is_file(__DIR__ . '/../../exam_node/client.php')) {
            require_once __DIR__ . '/../../exam_node/client.php';
            $enActiveBadge = function_exists('exam_node_is_hybrid_active') && exam_node_is_hybrid_active($conn);
        }
        ?>
        <a href="../../exam_node/panel.php" class="btn <?= $enActiveBadge ? 'btn-success' : 'btn-outline-light' ?> btn-sm px-3 rounded-3 fw-semibold d-inline-flex align-items-center" title="Sinkronisasi & Monitoring VPS Ujian Skala Besar">
            <i class="fas fa-server me-1"></i> Hybrid VPS <?= $enActiveBadge ? '(AKTIF)' : '' ?>
        </a>
        <a href="../banksoal/index.php" class="btn btn-outline-light btn-sm px-3 rounded-3 fw-semibold d-inline-flex align-items-center">
            <i class="fas fa-layer-group me-1"></i> Bank Soal
        </a>
        <a href="form.php" class="btn btn-warning fw-bold px-3 rounded-3 text-dark">
            <i class="fas fa-plus-circle me-1"></i> Buat Quiz Baru
        </a>
    </div>
</div>

<?php if ($flash !== ''): ?>
    <div class="alert alert-<?= $flash_type ?> alert-dismissible fade show rounded-3 py-2 px-3 small">
        <i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Statistik Ringkas -->
<div class="row g-2 g-md-3 mb-3">
    <div class="col-4">
        <div class="eval-stat">
            <div class="text-muted small fw-semibold">Total Quiz</div>
            <div class="fs-3 fw-bold text-dark"><?= $total_quiz ?></div>
        </div>
    </div>
    <div class="col-4">
        <div class="eval-stat">
            <div class="text-muted small fw-semibold">Quiz Aktif</div>
            <div class="fs-3 fw-bold text-success"><?= $quiz_aktif ?></div>
        </div>
    </div>
    <div class="col-4">
        <div class="eval-stat">
            <div class="text-muted small fw-semibold">Peserta</div>
            <div class="fs-3 fw-bold text-primary"><?= $total_peserta ?></div>
        </div>
    </div>
</div>

<!-- Filter Chips & Pencarian (Native Android UX + Desktop) -->
<div class="eval-toolbar">
    <div class="eval-chips" id="statusFilterChips">
        <button type="button" class="eval-chip active" data-filter="all">Semua (<?= $total_quiz ?>)</button>
        <button type="button" class="eval-chip" data-filter="aktif">Aktif</button>
        <button type="button" class="eval-chip" data-filter="draft">Draft</button>
        <button type="button" class="eval-chip" data-filter="selesai">Selesai</button>
    </div>
    <div class="eval-search-wrap">
        <i class="fas fa-search"></i>
        <input type="search" id="quizSearchInput" class="eval-search-input" placeholder="Cari judul quiz, mapel, kelas...">
    </div>
</div>

<!-- ==================== TAMPILAN NATIVE MOBILE ANDROID (< 768px) ==================== -->
<div class="d-md-none m-quiz-list" id="mobileQuizList">
    <?php if (empty($quizzes)): ?>
        <div class="m-quiz-card text-center py-5">
            <i class="fas fa-clipboard-list fa-3x text-primary opacity-50 mb-3"></i>
            <h6 class="fw-bold mb-1">Belum Ada Quiz Evaluasi</h6>
            <p class="small text-muted mb-3">Buat quiz dari Bank Soal Anda atau rekan grup mapel, lalu bagikan ke kelas.</p>
            <a href="form.php" class="btn btn-primary rounded-pill px-4 fw-semibold">
                <i class="fas fa-plus me-1"></i> Buat Quiz Pertama
            </a>
        </div>
    <?php else: ?>
        <?php foreach ($quizzes as $q):
            $shareUrl = evaluasi_build_share_url($q['share_token'], $conn, (int)$q['id_quiz']);
            $isOwnPaket = ((int)($q['paket_id_guru'] ?? 0) === $id_guru);
            $mulaiTxt = !empty($q['waktu_mulai']) ? date('d/m H:i', strtotime($q['waktu_mulai'])) : 'Kapan saja';
            $selesaiTxt = !empty($q['waktu_selesai']) ? date('d/m H:i', strtotime($q['waktu_selesai'])) : 'Tanpa batas';
            $searchHaystack = strtolower(($q['judul_quiz'] ?? '') . ' ' . ($q['nama_mapel'] ?? '') . ' ' . ($q['nama_paket'] ?? '') . ' ' . ($q['daftar_kelas'] ?? ''));
        ?>
        <div class="m-quiz-card quiz-item-row" data-status="<?= htmlspecialchars($q['status'], ENT_QUOTES, 'UTF-8') ?>" data-search="<?= htmlspecialchars($searchHaystack, ENT_QUOTES, 'UTF-8') ?>">
            <div class="m-quiz-top">
                <div class="d-flex align-items-center gap-1 flex-wrap">
                    <?php if ($q['status'] === 'aktif'): ?>
                        <span class="badge bg-success rounded-pill px-2 py-1">Aktif</span>
                    <?php elseif ($q['status'] === 'selesai'): ?>
                        <span class="badge bg-secondary rounded-pill px-2 py-1">Selesai</span>
                    <?php else: ?>
                        <span class="badge bg-warning text-dark rounded-pill px-2 py-1">Draft</span>
                    <?php endif; ?>
                    <?php if (!empty($q['nama_mapel'])): ?>
                        <span class="badge bg-primary-subtle text-primary rounded-pill px-2 py-1"><?= htmlspecialchars($q['nama_mapel'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                </div>
                <a href="hasil.php?id=<?= (int)$q['id_quiz'] ?>" class="badge bg-primary text-decoration-none rounded-pill px-3 py-2">
                    <i class="fas fa-users me-1"></i><?= (int)$q['jumlah_peserta'] ?> Peserta
                </a>
            </div>

            <div class="m-quiz-title"><?= htmlspecialchars($q['judul_quiz'], ENT_QUOTES, 'UTF-8') ?></div>

            <div class="m-quiz-meta">
                <span><i class="fas fa-layer-group text-primary me-1"></i><?= htmlspecialchars($q['nama_paket'] ?? '-', ENT_QUOTES, 'UTF-8') ?> (<?= (int)$q['jumlah_soal'] ?> soal)</span>
                <span>
                    <?php if ($isOwnPaket): ?>
                        <i class="fas fa-user-check text-success me-1"></i>Bank Soal Anda
                    <?php else: ?>
                        <i class="fas fa-users text-info me-1"></i>Grup: <?= htmlspecialchars($q['paket_pembuat'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                </span>
            </div>

            <div class="m-quiz-info-box">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span><i class="fas fa-stopwatch text-warning me-1"></i><strong><?= (int)$q['durasi_menit'] ?> menit</strong></span>
                    <span class="text-muted"><?= $mulaiTxt ?> &ndash; <?= $selesaiTxt ?></span>
                </div>
                <div class="mt-1">
                    <span class="text-muted me-1"><i class="fas fa-school"></i></span>
                    <?php if (!empty($q['daftar_kelas'])): ?>
                        <?php foreach (explode(', ', $q['daftar_kelas']) as $kls): ?>
                            <span class="badge bg-white text-dark border me-1 mb-1"><?= htmlspecialchars($kls, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <span class="text-danger">Belum ada kelas</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="m-quiz-actions-primary">
                <a href="monitoring.php?id=<?= (int)$q['id_quiz'] ?>" class="btn btn-success">
                    <i class="fas fa-broadcast-tower"></i> Monitor<?= (int)($q['jumlah_online'] ?? 0) > 0 ? ' (' . (int)$q['jumlah_online'] . ')' : '' ?>
                </a>
                <a href="hasil.php?id=<?= (int)$q['id_quiz'] ?>" class="btn btn-primary">
                    <i class="fas fa-chart-bar"></i> Lihat Nilai
                </a>
            </div>

            <div class="m-quiz-actions-secondary">
                <a href="form.php?id=<?= (int)$q['id_quiz'] ?>" class="btn btn-outline-warning text-dark">
                    <i class="fas fa-edit"></i> Edit
                </a>
                <form method="POST" class="d-grid" onsubmit="return confirm('Yakin hapus quiz ini beserta seluruh hasil siswanya?')">
                    <input type="hidden" name="aksi" value="hapus">
                    <input type="hidden" name="id_quiz" value="<?= (int)$q['id_quiz'] ?>">
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="fas fa-trash"></i> Hapus
                    </button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- ==================== TAMPILAN DESKTOP / TABLET (>= 768px) ==================== -->
<div class="card shadow-sm border-0 rounded-4 overflow-hidden d-none d-md-block">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h6 class="mb-0 fw-bold"><i class="fas fa-list-ul text-primary me-2"></i>Daftar Quiz Evaluasi</h6>
        <a href="../banksoal/index.php" class="btn btn-outline-primary btn-sm rounded-pill px-3">
            <i class="fas fa-layer-group me-1"></i> Kelola Bank Soal
        </a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:50px">No</th>
                        <th>Quiz &amp; Bank Soal</th>
                        <th>Kelas Tujuan</th>
                        <th>Setting Waktu</th>
                        <th>Status</th>
                        <th class="text-center">Peserta</th>
                        <th class="text-nowrap" style="min-width:255px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($quizzes)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-5">
                            <i class="fas fa-clipboard-list fa-2x mb-2 d-block opacity-50"></i>
                            Belum ada quiz evaluasi. Klik <strong>Buat Quiz Baru</strong> untuk membuat quiz dari Bank Soal.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($quizzes as $q):
                        $shareUrl = evaluasi_build_share_url($q['share_token'], $conn, (int)$q['id_quiz']);
                        $isOwnPaket = ((int)($q['paket_id_guru'] ?? 0) === $id_guru);
                        $mulaiTxt = !empty($q['waktu_mulai']) ? date('d/m/Y H:i', strtotime($q['waktu_mulai'])) : 'Kapan saja';
                        $selesaiTxt = !empty($q['waktu_selesai']) ? date('d/m/Y H:i', strtotime($q['waktu_selesai'])) : 'Tanpa batas';
                        $searchHaystack = strtolower(($q['judul_quiz'] ?? '') . ' ' . ($q['nama_mapel'] ?? '') . ' ' . ($q['nama_paket'] ?? '') . ' ' . ($q['daftar_kelas'] ?? ''));
                    ?>
                    <tr class="quiz-item-row" data-status="<?= htmlspecialchars($q['status'], ENT_QUOTES, 'UTF-8') ?>" data-search="<?= htmlspecialchars($searchHaystack, ENT_QUOTES, 'UTF-8') ?>">
                        <td><?= $no++ ?></td>
                        <td>
                            <div class="fw-bold text-dark"><?= htmlspecialchars($q['judul_quiz'], ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="small text-muted mt-1">
                                <i class="fas fa-layer-group me-1 text-primary"></i>
                                <?= htmlspecialchars($q['nama_paket'] ?? 'Paket tidak ditemukan', ENT_QUOTES, 'UTF-8') ?>
                                <span class="badge bg-primary-subtle text-primary ms-1"><?= (int)$q['jumlah_soal'] ?> soal</span>
                            </div>
                            <div class="small mt-1">
                                <?php if (!empty($q['nama_mapel'])): ?>
                                    <span class="badge bg-light text-dark border"><?= htmlspecialchars($q['nama_mapel'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                                <?php if ($isOwnPaket): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Bank Soal Anda</span>
                                <?php else: ?>
                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Grup Mapel: <?= htmlspecialchars($q['paket_pembuat'] ?? '-', ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?php if (!empty($q['daftar_kelas'])): ?>
                                <?php foreach (explode(', ', $q['daftar_kelas']) as $kls): ?>
                                    <span class="badge bg-secondary-subtle text-dark border me-1 mb-1"><?= htmlspecialchars($kls, ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span class="text-danger small">Belum ada kelas</span>
                            <?php endif; ?>
                        </td>
                        <td class="small">
                            <div><i class="fas fa-stopwatch text-warning me-1"></i><strong><?= (int)$q['durasi_menit'] ?> menit</strong></div>
                            <div class="text-muted">Mulai: <?= $mulaiTxt ?></div>
                            <div class="text-muted">Tutup: <?= $selesaiTxt ?></div>
                        </td>
                        <td>
                            <?php if ($q['status'] === 'aktif'): ?>
                                <span class="badge bg-success rounded-pill px-3">Aktif</span>
                            <?php elseif ($q['status'] === 'selesai'): ?>
                                <span class="badge bg-secondary rounded-pill px-3">Selesai</span>
                            <?php else: ?>
                                <span class="badge bg-warning text-dark rounded-pill px-3">Draft</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <a href="hasil.php?id=<?= (int)$q['id_quiz'] ?>" class="badge bg-primary text-decoration-none fs-6 px-3 py-2 rounded-pill">
                                <?= (int)$q['jumlah_peserta'] ?>
                            </a>
                        </td>
                        <td class="text-nowrap">
                            <div class="d-flex flex-nowrap align-items-center gap-1">
                                <a href="monitoring.php?id=<?= (int)$q['id_quiz'] ?>" class="btn btn-success btn-sm" title="Monitoring Live Ujian">
                                    <i class="fas fa-broadcast-tower"></i> Monitor<?php if ((int)($q['jumlah_online'] ?? 0) > 0): ?> <span class="badge bg-light text-success ms-1"><?= (int)$q['jumlah_online'] ?></span><?php endif; ?>
                                </a>
                                <a href="hasil.php?id=<?= (int)$q['id_quiz'] ?>" class="btn btn-primary btn-sm" title="Lihat Hasil & Nilai">
                                    <i class="fas fa-chart-bar"></i> Nilai
                                </a>
                                <a href="form.php?id=<?= (int)$q['id_quiz'] ?>" class="btn btn-warning btn-sm" title="Edit Quiz">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Yakin hapus quiz ini beserta seluruh hasil siswanya?')">
                                    <input type="hidden" name="aksi" value="hapus">
                                    <input type="hidden" name="id_quiz" value="<?= (int)$q['id_quiz'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" title="Hapus Quiz">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Android Floating Action Button (FAB) -->
<a href="form.php" class="android-fab d-md-none" aria-label="Buat Quiz Baru">
    <i class="fas fa-plus"></i> Quiz Baru
</a>

<!-- Android Snackbar -->
<div id="androidSnackbar" class="android-snackbar" role="status" aria-live="polite"></div>

<?php
$extraScripts = <<<'HTML'
<script>
let snackTimer = null;
function showSnackbar(msg) {
    const el = document.getElementById('androidSnackbar');
    if (!el) return;
    el.textContent = msg;
    el.classList.add('show');
    clearTimeout(snackTimer);
    snackTimer = setTimeout(function() {
        el.classList.remove('show');
    }, 2400);
}

function shareQuiz(title, url) {
    if (navigator.share) {
        navigator.share({
            title: 'Quiz: ' + title,
            text: 'Silakan kerjakan quiz "' + title + '" melalui tautan berikut:',
            url: url
        }).catch(function() {});
        return;
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(function() {
            showSnackbar('Link quiz tersalin! Siap dibagikan ke grup kelas.');
        }).catch(function() {
            prompt('Salin link quiz berikut:', url);
        });
    } else {
        prompt('Salin link quiz berikut:', url);
    }
}

(function() {
    let activeStatus = 'all';
    const chips = document.querySelectorAll('#statusFilterChips .eval-chip');
    const searchInput = document.getElementById('quizSearchInput');
    const items = document.querySelectorAll('.quiz-item-row');

    function applyFilter() {
        const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
        items.forEach(function(el) {
            const st = el.getAttribute('data-status') || '';
            const text = el.getAttribute('data-search') || '';
            const matchStatus = (activeStatus === 'all' || st === activeStatus);
            const matchText = (q === '' || text.indexOf(q) !== -1);
            el.style.display = (matchStatus && matchText) ? '' : 'none';
        });
    }

    chips.forEach(function(chip) {
        chip.addEventListener('click', function() {
            chips.forEach(c => c.classList.remove('active'));
            chip.classList.add('active');
            activeStatus = chip.getAttribute('data-filter') || 'all';
            applyFilter();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', applyFilter);
    }
})();
</script>
HTML;
evaluasi_render_layout_end($extraScripts);

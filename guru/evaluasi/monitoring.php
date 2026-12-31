<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

$is_admin = (($_SESSION['level'] ?? '') === 'admin');
$is_guru  = in_array($_SESSION['level'] ?? '', ['guru', 'walas'], true) && !empty($_SESSION['id_guru']);
if (!$is_admin && !$is_guru) {
    header('Location: ../../login.php');
    exit;
}

evaluasi_ensure_tables($conn);

$id_guru = (int)($_SESSION['id_guru'] ?? 0);
$id_quiz = (int)($_GET['id'] ?? 0);

if ($id_quiz <= 0) {
    header('Location: index.php');
    exit;
}

// Ambil detail quiz & pastikan milik guru yang login (atau admin)
if ($is_admin) {
    $stQ = $conn->prepare("
        SELECT q.*, p.nama_paket, m.nama_mapel, g.nama_guru,
               CASE
                   WHEN (SELECT COUNT(*) FROM evaluasi_quiz_soal qs WHERE qs.id_quiz = q.id_quiz) > 0
                   THEN (SELECT COUNT(*) FROM evaluasi_quiz_soal qs WHERE qs.id_quiz = q.id_quiz)
                   ELSE (SELECT COUNT(*) FROM soal s WHERE s.id_paket = q.id_paket)
               END AS jumlah_soal
        FROM evaluasi_quiz q
        LEFT JOIN paket_soal p ON p.id_paket = q.id_paket
        LEFT JOIN mapel m ON m.id_mapel = p.id_mapel
        LEFT JOIN guru g ON g.id_guru = q.id_guru
        WHERE q.id_quiz = ?
        LIMIT 1
    ");
    $stQ->bind_param('i', $id_quiz);
} else {
    $stQ = $conn->prepare("
        SELECT q.*, p.nama_paket, m.nama_mapel, g.nama_guru,
               CASE
                   WHEN (SELECT COUNT(*) FROM evaluasi_quiz_soal qs WHERE qs.id_quiz = q.id_quiz) > 0
                   THEN (SELECT COUNT(*) FROM evaluasi_quiz_soal qs WHERE qs.id_quiz = q.id_quiz)
                   ELSE (SELECT COUNT(*) FROM soal s WHERE s.id_paket = q.id_paket)
               END AS jumlah_soal
        FROM evaluasi_quiz q
        LEFT JOIN paket_soal p ON p.id_paket = q.id_paket
        LEFT JOIN mapel m ON m.id_mapel = p.id_mapel
        LEFT JOIN guru g ON g.id_guru = q.id_guru
        WHERE q.id_quiz = ? AND q.id_guru = ?
        LIMIT 1
    ");
    $stQ->bind_param('ii', $id_quiz, $id_guru);
}
$stQ->execute();
$quiz = $stQ->get_result()->fetch_assoc();
$stQ->close();

if (!$quiz) {
    header('Location: index.php');
    exit;
}

// Hapus sesi stuck siswa (khusus quiz ini)
if (isset($_GET['clear_sesi'])) {
    $clearId = (int)$_GET['clear_sesi'];
    if ($clearId > 0 && ($stC = @$conn->prepare("DELETE FROM evaluasi_sesi_aktif WHERE id_sesi = ? AND id_quiz = ?"))) {
        $stC->bind_param('ii', $clearId, $id_quiz);
        $stC->execute();
        $stC->close();
    }
    header('Location: monitoring.php?id=' . $id_quiz);
    exit;
}

// Ambil daftar kelas tujuan quiz ini
$kelas_list = [];
$kelas_ids  = [];
if ($stK = $conn->prepare("
    SELECT k.id_kelas, k.nama_kelas
    FROM evaluasi_quiz_kelas qk
    JOIN tb_kelas k ON k.id_kelas = qk.id_kelas
    WHERE qk.id_quiz = ?
    ORDER BY k.nama_kelas ASC
")) {
    $stK->bind_param('i', $id_quiz);
    $stK->execute();
    $resK = $stK->get_result();
    while ($rk = $resK->fetch_assoc()) {
        $kelas_list[] = $rk;
        $kelas_ids[]  = (int)$rk['id_kelas'];
    }
    $stK->close();
}

function gmon_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function gmon_fetch_live(mysqli $conn, int $id_quiz, array $kelas_ids, int $filter_kelas = 0): array
{
    $now = time();
    $targetKelasIds = ($filter_kelas > 0 && in_array($filter_kelas, $kelas_ids, true))
        ? [$filter_kelas]
        : $kelas_ids;

    // 1. Siswa sedang online (heartbeat <= 90 detik)
    $online = [];
    $onlineSiswaIds = [];
    $pelanggaranTotal = 0;

    $sqlOn = "
        SELECT sa.*, k.nama_kelas
        FROM evaluasi_sesi_aktif sa
        LEFT JOIN tb_kelas k ON k.id_kelas = sa.id_kelas
        WHERE sa.id_quiz = ?
          AND sa.last_ping >= DATE_SUB(NOW(), INTERVAL 90 SECOND)
          AND sa.deadline_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)
    ";
    if ($filter_kelas > 0) {
        $sqlOn .= " AND sa.id_kelas = " . (int)$filter_kelas;
    }
    $sqlOn .= " ORDER BY sa.last_ping DESC, sa.mulai_at DESC";

    if ($stOn = @$conn->prepare($sqlOn)) {
        $stOn->bind_param('i', $id_quiz);
        if ($stOn->execute()) {
            $resOn = $stOn->get_result();
            while ($r = $resOn->fetch_assoc()) {
                $r['ping_ago'] = max(0, $now - strtotime((string)$r['last_ping']));
                $r['sisa_sec'] = max(0, strtotime((string)$r['deadline_at']) - $now);
                $online[] = $r;
                $onlineSiswaIds[(int)$r['id_siswa']] = true;
                if ((int)$r['pelanggaran'] > 0) $pelanggaranTotal++;
            }
        }
        $stOn->close();
    }

    // 2. Siswa sudah selesai (evaluasi_hasil)
    $selesai = [];
    $selesaiSiswaIds = [];
    $sumNilai = 0.0;

    $sqlSel = "
        SELECT h.id_hasil, h.id_siswa, h.id_kelas, h.nama_siswa, h.nis,
               h.jumlah_benar, h.jumlah_salah, h.total_soal, h.nilai,
               h.jawaban_json, h.mulai_at, h.selesai_at, k.nama_kelas
        FROM evaluasi_hasil h
        LEFT JOIN tb_kelas k ON k.id_kelas = h.id_kelas
        WHERE h.id_quiz = ?
    ";
    if ($filter_kelas > 0) {
        $sqlSel .= " AND h.id_kelas = " . (int)$filter_kelas;
    }
    $sqlSel .= " ORDER BY h.selesai_at DESC, h.id_hasil DESC";

    if ($stSel = @$conn->prepare($sqlSel)) {
        $stSel->bind_param('i', $id_quiz);
        if ($stSel->execute()) {
            $resSel = $stSel->get_result();
            while ($r = $resSel->fetch_assoc()) {
                $jArr = json_decode((string)($r['jawaban_json'] ?? ''), true);
                $pel = is_array($jArr) ? (int)($jArr['_pelanggaran'] ?? 0) : 0;
                $autoLo = is_array($jArr) ? (int)($jArr['_auto_logout'] ?? 0) : 0;
                unset($r['jawaban_json']);
                $r['pelanggaran'] = $pel;
                $r['auto_logout'] = $autoLo;
                $r['selesai_fmt'] = $r['selesai_at'] ? date('d/m H:i', strtotime($r['selesai_at'])) : '-';
                $selesai[] = $r;
                $selesaiSiswaIds[(int)$r['id_siswa']] = true;
                $sumNilai += (float)$r['nilai'];
                if ($pel > 0) $pelanggaranTotal++;
            }
        }
        $stSel->close();
    }

    // 3. Siswa belum mengerjakan (ada di kelas tujuan, tidak online & belum selesai)
    $belum = [];
    $totalSiswaTarget = 0;
    if (!empty($targetKelasIds)) {
        $inK = implode(',', array_map('intval', $targetKelasIds));
        if ($resB = @$conn->query("
            SELECT s.id_siswa, s.nama_siswa, s.nis, k.nama_kelas
            FROM tb_siswa s
            JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE s.id_kelas IN ($inK)
            ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
        ")) {
            while ($rb = $resB->fetch_assoc()) {
                $totalSiswaTarget++;
                $sid = (int)$rb['id_siswa'];
                if (!isset($onlineSiswaIds[$sid]) && !isset($selesaiSiswaIds[$sid])) {
                    $belum[] = $rb;
                }
            }
        }
    }

    $cntSelesai = count($selesai);
    return [
        'server_time' => date('H:i:s'),
        'kpi' => [
            'online'      => count($online),
            'selesai'     => $cntSelesai,
            'belum'       => count($belum),
            'total_siswa' => $totalSiswaTarget,
            'pelanggaran' => $pelanggaranTotal,
            'rata_nilai'  => $cntSelesai > 0 ? round($sumNilai / $cntSelesai, 1) : 0.0,
        ],
        'online'  => $online,
        'selesai' => $selesai,
        'belum'   => $belum,
    ];
}

$filter_kelas = (int)($_GET['kelas'] ?? 0);
if (isset($_GET['ajax']) && $_GET['ajax'] === 'live') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'data' => gmon_fetch_live($conn, $id_quiz, $kelas_ids, $filter_kelas)], JSON_UNESCAPED_UNICODE);
    exit;
}

$snap = gmon_fetch_live($conn, $id_quiz, $kelas_ids, $filter_kelas);

$extraHead = <<<'HTML'
<style>
    .pulse-dot {
        display: inline-block;
        width: 9px;
        height: 9px;
        border-radius: 50%;
        background: #22c55e;
        box-shadow: 0 0 0 0 rgba(34, 197, 94, .7);
        animation: pulseGreen 1.6s infinite;
    }
    @keyframes pulseGreen {
        0%   { box-shadow: 0 0 0 0 rgba(34, 197, 94, .7); }
        70%  { box-shadow: 0 0 0 8px rgba(34, 197, 94, 0); }
        100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0); }
    }
    .gmon-card {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 2px 10px rgba(15, 23, 42, .04);
        overflow: hidden;
    }
    .gmon-card-head {
        padding: 14px 18px;
        border-bottom: 1px solid #eef2f6;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }
    .gmon-table th {
        background: #f8fafc !important;
        color: #475569;
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        border-bottom: 2px solid #e2e8f0 !important;
        padding: 10px 12px;
        white-space: nowrap;
    }
    .gmon-table td {
        padding: 10px 12px;
        vertical-align: middle;
        font-size: 13.5px;
        border-color: #eef2f6;
    }
    .gmon-page-footer {
        padding: 12px 18px;
        border-top: 1px solid #eef2f6;
        background: #f8fafc;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }
    .gmon-pagination {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        flex-wrap: wrap;
    }
    .gmon-page-btn {
        min-width: 32px;
        height: 32px;
        padding: 0 10px;
        border-radius: 9px;
        border: 1px solid #e2e8f0;
        background: #fff;
        color: #334155;
        font-size: 12.5px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all .15s ease;
    }
    .gmon-page-btn:hover:not(:disabled):not(.active) {
        background: #eff6ff;
        border-color: #93c5fd;
        color: #1d4ed8;
    }
    .gmon-page-btn.active {
        background: linear-gradient(135deg, #2563eb, #0ea5e9);
        border-color: transparent;
        color: #fff;
        box-shadow: 0 3px 8px rgba(37, 99, 235, .28);
    }
    .gmon-page-btn:disabled {
        opacity: .42;
        cursor: not-allowed;
    }
</style>
HTML;

evaluasi_render_layout_start($conn, 'Monitoring Ujian - ' . $quiz['judul_quiz'], $extraHead);
?>

<div class="eval-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="d-flex align-items-center gap-2 small text-uppercase fw-semibold opacity-75 mb-1">
            <span class="pulse-dot"></span> Live Monitoring Pelaksanaan Evaluasi
        </div>
        <h4 class="mb-1 fw-bold"><?= gmon_h($quiz['judul_quiz']) ?></h4>
        <div class="small opacity-75">
            <?= gmon_h($quiz['nama_mapel'] ?? '-') ?> &bull;
            <?= (int)$quiz['jumlah_soal'] ?> Soal &bull;
            Durasi <?= (int)$quiz['durasi_menit'] ?> Menit &bull;
            Status: <strong class="text-warning text-uppercase"><?= gmon_h($quiz['status']) ?></strong>
        </div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 no-print">
        <div class="bg-white bg-opacity-10 border border-white border-opacity-25 rounded-pill px-3 py-1 small">
            <i class="fas fa-clock me-1"></i> Update: <strong id="lastUpdateTime"><?= gmon_h($snap['server_time']) ?></strong>
        </div>
        <div class="form-check form-switch text-white mb-0">
            <input class="form-check-input" type="checkbox" id="autoRefreshSwitch" checked>
            <label class="form-check-label small" for="autoRefreshSwitch">Auto 15 dtk</label>
        </div>
        <button type="button" class="btn btn-warning btn-sm fw-bold text-dark rounded-pill px-3" onclick="refreshLive()">
            <i class="fas fa-sync-alt me-1"></i> Refresh
        </button>
        <a href="hasil.php?id=<?= $id_quiz ?>" class="btn btn-outline-light btn-sm rounded-pill px-3">
            <i class="fas fa-chart-bar me-1"></i> Rekap Nilai
        </a>
        <a href="index.php" class="btn btn-light btn-sm fw-semibold rounded-pill px-3">
            <i class="fas fa-arrow-left me-1"></i> Kembali
        </a>
    </div>
</div>

<!-- Filter Kelas -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="small fw-semibold text-muted"><i class="fas fa-school me-1"></i>Filter Kelas:</span>
        <select id="kelasFilter" class="form-select form-select-sm rounded-pill" style="width:auto; min-width:190px;" onchange="changeKelasFilter(this.value)">
            <option value="0">Semua Kelas Tujuan (<?= count($kelas_list) ?>)</option>
            <?php foreach ($kelas_list as $kl): ?>
                <option value="<?= (int)$kl['id_kelas'] ?>" <?= $filter_kelas === (int)$kl['id_kelas'] ? 'selected' : '' ?>>
                    <?= gmon_h($kl['nama_kelas']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="small text-muted">
        Total siswa di kelas tujuan: <strong id="kpiTotalSiswa"><?= (int)$snap['kpi']['total_siswa'] ?></strong> siswa
    </div>
</div>

<!-- 4 Kartu KPI Live -->
<div class="row g-2 g-md-3 mb-3">
    <div class="col-6 col-xl-3">
        <div class="eval-stat" style="border-left:4px solid #16a34a;">
            <div class="small text-muted fw-semibold">Sedang Online</div>
            <div class="fs-3 fw-bold text-success" id="kpiOnline"><?= (int)$snap['kpi']['online'] ?></div>
            <div class="small text-muted">Aktif mengerjakan</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="eval-stat" style="border-left:4px solid #2563eb;">
            <div class="small text-muted fw-semibold">Sudah Selesai</div>
            <div class="fs-3 fw-bold text-primary" id="kpiSelesai"><?= (int)$snap['kpi']['selesai'] ?></div>
            <div class="small text-muted">Rata-rata: <strong id="kpiAvg"><?= number_format((float)$snap['kpi']['rata_nilai'], 1) ?></strong></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="eval-stat" style="border-left:4px solid #f59e0b;">
            <div class="small text-muted fw-semibold">Belum Mengerjakan</div>
            <div class="fs-3 fw-bold text-warning" id="kpiBelum"><?= (int)$snap['kpi']['belum'] ?></div>
            <div class="small text-muted">Belum mulai ujian</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="eval-stat" style="border-left:4px solid #dc2626;">
            <div class="small text-muted fw-semibold">Pelanggaran Tab</div>
            <div class="fs-3 fw-bold text-danger" id="kpiPelanggaran"><?= (int)$snap['kpi']['pelanggaran'] ?></div>
            <div class="small text-muted">Siswa terdeteksi</div>
        </div>
    </div>
</div>

<!-- Tab Navigasi -->
<ul class="nav nav-pills gap-2 mb-3 no-print" role="tablist">
    <li class="nav-item">
        <button class="nav-link active rounded-pill px-4 fw-semibold" data-bs-toggle="tab" data-bs-target="#tab-online" type="button">
            <span class="pulse-dot me-1"></span> Sedang Online (<span id="badgeOnline"><?= count($snap['online']) ?></span>)
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link rounded-pill px-4 fw-semibold bg-white border text-dark" data-bs-toggle="tab" data-bs-target="#tab-selesai" type="button">
            <i class="fas fa-check-circle text-primary me-1"></i> Sudah Selesai (<span id="badgeSelesai"><?= count($snap['selesai']) ?></span>)
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link rounded-pill px-4 fw-semibold bg-white border text-dark" data-bs-toggle="tab" data-bs-target="#tab-belum" type="button">
            <i class="fas fa-user-clock text-warning me-1"></i> Belum Mengerjakan (<span id="badgeBelum"><?= count($snap['belum']) ?></span>)
        </button>
    </li>
</ul>

<div class="tab-content">
    <!-- TAB 1: SEDANG ONLINE -->
    <div class="tab-pane fade show active" id="tab-online">
        <div class="gmon-card">
            <div class="gmon-card-head">
                <div>
                    <h6 class="mb-0 fw-bold"><i class="fas fa-broadcast-tower text-success me-2"></i>Siswa Sedang Online Mengerjakan Quiz</h6>
                    <div class="small text-muted">Progres soal, sisa waktu, dan deteksi pelanggaran tab diperbarui tiap 15 detik</div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 no-print">
                    <select id="onlinePerPage" class="form-select form-select-sm rounded-pill" style="width:auto;" onchange="changeOnlinePerPage(this.value)">
                        <option value="10" selected>10 / hal</option>
                        <option value="25">25 / hal</option>
                        <option value="50">50 / hal</option>
                        <option value="100">100 / hal</option>
                    </select>
                    <input type="text" id="searchOnline" class="form-control form-control-sm rounded-pill" style="max-width:220px;" placeholder="Cari nama / NIS / kelas..." oninput="renderOnline(true)">
                </div>
            </div>
            <div class="table-responsive">
                <table class="table gmon-table mb-0">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Siswa &amp; NIS</th>
                            <th>Kelas</th>
                            <th>Progres Soal</th>
                            <th class="text-center">Pelanggaran</th>
                            <th class="text-center">Sisa Waktu</th>
                            <th class="text-center">Status</th>
                            <th class="text-end no-print">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="onlineBody"></tbody>
                </table>
            </div>
            <div class="gmon-page-footer no-print" id="onlinePaginationBar" style="display:none;">
                <div class="small text-muted" id="onlinePageInfo"></div>
                <div class="gmon-pagination" id="onlinePageControls"></div>
            </div>
        </div>
    </div>

    <!-- TAB 2: SUDAH SELESAI -->
    <div class="tab-pane fade" id="tab-selesai">
        <div class="gmon-card">
            <div class="gmon-card-head">
                <div>
                    <h6 class="mb-0 fw-bold"><i class="fas fa-check-double text-primary me-2"></i>Siswa Sudah Selesai Mengerjakan</h6>
                    <div class="small text-muted">Nilai otomatis &amp; catatan pelanggaran tab</div>
                </div>
                <input type="text" id="searchSelesai" class="form-control form-control-sm rounded-pill" style="max-width:230px;" placeholder="Cari nama / NIS / kelas..." oninput="renderSelesai()">
            </div>
            <div class="table-responsive">
                <table class="table gmon-table mb-0">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Siswa &amp; NIS</th>
                            <th>Kelas</th>
                            <th class="text-center">Benar / Salah</th>
                            <th class="text-center">Nilai</th>
                            <th class="text-center">Pelanggaran</th>
                            <th>Waktu Selesai</th>
                        </tr>
                    </thead>
                    <tbody id="selesaiBody"></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 3: BELUM MENGERJAKAN -->
    <div class="tab-pane fade" id="tab-belum">
        <div class="gmon-card">
            <div class="gmon-card-head">
                <div>
                    <h6 class="mb-0 fw-bold"><i class="fas fa-user-clock text-warning me-2"></i>Siswa Belum Mengerjakan</h6>
                    <div class="small text-muted">Daftar siswa di kelas tujuan yang belum masuk / belum mengumpulkan quiz</div>
                </div>
                <input type="text" id="searchBelum" class="form-control form-control-sm rounded-pill" style="max-width:230px;" placeholder="Cari nama / NIS / kelas..." oninput="renderBelum()">
            </div>
            <div class="table-responsive">
                <table class="table gmon-table mb-0">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Siswa</th>
                            <th>NIS</th>
                            <th>Kelas</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody id="belumBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$idQuizJs = (int)$id_quiz;
$filterKelasJs = (int)$filter_kelas;
$snapJson = json_encode($snap, JSON_UNESCAPED_UNICODE);

$extraScripts = <<<HTML
<script>
const QUIZ_ID = {$idQuizJs};
let selectedKelas = {$filterKelasJs};
let liveData = {$snapJson};
let onlinePage = 1;
let onlinePerPage = 10;

function esc(s) {
    return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
function fmtMMSS(sec) {
    sec = Math.max(0, parseInt(sec, 10) || 0);
    const m = Math.floor(sec / 60);
    const s = sec % 60;
    return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
}
function changeOnlinePerPage(v) {
    onlinePerPage = Math.max(1, parseInt(v, 10) || 10);
    onlinePage = 1;
    renderOnline(false);
}
function goOnlinePage(p) {
    onlinePage = Math.max(1, parseInt(p, 10) || 1);
    renderOnline(false);
}
function changeKelasFilter(v) {
    selectedKelas = parseInt(v, 10) || 0;
    onlinePage = 1;
    refreshLive();
}
function buildPageList(cur, tot) {
    if (tot <= 7) return Array.from({ length: tot }, (_, i) => i + 1);
    const pages = [1];
    let s = Math.max(2, cur - 1), e = Math.min(tot - 1, cur + 1);
    if (cur <= 3) { s = 2; e = 4; }
    if (cur >= tot - 2) { s = tot - 3; e = tot - 1; }
    if (s > 2) pages.push('...');
    for (let i = s; i <= e; i++) pages.push(i);
    if (e < tot - 1) pages.push('...');
    pages.push(tot);
    return pages;
}

function renderAll() {
    const kpi = liveData.kpi || {};
    document.getElementById('lastUpdateTime').textContent = liveData.server_time || '-';
    document.getElementById('kpiOnline').textContent = kpi.online ?? 0;
    document.getElementById('kpiSelesai').textContent = kpi.selesai ?? 0;
    document.getElementById('kpiBelum').textContent = kpi.belum ?? 0;
    document.getElementById('kpiPelanggaran').textContent = kpi.pelanggaran ?? 0;
    document.getElementById('kpiTotalSiswa').textContent = kpi.total_siswa ?? 0;
    document.getElementById('kpiAvg').textContent = Number(kpi.rata_nilai ?? 0).toFixed(1);

    document.getElementById('badgeOnline').textContent = (liveData.online || []).length;
    document.getElementById('badgeSelesai').textContent = (liveData.selesai || []).length;
    document.getElementById('badgeBelum').textContent = (liveData.belum || []).length;

    renderOnline(false);
    renderSelesai();
    renderBelum();
}

function renderOnline(resetPage = false) {
    if (resetPage) onlinePage = 1;
    const q = (document.getElementById('searchOnline')?.value || '').trim().toLowerCase();
    const rows = (liveData.online || []).filter(r => {
        if (!q) return true;
        return (`\${r.nama_siswa} \${r.nis} \${r.nama_kelas}`).toLowerCase().includes(q);
    });
    const tbody = document.getElementById('onlineBody');
    const bar = document.getElementById('onlinePaginationBar');
    const info = document.getElementById('onlinePageInfo');
    const ctrls = document.getElementById('onlinePageControls');

    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-5"><i class="fas fa-broadcast-tower fa-2x d-block mb-2 opacity-25"></i>Saat ini tidak ada siswa yang sedang online pada quiz ini.</td></tr>';
        if (bar) bar.style.display = 'none';
        return;
    }

    const totalItems = rows.length;
    const totalPages = Math.max(1, Math.ceil(totalItems / onlinePerPage));
    if (onlinePage > totalPages) onlinePage = totalPages;
    const startIdx = (onlinePage - 1) * onlinePerPage;
    const endIdx = Math.min(totalItems, startIdx + onlinePerPage);
    const pageRows = rows.slice(startIdx, endIdx);

    tbody.innerHTML = pageRows.map((r, i) => {
        const tot = parseInt(r.total_soal, 10) || 0;
        const dij = parseInt(r.soal_dijawab, 10) || 0;
        const pct = tot > 0 ? Math.min(100, Math.round((dij / tot) * 100)) : 0;
        const pel = parseInt(r.pelanggaran, 10) || 0;
        const pelBadge = pel > 0
            ? `<span class="badge bg-danger rounded-pill">\${pel}/3</span>`
            : `<span class="badge bg-success-subtle text-success rounded-pill">0/3</span>`;
        const sisaBadge = r.sisa_sec <= 120
            ? `<span class="badge bg-danger-subtle text-danger fw-bold">\${fmtMMSS(r.sisa_sec)}</span>`
            : `<span class="badge bg-light text-dark border fw-bold">\${fmtMMSS(r.sisa_sec)}</span>`;
        return `
        <tr>
            <td class="text-muted">\${startIdx + i + 1}</td>
            <td>
                <div class="fw-bold">\${esc(r.nama_siswa)}</div>
                <div class="small text-muted">\${esc(r.nis || '-')}</div>
            </td>
            <td><span class="badge bg-primary-subtle text-primary rounded-pill px-2">\${esc(r.nama_kelas || '-')}</span></td>
            <td style="min-width:130px;">
                <div class="d-flex justify-content-between small mb-1">
                    <strong>\${dij}/\${tot}</strong>
                    <span class="text-muted">\${pct}%</span>
                </div>
                <div class="progress" style="height:6px;">
                    <div class="progress-bar bg-primary" style="width:\${pct}%"></div>
                </div>
            </td>
            <td class="text-center">\${pelBadge}</td>
            <td class="text-center">\${sisaBadge}</td>
            <td class="text-center text-nowrap">
                <span class="badge bg-success-subtle text-success rounded-pill px-2">
                    <span class="pulse-dot me-1" style="width:7px;height:7px;"></span>Online (\${r.ping_ago} dtk)
                </span>
            </td>
            <td class="text-end no-print">
                <a href="monitoring.php?id=\${QUIZ_ID}&clear_sesi=\${r.id_sesi}" class="btn btn-outline-danger btn-sm rounded-pill px-2" title="Hapus sesi stuck" onclick="return confirm('Hapus sesi aktif siswa ini?')">
                    <i class="fas fa-times"></i>
                </a>
            </td>
        </tr>`;
    }).join('');

    if (bar && info && ctrls) {
        bar.style.display = 'flex';
        info.innerHTML = `Menampilkan <strong>\${startIdx + 1}&ndash;\${endIdx}</strong> dari <strong>\${totalItems}</strong> siswa online &bull; Hal <strong>\${onlinePage}</strong>/\${totalPages}`;
        const pages = buildPageList(onlinePage, totalPages);
        let h = '';
        h += `<button type="button" class="gmon-page-btn" \${onlinePage <= 1 ? 'disabled' : ''} onclick="goOnlinePage(\${onlinePage - 1})">&lsaquo;</button>`;
        pages.forEach(p => {
            if (p === '...') h += `<span class="px-1 text-muted">&hellip;</span>`;
            else h += `<button type="button" class="gmon-page-btn \${p === onlinePage ? 'active' : ''}" onclick="goOnlinePage(\${p})">\${p}</button>`;
        });
        h += `<button type="button" class="gmon-page-btn" \${onlinePage >= totalPages ? 'disabled' : ''} onclick="goOnlinePage(\${onlinePage + 1})">&rsaquo;</button>`;
        ctrls.innerHTML = h;
    }
}

function renderSelesai() {
    const q = (document.getElementById('searchSelesai')?.value || '').trim().toLowerCase();
    const rows = (liveData.selesai || []).filter(r => {
        if (!q) return true;
        return (`\${r.nama_siswa} \${r.nis} \${r.nama_kelas}`).toLowerCase().includes(q);
    });
    const tbody = document.getElementById('selesaiBody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Belum ada siswa yang selesai mengumpulkan jawaban.</td></tr>';
        return;
    }
    tbody.innerHTML = rows.map((r, i) => {
        const nVal = Number(r.nilai || 0);
        const nCls = nVal >= 75 ? 'bg-success-subtle text-success' : (nVal >= 60 ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger');
        const pel = parseInt(r.pelanggaran, 10) || 0;
        const pelBadge = pel > 0
            ? `<span class="badge bg-danger rounded-pill">\${pel}x\${r.auto_logout ? ' (Auto-Logout)' : ''}</span>`
            : `<span class="badge bg-success-subtle text-success rounded-pill">Aman</span>`;
        return `
        <tr>
            <td class="text-muted">\${i + 1}</td>
            <td>
                <div class="fw-bold">\${esc(r.nama_siswa)}</div>
                <div class="small text-muted">\${esc(r.nis || '-')}</div>
            </td>
            <td><span class="badge bg-light text-dark border">\${esc(r.nama_kelas || '-')}</span></td>
            <td class="text-center small">
                <span class="text-success fw-bold">\${r.jumlah_benar}</span> /
                <span class="text-danger fw-bold">\${r.jumlah_salah}</span>
                <span class="text-muted">(\${r.total_soal})</span>
            </td>
            <td class="text-center"><span class="badge \${nCls} rounded-pill px-3 fs-6">\${nVal.toFixed(1)}</span></td>
            <td class="text-center">\${pelBadge}</td>
            <td class="small text-muted text-nowrap">\${esc(r.selesai_fmt || '-')}</td>
        </tr>`;
    }).join('');
}

function renderBelum() {
    const q = (document.getElementById('searchBelum')?.value || '').trim().toLowerCase();
    const rows = (liveData.belum || []).filter(r => {
        if (!q) return true;
        return (`\${r.nama_siswa} \${r.nis} \${r.nama_kelas}`).toLowerCase().includes(q);
    });
    const tbody = document.getElementById('belumBody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center text-success py-4"><i class="fas fa-check-circle me-1"></i>Semua siswa di kelas tujuan sudah mulai atau selesai mengerjakan!</td></tr>';
        return;
    }
    tbody.innerHTML = rows.map((r, i) => `
        <tr>
            <td class="text-muted">\${i + 1}</td>
            <td class="fw-semibold">\${esc(r.nama_siswa)}</td>
            <td class="small text-muted">\${esc(r.nis || '-')}</td>
            <td><span class="badge bg-light text-dark border">\${esc(r.nama_kelas || '-')}</span></td>
            <td class="text-center"><span class="badge bg-warning-subtle text-warning-emphasis rounded-pill px-2">Belum Masuk</span></td>
        </tr>
    `).join('');
}

async function refreshLive() {
    try {
        const url = 'monitoring.php?id=' + QUIZ_ID + '&kelas=' + selectedKelas + '&ajax=live';
        const res = await fetch(url, { cache: 'no-store' });
        const json = await res.json();
        if (json && json.ok && json.data) {
            liveData = json.data;
            renderAll();
        }
    } catch (e) {}
}

// Style tab pill aktif/nonaktif
document.querySelectorAll('[data-bs-toggle="tab"]').forEach(btn => {
    btn.addEventListener('shown.bs.tab', () => {
        document.querySelectorAll('[data-bs-toggle="tab"]').forEach(b => {
            if (b.classList.contains('active')) {
                b.classList.remove('bg-white', 'border', 'text-dark');
            } else {
                b.classList.add('bg-white', 'border', 'text-dark');
            }
        });
    });
});

renderAll();
setInterval(function () {
    if (document.getElementById('autoRefreshSwitch')?.checked) {
        refreshLive();
    }
}, 15000);
</script>
HTML;

evaluasi_render_layout_end($extraScripts);
